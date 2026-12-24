<?php
declare(strict_types=1);

/**
 * Freies Foto am Bearbeitungskopf, ohne Kriterium.
 * Ablage unter dem Kopf. Nur anhängen, kein Löschen aus der Oberfläche.
 */
final class OrderJobPhotoStorage
{
    public const MAX_BYTES = 26_214_400; // 25 MB

    /** @var array<string, string> */
    private const MIME_MAP = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    public static function baseDir(): string
    {
        return DG_STORAGE . '/order-jobs';
    }

    public static function acceptAttribute(): string
    {
        return '.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp';
    }

    public static function tableReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT 1 FROM dg_order_job_photos LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param array<string, mixed> $fileField $_FILES['job_photo']
     * @return array<string, mixed>
     */
    public static function storeUpload(int $jobId, array $fileField, ?int $userId = null): array
    {
        if ($jobId < 1) {
            throw new InvalidArgumentException('Auftrag fehlt.');
        }
        if (!self::tableReady()) {
            throw new RuntimeException('Die Fotoablage am Auftrag ist noch nicht angelegt.');
        }

        $item = self::normalizeUpload($fileField);
        if ($item === null) {
            throw new InvalidArgumentException('Bitte ein Foto auswählen.');
        }

        $ext = self::extensionForUpload($item['name'], $item['tmp']);
        if ($ext === null) {
            throw new InvalidArgumentException(
                'Ungültiger Dateityp („' . $item['name'] . '“). Erlaubt: JPEG, PNG, WebP.'
            );
        }
        if ($item['size'] < 1 || $item['size'] > self::MAX_BYTES) {
            throw new InvalidArgumentException(
                'Datei „' . $item['name'] . '“: Größe 1 Byte bis 25 MB.'
            );
        }

        $dir = self::jobDir($jobId);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Foto-Verzeichnis konnte nicht erstellt werden.');
        }

        $storedName = 'job-' . bin2hex(random_bytes(16)) . '.' . $ext;
        $relative = 'order-jobs/' . $jobId . '/' . $storedName;
        $dest = $dir . DIRECTORY_SEPARATOR . $storedName;
        self::placeUpload($item['tmp'], $dest, $item['name']);
        @chmod($dest, 0640);

        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_order_job_photos
                (job_id, original_name, stored_path, created_by)
             VALUES
                (:job_id, :original_name, :stored_path, :created_by)'
        );
        $stmt->bindValue('job_id', $jobId, PDO::PARAM_INT);
        $stmt->bindValue('original_name', self::safeOriginalName($item['name']));
        $stmt->bindValue('stored_path', $relative);
        if ($userId !== null && $userId > 0) {
            $stmt->bindValue('created_by', $userId, PDO::PARAM_INT);
        } else {
            $stmt->bindValue('created_by', null, PDO::PARAM_NULL);
        }
        $stmt->execute();

        $photoId = (int) Database::pdo()->lastInsertId();
        $row = self::find($photoId);
        if ($row === null) {
            throw new RuntimeException('Foto nach dem Speichern nicht lesbar.');
        }

        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listForJob(int $jobId): array
    {
        if ($jobId < 1 || !self::tableReady()) {
            return [];
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id, job_id, original_name, stored_path, created_at, created_by
             FROM dg_order_job_photos
             WHERE job_id = :job
             ORDER BY id ASC'
        );
        $stmt->execute(['job' => $jobId]);

        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            if (is_array($row)) {
                $rows[] = self::normalizeRow($row);
            }
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(int $photoId): ?array
    {
        if ($photoId < 1 || !self::tableReady()) {
            return null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id, job_id, original_name, stored_path, created_at, created_by
             FROM dg_order_job_photos
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $photoId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::normalizeRow($row) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findForJob(int $jobId, int $photoId): ?array
    {
        $row = self::find($photoId);
        if ($row === null || (int) ($row['job_id'] ?? 0) !== $jobId) {
            return null;
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function absolutePath(array $row): string
    {
        $relative = str_replace('\\', '/', (string) ($row['stored_path'] ?? ''));
        $relative = ltrim($relative, '/');
        if ($relative === '' || str_contains($relative, '..')) {
            return '';
        }
        if (!str_starts_with($relative, 'order-jobs/')) {
            return '';
        }

        return DG_STORAGE . '/' . $relative;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function mimeForRow(array $row): string
    {
        $path = (string) ($row['stored_path'] ?? '');
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }

        return self::MIME_MAP[$ext] ?? 'application/octet-stream';
    }

    public static function sendDownload(int $jobId, int $photoId): void
    {
        $row = self::findForJob($jobId, $photoId);
        if ($row === null) {
            throw new RuntimeException('Foto nicht gefunden.');
        }
        $path = self::absolutePath($row);
        if ($path === '' || !is_file($path)) {
            throw new RuntimeException('Datei fehlt auf dem Server.');
        }
        $name = self::safeOriginalName((string) ($row['original_name'] ?? 'foto.bin'));
        $mime = self::mimeForRow($row);
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $name) . '"');
        header('Content-Length: ' . (string) filesize($path));
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    private static function jobDir(int $jobId): string
    {
        return self::baseDir() . DIRECTORY_SEPARATOR . $jobId;
    }

    /**
     * @param array<string, mixed> $fileField
     * @return array{name: string, tmp: string, size: int, type: string}|null
     */
    private static function normalizeUpload(array $fileField): ?array
    {
        if (!isset($fileField['name'])) {
            return null;
        }

        $err = (int) ($fileField['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($err !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Upload fehlgeschlagen.');
        }

        $tmp = (string) ($fileField['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp)) {
            throw new InvalidArgumentException('Upload fehlgeschlagen.');
        }

        return [
            'name' => (string) $fileField['name'],
            'tmp' => $tmp,
            'size' => (int) ($fileField['size'] ?? 0),
            'type' => (string) ($fileField['type'] ?? ''),
        ];
    }

    private static function placeUpload(string $tmp, string $dest, string $name): void
    {
        if (!move_uploaded_file($tmp, $dest)) {
            if (!is_uploaded_file($tmp) && is_file($tmp)) {
                if (!@copy($tmp, $dest)) {
                    throw new RuntimeException('Upload von „' . $name . '“ fehlgeschlagen.');
                }
            } else {
                throw new RuntimeException('Upload von „' . $name . '“ fehlgeschlagen.');
            }
        }
    }

    private static function extensionForUpload(string $originalName, string $tmpPath): ?string
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }
        if (!isset(self::MIME_MAP[$ext])) {
            return null;
        }
        if (!is_file($tmpPath)) {
            return null;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detected = (string) $finfo->file($tmpPath);
        $expected = self::MIME_MAP[$ext];
        if ($detected !== '' && $detected !== $expected) {
            if (!($ext === 'jpg' && in_array($detected, ['image/jpeg', 'image/pjpeg'], true))) {
                return null;
            }
        }

        return $ext;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function normalizeRow(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'job_id' => (int) ($row['job_id'] ?? 0),
            'original_name' => (string) ($row['original_name'] ?? ''),
            'stored_path' => (string) ($row['stored_path'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'created_by' => (int) ($row['created_by'] ?? 0),
        ];
    }

    private static function safeOriginalName(string $name): string
    {
        $base = basename(str_replace(["\0", '\\'], '', $name));
        $base = preg_replace('/[^\p{L}\p{N}\.\-_ ()]+/u', '_', $base) ?? 'foto';
        if ($base === '') {
            $base = 'foto';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($base, 0, 255);
        }

        return substr($base, 0, 255);
    }
}
