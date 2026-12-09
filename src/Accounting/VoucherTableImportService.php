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

    /** Pflichtfelder der Lücken-Prüfliste (ohne Kontakt — eigener Review). */
    public const PFLICHT_GAP_KEYS = [
        'invoice_number',
        'voucher_date',
        'gross_amount',
        'document_type',
    ];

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
     * Prüfliste Pflichtlücken: Belegnummer, Datum, Betrag, Belegart.
     *
     * @return list<array{
     *   line: int,
     *   gaps: list<string>,
     *   invoice_number: string|null,
     *   voucher_date: string|null,
     *   gross_amount: float|null,
     *   voucher_type: string|null,
     *   contact_name: string|null,
     *   import_candidate: bool
     * }>
     */
    public static function gapReviewRows(?array $staging): array
    {
        if ($staging === null || !is_array($staging['rows'] ?? null)) {
            return [];
        }

        $out = [];
        foreach ($staging['rows'] as $row) {
            if (!is_array($row) || !empty($row['user_skipped'])) {
                continue;
            }
            $pflicht = self::pflichtGapsOfRow($row);
            if ($pflicht === []) {
                continue;
            }
            $out[] = [
                'line' => (int) ($row['line'] ?? 0),
                'gaps' => $pflicht,
                'invoice_number' => isset($row['invoice_number']) && $row['invoice_number'] !== null && $row['invoice_number'] !== ''
                    ? (string) $row['invoice_number']
                    : null,
                'voucher_date' => isset($row['voucher_date']) && is_string($row['voucher_date']) && $row['voucher_date'] !== ''
                    ? $row['voucher_date']
                    : null,
                'gross_amount' => is_numeric($row['gross_amount'] ?? null)
                    ? round((float) $row['gross_amount'], 2)
                    : null,
                'voucher_type' => (($row['voucher_type'] ?? null) === 'income' || ($row['voucher_type'] ?? null) === 'expense')
                    ? (string) $row['voucher_type']
                    : null,
                'contact_name' => isset($row['contact_name']) && $row['contact_name'] !== null && trim((string) $row['contact_name']) !== ''
                    ? trim((string) $row['contact_name'])
                    : null,
                'import_candidate' => !empty($row['import_candidate']),
            ];
        }

        return $out;
    }

    /**
     * Korrekturen / Überspringen aus POST auf Staging anwenden und speichern.
     *
     * @param array<string, mixed> $staging
     * @param array<int|string, array<string, mixed>> $postedRows gap_row[line] => fields
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   saved: int,
     *   skipped: int,
     *   staging: array<string, mixed>|null
     * }
     */
    public static function applyGapActions(
        array $staging,
        array $postedRows,
        ?string $sessionKey = null
    ): array {
        if (!is_array($staging['rows'] ?? null)) {
            return [
                'ok' => false,
                'error' => 'Keine Prüfliste geladen.',
                'saved' => 0,
                'skipped' => 0,
                'staging' => null,
            ];
        }

        $byLine = [];
        foreach ($staging['rows'] as $idx => $row) {
            if (!is_array($row)) {
                continue;
            }
            $line = (int) ($row['line'] ?? 0);
            if ($line > 0) {
                $byLine[$line] = $idx;
            }
        }

        $saved = 0;
        $skipped = 0;
        $touched = 0;

        foreach ($postedRows as $lineKey => $posted) {
            if (!is_array($posted)) {
                continue;
            }
            $line = (int) $lineKey;
            if ($line < 1 || !isset($byLine[$line])) {
                continue;
            }
            $idx = $byLine[$line];
            $row = $staging['rows'][$idx];
            if (!is_array($row) || self::pflichtGapsOfRow($row) === []) {
                continue;
            }

            $action = trim((string) ($posted['action'] ?? ''));
            if ($action === 'skip') {
                $row['user_skipped'] = true;
                $row['import_candidate'] = false;
                $row['skip_reason'] = 'Vom Nutzer übersprungen';
                $row['gaps'] = [];
                $row['can_create'] = false;
                $row['create_block_reason'] = 'Vom Nutzer übersprungen';
                $staging['rows'][$idx] = $row;
                $skipped++;
                $touched++;
                continue;
            }
            if ($action !== 'save') {
                continue;
            }

            $pflicht = self::pflichtGapsOfRow($row);
            if (in_array('invoice_number', $pflicht, true) || array_key_exists('invoice_number', $posted)) {
                $invoice = trim((string) ($posted['invoice_number'] ?? $row['invoice_number'] ?? ''));
                $row['invoice_number'] = $invoice !== '' ? $invoice : null;
                if (is_array($row['raw'] ?? null)) {
                    $row['raw']['invoice_number'] = $invoice;
                }
            }
            if (in_array('voucher_date', $pflicht, true) || array_key_exists('voucher_date', $posted)) {
                $rawDate = trim((string) ($posted['voucher_date'] ?? $row['voucher_date'] ?? ''));
                $parsedDate = $rawDate !== '' ? VoucherOposCsvParser::parseDate($rawDate) : null;
                $row['voucher_date'] = $parsedDate;
                if (is_array($row['raw'] ?? null)) {
                    $row['raw']['voucher_date'] = $rawDate;
                }
            }
            if (in_array('gross_amount', $pflicht, true) || array_key_exists('gross_amount', $posted)) {
                $rawGross = trim((string) ($posted['gross_amount'] ?? ''));
                if ($rawGross === '' && isset($row['gross_amount']) && is_numeric($row['gross_amount'])) {
                    $row['gross_amount'] = round((float) $row['gross_amount'], 2);
                } else {
                    $row['gross_amount'] = $rawGross !== ''
                        ? VoucherOposCsvParser::parseAmount($rawGross)
                        : null;
                }
                if (is_array($row['raw'] ?? null)) {
                    $row['raw']['gross_amount'] = $rawGross !== ''
                        ? $rawGross
                        : (string) ($row['raw']['gross_amount'] ?? '');
                }
            }
            if (in_array('document_type', $pflicht, true) || array_key_exists('voucher_type', $posted)) {
                $type = trim((string) ($posted['voucher_type'] ?? $row['voucher_type'] ?? ''));
                if ($type !== 'income' && $type !== 'expense') {
                    $mapped = VoucherOposCsvParser::mapDirection($type);
                    $type = $mapped ?? '';
                }
                $row['voucher_type'] = ($type === 'income' || $type === 'expense') ? $type : null;
                if (is_array($row['raw'] ?? null)) {
                    $row['raw']['document_type'] = $row['voucher_type'] === 'income'
                        ? 'Ausgangsrechnung'
                        : ($row['voucher_type'] === 'expense' ? 'Eingangsrechnung' : '');
                }
            }

            $row = self::refreshRowAfterGapEdit($row);
            $staging['rows'][$idx] = $row;
            $saved++;
            $touched++;
        }

        if ($touched === 0) {
            return [
                'ok' => false,
                'error' => 'Bitte mindestens eine Zeile korrigieren oder überspringen.',
                'saved' => 0,
                'skipped' => 0,
                'staging' => $staging,
            ];
        }

        // Datei-Duplikate nach Nummern-Korrektur neu bewerten
        $staging['rows'] = self::markInFileDuplicates($staging['rows']);
        $staging['summary'] = self::summarizeRows(
            $staging['rows'],
            ['total' => (int) ($staging['summary']['total'] ?? count($staging['rows']))]
        );

        $key = trim((string) ($sessionKey ?? ''));
        if ($key === '') {
            $key = self::sessionKey();
        }
        VoucherTableImportStagingStore::store($key, $staging);

        return [
            'ok' => true,
            'error' => null,
            'saved' => $saved,
            'skipped' => $skipped,
            'staging' => $staging,
        ];
    }

    /**
     * POST-Payload `gap_row` einlesen.
     *
     * @param array<string, mixed> $posted
     * @return array<int, array<string, mixed>>
     */
    public static function gapActionsFromPost(array $posted): array
    {
        $raw = $posted['gap_row'] ?? null;
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $line => $fields) {
            if (!is_array($fields)) {
                continue;
            }
            $out[(int) $line] = $fields;
        }

        return $out;
    }

    /**
     * Prüfliste Belegnummer-Konflikt: Nummer+Richtung in DB oder doppelt in Datei.
     *
     * @return list<array{
     *   line: int,
     *   kind: 'db'|'file'|'both',
     *   invoice_number: string,
     *   voucher_type: string,
     *   duplicate_voucher_id: int|null,
     *   duplicate_file_lines: list<int>,
     *   contact_name: string|null,
     *   voucher_date: string|null,
     *   gross_amount: float|null
     * }>
     */
    public static function numberConflictReviewRows(?array $staging): array
    {
        if ($staging === null || !is_array($staging['rows'] ?? null)) {
            return [];
        }

        $out = [];
        foreach ($staging['rows'] as $row) {
            if (!is_array($row) || !empty($row['user_skipped'])) {
                continue;
            }
            if (empty($row['import_candidate'])) {
                continue;
            }
            if (!empty($row['duplicate_force_create'])) {
                continue;
            }
            $dupDb = (int) ($row['duplicate_voucher_id'] ?? 0) > 0;
            $dupFile = !empty($row['duplicate_in_file']);
            if (!$dupDb && !$dupFile) {
                continue;
            }

            $invoice = trim((string) ($row['invoice_number'] ?? ''));
            if ($invoice === '') {
                continue;
            }
            $type = (string) ($row['voucher_type'] ?? '');
            if ($type !== 'income' && $type !== 'expense') {
                continue;
            }

            $kind = 'file';
            if ($dupDb && $dupFile) {
                $kind = 'both';
            } elseif ($dupDb) {
                $kind = 'db';
            }

            $fileLines = is_array($row['duplicate_file_lines'] ?? null)
                ? array_values(array_map('intval', $row['duplicate_file_lines']))
                : [];

            $out[] = [
                'line' => (int) ($row['line'] ?? 0),
                'kind' => $kind,
                'invoice_number' => $invoice,
                'voucher_type' => $type,
                'duplicate_voucher_id' => $dupDb ? (int) $row['duplicate_voucher_id'] : null,
                'duplicate_file_lines' => $fileLines,
                'contact_name' => isset($row['contact_name']) && $row['contact_name'] !== null && trim((string) $row['contact_name']) !== ''
                    ? trim((string) $row['contact_name'])
                    : null,
                'voucher_date' => isset($row['voucher_date']) && is_string($row['voucher_date']) && $row['voucher_date'] !== ''
                    ? $row['voucher_date']
                    : null,
                'gross_amount' => is_numeric($row['gross_amount'] ?? null)
                    ? round((float) $row['gross_amount'], 2)
                    : null,
            ];
        }

        return $out;
    }

    /**
     * Konflikt-Aktionen: überspringen / Nummer ändern / bewusst trotzdem Entwurf.
     *
     * @param array<string, mixed> $staging
     * @param array<int|string, array<string, mixed>> $postedRows conflict_row[line] => fields
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   remapped: int,
     *   forced: int,
     *   skipped: int,
     *   staging: array<string, mixed>|null
     * }
     */
    public static function applyNumberConflictActions(
        array $staging,
        array $postedRows,
        ?string $sessionKey = null
    ): array {
        if (!is_array($staging['rows'] ?? null)) {
            return [
                'ok' => false,
                'error' => 'Keine Prüfliste geladen.',
                'remapped' => 0,
                'forced' => 0,
                'skipped' => 0,
                'staging' => null,
            ];
        }

        $openLines = [];
        foreach (self::numberConflictReviewRows($staging) as $conflict) {
            $openLines[(int) ($conflict['line'] ?? 0)] = true;
        }

        $byLine = [];
        foreach ($staging['rows'] as $idx => $row) {
            if (!is_array($row)) {
                continue;
            }
            $line = (int) ($row['line'] ?? 0);
            if ($line > 0) {
                $byLine[$line] = $idx;
            }
        }

        $remapped = 0;
        $forced = 0;
        $skipped = 0;
        $touched = 0;

        foreach ($postedRows as $lineKey => $posted) {
            if (!is_array($posted)) {
                continue;
            }
            $line = (int) $lineKey;
            if ($line < 1 || !isset($byLine[$line]) || empty($openLines[$line])) {
                continue;
            }
            $idx = $byLine[$line];
            $row = $staging['rows'][$idx];
            if (!is_array($row)) {
                continue;
            }

            $action = trim((string) ($posted['action'] ?? ''));
            if ($action === 'skip') {
                $row['user_skipped'] = true;
                $row['import_candidate'] = false;
                $row['skip_reason'] = 'Vom Nutzer übersprungen';
                $row['gaps'] = [];
                $row['can_create'] = false;
                $row['create_block_reason'] = 'Vom Nutzer übersprungen';
                $row['duplicate_force_create'] = false;
                $staging['rows'][$idx] = $row;
                $skipped++;
                $touched++;
                continue;
            }

            if ($action === 'force') {
                $row['duplicate_force_create'] = true;
                $row = self::refreshRowAfterGapEdit($row);
                $staging['rows'][$idx] = $row;
                $forced++;
                $touched++;
                continue;
            }

            if ($action !== 'remap') {
                continue;
            }

            $newInvoice = trim((string) ($posted['invoice_number'] ?? ''));
            if ($newInvoice === '') {
                return [
                    'ok' => false,
                    'error' => 'Neue Belegnummer für Zeile ' . $line . ' fehlt.',
                    'remapped' => $remapped,
                    'forced' => $forced,
                    'skipped' => $skipped,
                    'staging' => $staging,
                ];
            }

            $oldInvoice = trim((string) ($row['invoice_number'] ?? ''));
            if (mb_strtolower($newInvoice) === mb_strtolower($oldInvoice)) {
                return [
                    'ok' => false,
                    'error' => 'Neue Belegnummer für Zeile ' . $line . ' muss sich von der bisherigen unterscheiden.',
                    'remapped' => $remapped,
                    'forced' => $forced,
                    'skipped' => $skipped,
                    'staging' => $staging,
                ];
            }

            $row['invoice_number'] = $newInvoice;
            if (is_array($row['raw'] ?? null)) {
                $row['raw']['invoice_number'] = $newInvoice;
            }
            $row['duplicate_force_create'] = false;
            $row['duplicate_voucher_id'] = self::lookupDuplicateVoucherId(
                $newInvoice,
                (string) ($row['voucher_type'] ?? '')
            );
            $staging['rows'][$idx] = $row;
            $remapped++;
            $touched++;
        }

        if ($touched === 0) {
            return [
                'ok' => false,
                'error' => 'Bitte mindestens einen Nummernkonflikt entscheiden.',
                'remapped' => 0,
                'forced' => 0,
                'skipped' => 0,
                'staging' => $staging,
            ];
        }

        $staging['rows'] = self::markInFileDuplicates($staging['rows']);
        foreach ($staging['rows'] as $i => $row) {
            if (!is_array($row) || empty($row['import_candidate']) || !empty($row['user_skipped'])) {
                continue;
            }
            $staging['rows'][$i] = self::refreshRowAfterGapEdit($row);
        }

        $staging['summary'] = self::summarizeRows(
            $staging['rows'],
            ['total' => (int) ($staging['summary']['total'] ?? count($staging['rows']))]
        );

        $key = trim((string) ($sessionKey ?? ''));
        if ($key === '') {
            $key = self::sessionKey();
        }
        VoucherTableImportStagingStore::store($key, $staging);

        return [
            'ok' => true,
            'error' => null,
            'remapped' => $remapped,
            'forced' => $forced,
            'skipped' => $skipped,
            'staging' => $staging,
        ];
    }

    /**
     * POST-Payload `conflict_row` einlesen.
     *
     * @param array<string, mixed> $posted
     * @return array<int, array<string, mixed>>
     */
    public static function numberConflictActionsFromPost(array $posted): array
    {
        $raw = $posted['conflict_row'] ?? null;
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $line => $fields) {
            if (!is_array($fields)) {
                continue;
            }
            $out[(int) $line] = $fields;
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    public static function pflichtGapsOfRow(array $row): array
    {
        $gaps = is_array($row['gaps'] ?? null) ? $row['gaps'] : [];
        $pflicht = [];
        foreach (self::PFLICHT_GAP_KEYS as $key) {
            if (in_array($key, $gaps, true)) {
                $pflicht[] = $key;
            }
        }

        return $pflicht;
    }

    /**
     * DB-Duplikat zu Nummer+Richtung (null ohne DB / ohne Treffer).
     */
    public static function lookupDuplicateVoucherId(string $invoice, string $voucherType): ?int
    {
        $invoice = trim($invoice);
        if ($invoice === '' || ($voucherType !== 'income' && $voucherType !== 'expense')) {
            return null;
        }
        if (!self::databaseReady()) {
            return null;
        }
        $existing = VoucherRepository::findByInvoiceNumberAndType($invoice, $voucherType);
        if ($existing !== null && (int) ($existing['id'] ?? 0) > 0) {
            return (int) $existing['id'];
        }

        return null;
    }

    /**
     * Nach Feldkorrektur: Lücken und Kandidaten-Status neu setzen (ohne DB).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function refreshRowAfterGapEdit(array $row): array
    {
        if (!empty($row['user_skipped'])) {
            $row['import_candidate'] = false;
            $row['gaps'] = [];
            $row['can_create'] = false;
            $row['skip_reason'] = trim((string) ($row['skip_reason'] ?? '')) !== ''
                ? (string) $row['skip_reason']
                : 'Vom Nutzer übersprungen';
            $row['create_block_reason'] = $row['skip_reason'];

            return $row;
        }

        $invoice = trim((string) ($row['invoice_number'] ?? ''));
        $dateRaw = $row['voucher_date'] ?? null;
        $date = is_string($dateRaw) && trim($dateRaw) !== '' ? trim($dateRaw) : null;
        if ($date !== null && VoucherOposCsvParser::parseDate($date) === null) {
            $date = null;
        } elseif ($date !== null) {
            $date = VoucherOposCsvParser::parseDate($date) ?? $date;
        }
        $gross = $row['gross_amount'] ?? null;
        if ($gross !== null && !is_float($gross) && !is_int($gross)) {
            $gross = VoucherOposCsvParser::parseAmount((string) $gross);
        } elseif (is_int($gross) || is_float($gross)) {
            $gross = round((float) $gross, 2);
        } else {
            $gross = null;
        }
        $voucherType = $row['voucher_type'] ?? null;
        if ($voucherType !== 'income' && $voucherType !== 'expense') {
            $voucherType = null;
        }
        $contactName = trim((string) ($row['contact_name'] ?? ''));

        $row['invoice_number'] = $invoice !== '' ? $invoice : null;
        $row['voucher_date'] = $date;
        $row['gross_amount'] = $gross;
        $row['voucher_type'] = $voucherType;
        $row['contact_name'] = $contactName !== '' ? $contactName : null;

        $currency = $row['currency'] ?? 'EUR';
        $openStatus = (string) ($row['open_status'] ?? '');

        if (is_string($currency) && $currency !== '' && $currency !== 'EUR') {
            $row['import_candidate'] = false;
            $row['skip_reason'] = 'Nur Euro möglich';
            $row['gaps'] = [];
            $row['can_create'] = false;
            $row['create_block_reason'] = $row['skip_reason'];

            return $row;
        }

        if (in_array($openStatus, ['partial', 'excluded', 'unknown'], true)) {
            $row['import_candidate'] = false;
            if (trim((string) ($row['skip_reason'] ?? '')) === '') {
                $row['skip_reason'] = 'Nicht offen';
            }
            $row['gaps'] = $voucherType === null ? ['document_type'] : [];
            $row['can_create'] = false;
            $row['create_block_reason'] = (string) $row['skip_reason'];

            return $row;
        }

        $gaps = [];
        if ($voucherType === null) {
            $gaps[] = 'document_type';
            $row['import_candidate'] = false;
            $row['skip_reason'] = 'Belegart prüfen';
            $row['can_create'] = false;
            $row['create_block_reason'] = 'Belegart prüfen';
            $row['gaps'] = $gaps;

            return $row;
        }

        $row['import_candidate'] = true;
        if (($row['skip_reason'] ?? null) === 'Belegart prüfen') {
            $row['skip_reason'] = null;
        }
        if ($invoice === '') {
            $gaps[] = 'invoice_number';
        }
        if ($date === null) {
            $gaps[] = 'voucher_date';
        }
        if ($contactName === '') {
            $gaps[] = 'contact_name';
        }
        if ($gross === null) {
            $gaps[] = 'gross_amount';
        }
        $row['gaps'] = $gaps;

        $dupDb = (int) ($row['duplicate_voucher_id'] ?? 0) > 0;
        $dupFile = !empty($row['duplicate_in_file']);
        $forceDup = !empty($row['duplicate_force_create']);
        if (($dupDb || $dupFile) && !$forceDup) {
            $row['can_create'] = false;
            $row['create_block_reason'] = $dupFile
                ? 'Belegnummer doppelt in Datei'
                : 'Belegnummer bereits vorhanden';
        } else {
            $row['can_create'] = true;
            if (
                ($row['create_block_reason'] ?? null) === 'Belegart prüfen'
                || ($row['create_block_reason'] ?? null) === 'Belegnummer doppelt in Datei'
                || ($row['create_block_reason'] ?? null) === 'Belegnummer bereits vorhanden'
            ) {
                $row['create_block_reason'] = $forceDup && ($dupDb || $dupFile)
                    ? 'Trotz Nummernkonflikt freigegeben'
                    : null;
            }
        }

        return $row;
    }

    /**
     * Doppelte Belegnummer+Richtung innerhalb der Datei markieren (ohne DB).
     * Setzt Flags zuerst zurück, damit Remaps den Konflikt auflösen können.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function markInFileDuplicates(array $rows): array
    {
        foreach ($rows as $i => $row) {
            $rows[$i]['duplicate_in_file'] = false;
            $rows[$i]['duplicate_file_lines'] = [];
        }

        /** @var array<string, list<int>> $index */
        $index = [];
        foreach ($rows as $i => $row) {
            if (empty($row['import_candidate']) || !empty($row['user_skipped'])) {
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
                // Alte Datei-Duplikat-Hinweise dieser Art entfernen, dann aktuellen setzen
                $hints = array_values(array_filter(
                    $hints,
                    static fn ($h): bool => !is_string($h) || !str_starts_with($h, 'Belegnummer mehrfach in der Datei')
                ));
                $hints[] = $hint;
                $rows[$i]['hints'] = $hints;
                if (empty($rows[$i]['duplicate_force_create'])) {
                    $rows[$i]['create_block_reason'] = 'Belegnummer doppelt in Datei';
                    $rows[$i]['can_create'] = false;
                }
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
                $forceDup = !empty($row['duplicate_force_create']);
                if (($dupDb || $dupFile) && !$forceDup) {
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
