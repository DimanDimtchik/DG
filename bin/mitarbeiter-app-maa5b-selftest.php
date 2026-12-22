<?php
declare(strict_types=1);

/**
 * MAA5b — Staff-API meldet den Ort eines gehaltenen oder am offenen Auftrag hängenden Mittels.
 * Die Meldung schreibt die Ortshistorie. Fremdes Mittel wird abgelehnt.
 * Artikelbestand bleibt unverändert. Ohne fremde Instanz-DB. Noch keine App-Maske.
 *
 * Usage: php bin/mitarbeiter-app-maa5b-selftest.php
 */

final class Maa5bSqlitePdo extends PDO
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

function assertMaa5b(bool $ok, string $msg): void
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
function maa5bJsonHasAmount(array $payload): bool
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

function maa5bHistoryCount(int $assetId): int
{
    $stmt = Database::pdo()->prepare(
        'SELECT COUNT(*) FROM dg_team_asset_location_events WHERE team_asset_id = :id'
    );
    $stmt->execute(['id' => $assetId]);

    return (int) $stmt->fetchColumn();
}

/**
 * @return array<string, mixed>|null
 */
function maa5bLastHistory(int $assetId): ?array
{
    $stmt = Database::pdo()->prepare(
        'SELECT id, prev_location_kind, location_kind, stock_place_id, location_vehicle_id,
                contact_id, created_by, note, created_at
         FROM dg_team_asset_location_events
         WHERE team_asset_id = :id
         ORDER BY id DESC
         LIMIT 1'
    );
    $stmt->execute(['id' => $assetId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : null;
}

function maa5bLocationKind(int $assetId): string
{
    $stmt = Database::pdo()->prepare('SELECT location_kind FROM dg_team_assets WHERE id = :id');
    $stmt->execute(['id' => $assetId]);

    return (string) $stmt->fetchColumn();
}

$plan = (string) file_get_contents($root . '/docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md');
assertMaa5b(preg_match('/\|\s*MAA5b\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA5b ab');
assertMaa5b(preg_match('/\|\s*MAA5c\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt das Inventar in der App ab');
assertMaa5b(str_contains($plan, 'Nächste Mini-ID: **MAA6a**'), 'Plan nennt MAA6a als nächsten Schritt');

$apiPath = $root . '/src/Mobile/MobileStaffApi.php';
assertMaa5b(is_file($apiPath), 'Staff-API ist vorhanden');
$api = (string) file_get_contents($apiPath);
assertMaa5b(str_contains($api, "\$inventoryAction === 'location'"), 'Ort melden hat einen eigenen Pfad');
assertMaa5b(str_contains($api, 'reportInventoryLocation'), 'Staff-API meldet den Ort');
assertMaa5b(str_contains($api, 'TeamRepository::reportLocationByContact'), 'Ort und Historie laufen über den bestehenden Inventardienst');
assertMaa5b(str_contains($api, "REQUEST_METHOD'] ?? '') === 'POST'"), 'Ort melden ist ein POST');
assertMaa5b(str_contains($api, "MobileApi::fail(404, 'Inventar nicht gefunden.'"), 'fremdes Mittel antwortet mit 404');
assertMaa5b(str_contains($api, 'held_until IS NULL'), 'nur offene Halterschaft darf melden');
assertMaa5b(str_contains($api, 'released_at IS NULL'), 'nur offene Auftragszuweisung darf melden');
assertMaa5b(!preg_match('/DELETE\s+FROM\s+dg_team_asset_location_events/i', $api), 'Staff-API löscht keine Ortshistorie');
assertMaa5b(!preg_match('/UPDATE\s+dg_calendar_articles|INSERT\s+INTO\s+dg_stock_movements/i', $api), 'Staff-API bucht keinen Bestand');
assertMaa5b(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $api), 'Staff-API ohne Tenant-Hardcode');
assertMaa5b(!preg_match("/'(message|location_hint|kind_label)'\s*=>\s*'[^']*MAA[0-9]/", $api), 'Antworttext ohne Plan-Code');

$teamSrc = (string) file_get_contents($root . '/src/Hr/TeamRepository.php');
assertMaa5b(str_contains($teamSrc, 'function reportLocationByContact('), 'Inventardienst schreibt die Meldung');
assertMaa5b(str_contains($teamSrc, 'INSERT INTO dg_team_asset_location_events'), 'Meldung hängt die Ortshistorie an');
assertMaa5b(str_contains($teamSrc, 'contact_id'), 'Historie kann den Kontakt tragen');
assertMaa5b(!preg_match('/DELETE\s+FROM\s+dg_team_asset_location_events/i', $teamSrc), 'Ortshistorie wird nicht gelöscht');
assertMaa5b(!preg_match('/UPDATE\s+dg_calendar_articles|INSERT\s+INTO\s+dg_stock_movements/i', $teamSrc), 'Meldung bucht keinen Bestand');

$index = (string) file_get_contents($root . '/index.php');
assertMaa5b(!str_contains($index, '/api/mobile/staff/inventory'), 'Ort melden liegt in der Staff-API, nicht in index.php');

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
assertMaa5b($appHit, 'Mitarbeiter-App meldet den Ort');

require $root . '/src/Settings/OrderFulfillmentSettings.php';
require $root . '/src/Order/OrderJobRepository.php';
require $root . '/src/Order/OrderJobService.php';
require $root . '/src/Order/OrderJobEquipmentService.php';
require $root . '/src/Hr/TeamRepository.php';
require $root . '/src/Hr/TeamAssetLocationService.php';
require $root . '/src/Mobile/MobileStaffApi.php';

Database::$pdo = new Maa5bSqlitePdo('sqlite::memory:');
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
    'CREATE TABLE dg_contacts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        company_name TEXT NOT NULL DEFAULT \'\',
        display_name TEXT NOT NULL DEFAULT \'\',
        first_name TEXT NOT NULL DEFAULT \'\',
        last_name TEXT NOT NULL DEFAULT \'\'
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
        code TEXT NOT NULL,
        is_active INTEGER NOT NULL DEFAULT 1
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
    "INSERT INTO dg_contacts (id, company_name, display_name) VALUES
        (1, '', 'Anna Beispiel'),
        (2, '', 'Bernd Beispiel'),
        (10, 'Kunde Nord', 'Kunde Nord'),
        (11, '', 'Kunde Sued')"
);
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, contact_id, description, delivery_date, invoice_number) VALUES
        (100, 10, 'Kopf Nord', '2026-12-30', 'AB-100'),
        (101, 11, 'Kopf Fremd', '2026-12-28', 'AB-101'),
        (102, 10, 'Kopf fertig', '2026-12-20', 'AB-102')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, due_date, title) VALUES
        (20, 100, 10, 'in_progress', '2026-12-24', 'Eigener offener Kopf'),
        (21, 101, 11, 'planned', NULL, 'Fremder Kopf'),
        (22, 102, 10, 'closed', NULL, 'Eigener abgeschlossener Kopf')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_assignees (job_id, contact_id, released_at) VALUES
        (20, 1, NULL),
        (21, 2, NULL),
        (22, 1, NULL)"
);
Database::pdo()->exec("INSERT INTO dg_teams (id, name) VALUES (1, 'Montage')");
Database::pdo()->exec("INSERT INTO dg_stock_locations (id, code, name) VALUES (1, 'L1', 'Hauptlager')");
Database::pdo()->exec("INSERT INTO dg_stock_shelves (id, hall_id, code) VALUES (1, 1, 'R2')");
Database::pdo()->exec(
    "INSERT INTO dg_stock_places (id, shelf_id, location_id, hall_id, code, is_active) VALUES (9, 1, 1, 1, 'P4', 1)"
);
Database::pdo()->exec(
    "INSERT INTO dg_team_assets (id, team_id, parent_asset_id, kind, name, inventory_no, license_plate, location_kind, stock_place_id, location_vehicle_id) VALUES
        (40, 1, NULL, 'vehicle', 'Transporter', 'F-40', 'B-DG 40', 'holder', NULL, NULL),
        (41, 1, NULL, 'device', 'Handy', 'H-41', '', 'holder', NULL, NULL),
        (42, 1, 40, 'device', 'Messgeraet', 'G-42', '', 'warehouse', 9, NULL),
        (43, 1, 40, 'device', 'Kamera', 'G-43', '', 'vehicle', NULL, 40),
        (44, 1, NULL, 'device', 'Bohrer', 'G-44', '', 'holder', NULL, NULL),
        (45, 1, NULL, 'device', 'Leiter', 'G-45', '', 'unknown', NULL, NULL),
        (46, 1, NULL, 'device', 'Funkgeraet', 'G-46', '', 'holder', NULL, NULL),
        (47, 1, NULL, 'device', 'Lampe', 'G-47', '', 'unknown', NULL, NULL)"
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
    "INSERT INTO dg_order_job_equipment (job_id, team_asset_id, start_date, end_date, note) VALUES
        (20, 42, '2026-12-22', NULL, 'mitnehmen'),
        (20, 43, '2026-12-22', NULL, 'liegt im Wagen'),
        (20, 44, '2026-12-22', NULL, 'fremdes Mittel am eigenen Auftrag'),
        (21, 46, '2026-12-22', NULL, 'nur am fremden Auftrag'),
        (22, 47, '2026-12-18', NULL, 'nur am abgeschlossenen Auftrag')"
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

assertMaa5b(TeamAssetLocationService::schemaReady(), 'Ortsschema ist lesbar');
assertMaa5b(TeamRepository::locationSchemaReady(), 'Inventardienst sieht das Ortsschema');

$held = MobileStaffApi::reportInventoryLocation(1, 41, [
    'location_kind' => 'warehouse',
    'stock_place_id' => 9,
    'note' => 'zurückgelegt',
]);
assertMaa5b(is_array($held), 'gehaltenes Mittel darf den Ort melden');
assertMaa5b(($held['item']['location_kind'] ?? '') === 'warehouse', 'Meldung setzt den Lagerort');
assertMaa5b(
    ($held['item']['location_hint'] ?? '') === 'Das benötigte Gerät liegt in Lager Hauptlager, Regal R2, Platz P4.',
    'neuer Hinweis nennt Lager, Regal und Platz'
);
assertMaa5b(!maa5bJsonHasAmount($held), 'Meldung enthält keine Beträge');
assertMaa5b(maa5bHistoryCount(41) === 1, 'Meldung schreibt die Historie');
$firstHeld = maa5bLastHistory(41);
assertMaa5b(is_array($firstHeld) && (int) ($firstHeld['contact_id'] ?? 0) === 1, 'Historie nennt den Kontakt');
assertMaa5b(is_array($firstHeld) && ($firstHeld['created_by'] ?? null) === null, 'Historie der App hat keinen CRM-Benutzer');
assertMaa5b(is_array($firstHeld) && ($firstHeld['prev_location_kind'] ?? '') === 'holder', 'Historie hält den vorherigen Ort');
assertMaa5b(is_array($firstHeld) && ($firstHeld['location_kind'] ?? '') === 'warehouse', 'Historie hält den neuen Ort');
assertMaa5b(is_array($firstHeld) && trim((string) ($firstHeld['created_at'] ?? '')) !== '', 'Historie hat einen Zeitpunkt');
assertMaa5b(is_array($firstHeld) && ($firstHeld['note'] ?? '') === 'zurückgelegt', 'Historie hält den kurzen Text');

$again = MobileStaffApi::reportInventoryLocation(1, 41, [
    'location_kind' => 'holder',
    'note' => 'mitgenommen',
]);
assertMaa5b(is_array($again) && ($again['item']['location_kind'] ?? '') === 'holder', 'mitgenommen setzt den Ort beim Halter');
assertMaa5b(maa5bHistoryCount(41) === 2, 'zweite Meldung hängt eine weitere Historienzeile an');
$kept = Database::pdo()->query(
    'SELECT location_kind, note FROM dg_team_asset_location_events WHERE team_asset_id = 41 ORDER BY id ASC LIMIT 1'
)->fetch(PDO::FETCH_ASSOC);
assertMaa5b(is_array($kept) && ($kept['note'] ?? '') === 'zurückgelegt', 'erste Historienzeile bleibt stehen');

$onJob = MobileStaffApi::reportInventoryLocation(1, 42, [
    'location_kind' => 'vehicle',
    'location_vehicle_id' => 40,
]);
assertMaa5b(is_array($onJob), 'Mittel am eigenen offenen Auftrag darf den Ort melden');
assertMaa5b(($onJob['item']['location_kind'] ?? '') === 'vehicle', 'Meldung setzt den Fahrzeugort');
assertMaa5b(
    ($onJob['item']['location_hint'] ?? '') === 'Das benötigte Gerät liegt im Fahrzeug B-DG 40.',
    'Fahrzeugort nennt das Kennzeichen'
);
assertMaa5b(maa5bHistoryCount(42) === 1, 'Meldung am Auftrag schreibt die Historie');

$otherHeldOnJob = MobileStaffApi::reportInventoryLocation(1, 44, [
    'location_kind' => 'vehicle',
    'location_vehicle_id' => 40,
]);
assertMaa5b(is_array($otherHeldOnJob), 'Mittel am eigenen Auftrag darf gemeldet werden, auch wenn ein anderer Kontakt es hält');

assertMaa5b(
    MobileStaffApi::reportInventoryLocation(1, 46, [
        'location_kind' => 'warehouse',
        'stock_place_id' => 9,
    ]) === null,
    'fremdes Mittel wird abgelehnt'
);
assertMaa5b(maa5bHistoryCount(46) === 0, 'abgelehntes fremdes Mittel schreibt keine Historie');
assertMaa5b(maa5bLocationKind(46) === 'holder', 'abgelehntes fremdes Mittel behält seinen Ort');

assertMaa5b(
    MobileStaffApi::reportInventoryLocation(1, 45, [
        'location_kind' => 'warehouse',
        'stock_place_id' => 9,
    ]) === null,
    'beendete Halterschaft darf den Ort nicht melden'
);
assertMaa5b(
    MobileStaffApi::reportInventoryLocation(1, 47, [
        'location_kind' => 'warehouse',
        'stock_place_id' => 9,
    ]) === null,
    'Mittel nur am abgeschlossenen Auftrag darf den Ort nicht melden'
);

$missingPlace = false;
try {
    MobileStaffApi::reportInventoryLocation(1, 41, ['location_kind' => 'warehouse']);
} catch (InvalidArgumentException $e) {
    $missingPlace = str_contains($e->getMessage(), 'Lagerplatz');
}
assertMaa5b($missingPlace, 'Lagerort ohne Platz wird abgelehnt');
assertMaa5b(maa5bHistoryCount(41) === 2, 'abgelehnte Meldung schreibt keine weitere Historie');

$vehicleBack = MobileStaffApi::reportInventoryLocation(1, 40, [
    'location_kind' => 'warehouse',
    'stock_place_id' => 9,
]);
assertMaa5b(is_array($vehicleBack) && ($vehicleBack['item']['location_kind'] ?? '') === 'warehouse', 'Fahrzeug darf an den Lagerplatz zurück');
assertMaa5b(maa5bLocationKind(43) === 'vehicle', 'Rückkehr des Fahrzeugs lässt das Gerät im Fahrzeug');
$camera = TeamAssetLocationService::read(43);
assertMaa5b(
    is_array($camera) && ($camera['hint'] ?? '') === 'Das benötigte Gerät liegt im Fahrzeug B-DG 40.',
    'Gerät im zurückgekehrten Fahrzeug nennt weiter das Kennzeichen'
);

$stock = (float) Database::pdo()->query('SELECT stock_qty FROM dg_calendar_articles WHERE id = 5')->fetchColumn();
assertMaa5b($stock === 12.0, 'Meldung ändert keinen Artikelbestand');

SettingsStore::$values['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'dispatch' => false,
        'time_material' => false,
        'equipment' => false,
        'checklist' => false,
    ],
];
assertMaa5b(
    MobileStaffApi::reportInventoryLocation(1, 43, [
        'location_kind' => 'holder',
    ]) === null,
    'ohne Einsatzmittel darf ein nicht gehaltenes Auftragsmittel den Ort nicht melden'
);
$heldWhenEquipmentOff = MobileStaffApi::reportInventoryLocation(1, 41, [
    'location_kind' => 'warehouse',
    'stock_place_id' => 9,
]);
assertMaa5b(is_array($heldWhenEquipmentOff), 'gehaltenes Mittel bleibt meldbar, wenn Einsatzmittel aus sind');

SettingsStore::$values['order_fulfillment'] = ['enabled' => false];
$heldWhenJobsOff = MobileStaffApi::reportInventoryLocation(1, 40, [
    'location_kind' => 'holder',
]);
assertMaa5b(is_array($heldWhenJobsOff), 'gehaltenes Mittel bleibt meldbar, wenn die Auftragsbearbeitung aus ist');

echo "MAA5b Selftest bestanden.\n";
