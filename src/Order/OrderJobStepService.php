<?php
declare(strict_types=1);

/**
 * Schritte des Zeitplans am einzelnen Vorgang.
 * Legt Schritte an, setzt Tage, schließt und öffnet wieder.
 * Ende vor Beginn wird abgelehnt. Ändert weder Lieferdatum noch Belegstatus und bucht nicht.
 * Neue Tage müssen zu einer bestehenden Abhängigkeit passen. Entfernen nur, solange keine Kante auf den Schritt zeigt.
 */
final class OrderJobStepService
{
    public const TITLE_MAX = 191;
    public const HINT_NO_START = 'Beginn nicht gesetzt';
    public const HINT_NO_DATE = 'ohne Termin';

    public static function moduleOn(): bool
    {
        return OrderJobScheduleService::moduleOn();
    }

    public static function stepsReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query(
                'SELECT id, job_id, title, start_date, end_date, sort_order, done_at FROM dg_order_job_steps LIMIT 1'
            );

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Balken, Marke oder leere Zeile eines Schritts.
     * Leerer Beginn bleibt leer. Fehlendes Ende erfindet keinen Tag.
     *
     * @return array{
     *   start_date: string,
     *   end_date: string,
     *   shape: string,
     *   marker_date: string,
     *   hint: string,
     *   overdue: bool,
     *   overdue_label: string,
     *   done: bool
     * }
     */
    public static function barFromDates(
        string $startDate,
        string $endDate,
        bool $done = false,
        ?string $today = null
    ): array {
        $start = OrderJobService::calendarDay($startDate);
        $end = OrderJobService::calendarDay($endDate);

        $shape = 'none';
        $marker = '';
        $hint = '';
        if ($start !== '' && $end !== '') {
            $shape = 'bar';
        } elseif ($start === '' && $end !== '') {
            $shape = 'marker';
            $marker = $end;
            $hint = self::HINT_NO_START;
        } else {
            $hint = self::HINT_NO_DATE;
        }

        $day = OrderJobService::calendarDay((string) ($today ?? ''));
        if ($day === '') {
            $day = date('Y-m-d');
        }
        $overdue = !$done && $end !== '' && $end < $day;

        return [
            'start_date' => $start,
            'end_date' => $end,
            'shape' => $shape,
            'marker_date' => $marker,
            'hint' => $hint,
            'overdue' => $overdue,
            'overdue_label' => $overdue ? 'überfällig' : '',
            'done' => $done,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listForJob(int $jobId, ?string $today = null): array
    {
        if ($jobId < 1 || !self::stepsReady()) {
            return [];
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id, job_id, title, start_date, end_date, sort_order, done_at
             FROM dg_order_job_steps
             WHERE job_id = :job_id
             ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute(['job_id' => $jobId]);

        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $rows[] = self::present($row, $today);
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findForJob(int $jobId, int $stepId, ?string $today = null): ?array
    {
        if ($jobId < 1 || $stepId < 1 || !self::stepsReady()) {
            return null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id, job_id, title, start_date, end_date, sort_order, done_at
             FROM dg_order_job_steps
             WHERE id = :id AND job_id = :job_id
             LIMIT 1'
        );
        $stmt->execute(['id' => $stepId, 'job_id' => $jobId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        return self::present($row, $today);
    }

    /**
     * Balken des einen Vorgangs: Kopf und Schritte. Liest nur.
     * Der Zeitraum umfasst die gesetzten Tage. Ohne Tag gilt der laufende Monat.
     *
     * @return array{
     *   from: string,
     *   to: string,
     *   scale: string,
     *   today: string,
     *   columns: list<array{key: string, label: string, start: string, end: string}>,
     *   rows: list<array<string, mixed>>
     * }
     */
    public static function chartForJob(int $jobId, string $scale = '', ?string $today = null): array
    {
        $day = OrderJobService::calendarDay((string) ($today ?? ''));
        if ($day === '') {
            $day = date('Y-m-d');
        }
        $scale = OrderJobScheduleService::normalizeScale($scale);
        $jobBar = OrderJobScheduleService::readForJob($jobId, $day);
        $steps = self::listForJob($jobId, $day);
        $marks = OrderJobScheduleMarkService::listForJob($jobId);

        $dates = [];
        if (is_array($jobBar)) {
            foreach (['start_date', 'due_date', 'marker_date'] as $key) {
                $value = OrderJobService::calendarDay((string) ($jobBar[$key] ?? ''));
                if ($value !== '') {
                    $dates[] = $value;
                }
            }
        }
        foreach ($steps as $step) {
            foreach (['start_date', 'end_date', 'marker_date'] as $key) {
                $value = OrderJobService::calendarDay((string) ($step[$key] ?? ''));
                if ($value !== '') {
                    $dates[] = $value;
                }
            }
        }
        foreach ($marks as $mark) {
            $value = OrderJobService::calendarDay((string) ($mark['marker_date'] ?? ''));
            if ($value !== '') {
                $dates[] = $value;
            }
        }

        if ($dates === []) {
            [$from, $to] = OrderJobScheduleService::periodBounds('', '', $day);
        } else {
            sort($dates);
            $from = $dates[0];
            $to = $dates[count($dates) - 1];
        }
        $columns = OrderJobScheduleService::axisColumns($from, $to, $scale);

        $rows = [];
        if (is_array($jobBar)) {
            $job = OrderJobRepository::findById($jobId);
            $title = is_array($job) ? trim((string) ($job['title'] ?? '')) : '';
            $place = OrderJobScheduleService::placeOnAxis($jobBar, $columns);
            $rows[] = [
                'kind' => 'job',
                'id' => $jobId,
                'label' => $title !== '' ? $title : 'Auftrag',
                'start_date' => (string) ($jobBar['start_date'] ?? ''),
                'end_date' => (string) ($jobBar['due_date'] ?? ''),
                'shape' => (string) ($jobBar['shape'] ?? ''),
                'marker_date' => (string) ($jobBar['marker_date'] ?? ''),
                'hint' => (string) ($jobBar['hint'] ?? ''),
                'overdue' => !empty($jobBar['overdue']),
                'overdue_label' => (string) ($jobBar['overdue_label'] ?? ''),
                'done' => false,
                'status_label' => !empty($jobBar['overdue']) ? 'überfällig' : 'Auftrag',
                'offset' => $place['offset'],
                'span' => $place['span'],
            ];
        }
        foreach ($steps as $step) {
            $placeBar = [
                'shape' => (string) ($step['shape'] ?? ''),
                'start_date' => (string) ($step['start_date'] ?? ''),
                'due_date' => (string) ($step['end_date'] ?? ''),
                'marker_date' => (string) ($step['marker_date'] ?? ''),
            ];
            $place = OrderJobScheduleService::placeOnAxis($placeBar, $columns);
            $step['kind'] = 'step';
            $step['offset'] = $place['offset'];
            $step['span'] = $place['span'];
            $rows[] = $step;
        }
        foreach ($marks as $mark) {
            if ((string) ($mark['shape'] ?? '') !== 'marker') {
                continue;
            }
            $placeBar = [
                'shape' => 'marker',
                'start_date' => '',
                'due_date' => '',
                'marker_date' => (string) ($mark['marker_date'] ?? ''),
            ];
            $place = OrderJobScheduleService::placeOnAxis($placeBar, $columns);
            $rows[] = [
                'kind' => (string) ($mark['kind'] ?? ''),
                'id' => (int) ($mark['id'] ?? 0),
                'label' => (string) ($mark['label'] ?? ''),
                'start_date' => '',
                'end_date' => '',
                'shape' => 'marker',
                'marker_date' => (string) ($mark['marker_date'] ?? ''),
                'hint' => (string) ($mark['hint'] ?? ''),
                'overdue' => false,
                'overdue_label' => '',
                'done' => false,
                'status_label' => (string) ($mark['status_label'] ?? ''),
                'offset' => $place['offset'],
                'span' => $place['span'],
            ];
        }

        return [
            'from' => $from,
            'to' => $to,
            'scale' => $scale,
            'today' => $day,
            'columns' => $columns,
            'rows' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function create(
        int $jobId,
        string $title,
        string $startDate,
        string $endDate,
        ?int $userId = null
    ): array {
        self::assertWritable($jobId);
        $title = self::postedTitle($title);
        $start = self::postedDay($startDate, 'Beginn');
        $end = self::postedDay($endDate, 'Ende');
        self::assertOrder($start, $end);

        $sort = self::nextSort($jobId);
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO dg_order_job_steps (
                    job_id, title, start_date, end_date, sort_order, created_by
                ) VALUES (
                    :job_id, :title, :start_date, :end_date, :sort_order, :created_by
                )'
            );
            $stmt->bindValue('job_id', $jobId, PDO::PARAM_INT);
            $stmt->bindValue('title', $title);
            $stmt->bindValue('start_date', $start !== '' ? $start : null, $start !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue('end_date', $end !== '' ? $end : null, $end !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue('sort_order', $sort, PDO::PARAM_INT);
            $createdBy = $userId !== null ? $userId : 0;
            $stmt->bindValue('created_by', $createdBy > 0 ? $createdBy : null, $createdBy > 0 ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $stmt->execute();
            $stepId = (int) $pdo->lastInsertId();
            self::writeEvent($jobId, '—', self::eventRange($title, $start, $end), $userId);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $saved = self::findForJob($jobId, $stepId);
        if ($saved === null) {
            throw new RuntimeException('Schritt nach dem Speichern nicht lesbar.');
        }

        return $saved;
    }

    /**
     * Bezeichnung und Tage setzen. Leere Tage bleiben leer.
     *
     * @return array<string, mixed>
     */
    public static function save(
        int $jobId,
        int $stepId,
        string $title,
        string $startDate,
        string $endDate,
        ?int $userId = null
    ): array {
        self::assertWritable($jobId);
        $current = self::requireStep($jobId, $stepId);
        $title = self::postedTitle($title);
        $start = self::postedDay($startDate, 'Beginn');
        $end = self::postedDay($endDate, 'Ende');
        self::assertOrder($start, $end);
        OrderJobStepLinkService::assertStepKeepsLinks($jobId, $stepId, $title, $start, $end);

        $beforeTitle = trim((string) ($current['title'] ?? ''));
        $beforeStart = (string) ($current['start_date'] ?? '');
        $beforeEnd = (string) ($current['end_date'] ?? '');
        if ($beforeTitle === $title && $beforeStart === $start && $beforeEnd === $end) {
            return $current;
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'UPDATE dg_order_job_steps
                 SET title = :title,
                     start_date = :start_date,
                     end_date = :end_date,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND job_id = :job_id'
            );
            $stmt->bindValue('title', $title);
            $stmt->bindValue('start_date', $start !== '' ? $start : null, $start !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue('end_date', $end !== '' ? $end : null, $end !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue('id', $stepId, PDO::PARAM_INT);
            $stmt->bindValue('job_id', $jobId, PDO::PARAM_INT);
            $stmt->execute();
            self::writeEvent(
                $jobId,
                self::eventRange($beforeTitle, $beforeStart, $beforeEnd),
                self::eventRange($title, $start, $end),
                $userId
            );
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $saved = self::findForJob($jobId, $stepId);
        if ($saved === null) {
            throw new RuntimeException('Schritt nach dem Speichern nicht lesbar.');
        }

        return $saved;
    }

    /**
     * @return array<string, mixed>
     */
    public static function markDone(int $jobId, int $stepId, ?int $userId = null): array
    {
        return self::setDone($jobId, $stepId, true, $userId);
    }

    /**
     * @return array<string, mixed>
     */
    public static function reopen(int $jobId, int $stepId, ?int $userId = null): array
    {
        return self::setDone($jobId, $stepId, false, $userId);
    }

    public static function remove(int $jobId, int $stepId, ?int $userId = null): void
    {
        self::assertWritable($jobId);
        $current = self::requireStep($jobId, $stepId);
        if (self::hasLink($jobId, $stepId)) {
            throw new InvalidArgumentException(
                'Der Schritt hängt noch an einer Abhängigkeit. Zuerst die Abhängigkeit lösen.'
            );
        }

        $title = trim((string) ($current['title'] ?? ''));
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('DELETE FROM dg_order_job_steps WHERE id = :id AND job_id = :job_id');
            $stmt->execute(['id' => $stepId, 'job_id' => $jobId]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Schritt konnte nicht entfernt werden.');
            }
            $state = !empty($current['done']) ? 'fertig' : 'offen';
            self::writeEvent($jobId, $title . ' | ' . $state, $title . ' | entfernt', $userId);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function setDone(int $jobId, int $stepId, bool $done, ?int $userId): array
    {
        self::assertWritable($jobId);
        $current = self::requireStep($jobId, $stepId);
        $already = !empty($current['done']);
        if ($already === $done) {
            return $current;
        }

        $title = trim((string) ($current['title'] ?? ''));
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            if ($done) {
                $stmt = $pdo->prepare(
                    'UPDATE dg_order_job_steps
                     SET done_at = CURRENT_TIMESTAMP,
                         updated_at = CURRENT_TIMESTAMP
                     WHERE id = :id AND job_id = :job_id'
                );
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE dg_order_job_steps
                     SET done_at = NULL,
                         updated_at = CURRENT_TIMESTAMP
                     WHERE id = :id AND job_id = :job_id'
                );
            }
            $stmt->execute(['id' => $stepId, 'job_id' => $jobId]);
            self::writeEvent(
                $jobId,
                $title . ' | ' . ($done ? 'offen' : 'fertig'),
                $title . ' | ' . ($done ? 'fertig' : 'offen'),
                $userId
            );
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $saved = self::findForJob($jobId, $stepId);
        if ($saved === null) {
            throw new RuntimeException('Schritt nach dem Speichern nicht lesbar.');
        }

        return $saved;
    }

    private static function assertWritable(int $jobId): void
    {
        if (!self::moduleOn()) {
            throw new InvalidArgumentException('Der Zeitplan ist ausgeschaltet.');
        }
        if (!self::stepsReady()) {
            throw new RuntimeException('Die Schritte sind noch nicht angelegt.');
        }
        if (!OrderJobRepository::eventsReady()) {
            throw new RuntimeException('Historie ist noch nicht angelegt.');
        }
        $job = OrderJobRepository::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            throw new InvalidArgumentException('Auftrag nicht gefunden.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function requireStep(int $jobId, int $stepId): array
    {
        $step = self::findForJob($jobId, $stepId);
        if ($step === null) {
            throw new InvalidArgumentException('Schritt nicht gefunden.');
        }

        return $step;
    }

    private static function hasLink(int $jobId, int $stepId): bool
    {
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id FROM dg_order_job_step_links
                 WHERE job_id = :job_id
                   AND (predecessor_step_id = :step_id OR successor_step_id = :step_id)
                 LIMIT 1'
            );
            $stmt->execute(['job_id' => $jobId, 'step_id' => $stepId]);

            return is_array($stmt->fetch(PDO::FETCH_ASSOC));
        } catch (Throwable) {
            throw new RuntimeException('Die Abhängigkeiten sind noch nicht lesbar.');
        }
    }

    private static function nextSort(int $jobId): int
    {
        $stmt = Database::pdo()->prepare(
            'SELECT COALESCE(MAX(sort_order), 0) FROM dg_order_job_steps WHERE job_id = :job_id'
        );
        $stmt->execute(['job_id' => $jobId]);

        return ((int) $stmt->fetchColumn()) + 1;
    }

    private static function writeEvent(int $jobId, string $from, string $to, ?int $userId): void
    {
        OrderJobRepository::insertEvent([
            'job_id' => $jobId,
            'kind' => 'step',
            'from_value' => $from,
            'to_value' => $to,
            'note' => '',
            'created_by' => $userId !== null ? $userId : 0,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function present(array $row, ?string $today): array
    {
        $doneAt = trim((string) ($row['done_at'] ?? ''));
        $done = $doneAt !== '';
        $bar = self::barFromDates(
            (string) ($row['start_date'] ?? ''),
            (string) ($row['end_date'] ?? ''),
            $done,
            $today
        );
        $title = trim((string) ($row['title'] ?? ''));
        $status = $done ? 'fertig' : 'offen';
        if ($bar['overdue']) {
            $status = 'überfällig';
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'job_id' => (int) ($row['job_id'] ?? 0),
            'title' => $title,
            'label' => $title !== '' ? $title : 'Schritt',
            'start_date' => $bar['start_date'],
            'end_date' => $bar['end_date'],
            'sort_order' => (int) ($row['sort_order'] ?? 0),
            'done_at' => $doneAt,
            'done' => $done,
            'shape' => $bar['shape'],
            'marker_date' => $bar['marker_date'],
            'hint' => $bar['hint'],
            'overdue' => $bar['overdue'],
            'overdue_label' => $bar['overdue_label'],
            'status_label' => $status,
        ];
    }

    private static function postedTitle(string $title): string
    {
        $title = trim($title);
        if ($title === '') {
            throw new InvalidArgumentException('Die Bezeichnung fehlt.');
        }
        if (function_exists('mb_strlen') ? mb_strlen($title) > self::TITLE_MAX : strlen($title) > self::TITLE_MAX) {
            throw new InvalidArgumentException('Die Bezeichnung ist zu lang.');
        }

        return $title;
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

    private static function assertOrder(string $start, string $end): void
    {
        if ($start !== '' && $end !== '' && $end < $start) {
            throw new InvalidArgumentException(
                'Das Ende ' . self::displayDay($end)
                . ' liegt vor dem Beginn ' . self::displayDay($start) . '.'
            );
        }
    }

    private static function eventRange(string $title, string $start, string $end): string
    {
        return $title . ' | ' . ($start !== '' ? $start : '—') . ' | ' . ($end !== '' ? $end : '—');
    }

    private static function displayDay(string $iso): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $match) !== 1) {
            return $iso;
        }

        return $match[3] . '.' . $match[2] . '.' . $match[1];
    }
}
