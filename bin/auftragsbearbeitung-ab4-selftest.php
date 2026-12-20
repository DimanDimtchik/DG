<?php
declare(strict_types=1);

/**
 * AB4 — Liste mit Filter Stand und eigene. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab4-selftest.php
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

function assertAb4(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertAb4(is_file($root . '/src/Order/OrderJobService.php'), 'OrderJobService ist vorhanden');
assertAb4(is_file($root . '/views/modules/auftraege.php'), 'Listenseite ist vorhanden');
assertAb4(!is_file($root . '/views/modules/auftrag.php'), 'AB4 legt keine Akte an');

$labels = OrderJobService::statusLabels();
assertAb4(($labels['new'] ?? '') === 'Neu', 'Stand new heißt Neu');
assertAb4(($labels['in_progress'] ?? '') === 'In Arbeit', 'Stand in_progress heißt In Arbeit');
assertAb4(($labels['closed'] ?? '') === 'Abgeschlossen', 'Stand closed heißt Abgeschlossen');
assertAb4(OrderJobService::normalizeStatusFilter('waiting') === 'waiting', 'Bekannter Standfilter bleibt');
assertAb4(OrderJobService::normalizeStatusFilter('ueberfaellig') === '', 'Unbekannter Filter wird nicht übernommen');
assertAb4(OrderJobService::normalizeStatusFilter('overdue') === '', 'Überfällig ist kein Listenfilter');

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
    "INSERT INTO dg_contacts (id, company_name, display_name, first_name, last_name) VALUES
        (11, 'Kunde Nord', '', '', ''),
        (22, '', 'Kunde Süd', '', '')"
);
Database::pdo()->exec(
    "INSERT INTO dg_users (id, username, display_name) VALUES
        (7, 'anna', 'Anna Büro'),
        (8, 'bert', '')"
);

function ab4InsertVoucher(int $contactId, string $number, string $delivery, string $status): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (document_kind, document_status, contact_id, description, delivery_date, invoice_number)
         VALUES (\'work_order\', :status, :contact, :description, :delivery, :number)'
    );
    $stmt->execute([
        'status' => $status,
        'contact' => $contactId,
        'description' => 'Auftrag',
        'delivery' => $delivery,
        'number' => $number,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

function ab4InsertJob(int $rootId, int $contactId, string $status, ?int $ownerId, ?string $due): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_order_jobs (root_voucher_id, contact_id, fulfillment_status, owner_user_id, due_date, title)
         VALUES (:root, :contact, :status, :owner, :due, \'\')'
    );
    $stmt->execute([
        'root' => $rootId,
        'contact' => $contactId,
        'status' => $status,
        'owner' => $ownerId,
        'due' => $due,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

$voucherA = ab4InsertVoucher(11, 'AU-100', '2026-12-18', 'sent');
$voucherB = ab4InsertVoucher(22, 'AU-200', '2026-12-22', 'sent');
$voucherC = ab4InsertVoucher(11, '', '2026-12-30', 'draft');
$jobA = ab4InsertJob($voucherA, 11, 'in_progress', 7, '2026-12-21');
$jobB = ab4InsertJob($voucherB, 22, 'waiting', 8, null);
$jobC = ab4InsertJob($voucherC, 11, 'new', 7, '');

$all = OrderJobService::listJobs();
assertAb4(count($all) === 3, 'Liste zeigt alle vorhandenen Vorgänge');
assertAb4((int) ($all[0]['id'] ?? 0) === $jobC, 'Liste sortiert den neuesten Vorgang zuerst');

$byId = [];
foreach ($all as $row) {
    $byId[(int) $row['id']] = $row;
}
assertAb4(($byId[$jobA]['number'] ?? '') === 'AU-100', 'Nummer kommt vom Kopfbeleg');
assertAb4(($byId[$jobA]['customer'] ?? '') === 'Kunde Nord', 'Kunde zeigt die Firma');
assertAb4(($byId[$jobA]['status_label'] ?? '') === 'In Arbeit', 'Stand erscheint deutsch');
assertAb4(($byId[$jobA]['due_date'] ?? '') === '2026-12-21', 'Eigene Frist geht vor dem Lieferdatum');
assertAb4(($byId[$jobA]['owner'] ?? '') === 'Anna Büro', 'Verantwortlich zeigt den Anzeigenamen');
assertAb4(($byId[$jobB]['customer'] ?? '') === 'Kunde Süd', 'Kunde ohne Firma zeigt den Anzeigenamen');
assertAb4(($byId[$jobB]['due_date'] ?? '') === '2026-12-22', 'Leere Frist nimmt das Lieferdatum des Kopfbelegs');
assertAb4(($byId[$jobB]['owner'] ?? '') === 'bert', 'Ohne Anzeigename gilt der Benutzername');
assertAb4(($byId[$jobC]['number'] ?? '') === (string) $voucherC, 'Ohne Belegnummer bleibt die Kopfnummer sichtbar');
assertAb4(($byId[$jobC]['due_date'] ?? '') === '2026-12-30', 'Leere Zeichenfrist nimmt ebenfalls das Lieferdatum');
assertAb4(!isset($byId[$jobA]['overdue']), 'Liste markiert noch nicht als überfällig');
assertAb4(!array_key_exists('margin', $byId[$jobA]), 'Liste zeigt keine Marge');

$waiting = OrderJobService::listJobs(['status' => 'waiting']);
assertAb4(count($waiting) === 1 && (int) $waiting[0]['id'] === $jobB, 'Filter Stand zeigt nur den gewählten Stand');

$unknown = OrderJobService::listJobs(['status' => 'ueberfaellig']);
assertAb4(count($unknown) === 3, 'Unbekannter Standfilter ändert die Liste nicht');

$own = OrderJobService::listJobs(['own' => true, 'user_id' => 7]);
$ownIds = array_map(static fn (array $row): int => (int) $row['id'], $own);
sort($ownIds);
$expectedOwn = [$jobA, $jobC];
sort($expectedOwn);
assertAb4($ownIds === $expectedOwn, 'Filter eigene zeigt nur die Zuweisung der Person');

$ownAndStatus = OrderJobService::listJobs(['status' => 'new', 'own' => true, 'user_id' => 7]);
assertAb4(count($ownAndStatus) === 1 && (int) $ownAndStatus[0]['id'] === $jobC, 'Stand und eigene wirken zusammen');

assertAb4(OrderJobService::listJobs(['own' => true, 'user_id' => 0]) === [], 'Eigene ohne Person zeigt keine fremden Vorgänge');

$jobCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn();
assertAb4($jobCount === 3, 'Liste legt keinen Kopf an');

$statusA = (string) Database::pdo()->query(
    'SELECT document_status FROM dg_vouchers WHERE id = ' . $voucherA
)->fetchColumn();
assertAb4($statusA === 'sent', 'Liste ändert den Belegstatus nicht');

$view = (string) file_get_contents($root . '/views/modules/auftraege.php');
assertAb4(str_contains($view, 'class="dg-wrap"'), 'Liste nutzt dg-wrap');
assertAb4(str_contains($view, 'dg-page-title'), 'Liste nutzt dg-page-title');
assertAb4(str_contains($view, 'dg-table'), 'Liste nutzt dg-table');
assertAb4(str_contains($view, 'dg-table-wrap'), 'Liste nutzt dg-table-wrap');
assertAb4(str_contains($view, 'dg-form'), 'Filter nutzt dg-form');
assertAb4(str_contains($view, 'dg-form-actions'), 'Filter-Submit steht in dg-form-actions');
assertAb4(str_contains($view, '>Nummer<'), 'Spalte Nummer');
assertAb4(str_contains($view, '>Kunde<'), 'Spalte Kunde');
assertAb4(str_contains($view, '>Stand<'), 'Spalte Stand');
assertAb4(str_contains($view, '>Frist<'), 'Spalte Frist');
assertAb4(str_contains($view, '>Verantwortlich<'), 'Spalte verantwortlich');
assertAb4(str_contains($view, 'name="status"'), 'Filter Stand');
assertAb4(str_contains($view, 'name="eigene"'), 'Filter eigene');
assertAb4(!str_contains($view, 'Überfällig') && !str_contains($view, 'ueberfaellig'), 'Kein Überfällig-Filter');
assertAb4(!str_contains($view, 'page=auftrag'), 'Liste verlinkt die Akte noch nicht');
assertAb4(!str_contains($view, 'Die Liste folgt.'), 'Platzhalter der Zugangseite ist ersetzt');
assertAb4(!preg_match('/\bAB\d/', $view), 'Liste ohne Plan-Codes');
assertAb4(!str_contains($view, 'Auftragsergebnis') && !str_contains($view, 'Marge'), 'Liste zeigt kein Ergebnis');

$index = (string) file_get_contents($root . '/index.php');
assertAb4(str_contains($index, 'OrderJobService::listJobs'), 'Routing lädt die Listendaten');
assertAb4(str_contains($index, "'orderJobList'"), 'Listendaten erreichen die Seite');
assertAb4(
    str_contains($index, "moduleLevel(\$user, 'auftragsbearbeitung') === 'partial'"),
    'Teilrecht beschränkt die Liste auf eigene Aufträge'
);

echo "AB4 Selftest bestanden.\n";
exit(0);
