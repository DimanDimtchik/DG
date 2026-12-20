<?php
declare(strict_types=1);

/**
 * AB9 — Umsatz je Vorgang. Kosten nicht erfasst. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab9-selftest.php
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

function assertAb9(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertAb9(is_file($root . '/src/Order/OrderJobResultService.php'), 'OrderJobResultService ist vorhanden');
assertAb9(is_file($root . '/views/modules/auftrag.php'), 'Akte ist vorhanden');

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertAb9(str_contains($autoload, 'OrderJobResultService'), 'Autoload kennt den Ergebnisdienst');

assertAb9(
    OrderJobResultService::cardAllowed(false, 'full', true, true) === false,
    'Ohne Baustein Auswertung bleibt die Karte zu'
);
assertAb9(
    OrderJobResultService::cardAllowed(true, 'partial', false, false) === false,
    'Teilrecht ohne Buchhaltung sieht die Karte nicht'
);
assertAb9(
    OrderJobResultService::cardAllowed(true, 'full', false, false) === true,
    'Volles Recht sieht die Karte'
);
assertAb9(
    OrderJobResultService::cardAllowed(true, 'none', true, false) === true,
    'Buchhaltung sieht die Karte'
);
assertAb9(
    OrderJobResultService::cardAllowed(true, 'none', false, true) === true,
    'Admin sieht die Karte'
);
assertAb9(OrderJobResultService::canSeeCard(null) === false, 'Ohne Benutzer keine Karte');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['stats' => false],
];
assertAb9(
    OrderFulfillmentSettings::moduleEnabled('stats') === false,
    'Ausgeschaltete Auswertung bleibt aus'
);
$partialUser = new User(3, 'teil', 'Teilrecht', '', ['mitarbeiter'], true);
assertAb9(
    OrderJobResultService::canSeeCard($partialUser) === false,
    'Baustein aus blendet die Karte auch bei späterem Recht aus'
);

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => false,
    'modules' => ['stats' => true],
];
assertAb9(
    OrderFulfillmentSettings::moduleEnabled('stats') === false,
    'Ohne Kern bleibt die Auswertung aus'
);

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['stats' => true, 'production' => false],
];
assertAb9(
    OrderFulfillmentSettings::moduleEnabled('stats') === true,
    'Kern und Auswertung schalten die Karte frei'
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

function ab9InsertVoucher(
    string $kind,
    ?int $parentId,
    string $status,
    string $type,
    int $draft,
    string $number,
    float $net,
    ?string $voided = null
): int {
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (
            parent_voucher_id, document_kind, document_status, voucher_type, is_draft, voided_at,
            contact_id, description, delivery_date, invoice_number, net_amount
         ) VALUES (
            :parent, :kind, :status, :type, :draft, :voided,
            11, :description, \'2026-12-18\', :number, :net
         )'
    );
    $stmt->execute([
        'parent' => $parentId,
        'kind' => $kind,
        'status' => $status,
        'type' => $type,
        'draft' => $draft,
        'voided' => $voided,
        'description' => $number,
        'number' => $number,
        'net' => $net,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

$offer = ab9InsertVoucher('offer', null, 'accepted', 'income', 0, 'AN-10', 900.00);
$work = ab9InsertVoucher('work_order', $offer, 'sent', 'income', 0, 'AU-100', 900.00);
$confirm = ab9InsertVoucher('order_confirmation', $work, 'sent', 'income', 0, 'AB-100', 900.00);
$delivery = ab9InsertVoucher('delivery_note', $confirm, 'sent', 'income', 0, 'LS-100', 900.00);
$draftInvoice = ab9InsertVoucher('invoice', $confirm, 'draft', 'income', 1, 'RE-ENTWURF', 400.00);
$partial = ab9InsertVoucher('partial_invoice', $confirm, 'sent', 'income', 0, 'AR-100', 200.00);
$invoice = ab9InsertVoucher('final_invoice', $confirm, 'sent', 'income', 0, 'SR-100', 700.00);
$credit = ab9InsertVoucher('', $invoice, 'sent', 'credit', 0, 'GS-100', 50.00);
$creditDraft = ab9InsertVoucher('', $invoice, 'draft', 'credit', 1, 'GS-ENTWURF', 80.00);
$voided = ab9InsertVoucher('invoice', $confirm, 'cancelled', 'income', 0, 'RE-STORNO', 120.00, '2026-12-19 10:00:00');
$zeroTax = ab9InsertVoucher('invoice', $work, 'sent', 'income', 0, 'RE-NULL', 30.00);
$otherWork = ab9InsertVoucher('work_order', null, 'sent', 'income', 0, 'AU-200', 10.00);
$otherInvoice = ab9InsertVoucher('invoice', $otherWork, 'sent', 'income', 0, 'RE-200', 999.00);
$otherCredit = ab9InsertVoucher('', $otherInvoice, 'sent', 'credit', 0, 'GS-200', 15.00);

Database::pdo()->exec(
    'INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, title)
     VALUES (1, ' . $work . ', 11, \'in_progress\', \'Montage Nord\')'
);
Database::pdo()->exec(
    'INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, title)
     VALUES (2, ' . $otherWork . ', 22, \'waiting\', \'Süd\')'
);

$result = OrderJobResultService::forJob(1);
assertAb9(is_array($result), 'Vorhandener Vorgang hat ein Ergebnis');
assertAb9((int) ($result['job_id'] ?? 0) === 1, 'Ergebnis gehört zum Vorgang');
assertAb9(($result['material_label'] ?? '') === 'nicht erfasst', 'Material bleibt nicht erfasst');
assertAb9(($result['labor_label'] ?? '') === 'nicht erfasst', 'Personalkosten bleiben nicht erfasst');
assertAb9(empty($result['machine_visible']), 'Ohne Fertigung fehlt die Maschinenzeile');
assertAb9(($result['result_label'] ?? '') === 'nicht vollständig', 'Ohne Kosten bleibt das Ergebnis unvollständig');
assertAb9(array_key_exists('result_amount', $result) && $result['result_amount'] === null, 'Ohne erfasste Kosten gibt es keinen Ergebnisbetrag');

$revenue = round((float) ($result['revenue'] ?? -1), 2);
assertAb9($revenue === 880.00, 'Umsatz ist Abschlag plus Schlussrechnung plus Nullsteuer minus Gutschrift');

$lineIds = [];
$lineNumbers = [];
foreach (($result['revenue_lines'] ?? []) as $line) {
    $lineIds[] = (int) ($line['id'] ?? 0);
    $lineNumbers[] = (string) ($line['number'] ?? '');
}
assertAb9(in_array($partial, $lineIds, true), 'Gebuchter Abschlag zählt');
assertAb9(in_array($invoice, $lineIds, true), 'Gebuchte Schlussrechnung zählt');
assertAb9(in_array($zeroTax, $lineIds, true), 'Gebuchte Rechnung mit Netto wie auf dem Beleg zählt');
assertAb9(in_array($credit, $lineIds, true), 'Gebuchte Kundengutschrift erscheint als Herkunft');
assertAb9(!in_array($draftInvoice, $lineIds, true), 'Entwurf zählt nicht');
assertAb9(!in_array($creditDraft, $lineIds, true), 'Gutschrift-Entwurf mindert nicht');
assertAb9(!in_array($delivery, $lineIds, true), 'Lieferschein zählt nicht');
assertAb9(!in_array($offer, $lineIds, true), 'Angebot zählt nicht');
assertAb9(!in_array($confirm, $lineIds, true), 'Auftragsbestätigung zählt nicht');
assertAb9(!in_array($work, $lineIds, true), 'Auftrag zählt nicht als Umsatz');
assertAb9(!in_array($voided, $lineIds, true), 'Stornierter Beleg zählt nicht');
assertAb9(!in_array($otherInvoice, $lineIds, true), 'Fremde Rechnung bleibt draußen');
assertAb9(!in_array($otherCredit, $lineIds, true), 'Fremde Gutschrift bleibt draußen');
assertAb9(in_array('GS-100', $lineNumbers, true), 'Gutschrift zeigt ihre Belegnummer');

$creditLine = null;
foreach (($result['revenue_lines'] ?? []) as $line) {
    if ((int) ($line['id'] ?? 0) === $credit) {
        $creditLine = $line;
        break;
    }
}
assertAb9(is_array($creditLine) && (float) ($creditLine['signed_net'] ?? 0) === -50.00, 'Gutschrift mindert den Umsatz');

$south = OrderJobResultService::forJob(2);
assertAb9(is_array($south), 'Zweiter Vorgang ist lesbar');
assertAb9(round((float) ($south['revenue'] ?? 0), 2) === 984.00, 'Zweiter Vorgang rechnet nur die eigene Kette');

assertAb9(OrderJobResultService::forJob(0) === null, 'Ohne Vorgang kein Ergebnis');
assertAb9(OrderJobResultService::forJob(99) === null, 'Unbekannter Vorgang hat kein Ergebnis');

$pure = OrderJobResultService::revenueFromRows([
    [
        'id' => 1,
        'document_kind' => 'invoice',
        'document_status' => 'draft',
        'voucher_type' => 'income',
        'is_draft' => 1,
        'voided_at' => null,
        'net_amount' => 10,
        'invoice_number' => 'E-1',
    ],
    [
        'id' => 2,
        'document_kind' => 'delivery_note',
        'document_status' => 'sent',
        'voucher_type' => 'income',
        'is_draft' => 0,
        'voided_at' => null,
        'net_amount' => 10,
        'invoice_number' => 'L-1',
    ],
    [
        'id' => 3,
        'document_kind' => 'invoice',
        'document_status' => 'sent',
        'voucher_type' => 'income',
        'is_draft' => 0,
        'voided_at' => null,
        'net_amount' => 40,
        'invoice_number' => 'R-1',
    ],
    [
        'id' => 4,
        'document_kind' => '',
        'document_status' => 'sent',
        'voucher_type' => 'credit',
        'is_draft' => 0,
        'voided_at' => null,
        'net_amount' => 5,
        'invoice_number' => 'G-1',
    ],
]);
assertAb9(round((float) $pure['revenue'], 2) === 35.00, 'Reine Regel: Entwurf und Lieferschein fehlen, Gutschrift mindert');

$statusBefore = (string) Database::pdo()->query(
    'SELECT document_status FROM dg_vouchers WHERE id = ' . $invoice
)->fetchColumn();
$draftBefore = (string) Database::pdo()->query(
    'SELECT is_draft FROM dg_vouchers WHERE id = ' . $draftInvoice
)->fetchColumn();
assertAb9($statusBefore === 'sent', 'Auswertung ändert den Belegstatus nicht');
assertAb9($draftBefore === '1', 'Auswertung bucht den Entwurf nicht');

$jobStatus = (string) Database::pdo()->query(
    'SELECT fulfillment_status FROM dg_order_jobs WHERE id = 1'
)->fetchColumn();
assertAb9($jobStatus === 'in_progress', 'Auswertung ändert den Bearbeitungsstand nicht');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb9(str_contains($view, 'OrderJobResultService::canSeeCard'), 'Akte fragt die Sicht der Karte');
assertAb9(str_contains($view, 'OrderJobResultService::forJob'), 'Akte liest den Umsatz des Vorgangs');
assertAb9(str_contains($view, 'dg-panel'), 'Umsatzkarte nutzt dg-panel');
assertAb9(str_contains($view, 'dg-dl'), 'Umsatzkarte nutzt dg-dl');
assertAb9(str_contains($view, 'Umsatz netto'), 'Karte zeigt den Nettoumsatz');
assertAb9(str_contains($view, 'nicht erfasst'), 'Kostenzeilen heißen nicht erfasst');
assertAb9(OrderJobResultService::INCOMPLETE === 'nicht vollständig', 'Ohne Kosten heißt das Ergebnis nicht vollständig');
assertAb9(str_contains($view, 'OrderJobResultService::INCOMPLETE'), 'Akte zeigt das unvollständige Ergebnis');
assertAb9(str_contains($view, 'Nachkalkulation, keine Buchung'), 'Hinweis: keine Buchung');
assertAb9(str_contains($view, 'nicht die Umsatzsteuer-Voranmeldung'), 'Hinweis: nicht die Voranmeldung');
assertAb9(str_contains($view, 'CrmDataTable::actionButton'), 'Herkunft öffnet den Beleg als kleinen Button');
assertAb9(!str_contains($view, 'name="document_status"'), 'Akte ändert den Belegstatus nicht');
assertAb9(!preg_match('/\bAB\d/', $view), 'Akte ohne Plan-Codes');
assertAb9(!str_contains($view, 'payroll_'), 'Akte ohne interne Satzschlüssel');

$service = (string) file_get_contents($root . '/src/Order/OrderJobResultService.php');
assertAb9(!preg_match('/\b(INSERT INTO|UPDATE |DELETE FROM)\b/', $service), 'Ergebnisdienst schreibt nicht');
assertAb9(!str_contains($service, 'document_status ='), 'Ergebnisdienst setzt keinen Belegstatus');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['stats' => true, 'production' => true],
];
$withMachine = OrderJobResultService::forJob(1);
assertAb9(empty($withMachine['machine_visible']), 'Fertigung ohne Maschinenzuordnung blendet die Maschinenzeile aus');
assertAb9(($withMachine['result_amount'] ?? null) === null, 'Ohne erfasste Kosten bleibt der Ergebnisbetrag leer');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['stats' => true, 'production' => false],
];

/**
 * @param array<string, mixed> $vars
 */
function ab9RenderAkte(array $vars): string
{
    extract($vars, EXTR_SKIP);
    ob_start();
    require dirname(__DIR__) . '/views/modules/auftrag.php';

    return (string) ob_get_clean();
}

$orderJobFile = OrderJobService::fileById(1);
$admin = new User(1, 'admin', 'Admin', '', ['administrator'], true);
$htmlFull = ab9RenderAkte([
    'orderJobFile' => $orderJobFile,
    'orderJobCanOpenVoucher' => true,
    'orderJobCanOpenContact' => false,
    'flash' => null,
    'dbConnected' => true,
    'user' => $admin,
]);
$umsatzStart = strpos($htmlFull, 'Umsatz netto');
$umsatzEnd = strpos($htmlFull, 'Stand ändern');
$umsatzHtml = ($umsatzStart !== false && $umsatzEnd !== false && $umsatzEnd > $umsatzStart)
    ? substr($htmlFull, $umsatzStart, $umsatzEnd - $umsatzStart)
    : '';
assertAb9(str_contains($htmlFull, 'Umsatz netto'), 'Gerenderte Akte zeigt den Umsatz');
assertAb9(str_contains($umsatzHtml, '880,00 €'), 'Gerenderte Akte zeigt den berechneten Nettoumsatz');
assertAb9(str_contains($umsatzHtml, 'nicht erfasst'), 'Gerenderte Akte zeigt fehlende Kosten');
assertAb9(str_contains($umsatzHtml, 'nicht vollständig'), 'Gerenderte Akte zeigt das unvollständige Ergebnis');
assertAb9(str_contains($umsatzHtml, 'GS-100'), 'Gerenderte Akte zeigt die Gutschrift als Herkunft');
assertAb9(str_contains($umsatzHtml, 'AR-100'), 'Gerenderte Akte zeigt den Abschlag als Herkunft');
assertAb9(!str_contains($umsatzHtml, 'RE-ENTWURF'), 'Gerenderte Umsatzkarte zeigt den Entwurf nicht');
assertAb9(!str_contains($umsatzHtml, 'LS-100'), 'Gerenderte Umsatzkarte zeigt den Lieferschein nicht');
assertAb9(str_contains($umsatzHtml, 'dg-button dg-button--small'), 'Gerenderte Herkunft nutzt den Katalog-Button');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['stats' => false],
];
$htmlStatsOff = ab9RenderAkte([
    'orderJobFile' => $orderJobFile,
    'orderJobCanOpenVoucher' => true,
    'orderJobCanOpenContact' => false,
    'flash' => null,
    'dbConnected' => true,
    'user' => $admin,
]);
assertAb9(!str_contains($htmlStatsOff, 'Umsatz netto'), 'Ausgeschaltete Auswertung zeigt keine Umsatzkarte');

echo "AB9 Selftest bestanden.\n";
exit(0);
