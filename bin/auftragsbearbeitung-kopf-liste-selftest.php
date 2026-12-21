<?php
declare(strict_types=1);

/**
 * Fehlende Bearbeitungsköpfe entstehen beim Öffnen der Auftragsliste.
 * Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-kopf-liste-selftest.php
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

function assertKopfListe(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$index = (string) file_get_contents($root . '/index.php');
assertKopfListe(
    preg_match("/page === 'auftraege' && MenuRegistry::canAccess[\\s\\S]{0,500}OrderJobService::ensureMissingHeads/", $index) === 1,
    'Auftragsliste legt fehlende Köpfe an'
);
assertKopfListe(
    preg_match("/page === 'auftraege-board' && MenuRegistry::canAccess[\\s\\S]{0,1800}OrderJobService::ensureMissingHeads/", $index) === 1,
    'Board legt fehlende Köpfe an'
);
assertKopfListe(
    preg_match("/page === 'auftraege-auswertung' && MenuRegistry::canAccess[\\s\\S]{0,200}OrderJobService::ensureMissingHeads/", $index) === 1,
    'Auswertung legt fehlende Köpfe an'
);
assertKopfListe(
    preg_match("/page === 'auftraege-pipeline'[\\s\\S]{0,400}ensureMissingHeads/", $index) !== 1,
    'Vertrieb legt keinen Kopf an'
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
    "INSERT INTO dg_contacts (id, company_name) VALUES (11, 'Kunde Nord'), (22, 'Kunde Süd')"
);
Database::pdo()->exec(
    "INSERT INTO dg_users (id, username, display_name) VALUES (7, 'anna', 'Anna Büro')"
);

function kopfListeInsert(string $kind, ?int $parentId, int $contactId, string $status, string $number): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (parent_voucher_id, document_kind, document_status, contact_id, description, delivery_date, invoice_number)
         VALUES (:parent, :kind, :status, :contact, :description, :delivery, :number)'
    );
    $stmt->execute([
        'parent' => $parentId,
        'kind' => $kind,
        'status' => $status,
        'contact' => $contactId,
        'description' => $kind,
        'delivery' => '2026-12-20',
        'number' => $number,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

$offerOnly = kopfListeInsert('offer', null, 11, 'sent', 'AN-1');
$confirmDraft = kopfListeInsert('order_confirmation', null, 22, 'draft', 'AB-2');
$offerA = kopfListeInsert('offer', null, 11, 'accepted', 'AN-3');
$workA = kopfListeInsert('work_order', $offerA, 11, 'sent', 'AU-3');
$confirmA = kopfListeInsert('order_confirmation', $workA, 11, 'sent', 'AB-3');

SettingsStore::$stored[OrderFulfillmentSettings::STORE_KEY] = ['enabled' => false];
assertKopfListe(OrderJobService::ensureMissingHeads(7) === 0, 'Ausgeschalteter Kern legt keinen Kopf an');
assertKopfListe(
    (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn() === 0,
    'Ausgeschalteter Kern lässt die Vorgangstabelle leer'
);

SettingsStore::$stored[OrderFulfillmentSettings::STORE_KEY] = ['enabled' => true];
$created = OrderJobService::ensureMissingHeads(7);
assertKopfListe($created === 2, 'Eingeschalteter Kern legt zwei Köpfe an');
assertKopfListe(OrderJobService::findForVoucher($offerOnly) === null, 'Bloßes Angebot bleibt ohne Kopf');

$draftJob = OrderJobService::findForVoucher($confirmDraft);
assertKopfListe(is_array($draftJob), 'Auftragsbestätigung im Entwurf bekommt einen Kopf');
assertKopfListe((int) ($draftJob['root_voucher_id'] ?? 0) === $confirmDraft, 'Entwurf hängt an der Auftragsbestätigung');
assertKopfListe((int) ($draftJob['created_by'] ?? 0) === 7, 'Kopf merkt die Person, die die Liste öffnet');

$chainJob = OrderJobService::findForVoucher($confirmA);
assertKopfListe(is_array($chainJob), 'Kette mit Auftrag bekommt einen Kopf');
assertKopfListe((int) ($chainJob['root_voucher_id'] ?? 0) === $workA, 'Kette hängt am Auftrag, nicht an der Bestätigung');
assertKopfListe((int) $chainJob['id'] !== (int) $draftJob['id'], 'Zwei Ketten haben zwei Köpfe');

$again = OrderJobService::ensureMissingHeads(7);
assertKopfListe($again === 0, 'Zweiter Lauf legt keinen weiteren Kopf an');
assertKopfListe(
    (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn() === 2,
    'Zwei Ketten bleiben bei zwei Köpfen'
);

$list = OrderJobService::listJobs();
assertKopfListe(count($list) === 2, 'Liste zeigt die angelegten Vorgänge');

$draftStatus = (string) Database::pdo()->query(
    'SELECT document_status FROM dg_vouchers WHERE id = ' . $confirmDraft
)->fetchColumn();
assertKopfListe($draftStatus === 'draft', 'Anlegen ändert den Belegstatus nicht');

echo "Kopf-Liste Selftest bestanden.\n";
exit(0);
