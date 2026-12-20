<?php
declare(strict_types=1);

/**
 * AB13a — Auftragsergebnis mit Kosten. Noch kein Snapshot.
 * Fehlende Kosten zählen nicht als null. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab13a-selftest.php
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

function assertAb13a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertAb13a(is_file($root . '/src/Order/OrderJobResultService.php'), 'OrderJobResultService ist vorhanden');
assertAb13a(is_file($root . '/views/modules/auftrag.php'), 'Akte ist vorhanden');

$missingMaterial = OrderJobResultService::materialFromRows(true, []);
assertAb13a($missingMaterial['recorded'] === false && $missingMaterial['label'] === 'nicht erfasst', 'Ohne Materialzeile bleibt Material nicht erfasst');
$moduleOff = OrderJobResultService::materialFromRows(false, [
    ['quantity' => 2, 'unit_cost' => 2.5],
]);
assertAb13a($moduleOff['recorded'] === false, 'Ohne Baustein zählt vorhandenes Material nicht');
$priced = OrderJobResultService::materialFromRows(true, [
    ['quantity' => 2, 'unit_cost' => 2.5],
    ['quantity' => 1, 'unit_cost' => 4.0],
]);
assertAb13a($priced['recorded'] === true && $priced['amount'] === 9.0, 'Material ist Menge mal festgehaltener EK');
$openEk = OrderJobResultService::materialFromRows(true, [
    ['quantity' => 2, 'unit_cost' => 2.5],
    ['quantity' => 1, 'unit_cost' => null],
]);
assertAb13a($openEk['recorded'] === false && $openEk['amount'] === null, 'Fehlender EK lässt Material nicht erfasst');

assertAb13a(OrderJobResultService::laborFromMinutes(true, 90, '')['label'] === 'nicht erfasst', 'Leerer Satz lässt Personalkosten nicht erfasst');
assertAb13a(OrderJobResultService::laborFromMinutes(true, 90, '0.00')['recorded'] === false, 'Satz 0 lässt Personalkosten nicht erfasst');
assertAb13a(OrderJobResultService::laborFromMinutes(true, 0, '40.00')['recorded'] === false, 'Ohne Stunden bleiben Personalkosten nicht erfasst');
assertAb13a(OrderJobResultService::laborFromMinutes(false, 90, '40.00')['recorded'] === false, 'Ohne Baustein zählen Stunden nicht');
$labor = OrderJobResultService::laborFromMinutes(true, 90, '40.00');
assertAb13a($labor['recorded'] === true && $labor['amount'] === 60.0, '90 Minuten mal 40 ergeben 60');

$noMachine = OrderJobResultService::machineFromAssignments(true, []);
assertAb13a($noMachine['visible'] === false, 'Ohne Zuordnung fehlt die Maschinenposition');
$hiddenMachine = OrderJobResultService::machineFromAssignments(false, [
    ['hours' => 2, 'rate' => 30],
]);
assertAb13a($hiddenMachine['visible'] === false, 'Ohne Fertigung fehlt die Maschinenposition');
$machineOpen = OrderJobResultService::machineFromAssignments(true, [
    ['hours' => 2, 'rate' => null],
]);
assertAb13a($machineOpen['visible'] === true && $machineOpen['recorded'] === false, 'Zuordnung ohne Satz lässt Maschinenkosten nicht erfasst');
$machine = OrderJobResultService::machineFromAssignments(true, [
    ['hours' => 2, 'rate' => 15],
]);
assertAb13a($machine['recorded'] === true && $machine['amount'] === 30.0, 'Maschinenstunden mal Satz ergeben die Maschinenkosten');

$incomplete = OrderJobResultService::resultFromParts(200.0, $openEk, $labor, $noMachine);
assertAb13a($incomplete['amount'] === null && $incomplete['label'] === 'nicht vollständig', 'Fehlende Kosten ergeben keinen Ergebnisbetrag');
$complete = OrderJobResultService::resultFromParts(200.0, $priced, $labor, $noMachine);
assertAb13a($complete['amount'] === 131.0, 'Ergebnis ist Umsatz minus Material minus Personal');
$withMachine = OrderJobResultService::resultFromParts(200.0, $priced, $labor, $machine);
assertAb13a($withMachine['amount'] === 101.0, 'Erfasste Maschinenkosten mindern das Ergebnis');
$blockedMachine = OrderJobResultService::resultFromParts(200.0, $priced, $labor, $machineOpen);
assertAb13a($blockedMachine['amount'] === null, 'Maschine ohne Satz verhindert den Ergebnisbetrag');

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

Database::pdo()->exec("INSERT INTO dg_contacts (id, display_name, contact_role) VALUES (5, 'Anna Werk', 'mitarbeiter'), (11, 'Kunde Nord', 'kunde')");
Database::pdo()->exec("INSERT INTO dg_users (id, username, display_name) VALUES (7, 'anna', 'Anna Büro')");
Database::pdo()->exec("INSERT INTO dg_calendar_articles (id, article_number, title) VALUES (20, 'A-20', 'Kabel')");
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, parent_voucher_id, document_kind, document_status, voucher_type, is_draft, contact_id, description, delivery_date, invoice_number, net_amount)
     VALUES
        (100, NULL, 'work_order', 'sent', 'income', 0, 11, 'Montage Nord', '2026-12-18', 'AU-100', 200),
        (101, 100, 'invoice', 'sent', 'income', 0, 11, 'Rechnung Nord', '2026-12-18', 'RE-100', 200),
        (102, 100, 'invoice', 'draft', 'income', 1, 11, 'Entwurf', '2026-12-18', 'RE-ENTWURF', 80)"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, owner_user_id, title, closed_at)
     VALUES (1, 100, 11, 'closed', 7, 'Montage Nord', '2026-12-18 16:00:00')"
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
$materialBefore = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_material')->fetchColumn();
$timeBefore = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_time')->fetchColumn();

$result = OrderJobResultService::forJob(1);
assertAb13a(is_array($result), 'Vorgang hat ein Ergebnis');
assertAb13a(round((float) ($result['revenue'] ?? 0), 2) === 200.0, 'Entwurf zählt nicht zum Umsatz');
assertAb13a(($result['material_label'] ?? '') === '5,00 €', 'Material nutzt den festgehaltenen EK');
assertAb13a(($result['labor_label'] ?? '') === '60,00 €', 'Personalkosten nutzen den Instanzsatz');
assertAb13a(empty($result['machine_visible']), 'Fertigung ohne Zuordnung blendet die Maschinenzeile aus');
assertAb13a(($result['result_amount'] ?? null) === 135.0, 'Auftragsergebnis ist 200 minus 5 minus 60');
assertAb13a(($result['result_label'] ?? '') === '135,00 €', 'Ergebnisbetrag steht als Betrag');
assertAb13a(count($result['material_lines'] ?? []) === 1, 'Materialzeile ist die Herkunft');
assertAb13a(count($result['labor_lines'] ?? []) === 1, 'Stundenzeile ist die Herkunft');

$overview = OrderJobResultService::overview([
    'from' => '2026-12-01',
    'to' => '2026-12-31',
]);
assertAb13a((int) ($overview['count'] ?? 0) === 1, 'Abgeschlossener Vorgang steht in der Übersicht');
assertAb13a(($overview['rows'][0]['result_label'] ?? '') === '135,00 €', 'Übersicht nutzt dasselbe Ergebnis');
assertAb13a(($overview['result_label'] ?? '') === '135,00 €', 'Summe der Übersicht zeigt das Ergebnis');
assertAb13a(empty($overview['machine_visible']), 'Übersicht blendet die Maschine ohne Zuordnung aus');
$csv = OrderJobResultService::overviewCsv($overview);
assertAb13a(str_contains($csv, '135,00 €'), 'CSV trägt dasselbe Ergebnis');
assertAb13a(!str_contains($csv, 'Maschinenkosten'), 'CSV ohne Zuordnung hat keine Maschinenspalte');

Database::pdo()->exec('UPDATE dg_order_job_material SET unit_cost = NULL WHERE job_id = 1');
$missing = OrderJobResultService::forJob(1);
assertAb13a(($missing['material_label'] ?? '') === 'nicht erfasst', 'Fehlender EK bleibt nicht erfasst');
assertAb13a(array_key_exists('result_amount', $missing) && $missing['result_amount'] === null, 'Fehlende Kosten ergeben keinen Ergebnisbetrag');
assertAb13a(($missing['result_label'] ?? '') === 'nicht vollständig', 'Ohne vollständige Kosten heißt das Ergebnis nicht vollständig');
Database::pdo()->exec('UPDATE dg_order_job_material SET unit_cost = 2.5 WHERE job_id = 1');

SettingsStore::$stored['order_fulfillment']['labor_rate'] = '';
$noRate = OrderJobResultService::forJob(1);
assertAb13a(($noRate['labor_label'] ?? '') === 'nicht erfasst', 'Leerer Satz bleibt in der Karte nicht erfasst');
assertAb13a(($noRate['result_amount'] ?? null) === null, 'Ohne Satz gibt es keinen Ergebnisbetrag');
SettingsStore::$stored['order_fulfillment']['labor_rate'] = '40.00';

SettingsStore::$stored['order_fulfillment']['modules']['time_material'] = false;
$moduleOffJob = OrderJobResultService::forJob(1);
assertAb13a(($moduleOffJob['material_label'] ?? '') === 'nicht erfasst', 'Ausgeschalteter Baustein zeigt Material nicht erfasst');
assertAb13a(($moduleOffJob['labor_label'] ?? '') === 'nicht erfasst', 'Ausgeschalteter Baustein zeigt Personalkosten nicht erfasst');
assertAb13a(($moduleOffJob['result_amount'] ?? null) === null, 'Ohne Kostenbaustein gibt es keinen Ergebnisbetrag');
assertAb13a(($moduleOffJob['material_lines'] ?? ['x']) === [], 'Ausgeschalteter Baustein zeigt keine Materialherkunft');
SettingsStore::$stored['order_fulfillment']['modules']['time_material'] = true;

$statusAfter = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 101')->fetchColumn();
assertAb13a($statusAfter === $statusBefore, 'Auswertung ändert den Belegstatus nicht');
assertAb13a((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_material')->fetchColumn() === $materialBefore, 'Auswertung ändert das Material nicht');
assertAb13a((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_time')->fetchColumn() === $timeBefore, 'Auswertung ändert die Stunden nicht');
assertAb13a(
    (int) Database::pdo()->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'dg_order_job_snapshots'")->fetchColumn() === 0,
    'Noch kein Snapshot'
);

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb13a(str_contains($view, 'Auftragsergebnis'), 'Akte nennt das Auftragsergebnis');
assertAb13a(str_contains($view, 'Nachkalkulation, keine Buchung'), 'Hinweis: keine Buchung');
assertAb13a(str_contains($view, 'nicht die Umsatzsteuer-Voranmeldung'), 'Hinweis: nicht die Voranmeldung');
assertAb13a(str_contains($view, 'OrderJobResultService::forJob'), 'Akte liest das Ergebnis');
assertAb13a(str_contains($view, 'dg-panel'), 'Ergebniskarte nutzt dg-panel');
assertAb13a(str_contains($view, 'dg-dl'), 'Ergebniskarte nutzt dg-dl');
assertAb13a(str_contains($view, 'material_lines'), 'Akte zeigt die Materialherkunft');
assertAb13a(str_contains($view, 'labor_lines'), 'Akte zeigt die Stundenherkunft');
assertAb13a(!str_contains($view, 'name="document_status"'), 'Akte ändert den Belegstatus nicht');
assertAb13a(!preg_match('/\bAB\d/', $view), 'Akte ohne Plan-Codes');
assertAb13a(!str_contains($view, 'payroll_'), 'Akte ohne interne Satzschlüssel');

$service = (string) file_get_contents($root . '/src/Order/OrderJobResultService.php');
assertAb13a(!preg_match('/\b(INSERT INTO|UPDATE |DELETE FROM)\b/', $service), 'Ergebnisdienst schreibt nicht');
assertAb13a(!str_contains($service, 'dg_order_job_snapshots'), 'Ergebnisdienst legt keinen Snapshot an');

$overviewView = (string) file_get_contents($root . '/views/modules/auftraege-auswertung.php');
assertAb13a(str_contains($overviewView, 'Auftragsergebnis'), 'Übersicht nennt das Auftragsergebnis');
assertAb13a(str_contains($overviewView, "overview['result_label']"), 'Übersicht liest das Ergebnis der Summe');

/**
 * @param array<string, mixed> $vars
 */
function ab13aRenderAkte(array $vars): string
{
    extract($vars, EXTR_SKIP);
    ob_start();
    require dirname(__DIR__) . '/views/modules/auftrag.php';

    return (string) ob_get_clean();
}

$orderJobFile = OrderJobService::fileById(1);
$admin = new User(1, 'admin', 'Admin', '', ['administrator'], true);
$html = ab13aRenderAkte([
    'orderJobFile' => $orderJobFile,
    'orderJobCanOpenVoucher' => true,
    'orderJobCanOpenContact' => false,
    'flash' => null,
    'dbConnected' => true,
    'user' => $admin,
]);
$start = strpos($html, 'Auftragsergebnis');
$end = strpos($html, 'Stand ändern');
$card = ($start !== false && $end !== false && $end > $start) ? substr($html, $start, $end - $start) : '';
assertAb13a(str_contains($card, '200,00 €'), 'Gerenderte Karte zeigt den Nettoumsatz');
assertAb13a(str_contains($card, '5,00 €'), 'Gerenderte Karte zeigt das Material');
assertAb13a(str_contains($card, '60,00 €'), 'Gerenderte Karte zeigt die Personalkosten');
assertAb13a(str_contains($card, '135,00 €'), 'Gerenderte Karte zeigt das Auftragsergebnis');
assertAb13a(str_contains($card, 'RE-100'), 'Gerenderte Karte zeigt die Rechnungsnummer');
assertAb13a(str_contains($card, 'Kabel'), 'Gerenderte Karte zeigt den Materialartikel');
assertAb13a(str_contains($card, 'Anna Werk'), 'Gerenderte Karte zeigt die Stundenperson');
assertAb13a(!str_contains($card, 'RE-ENTWURF'), 'Gerenderte Karte zeigt den Entwurf nicht');
assertAb13a(!str_contains($card, 'Maschinenkosten'), 'Gerenderte Karte blendet die Maschine ohne Zuordnung aus');
assertAb13a(!str_contains($card, 'nicht vollständig'), 'Vollständige Kosten zeigen keinen offenen Ergebnistext');

Database::pdo()->exec('UPDATE dg_order_job_material SET unit_cost = NULL WHERE job_id = 1');
$htmlOpen = ab13aRenderAkte([
    'orderJobFile' => $orderJobFile,
    'orderJobCanOpenVoucher' => true,
    'orderJobCanOpenContact' => false,
    'flash' => null,
    'dbConnected' => true,
    'user' => $admin,
]);
$openStart = strpos($htmlOpen, 'Auftragsergebnis');
$openEnd = strpos($htmlOpen, 'Stand ändern');
$openCard = ($openStart !== false && $openEnd !== false && $openEnd > $openStart)
    ? substr($htmlOpen, $openStart, $openEnd - $openStart)
    : '';
assertAb13a(str_contains($openCard, 'nicht erfasst'), 'Gerenderte Karte zeigt fehlenden EK');
assertAb13a(str_contains($openCard, 'nicht vollständig'), 'Gerenderte Karte zeigt kein Scheinergebnis');
assertAb13a(!str_contains($openCard, '135,00 €'), 'Fehlende Kosten zeigen den alten Ergebnisbetrag nicht');

echo "AB13a Selftest bestanden.\n";
exit(0);
