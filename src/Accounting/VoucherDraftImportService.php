<?php
declare(strict_types=1);

/**
 * Gemeinsamer Kern: Belegdatei → Entwurf + Anhang (Install + CRM).
 * Keine Buchung, kein Kontakt-Anlegen, kein OCR.
 *
 * BI2b — API-Aktion für BI2c: {@see self::API_ACTION}
 * BI7a — Install-Entry: {@see InstallVoucherImporter} (Pending-Key Install getrennt).
 */
final class VoucherDraftImportService
{
    public const SOURCE_INSTALL = 'install_import';
    public const SOURCE_CRM = 'crm_import';

    public const BATCH_SIZE = 8;
    public const MAX_FILES_PER_REQUEST = 40;
    public const MAX_ZIP_BYTES = 104_857_600; // 100 MB
    public const MAX_ZIP_ENTRIES = 100;

    public const PENDING_KEY_CRM = 'crm_voucher_import_pending';
    /** Nur Dokumentation — Schreibzugriff bleibt in InstallVoucherImporter. */
    public const PENDING_KEY_INSTALL = 'install_voucher_import_pending';

    /** POST /api/voucher?action=… (UI in BI2c) */
    public const API_ACTION = 'crm_draft_import';

    /**
     * Erlaubte Nutzdatei-Endungen (identisch FileStorage / Install).
     *
     * @return list<string>
     */
    public static function allowedExtensions(): array
    {
        return VoucherFileStorage::allowedExtensions();
    }

    /** HTML accept inkl. ZIP für CRM-Massenupload. */
    public static function acceptAttribute(): string
    {
        return VoucherFileStorage::acceptAttribute() . ',.zip';
    }

    public static function isAllowedExtension(string $ext): bool
    {
        $ext = strtolower(ltrim($ext, '.'));

        return $ext !== '' && in_array($ext, self::allowedExtensions(), true);
    }

    public static function isZipExtension(string $ext): bool
    {
        return strtolower(ltrim($ext, '.')) === 'zip';
    }

    public static function isAllowedFilename(string $filename): bool
    {
        return self::isAllowedExtension(pathinfo($filename, PATHINFO_EXTENSION));
    }

    public static function labelFromFilename(string $name): string
    {
        $base = pathinfo($name, PATHINFO_FILENAME);
        $base = preg_replace('/[_\-]+/', ' ', $base) ?? $base;
        $base = trim($base);

        return $base !== '' ? mb_substr($base, 0, 191) : 'Import (offen)';
    }

    /** Gemeinsame Endnutzer-Formulierung (BI7b) — ohne Plan-Codes. */
    public static function userPhraseReviewDrafts(): string
    {
        return 'Importierte Entwürfe prüfen';
    }

    public static function userMessageDraftsCreated(int $count): string
    {
        if ($count < 1) {
            return 'Keine Beleg-Entwürfe angelegt.';
        }

        return sprintf(
            '%d Beleg-Entwürfe angelegt — bitte %s.',
            $count,
            self::userPhraseReviewDrafts()
        );
    }

    public static function userMessageDraftsPartial(int $imported, int $skipped): string
    {
        return sprintf(
            '%d Beleg-Entwürfe angelegt, %d übersprungen. Bitte %s.',
            $imported,
            $skipped,
            self::userPhraseReviewDrafts()
        );
    }

    /**
     * Entwurfsfelder ohne Kontakt/Betrag/Konto.
     *
     * @return array{voucher_type: string, supplier_name: string, description: string, notes: string}
     */
    public static function draftPayloadFor(string $originalName, string $source): array
    {
        $label = self::labelFromFilename($originalName);
        $review = self::userPhraseReviewDrafts();
        if ($source === self::SOURCE_INSTALL) {
            return [
                'voucher_type' => 'expense',
                'supplier_name' => $label,
                'description' => 'Import aus Installation: ' . $originalName,
                'notes' => "Belegdatei aus Installationsimport.\nDateiname: {$originalName}\nBitte Kontakt, Betrag und Konto ergänzen — {$review}.",
            ];
        }

        return [
            'voucher_type' => 'expense',
            'supplier_name' => $label,
            'description' => 'Import aus CRM: ' . $originalName,
            'notes' => "Belegdatei aus CRM-Import.\nDateiname: {$originalName}\nBitte Kontakt, Betrag und Konto ergänzen — {$review}.",
        ];
    }

    /**
     * Eine Datei → createDraft + attachFromPath. Keine Buchung.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function importOneFromPath(
        string $absolutePath,
        string $originalName,
        string $source = self::SOURCE_CRM,
        ?int $userId = null,
        bool $unlinkAfter = true
    ): int {
        $name = $originalName !== '' ? $originalName : basename($absolutePath);
        if (!self::isAllowedFilename($name)) {
            throw new InvalidArgumentException('Dateityp nicht erlaubt (PDF, JPG, PNG, WEBP, GIF, XML).');
        }
        if (!is_file($absolutePath) || !is_readable($absolutePath)) {
            throw new InvalidArgumentException('Quelldatei nicht lesbar.');
        }

        $source = self::normalizeSource($source);
        $voucherId = VoucherRepository::createDraft(self::draftPayloadFor($name, $source), $userId);
        VoucherFileStorage::attachFromPath($voucherId, $absolutePath, $name, $userId, $source);

        if ($unlinkAfter) {
            @unlink($absolutePath);
        }

        return $voucherId;
    }

    /**
     * Batch aus Verzeichnis (nur erlaubte Nutz-Endungen, flach).
     *
     * @return array{imported: int, skipped: int, errors: list<string>, voucher_ids: list<int>}
     */
    public static function importBatchFromDir(
        string $dir,
        string $source = self::SOURCE_CRM,
        ?int $userId = null,
        ?int $limit = null,
        ?string $failedDir = null
    ): array {
        $limit = $limit === null ? self::BATCH_SIZE : max(0, $limit);
        $files = array_slice(self::listAllowedFiles($dir), 0, $limit);
        $imported = 0;
        $skipped = 0;
        $errors = [];
        $voucherIds = [];
        $failed = $failedDir ?? (rtrim($dir, '/\\') . '/failed');

        foreach ($files as $path) {
            $name = basename($path);
            try {
                $voucherIds[] = self::importOneFromPath($path, $name, $source, $userId, true);
                $imported++;
            } catch (Throwable $e) {
                $skipped++;
                $errors[] = $name . ': ' . $e->getMessage();
                self::ensureDir($failed);
                @rename($path, rtrim($failed, '/\\') . '/' . $name);
            }
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'errors' => $errors,
            'voucher_ids' => $voucherIds,
        ];
    }

    /**
     * @return list<string> absolute paths, sorted
     */
    public static function listAllowedFiles(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }

        $files = [];
        foreach (new DirectoryIterator($dir) as $file) {
            if ($file->isDot() || !$file->isFile()) {
                continue;
            }
            if (!self::isAllowedExtension($file->getExtension())) {
                continue;
            }
            $files[] = $file->getPathname();
        }
        sort($files, SORT_STRING);

        return $files;
    }

    public static function stagingRoot(): string
    {
        return DG_ROOT . '/storage/belege-import';
    }

    public static function incomingDir(): string
    {
        return self::stagingRoot() . '/incoming';
    }

    public static function expandedDir(): string
    {
        return self::stagingRoot() . '/expanded';
    }

    public static function failedDir(): string
    {
        return self::stagingRoot() . '/failed';
    }

    /** Legt Staging-Unterordner an. */
    public static function ensureStagingDirs(): void
    {
        self::ensureDir(self::incomingDir());
        self::ensureDir(self::expandedDir());
        self::ensureDir(self::failedDir());
    }

    /**
     * Basename eines ZIP-Eintrags oder null wenn verboten (__MACOSX, .., Dotfiles, leer).
     */
    public static function safeZipEntryBasename(string $entryName): ?string
    {
        $normalized = str_replace('\\', '/', $entryName);
        if ($normalized === '' || str_contains($normalized, "\0")) {
            return null;
        }
        if (str_contains($normalized, '..')) {
            return null;
        }
        foreach (explode('/', $normalized) as $part) {
            if ($part === '__MACOSX' || str_starts_with($part, '._')) {
                return null;
            }
        }
        if (str_ends_with($normalized, '/')) {
            return null;
        }
        $base = basename($normalized);
        if ($base === '' || $base === '.' || $base === '..' || str_starts_with($base, '.')) {
            return null;
        }

        return $base;
    }

    /**
     * Entpackt erlaubte Nutzdateien flach nach $targetDir (kein ZIP-in-ZIP).
     *
     * @return array{files: list<array{path: string, name: string}>, errors: list<string>, extracted: int}
     */
    public static function expandZipToDir(string $zipPath, string $targetDir, int $alreadyCollected = 0): array
    {
        $errors = [];
        $files = [];
        $zipName = basename($zipPath);

        if (!class_exists(ZipArchive::class)) {
            return [
                'files' => [],
                'errors' => [$zipName . ': PHP-ZipArchive fehlt — ZIP-Import nicht möglich.'],
                'extracted' => 0,
            ];
        }

        $size = is_file($zipPath) ? (int) filesize($zipPath) : 0;
        if ($size <= 0) {
            return [
                'files' => [],
                'errors' => [$zipName . ': ZIP leer oder nicht lesbar.'],
                'extracted' => 0,
            ];
        }
        if ($size > self::MAX_ZIP_BYTES) {
            return [
                'files' => [],
                'errors' => [$zipName . ': ZIP zu groß (max. 100 MB).'],
                'extracted' => 0,
            ];
        }

        $remainingSlots = max(0, self::MAX_FILES_PER_REQUEST - $alreadyCollected);
        if ($remainingSlots === 0) {
            return [
                'files' => [],
                'errors' => [$zipName . ': Upload-Limit erreicht (max. ' . self::MAX_FILES_PER_REQUEST . ' Dateien).'],
                'extracted' => 0,
            ];
        }

        self::ensureDir($targetDir);
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return [
                'files' => [],
                'errors' => [$zipName . ': ZIP konnte nicht geöffnet werden.'],
                'extracted' => 0,
            ];
        }

        $candidateCount = 0;
        $extracted = 0;
        $zipCapHit = false;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $entryName = is_array($stat) ? (string) ($stat['name'] ?? '') : '';
            if ($entryName === '') {
                continue;
            }
            $base = self::safeZipEntryBasename($entryName);
            if ($base === null) {
                continue;
            }
            $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
            if (self::isZipExtension($ext)) {
                $errors[] = $zipName . ': innere ZIP-Datei übersprungen (' . $base . ').';
                continue;
            }
            if (!self::isAllowedExtension($ext)) {
                continue;
            }

            $candidateCount++;
            if ($candidateCount > self::MAX_ZIP_ENTRIES) {
                $zipCapHit = true;
                continue;
            }
            if ($extracted >= $remainingSlots) {
                $errors[] = $zipName . ': Upload-Limit erreicht (max. ' . self::MAX_FILES_PER_REQUEST . ' Dateien).';
                break;
            }

            $entrySize = is_array($stat) ? (int) ($stat['size'] ?? 0) : 0;
            if ($entrySize <= 0 || $entrySize > VoucherFileStorage::MAX_BYTES) {
                $errors[] = $base . ': Datei zu groß oder leer (max. 25 MB).';
                continue;
            }

            $stream = $zip->getStream($entryName);
            if ($stream === false) {
                $errors[] = $base . ': ZIP-Eintrag nicht lesbar.';
                continue;
            }

            $safeStored = self::uniqueTargetName($targetDir, $base);
            $target = rtrim($targetDir, '/\\') . '/' . $safeStored;
            $out = fopen($target, 'wb');
            if ($out === false) {
                fclose($stream);
                $errors[] = $base . ': Ziel konnte nicht geschrieben werden.';
                continue;
            }
            $written = stream_copy_to_stream($stream, $out);
            fclose($out);
            fclose($stream);
            if ($written === false || (int) $written !== $entrySize) {
                @unlink($target);
                $errors[] = $base . ': Entpacken fehlgeschlagen.';
                continue;
            }
            @chmod($target, 0644);
            $files[] = ['path' => $target, 'name' => $base];
            $extracted++;
        }
        $zip->close();

        if ($zipCapHit) {
            $errors[] = $zipName . ': ZIP zu viele Dateien (max. ' . self::MAX_ZIP_ENTRIES . ').';
        }

        return [
            'files' => $files,
            'errors' => $errors,
            'extracted' => $extracted,
        ];
    }

    /**
     * Incoming (Einzel + ZIP) → Expanded-Liste, max. MAX_FILES_PER_REQUEST.
     *
     * @return array{files: list<array{path: string, name: string}>, errors: list<string>}
     */
    public static function prepareCrmFilesFromIncoming(): array
    {
        self::ensureStagingDirs();
        $incoming = self::incomingDir();
        $expanded = self::expandedDir();
        $failed = self::failedDir();
        $errors = [];
        $collected = [];

        $entries = [];
        foreach (new DirectoryIterator($incoming) as $file) {
            if ($file->isDot() || !$file->isFile()) {
                continue;
            }
            $entries[] = $file->getPathname();
        }
        sort($entries, SORT_STRING);

        foreach ($entries as $path) {
            if (count($collected) >= self::MAX_FILES_PER_REQUEST) {
                $errors[] = basename($path) . ': Upload-Limit erreicht (max. ' . self::MAX_FILES_PER_REQUEST . ' Dateien).';
                self::moveToFailed($path, $failed);
                continue;
            }

            $name = basename($path);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            if (self::isZipExtension($ext)) {
                $result = self::expandZipToDir($path, $expanded, count($collected));
                foreach ($result['errors'] as $err) {
                    $errors[] = $err;
                }
                foreach ($result['files'] as $item) {
                    if (count($collected) >= self::MAX_FILES_PER_REQUEST) {
                        break;
                    }
                    $collected[] = $item;
                }
                if ($result['extracted'] > 0 && $result['files'] !== []) {
                    @unlink($path);
                } else {
                    self::moveToFailed($path, $failed);
                }
                continue;
            }

            if (!self::isAllowedExtension($ext)) {
                $errors[] = $name . ': Dateityp nicht erlaubt.';
                self::moveToFailed($path, $failed);
                continue;
            }

            $size = (int) filesize($path);
            if ($size <= 0 || $size > VoucherFileStorage::MAX_BYTES) {
                $errors[] = $name . ': Datei zu groß oder leer (max. 25 MB).';
                self::moveToFailed($path, $failed);
                continue;
            }

            $safeStored = self::uniqueTargetName($expanded, $name);
            $target = rtrim($expanded, '/\\') . '/' . $safeStored;
            if (!@rename($path, $target) && !@copy($path, $target)) {
                $errors[] = $name . ': Staging fehlgeschlagen.';
                self::moveToFailed($path, $failed);
                continue;
            }
            if (is_file($path)) {
                @unlink($path);
            }
            $collected[] = ['path' => $target, 'name' => $name];
        }

        return [
            'files' => $collected,
            'errors' => $errors,
        ];
    }

    /**
     * CRM: Incoming vorbereiten und einen Verarbeitungs-Batch (≤ BATCH_SIZE) importieren.
     * Weitere Dateien bleiben in expanded für Folgeläufe.
     *
     * @return array{
     *   done: bool,
     *   imported: int,
     *   skipped: int,
     *   errors: list<string>,
     *   voucher_ids: list<int>,
     *   message: string,
     *   prepared: int,
     *   remaining: int
     * }
     */
    public static function processCrmBatch(?int $userId = null, bool $prepareIncoming = true): array
    {
        self::ensureStagingDirs();
        $errors = [];
        if ($prepareIncoming) {
            $prepared = self::prepareCrmFilesFromIncoming();
            $errors = $prepared['errors'];
        }

        $batch = self::importBatchFromDir(
            self::expandedDir(),
            self::SOURCE_CRM,
            $userId,
            self::BATCH_SIZE,
            self::failedDir()
        );
        $errors = array_merge($errors, $batch['errors']);
        $remaining = count(self::listAllowedFiles(self::expandedDir()));
        $done = $remaining === 0 && self::incomingIsEmpty();

        $message = $done
            ? self::userMessageDraftsCreated(count($batch['voucher_ids']))
            : sprintf(
                'Belege importiert: %d, übersprungen: %d, noch offen: %d.',
                $batch['imported'],
                $batch['skipped'],
                $remaining
            );

        if (Database::isConfigured()) {
            self::updateCrmPendingSettings(
                $batch['imported'] + $batch['skipped'] + $remaining,
                $batch['imported'] + $batch['skipped'],
                $batch['voucher_ids'],
                array_values(array_slice($errors, -20)),
                $done ? ($batch['voucher_ids'] === [] && $errors !== [] ? 'partial' : 'done') : 'processing',
                $message
            );
        }

        return [
            'done' => $done,
            'imported' => $batch['imported'],
            'skipped' => $batch['skipped'],
            'errors' => $errors,
            'voucher_ids' => $batch['voucher_ids'],
            'message' => $message,
            'prepared' => $prepareIncoming ? count(self::listAllowedFiles(self::expandedDir())) + $batch['imported'] + $batch['skipped'] : 0,
            'remaining' => $remaining,
        ];
    }

    /**
     * Kopiert eine lokale Testdatei nach Incoming (kein is_uploaded_file).
     */
    public static function stageLocalCopy(string $absolutePath, ?string $asName = null): string
    {
        self::ensureStagingDirs();
        if (!is_file($absolutePath) || !is_readable($absolutePath)) {
            throw new InvalidArgumentException('Quelldatei nicht lesbar.');
        }
        $name = $asName !== null && $asName !== '' ? basename($asName) : basename($absolutePath);
        $target = self::incomingDir() . '/' . self::uniqueTargetName(self::incomingDir(), $name);
        if (!@copy($absolutePath, $target)) {
            throw new RuntimeException('Staging-Kopie fehlgeschlagen.');
        }
        @chmod($target, 0644);

        return $target;
    }

    /**
     * PHP-Upload ($_FILES-Eintrag, auch multiple) nach Incoming legen.
     * Erlaubt: Nutz-Endungen + zip.
     *
     * @param array<string, mixed> $fileGroup z. B. $_FILES['beleg_files']
     * @return array{staged: int, errors: list<string>}
     */
    public static function stageUploadedFiles(array $fileGroup): array
    {
        self::ensureStagingDirs();
        $incoming = self::incomingDir();
        $errors = [];
        $staged = 0;

        $names = $fileGroup['name'] ?? null;
        if (!is_array($names)) {
            if (!isset($fileGroup['name'])) {
                return ['staged' => 0, 'errors' => ['Keine Datei hochgeladen.']];
            }
            $names = [$fileGroup['name']];
            $tmpNames = [(string) ($fileGroup['tmp_name'] ?? '')];
            $errorsCodes = [(int) ($fileGroup['error'] ?? UPLOAD_ERR_NO_FILE)];
            $sizes = [(int) ($fileGroup['size'] ?? 0)];
        } else {
            $tmpNames = is_array($fileGroup['tmp_name'] ?? null) ? $fileGroup['tmp_name'] : [];
            $errorsCodes = is_array($fileGroup['error'] ?? null) ? $fileGroup['error'] : [];
            $sizes = is_array($fileGroup['size'] ?? null) ? $fileGroup['size'] : [];
        }

        foreach ($names as $i => $originalName) {
            $error = (int) ($errorsCodes[$i] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $name = basename((string) $originalName);
            if ($error !== UPLOAD_ERR_OK) {
                $errors[] = $name . ': Upload fehlgeschlagen (Code ' . $error . ').';
                continue;
            }
            $tmp = (string) ($tmpNames[$i] ?? '');
            if ($tmp === '' || !is_uploaded_file($tmp)) {
                $errors[] = $name . ': Ungültiger Upload.';
                continue;
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $size = (int) ($sizes[$i] ?? 0);
            if (self::isZipExtension($ext)) {
                if ($size <= 0 || $size > self::MAX_ZIP_BYTES) {
                    $errors[] = $name . ': ZIP zu groß oder leer (max. 100 MB).';
                    @unlink($tmp);
                    continue;
                }
            } elseif (self::isAllowedExtension($ext)) {
                if ($size <= 0 || $size > VoucherFileStorage::MAX_BYTES) {
                    $errors[] = $name . ': Datei zu groß oder leer (max. 25 MB).';
                    @unlink($tmp);
                    continue;
                }
            } else {
                $errors[] = $name . ': Dateityp nicht erlaubt.';
                @unlink($tmp);
                continue;
            }

            $target = $incoming . '/' . self::uniqueTargetName($incoming, $name);
            if (!@move_uploaded_file($tmp, $target)) {
                $errors[] = $name . ': Speichern im Staging fehlgeschlagen.';
                @unlink($tmp);
                continue;
            }
            @chmod($target, 0644);
            $staged++;
        }

        if ($staged === 0 && $errors === []) {
            $errors[] = 'Keine Datei hochgeladen.';
        }

        return ['staged' => $staged, 'errors' => $errors];
    }

    /**
     * Kompletter CRM-Upload: stage → expand → Batches bis leer / Cap.
     *
     * @param array<string, mixed> $fileGroup
     * @return array{
     *   imported: int,
     *   skipped: int,
     *   staged: int,
     *   errors: list<string>,
     *   voucher_ids: list<int>,
     *   message: string,
     *   done: bool
     * }
     */
    public static function importCrmUploads(array $fileGroup, ?int $userId = null): array
    {
        $stage = self::stageUploadedFiles($fileGroup);
        $errors = $stage['errors'];
        $staged = $stage['staged'];

        if ($staged === 0) {
            return [
                'imported' => 0,
                'skipped' => 0,
                'staged' => 0,
                'errors' => $errors,
                'voucher_ids' => [],
                'message' => $errors[0] ?? 'Keine Datei hochgeladen.',
                'done' => true,
            ];
        }

        $prep = self::prepareCrmFilesFromIncoming();
        $errors = array_merge($errors, $prep['errors']);

        $imported = 0;
        $skipped = 0;
        $voucherIds = [];
        $maxLoops = (int) ceil(self::MAX_FILES_PER_REQUEST / self::BATCH_SIZE) + 2;
        for ($i = 0; $i < $maxLoops; $i++) {
            if (self::listAllowedFiles(self::expandedDir()) === []) {
                break;
            }
            $batch = self::importBatchFromDir(
                self::expandedDir(),
                self::SOURCE_CRM,
                $userId,
                self::BATCH_SIZE,
                self::failedDir()
            );
            $imported += $batch['imported'];
            $skipped += $batch['skipped'];
            $voucherIds = array_merge($voucherIds, $batch['voucher_ids']);
            $errors = array_merge($errors, $batch['errors']);
        }

        $remaining = count(self::listAllowedFiles(self::expandedDir()));
        $done = $remaining === 0 && self::incomingIsEmpty();
        $voucherIds = array_values(array_unique(array_map('intval', $voucherIds)));

        if ($imported > 0 && $skipped === 0 && $errors === []) {
            $message = self::userMessageDraftsCreated($imported);
        } elseif ($imported > 0) {
            $message = self::userMessageDraftsPartial($imported, $skipped);
        } else {
            $message = self::userMessageDraftsCreated(0)
                . ($errors !== [] ? ' ' . $errors[0] : '');
        }

        if (Database::isConfigured()) {
            self::updateCrmPendingSettings(
                max($staged, $imported + $skipped + $remaining),
                $imported + $skipped,
                $voucherIds,
                array_values(array_slice($errors, -20)),
                $done ? ($voucherIds === [] && $errors !== [] ? 'partial' : 'done') : 'processing',
                $message
            );
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'staged' => $staged,
            'errors' => array_values($errors),
            'voucher_ids' => $voucherIds,
            'message' => $message,
            'done' => $done,
        ];
    }

    public static function normalizeSource(string $source): string
    {
        $source = mb_substr(trim($source), 0, 24);
        if ($source === self::SOURCE_INSTALL || $source === self::SOURCE_CRM || $source === 'upload') {
            return $source;
        }

        return self::SOURCE_CRM;
    }

    /**
     * @param list<int> $voucherIds
     * @param list<string> $errors
     */
    public static function updateCrmPendingSettings(
        int $fileCount,
        int $processed,
        array $voucherIds,
        array $errors,
        string $status,
        string $note
    ): void {
        $existing = SettingsStore::get(self::PENDING_KEY_CRM, []);
        if (!is_array($existing)) {
            $existing = [];
        }
        $prevIds = array_map('intval', is_array($existing['voucher_ids'] ?? null) ? $existing['voucher_ids'] : []);
        $allIds = array_values(array_unique(array_merge($prevIds, array_map('intval', $voucherIds))));

        SettingsStore::set(self::PENDING_KEY_CRM, [
            'staged_at' => date('c'),
            'path' => 'storage/belege-import',
            'status' => $status,
            'file_count' => $fileCount,
            'processed' => $processed,
            'voucher_ids' => $allIds,
            'errors' => array_values($errors),
            'note' => $note,
        ]);
    }

    private static function incomingIsEmpty(): bool
    {
        $dir = self::incomingDir();
        if (!is_dir($dir)) {
            return true;
        }
        foreach (new DirectoryIterator($dir) as $file) {
            if ($file->isDot() || !$file->isFile()) {
                continue;
            }

            return false;
        }

        return true;
    }

    private static function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Verzeichnis konnte nicht angelegt werden: ' . $dir);
        }
    }

    private static function moveToFailed(string $path, string $failedDir): void
    {
        if (!is_file($path)) {
            return;
        }
        self::ensureDir($failedDir);
        $name = basename($path);
        $target = rtrim($failedDir, '/\\') . '/' . self::uniqueTargetName($failedDir, $name);
        @rename($path, $target);
        if (is_file($path)) {
            @copy($path, $target);
            @unlink($path);
        }
    }

    private static function uniqueTargetName(string $dir, string $originalName): string
    {
        $base = basename($originalName);
        $base = preg_replace('/[^\w.\- ()äöüÄÖÜß]+/u', '_', $base) ?? $base;
        $base = trim($base);
        if ($base === '' || $base === '.' || $base === '..') {
            $base = 'beleg.bin';
        }
        $candidate = $base;
        $n = 0;
        while (is_file(rtrim($dir, '/\\') . '/' . $candidate)) {
            $n++;
            $candidate = pathinfo($base, PATHINFO_FILENAME) . '_' . $n
                . (pathinfo($base, PATHINFO_EXTENSION) !== '' ? '.' . pathinfo($base, PATHINFO_EXTENSION) : '');
        }

        return $candidate;
    }
}
