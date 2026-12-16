<?php
declare(strict_types=1);

/**
 * Betreiber-Client: HTTP-Erreichbarkeit der Kundeninstanz (Login-URL).
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB6
 */
final class KdvInstanceReachabilityClient
{
    /** @var callable|null fn(string $url): array{ok:bool,status:int,error?:string} */
    private static $httpForTests = null;

    public static function useHttpForTests(?callable $fn): void
    {
        self::$httpForTests = $fn;
    }

    /**
     * @param array<string, mixed> $customer Zeile aus dg_kdv_customers
     * @return array{
     *   ok: bool,
     *   reachable: bool,
     *   label: string,
     *   login_url: string,
     *   status: int,
     *   error: string|null
     * }
     */
    public static function checkForCustomer(array $customer): array
    {
        $domain = class_exists('KdvKundeSubdomain')
            ? KdvKundeSubdomain::normalizeHostname((string) ($customer['domain'] ?? ''))
            : strtolower(trim((string) ($customer['domain'] ?? '')));

        if ($domain === '') {
            return [
                'ok' => false,
                'reachable' => false,
                'label' => 'Nicht erreichbar',
                'login_url' => '',
                'status' => 0,
                'error' => 'Keine Domain hinterlegt — Erreichbarkeit nicht prüfbar.',
            ];
        }

        $loginUrl = 'https://' . $domain . '/login';
        $http = self::$httpForTests !== null
            ? (self::$httpForTests)($loginUrl)
            : self::httpProbe($loginUrl);

        $status = (int) ($http['status'] ?? 0);
        $reachable = !empty($http['ok']) && $status >= 200 && $status < 400;

        return [
            'ok' => true,
            'reachable' => $reachable,
            'label' => $reachable ? 'Erreichbar' : 'Nicht erreichbar',
            'login_url' => $loginUrl,
            'status' => $status,
            'error' => $reachable
                ? null
                : (trim((string) ($http['error'] ?? '')) !== ''
                    ? trim((string) $http['error'])
                    : ($status > 0 ? ('HTTP ' . $status) : 'Kundeninstanz nicht erreichbar.')),
        ];
    }

    /**
     * @return array{ok: bool, status: int, error?: string}
     */
    private static function httpProbe(string $url): array
    {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "Accept: text/html\r\n",
                'timeout' => 8,
                'ignore_errors' => true,
                'follow_location' => 0,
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
        if ($raw === false && $status === 0) {
            return ['ok' => false, 'status' => 0, 'error' => 'Kundeninstanz nicht erreichbar.'];
        }
        if ($status === 0) {
            $status = 200;
        }

        $ok = $status >= 200 && $status < 400;

        return [
            'ok' => $ok,
            'status' => $status,
            'error' => $ok ? null : ('HTTP ' . $status),
        ];
    }
}
