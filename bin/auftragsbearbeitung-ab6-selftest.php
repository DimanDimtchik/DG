<?php
declare(strict_types=1);

/**
 * AB6 — Standwechsel und Historie. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab6-selftest.php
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

function assertAb6(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertAb6(is_file($root . '/views/modules/auftrag.php'), 'Akte ist vorhanden');
assertAb6(is_file($root . '/src/Order/OrderJobService.php'), 'OrderJobService ist vorhanden');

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

function ab6InsertVoucher(
    string $kind,
    ?int $parentId,
    int $contactId,
    string $status,
    string $number
): int {
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (parent_voucher_id, document_kind, document_status, contact_id, description, delivery_date, invoice_number)
         VALUES (:parent, :kind, :status, :contact, :description, :delivery, :number)'
    );
    $stmt->execute([
        'parent' => $parentId,
        'kind' => $kind,
        'status' => $status,
        'contact' => $contactId,
        'description' => $number,
        'delivery' => '2026-12-18',
        'number' => $number,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

function ab6InsertJob(int $rootId, int $contactId, string $status): int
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

function ab6VoucherStatus(int $voucherId): string
{
    return (string) Database::pdo()->query(
        'SELECT document_status FROM dg_vouchers WHERE id = ' . $voucherId
    )->fetchColumn();
}

function ab6JobStatus(int $jobId): string
{
    return (string) Database::pdo()->query(
        'SELECT fulfillment_status FROM dg_order_jobs WHERE id = ' . $jobId
    )->fetchColumn();
}

function ab6EventCount(int $jobId): int
{
    return (int) Database::pdo()->query(
        'SELECT COUNT(*) FROM dg_order_job_events WHERE job_id = ' . $jobId
    )->fetchColumn();
}

$offer = ab6InsertVoucher('offer', null, 11, 'accepted', 'AN-10');
$work = ab6InsertVoucher('work_order', $offer, 11, 'sent', 'AU-100');
$invoice = ab6InsertVoucher('invoice', $work, 11, 'draft', 'RE-100');
$jobId = ab6InsertJob($work, 11, 'new');

assertAb6(OrderJobService::canTransition('new', 'planned'), 'Neu darf nach Geplant');
assertAb6(!OrderJobService::canTransition('new', 'closed'), 'Neu darf nicht direkt nach Abgeschlossen');
assertAb6(OrderJobService::canTransition('done', 'closed'), 'Fertig darf nach Abgeschlossen');
assertAb6(OrderJobService::canTransition('accepted', 'closed'), 'Abgenommen darf nach Abgeschlossen');
assertAb6(!OrderJobService::canTransition('in_progress', 'closed'), 'In Arbeit darf nicht nach Abgeschlossen');
assertAb6(OrderJobService::nextStatuses('closed') === [], 'Abgeschlossen hat keinen Folgestand');
assertAb6(OrderJobService::nextStatuses('cancelled') === [], 'Abgebrochen hat keinen Folgestand');

$changed = OrderJobService::changeStatus($jobId, 'planned', 7);
assertAb6(($changed['fulfillment_status'] ?? '') === 'planned', 'Standwechsel setzt Geplant');
assertAb6(ab6JobStatus($jobId) === 'planned', 'Kopf speichert den neuen Stand');
assertAb6(ab6EventCount($jobId) === 1, 'Standwechsel schreibt ein Ereignis');
assertAb6(ab6VoucherStatus($work) === 'sent', 'Standwechsel lässt den Auftragsstatus');
assertAb6(ab6VoucherStatus($invoice) === 'draft', 'Standwechsel lässt den Rechnungsstatus');
assertAb6(ab6VoucherStatus($offer) === 'accepted', 'Standwechsel lässt den Angebotsstatus');

$history = is_array($changed['history'] ?? null) ? $changed['history'] : [];
assertAb6(count($history) === 1, 'Akte liefert die Historie');
assertAb6(($history[0]['kind'] ?? '') === 'status', 'Ereignis ist ein Standwechsel');
assertAb6(($history[0]['from_label'] ?? '') === 'Neu', 'Historie zeigt den bisherigen Stand');
assertAb6(($history[0]['to_label'] ?? '') === 'Geplant', 'Historie zeigt den neuen Stand');
assertAb6(($history[0]['actor'] ?? '') === 'Anna Büro', 'Historie zeigt die Person');
assertAb6(trim((string) ($history[0]['created_at'] ?? '')) !== '', 'Historie zeigt den Zeitpunkt');
assertAb6((int) ($history[0]['created_by'] ?? 0) === 7, 'Ereignis merkt die Person');

$closedAt = Database::pdo()->query(
    'SELECT closed_at FROM dg_order_jobs WHERE id = ' . $jobId
)->fetchColumn();
assertAb6($closedAt === null || $closedAt === '', 'Geplant setzt keinen Abschlusszeitpunkt');

$failed = false;
try {
    OrderJobService::changeStatus($jobId, 'closed', 7);
} catch (InvalidArgumentException $e) {
    $failed = str_contains($e->getMessage(), 'Abgeschlossen ist nur aus Fertig oder Abgenommen');
}
assertAb6($failed, 'Abgeschlossen aus Geplant wird abgelehnt');
assertAb6(ab6JobStatus($jobId) === 'planned', 'Abgelehnter Wechsel lässt den Stand');
assertAb6(ab6EventCount($jobId) === 1, 'Abgelehnter Wechsel schreibt kein Ereignis');
assertAb6(ab6VoucherStatus($work) === 'sent', 'Abgelehnter Wechsel lässt den Belegstatus');

OrderJobService::changeStatus($jobId, 'in_progress', 7);
OrderJobService::changeStatus($jobId, 'done', 7);
$closed = OrderJobService::changeStatus($jobId, 'closed', 7);
assertAb6(($closed['fulfillment_status'] ?? '') === 'closed', 'Fertig darf abgeschlossen werden');
assertAb6(ab6EventCount($jobId) === 4, 'Jeder erlaubte Wechsel schreibt ein Ereignis');
$closedAt = (string) Database::pdo()->query(
    'SELECT closed_at FROM dg_order_jobs WHERE id = ' . $jobId
)->fetchColumn();
assertAb6($closedAt !== '', 'Abschluss setzt den Abschlusszeitpunkt');
assertAb6(ab6VoucherStatus($invoice) === 'draft', 'Abschluss bucht die Rechnung nicht');
assertAb6(ab6VoucherStatus($work) === 'sent', 'Abschluss ändert den Belegstatus nicht');

$blocked = false;
try {
    OrderJobService::changeStatus($jobId, 'done', 7);
} catch (InvalidArgumentException $e) {
    $blocked = str_contains($e->getMessage(), 'nicht erlaubt');
}
assertAb6($blocked, 'Aus Abgeschlossen gibt es in dieser Stufe keinen Wechsel');
assertAb6(ab6JobStatus($jobId) === 'closed', 'Abgeschlossener Stand bleibt');
assertAb6(ab6EventCount($jobId) === 4, 'Historie wird nicht gelöscht');

$acceptWork = ab6InsertVoucher('work_order', null, 11, 'sent', 'AU-300');
$acceptJob = ab6InsertJob($acceptWork, 11, 'accepted');
$fromAccepted = OrderJobService::changeStatus($acceptJob, 'closed', 7);
assertAb6(($fromAccepted['fulfillment_status'] ?? '') === 'closed', 'Abgenommen darf abgeschlossen werden');
assertAb6(ab6VoucherStatus($acceptWork) === 'sent', 'Abschluss aus Abgenommen lässt den Belegstatus');

$cancelWork = ab6InsertVoucher('work_order', null, 11, 'accepted', 'AU-400');
$cancelJob = ab6InsertJob($cancelWork, 11, 'in_progress');
$cancelled = OrderJobService::changeStatus($cancelJob, 'cancelled', 7);
assertAb6(($cancelled['fulfillment_status'] ?? '') === 'cancelled', 'Abgebrochen beendet die Bearbeitung');
assertAb6(ab6VoucherStatus($cancelWork) === 'accepted', 'Abbruch ändert den Belegstatus nicht');

$same = false;
try {
    OrderJobService::changeStatus($cancelJob, 'cancelled', 7);
} catch (InvalidArgumentException $e) {
    $same = str_contains($e->getMessage(), 'unverändert');
}
assertAb6($same, 'Gleicher Stand schreibt kein zweites Ereignis');
assertAb6(ab6EventCount($cancelJob) === 1, 'Abbruch schreibt genau ein Ereignis');

$unknown = false;
try {
    OrderJobService::changeStatus($cancelJob, 'nope', 7);
} catch (InvalidArgumentException $e) {
    $unknown = true;
}
assertAb6($unknown, 'Unbekannter Stand wird abgelehnt');

assertAb6(OrderJobService::historyForJob(0) === [], 'Ohne Vorgang keine Historie');

$file = OrderJobService::fileById($jobId);
assertAb6(is_array($file), 'Akte bleibt nach dem Wechsel lesbar');
assertAb6(($file['status_label'] ?? '') === 'Abgeschlossen', 'Akte zeigt den neuen Stand');
assertAb6(count($file['history'] ?? []) === 4, 'Akte zeigt die ganze Historie');
assertAb6(($file['next_statuses'] ?? null) === [], 'Akte bietet nach Abschluss keinen Wechsel');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb6(str_contains($view, 'class="dg-wrap"'), 'Akte nutzt dg-wrap');
assertAb6(str_contains($view, 'dg-panel'), 'Akte nutzt dg-panel');
assertAb6(str_contains($view, 'class="dg-form"'), 'Standwechsel nutzt dg-form');
assertAb6(str_contains($view, 'dg-form-grid'), 'Standwechsel nutzt dg-form-grid');
assertAb6(str_contains($view, 'dg-field'), 'Standwechsel nutzt dg-field');
assertAb6(str_contains($view, 'dg-form-actions'), 'Submit steht in dg-form-actions');
assertAb6(str_contains($view, 'name="fulfillment_status"'), 'Akte bietet den neuen Stand');
assertAb6(str_contains($view, 'name="order_job_status_save"'), 'Akte sendet den Standwechsel');
assertAb6(str_contains($view, 'Stand speichern'), 'Akte speichert den Stand');
assertAb6(str_contains($view, 'Historie'), 'Akte zeigt die Historie');
assertAb6(str_contains($view, 'CrmDataTable::make'), 'Historie nutzt die Tabellenvorlage');
assertAb6(str_contains($view, 'Belegstatus in der Buchhaltung bleibt unverändert'), 'Hinweis: Belegstatus bleibt');
assertAb6(!str_contains($view, 'name="document_status"'), 'Akte ändert den Belegstatus nicht');
assertAb6(str_contains($view, 'Auftragsergebnis'), 'Akte nennt das Auftragsergebnis');
assertAb6(!str_contains($view, 'Marge'), 'Akte zeigt keine Marge');
assertAb6(!preg_match('/\bAB\d/', $view), 'Akte ohne Plan-Codes');

$index = (string) file_get_contents($root . '/index.php');
assertAb6(str_contains($index, 'order_job_status_save'), 'Routing speichert den Standwechsel');
assertAb6(str_contains($index, 'OrderJobService::changeStatus'), 'Routing ruft denselben Standwechsel');
assertAb6(
    str_contains($index, "moduleLevel(\$user, 'auftragsbearbeitung') === 'partial'"),
    'Teilrecht bleibt auf eigene Aufträge beschränkt'
);

$service = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
assertAb6(!preg_match('/SET\s+document_status/i', $service) && !preg_match('/UPDATE\s+dg_vouchers/i', $service), 'Service schreibt keinen Belegstatus');
assertAb6(!preg_match('/\b(INSERT INTO dg_journal|UPDATE dg_vouchers)\b/', $service), 'Service bucht nicht');

$repo = (string) file_get_contents($root . '/src/Order/OrderJobRepository.php');
assertAb6(str_contains($repo, 'INSERT INTO dg_order_job_events'), 'Repository hängt die Historie an');
assertAb6(!preg_match('/DELETE FROM dg_order_job_events/', $repo), 'Repository löscht keine Historie');

echo "AB6 Selftest bestanden.\n";
exit(0);
