<?php
declare(strict_types=1);

/**
 * MAA4c — Fundort lesen und Hinweistext bilden.
 * Lager nennt Lager, Regal und Platz. Fahrzeug nennt das Kennzeichen.
 * Die Rückkehr des Fahrzeugs lässt das Gerät im Fahrzeug. Ohne Ort fehlt der Ort.
 * Ohne fremde Instanz-DB. Keine App, keine Staff-API.
 *
 * Usage: php bin/mitarbeiter-app-maa4c-selftest.php
 */

final class Maa4cSqlitePdo extends PDO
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

function assertMaa4c(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$plan = (string) file_get_contents($root . '/docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md');
assertMaa4c(preg_match('/\|\s*MAA4c\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA4c ab');
assertMaa4c(preg_match('/\|\s*MAA5a\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt das Inventar der Staff-API ab');

$servicePath = $root . '/src/Hr/TeamAssetLocationService.php';
assertMaa4c(is_file($servicePath), 'Lesedienst für den Fundort ist vorhanden');
$serviceSrc = (string) file_get_contents($servicePath);
assertMaa4c(str_contains($serviceSrc, 'location_kind'), 'Lesedienst liest den gespeicherten Ort');
assertMaa4c(str_contains($serviceSrc, 'license_plate'), 'Lesedienst liest das Kennzeichen');
assertMaa4c(str_contains($serviceSrc, 'Das benötigte Gerät liegt in Lager'), 'Hinweis nennt das Lager');
assertMaa4c(str_contains($serviceSrc, 'Das benötigte Gerät liegt im Fahrzeug'), 'Hinweis nennt das Fahrzeug');
assertMaa4c(str_contains($serviceSrc, 'Ort noch nicht erfasst.'), 'Hinweis sagt, dass der Ort fehlt');
assertMaa4c(str_contains($serviceSrc, 'Am Auftrag ist noch kein Gerät zugeordnet.'), 'Hinweis sagt, dass kein Gerät zugeordnet ist');
assertMaa4c(!preg_match('/\b(INSERT|UPDATE|DELETE)\b/i', $serviceSrc), 'Lesedienst schreibt nichts');
assertMaa4c(!preg_match('/dg_calendar_articles|dg_stock_movements/i', $serviceSrc), 'Lesedienst fasst keinen Artikelbestand an');
assertMaa4c(!preg_match('/parent_asset_id/i', $serviceSrc), 'Lesedienst rät den Ort nicht aus der Team-Gliederung');
assertMaa4c(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $serviceSrc), 'Dienst ohne Tenant-Hardcode');
assertMaa4c(!preg_match('/\bMAA[0-9]/', $serviceSrc), 'Hinweistext ohne Plan-Code');

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertMaa4c(str_contains($autoload, 'TeamAssetLocationService'), 'Autoload kennt den Lesedienst');

$api = (string) file_get_contents($root . '/src/Mobile/MobileStaffApi.php');
assertMaa4c(str_contains($api, "\$head === 'inventory'"), 'Staff-API liest das eigene Inventar');
assertMaa4c(str_contains($api, 'TeamAssetLocationService::hintForEquipment'), 'Staff-API nutzt den Fundhinweis');

$appDir = $root . '/apps/mitarbeiter/lib';
$appHit = false;
foreach (glob($appDir . '/*.dart') ?: [] as $dart) {
    $src = (string) file_get_contents($dart);
    if (str_contains($src, 'TeamAssetLocationService') || str_contains($src, '/inventory')) {
        $appHit = true;
        break;
    }
}
assertMaa4c(!$appHit, 'Mitarbeiter-App zeigt den Fundort noch nicht');

require $root . '/src/autoload.php';

Database::$pdo = new Maa4cSqlitePdo('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
Database::$pdo->exec('PRAGMA foreign_keys = ON');

Database::pdo()->exec(
    'CREATE TABLE dg_contacts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        display_name TEXT NOT NULL DEFAULT \'\',
        company_name TEXT NOT NULL DEFAULT \'\',
        first_name TEXT NOT NULL DEFAULT \'\',
        last_name TEXT NOT NULL DEFAULT \'\'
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
        location_vehicle_id INTEGER NULL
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
    'CREATE TABLE dg_stock_locations (
        id INTEGER PRIMARY KEY,
        code TEXT NOT NULL,
        name TEXT NOT NULL DEFAULT \'\'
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
        code TEXT NOT NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_calendar_articles (
        id INTEGER PRIMARY KEY,
        stock_qty REAL NOT NULL DEFAULT 0
    )'
);

Database::pdo()->exec(
    "INSERT INTO dg_contacts (id, display_name) VALUES (21, 'Anna Mobil')"
);
Database::pdo()->exec(
    "INSERT INTO dg_team_assets (id, team_id, parent_asset_id, kind, name, inventory_no, license_plate, location_kind, stock_place_id, location_vehicle_id) VALUES
        (40, 3, NULL, 'vehicle', 'Transporter', 'F-40', 'B-DG 40', 'holder', NULL, NULL),
        (41, 3, 40, 'device', 'Messgerät', 'G-41', '', 'warehouse', 9, NULL),
        (42, 3, 40, 'device', 'Kamera', 'G-42', '', 'vehicle', NULL, 40),
        (43, 3, NULL, 'vehicle', 'Kastenwagen', 'F-43', '', 'unknown', NULL, NULL),
        (44, 3, 43, 'device', 'Leiter', 'G-44', '', 'vehicle', NULL, 43),
        (45, 3, 40, 'device', 'Funkgerät', 'G-45', '', 'unknown', NULL, NULL),
        (46, 3, NULL, 'device', 'Bohrer', 'G-46', '', 'holder', NULL, NULL),
        (47, 3, 40, 'device', 'Lampe', 'G-47', '', 'warehouse', NULL, NULL)"
);
Database::pdo()->exec(
    "INSERT INTO dg_team_asset_holders (team_asset_id, contact_id, held_until) VALUES (46, 21, NULL)"
);
Database::pdo()->exec("INSERT INTO dg_stock_locations (id, code, name) VALUES (1, 'L1', 'Hauptlager')");
Database::pdo()->exec("INSERT INTO dg_stock_shelves (id, hall_id, code) VALUES (1, 1, 'R2')");
Database::pdo()->exec(
    "INSERT INTO dg_stock_places (id, shelf_id, location_id, hall_id, code) VALUES (9, 1, 1, 1, 'P4')"
);
Database::pdo()->exec("INSERT INTO dg_calendar_articles (id, stock_qty) VALUES (5, 12)");

assertMaa4c(TeamAssetLocationService::schemaReady(), 'Ortsschema ist lesbar');

$warehouse = TeamAssetLocationService::read(41);
assertMaa4c(is_array($warehouse), 'Lagerort des Geräts ist lesbar');
assertMaa4c(($warehouse['location_kind'] ?? '') === 'warehouse', 'gespeicherter Ort bleibt Lager');
assertMaa4c(($warehouse['warehouse'] ?? '') === 'Hauptlager', 'Lagerort nennt das Lager');
assertMaa4c(($warehouse['shelf'] ?? '') === 'R2', 'Lagerort nennt das Regal');
assertMaa4c(($warehouse['place'] ?? '') === 'P4', 'Lagerort nennt den Platz');
$warehouseHint = (string) ($warehouse['hint'] ?? '');
assertMaa4c(
    $warehouseHint === 'Das benötigte Gerät liegt in Lager Hauptlager, Regal R2, Platz P4.',
    'Lager nennt Lager, Regal und Platz'
);
assertMaa4c(str_contains($warehouseHint, 'Lager') && str_contains($warehouseHint, 'Regal') && str_contains($warehouseHint, 'Platz'), 'Lagerhinweis enthält Lager, Regal und Platz');

$vehicle = TeamAssetLocationService::hintForAsset(42);
assertMaa4c(
    $vehicle === 'Das benötigte Gerät liegt im Fahrzeug B-DG 40.',
    'Fahrzeug nennt das Kennzeichen'
);
assertMaa4c(!str_contains($vehicle, 'Hauptlager'), 'Fahrzeugort nennt nicht das Lager des Fahrzeugs');

$noPlate = TeamAssetLocationService::hintForAsset(44);
assertMaa4c(str_contains($noPlate, 'Kastenwagen') && str_contains($noPlate, 'F-43'), 'Fahrzeug ohne Kennzeichen nennt Name und Inventarnummer');
assertMaa4c(!str_contains($noPlate, 'B-DG'), 'Fahrzeug ohne Kennzeichen erfindet kein Kennzeichen');

$unknown = TeamAssetLocationService::hintForAsset(45);
assertMaa4c($unknown === 'Ort noch nicht erfasst.', 'unbekannter Ort sagt, dass der Ort fehlt');
$parentOnly = TeamAssetLocationService::read(45);
assertMaa4c(($parentOnly['location_kind'] ?? '') === 'unknown', 'Team-Gliederung setzt keinen Fahrzeugort');

$missingPlace = TeamAssetLocationService::hintForAsset(47);
assertMaa4c($missingPlace === 'Ort noch nicht erfasst.', 'Lager ohne Platz sagt, dass der Ort fehlt');

$holder = TeamAssetLocationService::hintForAsset(46);
assertMaa4c(str_contains($holder, 'Anna Mobil'), 'Ort beim Halter nennt den Halter');

assertMaa4c(
    TeamAssetLocationService::hintForEquipment(null) === 'Am Auftrag ist noch kein Gerät zugeordnet.',
    'fehlende Zuordnung sagt, dass kein Gerät zugeordnet ist'
);
assertMaa4c(
    TeamAssetLocationService::hintForEquipment(0) === 'Am Auftrag ist noch kein Gerät zugeordnet.',
    'leere Gerätekennung bleibt ohne Zuordnung'
);

Database::pdo()->exec(
    "UPDATE dg_team_assets SET location_kind = 'warehouse', stock_place_id = 9, location_vehicle_id = NULL WHERE id = 40"
);
$afterReturn = TeamAssetLocationService::read(42);
assertMaa4c(($afterReturn['location_kind'] ?? '') === 'vehicle', 'Gerät bleibt nach der Rückkehr des Fahrzeugs im Fahrzeug');
$afterHint = (string) ($afterReturn['hint'] ?? '');
assertMaa4c(
    $afterHint === 'Das benötigte Gerät liegt im Fahrzeug B-DG 40.',
    'Fahrzeug zurück und Gerät weiter am Fahrzeug nennt weiter das Kennzeichen'
);
assertMaa4c(!str_contains($afterHint, 'Regal') && !str_contains($afterHint, 'Hauptlager'), 'Hinweis folgt nicht dem Lagerplatz des zurückgekehrten Fahrzeugs');

$vehicleSelf = TeamAssetLocationService::hintForAsset(40);
assertMaa4c(
    $vehicleSelf === 'Das benötigte Gerät liegt in Lager Hauptlager, Regal R2, Platz P4.',
    'zurückgekehrtes Fahrzeug selbst liegt am Lagerplatz'
);

$stock = (float) Database::pdo()->query('SELECT stock_qty FROM dg_calendar_articles WHERE id = 5')->fetchColumn();
TeamAssetLocationService::hintForAsset(42);
$stockAfter = (float) Database::pdo()->query('SELECT stock_qty FROM dg_calendar_articles WHERE id = 5')->fetchColumn();
assertMaa4c($stock === 12.0 && $stockAfter === 12.0, 'Lesen ändert keinen Artikelbestand');

echo "MAA4c Selftest bestanden.\n";
