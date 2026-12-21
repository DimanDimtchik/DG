<?php
declare(strict_types=1);

/**
 * Token für den Kundenstand am Bearbeitungskopf.
 * Speichert nur den Hash. Der Klartext kommt einmal aus dem Anlegen zurück.
 * Die öffentliche Seite liest den Schlüssel. Kein Login.
 */
final class OrderJobCustomerTokenService
{
    public const SESSION_ONCE = 'dg_order_job_customer_token_once';

    public static function moduleOn(): bool
    {
        try {
            return OrderFulfillmentSettings::moduleEnabled('customer_status');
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
            Database::pdo()->query('SELECT 1 FROM dg_order_job_customer_tokens LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Anlegen und Widerruf nur bei eingeschaltetem Baustein und vollem Recht.
     */
    public static function canManage(?User $user): bool
    {
        if (!self::moduleOn() || $user === null) {
            return false;
        }
        try {
            return DepartmentAccess::moduleLevel($user, 'auftragsbearbeitung') === 'full';
        } catch (Throwable) {
            return false;
        }
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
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
            'SELECT id, job_id, expires_at, revoked_at, created_at
             FROM dg_order_job_customer_tokens
             WHERE job_id = :job
             ORDER BY id ASC'
        );
        $stmt->execute(['job' => $jobId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $now = date('Y-m-d H:i:s');
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $revokedAt = trim((string) ($row['revoked_at'] ?? ''));
            $expiresAt = trim((string) ($row['expires_at'] ?? ''));
            $revoked = $revokedAt !== '';
            $expired = !$revoked && ($expiresAt === '' || $expiresAt < $now);
            $status = 'gültig';
            if ($revoked) {
                $status = 'widerrufen';
            } elseif ($expired) {
                $status = 'abgelaufen';
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'job_id' => (int) ($row['job_id'] ?? 0),
                'expires_at' => $expiresAt,
                'expires_date' => $expiresAt !== '' ? substr($expiresAt, 0, 10) : '',
                'revoked' => $revoked,
                'expired' => $expired,
                'status_label' => $status,
                'created_at' => (string) ($row['created_at'] ?? ''),
                'can_revoke' => !$revoked,
            ];
        }

        return $out;
    }

    /**
     * Legt ein Token an. Der Klartext steht nur in der Rückgabe.
     *
     * @return array{id: int, token: string, expires_at: string}
     */
    public static function create(int $jobId, string $expiresDate, int $userId): array
    {
        if (!self::moduleOn()) {
            throw new InvalidArgumentException('Kundenstand ist ausgeschaltet.');
        }
        OrderJobRepository::ensureReady();
        if (!self::tableReady()) {
            throw new RuntimeException('Der Kundenstand am Auftrag ist noch nicht eingerichtet.');
        }
        $job = OrderJobRepository::findById($jobId);
        if ($job === null) {
            throw new InvalidArgumentException('Auftrag nicht gefunden.');
        }

        $date = self::normalizeExpiryDate($expiresDate);
        $expiresAt = $date . ' 23:59:59';
        $plain = bin2hex(random_bytes(32));
        $hash = self::hash($plain);

        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_order_job_customer_tokens (job_id, token_hash, expires_at, created_by)
             VALUES (:job_id, :token_hash, :expires_at, :created_by)'
        );
        $stmt->bindValue('job_id', $jobId, PDO::PARAM_INT);
        $stmt->bindValue('token_hash', $hash);
        $stmt->bindValue('expires_at', $expiresAt);
        if ($userId > 0) {
            $stmt->bindValue('created_by', $userId, PDO::PARAM_INT);
        } else {
            $stmt->bindValue('created_by', null, PDO::PARAM_NULL);
        }
        $stmt->execute();

        return [
            'id' => (int) Database::pdo()->lastInsertId(),
            'token' => $plain,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Widerruft ein Token. Die Zeile bleibt. Der Klartext lässt sich nicht wiederherstellen.
     */
    public static function revoke(int $jobId, int $tokenId, int $userId): void
    {
        if (!self::moduleOn()) {
            throw new InvalidArgumentException('Kundenstand ist ausgeschaltet.');
        }
        OrderJobRepository::ensureReady();
        if (!self::tableReady()) {
            throw new RuntimeException('Der Kundenstand am Auftrag ist noch nicht eingerichtet.');
        }
        $job = OrderJobRepository::findById($jobId);
        if ($job === null) {
            throw new InvalidArgumentException('Auftrag nicht gefunden.');
        }
        if ($tokenId < 1) {
            throw new InvalidArgumentException('Schlüssel nicht gefunden.');
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id, revoked_at
             FROM dg_order_job_customer_tokens
             WHERE id = :id AND job_id = :job
             LIMIT 1'
        );
        $stmt->execute(['id' => $tokenId, 'job' => $jobId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new InvalidArgumentException('Schlüssel nicht gefunden.');
        }
        if (trim((string) ($row['revoked_at'] ?? '')) !== '') {
            throw new InvalidArgumentException('Der Schlüssel ist schon widerrufen.');
        }

        $update = Database::pdo()->prepare(
            'UPDATE dg_order_job_customer_tokens
             SET revoked_at = :revoked_at, revoked_by = :revoked_by
             WHERE id = :id AND job_id = :job AND revoked_at IS NULL'
        );
        $update->bindValue('revoked_at', date('Y-m-d H:i:s'));
        if ($userId > 0) {
            $update->bindValue('revoked_by', $userId, PDO::PARAM_INT);
        } else {
            $update->bindValue('revoked_by', null, PDO::PARAM_NULL);
        }
        $update->bindValue('id', $tokenId, PDO::PARAM_INT);
        $update->bindValue('job', $jobId, PDO::PARAM_INT);
        $update->execute();
        if ($update->rowCount() < 1) {
            throw new InvalidArgumentException('Der Schlüssel ist schon widerrufen.');
        }
    }

    /**
     * Prüft einen vorgelegten Klartext gegen den gespeicherten Hash.
     * Abgelaufen oder widerrufen gilt als ungültig. Gibt die Auftragsnummer zurück.
     */
    public static function jobIdForPlainToken(string $plain): ?int
    {
        $plain = trim($plain);
        if ($plain === '' || !self::tableReady()) {
            return null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT job_id, token_hash, expires_at, revoked_at
             FROM dg_order_job_customer_tokens
             WHERE token_hash = :hash
             LIMIT 1'
        );
        $stmt->execute(['hash' => self::hash($plain)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $stored = (string) ($row['token_hash'] ?? '');
        if ($stored === '' || !hash_equals($stored, self::hash($plain))) {
            return null;
        }
        if (trim((string) ($row['revoked_at'] ?? '')) !== '') {
            return null;
        }
        $expiresAt = trim((string) ($row['expires_at'] ?? ''));
        if ($expiresAt === '' || $expiresAt < date('Y-m-d H:i:s')) {
            return null;
        }
        $jobId = (int) ($row['job_id'] ?? 0);

        return $jobId > 0 ? $jobId : null;
    }

    /**
     * Liest den einmaligen Klartext und entfernt ihn aus der Sitzung.
     */
    public static function pullOnce(int $jobId): string
    {
        $once = $_SESSION[self::SESSION_ONCE] ?? null;
        unset($_SESSION[self::SESSION_ONCE]);
        if (!is_array($once) || $jobId < 1) {
            return '';
        }
        if ((int) ($once['job_id'] ?? 0) !== $jobId) {
            return '';
        }

        return trim((string) ($once['token'] ?? ''));
    }

    public static function rememberOnce(int $jobId, string $plain): void
    {
        $_SESSION[self::SESSION_ONCE] = [
            'job_id' => $jobId,
            'token' => $plain,
        ];
    }

    private static function normalizeExpiryDate(string $raw): string
    {
        $text = trim($raw);
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $text, $match) !== 1) {
            throw new InvalidArgumentException('Bitte ein gültiges Ablaufdatum eintragen.');
        }
        $date = DateTimeImmutable::createFromFormat('Y-m-d', $match[1]);
        if (!$date instanceof DateTimeImmutable || $date->format('Y-m-d') !== $match[1]) {
            throw new InvalidArgumentException('Bitte ein gültiges Ablaufdatum eintragen.');
        }
        if ($match[1] < date('Y-m-d')) {
            throw new InvalidArgumentException('Das Ablaufdatum darf nicht in der Vergangenheit liegen.');
        }

        return $match[1];
    }
}
