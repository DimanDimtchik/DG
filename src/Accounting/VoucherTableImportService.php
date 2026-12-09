<?php

declare(strict_types=1);

/**
 * BM3 — Beleg-Tabellenimport: CSV/xlsx → VoucherOposCsvParser → Staging (Review), ohne Entwürfe.
 *
 * Schreibt nur VoucherTableImportStagingStore. Keine Entwürfe, kein Journal, kein Kontakt-Anlegen.
 * Duplikat-/Kontakt-Hinweise wie BI8c (enrichPreviewRow); Datei-Duplikate zusätzlich markiert.
 */
final class VoucherTableImportService
{
    public const SOURCE = 'table_csv';

    public const STAGING_VERSION = 1;

    public const MAX_UPLOAD_BYTES = 10_485_760; // 10 MB

    /**
     * @return list<string>
     */
    public static function allowedExtensions(): array
    {
        return VoucherOposCsvImportService::allowedExtensions();
    }

    public static function acceptAttribute(): string
    {
        return VoucherOposCsvImportService::acceptAttribute();
    }

    public static function isAllowedFilename(string $filename): bool
    {
        return VoucherOposCsvImportService::isAllowedFilename($filename);
    }

    public static function sessionKey(): string
    {
        return VoucherTableImportStagingStore::SESSION_KEY;
    }

    /**
     * Datei einlesen → Staging bauen und speichern (kein Beleg in der Datenbank).
     *
     * @param array{
     *   treat_all_as_open?: bool,
     *   session_key?: string,
     *   contacts?: list<array<string, mixed>>
     * } $options
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   needs_treat_all_as_open: bool,
     *   filename: string,
     *   staging: array<string, mixed>|null,
     *   summary: array<string, int>
     * }
     */
    public static function stageFromFile(string $path, array $options = []): array
    {
        $filename = basename($path);
        $emptySummary = self::emptySummary();
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return [
                'ok' => false,
                'error' => 'Datei nicht lesbar.',
                'needs_treat_all_as_open' => false,
                'filename' => $filename,
                'staging' => null,
                'summary' => $emptySummary,
            ];
        }
        if (!self::isAllowedFilename($filename)) {
            return [
                'ok' => false,
                'error' => 'Nur CSV oder Excel (.xlsx) erlaubt.',
                'needs_treat_all_as_open' => false,
                'filename' => $filename,
                'staging' => null,
                'summary' => $emptySummary,
            ];
        }

        $size = filesize($path);
        if ($size === false || $size <= 0 || $size > self::MAX_UPLOAD_BYTES) {
            return [
                'ok' => false,
                'error' => 'Datei zu groß oder leer (max. 10 MB).',
                'needs_treat_all_as_open' => false,
                'filename' => $filename,
                'staging' => null,
                'summary' => $emptySummary,
            ];
        }

        $treatAll = !empty($options['treat_all_as_open']);
        $parsed = VoucherOposCsvParser::parseFile($path, ['treat_all_as_open' => $treatAll]);
        $needsTreat = !$parsed['ok']
            && is_string($parsed['error'])
            && str_contains($parsed['error'], 'Status-Spalte fehlt');

        if (!$parsed['ok']) {
            return [
                'ok' => false,
                'error' => $parsed['error'],
                'needs_treat_all_as_open' => $needsTreat,
                'filename' => $parsed['filename'] !== '' ? $parsed['filename'] : $filename,
                'staging' => null,
                'summary' => $emptySummary,
            ];
        }

        $contacts = $options['contacts'] ?? null;
        if (!is_array($contacts)) {
            $contacts = self::loadContactsForMatch();
        }

        $rows = [];
        foreach ($parsed['rows'] as $row) {
            $rows[] = VoucherOposCsvImportService::enrichPreviewRow($row, $contacts, $filename);
        }
        $rows = self::markInFileDuplicates($rows);

        $summary = self::summarizeRows($rows, $parsed['stats']);
        $staging = [
            'version' => self::STAGING_VERSION,
            'source' => self::SOURCE,
            'source_label' => VoucherOposCsvParser::SOURCE_LABEL,
            'filename' => $parsed['filename'] !== '' ? $parsed['filename'] : $filename,
            'created_at' => date('c'),
            'options' => [
                'treat_all_as_open' => $treatAll,
            ],
            'has_status_column' => (bool) $parsed['has_status_column'],
            'column_map' => $parsed['column_map'],
            'rows' => $rows,
            'summary' => $summary,
        ];

        $sessionKey = trim((string) ($options['session_key'] ?? ''));
        if ($sessionKey === '') {
            $sessionKey = self::sessionKey();
        }
        VoucherTableImportStagingStore::store($sessionKey, $staging);

        return [
            'ok' => true,
            'error' => null,
            'needs_treat_all_as_open' => false,
            'filename' => (string) $staging['filename'],
            'staging' => $staging,
            'summary' => $summary,
        ];
    }

    /**
     * Upload-Hilfe: Datei nach temp speichern, dann stageFromFile (ohne Belege anzulegen).
     *
     * @param array<string, mixed> $fileGroup einzelnes $_FILES-Feld
     * @param array{treat_all_as_open?: bool, session_key?: string} $options
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   needs_treat_all_as_open: bool,
     *   filename: string|null,
     *   staging: array<string, mixed>|null,
     *   summary: array<string, int>
     * }
     */
    public static function stageFromUpload(array $fileGroup, array $options = []): array
    {
        $staged = VoucherOposCsvImportService::stageUploadedFile($fileGroup);
        if (!$staged['ok'] || $staged['path'] === null) {
            return [
                'ok' => false,
                'error' => $staged['error'] ?? 'Upload fehlgeschlagen.',
                'needs_treat_all_as_open' => false,
                'filename' => $staged['filename'],
                'staging' => null,
                'summary' => self::emptySummary(),
            ];
        }

        try {
            return self::stageFromFile((string) $staged['path'], $options);
        } finally {
            $path = (string) $staged['path'];
            if ($path !== '' && is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Doppelte Belegnummer+Richtung innerhalb der Datei markieren (ohne DB).
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function markInFileDuplicates(array $rows): array
    {
        /** @var array<string, list<int>> $index */
        $index = [];
        foreach ($rows as $i => $row) {
            if (empty($row['import_candidate'])) {
                continue;
            }
            $invoice = trim((string) ($row['invoice_number'] ?? ''));
            $type = (string) ($row['voucher_type'] ?? '');
            if ($invoice === '' || ($type !== 'income' && $type !== 'expense')) {
                continue;
            }
            $key = $type . "\0" . mb_strtolower($invoice);
            $index[$key][] = $i;
        }

        foreach ($index as $indexes) {
            if (count($indexes) < 2) {
                continue;
            }
            $lines = [];
            foreach ($indexes as $i) {
                $lines[] = (int) ($rows[$i]['line'] ?? 0);
            }
            foreach ($indexes as $i) {
                $rows[$i]['duplicate_in_file'] = true;
                $rows[$i]['duplicate_file_lines'] = $lines;
                $hint = 'Belegnummer mehrfach in der Datei (Zeilen '
                    . implode(', ', array_map('strval', $lines)) . ').';
                $hints = is_array($rows[$i]['hints'] ?? null) ? $rows[$i]['hints'] : [];
                if (!in_array($hint, $hints, true)) {
                    $hints[] = $hint;
                }
                $rows[$i]['hints'] = $hints;
                if (empty($rows[$i]['create_block_reason'])) {
                    $rows[$i]['create_block_reason'] = 'Belegnummer doppelt in Datei';
                }
                $rows[$i]['can_create'] = false;
            }
        }

        foreach ($rows as $i => $row) {
            if (!array_key_exists('duplicate_in_file', $row)) {
                $rows[$i]['duplicate_in_file'] = false;
                $rows[$i]['duplicate_file_lines'] = [];
            }
        }

        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array{total?: int, candidates?: int, skipped?: int, gaps?: int} $parserStats
     * @return array{
     *   total: int,
     *   candidates: int,
     *   skipped: int,
     *   gaps: int,
     *   duplicates: int,
     *   contact_hints: int
     * }
     */
    public static function summarizeRows(array $rows, array $parserStats = []): array
    {
        $total = (int) ($parserStats['total'] ?? count($rows));
        $candidates = 0;
        $skipped = 0;
        $gaps = 0;
        $duplicates = 0;
        $contactHints = 0;

        foreach ($rows as $row) {
            if (!empty($row['import_candidate'])) {
                $candidates++;
                if (($row['gaps'] ?? []) !== []) {
                    $gaps++;
                }
                $dupDb = (int) ($row['duplicate_voucher_id'] ?? 0) > 0;
                $dupFile = !empty($row['duplicate_in_file']);
                if ($dupDb || $dupFile) {
                    $duplicates++;
                }
                $ambiguous = !empty($row['contact_match_ambiguous']);
                $hint = trim((string) ($row['contact_match_hint'] ?? ''));
                $noMatch = $hint === VoucherContactMatchService::HINT_EMPTY
                    || ($hint !== '' && empty($row['contact_match']));
                if ($ambiguous || $noMatch) {
                    $contactHints++;
                }
            } else {
                $skipped++;
            }
        }

        return [
            'total' => $total,
            'candidates' => $candidates,
            'skipped' => $skipped,
            'gaps' => $gaps,
            'duplicates' => $duplicates,
            'contact_hints' => $contactHints,
        ];
    }

    /**
     * @return array{
     *   total: int,
     *   candidates: int,
     *   skipped: int,
     *   gaps: int,
     *   duplicates: int,
     *   contact_hints: int
     * }
     */
    private static function emptySummary(): array
    {
        return [
            'total' => 0,
            'candidates' => 0,
            'skipped' => 0,
            'gaps' => 0,
            'duplicates' => 0,
            'contact_hints' => 0,
        ];
    }

    /**
     * Offline-/CLI-sicher: false wenn Config/Bootstrap fehlt (kein Fatal).
     */
    private static function databaseReady(): bool
    {
        try {
            return Database::isConfigured();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function loadContactsForMatch(): array
    {
        if (!self::databaseReady()) {
            return [];
        }

        $stmt = Database::pdo()->query(
            'SELECT id, company_name, display_name, first_name, last_name, vat_id, supplier_number
             FROM dg_contacts
             ORDER BY id ASC'
        );

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        return $rows;
    }
}
