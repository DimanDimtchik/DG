<?php
declare(strict_types=1);

/**
 * AB10a — Übersicht der Auswertung. Zeitraum nach closed_at. Kein CSV.
 * Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab10a-selftest.php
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
if (!function_exists('dg_instance_path')) {
    function dg_instance_path(string $rel = ''): string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');

        return $rel === '' ? DG_INSTANCE_ROOT : DG_INSTANCE_ROOT . '/' . $rel;
    }
}
require $root . '/src/autoload.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function assertAb10a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertAb10a(is_file($root . '/views/modules/auftraege-auswertung.php'), 'Auswertungsseite ist vorhanden');
assertAb10a(is_file($root . '/src/Order/OrderJobResultService.php'), 'Ergebnisdienst ist vorhanden');

assertAb10a(
    OrderJobResultService::overviewAllowed(false, 'full', true) === false,
    'Ohne Baustein Auswertung bleibt die Übersicht zu'
);
assertAb10a(
    OrderJobResultService::overviewAllowed(true, 'partial', false) === false,
    'Teilrecht sieht die Übersicht nicht'
);
assertAb10a(
    OrderJobResultService::overviewAllowed(true, 'none', false) === false,
    'Ohne Recht bleibt die Übersicht zu'
);
assertAb10a(
    OrderJobResultService::overviewAllowed(true, 'full', false) === true,
    'Volles Recht sieht die Übersicht'
);
assertAb10a(
    OrderJobResultService::overviewAllowed(true, 'none', true) === true,
    'Admin sieht die Übersicht'
);
assertAb10a(OrderJobResultService::canSeeOverview(null) === false, 'Ohne Benutzer keine Übersicht');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['stats' => false],
];
assertAb10a(
    OrderFulfillmentSettings::moduleEnabled('stats') === false,
    'Ausgeschaltete Auswertung bleibt aus'
);

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['stats' => true, 'production' => false],
];
assertAb10a(
    OrderFulfillmentSettings::moduleEnabled('stats') === true,
    'Kern und Auswertung schalten die Übersicht frei'
);

assertAb10a(
    OrderJobResultService::closedInPeriod('', '2026-12-01', '2026-12-31') === false,
    'Ohne Abschlusstag fehlt der Vorgang im Zeitraum'
);
assertAb10a(
    OrderJobResultService::closedInPeriod('2026-12-10', '2026-12-01', '2026-12-31') === true,
    'Abschluss im Zeitraum zählt'
);
assertAb10a(
    OrderJobResultService::closedInPeriod('2026-11-30', '2026-12-01', '2026-12-31') === false,
    'Abschluss vor dem Zeitraum fehlt'
);
assertAb10a(
    OrderJobResultService::closedInPeriod('2026-12-10 18:00:00', '', '') === true,
    'Ohne Grenze zählt jeder Abschluss'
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
        voucher_type TEXT NOT NULL DEFAULT \'income\',
        is_draft INTEGER NOT NULL DEFAULT 0,
        voided_at TEXT NULL,
        contact_id INTEGER NULL,
        description TEXT NOT NULL DEFAULT \'\',
        delivery_date TEXT NULL,
        invoice_number TEXT NOT NULL DEFAULT \'\',
        net_amount REAL NOT NULL DEFAULT 0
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
    "INSERT INTO dg_contacts (id, company_name) VALUES
        (11, 'Kunde Nord'),
        (22, 'Kunde Süd')"
);
Database::pdo()->exec(
    "INSERT INTO dg_users (id, username, display_name) VALUES
        (1, 'anna', 'Anna Büro'),
        (2, 'ben', 'Ben Werk')"
);

function ab10aInsertVoucher(
    string $kind,
    ?int $parentId,
    string $status,
    string $type,
    int $draft,
    string $number,
    float $net
): int {
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (
            parent_voucher_id, document_kind, document_status, voucher_type, is_draft,
            contact_id, description, delivery_date, invoice_number, net_amount
         ) VALUES (
            :parent, :kind, :status, :type, :draft,
            11, :description, \'2026-12-18\', :number, :net
         )'
    );
    $stmt->execute([
        'parent' => $parentId,
        'kind' => $kind,
        'status' => $status,
        'type' => $type,
        'draft' => $draft,
        'description' => $number,
        'number' => $number,
        'net' => $net,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

$workOpen = ab10aInsertVoucher('work_order', null, 'sent', 'income', 0, 'AU-OFFEN', 500.00);
ab10aInsertVoucher('invoice', $workOpen, 'sent', 'income', 0, 'RE-OFFEN', 500.00);

$workDec = ab10aInsertVoucher('work_order', null, 'sent', 'income', 0, 'AU-DEZ', 100.00);
$invoiceDec = ab10aInsertVoucher('invoice', $workDec, 'sent', 'income', 0, 'RE-DEZ', 100.00);
ab10aInsertVoucher('invoice', $workDec, 'draft', 'income', 1, 'RE-ENTWURF', 40.00);
ab10aInsertVoucher('delivery_note', $workDec, 'sent', 'income', 0, 'LS-DEZ', 100.00);

$workNov = ab10aInsertVoucher('work_order', null, 'sent', 'income', 0, 'AU-NOV', 40.00);
ab10aInsertVoucher('invoice', $workNov, 'sent', 'income', 0, 'RE-NOV', 40.00);

$workSouth = ab10aInsertVoucher('work_order', null, 'sent', 'income', 0, 'AU-SUED', 25.00);
$invoiceSouth = ab10aInsertVoucher('invoice', $workSouth, 'sent', 'income', 0, 'RE-SUED', 25.00);
ab10aInsertVoucher('', $invoiceSouth, 'sent', 'credit', 0, 'GS-SUED', 5.00);

$workCancel = ab10aInsertVoucher('work_order', null, 'sent', 'income', 0, 'AU-ABBRUCH', 80.00);
ab10aInsertVoucher('invoice', $workCancel, 'sent', 'income', 0, 'RE-ABBRUCH', 80.00);

Database::pdo()->exec(
    'INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, owner_user_id, title, closed_at)
     VALUES (1, ' . $workOpen . ', 11, \'in_progress\', 1, \'Offen\', NULL)'
);
Database::pdo()->exec(
    'INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, owner_user_id, title, closed_at)
     VALUES (2, ' . $workDec . ', 11, \'closed\', 1, \'Dezember Nord\', \'2026-12-10 09:00:00\')'
);
Database::pdo()->exec(
    'INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, owner_user_id, title, closed_at)
     VALUES (3, ' . $workNov . ', 11, \'closed\', 1, \'November\', \'2026-11-20 09:00:00\')'
);
Database::pdo()->exec(
    'INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, owner_user_id, title, closed_at)
     VALUES (4, ' . $workSouth . ', 22, \'closed\', 2, \'Dezember Süd\', \'2026-12-15 11:00:00\')'
);
Database::pdo()->exec(
    'INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, owner_user_id, title, closed_at)
     VALUES (5, ' . $workCancel . ', 11, \'cancelled\', 1, \'Abbruch\', NULL)'
);

$december = OrderJobResultService::overview([
    'from' => '2026-12-01',
    'to' => '2026-12-31',
]);
$decIds = [];
$decNumbers = [];
$rowSum = 0.0;
foreach ($december['rows'] as $row) {
    $decIds[] = (int) ($row['id'] ?? 0);
    $decNumbers[] = (string) ($row['number'] ?? '');
    $rowSum = round($rowSum + (float) ($row['revenue'] ?? 0), 2);
}
assertAb10a(!in_array(1, $decIds, true), 'Offener Vorgang fehlt in der Summe');
assertAb10a(!in_array('AU-OFFEN', $decNumbers, true), 'Offener Vorgang fehlt in den Zeilen');
assertAb10a(in_array(2, $decIds, true), 'Abschluss im Dezember erscheint');
assertAb10a(in_array(4, $decIds, true), 'Zweiter Dezember-Abschluss erscheint');
assertAb10a(!in_array(3, $decIds, true), 'November-Abschluss fehlt im Dezember');
assertAb10a(!in_array(5, $decIds, true), 'Abbruch ohne Abschlussdatum fehlt');
assertAb10a((int) $december['count'] === 2, 'Dezember zählt zwei abgeschlossene Vorgänge');
assertAb10a(round((float) $december['revenue'], 2) === 120.00, 'Dezember-Summe ist 100 plus 25 minus 5');
assertAb10a($rowSum === round((float) $december['revenue'], 2), 'Summe der Zeilen ist die Übersicht');

$north = null;
$south = null;
foreach ($december['rows'] as $row) {
    if ((int) ($row['id'] ?? 0) === 2) {
        $north = $row;
    }
    if ((int) ($row['id'] ?? 0) === 4) {
        $south = $row;
    }
}
assertAb10a(is_array($north) && round((float) $north['revenue'], 2) === 100.00, 'Entwurf und Lieferschein ändern den Dezember-Umsatz nicht');
assertAb10a(is_array($south) && round((float) $south['revenue'], 2) === 20.00, 'Gutschrift mindert die Zeile');
assertAb10a(($north['material_label'] ?? '') === 'nicht erfasst', 'Material der Zeile bleibt nicht erfasst');
assertAb10a(($north['result_label'] ?? '') === 'nicht vollständig', 'Ergebnis der Zeile bleibt unvollständig');
assertAb10a(($north['customer'] ?? '') === 'Kunde Nord', 'Zeile zeigt den Kunden');
assertAb10a(($south['owner'] ?? '') === 'Ben Werk', 'Zeile zeigt die verantwortliche Person');
assertAb10a(($north['closed_day'] ?? '') === '2026-12-10', 'Zeile hält den Abschlusstag');

$swapped = OrderJobResultService::overview([
    'from' => '2026-12-31',
    'to' => '2026-12-01',
]);
assertAb10a((int) $swapped['count'] === 2, 'Vertauschte Grenzen bleiben derselbe Zeitraum');
assertAb10a(($swapped['from'] ?? '') === '2026-12-01' && ($swapped['to'] ?? '') === '2026-12-31', 'Zeitraum wird sortiert');

$allClosed = OrderJobResultService::overview([]);
$allSum = 0.0;
$allIds = [];
foreach ($allClosed['rows'] as $row) {
    $allIds[] = (int) ($row['id'] ?? 0);
    $allSum = round($allSum + (float) ($row['revenue'] ?? 0), 2);
}
assertAb10a(!in_array(1, $allIds, true), 'Ohne Zeitraum fehlt der offene Vorgang weiter');
assertAb10a(in_array(3, $allIds, true), 'Ohne Zeitraum erscheint der November-Abschluss');
assertAb10a(round((float) $allClosed['revenue'], 2) === 160.00, 'Alle Abschlüsse summieren 160');
assertAb10a($allSum === 160.00, 'Summe der Zeilen bleibt die Übersicht ohne Zeitraum');

$onlyNorth = OrderJobResultService::overview([
    'from' => '2026-12-01',
    'to' => '2026-12-31',
    'contact_id' => 11,
]);
assertAb10a((int) $onlyNorth['count'] === 1, 'Kundenfilter lässt einen Vorgang');
assertAb10a(round((float) $onlyNorth['revenue'], 2) === 100.00, 'Kundenfilter summiert nur diesen Kunden');

$onlyBen = OrderJobResultService::overview([
    'from' => '2026-12-01',
    'to' => '2026-12-31',
    'owner_user_id' => 2,
]);
assertAb10a((int) $onlyBen['count'] === 1, 'Filter verantwortlich lässt einen Vorgang');
assertAb10a(round((float) $onlyBen['revenue'], 2) === 20.00, 'Filter verantwortlich summiert nur diese Person');

$statusBefore = (string) Database::pdo()->query(
    'SELECT document_status FROM dg_vouchers WHERE id = ' . $invoiceDec
)->fetchColumn();
assertAb10a($statusBefore === 'sent', 'Übersicht ändert den Belegstatus nicht');
$jobStatus = (string) Database::pdo()->query(
    'SELECT fulfillment_status FROM dg_order_jobs WHERE id = 1'
)->fetchColumn();
assertAb10a($jobStatus === 'in_progress', 'Übersicht ändert den Bearbeitungsstand nicht');
$jobCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn();
assertAb10a($jobCount === 5, 'Übersicht legt keinen Kopf an');

$view = (string) file_get_contents($root . '/views/modules/auftraege-auswertung.php');
assertAb10a(str_contains($view, 'CrmAppScreen::make'), 'Auswertung nutzt die Seiten-Schale');
assertAb10a(str_contains($view, 'dg-form'), 'Filter nutzt dg-form');
assertAb10a(str_contains($view, 'dg-form-actions'), 'Filter-Submit steht in dg-form-actions');
assertAb10a(str_contains($view, 'name="von"') && str_contains($view, 'name="bis"'), 'Filter hat Von und Bis');
assertAb10a(str_contains($view, 'name="kunde"'), 'Filter hat den Kunden');
assertAb10a(str_contains($view, 'name="verantwortlich"'), 'Filter hat die verantwortliche Person');
assertAb10a(str_contains($view, 'dg-panel'), 'Summe nutzt dg-panel');
assertAb10a(str_contains($view, 'dg-dl'), 'Summe nutzt dg-dl');
assertAb10a(str_contains($view, 'Umsatz netto'), 'Übersicht zeigt den Nettoumsatz');
assertAb10a(str_contains($view, 'nicht erfasst'), 'Kosten heißen nicht erfasst');
assertAb10a(str_contains($view, 'Nachkalkulation, keine Buchung'), 'Hinweis: keine Buchung');
assertAb10a(str_contains($view, 'nicht die Umsatzsteuer-Voranmeldung'), 'Hinweis: nicht die Voranmeldung');
assertAb10a(str_contains($view, 'Abschlussdatum'), 'Hinweis nennt das Abschlussdatum');
assertAb10a(str_contains($view, 'CrmDataTable::actionButton'), 'Zeile öffnet die Akte als kleinen Button');
assertAb10a(!str_contains($view, 'csv') && !str_contains($view, 'CSV'), 'Übersicht hat noch keinen CSV-Export');
assertAb10a(!str_contains($view, 'name="document_status"'), 'Übersicht ändert den Belegstatus nicht');
assertAb10a(!preg_match('/\bAB\d/', $view), 'Auswertung ohne Plan-Codes');
assertAb10a(!str_contains($view, 'payroll_'), 'Auswertung ohne interne Satzschlüssel');

$list = (string) file_get_contents($root . '/views/modules/auftraege.php');
assertAb10a(str_contains($list, 'canSeeOverview'), 'Liste zeigt den Link nur mit Sicht der Übersicht');
assertAb10a(str_contains($list, 'page=auftraege-auswertung'), 'Liste verlinkt die Auswertung');

$index = (string) file_get_contents($root . '/index.php');
assertAb10a(
    str_contains($index, "\$page === 'auftraege-auswertung' && MenuRegistry::canAccess(\$user, 'auftraege-auswertung')"),
    'Routing öffnet die Auswertung nur mit Zugang'
);
assertAb10a(str_contains($index, 'modules/auftraege-auswertung'), 'Routing bindet die Auswertung ein');
assertAb10a(str_contains($index, 'OrderJobResultService::overview'), 'Routing lädt die Übersicht');
assertAb10a(
    preg_match("/\\\$page === 'auftraege-auswertung'\\) \\{\\s*header\\('Location: \\/app'/s", $index) === 1,
    'Ohne Zugang geht es zurück, ohne Teilmaske'
);
assertAb10a(!preg_match('/auftraege-auswertung[\\s\\S]{0,800}csv/i', $index), 'Routing liefert noch kein CSV');

$menu = (string) file_get_contents($root . '/src/Menu/MenuRegistry.php');
assertAb10a(str_contains($menu, "canAccess(\$user, 'auftraege-auswertung')"), 'Menü Auswertung nur mit Zugang');
assertAb10a(str_contains($menu, 'auftraegeOverviewAccessAllowed'), 'Zugang prüft die Übersicht');
assertAb10a(str_contains($menu, "moduleEnabled('stats')"), 'Zugang prüft den Baustein Auswertung');
assertAb10a(str_contains($menu, 'dienstleistungen-auftraege'), 'Beleg-Einstieg Auftrag/Angebot bleibt');

$layout = (string) file_get_contents($root . '/views/layout/app.php');
assertAb10a(
    str_contains($layout, "\$item['slug'] === 'auftraege-auswertung' && \$page === 'auftraege-auswertung'"),
    'Menüpunkt Auswertung wird aktiv markiert'
);

$registry = (string) file_get_contents($root . '/src/Ui/crm-page-registry-pages.php');
assertAb10a(str_contains($registry, "register('auftraege-auswertung'"), 'Auswertung ist als Seite registriert');

$service = (string) file_get_contents($root . '/src/Order/OrderJobResultService.php');
assertAb10a(!preg_match('/\b(INSERT INTO|UPDATE |DELETE FROM)\b/', $service), 'Ergebnisdienst schreibt nicht');
assertAb10a(str_contains($service, 'closed_at'), 'Übersicht liest den Abschlusszeitpunkt');

$_GET = [
    'von' => '2026-12-01',
    'bis' => '2026-12-31',
];
$orderJobOverview = OrderJobResultService::overview([
    'from' => '2026-12-01',
    'to' => '2026-12-31',
]);
$flash = null;
$dbConnected = true;
ob_start();
require $root . '/views/modules/auftraege-auswertung.php';
$html = (string) ob_get_clean();
assertAb10a(str_contains($html, 'AU-DEZ'), 'Gerenderte Übersicht zeigt den Dezember-Auftrag');
assertAb10a(str_contains($html, 'AU-SUED'), 'Gerenderte Übersicht zeigt den zweiten Abschluss');
assertAb10a(!str_contains($html, 'AU-OFFEN'), 'Gerenderte Übersicht zeigt den offenen Auftrag nicht');
assertAb10a(!str_contains($html, 'AU-NOV'), 'Gerenderte Übersicht zeigt den November-Auftrag nicht');
assertAb10a(!str_contains($html, 'AU-ABBRUCH'), 'Gerenderte Übersicht zeigt den Abbruch nicht');
assertAb10a(str_contains($html, '120,00 €'), 'Gerenderte Summe ist die Summe der Zeilen');
assertAb10a(str_contains($html, '100,00 €'), 'Gerenderte Zeile zeigt den Nord-Umsatz');
assertAb10a(str_contains($html, '20,00 €'), 'Gerenderte Zeile zeigt den Umsatz nach Gutschrift');
assertAb10a(str_contains($html, '10.12.2026'), 'Abschlussdatum erscheint im bestehenden Datumsformat');
assertAb10a(str_contains($html, 'nicht erfasst'), 'Gerenderte Übersicht zeigt fehlende Kosten');
assertAb10a(str_contains($html, 'dg-button dg-button--small'), 'Gerenderte Zeile nutzt den Katalog-Button');
assertAb10a(!str_contains($html, 'CSV'), 'Gerenderte Übersicht hat keinen CSV-Knopf');

echo "AB10a Selftest bestanden.\n";
exit(0);
