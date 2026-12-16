<?php
declare(strict_types=1);

/**
 * Begrenzt fehlgeschlagene Login-Versuche pro IP (15-Minuten- und 24-Stunden-Fenster).
 */
final class LoginThrottle
{
    private const MAX_ATTEMPTS_SHORT = 5;
    private const WINDOW_SHORT       = 900;   // 15 min
    private const MAX_ATTEMPTS_LONG  = 20;
    private const WINDOW_LONG        = 86400; // 24 h

    /** @var list<array{ip: string, username?: string, success?: int|bool, created_at: string}>|null */
    private static $attemptsForTests = null;

    /**
     * Offline-/Selftest-Hook: In-Memory-Fehlversuche statt DB.
     *
     * @param list<array{ip: string, username?: string, success?: int|bool, created_at: string}>|null $rows
     */
    public static function useAttemptsForTests(?array $rows): void
    {
        self::$attemptsForTests = $rows;
    }

    /**
     * Prüft, ob die IP gesperrt ist.
     *
     * @return string|null Fehlermeldung für den Nutzer oder null wenn Login erlaubt.
     */
    public static function check(string $ip): ?string
    {
        if (self::$attemptsForTests !== null) {
            $summary = self::summarizeAttempts(self::$attemptsForTests, 500);
            foreach ($summary as $row) {
                if (($row['ip'] ?? '') === $ip && !empty($row['blocked'])) {
                    return (string) ($row['block_message'] ?? 'Zu viele fehlgeschlagene Versuche.');
                }
            }

            return null;
        }

        if (!Database::isConfigured()) {
            return null;
        }

        $pdo = Database::pdo();
        self::cleanup($pdo);

        $count24h = self::countFailures($pdo, $ip, self::WINDOW_LONG);
        if ($count24h >= self::MAX_ATTEMPTS_LONG) {
            return 'Zu viele fehlgeschlagene Versuche. IP für 24 Stunden gesperrt.';
        }

        $count15m = self::countFailures($pdo, $ip, self::WINDOW_SHORT);
        if ($count15m >= self::MAX_ATTEMPTS_SHORT) {
            return 'Zu viele Versuche. Bitte warten Sie 15 Minuten.';
        }

        return null;
    }

    /**
     * Protokolliert einen fehlgeschlagenen Login-Versuch.
     */
    public static function recordFailure(string $ip, string $username): void
    {
        if (self::$attemptsForTests !== null) {
            self::$attemptsForTests[] = [
                'ip' => $ip,
                'username' => mb_substr($username, 0, 255),
                'success' => 0,
                'created_at' => gmdate('Y-m-d H:i:s'),
            ];

            return;
        }

        if (!Database::isConfigured()) {
            return;
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO dg_login_attempts (ip, username, success, created_at) VALUES (:ip, :u, 0, NOW())'
        );
        $stmt->execute(['ip' => $ip, 'u' => mb_substr($username, 0, 255)]);
    }

    /**
     * Protokolliert einen erfolgreichen Login und löscht Fehlversuche der IP.
     */
    public static function recordSuccess(string $ip, string $username): void
    {
        if (self::$attemptsForTests !== null) {
            self::$attemptsForTests[] = [
                'ip' => $ip,
                'username' => mb_substr($username, 0, 255),
                'success' => 1,
                'created_at' => gmdate('Y-m-d H:i:s'),
            ];
            self::clearFailures($ip);

            return;
        }

        if (!Database::isConfigured()) {
            return;
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO dg_login_attempts (ip, username, success, created_at) VALUES (:ip, :u, 1, NOW())'
        );
        $stmt->execute(['ip' => $ip, 'u' => mb_substr($username, 0, 255)]);

        $del = $pdo->prepare('DELETE FROM dg_login_attempts WHERE ip = :ip AND success = 0');
        $del->execute(['ip' => $ip]);
    }

    /**
     * Aggregierte IP-Fehlversuche der letzten 24 Stunden (nur IP-Throttle, kein User-Lockout).
     *
     * @return list<array{
     *   ip: string,
     *   failures_15m: int,
     *   failures_24h: int,
     *   blocked: bool,
     *   status_label: string,
     *   block_message: string|null,
     *   last_at: string
     * }>
     */
    public static function listIpSummaries(int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));

        if (self::$attemptsForTests !== null) {
            return self::summarizeAttempts(self::$attemptsForTests, $limit);
        }

        if (!Database::isConfigured()) {
            return [];
        }

        $pdo = Database::pdo();
        self::cleanup($pdo);

        $stmt = $pdo->prepare(
            'SELECT ip,
                    SUM(CASE WHEN created_at > DATE_SUB(NOW(), INTERVAL ' . self::WINDOW_SHORT . ' SECOND) THEN 1 ELSE 0 END) AS failures_15m,
                    COUNT(*) AS failures_24h,
                    MAX(created_at) AS last_at
             FROM dg_login_attempts
             WHERE success = 0
               AND created_at > DATE_SUB(NOW(), INTERVAL ' . self::WINDOW_LONG . ' SECOND)
             GROUP BY ip
             ORDER BY failures_24h DESC, last_at DESC
             LIMIT ' . $limit
        );
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $out = [];
        foreach ($rows as $row) {
            $out[] = self::formatSummaryRow(
                (string) ($row['ip'] ?? ''),
                (int) ($row['failures_15m'] ?? 0),
                (int) ($row['failures_24h'] ?? 0),
                (string) ($row['last_at'] ?? '')
            );
        }

        return array_values(array_filter($out, static fn (array $r): bool => $r['ip'] !== ''));
    }

    /**
     * Löscht Fehlversuche (success=0). Ohne $ip: alle; mit $ip: nur diese Adresse.
     *
     * @return int Anzahl gelöschter Zeilen
     */
    public static function clearFailures(?string $ip = null): int
    {
        $ip = $ip !== null ? trim($ip) : null;

        if (self::$attemptsForTests !== null) {
            $before = count(self::$attemptsForTests);
            self::$attemptsForTests = array_values(array_filter(
                self::$attemptsForTests,
                static function (array $row) use ($ip): bool {
                    $success = (int) ($row['success'] ?? 0);
                    if ($success !== 0) {
                        return true;
                    }
                    if ($ip === null || $ip === '') {
                        return false;
                    }

                    return (string) ($row['ip'] ?? '') !== $ip;
                }
            ));

            return $before - count(self::$attemptsForTests);
        }

        if (!Database::isConfigured()) {
            return 0;
        }

        $pdo = Database::pdo();
        if ($ip === null || $ip === '') {
            return (int) $pdo->exec('DELETE FROM dg_login_attempts WHERE success = 0');
        }

        $stmt = $pdo->prepare('DELETE FROM dg_login_attempts WHERE ip = :ip AND success = 0');
        $stmt->execute(['ip' => $ip]);

        return $stmt->rowCount();
    }

    /**
     * @param list<array{ip: string, username?: string, success?: int|bool, created_at: string}> $attempts
     * @return list<array{
     *   ip: string,
     *   failures_15m: int,
     *   failures_24h: int,
     *   blocked: bool,
     *   status_label: string,
     *   block_message: string|null,
     *   last_at: string
     * }>
     */
    public static function summarizeAttempts(array $attempts, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $now = time();
        $byIp = [];

        foreach ($attempts as $row) {
            if ((int) ($row['success'] ?? 0) !== 0) {
                continue;
            }
            $ip = trim((string) ($row['ip'] ?? ''));
            if ($ip === '') {
                continue;
            }
            $created = strtotime((string) ($row['created_at'] ?? '')) ?: 0;
            if ($created <= 0 || ($now - $created) > self::WINDOW_LONG) {
                continue;
            }
            if (!isset($byIp[$ip])) {
                $byIp[$ip] = ['failures_15m' => 0, 'failures_24h' => 0, 'last_at' => ''];
            }
            $byIp[$ip]['failures_24h']++;
            if (($now - $created) <= self::WINDOW_SHORT) {
                $byIp[$ip]['failures_15m']++;
            }
            $at = (string) ($row['created_at'] ?? '');
            if ($at !== '' && ($byIp[$ip]['last_at'] === '' || strcmp($at, $byIp[$ip]['last_at']) > 0)) {
                $byIp[$ip]['last_at'] = $at;
            }
        }

        uasort($byIp, static function (array $a, array $b): int {
            if ($a['failures_24h'] !== $b['failures_24h']) {
                return $b['failures_24h'] <=> $a['failures_24h'];
            }

            return strcmp((string) $b['last_at'], (string) $a['last_at']);
        });

        $out = [];
        foreach ($byIp as $ip => $agg) {
            $out[] = self::formatSummaryRow(
                (string) $ip,
                (int) $agg['failures_15m'],
                (int) $agg['failures_24h'],
                (string) $agg['last_at']
            );
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * @return array{
     *   ip: string,
     *   failures_15m: int,
     *   failures_24h: int,
     *   blocked: bool,
     *   status_label: string,
     *   block_message: string|null,
     *   last_at: string
     * }
     */
    private static function formatSummaryRow(string $ip, int $failures15m, int $failures24h, string $lastAt): array
    {
        $blocked = false;
        $statusLabel = 'OK';
        $blockMessage = null;
        if ($failures24h >= self::MAX_ATTEMPTS_LONG) {
            $blocked = true;
            $statusLabel = 'Gesperrt (24 Stunden)';
            $blockMessage = 'Zu viele fehlgeschlagene Versuche. IP für 24 Stunden gesperrt.';
        } elseif ($failures15m >= self::MAX_ATTEMPTS_SHORT) {
            $blocked = true;
            $statusLabel = 'Gesperrt (15 Minuten)';
            $blockMessage = 'Zu viele Versuche. Bitte warten Sie 15 Minuten.';
        }

        return [
            'ip' => $ip,
            'failures_15m' => $failures15m,
            'failures_24h' => $failures24h,
            'blocked' => $blocked,
            'status_label' => $statusLabel,
            'block_message' => $blockMessage,
            'last_at' => $lastAt,
        ];
    }

    /**
     * Zählt fehlgeschlagene Versuche innerhalb des Zeitfensters.
     */
    private static function countFailures(PDO $pdo, string $ip, int $windowSeconds): int
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM dg_login_attempts
             WHERE ip = :ip AND success = 0 AND created_at > DATE_SUB(NOW(), INTERVAL :w SECOND)'
        );
        $stmt->execute(['ip' => $ip, 'w' => $windowSeconds]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Entfernt Einträge älter als 7 Tage (einmal pro Request).
     */
    private static function cleanup(PDO $pdo): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $pdo->exec("DELETE FROM dg_login_attempts WHERE created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)");
    }
}
