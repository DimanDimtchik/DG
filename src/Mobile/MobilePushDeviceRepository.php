<?php
declare(strict_types=1);

/** M1d — Geräte-Tokens für Mobile-Push. */
final class MobilePushDeviceRepository
{
    public static function tableReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            $r = Database::pdo()->query("SHOW TABLES LIKE 'dg_mobile_push_devices'");

            return $r !== false && $r->fetchColumn() !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function upsert(
        string $subjectType,
        int $subjectId,
        int $contactId,
        string $appId,
        string $platform,
        string $deviceToken
    ): array {
        if (!in_array($subjectType, ['customer', 'staff'], true)) {
            throw new InvalidArgumentException('Ungültiger subject_type.');
        }
        $subjectId = max(0, $subjectId);
        $contactId = max(0, $contactId);
        $appId = self::sanitizeAppId($appId);
        $platform = self::sanitizePlatform($platform);
        $deviceToken = trim($deviceToken);
        if ($subjectId < 1 || $contactId < 1) {
            throw new InvalidArgumentException('Konto oder Kontakt fehlt.');
        }
        if ($deviceToken === '' || strlen($deviceToken) > 512) {
            throw new InvalidArgumentException('Geräte-Token ungültig.');
        }
        MigrationRunner::runPending();
        if (!self::tableReady()) {
            throw new RuntimeException('Push-Geräte-Tabelle fehlt — Migration 171.');
        }
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO dg_mobile_push_devices
                (subject_type, subject_id, contact_id, app_id, platform, device_token, enabled, last_seen_at)
             VALUES (:t, :sid, :cid, :app, :plat, :tok, 1, NOW())
             ON DUPLICATE KEY UPDATE
                subject_type = VALUES(subject_type),
                subject_id = VALUES(subject_id),
                contact_id = VALUES(contact_id),
                app_id = VALUES(app_id),
                platform = VALUES(platform),
                enabled = 1,
                last_seen_at = NOW(),
                updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            't' => $subjectType,
            'sid' => $subjectId,
            'cid' => $contactId,
            'app' => $appId,
            'plat' => $platform,
            'tok' => $deviceToken,
        ]);

        return [
            'registered' => true,
            'app_id' => $appId,
            'platform' => $platform,
            'remote_ready' => MobilePushSettings::isRemoteSendReady(),
        ];
    }

    public static function disableToken(string $deviceToken, ?int $subjectId = null, string $subjectType = 'customer'): bool
    {
        $deviceToken = trim($deviceToken);
        if ($deviceToken === '' || !self::tableReady()) {
            return false;
        }
        MigrationRunner::runPending();
        if ($subjectId !== null && $subjectId > 0) {
            $stmt = Database::pdo()->prepare(
                'UPDATE dg_mobile_push_devices
                 SET enabled = 0, updated_at = CURRENT_TIMESTAMP
                 WHERE device_token = :tok AND subject_type = :t AND subject_id = :sid'
            );
            $stmt->execute(['tok' => $deviceToken, 't' => $subjectType, 'sid' => $subjectId]);
        } else {
            $stmt = Database::pdo()->prepare(
                'UPDATE dg_mobile_push_devices
                 SET enabled = 0, updated_at = CURRENT_TIMESTAMP
                 WHERE device_token = :tok'
            );
            $stmt->execute(['tok' => $deviceToken]);
        }

        return $stmt->rowCount() > 0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function enabledForContact(int $contactId, string $appId = 'kalender'): array
    {
        if ($contactId < 1 || !self::tableReady()) {
            return [];
        }
        MigrationRunner::runPending();
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_mobile_push_devices
             WHERE contact_id = :cid AND app_id = :app AND enabled = 1'
        );
        $stmt->execute(['cid' => $contactId, 'app' => self::sanitizeAppId($appId)]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function enabledForCustomerAccount(int $accountId, string $appId = 'kalender'): array
    {
        if ($accountId < 1 || !self::tableReady()) {
            return [];
        }
        MigrationRunner::runPending();
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_mobile_push_devices
             WHERE subject_type = \'customer\' AND subject_id = :sid AND app_id = :app AND enabled = 1'
        );
        $stmt->execute(['sid' => $accountId, 'app' => self::sanitizeAppId($appId)]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }

    public static function sanitizeAppId(string $appId): string
    {
        $appId = strtolower(trim($appId));
        if ($appId === '' || !preg_match('/^[a-z0-9_-]{1,32}$/', $appId)) {
            return 'kalender';
        }

        return $appId;
    }

    public static function sanitizePlatform(string $platform): string
    {
        $platform = strtolower(trim($platform));
        $allowed = ['android', 'ios', 'web', 'windows', 'linux', 'macos', 'other'];
        if (!in_array($platform, $allowed, true)) {
            return 'other';
        }

        return $platform;
    }
}
