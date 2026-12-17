<?php
declare(strict_types=1);

/**
 * Belegtabelle (CSV/xlsx) beim Installationsimport:
 * schreibt nur BM*-kompatibles Staging ({@see VoucherTableImportService::stageFromFile}),
 * nur Staging, keine Beleg-Entwürfe und kein Journal.
 *
 * PDF/XML-Weg bleibt {@see InstallVoucherImporter}.
 */
final class InstallVoucherTableImporter
{
    /** Settings-Key — dauerhafter Zeiger nach Install (Session allein reicht nicht). */
    public const PENDING_KEY = 'install_voucher_table_import_pending';

    /** Gleicher Session-Key wie CRM-Tabellenimport → gemeinsamer Store. */
    public static function sessionKey(): string
    {
        return VoucherTableImportStagingStore::SESSION_KEY;
    }

    public static function userMessageStaged(int $total, int $candidates, int $skipped): string
    {
        if ($total < 1) {
            return 'Belegtabelle gelesen — keine Datenzeilen zur Prüfung.';
        }

        return sprintf(
            'Belegtabelle zur Prüfung gespeichert: %d Zeile(n), davon %d als Vorschlag, %d vorerst übersprungen. '
            . 'Nach dem Login unter Buchhaltung → Belege prüfen und übernehmen — noch keine Belege angelegt.',
            $total,
            $candidates,
            $skipped
        );
    }

    /**
     * @return array{done: bool, progress: int, imported: int, skipped: int, errors: list<string>, message: string, next_offset?: int}
     */
    public static function importBatch(string $path, int $offset = -1): array
    {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return [
                'done' => true,
                'progress' => 100,
                'imported' => 0,
                'skipped' => 0,
                'errors' => ['Belegtabelle nicht gefunden.'],
                'message' => 'Belegtabelle nicht gefunden.',
                'next_offset' => max(-1, $offset),
            ];
        }

        $result = VoucherTableImportService::stageFromFile($path, [
            'session_key' => self::sessionKey(),
            'contacts' => [],
        ]);

        if (!$result['ok']) {
            $error = trim((string) ($result['error'] ?? 'Belegtabelle konnte nicht gelesen werden.'));
            self::updatePendingSettings([
                'status' => 'error',
                'filename' => (string) ($result['filename'] ?? basename($path)),
                'staging_token' => null,
                'summary' => is_array($result['summary'] ?? null) ? $result['summary'] : [
                    'total' => 0,
                    'candidates' => 0,
                    'skipped' => 0,
                    'gaps' => 0,
                    'duplicates' => 0,
                    'contact_hints' => 0,
                ],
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
                'next_offset' => max(-1, $offset),
            ];
        }

        $summary = is_array($result['summary'] ?? null) ? $result['summary'] : [];
        $total = (int) ($summary['total'] ?? 0);
        $candidates = (int) ($summary['candidates'] ?? 0);
        $skipped = (int) ($summary['skipped'] ?? 0);
        $message = self::userMessageStaged($total, $candidates, $skipped);
        $token = VoucherTableImportStagingStore::currentToken(self::sessionKey());

        self::updatePendingSettings([
            'status' => 'staged',
            'filename' => (string) ($result['filename'] ?? basename($path)),
            'staging_token' => $token,
            'summary' => $summary,
            'note' => $message,
            'errors' => [],
        ]);

        return [
            'done' => true,
            'progress' => 100,
            // „imported“ = Vorschläge in Staging (keine DB-Entwürfe)
            'imported' => $candidates,
            'skipped' => $skipped,
            'errors' => [],
            'message' => $message,
            'next_offset' => max(-1, $offset),
        ];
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
            // Offline/Selftest ohne Settings-Tabelle: Staging-Datei reicht.
        }
    }
}
