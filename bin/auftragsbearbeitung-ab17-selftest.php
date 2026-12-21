<?php
declare(strict_types=1);

/**
 * AB17 — Meilensteine am Vorgang. Ohne fremde Instanz-DB.
 * Benannte Stände. Anzeige, ob Abschlag oder Schlussrechnung in der Kette liegt.
 * Kein neuer Beleg und keine Buchung.
 *
 * Usage: php bin/auftragsbearbeitung-ab17-selftest.php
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
require $root . '/src/autoload.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function assertAb17(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

function ab17VoucherCount(): int
{
    return (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_vouchers')->fetchColumn();
}

function ab17InsertVoucher(string $kind, ?int $parentId, string $status, string $number): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (parent_voucher_id, document_kind, document_status, contact_id, description, delivery_date, invoice_number)
         VALUES (:parent, :kind, :status, :contact, :description, :delivery, :number)'
    );
    $stmt->execute([
        'parent' => $parentId,
        'kind' => $kind,
        'status' => $status,
        'contact' => 21,
        'description' => $number,
        'delivery' => '2026-12-21',
        'number' => $number,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

$migrationName = '182_order_job_milestones.sql';
$path = $root . '/database/migrations/' . $migrationName;
assertAb17(is_file($path), $migrationName . ' ist vorhanden');
assertAb17(is_file($root . '/database/migrations/181_order_job_acceptance.sql'), 'Vorgänger 181 ist vorhanden');

$files = glob($root . '/database/migrations/*.sql') ?: [];
assertAb17(
    count(array_filter($files, static fn (string $file): bool => str_starts_with(basename($file), '182_'))) === 1,
    'genau eine Migration 182'
);

$sql = (string) file_get_contents($path);
assertAb17(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_order_job_milestones'), 'Tabelle dg_order_job_milestones');
foreach (['job_id', 'label', 'is_reached', 'reached_at', 'reached_by', 'created_at', 'created_by'] as $column) {
    assertAb17(str_contains($sql, $column), 'Meilensteinspalte ' . $column);
}
assertAb17(str_contains($sql, 'label VARCHAR(120) NOT NULL'), 'Bezeichnung ist Pflicht');
assertAb17(str_contains($sql, 'is_reached TINYINT(1) NOT NULL DEFAULT 0'), 'Erreicht startet als nein');
assertAb17(str_contains($sql, 'reached_at DATETIME NULL'), 'Zeitpunkt bleibt leer, solange offen');
assertAb17(str_contains($sql, 'ON DELETE RESTRICT'), 'Meilenstein bleibt am Kopf');
assertAb17(!preg_match('/\bINSERT\b/i', $sql), 'kein Backfill');
assertAb17(!preg_match('/\bDELETE\s+FROM\b/i', $sql), 'Migration löscht keine Zeilen');
assertAb17(!preg_match('/\b(UPDATE|DELETE FROM|ALTER TABLE)\s+dg_(vouchers|order_jobs)\b/i', $sql), 'Migration ändert weder Beleg noch Kopf');
assertAb17(!str_contains($sql, 'voucher_id'), 'Meilenstein speichert keinen Beleg');
assertAb17(!str_contains($sql, 'dg_order_job_customer_tokens'), 'keine spätere Tabelle dg_order_job_customer_tokens');

$runner = (string) file_get_contents($root . '/src/Database/MigrationRunner.php');
assertAb17(substr_count($runner, $migrationName) >= 2, 'MigrationRunner kennt 182 in Heuristik und bekannten IDs');
assertAb17(str_contains($runner, "tableExists(\$pdo, 'dg_order_job_milestones')"), 'Heuristik prüft dg_order_job_milestones');

$service = (string) file_get_contents($root . '/src/Order/OrderJobMilestoneService.php');
assertAb17(str_contains($service, 'PARTIAL_INVOICE'), 'Service liest den Abschlag');
assertAb17(str_contains($service, 'FINAL_INVOICE'), 'Service liest die Schlussrechnung');
assertAb17(!preg_match('/\b(INSERT INTO dg_vouchers|INSERT INTO dg_journal|UPDATE dg_vouchers)\b/', $service), 'Service legt keinen Beleg an und bucht nicht');

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertAb17(str_contains($autoload, 'OrderJobMilestoneService'), 'Autoload kennt den Meilenstein-Dienst');

$akte = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb17(str_contains($akte, 'OrderJobMilestoneService::moduleOn'), 'Akte zeigt Meilensteine nur bei eingeschaltetem Baustein');
assertAb17(str_contains($akte, 'Beleg öffnen'), 'Akte öffnet den vorhandenen Beleg');
assertAb17(str_contains($akte, 'dg-form-actions'), 'Akte speichert den Meilenstein in dg-form-actions');
assertAb17(str_contains($akte, 'dg-button'), 'Akte nutzt Katalog-Buttons');
assertAb17(!preg_match('/\bAB\d/', $akte), 'Akte ohne Plan-Codes');
assertAb17(!str_contains($akte, 'order_job_milestone_delete'), 'Akte löscht keinen Meilenstein');

$index = (string) file_get_contents($root . '/index.php');
assertAb17(str_contains($index, 'OrderJobMilestoneService::add'), 'Akte speichert den Meilenstein');
assertAb17(str_contains($index, 'OrderJobMilestoneService::markReached'), 'Akte setzt den Meilenstein auf erreicht');
assertAb17(!str_contains($index, 'order_job_milestone') || !preg_match('/order_job_milestone[\s\S]{0,400}INSERT INTO dg_vouchers/', $index), 'Meilenstein-Routing legt keinen Beleg an');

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
        username TEXT NOT NULL DEFAULT \'\',
        display_name TEXT NOT NULL DEFAULT \'\'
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
    'CREATE TABLE dg_order_job_milestones (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        label TEXT NOT NULL,
        is_reached INTEGER NOT NULL DEFAULT 0,
        reached_at TEXT NULL,
        reached_by INTEGER NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);

Database::pdo()->exec("INSERT INTO dg_contacts (id, company_name) VALUES (21, 'Kunde Süd')");
Database::pdo()->exec("INSERT INTO dg_users (id, username, display_name) VALUES (9, 'bert', 'Bert Büro')");

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'board' => false,
        'stats' => false,
        'time_material' => false,
        'equipment' => false,
        'dispatch' => false,
        'checklist' => false,
        'milestones' => true,
    ],
];

$work = ab17InsertVoucher('work_order', null, 'sent', 'AU-17');
$invoice = ab17InsertVoucher('invoice', $work, 'sent', 'RE-17');
$job = OrderJobService::ensureForVoucher($work, 9);
assertAb17(is_array($job), 'Kopf wird angelegt');
$jobId = (int) ($job['id'] ?? 0);
assertAb17($jobId > 0, 'Kopf hat eine Nummer');

$before = OrderJobMilestoneService::billingForJob($jobId);
assertAb17(($before['partial']['exists'] ?? true) === false, 'Ohne Abschlag bleibt der Abschlag nicht vorhanden');
assertAb17(($before['final']['exists'] ?? true) === false, 'Eine gewöhnliche Rechnung gilt nicht als Schlussrechnung');
assertAb17(($before['partial']['label'] ?? '') === 'nicht vorhanden', 'Anzeige nennt den fehlenden Abschlag');

$vouchersBefore = ab17VoucherCount();
$milestoneId = OrderJobMilestoneService::add($jobId, '  Rohbau fertig  ', 9);
assertAb17($milestoneId > 0, 'Benannter Meilenstein wird gespeichert');
assertAb17(ab17VoucherCount() === $vouchersBefore, 'Speichern legt keinen Beleg an');

$rows = OrderJobMilestoneService::listForJob($jobId);
assertAb17(count($rows) === 1, 'Ein Meilenstein steht am Vorgang');
assertAb17(($rows[0]['label'] ?? '') === 'Rohbau fertig', 'Bezeichnung wird ohne Rand gespeichert');
assertAb17(($rows[0]['is_reached'] ?? true) === false, 'Neuer Meilenstein ist offen');
assertAb17(($rows[0]['reached_at'] ?? 'x') === '', 'Offener Meilenstein hat keinen Zeitpunkt');

$emptyLabel = false;
try {
    OrderJobMilestoneService::add($jobId, '   ', 9);
} catch (InvalidArgumentException $e) {
    $emptyLabel = str_contains($e->getMessage(), 'Bezeichnung');
}
assertAb17($emptyLabel, 'Leere Bezeichnung wird abgelehnt');

OrderJobMilestoneService::markReached($jobId, $milestoneId, 9);
$reached = OrderJobMilestoneService::listForJob($jobId);
assertAb17(($reached[0]['is_reached'] ?? false) === true, 'Meilenstein ist erreicht');
$firstReachedAt = (string) ($reached[0]['reached_at'] ?? '');
assertAb17($firstReachedAt !== '', 'Erreichen speichert den Zeitpunkt');
assertAb17((int) ($reached[0]['reached_by'] ?? 0) === 9, 'Erreichen speichert die Person');

$again = false;
try {
    OrderJobMilestoneService::markReached($jobId, $milestoneId, 9);
} catch (InvalidArgumentException $e) {
    $again = str_contains($e->getMessage(), 'schon erreicht');
}
assertAb17($again, 'Zweites Erreichen wird abgelehnt');
$still = OrderJobMilestoneService::listForJob($jobId);
assertAb17((string) ($still[0]['reached_at'] ?? '') === $firstReachedAt, 'Der erste Zeitpunkt bleibt');
assertAb17(ab17VoucherCount() === $vouchersBefore, 'Erreichen legt keinen Beleg an');

$partialId = ab17InsertVoucher('partial_invoice', $work, 'draft', 'AB-17');
$finalId = ab17InsertVoucher('final_invoice', $partialId, 'sent', 'SR-17');
$billing = OrderJobMilestoneService::billingForJob($jobId);
assertAb17(($billing['partial']['exists'] ?? false) === true, 'Abschlag in der Kette ist vorhanden');
assertAb17(($billing['final']['exists'] ?? false) === true, 'Schlussrechnung in der Kette ist vorhanden');
assertAb17((int) (($billing['partial']['vouchers'][0]['id'] ?? 0)) === $partialId, 'Anzeige nennt den Abschlag');
assertAb17((int) (($billing['final']['vouchers'][0]['id'] ?? 0)) === $finalId, 'Anzeige nennt die Schlussrechnung');
assertAb17(($billing['partial']['vouchers'][0]['status_label'] ?? '') !== '', 'Anzeige nennt den Belegstatus');

$orderJobFile = OrderJobService::fileById($jobId);
$orderJobCanOpenVoucher = true;
$orderJobCanOpenContact = false;
$flash = null;
$dbConnected = true;
$user = null;
ob_start();
require $root . '/views/modules/auftrag.php';
$akteHtml = (string) ob_get_clean();
assertAb17(str_contains($akteHtml, 'Meilensteine'), 'Gerenderte Akte zeigt die Meilensteine');
assertAb17(str_contains($akteHtml, 'Rohbau fertig'), 'Gerenderte Akte zeigt die Bezeichnung');
assertAb17(str_contains($akteHtml, 'erreicht'), 'Gerenderte Akte zeigt den erreichten Stand');
assertAb17(str_contains($akteHtml, 'Abschlagsrechnung'), 'Gerenderte Akte zeigt den Abschlag');
assertAb17(str_contains($akteHtml, 'Schlussrechnung'), 'Gerenderte Akte zeigt die Schlussrechnung');
assertAb17(str_contains($akteHtml, 'vorhanden'), 'Gerenderte Akte sagt, dass der Beleg vorhanden ist');
assertAb17(str_contains($akteHtml, 'Beleg öffnen'), 'Gerenderte Akte bietet Beleg öffnen');
assertAb17(str_contains($akteHtml, 'buchhaltung-beleg-form&amp;action=edit&amp;id=' . $partialId), 'Beleg öffnen führt zum Abschlag');
assertAb17(str_contains($akteHtml, 'buchhaltung-beleg-form&amp;action=edit&amp;id=' . $finalId), 'Beleg öffnen führt zur Schlussrechnung');
assertAb17(!str_contains($akteHtml, 'AB17'), 'Gerenderte Akte ohne Plan-Code');

$invoiceStatus = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = ' . $invoice)->fetchColumn();
assertAb17($invoiceStatus === 'sent', 'Meilenstein lässt den Belegstatus');
$workStatus = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = ' . $work)->fetchColumn();
assertAb17($workStatus === 'sent', 'Meilenstein lässt den Stand des Kopfbelegs');

SettingsStore::$stored['order_fulfillment']['modules']['milestones'] = false;
$moduleOff = false;
try {
    OrderJobMilestoneService::add($jobId, 'Nach Baustein aus', 9);
} catch (InvalidArgumentException $e) {
    $moduleOff = str_contains($e->getMessage(), 'ausgeschaltet');
}
assertAb17($moduleOff, 'Baustein aus lehnt einen neuen Meilenstein ab');
assertAb17(count(OrderJobMilestoneService::listForJob($jobId)) === 1, 'Baustein aus lässt die gespeicherte Zeile');

$orderJobFile = OrderJobService::fileById($jobId);
ob_start();
require $root . '/views/modules/auftrag.php';
$hiddenHtml = (string) ob_get_clean();
assertAb17(!str_contains($hiddenHtml, 'Meilenstein speichern'), 'Baustein aus zeigt die Maske nicht');
assertAb17(!str_contains($hiddenHtml, 'Rohbau fertig'), 'Baustein aus zeigt den gespeicherten Meilenstein nicht');

echo "AB17 Selftest bestanden.\n";
exit(0);
