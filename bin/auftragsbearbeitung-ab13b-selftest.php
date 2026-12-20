<?php
declare(strict_types=1);

/**
 * AB13b — Snapshot beim Abschluss. Ohne fremde Instanz-DB.
 * Nach dem Abschluss bleibt der Snapshot gleich, auch wenn der Satz sich ändert.
 *
 * Usage: php bin/auftragsbearbeitung-ab13b-selftest.php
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

function assertAb13b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$migrationName = '180_order_job_snapshots.sql';
$path = $root . '/database/migrations/' . $migrationName;
assertAb13b(is_file($path), $migrationName . ' ist vorhanden');
assertAb13b(is_file($root . '/database/migrations/179_order_job_equipment.sql'), 'Vorgänger 179 ist vorhanden');

$files = glob($root . '/database/migrations/*.sql') ?: [];
assertAb13b(
    count(array_filter($files, static fn (string $file): bool => str_starts_with(basename($file), '180_'))) === 1,
    'genau eine Migration 180'
);

$sql = (string) file_get_contents($path);
assertAb13b(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_order_job_snapshots'), 'Tabelle dg_order_job_snapshots');
foreach ([
    'job_id',
    'revenue_net',
    'material_amount',
    'hours',
    'labor_amount',
    'machine_amount',
    'result_amount',
    'labor_rate',
    'lines_json',
    'created_at',
    'created_by',
] as $column) {
    assertAb13b(str_contains($sql, $column), 'Snapshotspalte ' . $column);
}
assertAb13b(!preg_match('/\bINSERT\b/i', $sql), 'kein Backfill');
assertAb13b(!preg_match('/\bupdated_at\b/i', $sql), 'Snapshot ohne updated_at');
assertAb13b(str_contains($sql, 'ON DELETE RESTRICT'), 'Snapshot bleibt am Kopf');
assertAb13b(!preg_match('/\b(UPDATE|DELETE FROM|ALTER TABLE)\s+dg_(vouchers|order_jobs|order_job_material|order_job_time)\b/i', $sql), 'Migration ändert weder Beleg noch Kopf noch Kostenzeilen');

$runner = (string) file_get_contents($root . '/src/Database/MigrationRunner.php');
assertAb13b(substr_count($runner, $migrationName) >= 2, 'MigrationRunner kennt 180 in Heuristik und bekannten IDs');
assertAb13b(str_contains($runner, "tableExists(\$pdo, 'dg_order_job_snapshots')"), 'Heuristik prüft dg_order_job_snapshots');

$service = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
assertAb13b(str_contains($service, 'appendResultSnapshot'), 'Abschluss schreibt den Snapshot');
assertAb13b(str_contains($service, 'INSERT INTO dg_order_job_snapshots'), 'Snapshot wird nur angehängt');
assertAb13b(!preg_match('/UPDATE\s+dg_order_job_snapshots/i', $service), 'Snapshot wird nicht umgeschrieben');
assertAb13b(!preg_match('/DELETE\s+FROM\s+dg_order_job_snapshots/i', $service), 'Snapshot wird nicht gelöscht');

$resultService = (string) file_get_contents($root . '/src/Order/OrderJobResultService.php');
assertAb13b(!str_contains($resultService, 'dg_order_job_snapshots'), 'Ergebnisdienst schreibt keinen Snapshot');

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
        voucher_type TEXT NOT NULL DEFAULT \'income\',
        is_draft INTEGER NOT NULL DEFAULT 0,
        voided_at TEXT NULL,
        contact_id INTEGER NULL,
        description TEXT NOT NULL DEFAULT \'\',
        delivery_date TEXT NULL,
        invoice_number TEXT NOT NULL DEFAULT \'\',
        net_amount REAL NOT NULL DEFAULT 0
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
        kind TEXT NOT NULL,
        from_value TEXT NOT NULL DEFAULT \'\',
        to_value TEXT NOT NULL DEFAULT \'\',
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
    'CREATE TABLE dg_calendar_articles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        article_number TEXT NOT NULL DEFAULT \'\',
        title TEXT NOT NULL DEFAULT \'\',
        is_active INTEGER NOT NULL DEFAULT 1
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
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_snapshots (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        revenue_net REAL NOT NULL,
        material_amount REAL NULL,
        hours REAL NOT NULL DEFAULT 0,
        labor_amount REAL NULL,
        machine_amount REAL NULL,
        result_amount REAL NULL,
        labor_rate REAL NULL,
        lines_json TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);

Database::pdo()->exec("INSERT INTO dg_contacts (id, display_name, contact_role) VALUES (5, 'Anna Werk', 'mitarbeiter'), (11, 'Kunde Nord', 'kunde')");
Database::pdo()->exec("INSERT INTO dg_users (id, username, display_name) VALUES (7, 'anna', 'Anna Büro')");
Database::pdo()->exec("INSERT INTO dg_calendar_articles (id, article_number, title) VALUES (20, 'A-20', 'Kabel')");
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, parent_voucher_id, document_kind, document_status, voucher_type, is_draft, contact_id, description, delivery_date, invoice_number, net_amount)
     VALUES
        (100, NULL, 'work_order', 'sent', 'income', 0, 11, 'Montage Nord', '2026-12-18', 'AU-100', 200),
        (101, 100, 'invoice', 'sent', 'income', 0, 11, 'Rechnung Nord', '2026-12-18', 'RE-100', 200)"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, owner_user_id, title)
     VALUES (1, 100, 11, 'done', 7, 'Montage Nord')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_material (job_id, article_id, quantity, unit_cost, source)
     VALUES (1, 20, 2, 2.5, 'manual')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_time (job_id, contact_id, work_date, minutes, note)
     VALUES (1, 5, '2026-12-18', 90, 'Montage')"
);

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['stats' => true, 'time_material' => true, 'production' => true],
    'labor_rate' => '40.00',
];

$statusBefore = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 101')->fetchColumn();

OrderJobService::changeStatus(1, 'in_progress', 7);
assertAb13b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_snapshots')->fetchColumn() === 0, 'Wechsel ohne Abschluss schreibt keinen Snapshot');

OrderJobService::changeStatus(1, 'done', 7);
$closed = OrderJobService::changeStatus(1, 'closed', 7);
assertAb13b(($closed['fulfillment_status'] ?? '') === 'closed', 'Fertig darf abgeschlossen werden');
assertAb13b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_snapshots WHERE job_id = 1')->fetchColumn() === 1, 'Abschluss schreibt genau einen Snapshot');

$snap = Database::pdo()->query('SELECT * FROM dg_order_job_snapshots WHERE job_id = 1 ORDER BY id ASC LIMIT 1')->fetch();
assertAb13b(is_array($snap), 'Snapshot ist lesbar');
assertAb13b(round((float) ($snap['revenue_net'] ?? 0), 2) === 200.0, 'Snapshot hält den Nettoumsatz');
assertAb13b(round((float) ($snap['material_amount'] ?? 0), 2) === 5.0, 'Snapshot hält das Material');
assertAb13b(round((float) ($snap['hours'] ?? 0), 2) === 1.5, 'Snapshot hält die Stunden');
assertAb13b(round((float) ($snap['labor_amount'] ?? 0), 2) === 60.0, 'Snapshot hält die Personalkosten');
assertAb13b($snap['machine_amount'] === null, 'Ohne Maschinenzuordnung bleibt die Maschinenposition leer');
assertAb13b(round((float) ($snap['result_amount'] ?? 0), 2) === 135.0, 'Snapshot hält das Auftragsergebnis');
assertAb13b(round((float) ($snap['labor_rate'] ?? 0), 2) === 40.0, 'Snapshot hält den damals gültigen Satz');
assertAb13b((int) ($snap['created_by'] ?? 0) === 7, 'Snapshot merkt die Person');
assertAb13b(trim((string) ($snap['created_at'] ?? '')) !== '', 'Snapshot merkt den Zeitpunkt');

$lines = json_decode((string) ($snap['lines_json'] ?? ''), true);
assertAb13b(is_array($lines), 'Snapshot hält die Zeilen als JSON');
assertAb13b(($lines['revenue_lines'][0]['number'] ?? '') === 'RE-100' || str_contains((string) json_encode($lines['revenue_lines']), 'RE-100'), 'JSON nennt die Rechnungsnummer');
assertAb13b(str_contains((string) json_encode($lines['material_lines'] ?? []), 'Kabel'), 'JSON nennt den Materialartikel');
assertAb13b(str_contains((string) json_encode($lines['labor_lines'] ?? []), 'Anna Werk'), 'JSON nennt die Stundenperson');

$frozen = $snap;
SettingsStore::$stored['order_fulfillment']['labor_rate'] = '80.00';
$live = OrderJobResultService::forJob(1);
assertAb13b(($live['labor_amount'] ?? null) === 120.0, 'Die Karte rechnet nach der Satzänderung neu');
assertAb13b(($live['result_amount'] ?? null) === 75.0, 'Die Karte zeigt das neue Ergebnis');

$afterRate = Database::pdo()->query('SELECT * FROM dg_order_job_snapshots WHERE id = ' . (int) $frozen['id'])->fetch();
assertAb13b(is_array($afterRate), 'Alter Snapshot bleibt lesbar');
assertAb13b(round((float) ($afterRate['labor_rate'] ?? 0), 2) === 40.0, 'Satzänderung lässt den Snapshot-Satz gleich');
assertAb13b(round((float) ($afterRate['labor_amount'] ?? 0), 2) === 60.0, 'Satzänderung lässt die Snapshot-Personalkosten gleich');
assertAb13b(round((float) ($afterRate['result_amount'] ?? 0), 2) === 135.0, 'Satzänderung lässt das Snapshot-Ergebnis gleich');
assertAb13b((string) ($afterRate['lines_json'] ?? '') === (string) ($frozen['lines_json'] ?? ''), 'Satzänderung lässt die Snapshot-Zeilen gleich');
assertAb13b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_snapshots WHERE job_id = 1')->fetchColumn() === 1, 'Satzänderung hängt keinen zweiten Snapshot an');

$blocked = false;
try {
    OrderJobService::changeStatus(1, 'done', 7);
} catch (InvalidArgumentException $e) {
    $blocked = str_contains($e->getMessage(), 'nicht erlaubt');
}
assertAb13b($blocked, 'Aus Abgeschlossen gibt es keinen Wechsel');
assertAb13b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_snapshots WHERE job_id = 1')->fetchColumn() === 1, 'Abgelehnter Wechsel schreibt keinen Snapshot');

// Korrektur: neuer Stand, danach neuer Abschluss. Der alte Snapshot bleibt.
Database::pdo()->exec("UPDATE dg_order_jobs SET fulfillment_status = 'done' WHERE id = 1");
OrderJobService::changeStatus(1, 'closed', 7);
assertAb13b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_snapshots WHERE job_id = 1')->fetchColumn() === 2, 'Neuer Abschluss hängt einen neuen Snapshot an');
$firstAgain = Database::pdo()->query('SELECT * FROM dg_order_job_snapshots WHERE id = ' . (int) $frozen['id'])->fetch();
assertAb13b(is_array($firstAgain) && round((float) ($firstAgain['result_amount'] ?? 0), 2) === 135.0, 'Der erste Snapshot bleibt nach der Korrektur lesbar');
$second = Database::pdo()->query('SELECT * FROM dg_order_job_snapshots WHERE job_id = 1 ORDER BY id DESC LIMIT 1')->fetch();
assertAb13b(is_array($second) && (int) ($second['id'] ?? 0) !== (int) $frozen['id'], 'Der neue Snapshot ist eine eigene Zeile');
assertAb13b(round((float) ($second['labor_rate'] ?? 0), 2) === 80.0, 'Der neue Snapshot hält den neuen Satz');
assertAb13b(round((float) ($second['result_amount'] ?? 0), 2) === 75.0, 'Der neue Snapshot hält das neue Ergebnis');

Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, parent_voucher_id, document_kind, document_status, voucher_type, is_draft, contact_id, description, delivery_date, invoice_number, net_amount)
     VALUES (200, NULL, 'work_order', 'sent', 'income', 0, 11, 'Abbruch', '2026-12-18', 'AU-200', 50)"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, owner_user_id, title)
     VALUES (2, 200, 11, 'in_progress', 7, 'Abbruch')"
);
OrderJobService::changeStatus(2, 'cancelled', 7);
assertAb13b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_snapshots WHERE job_id = 2')->fetchColumn() === 0, 'Abbruch schreibt keinen Snapshot');

Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, parent_voucher_id, document_kind, document_status, voucher_type, is_draft, contact_id, description, delivery_date, invoice_number, net_amount)
     VALUES
        (300, NULL, 'work_order', 'accepted', 'income', 0, 11, 'Offen', '2026-12-18', 'AU-300', 90),
        (301, 300, 'invoice', 'sent', 'income', 0, 11, 'Rechnung offen', '2026-12-18', 'RE-300', 90)"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, owner_user_id, title)
     VALUES (3, 300, 11, 'accepted', 7, 'Offen')"
);
OrderJobService::changeStatus(3, 'closed', 7);
$openSnap = Database::pdo()->query('SELECT * FROM dg_order_job_snapshots WHERE job_id = 3')->fetch();
assertAb13b(is_array($openSnap), 'Abschluss ohne Kosten schreibt trotzdem einen Snapshot');
assertAb13b($openSnap['material_amount'] === null, 'Fehlendes Material bleibt im Snapshot leer');
assertAb13b($openSnap['labor_amount'] === null, 'Fehlende Personalkosten bleiben im Snapshot leer');
assertAb13b($openSnap['result_amount'] === null, 'Unvollständiges Ergebnis wird nicht als null gespeichert');
assertAb13b(round((float) ($openSnap['revenue_net'] ?? 0), 2) === 90.0, 'Unvollständiger Snapshot hält den Umsatz');

$statusAfter = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 101')->fetchColumn();
assertAb13b($statusAfter === $statusBefore, 'Abschluss mit Snapshot ändert den Belegstatus nicht');
assertAb13b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_material')->fetchColumn() === 1, 'Snapshot ändert das Material nicht');
assertAb13b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_time')->fetchColumn() === 1, 'Snapshot ändert die Stunden nicht');

echo "AB13b Selftest bestanden.\n";
exit(0);
