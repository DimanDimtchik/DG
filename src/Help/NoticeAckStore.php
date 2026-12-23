<?php
declare(strict_types=1);

/**
 * Lesestand der Vorankündigung je Benutzerkonto.
 * Ungelesen heißt: für dieses Konto fehlt die Bestätigung der Kennung.
 * Erneutes Bestätigen derselben Meldung ändert den Zeitpunkt nicht.
 */
final class NoticeAckStore
{
    public static function ensureTable(): void
    {
        if (!Database::isConfigured()) {
            return;
        }

        MigrationRunner::runPending();
    }

    /**
     * @return list<string>
     */
    public static function ackedIds(int $userId): array
    {
        self::ensureTable();
        if (!self::ready($userId)) {
            return [];
        }

        $stmt = Database::pdo()->prepare(
            'SELECT notice_id
             FROM dg_user_notice_acks
             WHERE user_id = :user_id
             ORDER BY notice_id ASC'
        );
        $stmt->execute(['user_id' => $userId]);

        $ids = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $id = trim((string) ($row['notice_id'] ?? ''));
            if ($id !== '') {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public static function isAcked(int $userId, string $noticeId): bool
    {
        $noticeId = trim($noticeId);
        if ($noticeId === '' || !self::ready($userId)) {
            return false;
        }

        return in_array($noticeId, self::ackedIds($userId), true);
    }

    /**
     * Ungelesene Meldungen, älteste zuerst. Bei gleichem Datum folgt die Kennung.
     *
     * @return list<array{id: string, datum: string, titel: string, text: string, ziel_text: string, ziel_href: string}>
     */
    public static function unreadForUser(int $userId, ?string $locale = null): array
    {
        if ($userId <= 0) {
            return [];
        }

        $acked = array_fill_keys(self::ackedIds($userId), true);
        $unread = [];
        foreach (NoticeCatalog::all($locale) as $entry) {
            $id = (string) ($entry['id'] ?? '');
            if ($id === '' || isset($acked[$id])) {
                continue;
            }
            $unread[] = $entry;
        }

        return $unread;
    }

    public static function hasUnread(int $userId, ?string $locale = null): bool
    {
        return self::unreadForUser($userId, $locale) !== [];
    }

    /**
     * Bestätigt die genannten Kennungen für dieses Konto.
     * Unbekannte oder ungültige Kennungen bleiben ohne Zeile.
     *
     * @param list<string> $noticeIds
     * @return list<string>
     */
    public static function ack(int $userId, array $noticeIds): array
    {
        self::ensureTable();
        if (!self::ready($userId) || !self::userExists($userId)) {
            return [];
        }

        $accepted = [];
        $seen = [];
        foreach ($noticeIds as $noticeId) {
            $noticeId = trim((string) $noticeId);
            if ($noticeId === '' || isset($seen[$noticeId])) {
                continue;
            }
            $seen[$noticeId] = true;
            if (NoticeCatalog::find($noticeId) === null) {
                continue;
            }
            self::insertAck($userId, $noticeId);
            $accepted[] = $noticeId;
        }

        return $accepted;
    }

    private static function ready(int $userId): bool
    {
        return $userId > 0 && Database::isConfigured();
    }

    private static function userExists(int $userId): bool
    {
        $stmt = Database::pdo()->prepare('SELECT id FROM dg_users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);

        return $stmt->fetchColumn() !== false;
    }

    private static function insertAck(int $userId, string $noticeId): void
    {
        $driver = (string) Database::pdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $sql = 'INSERT OR IGNORE INTO dg_user_notice_acks (user_id, notice_id, acked_at)
                    VALUES (:user_id, :notice_id, datetime(\'now\'))';
        } else {
            $sql = 'INSERT IGNORE INTO dg_user_notice_acks (user_id, notice_id, acked_at)
                    VALUES (:user_id, :notice_id, NOW())';
        }

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute([
            'user_id' => $userId,
            'notice_id' => $noticeId,
        ]);
    }
}
