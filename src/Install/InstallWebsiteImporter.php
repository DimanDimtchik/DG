<?php

declare(strict_types=1);

/**
 * Website-Import beim Install: ZIP und/oder Start-URL → Staging (kein Publish).
 *
 * @see WebsiteImportStagingService
 */
final class InstallWebsiteImporter
{
    public const PENDING_KEY = 'install_website_import_pending';

    public static function sessionKey(): string
    {
        return WebsiteImportStagingStore::SESSION_KEY;
    }

    public static function userMessageStaged(int $pages, int $assets): string
    {
        if ($pages < 1) {
            return 'Website-Import gelesen — keine Seiten-Vorschläge.';
        }

        $assetPart = $assets > 0
            ? sprintf(', %d Bild(er)/Asset(s)', $assets)
            : '';

        return sprintf(
            'Website-Import zur Prüfung gespeichert: %d Seiten-Vorschlag%s%s. '
            . 'Nach dem Login unter Import-Freigabe prüfen — noch keine Seiten veröffentlicht, Wartungsmodus bleibt unverändert.',
            $pages,
            $pages === 1 ? '' : 'e',
            $assetPart
        );
    }

    /**
     * @param array<string, mixed> $job
     * @return array{done: bool, progress: int, imported: int, skipped: int, errors: list<string>, message: string, next_offset?: int}
     */
    public static function importFromJob(array $job, string $path): array
    {
        $startUrl = trim((string) ($job['start_url'] ?? ''));
        $zipPath = ($path !== '' && is_file($path)) ? $path : null;
        if ($zipPath === null && $startUrl === '') {
            return [
                'done' => true,
                'progress' => 100,
                'imported' => 0,
                'skipped' => 0,
                'errors' => ['Website-Import: ZIP oder Start-URL fehlt.'],
                'message' => 'Website-Import: ZIP oder Start-URL fehlt.',
                'next_offset' => -1,
            ];
        }

        $result = WebsiteImportStagingService::stageFromZipAndUrl($zipPath, $startUrl !== '' ? $startUrl : null, [
            'session_key' => self::sessionKey(),
        ]);

        if (!$result['ok']) {
            $error = trim((string) ($result['error'] ?? 'Website-Import fehlgeschlagen.'));
            self::updatePendingSettings([
                'status' => 'error',
                'filename' => (string) ($result['filename'] ?? ''),
                'staging_token' => null,
                'summary' => is_array($result['summary'] ?? null) ? $result['summary'] : [],
                'note' => $error,
                'errors' => [$error],
            ]);

            return [
                'done' => true,
                'progress' => 100,
                'imported' => 0,
                'skipped' => 0,
                'errors' => [$error],
                'message' => $error,
                'next_offset' => -1,
            ];
        }

        $summary = is_array($result['summary'] ?? null) ? $result['summary'] : [];
        $pages = (int) ($summary['pages'] ?? 0);
        $assets = (int) ($summary['assets'] ?? 0);
        $message = self::userMessageStaged($pages, $assets);
        $token = WebsiteImportStagingStore::currentToken(self::sessionKey());

        self::updatePendingSettings([
            'status' => 'staged',
            'filename' => (string) ($result['filename'] ?? ''),
            'staging_token' => $token,
            'summary' => $summary,
            'note' => $message,
            'errors' => [],
        ]);

        return [
            'done' => true,
            'progress' => 100,
            'imported' => $pages,
            'skipped' => 0,
            'errors' => [],
            'message' => $message,
            'next_offset' => -1,
        ];
    }

    /**
     * @return array{
     *   status: string,
     *   filename: string,
     *   staging_token: ?string,
     *   summary: array<string, mixed>,
     *   note: string
     * }|null
     */
    public static function loadPending(): ?array
    {
        try {
            if (!class_exists('Database') || !Database::isConfigured() || !class_exists('SettingsStore')) {
                return null;
            }
            $raw = SettingsStore::get(self::PENDING_KEY, null);
        } catch (Throwable) {
            return null;
        }
        if (!is_array($raw)) {
            return null;
        }
        $status = trim((string) ($raw['status'] ?? ''));
        if ($status !== 'staged' && $status !== 'error') {
            return null;
        }

        return [
            'status' => $status,
            'filename' => (string) ($raw['filename'] ?? ''),
            'staging_token' => isset($raw['staging_token']) && is_string($raw['staging_token'])
                ? $raw['staging_token']
                : null,
            'summary' => is_array($raw['summary'] ?? null) ? $raw['summary'] : [],
            'note' => (string) ($raw['note'] ?? ''),
        ];
    }

    public static function clearPending(): void
    {
        try {
            if (!class_exists('Database') || !Database::isConfigured() || !class_exists('SettingsStore')) {
                return;
            }
            SettingsStore::set(self::PENDING_KEY, [
                'status' => 'cleared',
                'cleared_at' => date('c'),
            ]);
        } catch (Throwable) {
            // Offline/Selftest
        }
    }

    public static function ensureSessionFromPending(): bool
    {
        $pending = self::loadPending();
        if ($pending === null) {
            return false;
        }
        $token = $pending['staging_token'];
        if ($token === null || $token === '') {
            self::clearPending();

            return false;
        }
        $key = self::sessionKey();
        $current = WebsiteImportStagingStore::currentToken($key);
        if ($current === $token && WebsiteImportStagingStore::hasFile($key)) {
            return true;
        }
        if (!WebsiteImportStagingStore::adoptToken($key, $token)) {
            self::clearPending();

            return false;
        }

        return true;
    }

    /**
     * @param array{
     *   status: string,
     *   filename: string,
     *   staging_token: ?string,
     *   summary: array<string, mixed>,
     *   note: string,
     *   errors: list<string>
     * } $payload
     */
    private static function updatePendingSettings(array $payload): void
    {
        try {
            if (!class_exists('Database') || !Database::isConfigured()) {
                return;
            }
            SettingsStore::set(self::PENDING_KEY, [
                'staged_at' => date('c'),
                'status' => (string) ($payload['status'] ?? 'staged'),
                'filename' => (string) ($payload['filename'] ?? ''),
                'staging_token' => $payload['staging_token'] ?? null,
                'session_key' => self::sessionKey(),
                'summary' => is_array($payload['summary'] ?? null) ? $payload['summary'] : [],
                'note' => (string) ($payload['note'] ?? ''),
                'errors' => array_values(array_map('strval', $payload['errors'] ?? [])),
            ]);
        } catch (Throwable) {
            // Offline/Selftest
        }
    }
}
