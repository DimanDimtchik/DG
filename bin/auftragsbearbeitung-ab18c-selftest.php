<?php
declare(strict_types=1);

/**
 * AB18c — Linienstatus am Vorgang lesen. Ohne fremde Instanz-DB.
 * Zeigt den vorhandenen Status der Fließlinie. Ändert keine Linienregeln.
 *
 * Usage: php bin/auftragsbearbeitung-ab18c-selftest.php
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

final class App
{
    /** @var array<string, mixed> */
    public static array $config = [
        'features.rezeptur' => true,
        'timezone' => 'Europe/Berlin',
        'roles' => [
            'admin' => 'administrator',
            'employee' => 'dg_eigenmitarbeiter',
            'customer' => 'dg_kunde',
        ],
    ];

    public static function config(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return self::$config;
        }

        return self::$config[$key] ?? $default;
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

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function assertAb18c(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

date_default_timezone_set('Europe/Berlin');

$statusService = (string) file_get_contents($root . '/src/Recipe/ProductionLineStatusService.php');
assertAb18c(str_contains($statusService, 'function evaluate'), 'Linienstatus wird gelesen');
$evalFn = '';
if (preg_match('/function evaluate\(.*?\n    \}/s', $statusService, $match) === 1) {
    $evalFn = $match[0];
}
assertAb18c($evalFn !== '', 'Lesemethode des Linienstatus ist auffindbar');
assertAb18c(!preg_match('/\b(INSERT INTO|UPDATE |DELETE FROM)\b/', $evalFn), 'Linienstatus lesen schreibt nicht');
assertAb18c(str_contains($statusService, 'function lineStatusLabel'), 'Linienregeln bleiben in der Fließlinie');

$service = (string) file_get_contents($root . '/src/Order/OrderJobProductionService.php');
assertAb18c(!preg_match('/\b(INSERT INTO|UPDATE |DELETE FROM)\b/', $service), 'Fertigungsdienst schreibt nicht');
assertAb18c(str_contains($service, 'ProductionLineStatusService::evaluate'), 'Dienst liest den vorhandenen Linienstatus');
assertAb18c(!str_contains($service, 'ProductionLineStore::saveLine'), 'Dienst speichert keine Linie');
assertAb18c(!str_contains($service, 'ProductionLineStore::saveStations'), 'Dienst speichert keine Station');
assertAb18c(!str_contains($service, 'ProductionLineStore::saveBuffers'), 'Dienst speichert keinen Puffer');
assertAb18c(!str_contains($service, 'ProductionLineStore::setBufferCurrentQty'), 'Dienst schreibt keinen Pufferstand');
assertAb18c(!str_contains($service, 'evaluateFromState'), 'Dienst rechnet die Linienregeln nicht selbst');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb18c(str_contains($view, 'OrderJobProductionService::linesVisible'), 'Akte zeigt die Linie nur bei Fertigung und lesbarer Fließlinie');
assertAb18c(str_contains($view, 'Linienstatus'), 'Akte hat den Abschnitt Linienstatus');
assertAb18c(str_contains($view, 'Die Fließlinie bleibt die Quelle'), 'Akte nennt die Fließlinie als Quelle');
assertAb18c(str_contains($view, 'Linie öffnen'), 'Akte öffnet die bestehende Fließlinie');
assertAb18c(str_contains($view, 'dg-button'), 'Linie öffnen ist ein Katalog-Button');
assertAb18c(str_contains($view, 'dg-badge'), 'Linienstatus nutzt das Katalog-Badge');
assertAb18c(!str_contains($view, 'production_line_save'), 'Akte speichert keine Linie');
assertAb18c(!str_contains($view, 'buffer_current'), 'Akte setzt keinen Pufferstand');
assertAb18c(!preg_match('/\bAB\d/', $view), 'Akte ohne Plan-Codes');

$index = (string) file_get_contents($root . '/index.php');
assertAb18c(!str_contains($index, 'order_job_line'), 'Akte speichert keine eigene Linienzeile');

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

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
    'CREATE TABLE dg_voucher_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        voucher_id INTEGER NOT NULL,
        article_id INTEGER NOT NULL DEFAULT 0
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
    'CREATE TABLE dg_order_job_material (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        article_id INTEGER NOT NULL DEFAULT 0
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_recipes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_recipe_bom (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        recipe_id INTEGER NOT NULL,
        article_id INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_recipe_routing (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        recipe_id INTEGER NOT NULL,
        step_order INTEGER NOT NULL DEFAULT 0,
        work_center_id INTEGER NOT NULL,
        label TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_work_centers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL DEFAULT \'\',
        is_active INTEGER NOT NULL DEFAULT 1
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_machine_capacity_profiles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        work_center_id INTEGER NOT NULL,
        recipe_id INTEGER NULL,
        input_article_id INTEGER NULL,
        output_article_id INTEGER NULL,
        output_qty_per_hour REAL NOT NULL DEFAULT 0,
        unit TEXT NOT NULL DEFAULT \'\',
        is_active INTEGER NOT NULL DEFAULT 1,
        valid_from TEXT NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_machine_booking_windows (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        work_center_id INTEGER NOT NULL,
        booking_type TEXT NOT NULL DEFAULT \'production\',
        recipe_id INTEGER NULL,
        title TEXT NOT NULL DEFAULT \'\',
        starts_at TEXT NOT NULL,
        ends_at TEXT NOT NULL,
        booking_status TEXT NOT NULL DEFAULT \'planned\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_production_lines (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL DEFAULT \'\',
        code TEXT NOT NULL DEFAULT \'\',
        recipe_id INTEGER NULL,
        is_active INTEGER NOT NULL DEFAULT 1,
        notes TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_production_line_stations (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        line_id INTEGER NOT NULL,
        work_center_id INTEGER NOT NULL,
        station_order INTEGER NOT NULL,
        label TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_production_line_buffers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        line_id INTEGER NOT NULL,
        after_station_id INTEGER NOT NULL,
        capacity_qty REAL NOT NULL DEFAULT 0,
        min_qty REAL NOT NULL DEFAULT 0,
        unit TEXT NOT NULL DEFAULT \'Stk\',
        current_qty REAL NOT NULL DEFAULT 0
    )'
);

Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, parent_voucher_id, document_kind, document_status, invoice_number)
     VALUES
        (101, NULL, 'work_order', 'sent', 'AU-18'),
        (102, NULL, 'work_order', 'sent', 'AU-19')"
);
Database::pdo()->exec(
    "INSERT INTO dg_voucher_items (voucher_id, article_id) VALUES (101, 5), (102, 9)"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, title) VALUES
        (11, 101, 'Auftrag Eins'),
        (12, 102, 'Auftrag Zwei')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_material (job_id, article_id) VALUES (11, 6)"
);
Database::pdo()->exec(
    "INSERT INTO dg_recipes (id, title) VALUES (20, 'Rezept A'), (21, 'Rezept B'), (22, 'Rezept Material')"
);
Database::pdo()->exec(
    "INSERT INTO dg_recipe_bom (recipe_id, article_id) VALUES (20, 5), (21, 9)"
);
Database::pdo()->exec(
    "INSERT INTO dg_work_centers (id, name, is_active) VALUES (3, 'Platz Drei', 1), (4, 'Platz Vier', 1), (8, 'Platz Acht', 1)"
);
Database::pdo()->exec(
    "INSERT INTO dg_recipe_routing (recipe_id, step_order, work_center_id, label)
     VALUES (20, 1, 3, 'Schritt A'), (21, 1, 8, 'Schritt B')"
);
Database::pdo()->exec(
    "INSERT INTO dg_machine_capacity_profiles
        (work_center_id, recipe_id, input_article_id, output_article_id, is_active)
     VALUES (4, 22, 6, NULL, 1)"
);
Database::pdo()->exec(
    "INSERT INTO dg_production_lines (id, name, recipe_id, is_active) VALUES
        (31, 'Linie A', 20, 1),
        (32, 'Linie B', 21, 1),
        (33, 'Linie Station', NULL, 1),
        (34, 'Linie Alt', 20, 0)"
);
Database::pdo()->exec(
    "INSERT INTO dg_production_line_stations (id, line_id, work_center_id, station_order, label) VALUES
        (41, 31, 3, 1, 'Station A1'),
        (42, 31, 4, 2, 'Station A2'),
        (43, 32, 8, 1, 'Station B1'),
        (44, 33, 4, 1, 'Station S1'),
        (45, 34, 3, 1, 'Station Alt')"
);
Database::pdo()->exec(
    "INSERT INTO dg_production_line_buffers
        (id, line_id, after_station_id, capacity_qty, min_qty, unit, current_qty)
     VALUES (51, 31, 41, 10, 1, 'Stk', 10)"
);

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'production' => false,
        'stats' => false,
        'dispatch' => false,
        'time_material' => false,
        'equipment' => false,
        'checklist' => false,
        'milestones' => false,
    ],
];
assertAb18c(OrderJobProductionService::moduleOn() === false, 'Baustein aus blendet die Fertigung');
assertAb18c(OrderJobProductionService::linesVisible() === false, 'Baustein aus blendet die Linie');
assertAb18c(OrderJobProductionService::listLinesForJob(11) === [], 'Baustein aus liefert keinen Linienstatus');

SettingsStore::$stored['order_fulfillment']['modules']['production'] = true;
assertAb18c(OrderJobProductionService::moduleOn() === true, 'Baustein Fertigung ist an');
assertAb18c(OrderJobProductionService::linesVisible() === true, 'Fertigung und lesbare Fließlinie zeigen den Status');

App::$config['features.rezeptur'] = false;
assertAb18c(OrderJobProductionService::linesVisible() === false, 'Rezeptur aus blendet die Linie');
assertAb18c(OrderJobProductionService::listLinesForJob(11) === [], 'Ohne Rezeptur kein Linienstatus');
App::$config['features.rezeptur'] = true;

$direct = ProductionLineStatusService::evaluate(31, []);
assertAb18c(is_array($direct), 'Fließlinie liefert den Status der Linie A');
$expectedLabel = ProductionLineStatusService::lineStatusLabel((string) ($direct['line_status'] ?? ''));
assertAb18c($expectedLabel === 'Linie ungleichmäßig (Stau oder Wartezeit)', 'Voller Puffer bleibt die bestehende Linienregel');

$lines = OrderJobProductionService::listLinesForJob(11);
$lineIds = array_map(static fn (array $row): int => (int) $row['id'], $lines);
sort($lineIds);
assertAb18c($lineIds === [31, 33, 34], 'Vorgang zeigt die Linien seiner Artikel');
$byId = [];
foreach ($lines as $row) {
    $byId[(int) $row['id']] = $row;
}
assertAb18c(($byId[31]['name'] ?? '') === 'Linie A', 'Linie zeigt den Namen');
assertAb18c(($byId[31]['relation_label'] ?? '') === 'Rezept und Arbeitsplatz', 'Linie A hängt am Rezept und am Arbeitsplatz');
assertAb18c(($byId[31]['status_label'] ?? '') === $expectedLabel, 'Akte übernimmt den Status der Fließlinie');
assertAb18c(($byId[31]['status_code'] ?? '') === (string) ($direct['line_status'] ?? ''), 'Akte übernimmt den Statuscode der Fließlinie');
assertAb18c(($byId[33]['relation_label'] ?? '') === 'Arbeitsplatz', 'Linie ohne Rezept hängt am Arbeitsplatz der Materialzeile');
assertAb18c(($byId[34]['active_label'] ?? '') === 'nicht aktiv', 'Abgeschaltete Linie bleibt lesbar');
assertAb18c(!in_array(32, $lineIds, true), 'Linie eines anderen Artikels erscheint nicht');

$other = OrderJobProductionService::listLinesForJob(12);
assertAb18c(count($other) === 1 && (int) ($other[0]['id'] ?? 0) === 32, 'Anderer Vorgang zeigt nur seine Linie');

$maintStart = date('Y-m-d H:i:s', time() - 3600);
$maintEnd = date('Y-m-d H:i:s', time() + 3600);
$maintStmt = Database::pdo()->prepare(
    'INSERT INTO dg_machine_booking_windows
        (work_center_id, booking_type, title, starts_at, ends_at, booking_status)
     VALUES (3, \'maintenance\', \'Wartung Platz Drei\', :start, :end, \'planned\')'
);
$maintStmt->execute(['start' => $maintStart, 'end' => $maintEnd]);
$downMerged = ProductionLineStationDownGate::mergeIntoEvaluateOptions(
    ProductionLineStore::getLineWithStations(31)['stations'] ?? [],
    []
);
$downEval = ProductionLineStatusService::evaluate(31, $downMerged['options'] ?? []);
$downLabel = ProductionLineStatusService::lineStatusLabel((string) ($downEval['line_status'] ?? ''));
$afterDown = OrderJobProductionService::listLinesForJob(11);
$afterDownById = [];
foreach ($afterDown as $row) {
    $afterDownById[(int) $row['id']] = $row;
}
assertAb18c(($afterDownById[31]['status_label'] ?? '') === $downLabel, 'Offene Wartung folgt dem Status der Fließlinie');
assertAb18c($downLabel !== $expectedLabel, 'Wartung ändert den gelesenen Linienstatus');
Database::pdo()->exec('DELETE FROM dg_machine_booking_windows');

$beforeQty = (string) Database::pdo()->query('SELECT current_qty FROM dg_production_line_buffers WHERE id = 51')->fetchColumn();
$beforeLines = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_production_lines')->fetchColumn();
OrderJobProductionService::listLinesForJob(11);
$afterQty = (string) Database::pdo()->query('SELECT current_qty FROM dg_production_line_buffers WHERE id = 51')->fetchColumn();
$afterLines = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_production_lines')->fetchColumn();
assertAb18c($afterQty === $beforeQty, 'Lesen schreibt den Puffer nicht um');
assertAb18c($afterLines === $beforeLines, 'Lesen legt keine Linie an');

$jobStatus = (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 11')->fetchColumn();
assertAb18c($jobStatus === 'new', 'Lesen ändert den Bearbeitungsstand nicht');
$docStatus = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 101')->fetchColumn();
assertAb18c($docStatus === 'sent', 'Lesen ändert den Belegstatus nicht');

$orderJobFile = [
    'id' => 11,
    'number' => 'AU-18',
    'title' => 'Auftrag Eins',
    'customer' => 'Kunde Eins',
    'owner' => '',
    'fulfillment_status' => 'new',
    'status_label' => 'Neu',
    'contact_id' => 0,
    'due_date' => '2026-12-21',
    'chain' => [],
    'history' => [],
    'next_statuses' => [],
];
$orderJobCanOpenVoucher = false;
$orderJobCanOpenContact = false;
$flash = null;
$dbConnected = true;
$user = null;
ob_start();
require $root . '/views/modules/auftrag.php';
$html = (string) ob_get_clean();
assertAb18c(str_contains($html, 'Linienstatus'), 'Gerenderte Akte zeigt den Linienstatus');
assertAb18c(str_contains($html, 'Linie A'), 'Gerenderte Akte zeigt den Liniennamen');
assertAb18c(str_contains($html, 'Linie ungleichmäßig (Stau oder Wartezeit)'), 'Gerenderte Akte zeigt den Status der Fließlinie');
assertAb18c(str_contains($html, 'Linie Station'), 'Gerenderte Akte zeigt die Linie über den Arbeitsplatz');
assertAb18c(str_contains($html, 'Linie Alt'), 'Gerenderte Akte zeigt die abgeschaltete Linie');
assertAb18c(!str_contains($html, 'Linie B'), 'Gerenderte Akte zeigt die fremde Linie nicht');
assertAb18c(!str_contains($html, 'production_line_save'), 'Gerenderte Akte hat kein Linienformular');
assertAb18c(!str_contains($html, 'AB18'), 'Gerenderte Akte ohne Plan-Code');

SettingsStore::$stored['order_fulfillment']['modules']['production'] = false;
ob_start();
require $root . '/views/modules/auftrag.php';
$htmlOff = (string) ob_get_clean();
assertAb18c(!str_contains($htmlOff, 'Linienstatus'), 'Baustein aus blendet den Abschnitt Linienstatus');
assertAb18c(!str_contains($htmlOff, 'Linie A'), 'Baustein aus blendet die Linie');

echo "AB18c Selftest bestanden.\n";
exit(0);
