<?php
declare(strict_types=1);

/**
 * Lesende API: fehlende Pflichtnachweise der Kundeninstanz.
 *
 * GET /api/kdv/instance-proof-gaps
 * Authorization: Bearer &lt;Lizenzschlüssel der Instanz&gt;
 *
 * Kein Upload, kein Write in Settings/DB.
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB5
 */
final class KdvInstanceProofGapsApi
{
    /**
     * @return never
     */
    public static function handle(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            self::respond(405, ['ok' => false, 'error' => 'Nur GET erlaubt.']);
        }

        $token = self::bearerToken();
        $licenseKey = class_exists('LicenseGuard') ? LicenseGuard::licenseKey() : '';
        if ($licenseKey === '' || $token === '' || !hash_equals($licenseKey, $token)) {
            self::respond(401, ['ok' => false, 'error' => 'Ungültiger Zugriffsschlüssel.']);
        }

        if (!Database::isConfigured()) {
            self::respond(503, ['ok' => false, 'error' => 'Instanz ohne Datenbank.']);
        }

        $gaps = KdvInstanceProofGapService::gapsFromLocalSettings();
        self::respond(200, [
            'ok' => true,
            'gaps' => $gaps,
        ]);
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
