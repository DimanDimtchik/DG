<?php
declare(strict_types=1);

/**
 * Kostenlose Nachbesserung aus der Reklamationsakte.
 * Legt einen eigenen Auftrag am selben Kunden an, Betrag 0, Bezug auf den Ursprung.
 * Die Reklamation bleibt die Beschwerdeakte. Es entsteht keine Kundenrechnung.
 * Keine Buchung.
 */
final class ComplaintReworkService
{
    /**
     * @return array{job_id: int, voucher_id: int, origin_job_id: int, created: bool}
     */
    public static function createFromComplaint(int $complaintId, ?int $userId = null): array
    {
        ComplaintRepository::ensureReady();
        if (!Database::isConfigured() || $complaintId < 1) {
            throw new InvalidArgumentException('Reklamation nicht gefunden.');
        }
        if (!self::columnsReady()) {
            throw new RuntimeException('Die Nachbesserung ist noch nicht eingerichtet.');
        }

        $complaint = ComplaintRepository::find($complaintId);
        if ($complaint === null) {
            throw new InvalidArgumentException('Reklamation nicht gefunden.');
        }

        $existingJobId = (int) ($complaint['rework_job_id'] ?? 0);
        if ($existingJobId > 0) {
            $existing = OrderJobRepository::findById($existingJobId);
            if ($existing !== null) {
                return [
                    'job_id' => $existingJobId,
                    'voucher_id' => (int) ($complaint['rework_voucher_id'] ?? ($existing['root_voucher_id'] ?? 0)),
                    'origin_job_id' => (int) ($complaint['origin_job_id'] ?? ($existing['origin_job_id'] ?? 0)),
                    'created' => false,
                ];
            }
        }

        $contactId = (int) ($complaint['contact_id'] ?? 0);
        if ($contactId < 1) {
            throw new InvalidArgumentException('Bitte zuerst den Kunden an der Reklamation wählen.');
        }

        $sourceVoucherId = (int) ($complaint['source_voucher_id'] ?? 0);
        if ($sourceVoucherId < 1) {
            throw new InvalidArgumentException('Bitte zuerst den Ursprungsbeleg an der Reklamation verknüpfen.');
        }

        $source = self::voucherRow($sourceVoucherId);
        if ($source === null) {
            throw new InvalidArgumentException('Ursprungsbeleg nicht gefunden.');
        }
        $sourceContact = (int) ($source['contact_id'] ?? 0);
        if ($sourceContact > 0 && $sourceContact !== $contactId) {
            throw new InvalidArgumentException('Ursprungsbeleg und Reklamation gehören nicht zum selben Kunden.');
        }

        $originJob = self::jobForVoucher($sourceVoucherId);
        $originJobId = (int) ($originJob['id'] ?? 0);
        if ($originJobId < 1) {
            throw new InvalidArgumentException('Zum Ursprungsbeleg gibt es noch keinen Auftrag.');
        }
        $originContact = (int) ($originJob['contact_id'] ?? 0);
        if ($originContact > 0 && $originContact !== $contactId) {
            throw new InvalidArgumentException('Ursprungsauftrag und Reklamation gehören nicht zum selben Kunden.');
        }

        $supplierName = self::contactName($contactId, (string) ($complaint['contact_name'] ?? ''));
        $complaintNumber = trim((string) ($complaint['complaint_number'] ?? ''));
        if ($complaintNumber === '') {
            $complaintNumber = 'Reklamation #' . $complaintId;
        }
        $originNumber = trim((string) ($source['invoice_number'] ?? ''));
        if ($originNumber === '') {
            $originNumber = 'Beleg #' . $sourceVoucherId;
        }

        $voucherId = self::insertReworkVoucher(
            $contactId,
            $supplierName,
            $complaintNumber,
            $originNumber,
            $userId
        );

        $job = OrderJobService::ensureForVoucher($voucherId, $userId);
        $jobId = (int) ($job['id'] ?? 0);
        if ($jobId < 1) {
            throw new RuntimeException('Der Nachbesserungsauftrag konnte nicht angelegt werden.');
        }

        self::markJob($jobId, $complaintId, $originJobId, $complaintNumber);
        self::moveToPlanning($jobId, $userId);

        Database::pdo()->prepare(
            'UPDATE dg_complaints
             SET rework_job_id = :job_id, rework_voucher_id = :voucher_id, origin_job_id = :origin_job_id
             WHERE id = :id'
        )->execute([
            'job_id' => $jobId,
            'voucher_id' => $voucherId,
            'origin_job_id' => $originJobId,
            'id' => $complaintId,
        ]);

        ComplaintRepository::addEvent(
            $complaintId,
            'rework',
            'Kostenlose Nachbesserung angelegt. Betrag 0. Keine zweite Kundenrechnung.',
            $userId
        );

        return [
            'job_id' => $jobId,
            'voucher_id' => $voucherId,
            'origin_job_id' => $originJobId,
            'created' => true,
        ];
    }

    /**
     * Angaben für die Reklamationsakte.
     *
     * @return array{ready: bool, job_id: int, voucher_id: int, origin_job_id: int, amount: string, origin_label: string}
     */
    public static function forComplaint(int $complaintId): array
    {
        $empty = [
            'ready' => self::columnsReady(),
            'job_id' => 0,
            'voucher_id' => 0,
            'origin_job_id' => 0,
            'amount' => '0,00',
            'origin_label' => '',
        ];
        if ($complaintId < 1 || !$empty['ready']) {
            return $empty;
        }
        $complaint = ComplaintRepository::find($complaintId);
        if ($complaint === null) {
            return $empty;
        }
        $jobId = (int) ($complaint['rework_job_id'] ?? 0);
        $voucherId = (int) ($complaint['rework_voucher_id'] ?? 0);
        $originJobId = (int) ($complaint['origin_job_id'] ?? 0);
        $amount = '0,00';
        if ($voucherId > 0) {
            $voucher = self::voucherRow($voucherId);
            if ($voucher !== null) {
                $amount = number_format((float) ($voucher['gross_amount'] ?? 0), 2, ',', '.');
            }
        }
        $originLabel = '';
        if ($originJobId > 0) {
            $origin = OrderJobRepository::findById($originJobId);
            if ($origin !== null) {
                $root = self::voucherRow((int) ($origin['root_voucher_id'] ?? 0));
                $originLabel = trim((string) ($root['invoice_number'] ?? ''));
                if ($originLabel === '') {
                    $originLabel = 'Auftrag #' . $originJobId;
                }
            }
        }

        return [
            'ready' => true,
            'job_id' => $jobId,
            'voucher_id' => $voucherId,
            'origin_job_id' => $originJobId,
            'amount' => $amount,
            'origin_label' => $originLabel,
        ];
    }

    /**
     * Angaben für die Auftragsakte der Nachbesserung.
     *
     * @return array{complaint_id: int, complaint_number: string, origin_job_id: int, origin_label: string}|null
     */
    public static function forJob(int $jobId): ?array
    {
        if ($jobId < 1 || !self::jobColumnsReady()) {
            return null;
        }
        $job = OrderJobRepository::findById($jobId);
        if ($job === null) {
            return null;
        }
        $complaintId = (int) ($job['complaint_id'] ?? 0);
        if ($complaintId < 1) {
            return null;
        }
        $complaint = ComplaintRepository::find($complaintId);
        $number = is_array($complaint) ? trim((string) ($complaint['complaint_number'] ?? '')) : '';
        $originJobId = (int) ($job['origin_job_id'] ?? 0);
        $originLabel = '';
        if ($originJobId > 0) {
            $origin = OrderJobRepository::findById($originJobId);
            if ($origin !== null) {
                $root = self::voucherRow((int) ($origin['root_voucher_id'] ?? 0));
                $originLabel = trim((string) ($root['invoice_number'] ?? ''));
                if ($originLabel === '') {
                    $originLabel = 'Auftrag #' . $originJobId;
                }
            }
        }

        return [
            'complaint_id' => $complaintId,
            'complaint_number' => $number !== '' ? $number : ('#' . $complaintId),
            'origin_job_id' => $originJobId,
            'origin_label' => $originLabel,
        ];
    }

    public static function isReworkVoucher(int $voucherId): bool
    {
        if ($voucherId < 1 || !Database::isConfigured()) {
            return false;
        }
        $job = self::jobForVoucher($voucherId);
        if ($job !== null && (int) ($job['complaint_id'] ?? 0) > 0) {
            return true;
        }
        if (!self::columnsReady()) {
            return false;
        }
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id FROM dg_complaints WHERE rework_voucher_id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $voucherId]);

            return (int) $stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    public static function blocksCustomerInvoice(int $voucherId): bool
    {
        if ($voucherId < 1) {
            return false;
        }
        if (self::isReworkVoucher($voucherId)) {
            return true;
        }
        $job = self::jobForVoucher($voucherId);

        return $job !== null && (int) ($job['complaint_id'] ?? 0) > 0;
    }

    public static function allowsZeroAmount(int $voucherId, string $documentKind): bool
    {
        $kind = VoucherDocumentKind::sanitize($documentKind);

        return $voucherId > 0
            && $kind === VoucherDocumentKind::WORK_ORDER
            && self::isReworkVoucher($voucherId);
    }

    public static function columnsReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT rework_job_id, rework_voucher_id, origin_job_id FROM dg_complaints LIMIT 0');

            return self::jobColumnsReady();
        } catch (Throwable) {
            return false;
        }
    }

    private static function jobColumnsReady(): bool
    {
        try {
            Database::pdo()->query('SELECT complaint_id, origin_job_id FROM dg_order_jobs LIMIT 0');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function voucherRow(int $voucherId): ?array
    {
        if ($voucherId < 1) {
            return null;
        }
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id, parent_voucher_id, document_kind, document_status, contact_id,
                        invoice_number, description, gross_amount
                 FROM dg_vouchers WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $voucherId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return is_array($row) ? $row : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function jobForVoucher(int $voucherId): ?array
    {
        if ($voucherId < 1 || !class_exists('OrderJobService')) {
            return null;
        }
        try {
            $chain = OrderJobService::chainVouchers($voucherId);
            if ($chain === []) {
                return OrderJobRepository::findByRootVoucherId($voucherId);
            }

            return OrderJobRepository::findByRootVoucherIds(array_map(
                static fn (array $row): int => (int) ($row['id'] ?? 0),
                $chain
            ));
        } catch (Throwable) {
            return OrderJobRepository::findByRootVoucherId($voucherId);
        }
    }

    private static function contactName(int $contactId, string $fallback): string
    {
        $fallback = trim($fallback);
        try {
            $contact = ContactRepository::findById($contactId);
            if ($contact !== null) {
                $name = trim($contact->companyName);
                if ($name === '') {
                    $name = trim($contact->displayName);
                }
                if ($name === '') {
                    $name = trim($contact->listLabel());
                }
                if ($name !== '') {
                    return mb_substr($name, 0, 191);
                }
            }
        } catch (Throwable) {
            // Name aus der Reklamation bleibt.
        }
        if ($fallback !== '') {
            return mb_substr($fallback, 0, 191);
        }

        return 'Kunde';
    }

    private static function insertReworkVoucher(
        int $contactId,
        string $supplierName,
        string $complaintNumber,
        string $originNumber,
        ?int $userId
    ): int {
        $number = '';
        try {
            $range = VoucherDocumentKind::numberRangeType(VoucherDocumentKind::WORK_ORDER);
            if ($range !== null) {
                $number = (string) (NumberRangeSettings::allocateNext($range, true)['number'] ?? '');
            }
        } catch (Throwable) {
            $number = '';
        }
        if ($number === '') {
            $number = 'NB-' . date('Ymd') . '-' . $contactId;
        }

        $description = 'Nachbesserung zu ' . $originNumber;
        $notes = 'Kostenlose Nachbesserung zu ' . $complaintNumber
            . '. Ursprung ' . $originNumber
            . '. Betrag 0. Keine Kundenrechnung.';

        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_vouchers (
                voucher_type, document_kind, document_status, parent_voucher_id, is_draft,
                voucher_date, contact_id, supplier_name, invoice_number, description,
                gross_amount, net_amount, tax_amount, tax_rate, payment_status, notes, created_by
            ) VALUES (
                :voucher_type, :document_kind, :document_status, NULL, 0,
                :voucher_date, :contact_id, :supplier_name, :invoice_number, :description,
                0, 0, 0, 19, :payment_status, :notes, :created_by
            )'
        );
        $stmt->execute([
            'voucher_type' => 'income',
            'document_kind' => VoucherDocumentKind::WORK_ORDER,
            'document_status' => VoucherDocumentStatus::SENT,
            'voucher_date' => date('Y-m-d'),
            'contact_id' => $contactId,
            'supplier_name' => $supplierName,
            'invoice_number' => mb_substr($number, 0, 100),
            'description' => mb_substr($description, 0, 500),
            'payment_status' => 'open',
            'notes' => $notes,
            'created_by' => $userId !== null && $userId > 0 ? $userId : null,
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    private static function markJob(int $jobId, int $complaintId, int $originJobId, string $complaintNumber): void
    {
        Database::pdo()->prepare(
            'UPDATE dg_order_jobs
             SET complaint_id = :complaint_id, origin_job_id = :origin_job_id, title = :title
             WHERE id = :id'
        )->execute([
            'complaint_id' => $complaintId,
            'origin_job_id' => $originJobId,
            'title' => mb_substr('Nachbesserung ' . $complaintNumber, 0, 255),
            'id' => $jobId,
        ]);
    }

    private static function moveToPlanning(int $jobId, ?int $userId): void
    {
        $job = OrderJobRepository::findById($jobId);
        if ($job === null) {
            return;
        }
        $status = strtolower(trim((string) ($job['fulfillment_status'] ?? OrderJobService::STATUS_NEW)));
        if ($status !== OrderJobService::STATUS_NEW) {
            return;
        }
        $target = OrderJobService::planningStatusKey();
        if ($target === '' || $target === $status || !OrderJobService::canTransition($status, $target)) {
            return;
        }
        try {
            OrderJobService::changeStatus(
                $jobId,
                $target,
                $userId,
                null,
                'Nachbesserung angelegt und auf Planung gesetzt.'
            );
        } catch (Throwable) {
            // Der Auftrag bleibt lesbar, auch wenn die Planung noch nicht wechseln kann.
        }
    }
}
