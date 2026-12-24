<?php
declare(strict_types=1);

/**
 * HP5 — Annahme setzt den Auftrag auf Planung.
 *
 * Usage: php bin/hausmeister-probe-hp5-selftest.php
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
$mail = (string) file_get_contents($root . '/src/Accounting/OfferAcceptanceMailService.php');
$jobs = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
$index = (string) file_get_contents($root . '/index.php');

ok(preg_match('/\|\s*HP4\s*\|\s*\[x\]/u', $plan) === 1, 'Plan lässt HP4 abgehakt');
ok(preg_match('/\|\s*HP5\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt HP5 ab');
ok(str_contains($todos, '**HP5 ✅**'), 'TODOS nennt HP5 als erledigt');
ok(str_contains($todos, 'HP6'), 'TODOS zeigt als Nächstes HP6');
ok(str_contains($mail, 'completeCrmAcceptance'), 'Annahme im CRM legt Bestätigung und Planung an');
ok(str_contains($mail, 'applyAcceptedOfferPlanning'), 'Mail-Annahme setzt die Planung');
ok(str_contains($mail, 'createOrderConfirmation'), 'Annahme legt die Auftragsbestätigung an, falls sie fehlt');
ok(str_contains($index, 'OfferAcceptanceMailService::completeCrmAcceptance'), 'Beide CRM-Annahmen rufen dieselbe Übernahme');
ok(substr_count($index, 'OfferAcceptanceMailService::completeCrmAcceptance') === 2, 'Speichern und Statuswechsel nehmen das Angebot an');
ok(str_contains($jobs, 'function applyAcceptedOfferPlanning'), 'OrderJobService setzt Kopf und Stand');
ok(!preg_match('/journal|buchen|booking/i', $jobs), 'OrderJobService bucht nicht');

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

function hp5InsertVoucher(string $kind, ?int $parentId, string $status, string $number): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (parent_voucher_id, document_kind, document_status, contact_id, description, delivery_date, invoice_number)
         VALUES (:parent, :kind, :status, :contact, :description, :delivery, :number)'
    );
    $stmt->execute([
        'parent' => $parentId,
        'kind' => $kind,
        'status' => $status,
        'contact' => 11,
        'description' => $number,
        'delivery' => '2026-12-24',
        'number' => $number,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

function hp5VoucherStatus(int $voucherId): string
{
    return (string) Database::pdo()->query(
        'SELECT document_status FROM dg_vouchers WHERE id = ' . $voucherId
    )->fetchColumn();
}

function hp5JobCount(): int
{
    return (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn();
}

ok(OrderJobService::planningStatusKey() === 'planned', 'Startkatalog plant mit planned');

$offer = hp5InsertVoucher('offer', null, 'accepted', 'AN-50');
$confirm = hp5InsertVoucher('order_confirmation', $offer, 'draft', 'AB-50');
$invoice = hp5InsertVoucher('invoice', $confirm, 'draft', 'RE-50');

$planned = OrderJobService::applyAcceptedOfferPlanning($offer, 7);
ok(is_array($planned), 'Annahme legt den Kopf an');
ok(($planned['fulfillment_status'] ?? '') === 'planned', 'Annahme setzt planned');
ok(hp5JobCount() === 1, 'Annahme legt genau einen Kopf an');
ok(hp5VoucherStatus($invoice) === 'draft', 'Rechnungsstatus bleibt unberührt');
ok(hp5VoucherStatus($offer) === 'accepted', 'Angebotsstatus bleibt angenommen');
ok(hp5VoucherStatus($confirm) === 'draft', 'Bestätigungsstatus bleibt unberührt');

$history = OrderJobService::historyForJob((int) $planned['id']);
ok($history !== [], 'Historie schreibt den automatischen Wechsel');
ok(($history[0]['from_value'] ?? '') === 'new' && ($history[0]['to_value'] ?? '') === 'planned', 'Historie nennt Neu nach Planung');
ok(str_contains((string) ($history[0]['note'] ?? ''), 'Annahme'), 'Historie nennt die Annahme');
$historyNotes = array_map(static fn (array $row): string => (string) ($row['note'] ?? ''), $history);
ok(in_array('Automatisch nach der Annahme auf Planung gesetzt.', $historyNotes, true), 'Historie nennt den automatischen Wechsel');

$again = OrderJobService::applyAcceptedOfferPlanning($confirm, 7);
ok(is_array($again) && (int) $again['id'] === (int) $planned['id'], 'Zweite Annahme liest denselben Kopf');
ok(hp5JobCount() === 1, 'Zweite Annahme legt keinen zweiten Kopf an');
ok(($again['fulfillment_status'] ?? '') === 'planned', 'Zweite Annahme lässt die Planung stehen');
ok(hp5VoucherStatus($invoice) === 'draft', 'Zweite Annahme lässt den Rechnungsstatus');

$offerWork = hp5InsertVoucher('offer', null, 'accepted', 'AN-51');
$work = hp5InsertVoucher('work_order', $offerWork, 'sent', 'AU-51');
$confirmWork = hp5InsertVoucher('order_confirmation', $work, 'draft', 'AB-51');
$invoiceWork = hp5InsertVoucher('invoice', $confirmWork, 'sent', 'RE-51');
$jobWork = OrderJobService::ensureForVoucher($work, 7);
ok(is_array($jobWork), 'Laufender Auftrag hat einen Kopf');
OrderJobService::changeStatus((int) $jobWork['id'], 'in_progress', 7);
$stillWork = OrderJobService::applyAcceptedOfferPlanning($offerWork, 7);
ok(is_array($stillWork) && ($stillWork['fulfillment_status'] ?? '') === 'in_progress', 'Stand In Arbeit bleibt');
ok(hp5JobCount() === 2, 'Laufender Auftrag bleibt ein Kopf');
ok(hp5VoucherStatus($invoiceWork) === 'sent', 'Rechnung des laufenden Auftrags bleibt unberührt');

$crm = OfferAcceptanceMailService::completeCrmAcceptance($offer, 7);
ok(($crm['ok'] ?? true) === false && hp5JobCount() === 2, 'Unvollständiger Beleg legt keinen weiteren Kopf an');
ok(hp5VoucherStatus($invoice) === 'draft', 'Gescheiterte CRM-Übernahme lässt den Rechnungsstatus');

echo "hausmeister-probe-hp5-selftest: OK\n";
exit(0);
