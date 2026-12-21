<?php
declare(strict_types=1);

/**
 * Abhängigkeit Ende vor Anfang zwischen Schritten desselben Vorgangs.
 * Der Nachfolger beginnt am Folgetag nach dem Ende des Vorgängers oder später.
 * Kreis, fremder Vorgang und Selbstbezug werden abgelehnt.
 * Tage werden nicht verschoben. Ändert weder Lieferdatum noch Belegstatus und bucht nicht.
 */
final class OrderJobStepLinkService
{
    public static function moduleOn(): bool
    {
        return OrderJobStepService::moduleOn();
    }

    public static function linksReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query(
                'SELECT id, job_id, predecessor_step_id, successor_step_id FROM dg_order_job_step_links LIMIT 1'
            );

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
        if ($jobId < 1 || !self::linksReady() || !OrderJobStepService::stepsReady()) {
            return [];
        }

        $stmt = Database::pdo()->prepare(
            'SELECT l.id, l.job_id, l.predecessor_step_id, l.successor_step_id,
                    p.title AS predecessor_title, p.start_date AS predecessor_start, p.end_date AS predecessor_end,
                    s.title AS successor_title, s.start_date AS successor_start, s.end_date AS successor_end
             FROM dg_order_job_step_links l
             INNER JOIN dg_order_job_steps p
                ON p.id = l.predecessor_step_id AND p.job_id = l.job_id
             INNER JOIN dg_order_job_steps s
                ON s.id = l.successor_step_id AND s.job_id = l.job_id
             WHERE l.job_id = :job_id
             ORDER BY l.id ASC'
        );
        $stmt->execute(['job_id' => $jobId]);

        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $rows[] = self::present($row);
        }

        return $rows;
    }

    /**
     * Kante anlegen. Beide Schritte brauchen Beginn und Ende.
     * Der Nachfolger muss nach dem Ende des Vorgängers beginnen. Kein stilles Verschieben.
     *
     * @return array<string, mixed>
     */
    public static function add(
        int $jobId,
        int $predecessorStepId,
        int $successorStepId,
        ?int $userId = null
    ): array {
        self::assertWritable($jobId);
        if ($predecessorStepId < 1 || $successorStepId < 1) {
            throw new InvalidArgumentException('Vorgänger und Nachfolger fehlen.');
        }
        if ($predecessorStepId === $successorStepId) {
            throw new InvalidArgumentException('Ein Schritt kann nicht von sich selbst abhängen.');
        }

        $predecessor = OrderJobStepService::findForJob($jobId, $predecessorStepId);
        $successor = OrderJobStepService::findForJob($jobId, $successorStepId);
        if ($predecessor === null) {
            throw new InvalidArgumentException('Vorgänger nicht gefunden.');
        }
        if ($successor === null) {
            throw new InvalidArgumentException('Nachfolger nicht gefunden.');
        }

        self::assertStepDates($predecessor, 'Vorgänger');
        self::assertStepDates($successor, 'Nachfolger');

        if (self::pairExists($jobId, $predecessorStepId, $successorStepId)) {
            throw new InvalidArgumentException('Diese Abhängigkeit ist schon gesetzt.');
        }
        if (self::wouldCycle($jobId, $predecessorStepId, $successorStepId)) {
            throw new InvalidArgumentException('Diese Abhängigkeit würde einen Kreis ergeben.');
        }
        self::assertSuccessorFollows(
            (string) ($predecessor['title'] ?? ''),
            (string) ($predecessor['end_date'] ?? ''),
            (string) ($successor['title'] ?? ''),
            (string) ($successor['start_date'] ?? '')
        );

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO dg_order_job_step_links (
                    job_id, predecessor_step_id, successor_step_id, created_by
                ) VALUES (
                    :job_id, :predecessor_step_id, :successor_step_id, :created_by
                )'
            );
            $stmt->bindValue('job_id', $jobId, PDO::PARAM_INT);
            $stmt->bindValue('predecessor_step_id', $predecessorStepId, PDO::PARAM_INT);
            $stmt->bindValue('successor_step_id', $successorStepId, PDO::PARAM_INT);
            $createdBy = $userId !== null ? $userId : 0;
            $stmt->bindValue('created_by', $createdBy > 0 ? $createdBy : null, $createdBy > 0 ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $stmt->execute();
            $linkId = (int) $pdo->lastInsertId();
            self::writeEvent(
                $jobId,
                '—',
                self::eventText(
                    (string) ($predecessor['title'] ?? ''),
                    (string) ($successor['title'] ?? '')
                ),
                $userId
            );
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $saved = self::findForJob($jobId, $linkId);
        if ($saved === null) {
            throw new RuntimeException('Abhängigkeit nach dem Speichern nicht lesbar.');
        }

        return $saved;
    }

    public static function remove(int $jobId, int $linkId, ?int $userId = null): void
    {
        self::assertWritable($jobId);
        $current = self::findForJob($jobId, $linkId);
        if ($current === null) {
            throw new InvalidArgumentException('Abhängigkeit nicht gefunden.');
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'DELETE FROM dg_order_job_step_links WHERE id = :id AND job_id = :job_id'
            );
            $stmt->execute(['id' => $linkId, 'job_id' => $jobId]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Abhängigkeit konnte nicht gelöst werden.');
            }
            self::writeEvent(
                $jobId,
                self::eventText(
                    (string) ($current['predecessor_title'] ?? ''),
                    (string) ($current['successor_title'] ?? '')
                ),
                'Abhängigkeit gelöst',
                $userId
            );
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Neue Tage eines Schritts müssen zu jeder bestehenden Kante passen.
     * Fehlt Beginn oder Ende, bleibt die Kante unzulässig.
     */
    public static function assertStepKeepsLinks(
        int $jobId,
        int $stepId,
        string $title,
        string $startDate,
        string $endDate
    ): void {
        if ($jobId < 1 || $stepId < 1 || !self::linksReady()) {
            return;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT l.predecessor_step_id, l.successor_step_id,
                    p.title AS predecessor_title, p.start_date AS predecessor_start, p.end_date AS predecessor_end,
                    s.title AS successor_title, s.start_date AS successor_start, s.end_date AS successor_end
             FROM dg_order_job_step_links l
             INNER JOIN dg_order_job_steps p
                ON p.id = l.predecessor_step_id AND p.job_id = l.job_id
             INNER JOIN dg_order_job_steps s
                ON s.id = l.successor_step_id AND s.job_id = l.job_id
             WHERE l.job_id = :job_id
               AND (l.predecessor_step_id = :step_id OR l.successor_step_id = :step_id)'
        );
        $stmt->execute(['job_id' => $jobId, 'step_id' => $stepId]);

        $changed = [
            'title' => $title,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $predecessor = [
                'title' => (string) ($row['predecessor_title'] ?? ''),
                'start_date' => OrderJobService::calendarDay((string) ($row['predecessor_start'] ?? '')),
                'end_date' => OrderJobService::calendarDay((string) ($row['predecessor_end'] ?? '')),
            ];
            $successor = [
                'title' => (string) ($row['successor_title'] ?? ''),
                'start_date' => OrderJobService::calendarDay((string) ($row['successor_start'] ?? '')),
                'end_date' => OrderJobService::calendarDay((string) ($row['successor_end'] ?? '')),
            ];
            if ((int) ($row['predecessor_step_id'] ?? 0) === $stepId) {
                $predecessor = $changed;
            }
            if ((int) ($row['successor_step_id'] ?? 0) === $stepId) {
                $successor = $changed;
            }
            self::assertStepDates($predecessor, 'Vorgänger');
            self::assertStepDates($successor, 'Nachfolger');
            self::assertSuccessorFollows(
                (string) ($predecessor['title'] ?? ''),
                (string) ($predecessor['end_date'] ?? ''),
                (string) ($successor['title'] ?? ''),
                (string) ($successor['start_date'] ?? '')
            );
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findForJob(int $jobId, int $linkId): ?array
    {
        if ($jobId < 1 || $linkId < 1 || !self::linksReady()) {
            return null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT l.id, l.job_id, l.predecessor_step_id, l.successor_step_id,
                    p.title AS predecessor_title, p.start_date AS predecessor_start, p.end_date AS predecessor_end,
                    s.title AS successor_title, s.start_date AS successor_start, s.end_date AS successor_end
             FROM dg_order_job_step_links l
             INNER JOIN dg_order_job_steps p
                ON p.id = l.predecessor_step_id AND p.job_id = l.job_id
             INNER JOIN dg_order_job_steps s
                ON s.id = l.successor_step_id AND s.job_id = l.job_id
             WHERE l.id = :id AND l.job_id = :job_id
             LIMIT 1'
        );
        $stmt->execute(['id' => $linkId, 'job_id' => $jobId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        return self::present($row);
    }

    private static function assertWritable(int $jobId): void
    {
        if (!self::moduleOn()) {
            throw new InvalidArgumentException('Der Zeitplan ist ausgeschaltet.');
        }
        if (!OrderJobStepService::stepsReady() || !self::linksReady()) {
            throw new RuntimeException('Die Abhängigkeiten sind noch nicht angelegt.');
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
     * @param array<string, mixed> $step
     */
    private static function assertStepDates(array $step, string $role): void
    {
        $title = trim((string) ($step['title'] ?? ''));
        $name = $title !== '' ? $title : 'Schritt';
        $start = OrderJobService::calendarDay((string) ($step['start_date'] ?? ''));
        $end = OrderJobService::calendarDay((string) ($step['end_date'] ?? ''));
        if ($start === '' && $end === '') {
            throw new InvalidArgumentException(
                'Der ' . $role . ' ' . $name . ' hat weder Beginn noch Ende.'
            );
        }
        if ($start === '') {
            throw new InvalidArgumentException(
                'Der ' . $role . ' ' . $name . ' hat keinen Beginn.'
            );
        }
        if ($end === '') {
            throw new InvalidArgumentException(
                'Der ' . $role . ' ' . $name . ' hat kein Ende.'
            );
        }
    }

    private static function assertSuccessorFollows(
        string $predecessorTitle,
        string $predecessorEnd,
        string $successorTitle,
        string $successorStart
    ): void {
        $end = OrderJobService::calendarDay($predecessorEnd);
        $start = OrderJobService::calendarDay($successorStart);
        if ($end === '' || $start === '') {
            return;
        }
        if ($start <= $end) {
            $pred = trim($predecessorTitle) !== '' ? trim($predecessorTitle) : 'Vorgänger';
            $succ = trim($successorTitle) !== '' ? trim($successorTitle) : 'Nachfolger';
            throw new InvalidArgumentException(
                'Der Nachfolger ' . $succ . ' beginnt am ' . self::displayDay($start)
                . ', der Vorgänger ' . $pred . ' endet am ' . self::displayDay($end)
                . '. Der Nachfolger darf erst am Folgetag beginnen.'
            );
        }
    }

    private static function pairExists(int $jobId, int $predecessorStepId, int $successorStepId): bool
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id FROM dg_order_job_step_links
             WHERE job_id = :job_id
               AND predecessor_step_id = :predecessor_step_id
               AND successor_step_id = :successor_step_id
             LIMIT 1'
        );
        $stmt->execute([
            'job_id' => $jobId,
            'predecessor_step_id' => $predecessorStepId,
            'successor_step_id' => $successorStepId,
        ]);

        return is_array($stmt->fetch(PDO::FETCH_ASSOC));
    }

    private static function wouldCycle(int $jobId, int $predecessorStepId, int $successorStepId): bool
    {
        $stmt = Database::pdo()->prepare(
            'SELECT predecessor_step_id, successor_step_id
             FROM dg_order_job_step_links
             WHERE job_id = :job_id'
        );
        $stmt->execute(['job_id' => $jobId]);
        $next = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $from = (int) ($row['predecessor_step_id'] ?? 0);
            $to = (int) ($row['successor_step_id'] ?? 0);
            if ($from < 1 || $to < 1) {
                continue;
            }
            $next[$from][] = $to;
        }

        $stack = [$successorStepId];
        $seen = [];
        while ($stack !== []) {
            $current = array_pop($stack);
            if ($current === $predecessorStepId) {
                return true;
            }
            if (isset($seen[$current])) {
                continue;
            }
            $seen[$current] = true;
            foreach ($next[$current] ?? [] as $child) {
                $stack[] = (int) $child;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function present(array $row): array
    {
        $predecessorTitle = trim((string) ($row['predecessor_title'] ?? ''));
        $successorTitle = trim((string) ($row['successor_title'] ?? ''));

        return [
            'id' => (int) ($row['id'] ?? 0),
            'job_id' => (int) ($row['job_id'] ?? 0),
            'predecessor_step_id' => (int) ($row['predecessor_step_id'] ?? 0),
            'successor_step_id' => (int) ($row['successor_step_id'] ?? 0),
            'predecessor_title' => $predecessorTitle !== '' ? $predecessorTitle : 'Schritt',
            'successor_title' => $successorTitle !== '' ? $successorTitle : 'Schritt',
            'predecessor_start' => OrderJobService::calendarDay((string) ($row['predecessor_start'] ?? '')),
            'predecessor_end' => OrderJobService::calendarDay((string) ($row['predecessor_end'] ?? '')),
            'successor_start' => OrderJobService::calendarDay((string) ($row['successor_start'] ?? '')),
            'successor_end' => OrderJobService::calendarDay((string) ($row['successor_end'] ?? '')),
        ];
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

    private static function eventText(string $predecessorTitle, string $successorTitle): string
    {
        $predecessor = trim($predecessorTitle) !== '' ? trim($predecessorTitle) : 'Schritt';
        $successor = trim($successorTitle) !== '' ? trim($successorTitle) : 'Schritt';

        return 'Abhängigkeit: ' . $predecessor . ' vor ' . $successor;
    }

    private static function displayDay(string $iso): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $match) !== 1) {
            return $iso;
        }

        return $match[3] . '.' . $match[2] . '.' . $match[1];
    }
}
