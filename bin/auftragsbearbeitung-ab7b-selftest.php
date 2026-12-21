<?php
declare(strict_types=1);

/**
 * AB7b — Standwechsel an der Board-Karte. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab7b-selftest.php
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

$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
require $root . '/src/autoload.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function assertAb7b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertAb7b(is_file($root . '/views/modules/auftraege-board.php'), 'Board-Seite ist vorhanden');
assertAb7b(is_file($root . '/src/Order/OrderJobService.php'), 'OrderJobService ist vorhanden');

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

function ab7bInsertVoucher(int $contactId, string $status, string $number): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (document_kind, document_status, contact_id, description, delivery_date, invoice_number)
         VALUES (\'work_order\', :status, :contact, :description, :delivery, :number)'
    );
    $stmt->execute([
        'status' => $status,
        'contact' => $contactId,
        'description' => $number,
        'delivery' => '2026-12-18',
        'number' => $number,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

function ab7bInsertJob(int $rootId, int $contactId, string $status): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_order_jobs (root_voucher_id, contact_id, fulfillment_status, owner_user_id, due_date, title)
         VALUES (:root, :contact, :status, :owner, :due, :title)'
    );
    $stmt->execute([
        'root' => $rootId,
        'contact' => $contactId,
        'status' => $status,
        'owner' => 7,
        'due' => '2026-12-21',
        'title' => '',
    ]);

    return (int) Database::pdo()->lastInsertId();
}

function ab7bVoucherStatus(int $voucherId): string
{
    return (string) Database::pdo()->query(
        'SELECT document_status FROM dg_vouchers WHERE id = ' . $voucherId
    )->fetchColumn();
}

function ab7bJobStatus(int $jobId): string
{
    return (string) Database::pdo()->query(
        'SELECT fulfillment_status FROM dg_order_jobs WHERE id = ' . $jobId
    )->fetchColumn();
}

function ab7bEventCount(int $jobId): int
{
    return (int) Database::pdo()->query(
        'SELECT COUNT(*) FROM dg_order_job_events WHERE job_id = ' . $jobId
    )->fetchColumn();
}

/**
 * @return array<string, mixed>
 */
function ab7bLastEvent(int $jobId): array
{
    $row = Database::pdo()->query(
        'SELECT kind, from_value, to_value, note, created_by
         FROM dg_order_job_events
         WHERE job_id = ' . $jobId . '
         ORDER BY id DESC
         LIMIT 1'
    )->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : [];
}

$workAkte = ab7bInsertVoucher(11, 'sent', 'AU-100');
$workBoard = ab7bInsertVoucher(11, 'accepted', 'AU-200');
$jobAkte = ab7bInsertJob($workAkte, 11, 'new');
$jobBoard = ab7bInsertJob($workBoard, 11, 'new');

$fromAkte = OrderJobService::changeStatus($jobAkte, 'planned', 7);
$fromBoard = OrderJobService::changeStatus($jobBoard, 'planned', 7);
assertAb7b(($fromBoard['fulfillment_status'] ?? '') === 'planned', 'Kartenwechsel setzt Geplant');
assertAb7b(ab7bJobStatus($jobBoard) === 'planned', 'Kopf speichert den Kartenstand');
assertAb7b(ab7bEventCount($jobBoard) === 1, 'Kartenwechsel schreibt ein Ereignis');
assertAb7b(ab7bEventCount($jobAkte) === 1, 'Aktenwechsel schreibt dasselbe eine Ereignis');

$eventAkte = ab7bLastEvent($jobAkte);
$eventBoard = ab7bLastEvent($jobBoard);
assertAb7b(($eventBoard['kind'] ?? '') === 'status', 'Kartenereignis ist ein Standwechsel');
assertAb7b(($eventBoard['kind'] ?? '') === ($eventAkte['kind'] ?? ''), 'Kartenwechsel schreibt dieselbe Ereignisart wie die Akte');
assertAb7b(($eventBoard['from_value'] ?? '') === ($eventAkte['from_value'] ?? ''), 'Kartenwechsel merkt denselben Ausgangsstand');
assertAb7b(($eventBoard['to_value'] ?? '') === ($eventAkte['to_value'] ?? ''), 'Kartenwechsel merkt denselben Zielstand');
assertAb7b((int) ($eventBoard['created_by'] ?? 0) === 7, 'Kartenereignis merkt die Person');
assertAb7b(($eventBoard['note'] ?? 'x') === '', 'Kartenereignis bleibt ohne Zusatztext');

$history = is_array($fromBoard['history'] ?? null) ? $fromBoard['history'] : [];
assertAb7b(count($history) === 1, 'Akte bleibt nach dem Kartenwechsel lesbar');
assertAb7b(($history[0]['from_label'] ?? '') === 'Neu', 'Historie zeigt den bisherigen Stand');
assertAb7b(($history[0]['to_label'] ?? '') === 'Geplant', 'Historie zeigt den neuen Stand');
assertAb7b(($history[0]['actor'] ?? '') === 'Anna Büro', 'Historie zeigt die Person');

assertAb7b(ab7bVoucherStatus($workBoard) === 'accepted', 'Kartenwechsel lässt den Belegstatus');
assertAb7b(ab7bVoucherStatus($workAkte) === 'sent', 'Vergleichswechsel lässt den anderen Belegstatus');

$jobs = OrderJobService::listJobs();
$grouped = OrderJobService::groupJobsForBoard($jobs, OrderFulfillmentSettings::BOARD_COLUMN_KEYS);
assertAb7b(count($grouped['planned']) === 2, 'Beide Vorgänge liegen nach dem Wechsel in Geplant');
assertAb7b($grouped['new'] === [], 'Die Karte verlässt die bisherige Spalte');

$failed = false;
try {
    OrderJobService::changeStatus($jobBoard, 'closed', 7);
} catch (InvalidArgumentException $e) {
    $failed = str_contains($e->getMessage(), 'Abgeschlossen ist nur aus Fertig oder Abgenommen');
}
assertAb7b($failed, 'Abgeschlossen aus Geplant wird auch an der Karte abgelehnt');
assertAb7b(ab7bJobStatus($jobBoard) === 'planned', 'Abgelehnter Kartenwechsel lässt den Stand');
assertAb7b(ab7bEventCount($jobBoard) === 1, 'Abgelehnter Kartenwechsel schreibt kein Ereignis');
assertAb7b(ab7bVoucherStatus($workBoard) === 'accepted', 'Abgelehnter Kartenwechsel lässt den Belegstatus');

OrderJobService::changeStatus($jobBoard, 'in_progress', 7);
OrderJobService::changeStatus($jobBoard, 'done', 7);
$closed = OrderJobService::changeStatus($jobBoard, 'closed', 7);
assertAb7b(($closed['fulfillment_status'] ?? '') === 'closed', 'Fertig darf an der Karte abgeschlossen werden');
assertAb7b(ab7bVoucherStatus($workBoard) === 'accepted', 'Abschluss an der Karte ändert den Belegstatus nicht');
assertAb7b(OrderJobService::nextStatusLabels('closed') === [], 'Abgeschlossene Karte bietet keinen weiteren Wechsel');
assertAb7b(OrderJobService::nextStatusLabels('new') !== [], 'Neue Karte bietet Folgestände');

$cancelWork = ab7bInsertVoucher(11, 'sent', 'AU-300');
$cancelJob = ab7bInsertJob($cancelWork, 11, 'waiting');
$cancelled = OrderJobService::changeStatus($cancelJob, 'cancelled', 7);
assertAb7b(($cancelled['fulfillment_status'] ?? '') === 'cancelled', 'Abgebrochen beendet die Bearbeitung an der Karte');
assertAb7b(ab7bVoucherStatus($cancelWork) === 'sent', 'Abbruch an der Karte ändert den Belegstatus nicht');

$view = (string) file_get_contents($root . '/views/modules/auftraege-board.php');
assertAb7b(str_contains($view, 'CrmAppScreen::make'), 'Board nutzt die Seiten-Schale');
assertAb7b(str_contains($view, 'dg-panel--nested'), 'Karte nutzt dg-panel--nested');
assertAb7b(str_contains($view, 'class="dg-form"'), 'Standwechsel an der Karte nutzt dg-form');
assertAb7b(str_contains($view, 'dg-form-actions'), 'Kartenknöpfe stehen in dg-form-actions');
assertAb7b(str_contains($view, 'name="fulfillment_status"'), 'Karte bietet den neuen Stand');
assertAb7b(str_contains($view, 'name="order_job_status_save"'), 'Karte sendet den Standwechsel');
assertAb7b(str_contains($view, 'name="_csrf"'), 'Karte sendet das Formular-Token');
assertAb7b(str_contains($view, 'OrderJobService::nextStatusLabels'), 'Karte zeigt dieselben Folgestände wie die Akte');
assertAb7b(str_contains($view, 'type="submit"'), 'Standwechsel an der Karte geht per Button');
assertAb7b(str_contains($view, 'dg-button dg-button--small'), 'Kartenaktion bleibt ein kleiner Button');
assertAb7b(str_contains($view, 'Belegstatus in der Buchhaltung bleibt unverändert'), 'Hinweis: Belegstatus bleibt');
assertAb7b(!str_contains($view, 'name="document_status"'), 'Karte ändert den Belegstatus nicht');
assertAb7b(!str_contains($view, 'draggable'), 'Ziehen ist nicht der einzige Weg');
assertAb7b(!str_contains($view, 'Auftragsergebnis') && !str_contains($view, 'Marge'), 'Board zeigt kein Ergebnis');
assertAb7b(!preg_match('/\bAB\d/', $view), 'Board ohne Plan-Codes');
assertAb7b(str_contains($view, 'OrderJobService::boardCatalogColumns'), 'Board liest die Spalten aus dem Katalog');

$index = (string) file_get_contents($root . '/index.php');
assertAb7b(
    str_contains($index, "\$page === 'auftraege-board' && MenuRegistry::canAccess(\$user, 'auftraege-board')"),
    'Routing öffnet das Board nur mit Zugang'
);
assertAb7b(
    preg_match("/\\\$page === 'auftraege-board' && MenuRegistry::canAccess[\\s\\S]{0,1200}order_job_status_save/", $index) === 1,
    'Board-Routing speichert den Standwechsel'
);
assertAb7b(
    preg_match("/auftraege-board[\\s\\S]{0,1600}OrderJobService::changeStatus/", $index) === 1,
    'Board-Routing ruft denselben Standwechsel wie die Akte'
);
assertAb7b(
    preg_match("/auftraege-board[\\s\\S]{0,1600}Csrf::verify/", $index) === 1,
    'Board-Routing prüft das Formular-Token'
);
assertAb7b(
    preg_match("/auftraege-board[\\s\\S]{0,1800}owner_user_id/", $index) === 1,
    'Teilrecht darf an der Karte nur eigene Aufträge wechseln'
);
assertAb7b(str_contains($index, "header('Location: ' . \$redirect"), 'Board-Routing leitet nach dem Wechsel zurück');

$service = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
assertAb7b(str_contains($service, 'Akte und Board nutzen denselben Wechsel'), 'Service nennt den gemeinsamen Wechsel');
assertAb7b(!preg_match('/SET\s+document_status/i', $service) && !preg_match('/UPDATE\s+dg_vouchers/i', $service), 'Service schreibt keinen Belegstatus');
assertAb7b(!preg_match('/\b(INSERT INTO dg_journal|UPDATE dg_vouchers)\b/', $service), 'Service bucht nicht');

$orderJobList = OrderJobService::listJobs();
$orderJobBoardColumns = ['new', 'planned', 'closed'];
$orderJobOwnOnly = false;
$orderJobOwnLocked = false;
$flash = null;
$dbConnected = true;
ob_start();
require $root . '/views/modules/auftraege-board.php';
$html = (string) ob_get_clean();
assertAb7b(str_contains($html, 'AU-100') || str_contains($html, 'AU-200') || str_contains($html, 'AU-300'), 'Gerendertes Board zeigt Vorgänge');
assertAb7b(str_contains($html, 'name="fulfillment_status"'), 'Gerenderte Karte hat Standknöpfe');
assertAb7b(str_contains($html, 'Geplant') || str_contains($html, 'Abgebrochen'), 'Gerenderte Karte nennt Folgestände');
assertAb7b(!str_contains($html, 'name="document_status"'), 'Gerendertes Board ändert den Belegstatus nicht');

echo "AB7b Selftest bestanden.\n";
exit(0);
