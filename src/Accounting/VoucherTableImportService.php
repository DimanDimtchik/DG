<?php

declare(strict_types=1);

/**
 * Beleg-Tabellenimport: CSV/xlsx → Staging → Prüflisten → Entwürfe (tryPersistIfReady).
 *
 * Upload/Review schreiben nur Staging. Entwürfe erst wenn Pflicht-/Konflikt-/Kontakt-Listen leer.
 * Kein Journal, kein Auto-Buchen, kein stilles Überschreiben gebuchter Belege, kein Kontakt-Anlegen.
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
     * Ob eine Staging-Zeile die Kontakt-Prüfliste braucht (kein Treffer / mehrdeutig / nur Name).
     * Starke Einzel-Treffer (USt-IdNr., Lieferantennummer) brauchen keine Liste —
     * contact_id wird trotzdem nie still gesetzt (erst Wahl oder Persist).
     *
     * @param array<string, mixed> $row
     */
    public static function rowNeedsContactReview(array $row): bool
    {
        if (empty($row['import_candidate']) || !empty($row['user_skipped'])) {
            return false;
        }
        if ((int) ($row['contact_id'] ?? 0) > 0) {
            return false;
        }
        if (!empty($row['contact_later'])) {
            return false;
        }

        if (!empty($row['contact_match_ambiguous'])) {
            return true;
        }

        $match = is_array($row['contact_match'] ?? null) ? $row['contact_match'] : null;
        if ($match === null) {
            return true;
        }

        $matchKey = (string) ($match['match_key'] ?? '');

        return $matchKey === VoucherContactMatchService::KEY_NAME
            || $matchKey === '';
    }

    /**
     * Prüfliste Kontakt: kein Treffer, Mehrfachtreffer oder nur Name-Treffer.
     *
     * @param list<array<string, mixed>>|null $contacts optional für Offline-Selftest / Kandidaten
     * @return list<array{
     *   line: int,
     *   reason: 'none'|'ambiguous'|'name',
     *   contact_name: string|null,
     *   invoice_number: string|null,
     *   voucher_type: string|null,
     *   voucher_date: string|null,
     *   gross_amount: float|null,
     *   contact_match_hint: string|null,
     *   suggested_contact_id: int|null,
     *   candidates: list<array{id:int,label:string,match_key:string,match_value_preview:string,meta:string}>
     * }>
     */
    public static function contactReviewRows(?array $staging, ?array $contacts = null): array
    {
        if ($staging === null || !is_array($staging['rows'] ?? null)) {
            return [];
        }

        if ($contacts === null) {
            $contacts = self::loadContactsForMatch();
        }

        $out = [];
        foreach ($staging['rows'] as $row) {
            if (!is_array($row) || !self::rowNeedsContactReview($row)) {
                continue;
            }

            $reason = 'none';
            if (!empty($row['contact_match_ambiguous'])) {
                $reason = 'ambiguous';
            } elseif (is_array($row['contact_match'] ?? null)) {
                $matchKey = (string) ($row['contact_match']['match_key'] ?? '');
                if ($matchKey === VoucherContactMatchService::KEY_NAME || $matchKey === '') {
                    $reason = 'name';
                }
            }

            $suggest = VoucherContactMatchService::suggest([
                'vat_id' => (string) ($row['vat_id'] ?? ''),
                'name' => (string) ($row['contact_name'] ?? ''),
                'supplier_number' => (string) ($row['partner_number'] ?? ''),
            ], $contacts);
            $candidates = is_array($suggest['items'] ?? null) ? $suggest['items'] : [];

            $suggestedId = null;
            if (is_array($row['contact_match'] ?? null) && (int) ($row['contact_match']['id'] ?? 0) > 0) {
                $suggestedId = (int) $row['contact_match']['id'];
            } elseif (count($candidates) === 1) {
                $suggestedId = (int) ($candidates[0]['id'] ?? 0);
                if ($suggestedId < 1) {
                    $suggestedId = null;
                }
            }

            $out[] = [
                'line' => (int) ($row['line'] ?? 0),
                'reason' => $reason,
                'contact_name' => isset($row['contact_name']) && $row['contact_name'] !== null && trim((string) $row['contact_name']) !== ''
                    ? trim((string) $row['contact_name'])
                    : null,
                'invoice_number' => isset($row['invoice_number']) && $row['invoice_number'] !== null && trim((string) $row['invoice_number']) !== ''
                    ? trim((string) $row['invoice_number'])
                    : null,
                'voucher_type' => (($row['voucher_type'] ?? null) === 'income' || ($row['voucher_type'] ?? null) === 'expense')
                    ? (string) $row['voucher_type']
                    : null,
                'voucher_date' => isset($row['voucher_date']) && is_string($row['voucher_date']) && $row['voucher_date'] !== ''
                    ? $row['voucher_date']
                    : null,
                'gross_amount' => is_numeric($row['gross_amount'] ?? null)
                    ? round((float) $row['gross_amount'], 2)
                    : null,
                'contact_match_hint' => isset($row['contact_match_hint']) && is_string($row['contact_match_hint']) && $row['contact_match_hint'] !== ''
                    ? $row['contact_match_hint']
                    : null,
                'suggested_contact_id' => $suggestedId,
                'candidates' => $candidates,
            ];
        }

        return $out;
    }

    /**
     * Kontakt-Aktionen: zuordnen / später (ohne contact_id) / überspringen.
     *
     * @param array<string, mixed> $staging
     * @param array<int|string, array<string, mixed>> $postedRows contact_row[line] => fields
     * @param list<array<string, mixed>>|null $contacts optional Offline-Validierung der IDs
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   assigned: int,
     *   later: int,
     *   skipped: int,
     *   staging: array<string, mixed>|null
     * }
     */
    public static function applyContactActions(
        array $staging,
        array $postedRows,
        ?string $sessionKey = null,
        ?array $contacts = null
    ): array {
        if (!is_array($staging['rows'] ?? null)) {
            return [
                'ok' => false,
                'error' => 'Keine Prüfliste geladen.',
                'assigned' => 0,
                'later' => 0,
                'skipped' => 0,
                'staging' => null,
            ];
        }

        $openLines = [];
        foreach (self::contactReviewRows($staging, $contacts) as $review) {
            $openLines[(int) ($review['line'] ?? 0)] = true;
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

        $assigned = 0;
        $later = 0;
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
                $row['contact_id'] = null;
                $row['contact_later'] = false;
                $staging['rows'][$idx] = $row;
                $skipped++;
                $touched++;
                continue;
            }

            if ($action === 'later') {
                $row['contact_later'] = true;
                $row['contact_id'] = null;
                $row['contact_match_ambiguous'] = false;
                $staging['rows'][$idx] = $row;
                $later++;
                $touched++;
                continue;
            }

            if ($action !== 'assign') {
                continue;
            }

            $contactId = (int) ($posted['contact_id'] ?? 0);
            if ($contactId < 1) {
                $contactId = (int) ($posted['match_contact_id'] ?? 0);
            }
            if ($contactId < 1) {
                return [
                    'ok' => false,
                    'error' => 'Kontakt für Zeile ' . $line . ' fehlt — bitte wählen oder Nummer eintragen.',
                    'assigned' => $assigned,
                    'later' => $later,
                    'skipped' => $skipped,
                    'staging' => $staging,
                ];
            }

            $label = self::resolveContactLabelForAssign($contactId, $contacts, $posted);
            if ($label === null) {
                return [
                    'ok' => false,
                    'error' => 'Kontakt #' . $contactId . ' für Zeile ' . $line . ' wurde nicht gefunden.',
                    'assigned' => $assigned,
                    'later' => $later,
                    'skipped' => $skipped,
                    'staging' => $staging,
                ];
            }

            $row['contact_id'] = $contactId;
            $row['contact_later'] = false;
            $row['contact_match_ambiguous'] = false;
            $row['contact_match'] = [
                'id' => $contactId,
                'label' => $label,
                'match_key' => 'manual',
                'match_value_preview' => $label,
                'meta' => 'Gewählt',
            ];
            $row['contact_match_hint'] = $label . ' (gewählt)';
            $staging['rows'][$idx] = $row;
            $assigned++;
            $touched++;
        }

        if ($touched === 0) {
            return [
                'ok' => false,
                'error' => 'Bitte mindestens eine Kontaktzeile entscheiden.',
                'assigned' => 0,
                'later' => 0,
                'skipped' => 0,
                'staging' => $staging,
            ];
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
            'assigned' => $assigned,
            'later' => $later,
            'skipped' => $skipped,
            'staging' => $staging,
        ];
    }

    /**
     * POST-Payload `contact_row` einlesen.
     *
     * @param array<string, mixed> $posted
     * @return array<int, array<string, mixed>>
     */
    public static function contactActionsFromPost(array $posted): array
    {
        $raw = $posted['contact_row'] ?? null;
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
     * Kategorie einer übersprungenen Zeile (für UI und Force-Freigabe).
     *
     * @return 'partial'|'excluded'|'unknown_status'|'currency'|'document_type'|'user'|'other'
     */
    public static function skipCategoryOfRow(array $row): string
    {
        $reason = trim((string) ($row['skip_reason'] ?? ''));
        $openStatus = (string) ($row['open_status'] ?? '');

        if (!empty($row['user_skipped']) || $reason === 'Vom Nutzer übersprungen') {
            return 'user';
        }
        if ($reason === 'Teilzahlung — manuell' || $openStatus === 'partial') {
            return 'partial';
        }
        if ($reason === 'Nur Euro möglich') {
            return 'currency';
        }
        if ($reason === 'Belegart prüfen') {
            return 'document_type';
        }
        if ($reason === 'Zahlungsstatus unklar' || $openStatus === 'unknown') {
            return 'unknown_status';
        }
        if ($openStatus === 'excluded' || str_starts_with($reason, 'Nicht offen')) {
            return 'excluded';
        }

        return 'other';
    }

    /**
     * „Doch als Entwurf“ nur wo fachlich erlaubt (nicht Teilzahlung/Storno/Draft/Fremdwährung).
     *
     * @param array<string, mixed> $row
     */
    public static function canForceSkippedAsDraft(array $row): bool
    {
        if (!empty($row['import_candidate']) && empty($row['user_skipped'])) {
            return false;
        }

        return in_array(
            self::skipCategoryOfRow($row),
            ['document_type', 'unknown_status', 'user'],
            true
        );
    }

    /**
     * Review-/Info-Liste übersprungener Zeilen (sichtbarer Grund, kein stilles Droppen).
     *
     * @return list<array{
     *   line: int,
     *   category: string,
     *   skip_reason: string,
     *   can_force: bool,
     *   invoice_number: string|null,
     *   voucher_type: string|null,
     *   contact_name: string|null,
     *   voucher_date: string|null,
     *   gross_amount: float|null,
     *   currency: string|null,
     *   open_status: string|null,
     *   hints: list<string>
     * }>
     */
    public static function skippedReviewRows(?array $staging): array
    {
        if ($staging === null || !is_array($staging['rows'] ?? null)) {
            return [];
        }

        $out = [];
        foreach ($staging['rows'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (!empty($row['import_candidate']) && empty($row['user_skipped'])) {
                continue;
            }

            $reason = trim((string) ($row['skip_reason'] ?? ''));
            if ($reason === '') {
                $reason = 'Übersprungen';
            }
            $category = self::skipCategoryOfRow($row);
            $currency = $row['currency'] ?? null;
            $hints = is_array($row['hints'] ?? null)
                ? array_values(array_filter($row['hints'], static fn ($h): bool => is_string($h) && trim($h) !== ''))
                : [];

            $out[] = [
                'line' => (int) ($row['line'] ?? 0),
                'category' => $category,
                'skip_reason' => $reason,
                'can_force' => self::canForceSkippedAsDraft($row),
                'invoice_number' => isset($row['invoice_number']) && $row['invoice_number'] !== null && trim((string) $row['invoice_number']) !== ''
                    ? trim((string) $row['invoice_number'])
                    : null,
                'voucher_type' => (($row['voucher_type'] ?? null) === 'income' || ($row['voucher_type'] ?? null) === 'expense')
                    ? (string) $row['voucher_type']
                    : null,
                'contact_name' => isset($row['contact_name']) && $row['contact_name'] !== null && trim((string) $row['contact_name']) !== ''
                    ? trim((string) $row['contact_name'])
                    : null,
                'voucher_date' => isset($row['voucher_date']) && is_string($row['voucher_date']) && $row['voucher_date'] !== ''
                    ? $row['voucher_date']
                    : null,
                'gross_amount' => is_numeric($row['gross_amount'] ?? null)
                    ? round((float) $row['gross_amount'], 2)
                    : null,
                'currency' => is_string($currency) && $currency !== '' ? $currency : null,
                'open_status' => isset($row['open_status']) && is_string($row['open_status']) && $row['open_status'] !== ''
                    ? $row['open_status']
                    : null,
                'hints' => $hints,
            ];
        }

        return $out;
    }

    /**
     * Skip-Aktionen: optional „doch als Entwurf“ nur bei erlaubten Kategorien.
     *
     * @param array<string, mixed> $staging
     * @param array<int|string, array<string, mixed>> $postedRows skip_row[line] => fields
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   forced: int,
     *   staging: array<string, mixed>|null
     * }
     */
    public static function applySkippedActions(
        array $staging,
        array $postedRows,
        ?string $sessionKey = null
    ): array {
        if (!is_array($staging['rows'] ?? null)) {
            return [
                'ok' => false,
                'error' => 'Keine Prüfliste geladen.',
                'forced' => 0,
                'staging' => null,
            ];
        }

        $openForce = [];
        foreach (self::skippedReviewRows($staging) as $review) {
            if (!empty($review['can_force'])) {
                $openForce[(int) ($review['line'] ?? 0)] = true;
            }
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

        $forced = 0;
        $touched = 0;

        foreach ($postedRows as $lineKey => $posted) {
            if (!is_array($posted)) {
                continue;
            }
            $line = (int) $lineKey;
            if ($line < 1 || !isset($byLine[$line])) {
                continue;
            }
            $action = trim((string) ($posted['action'] ?? ''));
            if ($action === '' || $action === 'keep') {
                continue;
            }
            if ($action !== 'force') {
                continue;
            }

            $idx = $byLine[$line];
            $row = $staging['rows'][$idx];
            if (!is_array($row)) {
                continue;
            }
            if (empty($openForce[$line]) || !self::canForceSkippedAsDraft($row)) {
                return [
                    'ok' => false,
                    'error' => 'Zeile ' . $line . ' darf nicht als Entwurf übernommen werden.',
                    'forced' => $forced,
                    'staging' => $staging,
                ];
            }

            $category = self::skipCategoryOfRow($row);
            if ($category === 'document_type') {
                $type = trim((string) ($posted['voucher_type'] ?? $row['voucher_type'] ?? ''));
                if ($type !== 'income' && $type !== 'expense') {
                    $mapped = VoucherOposCsvParser::mapDirection($type);
                    $type = $mapped ?? '';
                }
                if ($type !== 'income' && $type !== 'expense') {
                    return [
                        'ok' => false,
                        'error' => 'Belegart für Zeile ' . $line . ' wählen (Eingang oder Ausgang).',
                        'forced' => $forced,
                        'staging' => $staging,
                    ];
                }
                $row['voucher_type'] = $type;
                if (is_array($row['raw'] ?? null)) {
                    $row['raw']['document_type'] = $type === 'income'
                        ? 'Ausgangsrechnung'
                        : 'Eingangsrechnung';
                }
            }

            if ($category === 'unknown_status' || $category === 'document_type') {
                $row['open_status'] = 'open';
            }

            $row['user_skipped'] = false;
            $row['skip_reason'] = null;
            $row['skip_force_as_draft'] = true;
            $row['create_block_reason'] = null;
            $row = self::refreshRowAfterGapEdit($row);

            if (empty($row['import_candidate'])) {
                return [
                    'ok' => false,
                    'error' => 'Zeile ' . $line . ' bleibt gesperrt ('
                        . trim((string) ($row['skip_reason'] ?? $row['create_block_reason'] ?? 'Grund unbekannt'))
                        . ').',
                    'forced' => $forced,
                    'staging' => $staging,
                ];
            }

            $staging['rows'][$idx] = $row;
            $forced++;
            $touched++;
        }

        if ($touched === 0) {
            return [
                'ok' => false,
                'error' => 'Bitte mindestens eine übersprungene Zeile als Entwurf freigeben.',
                'forced' => 0,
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
            'forced' => $forced,
            'staging' => $staging,
        ];
    }

    /**
     * POST-Payload `skip_row` einlesen.
     *
     * @param array<string, mixed> $posted
     * @return array<int, array<string, mixed>>
     */
    public static function skippedActionsFromPost(array $posted): array
    {
        $raw = $posted['skip_row'] ?? null;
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
     * Offene Pflicht-/Konflikt-/Kontakt-Prüfungen (Übersprungen-Liste blockiert nicht).
     *
     * @param array<string, mixed>|null $staging
     * @param list<array<string, mixed>>|null $contacts optional Offline-Kontaktliste
     */
    public static function hasOpenReviews(?array $staging = null, ?array $contacts = null): bool
    {
        if ($staging === null) {
            return false;
        }

        return self::gapReviewRows($staging) !== []
            || self::numberConflictReviewRows($staging) !== []
            || self::contactReviewRows($staging, $contacts) !== [];
    }

    /**
     * Offener Tabellen-Import (Staging-Datei vorhanden) — für Menü-Hinweis ohne Anzahl.
     * Attention bleibt bis Speichern (Staging clear) oder Abbruch/Verwerfen.
     */
    public static function hasOpenImportAttention(?string $sessionKey = null): bool
    {
        $key = trim((string) ($sessionKey ?? ''));
        if ($key === '') {
            $key = self::sessionKey();
        }

        return VoucherTableImportStagingStore::load($key) !== null;
    }

    /**
     * Kurzüberblick für Belege-Seite / Selftest: offene Prüfpunkte aus Staging.
     *
     * @param array<string, mixed>|null $staging
     * @param list<array<string, mixed>>|null $contacts
     * @return array{
     *   open_gaps: int,
     *   open_conflicts: int,
     *   open_contacts: int,
     *   open_total: int,
     *   skipped: int,
     *   candidates: int,
     *   filename: string
     * }|null
     */
    public static function openImportAttentionSummary(
        ?array $staging = null,
        ?string $sessionKey = null,
        ?array $contacts = null
    ): ?array {
        if ($staging === null) {
            $key = trim((string) ($sessionKey ?? ''));
            if ($key === '') {
                $key = self::sessionKey();
            }
            $staging = VoucherTableImportStagingStore::load($key);
        }
        if ($staging === null) {
            return null;
        }

        $gaps = count(self::gapReviewRows($staging));
        $conflicts = count(self::numberConflictReviewRows($staging));
        $contactRows = count(self::contactReviewRows($staging, $contacts));
        $summary = is_array($staging['summary'] ?? null) ? $staging['summary'] : [];

        return [
            'open_gaps' => $gaps,
            'open_conflicts' => $conflicts,
            'open_contacts' => $contactRows,
            'open_total' => $gaps + $conflicts + $contactRows,
            'skipped' => count(self::skippedReviewRows($staging)),
            'candidates' => (int) ($summary['candidates'] ?? 0),
            'filename' => trim((string) ($staging['filename'] ?? '')),
        ];
    }

    /**
     * Zeilen, die als Entwurf angelegt werden dürfen (nach leeren Prüflisten).
     *
     * @param array<string, mixed>|null $staging
     * @return list<array<string, mixed>>
     */
    public static function committableRows(?array $staging): array
    {
        if ($staging === null || !is_array($staging['rows'] ?? null)) {
            return [];
        }

        $out = [];
        foreach ($staging['rows'] as $row) {
            if (!is_array($row) || !self::rowIsCommittable($row)) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Staging bereit zum Speichern: keine offenen Listen und mind. eine freigegebene Zeile.
     *
     * @param array<string, mixed>|null $staging
     * @param list<array<string, mixed>>|null $contacts
     */
    public static function isReadyToCommit(?array $staging = null, ?array $contacts = null): bool
    {
        if ($staging === null) {
            return false;
        }
        if (self::hasOpenReviews($staging, $contacts)) {
            return false;
        }

        return self::committableRows($staging) !== [];
    }

    /**
     * Entwürfe anlegen wenn Prüflisten leer; Staging danach löschen.
     * Nie Journal buchen, nie bestehende (gebuchte) Belege überschreiben — nur createDraft.
     *
     * @param array<string, mixed>|null $staging
     * @param callable(array<string, mixed>, ?int): int|null $createDraft Payload + userId → voucherId (Selftest-Injektion)
     * @param list<array<string, mixed>>|null $contacts
     * @return array{
     *   imported: int,
     *   skipped: int,
     *   errors: list<string>,
     *   voucher_ids: list<int>
     * }|null null = Staging fehlt / offene Reviews / DB nicht bereit (ohne Injektion)
     */
    public static function persistStaging(
        ?array $staging = null,
        ?int $userId = null,
        ?string $sessionKey = null,
        ?callable $createDraft = null,
        ?array $contacts = null
    ): ?array {
        $key = trim((string) ($sessionKey ?? ''));
        if ($key === '') {
            $key = self::sessionKey();
        }
        $staging ??= VoucherTableImportStagingStore::load($key);
        if ($staging === null) {
            return null;
        }
        if (self::hasOpenReviews($staging, $contacts)) {
            return null;
        }
        if ($createDraft === null && !self::databaseReady()) {
            return null;
        }

        $createDraft ??= static function (array $payload, ?int $uid): int {
            return VoucherRepository::createDraft($payload, $uid);
        };

        $filename = trim((string) ($staging['filename'] ?? 'import.csv'));
        if ($filename === '') {
            $filename = 'import.csv';
        }

        $imported = 0;
        $skipped = 0;
        $errors = [];
        $voucherIds = [];

        $rows = is_array($staging['rows'] ?? null) ? $staging['rows'] : [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                $skipped++;
                continue;
            }
            if (!self::rowIsCommittable($row)) {
                $skipped++;
                continue;
            }

            $line = (int) ($row['line'] ?? 0);
            try {
                $payload = VoucherOposCsvImportService::draftPayloadForRow($row, $filename);
                $contactId = self::resolveContactIdForPersist($row);
                if ($contactId !== null) {
                    $payload['contact_id'] = $contactId;
                }
                $id = (int) $createDraft($payload, $userId);
                if ($id > 0) {
                    $voucherIds[] = $id;
                    $imported++;
                } else {
                    $skipped++;
                    if (count($errors) < 40) {
                        $errors[] = 'Zeile ' . ($line > 0 ? (string) $line : '?') . ': Entwurf nicht angelegt.';
                    }
                }
            } catch (Throwable $e) {
                $skipped++;
                if (count($errors) < 40) {
                    $errors[] = 'Zeile ' . ($line > 0 ? (string) $line : '?') . ': ' . $e->getMessage();
                }
            }
        }

        VoucherTableImportStagingStore::clear($key);

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'errors' => $errors,
            'voucher_ids' => $voucherIds,
        ];
    }

    /**
     * Nach Upload/Review: speichern sobald keine offenen Listen.
     *
     * @param array<string, mixed>|null $staging
     * @param callable(array<string, mixed>, ?int): int|null $createDraft
     * @param list<array<string, mixed>>|null $contacts
     * @return array{
     *   imported: int,
     *   skipped: int,
     *   errors: list<string>,
     *   voucher_ids: list<int>,
     *   message: string
     * }|null
     */
    public static function tryPersistIfReady(
        ?array $staging = null,
        ?int $userId = null,
        ?string $sessionKey = null,
        ?callable $createDraft = null,
        ?array $contacts = null
    ): ?array {
        $result = self::persistStaging($staging, $userId, $sessionKey, $createDraft, $contacts);
        if ($result === null) {
            return null;
        }

        $imported = (int) ($result['imported'] ?? 0);
        $skipped = (int) ($result['skipped'] ?? 0);
        if ($imported > 0 && $skipped === 0 && ($result['errors'] ?? []) === []) {
            $message = VoucherDraftImportService::userMessageDraftsCreated($imported);
        } elseif ($imported > 0) {
            $message = VoucherDraftImportService::userMessageDraftsPartial($imported, $skipped);
        } else {
            $message = VoucherDraftImportService::userMessageDraftsCreated(0);
            $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
            if ($errors !== []) {
                $message .= ' ' . $errors[0];
            } elseif ($skipped > 0) {
                $message = 'Keine Beleg-Entwürfe angelegt — alle Zeilen übersprungen.';
            }
        }
        $result['message'] = $message;

        return $result;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function rowIsCommittable(array $row): bool
    {
        if (empty($row['import_candidate']) || !empty($row['user_skipped'])) {
            return false;
        }
        if (self::pflichtGapsOfRow($row) !== []) {
            return false;
        }
        $dupDb = (int) ($row['duplicate_voucher_id'] ?? 0) > 0;
        $dupFile = !empty($row['duplicate_in_file']);
        $forceDup = !empty($row['duplicate_force_create']);
        if (($dupDb || $dupFile) && !$forceDup) {
            return false;
        }

        return !empty($row['can_create']) || $forceDup;
    }

    /**
     * contact_id nur aus bewusster Wahl, „später“, oder starkem Match bei Persist (nie still beim Stage).
     *
     * @param array<string, mixed> $row
     */
    public static function resolveContactIdForPersist(array $row): ?int
    {
        $assigned = (int) ($row['contact_id'] ?? 0);
        if ($assigned > 0) {
            return $assigned;
        }
        if (!empty($row['contact_later'])) {
            return null;
        }
        $match = is_array($row['contact_match'] ?? null) ? $row['contact_match'] : null;
        if ($match === null) {
            return null;
        }
        $matchId = (int) ($match['id'] ?? 0);
        if ($matchId < 1) {
            return null;
        }
        $matchKey = (string) ($match['match_key'] ?? '');
        if (
            $matchKey === VoucherContactMatchService::KEY_VAT_ID
            || $matchKey === VoucherContactMatchService::KEY_SUPPLIER_NUMBER
        ) {
            return $matchId;
        }

        return null;
    }

    /**
     * Label für manuelle Kontaktwahl; null wenn ID offline/online ungültig.
     *
     * @param list<array<string, mixed>>|null $contacts
     * @param array<string, mixed> $posted
     */
    private static function resolveContactLabelForAssign(int $contactId, ?array $contacts, array $posted): ?string
    {
        $postedLabel = trim((string) ($posted['contact_label'] ?? ''));

        if (is_array($contacts)) {
            foreach ($contacts as $c) {
                if (!is_array($c)) {
                    continue;
                }
                if ((int) ($c['id'] ?? 0) === $contactId) {
                    $label = VoucherContactMatchService::contactLabel($c);

                    return $label !== '' ? $label : ('Kontakt #' . $contactId);
                }
            }

            // Explizite Kontaktliste (Selftest): unbekannte ID ablehnen.
            return null;
        }

        if (self::databaseReady()) {
            try {
                $found = ContactRepository::findById($contactId);
                if ($found === null) {
                    return null;
                }
                $label = trim($found->listLabel());

                return $label !== '' ? $label : ('Kontakt #' . $contactId);
            } catch (Throwable) {
                return null;
            }
        }

        // Offline ohne Kontaktliste: ID akzeptieren (nur Selftest ohne DB).
        return $postedLabel !== '' ? $postedLabel : ('Kontakt #' . $contactId);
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
                if (self::rowNeedsContactReview($row)) {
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
