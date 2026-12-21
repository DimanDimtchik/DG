<?php
declare(strict_types=1);

/**
 * AB7e — Wechsel und Abschluss nach der Rolle des Standes. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab7e-selftest.php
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
require $root . '/src/autoload.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function assertAb7e(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertAb7e(is_file($root . '/src/Order/OrderJobService.php'), 'OrderJobService ist vorhanden');
assertAb7e(is_file($root . '/views/modules/auftrag.php'), 'Akte ist vorhanden');
assertAb7e(is_file($root . '/views/modules/auftraege-board.php'), 'Board ist vorhanden');

assertAb7e(OrderJobService::canTransition('new', 'planned'), 'Startkatalog: Neu darf nach Geplant');
assertAb7e(!OrderJobService::canTransition('new', 'closed'), 'Startkatalog: Neu darf nicht nach Abgeschlossen');
assertAb7e(!OrderJobService::canTransition('new', 'waiting'), 'Startkatalog: Neu behält die bisherigen Ziele');
assertAb7e(OrderJobService::canTransition('done', 'closed'), 'Startkatalog: Fertig darf nach Abgeschlossen');
assertAb7e(OrderJobService::canTransition('accepted', 'closed'), 'Startkatalog: Abgenommen darf nach Abgeschlossen');
assertAb7e(!OrderJobService::canTransition('in_progress', 'closed'), 'Startkatalog: In Arbeit darf nicht nach Abgeschlossen');
assertAb7e(OrderJobService::nextStatuses('closed') === [], 'Startkatalog: Abgeschlossen hat keinen Folgestand');
assertAb7e(OrderJobService::nextStatuses('cancelled') === [], 'Startkatalog: Abgebrochen hat keinen Folgestand');
assertAb7e(
    OrderJobService::nextStatuses('new') === ['planned', 'ready', 'in_progress', 'cancelled'],
    'Ohne eigenen Stand bleiben die Folgestände von Neu'
);

$catalog = OrderFulfillmentSettings::startCatalog();
$catalog[] = [
    'key' => 'abrechnung',
    'label' => 'Abrechnung',
    'sort' => 10,
    'role' => OrderFulfillmentSettings::ROLE_OPEN,
    'board_visible' => true,
    'hidden' => false,
];
$catalog[] = [
    'key' => 'freigabe',
    'label' => 'Freigabe',
    'sort' => 11,
    'role' => OrderFulfillmentSettings::ROLE_CLOSABLE,
    'board_visible' => true,
    'hidden' => false,
];
SettingsStore::$stored[OrderFulfillmentSettings::STORE_KEY] = [
    'enabled' => true,
    'modules' => ['board' => true],
    'status_catalog' => $catalog,
];

assertAb7e(OrderJobService::canTransition('new', 'planned'), 'Mit eigenem Stand bleibt Neu nach Geplant');
assertAb7e(!OrderJobService::canTransition('new', 'waiting'), 'Mit eigenem Stand bleibt die bisherige Sperre von Neu');
assertAb7e(OrderJobService::canTransition('new', 'abrechnung'), 'Eigener offener Stand ist von Neu erreichbar');
assertAb7e(OrderJobService::canTransition('in_progress', 'abrechnung'), 'Eigener offener Stand ist von In Arbeit erreichbar');
assertAb7e(OrderJobService::canTransition('done', 'abrechnung'), 'Eigener offener Stand ist von Fertig erreichbar');
assertAb7e(!OrderJobService::canTransition('closed', 'abrechnung'), 'Abgeschlossen erreicht den eigenen Stand nicht');
assertAb7e(!OrderJobService::canTransition('cancelled', 'abrechnung'), 'Abgebrochen erreicht den eigenen Stand nicht');
assertAb7e(OrderJobService::canTransition('abrechnung', 'new'), 'Eigener offener Stand darf nach Neu');
assertAb7e(OrderJobService::canTransition('abrechnung', 'done'), 'Eigener offener Stand darf nach Fertig');
assertAb7e(OrderJobService::canTransition('abrechnung', 'freigabe'), 'Eigener offener Stand darf zum abschlussfähigen Stand');
assertAb7e(OrderJobService::canTransition('abrechnung', 'cancelled'), 'Eigener offener Stand darf zum Abbruch');
assertAb7e(!OrderJobService::canTransition('abrechnung', 'closed'), 'Eigener offener Stand darf nicht zum Abschluss');
assertAb7e(OrderJobService::canTransition('freigabe', 'closed'), 'Abschlussfähiger eigener Stand darf zum Abschluss');
assertAb7e(!OrderJobService::canTransition('freigabe', 'freigabe'), 'Gleicher Stand ist kein Wechsel');
assertAb7e(OrderJobService::nextStatuses('closed') === [], 'Abschluss bleibt ohne Folgestand');
assertAb7e(in_array('abrechnung', OrderJobService::nextStatuses('new'), true), 'Folgestände von Neu enthalten Abrechnung');
assertAb7e(
    (OrderJobService::nextStatusLabels('abrechnung')['closed'] ?? '') === '',
    'Akte und Board bieten Abrechnung keinen Abschluss'
);
assertAb7e(
    (OrderJobService::nextStatusLabels('freigabe')['closed'] ?? '') === 'Abgeschlossen',
    'Abschlussfähiger eigener Stand zeigt den Abschluss'
);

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
    "INSERT INTO dg_contacts (id, company_name, display_name, first_name, last_name) VALUES
        (11, 'Kunde Nord', '', '', '')"
);
Database::pdo()->exec(
    "INSERT INTO dg_users (id, username, display_name) VALUES
        (7, 'anna', 'Anna Büro')"
);

function ab7eInsertVoucher(string $status, string $number): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (document_kind, document_status, contact_id, description, delivery_date, invoice_number)
         VALUES (\'work_order\', :status, 11, :description, :delivery, :number)'
    );
    $stmt->execute([
        'status' => $status,
        'description' => $number,
        'delivery' => '2026-12-18',
        'number' => $number,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

function ab7eInsertJob(int $rootId, string $status, string $title): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_order_jobs (root_voucher_id, contact_id, fulfillment_status, owner_user_id, due_date, title)
         VALUES (:root, 11, :status, 7, :due, :title)'
    );
    $stmt->execute([
        'root' => $rootId,
        'status' => $status,
        'due' => '2026-12-21',
        'title' => $title,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

function ab7eVoucherStatus(int $voucherId): string
{
    return (string) Database::pdo()->query(
        'SELECT document_status FROM dg_vouchers WHERE id = ' . $voucherId
    )->fetchColumn();
}

function ab7eJobStatus(int $jobId): string
{
    return (string) Database::pdo()->query(
        'SELECT fulfillment_status FROM dg_order_jobs WHERE id = ' . $jobId
    )->fetchColumn();
}

function ab7eEventCount(int $jobId): int
{
    return (int) Database::pdo()->query(
        'SELECT COUNT(*) FROM dg_order_job_events WHERE job_id = ' . $jobId
    )->fetchColumn();
}

$workOpen = ab7eInsertVoucher('sent', 'AU-100');
$workClose = ab7eInsertVoucher('accepted', 'AU-200');
$workReject = ab7eInsertVoucher('draft', 'AU-300');
$jobOpen = ab7eInsertJob($workOpen, 'new', 'Offener Vorgang');
$jobClose = ab7eInsertJob($workClose, 'in_progress', 'Freigabevorgang');
$jobReject = ab7eInsertJob($workReject, 'new', 'Ablehnung');

$changed = OrderJobService::changeStatus($jobOpen, 'abrechnung', 7);
assertAb7e(($changed['fulfillment_status'] ?? '') === 'abrechnung', 'Eigener Stand Abrechnung wird gespeichert');
assertAb7e(ab7eJobStatus($jobOpen) === 'abrechnung', 'Kopf speichert Abrechnung');
assertAb7e(ab7eEventCount($jobOpen) === 1, 'Wechsel nach Abrechnung schreibt ein Ereignis');
assertAb7e(ab7eVoucherStatus($workOpen) === 'sent', 'Wechsel nach Abrechnung lässt den Belegstatus');
$history = is_array($changed['history'] ?? null) ? $changed['history'] : [];
assertAb7e(($history[0]['to_label'] ?? '') === 'Abrechnung', 'Historie zeigt die Bezeichnung Abrechnung');
$closedAt = Database::pdo()->query(
    'SELECT closed_at FROM dg_order_jobs WHERE id = ' . $jobOpen
)->fetchColumn();
assertAb7e($closedAt === null || $closedAt === '', 'Abrechnung setzt keinen Abschlusszeitpunkt');

$rejected = false;
try {
    OrderJobService::changeStatus($jobOpen, 'closed', 7);
} catch (InvalidArgumentException $e) {
    $rejected = str_contains($e->getMessage(), 'abschlussfähigen Stand');
}
assertAb7e($rejected, 'Abschluss aus Abrechnung wird abgelehnt');
assertAb7e(ab7eJobStatus($jobOpen) === 'abrechnung', 'Abgelehnter Abschluss lässt den Stand');
assertAb7e(ab7eEventCount($jobOpen) === 1, 'Abgelehnter Abschluss schreibt kein Ereignis');
assertAb7e(ab7eVoucherStatus($workOpen) === 'sent', 'Abgelehnter Abschluss lässt den Belegstatus');

$fromOpen = OrderJobService::changeStatus($jobOpen, 'done', 7);
assertAb7e(($fromOpen['fulfillment_status'] ?? '') === 'done', 'Abrechnung darf nach Fertig');
assertAb7e(ab7eVoucherStatus($workOpen) === 'sent', 'Rückwechsel lässt den Belegstatus');

$plannedReject = false;
try {
    OrderJobService::changeStatus($jobReject, 'closed', 7);
} catch (InvalidArgumentException $e) {
    $plannedReject = str_contains($e->getMessage(), 'abschlussfähigen Stand');
}
assertAb7e($plannedReject, 'Abschluss aus einem nicht abschlussfähigen Stand wird abgelehnt');
assertAb7e(ab7eJobStatus($jobReject) === 'new', 'Abgelehnter Abschluss aus Neu lässt den Stand');
assertAb7e(ab7eVoucherStatus($workReject) === 'draft', 'Abgelehnter Abschluss bucht nicht');

OrderJobService::changeStatus($jobClose, 'freigabe', 7);
$closed = OrderJobService::changeStatus($jobClose, 'closed', 7);
assertAb7e(($closed['fulfillment_status'] ?? '') === 'closed', 'Freigabe darf abgeschlossen werden');
$closedAt = (string) Database::pdo()->query(
    'SELECT closed_at FROM dg_order_jobs WHERE id = ' . $jobClose
)->fetchColumn();
assertAb7e($closedAt !== '', 'Abschluss setzt weiter den Abschlusszeitpunkt');
assertAb7e(ab7eVoucherStatus($workClose) === 'accepted', 'Abschluss aus Freigabe lässt den Belegstatus');
assertAb7e(ab7eEventCount($jobClose) === 2, 'Freigabe und Abschluss schreiben je ein Ereignis');

$blocked = false;
try {
    OrderJobService::changeStatus($jobClose, 'abrechnung', 7);
} catch (InvalidArgumentException $e) {
    $blocked = str_contains($e->getMessage(), 'nicht erlaubt');
}
assertAb7e($blocked, 'Aus dem Abschluss gibt es keinen Wechsel nach Abrechnung');
assertAb7e(ab7eJobStatus($jobClose) === 'closed', 'Abgeschlossener Stand bleibt');

$file = OrderJobService::fileById($jobOpen);
assertAb7e(is_array($file), 'Akte bleibt nach dem eigenen Stand lesbar');
assertAb7e(($file['status_label'] ?? '') === 'Fertig', 'Akte zeigt den Stand nach dem Rückwechsel');
$next = is_array($file['next_statuses'] ?? null) ? $file['next_statuses'] : [];
assertAb7e(($next['abrechnung'] ?? '') === 'Abrechnung', 'Akte bietet den eigenen Stand');
assertAb7e(($next['closed'] ?? '') === 'Abgeschlossen', 'Akte bietet Fertig den Abschluss');

$orderJobFile = OrderJobService::fileById($jobReject);
$orderJobCanOpenVoucher = false;
$orderJobCanOpenContact = false;
$flash = null;
$dbConnected = true;
ob_start();
require $root . '/views/modules/auftrag.php';
$akteHtml = (string) ob_get_clean();
assertAb7e(str_contains($akteHtml, 'Abrechnung'), 'Gerenderte Akte bietet Abrechnung');
assertAb7e(str_contains($akteHtml, 'dg-form-actions'), 'Aktenwechsel steht in dg-form-actions');
assertAb7e(!str_contains($akteHtml, 'name="document_status"'), 'Gerenderte Akte ändert den Belegstatus nicht');
assertAb7e(!str_contains($akteHtml, 'value="closed"'), 'Gerenderte Akte bietet Neu keinen Abschluss');

$orderJobList = OrderJobService::listJobs();
$orderJobBoardColumns = OrderJobService::boardCatalogColumns();
$orderJobOwnOnly = false;
$orderJobOwnLocked = false;
ob_start();
require $root . '/views/modules/auftraege-board.php';
$boardHtml = (string) ob_get_clean();
assertAb7e(str_contains($boardHtml, 'Abrechnung'), 'Gerendertes Board bietet Abrechnung');
assertAb7e(str_contains($boardHtml, 'AU-300'), 'Gerendertes Board zeigt den offenen Vorgang');
assertAb7e(str_contains($boardHtml, 'dg-form-actions'), 'Kartenknöpfe stehen in dg-form-actions');
assertAb7e(!str_contains($boardHtml, 'name="document_status"'), 'Gerendertes Board ändert den Belegstatus nicht');

$akteView = (string) file_get_contents($root . '/views/modules/auftrag.php');
$boardView = (string) file_get_contents($root . '/views/modules/auftraege-board.php');
assertAb7e(str_contains($akteView, 'next_statuses'), 'Akte nutzt dieselben Folgestände');
assertAb7e(str_contains($boardView, 'OrderJobService::nextStatusLabels'), 'Board nutzt dieselben Folgestände');
assertAb7e(!preg_match('/\bAB\d/', $akteView), 'Akte ohne Plan-Codes');
assertAb7e(!preg_match('/\bAB\d/', $boardView), 'Board ohne Plan-Codes');

$index = (string) file_get_contents($root . '/index.php');
assertAb7e(str_contains($index, 'OrderJobService::changeStatus'), 'Routing ruft denselben Standwechsel');

$service = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
assertAb7e(str_contains($service, 'Akte und Board nutzen denselben Wechsel'), 'Service nennt den gemeinsamen Wechsel');
assertAb7e(!preg_match('/SET\s+document_status/i', $service) && !preg_match('/UPDATE\s+dg_vouchers/i', $service), 'Service schreibt keinen Belegstatus');
assertAb7e(!preg_match('/\b(INSERT INTO dg_journal|UPDATE dg_vouchers)\b/', $service), 'Service bucht nicht');
assertAb7e(!str_contains($service, 'INSERT INTO dg_journal'), 'Bezeichnung Abrechnung bucht nicht');

echo "AB7e Selftest bestanden.\n";
exit(0);
