<?php
declare(strict_types=1);

/**
 * AB8a — Überfällig in der Liste. Festes Heute. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab8a-selftest.php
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

function assertAb8a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

const AB8A_TODAY = '2026-12-20';

assertAb8a(is_file($root . '/src/Order/OrderJobService.php'), 'OrderJobService ist vorhanden');
assertAb8a(is_file($root . '/views/modules/auftraege.php'), 'Listenseite ist vorhanden');

assertAb8a(
    OrderJobService::effectiveDueDate('2026-12-21', '2026-12-18') === '2026-12-21',
    'Eigene Frist geht vor dem Lieferdatum'
);
assertAb8a(
    OrderJobService::effectiveDueDate('', '2026-12-18') === '2026-12-18',
    'Leere Frist nimmt das Lieferdatum'
);
assertAb8a(
    OrderJobService::effectiveDueDate('2026-12-21 08:00:00', '2026-12-18') === '2026-12-21',
    'Frist mit Uhrzeit zählt als Kalendertag'
);
assertAb8a(
    OrderJobService::effectiveDueDate('', '') === '',
    'Ohne Frist und ohne Lieferdatum bleibt die Frist leer'
);

assertAb8a(OrderJobService::isOverdue('2026-12-19', 'in_progress', AB8A_TODAY), 'Offener Stand mit Frist vor heute ist überfällig');
assertAb8a(OrderJobService::isOverdue('2026-12-19', 'new', AB8A_TODAY), 'Startstand mit Frist vor heute ist überfällig');
assertAb8a(!OrderJobService::isOverdue('2026-12-20', 'in_progress', AB8A_TODAY), 'Frist am heutigen Tag ist nicht überfällig');
assertAb8a(!OrderJobService::isOverdue('2026-12-21', 'waiting', AB8A_TODAY), 'Frist nach heute ist nicht überfällig');
assertAb8a(!OrderJobService::isOverdue('', 'in_progress', AB8A_TODAY), 'Ohne Frist kein Überfällig');
assertAb8a(!OrderJobService::isOverdue('2026-12-19', 'done', AB8A_TODAY), 'Fertig ist nicht überfällig');
assertAb8a(!OrderJobService::isOverdue('2026-12-19', 'accepted', AB8A_TODAY), 'Abgenommen ist nicht überfällig');
assertAb8a(!OrderJobService::isOverdue('2026-12-19', 'closed', AB8A_TODAY), 'Abgeschlossen ist nicht überfällig');
assertAb8a(!OrderJobService::isOverdue('2026-12-19', 'cancelled', AB8A_TODAY), 'Abgebrochen ist nicht überfällig');
assertAb8a(OrderJobService::isOverdue('2026-12-19', 'fremdstand', AB8A_TODAY), 'Unbekannter Stand bleibt für die Frist offen');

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
    "INSERT INTO dg_contacts (id, company_name) VALUES (11, 'Kunde Nord')"
);
Database::pdo()->exec(
    "INSERT INTO dg_users (id, username, display_name) VALUES (7, 'anna', 'Anna Büro')"
);

function ab8aInsertVoucher(string $number, string $delivery, string $status): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (document_kind, document_status, contact_id, description, delivery_date, invoice_number)
         VALUES (\'work_order\', :status, 11, \'Auftrag\', :delivery, :number)'
    );
    $stmt->execute([
        'status' => $status,
        'delivery' => $delivery,
        'number' => $number,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

function ab8aInsertJob(int $rootId, string $status, ?string $due): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_order_jobs (root_voucher_id, contact_id, fulfillment_status, owner_user_id, due_date, title)
         VALUES (:root, 11, :status, 7, :due, \'\')'
    );
    $stmt->execute([
        'root' => $rootId,
        'status' => $status,
        'due' => $due,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

$voucherLate = ab8aInsertVoucher('AU-LATE', '2026-12-01', 'sent');
$voucherToday = ab8aInsertVoucher('AU-TODAY', '2026-12-01', 'sent');
$voucherDelivery = ab8aInsertVoucher('AU-DELIV', '2026-12-18', 'sent');
$voucherOwnDue = ab8aInsertVoucher('AU-OWN', '2026-12-01', 'sent');
$voucherDone = ab8aInsertVoucher('AU-DONE', '2026-12-01', 'sent');
$voucherClosed = ab8aInsertVoucher('AU-CLOSED', '2026-12-01', 'sent');
$voucherNone = ab8aInsertVoucher('AU-NONE', '', 'draft');
$voucherCustomOpen = ab8aInsertVoucher('AU-SHIP', '2026-12-01', 'sent');
$voucherCustomReady = ab8aInsertVoucher('AU-READY', '2026-12-01', 'sent');

$jobLate = ab8aInsertJob($voucherLate, 'in_progress', '2026-12-19');
$jobToday = ab8aInsertJob($voucherToday, 'waiting', '2026-12-20');
$jobDelivery = ab8aInsertJob($voucherDelivery, 'planned', null);
$jobOwnDue = ab8aInsertJob($voucherOwnDue, 'ready', '2026-12-25');
$jobDone = ab8aInsertJob($voucherDone, 'done', '2026-12-10');
$jobClosed = ab8aInsertJob($voucherClosed, 'closed', '2026-12-10');
$jobNone = ab8aInsertJob($voucherNone, 'new', '');
$jobCustomOpen = ab8aInsertJob($voucherCustomOpen, 'versandweg', '2026-12-15');
$jobCustomReady = ab8aInsertJob($voucherCustomReady, 'abnahme', '2026-12-15');

$catalog = OrderFulfillmentSettings::startCatalog();
$catalog[] = [
    'key' => 'versandweg',
    'label' => 'Versandweg',
    'sort' => 10,
    'role' => OrderFulfillmentSettings::ROLE_OPEN,
    'board_visible' => true,
    'hidden' => false,
];
$catalog[] = [
    'key' => 'abnahme',
    'label' => 'Abnahme',
    'sort' => 11,
    'role' => OrderFulfillmentSettings::ROLE_CLOSABLE,
    'board_visible' => true,
    'hidden' => false,
];
SettingsStore::$stored[OrderFulfillmentSettings::STORE_KEY] = [
    'enabled' => true,
    'status_catalog' => $catalog,
];

$all = OrderJobService::listJobs(['today' => AB8A_TODAY]);
assertAb8a(count($all) === 9, 'Liste zeigt alle Vorgänge, auch die nicht überfälligen');

$byId = [];
foreach ($all as $row) {
    $byId[(int) $row['id']] = $row;
}

assertAb8a(($byId[$jobLate]['due_date'] ?? '') === '2026-12-19', 'Eigene Frist bleibt die wirksame Frist');
assertAb8a(!empty($byId[$jobLate]['overdue']), 'Offener Vorgang mit Frist vor dem festen Heute ist markiert');
assertAb8a(empty($byId[$jobToday]['overdue']), 'Frist am festen Heute ist nicht markiert');
assertAb8a(($byId[$jobDelivery]['due_date'] ?? '') === '2026-12-18', 'Leere Frist nimmt das Lieferdatum des Kopfbelegs');
assertAb8a(!empty($byId[$jobDelivery]['overdue']), 'Lieferdatum vor dem festen Heute macht den offenen Vorgang überfällig');
assertAb8a(($byId[$jobOwnDue]['due_date'] ?? '') === '2026-12-25', 'Spätere eigene Frist geht vor dem früheren Lieferdatum');
assertAb8a(empty($byId[$jobOwnDue]['overdue']), 'Eigene Frist nach dem festen Heute ist nicht überfällig');
assertAb8a(empty($byId[$jobDone]['overdue']), 'Fertig bleibt trotz alter Frist ohne Markierung');
assertAb8a(empty($byId[$jobClosed]['overdue']), 'Abgeschlossen bleibt trotz alter Frist ohne Markierung');
assertAb8a(($byId[$jobNone]['due_date'] ?? '') === '' && empty($byId[$jobNone]['overdue']), 'Ohne Frist keine Markierung');
assertAb8a(!empty($byId[$jobCustomOpen]['overdue']), 'Eigener offener Stand mit alter Frist ist überfällig');
assertAb8a(empty($byId[$jobCustomReady]['overdue']), 'Eigener abschlussfähiger Stand ist nicht überfällig');
assertAb8a(!array_key_exists('margin', $byId[$jobLate]), 'Liste zeigt keine Marge');

$overdue = OrderJobService::listJobs(['overdue' => true, 'today' => AB8A_TODAY]);
$overdueIds = array_map(static fn (array $row): int => (int) $row['id'], $overdue);
sort($overdueIds);
$expected = [$jobLate, $jobDelivery, $jobCustomOpen];
sort($expected);
assertAb8a($overdueIds === $expected, 'Filter Überfällig zeigt nur die offenen Vorgänge mit Frist vor dem festen Heute');

$overdueOwn = OrderJobService::listJobs([
    'overdue' => true,
    'own' => true,
    'user_id' => 7,
    'today' => AB8A_TODAY,
]);
assertAb8a(count($overdueOwn) === 3, 'Überfällig und eigene wirken zusammen');

$overdueStatus = OrderJobService::listJobs([
    'overdue' => true,
    'status' => 'done',
    'today' => AB8A_TODAY,
]);
assertAb8a($overdueStatus === [], 'Fertig erscheint nicht im Filter Überfällig');

$jobCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn();
assertAb8a($jobCount === 9, 'Liste legt keinen Kopf an');

$statusLate = (string) Database::pdo()->query(
    'SELECT document_status FROM dg_vouchers WHERE id = ' . $voucherLate
)->fetchColumn();
assertAb8a($statusLate === 'sent', 'Überfälligkeit ändert den Belegstatus nicht');

$view = (string) file_get_contents($root . '/views/modules/auftraege.php');
assertAb8a(str_contains($view, 'class="dg-form') || str_contains($view, 'dg-form'), 'Filter nutzt dg-form');
assertAb8a(str_contains($view, 'dg-form-actions'), 'Filter-Submit steht in dg-form-actions');
assertAb8a(str_contains($view, 'name="ueberfaellig"'), 'Filter Überfällig');
assertAb8a(str_contains($view, 'dg-badge dg-badge--error'), 'Markierung nutzt das Katalog-Badge');
assertAb8a(str_contains($view, 'Überfällig'), 'Liste nennt Überfällig');
assertAb8a(!str_contains($view, 'mail(') && !str_contains($view, 'sendMail'), 'Liste verschickt keine Mail');
assertAb8a(!preg_match('/\bAB\d/', $view), 'Liste ohne Plan-Codes');
assertAb8a(!str_contains($view, 'Auftragsergebnis') && !str_contains($view, 'Marge'), 'Liste zeigt kein Ergebnis');

$service = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
assertAb8a(!str_contains($service, 'mail(') && !preg_match('/\bsendMail\b/', $service), 'Fristregel verschickt keine Mail');
assertAb8a(!preg_match('/SET\s+document_status/i', $service) && !preg_match('/UPDATE\s+dg_vouchers/i', $service), 'Service schreibt keinen Belegstatus');

$_GET = [];
$orderJobList = OrderJobService::listJobs(['today' => AB8A_TODAY]);
$orderJobStatusFilter = '';
$orderJobOwnOnly = false;
$orderJobOwnLocked = false;
$flash = null;
$dbConnected = true;
ob_start();
require $root . '/views/modules/auftraege.php';
$listHtml = (string) ob_get_clean();
assertAb8a(str_contains($listHtml, 'AU-LATE') && str_contains($listHtml, 'AU-TODAY'), 'Gerenderte Liste zeigt überfällige und fristgerechte Vorgänge');
assertAb8a(str_contains($listHtml, 'dg-badge dg-badge--error'), 'Gerenderte Liste markiert die überfällige Frist');
assertAb8a(substr_count($listHtml, 'Überfällig') >= 2, 'Gerenderte Liste zeigt Filter und Markierung');

$_GET = ['ueberfaellig' => '1'];
$orderJobList = OrderJobService::listJobs(['today' => AB8A_TODAY]);
ob_start();
require $root . '/views/modules/auftraege.php';
$filteredHtml = (string) ob_get_clean();
assertAb8a(str_contains($filteredHtml, 'AU-LATE'), 'Filter zeigt den überfälligen Vorgang');
assertAb8a(!str_contains($filteredHtml, 'AU-TODAY'), 'Filter blendet die Frist am festen Heute aus');
assertAb8a(!str_contains($filteredHtml, 'AU-DONE'), 'Filter blendet den fertigen Vorgang aus');
assertAb8a(str_contains($filteredHtml, 'checked'), 'Filter Überfällig bleibt angehakt');

echo "AB8a Selftest bestanden.\n";
exit(0);
