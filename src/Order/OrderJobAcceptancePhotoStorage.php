<?php
declare(strict_types=1);

/**
 * Fotonachweis zur Abnahme am Bearbeitungskopf.
 * Ablage unter dem Kopf, getrennt von Belegoriginalen. Nur anhängen, kein Löschen aus der Oberfläche.
 */
final class OrderJobAcceptancePhotoStorage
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
            Database::pdo()->query('SELECT 1 FROM dg_order_job_acceptance_photos LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Ein Foto am Kriterium speichern. Mehrere Aufrufe hängen an; nichts wird gelöscht.
     *
     * @param array<string, mixed> $fileField $_FILES['acceptance_photo']
     * @return array<string, mixed>
     */
    public static function storeUpload(int $jobId, int $itemId, array $fileField, ?int $userId = null): array
    {
        if ($jobId < 1 || $itemId < 1) {
            throw new InvalidArgumentException('Auftrag oder Kriterium fehlt.');
        }
        if (!self::tableReady()) {
            throw new RuntimeException('Die Fotoablage ist noch nicht angelegt.');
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

        $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
        $relative = 'order-jobs/' . $jobId . '/' . $storedName;
        $dest = $dir . DIRECTORY_SEPARATOR . $storedName;
        if (!move_uploaded_file($item['tmp'], $dest)) {
            if (!is_uploaded_file($item['tmp']) && is_file($item['tmp'])) {
                if (!@copy($item['tmp'], $dest)) {
                    throw new RuntimeException('Upload von „' . $item['name'] . '“ fehlgeschlagen.');
                }
            } else {
                throw new RuntimeException('Upload von „' . $item['name'] . '“ fehlgeschlagen.');
            }
        }
        @chmod($dest, 0640);

        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_order_job_acceptance_photos
                (item_id, original_name, stored_path, created_by)
             VALUES
                (:item_id, :original_name, :stored_path, :created_by)'
        );
        $stmt->bindValue('item_id', $itemId, PDO::PARAM_INT);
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

    public static function countForItem(int $itemId): int
    {
        if ($itemId < 1 || !self::tableReady()) {
            return 0;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM dg_order_job_acceptance_photos WHERE item_id = :item'
        );
        $stmt->execute(['item' => $itemId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param list<int> $itemIds
     * @return array<int, list<array<string, mixed>>>
     */
    public static function mapForItems(array $itemIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $itemIds),
            static fn (int $i): bool => $i > 0
        )));
        if ($ids === [] || !self::tableReady()) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Database::pdo()->prepare(
            "SELECT id, item_id, original_name, stored_path, created_at, created_by
             FROM dg_order_job_acceptance_photos
             WHERE item_id IN ({$placeholders})
             ORDER BY id ASC"
        );
        $stmt->execute($ids);

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $normalized = self::normalizeRow($row);
            $itemId = (int) ($normalized['item_id'] ?? 0);
            if ($itemId < 1) {
                continue;
            }
            $out[$itemId][] = $normalized;
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listForItem(int $itemId): array
    {
        if ($itemId < 1) {
            return [];
        }
        $map = self::mapForItems([$itemId]);

        return $map[$itemId] ?? [];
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
            'SELECT id, item_id, original_name, stored_path, created_at, created_by
             FROM dg_order_job_acceptance_photos
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $photoId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::normalizeRow($row) : null;
    }

    /**
     * Foto gehört zum genannten Kopf, sonst null.
     *
     * @return array<string, mixed>|null
     */
    public static function findForJob(int $jobId, int $photoId): ?array
    {
        if ($jobId < 1 || $photoId < 1 || !self::tableReady()) {
            return null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT p.id, p.item_id, p.original_name, p.stored_path, p.created_at, p.created_by
             FROM dg_order_job_acceptance_photos p
             INNER JOIN dg_order_job_acceptance_items i ON i.id = p.item_id
             INNER JOIN dg_order_job_passages g ON g.id = i.passage_id
             WHERE p.id = :photo AND g.job_id = :job
             LIMIT 1'
        );
        $stmt->execute(['photo' => $photoId, 'job' => $jobId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::normalizeRow($row) : null;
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

    public static function mimeForRow(array $row): string
    {
        $path = (string) ($row['stored_path'] ?? '');
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }

        return self::MIME_MAP[$ext] ?? 'application/octet-stream';
    }

    /**
     * Download nur mit Zugriff auf den Vorgang (vom Aufrufer geprüft).
     */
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
        $name = self::safeOriginalName((string) ($row['original_name'] ?? 'nachweis.bin'));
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
            'item_id' => (int) ($row['item_id'] ?? 0),
            'original_name' => (string) ($row['original_name'] ?? ''),
            'stored_path' => (string) ($row['stored_path'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'created_by' => (int) ($row['created_by'] ?? 0),
        ];
    }

    private static function safeOriginalName(string $name): string
    {
        $base = basename(str_replace(["\0", '\\'], '', $name));
        $base = preg_replace('/[^\p{L}\p{N}\.\-_ ()]+/u', '_', $base) ?? 'nachweis';
        if ($base === '') {
            $base = 'nachweis';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($base, 0, 255);
        }

        return substr($base, 0, 255);
    }
}
