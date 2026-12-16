<?php
declare(strict_types=1);

/**
 * Kundeninstanz-API: IP-Fehlversuche (LoginThrottle) lesen und zurücksetzen.
 *
 * GET  /api/kdv/instance-login-attempts
 * POST /api/kdv/instance-login-attempts/clear
 * Authorization: Bearer &lt;Lizenzschlüssel der Instanz&gt;
 *
 * Keine User-Konto-Sperre — nur IP-Throttle (`dg_login_attempts`).
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB11
 */
final class KdvInstanceLoginAttemptsApi
{
    /**
     * @return never
     */
    public static function handle(string $path): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $token = self::bearerToken();
        $licenseKey = class_exists('LicenseGuard') ? LicenseGuard::licenseKey() : '';
        if ($licenseKey === '' || $token === '' || !hash_equals($licenseKey, $token)) {
            self::respond(401, ['ok' => false, 'error' => 'Ungültiger Zugriffsschlüssel.']);
        }

        if ($path === '/api/kdv/instance-login-attempts') {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
                self::respond(405, ['ok' => false, 'error' => 'Nur GET erlaubt.']);
            }
            $limit = (int) ($_GET['limit'] ?? 50);
            $attempts = LoginThrottle::listIpSummaries($limit);
            self::respond(200, [
                'ok' => true,
                'attempts' => $attempts,
            ]);
        }

        if ($path === '/api/kdv/instance-login-attempts/clear') {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                self::respond(405, ['ok' => false, 'error' => 'Nur POST erlaubt.']);
            }
            $body = self::jsonBody();
            $ip = trim((string) ($body['ip'] ?? $_POST['ip'] ?? ''));
            $deleted = LoginThrottle::clearFailures($ip !== '' ? $ip : null);
            self::respond(200, [
                'ok' => true,
                'deleted' => $deleted,
                'attempts' => LoginThrottle::listIpSummaries(50),
            ]);
        }

        self::respond(404, ['ok' => false, 'error' => 'Unbekannter Endpunkt.']);
    }

    /**
     * @return array<string, mixed>
     */
    private static function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $data = json_decode($raw, true);

        return is_array($data) ? $data : [];
    }

    private static function bearerToken(): string
    {
        $authHeader = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
            return trim($m[1]);
        }

        return trim((string) ($_GET['license_key'] ?? ''));
    }

    /**
     * @param array<string, mixed> $payload
     * @return never
     */
    private static function respond(int $status, array $payload): void
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
