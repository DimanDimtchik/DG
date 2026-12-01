<?php
declare(strict_types=1);

/**
 * Contact File Storage.
 */
final class ContactFileStorage
{
    private const MAX_BYTES = 10_485_760;

    /** @var array<string, string> */
    private const MIME_MAP = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    /**
     * Liefert das Basisverzeichnis für Belegdateien
     * @return string
     */
    public static function baseDir(): string
    {
        return DG_ROOT . '/storage/contacts';
    }

    /**
     * emptyFiles.
     *
     * @return array<string, array<string, string>|list<array<string, string>>>
     */
        public static function emptyFiles(): array
    {
        $files = [];
        foreach (array_keys(EmployeeData::allDocumentTypes()) as $type) {
            $files[$type] = self::isMultiType($type) ? [] : [];
        }

        return $files;
    }

    /**
     * isMultiType
     * @param string $type
     * @return bool
     */
    public static function isMultiType(string $type): bool
    {
        return isset(EmployeeData::multiDocumentTypes()[$type]);
    }

        /**
     * normalizeFiles
     * @param mixed $raw Rohdaten
     * @return array
     */
    public static function normalizeFiles(mixed $raw): array
    {
        if (!is_array($raw)) {
            return self::emptyFiles();
        }

        $out = self::emptyFiles();
        foreach (EmployeeData::documentTypes() + EmployeeData::disabilityDocumentTypes() as $type => $label) {
            $entry = $raw[$type] ?? [];
            if (!is_array($entry) || empty($entry['path'])) {
                continue;
            }
            $out[$type] = self::normalizeSingleEntry($entry);
        }

        foreach (EmployeeData::multiDocumentTypes() as $type => $label) {
            $entries = $raw[$type] ?? [];
            if (!is_array($entries)) {
                continue;
            }
            $list = [];
            foreach ($entries as $entry) {
                if (!is_array($entry) || empty($entry['path'])) {
                    continue;
                }
                $list[] = self::normalizeSingleEntry($entry);
            }
            $out[$type] = $list;
        }

        return $out;
    }

        /**
     * normalizeSingleEntry
     * @param array $entry
     * @return array
     */
    private static function normalizeSingleEntry(array $entry): array
    {
        return [
            'path' => (string) $entry['path'],
            'original_name' => (string) ($entry['original_name'] ?? basename((string) $entry['path'])),
            'uploaded_at' => (string) ($entry['uploaded_at'] ?? ''),
            'mime' => (string) ($entry['mime'] ?? ''),
        ];
    }

        /**
     * PHP liefert $_FILES['employee_files'] als
     * name/type/tmp_name/error/size → [feld => …], nicht als [feld => name/…].
     * Mobile/API kann bereits typ-schlüsselige Arrays übergeben — die bleiben unverändert.
     *
     * @param array<string, mixed> $uploads Roh-$_FILES['employee_files'] oder bereits umgebaut
     * @return array<string, array<string, mixed>>
     */
    public static function reshapePhpFilesField(array $uploads): array
    {
        if ($uploads === []) {
            return [];
        }

        $isPhpShape = isset($uploads['name'], $uploads['tmp_name'], $uploads['error'], $uploads['size'])
            && (is_array($uploads['name']) || is_string($uploads['name']));
        if (!$isPhpShape) {
            return $uploads;
        }

        $names = $uploads['name'];
        if (!is_array($names)) {
            return [];
        }

        $out = [];
        foreach ($names as $type => $nameVal) {
            if (!is_string($type) || $type === '') {
                continue;
            }
            $out[$type] = [
                'name' => $nameVal,
                'type' => $uploads['type'][$type] ?? (is_array($nameVal) ? [] : ''),
                'tmp_name' => $uploads['tmp_name'][$type] ?? (is_array($nameVal) ? [] : ''),
                'error' => $uploads['error'][$type] ?? (is_array($nameVal) ? [] : UPLOAD_ERR_NO_FILE),
                'size' => $uploads['size'][$type] ?? (is_array($nameVal) ? [] : 0),
            ];
        }

        return $out;
    }

    /**
     * Verarbeitet hochgeladene Belegdateien
     * @param int $contactId Kontakt-ID
     * @param array $uploads
     * @param array $existing Bestehende Hinweisdaten
     * @return array<string, array<string, string>|list<array<string, string>>>
     * @throws RuntimeException
     */
    public static function processUploads(int $contactId, array $uploads, array $existing): array
    {
        $uploads = self::reshapePhpFilesField($uploads);
        $files = self::normalizeFiles($existing);
        $dir = self::contactDir($contactId);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Upload-Verzeichnis konnte nicht erstellt werden.');
        }

        foreach (EmployeeData::documentTypes() + EmployeeData::disabilityDocumentTypes() as $type => $label) {
            if (!isset($uploads[$type]) || !is_array($uploads[$type])) {
                continue;
            }
            $files[$type] = self::processSingleUpload($contactId, $type, $uploads[$type], $label, $files[$type] ?? []);
        }

        foreach (EmployeeData::multiDocumentTypes() as $type => $label) {
            if (!isset($uploads[$type]) || !is_array($uploads[$type])) {
                continue;
            }
            $existingList = is_array($files[$type] ?? null) ? $files[$type] : [];
            $files[$type] = self::processMultiUpload($contactId, $type, $uploads[$type], $label, $existingList);
        }

        return $files;
    }

        /**
     * processSingleUpload
     * @param int $contactId Kontakt-ID
     * @param string $type
     * @param array $file
     * @param string $label
     * @param array $existingEntry
     * @return array<string, string>
     * @throws InvalidArgumentException
     */
    private static function processSingleUpload(int $contactId, string $type, array $file, string $label, array $existingEntry): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return is_array($existingEntry) && isset($existingEntry['path']) ? $existingEntry : [];
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Upload fehlgeschlagen: ' . $label);
        }

        $stored = self::storeUploadedFile($contactId, $type, $file, $label);
        if (!empty($existingEntry['path'])) {
            self::deletePath((string) $existingEntry['path']);
        }

        return $stored;
    }

        /**
     * processMultiUpload
     * @param int $contactId Kontakt-ID
     * @param string $type
     * @param array $fileGroup Upload-Dateigruppe
     * @param string $label
     * @param array $existingList
     * @return list<array<string, string>>
     * @throws InvalidArgumentException
     */
    private static function processMultiUpload(int $contactId, string $type, array $fileGroup, string $label, array $existingList): array
    {
        $names = $fileGroup['name'] ?? null;
        if (!is_array($names)) {
            return $existingList;
        }

        foreach ($names as $index => $originalName) {
            $error = (int) ($fileGroup['error'][$index] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $file = [
                'name' => $originalName,
                'type' => $fileGroup['type'][$index] ?? '',
                'tmp_name' => $fileGroup['tmp_name'][$index] ?? '',
                'error' => $error,
                'size' => $fileGroup['size'][$index] ?? 0,
            ];

            if ($error !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('Upload fehlgeschlagen: ' . $label);
            }

            $existingList[] = self::storeUploadedFile($contactId, $type, $file, $label);
        }

        return $existingList;
    }

        /**
     * storeUploadedFile
     * @param int $contactId Kontakt-ID
     * @param string $type
     * @param array $file
     * @param string $label
     * @return array
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    private static function storeUploadedFile(int $contactId, string $type, array $file, string $label): array
    {
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Datei zu groß (max. 10 MB): ' . $label);
        }

        $original = (string) ($file['name'] ?? 'upload');
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (!isset(self::MIME_MAP[$ext])) {
            throw new InvalidArgumentException('Dateityp nicht erlaubt (PDF, JPG, PNG, WEBP): ' . $label);
        }

        $storedName = $type . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $relative = 'contacts/' . $contactId . '/' . $storedName;
        $target = self::baseDir() . '/' . $contactId . '/' . $storedName;

        if (!move_uploaded_file((string) $file['tmp_name'], $target)) {
            throw new RuntimeException('Datei konnte nicht gespeichert werden: ' . $label);
        }

        return [
            'path' => $relative,
            'original_name' => $original,
            'uploaded_at' => date('c'),
            'mime' => self::MIME_MAP[$ext],
        ];
    }

    /**
     * Löst einen relativen Pfad in einen absoluten Dateipfad auf
     * @param string $relativePath
     * @return ?string
     */
    public static function resolveAbsolute(string $relativePath): ?string
    {
        $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
        if (!preg_match('#^contacts/\d+/[a-z0-9_.-]+$#i', $relativePath)) {
            return null;
        }
        $absolute = DG_ROOT . '/storage/' . $relativePath;
        if (!is_file($absolute)) {
            return null;
        }

        return $absolute;
    }

        /**
     * encodeFiles
     * @param array $files
     * @return string
     */
    public static function encodeFiles(array $files): string
    {
        $out = [];
        foreach ($files as $type => $entry) {
            if (self::isMultiType($type)) {
                if (is_array($entry) && $entry !== [] && !isset($entry['path'])) {
                    $out[$type] = $entry;
                }
                continue;
            }
            if (is_array($entry) && !empty($entry['path'])) {
                $out[$type] = $entry;
            }
        }

        return json_encode($out, JSON_UNESCAPED_UNICODE);
    }

        /**
     * deleteAll
     * @param array $files
     * @return void
     */
    public static function deleteAll(array $files): void
    {
        foreach ($files as $type => $entry) {
            if (self::isMultiType($type)) {
                if (!is_array($entry)) {
                    continue;
                }
                foreach ($entry as $item) {
                    if (!empty($item['path'])) {
                        self::deletePath((string) $item['path']);
                    }
                }
                continue;
            }
            if (is_array($entry) && !empty($entry['path'])) {
                self::deletePath((string) $entry['path']);
            }
        }
    }

    /**
     * Speichert eine erzeugte Binärdatei (z. B. Vertrags-PDF) und ersetzt ggf. den bisherigen Eintrag.
     *
     * @param array<string, string> $existingEntry
     * @return array{path: string, original_name: string, uploaded_at: string, mime: string}
     */
    public static function storeBinaryDocument(
        int $contactId,
        string $type,
        string $binary,
        string $originalName,
        string $mime = 'application/pdf',
        array $existingEntry = []
    ): array {
        if ($contactId <= 0) {
            throw new InvalidArgumentException('Ungültige Kontakt-ID.');
        }
        if ($binary === '') {
            throw new InvalidArgumentException('Leere Datei.');
        }
        if (strlen($binary) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Datei zu groß (max. 10 MB).');
        }
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext === '' || !isset(self::MIME_MAP[$ext])) {
            $ext = 'pdf';
            $mime = 'application/pdf';
            $originalName = pathinfo($originalName, PATHINFO_FILENAME) . '.pdf';
        }
        if ($mime === '') {
            $mime = self::MIME_MAP[$ext];
        }

        $dir = self::contactDir($contactId);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Upload-Verzeichnis konnte nicht erstellt werden.');
        }

        $storedName = $type . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $relative = 'contacts/' . $contactId . '/' . $storedName;
        $target = $dir . '/' . $storedName;
        if (file_put_contents($target, $binary) === false) {
            throw new RuntimeException('Datei konnte nicht gespeichert werden.');
        }

        if (!empty($existingEntry['path'])) {
            self::deletePath((string) $existingEntry['path']);
        }

        return [
            'path' => $relative,
            'original_name' => $originalName,
            'uploaded_at' => date('c'),
            'mime' => $mime,
        ];
    }

    /**
     * Hängt eine Binärdatei an einen Multi-Dokument-Typ (Liste) an.
     *
     * @param list<array<string, string>> $existingList
     * @return array{entry: array{path: string, original_name: string, uploaded_at: string, mime: string}, index: int, list: list<array<string, string>>}
     */
    public static function appendBinaryDocument(
        int $contactId,
        string $type,
        string $binary,
        string $originalName,
        string $mime = 'application/pdf',
        array $existingList = []
    ): array {
        $entry = self::storeBinaryDocument($contactId, $type, $binary, $originalName, $mime, []);
        $list = [];
        foreach ($existingList as $item) {
            if (is_array($item) && !empty($item['path'])) {
                $list[] = $item;
            }
        }
        $list[] = $entry;

        return [
            'entry' => $entry,
            'index' => count($list) - 1,
            'list' => $list,
        ];
    }

    /**
     * contactDir
     * @param int $contactId Kontakt-ID
     * @return string
     */
    private static function contactDir(int $contactId): string
    {
        return self::baseDir() . '/' . $contactId;
    }

    /**
     * deletePath
     * @param string $relativePath
     * @return void
     */
    private static function deletePath(string $relativePath): void
    {
        $absolute = self::resolveAbsolute($relativePath);
        if ($absolute !== null) {
            @unlink($absolute);
        }
    }
}
