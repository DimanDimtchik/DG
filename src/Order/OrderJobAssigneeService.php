<?php
declare(strict_types=1);

/**
 * Zuweisung eines Mitarbeiter-Kontakts am Bearbeitungskopf.
 * Der Verantwortliche im Büro bleibt owner_user_id. Lösen setzt das Ende. Die Zeile bleibt.
 * Schreibt die Historie. Ändert keinen Belegstatus und bucht nicht.
 */
final class OrderJobAssigneeService
{
    public const KIND = 'assign';

    public const NOTE_ASSIGNED = 'zugewiesen';

    public const NOTE_RELEASED = 'gelöst';

    /** @var list<string> */
    private const STAFF_ROLES = ['dg_eigenmitarbeiter', 'administrator', 'mitarbeiter'];

    public static function tableReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT 1 FROM dg_order_job_assignees LIMIT 1');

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
            'SELECT a.id, a.job_id, a.contact_id, a.assigned_at, a.released_at, a.created_by,
                    c.display_name, c.company_name, c.first_name, c.last_name
             FROM dg_order_job_assignees a
             LEFT JOIN dg_contacts c ON c.id = a.contact_id
             WHERE a.job_id = :job
             ORDER BY a.assigned_at ASC, a.id ASC'
        );
        $stmt->execute(['job' => $jobId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $released = self::nullableDateTime($row['released_at'] ?? null);
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'job_id' => (int) ($row['job_id'] ?? 0),
                'contact_id' => (int) ($row['contact_id'] ?? 0),
                'label' => self::contactLabel($row),
                'assigned_at' => (string) ($row['assigned_at'] ?? ''),
                'released_at' => $released ?? '',
                'open' => $released === null,
            ];
        }

        return $out;
    }

    public static function staffContactCount(): int
    {
        if (!Database::isConfigured()) {
            return 0;
        }
        try {
            $placeholders = implode(',', array_fill(0, count(self::STAFF_ROLES), '?'));
            $stmt = Database::pdo()->prepare(
                "SELECT COUNT(*) FROM dg_contacts WHERE contact_role IN ({$placeholders})"
            );
            $stmt->execute(self::STAFF_ROLES);

            return (int) $stmt->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Kontakte mit Mitarbeiterrolle, die an diesem Kopf noch nicht offen zugewiesen sind.
     *
     * @return list<array{id: int, label: string}>
     */
    public static function staffOptions(int $jobId): array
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

        $open = [];
        if ($jobId > 0 && self::tableReady()) {
            foreach (self::listForJob($jobId) as $row) {
                if (!empty($row['open'])) {
                    $open[(int) ($row['contact_id'] ?? 0)] = true;
                }
            }
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1 || isset($open[$id])) {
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
     * Weist einen Mitarbeiter-Kontakt zu. Eine zweite offene Zeile desselben Kontakts wird abgelehnt.
     *
     * @return array<string, mixed>
     */
    public static function assign(int $jobId, int $contactId, int $userId, bool $ownLocked = false): array
    {
        $job = self::requireJob($jobId, $userId, $ownLocked);
        $contact = self::requireStaffContact($contactId);
        if (self::openAssignmentId($jobId, $contactId) > 0) {
            throw new InvalidArgumentException('Dieser Mitarbeiter ist diesem Auftrag schon zugewiesen.');
        }
        if (!OrderJobRepository::eventsReady()) {
            throw new RuntimeException('Historie ist noch nicht angelegt.');
        }

        $label = self::contactLabel($contact);
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO dg_order_job_assignees (job_id, contact_id, created_by)
                 VALUES (:job, :contact, :created_by)'
            );
            $stmt->execute([
                'job' => $jobId,
                'contact' => $contactId,
                'created_by' => $userId > 0 ? $userId : null,
            ]);
            $id = (int) $pdo->lastInsertId();
            OrderJobRepository::insertEvent([
                'job_id' => $jobId,
                'kind' => self::KIND,
                'from_value' => '',
                'to_value' => $label,
                'note' => self::NOTE_ASSIGNED,
                'created_by' => $userId,
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (self::openAssignmentId($jobId, $contactId) > 0) {
                throw new InvalidArgumentException('Dieser Mitarbeiter ist diesem Auftrag schon zugewiesen.');
            }
            throw $e;
        }

        unset($job);
        $fresh = self::findForJob($jobId, $id);
        if ($fresh === null) {
            throw new RuntimeException('Zuweisung nach dem Speichern nicht lesbar.');
        }

        return $fresh;
    }

    /**
     * Lösen setzt released_at. Die Zeile bleibt. owner_user_id bleibt unverändert.
     */
    public static function release(int $jobId, int $assignmentId, int $userId, bool $ownLocked = false): void
    {
        self::requireJob($jobId, $userId, $ownLocked);
        if ($assignmentId < 1) {
            throw new InvalidArgumentException('Zuweisung nicht gefunden.');
        }

        $row = self::findForJob($jobId, $assignmentId);
        if ($row === null) {
            throw new InvalidArgumentException('Zuweisung nicht gefunden.');
        }
        if (empty($row['open'])) {
            throw new InvalidArgumentException('Diese Zuweisung ist schon gelöst.');
        }
        if (!OrderJobRepository::eventsReady()) {
            throw new RuntimeException('Historie ist noch nicht angelegt.');
        }

        $label = trim((string) ($row['label'] ?? ''));
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'UPDATE dg_order_job_assignees
                 SET released_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND job_id = :job AND released_at IS NULL'
            );
            $stmt->execute(['id' => $assignmentId, 'job' => $jobId]);
            $check = $pdo->prepare(
                'SELECT released_at FROM dg_order_job_assignees
                 WHERE id = :id AND job_id = :job
                 LIMIT 1'
            );
            $check->execute(['id' => $assignmentId, 'job' => $jobId]);
            if (self::nullableDateTime($check->fetchColumn()) === null) {
                throw new InvalidArgumentException('Diese Zuweisung ist schon gelöst.');
            }
            OrderJobRepository::insertEvent([
                'job_id' => $jobId,
                'kind' => self::KIND,
                'from_value' => $label,
                'to_value' => '',
                'note' => self::NOTE_RELEASED,
                'created_by' => $userId,
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Historie der Zuweisung lesbar machen. Andere Ereignisse bleiben unverändert.
     *
     * @param list<array<string, mixed>> $history
     * @return list<array<string, mixed>>
     */
    public static function presentHistory(array $history): array
    {
        $out = [];
        foreach ($history as $row) {
            if (!is_array($row)) {
                continue;
            }
            if ((string) ($row['kind'] ?? '') !== self::KIND) {
                $out[] = $row;
                continue;
            }
            $note = (string) ($row['note'] ?? '');
            $from = trim((string) ($row['from_value'] ?? ''));
            $to = trim((string) ($row['to_value'] ?? ''));
            if ($note === self::NOTE_RELEASED) {
                $row['from_label'] = $from !== '' ? $from : '—';
                $row['to_label'] = 'Gelöst';
            } else {
                $name = $to !== '' ? $to : ($from !== '' ? $from : '—');
                $row['from_label'] = '—';
                $row['to_label'] = $name === '—' ? 'Zugewiesen' : ($name . ' · Zugewiesen');
            }
            $row['kind_label'] = 'Zuweisung';
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private static function requireJob(int $jobId, int $userId, bool $ownLocked): array
    {
        OrderJobRepository::ensureReady();
        if (!self::tableReady()) {
            throw new RuntimeException('Die Zuweisung am Auftrag ist noch nicht eingerichtet.');
        }
        $job = OrderJobRepository::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            throw new InvalidArgumentException('Auftrag nicht gefunden.');
        }
        if ($ownLocked && (int) ($job['owner_user_id'] ?? 0) !== $userId) {
            throw new InvalidArgumentException('Am eigenen Auftrag darf nur der Verantwortliche zuweisen.');
        }

        return $job;
    }

    /**
     * @return array<string, mixed>
     */
    private static function requireStaffContact(int $contactId): array
    {
        if ($contactId < 1) {
            throw new InvalidArgumentException('Bitte einen Mitarbeiter wählen.');
        }

        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id, display_name, company_name, first_name, last_name, contact_role
                 FROM dg_contacts
                 WHERE id = :id
                 LIMIT 1'
            );
            $stmt->execute(['id' => $contactId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            $row = false;
        }
        if (!is_array($row) || (int) ($row['id'] ?? 0) !== $contactId) {
            throw new InvalidArgumentException('Bitte einen Mitarbeiter wählen.');
        }
        $role = strtolower(trim((string) ($row['contact_role'] ?? '')));
        if (!in_array($role, self::STAFF_ROLES, true)) {
            throw new InvalidArgumentException('Dieser Kontakt hat nicht die Rolle Mitarbeiter.');
        }

        return $row;
    }

    private static function openAssignmentId(int $jobId, int $contactId): int
    {
        if ($jobId < 1 || $contactId < 1 || !self::tableReady()) {
            return 0;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT id FROM dg_order_job_assignees
             WHERE job_id = :job AND contact_id = :contact AND released_at IS NULL
             LIMIT 1'
        );
        $stmt->execute(['job' => $jobId, 'contact' => $contactId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function findForJob(int $jobId, int $assignmentId): ?array
    {
        foreach (self::listForJob($jobId) as $row) {
            if ((int) ($row['id'] ?? 0) === $assignmentId) {
                return $row;
            }
        }

        return null;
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

    private static function nullableDateTime(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
