<?php
declare(strict_types=1);

/**
 * Persistenz des Bearbeitungskopfs (dg_order_jobs) und der Ereignisse.
 * Historie wird nur angehängt. Kein Löschen.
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

    public static function eventsReady(): bool
    {
        if (!self::tablesReady()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT 1 FROM dg_order_job_events LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Kontakt als Person eines Ereignisses. Fehlt die Spalte, bleibt die bisherige Lesart.
     * SELECT-Probe, damit der SQLite-Selftest ohne SHOW COLUMNS auskommt.
     */
    public static function eventContactColumnReady(): bool
    {
        if (!self::eventsReady()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT created_by_contact_id FROM dg_order_job_events LIMIT 0');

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
     * Stand nur setzen, wenn der bisherige Stand noch gilt.
     * closed_at wird beim Abschluss gesetzt und sonst nicht geleert.
     */
    public static function updateFulfillmentStatus(
        int $jobId,
        string $fromStatus,
        string $toStatus,
        bool $markClosed
    ): bool {
        self::ensureReady();
        if (!self::tablesReady() || $jobId < 1 || $fromStatus === '' || $toStatus === '') {
            return false;
        }

        $stmt = Database::pdo()->prepare(
            'UPDATE dg_order_jobs
             SET fulfillment_status = :to_status,
                 closed_at = CASE WHEN :mark_closed = 1 THEN CURRENT_TIMESTAMP ELSE closed_at END
             WHERE id = :id AND fulfillment_status = :from_status'
        );
        $stmt->bindValue('to_status', $toStatus);
        $stmt->bindValue('mark_closed', $markClosed ? 1 : 0, PDO::PARAM_INT);
        $stmt->bindValue('id', $jobId, PDO::PARAM_INT);
        $stmt->bindValue('from_status', $fromStatus);
        $stmt->execute();

        return $stmt->rowCount() === 1;
    }

    /**
     * Beginn am Kopf ist da, sobald die Zeitplan-Migration gelaufen ist.
     */
    public static function scheduleReady(): bool
    {
        if (!self::tablesReady()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT start_date FROM dg_order_jobs LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Beginn und eigene Frist am Kopf. Leere Werte bleiben leer.
     * Schreibt weder Lieferdatum noch Belegstatus.
     */
    public static function updateSchedule(int $jobId, string $startDate, string $dueDate): void
    {
        self::ensureReady();
        if (!self::scheduleReady() || $jobId < 1) {
            throw new RuntimeException('Der Beginn am Auftrag ist noch nicht angelegt.');
        }

        $stmt = Database::pdo()->prepare(
            'UPDATE dg_order_jobs
             SET start_date = :start_date,
                 due_date = :due_date
             WHERE id = :id'
        );
        $stmt->bindValue('start_date', $startDate !== '' ? $startDate : null, $startDate !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue('due_date', $dueDate !== '' ? $dueDate : null, $dueDate !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue('id', $jobId, PDO::PARAM_INT);
        $stmt->execute();
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function insertEvent(array $row): int
    {
        self::ensureReady();
        if (!self::eventsReady()) {
            throw new RuntimeException('Historie ist noch nicht angelegt.');
        }

        $jobId = (int) ($row['job_id'] ?? 0);
        if ($jobId < 1) {
            throw new InvalidArgumentException('Vorgang fehlt.');
        }

        $createdBy = (int) ($row['created_by'] ?? 0);
        $contactId = (int) ($row['created_by_contact_id'] ?? 0);
        $withContact = self::eventContactColumnReady();
        if ($contactId > 0 && !$withContact) {
            throw new RuntimeException('Die Person der Bemerkung ist noch nicht angelegt.');
        }

        if ($withContact) {
            $stmt = Database::pdo()->prepare(
                'INSERT INTO dg_order_job_events (
                    job_id, kind, from_value, to_value, note, created_by, created_by_contact_id
                ) VALUES (
                    :job_id, :kind, :from_value, :to_value, :note, :created_by, :created_by_contact_id
                )'
            );
            $stmt->execute([
                'job_id' => $jobId,
                'kind' => trim((string) ($row['kind'] ?? '')),
                'from_value' => trim((string) ($row['from_value'] ?? '')),
                'to_value' => trim((string) ($row['to_value'] ?? '')),
                'note' => trim((string) ($row['note'] ?? '')),
                'created_by' => $createdBy > 0 ? $createdBy : null,
                'created_by_contact_id' => $contactId > 0 ? $contactId : null,
            ]);
        } else {
            $stmt = Database::pdo()->prepare(
                'INSERT INTO dg_order_job_events (
                    job_id, kind, from_value, to_value, note, created_by
                ) VALUES (
                    :job_id, :kind, :from_value, :to_value, :note, :created_by
                )'
            );
            $stmt->execute([
                'job_id' => $jobId,
                'kind' => trim((string) ($row['kind'] ?? '')),
                'from_value' => trim((string) ($row['from_value'] ?? '')),
                'to_value' => trim((string) ($row['to_value'] ?? '')),
                'note' => trim((string) ($row['note'] ?? '')),
                'created_by' => $createdBy > 0 ? $createdBy : null,
            ]);
        }

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * Ereignisse eines Vorgangs, älteste zuerst. Kein Löschen.
     *
     * @return list<array<string, mixed>>
     */
    public static function listEvents(int $jobId): array
    {
        self::ensureReady();
        if (!self::eventsReady() || $jobId < 1) {
            return [];
        }

        $withContact = self::eventContactColumnReady();
        $contactSelect = $withContact
            ? ',
                e.created_by_contact_id,
                c.display_name AS contact_display_name,
                c.company_name AS contact_company_name,
                c.first_name AS contact_first_name,
                c.last_name AS contact_last_name'
            : '';
        $contactJoin = $withContact
            ? ' LEFT JOIN dg_contacts c ON c.id = e.created_by_contact_id'
            : '';
        $stmt = Database::pdo()->prepare(
            'SELECT
                e.id,
                e.job_id,
                e.kind,
                e.from_value,
                e.to_value,
                e.note,
                e.created_at,
                e.created_by,
                u.display_name AS actor_display_name,
                u.username AS actor_username'
            . $contactSelect . '
             FROM dg_order_job_events e
             LEFT JOIN dg_users u ON u.id = e.created_by'
            . $contactJoin . '
             WHERE e.job_id = :job_id
             ORDER BY e.created_at ASC, e.id ASC'
        );
        $stmt->execute(['job_id' => $jobId]);

        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $rows[] = [
                'id' => (int) ($row['id'] ?? 0),
                'job_id' => (int) ($row['job_id'] ?? 0),
                'kind' => (string) ($row['kind'] ?? ''),
                'from_value' => (string) ($row['from_value'] ?? ''),
                'to_value' => (string) ($row['to_value'] ?? ''),
                'note' => (string) ($row['note'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'created_by' => (int) ($row['created_by'] ?? 0),
                'created_by_contact_id' => (int) ($row['created_by_contact_id'] ?? 0),
                'actor_display_name' => (string) ($row['actor_display_name'] ?? ''),
                'actor_username' => (string) ($row['actor_username'] ?? ''),
                'contact_display_name' => (string) ($row['contact_display_name'] ?? ''),
                'contact_company_name' => (string) ($row['contact_company_name'] ?? ''),
                'contact_first_name' => (string) ($row['contact_first_name'] ?? ''),
                'contact_last_name' => (string) ($row['contact_last_name'] ?? ''),
            ];
        }

        return $rows;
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
            'complaint_id' => (int) ($row['complaint_id'] ?? 0),
            'origin_job_id' => (int) ($row['origin_job_id'] ?? 0),
            'fulfillment_status' => (string) ($row['fulfillment_status'] ?? 'new'),
            'requires_customer_signature' => (int) ($row['requires_customer_signature'] ?? 0) === 1 ? 1 : 0,
            'owner_user_id' => (int) ($row['owner_user_id'] ?? 0),
            'due_date' => $row['due_date'] !== null && $row['due_date'] !== '' ? (string) $row['due_date'] : '',
            'start_date' => isset($row['start_date']) && $row['start_date'] !== null && $row['start_date'] !== ''
                ? (string) $row['start_date']
                : '',
            'title' => (string) ($row['title'] ?? ''),
            'closed_at' => $row['closed_at'] !== null && $row['closed_at'] !== '' ? (string) $row['closed_at'] : '',
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'created_by' => (int) ($row['created_by'] ?? 0),
        ];
    }
}
