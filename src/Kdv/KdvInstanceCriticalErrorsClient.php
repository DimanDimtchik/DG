<?php
declare(strict_types=1);

/**
 * Betreiber-Client: holt kritische Fehlermeldungen von der Kundeninstanz (nur lesen).
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB6
 */
final class KdvInstanceCriticalErrorsClient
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
     *   errors: list<array{at: string, message: string}>,
     *   error: string|null,
     *   status: int
     * }
     */
    public static function fetchForCustomer(array $customer, int $limit = KdvInstanceCriticalErrorService::DEFAULT_LIMIT): array
    {
        $domain = class_exists('KdvKundeSubdomain')
            ? KdvKundeSubdomain::normalizeHostname((string) ($customer['domain'] ?? ''))
            : strtolower(trim((string) ($customer['domain'] ?? '')));
        $licenseKey = trim((string) ($customer['license_key'] ?? ''));

        if ($domain === '') {
            return [
                'ok' => false,
                'errors' => [],
                'error' => 'Keine Domain hinterlegt — Fehlermeldungen der Kundeninstanz nicht abrufbar.',
                'status' => 0,
            ];
        }
        if ($licenseKey === '') {
            return [
                'ok' => false,
                'errors' => [],
                'error' => 'Kein Lizenzschlüssel — Fehlermeldungen der Kundeninstanz nicht abrufbar.',
                'status' => 0,
            ];
        }

        $limit = max(1, min(KdvInstanceCriticalErrorService::MAX_STORED, $limit));
        $url = 'https://' . $domain . '/api/kdv/instance-critical-errors?limit=' . $limit;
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
                'errors' => [],
                'error' => $err,
                'status' => $status,
            ];
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['ok'])) {
            $msg = is_array($data) ? trim((string) ($data['error'] ?? '')) : '';
            return [
                'ok' => false,
                'errors' => [],
                'error' => $msg !== '' ? $msg : 'Ungültige Antwort der Kundeninstanz.',
                'status' => $status,
            ];
        }

        $list = is_array($data['errors'] ?? null) ? $data['errors'] : [];
        $errors = KdvInstanceCriticalErrorService::recentFromEntries(
            is_array($list) ? $list : [],
            $limit
        );

        return [
            'ok' => true,
            'errors' => $errors,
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
