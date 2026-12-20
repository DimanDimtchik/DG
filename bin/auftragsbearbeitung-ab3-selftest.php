<?php
declare(strict_types=1);

/**
 * AB3 — Kopf aus der Kette anlegen und lesen. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab3-selftest.php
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

function assertAb3(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertAb3(str_contains($autoload, "'OrderJobRepository' => '/src/Order/OrderJobRepository.php'"), 'Autoload kennt OrderJobRepository');
assertAb3(str_contains($autoload, "'OrderJobService' => '/src/Order/OrderJobService.php'"), 'Autoload kennt OrderJobService');
assertAb3(is_file($root . '/src/Order/OrderJobRepository.php'), 'OrderJobRepository ist vorhanden');
assertAb3(is_file($root . '/src/Order/OrderJobService.php'), 'OrderJobService ist vorhanden');
assertAb3(!is_file($root . '/views/modules/auftrag.php'), 'AB3 legt keine Akte an');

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
        delivery_date TEXT NULL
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

function ab3InsertVoucher(
    string $kind,
    ?int $parentId,
    int $contactId,
    string $status,
    string $description
): int {
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (parent_voucher_id, document_kind, document_status, contact_id, description, delivery_date)
         VALUES (:parent, :kind, :status, :contact, :description, :delivery)'
    );
    $stmt->execute([
        'parent' => $parentId,
        'kind' => $kind,
        'status' => $status,
        'contact' => $contactId,
        'description' => $description,
        'delivery' => '2026-12-20',
    ]);

    return (int) Database::pdo()->lastInsertId();
}

// Kette 1: Angebot → Auftrag → Auftragsbestätigung → Rechnung
$offerA = ab3InsertVoucher('offer', null, 11, 'accepted', 'Angebot A');
$workA = ab3InsertVoucher('work_order', $offerA, 11, 'sent', 'Auftrag A');
$confirmA = ab3InsertVoucher('order_confirmation', $workA, 11, 'sent', 'Bestätigung A');
$invoiceA = ab3InsertVoucher('invoice', $confirmA, 11, 'draft', 'Rechnung A');

// Kette 2: nur Auftragsbestätigung und Lieferschein
$confirmB = ab3InsertVoucher('order_confirmation', null, 22, 'sent', 'Bestätigung B');
$deliveryB = ab3InsertVoucher('delivery_note', $confirmB, 22, 'sent', 'Lieferschein B');

// Kette 3: bloßes Angebot
$offerOnly = ab3InsertVoucher('offer', null, 33, 'sent', 'Nur Angebot');

assertAb3(OrderJobService::findForVoucher($invoiceA) === null, 'Lesen legt noch keinen Kopf an');

$jobA = OrderJobService::ensureForVoucher($invoiceA, 7);
assertAb3(is_array($jobA), 'Kette 1 legt einen Kopf an');
assertAb3((int) ($jobA['root_voucher_id'] ?? 0) === $workA, 'Kette 1 hängt am Auftrag, nicht an der Bestätigung');
assertAb3((int) ($jobA['contact_id'] ?? 0) === 11, 'Kette 1 übernimmt den Kunden vom Auftrag');
assertAb3(($jobA['fulfillment_status'] ?? '') === 'new', 'Neuer Kopf beginnt mit Stand new');
assertAb3((int) ($jobA['created_by'] ?? 0) === 7, 'Angelegt von der übergebenen Person');
assertAb3(($jobA['title'] ?? 'x') === '', 'Leere Bezeichnung bleibt leer');
assertAb3(($jobA['due_date'] ?? 'x') === '', 'Frist bleibt leer, solange keine eigene Frist gesetzt ist');

$jobAFromOffer = OrderJobService::ensureForVoucher($offerA, 8);
$jobAFromConfirm = OrderJobService::findForVoucher($confirmA);
assertAb3(is_array($jobAFromOffer) && (int) $jobAFromOffer['id'] === (int) $jobA['id'], 'Angebot derselben Kette liest denselben Kopf');
assertAb3(is_array($jobAFromConfirm) && (int) $jobAFromConfirm['id'] === (int) $jobA['id'], 'Bestätigung derselben Kette liest denselben Kopf');
assertAb3((int) ($jobAFromOffer['created_by'] ?? 0) === 7, 'Erneutes Anlegen schreibt den Kopf nicht um');

$jobB = OrderJobService::ensureForVoucher($deliveryB, 7);
assertAb3(is_array($jobB), 'Kette 2 legt einen Kopf an');
assertAb3((int) ($jobB['root_voucher_id'] ?? 0) === $confirmB, 'Ohne Auftrag hängt Kette 2 an der Auftragsbestätigung');
assertAb3((int) ($jobB['contact_id'] ?? 0) === 22, 'Kette 2 übernimmt den Kunden der Bestätigung');
assertAb3((int) $jobB['id'] !== (int) $jobA['id'], 'Zwei Ketten haben zwei Köpfe');

$jobCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn();
assertAb3($jobCount === 2, 'Zwei Ketten erzeugen genau zwei Köpfe');

$againB = OrderJobService::ensureForVoucher($confirmB, 9);
assertAb3(is_array($againB) && (int) $againB['id'] === (int) $jobB['id'], 'Zweiter Aufruf an Kette 2 bleibt derselbe Kopf');
$jobCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn();
assertAb3($jobCount === 2, 'Erneutes Anlegen erzeugt keinen dritten Kopf');

assertAb3(OrderJobService::ensureForVoucher($offerOnly, 7) === null, 'Bloßes Angebot wird kein Bearbeitungsvorgang');
assertAb3(OrderJobService::findForVoucher($offerOnly) === null, 'Bloßes Angebot hat keinen Kopf');
assertAb3(OrderJobService::ensureForVoucher(9999, 7) === null, 'Unbekannter Beleg legt keinen Kopf an');

$invoiceStatus = (string) Database::pdo()->query(
    'SELECT document_status FROM dg_vouchers WHERE id = ' . $invoiceA
)->fetchColumn();
assertAb3($invoiceStatus === 'draft', 'Anlegen ändert den Belegstatus nicht');

$eventCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_events')->fetchColumn();
assertAb3($eventCount === 0, 'Anlegen schreibt noch keine Stand-Historie');

$byId = OrderJobService::findById((int) $jobA['id']);
assertAb3(is_array($byId) && (int) $byId['root_voucher_id'] === $workA, 'Kopf lässt sich über die eigene Nummer lesen');

$roots = Database::pdo()->query('SELECT root_voucher_id FROM dg_order_jobs ORDER BY id ASC')->fetchAll(PDO::FETCH_COLUMN);
assertAb3(
    array_map('intval', $roots) === [$workA, $confirmB],
    'Wurzeln sind nur Auftrag oder Auftragsbestätigung'
);

echo "AB3 Selftest bestanden.\n";
exit(0);
