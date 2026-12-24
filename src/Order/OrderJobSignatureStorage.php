<?php
declare(strict_types=1);

/**
 * Kundenunterschrift am Bearbeitungskopf oder am Abnahmekriterium.
 * Bild, Person soweit bekannt und Zeitpunkt. Nur anhängen, kein Löschen aus der Oberfläche.
 * Auftragsunterschrift hat keine Kriteriumsnummer. Kriteriumsunterschrift bleibt getrennt lesbar.
 */
final class OrderJobSignatureStorage
{
    public const MAX_BYTES = 2_097_152; // 2 MB
    public const NAME_MAX = 120;

    public static function baseDir(): string
    {
        return DG_STORAGE . '/order-jobs';
    }

    public static function tableReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT 1 FROM dg_order_job_signatures LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function jobColumnReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT requires_customer_signature FROM dg_order_jobs LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function itemColumnReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT requires_signature FROM dg_order_job_acceptance_items LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * data:image/png;base64,… von der Zeichenfläche.
     *
     * @return array<string, mixed>
     */
    public static function storeCanvas(
        int $jobId,
        ?int $itemId,
        string $dataUrl,
        string $signerName,
        ?int $userId = null
    ): array {
        $dataUrl = trim($dataUrl);
        if (!preg_match('#^data:image/png;base64,#i', $dataUrl)) {
            throw new InvalidArgumentException('Bitte zuerst eine Unterschrift zeichnen.');
        }
        $raw = substr($dataUrl, (int) strpos($dataUrl, ',') + 1);
        $binary = base64_decode($raw, true);
        if ($binary === false || $binary === '') {
            throw new InvalidArgumentException('Zeichnung konnte nicht gelesen werden.');
        }

        return self::storePng($jobId, $itemId, $binary, 'unterschrift.png', $signerName, $userId);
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
            'SELECT id, job_id, item_id, signer_name, original_name, stored_path, signed_at, created_at, created_by
             FROM dg_order_job_signatures
             WHERE job_id = :job AND item_id IS NULL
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

    public static function countForJob(int $jobId): int
    {
        return count(self::listForJob($jobId));
    }

    /**
     * @param list<int> $itemIds
     * @return array<int, list<array<string, mixed>>>
     */
    public static function mapForItems(array $itemIds): array
    {
        $map = [];
        $ids = [];
        foreach ($itemIds as $itemId) {
            $itemId = (int) $itemId;
            if ($itemId > 0) {
                $ids[$itemId] = $itemId;
                $map[$itemId] = [];
            }
        }
        if ($ids === [] || !self::tableReady()) {
            return $map;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Database::pdo()->prepare(
            "SELECT id, job_id, item_id, signer_name, original_name, stored_path, signed_at, created_at, created_by
             FROM dg_order_job_signatures
             WHERE item_id IN ({$placeholders})
             ORDER BY id ASC"
        );
        $stmt->execute(array_values($ids));
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $itemId = (int) ($row['item_id'] ?? 0);
            if ($itemId < 1) {
                continue;
            }
            $map[$itemId][] = self::normalizeRow($row);
        }

        return $map;
    }

    public static function countForItem(int $itemId): int
    {
        if ($itemId < 1) {
            return 0;
        }
        $map = self::mapForItems([$itemId]);

        return count($map[$itemId] ?? []);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(int $signatureId): ?array
    {
        if ($signatureId < 1 || !self::tableReady()) {
            return null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id, job_id, item_id, signer_name, original_name, stored_path, signed_at, created_at, created_by
             FROM dg_order_job_signatures
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $signatureId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::normalizeRow($row) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findForJob(int $jobId, int $signatureId): ?array
    {
        $row = self::find($signatureId);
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

    public static function sendDownload(int $jobId, int $signatureId, bool $jobLevel): void
    {
        $row = self::findForJob($jobId, $signatureId);
        if ($row === null) {
            throw new RuntimeException('Unterschrift nicht gefunden.');
        }
        $itemId = (int) ($row['item_id'] ?? 0);
        if ($jobLevel && $itemId > 0) {
            throw new RuntimeException('Unterschrift nicht gefunden.');
        }
        if (!$jobLevel && $itemId < 1) {
            throw new RuntimeException('Unterschrift nicht gefunden.');
        }
        $path = self::absolutePath($row);
        if ($path === '' || !is_file($path)) {
            throw new RuntimeException('Datei fehlt auf dem Server.');
        }
        $name = self::safeOriginalName((string) ($row['original_name'] ?? 'unterschrift.png'));
        header('Content-Type: image/png');
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $name) . '"');
        header('Content-Length: ' . (string) filesize($path));
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    public static function normalizeSignerName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ($name === '') {
            return '';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($name, 0, self::NAME_MAX);
        }

        return substr($name, 0, self::NAME_MAX);
    }

    /**
     * @return array<string, mixed>
     */
    private static function storePng(
        int $jobId,
        ?int $itemId,
        string $binary,
        string $originalName,
        string $signerName,
        ?int $userId
    ): array {
        if ($jobId < 1) {
            throw new InvalidArgumentException('Auftrag fehlt.');
        }
        if (!self::tableReady()) {
            throw new RuntimeException('Die Unterschriftsablage ist noch nicht angelegt.');
        }
        $size = strlen($binary);
        if ($size < 8 || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Die Unterschrift ist leer oder zu groß.');
        }
        if (!str_starts_with($binary, "\x89PNG\r\n\x1a\n")) {
            throw new InvalidArgumentException('Nur PNG von der Zeichenfläche erlaubt.');
        }

        $dir = self::jobDir($jobId);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Unterschrifts-Verzeichnis konnte nicht erstellt werden.');
        }

        $storedName = 'sig-' . bin2hex(random_bytes(16)) . '.png';
        $relative = 'order-jobs/' . $jobId . '/' . $storedName;
        $dest = $dir . DIRECTORY_SEPARATOR . $storedName;
        if (file_put_contents($dest, $binary) === false) {
            throw new RuntimeException('Unterschrift konnte nicht gespeichert werden.');
        }
        @chmod($dest, 0640);

        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_order_job_signatures
                (job_id, item_id, signer_name, original_name, stored_path, created_by)
             VALUES
                (:job_id, :item_id, :signer_name, :original_name, :stored_path, :created_by)'
        );
        $stmt->bindValue('job_id', $jobId, PDO::PARAM_INT);
        if ($itemId !== null && $itemId > 0) {
            $stmt->bindValue('item_id', $itemId, PDO::PARAM_INT);
        } else {
            $stmt->bindValue('item_id', null, PDO::PARAM_NULL);
        }
        $stmt->bindValue('signer_name', self::normalizeSignerName($signerName));
        $stmt->bindValue('original_name', self::safeOriginalName($originalName));
        $stmt->bindValue('stored_path', $relative);
        if ($userId !== null && $userId > 0) {
            $stmt->bindValue('created_by', $userId, PDO::PARAM_INT);
        } else {
            $stmt->bindValue('created_by', null, PDO::PARAM_NULL);
        }
        $stmt->execute();

        $signatureId = (int) Database::pdo()->lastInsertId();
        $row = self::find($signatureId);
        if ($row === null) {
            throw new RuntimeException('Unterschrift nach dem Speichern nicht lesbar.');
        }

        return $row;
    }

    private static function jobDir(int $jobId): string
    {
        return self::baseDir() . DIRECTORY_SEPARATOR . $jobId;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function normalizeRow(array $row): array
    {
        $itemId = (int) ($row['item_id'] ?? 0);

        return [
            'id' => (int) ($row['id'] ?? 0),
            'job_id' => (int) ($row['job_id'] ?? 0),
            'item_id' => $itemId,
            'signer_name' => (string) ($row['signer_name'] ?? ''),
            'original_name' => (string) ($row['original_name'] ?? ''),
            'stored_path' => (string) ($row['stored_path'] ?? ''),
            'signed_at' => (string) ($row['signed_at'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'created_by' => (int) ($row['created_by'] ?? 0),
            'scope' => $itemId > 0 ? 'item' : 'job',
        ];
    }

    private static function safeOriginalName(string $name): string
    {
        $base = basename(str_replace(["\0", '\\'], '', $name));
        $base = preg_replace('/[^\p{L}\p{N}\.\-_ ()]+/u', '_', $base) ?? 'unterschrift';
        if ($base === '') {
            $base = 'unterschrift';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($base, 0, 255);
        }

        return substr($base, 0, 255);
    }
}
