<?php
declare(strict_types=1);

/**
 * Nachkalkulation je Bearbeitungsvorgang.
 * Liest gebuchte Verkaufsbelege der Kette. Bucht nicht und ändert keinen Beleg.
 */
final class OrderJobResultService
{
    public const NOT_RECORDED = 'nicht erfasst';

    public const INCOMPLETE = 'nicht vollständig';

    /** @var list<string> */
    private const REVENUE_KINDS = [
        'partial_invoice',
        'invoice',
        'final_invoice',
    ];

    /**
     * Karte nur bei Baustein Auswertung und vollem Recht oder Buchhaltung/Admin.
     */
    public static function canSeeCard(?User $user): bool
    {
        if ($user === null) {
            return false;
        }
        if (!OrderFulfillmentSettings::moduleEnabled('stats')) {
            return false;
        }

        return self::cardAllowed(
            true,
            DepartmentAccess::moduleLevel($user, 'auftragsbearbeitung'),
            DepartmentAccess::canAccessModule($user, 'buchhaltung'),
            RoleResolver::isAdmin($user)
        );
    }

    /**
     * Reine Sichtregel ohne Datenbank.
     */
    public static function cardAllowed(bool $statsOn, string $orderLevel, bool $accounting, bool $admin): bool
    {
        if (!$statsOn) {
            return false;
        }
        if ($admin || $orderLevel === 'full' || $accounting) {
            return true;
        }

        return false;
    }

    /**
     * Ergebnis eines Vorgangs. Kosten bleiben in dieser Stufe nicht erfasst.
     *
     * @return array{
     *   job_id: int,
     *   revenue: float,
     *   revenue_lines: list<array<string, mixed>>,
     *   material_label: string,
     *   labor_label: string,
     *   machine_visible: bool,
     *   machine_label: string,
     *   result_label: string,
     *   result_amount: null
     * }|null
     */
    public static function forJob(int $jobId): ?array
    {
        OrderJobRepository::ensureReady();
        if (!OrderJobRepository::tablesReady() || $jobId < 1) {
            return null;
        }

        $job = OrderJobRepository::findById($jobId);
        if ($job === null) {
            return null;
        }

        $rootId = (int) ($job['root_voucher_id'] ?? 0);
        $rows = $rootId > 0 ? self::chainAmountRows($rootId) : [];
        $computed = self::revenueFromRows($rows);
        $machineVisible = OrderFulfillmentSettings::moduleEnabled('production');

        return [
            'job_id' => $jobId,
            'revenue' => $computed['revenue'],
            'revenue_lines' => $computed['lines'],
            'material_label' => self::NOT_RECORDED,
            'labor_label' => self::NOT_RECORDED,
            'machine_visible' => $machineVisible,
            'machine_label' => self::NOT_RECORDED,
            'result_label' => self::INCOMPLETE,
            'result_amount' => null,
        ];
    }

    /**
     * Umsatz aus Belegzeilen. Entwurf, Lieferschein und fremde Belege zählen nicht.
     * Kundengutschrift mindert. Netto bleibt der Betrag des Belegs.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{revenue: float, lines: list<array<string, mixed>>}
     */
    public static function revenueFromRows(array $rows): array
    {
        $revenue = 0.0;
        $lines = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $line = self::revenueLine($row);
            if ($line === null) {
                continue;
            }
            $revenue = round($revenue + (float) $line['signed_net'], 2);
            $lines[] = $line;
        }

        return [
            'revenue' => $revenue,
            'lines' => $lines,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    public static function revenueLine(array $row): ?array
    {
        $id = (int) ($row['id'] ?? 0);
        if ($id < 1 || !self::isBooked($row)) {
            return null;
        }

        $type = VoucherRepository::normalizeVoucherType((string) ($row['voucher_type'] ?? ''));
        $kind = VoucherDocumentKind::sanitize((string) ($row['document_kind'] ?? ''));
        $net = round((float) ($row['net_amount'] ?? 0), 2);
        $number = trim((string) ($row['invoice_number'] ?? ''));
        if ($number === '') {
            $number = (string) $id;
        }

        if ($type === 'credit') {
            $signed = round(-1 * abs($net), 2);

            return [
                'id' => $id,
                'document_kind' => $kind,
                'voucher_type' => $type,
                'kind_label' => 'Kundengutschrift',
                'number' => $number,
                'net_amount' => $net,
                'signed_net' => $signed,
            ];
        }

        if ($type !== 'income' || !in_array($kind, self::REVENUE_KINDS, true)) {
            return null;
        }

        $label = VoucherDocumentKind::label($kind);

        return [
            'id' => $id,
            'document_kind' => $kind,
            'voucher_type' => $type,
            'kind_label' => $label !== '' ? $label : 'Beleg',
            'number' => $number,
            'net_amount' => $net,
            'signed_net' => $net,
        ];
    }

    /**
     * Gebucht: kein Entwurf, nicht storniert, nicht als Entwurfstatus.
     *
     * @param array<string, mixed> $row
     */
    public static function isBooked(array $row): bool
    {
        if (!empty($row['is_draft'])) {
            return false;
        }
        if (!empty($row['voided_at'])) {
            return false;
        }
        $status = strtolower(trim((string) ($row['document_status'] ?? '')));

        return $status !== 'draft' && $status !== 'cancelled';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function chainAmountRows(int $rootVoucherId): array
    {
        $ids = [];
        foreach (OrderJobService::chainVouchers($rootVoucherId) as $voucher) {
            $id = (int) ($voucher['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id, parent_voucher_id, document_kind, document_status, voucher_type,
                        is_draft, voided_at, net_amount, invoice_number
                 FROM dg_vouchers
                 WHERE id IN (' . $placeholders . ')
                 ORDER BY id ASC'
            );
            $stmt->execute($ids);
        } catch (Throwable) {
            return [];
        }

        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
