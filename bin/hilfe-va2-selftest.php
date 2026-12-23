<?php
declare(strict_types=1);

/**
 * VA2 — Lesestand je Benutzer.
 * Ohne CRM-DB: SQLite in-memory + Stub Database/MigrationRunner.
 *
 * Usage: php bin/hilfe-va2-selftest.php
 */

final class Database
{
    public static PDO $pdo;

    public static function isConfigured(): bool
    {
        return true;
    }

    public static function pdo(): PDO
    {
        return self::$pdo;
    }
}

final class MigrationRunner
{
    public static function runPending(): void
    {
        // Selftest legt das Schema selbst an.
    }
}

final class UiLocale
{
    public const DEFAULT = 'de';

    private static string $current = 'de';

    public static function catalogRoot(): string
    {
        return dirname(__DIR__) . '/locales';
    }

    public static function normalize(?string $locale): ?string
    {
        $locale = strtolower(trim((string) $locale));

        return in_array($locale, ['de', 'en'], true) ? $locale : null;
    }

    public static function current(): string
    {
        return self::$current;
    }

    public static function use(string $locale): void
    {
        self::$current = self::normalize($locale) ?? 'de';
    }
}

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require dirname(__DIR__) . '/src/Help/NoticeCatalog.php';
require dirname(__DIR__) . '/src/Help/NoticeAckStore.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

function hilfeVa2Write(string $path, array $data): void
{
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        fwrite(STDERR, "FEHLER: Ordner {$dir} fehlt\n");
        exit(1);
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if (!is_string($json) || file_put_contents($path, $json . "\n") === false) {
        fwrite(STDERR, "FEHLER: Datei {$path} nicht geschrieben\n");
        exit(1);
    }
}

function hilfeVa2RemoveTree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir) ?: [];
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            hilfeVa2RemoveTree($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

$root = dirname(__DIR__);
$migrationName = '197_user_notice_acks.sql';
$path = $root . '/database/migrations/' . $migrationName;
ok(is_file($path), $migrationName . ' ist vorhanden');
ok(is_file($root . '/database/migrations/196_team_asset_location.sql'), 'Vorgänger 196 ist vorhanden');

$files = glob($root . '/database/migrations/*.sql') ?: [];
ok(
    count(array_filter($files, static fn (string $file): bool => str_starts_with(basename($file), '197_'))) === 1,
    'genau eine Migration 197'
);

$sql = (string) file_get_contents($path);
ok(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_user_notice_acks'), 'Tabelle dg_user_notice_acks');
foreach (['user_id', 'notice_id', 'acked_at'] as $column) {
    ok(str_contains($sql, $column), 'Spalte ' . $column);
}
ok(str_contains($sql, 'PRIMARY KEY (user_id, notice_id)'), 'Primärschlüssel Benutzer und Kennung');
ok(str_contains($sql, 'REFERENCES dg_users (id) ON DELETE CASCADE'), 'Löschen des Kontos löscht den Lesestand');
ok(!preg_match('/\bINSERT\b/i', $sql), 'kein Backfill');
ok(!preg_match('/\bDELETE\s+FROM\b/i', $sql), 'Migration löscht keine Zeilen');
ok(!preg_match('/\b(UPDATE|DELETE FROM|ALTER TABLE)\s+dg_users\b/i', $sql), 'Migration ändert kein Benutzerkonto');

$autoload = (string) file_get_contents($root . '/src/autoload.php');
$storeSource = (string) file_get_contents($root . '/src/Help/NoticeAckStore.php');
ok(str_contains($autoload, "'NoticeAckStore' => '/src/Help/NoticeAckStore.php'"), 'Autoload kennt den Lesestand');
ok(str_contains($storeSource, 'dg_user_notice_acks'), 'Speicher liest die Tabelle des Lesestands');
ok(str_contains($storeSource, 'INSERT IGNORE') || str_contains($storeSource, 'INSERT OR IGNORE'), 'erneutes Bestätigen bleibt ohne zweite Zeile');
ok(!preg_match('/\bVA[0-9]/', $storeSource), 'Speicher zeigt keinen Plan-Code');
ok(!str_contains($storeSource, 'AuditLog'), 'Speicher schreibt noch kein Audit');

$index = (string) file_get_contents($root . '/index.php');
ok(!str_contains($index, 'NoticeAckStore'), 'Anmeldung liest den Lesestand noch nicht');
ok(!is_file($root . '/views/modules/vorankuendigung.php'), 'Seite der Vorankündigung fehlt noch');

$tmp = sys_get_temp_dir() . '/dg-hilfe-va2-' . bin2hex(random_bytes(4));
hilfeVa2Write($tmp . '/de/notice/feldhilfe-spaeter.json', [
    'id' => 'feldhilfe-spaeter',
    'datum' => '2026-12-20',
    'titel' => 'Hilfe am Feld',
    'text' => 'An der Maske steht die Taste Hilfe.',
]);
hilfeVa2Write($tmp . '/de/notice/vorankuendigung-start.json', [
    'id' => 'vorankuendigung-start',
    'datum' => '2026-12-18',
    'titel' => 'Neue Hinweise nach der Anmeldung',
    'text' => 'Wer mehrere Updates verpasst hat, sieht alle fehlenden Meldungen.',
]);
hilfeVa2Write($tmp . '/de/notice/gleiches-datum-b.json', [
    'id' => 'gleiches-datum-b',
    'datum' => '2026-12-18',
    'titel' => 'Zweite Meldung am selben Tag',
    'text' => 'Bei gleichem Datum folgt die Kennung.',
]);
NoticeCatalog::setRoot($tmp);
UiLocale::use('de');

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
Database::pdo()->exec('PRAGMA foreign_keys = ON');
Database::pdo()->exec(
    'CREATE TABLE dg_users (
        id INTEGER PRIMARY KEY,
        username TEXT NOT NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_user_notice_acks (
        user_id INTEGER NOT NULL,
        notice_id TEXT NOT NULL,
        acked_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id, notice_id),
        FOREIGN KEY (user_id) REFERENCES dg_users (id) ON DELETE CASCADE
    )'
);
Database::pdo()->exec("INSERT INTO dg_users (id, username) VALUES (1, 'eins'), (2, 'zwei')");

ok(NoticeAckStore::ackedIds(1) === [], 'Konto ohne Bestätigung hat einen leeren Lesestand');
$unread = NoticeAckStore::unreadForUser(1);
$unreadIds = array_map(static fn (array $entry): string => (string) ($entry['id'] ?? ''), $unread);
ok($unreadIds === ['gleiches-datum-b', 'vorankuendigung-start', 'feldhilfe-spaeter'], 'ohne Bestätigung sind alle Meldungen ungelesen, älteste zuerst');
ok(NoticeAckStore::hasUnread(1), 'Konto ohne Bestätigung hat ungelesene Meldungen');
ok(NoticeAckStore::unreadForUser(0) === [], 'ungültiges Konto liefert keine ungelesenen Meldungen');
ok(NoticeAckStore::ack(0, ['vorankuendigung-start']) === [], 'ungültiges Konto bestätigt nichts');
ok(NoticeAckStore::ack(99, ['vorankuendigung-start']) === [], 'fehlendes Konto bestätigt nichts');
ok(NoticeAckStore::ack(1, ['fehlt', 'GrosseId', '../x']) === [], 'unbekannte Kennung bleibt ohne Zeile');

$acked = NoticeAckStore::ack(1, ['vorankuendigung-start', 'vorankuendigung-start']);
ok($acked === ['vorankuendigung-start'], 'gültige Kennung wird einmal bestätigt');
ok(NoticeAckStore::isAcked(1, 'vorankuendigung-start'), 'bestätigte Meldung gilt als gelesen');
ok(!NoticeAckStore::isAcked(1, 'feldhilfe-spaeter'), 'andere Meldung bleibt ungelesen');
ok(!NoticeAckStore::isAcked(2, 'vorankuendigung-start'), 'zweites Konto bleibt ungelesen');

$firstAckedAt = (string) Database::pdo()->query(
    "SELECT acked_at FROM dg_user_notice_acks WHERE user_id = 1 AND notice_id = 'vorankuendigung-start'"
)->fetchColumn();
ok($firstAckedAt !== '', 'Bestätigung speichert den Zeitpunkt');
usleep(1100000);
ok(NoticeAckStore::ack(1, ['vorankuendigung-start']) === ['vorankuendigung-start'], 'erneutes Bestätigen bleibt gültig');
$secondAckedAt = (string) Database::pdo()->query(
    "SELECT acked_at FROM dg_user_notice_acks WHERE user_id = 1 AND notice_id = 'vorankuendigung-start'"
)->fetchColumn();
ok($secondAckedAt === $firstAckedAt, 'erneutes Bestätigen ändert den Zeitpunkt nicht');
$count = (int) Database::pdo()->query(
    "SELECT COUNT(*) FROM dg_user_notice_acks WHERE user_id = 1 AND notice_id = 'vorankuendigung-start'"
)->fetchColumn();
ok($count === 1, 'erneutes Bestätigen legt keine zweite Zeile an');

$stillUnread = array_map(
    static fn (array $entry): string => (string) ($entry['id'] ?? ''),
    NoticeAckStore::unreadForUser(1)
);
ok($stillUnread === ['gleiches-datum-b', 'feldhilfe-spaeter'], 'nach einer Bestätigung bleiben die übrigen Meldungen ungelesen');
ok(
    array_map(
        static fn (array $entry): string => (string) ($entry['id'] ?? ''),
        NoticeAckStore::unreadForUser(2)
    ) === ['gleiches-datum-b', 'vorankuendigung-start', 'feldhilfe-spaeter'],
    'zweites Konto sieht weiter alle Meldungen'
);

NoticeAckStore::ack(1, ['gleiches-datum-b', 'feldhilfe-spaeter']);
ok(!NoticeAckStore::hasUnread(1), 'nach allen Bestätigungen bleibt nichts ungelesen');
ok(NoticeAckStore::ackedIds(1) === ['feldhilfe-spaeter', 'gleiches-datum-b', 'vorankuendigung-start'], 'Lesestand nennt die bestätigten Kennungen');
ok(NoticeAckStore::hasUnread(2), 'anderes Konto behält seinen eigenen Lesestand');

Database::pdo()->exec('DELETE FROM dg_users WHERE id = 1');
$left = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_user_notice_acks WHERE user_id = 1')->fetchColumn();
ok($left === 0, 'Löschen des Kontos löscht den Lesestand');
ok(NoticeAckStore::hasUnread(2), 'Lesestand des anderen Kontos bleibt');

NoticeCatalog::setRoot(null);
hilfeVa2RemoveTree($tmp);

echo "OK VA2 Hilfe selftest\n";
