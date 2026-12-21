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
