<?php
declare(strict_types=1);

/**
 * AB18b — Rezeptur-Snapshot am Vorgang lesen. Ohne fremde Instanz-DB.
 * Zeigt den vorhandenen Snapshot. Legt keinen Snapshot an.
 *
 * Usage: php bin/auftragsbearbeitung-ab18b-selftest.php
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

function assertAb18b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

date_default_timezone_set('Europe/Berlin');

$repo = (string) file_get_contents($root . '/src/Recipe/RecipeSnapshotRepository.php');
assertAb18b(str_contains($repo, 'function listForRecipe'), 'Snapshot wird gelesen');
$listFn = '';
if (preg_match('/function listForRecipe\(.*?\n    \}/s', $repo, $match) === 1) {
    $listFn = $match[0];
}
assertAb18b($listFn !== '', 'Lesemethode des Snapshots ist auffindbar');
assertAb18b(!preg_match('/\b(INSERT INTO|UPDATE |DELETE FROM)\b/', $listFn), 'Snapshot lesen schreibt nicht');
assertAb18b(str_contains($repo, 'function create'), 'Anlegen bleibt in der Rezeptur');

$service = (string) file_get_contents($root . '/src/Order/OrderJobProductionService.php');
assertAb18b(!preg_match('/\b(INSERT INTO|UPDATE |DELETE FROM)\b/', $service), 'Fertigungsdienst schreibt nicht');
assertAb18b(str_contains($service, 'RecipeSnapshotRepository::listForRecipe'), 'Dienst liest den vorhandenen Snapshot');
assertAb18b(!str_contains($service, 'RecipeSnapshotRepository::create'), 'Dienst legt keinen Snapshot an');
assertAb18b(!str_contains($service, 'ProductionLineStore::saveLine'), 'Dienst speichert keine Linie');
assertAb18b(!str_contains($service, 'ProductionLineStore::setBufferCurrentQty'), 'Dienst schreibt keinen Puffer');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb18b(str_contains($view, 'OrderJobProductionService::snapshotsVisible'), 'Akte zeigt den Snapshot nur bei Fertigung und lesbarer Rezeptur');
assertAb18b(str_contains($view, 'Rezeptur-Snapshot'), 'Akte hat den Abschnitt Rezeptur-Snapshot');
assertAb18b(str_contains($view, 'Die Rezeptur bleibt die Quelle'), 'Akte nennt die Rezeptur als Quelle');
assertAb18b(str_contains($view, 'Rezept öffnen'), 'Akte öffnet das bestehende Rezept');
assertAb18b(str_contains($view, 'dg-button'), 'Rezept öffnen ist ein Katalog-Button');
assertAb18b(!str_contains($view, 'recipe_run_snapshot'), 'Akte legt keinen Snapshot an');
assertAb18b(!str_contains($view, 'recipe_save'), 'Akte speichert kein Rezept');
assertAb18b(!preg_match('/\bAB\d/', $view), 'Akte ohne Plan-Codes');

$index = (string) file_get_contents($root . '/index.php');
assertAb18b(!str_contains($index, 'order_job_recipe_snapshot'), 'Akte speichert keine eigene Snapshot-Zeile');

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
    'CREATE TABLE dg_machine_capacity_profiles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        work_center_id INTEGER NOT NULL,
        recipe_id INTEGER NULL,
        input_article_id INTEGER NULL,
        output_article_id INTEGER NULL,
        is_active INTEGER NOT NULL DEFAULT 1,
        valid_from TEXT NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_recipe_run_snapshots (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        recipe_id INTEGER NOT NULL,
        kind TEXT NOT NULL DEFAULT \'save\',
        inputs_json TEXT NOT NULL DEFAULT \'{}\',
        result_json TEXT NOT NULL DEFAULT \'{}\',
        created_by INTEGER NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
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
    "INSERT INTO dg_machine_capacity_profiles
        (work_center_id, recipe_id, input_article_id, output_article_id, is_active)
     VALUES (3, 22, 6, NULL, 1)"
);
Database::pdo()->exec(
    "INSERT INTO dg_recipe_run_snapshots (id, recipe_id, kind, inputs_json, result_json, created_at)
     VALUES
        (41, 20, 'save', '{}', '{\"self_cost\":12.5,\"vk\":18}', '2026-12-20 09:15:00'),
        (42, 20, 'run', '{}', '{\"self_cost\":12.5,\"vk\":18}', '2026-12-21 08:00:00'),
        (43, 21, 'save', '{}', '{\"self_cost\":4,\"vk\":7}', '2026-12-21 10:00:00'),
        (44, 22, 'save', '{}', '{\"self_cost\":3,\"vk\":5}', '2026-12-19 16:30:00')"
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
assertAb18b(OrderJobProductionService::moduleOn() === false, 'Baustein aus blendet die Fertigung');
assertAb18b(OrderJobProductionService::snapshotsVisible() === false, 'Baustein aus blendet den Snapshot');
assertAb18b(OrderJobProductionService::listSnapshotsForJob(11) === [], 'Baustein aus liefert keinen Snapshot');

SettingsStore::$stored['order_fulfillment']['modules']['production'] = true;
assertAb18b(OrderJobProductionService::moduleOn() === true, 'Baustein Fertigung ist an');
assertAb18b(OrderJobProductionService::snapshotsVisible() === true, 'Fertigung und lesbare Rezeptur zeigen den Snapshot');

App::$config['features.rezeptur'] = false;
assertAb18b(OrderJobProductionService::snapshotsVisible() === false, 'Rezeptur aus blendet den Snapshot');
assertAb18b(OrderJobProductionService::listSnapshotsForJob(11) === [], 'Ohne Rezeptur kein Snapshot');
App::$config['features.rezeptur'] = true;

$snapshots = OrderJobProductionService::listSnapshotsForJob(11);
$snapshotIds = array_map(static fn (array $row): int => (int) $row['id'], $snapshots);
assertAb18b($snapshotIds === [42, 41, 44], 'Vorgang zeigt die Snapshots seiner Rezepte');
assertAb18b(($snapshots[0]['recipe_title'] ?? '') === 'Rezept A', 'Snapshot zeigt den Rezeptnamen');
assertAb18b(($snapshots[0]['kind_label'] ?? '') === 'Lauf', 'Lauf bleibt lesbar');
assertAb18b(($snapshots[1]['kind_label'] ?? '') === 'Speichern', 'Speichern bleibt lesbar');
assertAb18b(($snapshots[0]['when_label'] ?? '') === '21.12.2026 08:00', 'Zeitpunkt steht im bestehenden Datumsformat');
assertAb18b(($snapshots[2]['recipe_title'] ?? '') === 'Rezept Material', 'Materialartikel findet den Snapshot über das Profil');
assertAb18b(!in_array(43, $snapshotIds, true), 'Snapshot eines anderen Artikels erscheint nicht');
assertAb18b(!array_key_exists('self_cost', $snapshots[0]), 'Akte zeigt den Bezug, nicht die Kalkulationszahl');

$other = OrderJobProductionService::listSnapshotsForJob(12);
assertAb18b(count($other) === 1 && (int) ($other[0]['id'] ?? 0) === 43, 'Anderer Vorgang zeigt nur seinen Snapshot');

$beforeCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_recipe_run_snapshots')->fetchColumn();
$beforeJson = (string) Database::pdo()->query('SELECT result_json FROM dg_recipe_run_snapshots WHERE id = 42')->fetchColumn();
OrderJobProductionService::listSnapshotsForJob(11);
$afterCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_recipe_run_snapshots')->fetchColumn();
$afterJson = (string) Database::pdo()->query('SELECT result_json FROM dg_recipe_run_snapshots WHERE id = 42')->fetchColumn();
assertAb18b($afterCount === $beforeCount, 'Lesen legt keinen Snapshot an');
assertAb18b($afterJson === $beforeJson, 'Lesen schreibt den Snapshot nicht um');

$jobStatus = (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 11')->fetchColumn();
assertAb18b($jobStatus === 'new', 'Lesen ändert den Bearbeitungsstand nicht');
$docStatus = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 101')->fetchColumn();
assertAb18b($docStatus === 'sent', 'Lesen ändert den Belegstatus nicht');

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
assertAb18b(str_contains($html, 'Rezeptur-Snapshot'), 'Gerenderte Akte zeigt den Snapshot');
assertAb18b(str_contains($html, 'Rezept A'), 'Gerenderte Akte zeigt den Rezeptnamen');
assertAb18b(str_contains($html, 'Lauf'), 'Gerenderte Akte zeigt die Art');
assertAb18b(str_contains($html, '21.12.2026 08:00'), 'Gerenderte Akte zeigt den Zeitpunkt');
assertAb18b(str_contains($html, 'Rezept Material'), 'Gerenderte Akte zeigt den Snapshot aus dem Material');
assertAb18b(!str_contains($html, 'Rezept B'), 'Gerenderte Akte zeigt den fremden Snapshot nicht');
assertAb18b(!str_contains($html, 'recipe_run_snapshot'), 'Gerenderte Akte hat kein Snapshot-Formular');
assertAb18b(!str_contains($html, '12,50'), 'Gerenderte Akte rechnet den Snapshot nicht neu');
assertAb18b(!str_contains($html, 'AB18'), 'Gerenderte Akte ohne Plan-Code');

SettingsStore::$stored['order_fulfillment']['modules']['production'] = false;
ob_start();
require $root . '/views/modules/auftrag.php';
$htmlOff = (string) ob_get_clean();
assertAb18b(!str_contains($htmlOff, 'Rezeptur-Snapshot'), 'Baustein aus blendet den Abschnitt Rezeptur-Snapshot');
assertAb18b(!str_contains($htmlOff, 'Rezept A'), 'Baustein aus blendet den Snapshot');

echo "AB18b Selftest bestanden.\n";
exit(0);
