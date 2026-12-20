<?php
declare(strict_types=1);

/**
 * Persistenz des Bearbeitungskopfs (dg_order_jobs).
 * Ereignisse schreibt erst der Standwechsel. Kein Löschen.
 */
final class OrderJobRepository
{
    public static function ensureReady(): void
    {
        if (!Database::isConfigured()) {
            return;
        }
        if (class_exists('MigrationRunner')) {
            MigrationRunner::runPending();
        }
    }

    public static function tablesReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT 1 FROM dg_order_jobs LIMIT 1');
            Database::pdo()->query('SELECT 1 FROM dg_vouchers LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $id): ?array
    {
        self::ensureReady();
        if (!self::tablesReady() || $id < 1) {
            return null;
        }

        $stmt = Database::pdo()->prepare('SELECT * FROM dg_order_jobs WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::normalizeJob($row) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByRootVoucherId(int $rootVoucherId): ?array
    {
        self::ensureReady();
        if (!self::tablesReady() || $rootVoucherId < 1) {
            return null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_order_jobs WHERE root_voucher_id = :root LIMIT 1'
        );
        $stmt->execute(['root' => $rootVoucherId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::normalizeJob($row) : null;
    }

    /**
     * Erster Kopf, dessen Wurzel in der Belegkette liegt.
     *
     * @param list<int> $voucherIds
     * @return array<string, mixed>|null
     */
    public static function findByRootVoucherIds(array $voucherIds): ?array
    {
        self::ensureReady();
        $ids = [];
        foreach ($voucherIds as $voucherId) {
            $id = (int) $voucherId;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        $ids = array_values($ids);
        if (!self::tablesReady() || $ids === []) {
            return null;
        }

        $placeholders = [];
        $params = [];
        foreach ($ids as $index => $id) {
            $key = 'id' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_order_jobs
             WHERE root_voucher_id IN (' . implode(', ', $placeholders) . ')
             ORDER BY id ASC
             LIMIT 1'
        );
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::normalizeJob($row) : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function insert(array $row): int
    {
        self::ensureReady();
        if (!self::tablesReady()) {
            throw new RuntimeException('Bearbeitungskopf ist noch nicht angelegt.');
        }

        $rootVoucherId = (int) ($row['root_voucher_id'] ?? 0);
        if ($rootVoucherId < 1) {
            throw new InvalidArgumentException('Wurzelbeleg fehlt.');
        }

        $contactId = (int) ($row['contact_id'] ?? 0);
        $createdBy = (int) ($row['created_by'] ?? 0);
        $status = trim((string) ($row['fulfillment_status'] ?? 'new'));
        if ($status === '') {
            $status = 'new';
        }

        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_order_jobs (
                root_voucher_id, contact_id, fulfillment_status, title, created_by
            ) VALUES (
                :root_voucher_id, :contact_id, :fulfillment_status, :title, :created_by
            )'
        );
        $stmt->execute([
            'root_voucher_id' => $rootVoucherId,
            'contact_id' => $contactId > 0 ? $contactId : null,
            'fulfillment_status' => $status,
            'title' => trim((string) ($row['title'] ?? '')),
            'created_by' => $createdBy > 0 ? $createdBy : null,
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findVoucher(int $voucherId): ?array
    {
        self::ensureReady();
        if (!self::tablesReady() || $voucherId < 1) {
            return null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id, parent_voucher_id, document_kind, document_status, contact_id, description, delivery_date, invoice_number
             FROM dg_vouchers
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $voucherId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'parent_voucher_id' => (int) ($row['parent_voucher_id'] ?? 0),
            'document_kind' => (string) ($row['document_kind'] ?? ''),
            'document_status' => (string) ($row['document_status'] ?? ''),
            'contact_id' => (int) ($row['contact_id'] ?? 0),
            'description' => (string) ($row['description'] ?? ''),
            'delivery_date' => $row['delivery_date'] !== null ? (string) $row['delivery_date'] : '',
            'invoice_number' => (string) ($row['invoice_number'] ?? ''),
        ];
    }

    /**
     * @return list<int>
     */
    public static function childVoucherIds(int $parentVoucherId): array
    {
        self::ensureReady();
        if (!self::tablesReady() || $parentVoucherId < 1) {
            return [];
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id FROM dg_vouchers WHERE parent_voucher_id = :pid ORDER BY id ASC'
        );
        $stmt->execute(['pid' => $parentVoucherId]);

        $ids = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function normalizeJob(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'root_voucher_id' => (int) ($row['root_voucher_id'] ?? 0),
            'contact_id' => (int) ($row['contact_id'] ?? 0),
            'fulfillment_status' => (string) ($row['fulfillment_status'] ?? 'new'),
            'owner_user_id' => (int) ($row['owner_user_id'] ?? 0),
            'due_date' => $row['due_date'] !== null && $row['due_date'] !== '' ? (string) $row['due_date'] : '',
            'title' => (string) ($row['title'] ?? ''),
            'closed_at' => $row['closed_at'] !== null && $row['closed_at'] !== '' ? (string) $row['closed_at'] : '',
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'created_by' => (int) ($row['created_by'] ?? 0),
        ];
    }
}
