<?php
declare(strict_types=1);

/**
 * BI8c — Preview + Entwurf-Write für Lexoffice/sevDesk-Struktur-CSV (OPOS).
 * Kein Auto-Buchen, kein Auto-Kontakt; Kontakt nur als BI5-Vorschlag in der Preview.
 *
 * Spec: docs/BELEGE-IMPORT-REST-PLAN.md § BI8a/BI8c.
 */
final class VoucherOposCsvImportService
{
    public const SOURCE = 'opos_csv';

    public const PENDING_KEY = 'crm_opos_csv_import_pending';

    public const MAX_UPLOAD_BYTES = 10_485_760; // 10 MB

    /**
     * @return list<string>
     */
    public static function allowedExtensions(): array
    {
        return ['csv', 'xlsx'];
    }

    public static function acceptAttribute(): string
    {
        return '.csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }

    public static function isAllowedFilename(string $filename): bool
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        return $ext !== '' && in_array($ext, self::allowedExtensions(), true);
    }

    public static function stagingDir(): string
    {
        return DG_STORAGE . '/belege-import/opos';
    }

    public static function userPhraseReviewDrafts(): string
    {
        return VoucherDraftImportService::userPhraseReviewDrafts();
    }

    public static function userMessageDraftsCreated(int $count): string
    {
        return VoucherDraftImportService::userMessageDraftsCreated($count);
    }

    /**
     * Notes/Herkunft ohne Plan-Codes (Review-Erkennung).
     */
    public static function notesForRow(array $row, string $filename): string
    {
        $line = (int) ($row['line'] ?? 0);
        $parts = [
            'Quelle: ' . VoucherOposCsvParser::SOURCE_LABEL,
            'Dateiname: ' . $filename,
            'Zeile: ' . ($line > 0 ? (string) $line : '—'),
        ];

        $hints = is_array($row['hints'] ?? null) ? $row['hints'] : [];
        foreach ($hints as $hint) {
            $hint = trim((string) $hint);
            if ($hint !== '') {
                $parts[] = $hint;
            }
        }

        $contactHint = trim((string) ($row['contact_match_hint'] ?? ''));
        if ($contactHint !== '') {
            $parts[] = 'Kontakt-Vorschlag: ' . $contactHint;
        }

        $dup = (int) ($row['duplicate_voucher_id'] ?? 0);
        if ($dup > 0) {
            $parts[] = 'Hinweis: gleiche Belegnummer bereits vorhanden (#' . $dup . ').';
        }

        $parts[] = 'PDF-Original ggf. separat nachreichen — ' . self::userPhraseReviewDrafts() . '.';

        return implode("\n", $parts);
    }

    /**
     * Draft-Payload aus Parser-Zeile (ohne contact_id).
     *
     * @param array<string, mixed> $row Preview-/Parser-Zeile
     * @return array<string, mixed>
     */
    public static function draftPayloadForRow(array $row, string $filename): array
    {
        $voucherType = (string) ($row['voucher_type'] ?? 'expense');
        if ($voucherType !== 'income' && $voucherType !== 'expense') {
            $voucherType = 'expense';
        }

        $supplier = trim((string) ($row['contact_name'] ?? ''));
        if ($supplier === '') {
            $supplier = 'Import (offen)';
        }

        $description = trim((string) ($row['description'] ?? ''));
        if ($description === '') {
            $description = 'Import aus CSV: ' . $filename;
        } else {
            $description = mb_substr($description, 0, 500);
        }

        $payload = [
            'voucher_type' => $voucherType,
            'supplier_name' => $supplier,
            'invoice_number' => (string) ($row['invoice_number'] ?? ''),
            'description' => $description,
            'notes' => self::notesForRow($row, $filename),
        ];

        if (!empty($row['voucher_date'])) {
            $payload['voucher_date'] = (string) $row['voucher_date'];
        }

        if (isset($row['gross_amount']) && $row['gross_amount'] !== null) {
            $payload['gross_amount'] = (float) $row['gross_amount'];
        }
        if (isset($row['net_amount']) && $row['net_amount'] !== null) {
            $payload['net_amount'] = (float) $row['net_amount'];
        }
        if (isset($row['tax_amount']) && $row['tax_amount'] !== null) {
            $payload['tax_amount'] = (float) $row['tax_amount'];
        }
        if (isset($row['tax_rate']) && $row['tax_rate'] !== null && $row['tax_rate'] !== '') {
            $payload['tax_rate'] = (int) $row['tax_rate'];
        }

        $account = trim((string) ($row['account_number_resolved'] ?? ''));
        if ($account !== '') {
            $payload['account_number'] = $account;
        }

        return $payload;
    }

    /**
     * Preview aus Datei: Parser + Kontakt-Vorschlag + Konto-Check + Duplikat-Hinweis.
     *
     * @param array{treat_all_as_open?: bool} $options
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   filename: string,
     *   has_status_column: bool,
     *   needs_treat_all_as_open: bool,
     *   rows: list<array<string, mixed>>,
     *   stats: array{total: int, candidates: int, skipped: int, gaps: int, creatable: int, duplicates: int}
     * }
     */
    public static function buildPreview(string $path, array $options = []): array
    {
        $parsed = VoucherOposCsvParser::parseFile($path, $options);
        $filename = $parsed['filename'] !== '' ? $parsed['filename'] : basename($path);
        $needsTreat = !$parsed['ok']
            && is_string($parsed['error'])
            && str_contains($parsed['error'], 'Status-Spalte fehlt');

        if (!$parsed['ok']) {
            return [
                'ok' => false,
                'error' => $parsed['error'],
                'filename' => $filename,
                'has_status_column' => (bool) ($parsed['has_status_column'] ?? false),
                'needs_treat_all_as_open' => $needsTreat,
                'rows' => [],
                'stats' => [
                    'total' => 0,
                    'candidates' => 0,
                    'skipped' => 0,
                    'gaps' => 0,
                    'creatable' => 0,
                    'duplicates' => 0,
                ],
            ];
        }

        $contacts = self::loadContactsForMatch();
        $rows = [];
        $creatable = 0;
        $duplicates = 0;

        foreach ($parsed['rows'] as $row) {
            $enriched = self::enrichPreviewRow($row, $contacts, $filename);
            $rows[] = $enriched;
            if (!empty($enriched['can_create'])) {
                $creatable++;
            }
            if ((int) ($enriched['duplicate_voucher_id'] ?? 0) > 0) {
                $duplicates++;
            }
        }

        $stats = $parsed['stats'];
        $stats['creatable'] = $creatable;
        $stats['duplicates'] = $duplicates;

        return [
            'ok' => true,
            'error' => null,
            'filename' => $filename,
            'has_status_column' => (bool) $parsed['has_status_column'],
            'needs_treat_all_as_open' => false,
            'rows' => $rows,
            'stats' => $stats,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param list<array<string, mixed>> $contacts
     * @return array<string, mixed>
     */
    public static function enrichPreviewRow(array $row, array $contacts, string $filename = ''): array
    {
        $row['contact_match'] = null;
        $row['contact_match_hint'] = null;
        $row['contact_match_ambiguous'] = false;
        $row['account_number_resolved'] = null;
        $row['account_hint'] = null;
        $row['duplicate_voucher_id'] = null;
        $row['can_create'] = false;
        $row['create_block_reason'] = null;

        if (empty($row['import_candidate'])) {
            $row['create_block_reason'] = (string) ($row['skip_reason'] ?? 'Übersprungen');

            return $row;
        }

        $match = VoucherContactMatchService::suggest([
            'vat_id' => (string) ($row['vat_id'] ?? ''),
            'name' => (string) ($row['contact_name'] ?? ''),
            'supplier_number' => (string) ($row['partner_number'] ?? ''),
        ], $contacts);

        $items = $match['items'] ?? [];
        if (count($items) === 1) {
            $row['contact_match'] = $items[0];
            $row['contact_match_hint'] = (string) ($items[0]['label'] ?? '')
                . ' (' . VoucherContactMatchService::matchKeyLabel((string) ($items[0]['match_key'] ?? '')) . ')';
            $row['contact_match_ambiguous'] = false;
        } elseif (count($items) > 1) {
            $row['contact_match'] = null;
            $row['contact_match_hint'] = VoucherContactMatchService::HINT_AMBIGUOUS;
            $row['contact_match_ambiguous'] = true;
        } else {
            $row['contact_match_hint'] = VoucherContactMatchService::HINT_EMPTY;
        }

        $rawAccount = trim((string) ($row['account_number'] ?? ''));
        if ($rawAccount !== '') {
            if (self::databaseReady()) {
                $found = ChartAccountRepository::findByNumber($rawAccount);
                if ($found !== null) {
                    $row['account_number_resolved'] = (string) ($found['account_number'] ?? $rawAccount);
                } else {
                    $row['account_hint'] = 'Konto nicht im Kontenrahmen — bitte später wählen.';
                }
            } else {
                // Selftest ohne DB: Rohwert als Vorschlag belassen
                $row['account_number_resolved'] = $rawAccount;
            }
        }

        $invoice = trim((string) ($row['invoice_number'] ?? ''));
        $voucherType = (string) ($row['voucher_type'] ?? '');
        if ($invoice !== '' && ($voucherType === 'income' || $voucherType === 'expense') && self::databaseReady()) {
            $existing = VoucherRepository::findByInvoiceNumberAndType($invoice, $voucherType);
            if ($existing !== null && (int) ($existing['id'] ?? 0) > 0) {
                $row['duplicate_voucher_id'] = (int) $existing['id'];
                $row['create_block_reason'] = 'Belegnummer bereits vorhanden';
                $row['can_create'] = false;

                return $row;
            }
        }

        $row['can_create'] = true;

        return $row;
    }

    /**
     * Entwürfe aus Preview-Datei anlegen (nur can_create-Zeilen).
     *
     * @param array{treat_all_as_open?: bool} $options
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   imported: int,
     *   skipped: int,
     *   duplicates: int,
     *   voucher_ids: list<int>,
     *   errors: list<string>,
     *   message: string,
     *   preview: array<string, mixed>|null
     * }
     */
    public static function createDraftsFromFile(string $path, ?int $userId = null, array $options = []): array
    {
        $preview = self::buildPreview($path, $options);
        if (!$preview['ok']) {
            return [
                'ok' => false,
                'error' => $preview['error'],
                'imported' => 0,
                'skipped' => 0,
                'duplicates' => (int) ($preview['stats']['duplicates'] ?? 0),
                'voucher_ids' => [],
                'errors' => $preview['error'] !== null ? [(string) $preview['error']] : [],
                'message' => (string) ($preview['error'] ?? 'Vorschau fehlgeschlagen.'),
                'preview' => $preview,
            ];
        }

        $filename = (string) $preview['filename'];
        $imported = 0;
        $skipped = 0;
        $duplicates = 0;
        $voucherIds = [];
        $errors = [];

        foreach ($preview['rows'] as $row) {
            if (empty($row['can_create'])) {
                $skipped++;
                if ((int) ($row['duplicate_voucher_id'] ?? 0) > 0) {
                    $duplicates++;
                }
                continue;
            }

            try {
                $payload = self::draftPayloadForRow($row, $filename);
                $id = VoucherRepository::createDraft($payload, $userId);
                $voucherIds[] = $id;
                $imported++;
            } catch (Throwable $e) {
                $skipped++;
                $line = (int) ($row['line'] ?? 0);
                $errors[] = 'Zeile ' . ($line > 0 ? (string) $line : '?') . ': ' . $e->getMessage();
            }
        }

        if ($imported > 0 && $skipped === 0 && $errors === []) {
            $message = self::userMessageDraftsCreated($imported);
        } elseif ($imported > 0) {
            $message = VoucherDraftImportService::userMessageDraftsPartial($imported, $skipped);
        } else {
            $message = self::userMessageDraftsCreated(0);
            if ($duplicates > 0) {
                $message .= ' Doppelte Belegnummern wurden übersprungen.';
            } elseif ($errors !== []) {
                $message .= ' ' . $errors[0];
            } elseif ((int) ($preview['stats']['candidates'] ?? 0) === 0) {
                $message = 'Keine offenen Posten zum Übernehmen gefunden.';
            }
        }

        return [
            'ok' => $imported > 0,
            'error' => $imported === 0 && $errors !== [] ? $errors[0] : null,
            'imported' => $imported,
            'skipped' => $skipped,
            'duplicates' => $duplicates,
            'voucher_ids' => $voucherIds,
            'errors' => $errors,
            'message' => $message,
            'preview' => $preview,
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
            return ['ok' => false, 'path' => null, 'filename' => $name, 'error' => 'Nur CSV oder Excel (.xlsx) erlaubt.'];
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
     * Pending-Vorschau in Settings (Pfad + Optionen).
     *
     * @param array{treat_all_as_open?: bool} $options
     */
    public static function storePending(string $path, string $filename, array $options = []): void
    {
        if (!Database::isConfigured()) {
            return;
        }
        SettingsStore::set(self::PENDING_KEY, [
            'staged_at' => date('c'),
            'path' => $path,
            'filename' => $filename,
            'treat_all_as_open' => !empty($options['treat_all_as_open']),
            'status' => 'preview',
        ]);
    }

    /**
     * @return array{path: string, filename: string, treat_all_as_open: bool}|null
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
            'treat_all_as_open' => !empty($raw['treat_all_as_open']),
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
            $base = 'opos.csv';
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
