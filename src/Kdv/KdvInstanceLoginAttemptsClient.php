<?php
declare(strict_types=1);

/**
 * Betreiber-Client: IP-Fehlversuche der Kundeninstanz lesen und zurücksetzen.
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB11
 */
final class KdvInstanceLoginAttemptsClient
{
    /** @var callable|null fn(string $method, string $url, string $licenseKey, ?string $body): array{ok:bool,status:int,raw:?string,error?:string} */
    private static $httpForTests = null;

    public static function useHttpForTests(?callable $fn): void
    {
        self::$httpForTests = $fn;
    }

    /**
     * @param array<string, mixed> $customer Zeile aus dg_kdv_customers
     * @return array{
     *   ok: bool,
     *   attempts: list<array<string, mixed>>,
     *   error: string|null,
     *   status: int
     * }
     */
    public static function fetchForCustomer(array $customer, int $limit = 50): array
    {
        $resolved = self::resolveTarget($customer);
        if ($resolved['error'] !== null) {
            return [
                'ok' => false,
                'attempts' => [],
                'error' => $resolved['error'],
                'status' => 0,
            ];
        }

        $limit = max(1, min(200, $limit));
        $url = 'https://' . $resolved['domain'] . '/api/kdv/instance-login-attempts?limit=' . $limit;
        $http = self::request('GET', $url, $resolved['license_key'], null);

        return self::parseAttemptsResponse($http, 'abrufen');
    }

    /**
     * @param array<string, mixed> $customer
     * @return array{
     *   ok: bool,
     *   deleted: int,
     *   attempts: list<array<string, mixed>>,
     *   error: string|null,
     *   status: int
     * }
     */
    public static function clearForCustomer(array $customer, ?string $ip = null): array
    {
        $resolved = self::resolveTarget($customer);
        if ($resolved['error'] !== null) {
            return [
                'ok' => false,
                'deleted' => 0,
                'attempts' => [],
                'error' => $resolved['error'],
                'status' => 0,
            ];
        }

        $url = 'https://' . $resolved['domain'] . '/api/kdv/instance-login-attempts/clear';
        $payload = [];
        $ip = $ip !== null ? trim($ip) : '';
        if ($ip !== '') {
            $payload['ip'] = $ip;
        }
        $body = $payload !== [] ? (string) json_encode($payload, JSON_UNESCAPED_UNICODE) : '{}';
        $http = self::request('POST', $url, $resolved['license_key'], $body);
        $parsed = self::parseAttemptsResponse($http, 'zurücksetzen');
        $data = is_string($http['raw'] ?? null) ? json_decode((string) $http['raw'], true) : null;
        $deleted = is_array($data) ? (int) ($data['deleted'] ?? 0) : 0;

        return [
            'ok' => $parsed['ok'],
            'deleted' => $parsed['ok'] ? $deleted : 0,
            'attempts' => $parsed['attempts'],
            'error' => $parsed['error'],
            'status' => $parsed['status'],
        ];
    }

    /**
     * @param array<string, mixed> $customer
     * @return array{domain: string, license_key: string, error: string|null}
     */
    private static function resolveTarget(array $customer): array
    {
        $domain = class_exists('KdvKundeSubdomain')
            ? KdvKundeSubdomain::normalizeHostname((string) ($customer['domain'] ?? ''))
            : strtolower(trim((string) ($customer['domain'] ?? '')));
        $licenseKey = trim((string) ($customer['license_key'] ?? ''));

        if ($domain === '') {
            return [
                'domain' => '',
                'license_key' => '',
                'error' => 'Keine Domain hinterlegt — Login-Schutz der Kundeninstanz nicht abrufbar.',
            ];
        }
        if ($licenseKey === '') {
            return [
                'domain' => $domain,
                'license_key' => '',
                'error' => 'Kein Lizenzschlüssel — Login-Schutz der Kundeninstanz nicht abrufbar.',
            ];
        }

        return [
            'domain' => $domain,
            'license_key' => $licenseKey,
            'error' => null,
        ];
    }

    /**
     * @param array{ok: bool, status: int, raw: ?string, error?: string} $http
     * @return array{ok: bool, attempts: list<array<string, mixed>>, error: string|null, status: int}
     */
    private static function parseAttemptsResponse(array $http, string $verb): array
    {
        $status = (int) ($http['status'] ?? 0);
        $raw = $http['raw'] ?? null;
        if (!($http['ok'] ?? false) || !is_string($raw) || $raw === '') {
            $err = trim((string) ($http['error'] ?? ''));
            if ($err === '') {
                $err = $status > 0
                    ? ('Kundeninstanz antwortete mit HTTP ' . $status . '.')
                    : ('Kundeninstanz nicht erreichbar — Login-Schutz konnte nicht ' . $verb . ' werden.');
            }

            return [
                'ok' => false,
                'attempts' => [],
                'error' => $err,
                'status' => $status,
            ];
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['ok'])) {
            $msg = is_array($data) ? trim((string) ($data['error'] ?? '')) : '';

            return [
                'ok' => false,
                'attempts' => [],
                'error' => $msg !== '' ? $msg : 'Ungültige Antwort der Kundeninstanz.',
                'status' => $status,
            ];
        }

        $list = is_array($data['attempts'] ?? null) ? $data['attempts'] : [];
        $attempts = [];
        foreach ($list as $row) {
            if (!is_array($row)) {
                continue;
            }
            $ip = trim((string) ($row['ip'] ?? ''));
            if ($ip === '') {
                continue;
            }
            $attempts[] = [
                'ip' => $ip,
                'failures_15m' => (int) ($row['failures_15m'] ?? 0),
                'failures_24h' => (int) ($row['failures_24h'] ?? 0),
                'blocked' => !empty($row['blocked']),
                'status_label' => trim((string) ($row['status_label'] ?? '')) ?: 'OK',
                'block_message' => isset($row['block_message']) && $row['block_message'] !== null
                    ? trim((string) $row['block_message'])
                    : null,
                'last_at' => (string) ($row['last_at'] ?? ''),
            ];
        }

        return [
            'ok' => true,
            'attempts' => $attempts,
            'error' => null,
            'status' => $status,
        ];
    }

    /**
     * @return array{ok: bool, status: int, raw: ?string, error?: string}
     */
    private static function request(string $method, string $url, string $licenseKey, ?string $body): array
    {
        if (self::$httpForTests !== null) {
            return (self::$httpForTests)($method, $url, $licenseKey, $body);
        }

        $headers = [
            'Authorization: Bearer ' . $licenseKey,
            'Accept: application/json',
        ];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers) . "\r\n",
                'content' => $body ?? '',
                'timeout' => 8,
                'ignore_errors' => true,
            ],
            'ssl' => ['verify_peer' => true],
        ]);

        $raw = @file_get_contents($url, false, $ctx);
        $status = 0;
        $responseHeaders = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?: [])
            : [];
        if (isset($responseHeaders[0]) && preg_match('/\s(\d{3})\s/', (string) $responseHeaders[0], $m)) {
            $status = (int) $m[1];
        }
        if ($raw === false) {
            return ['ok' => false, 'status' => $status, 'raw' => null, 'error' => 'Kundeninstanz nicht erreichbar.'];
        }
        if ($status === 0) {
            $status = 200;
        }

        $ok = $status >= 200 && $status < 300;

        return [
            'ok' => $ok,
            'status' => $status,
            'raw' => $raw,
            'error' => $ok ? null : ('HTTP ' . $status),
        ];
    }
}
