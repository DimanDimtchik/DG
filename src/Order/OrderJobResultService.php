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
     * Übersicht nur bei Baustein Auswertung und vollem Recht. Admin gilt als voll.
     */
    public static function canSeeOverview(?User $user): bool
    {
        if ($user === null) {
            return false;
        }
        if (!OrderFulfillmentSettings::moduleEnabled('stats')) {
            return false;
        }

        return self::overviewAllowed(
            true,
            DepartmentAccess::moduleLevel($user, 'auftragsbearbeitung'),
            RoleResolver::isAdmin($user)
        );
    }

    /**
     * Reine Sichtregel der Übersicht. Teilrecht und Buchhaltung ohne volles Recht sehen sie nicht.
     */
    public static function overviewAllowed(bool $statsOn, string $orderLevel, bool $admin): bool
    {
        if (!$statsOn) {
            return false;
        }

        return $admin || $orderLevel === 'full';
    }

    /**
     * CSV derselben Übersicht. Nur volles Recht, Admin gilt als voll.
     */
    public static function csvAllowed(bool $statsOn, string $orderLevel, bool $admin): bool
    {
        return self::overviewAllowed($statsOn, $orderLevel, $admin);
    }

    /**
     * Ergebnis eines Vorgangs.
     * Umsatz netto minus erfasste Kosten. Fehlende Kosten zählen nicht als null.
     * Schreibt nicht und legt keinen Snapshot an.
     *
     * @return array<string, mixed>|null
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
        $costsOn = self::timeMaterialOn();
        $materialRows = $costsOn ? self::materialRows($jobId) : [];
        $laborRows = $costsOn ? self::laborRows($jobId) : [];
        $minutes = 0;
        foreach ($laborRows as $laborRow) {
            $minutes += (int) ($laborRow['minutes'] ?? 0);
        }
        $material = self::materialFromRows($costsOn, $materialRows);
        $labor = self::laborFromMinutes($costsOn, $minutes, self::currentLaborRate());
        $machine = self::machineFromAssignments(
            self::productionOn(),
            self::machineAssignmentsForJob($jobId)
        );
        $result = self::resultFromParts((float) $computed['revenue'], $material, $labor, $machine);

        return [
            'job_id' => $jobId,
            'revenue' => $computed['revenue'],
            'revenue_lines' => $computed['lines'],
            'material_recorded' => $material['recorded'],
            'material_amount' => $material['amount'],
            'material_label' => $material['label'],
            'material_lines' => $materialRows,
            'labor_recorded' => $labor['recorded'],
            'labor_amount' => $labor['amount'],
            'labor_label' => $labor['label'],
            'labor_lines' => $laborRows,
            'labor_minutes' => $minutes,
            'machine_visible' => $machine['visible'],
            'machine_recorded' => $machine['recorded'],
            'machine_amount' => $machine['amount'],
            'machine_label' => $machine['label'],
            'machine_lines' => $machine['lines'],
            'result_label' => $result['label'],
            'result_amount' => $result['amount'],
        ];
    }

    /**
     * Material Ist aus gespeicherten Zeilen. Ohne Baustein oder ohne Zeilen: nicht erfasst.
     * Eine Zeile ohne Einkaufspreis lässt die Summe nicht erfasst.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{recorded: bool, amount: ?float, label: string}
     */
    public static function materialFromRows(bool $moduleOn, array $rows): array
    {
        if (!$moduleOn || $rows === []) {
            return self::missingCost();
        }

        $sum = 0.0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                return self::missingCost();
            }
            $unitCost = self::nullableAmount($row['unit_cost'] ?? null);
            $quantity = (float) ($row['quantity'] ?? 0);
            if ($unitCost === null || $quantity <= 0) {
                return self::missingCost();
            }
            $sum += round($quantity * $unitCost, 2);
        }

        $amount = round($sum, 2);

        return [
            'recorded' => true,
            'amount' => $amount,
            'label' => self::moneyLabel($amount),
        ];
    }

    /**
     * Personalkosten = Stunden × Instanzsatz.
     * Ohne Baustein, ohne Stunden, leerer Satz oder Satz 0: nicht erfasst.
     *
     * @return array{recorded: bool, amount: ?float, label: string}
     */
    public static function laborFromMinutes(bool $moduleOn, int $minutes, string $rate): array
    {
        if (!$moduleOn || $minutes < 1) {
            return self::missingCost();
        }
        $rate = trim($rate);
        if ($rate === '' || !is_numeric($rate) || (float) $rate == 0.0) {
            return self::missingCost();
        }

        $amount = round(($minutes / 60) * (float) $rate, 2);

        return [
            'recorded' => true,
            'amount' => $amount,
            'label' => self::moneyLabel($amount),
        ];
    }

    /**
     * Maschinenkosten nur bei Fertigung und vorhandener Zuordnung.
     * Ohne Zuordnung fehlt die Position. Zuordnung ohne Satz: nicht erfasst.
     *
     * @param list<array<string, mixed>> $assignments
     * @return array{visible: bool, recorded: bool, amount: ?float, label: string, lines: list<array<string, mixed>>}
     */
    public static function machineFromAssignments(bool $productionOn, array $assignments): array
    {
        $lines = [];
        foreach ($assignments as $assignment) {
            if (is_array($assignment)) {
                $lines[] = $assignment;
            }
        }
        if (!$productionOn || $lines === []) {
            return [
                'visible' => false,
                'recorded' => false,
                'amount' => null,
                'label' => '',
                'lines' => [],
            ];
        }

        $sum = 0.0;
        foreach ($lines as $line) {
            $rate = self::nullableAmount($line['rate'] ?? null);
            $hours = (float) ($line['hours'] ?? 0);
            if ($rate === null || $hours <= 0) {
                return [
                    'visible' => true,
                    'recorded' => false,
                    'amount' => null,
                    'label' => self::NOT_RECORDED,
                    'lines' => $lines,
                ];
            }
            $sum += round($hours * $rate, 2);
        }

        $amount = round($sum, 2);

        return [
            'visible' => true,
            'recorded' => true,
            'amount' => $amount,
            'label' => self::moneyLabel($amount),
            'lines' => $lines,
        ];
    }

    /**
     * Ergebnis nur, wenn jede angezeigte Kostenart erfasst ist.
     *
     * @param array{recorded: bool, amount: ?float, label: string} $material
     * @param array{recorded: bool, amount: ?float, label: string} $labor
     * @param array{visible: bool, recorded: bool, amount: ?float, label: string} $machine
     * @return array{amount: ?float, label: string}
     */
    public static function resultFromParts(float $revenue, array $material, array $labor, array $machine): array
    {
        if (empty($material['recorded']) || empty($labor['recorded'])) {
            return ['amount' => null, 'label' => self::INCOMPLETE];
        }
        if (!empty($machine['visible']) && empty($machine['recorded'])) {
            return ['amount' => null, 'label' => self::INCOMPLETE];
        }

        $amount = round(
            $revenue
            - (float) $material['amount']
            - (float) $labor['amount']
            - (!empty($machine['visible']) ? (float) $machine['amount'] : 0.0),
            2
        );

        return [
            'amount' => $amount,
            'label' => self::moneyLabel($amount),
        ];
    }

    public static function moneyLabel(float $amount): string
    {
        return VoucherRepository::formatMoney($amount) . ' €';
    }

    /**
     * @return array{recorded: bool, amount: null, label: string}
     */
    private static function missingCost(): array
    {
        return [
            'recorded' => false,
            'amount' => null,
            'label' => self::NOT_RECORDED,
        ];
    }

    private static function nullableAmount(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (!is_numeric($raw)) {
            return null;
        }
        $amount = round((float) $raw, 4);
        if ($amount <= 0) {
            return null;
        }

        return $amount;
    }

    private static function timeMaterialOn(): bool
    {
        try {
            return OrderFulfillmentSettings::moduleEnabled('time_material');
        } catch (Throwable) {
            return false;
        }
    }

    private static function productionOn(): bool
    {
        try {
            return OrderFulfillmentSettings::moduleEnabled('production');
        } catch (Throwable) {
            return false;
        }
    }

    private static function currentLaborRate(): string
    {
        try {
            return OrderFulfillmentSettings::laborRate();
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function materialRows(int $jobId): array
    {
        try {
            return OrderJobMaterialService::listForJob($jobId);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function laborRows(int $jobId): array
    {
        try {
            return OrderJobTimeService::listForJob($jobId);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Maschinenzuordnung am Vorgang. Ohne eigene Zuordnung bleibt die Liste leer.
     * Die Position erscheint dann nicht, auch wenn der Baustein Fertigung an ist.
     *
     * @return list<array<string, mixed>>
     */
    private static function machineAssignmentsForJob(int $jobId): array
    {
        unset($jobId);

        return [];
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

    /**
     * Übersicht abgeschlossener Vorgänge.
     * Zeitraum nach closed_at. Offene Vorgänge fehlen in Zeilen und Summe.
     * Dieselben Ergebnisregeln wie die Karte. Schreibt nicht.
     *
     * @param array{from?: string, to?: string, contact_id?: int, owner_user_id?: int} $filter
     * @return array{
     *   from: string,
     *   to: string,
     *   contact_id: int,
     *   owner_user_id: int,
     *   rows: list<array<string, mixed>>,
     *   revenue: float,
     *   count: int,
     *   customers: list<array{id: int, label: string}>,
     *   owners: list<array{id: int, label: string}>
     * }
     */
    public static function overview(array $filter = []): array
    {
        $from = OrderJobService::calendarDay((string) ($filter['from'] ?? ''));
        $to = OrderJobService::calendarDay((string) ($filter['to'] ?? ''));
        if ($from !== '' && $to !== '' && $from > $to) {
            $swap = $from;
            $from = $to;
            $to = $swap;
        }
        $contactId = max(0, (int) ($filter['contact_id'] ?? 0));
        $ownerUserId = max(0, (int) ($filter['owner_user_id'] ?? 0));

        $empty = [
            'from' => $from,
            'to' => $to,
            'contact_id' => $contactId,
            'owner_user_id' => $ownerUserId,
            'rows' => [],
            'revenue' => 0.0,
            'count' => 0,
            'customers' => [],
            'owners' => [],
            'material_label' => self::NOT_RECORDED,
            'labor_label' => self::NOT_RECORDED,
            'machine_visible' => false,
            'machine_label' => self::NOT_RECORDED,
            'result_label' => self::INCOMPLETE,
            'result_amount' => null,
        ];

        OrderJobRepository::ensureReady();
        if (!OrderJobRepository::tablesReady()) {
            return $empty;
        }

        $periodRows = [];
        foreach (self::closedJobRows() as $job) {
            $closedDay = OrderJobService::calendarDay((string) ($job['closed_at'] ?? ''));
            if (!self::closedInPeriod($closedDay, $from, $to)) {
                continue;
            }
            $periodRows[] = $job;
        }

        $customers = [];
        $owners = [];
        foreach ($periodRows as $job) {
            $jobContact = (int) ($job['contact_id'] ?? 0);
            $jobOwner = (int) ($job['owner_user_id'] ?? 0);
            $customer = trim((string) ($job['customer'] ?? ''));
            $owner = trim((string) ($job['owner'] ?? ''));
            if ($jobContact > 0 && $customer !== '' && !isset($customers[$jobContact])) {
                $customers[$jobContact] = ['id' => $jobContact, 'label' => $customer];
            }
            if ($jobOwner > 0 && $owner !== '' && !isset($owners[$jobOwner])) {
                $owners[$jobOwner] = ['id' => $jobOwner, 'label' => $owner];
            }
        }
        $customerList = array_values($customers);
        $ownerList = array_values($owners);
        usort($customerList, static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));
        usort($ownerList, static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));

        $rows = [];
        $revenue = 0.0;
        foreach ($periodRows as $job) {
            $jobContact = (int) ($job['contact_id'] ?? 0);
            $jobOwner = (int) ($job['owner_user_id'] ?? 0);
            if ($contactId > 0 && $jobContact !== $contactId) {
                continue;
            }
            if ($ownerUserId > 0 && $jobOwner !== $ownerUserId) {
                continue;
            }
            $jobId = (int) ($job['id'] ?? 0);
            $result = $jobId > 0 ? self::forJob($jobId) : null;
            $jobRevenue = is_array($result) ? round((float) ($result['revenue'] ?? 0), 2) : 0.0;
            $revenue = round($revenue + $jobRevenue, 2);
            $closedAt = (string) ($job['closed_at'] ?? '');
            $machineVisible = is_array($result) && !empty($result['machine_visible']);
            $rows[] = [
                'id' => $jobId,
                'number' => (string) ($job['number'] ?? ''),
                'customer' => (string) ($job['customer'] ?? ''),
                'owner' => (string) ($job['owner'] ?? ''),
                'contact_id' => $jobContact,
                'owner_user_id' => $jobOwner,
                'closed_at' => $closedAt,
                'closed_day' => OrderJobService::calendarDay($closedAt),
                'revenue' => $jobRevenue,
                'material_recorded' => is_array($result) && !empty($result['material_recorded']),
                'material_amount' => is_array($result) ? ($result['material_amount'] ?? null) : null,
                'material_label' => is_array($result)
                    ? (string) ($result['material_label'] ?? self::NOT_RECORDED)
                    : self::NOT_RECORDED,
                'labor_recorded' => is_array($result) && !empty($result['labor_recorded']),
                'labor_amount' => is_array($result) ? ($result['labor_amount'] ?? null) : null,
                'labor_label' => is_array($result)
                    ? (string) ($result['labor_label'] ?? self::NOT_RECORDED)
                    : self::NOT_RECORDED,
                'machine_visible' => $machineVisible,
                'machine_recorded' => $machineVisible && is_array($result) && !empty($result['machine_recorded']),
                'machine_amount' => $machineVisible && is_array($result) ? ($result['machine_amount'] ?? null) : null,
                'machine_label' => $machineVisible && is_array($result)
                    ? (string) ($result['machine_label'] ?? self::NOT_RECORDED)
                    : '—',
                'result_amount' => is_array($result) ? ($result['result_amount'] ?? null) : null,
                'result_label' => is_array($result)
                    ? (string) ($result['result_label'] ?? self::INCOMPLETE)
                    : self::INCOMPLETE,
            ];
        }

        $totals = self::overviewTotals($rows);

        return [
            'from' => $from,
            'to' => $to,
            'contact_id' => $contactId,
            'owner_user_id' => $ownerUserId,
            'rows' => $rows,
            'revenue' => $revenue,
            'count' => count($rows),
            'customers' => $customerList,
            'owners' => $ownerList,
            'material_label' => $totals['material_label'],
            'labor_label' => $totals['labor_label'],
            'machine_visible' => $totals['machine_visible'],
            'machine_label' => $totals['machine_label'],
            'result_label' => $totals['result_label'],
            'result_amount' => $totals['result_amount'],
        ];
    }

    /**
     * Summe der Übersicht. Eine fehlende Kostenart bleibt nicht erfasst und zählt nicht als null.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{
     *   material_label: string,
     *   labor_label: string,
     *   machine_visible: bool,
     *   machine_label: string,
     *   result_label: string,
     *   result_amount: ?float
     * }
     */
    public static function overviewTotals(array $rows): array
    {
        $machineVisible = self::overviewShowsMachine($rows);
        if ($rows === []) {
            return [
                'material_label' => self::NOT_RECORDED,
                'labor_label' => self::NOT_RECORDED,
                'machine_visible' => false,
                'machine_label' => self::NOT_RECORDED,
                'result_label' => self::INCOMPLETE,
                'result_amount' => null,
            ];
        }

        $material = self::sumRecorded($rows, 'material_recorded', 'material_amount');
        $labor = self::sumRecorded($rows, 'labor_recorded', 'labor_amount');
        $machineLabel = self::NOT_RECORDED;
        $machineRecorded = false;
        if ($machineVisible) {
            $machineSum = 0.0;
            $machineRecorded = true;
            foreach ($rows as $row) {
                if (empty($row['machine_visible'])) {
                    continue;
                }
                if (empty($row['machine_recorded']) || !is_numeric($row['machine_amount'] ?? null)) {
                    $machineRecorded = false;
                    break;
                }
                $machineSum += (float) $row['machine_amount'];
            }
            if ($machineRecorded) {
                $machineLabel = self::moneyLabel(round($machineSum, 2));
            }
        }

        $resultAmount = null;
        $resultLabel = self::INCOMPLETE;
        if ($material['recorded'] && $labor['recorded'] && (!$machineVisible || $machineRecorded)) {
            $sum = 0.0;
            $complete = true;
            foreach ($rows as $row) {
                if (!is_numeric($row['result_amount'] ?? null)) {
                    $complete = false;
                    break;
                }
                $sum += (float) $row['result_amount'];
            }
            if ($complete) {
                $resultAmount = round($sum, 2);
                $resultLabel = self::moneyLabel($resultAmount);
            }
        }

        return [
            'material_label' => $material['label'],
            'labor_label' => $labor['label'],
            'machine_visible' => $machineVisible,
            'machine_label' => $machineVisible ? $machineLabel : '',
            'result_label' => $resultLabel,
            'result_amount' => $resultAmount,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array{recorded: bool, label: string}
     */
    private static function sumRecorded(array $rows, string $recordedKey, string $amountKey): array
    {
        $sum = 0.0;
        foreach ($rows as $row) {
            if (empty($row[$recordedKey]) || !is_numeric($row[$amountKey] ?? null)) {
                return ['recorded' => false, 'label' => self::NOT_RECORDED];
            }
            $sum += (float) $row[$amountKey];
        }

        return ['recorded' => true, 'label' => self::moneyLabel(round($sum, 2))];
    }

    /**
     * Spalten der Übersicht. Maschinenkosten nur, wenn die Übersicht sie zeigt.
     *
     * @return list<string>
     */
    public static function overviewColumnLabels(bool $machineVisible): array
    {
        $columns = [
            'Nummer',
            'Kunde',
            'Verantwortlich',
            'Abschluss',
            'Umsatz netto',
            'Material',
            'Personalkosten',
        ];
        if ($machineVisible) {
            $columns[] = 'Maschinenkosten';
        }
        $columns[] = 'Ergebnis';

        return $columns;
    }

    /**
     * CSV derselben Übersicht. Eine Zeile je Vorgang. Abschluss als ISO-Datum.
     * Schreibt nicht und paginiert nicht.
     *
     * @param array<string, mixed> $overview
     */
    public static function overviewCsv(array $overview): string
    {
        $rows = [];
        foreach (is_array($overview['rows'] ?? null) ? $overview['rows'] : [] as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }
        $machineVisible = self::overviewShowsMachine($rows);

        $fh = fopen('php://temp', 'r+');
        if ($fh === false) {
            return '';
        }
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, self::overviewColumnLabels($machineVisible), ';', '"', '\\');
        foreach ($rows as $row) {
            fputcsv($fh, self::overviewCsvRow($row, $machineVisible), ';', '"', '\\');
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return is_string($csv) ? $csv : '';
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    public static function overviewShowsMachine(array $rows): bool
    {
        foreach ($rows as $row) {
            if (!empty($row['machine_visible'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $row
     * @return list<string>
     */
    public static function overviewCsvRow(array $row, bool $machineVisible): array
    {
        $closed = OrderJobService::calendarDay((string) ($row['closed_day'] ?? ''));
        if ($closed === '') {
            $closed = OrderJobService::calendarDay((string) ($row['closed_at'] ?? ''));
        }
        $cells = [
            self::csvCell((string) ($row['number'] ?? '')),
            self::csvCell((string) ($row['customer'] ?? '')),
            self::csvCell((string) ($row['owner'] ?? '')),
            $closed,
            self::csvMoney((float) ($row['revenue'] ?? 0)),
            self::csvCell((string) ($row['material_label'] ?? self::NOT_RECORDED)),
            self::csvCell((string) ($row['labor_label'] ?? self::NOT_RECORDED)),
        ];
        if ($machineVisible) {
            $cells[] = self::csvCell((string) ($row['machine_label'] ?? self::NOT_RECORDED));
        }
        $cells[] = self::csvCell((string) ($row['result_label'] ?? self::INCOMPLETE));

        return $cells;
    }

    public static function csvMoney(float $amount): string
    {
        return number_format(round($amount, 2), 2, ',', '');
    }

    public static function csvCell(string $value): string
    {
        $trimmed = ltrim($value);
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * Abgeschlossener Kalendertag liegt im Zeitraum. Leere Grenze lässt die Seite offen.
     * Ohne Abschlusstag ist der Vorgang offen und fehlt.
     */
    public static function closedInPeriod(string $closedDay, string $from, string $to): bool
    {
        $closedDay = OrderJobService::calendarDay($closedDay);
        if ($closedDay === '') {
            return false;
        }
        $from = OrderJobService::calendarDay($from);
        $to = OrderJobService::calendarDay($to);
        if ($from !== '' && $closedDay < $from) {
            return false;
        }
        if ($to !== '' && $closedDay > $to) {
            return false;
        }

        return true;
    }

    /**
     * Köpfe mit Abschlusszeitpunkt. Offene und abgebrochene ohne closed_at fehlen.
     *
     * @return list<array<string, mixed>>
     */
    private static function closedJobRows(): array
    {
        try {
            $stmt = Database::pdo()->query(
                'SELECT
                    j.id,
                    j.root_voucher_id,
                    j.contact_id,
                    j.owner_user_id,
                    j.closed_at,
                    j.title,
                    v.invoice_number,
                    c.company_name,
                    c.display_name AS contact_display_name,
                    c.first_name,
                    c.last_name,
                    u.display_name AS owner_display_name,
                    u.username AS owner_username
                 FROM dg_order_jobs j
                 LEFT JOIN dg_vouchers v ON v.id = j.root_voucher_id
                 LEFT JOIN dg_contacts c ON c.id = j.contact_id
                 LEFT JOIN dg_users u ON u.id = j.owner_user_id
                 WHERE j.closed_at IS NOT NULL AND j.closed_at <> \'\'
                 ORDER BY j.closed_at DESC, j.id DESC'
            );
        } catch (Throwable) {
            return [];
        }
        if ($stmt === false) {
            return [];
        }

        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $number = trim((string) ($row['invoice_number'] ?? ''));
            if ($number === '') {
                $rootId = (int) ($row['root_voucher_id'] ?? 0);
                $number = $rootId > 0 ? (string) $rootId : '';
            }
            $rows[] = [
                'id' => (int) ($row['id'] ?? 0),
                'contact_id' => (int) ($row['contact_id'] ?? 0),
                'owner_user_id' => (int) ($row['owner_user_id'] ?? 0),
                'closed_at' => (string) ($row['closed_at'] ?? ''),
                'number' => $number,
                'customer' => self::contactLabel($row),
                'owner' => self::ownerLabel($row),
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function contactLabel(array $row): string
    {
        $company = trim((string) ($row['company_name'] ?? ''));
        if ($company !== '') {
            return $company;
        }
        $display = trim((string) ($row['contact_display_name'] ?? ''));
        if ($display !== '') {
            return $display;
        }

        return trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function ownerLabel(array $row): string
    {
        $display = trim((string) ($row['owner_display_name'] ?? ''));
        if ($display !== '') {
            return $display;
        }

        return trim((string) ($row['owner_username'] ?? ''));
    }
}
