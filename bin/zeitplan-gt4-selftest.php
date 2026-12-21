<?php
declare(strict_types=1);

/**
 * GT4 — Übersicht mehrerer Vorgänge. Ohne fremde Instanz-DB.
 * Partial nur eigene Verantwortung. Über 200 Filter verlangen und die Zahl nennen.
 *
 * Usage: php bin/zeitplan-gt4-selftest.php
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
require $root . '/src/autoload.php';

function assertGt4(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$view = (string) file_get_contents($root . '/views/modules/auftraege-zeitplan.php');
assertGt4(str_contains($view, 'dg-gantt'), 'Seite zeichnet die Zeitachse');
assertGt4(str_contains($view, "'Bezeichnung'"), 'Tabelle hat die Bezeichnung');
assertGt4(str_contains($view, "'Beginn'"), 'Tabelle hat den Beginn');
assertGt4(str_contains($view, "'Frist'"), 'Tabelle hat die Frist');
assertGt4(str_contains($view, "'Stand'"), 'Tabelle hat den Stand');
assertGt4(str_contains($view, 'name="status"'), 'Filter Stand');
assertGt4(str_contains($view, 'name="verantwortlich"'), 'Filter verantwortlich');
assertGt4(str_contains($view, 'name="ueberfaellig"'), 'Filter überfällig');
assertGt4(str_contains($view, 'name="von"') && str_contains($view, 'name="bis"'), 'Filter Zeitraum');
assertGt4(str_contains($view, 'name="massstab"'), 'Maßstab Tag oder Woche');
assertGt4(str_contains($view, 'überfällig'), 'Überfällig steht als Text');
assertGt4(str_contains($view, 'Bitte den Filter enger setzen'), 'Über der Grenze wird der Filter verlangt');
assertGt4(str_contains($view, 'nur eigene Aufträge'), 'Partial sieht den Hinweis auf eigene Aufträge');
assertGt4(str_contains($view, 'dg-form-actions'), 'Filtern steht in der Aktionszeile');
assertGt4(str_contains($view, 'CrmDataTable::actionButton'), 'Öffnen ist ein Katalog-Button');
assertGt4(!str_contains($view, 'dg_order_job_steps'), 'Übersicht liest keine Schritte');
assertGt4(!str_contains($view, 'overviewCsv') && !str_contains($view, 'Umsatz') && !str_contains($view, 'name="csv"'), 'Keine Auswertung und kein CSV');
assertGt4(!preg_match('/\bGT\d/', $view), 'Seite ohne Plan-Codes');
assertGt4(!preg_match('/<a\s+href="[^"]*"(?![^>]*\bdg-button\b)[^>]*>\s*Öffnen\s*<\/a>/iu', $view), 'Kein nackter Öffnen-Link');

$css = (string) file_get_contents($root . '/assets/css/dg.css');
assertGt4(str_contains($css, '.dg-gantt'), 'Stile der Zeitachse liegen in dg.css');
assertGt4(str_contains($css, '.dg-gantt__bar--overdue'), 'Überfälliger Balken ist gekennzeichnet');

$index = (string) file_get_contents($root . '/index.php');
assertGt4(str_contains($index, 'OrderJobScheduleService::overview'), 'Routing liest die Übersicht');
assertGt4(str_contains($index, "moduleLevel(\$user, 'auftragsbearbeitung') === 'partial'"), 'Routing kennt Partial');
assertGt4(!preg_match('/auftraege-zeitplan[\\s\\S]{0,800}overviewCsv/', $index), 'Zeitplan liefert kein CSV');

$service = (string) file_get_contents($root . '/src/Order/OrderJobScheduleService.php');
assertGt4(str_contains($service, 'VIEW_LIMIT = 200'), 'Grenze 200 steht im Dienst');
assertGt4(!str_contains($service, 'dg_order_job_steps'), 'Dienst der Übersicht liest keine Schritte');
assertGt4(!preg_match('/UPDATE\s+dg_vouchers/i', $service), 'Dienst ändert keinen Beleg');

[$from, $to] = OrderJobScheduleService::periodBounds('', '', '2026-12-21');
assertGt4($from === '2026-12-01' && $to === '2026-12-31', 'Standard ist der laufende Monat');
assertGt4(OrderJobScheduleService::normalizeScale('') === 'tag', 'Standardmaßstab ist der Tag');
assertGt4(OrderJobScheduleService::normalizeScale('woche') === 'woche', 'Woche ist wählbar');
$days = OrderJobScheduleService::axisColumns('2026-12-01', '2026-12-03', 'tag');
assertGt4(count($days) === 3, 'Tagesachse hat einen Tick je Tag');
$weeks = OrderJobScheduleService::axisColumns('2026-12-01', '2026-12-31', 'woche');
assertGt4(count($weeks) >= 4 && ($weeks[0]['label'] ?? '') !== '', 'Wochenachse nennt die Kalenderwoche');

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

Database::pdo()->exec(
    'CREATE TABLE dg_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        display_name TEXT NOT NULL DEFAULT \'\',
        username TEXT NOT NULL DEFAULT \'\'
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
    'CREATE TABLE dg_order_jobs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        root_voucher_id INTEGER NOT NULL UNIQUE,
        contact_id INTEGER NULL,
        fulfillment_status TEXT NOT NULL DEFAULT \'new\',
        owner_user_id INTEGER NULL,
        due_date TEXT NULL,
        start_date TEXT NULL,
        title TEXT NOT NULL DEFAULT \'\',
        closed_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec("INSERT INTO dg_users (id, display_name, username) VALUES (1, 'Anna Büro', 'anna')");
Database::pdo()->exec("INSERT INTO dg_users (id, display_name, username) VALUES (2, 'Ben Werk', 'ben')");
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, document_kind, document_status, delivery_date, invoice_number)
     VALUES (10, 'work_order', 'open', '2026-12-31', 'AB-10')"
);
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, document_kind, document_status, delivery_date, invoice_number)
     VALUES (11, 'work_order', 'open', '2026-12-20', 'AB-11')"
);
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, document_kind, document_status, delivery_date, invoice_number)
     VALUES (12, 'work_order', 'open', NULL, 'AB-12')"
);
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, document_kind, document_status, delivery_date, invoice_number)
     VALUES (13, 'work_order', 'open', '2027-01-15', 'AB-13')"
);
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, document_kind, document_status, delivery_date, invoice_number)
     VALUES (14, 'work_order', 'open', '2026-12-10', 'AB-14')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, fulfillment_status, owner_user_id, due_date, start_date, title)
     VALUES (1, 10, 'in_progress', 1, '2026-12-15', '2026-12-02', 'Zuschnitt')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, fulfillment_status, owner_user_id, due_date, start_date, title)
     VALUES (2, 11, 'new', 2, NULL, NULL, 'Montage')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, fulfillment_status, owner_user_id, due_date, start_date, title)
     VALUES (3, 12, 'new', 1, NULL, NULL, 'Ohne Tag')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, fulfillment_status, owner_user_id, due_date, start_date, title)
     VALUES (4, 13, 'planned', 1, '2027-01-15', '2027-01-04', 'Januar')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, fulfillment_status, owner_user_id, due_date, start_date, title)
     VALUES (5, 14, 'in_progress', 2, '2026-12-10', '2026-12-01', 'Spät')"
);

$full = OrderJobScheduleService::overview([
    'today' => '2026-12-21',
    'from' => '2026-12-01',
    'to' => '2026-12-31',
]);
assertGt4(($full['limited'] ?? true) === false, 'Unter der Grenze bleibt die Übersicht offen');
assertGt4((int) ($full['total'] ?? 0) === 4, 'Januar bleibt außerhalb des Monats, ohne Termin bleibt sichtbar');
$byId = [];
foreach ($full['rows'] as $row) {
    $byId[(int) ($row['id'] ?? 0)] = $row;
}
assertGt4(isset($byId[1]) && ($byId[1]['shape'] ?? '') === 'bar', 'Beginn und Frist ergeben einen Balken');
assertGt4(($byId[1]['start_date'] ?? '') === '2026-12-02', 'Balken behält den Beginn');
assertGt4(($byId[1]['offset'] ?? 0) === 2 && ($byId[1]['span'] ?? 0) === 14, 'Balken liegt vom 2. bis zum 15.');
assertGt4(isset($byId[2]) && ($byId[2]['shape'] ?? '') === 'marker', 'Ohne Beginn steht eine Marke');
assertGt4(($byId[2]['hint'] ?? '') === 'Beginn nicht gesetzt', 'Hinweis Beginn nicht gesetzt');
assertGt4(($byId[2]['start_date'] ?? 'x') === '', 'Leerer Beginn erfindet kein Datum');
assertGt4(($byId[2]['due_date'] ?? '') === '2026-12-20', 'Ohne eigene Frist gilt das Lieferdatum');
assertGt4(isset($byId[3]) && ($byId[3]['shape'] ?? '') === 'none', 'Ohne Termin kein Balken');
assertGt4(($byId[3]['hint'] ?? '') === 'ohne Termin', 'Hinweis ohne Termin');
assertGt4(isset($byId[5]) && !empty($byId[5]['overdue']), 'Frist vor heute ist überfällig');
assertGt4(($byId[5]['overdue_label'] ?? '') === 'überfällig', 'Überfällig steht als Text am Vorgang');
assertGt4(!isset($byId[4]), 'Vorgang außerhalb des Zeitraums fehlt');

$partial = OrderJobScheduleService::overview([
    'today' => '2026-12-21',
    'from' => '2026-12-01',
    'to' => '2026-12-31',
    'own' => true,
    'user_id' => 2,
    'owner_user_id' => 1,
]);
$partialIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $partial['rows']);
assertGt4($partialIds === [5, 2] || (count($partialIds) === 2 && in_array(2, $partialIds, true) && in_array(5, $partialIds, true)), 'Partial sieht nur die eigene Verantwortung');
assertGt4(!in_array(1, $partialIds, true) && !in_array(3, $partialIds, true), 'Partial sieht fremde Vorgänge nicht');

$ownerFilter = OrderJobScheduleService::overview([
    'today' => '2026-12-21',
    'from' => '2026-12-01',
    'to' => '2026-12-31',
    'owner_user_id' => 1,
]);
assertGt4((int) ($ownerFilter['total'] ?? 0) === 2, 'Filter verantwortlich lässt die eigenen Zeilen dieser Person');

$overdueFilter = OrderJobScheduleService::overview([
    'today' => '2026-12-21',
    'from' => '2026-12-01',
    'to' => '2026-12-31',
    'overdue' => true,
]);
assertGt4((int) ($overdueFilter['total'] ?? 0) === 3, 'Filter überfällig lässt den offenen Fristbruch');
$overdueIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $overdueFilter['rows']);
assertGt4(in_array(5, $overdueIds, true) && !in_array(3, $overdueIds, true), 'Überfällig ist der Vorgang mit Frist vor heute');

$statusFilter = OrderJobScheduleService::overview([
    'today' => '2026-12-21',
    'from' => '2026-12-01',
    'to' => '2026-12-31',
    'status' => 'new',
]);
assertGt4((int) ($statusFilter['total'] ?? 0) === 2, 'Filter Stand lässt den gewählten Stand');

$week = OrderJobScheduleService::overview([
    'today' => '2026-12-21',
    'from' => '2026-12-01',
    'to' => '2026-12-31',
    'scale' => 'woche',
]);
assertGt4(($week['scale'] ?? '') === 'woche', 'Übersicht nimmt den Wochenmaßstab');
assertGt4(count($week['columns']) === count($weeks), 'Wochenachse folgt dem Zeitraum');

for ($i = 0; $i < 201; $i++) {
    $voucherId = 1000 + $i;
    $jobId = 1000 + $i;
    Database::pdo()->exec(
        "INSERT INTO dg_vouchers (id, document_kind, document_status, delivery_date, invoice_number)
         VALUES ({$voucherId}, 'work_order', 'open', '2026-12-18', 'AB-{$voucherId}')"
    );
    Database::pdo()->exec(
        "INSERT INTO dg_order_jobs (id, root_voucher_id, fulfillment_status, owner_user_id, due_date, start_date, title)
         VALUES ({$jobId}, {$voucherId}, 'new', 1, '2026-12-18', '2026-12-16', 'Menge {$i}')"
    );
}
$tooMany = OrderJobScheduleService::overview([
    'today' => '2026-12-21',
    'from' => '2026-12-01',
    'to' => '2026-12-31',
]);
assertGt4(!empty($tooMany['limited']), 'Über 200 verlangt die Übersicht einen Filter');
assertGt4((int) ($tooMany['total'] ?? 0) === 205, 'Die Zahl der Treffer wird genannt');
assertGt4(($tooMany['rows'] ?? ['x']) === [], 'Über der Grenze wird nichts still abgeschnitten');

$narrow = OrderJobScheduleService::overview([
    'today' => '2026-12-21',
    'from' => '2026-12-01',
    'to' => '2026-12-31',
    'status' => 'in_progress',
]);
assertGt4(empty($narrow['limited']), 'Engerer Filter zeigt die Übersicht wieder');
assertGt4((int) ($narrow['total'] ?? 0) === 2, 'Engerer Filter zählt nur die passenden Vorgänge');

$voucher = Database::pdo()->query('SELECT delivery_date, document_status FROM dg_vouchers WHERE id = 10')->fetch(PDO::FETCH_ASSOC);
assertGt4(is_array($voucher) && ($voucher['delivery_date'] ?? '') === '2026-12-31', 'Lesen lässt das Lieferdatum');
assertGt4(is_array($voucher) && ($voucher['document_status'] ?? '') === 'open', 'Lesen lässt den Belegstatus');

$_GET = [];
$orderScheduleOverview = OrderJobScheduleService::overview([
    'today' => '2026-12-21',
    'from' => '2026-12-01',
    'to' => '2026-12-31',
    'status' => 'in_progress',
]);
$orderScheduleOwnLocked = false;
$flash = null;
$dbConnected = true;
ob_start();
require $root . '/views/modules/auftraege-zeitplan.php';
$html = (string) ob_get_clean();
assertGt4(str_contains($html, 'dg-gantt'), 'Gerenderte Seite zeigt die Zeitachse');
assertGt4(str_contains($html, 'Zuschnitt') && str_contains($html, 'Spät'), 'Gerenderte Seite zeigt die Vorgänge');
assertGt4(str_contains($html, '02.12.2026') && str_contains($html, '15.12.2026'), 'Gerenderte Tabelle zeigt Beginn und Frist');
assertGt4(str_contains($html, 'überfällig'), 'Gerenderte Seite nennt überfällig');
assertGt4(str_contains($html, 'dg-gantt__bar--overdue'), 'Gerenderter Balken ist als überfällig gekennzeichnet');
assertGt4(str_contains($html, 'page=auftrag&amp;id=1') || str_contains($html, 'page=auftrag&id=1'), 'Zeile öffnet den Auftrag');
assertGt4(!str_contains($html, 'Januar'), 'Gerenderte Seite lässt den Vorgang außerhalb des Zeitraums weg');

$orderScheduleOverview = $tooMany;
ob_start();
require $root . '/views/modules/auftraege-zeitplan.php';
$limitedHtml = (string) ob_get_clean();
assertGt4(str_contains($limitedHtml, 'Es sind 205 Aufträge'), 'Gerenderte Grenze nennt die Zahl');
assertGt4(!str_contains($limitedHtml, 'dg-gantt__bar'), 'Über der Grenze zeichnet die Seite keine Balken');
assertGt4(!str_contains($limitedHtml, 'Menge 0'), 'Über der Grenze schneidet die Seite nicht still ab');

$orderScheduleOwnLocked = true;
$orderScheduleOverview = $partial;
ob_start();
require $root . '/views/modules/auftraege-zeitplan.php';
$partialHtml = (string) ob_get_clean();
assertGt4(str_contains($partialHtml, 'nur eigene Aufträge'), 'Partial-Seite nennt die eigene Sicht');
assertGt4(!str_contains($partialHtml, 'name="verantwortlich"'), 'Partial-Seite bietet keinen Filter auf fremde Verantwortung');
assertGt4(str_contains($partialHtml, 'Montage') && !str_contains($partialHtml, 'Zuschnitt'), 'Partial-Seite zeigt nur eigene Vorgänge');

echo "GT4 Selftest bestanden.\n";
