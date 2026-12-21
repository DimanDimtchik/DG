<?php
declare(strict_types=1);

/**
 * AB18a — Arbeitsplatz und Belegung am Vorgang. Ohne fremde Instanz-DB.
 * Liest die Maschinenplanung. Keine Kapazitätsrechnung, kein Schreiben.
 *
 * Usage: php bin/auftragsbearbeitung-ab18a-selftest.php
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

function assertAb18a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

date_default_timezone_set('Europe/Berlin');

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertAb18a(str_contains($autoload, 'OrderJobProductionService'), 'Autoload kennt den Fertigungsdienst');

$defaults = OrderFulfillmentSettings::defaults();
assertAb18a(($defaults['modules']['production'] ?? true) === false, 'Fertigung Standard aus');
assertAb18a(OrderFulfillmentSettings::moduleEnabled('production') === false, 'Ohne Schalter ist Fertigung aus');

$repo = (string) file_get_contents($root . '/src/Recipe/MachinePlanningRepository.php');
assertAb18a(str_contains($repo, 'function listBookingWindows'), 'Belegung wird gelesen');
assertAb18a(str_contains($repo, 'function listCapacityProfiles'), 'Kapazitätsprofil wird nur gelesen');
$listFn = '';
if (preg_match('/function listBookingWindows\(.*?\n    \}/s', $repo, $match) === 1) {
    $listFn = $match[0];
}
assertAb18a($listFn !== '', 'Lesemethode der Belegung ist auffindbar');
assertAb18a(!preg_match('/\b(INSERT INTO|UPDATE |DELETE FROM)\b/', $listFn), 'Belegung lesen schreibt nicht');

$service = (string) file_get_contents($root . '/src/Order/OrderJobProductionService.php');
assertAb18a(!preg_match('/\b(INSERT INTO|UPDATE |DELETE FROM)\b/', $service), 'Fertigungsdienst schreibt nicht');
assertAb18a(str_contains($service, 'MachinePlanningRepository::listBookingWindows'), 'Dienst liest die Belegung');
assertAb18a(str_contains($service, 'MachinePlanningRepository::listCapacityProfiles'), 'Dienst liest das Kapazitätsprofil');
assertAb18a(!str_contains($service, 'bookingUtilizationPercent'), 'Dienst rechnet keine Auslastung');
assertAb18a(!str_contains($service, 'bookingAvailableHours'), 'Dienst rechnet keine verfügbaren Stunden');
assertAb18a(!str_contains($service, 'createBookingWindow'), 'Dienst legt kein Belegungsfenster an');
assertAb18a(!str_contains($service, 'RecipeSnapshotRepository::create'), 'Dienst legt keinen Rezeptur-Snapshot an');
assertAb18a(!str_contains($service, 'ProductionLineStore::saveLine'), 'Dienst speichert keine Linie');
assertAb18a(!str_contains($service, 'ProductionLineStore::setBufferCurrentQty'), 'Dienst schreibt keinen Puffer');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb18a(str_contains($view, 'OrderJobProductionService::visible'), 'Akte zeigt den Arbeitsplatz nur bei Fertigung und nutzbaren Maschinen');
assertAb18a(str_contains($view, "OrderUiText::e('Arbeitsplatz')") || str_contains($view, 'dg-subsection-title">Arbeitsplatz'), 'Akte hat den Abschnitt Arbeitsplatz');
assertAb18a(str_contains($view, "OrderUiText::e('Belegung')") || str_contains($view, 'dg-subsection-title dg-mt-4">Belegung'), 'Akte hat den Abschnitt Belegung');
assertAb18a(str_contains($view, 'Die Planung bleibt die Quelle'), 'Akte nennt die Maschinenplanung als Quelle');
assertAb18a(str_contains($view, 'Maschinen öffnen'), 'Akte öffnet die bestehende Maschinenplanung');
assertAb18a(str_contains($view, 'dg-button'), 'Maschinen öffnen ist ein Katalog-Button');
assertAb18a(!str_contains($view, 'machine_booking_save'), 'Akte legt kein Belegungsfenster an');
assertAb18a(!str_contains($view, 'Auslastung'), 'Akte zeigt keine Auslastung');
assertAb18a(!preg_match('/\bAB\d/', $view), 'Akte ohne Plan-Codes');

$index = (string) file_get_contents($root . '/index.php');
assertAb18a(!str_contains($index, 'order_job_production'), 'Akte speichert keine eigene Maschinenzeile');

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
    'CREATE TABLE dg_work_centers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL DEFAULT \'\',
        is_active INTEGER NOT NULL DEFAULT 1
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
    "INSERT INTO dg_work_centers (id, name, is_active) VALUES
        (1, 'Presse', 1),
        (2, 'Säge', 1),
        (3, 'Alte Linie', 0)"
);
Database::pdo()->exec(
    "INSERT INTO dg_recipes (id, title) VALUES (20, 'Rezept A'), (21, 'Rezept B')"
);
Database::pdo()->exec(
    "INSERT INTO dg_recipe_bom (recipe_id, article_id) VALUES (20, 5), (21, 9)"
);
Database::pdo()->exec(
    "INSERT INTO dg_recipe_routing (recipe_id, step_order, work_center_id, label) VALUES
        (20, 1, 1, 'Pressen'),
        (21, 1, 2, 'Sägen')"
);
Database::pdo()->exec(
    "INSERT INTO dg_machine_capacity_profiles
        (work_center_id, recipe_id, input_article_id, output_article_id, is_active)
     VALUES (3, NULL, 6, NULL, 1)"
);
Database::pdo()->exec(
    "INSERT INTO dg_machine_booking_windows
        (id, work_center_id, booking_type, recipe_id, title, starts_at, ends_at, booking_status)
     VALUES
        (31, 1, 'production', 20, 'Lauf Presse', '2026-12-21 08:00:00', '2026-12-21 12:00:00', 'planned'),
        (32, 1, 'maintenance', NULL, 'Wartung Presse', '2026-12-22 07:00:00', '2026-12-22 08:00:00', 'done'),
        (33, 1, 'production', 20, 'Storno Presse', '2026-12-23 08:00:00', '2026-12-23 09:00:00', 'cancelled'),
        (34, 2, 'production', 21, 'Lauf Säge', '2026-12-21 09:00:00', '2026-12-21 11:00:00', 'planned'),
        (35, 3, 'production', NULL, 'Lauf Alt', '2026-12-24 10:00:00', '2026-12-24 11:00:00', 'planned')"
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
assertAb18a(OrderJobProductionService::moduleOn() === false, 'Baustein aus blendet die Fertigung');
assertAb18a(OrderJobProductionService::visible() === false, 'Baustein aus blendet den Arbeitsplatz');
assertAb18a(OrderJobProductionService::listWorkplacesForJob(11) === [], 'Baustein aus liefert keinen Arbeitsplatz');

SettingsStore::$stored['order_fulfillment']['modules']['production'] = true;
assertAb18a(OrderJobProductionService::moduleOn() === true, 'Baustein Fertigung ist an');
assertAb18a(OrderJobProductionService::machinesUsable() === true, 'Maschinen sind in der Instanz nutzbar');
assertAb18a(OrderJobProductionService::visible() === true, 'Fertigung und nutzbare Maschinen zeigen den Abschnitt');

App::$config['features.rezeptur'] = false;
assertAb18a(OrderJobProductionService::machinesUsable() === false, 'Rezeptur aus macht Maschinen nicht nutzbar');
assertAb18a(OrderJobProductionService::listBookingsForJob(11) === [], 'Ohne nutzbare Maschinen keine Belegung');
App::$config['features.rezeptur'] = true;

$places = OrderJobProductionService::listWorkplacesForJob(11);
$placeIds = array_map(static fn (array $row): int => (int) $row['id'], $places);
assertAb18a($placeIds === [3, 1], 'Vorgang zeigt die Arbeitsplätze seiner Artikel');
assertAb18a(($places[1]['name'] ?? '') === 'Presse', 'Arbeitsplatz zeigt den Namen');
assertAb18a(($places[1]['step_label'] ?? '') === 'Pressen', 'Arbeitsplatz zeigt den Schritt');
assertAb18a(($places[0]['name'] ?? '') === 'Alte Linie', 'Materialartikel findet den Arbeitsplatz über das Profil');
assertAb18a(($places[0]['active_label'] ?? '') === 'nicht aktiv', 'Inaktiver Arbeitsplatz bleibt lesbar');
assertAb18a(!in_array(2, $placeIds, true), 'Arbeitsplatz eines anderen Artikels erscheint nicht');

$bookings = OrderJobProductionService::listBookingsForJob(11);
$bookingIds = array_map(static fn (array $row): int => (int) $row['id'], $bookings);
assertAb18a($bookingIds === [31, 32, 35], 'Vorgang zeigt die Belegung seiner Arbeitsplätze');
assertAb18a(($bookings[0]['title'] ?? '') === 'Lauf Presse', 'Belegung zeigt den Titel');
assertAb18a(($bookings[0]['period_label'] ?? '') === '21.12.2026 08:00 – 21.12.2026 12:00', 'Zeitraum steht im bestehenden Datumsformat');
assertAb18a(($bookings[0]['type_label'] ?? '') === 'Produktion', 'Art der Belegung bleibt lesbar');
assertAb18a(($bookings[1]['status_label'] ?? '') === 'Erledigt', 'Stand der Belegung bleibt lesbar');
assertAb18a(!in_array(33, $bookingIds, true), 'Stornierte Belegung erscheint nicht');
assertAb18a(!in_array(34, $bookingIds, true), 'Belegung eines fremden Arbeitsplatzes erscheint nicht');

$otherPlaces = OrderJobProductionService::listWorkplacesForJob(12);
assertAb18a(count($otherPlaces) === 1 && (int) ($otherPlaces[0]['id'] ?? 0) === 2, 'Anderer Vorgang zeigt nur seinen Arbeitsplatz');

$windowCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_machine_booking_windows')->fetchColumn();
$statusBefore = (string) Database::pdo()->query('SELECT booking_status FROM dg_machine_booking_windows WHERE id = 31')->fetchColumn();
OrderJobProductionService::listWorkplacesForJob(11);
OrderJobProductionService::listBookingsForJob(11);
$windowCountAfter = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_machine_booking_windows')->fetchColumn();
$statusAfter = (string) Database::pdo()->query('SELECT booking_status FROM dg_machine_booking_windows WHERE id = 31')->fetchColumn();
assertAb18a($windowCountAfter === $windowCount, 'Lesen legt kein Belegungsfenster an');
assertAb18a($statusAfter === $statusBefore && $statusAfter === 'planned', 'Lesen ändert den Stand der Belegung nicht');

$jobStatus = (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 11')->fetchColumn();
assertAb18a($jobStatus === 'new', 'Lesen ändert den Bearbeitungsstand nicht');
$docStatus = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 101')->fetchColumn();
assertAb18a($docStatus === 'sent', 'Lesen ändert den Belegstatus nicht');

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
assertAb18a(str_contains($html, 'Arbeitsplatz'), 'Gerenderte Akte zeigt den Arbeitsplatz');
assertAb18a(str_contains($html, 'Presse'), 'Gerenderte Akte zeigt den Namen');
assertAb18a(str_contains($html, 'Pressen'), 'Gerenderte Akte zeigt den Schritt');
assertAb18a(str_contains($html, 'Lauf Presse'), 'Gerenderte Akte zeigt die Belegung');
assertAb18a(str_contains($html, '21.12.2026 08:00'), 'Gerenderte Akte zeigt den Zeitraum');
assertAb18a(str_contains($html, 'Alte Linie'), 'Gerenderte Akte zeigt den Arbeitsplatz aus dem Material');
assertAb18a(!str_contains($html, 'Lauf Säge'), 'Gerenderte Akte zeigt die fremde Belegung nicht');
assertAb18a(!str_contains($html, 'Storno Presse'), 'Gerenderte Akte zeigt die stornierte Belegung nicht');
assertAb18a(!str_contains($html, 'machine_booking_save'), 'Gerenderte Akte hat kein Belegungsformular');
assertAb18a(!str_contains($html, 'Auslastung'), 'Gerenderte Akte zeigt keine Auslastung');
assertAb18a(!str_contains($html, 'AB18'), 'Gerenderte Akte ohne Plan-Code');

SettingsStore::$stored['order_fulfillment']['modules']['production'] = false;
ob_start();
require $root . '/views/modules/auftrag.php';
$htmlOff = (string) ob_get_clean();
assertAb18a(!str_contains($htmlOff, 'dg-subsection-title">Arbeitsplatz'), 'Baustein aus blendet den Abschnitt Arbeitsplatz');
assertAb18a(!str_contains($htmlOff, 'Lauf Presse'), 'Baustein aus blendet die Belegung');

echo "AB18a Selftest bestanden.\n";
exit(0);
