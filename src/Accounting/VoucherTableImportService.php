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
            'attachments' => self::emptyAttachmentsMeta(),
        ];

        $sessionKey = trim((string) ($options['session_key'] ?? ''));
        if ($sessionKey === '') {
            $sessionKey = self::sessionKey();
        }
        // Vorherige Anhänge der Session verwerfen — neue Tabelle startet ohne Dateikopplung.
        VoucherTableImportStagingStore::clearAttachments($sessionKey);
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
     * Optionale Tabellen-Anhänge (Dateiname enthält Belegnummer) werden am Entwurf angehängt.
     *
     * @param array<string, mixed>|null $staging
     * @param callable(array<string, mixed>, ?int): int|null $createDraft Payload + userId → voucherId (Selftest-Injektion)
     * @param list<array<string, mixed>>|null $contacts
     * @param callable(int, string, string, ?int): int|null $attachFile voucherId, path, originalName, userId → fileId
     * @return array{
     *   imported: int,
     *   skipped: int,
     *   errors: list<string>,
     *   voucher_ids: list<int>,
     *   attachments_linked: int
     * }|null null = Staging fehlt / offene Reviews / DB nicht bereit (ohne Injektion)
     */
    public static function persistStaging(
        ?array $staging = null,
        ?int $userId = null,
        ?string $sessionKey = null,
        ?callable $createDraft = null,
        ?array $contacts = null,
        ?callable $attachFile = null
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
        $attachFile ??= static function (int $voucherId, string $path, string $originalName, ?int $uid): int {
            return VoucherFileStorage::attachFromPath($voucherId, $path, $originalName, $uid, 'table_import');
        };

        $filename = trim((string) ($staging['filename'] ?? 'import.csv'));
        if ($filename === '') {
            $filename = 'import.csv';
        }

        $imported = 0;
        $skipped = 0;
        $errors = [];
        $voucherIds = [];
        $attachmentsLinked = 0;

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
                    $attachmentsLinked += self::attachRowFilesOnPersist($row, $id, $userId, $attachFile, $errors, $line);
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
        if (class_exists('InstallVoucherTableImporter')) {
            InstallVoucherTableImporter::clearPending();
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'errors' => $errors,
            'voucher_ids' => $voucherIds,
            'attachments_linked' => $attachmentsLinked,
        ];
    }

    /**
     * Nach Upload/Review: speichern sobald keine offenen Listen.
     *
     * @param array<string, mixed>|null $staging
     * @param callable(array<string, mixed>, ?int): int|null $createDraft
     * @param list<array<string, mixed>>|null $contacts
     * @param callable(int, string, string, ?int): int|null $attachFile
     * @return array{
     *   imported: int,
     *   skipped: int,
     *   errors: list<string>,
     *   voucher_ids: list<int>,
     *   attachments_linked: int,
     *   message: string
     * }|null
     */
    public static function tryPersistIfReady(
        ?array $staging = null,
        ?int $userId = null,
        ?string $sessionKey = null,
        ?callable $createDraft = null,
        ?array $contacts = null,
        ?callable $attachFile = null
    ): ?array {
        $result = self::persistStaging($staging, $userId, $sessionKey, $createDraft, $contacts, $attachFile);
        if ($result === null) {
            return null;
        }

        $imported = (int) ($result['imported'] ?? 0);
        $skipped = (int) ($result['skipped'] ?? 0);
        $linked = (int) ($result['attachments_linked'] ?? 0);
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
        if ($linked > 0) {
            $message .= ' ' . $linked . ' Anhang' . ($linked === 1 ? '' : 'e') . ' zugeordnet.';
        }
        $result['message'] = $message;

        return $result;
    }

    /**
     * HTML accept für optionale Anhänge (Nutzdateien + ZIP).
     */
    public static function attachmentAcceptAttribute(): string
    {
        return VoucherDraftImportService::acceptAttribute();
    }

    /**
     * Kurzinfo zu gekoppelten / nicht zuordenbaren Anhängen im Staging.
     *
     * @param array<string, mixed>|null $staging
     * @return array{
     *   matched: int,
     *   unmatched: int,
     *   unmatched_names: list<string>,
     *   errors: list<string>
     * }
     */
    public static function attachmentSummary(?array $staging): array
    {
        $meta = is_array($staging['attachments'] ?? null) ? $staging['attachments'] : self::emptyAttachmentsMeta();
        $matched = is_array($meta['matched'] ?? null) ? $meta['matched'] : [];
        $unmatched = is_array($meta['unmatched'] ?? null) ? $meta['unmatched'] : [];
        $errors = is_array($meta['errors'] ?? null) ? $meta['errors'] : [];
        $names = [];
        foreach ($unmatched as $item) {
            if (!is_array($item)) {
                continue;
            }
            $name = trim((string) ($item['name'] ?? ''));
            if ($name !== '') {
                $names[] = $name;
            }
        }

        return [
            'matched' => count($matched),
            'unmatched' => count($unmatched),
            'unmatched_names' => $names,
            'errors' => array_values(array_filter($errors, static fn ($e): bool => is_string($e) && $e !== '')),
        ];
    }

    /**
     * Dateiname enthält Belegnummer (Groß/Klein egal) — Basis für Anhang-Zuordnung.
     */
    public static function filenameContainsInvoiceNumber(string $filename, string $invoiceNumber): bool
    {
        $invoice = trim($invoiceNumber);
        if ($invoice === '') {
            return false;
        }
        $base = basename($filename);
        $stem = pathinfo($base, PATHINFO_FILENAME);
        $needle = mb_strtolower($invoice);
        if ($needle === '') {
            return false;
        }

        return mb_stripos($stem, $invoice) !== false
            || mb_stripos($base, $invoice) !== false
            || mb_strpos(mb_strtolower($stem), $needle) !== false
            || mb_strpos(mb_strtolower($base), $needle) !== false;
    }

    /**
     * Beste Zeile für Dateiname: längste passende Belegnummer; bei Mehrdeutigkeit null.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{line: int, invoice_number: string}|null
     */
    public static function matchFilenameToStagingRow(string $filename, array $rows): ?array
    {
        $candidates = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $invoice = trim((string) ($row['invoice_number'] ?? ''));
            if ($invoice === '' || !self::filenameContainsInvoiceNumber($filename, $invoice)) {
                continue;
            }
            $line = (int) ($row['line'] ?? 0);
            if ($line < 1) {
                continue;
            }
            $candidates[] = [
                'line' => $line,
                'invoice_number' => $invoice,
                'len' => mb_strlen($invoice),
            ];
        }
        if ($candidates === []) {
            return null;
        }

        usort(
            $candidates,
            static fn (array $a, array $b): int => $b['len'] <=> $a['len']
        );
        $bestLen = (int) $candidates[0]['len'];
        $top = [];
        foreach ($candidates as $c) {
            if ((int) $c['len'] !== $bestLen) {
                break;
            }
            $top[] = $c;
        }

        $invoiceKeys = [];
        foreach ($top as $c) {
            $invoiceKeys[mb_strtolower((string) $c['invoice_number'])] = true;
        }
        if (count($invoiceKeys) > 1) {
            return null;
        }

        return [
            'line' => (int) $top[0]['line'],
            'invoice_number' => (string) $top[0]['invoice_number'],
        ];
    }

    /**
     * Optionale Anhänge (bereits entpackt) per Belegnummer an Staging-Zeilen koppeln.
     *
     * @param list<array{path: string, name: string}> $files
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   staging: array<string, mixed>|null,
     *   matched: int,
     *   unmatched: int,
     *   errors: list<string>
     * }
     */
    public static function stageAttachmentsFromFiles(array $files, ?string $sessionKey = null): array
    {
        $key = trim((string) ($sessionKey ?? ''));
        if ($key === '') {
            $key = self::sessionKey();
        }
        $staging = VoucherTableImportStagingStore::load($key);
        if ($staging === null) {
            return [
                'ok' => false,
                'error' => 'Keine offene Tabellen-Prüfung — zuerst die Tabelle hochladen.',
                'staging' => null,
                'matched' => 0,
                'unmatched' => 0,
                'errors' => [],
            ];
        }

        $rows = is_array($staging['rows'] ?? null) ? $staging['rows'] : [];
        foreach ($rows as $i => $row) {
            if (is_array($row)) {
                $rows[$i]['attachment_files'] = [];
            }
        }

        VoucherTableImportStagingStore::clearAttachments($key);
        $attachDir = VoucherTableImportStagingStore::ensureAttachmentsDirectory($key);

        $matchedMeta = [];
        $unmatchedMeta = [];
        $errors = [];
        $lineIndex = [];
        foreach ($rows as $i => $row) {
            if (!is_array($row)) {
                continue;
            }
            $line = (int) ($row['line'] ?? 0);
            if ($line > 0) {
                $lineIndex[$line] = $i;
            }
        }

        foreach ($files as $file) {
            if (!is_array($file)) {
                continue;
            }
            $path = (string) ($file['path'] ?? '');
            $name = trim((string) ($file['name'] ?? ''));
            if ($name === '') {
                $name = $path !== '' ? basename($path) : '';
            }
            if ($path === '' || !is_file($path) || !is_readable($path)) {
                $errors[] = ($name !== '' ? $name : 'Datei') . ': nicht lesbar.';
                continue;
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!VoucherDraftImportService::isAllowedExtension($ext)) {
                $unmatchedMeta[] = [
                    'name' => $name,
                    'reason' => 'Dateityp nicht erlaubt (PDF, Bilder oder XML).',
                ];
                continue;
            }

            $match = self::matchFilenameToStagingRow($name, $rows);
            if ($match === null) {
                $ambiguous = self::filenameHasAmbiguousInvoiceMatch($name, $rows);
                $unmatchedMeta[] = [
                    'name' => $name,
                    'reason' => $ambiguous
                        ? 'Mehrere Belegnummern passen — Dateiname eindeutiger wählen.'
                        : 'Keine Belegnummer aus der Tabelle im Dateinamen gefunden.',
                ];
                continue;
            }

            $line = (int) $match['line'];
            $rowIdx = $lineIndex[$line] ?? null;
            if ($rowIdx === null) {
                $unmatchedMeta[] = [
                    'name' => $name,
                    'reason' => 'Keine passende Tabellenzeile.',
                ];
                continue;
            }

            $storedName = self::uniqueAttachmentStoredName($attachDir, $name);
            $target = rtrim($attachDir, '/\\') . '/' . $storedName;
            if (!@copy($path, $target)) {
                $errors[] = $name . ': konnte nicht im Staging abgelegt werden.';
                continue;
            }
            @chmod($target, 0644);

            $rows[$rowIdx]['attachment_files'] = is_array($rows[$rowIdx]['attachment_files'] ?? null)
                ? $rows[$rowIdx]['attachment_files']
                : [];
            $rows[$rowIdx]['attachment_files'][] = [
                'stored_name' => $storedName,
                'original_name' => $name,
                'path' => $target,
            ];
            $matchedMeta[] = [
                'name' => $name,
                'stored_name' => $storedName,
                'line' => $line,
                'invoice_number' => (string) $match['invoice_number'],
            ];
        }

        $staging['rows'] = $rows;
        $staging['attachments'] = [
            'matched' => $matchedMeta,
            'unmatched' => $unmatchedMeta,
            'errors' => $errors,
        ];
        VoucherTableImportStagingStore::store($key, $staging);

        return [
            'ok' => true,
            'error' => null,
            'staging' => $staging,
            'matched' => count($matchedMeta),
            'unmatched' => count($unmatchedMeta),
            'errors' => $errors,
        ];
    }

    /**
     * $_FILES-Gruppe (mehrere Dateien und/oder ZIP) → Staging-Anhänge.
     *
     * @param array<string, mixed> $fileGroup
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   staging: array<string, mixed>|null,
     *   matched: int,
     *   unmatched: int,
     *   errors: list<string>
     * }
     */
    public static function stageAttachmentsFromUpload(array $fileGroup, ?string $sessionKey = null): array
    {
        $key = trim((string) ($sessionKey ?? ''));
        if ($key === '') {
            $key = self::sessionKey();
        }
        if (VoucherTableImportStagingStore::load($key) === null) {
            return [
                'ok' => false,
                'error' => 'Keine offene Tabellen-Prüfung — zuerst die Tabelle hochladen.',
                'staging' => null,
                'matched' => 0,
                'unmatched' => 0,
                'errors' => [],
            ];
        }

        $tmpRoot = sys_get_temp_dir() . '/dg-voucher-table-attach-' . bin2hex(random_bytes(8));
        if (!@mkdir($tmpRoot, 0775, true) && !is_dir($tmpRoot)) {
            return [
                'ok' => false,
                'error' => 'Temporärer Ordner für Anhänge konnte nicht angelegt werden.',
                'staging' => null,
                'matched' => 0,
                'unmatched' => 0,
                'errors' => [],
            ];
        }

        try {
            $prepared = self::collectAttachmentUploadFiles($fileGroup, $tmpRoot);
            if ($prepared['files'] === [] && $prepared['errors'] === []) {
                return [
                    'ok' => false,
                    'error' => 'Keine Anhang-Datei hochgeladen.',
                    'staging' => null,
                    'matched' => 0,
                    'unmatched' => 0,
                    'errors' => [],
                ];
            }
            if ($prepared['files'] === []) {
                return [
                    'ok' => false,
                    'error' => $prepared['errors'][0] ?? 'Anhänge konnten nicht gelesen werden.',
                    'staging' => null,
                    'matched' => 0,
                    'unmatched' => 0,
                    'errors' => $prepared['errors'],
                ];
            }

            $result = self::stageAttachmentsFromFiles($prepared['files'], $key);
            if ($prepared['errors'] !== []) {
                $result['errors'] = array_values(array_merge(
                    is_array($result['errors'] ?? null) ? $result['errors'] : [],
                    $prepared['errors']
                ));
                if (is_array($result['staging'] ?? null)) {
                    $meta = is_array($result['staging']['attachments'] ?? null)
                        ? $result['staging']['attachments']
                        : self::emptyAttachmentsMeta();
                    $meta['errors'] = $result['errors'];
                    $result['staging']['attachments'] = $meta;
                    VoucherTableImportStagingStore::store($key, $result['staging']);
                }
            }

            return $result;
        } finally {
            self::removeDirectoryRecursive($tmpRoot);
        }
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
     * @return array{matched: list<array<string, mixed>>, unmatched: list<array<string, mixed>>, errors: list<string>}
     */
    private static function emptyAttachmentsMeta(): array
    {
        return [
            'matched' => [],
            'unmatched' => [],
            'errors' => [],
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private static function filenameHasAmbiguousInvoiceMatch(string $filename, array $rows): bool
    {
        $hits = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $invoice = trim((string) ($row['invoice_number'] ?? ''));
            if ($invoice === '' || !self::filenameContainsInvoiceNumber($filename, $invoice)) {
                continue;
            }
            $hits[mb_strtolower($invoice)] = mb_strlen($invoice);
        }
        if (count($hits) < 2) {
            return false;
        }
        $max = max($hits);

        return count(array_filter($hits, static fn (int $len): bool => $len === $max)) > 1;
    }

    private static function uniqueAttachmentStoredName(string $dir, string $originalName): string
    {
        $base = basename($originalName);
        $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
        $stem = pathinfo($base, PATHINFO_FILENAME);
        $stem = preg_replace('/[^A-Za-z0-9._\-]+/', '_', $stem) ?? 'anhang';
        $stem = trim($stem, '._-');
        if ($stem === '') {
            $stem = 'anhang';
        }
        $candidate = $stem . ($ext !== '' ? '.' . $ext : '');
        if (!is_file($dir . '/' . $candidate)) {
            return $candidate;
        }
        $i = 2;
        while (is_file($dir . '/' . $stem . '_' . $i . ($ext !== '' ? '.' . $ext : ''))) {
            $i++;
        }

        return $stem . '_' . $i . ($ext !== '' ? '.' . $ext : '');
    }

    /**
     * @param array<string, mixed> $row
     * @param callable(int, string, string, ?int): int $attachFile
     * @param list<string> $errors
     */
    private static function attachRowFilesOnPersist(
        array $row,
        int $voucherId,
        ?int $userId,
        callable $attachFile,
        array &$errors,
        int $line
    ): int {
        $files = is_array($row['attachment_files'] ?? null) ? $row['attachment_files'] : [];
        if ($files === []) {
            return 0;
        }
        $linked = 0;
        foreach ($files as $file) {
            if (!is_array($file)) {
                continue;
            }
            $path = (string) ($file['path'] ?? '');
            $original = trim((string) ($file['original_name'] ?? ''));
            if ($original === '') {
                $original = $path !== '' ? basename($path) : 'anhang';
            }
            if ($path === '' || !is_file($path)) {
                if (count($errors) < 40) {
                    $errors[] = 'Zeile ' . ($line > 0 ? (string) $line : '?')
                        . ': Anhang ' . $original . ' fehlt im Staging.';
                }
                continue;
            }
            try {
                $fileId = (int) $attachFile($voucherId, $path, $original, $userId);
                if ($fileId > 0) {
                    $linked++;
                }
            } catch (Throwable $e) {
                if (count($errors) < 40) {
                    $errors[] = 'Zeile ' . ($line > 0 ? (string) $line : '?')
                        . ': Anhang ' . $original . ' — ' . $e->getMessage();
                }
            }
        }

        return $linked;
    }

    /**
     * @param array<string, mixed> $fileGroup
     * @return array{files: list<array{path: string, name: string}>, errors: list<string>}
     */
    private static function collectAttachmentUploadFiles(array $fileGroup, string $tmpRoot): array
    {
        $incoming = $tmpRoot . '/incoming';
        $expanded = $tmpRoot . '/expanded';
        @mkdir($incoming, 0775, true);
        @mkdir($expanded, 0775, true);

        $errors = [];
        $names = $fileGroup['name'] ?? null;
        $uploads = [];
        if (is_array($names)) {
            foreach ($names as $index => $originalName) {
                $error = (int) ($fileGroup['error'][$index] ?? UPLOAD_ERR_NO_FILE);
                if ($error === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $uploads[] = [
                    'name' => (string) $originalName,
                    'tmp_name' => (string) ($fileGroup['tmp_name'][$index] ?? ''),
                    'error' => $error,
                    'size' => (int) ($fileGroup['size'][$index] ?? 0),
                ];
            }
        } elseif (isset($fileGroup['name'])) {
            if ((int) ($fileGroup['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $uploads[] = [
                    'name' => (string) ($fileGroup['name'] ?? ''),
                    'tmp_name' => (string) ($fileGroup['tmp_name'] ?? ''),
                    'error' => (int) ($fileGroup['error'] ?? UPLOAD_ERR_NO_FILE),
                    'size' => (int) ($fileGroup['size'] ?? 0),
                ];
            }
        }

        $collected = [];
        foreach ($uploads as $upload) {
            if (count($collected) >= VoucherDraftImportService::MAX_FILES_PER_REQUEST) {
                $errors[] = 'Upload-Limit erreicht (max. '
                    . VoucherDraftImportService::MAX_FILES_PER_REQUEST . ' Dateien).';
                break;
            }
            $name = basename((string) ($upload['name'] ?? 'anhang'));
            if ((int) ($upload['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                $errors[] = $name . ': Upload fehlgeschlagen.';
                continue;
            }
            $tmp = (string) ($upload['tmp_name'] ?? '');
            if ($tmp === '' || !is_uploaded_file($tmp)) {
                // Selftest/CLI: erlauben wenn Datei lesbar (kein is_uploaded_file)
                if ($tmp === '' || !is_file($tmp) || !is_readable($tmp)) {
                    $errors[] = $name . ': ungültiger Upload.';
                    continue;
                }
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $safe = preg_replace('/[^A-Za-z0-9._\-]+/', '_', $name) ?: 'upload.bin';
            $dest = $incoming . '/' . $safe;
            $n = 1;
            while (is_file($dest)) {
                $dest = $incoming . '/' . $n . '_' . $safe;
                $n++;
            }
            if (!@copy($tmp, $dest)) {
                $errors[] = $name . ': Zwischenspeicher fehlgeschlagen.';
                continue;
            }

            if (VoucherDraftImportService::isZipExtension($ext)) {
                $zipResult = VoucherDraftImportService::expandZipToDir($dest, $expanded, count($collected));
                foreach ($zipResult['errors'] as $err) {
                    $errors[] = $err;
                }
                foreach ($zipResult['files'] as $item) {
                    if (count($collected) >= VoucherDraftImportService::MAX_FILES_PER_REQUEST) {
                        break;
                    }
                    $collected[] = $item;
                }
                @unlink($dest);
                continue;
            }

            if (!VoucherDraftImportService::isAllowedExtension($ext)) {
                $errors[] = $name . ': Dateityp nicht erlaubt.';
                @unlink($dest);
                continue;
            }
            $size = (int) filesize($dest);
            if ($size <= 0 || $size > VoucherFileStorage::MAX_BYTES) {
                $errors[] = $name . ': Datei zu groß oder leer (max. 25 MB).';
                @unlink($dest);
                continue;
            }
            $collected[] = ['path' => $dest, 'name' => $name];
        }

        return [
            'files' => $collected,
            'errors' => $errors,
        ];
    }

    private static function removeDirectoryRecursive(string $dir): void
    {
        if ($dir === '' || !is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                self::removeDirectoryRecursive($path);
            } elseif (is_file($path)) {
                @unlink($path);
            }
        }
        @rmdir($dir);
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
