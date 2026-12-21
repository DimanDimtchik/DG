<?php
declare(strict_types=1);

/**
 * AB10b — CSV derselben Auswertung. ISO-Datum. Nur volles Recht.
 * Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab10b-selftest.php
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

function assertAb10b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

/**
 * @return list<list<string>>
 */
function ab10bParseCsv(string $csv): array
{
    if (str_starts_with($csv, "\xEF\xBB\xBF")) {
        $csv = substr($csv, 3);
    }
    $fh = fopen('php://temp', 'r+');
    if ($fh === false) {
        return [];
    }
    fwrite($fh, $csv);
    rewind($fh);
    $rows = [];
    while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
        if ($row === [null]) {
            continue;
        }
        $cells = [];
        foreach ($row as $cell) {
            $cells[] = (string) $cell;
        }
        $rows[] = $cells;
    }
    fclose($fh);

    return $rows;
}

assertAb10b(is_file($root . '/views/modules/auftraege-auswertung.php'), 'Auswertungsseite ist vorhanden');
assertAb10b(is_file($root . '/src/Order/OrderJobResultService.php'), 'Ergebnisdienst ist vorhanden');

assertAb10b(
    OrderJobResultService::csvAllowed(false, 'full', true) === false,
    'Ohne Baustein Auswertung bleibt der CSV-Export zu'
);
assertAb10b(
    OrderJobResultService::csvAllowed(true, 'partial', false) === false,
    'Teilrecht darf kein CSV'
);
assertAb10b(
    OrderJobResultService::csvAllowed(true, 'none', false) === false,
    'Ohne Recht bleibt der CSV-Export zu'
);
assertAb10b(
    OrderJobResultService::csvAllowed(true, 'full', false) === true,
    'Volles Recht darf CSV'
);
assertAb10b(
    OrderJobResultService::csvAllowed(true, 'none', true) === true,
    'Admin darf CSV'
);
assertAb10b(
    OrderJobResultService::csvAllowed(true, 'partial', false) === OrderJobResultService::overviewAllowed(true, 'partial', false),
    'CSV folgt dem Recht der Übersicht'
);
assertAb10b(OrderJobResultService::canSeeOverview(null) === false, 'Ohne Benutzer kein CSV');

assertAb10b(OrderJobResultService::csvCell('=1+1') === "'=1+1", 'Formelzeichen wird entschärft');
assertAb10b(OrderJobResultService::csvCell('Kunde Nord') === 'Kunde Nord', 'Normaler Text bleibt');
assertAb10b(OrderJobResultService::csvMoney(20.0) === '20,00', 'Betrag steht mit Komma');
assertAb10b(OrderJobResultService::csvMoney(1100.5) === '1100,50', 'Betrag ohne Tausenderpunkt');

$plainColumns = OrderJobResultService::overviewColumnLabels(false);
$machineColumns = OrderJobResultService::overviewColumnLabels(true);
assertAb10b($plainColumns === ['Nummer', 'Kunde', 'Verantwortlich', 'Abschluss', 'Umsatz netto', 'Material', 'Personalkosten', 'Ergebnis'], 'CSV-Spalten ohne Maschine entsprechen der Übersicht');
assertAb10b(in_array('Maschinenkosten', $machineColumns, true), 'Mit Fertigung steht die Maschinenspalte');
assertAb10b(!in_array('Öffnen', $plainColumns, true), 'Die Aktion Öffnen ist keine CSV-Spalte');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['stats' => true, 'production' => false],
];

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

function ab10bInsertVoucher(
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

$workOpen = ab10bInsertVoucher('work_order', null, 'sent', 'income', 0, 'AU-OFFEN', 500.00);
ab10bInsertVoucher('invoice', $workOpen, 'sent', 'income', 0, 'RE-OFFEN', 500.00);

$workDec = ab10bInsertVoucher('work_order', null, 'sent', 'income', 0, 'AU-DEZ', 100.00);
$invoiceDec = ab10bInsertVoucher('invoice', $workDec, 'sent', 'income', 0, 'RE-DEZ', 100.00);
ab10bInsertVoucher('invoice', $workDec, 'draft', 'income', 1, 'RE-ENTWURF', 40.00);
ab10bInsertVoucher('delivery_note', $workDec, 'sent', 'income', 0, 'LS-DEZ', 100.00);

$workNov = ab10bInsertVoucher('work_order', null, 'sent', 'income', 0, 'AU-NOV', 40.00);
ab10bInsertVoucher('invoice', $workNov, 'sent', 'income', 0, 'RE-NOV', 40.00);

$workSouth = ab10bInsertVoucher('work_order', null, 'sent', 'income', 0, 'AU-SUED', 25.00);
$invoiceSouth = ab10bInsertVoucher('invoice', $workSouth, 'sent', 'income', 0, 'RE-SUED', 25.00);
ab10bInsertVoucher('', $invoiceSouth, 'sent', 'credit', 0, 'GS-SUED', 5.00);

$workCancel = ab10bInsertVoucher('work_order', null, 'sent', 'income', 0, 'AU-ABBRUCH', 80.00);
ab10bInsertVoucher('invoice', $workCancel, 'sent', 'income', 0, 'RE-ABBRUCH', 80.00);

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
$csv = OrderJobResultService::overviewCsv($december);
$parsed = ab10bParseCsv($csv);
assertAb10b(str_starts_with($csv, "\xEF\xBB\xBF"), 'CSV beginnt mit UTF-8-Kennung');
assertAb10b(($parsed[0] ?? []) === $plainColumns, 'Kopfzeile sind die Spalten der Übersicht');
assertAb10b(count($parsed) === 1 + (int) $december['count'], 'Eine Zeile je Vorgang, dazu die Kopfzeile');
assertAb10b((int) $december['count'] === 2, 'Dezember bleibt bei zwei abgeschlossenen Vorgängen');

$numbers = [];
$csvSum = 0.0;
$dates = [];
foreach (array_slice($parsed, 1) as $line) {
    $numbers[] = $line[0] ?? '';
    $dates[] = $line[3] ?? '';
    $csvSum = round($csvSum + (float) str_replace(',', '.', $line[4] ?? '0'), 2);
    assertAb10b(($line[5] ?? '') === 'nicht erfasst', 'Material bleibt nicht erfasst');
    assertAb10b(($line[6] ?? '') === 'nicht erfasst', 'Personalkosten bleiben nicht erfasst');
    assertAb10b(($line[7] ?? '') === 'nicht vollständig', 'Ergebnis bleibt nicht vollständig');
    assertAb10b(count($line) === count($plainColumns), 'Zeile hat dieselben Spalten wie die Übersicht');
}
assertAb10b(!in_array('AU-OFFEN', $numbers, true), 'Offener Vorgang fehlt im CSV');
assertAb10b(!in_array('AU-NOV', $numbers, true), 'November-Abschluss fehlt im Dezember-CSV');
assertAb10b(!in_array('AU-ABBRUCH', $numbers, true), 'Abbruch ohne Abschlussdatum fehlt im CSV');
assertAb10b(in_array('AU-DEZ', $numbers, true), 'Dezember-Auftrag steht im CSV');
assertAb10b(in_array('AU-SUED', $numbers, true), 'Zweiter Dezember-Auftrag steht im CSV');
assertAb10b(in_array('2026-12-10', $dates, true), 'Abschlussdatum steht als ISO');
assertAb10b(in_array('2026-12-15', $dates, true), 'Zweites Abschlussdatum steht als ISO');
assertAb10b(!str_contains($csv, '10.12.2026') && !str_contains($csv, '15.12.2026'), 'CSV zeigt kein deutsches Anzeigedatum');
assertAb10b($csvSum === round((float) $december['revenue'], 2), 'Summe der CSV-Zeilen ist die Übersicht');
assertAb10b($csvSum === 120.00, 'Dezember-CSV summiert 100 plus 25 minus 5');
assertAb10b(str_contains($csv, 'Kunde Nord') && str_contains($csv, 'Kunde Süd'), 'CSV zeigt die Kunden');
assertAb10b(str_contains($csv, 'Anna Büro') && str_contains($csv, 'Ben Werk'), 'CSV zeigt die verantwortliche Person');
assertAb10b(!str_contains($csv, 'RE-ENTWURF') && !str_contains($csv, 'LS-DEZ'), 'Entwurf und Lieferschein stehen nicht als eigene Zeile');

$onlyNorth = OrderJobResultService::overview([
    'from' => '2026-12-01',
    'to' => '2026-12-31',
    'contact_id' => 11,
]);
$northCsv = ab10bParseCsv(OrderJobResultService::overviewCsv($onlyNorth));
assertAb10b(count($northCsv) === 2, 'Kundenfilter schreibt eine Vorgangszeile');
assertAb10b(($northCsv[1][0] ?? '') === 'AU-DEZ', 'Kundenfilter behält den Nord-Auftrag');
assertAb10b(($northCsv[1][4] ?? '') === '100,00', 'Kundenfilter schreibt den Nord-Umsatz');

$empty = OrderJobResultService::overview([
    'from' => '2026-01-01',
    'to' => '2026-01-31',
]);
$emptyCsv = ab10bParseCsv(OrderJobResultService::overviewCsv($empty));
assertAb10b(count($emptyCsv) === 1, 'Leerer Zeitraum schreibt nur die Kopfzeile');
assertAb10b(($emptyCsv[0] ?? []) === $plainColumns, 'Leerer Zeitraum behält die Spalten');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['stats' => true, 'production' => true],
];
$withMachine = OrderJobResultService::overview([
    'from' => '2026-12-01',
    'to' => '2026-12-31',
]);
$machineCsv = ab10bParseCsv(OrderJobResultService::overviewCsv($withMachine));
assertAb10b(($machineCsv[0] ?? []) === $plainColumns, 'Fertigung ohne Maschinenzuordnung lässt die Maschinenspalte weg');
assertAb10b(($machineCsv[1][7] ?? '') === 'nicht vollständig', 'Ergebnis bleibt ohne erfasste Kosten unvollständig');
assertAb10b(in_array('Maschinenkosten', $machineColumns, true), 'Die Maschinenspalte bleibt für eine spätere Zuordnung vorgesehen');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['stats' => true, 'production' => false],
];

$statusBefore = (string) Database::pdo()->query(
    'SELECT document_status FROM dg_vouchers WHERE id = ' . $invoiceDec
)->fetchColumn();
assertAb10b($statusBefore === 'sent', 'CSV ändert den Belegstatus nicht');
$jobStatus = (string) Database::pdo()->query(
    'SELECT fulfillment_status FROM dg_order_jobs WHERE id = 1'
)->fetchColumn();
assertAb10b($jobStatus === 'in_progress', 'CSV ändert den Bearbeitungsstand nicht');
$jobCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn();
assertAb10b($jobCount === 5, 'CSV legt keinen Kopf an');

$view = (string) file_get_contents($root . '/views/modules/auftraege-auswertung.php');
assertAb10b(str_contains($view, 'CSV herunterladen'), 'Auswertung hat den CSV-Knopf');
assertAb10b(str_contains($view, 'canSeeOverview') || str_contains($view, 'orderJobCanExportCsv'), 'CSV-Knopf hängt am vollen Recht');
assertAb10b(str_contains($view, 'download') && str_contains($view, 'csv'), 'CSV-Knopf lädt dieselbe Auswertung');
assertAb10b(str_contains($view, 'dg-button'), 'CSV-Knopf nutzt die Katalog-Klasse');
assertAb10b(!str_contains($view, 'name="document_status"'), 'Auswertung ändert den Belegstatus nicht');
assertAb10b(!preg_match('/\bAB\d/', $view), 'Auswertung ohne Plan-Codes');
assertAb10b(!str_contains($view, 'payroll_'), 'Auswertung ohne interne Satzschlüssel');

$index = (string) file_get_contents($root . '/index.php');
assertAb10b(
    str_contains($index, "\$page === 'auftraege-auswertung' && MenuRegistry::canAccess(\$user, 'auftraege-auswertung')"),
    'Download bleibt hinter dem Zugang der Übersicht'
);
assertAb10b(str_contains($index, 'OrderJobResultService::overviewCsv'), 'Routing schreibt das CSV der Übersicht');
assertAb10b(str_contains($index, "download'] ?? '')) === 'csv'"), 'Routing erkennt den CSV-Download');
assertAb10b(str_contains($index, 'text/csv'), 'Download ist eine CSV-Datei');
assertAb10b(str_contains($index, "'orderJobCanExportCsv'"), 'CSV-Knopf erreicht die Seite');
assertAb10b(str_contains($index, 'canSeeOverview($user)'), 'Download prüft das volle Recht');
assertAb10b(
    preg_match("/\\\$page === 'auftraege-auswertung'\\) \\{\\s*header\\('Location: \\/app'/s", $index) === 1,
    'Ohne Zugang geht es zurück, ohne Teilmaske'
);

$service = (string) file_get_contents($root . '/src/Order/OrderJobResultService.php');
assertAb10b(!preg_match('/\b(INSERT INTO|UPDATE |DELETE FROM)\b/', $service), 'Ergebnisdienst schreibt nicht');
assertAb10b(str_contains($service, 'function overviewCsv'), 'CSV entsteht aus der Übersicht');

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
$orderJobCanExportCsv = false;
ob_start();
require $root . '/views/modules/auftraege-auswertung.php';
$htmlHidden = (string) ob_get_clean();
assertAb10b(!str_contains($htmlHidden, 'CSV herunterladen'), 'Ohne volles Recht fehlt der CSV-Knopf');
assertAb10b(str_contains($htmlHidden, 'AU-DEZ'), 'Übersicht selbst bleibt lesbar');

$orderJobCanExportCsv = true;
ob_start();
require $root . '/views/modules/auftraege-auswertung.php';
$html = (string) ob_get_clean();
assertAb10b(str_contains($html, 'CSV herunterladen'), 'Volles Recht zeigt den CSV-Knopf');
assertAb10b(str_contains($html, 'download=csv'), 'Knopf lädt das CSV');
assertAb10b(str_contains($html, 'von=2026-12-01') && str_contains($html, 'bis=2026-12-31'), 'CSV übernimmt den Zeitraum');
assertAb10b(str_contains($html, 'dg-button'), 'Gerenderter Knopf nutzt die Katalog-Klasse');
assertAb10b(str_contains($html, '10.12.2026'), 'Sichtbare Liste behält das bestehende Datumsformat');
assertAb10b(str_contains($html, 'AU-DEZ') && !str_contains($html, 'AU-OFFEN'), 'Sichtbare Liste bleibt die Dezember-Übersicht');

echo "AB10b Selftest bestanden.\n";
exit(0);
