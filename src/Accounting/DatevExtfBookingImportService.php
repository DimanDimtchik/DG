<?php
declare(strict_types=1);

/**
 * DATEV EXTF Buchungsstapel: Preview (BI9c) + Übernahme in manuelle Buchungsstapel (BI9d).
 * Kein stilles Auto-Journal, kein Konten-/Kontakt-Anlegen.
 *
 * Spec: docs/BELEGE-IMPORT-REST-PLAN.md § BI9a/c/d.
 */
final class DatevExtfBookingImportService
{
    public const SOURCE = 'datev_extf_booking';

    /** Ledger-source für ManualLedgerService (a-z0-9_, max. 32). */
    public const LEDGER_SOURCE = 'datev_extf';

    public const PENDING_KEY = 'crm_datev_extf_booking_pending';

    public const LAST_HASH_KEY = 'crm_datev_extf_booking_last_hash';

    public const IMPORTED_HASH_KEY = 'crm_datev_extf_booking_imported_hash';

    public const MAX_UPLOAD_BYTES = 10_485_760; // 10 MB

    /**
     * @return list<string>
     */
    public static function allowedExtensions(): array
    {
        return ['csv', 'txt'];
    }

    public static function acceptAttribute(): string
    {
        return '.csv,.txt,text/csv,text/plain';
    }

    public static function isAllowedFilename(string $filename): bool
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        return $ext !== '' && in_array($ext, self::allowedExtensions(), true);
    }

    public static function stagingDir(): string
    {
        return DG_ROOT . '/storage/belege-import/datev-extf';
    }

    public static function userPhrasePreviewOnly(): string
    {
        return 'Nur Prüfung — es wird noch nichts gebucht.';
    }

    public static function userHintMissingReceipts(): string
    {
        return 'Belege ggf. separat ablegen — der Buchungsstapel enthält oft keine PDF-Originale.';
    }

    public static function userPhraseCommitConfirm(): string
    {
        return 'Als manuelle Buchung übernehmen';
    }

    public static function userMessageCommitted(int $lineCount, int $batchCount): string
    {
        if ($lineCount <= 0) {
            return 'Keine Buchungszeilen übernommen.';
        }
        $lines = $lineCount === 1 ? '1 Zeile' : $lineCount . ' Zeilen';
        $batches = $batchCount === 1 ? '1 manuellen Buchungsstapel' : $batchCount . ' manuelle Buchungsstapel';

        return 'Übernommen: ' . $lines . ' in ' . $batches
            . '. Unter „Manuelle Buchungen“ prüfbar; bei Bedarf stornierbar.';
    }

    /**
     * Zeile ist für Übernahme geeignet (Kandidat + Konten im SKR + Datum/Seite).
     *
     * @param array<string, mixed> $row
     */
    public static function rowIsCommitable(array $row): bool
    {
        if (empty($row['import_candidate'])) {
            return false;
        }
        if (($row['account_exists'] ?? null) === false) {
            return false;
        }
        if (($row['contra_exists'] ?? null) === false) {
            return false;
        }
        $account = trim((string) ($row['account_number'] ?? ''));
        $contra = trim((string) ($row['contra_account'] ?? ''));
        if ($account === '' || $contra === '') {
            return false;
        }
        if (($row['side'] ?? '') !== 'debit' && ($row['side'] ?? '') !== 'credit') {
            return false;
        }
        if (!isset($row['amount']) || abs((float) $row['amount']) < 0.005) {
            return false;
        }
        $date = trim((string) ($row['posting_date'] ?? ''));

        return $date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1;
    }

    /**
     * Commit-Plan aus Preview: übernehmbare Zeilen, Summen, Bestätigungsbedarf.
     *
     * @param array<string, mixed> $preview
     * @return array<string, mixed>
     */
    public static function buildCommitPlan(array $preview): array
    {
        $lines = [];
        $skipped = 0;
        $sumSoll = 0.0;
        $sumHaben = 0.0;
        $blockReasons = [];

        foreach (is_array($preview['rows'] ?? null) ? $preview['rows'] : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (!self::rowIsCommitable($row)) {
                $skipped++;
                continue;
            }
            $amount = abs((float) $row['amount']);
            $side = (string) $row['side'];
            if ($side === 'debit') {
                $sumSoll = round($sumSoll + $amount, 2);
            } else {
                $sumHaben = round($sumHaben + $amount, 2);
            }
            $taxKey = trim((string) ($row['tax_key'] ?? ''));
            if (($row['tax_key_known'] ?? null) === false) {
                $taxKey = '';
            }
            $lines[] = [
                'line' => (int) ($row['line'] ?? 0),
                'account_number' => (string) $row['account_number'],
                'contra_account' => (string) $row['contra_account'],
                'side' => $side,
                'amount' => $amount,
                'tax_key' => $taxKey,
                'description' => mb_substr(trim((string) ($row['description'] ?? '')), 0, 120),
                'document_field1' => mb_substr(trim((string) ($row['document_field1'] ?? '')), 0, 36),
                'document_field2' => mb_substr(trim((string) ($row['document_field2'] ?? '')), 0, 36),
                'posting_date' => (string) $row['posting_date'],
            ];
        }

        $balanced = abs($sumSoll - $sumHaben) < 0.005;
        $commitable = count($lines);
        if ($commitable < 2) {
            $blockReasons[] = 'Mindestens zwei ausgeglichene Buchungszeilen mit gültigen Konten nötig.';
        } elseif (!$balanced) {
            $blockReasons[] = 'Übernehmbare Zeilen sind nicht ausgeglichen (Soll '
                . number_format($sumSoll, 2, ',', '.') . ' € / Haben '
                . number_format($sumHaben, 2, ',', '.') . ' €).';
        }

        $mismatch = ($preview['consultant_match'] ?? null) === false
            || ($preview['client_match'] ?? null) === false;
        $hash = (string) ($preview['content_hash'] ?? '');
        $alreadyImported = $hash !== '' && $hash === self::loadImportedContentHash();

        return [
            'ok' => $blockReasons === [] && $commitable >= 2 && $balanced,
            'lines' => $lines,
            'stats' => [
                'commitable' => $commitable,
                'skipped' => $skipped,
                'sum_soll' => $sumSoll,
                'sum_haben' => $sumHaben,
                'balanced' => $balanced,
            ],
            'requires_mismatch_confirm' => $mismatch,
            'requires_duplicate_confirm' => $alreadyImported,
            'block_reasons' => $blockReasons,
            'filename' => (string) ($preview['filename'] ?? ''),
            'content_hash' => $hash,
        ];
    }

    /**
     * @param array<string, mixed> $plan
     * @param array{confirm_mismatch?: bool, confirm_duplicate?: bool} $options
     */
    public static function assertCommitAllowed(array $plan, array $options = []): void
    {
        if (empty($plan['ok'])) {
            $reasons = is_array($plan['block_reasons'] ?? null) ? $plan['block_reasons'] : [];
            throw new InvalidArgumentException(
                $reasons !== [] ? (string) $reasons[0] : 'Übernahme nicht möglich.'
            );
        }
        if (!empty($plan['requires_mismatch_confirm']) && empty($options['confirm_mismatch'])) {
            throw new InvalidArgumentException(
                'Berater- oder Mandantennummer weicht ab — bitte „trotzdem übernehmen“ bestätigen.'
            );
        }
        if (!empty($plan['requires_duplicate_confirm']) && empty($options['confirm_duplicate'])) {
            throw new InvalidArgumentException(
                'Dieser Stapel wurde schon übernommen — bitte Doppelübernahme ausdrücklich bestätigen.'
            );
        }
    }

    /**
     * Übernahme Pending-Datei → manuelle Buchungsstapel (explizite Bestätigung).
     *
     * @param array{
     *   confirm_mismatch?: bool,
     *   confirm_duplicate?: bool,
     *   consultant_number?: string,
     *   client_number?: string,
     *   account_exists?: callable(string): bool|null
     * } $options
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   imported: int,
     *   skipped: int,
     *   batch_ids: list<int>,
     *   message: string,
     *   plan: array<string, mixed>|null
     * }
     */
    public static function commitPending(?int $userId, array $options = []): array
    {
        $pending = self::loadPending();
        if ($pending === null) {
            return [
                'ok' => false,
                'error' => 'Keine Vorschau-Datei mehr vorhanden — bitte erneut hochladen.',
                'imported' => 0,
                'skipped' => 0,
                'batch_ids' => [],
                'message' => 'Keine Vorschau-Datei mehr vorhanden — bitte erneut hochladen.',
                'plan' => null,
            ];
        }

        return self::commitFromFile($pending['path'], $userId, array_merge($options, [
            'filename' => $pending['filename'],
        ]));
    }

    /**
     * @param array{
     *   confirm_mismatch?: bool,
     *   confirm_duplicate?: bool,
     *   consultant_number?: string,
     *   client_number?: string,
     *   account_exists?: callable(string): bool|null,
     *   filename?: string
     * } $options
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   imported: int,
     *   skipped: int,
     *   batch_ids: list<int>,
     *   message: string,
     *   plan: array<string, mixed>|null
     * }
     */
    public static function commitFromFile(string $path, ?int $userId, array $options = []): array
    {
        if (!Database::isConfigured()) {
            throw new RuntimeException('Datenbank nicht verbunden.');
        }

        $preview = self::buildPreview($path, $options);
        if (!$preview['ok']) {
            return [
                'ok' => false,
                'error' => (string) ($preview['error'] ?? 'Vorschau fehlgeschlagen.'),
                'imported' => 0,
                'skipped' => 0,
                'batch_ids' => [],
                'message' => (string) ($preview['error'] ?? 'Vorschau fehlgeschlagen.'),
                'plan' => null,
            ];
        }
        if (!empty($options['filename'])) {
            $preview['filename'] = (string) $options['filename'];
        }

        $plan = self::buildCommitPlan($preview);
        try {
            self::assertCommitAllowed($plan, $options);
        } catch (InvalidArgumentException $e) {
            return [
                'ok' => false,
                'error' => $e->getMessage(),
                'imported' => 0,
                'skipped' => (int) ($plan['stats']['skipped'] ?? 0),
                'batch_ids' => [],
                'message' => $e->getMessage(),
                'plan' => $plan,
            ];
        }

        $byYear = [];
        foreach ($plan['lines'] as $line) {
            $year = (int) substr((string) $line['posting_date'], 0, 4);
            $byYear[$year][] = $line;
        }

        $filename = (string) ($plan['filename'] !== '' ? $plan['filename'] : basename($path));
        $batchIds = [];
        $imported = 0;

        try {
            foreach ($byYear as $year => $yearLines) {
                $dates = array_map(static fn (array $l): string => (string) $l['posting_date'], $yearLines);
                sort($dates);
                $batchDate = (string) end($dates);
                $desc = 'DATEV-Buchungsstapel: ' . $filename
                    . ' (' . count($yearLines) . ' Zeilen, Hash '
                    . substr((string) $plan['content_hash'], 0, 12) . '…)';
                $batchIds[] = ManualLedgerService::createBatch(
                    $batchDate,
                    $desc,
                    $yearLines,
                    $userId,
                    self::LEDGER_SOURCE
                );
                $imported += count($yearLines);
            }
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'error' => $e->getMessage(),
                'imported' => 0,
                'skipped' => (int) ($plan['stats']['skipped'] ?? 0),
                'batch_ids' => $batchIds,
                'message' => $e->getMessage(),
                'plan' => $plan,
            ];
        }

        $hash = (string) ($plan['content_hash'] ?? '');
        if ($hash !== '') {
            self::rememberImportedContentHash($hash);
            self::rememberContentHash($hash);
        }

        $details = json_encode([
            'filename' => $filename,
            'content_hash' => $hash,
            'imported' => $imported,
            'skipped' => (int) ($plan['stats']['skipped'] ?? 0),
            'batch_ids' => $batchIds,
            'sum_soll' => $plan['stats']['sum_soll'] ?? 0,
            'sum_haben' => $plan['stats']['sum_haben'] ?? 0,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        AuditLog::record(
            'datev_extf_booking_imported',
            $userId,
            is_string($details) ? $details : null
        );

        self::clearPending(true);

        return [
            'ok' => true,
            'error' => null,
            'imported' => $imported,
            'skipped' => (int) ($plan['stats']['skipped'] ?? 0),
            'batch_ids' => $batchIds,
            'message' => self::userMessageCommitted($imported, count($batchIds)),
            'plan' => $plan,
        ];
    }

    public static function rememberImportedContentHash(string $hash): void
    {
        $hash = trim($hash);
        if ($hash === '' || !Database::isConfigured()) {
            return;
        }
        SettingsStore::set(self::IMPORTED_HASH_KEY, [
            'content_hash' => $hash,
            'imported_at' => date('c'),
        ]);
    }

    public static function loadImportedContentHash(): string
    {
        if (!Database::isConfigured()) {
            return '';
        }
        $raw = SettingsStore::get(self::IMPORTED_HASH_KEY, null);
        if (!is_array($raw)) {
            return '';
        }

        return trim((string) ($raw['content_hash'] ?? ''));
    }

    /**
     * Account-Exists-Callback für den aktiven Instanz-SKR (oder injizierter Override).
     *
     * @param callable(string): bool|null $override
     * @return callable(string): bool|null
     */
    public static function accountExistsCallback(?callable $override = null): ?callable
    {
        if (is_callable($override)) {
            return $override;
        }
        if (!Database::isConfigured()) {
            return null;
        }

        return static function (string $accountNumber): bool {
            return ChartAccountRepository::findByNumber($accountNumber) !== null;
        };
    }

    /**
     * Parser-Optionen aus Instanz-Einstellungen (+ optional Overrides).
     *
     * @param array{
     *   consultant_number?: string,
     *   client_number?: string,
     *   account_exists?: callable(string): bool|null,
     *   known_tax_keys?: list<string>|null
     * } $options
     * @return array{
     *   consultant_number: string,
     *   client_number: string,
     *   account_exists: callable(string): bool|null,
     *   known_tax_keys?: list<string>|null
     * }
     */
    public static function parserOptions(array $options = []): array
    {
        $cfg = DatevExportSettings::config();
        $consultant = array_key_exists('consultant_number', $options)
            ? DatevExportSettings::sanitizeNumber((string) $options['consultant_number'])
            : $cfg['consultant_number'];
        $client = array_key_exists('client_number', $options)
            ? DatevExportSettings::sanitizeNumber((string) $options['client_number'])
            : $cfg['client_number'];

        $accountExists = self::accountExistsCallback(
            isset($options['account_exists']) && is_callable($options['account_exists'])
                ? $options['account_exists']
                : null
        );

        $out = [
            'consultant_number' => $consultant,
            'client_number' => $client,
            'account_exists' => $accountExists,
        ];
        if (array_key_exists('known_tax_keys', $options)) {
            $out['known_tax_keys'] = $options['known_tax_keys'];
        }

        return $out;
    }

    /**
     * Preview aus Datei: Parser + SKR-Abgleich + Berater/Mandant + Hash-Warnung.
     *
     * @param array{
     *   consultant_number?: string,
     *   client_number?: string,
     *   account_exists?: callable(string): bool|null,
     *   known_tax_keys?: list<string>|null,
     *   previous_content_hash?: string|null
     * } $options
     * @return array<string, mixed>
     */
    public static function buildPreview(string $path, array $options = []): array
    {
        $parserOptions = self::parserOptions($options);
        $parsed = DatevExtfBookingParser::parseFile($path, $parserOptions);
        $filename = $parsed['filename'] !== '' ? (string) $parsed['filename'] : basename($path);

        if (!$parsed['ok']) {
            return self::failedPreview(
                $filename,
                (string) ($parsed['error'] ?? 'Vorschau fehlgeschlagen.'),
                is_array($parsed['meta'] ?? null) ? $parsed['meta'] : null,
                is_array($parsed['warnings'] ?? null) ? $parsed['warnings'] : [],
                (string) ($parsed['content_hash'] ?? '')
            );
        }

        $warnings = is_array($parsed['warnings'] ?? null) ? $parsed['warnings'] : [];
        $expected = [
            'consultant_number' => (string) $parserOptions['consultant_number'],
            'client_number' => (string) $parserOptions['client_number'],
        ];
        $meta = is_array($parsed['meta'] ?? null) ? $parsed['meta'] : [];

        if ($expected['consultant_number'] === '' || $expected['client_number'] === '') {
            $warnings[] = 'Berater-/Mandantennummer in den Einstellungen fehlen — Abgleich nur eingeschränkt möglich.';
        }

        $hash = (string) ($parsed['content_hash'] ?? '');
        // Nur explizit übergeben (POST-Upload); nicht aus Settings nachladen —
        // sonst warnt die gleiche Pending-Vorschau beim Reload fälschlich als Duplikat.
        $previousHash = trim((string) ($options['previous_content_hash'] ?? ''));
        $duplicateHash = $hash !== '' && $previousHash !== '' && hash_equals($previousHash, $hash);
        if ($duplicateHash) {
            $warnings[] = 'Gleicher Dateiinhalt wurde schon einmal geprüft — bei Übernahme Doppelbuchung vermeiden.';
        }

        $rows = [];
        $accountGaps = 0;
        $contraGaps = 0;
        $unknownTaxKeys = 0;
        $gapRows = 0;

        foreach (is_array($parsed['rows'] ?? null) ? $parsed['rows'] : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $enriched = self::enrichPreviewRow($row);
            $rows[] = $enriched;
            if (!empty($enriched['has_skr_gap'])) {
                $gapRows++;
            }
            if (($enriched['account_exists'] ?? null) === false) {
                $accountGaps++;
            }
            if (($enriched['contra_exists'] ?? null) === false) {
                $contraGaps++;
            }
            if (($enriched['tax_key_known'] ?? null) === false) {
                $unknownTaxKeys++;
            }
        }

        $stats = is_array($parsed['stats'] ?? null) ? $parsed['stats'] : [
            'total' => 0,
            'candidates' => 0,
            'skipped' => 0,
            'sum_soll' => 0.0,
            'sum_haben' => 0.0,
        ];
        $sumSoll = round((float) ($stats['sum_soll'] ?? 0), 2);
        $sumHaben = round((float) ($stats['sum_haben'] ?? 0), 2);
        $balanced = abs($sumSoll - $sumHaben) < 0.005;
        if (!$balanced && (int) ($stats['candidates'] ?? 0) > 0) {
            $warnings[] = 'Soll und Haben der übernehmbaren Zeilen sind nicht gleich — Stapel prüfen.';
        }

        $stats['account_gaps'] = $accountGaps;
        $stats['contra_gaps'] = $contraGaps;
        $stats['unknown_tax_keys'] = $unknownTaxKeys;
        $stats['gap_rows'] = $gapRows;
        $stats['balanced'] = $balanced;
        $stats['previewable'] = (int) ($stats['candidates'] ?? 0);

        return [
            'ok' => true,
            'error' => null,
            'filename' => $filename,
            'content_hash' => $hash,
            'duplicate_hash' => $duplicateHash,
            'meta' => $meta,
            'expected' => $expected,
            'warnings' => array_values(array_unique($warnings)),
            'consultant_match' => $parsed['consultant_match'] ?? null,
            'client_match' => $parsed['client_match'] ?? null,
            'rows' => $rows,
            'stats' => $stats,
            'source_label' => DatevExtfBookingParser::SOURCE_LABEL,
            'write_enabled' => false,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function enrichPreviewRow(array $row): array
    {
        $gaps = is_array($row['gaps'] ?? null) ? array_map('strval', $row['gaps']) : [];
        $hasSkrGap = ($row['account_exists'] ?? null) === false
            || ($row['contra_exists'] ?? null) === false
            || in_array('account', $gaps, true)
            || in_array('contra', $gaps, true);

        $status = 'Übersprungen';
        if (!empty($row['import_candidate'])) {
            $status = $hasSkrGap ? 'Konto prüfen' : 'Vorschau ok';
        } elseif (!empty($row['skip_reason'])) {
            $status = (string) $row['skip_reason'];
        }

        $row['has_skr_gap'] = $hasSkrGap;
        $row['preview_status'] = $status;

        return $row;
    }

    /**
     * @param list<string> $warnings
     * @param array<string, mixed>|null $meta
     * @return array<string, mixed>
     */
    private static function failedPreview(
        string $filename,
        string $error,
        ?array $meta = null,
        array $warnings = [],
        string $hash = ''
    ): array {
        return [
            'ok' => false,
            'error' => $error,
            'filename' => $filename,
            'content_hash' => $hash,
            'duplicate_hash' => false,
            'meta' => $meta,
            'expected' => DatevExportSettings::config(),
            'warnings' => $warnings,
            'consultant_match' => null,
            'client_match' => null,
            'rows' => [],
            'stats' => [
                'total' => 0,
                'candidates' => 0,
                'skipped' => 0,
                'sum_soll' => 0.0,
                'sum_haben' => 0.0,
                'account_gaps' => 0,
                'contra_gaps' => 0,
                'unknown_tax_keys' => 0,
                'gap_rows' => 0,
                'balanced' => true,
                'previewable' => 0,
            ],
            'source_label' => DatevExtfBookingParser::SOURCE_LABEL,
            'write_enabled' => false,
        ];
    }

    /**
     * Upload nach Staging legen.
     *
     * @param array<string, mixed> $fileGroup einzelnes $_FILES-Feld
     * @return array{ok: bool, path: string|null, filename: string|null, error: string|null}
     */
    public static function stageUploadedFile(array $fileGroup): array
    {
        self::ensureStagingDir();
        $error = (int) ($fileGroup['error'] ?? UPLOAD_ERR_NO_FILE);
        $name = basename((string) ($fileGroup['name'] ?? ''));
        if ($error === UPLOAD_ERR_NO_FILE || $name === '') {
            return ['ok' => false, 'path' => null, 'filename' => null, 'error' => 'Keine Datei hochgeladen.'];
        }
        if ($error !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'path' => null, 'filename' => $name, 'error' => 'Upload fehlgeschlagen (Code ' . $error . ').'];
        }
        if (!self::isAllowedFilename($name)) {
            return ['ok' => false, 'path' => null, 'filename' => $name, 'error' => 'Nur CSV oder TXT (DATEV-Buchungsstapel) erlaubt.'];
        }
        $tmp = (string) ($fileGroup['tmp_name'] ?? '');
        $size = (int) ($fileGroup['size'] ?? 0);
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'path' => null, 'filename' => $name, 'error' => 'Ungültiger Upload.'];
        }
        if ($size <= 0 || $size > self::MAX_UPLOAD_BYTES) {
            @unlink($tmp);

            return ['ok' => false, 'path' => null, 'filename' => $name, 'error' => 'Datei zu groß oder leer (max. 10 MB).'];
        }

        $target = self::stagingDir() . '/' . self::uniqueName($name);
        if (!@move_uploaded_file($tmp, $target)) {
            @unlink($tmp);

            return ['ok' => false, 'path' => null, 'filename' => $name, 'error' => 'Speichern im Staging fehlgeschlagen.'];
        }
        @chmod($target, 0644);

        return ['ok' => true, 'path' => $target, 'filename' => $name, 'error' => null];
    }

    /**
     * Lokale Kopie für Selftest / Smoke (kein is_uploaded_file).
     */
    public static function stageLocalCopy(string $absolutePath, ?string $asName = null): string
    {
        self::ensureStagingDir();
        if (!is_file($absolutePath) || !is_readable($absolutePath)) {
            throw new InvalidArgumentException('Quelldatei nicht lesbar.');
        }
        $name = $asName !== null && $asName !== '' ? basename($asName) : basename($absolutePath);
        $target = self::stagingDir() . '/' . self::uniqueName($name);
        if (!@copy($absolutePath, $target)) {
            throw new RuntimeException('Staging-Kopie fehlgeschlagen.');
        }
        @chmod($target, 0644);

        return $target;
    }

    /**
     * Pending-Vorschau in Settings (Pfad + Hash).
     */
    public static function storePending(string $path, string $filename, string $contentHash = ''): void
    {
        if (!Database::isConfigured()) {
            return;
        }
        SettingsStore::set(self::PENDING_KEY, [
            'staged_at' => date('c'),
            'path' => $path,
            'filename' => $filename,
            'content_hash' => $contentHash,
            'status' => 'preview',
        ]);
        if ($contentHash !== '') {
            self::rememberContentHash($contentHash);
        }
    }

    /**
     * @return array{path: string, filename: string, content_hash: string}|null
     */
    public static function loadPending(): ?array
    {
        if (!Database::isConfigured()) {
            return null;
        }
        $raw = SettingsStore::get(self::PENDING_KEY, null);
        if (!is_array($raw)) {
            return null;
        }
        $path = (string) ($raw['path'] ?? '');
        if ($path === '' || !is_file($path)) {
            return null;
        }

        return [
            'path' => $path,
            'filename' => (string) ($raw['filename'] ?? basename($path)),
            'content_hash' => (string) ($raw['content_hash'] ?? ''),
        ];
    }

    public static function clearPending(bool $deleteFile = true): void
    {
        $pending = null;
        if (Database::isConfigured()) {
            $raw = SettingsStore::get(self::PENDING_KEY, null);
            if (is_array($raw)) {
                $pending = $raw;
            }
            SettingsStore::set(self::PENDING_KEY, [
                'status' => 'cleared',
                'cleared_at' => date('c'),
            ]);
        }
        if ($deleteFile && is_array($pending)) {
            $path = (string) ($pending['path'] ?? '');
            if ($path !== '' && is_file($path)) {
                @unlink($path);
            }
        }
    }

    public static function rememberContentHash(string $hash): void
    {
        $hash = trim($hash);
        if ($hash === '' || !Database::isConfigured()) {
            return;
        }
        SettingsStore::set(self::LAST_HASH_KEY, [
            'content_hash' => $hash,
            'seen_at' => date('c'),
        ]);
    }

    public static function loadLastContentHash(): string
    {
        if (!Database::isConfigured()) {
            return '';
        }
        $raw = SettingsStore::get(self::LAST_HASH_KEY, null);
        if (!is_array($raw)) {
            return '';
        }

        return trim((string) ($raw['content_hash'] ?? ''));
    }

    private static function ensureStagingDir(): void
    {
        $dir = self::stagingDir();
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Staging-Verzeichnis konnte nicht angelegt werden.');
        }
    }

    private static function uniqueName(string $originalName): string
    {
        $base = basename($originalName);
        $base = preg_replace('/[^\w.\- ()äöüÄÖÜß]+/u', '_', $base) ?? $base;
        $base = trim($base);
        if ($base === '' || $base === '.' || $base === '..') {
            $base = 'datev-extf.csv';
        }
        $dir = self::stagingDir();
        $candidate = $base;
        $n = 0;
        while (is_file($dir . '/' . $candidate)) {
            $n++;
            $candidate = pathinfo($base, PATHINFO_FILENAME) . '_' . $n
                . (pathinfo($base, PATHINFO_EXTENSION) !== '' ? '.' . pathinfo($base, PATHINFO_EXTENSION) : '');
        }

        return $candidate;
    }
}
