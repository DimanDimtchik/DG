<?php
declare(strict_types=1);

/**
 * Belege/Rechnungen beim Installationsimport:
 * Fortschritt/Pending-Settings bleiben install-spezifisch;
 * Datei → Entwurf + Anhang läuft über {@see VoucherDraftImportService} (BI7a).
 */
final class InstallVoucherImporter
{
    /** Settings-Key — nicht mit CRM-Pending vermischen. */
    public const PENDING_KEY = VoucherDraftImportService::PENDING_KEY_INSTALL;

    private const STAGING_PATH_NOTE = 'storage/install-import/vouchers';

    /**
     * @return array{done: bool, progress: int, imported: int, skipped: int, errors: list<string>, message: string, next_offset?: int}
     */
    public static function importBatch(string $stagingDir, int $offset = -1): array
    {
        $files = VoucherDraftImportService::listAllowedFiles($stagingDir);
        $pending = SettingsStore::get(self::PENDING_KEY, []);
        if (!is_array($pending)) {
            $pending = [];
        }

        $alreadyProcessed = (int) ($pending['processed'] ?? 0);
        $remaining = count($files);

        // Erster Lauf: Gesamtzahl festhalten
        if ($offset < 0 && $alreadyProcessed === 0) {
            $total = $remaining;
        } else {
            $total = max((int) ($pending['file_count'] ?? 0), $alreadyProcessed + $remaining);
        }

        if ($total === 0) {
            self::updatePendingSettings(0, 0, [], [], 'done', 'Keine Belegdateien hochgeladen.');

            return [
                'done' => true,
                'progress' => 100,
                'imported' => 0,
                'skipped' => 0,
                'errors' => [],
                'message' => 'Keine Belegdateien hochgeladen.',
                'next_offset' => max(-1, $offset),
            ];
        }

        if ($remaining === 0) {
            $ids = array_map('intval', is_array($pending['voucher_ids'] ?? null) ? $pending['voucher_ids'] : []);
            self::updatePendingSettings(
                $total,
                $alreadyProcessed,
                $ids,
                is_array($pending['errors'] ?? null) ? $pending['errors'] : [],
                'done',
                sprintf('%d Beleg-Entwürfe angelegt — bitte unter Belege prüfen.', count($ids))
            );

            return [
                'done' => true,
                'progress' => 100,
                'imported' => 0,
                'skipped' => 0,
                'errors' => [],
                'message' => sprintf('%d Beleg-Entwürfe angelegt — bitte unter Belege prüfen.', count($ids)),
                'next_offset' => $alreadyProcessed - 1,
            ];
        }

        $batch = VoucherDraftImportService::importBatchFromDir(
            $stagingDir,
            VoucherDraftImportService::SOURCE_INSTALL,
            null,
            VoucherDraftImportService::BATCH_SIZE,
            rtrim($stagingDir, '/\\') . '/failed'
        );

        $imported = (int) ($batch['imported'] ?? 0);
        $skipped = (int) ($batch['skipped'] ?? 0);
        $errors = is_array($batch['errors'] ?? null) ? $batch['errors'] : [];
        $voucherIds = array_map('intval', is_array($batch['voucher_ids'] ?? null) ? $batch['voucher_ids'] : []);

        $processed = $alreadyProcessed + $imported + $skipped;
        $allIds = array_values(array_unique(array_merge(
            array_map('intval', is_array($pending['voucher_ids'] ?? null) ? $pending['voucher_ids'] : []),
            $voucherIds
        )));
        $allErrors = array_merge(
            is_array($pending['errors'] ?? null) ? $pending['errors'] : [],
            $errors
        );

        $stillRemaining = count(VoucherDraftImportService::listAllowedFiles($stagingDir));
        $done = $stillRemaining === 0;
        $progress = $total > 0 ? (int) min(100, round(($processed / $total) * 100)) : 100;

        self::updatePendingSettings(
            $total,
            $processed,
            $allIds,
            array_values(array_slice($allErrors, -20)),
            $done ? ($allIds === [] && $allErrors !== [] ? 'partial' : 'done') : 'processing',
            $done
                ? sprintf('%d Beleg-Entwürfe angelegt — bitte unter Belege prüfen und vervollständigen.', count($allIds))
                : sprintf('Belege werden importiert (%d/%d) …', $processed, $total)
        );

        return [
            'done' => $done,
            'progress' => $progress,
            'imported' => $imported,
            'skipped' => $skipped,
            'errors' => $errors,
            'message' => $done
                ? sprintf('%d Beleg-Entwürfe angelegt — bitte unter Belege prüfen.', count($allIds))
                : sprintf('Belege %d von %d …', $processed, $total),
            'next_offset' => $processed - 1,
        ];
    }

    /**
     * @param list<int> $voucherIds
     * @param list<string> $errors
     */
    private static function updatePendingSettings(
        int $fileCount,
        int $processed,
        array $voucherIds,
        array $errors,
        string $status,
        string $note
    ): void {
        SettingsStore::set(self::PENDING_KEY, [
            'staged_at' => date('c'),
            'path' => self::STAGING_PATH_NOTE,
            'status' => $status,
            'file_count' => $fileCount,
            'processed' => $processed,
            'voucher_ids' => array_values(array_map('intval', $voucherIds)),
            'errors' => array_values($errors),
            'note' => $note,
        ]);
    }
}
