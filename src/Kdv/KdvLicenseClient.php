<?php
declare(strict_types=1);

/**
 * HTTP-Client für den Lizenzserver (Admin-API + öffentlicher Check).
 */
final class KdvLicenseClient
{
    private const DEFAULT_BASE = 'https://license-server.ganz-soft.de';

    /** @var callable|null fn(string $method, string $path, array $body, bool $admin): array{ok:bool,status:int,data:array,error?:string} */
    private static $requestForTests = null;

    public static function useRequestForTests(?callable $fn): void
    {
        self::$requestForTests = $fn;
    }

    public static function baseUrl(): string
    {
        $url = KdvConfig::licenseServerUrl();
        return $url !== '' ? $url : self::DEFAULT_BASE;
    }

    public static function adminToken(): string
    {
        return KdvConfig::licenseAdminToken();
    }

    public static function isConfigured(): bool
    {
        return self::$requestForTests !== null || self::adminToken() !== '';
    }

    /**
     * @param array<string, mixed> $body
     * @return array{ok: bool, status: int, data: array<string, mixed>, error?: string}
     */
    public static function request(string $method, string $path, array $body = [], bool $admin = true): array
    {
        if (self::$requestForTests !== null) {
            /** @var array{ok:bool,status:int,data:array<string,mixed>,error?:string} $mocked */
            $mocked = (self::$requestForTests)($method, $path, $body, $admin);
            return $mocked;
        }

        if ($admin && self::adminToken() === '') {
            return ['ok' => false, 'status' => 0, 'data' => [], 'error' => 'Lizenzserver-Admin-Token fehlt (KDV-Dashboard).'];
        }

        $url = self::baseUrl() . '/' . ltrim($path, '/');
        $headers = [
            'Accept: application/json',
        ];
        if ($admin) {
            $headers[] = 'Authorization: Bearer ' . self::adminToken();
        }
        $content = null;
        if ($method !== 'GET' && $method !== 'DELETE') {
            $headers[] = 'Content-Type: application/json';
            $content = json_encode($body, JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'GET' && $body !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($body);
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers) . "\r\n",
                'content' => $content,
                'timeout' => 15,
                'ignore_errors' => true,
            ],
            'ssl' => ['verify_peer' => true],
        ]);

        $raw = @file_get_contents($url, false, $ctx);
        $status = 0;
        if (function_exists('http_get_last_response_headers')) {
            $respHeaders = http_get_last_response_headers();
        } else {
            /** @var list<string>|null $http_response_header */
            $respHeaders = $http_response_header ?? null;
        }
        if (is_array($respHeaders) && isset($respHeaders[0]) && preg_match('/\s(\d{3})\s/', (string) $respHeaders[0], $m)) {
            $status = (int) $m[1];
        }
        if ($raw === false) {
            return ['ok' => false, 'status' => $status, 'data' => [], 'error' => 'Lizenzserver nicht erreichbar.'];
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $data = [];
        }
        $ok = $status >= 200 && $status < 300;
        return [
            'ok' => $ok,
            'status' => $status,
            'data' => $data,
            'error' => $ok ? null : (string) ($data['error'] ?? ('HTTP ' . $status)),
        ];
    }

    /**
     * Öffentlicher Lizenzcheck (ohne Admin-Token): POST /check.
     *
     * @return array{ok: bool, valid: bool|null, plan?: string, error?: string, reason?: string}
     */
    public static function checkPublic(string $domain, string $licenseKey): array
    {
        $domain = strtolower(trim($domain));
        $licenseKey = trim($licenseKey);
        if ($domain === '' || $licenseKey === '') {
            return ['ok' => false, 'valid' => null, 'error' => 'Domain und Lizenzschlüssel nötig.'];
        }
        $res = self::request('POST', 'check', [
            'domain' => $domain,
            'license_key' => $licenseKey,
        ], false);
        if (!$res['ok']) {
            return [
                'ok' => false,
                'valid' => null,
                'error' => $res['error'] ?? 'Check fehlgeschlagen',
                'reason' => (string) ($res['data']['reason'] ?? ''),
            ];
        }
        $valid = (bool) ($res['data']['valid'] ?? false);
        return [
            'ok' => true,
            'valid' => $valid,
            'plan' => (string) ($res['data']['plan'] ?? ''),
            'reason' => (string) ($res['data']['reason'] ?? ''),
        ];
    }

    /**
     * @return array{ok: bool, license_key?: string, id?: int, status?: string, error?: string}
     */
    public static function createLicense(string $domain, string $plan, ?string $validTo = null, ?string $note = null, ?string $licenseKey = null): array
    {
        $body = [
            'domain' => strtolower(trim($domain)),
            'plan' => $plan,
            'valid_to' => $validTo,
            'note' => $note,
        ];
        if ($licenseKey !== null && trim($licenseKey) !== '') {
            $body['license_key'] = trim($licenseKey);
        }
        $res = self::request('POST', 'admin/licenses', $body);
        if (!$res['ok']) {
            return ['ok' => false, 'error' => $res['error'] ?? 'Anlage fehlgeschlagen'];
        }
        return [
            'ok' => true,
            'license_key' => (string) ($res['data']['license_key'] ?? ''),
            'id' => (int) ($res['data']['id'] ?? 0),
            'status' => (string) ($res['data']['status'] ?? 'active'),
        ];
    }

    /**
     * @return array{ok: bool, licenses?: list<array<string, mixed>>, error?: string}
     */
    public static function findLicenses(?string $domain = null, ?string $key = null): array
    {
        $q = [];
        if ($domain !== null && $domain !== '') {
            $q['domain'] = strtolower(trim($domain));
        }
        if ($key !== null && $key !== '') {
            $q['key'] = trim($key);
        }
        $res = self::request('GET', 'admin/licenses', $q);
        if (!$res['ok']) {
            return ['ok' => false, 'error' => $res['error'] ?? 'Abfrage fehlgeschlagen'];
        }
        $list = $res['data']['licenses'] ?? [];
        return ['ok' => true, 'licenses' => is_array($list) ? $list : []];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public static function setStatusById(int $id, string $status): array
    {
        if ($id < 1) {
            return ['ok' => false, 'error' => 'Ungültige Lizenz-ID'];
        }
        $res = self::request('PATCH', 'admin/licenses/' . $id, ['status' => $status]);
        if (!$res['ok']) {
            return ['ok' => false, 'error' => $res['error'] ?? 'Statusänderung fehlgeschlagen'];
        }
        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public static function setStatusByKey(string $licenseKey, string $status): array
    {
        $res = self::request('PATCH', 'admin/licenses/by-key', [
            'license_key' => trim($licenseKey),
            'status' => $status,
        ]);
        if (!$res['ok']) {
            return ['ok' => false, 'error' => $res['error'] ?? 'Statusänderung fehlgeschlagen'];
        }
        return ['ok' => true];
    }
}
