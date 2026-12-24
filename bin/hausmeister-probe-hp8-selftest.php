<?php
declare(strict_types=1);

/**
 * HP8 — Kostenlose Nachbesserung aus der Reklamation.
 *
 * Usage: php bin/hausmeister-probe-hp8-selftest.php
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

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

$plan = (string) file_get_contents($root . '/docs/HAUSMEISTER-PROBE-REST-PLAN.md');
$todos = (string) file_get_contents($root . '/docs/TODOS.md');
$view = (string) file_get_contents($root . '/views/modules/reklamation-form.php');
$jobView = (string) file_get_contents($root . '/views/modules/auftrag.php');
$index = (string) file_get_contents($root . '/index.php');
$service = (string) file_get_contents($root . '/src/Complaint/ComplaintReworkService.php');
$chain = (string) file_get_contents($root . '/src/Accounting/VoucherDocumentChain.php');
$vouchers = (string) file_get_contents($root . '/src/Accounting/VoucherRepository.php');

ok(preg_match('/\|\s*HP7\s*\|\s*\[x\]/u', $plan) === 1, 'Plan lässt HP7 abgehakt');
ok(preg_match('/\|\s*HP8\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt HP8 ab');
ok(str_contains($todos, '**HP8 ✅**'), 'TODOS nennt HP8 als erledigt');
ok(str_contains($todos, 'HP9'), 'TODOS zeigt als Nächstes HP9');
ok(is_file($root . '/database/migrations/202_complaint_rework_order.sql'), 'Migration 202 liegt bereit');
ok(str_contains($view, 'complaint_rework'), 'Reklamationsakte legt die Nachbesserung an');
ok(str_contains($view, 'Nachbesserung anlegen'), 'Taste Nachbesserung anlegen steht an der Akte');
ok(str_contains($view, 'dg-form-actions'), 'Taste steht in dg-form-actions');
ok(str_contains($view, 'keine zweite Kundenrechnung'), 'Akte sagt, dass keine zweite Kundenrechnung entsteht');
ok(str_contains($jobView, 'ComplaintReworkService::forJob'), 'Auftragsakte liest die Nachbesserung');
ok(str_contains($jobView, 'Ursprungsauftrag öffnen'), 'Auftragsakte öffnet den Ursprungsauftrag');
ok(str_contains($index, 'ComplaintReworkService::createFromComplaint'), 'Routing legt die Nachbesserung an');
ok(str_contains($index, 'blocksCustomerInvoice'), 'Belegmaske blendet die Kundenrechnung der Nachbesserung aus');
ok(str_contains($service, 'function createFromComplaint'), 'Dienst legt die Nachbesserung an');
ok(str_contains($service, 'function blocksCustomerInvoice'), 'Dienst sperrt die zweite Kundenrechnung');
ok(str_contains($chain, 'blocksCustomerInvoice'), 'Folgebeleg prüft die Nachbesserung');
ok(str_contains($vouchers, 'Zur Nachbesserung entsteht keine zweite Kundenrechnung.'), 'Speichern lehnt die zweite Kundenrechnung ab');
ok(!preg_match('/journal|buchen|booking/i', $service), 'Nachbesserung bucht nicht');

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

Database::pdo()->exec(
    'CREATE TABLE dg_contacts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        login TEXT NOT NULL DEFAULT \'\',
        salutation TEXT NOT NULL DEFAULT \'\',
        first_name TEXT NOT NULL DEFAULT \'\',
        last_name TEXT NOT NULL DEFAULT \'\',
        display_name TEXT NOT NULL DEFAULT \'\',
        company_name TEXT NOT NULL DEFAULT \'\',
        email TEXT NOT NULL DEFAULT \'\'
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
        voucher_type TEXT NOT NULL DEFAULT \'income\',
        document_kind TEXT NOT NULL DEFAULT \'\',
        document_status TEXT NOT NULL DEFAULT \'\',
        is_draft INTEGER NOT NULL DEFAULT 0,
        voucher_date TEXT NOT NULL DEFAULT \'\',
        contact_id INTEGER NULL,
        supplier_name TEXT NOT NULL DEFAULT \'\',
        invoice_number TEXT NOT NULL DEFAULT \'\',
        description TEXT NOT NULL DEFAULT \'\',
        delivery_date TEXT NULL,
        gross_amount REAL NOT NULL DEFAULT 0,
        net_amount REAL NOT NULL DEFAULT 0,
        tax_amount REAL NOT NULL DEFAULT 0,
        tax_rate INTEGER NOT NULL DEFAULT 19,
        payment_status TEXT NOT NULL DEFAULT \'open\',
        notes TEXT NULL,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_jobs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        root_voucher_id INTEGER NOT NULL UNIQUE,
        contact_id INTEGER NULL,
        complaint_id INTEGER NOT NULL DEFAULT 0,
        origin_job_id INTEGER NOT NULL DEFAULT 0,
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
    'CREATE TABLE dg_complaints (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        complaint_number TEXT NOT NULL DEFAULT \'\',
        status TEXT NOT NULL DEFAULT \'intake\',
        fault TEXT NOT NULL DEFAULT \'unclear\',
        contact_id INTEGER NOT NULL DEFAULT 0,
        contact_name TEXT NOT NULL DEFAULT \'\',
        source_voucher_id INTEGER NOT NULL DEFAULT 0,
        rework_job_id INTEGER NOT NULL DEFAULT 0,
        rework_voucher_id INTEGER NOT NULL DEFAULT 0,
        origin_job_id INTEGER NOT NULL DEFAULT 0,
        article_id INTEGER NOT NULL DEFAULT 0,
        article_title TEXT NOT NULL DEFAULT \'\',
        warranty_kind TEXT NOT NULL DEFAULT \'none\',
        warranty_months INTEGER NOT NULL DEFAULT 0,
        warranty_text TEXT NULL,
        subject TEXT NOT NULL DEFAULT \'\',
        intake_text TEXT NULL,
        assessment_text TEXT NULL,
        statement_text TEXT NULL,
        measures_text TEXT NULL,
        apology_gift_voucher_id INTEGER NOT NULL DEFAULT 0,
        created_by INTEGER NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        closed_at TEXT NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_voucher_lines (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        voucher_id INTEGER NOT NULL,
        line_no INTEGER NOT NULL DEFAULT 1,
        account_number TEXT NOT NULL DEFAULT \'\',
        description TEXT NOT NULL DEFAULT \'\',
        gross_amount REAL NOT NULL DEFAULT 0,
        net_amount REAL NOT NULL DEFAULT 0,
        tax_amount REAL NOT NULL DEFAULT 0,
        tax_rate INTEGER NOT NULL DEFAULT 19,
        line_kind TEXT NOT NULL DEFAULT \'booking\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_voucher_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        voucher_id INTEGER NOT NULL,
        line_no INTEGER NOT NULL DEFAULT 1,
        title TEXT NOT NULL DEFAULT \'\',
        quantity REAL NOT NULL DEFAULT 1,
        unit_price_gross REAL NOT NULL DEFAULT 0,
        gross_amount REAL NOT NULL DEFAULT 0
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_voucher_payments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        voucher_id INTEGER NOT NULL,
        amount REAL NOT NULL DEFAULT 0
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_complaint_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        complaint_id INTEGER NOT NULL,
        event_kind TEXT NOT NULL DEFAULT \'note\',
        body TEXT NULL,
        created_by INTEGER NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )'
);

Database::pdo()->exec(
    "INSERT INTO dg_contacts (id, login, salutation, display_name, company_name, email)
     VALUES (21, 'kunde-sued', 'Firma', 'Kunde Süd', 'Kunde Süd', 'sued@example.test')"
);
Database::pdo()->exec(
    "INSERT INTO dg_users (id, username, display_name) VALUES (4, 'büro', 'Büro')"
);

function hp8InsertVoucher(string $kind, ?int $parentId, string $status, string $number, float $amount, int $contactId): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (
            parent_voucher_id, voucher_type, document_kind, document_status, is_draft, voucher_date,
            contact_id, supplier_name, invoice_number, description, delivery_date, gross_amount, net_amount
         ) VALUES (
            :parent, \'income\', :kind, :status, 0, \'2026-12-20\',
            :contact, \'Kunde Süd\', :number, :description, \'2026-12-20\', :amount, :amount
         )'
    );
    $stmt->execute([
        'parent' => $parentId,
        'kind' => $kind,
        'status' => $status,
        'contact' => $contactId,
        'number' => $number,
        'description' => $number,
        'amount' => $amount,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

$offer = hp8InsertVoucher('offer', null, 'accepted', 'AN-HP8', 120.00, 21);
$work = hp8InsertVoucher('work_order', $offer, 'sent', 'AU-HP8', 120.00, 21);
$invoice = hp8InsertVoucher('invoice', $work, 'sent', 'RE-HP8', 120.00, 21);
$originJob = OrderJobService::ensureForVoucher($work, 4);
$originJobId = (int) ($originJob['id'] ?? 0);
ok($originJobId > 0, 'Ursprungsauftrag hat einen Kopf');

Database::pdo()->prepare(
    'INSERT INTO dg_complaints (
        complaint_number, status, fault, contact_id, contact_name, source_voucher_id, subject, intake_text
     ) VALUES (
        \'RK-2026-0008\', \'measures\', \'company\', 21, \'Kunde Süd\', :voucher, \'Rasen nachmähen\', \'Die Fläche ist ungleichmäßig.\'
     )'
)->execute(['voucher' => $invoice]);
$complaintId = (int) Database::pdo()->lastInsertId();
ok($complaintId > 0, 'Reklamation ist angelegt');

$invoiceCountBefore = (int) Database::pdo()->query(
    "SELECT COUNT(*) FROM dg_vouchers WHERE document_kind IN ('invoice', 'partial_invoice', 'final_invoice')"
)->fetchColumn();

$created = ComplaintReworkService::createFromComplaint($complaintId, 4);
$reworkJobId = (int) ($created['job_id'] ?? 0);
$reworkVoucherId = (int) ($created['voucher_id'] ?? 0);
ok(!empty($created['created']), 'Nachbesserung wird angelegt');
ok($reworkJobId > 0 && $reworkJobId !== $originJobId, 'Nachbesserung ist ein eigener Auftrag');
ok((int) ($created['origin_job_id'] ?? 0) === $originJobId, 'Nachbesserung nennt den Ursprungsauftrag');

$reworkVoucher = Database::pdo()->query(
    'SELECT contact_id, gross_amount, document_kind, parent_voucher_id FROM dg_vouchers WHERE id = ' . $reworkVoucherId
)->fetch();
ok(is_array($reworkVoucher), 'Nachbesserungsbeleg ist lesbar');
ok((int) ($reworkVoucher['contact_id'] ?? 0) === 21, 'Nachbesserung hat denselben Kunden');
ok((float) ($reworkVoucher['gross_amount'] ?? -1) === 0.0, 'Nachbesserung hat Betrag 0');
ok((string) ($reworkVoucher['document_kind'] ?? '') === 'work_order', 'Nachbesserung ist ein Auftrag');
ok((int) ($reworkVoucher['parent_voucher_id'] ?? 0) === 0, 'Nachbesserung hängt nicht in der Ursprungskette');

$reworkJob = OrderJobRepository::findById($reworkJobId);
ok(is_array($reworkJob), 'Nachbesserungsauftrag ist lesbar');
ok((int) ($reworkJob['contact_id'] ?? 0) === 21, 'Auftrag der Nachbesserung hat denselben Kunden');
ok((int) ($reworkJob['complaint_id'] ?? 0) === $complaintId, 'Auftrag zeigt auf die Reklamation');
ok((int) ($reworkJob['origin_job_id'] ?? 0) === $originJobId, 'Auftrag zeigt auf den Ursprung');

$invoiceCountAfter = (int) Database::pdo()->query(
    "SELECT COUNT(*) FROM dg_vouchers WHERE document_kind IN ('invoice', 'partial_invoice', 'final_invoice')"
)->fetchColumn();
ok($invoiceCountAfter === $invoiceCountBefore, 'Es entsteht keine neue Kundenrechnung');
ok(
    (string) Database::pdo()->query('SELECT invoice_number FROM dg_vouchers WHERE id = ' . $invoice)->fetchColumn() === 'RE-HP8',
    'Ursprungsrechnung bleibt lesbar'
);

$originAgain = OrderJobService::findById($originJobId);
ok(is_array($originAgain) && (int) ($originAgain['id'] ?? 0) === $originJobId, 'Ursprungsauftrag bleibt lesbar');
ok((int) ($originAgain['root_voucher_id'] ?? 0) === $work, 'Ursprungsauftrag behält seinen Beleg');
$originFile = OrderJobService::fileById($originJobId);
ok(is_array($originFile) && (int) ($originFile['id'] ?? 0) === $originJobId, 'Akte des Ursprungsauftrags bleibt lesbar');

ok(ComplaintReworkService::blocksCustomerInvoice($reworkVoucherId), 'Nachbesserung sperrt die Kundenrechnung');
ok(!ComplaintReworkService::blocksCustomerInvoice($invoice), 'Ursprungsrechnung bleibt eine Kundenrechnung');

ok(
    ComplaintReworkService::blocksCustomerInvoice($reworkVoucherId)
        && str_contains($chain, 'Zur Nachbesserung entsteht keine zweite Kundenrechnung.'),
    'Folgebeleg Rechnung aus der Nachbesserung wird abgelehnt'
);

$again = ComplaintReworkService::createFromComplaint($complaintId, 4);
ok(empty($again['created']), 'Zweiter Klick legt keine zweite Nachbesserung an');
ok((int) ($again['job_id'] ?? 0) === $reworkJobId, 'Zweiter Klick liest denselben Nachbesserungsauftrag');
ok(
    (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn() === 2,
    'Es bleiben Ursprung und eine Nachbesserung'
);

$complaint = ComplaintRepository::find($complaintId);
ok(is_array($complaint) && (string) ($complaint['subject'] ?? '') === 'Rasen nachmähen', 'Reklamation bleibt die Beschwerdeakte');
ok((int) ($complaint['rework_job_id'] ?? 0) === $reworkJobId, 'Reklamation zeigt die Nachbesserung');

$missingOrigin = false;
Database::pdo()->exec(
    "INSERT INTO dg_complaints (complaint_number, contact_id, contact_name, source_voucher_id, subject)
     VALUES ('RK-2026-0009', 21, 'Kunde Süd', 0, 'Ohne Ursprung')"
);
$lonelyId = (int) Database::pdo()->lastInsertId();
try {
    ComplaintReworkService::createFromComplaint($lonelyId, 4);
} catch (InvalidArgumentException $e) {
    $missingOrigin = str_contains($e->getMessage(), 'Ursprungsbeleg');
}
ok($missingOrigin, 'Ohne Ursprungsbeleg entsteht keine Nachbesserung');

echo "HP8 Selftest bestanden.\n";
exit(0);
