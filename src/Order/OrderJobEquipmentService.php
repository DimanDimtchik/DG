<?php
declare(strict_types=1);

/**
 * Einsatzmittel am Bearbeitungskopf.
 * Quelle ist das Team-Inventar. Die Zuordnung bucht nicht und ändert keinen Bestand.
 */
final class OrderJobEquipmentService
{
    public const NOTE_MAX = 500;

    public static function moduleOn(): bool
    {
        try {
            return OrderFulfillmentSettings::moduleEnabled('equipment');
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
            Database::pdo()->query('SELECT 1 FROM dg_order_job_equipment LIMIT 1');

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
            'SELECT e.id, e.job_id, e.team_asset_id, e.start_date, e.end_date, e.note,
                    e.created_at, e.created_by,
                    a.kind, a.name, a.inventory_no, a.team_id,
                    t.name AS team_name
             FROM dg_order_job_equipment e
             LEFT JOIN dg_team_assets a ON a.id = e.team_asset_id
             LEFT JOIN dg_teams t ON t.id = a.team_id
             WHERE e.job_id = :job
             ORDER BY e.start_date ASC, e.id ASC'
        );
        $stmt->execute(['job' => $jobId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $assetId = (int) ($row['team_asset_id'] ?? 0);
            $start = (string) ($row['start_date'] ?? '');
            $end = self::nullableDate($row['end_date'] ?? null);
            $overlap = self::overlapNotice(
                $assetId,
                $start,
                $end,
                (int) ($row['id'] ?? 0),
                $jobId
            );
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'job_id' => (int) ($row['job_id'] ?? 0),
                'team_asset_id' => $assetId,
                'label' => self::assetLabel($row),
                'start_date' => $start,
                'end_date' => $end ?? '',
                'open' => $end === null,
                'note' => (string) ($row['note'] ?? ''),
                'overlap_hint' => $overlap,
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Mittel zur Auswahl. Liest das Team-Inventar, schreibt nichts.
     *
     * @return list<array{id: int, label: string}>
     */
    public static function assetOptions(): array
    {
        if (!class_exists('TeamRepository') || !TeamRepository::tableReady()) {
            return [];
        }

        $out = [];
        foreach (TeamRepository::listAssetsForAssignment() as $asset) {
            $id = (int) ($asset['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'label' => self::assetLabel($asset),
            ];
        }

        return $out;
    }

    /**
     * Ordnet ein Inventarmittel zu. Eine Überschneidung bleibt ein Hinweis.
     *
     * @param array<string, mixed> $input
     * @return array{id: int, overlap_hint: string}
     */
    public static function add(int $jobId, array $input, int $userId): array
    {
        if (!self::moduleOn()) {
            throw new InvalidArgumentException('Einsatzmittel ist ausgeschaltet.');
        }
        OrderJobRepository::ensureReady();
        if (!self::tableReady()) {
            throw new RuntimeException('Die Einsatzmittel am Auftrag sind noch nicht eingerichtet.');
        }
        $job = OrderJobRepository::findById($jobId);
        if ($job === null) {
            throw new InvalidArgumentException('Auftrag nicht gefunden.');
        }

        $assetId = (int) ($input['team_asset_id'] ?? 0);
        $asset = class_exists('TeamRepository') ? TeamRepository::findAssetById($assetId) : null;
        if ($asset === null) {
            throw new InvalidArgumentException('Bitte ein Mittel aus dem Team-Inventar wählen.');
        }

        $start = self::normalizeDate($input['start_date'] ?? '', 'Bitte einen Beginn eintragen.');
        $endRaw = trim((string) ($input['end_date'] ?? ''));
        $end = $endRaw === '' ? null : self::normalizeDate($endRaw, 'Bitte ein gültiges Ende eintragen.');
        if ($end !== null && $end < $start) {
            throw new InvalidArgumentException('Das Ende darf nicht vor dem Beginn liegen.');
        }
        $note = self::normalizeNote($input['note'] ?? '');

        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_order_job_equipment
                (job_id, team_asset_id, start_date, end_date, note, created_by)
             VALUES
                (:job, :asset, :start_date, :end_date, :note, :created_by)'
        );
        $stmt->execute([
            'job' => $jobId,
            'asset' => $assetId,
            'start_date' => $start,
            'end_date' => $end,
            'note' => $note,
            'created_by' => $userId > 0 ? $userId : null,
        ]);
        $id = (int) Database::pdo()->lastInsertId();

        return [
            'id' => $id,
            'overlap_hint' => self::overlapNotice($assetId, $start, $end, $id, $jobId),
        ];
    }

    /**
     * Freigeben setzt das Ende. Die Zeile bleibt lesbar. Das Mittel bleibt am Team.
     */
    public static function release(int $jobId, int $rowId, int $userId, ?string $endDate = null): void
    {
        unset($userId);
        if (!self::moduleOn()) {
            throw new InvalidArgumentException('Einsatzmittel ist ausgeschaltet.');
        }
        OrderJobRepository::ensureReady();
        if (!self::tableReady()) {
            throw new RuntimeException('Die Einsatzmittel am Auftrag sind noch nicht eingerichtet.');
        }
        if ($jobId < 1 || $rowId < 1) {
            throw new InvalidArgumentException('Einsatzmittel nicht gefunden.');
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id, start_date, end_date
             FROM dg_order_job_equipment
             WHERE id = :id AND job_id = :job
             LIMIT 1'
        );
        $stmt->execute(['id' => $rowId, 'job' => $jobId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new InvalidArgumentException('Einsatzmittel nicht gefunden.');
        }
        if (self::nullableDate($row['end_date'] ?? null) !== null) {
            throw new InvalidArgumentException('Dieses Mittel ist schon freigegeben.');
        }

        $start = (string) ($row['start_date'] ?? '');
        $end = $endDate !== null && trim($endDate) !== ''
            ? self::normalizeDate($endDate, 'Bitte ein gültiges Ende eintragen.')
            : date('Y-m-d');
        if ($start !== '' && $end < $start) {
            $end = $start;
        }

        $update = Database::pdo()->prepare(
            'UPDATE dg_order_job_equipment
             SET end_date = :end_date
             WHERE id = :id AND job_id = :job AND end_date IS NULL'
        );
        $update->execute([
            'end_date' => $end,
            'id' => $rowId,
            'job' => $jobId,
        ]);
    }

    public static function normalizeDate(mixed $raw, string $message): string
    {
        $text = trim((string) $raw);
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $text, $match) !== 1) {
            throw new InvalidArgumentException($message);
        }
        $date = DateTimeImmutable::createFromFormat('Y-m-d', $match[1]);
        if (!$date instanceof DateTimeImmutable || $date->format('Y-m-d') !== $match[1]) {
            throw new InvalidArgumentException($message);
        }

        return $match[1];
    }

    /**
     * Hinweis, wenn dasselbe Mittel an einem anderen offenen Auftrag denselben Zeitraum trifft.
     * Die andere Zuordnung bleibt.
     */
    public static function overlapNotice(
        int $assetId,
        string $start,
        ?string $end,
        int $exceptRowId,
        int $jobId
    ): string {
        if ($assetId < 1 || $start === '' || !self::tableReady()) {
            return '';
        }

        try {
            $stmt = Database::pdo()->prepare(
                'SELECT e.id, e.job_id, e.start_date, e.end_date, j.fulfillment_status, j.closed_at
                 FROM dg_order_job_equipment e
                 INNER JOIN dg_order_jobs j ON j.id = e.job_id
                 WHERE e.team_asset_id = :asset
                   AND e.id <> :except
                   AND e.job_id <> :job'
            );
            $stmt->execute([
                'asset' => $assetId,
                'except' => $exceptRowId,
                'job' => $jobId,
            ]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return '';
        }

        foreach ($rows as $row) {
            if (!is_array($row) || !self::jobIsOpen($row)) {
                continue;
            }
            $otherStart = (string) ($row['start_date'] ?? '');
            $otherEnd = self::nullableDate($row['end_date'] ?? null);
            if (self::periodsOverlap($start, $end, $otherStart, $otherEnd)) {
                return 'Dieses Mittel ist im selben Zeitraum schon einem anderen offenen Auftrag zugeordnet. Die andere Zuordnung bleibt.';
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function assetLabel(array $row): string
    {
        $team = trim((string) ($row['team_name'] ?? ''));
        $kind = (string) ($row['kind'] ?? 'other');
        $kindLabel = class_exists('TeamRepository')
            ? (TeamRepository::ASSET_KINDS[TeamRepository::sanitizeAssetKind($kind)] ?? 'Sonstiges')
            : $kind;
        $name = trim((string) ($row['name'] ?? ''));
        $number = trim((string) ($row['inventory_no'] ?? ''));
        $parts = [];
        if ($team !== '') {
            $parts[] = $team;
        }
        $parts[] = $kindLabel;
        $parts[] = $name !== '' ? $name : 'Mittel';
        $parts[] = $number !== '' ? $number : 'ohne Inventarnummer';

        return implode(' · ', $parts);
    }

    private static function normalizeNote(mixed $raw): string
    {
        $note = trim((string) $raw);
        if (function_exists('mb_substr')) {
            return mb_substr($note, 0, self::NOTE_MAX);
        }

        return substr($note, 0, self::NOTE_MAX);
    }

    private static function nullableDate(mixed $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $text = trim((string) $raw);
        if ($text === '' || str_starts_with($text, '0000-00-00')) {
            return null;
        }

        return substr($text, 0, 10);
    }

    /**
     * @param array<string, mixed> $job
     */
    private static function jobIsOpen(array $job): bool
    {
        $closedAt = trim((string) ($job['closed_at'] ?? ''));
        if ($closedAt !== '' && !str_starts_with($closedAt, '0000-00-00')) {
            return false;
        }
        $status = strtolower(trim((string) ($job['fulfillment_status'] ?? '')));
        if ($status === '') {
            return true;
        }
        try {
            foreach (OrderFulfillmentSettings::config()['status_catalog'] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                if (strtolower(trim((string) ($row['key'] ?? ''))) !== $status) {
                    continue;
                }
                $role = (string) ($row['role'] ?? '');

                return $role !== OrderFulfillmentSettings::ROLE_CLOSE
                    && $role !== OrderFulfillmentSettings::ROLE_CANCEL;
            }
        } catch (Throwable) {
            // Katalog nicht lesbar: Abschluss und Abbruch gelten trotzdem als beendet.
        }

        return $status !== 'closed' && $status !== 'cancelled';
    }

    private static function periodsOverlap(string $startA, ?string $endA, string $startB, ?string $endB): bool
    {
        if ($startA === '' || $startB === '') {
            return false;
        }
        $endA ??= '9999-12-31';
        $endB ??= '9999-12-31';

        return $startA <= $endB && $startB <= $endA;
    }
}
