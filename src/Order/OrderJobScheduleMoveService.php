<?php
declare(strict_types=1);

/**
 * Balken des Zeitplans verschieben.
 * Schreibt erst nach Bestätigung der neuen Tage.
 * Eine Marke ohne Beginn wird zu Beginn und Frist bzw. Ende.
 * Dieselben Prüfungen wie beim Setzen des Zeitraums und bei der Abhängigkeit.
 * Abwesenheit der verantwortlichen Person ist ein Hinweis. Speichern bleibt erlaubt.
 * Ändert weder Lieferdatum noch Belegstatus und bucht nicht.
 */
final class OrderJobScheduleMoveService
{
    public const ABSENCE_HINT = 'Die verantwortliche Person ist an einem neuen Tag abwesend. Speichern bleibt erlaubt.';

    public static function moduleOn(): bool
    {
        return OrderJobScheduleService::moduleOn();
    }

    /**
     * Vorschau eines Vorgangsbalkens. Schreibt nichts.
     *
     * @return array<string, mixed>
     */
    public static function previewJob(int $jobId, string $startDate, string $dueDate): array
    {
        $prepared = self::prepareJob($jobId, $startDate, $dueDate);

        return self::present($prepared);
    }

    /**
     * Vorschau eines Schrittbalkens. Schreibt nichts.
     *
     * @return array<string, mixed>
     */
    public static function previewStep(int $jobId, int $stepId, string $startDate, string $endDate): array
    {
        $prepared = self::prepareStep($jobId, $stepId, $startDate, $endDate);

        return self::present($prepared);
    }

    /**
     * Vorgangsbalken verschieben. Ohne Bestätigung keine Änderung.
     *
     * @return array<string, mixed>
     */
    public static function confirmJob(
        int $jobId,
        string $startDate,
        string $dueDate,
        bool $confirmed,
        ?int $userId = null
    ): array {
        self::assertConfirmed($confirmed);
        $prepared = self::prepareJob($jobId, $startDate, $dueDate);

        return OrderJobScheduleService::save(
            $jobId,
            (string) $prepared['to_start'],
            (string) $prepared['to_end'],
            $userId
        );
    }

    /**
     * Schrittbalken verschieben. Ohne Bestätigung keine Änderung.
     *
     * @return array<string, mixed>
     */
    public static function confirmStep(
        int $jobId,
        int $stepId,
        string $startDate,
        string $endDate,
        bool $confirmed,
        ?int $userId = null
    ): array {
        self::assertConfirmed($confirmed);
        $prepared = self::prepareStep($jobId, $stepId, $startDate, $endDate);

        return OrderJobStepService::save(
            $jobId,
            $stepId,
            (string) $prepared['title'],
            (string) $prepared['to_start'],
            (string) $prepared['to_end'],
            $userId
        );
    }

    /**
     * Maske für Formular und Bestätigung. Liest nur.
     *
     * @return array<string, mixed>|null
     */
    public static function screen(
        int $jobId,
        string $kind,
        int $stepId,
        string $startDate,
        string $endDate,
        bool $showConfirm
    ): ?array {
        $kind = $kind === 'step' ? 'step' : 'job';
        $job = OrderJobRepository::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            return null;
        }

        $label = trim((string) ($job['title'] ?? ''));
        $fromStart = '';
        $fromEnd = '';
        $endLabel = 'Frist';
        $marker = false;
        if ($kind === 'step') {
            $step = OrderJobStepService::findForJob($jobId, $stepId);
            if ($step === null) {
                return null;
            }
            $label = trim((string) ($step['title'] ?? ''));
            $fromStart = (string) ($step['start_date'] ?? '');
            $fromEnd = (string) ($step['end_date'] ?? '');
            $endLabel = 'Ende';
            $marker = ($step['shape'] ?? '') === 'marker';
        } else {
            $bar = OrderJobScheduleService::readForJob($jobId);
            if ($bar === null) {
                return null;
            }
            $fromStart = (string) ($bar['start_date'] ?? '');
            $fromEnd = (string) ($bar['due_date'] ?? '');
            $marker = ($bar['shape'] ?? '') === 'marker';
        }
        if ($label === '') {
            $label = $kind === 'step' ? 'Schritt' : 'Auftrag';
        }

        $screen = [
            'job_id' => $jobId,
            'kind' => $kind,
            'step_id' => $kind === 'step' ? $stepId : 0,
            'label' => $label,
            'from_start' => $fromStart,
            'from_end' => $fromEnd,
            'end_label' => $endLabel,
            'marker' => $marker,
            'posted_start' => trim($startDate),
            'posted_end' => trim($endDate),
            'show_confirm' => false,
            'preview' => null,
            'error' => '',
        ];
        if (!$showConfirm) {
            return $screen;
        }

        try {
            $preview = $kind === 'step'
                ? self::previewStep($jobId, $stepId, $startDate, $endDate)
                : self::previewJob($jobId, $startDate, $endDate);
            $screen['show_confirm'] = true;
            $screen['preview'] = $preview;
            $screen['posted_start'] = (string) ($preview['to_start'] ?? '');
            $screen['posted_end'] = (string) ($preview['to_end'] ?? '');
        } catch (Throwable $e) {
            $screen['error'] = $e->getMessage();
        }

        return $screen;
    }

    public static function visibleTo(int $jobId, int $userId, bool $ownOnly): bool
    {
        $job = OrderJobRepository::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            return false;
        }
        if (!$ownOnly) {
            return true;
        }

        return $userId > 0 && (int) ($job['owner_user_id'] ?? 0) === $userId;
    }

    private static function assertConfirmed(bool $confirmed): void
    {
        if (!$confirmed) {
            throw new InvalidArgumentException('Die neuen Tage sind noch nicht bestätigt.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function prepareJob(int $jobId, string $startDate, string $dueDate): array
    {
        self::assertJobWritable($jobId);
        $bar = OrderJobScheduleService::readForJob($jobId);
        if ($bar === null) {
            throw new InvalidArgumentException('Auftrag nicht gefunden.');
        }

        $start = self::postedDay($startDate, 'Beginn');
        $due = self::postedDay($dueDate, 'Frist');
        $marker = ($bar['shape'] ?? '') === 'marker';
        self::assertBothDays($start, $due, $marker, 'Frist');

        $job = OrderJobRepository::findById($jobId);
        $rootId = is_array($job) ? (int) ($job['root_voucher_id'] ?? 0) : 0;
        $root = $rootId > 0 ? OrderJobRepository::findVoucher($rootId) : null;
        $delivery = is_array($root) ? OrderJobService::calendarDay((string) ($root['delivery_date'] ?? '')) : '';
        $effective = OrderJobService::calendarDay(OrderJobService::effectiveDueDate($due, $delivery));
        if ($start !== '' && $effective !== '' && $start > $effective) {
            throw new InvalidArgumentException(
                'Der Beginn ' . self::displayDay($start)
                . ' liegt nach der Frist ' . self::displayDay($effective) . '.'
            );
        }

        $title = is_array($job) ? trim((string) ($job['title'] ?? '')) : '';
        $ownerId = is_array($job) ? (int) ($job['owner_user_id'] ?? 0) : 0;

        return [
            'kind' => 'job',
            'job_id' => $jobId,
            'step_id' => 0,
            'title' => $title !== '' ? $title : 'Auftrag',
            'from_start' => (string) ($bar['start_date'] ?? ''),
            'from_end' => (string) ($bar['due_date'] ?? ''),
            'to_start' => $start,
            'to_end' => $due,
            'end_label' => 'Frist',
            'marker' => $marker,
            'absence_hint' => self::absenceHint($ownerId, $start, $due),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function prepareStep(int $jobId, int $stepId, string $startDate, string $endDate): array
    {
        self::assertJobWritable($jobId);
        if (!OrderJobStepService::stepsReady()) {
            throw new RuntimeException('Die Schritte sind noch nicht angelegt.');
        }
        $step = OrderJobStepService::findForJob($jobId, $stepId);
        if ($step === null) {
            throw new InvalidArgumentException('Schritt nicht gefunden.');
        }

        $start = self::postedDay($startDate, 'Beginn');
        $end = self::postedDay($endDate, 'Ende');
        $marker = ($step['shape'] ?? '') === 'marker';
        self::assertBothDays($start, $end, $marker, 'Ende');
        if ($end < $start) {
            throw new InvalidArgumentException(
                'Das Ende ' . self::displayDay($end)
                . ' liegt vor dem Beginn ' . self::displayDay($start) . '.'
            );
        }

        $title = trim((string) ($step['title'] ?? ''));
        OrderJobStepLinkService::assertStepKeepsLinks($jobId, $stepId, $title, $start, $end);

        $job = OrderJobRepository::findById($jobId);
        $ownerId = is_array($job) ? (int) ($job['owner_user_id'] ?? 0) : 0;

        return [
            'kind' => 'step',
            'job_id' => $jobId,
            'step_id' => $stepId,
            'title' => $title !== '' ? $title : 'Schritt',
            'from_start' => (string) ($step['start_date'] ?? ''),
            'from_end' => (string) ($step['end_date'] ?? ''),
            'to_start' => $start,
            'to_end' => $end,
            'end_label' => 'Ende',
            'marker' => $marker,
            'absence_hint' => self::absenceHint($ownerId, $start, $end),
        ];
    }

    private static function assertJobWritable(int $jobId): void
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
    }

    private static function assertBothDays(string $start, string $end, bool $marker, string $endLabel): void
    {
        if ($start !== '' && $end !== '') {
            return;
        }
        if ($marker) {
            throw new InvalidArgumentException(
                'Die Marke hat keinen Beginn. Bitte Beginn und ' . $endLabel . ' setzen.'
            );
        }

        throw new InvalidArgumentException('Beginn und ' . $endLabel . ' müssen gesetzt sein.');
    }

    private static function absenceHint(int $ownerUserId, string $start, string $end): string
    {
        if ($ownerUserId < 1 || $start === '' || $end === '' || $start > $end) {
            return '';
        }
        $employeeId = self::employeeIdForUser($ownerUserId);
        if ($employeeId < 1 || !class_exists('CalendarStaffRepository')) {
            return '';
        }

        try {
            $cursor = new DateTimeImmutable($start);
            $limit = new DateTimeImmutable($end);
            while ($cursor <= $limit) {
                if (CalendarStaffRepository::isEmployeeAbsentOnDate($employeeId, $cursor->format('Y-m-d'))) {
                    return self::ABSENCE_HINT;
                }
                $cursor = $cursor->modify('+1 day');
            }
        } catch (Throwable) {
            return '';
        }

        return '';
    }

    private static function employeeIdForUser(int $userId): int
    {
        if ($userId < 1 || !Database::isConfigured()) {
            return 0;
        }
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id FROM dg_calendar_employees WHERE user_id = :user_id ORDER BY id ASC LIMIT 1'
            );
            $stmt->execute(['user_id' => $userId]);
            $id = $stmt->fetchColumn();
        } catch (Throwable) {
            return 0;
        }

        return is_numeric($id) ? (int) $id : 0;
    }

    /**
     * @param array<string, mixed> $prepared
     * @return array<string, mixed>
     */
    private static function present(array $prepared): array
    {
        return [
            'kind' => (string) ($prepared['kind'] ?? ''),
            'job_id' => (int) ($prepared['job_id'] ?? 0),
            'step_id' => (int) ($prepared['step_id'] ?? 0),
            'label' => (string) ($prepared['title'] ?? ''),
            'from_start' => (string) ($prepared['from_start'] ?? ''),
            'from_end' => (string) ($prepared['from_end'] ?? ''),
            'to_start' => (string) ($prepared['to_start'] ?? ''),
            'to_end' => (string) ($prepared['to_end'] ?? ''),
            'end_label' => (string) ($prepared['end_label'] ?? ''),
            'marker' => !empty($prepared['marker']),
            'absence_hint' => (string) ($prepared['absence_hint'] ?? ''),
        ];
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

    private static function displayDay(string $iso): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $match) !== 1) {
            return $iso;
        }

        return $match[3] . '.' . $match[2] . '.' . $match[1];
    }
}
