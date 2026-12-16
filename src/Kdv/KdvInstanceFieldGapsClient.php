<?php
declare(strict_types=1);

/**
 * Betreiber-Client: holt Pflichtfeld-Lücken von der Kundeninstanz (nur lesen).
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB4
 */
final class KdvInstanceFieldGapsClient
{
    /** @var callable|null fn(string $url, string $licenseKey): array{ok:bool,status:int,raw:?string,error?:string} */
    private static $httpForTests = null;

    public static function useHttpForTests(?callable $fn): void
    {
        self::$httpForTests = $fn;
    }

    /**
     * @param array<string, mixed> $customer Zeile aus dg_kdv_customers
     * @return array{
     *   ok: bool,
     *   gaps: list<array{key: string, label: string, message: string}>,
     *   error: string|null,
     *   status: int
     * }
     */
    public static function fetchForCustomer(array $customer): array
    {
        $domain = class_exists('KdvKundeSubdomain')
            ? KdvKundeSubdomain::normalizeHostname((string) ($customer['domain'] ?? ''))
            : strtolower(trim((string) ($customer['domain'] ?? '')));
        $licenseKey = trim((string) ($customer['license_key'] ?? ''));

        if ($domain === '') {
            return [
                'ok' => false,
                'gaps' => [],
                'error' => 'Keine Domain hinterlegt — Lücken der Kundeninstanz nicht abrufbar.',
                'status' => 0,
            ];
        }
        if ($licenseKey === '') {
            return [
                'ok' => false,
                'gaps' => [],
                'error' => 'Kein Lizenzschlüssel — Lücken der Kundeninstanz nicht abrufbar.',
                'status' => 0,
            ];
        }

        $url = 'https://' . $domain . '/api/kdv/instance-field-gaps';
        $http = self::$httpForTests !== null
            ? (self::$httpForTests)($url, $licenseKey)
            : self::httpGet($url, $licenseKey);

        $status = (int) ($http['status'] ?? 0);
        $raw = $http['raw'] ?? null;
        if (!($http['ok'] ?? false) || !is_string($raw) || $raw === '') {
            $err = trim((string) ($http['error'] ?? ''));
            if ($err === '') {
                $err = $status > 0
                    ? ('Kundeninstanz antwortete mit HTTP ' . $status . '.')
                    : 'Kundeninstanz nicht erreichbar.';
            }

            return [
                'ok' => false,
                'gaps' => [],
                'error' => $err,
                'status' => $status,
            ];
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['ok'])) {
            $msg = is_array($data) ? trim((string) ($data['error'] ?? '')) : '';
            return [
                'ok' => false,
                'gaps' => [],
                'error' => $msg !== '' ? $msg : 'Ungültige Antwort der Kundeninstanz.',
                'status' => $status,
            ];
        }

        $gaps = [];
        $list = is_array($data['gaps'] ?? null) ? $data['gaps'] : [];
        foreach ($list as $row) {
            if (!is_array($row)) {
                continue;
            }
            $message = trim((string) ($row['message'] ?? ''));
            $label = trim((string) ($row['label'] ?? ''));
            $key = trim((string) ($row['key'] ?? ''));
            if ($message === '' && $label !== '') {
                $message = $label . ' fehlt';
            }
            if ($message === '') {
                continue;
            }
            $gaps[] = [
                'key' => $key,
                'label' => $label !== '' ? $label : $key,
                'message' => $message,
            ];
        }

        return [
            'ok' => true,
            'gaps' => $gaps,
            'error' => null,
            'status' => $status,
        ];
    }

    /**
     * @return array{ok: bool, status: int, raw: ?string, error?: string}
     */
    private static function httpGet(string $url, string $licenseKey): array
    {
        $headers = [
            'Authorization: Bearer ' . $licenseKey,
            'Accept: application/json',
        ];
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headers) . "\r\n",
                'timeout' => 8,
                'ignore_errors' => true,
            ],
            'ssl' => ['verify_peer' => true],
        ]);

        $raw = @file_get_contents($url, false, $ctx);
        $status = 0;
        // PHP 8.4+: http_get_last_response_headers(); sonst lokale $http_response_header (PHP 8.3).
        $responseHeaders = [];
        if (function_exists('http_get_last_response_headers')) {
            $got = http_get_last_response_headers();
            $responseHeaders = is_array($got) ? $got : [];
        } elseif (isset($http_response_header) && is_array($http_response_header)) {
            $responseHeaders = $http_response_header;
        }
        if (isset($responseHeaders[0]) && preg_match('/\s(\d{3})\s/', (string) $responseHeaders[0], $m)) {
            $status = (int) $m[1];
        }
        if ($raw === false) {
            return ['ok' => false, 'status' => $status, 'raw' => null, 'error' => 'Kundeninstanz nicht erreichbar.'];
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
