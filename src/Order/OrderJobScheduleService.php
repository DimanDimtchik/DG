<?php
declare(strict_types=1);

/**
 * Vorgangsbalken des Zeitplans.
 * Liest Beginn und wirksame Frist. Setzt nur Beginn und eigene Frist am Kopf.
 * Erfindet keinen Beginn. Ändert weder Lieferdatum noch Belegstatus und bucht nicht.
 */
final class OrderJobScheduleService
{
    public const HINT_NO_START = 'Beginn nicht gesetzt';
    public const HINT_NO_DATE = 'ohne Termin';

    public static function moduleOn(): bool
    {
        try {
            return OrderFulfillmentSettings::moduleEnabled('gantt');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Balken, Marke oder leere Zeile aus den gespeicherten Tagen.
     * Leerer Beginn bleibt leer. Eigene Frist schlägt das Lieferdatum.
     *
     * @return array{
     *   start_date: string,
     *   own_due_date: string,
     *   due_date: string,
     *   delivery_date: string,
     *   shape: string,
     *   marker_date: string,
     *   hint: string,
     *   overdue: bool,
     *   overdue_label: string
     * }
     */
    public static function barFromDates(
        string $startDate,
        string $ownDueDate,
        string $deliveryDate,
        string $status = '',
        ?string $today = null
    ): array {
        $start = OrderJobService::calendarDay($startDate);
        $ownDue = OrderJobService::calendarDay($ownDueDate);
        $delivery = OrderJobService::calendarDay($deliveryDate);
        $due = OrderJobService::calendarDay(OrderJobService::effectiveDueDate($ownDue, $delivery));

        $shape = 'none';
        $marker = '';
        $hint = '';
        if ($start !== '' && $due !== '') {
            $shape = 'bar';
        } elseif ($start === '' && $due !== '') {
            $shape = 'marker';
            $marker = $due;
            $hint = self::HINT_NO_START;
        } else {
            $hint = self::HINT_NO_DATE;
        }

        $overdue = $due !== '' && OrderJobService::isOverdue($due, $status, $today);

        return [
            'start_date' => $start,
            'own_due_date' => $ownDue,
            'due_date' => $due,
            'delivery_date' => $delivery,
            'shape' => $shape,
            'marker_date' => $marker,
            'hint' => $hint,
            'overdue' => $overdue,
            'overdue_label' => $overdue ? 'überfällig' : '',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function readForJob(int $jobId, ?string $today = null): ?array
    {
        $job = OrderJobRepository::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            return null;
        }

        $rootId = (int) ($job['root_voucher_id'] ?? 0);
        $root = $rootId > 0 ? OrderJobRepository::findVoucher($rootId) : null;
        $bar = self::barFromDates(
            (string) ($job['start_date'] ?? ''),
            (string) ($job['due_date'] ?? ''),
            is_array($root) ? (string) ($root['delivery_date'] ?? '') : '',
            (string) ($job['fulfillment_status'] ?? ''),
            $today
        );
        $bar['job_id'] = (int) $job['id'];
        $bar['document_status'] = is_array($root) ? (string) ($root['document_status'] ?? '') : '';

        return $bar;
    }

    /**
     * Beginn und eigene Frist speichern. Leerer Beginn bleibt leer.
     * Schreibt ein Kopf-Ereignis schedule. Lässt Lieferdatum und Belegstatus unberührt.
     *
     * @return array<string, mixed>
     */
    public static function save(int $jobId, string $startDate, string $ownDueDate, ?int $userId = null): array
    {
        if (!self::moduleOn()) {
            throw new InvalidArgumentException('Der Zeitplan ist ausgeschaltet.');
        }
        if (!OrderJobRepository::scheduleReady()) {
            throw new RuntimeException('Der Beginn am Auftrag ist noch nicht angelegt.');
        }
        if (!OrderJobRepository::eventsReady()) {
            throw new RuntimeException('Historie ist noch nicht angelegt.');
        }

        $job = OrderJobRepository::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            throw new InvalidArgumentException('Auftrag nicht gefunden.');
        }

        $start = self::postedDay($startDate, 'Beginn');
        $due = self::postedDay($ownDueDate, 'Frist');

        $rootId = (int) ($job['root_voucher_id'] ?? 0);
        $root = $rootId > 0 ? OrderJobRepository::findVoucher($rootId) : null;
        $delivery = is_array($root) ? OrderJobService::calendarDay((string) ($root['delivery_date'] ?? '')) : '';
        $effective = OrderJobService::calendarDay(OrderJobService::effectiveDueDate($due, $delivery));
        if ($start !== '' && $effective !== '' && $start > $effective) {
            throw new InvalidArgumentException(
                'Der Beginn ' . self::displayDay($start)
                . ' liegt nach der Frist ' . self::displayDay($effective) . '.'
            );
        }

        $beforeStart = OrderJobService::calendarDay((string) ($job['start_date'] ?? ''));
        $beforeDue = OrderJobService::calendarDay((string) ($job['due_date'] ?? ''));
        if ($beforeStart === $start && $beforeDue === $due) {
            $same = self::readForJob($jobId);
            if ($same === null) {
                throw new RuntimeException('Auftrag nach dem Lesen nicht lesbar.');
            }

            return $same;
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            OrderJobRepository::updateSchedule($jobId, $start, $due);
            OrderJobRepository::insertEvent([
                'job_id' => $jobId,
                'kind' => 'schedule',
                'from_value' => self::eventValue($beforeStart, $beforeDue),
                'to_value' => self::eventValue($start, $due),
                'note' => '',
                'created_by' => $userId !== null ? $userId : 0,
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $saved = self::readForJob($jobId);
        if ($saved === null) {
            throw new RuntimeException('Auftrag nach dem Speichern nicht lesbar.');
        }

        return $saved;
    }

    public const VIEW_LIMIT = 200;

    /**
     * Übersicht mehrerer Vorgänge. Liest nur.
     * Partial filtert über own. Über der Grenze bleiben die Zeilen leer, die Zahl steht dabei.
     *
     * @param array{
     *   status?: string,
     *   own?: bool,
     *   user_id?: int,
     *   owner_user_id?: int,
     *   overdue?: bool,
     *   from?: string,
     *   to?: string,
     *   scale?: string,
     *   today?: string
     * } $filter
     * @return array{
     *   from: string,
     *   to: string,
     *   scale: string,
     *   status: string,
     *   owner_user_id: int,
     *   own: bool,
     *   overdue: bool,
     *   today: string,
     *   total: int,
     *   limited: bool,
     *   limit: int,
     *   columns: list<array{key: string, label: string, start: string, end: string}>,
     *   rows: list<array<string, mixed>>,
     *   owners: list<array{id: int, label: string}>
     * }
     */
    public static function overview(array $filter = []): array
    {
        $today = OrderJobService::calendarDay((string) ($filter['today'] ?? ''));
        if ($today === '') {
            $today = date('Y-m-d');
        }
        [$from, $to] = self::periodBounds(
            (string) ($filter['from'] ?? ''),
            (string) ($filter['to'] ?? ''),
            $today
        );
        $scale = self::normalizeScale((string) ($filter['scale'] ?? ''));
        $status = OrderJobService::normalizeStatusFilter((string) ($filter['status'] ?? ''));
        $own = !empty($filter['own']);
        $userId = (int) ($filter['user_id'] ?? 0);
        $ownerUserId = max(0, (int) ($filter['owner_user_id'] ?? 0));
        if ($own) {
            $ownerUserId = $userId > 0 ? $userId : 0;
        }
        $overdueOnly = !empty($filter['overdue']);

        $empty = [
            'from' => $from,
            'to' => $to,
            'scale' => $scale,
            'status' => $status,
            'owner_user_id' => $ownerUserId,
            'own' => $own,
            'overdue' => $overdueOnly,
            'today' => $today,
            'total' => 0,
            'limited' => false,
            'limit' => self::VIEW_LIMIT,
            'columns' => self::axisColumns($from, $to, $scale),
            'rows' => [],
            'owners' => [],
        ];

        $jobs = OrderJobService::listJobs([
            'own' => $own,
            'user_id' => $userId,
            'today' => $today,
        ]);
        $owners = self::ownerChoices($jobs);
        $starts = self::startDates(array_map(
            static fn (array $job): int => (int) ($job['id'] ?? 0),
            $jobs
        ));

        $matched = [];
        foreach ($jobs as $job) {
            if (!is_array($job)) {
                continue;
            }
            $jobId = (int) ($job['id'] ?? 0);
            if ($jobId < 1) {
                continue;
            }
            $jobStatus = (string) ($job['fulfillment_status'] ?? '');
            if ($status !== '' && $jobStatus !== $status) {
                continue;
            }
            $jobOwner = (int) ($job['owner_user_id'] ?? 0);
            if ($ownerUserId > 0 && $jobOwner !== $ownerUserId) {
                continue;
            }
            if ($overdueOnly && empty($job['overdue'])) {
                continue;
            }

            $start = $starts[$jobId] ?? '';
            $due = OrderJobService::calendarDay((string) ($job['due_date'] ?? ''));
            $bar = self::barFromDates($start, $due, '', $jobStatus, $today);
            if (!self::visibleInPeriod($bar, $from, $to)) {
                continue;
            }

            $title = trim((string) ($job['title'] ?? ''));
            $number = trim((string) ($job['number'] ?? ''));
            $label = $title !== '' ? $title : ($number !== '' ? $number : 'Auftrag');
            $place = self::placeOnAxis($bar, $empty['columns']);
            $matched[] = [
                'id' => $jobId,
                'label' => $label,
                'number' => $number,
                'title' => $title,
                'start_date' => $bar['start_date'],
                'due_date' => $bar['due_date'],
                'fulfillment_status' => $jobStatus,
                'status_label' => (string) ($job['status_label'] ?? ''),
                'owner_user_id' => $jobOwner,
                'owner' => (string) ($job['owner'] ?? ''),
                'shape' => $bar['shape'],
                'marker_date' => $bar['marker_date'],
                'hint' => $bar['hint'],
                'overdue' => $bar['overdue'],
                'overdue_label' => $bar['overdue_label'],
                'offset' => $place['offset'],
                'span' => $place['span'],
            ];
        }

        usort($matched, static function (array $left, array $right): int {
            $leftDue = (string) ($left['due_date'] ?? '');
            $rightDue = (string) ($right['due_date'] ?? '');
            if ($leftDue === '' && $rightDue !== '') {
                return 1;
            }
            if ($rightDue === '' && $leftDue !== '') {
                return -1;
            }
            $byDue = $leftDue <=> $rightDue;
            if ($byDue !== 0) {
                return $byDue;
            }

            return ((int) ($left['id'] ?? 0)) <=> ((int) ($right['id'] ?? 0));
        });

        $total = count($matched);
        $limited = $total > self::VIEW_LIMIT;

        return [
            'from' => $from,
            'to' => $to,
            'scale' => $scale,
            'status' => $status,
            'owner_user_id' => $ownerUserId,
            'own' => $own,
            'overdue' => $overdueOnly,
            'today' => $today,
            'total' => $total,
            'limited' => $limited,
            'limit' => self::VIEW_LIMIT,
            'columns' => $empty['columns'],
            'rows' => $limited ? [] : $matched,
            'owners' => $owners,
        ];
    }

    public static function normalizeScale(string $scale): string
    {
        return strtolower(trim($scale)) === 'woche' ? 'woche' : 'tag';
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function periodBounds(string $from, string $to, string $today): array
    {
        $day = OrderJobService::calendarDay($today);
        if ($day === '') {
            $day = date('Y-m-d');
        }
        $monthStart = substr($day, 0, 7) . '-01';
        $monthEnd = (new DateTimeImmutable($monthStart))->modify('last day of this month')->format('Y-m-d');
        $start = OrderJobService::calendarDay($from);
        $end = OrderJobService::calendarDay($to);
        if ($start === '' && $end === '') {
            return [$monthStart, $monthEnd];
        }
        if ($start === '') {
            $start = $end;
        }
        if ($end === '') {
            $end = $start;
        }
        if ($start > $end) {
            return [$end, $start];
        }

        return [$start, $end];
    }

    /**
     * @return list<array{key: string, label: string, start: string, end: string}>
     */
    public static function axisColumns(string $from, string $to, string $scale): array
    {
        $start = OrderJobService::calendarDay($from);
        $end = OrderJobService::calendarDay($to);
        if ($start === '' || $end === '' || $start > $end) {
            return [];
        }
        $scale = self::normalizeScale($scale);
        $columns = [];
        if ($scale === 'woche') {
            $cursor = new DateTimeImmutable($start);
            $isoDow = (int) $cursor->format('N');
            if ($isoDow > 1) {
                $cursor = $cursor->modify('-' . ($isoDow - 1) . ' days');
            }
            $limit = new DateTimeImmutable($end);
            while ($cursor <= $limit) {
                $weekStart = $cursor->format('Y-m-d');
                $weekEnd = $cursor->modify('+6 days')->format('Y-m-d');
                $columns[] = [
                    'key' => $weekStart,
                    'label' => 'KW ' . $cursor->format('W'),
                    'start' => $weekStart,
                    'end' => $weekEnd,
                ];
                $cursor = $cursor->modify('+7 days');
            }

            return $columns;
        }

        $sameMonth = substr($start, 0, 7) === substr($end, 0, 7);
        $cursor = new DateTimeImmutable($start);
        $limit = new DateTimeImmutable($end);
        while ($cursor <= $limit) {
            $day = $cursor->format('Y-m-d');
            $columns[] = [
                'key' => $day,
                'label' => $sameMonth ? (string) ((int) $cursor->format('j')) : $cursor->format('d.m.'),
                'start' => $day,
                'end' => $day,
            ];
            $cursor = $cursor->modify('+1 day');
        }

        return $columns;
    }

    /**
     * @param array{shape?: string, start_date?: string, due_date?: string, marker_date?: string} $bar
     */
    private static function visibleInPeriod(array $bar, string $from, string $to): bool
    {
        $shape = (string) ($bar['shape'] ?? '');
        if ($shape === 'none') {
            return true;
        }
        if ($shape === 'marker') {
            $marker = OrderJobService::calendarDay((string) ($bar['marker_date'] ?? ''));

            return $marker !== '' && $marker >= $from && $marker <= $to;
        }
        $start = OrderJobService::calendarDay((string) ($bar['start_date'] ?? ''));
        $due = OrderJobService::calendarDay((string) ($bar['due_date'] ?? ''));
        if ($start === '' || $due === '') {
            return false;
        }

        return $start <= $to && $due >= $from;
    }

    /**
     * @param array{shape?: string, start_date?: string, due_date?: string, marker_date?: string} $bar
     * @param list<array{key: string, label: string, start: string, end: string}> $columns
     * @return array{offset: int, span: int}
     */
    private static function placeOnAxis(array $bar, array $columns): array
    {
        $shape = (string) ($bar['shape'] ?? '');
        if ($shape === 'marker') {
            $rangeStart = OrderJobService::calendarDay((string) ($bar['marker_date'] ?? ''));
            $rangeEnd = $rangeStart;
        } elseif ($shape === 'bar') {
            $rangeStart = OrderJobService::calendarDay((string) ($bar['start_date'] ?? ''));
            $rangeEnd = OrderJobService::calendarDay((string) ($bar['due_date'] ?? ''));
        } else {
            return ['offset' => 0, 'span' => 0];
        }
        if ($rangeStart === '' || $rangeEnd === '' || $columns === []) {
            return ['offset' => 0, 'span' => 0];
        }

        $offset = 0;
        $span = 0;
        foreach ($columns as $index => $column) {
            $colStart = (string) ($column['start'] ?? '');
            $colEnd = (string) ($column['end'] ?? '');
            if ($colStart === '' || $colEnd === '') {
                continue;
            }
            if ($rangeStart <= $colEnd && $rangeEnd >= $colStart) {
                if ($offset === 0) {
                    $offset = $index + 1;
                }
                $span++;
            }
        }

        return ['offset' => $offset, 'span' => $span];
    }

    /**
     * @param list<array<string, mixed>> $jobs
     * @return list<array{id: int, label: string}>
     */
    private static function ownerChoices(array $jobs): array
    {
        $owners = [];
        foreach ($jobs as $job) {
            if (!is_array($job)) {
                continue;
            }
            $id = (int) ($job['owner_user_id'] ?? 0);
            $label = trim((string) ($job['owner'] ?? ''));
            if ($id < 1 || $label === '' || isset($owners[$id])) {
                continue;
            }
            $owners[$id] = ['id' => $id, 'label' => $label];
        }
        $list = array_values($owners);
        usort($list, static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));

        return $list;
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    private static function startDates(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn (int $id): int => $id, $ids),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === [] || !OrderJobRepository::scheduleReady()) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id, start_date FROM dg_order_jobs WHERE id IN (' . $placeholders . ')'
            );
            $stmt->execute($ids);
        } catch (Throwable) {
            return [];
        }

        $starts = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $starts[$id] = OrderJobService::calendarDay((string) ($row['start_date'] ?? ''));
        }

        return $starts;
    }

    private static function postedDay(string $value, string $label): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $day = OrderJobService::calendarDay($value);
        if ($day === '') {
            throw new InvalidArgumentException($label . ' ist kein gültiger Tag.');
        }

        return $day;
    }

    private static function eventValue(string $start, string $due): string
    {
        return ($start !== '' ? $start : '—') . ' / ' . ($due !== '' ? $due : '—');
    }

    private static function displayDay(string $iso): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $match) !== 1) {
            return $iso;
        }

        return $match[3] . '.' . $match[2] . '.' . $match[1];
    }
}
