<?php
declare(strict_types=1);

/**
 * Stunden am Bearbeitungskopf.
 * Eigene Zeile. Die Stempeluhr bleibt unverändert.
 * Die Zeile speichert keine Bewertung. Leerer Satz heißt Personalkosten nicht erfasst.
 */
final class OrderJobTimeService
{
    public const NOT_RECORDED = 'nicht erfasst';

    public const MAX_MINUTES = 1440;

    /** @var list<string> */
    private const STAFF_ROLES = ['dg_eigenmitarbeiter', 'administrator', 'mitarbeiter'];

    public static function moduleOn(): bool
    {
        try {
            return OrderFulfillmentSettings::moduleEnabled('time_material');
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
            Database::pdo()->query('SELECT 1 FROM dg_order_job_time LIMIT 1');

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
            'SELECT t.id, t.job_id, t.contact_id, t.work_date, t.minutes, t.note,
                    t.time_clock_event_id, t.created_at, t.created_by,
                    c.display_name, c.company_name, c.first_name, c.last_name
             FROM dg_order_job_time t
             LEFT JOIN dg_contacts c ON c.id = t.contact_id
             WHERE t.job_id = :job
             ORDER BY t.work_date ASC, t.id ASC'
        );
        $stmt->execute(['job' => $jobId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'job_id' => (int) ($row['job_id'] ?? 0),
                'contact_id' => (int) ($row['contact_id'] ?? 0),
                'person' => self::contactLabel($row),
                'work_date' => (string) ($row['work_date'] ?? ''),
                'minutes' => (int) ($row['minutes'] ?? 0),
                'hours_label' => self::hoursLabel((int) ($row['minutes'] ?? 0)),
                'note' => (string) ($row['note'] ?? ''),
                'time_clock_event_id' => (int) ($row['time_clock_event_id'] ?? 0),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }

        return $out;
    }

    public static function totalMinutes(int $jobId): int
    {
        $sum = 0;
        foreach (self::listForJob($jobId) as $row) {
            $sum += (int) ($row['minutes'] ?? 0);
        }

        return $sum;
    }

    public static function hoursLabel(int $minutes): string
    {
        if ($minutes < 0) {
            $minutes = 0;
        }

        return number_format($minutes / 60, 2, ',', '') . ' Stunden';
    }

    /**
     * Personalkosten nur bei erfassten Stunden und gesetztem Satz.
     * Leer, 0 oder fehlende Stunden heißen nicht erfasst. Keine 0 als Ersatz.
     */
    public static function laborLabel(int $minutes, ?string $rate = null): string
    {
        if ($minutes < 1) {
            return self::NOT_RECORDED;
        }
        if ($rate === null) {
            try {
                $rate = OrderFulfillmentSettings::laborRate();
            } catch (Throwable) {
                $rate = '';
            }
        }
        $rate = trim($rate);
        if ($rate === '' || !is_numeric($rate) || (float) $rate == 0.0) {
            return self::NOT_RECORDED;
        }

        $amount = round(($minutes / 60) * (float) $rate, 2);

        return number_format($amount, 2, ',', '.') . ' €';
    }

    /**
     * Mitarbeiter der Zeiterfassung. Liest nur.
     *
     * @return list<array{id: int, label: string}>
     */
    public static function staffOptions(): array
    {
        if (!Database::isConfigured()) {
            return [];
        }
        try {
            $placeholders = implode(',', array_fill(0, count(self::STAFF_ROLES), '?'));
            $stmt = Database::pdo()->prepare(
                "SELECT id, display_name, company_name, first_name, last_name
                 FROM dg_contacts
                 WHERE contact_role IN ({$placeholders})
                 ORDER BY display_name ASC, company_name ASC, id ASC"
            );
            $stmt->execute(self::STAFF_ROLES);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'label' => self::contactLabel($row),
            ];
        }

        return $out;
    }

    /**
     * Letzte Stempelereignisse zum optionalen Bezug. Liest nur, schreibt nichts.
     *
     * @return list<array{id: int, contact_id: int, label: string}>
     */
    public static function recentStampOptions(): array
    {
        if (!Database::isConfigured()) {
            return [];
        }
        try {
            $stmt = Database::pdo()->query(
                'SELECT e.id, e.contact_id, e.event_type, e.occurred_at,
                        c.display_name, c.company_name, c.first_name, c.last_name
                 FROM dg_time_clock_events e
                 LEFT JOIN dg_contacts c ON c.id = e.contact_id
                 ORDER BY e.occurred_at DESC, e.id DESC
                 LIMIT 80'
            );
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $when = (string) ($row['occurred_at'] ?? '');
            $kind = trim((string) ($row['event_type'] ?? ''));
            $out[] = [
                'id' => $id,
                'contact_id' => (int) ($row['contact_id'] ?? 0),
                'label' => self::contactLabel($row) . ' · ' . $when . ($kind !== '' ? ' · ' . $kind : ''),
            ];
        }

        return $out;
    }

    /**
     * Legt eine Stundenzeile an. Ändert keinen Stempel und keinen Beleg.
     *
     * @param array<string, mixed> $input
     */
    public static function add(int $jobId, array $input, int $userId): int
    {
        if (!self::moduleOn()) {
            throw new InvalidArgumentException('Zeit und Material ist ausgeschaltet.');
        }
        OrderJobRepository::ensureReady();
        if (!self::tableReady()) {
            throw new RuntimeException('Die Stunden am Auftrag sind noch nicht eingerichtet.');
        }
        $job = OrderJobRepository::findById($jobId);
        if ($job === null) {
            throw new InvalidArgumentException('Auftrag nicht gefunden.');
        }

        $contactId = (int) ($input['contact_id'] ?? 0);
        if ($contactId < 1 || !self::isStaffContact($contactId)) {
            throw new InvalidArgumentException('Bitte eine Person der Zeiterfassung wählen.');
        }

        $workDate = trim((string) ($input['work_date'] ?? ''));
        if (!self::isIsoDate($workDate)) {
            throw new InvalidArgumentException('Bitte ein gültiges Datum eintragen.');
        }

        $minutes = self::normalizeMinutes($input['minutes'] ?? '');
        $note = trim((string) ($input['note'] ?? ''));
        if (strlen($note) > 500) {
            throw new InvalidArgumentException('Die Notiz ist zu lang.');
        }

        $stampId = (int) ($input['time_clock_event_id'] ?? 0);
        if ($stampId > 0) {
            self::assertStampBelongsToContact($stampId, $contactId);
        } else {
            $stampId = 0;
        }

        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_order_job_time
                (job_id, contact_id, work_date, minutes, note, time_clock_event_id, created_by)
             VALUES
                (:job, :contact, :work_date, :minutes, :note, :stamp, :created_by)'
        );
        $stmt->execute([
            'job' => $jobId,
            'contact' => $contactId,
            'work_date' => $workDate,
            'minutes' => $minutes,
            'note' => $note,
            'stamp' => $stampId > 0 ? $stampId : null,
            'created_by' => $userId > 0 ? $userId : null,
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    public static function normalizeMinutes(mixed $raw): int
    {
        if (is_int($raw)) {
            $minutes = $raw;
        } else {
            $text = trim((string) $raw);
            if ($text === '' || !preg_match('/^\d+$/', $text)) {
                throw new InvalidArgumentException('Bitte die Minuten als ganze Zahl eintragen.');
            }
            $minutes = (int) $text;
        }
        if ($minutes < 1 || $minutes > self::MAX_MINUTES) {
            throw new InvalidArgumentException('Die Minuten müssen zwischen 1 und 1440 liegen.');
        }

        return $minutes;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function contactLabel(array $row): string
    {
        $label = trim((string) ($row['display_name'] ?? ''));
        if ($label === '') {
            $label = trim((string) ($row['company_name'] ?? ''));
        }
        if ($label === '') {
            $label = trim(trim((string) ($row['first_name'] ?? '')) . ' ' . trim((string) ($row['last_name'] ?? '')));
        }
        if ($label === '') {
            $id = (int) ($row['contact_id'] ?? $row['id'] ?? 0);
            $label = $id > 0 ? 'Mitarbeiter #' . $id : 'Mitarbeiter';
        }

        return $label;
    }

    private static function isStaffContact(int $contactId): bool
    {
        try {
            $placeholders = implode(',', array_fill(0, count(self::STAFF_ROLES), '?'));
            $stmt = Database::pdo()->prepare(
                "SELECT id FROM dg_contacts
                 WHERE id = ? AND contact_role IN ({$placeholders})
                 LIMIT 1"
            );
            $stmt->execute(array_merge([$contactId], self::STAFF_ROLES));

            return (int) $stmt->fetchColumn() === $contactId;
        } catch (Throwable) {
            return false;
        }
    }

    private static function isIsoDate(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private static function assertStampBelongsToContact(int $stampId, int $contactId): void
    {
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT contact_id FROM dg_time_clock_events WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $stampId]);
            $found = $stmt->fetchColumn();
        } catch (Throwable) {
            throw new InvalidArgumentException('Das Stempelereignis ist nicht lesbar.');
        }
        if ($found === false || (int) $found !== $contactId) {
            throw new InvalidArgumentException('Das Stempelereignis gehört nicht zu dieser Person.');
        }
    }
}
