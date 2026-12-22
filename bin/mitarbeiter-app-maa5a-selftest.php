<?php
declare(strict_types=1);

/**
 * MAA5a — Staff-API liest eigenes Inventar und den Fundhinweis am eigenen Auftrag.
 * Ohne fremde Instanz-DB. Kein Ort melden, keine App-Maske.
 *
 * Usage: php bin/mitarbeiter-app-maa5a-selftest.php
 */

final class Maa5aSqlitePdo extends PDO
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

final class SettingsStore
{
    /** @var array<string, mixed> */
    public static array $values = [];

    public static function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, self::$values) ? self::$values[$key] : $default;
    }
}

$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}

function assertMaa5a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

/**
 * @param array<string, mixed>|list<mixed> $payload
 */
function maa5aJsonHasAmount(array $payload): bool
{
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if (!is_string($json)) {
        return true;
    }

    return (bool) preg_match(
        '/"(amount|unit_price|unit_price_gross|gross_amount|price|margin|labor_rate|signed_net|netto|brutto|snapshot|tax_rate)"\s*:/i',
        $json
    );
}

/**
 * @param list<array<string, mixed>> $items
 */
function maa5aHasAsset(array $items, int $assetId): bool
{
    foreach ($items as $item) {
        if (is_array($item) && (int) ($item['id'] ?? 0) === $assetId) {
            return true;
        }
    }

    return false;
}

$plan = (string) file_get_contents($root . '/docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md');
assertMaa5a(preg_match('/\|\s*MAA5a\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA5a ab');
assertMaa5a(preg_match('/\|\s*MAA5b\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt das Melden des Orts ab');

$apiPath = $root . '/src/Mobile/MobileStaffApi.php';
assertMaa5a(is_file($apiPath), 'Staff-API ist vorhanden');
$api = (string) file_get_contents($apiPath);
assertMaa5a(str_contains($api, "\$head === 'inventory'"), 'Staff-API kennt den Inventarbereich');
assertMaa5a(str_contains($api, 'inventoryPayload'), 'Inventar baut die eigene Antwort');
assertMaa5a(str_contains($api, 'held_until IS NULL'), 'nur offene Halterschaft');
assertMaa5a(str_contains($api, 'h.contact_id = :contact'), 'nur der angemeldete Kontakt');
assertMaa5a(str_contains($api, 'location_hint'), 'Akte und Inventar liefern den Fundhinweis');
assertMaa5a(str_contains($api, 'TeamAssetLocationService::hintForEquipment'), 'Hinweis kommt aus dem Lesedienst');
assertMaa5a(str_contains($api, "REQUEST_METHOD'] ?? '') === 'GET'"), 'Inventar ist ein GET');
assertMaa5a(str_contains($api, 'reportInventoryLocation'), 'Staff-API meldet den Ort');
assertMaa5a(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $api), 'Staff-API ohne Tenant-Hardcode');
assertMaa5a(!preg_match("/'(message|location_hint|kind_label)'\s*=>\s*'[^']*MAA[0-9]/", $api), 'Antworttext ohne Plan-Code');

$index = (string) file_get_contents($root . '/index.php');
assertMaa5a(!str_contains($index, '/api/mobile/staff/inventory'), 'Inventar liegt in der Staff-API, nicht in index.php');

$appDir = $root . '/apps/mitarbeiter/lib';
$appHit = false;
if (is_dir($appDir)) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($appDir));
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'dart') {
            continue;
        }
        $src = (string) file_get_contents($file->getPathname());
        if (str_contains($src, '/api/mobile/staff/inventory')) {
            $appHit = true;
            break;
        }
    }
}
assertMaa5a($appHit, 'Mitarbeiter-App zeigt das Inventar');
assertMaa5a(preg_match('/\|\s*MAA5c\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt das Inventar in der App ab');

require $root . '/src/Settings/OrderFulfillmentSettings.php';
require $root . '/src/Order/OrderJobRepository.php';
require $root . '/src/Order/OrderJobService.php';
require $root . '/src/Order/OrderJobEquipmentService.php';
require $root . '/src/Order/OrderJobTimeService.php';
require $root . '/src/Order/OrderJobAcceptanceService.php';
require $root . '/src/Order/OrderJobAcceptancePhotoStorage.php';
require $root . '/src/Order/OrderJobDispatchService.php';
require $root . '/src/Hr/TeamAssetLocationService.php';
require $root . '/src/Mobile/MobileStaffApi.php';

Database::$pdo = new Maa5aSqlitePdo('sqlite::memory:');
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
        line_no INTEGER NOT NULL DEFAULT 1,
        article_number TEXT NOT NULL DEFAULT \'\',
        title TEXT NOT NULL DEFAULT \'\',
        unit TEXT NOT NULL DEFAULT \'Stück\',
        quantity TEXT NOT NULL DEFAULT \'1\',
        unit_price_gross TEXT NOT NULL DEFAULT \'0\',
        gross_amount TEXT NOT NULL DEFAULT \'0\',
        tax_rate INTEGER NOT NULL DEFAULT 19
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_contacts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        company_name TEXT NOT NULL DEFAULT \'\',
        display_name TEXT NOT NULL DEFAULT \'\',
        first_name TEXT NOT NULL DEFAULT \'\',
        last_name TEXT NOT NULL DEFAULT \'\',
        phone_1 TEXT NOT NULL DEFAULT \'\',
        phone_2 TEXT NOT NULL DEFAULT \'\',
        address1_extra TEXT NOT NULL DEFAULT \'\',
        address1_street TEXT NOT NULL DEFAULT \'\',
        address1_postal TEXT NOT NULL DEFAULT \'\',
        address1_city TEXT NOT NULL DEFAULT \'\',
        address1_country TEXT NOT NULL DEFAULT \'DE\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        display_name TEXT NOT NULL DEFAULT \'\',
        username TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_jobs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        root_voucher_id INTEGER NOT NULL,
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
    'CREATE TABLE dg_order_job_assignees (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        contact_id INTEGER NOT NULL,
        assigned_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        released_at TEXT NULL,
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
Database::pdo()->exec(
    'CREATE TABLE dg_teams (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_team_assets (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        team_id INTEGER NULL,
        parent_asset_id INTEGER NULL,
        kind TEXT NOT NULL DEFAULT \'device\',
        name TEXT NOT NULL DEFAULT \'\',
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
    'CREATE TABLE dg_order_job_equipment (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        team_asset_id INTEGER NOT NULL,
        start_date TEXT NOT NULL,
        end_date TEXT NULL,
        note TEXT NOT NULL DEFAULT \'\',
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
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
    'CREATE TABLE dg_order_job_passages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        fulfillment_status TEXT NOT NULL,
        started_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        ended_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_acceptance_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        passage_id INTEGER NOT NULL,
        label TEXT NOT NULL,
        is_required INTEGER NOT NULL DEFAULT 0,
        origin TEXT NOT NULL DEFAULT \'template\',
        is_fulfilled INTEGER NOT NULL DEFAULT 0,
        fulfilled_by INTEGER NULL,
        fulfilled_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_acceptance_photos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        item_id INTEGER NOT NULL,
        original_name TEXT NOT NULL DEFAULT \'\',
        stored_path TEXT NOT NULL DEFAULT \'\',
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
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
    "INSERT INTO dg_users (id, display_name, username) VALUES (1, 'Büro Beispiel', 'buero')"
);
Database::pdo()->exec(
    "INSERT INTO dg_contacts (
        id, company_name, display_name, phone_1, phone_2,
        address1_extra, address1_street, address1_postal, address1_city, address1_country
    ) VALUES
        (1, '', 'Anna Beispiel', '', '', '', '', '', '', 'DE'),
        (2, '', 'Bernd Beispiel', '', '', '', '', '', '', 'DE'),
        (10, 'Kunde Nord', 'Kunde Nord', '030 111', '030 222', 'Halle 2', 'Werkstrasse 4', '10115', 'Berlin', 'DE'),
        (11, '', 'Kunde Sued', '', '', '', '', '', '', 'DE')"
);
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, contact_id, description, delivery_date, invoice_number) VALUES
        (100, 10, 'Kopf Nord', '2026-12-30', 'AB-100'),
        (101, 11, 'Kopf Fremd', '2026-12-28', 'AB-101')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, due_date, title) VALUES
        (20, 100, 10, 'in_progress', '2026-12-24', 'Eigener offener Kopf'),
        (21, 101, 11, 'planned', NULL, 'Fremder Kopf')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_assignees (job_id, contact_id, released_at) VALUES
        (20, 1, NULL),
        (21, 2, NULL)"
);
Database::pdo()->exec("INSERT INTO dg_teams (id, name) VALUES (1, 'Montage')");
Database::pdo()->exec("INSERT INTO dg_stock_locations (id, code, name) VALUES (1, 'L1', 'Hauptlager')");
Database::pdo()->exec("INSERT INTO dg_stock_shelves (id, hall_id, code) VALUES (1, 1, 'R2')");
Database::pdo()->exec(
    "INSERT INTO dg_stock_places (id, shelf_id, location_id, hall_id, code) VALUES (9, 1, 1, 1, 'P4')"
);
Database::pdo()->exec(
    "INSERT INTO dg_team_assets (id, team_id, parent_asset_id, kind, name, inventory_no, license_plate, location_kind, stock_place_id, location_vehicle_id) VALUES
        (40, 1, NULL, 'vehicle', 'Transporter', 'F-40', 'B-DG 40', 'holder', NULL, NULL),
        (41, 1, NULL, 'device', 'Handy', 'H-41', '', 'holder', NULL, NULL),
        (42, 1, 40, 'device', 'Messgeraet', 'G-42', '', 'warehouse', 9, NULL),
        (43, 1, 40, 'device', 'Kamera', 'G-43', '', 'vehicle', NULL, 40),
        (44, 1, NULL, 'device', 'Bohrer', 'G-44', '', 'holder', NULL, NULL),
        (45, 1, NULL, 'device', 'Leiter', 'G-45', '', 'unknown', NULL, NULL),
        (46, 1, NULL, 'device', 'Funkgeraet', 'G-46', '', 'holder', NULL, NULL)"
);
Database::pdo()->exec(
    "INSERT INTO dg_team_asset_holders (team_asset_id, contact_id, held_from, held_until) VALUES
        (40, 1, '2026-12-20 08:00:00', NULL),
        (41, 1, '2026-12-20 08:00:00', NULL),
        (44, 2, '2026-12-20 08:00:00', NULL),
        (45, 1, '2026-12-01 08:00:00', '2026-12-21 18:00:00'),
        (46, 2, '2026-12-20 08:00:00', NULL)"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_equipment (job_id, team_asset_id, start_date, note) VALUES
        (20, 42, '2026-12-22', 'mitnehmen'),
        (20, 43, '2026-12-22', 'liegt im Wagen'),
        (20, 44, '2026-12-22', 'fremdes Mittel am eigenen Auftrag'),
        (21, 46, '2026-12-22', 'nur am fremden Auftrag')"
);
Database::pdo()->exec("INSERT INTO dg_calendar_articles (id, stock_qty) VALUES (5, 12)");

$modulesOn = [
    'enabled' => true,
    'modules' => [
        'dispatch' => false,
        'time_material' => false,
        'equipment' => true,
        'checklist' => false,
    ],
];
SettingsStore::$values['order_fulfillment'] = $modulesOn;

assertMaa5a(TeamAssetLocationService::schemaReady(), 'Ortsschema ist lesbar');

$own = MobileStaffApi::inventoryPayload(1);
$ownItems = $own['items'] ?? null;
assertMaa5a(is_array($ownItems), 'Inventar liefert eine Liste');
assertMaa5a(count($ownItems) === 2, 'nur offene eigene Halterschaft');
assertMaa5a(maa5aHasAsset($ownItems, 40), 'eigenes Fahrzeug ist sichtbar');
assertMaa5a(maa5aHasAsset($ownItems, 41), 'eigenes Handy ist sichtbar');
assertMaa5a(!maa5aHasAsset($ownItems, 44), 'fremdes Inventar fehlt');
assertMaa5a(!maa5aHasAsset($ownItems, 45), 'beendete Halterschaft fehlt');
assertMaa5a(!maa5aHasAsset($ownItems, 42), 'Mittel am eigenen Auftrag ohne eigene Halterschaft fehlt in der Inventarliste');
assertMaa5a(!maa5aHasAsset($ownItems, 46), 'fremdes Inventar ohne eigenen Auftrag fehlt');

$vehicle = null;
$phone = null;
foreach ($ownItems as $item) {
    if ((int) ($item['id'] ?? 0) === 40) {
        $vehicle = $item;
    }
    if ((int) ($item['id'] ?? 0) === 41) {
        $phone = $item;
    }
}
assertMaa5a(is_array($vehicle) && ($vehicle['license_plate'] ?? '') === 'B-DG 40', 'Fahrzeug nennt das Kennzeichen');
assertMaa5a(is_array($vehicle) && ($vehicle['kind_label'] ?? '') === 'Fahrzeug', 'Fahrzeug nennt die Art');
assertMaa5a(is_array($phone) && ($phone['name'] ?? '') === 'Handy', 'Handy nennt den Namen');
assertMaa5a(is_array($phone) && ($phone['inventory_no'] ?? '') === 'H-41', 'Handy nennt die Inventarnummer');
assertMaa5a(is_array($phone) && ($phone['license_plate'] ?? '') === '', 'Gerät trägt kein Kennzeichen');
assertMaa5a(!maa5aJsonHasAmount($own), 'Inventar enthält keine Beträge');

$other = MobileStaffApi::inventoryPayload(2);
$otherItems = $other['items'] ?? null;
assertMaa5a(is_array($otherItems) && count($otherItems) === 2, 'anderer Kontakt sieht nur die eigene Halterschaft');
assertMaa5a(maa5aHasAsset($otherItems, 44) && maa5aHasAsset($otherItems, 46), 'fremde Halterschaft bleibt beim anderen Kontakt');
assertMaa5a(!maa5aHasAsset($otherItems, 40) && !maa5aHasAsset($otherItems, 41), 'eigene Halterschaft des ersten Kontakts fehlt beim anderen');

assertMaa5a(MobileStaffApi::jobFilePayload(1, 21) === null, 'fremder Kopf bleibt verborgen');
$file = MobileStaffApi::jobFilePayload(1, 20);
assertMaa5a(is_array($file), 'eigene offene Zuweisung liefert die Akte');
$equipment = $file['equipment'] ?? null;
assertMaa5a(is_array($equipment) && count($equipment) === 3, 'Einsatzmittel des eigenen Auftrags');

$hints = [];
foreach ($equipment as $row) {
    assertMaa5a(is_array($row) && array_key_exists('location_hint', $row), 'jedes Mittel hat den Fundhinweis');
    $hints[] = (string) ($row['location_hint'] ?? '');
}
assertMaa5a(
    in_array('Das benötigte Gerät liegt in Lager Hauptlager, Regal R2, Platz P4.', $hints, true),
    'Lager nennt Lager, Regal und Platz'
);
assertMaa5a(
    in_array('Das benötigte Gerät liegt im Fahrzeug B-DG 40.', $hints, true),
    'Fahrzeug nennt das Kennzeichen'
);
assertMaa5a(
    in_array('Das benötigte Gerät ist beim Halter Bernd Beispiel.', $hints, true),
    'Mittel am eigenen Auftrag zeigt den Ort, auch ohne eigene Halterschaft'
);
assertMaa5a(!maa5aJsonHasAmount($file), 'Akte enthält keine Beträge');

Database::pdo()->exec(
    "UPDATE dg_team_assets SET location_kind = 'warehouse', stock_place_id = 9, location_vehicle_id = NULL WHERE id = 40"
);
$afterReturn = MobileStaffApi::jobFilePayload(1, 20);
$afterHints = [];
foreach (($afterReturn['equipment'] ?? []) as $row) {
    if (is_array($row)) {
        $afterHints[] = (string) ($row['location_hint'] ?? '');
    }
}
assertMaa5a(
    in_array('Das benötigte Gerät liegt im Fahrzeug B-DG 40.', $afterHints, true),
    'Fahrzeug zurück und Gerät weiter am Fahrzeug nennt weiter das Kennzeichen'
);

$stock = (float) Database::pdo()->query('SELECT stock_qty FROM dg_calendar_articles WHERE id = 5')->fetchColumn();
MobileStaffApi::inventoryPayload(1);
MobileStaffApi::jobFilePayload(1, 20);
$stockAfter = (float) Database::pdo()->query('SELECT stock_qty FROM dg_calendar_articles WHERE id = 5')->fetchColumn();
assertMaa5a($stock === 12.0 && $stockAfter === 12.0, 'Lesen ändert keinen Artikelbestand');

SettingsStore::$values['order_fulfillment'] = ['enabled' => false];
$stillHeld = MobileStaffApi::inventoryPayload(1);
assertMaa5a(is_array($stillHeld['items'] ?? null) && count($stillHeld['items']) === 2, 'persönliches Inventar bleibt bei ausgeschalteter Auftragsbearbeitung');
assertMaa5a(MobileStaffApi::jobFilePayload(1, 20) === null, 'Hauptswitch aus liefert keine Akte');

SettingsStore::$values['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'dispatch' => false,
        'time_material' => false,
        'equipment' => false,
        'checklist' => false,
    ],
];
$slim = MobileStaffApi::jobFilePayload(1, 20);
assertMaa5a(is_array($slim) && ($slim['equipment'] ?? null) === [], 'Einsatzmittel aus blendet Mittel und Fundhinweis aus');
$heldWhenEquipmentOff = MobileStaffApi::inventoryPayload(1);
assertMaa5a(
    is_array($heldWhenEquipmentOff['items'] ?? null) && count($heldWhenEquipmentOff['items']) === 2,
    'persönliches Inventar bleibt, wenn Einsatzmittel aus sind'
);

echo "MAA5a Selftest bestanden.\n";
