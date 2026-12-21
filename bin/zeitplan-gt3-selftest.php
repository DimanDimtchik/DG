<?php
declare(strict_types=1);

/**
 * GT3 — Balken lesen und Vorgangsbalken setzen. Ohne fremde Instanz-DB.
 * Leerer Beginn erfindet kein Datum. Eigene Frist schlägt das Lieferdatum.
 *
 * Usage: php bin/zeitplan-gt3-selftest.php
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

final class SettingsStore
{
    /** @var array<string, mixed> */
    public static array $stored = [];

    /**
     * @param array<string, mixed> $defaults
     * @return array<string, mixed>
     */
    public static function get(string $key, array $defaults = []): array
    {
        $value = self::$stored[$key] ?? $defaults;

        return is_array($value) ? $value : $defaults;
    }
}

$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
if (!defined('DG_INSTANCE_ROOT')) {
    define('DG_INSTANCE_ROOT', DG_ROOT);
}
require $root . '/src/autoload.php';

function assertGt3(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertGt3(str_contains($autoload, 'OrderJobScheduleService'), 'Autoload kennt den Zeitplandienst');

$service = (string) file_get_contents($root . '/src/Order/OrderJobScheduleService.php');
assertGt3(str_contains($service, 'Beginn nicht gesetzt'), 'Hinweis bei fehlendem Beginn');
assertGt3(str_contains($service, 'ohne Termin'), 'Hinweis ohne Termin');
assertGt3(str_contains($service, "'schedule'"), 'Speichern schreibt das Ereignis schedule');
assertGt3(!preg_match('/UPDATE\s+dg_vouchers/i', $service), 'Dienst ändert keinen Beleg');
assertGt3(!preg_match('/document_status\s*=/', $service), 'Dienst setzt keinen Belegstatus');
assertGt3(!preg_match('/\bGT\d/', $service), 'Dienst ohne Plan-Codes');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertGt3(str_contains($view, 'order_job_schedule_save'), 'Akte speichert den Zeitraum');
assertGt3(str_contains($view, 'name="start_date"'), 'Akte erfasst den Beginn');
assertGt3(str_contains($view, 'Eigene Frist'), 'Akte erfasst die eigene Frist');
assertGt3(str_contains($view, 'dg-form-actions'), 'Speichern steht in der Aktionszeile');
assertGt3(!preg_match('/\bGT\d/', $view), 'Akte ohne Plan-Codes');

$zeitplan = (string) file_get_contents($root . '/views/modules/auftraege-zeitplan.php');
assertGt3(!str_contains($zeitplan, 'dg-gantt'), 'Übersicht zeichnet noch kein Diagramm');
assertGt3(!str_contains($zeitplan, 'listJobs'), 'Übersicht liest noch keine Vorgänge');

$index = (string) file_get_contents($root . '/index.php');
assertGt3(str_contains($index, 'order_job_schedule_save'), 'Routing speichert den Zeitraum');
assertGt3(str_contains($index, 'OrderJobScheduleService::save'), 'Routing ruft den Zeitplandienst');

$emptyStart = OrderJobScheduleService::barFromDates('', '', '2026-12-20', 'new', '2026-12-21');
assertGt3($emptyStart['start_date'] === '', 'Leerer Beginn erfindet kein Datum');
assertGt3($emptyStart['due_date'] === '2026-12-20', 'Ohne eigene Frist gilt das Lieferdatum');
assertGt3($emptyStart['shape'] === 'marker', 'Ohne Beginn steht eine Marke');
assertGt3($emptyStart['marker_date'] === '2026-12-20', 'Marke liegt auf der Frist');
assertGt3($emptyStart['hint'] === 'Beginn nicht gesetzt', 'Hinweis Beginn nicht gesetzt');

$ownDue = OrderJobScheduleService::barFromDates('2026-12-01', '2026-12-18', '2026-12-31', 'new', '2026-12-21');
assertGt3($ownDue['due_date'] === '2026-12-18', 'Eigene Frist schlägt das Lieferdatum');
assertGt3($ownDue['shape'] === 'bar', 'Beginn und Frist ergeben einen Balken');
assertGt3($ownDue['hint'] === '', 'Balken braucht keinen Hinweis zum Beginn');

$noDate = OrderJobScheduleService::barFromDates('', '', '', 'new', '2026-12-21');
assertGt3($noDate['start_date'] === '', 'Ohne Termin bleibt der Beginn leer');
assertGt3($noDate['shape'] === 'none', 'Ohne Termin kein Balken');
assertGt3($noDate['hint'] === 'ohne Termin', 'Hinweis ohne Termin');

$overdue = OrderJobScheduleService::barFromDates('2026-12-01', '2026-12-10', '', 'in_progress', '2026-12-21');
assertGt3($overdue['overdue'] === true, 'Frist vor heute ist überfällig');
assertGt3($overdue['overdue_label'] === 'überfällig', 'Überfällig steht als Text');
$closed = OrderJobScheduleService::barFromDates('2026-12-01', '2026-12-10', '', 'done', '2026-12-21');
assertGt3($closed['overdue'] === false, 'Fertig ist nicht überfällig');

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

Database::pdo()->exec(
    'CREATE TABLE dg_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        display_name TEXT NOT NULL DEFAULT \'\',
        username TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_vouchers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        parent_voucher_id INTEGER NULL,
        document_kind TEXT NOT NULL DEFAULT \'\',
        document_status TEXT NOT NULL DEFAULT \'\',
        contact_id INTEGER NULL,
        description TEXT NOT NULL DEFAULT \'\',
        delivery_date TEXT NULL,
        invoice_number TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_jobs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        root_voucher_id INTEGER NOT NULL UNIQUE,
        contact_id INTEGER NULL,
        fulfillment_status TEXT NOT NULL DEFAULT \'new\',
        owner_user_id INTEGER NULL,
        due_date TEXT NULL,
        start_date TEXT NULL,
        title TEXT NOT NULL DEFAULT \'\',
        closed_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        kind TEXT NOT NULL,
        from_value TEXT NOT NULL DEFAULT \'\',
        to_value TEXT NOT NULL DEFAULT \'\',
        note TEXT NOT NULL DEFAULT \'\',
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec("INSERT INTO dg_users (id, display_name, username) VALUES (1, 'Prüfer', 'pruefer')");
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, document_kind, document_status, delivery_date, invoice_number)
     VALUES (10, 'work_order', 'open', '2026-12-31', 'AB-10')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, fulfillment_status, due_date, start_date, title)
     VALUES (1, 10, 'new', NULL, NULL, 'Zuschnitt')"
);

assertGt3(OrderJobRepository::scheduleReady(), 'Beginn am Kopf ist lesbar');

$read = OrderJobScheduleService::readForJob(1, '2026-12-21');
assertGt3(is_array($read), 'Vorgang ist lesbar');
assertGt3(($read['start_date'] ?? 'x') === '', 'Gelesener Beginn bleibt leer');
assertGt3(($read['due_date'] ?? '') === '2026-12-31', 'Lesen nimmt das Lieferdatum als Frist');
assertGt3(($read['shape'] ?? '') === 'marker', 'Lesen zeigt die Marke');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['gantt' => false],
];
$rejectedOff = false;
try {
    OrderJobScheduleService::save(1, '2026-12-01', '2026-12-20', 1);
} catch (InvalidArgumentException $e) {
    $rejectedOff = str_contains($e->getMessage(), 'ausgeschaltet');
}
assertGt3($rejectedOff, 'Ausgeschalteter Zeitplan speichert nicht');
$stillEmpty = OrderJobRepository::findById(1);
assertGt3(is_array($stillEmpty) && ($stillEmpty['start_date'] ?? 'x') === '', 'Abgelehntes Speichern lässt den Beginn leer');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['gantt' => true],
];
assertGt3(OrderJobScheduleService::moduleOn(), 'Zeitplan ist an');

$saved = OrderJobScheduleService::save(1, '2026-12-02', '2026-12-15', 1);
assertGt3(($saved['start_date'] ?? '') === '2026-12-02', 'Beginn wird gespeichert');
assertGt3(($saved['own_due_date'] ?? '') === '2026-12-15', 'Eigene Frist wird gespeichert');
assertGt3(($saved['due_date'] ?? '') === '2026-12-15', 'Gespeicherte Frist schlägt das Lieferdatum');
assertGt3(($saved['shape'] ?? '') === 'bar', 'Gespeicherter Zeitraum ist ein Balken');

$voucher = OrderJobRepository::findVoucher(10);
assertGt3(is_array($voucher) && ($voucher['delivery_date'] ?? '') === '2026-12-31', 'Lieferdatum bleibt');
assertGt3(is_array($voucher) && ($voucher['document_status'] ?? '') === 'open', 'Belegstatus bleibt');

$events = OrderJobRepository::listEvents(1);
assertGt3(count($events) === 1, 'Ein Ereignis nach dem Speichern');
assertGt3(($events[0]['kind'] ?? '') === 'schedule', 'Ereignisart schedule');

$history = OrderJobService::historyForJob(1);
assertGt3(($history[0]['kind_label'] ?? '') === 'Zeitplan', 'Historie nennt den Zeitplan');
assertGt3(str_contains((string) ($history[0]['to_label'] ?? ''), '02.12.2026'), 'Historie zeigt den Beginn');
assertGt3(str_contains((string) ($history[0]['to_label'] ?? ''), '15.12.2026'), 'Historie zeigt die Frist');

$cleared = OrderJobScheduleService::save(1, '', '', 1);
assertGt3(($cleared['start_date'] ?? 'x') === '', 'Geleerter Beginn bleibt leer');
assertGt3(($cleared['due_date'] ?? '') === '2026-12-31', 'Ohne eigene Frist gilt wieder das Lieferdatum');
assertGt3(($cleared['hint'] ?? '') === 'Beginn nicht gesetzt', 'Nach dem Leeren wieder der Hinweis');

$beforeReject = OrderJobRepository::findById(1);
$rejectedOrder = false;
try {
    OrderJobScheduleService::save(1, '2026-12-20', '2026-12-10', 1);
} catch (InvalidArgumentException $e) {
    $rejectedOrder = str_contains($e->getMessage(), 'nach der Frist');
}
assertGt3($rejectedOrder, 'Beginn nach der Frist wird abgelehnt');
$afterReject = OrderJobRepository::findById(1);
assertGt3(
    is_array($beforeReject) && is_array($afterReject)
        && ($afterReject['start_date'] ?? '') === ($beforeReject['start_date'] ?? '')
        && ($afterReject['due_date'] ?? '') === ($beforeReject['due_date'] ?? ''),
    'Abgelehnter Zeitraum ändert den Kopf nicht'
);

$rejectedDay = false;
try {
    OrderJobScheduleService::save(1, '2026-02-31', '', 1);
} catch (InvalidArgumentException $e) {
    $rejectedDay = str_contains($e->getMessage(), 'Beginn');
}
assertGt3($rejectedDay, 'Ungültiger Beginn wird abgelehnt');

$eventCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_events')->fetchColumn();
assertGt3($eventCount === 2, 'Ablehnung schreibt kein weiteres Ereignis');

$voucherAfter = OrderJobRepository::findVoucher(10);
assertGt3(is_array($voucherAfter) && ($voucherAfter['delivery_date'] ?? '') === '2026-12-31', 'Lieferdatum bleibt nach Ablehnung');
assertGt3(is_array($voucherAfter) && ($voucherAfter['document_status'] ?? '') === 'open', 'Belegstatus bleibt nach Ablehnung');

echo "GT3 Selftest bestanden.\n";
