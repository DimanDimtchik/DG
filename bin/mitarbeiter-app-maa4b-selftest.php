<?php
declare(strict_types=1);

/**
 * MAA4b — CRM pflegt Halter, Kennzeichen und Ort am Team-Inventar.
 * Jede Ortsänderung schreibt die Historie. Ohne fremde Instanz-DB.
 * Keine App, keine Staff-API, kein Fundhinweis.
 *
 * Usage: php bin/mitarbeiter-app-maa4b-selftest.php
 */

final class Maa4bSqlitePdo extends PDO
{
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (preg_match("/^SHOW TABLES LIKE '([^']+)'$/i", trim($query), $match) === 1) {
            $stmt = parent::prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name");
            $stmt->execute(['name' => $match[1]]);
            if ($fetchMode !== null) {
                $stmt->setFetchMode($fetchMode, ...$fetchModeArgs);
            }

            return $stmt;
        }
        if ($fetchMode === null) {
            return parent::query($query);
        }

        return parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
}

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

$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}

function assertMaa4b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$plan = (string) file_get_contents($root . '/docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md');
assertMaa4b(preg_match('/\|\s*MAA4b\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA4b ab');
assertMaa4b(str_contains($plan, 'Nächste Mini-ID: **MAA4c**'), 'Plan nennt MAA4c als nächsten Schritt');
assertMaa4b(is_file($root . '/database/migrations/196_team_asset_location.sql'), 'Schema Halter und Ort ist vorhanden');

$teamSrc = (string) file_get_contents($root . '/src/Hr/TeamRepository.php');
assertMaa4b(str_contains($teamSrc, 'license_plate'), 'Team-Inventar speichert das Kennzeichen');
assertMaa4b(str_contains($teamSrc, 'dg_team_asset_holders'), 'Team-Inventar speichert den Halter');
assertMaa4b(str_contains($teamSrc, 'dg_team_asset_location_events'), 'Ortsänderung schreibt die Historie');
assertMaa4b(str_contains($teamSrc, 'held_until = CURRENT_TIMESTAMP'), 'Halterwechsel setzt das Ende');
assertMaa4b(!preg_match('/DELETE\s+FROM\s+dg_team_asset_location_events/i', $teamSrc), 'Ortshistorie wird nicht gelöscht');
assertMaa4b(!preg_match('/DELETE\s+FROM\s+dg_team_asset_holders/i', $teamSrc), 'Halterzeile wird nicht gelöscht');
assertMaa4b(!preg_match('/UPDATE\s+dg_calendar_articles|INSERT\s+INTO\s+dg_stock_movements/i', $teamSrc), 'Speichern bucht keinen Bestand');
assertMaa4b(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $teamSrc), 'Dienst ohne Tenant-Hardcode');

$view = (string) file_get_contents($root . '/views/modules/hr-team-form.php');
assertMaa4b(str_contains($view, 'license_plate'), 'Team-Maske hat das Kennzeichen');
assertMaa4b(str_contains($view, 'holder_contact_id'), 'Team-Maske hat den Halter');
assertMaa4b(str_contains($view, 'location_kind'), 'Team-Maske hat den Ort');
assertMaa4b(str_contains($view, 'stock_place_id'), 'Team-Maske wählt den Lagerplatz');
assertMaa4b(str_contains($view, 'location_vehicle_ref'), 'Team-Maske wählt das Fahrzeug als Ort');
assertMaa4b(str_contains($view, "HrUiText::e('Kennzeichen')"), 'Kennzeichen läuft über den HR-Katalog');
assertMaa4b(str_contains($view, "HrUiText::e('Halter')"), 'Halter läuft über den HR-Katalog');
assertMaa4b(str_contains($view, "HrUiText::e('Ort')"), 'Ort läuft über den HR-Katalog');
assertMaa4b(str_contains($view, "HrUiText::e('Lagerplatz')"), 'Lagerplatz läuft über den HR-Katalog');
assertMaa4b(str_contains($view, 'dg-table') && str_contains($view, 'dg-form-actions'), 'Maske nutzt Katalog-Klassen');
assertMaa4b(str_contains($view, 'dg-button dg-button--small'), 'Entfernen bleibt eine Tabellenaktion');
assertMaa4b(!preg_match('/\bMAA[0-9]/', $view), 'Endnutzertext ohne Plan-Code');
assertMaa4b(!str_contains($view, '/api/mobile/staff/inventory'), 'noch keine Inventar-API');

$de = json_decode((string) file_get_contents($root . '/locales/de/hr.json'), true);
$en = json_decode((string) file_get_contents($root . '/locales/en/hr.json'), true);
assertMaa4b(is_array($de) && is_array($en), 'HR-Katalog Deutsch und Englisch ist lesbar');
assertMaa4b(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben HR-Schlüssel');
foreach ([
    'Kennzeichen',
    'Halter',
    'Ort',
    'Lagerplatz',
    'Ort im Fahrzeug',
    'Lager',
    'Beim Halter',
    'Unbekannt',
    'Halter, Kennzeichen und Ort setzt das Büro. Der Ort ist Lager, Fahrzeug, Halter oder unbekannt. Jede Ortsänderung bleibt mit Zeitpunkt lesbar.',
] as $german) {
    $found = false;
    foreach ($de as $key => $text) {
        if ($text === $german) {
            $found = is_string($en[$key] ?? null) && trim((string) $en[$key]) !== '' && $en[$key] !== $key;
            break;
        }
    }
    assertMaa4b($found, 'Katalog hat Deutsch und Englisch: ' . $german);
}

$api = (string) file_get_contents($root . '/src/Mobile/MobileStaffApi.php');
assertMaa4b(str_contains($api, "\$head === 'inventory'"), 'Staff-API liest das eigene Inventar');

require $root . '/src/autoload.php';

Database::$pdo = new Maa4bSqlitePdo('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
Database::$pdo->exec('PRAGMA foreign_keys = ON');

Database::pdo()->exec(
    'CREATE TABLE dg_departments (
        id TEXT PRIMARY KEY,
        name TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_contacts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        display_name TEXT NOT NULL DEFAULT \'\',
        company_name TEXT NOT NULL DEFAULT \'\',
        first_name TEXT NOT NULL DEFAULT \'\',
        last_name TEXT NOT NULL DEFAULT \'\',
        contact_role TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_teams (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        department_id TEXT NOT NULL,
        name TEXT NOT NULL,
        description TEXT NULL,
        is_active INTEGER NOT NULL DEFAULT 1,
        sort_order INTEGER NOT NULL DEFAULT 0,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_team_members (
        team_id INTEGER NOT NULL,
        contact_id INTEGER NOT NULL,
        member_role TEXT NOT NULL DEFAULT \'member\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_team_assets (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        team_id INTEGER NOT NULL,
        parent_asset_id INTEGER NULL,
        kind TEXT NOT NULL DEFAULT \'other\',
        name TEXT NOT NULL,
        inventory_no TEXT NOT NULL DEFAULT \'\',
        license_plate TEXT NOT NULL DEFAULT \'\',
        location_kind TEXT NOT NULL DEFAULT \'unknown\',
        stock_place_id INTEGER NULL,
        location_vehicle_id INTEGER NULL,
        notes TEXT NULL,
        sort_order INTEGER NOT NULL DEFAULT 0
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_team_asset_holders (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        team_asset_id INTEGER NOT NULL,
        contact_id INTEGER NOT NULL,
        held_from TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        held_until TEXT NULL,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_team_asset_location_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        team_asset_id INTEGER NOT NULL,
        prev_location_kind TEXT NOT NULL,
        prev_stock_place_id INTEGER NULL,
        prev_location_vehicle_id INTEGER NULL,
        location_kind TEXT NOT NULL,
        stock_place_id INTEGER NULL,
        location_vehicle_id INTEGER NULL,
        contact_id INTEGER NULL,
        created_by INTEGER NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        note TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_stock_locations (
        id INTEGER PRIMARY KEY,
        code TEXT NOT NULL,
        name TEXT NOT NULL DEFAULT \'\',
        is_active INTEGER NOT NULL DEFAULT 1
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_stock_halls (
        id INTEGER PRIMARY KEY,
        location_id INTEGER NOT NULL,
        code TEXT NOT NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_stock_shelves (
        id INTEGER PRIMARY KEY,
        hall_id INTEGER NOT NULL,
        code TEXT NOT NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_stock_places (
        id INTEGER PRIMARY KEY,
        shelf_id INTEGER NOT NULL,
        location_id INTEGER NOT NULL,
        hall_id INTEGER NOT NULL,
        code TEXT NOT NULL,
        is_active INTEGER NOT NULL DEFAULT 1,
        sort_order INTEGER NOT NULL DEFAULT 0
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_calendar_articles (
        id INTEGER PRIMARY KEY,
        stock_qty REAL NOT NULL DEFAULT 0
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_equipment (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        team_asset_id INTEGER NOT NULL
    )'
);

Database::pdo()->exec("INSERT INTO dg_departments (id, name) VALUES ('buero', 'Büro')");
Database::pdo()->exec("INSERT INTO dg_users (id) VALUES (7)");
Database::pdo()->exec(
    "INSERT INTO dg_contacts (id, display_name, contact_role) VALUES
        (21, 'Anna Mobil', 'dg_eigenmitarbeiter'),
        (22, 'Kunde Nord', 'kunde')"
);
Database::pdo()->exec("INSERT INTO dg_teams (id, department_id, name, is_active) VALUES (3, 'buero', 'Montage', 1)");
Database::pdo()->exec(
    "INSERT INTO dg_team_assets (id, team_id, parent_asset_id, kind, name, inventory_no, sort_order) VALUES
        (40, 3, NULL, 'vehicle', 'Transporter', 'F-40', 1),
        (41, 3, 40, 'device', 'Messgerät', 'G-41', 2)"
);
Database::pdo()->exec("INSERT INTO dg_stock_locations (id, code, name) VALUES (1, 'L1', 'Hauptlager')");
Database::pdo()->exec("INSERT INTO dg_stock_halls (id, location_id, code) VALUES (1, 1, 'H1')");
Database::pdo()->exec("INSERT INTO dg_stock_shelves (id, hall_id, code) VALUES (1, 1, 'R2')");
Database::pdo()->exec(
    "INSERT INTO dg_stock_places (id, shelf_id, location_id, hall_id, code, sort_order) VALUES (9, 1, 1, 1, 'P4', 1)"
);
Database::pdo()->exec("INSERT INTO dg_calendar_articles (id, stock_qty) VALUES (5, 12)");

assertMaa4b(TeamRepository::locationSchemaReady(), 'Ortsschema ist bereit');
$places = TeamRepository::stockPlaceOptions();
assertMaa4b(($places[0]['label'] ?? '') === 'Lager Hauptlager, Regal R2, Platz P4', 'Lagerplatz nennt Lager, Regal und Platz');

$start = TeamRepository::assetsForTeam(3);
assertMaa4b(($start[1]['location_kind'] ?? '') === 'unknown', 'bestehendes Gerät startet mit unbekanntem Ort');
assertMaa4b(($start[0]['license_plate'] ?? 'x') === '', 'bestehendes Fahrzeug startet ohne Kennzeichen');

$baseAssets = [
    [
        'id' => 40,
        'temp_key' => 'a0',
        'kind' => 'vehicle',
        'name' => 'Transporter',
        'inventory_no' => 'F-40',
        'license_plate' => 'B-DG 40',
        'parent_temp' => '',
        'holder_contact_id' => 21,
        'location_kind' => 'holder',
        'stock_place_id' => '',
        'location_vehicle_ref' => '',
    ],
    [
        'id' => 41,
        'temp_key' => 'a1',
        'kind' => 'device',
        'name' => 'Messgerät',
        'inventory_no' => 'G-41',
        'license_plate' => 'SOLL-LEER',
        'parent_temp' => 'a0',
        'holder_contact_id' => 21,
        'location_kind' => 'vehicle',
        'stock_place_id' => '',
        'location_vehicle_ref' => 'temp:a0',
    ],
];

TeamRepository::save([
    'department_id' => 'buero',
    'name' => 'Montage',
    'is_active' => '1',
    'assets' => $baseAssets,
], 3, 7);

$plate = (string) Database::pdo()->query('SELECT license_plate FROM dg_team_assets WHERE id = 40')->fetchColumn();
assertMaa4b($plate === 'B-DG 40', 'Kennzeichen steht am Fahrzeug');
$devicePlate = (string) Database::pdo()->query('SELECT license_plate FROM dg_team_assets WHERE id = 41')->fetchColumn();
assertMaa4b($devicePlate === '', 'Kennzeichen am Gerät bleibt leer');

$device = Database::pdo()->query(
    'SELECT location_kind, location_vehicle_id, stock_place_id, parent_asset_id FROM dg_team_assets WHERE id = 41'
)->fetch();
assertMaa4b(($device['location_kind'] ?? '') === 'vehicle' && (int) $device['location_vehicle_id'] === 40, 'Gerät liegt im Fahrzeug');
assertMaa4b($device['stock_place_id'] === null, 'Fahrzeugort setzt keinen Lagerplatz');
assertMaa4b((int) $device['parent_asset_id'] === 40, 'Team-Gliederung bleibt');

$holder = Database::pdo()->query(
    'SELECT contact_id, held_until, created_by FROM dg_team_asset_holders WHERE team_asset_id = 41 AND held_until IS NULL'
)->fetch();
assertMaa4b((int) ($holder['contact_id'] ?? 0) === 21, 'Gerät hat den Halter');
assertMaa4b((int) ($holder['created_by'] ?? 0) === 7, 'Halter nennt den CRM-Benutzer');

$events = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_team_asset_location_events WHERE team_asset_id = 41')->fetchColumn();
assertMaa4b($events === 1, 'erste Ortsänderung schreibt die Historie');
$event = Database::pdo()->query(
    'SELECT prev_location_kind, location_kind, location_vehicle_id, created_by, contact_id FROM dg_team_asset_location_events WHERE team_asset_id = 41'
)->fetch();
assertMaa4b(($event['prev_location_kind'] ?? '') === 'unknown' && ($event['location_kind'] ?? '') === 'vehicle', 'Historie hält vorherigen und neuen Ort');
assertMaa4b((int) ($event['created_by'] ?? 0) === 7 && $event['contact_id'] === null, 'Büroänderung nennt den CRM-Benutzer');

TeamRepository::save([
    'department_id' => 'buero',
    'name' => 'Montage',
    'is_active' => '1',
    'assets' => $baseAssets,
], 3, 7);
$eventsAgain = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_team_asset_location_events WHERE team_asset_id = 41')->fetchColumn();
assertMaa4b($eventsAgain === 1, 'unveränderter Ort schreibt keine zweite Historienzeile');

$warehouseAssets = $baseAssets;
$warehouseAssets[1]['location_kind'] = 'warehouse';
$warehouseAssets[1]['stock_place_id'] = 9;
$warehouseAssets[1]['location_vehicle_ref'] = '';
TeamRepository::save([
    'department_id' => 'buero',
    'name' => 'Montage',
    'is_active' => '1',
    'assets' => $warehouseAssets,
], 3, 7);
$placed = Database::pdo()->query(
    'SELECT location_kind, stock_place_id, location_vehicle_id FROM dg_team_assets WHERE id = 41'
)->fetch();
assertMaa4b(($placed['location_kind'] ?? '') === 'warehouse' && (int) $placed['stock_place_id'] === 9, 'Gerät liegt am Lagerplatz');
assertMaa4b($placed['location_vehicle_id'] === null, 'Lagerort setzt kein Fahrzeug');
$eventsWarehouse = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_team_asset_location_events WHERE team_asset_id = 41')->fetchColumn();
assertMaa4b($eventsWarehouse === 2, 'zweite Ortsänderung hängt die Historie an');

$backInVehicle = $baseAssets;
TeamRepository::save([
    'department_id' => 'buero',
    'name' => 'Montage',
    'is_active' => '1',
    'assets' => $backInVehicle,
], 3, 7);

$vehicleHome = $backInVehicle;
$vehicleHome[0]['location_kind'] = 'warehouse';
$vehicleHome[0]['stock_place_id'] = 9;
$vehicleHome[0]['holder_contact_id'] = '';
TeamRepository::save([
    'department_id' => 'buero',
    'name' => 'Montage',
    'is_active' => '1',
    'assets' => $vehicleHome,
], 3, 7);
$deviceAfterReturn = Database::pdo()->query(
    'SELECT location_kind, location_vehicle_id FROM dg_team_assets WHERE id = 41'
)->fetch();
assertMaa4b(
    ($deviceAfterReturn['location_kind'] ?? '') === 'vehicle' && (int) $deviceAfterReturn['location_vehicle_id'] === 40,
    'Rückkehr des Fahrzeugs lässt das Gerät im Fahrzeug'
);
$vehiclePlace = Database::pdo()->query(
    'SELECT location_kind, stock_place_id FROM dg_team_assets WHERE id = 40'
)->fetch();
assertMaa4b(($vehiclePlace['location_kind'] ?? '') === 'warehouse' && (int) $vehiclePlace['stock_place_id'] === 9, 'Fahrzeug selbst liegt am Lagerplatz');

$closedHolder = Database::pdo()->query(
    'SELECT held_until FROM dg_team_asset_holders WHERE team_asset_id = 40 ORDER BY id ASC LIMIT 1'
)->fetchColumn();
assertMaa4b(is_string($closedHolder) && $closedHolder !== '', 'gelöster Fahrzeughalter behält die Zeile mit Ende');

$badHolder = false;
try {
    $bad = $backInVehicle;
    $bad[1]['holder_contact_id'] = 22;
    TeamRepository::save([
        'department_id' => 'buero',
        'name' => 'Montage',
        'is_active' => '1',
        'assets' => $bad,
    ], 3, 7);
} catch (InvalidArgumentException $e) {
    $badHolder = str_contains($e->getMessage(), 'Inventar halten');
}
assertMaa4b($badHolder, 'Kontakt ohne Mitarbeiterrolle wird als Halter abgelehnt');

$missingPlace = false;
try {
    $bad = $backInVehicle;
    $bad[1]['location_kind'] = 'warehouse';
    $bad[1]['stock_place_id'] = '';
    TeamRepository::save([
        'department_id' => 'buero',
        'name' => 'Montage',
        'is_active' => '1',
        'assets' => $bad,
    ], 3, 7);
} catch (InvalidArgumentException $e) {
    $missingPlace = str_contains($e->getMessage(), 'Lagerplatz');
}
assertMaa4b($missingPlace, 'Lagerort ohne Lagerplatz wird abgelehnt');

$removeBlocked = false;
try {
    TeamRepository::save([
        'department_id' => 'buero',
        'name' => 'Montage',
        'is_active' => '1',
        'assets' => [$backInVehicle[0]],
    ], 3, 7);
} catch (InvalidArgumentException $e) {
    $removeBlocked = str_contains($e->getMessage(), 'Ortshistorie');
}
assertMaa4b($removeBlocked, 'Inventar mit Ortshistorie lässt sich nicht entfernen');
assertMaa4b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_team_assets WHERE id = 41')->fetchColumn() === 1, 'Gerät bleibt nach dem abgelehnten Entfernen');

$stock = (float) Database::pdo()->query('SELECT stock_qty FROM dg_calendar_articles WHERE id = 5')->fetchColumn();
assertMaa4b($stock === 12.0, 'Ortspflege ändert keinen Artikelbestand');

$firstEvent = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_team_asset_location_events WHERE team_asset_id = 41')->fetchColumn();
assertMaa4b($firstEvent >= 2, 'frühere Ortshistorie bleibt lesbar');

echo "MAA4b Selftest bestanden.\n";
