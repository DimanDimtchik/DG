<?php
declare(strict_types=1);

/**
 * AB12b — Einsatzmittel am Vorgang. Ohne fremde Instanz-DB.
 * Quelle ist das Team-Inventar. Kein Lagerabgang, keine AfA, keine Kostenzeile.
 *
 * Usage: php bin/auftragsbearbeitung-ab12b-selftest.php
 */

final class Ab12bSqlitePdo extends PDO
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

function assertAb12b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$migrationName = '179_order_job_equipment.sql';
$path = $root . '/database/migrations/' . $migrationName;
assertAb12b(is_file($path), $migrationName . ' ist vorhanden');
assertAb12b(is_file($root . '/database/migrations/178_order_job_material.sql'), 'Vorgänger 178 ist vorhanden');

$files = glob($root . '/database/migrations/*.sql') ?: [];
assertAb12b(
    count(array_filter($files, static fn (string $file): bool => str_starts_with(basename($file), '179_'))) === 1,
    'genau eine Migration 179'
);

$sql = (string) file_get_contents($path);
assertAb12b(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_order_job_equipment'), 'Tabelle dg_order_job_equipment');
foreach (['job_id', 'team_asset_id', 'start_date', 'end_date', 'note', 'created_at', 'created_by'] as $column) {
    assertAb12b(str_contains($sql, $column), 'Einsatzmittelspalte ' . $column);
}
assertAb12b(!preg_match('/\bINSERT\b/i', $sql), 'kein Backfill');
assertAb12b(!preg_match('/\b(unit_cost|amount|cost)\b/i', $sql), 'keine Bewertung in der Zeile');
assertAb12b(!preg_match('/\b(UPDATE|DELETE FROM|ALTER TABLE)\s+dg_(stock|fixed_asset|calendar_articles|team_assets)/i', $sql), 'Migration ändert weder Lager noch Anlagen noch Inventar');
assertAb12b(str_contains($sql, 'ON DELETE RESTRICT'), 'Einsatzmittel bleibt am Kopf und am Inventar');
assertAb12b(!str_contains($sql, 'dg_order_job_snapshots'), 'keine Snapshottabelle');

$runner = (string) file_get_contents($root . '/src/Database/MigrationRunner.php');
assertAb12b(substr_count($runner, $migrationName) >= 2, 'MigrationRunner kennt 179 in Heuristik und bekannten IDs');
assertAb12b(str_contains($runner, "tableExists(\$pdo, 'dg_order_job_equipment')"), 'Heuristik prüft dg_order_job_equipment');

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertAb12b(str_contains($autoload, 'OrderJobEquipmentService'), 'Autoload kennt den Einsatzmitteldienst');

$settingsSrc = (string) file_get_contents($root . '/src/Settings/OrderFulfillmentSettings.php');
assertAb12b(str_contains($settingsSrc, "'equipment'"), 'Einstellungen kennen den Baustein Einsatzmittel');
$defaults = OrderFulfillmentSettings::defaults();
assertAb12b(($defaults['modules']['equipment'] ?? true) === false, 'Einsatzmittel Standard aus');
assertAb12b((OrderFulfillmentSettings::moduleLabels()['equipment'] ?? '') === 'Einsatzmittel', 'Sichtbarer Name Einsatzmittel');

$service = (string) file_get_contents($root . '/src/Order/OrderJobEquipmentService.php');
assertAb12b(!preg_match('/INSERT INTO dg_stock_movements/i', $service), 'Dienst schreibt keine Lagerbewegung');
assertAb12b(!preg_match('/UPDATE dg_calendar_articles/i', $service), 'Dienst ändert keinen Artikelbestand');
assertAb12b(!preg_match('/dg_fixed_asset/i', $service), 'Dienst fasst das Anlagenbuch nicht an');
assertAb12b(!preg_match('/OrderJobResultService/i', $service), 'Dienst schreibt keine Ergebniszeile');

$teamSrc = (string) file_get_contents($root . '/src/Hr/TeamRepository.php');
assertAb12b(str_contains($teamSrc, 'listAssetsForAssignment'), 'Team-Inventar wird gelesen');
assertAb12b(!preg_match('/DELETE FROM dg_team_assets WHERE team_id/i', $teamSrc), 'Teamspeichern löscht das Inventar nicht pauschal');

$resultSrc = (string) file_get_contents($root . '/src/Order/OrderJobResultService.php');
assertAb12b(!str_contains($resultSrc, 'equipment'), 'Auftragsergebnis bekommt keine Kostenzeile für Einsatzmittel');

Database::$pdo = new Ab12bSqlitePdo('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

Database::pdo()->exec(
    'CREATE TABLE dg_departments (
        id TEXT PRIMARY KEY,
        name TEXT NOT NULL DEFAULT \'\'
    )'
);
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
    'CREATE TABLE dg_order_job_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        kind TEXT NOT NULL DEFAULT \'\',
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
        notes TEXT NULL,
        sort_order INTEGER NOT NULL DEFAULT 0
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
    'CREATE TABLE dg_calendar_articles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT NOT NULL DEFAULT \'\',
        stock_qty REAL NOT NULL DEFAULT 0
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_stock_movements (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        article_id INTEGER NOT NULL,
        quantity REAL NOT NULL DEFAULT 0
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_fixed_assets (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL DEFAULT \'\'
    )'
);

Database::pdo()->exec("INSERT INTO dg_departments (id, name) VALUES ('buero', 'Büro')");
Database::pdo()->exec("INSERT INTO dg_contacts (id, display_name, contact_role) VALUES (11, 'Kunde Nord', 'kunde')");
Database::pdo()->exec("INSERT INTO dg_users (id, username, display_name) VALUES (7, 'anna', 'Anna Büro')");
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, document_kind, document_status, contact_id, description, delivery_date, invoice_number)
     VALUES
        (100, 'work_order', 'sent', 11, 'Montage Nord', '2026-12-18', 'AU-100'),
        (101, 'work_order', 'sent', 11, 'Montage Süd', '2026-12-19', 'AU-101')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, title)
     VALUES
        (1, 100, 11, 'in_progress', ''),
        (2, 101, 11, 'planned', '')"
);
Database::pdo()->exec(
    "INSERT INTO dg_teams (id, department_id, name, is_active) VALUES (3, 'buero', 'Montage', 1)"
);
Database::pdo()->exec(
    "INSERT INTO dg_team_assets (id, team_id, parent_asset_id, kind, name, inventory_no, sort_order) VALUES
        (40, 3, NULL, 'vehicle', 'Transporter', 'F-40', 1),
        (41, 3, 40, 'device', 'Bohrhammer', 'G-41', 2),
        (42, 3, NULL, 'other', 'Leiter', '', 3)"
);
Database::pdo()->exec("INSERT INTO dg_calendar_articles (id, title, stock_qty) VALUES (20, 'Kabel', 12)");
Database::pdo()->exec("INSERT INTO dg_stock_movements (id, article_id, quantity) VALUES (50, 20, -2)");
Database::pdo()->exec("INSERT INTO dg_fixed_assets (id, name) VALUES (9, 'Transporter Buch')");

$stockBefore = Database::pdo()->query('SELECT id, stock_qty FROM dg_calendar_articles ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$movesBefore = Database::pdo()->query('SELECT id, article_id, quantity FROM dg_stock_movements ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$assetsBefore = Database::pdo()->query('SELECT id, name FROM dg_fixed_assets ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$statusBefore = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 100')->fetchColumn();

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['equipment' => false],
];
assertAb12b(OrderJobEquipmentService::moduleOn() === false, 'Ohne Baustein bleiben die Einsatzmittel aus');
$blocked = false;
try {
    OrderJobEquipmentService::add(1, [
        'team_asset_id' => 41,
        'start_date' => '2026-12-18',
    ], 7);
} catch (InvalidArgumentException $e) {
    $blocked = str_contains($e->getMessage(), 'ausgeschaltet');
}
assertAb12b($blocked, 'Ausgeschalteter Baustein speichert kein Einsatzmittel');
assertAb12b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_equipment')->fetchColumn() === 0, 'Ohne Baustein bleibt die Tabelle leer');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['equipment' => true],
];
assertAb12b(OrderJobEquipmentService::moduleOn() === true, 'Baustein Einsatzmittel schaltet die Zuordnung ein');

$options = OrderJobEquipmentService::assetOptions();
$labels = array_map(static fn (array $row): string => (string) ($row['label'] ?? ''), $options);
assertAb12b(in_array('Montage · Gerät · Bohrhammer · G-41', $labels, true), 'Auswahl zeigt Team, Art, Name und Inventarnummer');
assertAb12b(in_array('Montage · Sonstiges · Leiter · ohne Inventarnummer', $labels, true), 'Werkzeug ohne Anlagenkarte steht zur Auswahl');

$saved = OrderJobEquipmentService::add(1, [
    'team_asset_id' => 41,
    'start_date' => '2026-12-18',
    'note' => 'Baustelle Nord',
], 7);
assertAb12b(($saved['id'] ?? 0) > 0, 'Einsatzmittelzeile wird angelegt');
assertAb12b(($saved['overlap_hint'] ?? 'x') === '', 'Erste Zuordnung hat keinen Überschneidungshinweis');

$stored = Database::pdo()->query(
    'SELECT team_asset_id, start_date, end_date, note FROM dg_order_job_equipment WHERE id = ' . (int) $saved['id']
)->fetch(PDO::FETCH_ASSOC);
assertAb12b(is_array($stored), 'Gespeicherte Zeile ist lesbar');
assertAb12b((int) ($stored['team_asset_id'] ?? 0) === 41, 'Zeile zeigt auf das Team-Inventar');
assertAb12b(($stored['end_date'] ?? null) === null || (string) $stored['end_date'] === '', 'Ende bleibt leer, solange zugeordnet');
assertAb12b((string) ($stored['note'] ?? '') === 'Baustelle Nord', 'Notiz bleibt stehen');

$overlap = OrderJobEquipmentService::add(2, [
    'team_asset_id' => 41,
    'start_date' => '2026-12-19',
    'end_date' => '2026-12-20',
], 7);
assertAb12b(($overlap['id'] ?? 0) > 0, 'Überschneidung darf gespeichert werden');
assertAb12b(str_contains((string) ($overlap['overlap_hint'] ?? ''), 'anderen offenen Auftrag'), 'Überschneidung zeigt einen Hinweis');
assertAb12b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_equipment WHERE job_id = 1')->fetchColumn() === 1, 'Die andere Zuordnung bleibt');

$otherPeriod = OrderJobEquipmentService::add(2, [
    'team_asset_id' => 40,
    'start_date' => '2026-12-10',
    'end_date' => '2026-12-11',
], 7);
assertAb12b(($otherPeriod['overlap_hint'] ?? 'x') === '', 'Anderer Zeitraum desselben Mittels hat keinen Hinweis');

OrderJobEquipmentService::release(1, (int) $saved['id'], 7, '2026-12-21');
$released = Database::pdo()->query(
    'SELECT end_date FROM dg_order_job_equipment WHERE id = ' . (int) $saved['id']
)->fetchColumn();
assertAb12b((string) $released === '2026-12-21', 'Freigeben setzt das Ende');
assertAb12b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_equipment WHERE id = ' . (int) $saved['id'])->fetchColumn() === 1, 'Freigegebene Zeile bleibt lesbar');
assertAb12b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_team_assets WHERE id = 41')->fetchColumn() === 1, 'Das Mittel bleibt am Team');

$again = false;
try {
    OrderJobEquipmentService::release(1, (int) $saved['id'], 7, '2026-12-22');
} catch (InvalidArgumentException $e) {
    $again = str_contains($e->getMessage(), 'freigegeben');
}
assertAb12b($again, 'Zweites Freigeben wird abgelehnt');

$rows = OrderJobEquipmentService::listForJob(1);
assertAb12b(count($rows) === 1, 'Eine Einsatzmittelzeile ist am ersten Auftrag lesbar');
assertAb12b(($rows[0]['label'] ?? '') === 'Montage · Gerät · Bohrhammer · G-41', 'Zeile zeigt Team, Art, Name und Inventarnummer');
assertAb12b(($rows[0]['end_date'] ?? '') === '2026-12-21', 'Freigegebene Zeile zeigt das Ende');
assertAb12b(empty($rows[0]['open']), 'Freigegebene Zeile ist nicht mehr offen');

$teamSaved = TeamRepository::save([
    'department_id' => 'buero',
    'name' => 'Montage',
    'is_active' => '1',
    'assets' => [
        [
            'id' => 40,
            'temp_key' => 'a0',
            'kind' => 'vehicle',
            'name' => 'Transporter neu',
            'inventory_no' => 'F-40',
            'parent_temp' => '',
        ],
        [
            'id' => 41,
            'temp_key' => 'a1',
            'kind' => 'device',
            'name' => 'Bohrhammer',
            'inventory_no' => 'G-41',
            'parent_temp' => 'a0',
        ],
        [
            'id' => 42,
            'temp_key' => 'a2',
            'kind' => 'other',
            'name' => 'Leiter',
            'inventory_no' => '',
            'parent_temp' => '',
        ],
    ],
], 3, 7);
assertAb12b((int) ($teamSaved['id'] ?? 0) === 3, 'Team lässt sich weiter speichern');
$keptId = (int) Database::pdo()->query("SELECT id FROM dg_team_assets WHERE inventory_no = 'G-41'")->fetchColumn();
assertAb12b($keptId === 41, 'Speichern des Teams vergibt die Inventarnummer nicht neu');
$vehicleName = (string) Database::pdo()->query('SELECT name FROM dg_team_assets WHERE id = 40')->fetchColumn();
assertAb12b($vehicleName === 'Transporter neu', 'Name des Inventars darf sich ändern, die Nummer bleibt');
$parentKept = (int) Database::pdo()->query('SELECT parent_asset_id FROM dg_team_assets WHERE id = 41')->fetchColumn();
assertAb12b($parentKept === 40, 'Gerät bleibt demselben Fahrzeug zugeordnet');

$removeBlocked = false;
try {
    TeamRepository::save([
        'department_id' => 'buero',
        'name' => 'Montage',
        'is_active' => '1',
        'assets' => [
            [
                'id' => 40,
                'temp_key' => 'a0',
                'kind' => 'vehicle',
                'name' => 'Transporter neu',
                'inventory_no' => 'F-40',
            ],
        ],
    ], 3, 7);
} catch (InvalidArgumentException $e) {
    $removeBlocked = str_contains($e->getMessage(), 'Auftrag');
}
assertAb12b($removeBlocked, 'Zugeordnetes Inventar lässt sich am Team nicht entfernen');
assertAb12b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_team_assets WHERE id = 41')->fetchColumn() === 1, 'Zugeordnetes Inventar bleibt nach dem abgelehnten Speichern');

$stockAfter = Database::pdo()->query('SELECT id, stock_qty FROM dg_calendar_articles ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$movesAfter = Database::pdo()->query('SELECT id, article_id, quantity FROM dg_stock_movements ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$assetsAfter = Database::pdo()->query('SELECT id, name FROM dg_fixed_assets ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
assertAb12b($stockAfter === $stockBefore, 'Speichern ändert keinen Artikelbestand');
assertAb12b($movesAfter === $movesBefore, 'Speichern legt keine Lagerbewegung an');
assertAb12b($assetsAfter === $assetsBefore, 'Speichern ändert das Anlagenbuch nicht');

$statusAfter = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 100')->fetchColumn();
assertAb12b($statusAfter === $statusBefore && $statusAfter === 'sent', 'Einsatzmittel ändern den Belegstatus nicht');
$jobStatus = (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 1')->fetchColumn();
assertAb12b($jobStatus === 'in_progress', 'Einsatzmittel ändern den Bearbeitungsstand nicht');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb12b(str_contains($view, 'OrderJobEquipmentService::moduleOn'), 'Akte fragt den Baustein Einsatzmittel');
assertAb12b(str_contains($view, 'name="order_job_equipment_save"'), 'Akte sendet das Einsatzmittel');
assertAb12b(str_contains($view, 'name="order_job_equipment_release"'), 'Akte kann freigeben');
assertAb12b(str_contains($view, 'name="team_asset_id"'), 'Akte wählt das Mittel');
assertAb12b(str_contains($view, 'name="start_date"'), 'Akte erfasst den Beginn');
assertAb12b(str_contains($view, 'class="dg-form"'), 'Einsatzmittelformular nutzt dg-form');
assertAb12b(str_contains($view, 'dg-form-actions'), 'Speichern steht in dg-form-actions');
assertAb12b(str_contains($view, 'dg-panel'), 'Einsatzmittel stehen in dg-panel');
assertAb12b(str_contains($view, 'ändert keinen Bestand'), 'Hinweis: kein Bestandswechsel');
assertAb12b(!str_contains($view, 'name="document_status"'), 'Akte ändert den Belegstatus nicht');
assertAb12b(!preg_match('/\bAB\d/', $view), 'Akte ohne Plan-Codes');
assertAb12b(!str_contains($view, 'dg_order_job_snapshots'), 'Akte baut keinen Snapshot');

$teamForm = (string) file_get_contents($root . '/views/modules/hr-team-form.php');
assertAb12b(str_contains($teamForm, '[id]'), 'Teamformular sendet die Inventarnummer der Zeile');

$index = (string) file_get_contents($root . '/index.php');
assertAb12b(str_contains($index, 'order_job_equipment_save'), 'Routing speichert das Einsatzmittel');
assertAb12b(str_contains($index, 'order_job_equipment_release'), 'Routing gibt das Einsatzmittel frei');
assertAb12b(str_contains($index, 'OrderJobEquipmentService::add'), 'Routing ruft das Speichern');
assertAb12b(str_contains($index, 'OrderJobEquipmentService::release'), 'Routing ruft das Freigeben');

$orderJobFile = OrderJobService::fileById(1);
$orderJobCanOpenVoucher = false;
$orderJobCanOpenContact = false;
$flash = null;
$dbConnected = true;
$user = null;
SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['equipment' => true, 'stats' => false, 'time_material' => false],
];
ob_start();
require $root . '/views/modules/auftrag.php';
$html = (string) ob_get_clean();
assertAb12b(str_contains($html, 'Einsatzmittel'), 'Gerenderte Akte zeigt die Einsatzmittel');
assertAb12b(str_contains($html, 'Montage · Gerät · Bohrhammer · G-41'), 'Gerenderte Akte zeigt das Mittel');
assertAb12b(str_contains($html, 'name="order_job_equipment_save"'), 'Gerenderte Akte kann Einsatzmittel speichern');
assertAb12b(str_contains($html, 'dg-form-actions'), 'Gerenderte Einsatzmittel stehen in dg-form-actions');
assertAb12b(str_contains($html, 'Freigegeben'), 'Gerenderte Akte zeigt die Freigabe');
assertAb12b(str_contains($html, 'anderen offenen Auftrag'), 'Gerenderte Akte zeigt den Überschneidungshinweis');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['equipment' => false],
];
ob_start();
require $root . '/views/modules/auftrag.php';
$offHtml = (string) ob_get_clean();
assertAb12b(!str_contains($offHtml, 'name="order_job_equipment_save"'), 'Ausgeschalteter Baustein blendet die Einsatzmittelmaske aus');
assertAb12b(!str_contains($offHtml, 'Bohrhammer'), 'Ausgeschalteter Baustein blendet die Einsatzmittelzeilen aus');
assertAb12b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_equipment')->fetchColumn() === 3, 'Ausblenden löscht die Einsatzmittel nicht');

echo "AB12b Selftest bestanden.\n";
