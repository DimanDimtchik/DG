<?php
declare(strict_types=1);

/**
 * Benannte Meilensteine am Bearbeitungskopf.
 * Liest Abschlag und Schlussrechnung aus der bestehenden Kette.
 * Legt keinen Beleg an und bucht nicht.
 */
final class OrderJobMilestoneService
{
    public const LABEL_MAX = 120;

    public static function moduleOn(): bool
    {
        try {
            return OrderFulfillmentSettings::moduleEnabled('milestones');
        } catch (Throwable) {
            return false;
        }
    }

    public static function tableReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT 1 FROM dg_order_job_milestones LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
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
            'SELECT id, job_id, label, is_reached, reached_at, reached_by, created_at, created_by
             FROM dg_order_job_milestones
             WHERE job_id = :job
             ORDER BY id ASC'
        );
        $stmt->execute(['job' => $jobId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $reached = (int) ($row['is_reached'] ?? 0) === 1;
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'job_id' => (int) ($row['job_id'] ?? 0),
                'label' => (string) ($row['label'] ?? ''),
                'is_reached' => $reached,
                'reached_label' => $reached ? 'erreicht' : 'offen',
                'reached_at' => $reached ? (string) ($row['reached_at'] ?? '') : '',
                'reached_by' => (int) ($row['reached_by'] ?? 0),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Abschlag und Schlussrechnung der Kette. Liest nur.
     * Eine gewöhnliche Rechnung gilt nicht als Schlussrechnung.
     *
     * @return array{
     *   partial: array{exists: bool, label: string, vouchers: list<array<string, mixed>>},
     *   final: array{exists: bool, label: string, vouchers: list<array<string, mixed>>}
     * }
     */
    public static function billingForJob(int $jobId): array
    {
        $empty = [
            'partial' => [
                'exists' => false,
                'label' => 'nicht vorhanden',
                'vouchers' => [],
            ],
            'final' => [
                'exists' => false,
                'label' => 'nicht vorhanden',
                'vouchers' => [],
            ],
        ];
        if ($jobId < 1) {
            return $empty;
        }

        $job = OrderJobRepository::findById($jobId);
        if ($job === null) {
            return $empty;
        }
        $rootId = (int) ($job['root_voucher_id'] ?? 0);
        if ($rootId < 1) {
            return $empty;
        }

        $partial = [];
        $final = [];
        foreach (OrderJobService::chainVouchers($rootId) as $voucher) {
            $kind = VoucherDocumentKind::sanitize((string) ($voucher['document_kind'] ?? ''));
            if ($kind !== VoucherDocumentKind::PARTIAL_INVOICE && $kind !== VoucherDocumentKind::FINAL_INVOICE) {
                continue;
            }
            $voucherId = (int) ($voucher['id'] ?? 0);
            if ($voucherId < 1) {
                continue;
            }
            $number = trim((string) ($voucher['invoice_number'] ?? ''));
            if ($number === '') {
                $number = (string) $voucherId;
            }
            $status = (string) ($voucher['document_status'] ?? '');
            $statusLabel = VoucherDocumentStatus::label($status);
            $item = [
                'id' => $voucherId,
                'document_kind' => $kind,
                'kind_label' => VoucherDocumentKind::label($kind),
                'number' => $number,
                'document_status' => $status,
                'status_label' => $statusLabel !== '' ? $statusLabel : '—',
            ];
            if ($kind === VoucherDocumentKind::PARTIAL_INVOICE) {
                $partial[] = $item;
            } else {
                $final[] = $item;
            }
        }

        return [
            'partial' => [
                'exists' => $partial !== [],
                'label' => $partial !== [] ? 'vorhanden' : 'nicht vorhanden',
                'vouchers' => $partial,
            ],
            'final' => [
                'exists' => $final !== [],
                'label' => $final !== [] ? 'vorhanden' : 'nicht vorhanden',
                'vouchers' => $final,
            ],
        ];
    }

    /**
     * Legt einen benannten Meilenstein an. Schreibt keinen Beleg.
     */
    public static function add(int $jobId, string $label, int $userId): int
    {
        if (!self::moduleOn()) {
            throw new InvalidArgumentException('Meilensteine sind ausgeschaltet.');
        }
        OrderJobRepository::ensureReady();
        if (!self::tableReady()) {
            throw new RuntimeException('Die Meilensteine am Auftrag sind noch nicht eingerichtet.');
        }
        $job = OrderJobRepository::findById($jobId);
        if ($job === null) {
            throw new InvalidArgumentException('Auftrag nicht gefunden.');
        }

        $label = self::normalizeLabel($label);
        if ($label === '') {
            throw new InvalidArgumentException('Bitte eine Bezeichnung eintragen.');
        }

        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_order_job_milestones (job_id, label, is_reached, created_by)
             VALUES (:job_id, :label, 0, :created_by)'
        );
        $stmt->bindValue('job_id', $jobId, PDO::PARAM_INT);
        $stmt->bindValue('label', $label);
        if ($userId > 0) {
            $stmt->bindValue('created_by', $userId, PDO::PARAM_INT);
        } else {
            $stmt->bindValue('created_by', null, PDO::PARAM_NULL);
        }
        $stmt->execute();

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * Setzt den Meilenstein auf erreicht. Der erste Zeitpunkt bleibt.
     * Schreibt keinen Beleg und ändert keinen Belegstatus.
     */
    public static function markReached(int $jobId, int $milestoneId, int $userId): void
    {
        if (!self::moduleOn()) {
            throw new InvalidArgumentException('Meilensteine sind ausgeschaltet.');
        }
        OrderJobRepository::ensureReady();
        if (!self::tableReady()) {
            throw new RuntimeException('Die Meilensteine am Auftrag sind noch nicht eingerichtet.');
        }
        $job = OrderJobRepository::findById($jobId);
        if ($job === null) {
            throw new InvalidArgumentException('Auftrag nicht gefunden.');
        }
        if ($milestoneId < 1) {
            throw new InvalidArgumentException('Meilenstein nicht gefunden.');
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id, is_reached, reached_at
             FROM dg_order_job_milestones
             WHERE id = :id AND job_id = :job
             LIMIT 1'
        );
        $stmt->execute(['id' => $milestoneId, 'job' => $jobId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new InvalidArgumentException('Meilenstein nicht gefunden.');
        }
        if ((int) ($row['is_reached'] ?? 0) === 1) {
            throw new InvalidArgumentException('Der Meilenstein ist schon erreicht.');
        }

        $update = Database::pdo()->prepare(
            'UPDATE dg_order_job_milestones
             SET is_reached = 1, reached_at = :reached_at, reached_by = :reached_by
             WHERE id = :id AND job_id = :job AND is_reached = 0'
        );
        $update->bindValue('reached_at', date('Y-m-d H:i:s'));
        if ($userId > 0) {
            $update->bindValue('reached_by', $userId, PDO::PARAM_INT);
        } else {
            $update->bindValue('reached_by', null, PDO::PARAM_NULL);
        }
        $update->bindValue('id', $milestoneId, PDO::PARAM_INT);
        $update->bindValue('job', $jobId, PDO::PARAM_INT);
        $update->execute();
        if ($update->rowCount() < 1) {
            throw new InvalidArgumentException('Der Meilenstein ist schon erreicht.');
        }
    }

    private static function normalizeLabel(string $label): string
    {
        $label = trim(preg_replace('/\s+/u', ' ', $label) ?? '');
        if ($label === '') {
            return '';
        }
        if (function_exists('mb_strlen') && mb_strlen($label) > self::LABEL_MAX) {
            throw new InvalidArgumentException('Die Bezeichnung ist zu lang.');
        }
        if (!function_exists('mb_strlen') && strlen($label) > self::LABEL_MAX) {
            throw new InvalidArgumentException('Die Bezeichnung ist zu lang.');
        }

        return $label;
    }
}
