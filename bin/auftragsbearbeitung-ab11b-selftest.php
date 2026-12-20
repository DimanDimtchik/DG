<?php
declare(strict_types=1);

/**
 * AB11b — Stunden am Vorgang. Ohne fremde Instanz-DB.
 * Stempeluhr bleibt unverändert. Bewertung steht nicht in der Stundenzeile.
 *
 * Usage: php bin/auftragsbearbeitung-ab11b-selftest.php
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
if (!function_exists('dg_instance_path')) {
    function dg_instance_path(string $rel = ''): string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');

        return $rel === '' ? DG_INSTANCE_ROOT : DG_INSTANCE_ROOT . '/' . $rel;
    }
}
require $root . '/src/autoload.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function assertAb11b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$migrationName = '177_order_job_time.sql';
$path = $root . '/database/migrations/' . $migrationName;
assertAb11b(is_file($path), $migrationName . ' ist vorhanden');
assertAb11b(is_file($root . '/database/migrations/176_order_jobs.sql'), 'Vorgänger 176 ist vorhanden');

$files = glob($root . '/database/migrations/*.sql') ?: [];
assertAb11b(
    count(array_filter($files, static fn (string $file): bool => str_starts_with(basename($file), '177_'))) === 1,
    'genau eine Migration 177'
);

$sql = (string) file_get_contents($path);
assertAb11b(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_order_job_time'), 'Tabelle dg_order_job_time');
foreach (['job_id', 'contact_id', 'work_date', 'minutes', 'note', 'time_clock_event_id', 'created_at', 'created_by'] as $column) {
    assertAb11b(str_contains($sql, $column), 'Stundenspalte ' . $column);
}
assertAb11b(!str_contains($sql, 'labor_rate'), 'Stundenzeile speichert keinen Satz');
assertAb11b(!str_contains($sql, 'labor_cost'), 'Stundenzeile speichert keine Personalkosten');
assertAb11b(!preg_match('/\bINSERT\b/i', $sql), 'kein Backfill');
assertAb11b(!str_contains($sql, 'dg_time_clock_events') || str_contains($sql, 'REFERENCES dg_time_clock_events'), 'Stempel nur als optionaler Bezug');
assertAb11b(!preg_match('/\b(UPDATE|DELETE FROM|ALTER TABLE)\s+dg_time_clock/i', $sql), 'Migration ändert die Stempeluhr nicht');
assertAb11b(str_contains($sql, 'ON DELETE RESTRICT'), 'Stunden bleiben am Kopf');
assertAb11b(!str_contains($sql, 'dg_order_job_material'), 'keine Materialtabelle');

$runner = (string) file_get_contents($root . '/src/Database/MigrationRunner.php');
assertAb11b(substr_count($runner, $migrationName) >= 2, 'MigrationRunner kennt 177 in Heuristik und bekannten IDs');
assertAb11b(str_contains($runner, "tableExists(\$pdo, 'dg_order_job_time')"), 'Heuristik prüft dg_order_job_time');

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertAb11b(str_contains($autoload, 'OrderJobTimeService'), 'Autoload kennt den Stundendienst');

$clock = (string) file_get_contents($root . '/src/TimeTracking/TimeClockService.php');
$clockRepo = (string) file_get_contents($root . '/src/TimeTracking/TimeClockRepository.php');
assertAb11b(!str_contains($clock, 'dg_order_job_time') && !str_contains($clock, 'order_job'), 'Stempeldienst bleibt ohne Auftragsbezug');
assertAb11b(!str_contains($clockRepo, 'dg_order_job_time'), 'Stempelablage bleibt ohne Auftragsbezug');

assertAb11b(OrderJobTimeService::normalizeMinutes('90') === 90, 'Minuten werden als ganze Zahl gelesen');
$badMinutes = false;
try {
    OrderJobTimeService::normalizeMinutes('1,5');
} catch (InvalidArgumentException) {
    $badMinutes = true;
}
assertAb11b($badMinutes, 'Kommazahl wird nicht als Minuten gelesen');

assertAb11b(OrderJobTimeService::laborLabel(90, '') === 'nicht erfasst', 'Leerer Satz lässt Personalkosten nicht erfasst');
assertAb11b(OrderJobTimeService::laborLabel(90, '0.00') === 'nicht erfasst', 'Satz 0 lässt Personalkosten nicht erfasst');
assertAb11b(OrderJobTimeService::laborLabel(0, '40.00') === 'nicht erfasst', 'Ohne Stunden bleiben Personalkosten nicht erfasst');
assertAb11b(OrderJobTimeService::laborLabel(90, '40.00') === '60,00 €', 'Satz bewertet die Stunden');
assertAb11b(OrderJobTimeService::hoursLabel(90) === '1,50 Stunden', 'Dauer erscheint in Stunden');

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

Database::pdo()->exec(
    'CREATE TABLE dg_contacts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        company_name TEXT NOT NULL DEFAULT \'\',
        display_name TEXT NOT NULL DEFAULT \'\',
        first_name TEXT NOT NULL DEFAULT \'\',
        last_name TEXT NOT NULL DEFAULT \'\',
        contact_role TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL DEFAULT \'\',
        display_name TEXT NOT NULL DEFAULT \'\'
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
        title TEXT NOT NULL DEFAULT \'\',
        closed_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_time_clock_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        contact_id INTEGER NOT NULL,
        event_type TEXT NOT NULL,
        occurred_at TEXT NOT NULL,
        source TEXT NOT NULL DEFAULT \'web\',
        note TEXT NULL,
        created_by INTEGER NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_time (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        contact_id INTEGER NOT NULL,
        work_date TEXT NOT NULL,
        minutes INTEGER NOT NULL,
        note TEXT NOT NULL DEFAULT \'\',
        time_clock_event_id INTEGER NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);

Database::pdo()->exec(
    "INSERT INTO dg_contacts (id, display_name, contact_role) VALUES
        (5, 'Anna Werk', 'mitarbeiter'),
        (6, 'Bernd Lager', 'dg_eigenmitarbeiter'),
        (11, 'Kunde Nord', 'kunde')"
);
Database::pdo()->exec("INSERT INTO dg_users (id, username, display_name) VALUES (7, 'anna', 'Anna Büro')");
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, document_kind, document_status, contact_id, description, delivery_date, invoice_number)
     VALUES (100, 'work_order', 'sent', 11, 'Montage Nord', '2026-12-18', 'AU-100')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, title)
     VALUES (1, 100, 11, 'in_progress', '')"
);
Database::pdo()->exec(
    "INSERT INTO dg_time_clock_events (id, contact_id, event_type, occurred_at, source, note)
     VALUES (40, 5, 'in', '2026-12-18 08:00:00', 'web', 'Kommen')"
);

$stampBefore = Database::pdo()->query('SELECT id, contact_id, event_type, occurred_at, note FROM dg_time_clock_events WHERE id = 40')->fetch(PDO::FETCH_ASSOC);
$statusBefore = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 100')->fetchColumn();

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['time_material' => false],
    'labor_rate' => '',
];
assertAb11b(OrderJobTimeService::moduleOn() === false, 'Ohne Baustein bleiben die Stunden aus');
$blocked = false;
try {
    OrderJobTimeService::add(1, [
        'contact_id' => 5,
        'work_date' => '2026-12-18',
        'minutes' => '90',
    ], 7);
} catch (InvalidArgumentException $e) {
    $blocked = str_contains($e->getMessage(), 'ausgeschaltet');
}
assertAb11b($blocked, 'Ausgeschalteter Baustein speichert keine Stunden');
assertAb11b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_time')->fetchColumn() === 0, 'Ohne Baustein bleibt die Tabelle leer');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['time_material' => true],
    'labor_rate' => '',
];
assertAb11b(OrderJobTimeService::moduleOn() === true, 'Baustein Zeit und Material schaltet die Stunden ein');

$customerRejected = false;
try {
    OrderJobTimeService::add(1, [
        'contact_id' => 11,
        'work_date' => '2026-12-18',
        'minutes' => '30',
    ], 7);
} catch (InvalidArgumentException $e) {
    $customerRejected = str_contains($e->getMessage(), 'Zeiterfassung');
}
assertAb11b($customerRejected, 'Kundenkontakt ist keine Person der Zeiterfassung');

$rowId = OrderJobTimeService::add(1, [
    'contact_id' => 5,
    'work_date' => '2026-12-18',
    'minutes' => '90',
    'note' => 'Montage',
    'time_clock_event_id' => 40,
], 7);
assertAb11b($rowId > 0, 'Stundenzeile wird angelegt');

$wrongStamp = false;
try {
    OrderJobTimeService::add(1, [
        'contact_id' => 6,
        'work_date' => '2026-12-18',
        'minutes' => '15',
        'time_clock_event_id' => 40,
    ], 7);
} catch (InvalidArgumentException $e) {
    $wrongStamp = str_contains($e->getMessage(), 'Person');
}
assertAb11b($wrongStamp, 'Stempel einer anderen Person wird abgelehnt');

OrderJobTimeService::add(1, [
    'contact_id' => 6,
    'work_date' => '2026-12-19',
    'minutes' => '30',
    'note' => '',
], 7);

$rows = OrderJobTimeService::listForJob(1);
assertAb11b(count($rows) === 2, 'Beide Stundenzeilen sind lesbar');
assertAb11b(($rows[0]['person'] ?? '') === 'Anna Werk', 'Erste Zeile zeigt die Person');
assertAb11b((int) ($rows[0]['minutes'] ?? 0) === 90, 'Erste Zeile hält die Minuten');
assertAb11b((int) ($rows[0]['time_clock_event_id'] ?? 0) === 40, 'Optionaler Stempelbezug bleibt lesbar');
assertAb11b((int) ($rows[1]['time_clock_event_id'] ?? 0) === 0, 'Ohne Bezug bleibt der Stempel leer');
assertAb11b(OrderJobTimeService::totalMinutes(1) === 120, 'Mannstunden sind die Summe der Minuten');
assertAb11b(OrderJobTimeService::laborLabel(OrderJobTimeService::totalMinutes(1)) === 'nicht erfasst', 'Leerer Satz zeigt Personalkosten nicht erfasst');

$columns = Database::pdo()->query('PRAGMA table_info(dg_order_job_time)')->fetchAll(PDO::FETCH_ASSOC);
$columnNames = array_map(static fn (array $col): string => (string) ($col['name'] ?? ''), $columns);
assertAb11b(!in_array('labor_rate', $columnNames, true) && !in_array('amount', $columnNames, true), 'Gespeicherte Zeile hat keine Bewertung');

$stampAfter = Database::pdo()->query('SELECT id, contact_id, event_type, occurred_at, note FROM dg_time_clock_events WHERE id = 40')->fetch(PDO::FETCH_ASSOC);
assertAb11b($stampAfter === $stampBefore, 'Zuordnung lässt den Stempel unverändert');
assertAb11b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_time_clock_events')->fetchColumn() === 1, 'Zuordnung legt keinen Stempel an');

$statusAfter = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 100')->fetchColumn();
assertAb11b($statusAfter === $statusBefore && $statusAfter === 'sent', 'Stunden ändern den Belegstatus nicht');
$jobStatus = (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 1')->fetchColumn();
assertAb11b($jobStatus === 'in_progress', 'Stunden ändern den Bearbeitungsstand nicht');

$staff = OrderJobTimeService::staffOptions();
$staffIds = array_map(static fn (array $row): int => (int) $row['id'], $staff);
assertAb11b(in_array(5, $staffIds, true) && in_array(6, $staffIds, true), 'Mitarbeiter stehen zur Auswahl');
assertAb11b(!in_array(11, $staffIds, true), 'Kunde steht nicht in der Personenliste');

SettingsStore::$stored['order_fulfillment']['labor_rate'] = '40.00';
assertAb11b(OrderJobTimeService::laborLabel(OrderJobTimeService::totalMinutes(1)) === '80,00 €', 'Gesetzter Satz bewertet die Summe');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb11b(str_contains($view, 'OrderJobTimeService::moduleOn'), 'Akte fragt den Baustein Zeit und Material');
assertAb11b(str_contains($view, 'name="order_job_time_save"'), 'Akte sendet die Stunden');
assertAb11b(str_contains($view, 'name="minutes"'), 'Akte erfasst Minuten');
assertAb11b(str_contains($view, 'name="contact_id"'), 'Akte wählt die Person');
assertAb11b(str_contains($view, 'name="work_date"'), 'Akte erfasst das Datum');
assertAb11b(str_contains($view, 'class="dg-form"'), 'Stundenformular nutzt dg-form');
assertAb11b(str_contains($view, 'dg-form-actions'), 'Speichern steht in dg-form-actions');
assertAb11b(str_contains($view, 'dg-panel'), 'Stunden stehen in dg-panel');
assertAb11b(str_contains($view, 'Stempeluhr bleibt unverändert'), 'Hinweis: Stempeluhr bleibt');
assertAb11b(str_contains($view, 'Personalkosten'), 'Akte zeigt die Personalkostenzeile');
assertAb11b(str_contains($view, 'nicht erfasst') || str_contains($view, 'NOT_RECORDED'), 'Akte kennt nicht erfasst');
assertAb11b(!str_contains($view, 'name="labor_rate"'), 'Akte speichert den Satz nicht an der Zeile');
assertAb11b(!str_contains($view, 'name="document_status"'), 'Akte ändert den Belegstatus nicht');
assertAb11b(!preg_match('/\bAB\d/', $view), 'Akte ohne Plan-Codes');
assertAb11b(!str_contains($view, 'payroll_'), 'Akte ohne interne Satzschlüssel');

$index = (string) file_get_contents($root . '/index.php');
assertAb11b(str_contains($index, 'order_job_time_save'), 'Routing speichert die Stunden');
assertAb11b(str_contains($index, 'OrderJobTimeService::add'), 'Routing ruft den Stundendienst');

$orderJobFile = OrderJobService::fileById(1);
$orderJobCanOpenVoucher = false;
$orderJobCanOpenContact = false;
$flash = null;
$dbConnected = true;
$user = null;
SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['time_material' => true, 'stats' => false],
    'labor_rate' => '',
];
ob_start();
require $root . '/views/modules/auftrag.php';
$html = (string) ob_get_clean();
assertAb11b(str_contains($html, 'Stunden'), 'Gerenderte Akte zeigt die Stunden');
assertAb11b(str_contains($html, 'Anna Werk'), 'Gerenderte Akte zeigt die Person');
assertAb11b(str_contains($html, '90 Min.'), 'Gerenderte Akte zeigt die Minuten');
assertAb11b(str_contains($html, '2,00 Stunden'), 'Gerenderte Akte zeigt die Summe');
assertAb11b(str_contains($html, 'nicht erfasst'), 'Gerenderte Akte zeigt Personalkosten nicht erfasst');
assertAb11b(str_contains($html, 'name="order_job_time_save"'), 'Gerenderte Akte kann Stunden speichern');
assertAb11b(str_contains($html, 'dg-form-actions'), 'Gerenderte Stunden stehen in dg-form-actions');
assertAb11b(!str_contains($html, '80,00 €'), 'Leerer Satz zeigt keinen Personalbetrag');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['time_material' => false],
    'labor_rate' => '40.00',
];
ob_start();
require $root . '/views/modules/auftrag.php';
$offHtml = (string) ob_get_clean();
assertAb11b(!str_contains($offHtml, 'name="order_job_time_save"'), 'Ausgeschalteter Baustein blendet die Stundenmaske aus');
assertAb11b(!str_contains($offHtml, 'Anna Werk'), 'Ausgeschalteter Baustein blendet die Stundenzeilen aus');
assertAb11b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_time')->fetchColumn() === 2, 'Ausblenden löscht die Stunden nicht');

echo "AB11b Selftest bestanden.\n";
