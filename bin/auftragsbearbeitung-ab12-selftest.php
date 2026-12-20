<?php
declare(strict_types=1);

/**
 * AB12 — Material am Vorgang. Ohne fremde Instanz-DB.
 * EK wird beim Speichern festgehalten. Kein Lagerabgang.
 *
 * Usage: php bin/auftragsbearbeitung-ab12-selftest.php
 */

final class Ab12SqlitePdo extends PDO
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

function assertAb12(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$migrationName = '178_order_job_material.sql';
$path = $root . '/database/migrations/' . $migrationName;
assertAb12(is_file($path), $migrationName . ' ist vorhanden');
assertAb12(is_file($root . '/database/migrations/177_order_job_time.sql'), 'Vorgänger 177 ist vorhanden');

$files = glob($root . '/database/migrations/*.sql') ?: [];
assertAb12(
    count(array_filter($files, static fn (string $file): bool => str_starts_with(basename($file), '178_'))) === 1,
    'genau eine Migration 178'
);

$sql = (string) file_get_contents($path);
assertAb12(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_order_job_material'), 'Tabelle dg_order_job_material');
foreach (['job_id', 'article_id', 'quantity', 'unit_cost', 'source', 'stock_movement_id', 'created_at', 'created_by'] as $column) {
    assertAb12(str_contains($sql, $column), 'Materialspalte ' . $column);
}
assertAb12(str_contains($sql, "'stock'") && str_contains($sql, "'manual'"), 'Quelle stock oder manual');
assertAb12(!preg_match('/\bINSERT\b/i', $sql), 'kein Backfill');
assertAb12(!preg_match('/\b(UPDATE|DELETE FROM|ALTER TABLE)\s+dg_stock/i', $sql), 'Migration ändert das Lager nicht');
assertAb12(!preg_match('/\bUPDATE\s+dg_calendar_articles\b/i', $sql), 'Migration ändert keinen Artikelbestand');
assertAb12(str_contains($sql, 'ON DELETE RESTRICT'), 'Material bleibt am Kopf');
assertAb12(!str_contains($sql, 'dg_order_job_equipment'), 'keine Einsatzmitteltabelle');
assertAb12(!str_contains($sql, 'dg_order_job_snapshots'), 'keine Snapshottabelle');

$runner = (string) file_get_contents($root . '/src/Database/MigrationRunner.php');
assertAb12(substr_count($runner, $migrationName) >= 2, 'MigrationRunner kennt 178 in Heuristik und bekannten IDs');
assertAb12(str_contains($runner, "tableExists(\$pdo, 'dg_order_job_material')"), 'Heuristik prüft dg_order_job_material');

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertAb12(str_contains($autoload, 'OrderJobMaterialService'), 'Autoload kennt den Materialdienst');

$service = (string) file_get_contents($root . '/src/Order/OrderJobMaterialService.php');
assertAb12(str_contains($service, 'DepositMaterialCostService::fromVoucherItems'), 'Preferred-EK kommt aus dem bestehenden Materialdienst');
assertAb12(!preg_match('/INSERT INTO dg_stock_movements/i', $service), 'Dienst schreibt keine Lagerbewegung');
assertAb12(!preg_match('/UPDATE dg_calendar_articles/i', $service), 'Dienst ändert keinen Artikelbestand');

assertAb12(OrderJobMaterialService::normalizeQuantity('2,5') === '2.500', 'Menge mit Komma wird gelesen');
$badQty = false;
try {
    OrderJobMaterialService::normalizeQuantity('0');
} catch (InvalidArgumentException) {
    $badQty = true;
}
assertAb12($badQty, 'Menge null wird abgelehnt');
assertAb12(OrderJobMaterialService::lineLabel(2.0, null) === 'nicht erfasst', 'Fehlender EK bleibt nicht erfasst');
assertAb12(OrderJobMaterialService::lineLabel(2.0, 2.5) === '5,00 €', 'Menge mal EK ergibt die Bewertung');

Database::$pdo = new Ab12SqlitePdo('sqlite::memory:');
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
    'CREATE TABLE dg_calendar_articles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        article_number TEXT NOT NULL DEFAULT \'\',
        title TEXT NOT NULL DEFAULT \'\',
        is_active INTEGER NOT NULL DEFAULT 1,
        stock_qty REAL NOT NULL DEFAULT 0
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_article_purchase_sources (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        article_id INTEGER NOT NULL,
        supplier_contact_id INTEGER NULL,
        supplier_name TEXT NOT NULL DEFAULT \'\',
        purchase_price REAL NOT NULL DEFAULT 0,
        currency TEXT NOT NULL DEFAULT \'EUR\',
        order_url TEXT NOT NULL DEFAULT \'\',
        external_sku TEXT NOT NULL DEFAULT \'\',
        is_preferred INTEGER NOT NULL DEFAULT 0,
        sort_order INTEGER NOT NULL DEFAULT 0,
        note TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_stock_movements (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        article_id INTEGER NOT NULL,
        movement_date TEXT NOT NULL,
        quantity REAL NOT NULL DEFAULT 0,
        reason TEXT NOT NULL DEFAULT \'adjustment\',
        voucher_id INTEGER NULL,
        inventory_id INTEGER NULL,
        note TEXT NOT NULL DEFAULT \'\',
        created_by INTEGER NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_material (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        article_id INTEGER NOT NULL,
        quantity REAL NOT NULL,
        unit_cost REAL NULL,
        source TEXT NOT NULL DEFAULT \'manual\',
        stock_movement_id INTEGER NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);

Database::pdo()->exec("INSERT INTO dg_contacts (id, display_name, contact_role) VALUES (11, 'Kunde Nord', 'kunde')");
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
    "INSERT INTO dg_calendar_articles (id, article_number, title, is_active, stock_qty) VALUES
        (20, 'A-20', 'Kabel', 1, 12),
        (21, 'A-21', 'Schelle', 1, 4),
        (22, 'A-22', 'Altteil', 0, 1)"
);
Database::pdo()->exec(
    "INSERT INTO dg_article_purchase_sources (article_id, supplier_name, purchase_price, is_preferred, sort_order) VALUES
        (20, 'Lieferant Alt', 9.0000, 0, 1),
        (20, 'Lieferant Fest', 2.5000, 1, 2)"
);
Database::pdo()->exec(
    "INSERT INTO dg_stock_movements (id, article_id, movement_date, quantity, reason, note)
     VALUES
        (50, 20, '2026-12-18', -2, 'sale', 'Ausgang'),
        (51, 21, '2026-12-18', -1, 'sale', 'Andere Ware')"
);

$stockBefore = Database::pdo()->query('SELECT id, stock_qty FROM dg_calendar_articles ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$movesBefore = Database::pdo()->query('SELECT id, article_id, quantity, reason, note FROM dg_stock_movements ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$statusBefore = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 100')->fetchColumn();

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['time_material' => false],
];
assertAb12(OrderJobMaterialService::moduleOn() === false, 'Ohne Baustein bleibt das Material aus');
$blocked = false;
try {
    OrderJobMaterialService::add(1, [
        'article_id' => 20,
        'quantity' => '2',
        'source' => 'manual',
    ], 7);
} catch (InvalidArgumentException $e) {
    $blocked = str_contains($e->getMessage(), 'ausgeschaltet');
}
assertAb12($blocked, 'Ausgeschalteter Baustein speichert kein Material');
assertAb12((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_material')->fetchColumn() === 0, 'Ohne Baustein bleibt die Tabelle leer');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['time_material' => true],
];
assertAb12(OrderJobMaterialService::moduleOn() === true, 'Baustein Zeit und Material schaltet das Material ein');

$rowId = OrderJobMaterialService::add(1, [
    'article_id' => 20,
    'quantity' => '2',
    'source' => 'manual',
], 7);
assertAb12($rowId > 0, 'Materialzeile wird angelegt');

$stored = Database::pdo()->query('SELECT quantity, unit_cost, source, stock_movement_id FROM dg_order_job_material WHERE id = ' . $rowId)->fetch(PDO::FETCH_ASSOC);
assertAb12(is_array($stored), 'Gespeicherte Zeile ist lesbar');
assertAb12(abs((float) ($stored['unit_cost'] ?? 0) - 2.5) < 0.0001, 'Preferred-EK wird beim Speichern festgehalten');
assertAb12((string) ($stored['source'] ?? '') === 'manual', 'Manuelle Quelle bleibt stehen');
assertAb12(($stored['stock_movement_id'] ?? null) === null || (int) $stored['stock_movement_id'] === 0, 'Ohne Bezug bleibt die Lagerbewegung leer');

Database::pdo()->exec('UPDATE dg_article_purchase_sources SET purchase_price = 8.0000 WHERE article_id = 20 AND is_preferred = 1');
$afterPrice = Database::pdo()->query('SELECT unit_cost FROM dg_order_job_material WHERE id = ' . $rowId)->fetchColumn();
assertAb12(abs((float) $afterPrice - 2.5) < 0.0001, 'Spätere Preisänderung schreibt den festgehaltenen EK nicht um');

$missingId = OrderJobMaterialService::add(1, [
    'article_id' => 21,
    'quantity' => '1,5',
    'source' => 'manual',
], 7);
$missingCost = Database::pdo()->query('SELECT unit_cost FROM dg_order_job_material WHERE id = ' . $missingId)->fetchColumn();
assertAb12($missingCost === null || $missingCost === '', 'Fehlender EK darf gespeichert werden und bleibt leer');

$stockId = OrderJobMaterialService::add(1, [
    'article_id' => 20,
    'quantity' => '1',
    'source' => 'stock',
    'stock_movement_id' => 50,
], 7);
assertAb12($stockId > 0, 'Lagerquelle mit passender Bewegung wird gespeichert');
$newCost = Database::pdo()->query('SELECT unit_cost FROM dg_order_job_material WHERE id = ' . $stockId)->fetchColumn();
assertAb12(abs((float) $newCost - 8.0) < 0.0001, 'Neue Zeile nimmt den dann gültigen Preferred-EK');

$wrongMove = false;
try {
    OrderJobMaterialService::add(1, [
        'article_id' => 20,
        'quantity' => '1',
        'source' => 'stock',
        'stock_movement_id' => 51,
    ], 7);
} catch (InvalidArgumentException $e) {
    $wrongMove = str_contains($e->getMessage(), 'Artikel');
}
assertAb12($wrongMove, 'Lagerbewegung eines anderen Artikels wird abgelehnt');

$manualMove = false;
try {
    OrderJobMaterialService::add(1, [
        'article_id' => 20,
        'quantity' => '1',
        'source' => 'manual',
        'stock_movement_id' => 50,
    ], 7);
} catch (InvalidArgumentException $e) {
    $manualMove = str_contains($e->getMessage(), 'Lager');
}
assertAb12($manualMove, 'Manuelle Quelle nimmt keine Lagerbewegung');

$rows = OrderJobMaterialService::listForJob(1);
assertAb12(count($rows) === 3, 'Drei Materialzeilen sind lesbar');
assertAb12(($rows[0]['article'] ?? '') === 'A-20 · Kabel', 'Erste Zeile zeigt den Artikel');
assertAb12(($rows[0]['valuation_label'] ?? '') === '5,00 €', 'Erste Zeile zeigt die festgehaltene Bewertung');
assertAb12(($rows[1]['valuation_label'] ?? '') === 'nicht erfasst', 'Zeile ohne EK bleibt nicht erfasst');
assertAb12(($rows[2]['source_label'] ?? '') === 'Lager', 'Lagerquelle erscheint als Lager');
assertAb12(OrderJobMaterialService::totalLabel(1) === 'nicht erfasst', 'Fehlender EK lässt die Summe nicht erfasst');

$stockAfter = Database::pdo()->query('SELECT id, stock_qty FROM dg_calendar_articles ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$movesAfter = Database::pdo()->query('SELECT id, article_id, quantity, reason, note FROM dg_stock_movements ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
assertAb12($stockAfter === $stockBefore, 'Speichern ändert keinen Artikelbestand');
assertAb12($movesAfter === $movesBefore, 'Speichern legt keine Lagerbewegung an');
assertAb12((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_stock_movements')->fetchColumn() === 2, 'Lagerbewegungen bleiben unverändert');

$statusAfter = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 100')->fetchColumn();
assertAb12($statusAfter === $statusBefore && $statusAfter === 'sent', 'Material ändert den Belegstatus nicht');
$jobStatus = (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 1')->fetchColumn();
assertAb12($jobStatus === 'in_progress', 'Material ändert den Bearbeitungsstand nicht');

$articles = OrderJobMaterialService::articleOptions();
$articleIds = array_map(static fn (array $row): int => (int) $row['id'], $articles);
assertAb12(in_array(20, $articleIds, true) && in_array(21, $articleIds, true), 'Aktive Artikel stehen zur Auswahl');
assertAb12(!in_array(22, $articleIds, true), 'Inaktiver Artikel steht nicht zur Auswahl');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb12(str_contains($view, 'OrderJobMaterialService::moduleOn'), 'Akte fragt den Baustein Zeit und Material');
assertAb12(str_contains($view, 'name="order_job_material_save"'), 'Akte sendet das Material');
assertAb12(str_contains($view, 'name="article_id"'), 'Akte wählt den Artikel');
assertAb12(str_contains($view, 'name="quantity"'), 'Akte erfasst die Menge');
assertAb12(str_contains($view, 'name="source"'), 'Akte wählt die Quelle');
assertAb12(str_contains($view, 'name="stock_movement_id"'), 'Akte kann eine Lagerbewegung zuordnen');
assertAb12(str_contains($view, 'class="dg-form"'), 'Materialformular nutzt dg-form');
assertAb12(str_contains($view, 'dg-form-actions'), 'Speichern steht in dg-form-actions');
assertAb12(str_contains($view, 'dg-panel'), 'Material steht in dg-panel');
assertAb12(str_contains($view, 'keinen Lagerabgang'), 'Hinweis: kein Lagerabgang');
assertAb12(str_contains($view, 'nicht erfasst') || str_contains($view, 'NOT_RECORDED'), 'Akte kennt nicht erfasst');
assertAb12(!str_contains($view, 'name="document_status"'), 'Akte ändert den Belegstatus nicht');
assertAb12(!preg_match('/\bAB\d/', $view), 'Akte ohne Plan-Codes');
assertAb12(!str_contains($view, 'dg_order_job_equipment'), 'Akte baut keine Einsatzmittel');

$index = (string) file_get_contents($root . '/index.php');
assertAb12(str_contains($index, 'order_job_material_save'), 'Routing speichert das Material');
assertAb12(str_contains($index, 'OrderJobMaterialService::add'), 'Routing ruft den Materialdienst');

$orderJobFile = OrderJobService::fileById(1);
$orderJobCanOpenVoucher = false;
$orderJobCanOpenContact = false;
$flash = null;
$dbConnected = true;
$user = null;
SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['time_material' => true, 'stats' => false],
];
ob_start();
require $root . '/views/modules/auftrag.php';
$html = (string) ob_get_clean();
assertAb12(str_contains($html, 'Material'), 'Gerenderte Akte zeigt das Material');
assertAb12(str_contains($html, 'A-20 · Kabel'), 'Gerenderte Akte zeigt den Artikel');
assertAb12(str_contains($html, '5,00 €'), 'Gerenderte Akte zeigt die festgehaltene Bewertung');
assertAb12(str_contains($html, 'nicht erfasst'), 'Gerenderte Akte zeigt fehlenden EK als nicht erfasst');
assertAb12(str_contains($html, 'name="order_job_material_save"'), 'Gerenderte Akte kann Material speichern');
assertAb12(str_contains($html, 'dg-form-actions'), 'Gerendertes Material steht in dg-form-actions');
assertAb12(str_contains($html, 'keinen Lagerabgang'), 'Gerenderte Akte sagt, dass kein Lagerabgang entsteht');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['time_material' => false],
];
ob_start();
require $root . '/views/modules/auftrag.php';
$offHtml = (string) ob_get_clean();
assertAb12(!str_contains($offHtml, 'name="order_job_material_save"'), 'Ausgeschalteter Baustein blendet die Materialmaske aus');
assertAb12(!str_contains($offHtml, 'A-20 · Kabel'), 'Ausgeschalteter Baustein blendet die Materialzeilen aus');
assertAb12((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_material')->fetchColumn() === 3, 'Ausblenden löscht das Material nicht');

echo "AB12 Selftest bestanden.\n";
