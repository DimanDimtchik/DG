<?php
declare(strict_types=1);

/**
 * AB8b — Hinweis im Handlungsbedarf. Nur bei Kern an. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab8b-selftest.php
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

function assertAb8b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

const AB8B_TODAY = '2026-12-20';

assertAb8b(is_file($root . '/src/Accounting/VoucherBelegeBoard.php'), 'Beleg-Board ist vorhanden');
assertAb8b(is_file($root . '/views/modules/buchhaltung-belege.php'), 'Belegseite ist vorhanden');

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

function ab8bInsertVoucher(string $number, string $delivery, string $status): int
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

function ab8bInsertJob(int $rootId, string $status, ?string $due): int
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

$voucherLate = ab8bInsertVoucher('AU-LATE', '2026-12-01', 'sent');
$voucherToday = ab8bInsertVoucher('AU-TODAY', '2026-12-01', 'sent');
$voucherDelivery = ab8bInsertVoucher('AU-DELIV', '2026-12-18', 'sent');
$voucherDone = ab8bInsertVoucher('AU-DONE', '2026-12-01', 'sent');
$voucherClosed = ab8bInsertVoucher('AU-CLOSED', '2026-12-01', 'accepted');

ab8bInsertJob($voucherLate, 'in_progress', '2026-12-19');
ab8bInsertJob($voucherToday, 'waiting', '2026-12-20');
ab8bInsertJob($voucherDelivery, 'planned', null);
ab8bInsertJob($voucherDone, 'done', '2026-12-10');
ab8bInsertJob($voucherClosed, 'closed', '2026-12-10');

$metaOff = VoucherBelegeBoard::sectionDefinitions()[VoucherBelegeBoard::SECTION_ACTION]['meta'] ?? '';
assertAb8b(
    VoucherBelegeBoard::overdueOrderHint(AB8B_TODAY) === null,
    'Fehlender Schalter: kein Hinweis'
);
assertAb8b(
    !str_contains((string) $metaOff, 'überfällige Aufträge'),
    'Fehlender Schalter: Handlungsbedarf nennt keine überfälligen Aufträge'
);

SettingsStore::$stored[OrderFulfillmentSettings::STORE_KEY] = [
    'enabled' => false,
];
assertAb8b(
    VoucherBelegeBoard::overdueOrderHint(AB8B_TODAY) === null,
    'Kern aus: kein neuer Hinweis'
);
$metaDisabled = VoucherBelegeBoard::sectionDefinitions()[VoucherBelegeBoard::SECTION_ACTION]['meta'] ?? '';
assertAb8b(
    !str_contains((string) $metaDisabled, 'überfällige Aufträge'),
    'Kern aus: Beschreibung des Handlungsbedarfs bleibt ohne Aufträge'
);

SettingsStore::$stored[OrderFulfillmentSettings::STORE_KEY] = [
    'enabled' => true,
];
$hint = VoucherBelegeBoard::overdueOrderHint(AB8B_TODAY);
assertAb8b(is_array($hint), 'Kern an: Hinweis ist da');
assertAb8b((int) ($hint['count'] ?? 0) === 2, 'Hinweis zählt die offenen Vorgänge mit Frist vor dem festen Heute');
assertAb8b(($hint['text'] ?? '') === '2 Aufträge sind überfällig.', 'Hinweis nennt die Anzahl');
assertAb8b(
    ($hint['href'] ?? '') === '/app?page=auftraege&ueberfaellig=1',
    'Hinweis führt zur gefilterten Auftragsliste'
);
$metaOn = VoucherBelegeBoard::sectionDefinitions()[VoucherBelegeBoard::SECTION_ACTION]['meta'] ?? '';
assertAb8b(
    str_contains((string) $metaOn, 'überfällige Aufträge'),
    'Kern an: Handlungsbedarf nennt überfällige Aufträge'
);
assertAb8b(
    str_contains((string) $metaOn, 'überfällige Rechnungen'),
    'Bestehende Hinweise zu Rechnungen bleiben'
);

assertAb8b(
    VoucherBelegeBoard::overdueOrderHint('2026-12-18') === null,
    'Am früheren festen Tag ist noch nichts überfällig'
);

$oneHint = VoucherBelegeBoard::overdueOrderHint('2026-12-19');
assertAb8b(
    is_array($oneHint) && ($oneHint['text'] ?? '') === '1 Auftrag ist überfällig.',
    'Ein überfälliger Auftrag steht in der Einzahl'
);

$statusLate = (string) Database::pdo()->query(
    'SELECT document_status FROM dg_vouchers WHERE id = ' . $voucherLate
)->fetchColumn();
assertAb8b($statusLate === 'sent', 'Hinweis ändert den Belegstatus nicht');

$jobCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn();
assertAb8b($jobCount === 5, 'Hinweis legt keinen Kopf an');

$boardSource = (string) file_get_contents($root . '/src/Accounting/VoucherBelegeBoard.php');
assertAb8b(str_contains($boardSource, 'order_overdue_hint'), 'Board reicht den Hinweis weiter');
assertAb8b(!str_contains($boardSource, 'mail(') && !preg_match('/\bsendMail\b/', $boardSource), 'Board verschickt keine Mail');
assertAb8b(!str_contains($boardSource, 'document_status ='), 'Board schreibt keinen Belegstatus');
assertAb8b(
    !str_contains($boardSource, 'Dunning') && !str_contains($boardSource, 'Mahnwesen'),
    'Board startet keine Mahnung'
);

$view = (string) file_get_contents($root . '/views/modules/buchhaltung-belege.php');
assertAb8b(str_contains($view, 'order_overdue_hint'), 'Belegseite liest den Hinweis');
assertAb8b(str_contains($view, 'SECTION_ACTION'), 'Hinweis steht im Handlungsbedarf');
assertAb8b(str_contains($view, 'dg-flash dg-flash--warning'), 'Hinweis nutzt den Katalog-Flash');
assertAb8b(str_contains($view, 'dg-button dg-button--small'), 'Link zur Liste ist ein Katalog-Button');
assertAb8b(str_contains($view, 'Überfällige Aufträge'), 'Belegseite nennt überfällige Aufträge');
assertAb8b(!str_contains($view, 'mail(') && !str_contains($view, 'sendMail'), 'Belegseite verschickt keine Mail');
assertAb8b(!preg_match('/\bAB\d/', $view), 'Belegseite ohne Plan-Codes');
assertAb8b(!str_contains($view, 'Auftragsergebnis') && !str_contains($view, 'Marge'), 'Belegseite zeigt kein Ergebnis');

$actionPos = strpos($view, 'SECTION_ACTION && is_array($orderOverdueHint)');
$chipPos = strpos($view, 'dg-belege-board__chips');
assertAb8b(
    $actionPos !== false && $chipPos !== false && $actionPos < $chipPos,
    'Hinweis steht im geöffneten Handlungsbedarf vor den Filtern'
);

/**
 * @param array<string, mixed> $board
 */
function ab8bRenderBoard(array $board): string
{
    $voucherBoard = $board;
    $voucherList = $board['list'] ?? ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 25, 'total_pages' => 1, 'gross_sum' => 0.0];
    $voucherSearch = '';
    $voucherYear = 2026;
    $voucherPeriod = AccountingPeriodFilter::fromRequest(['year' => 2026]);
    $voucherDraftCount = 0;
    $voucherImportPending = [];
    $voucherImportReview = null;
    $voucherTableImportStaging = null;
    $voucherTableImportNeedsTreatAll = false;
    $voucherYears = [2026];
    $voucherFileCounts = [];
    $dbConnected = true;
    $canEdit = false;
    $flash = null;
    $user = null;
    ob_start();
    require dirname(__DIR__) . '/views/modules/buchhaltung-belege.php';

    return (string) ob_get_clean();
}

$renderBase = [
    'section' => VoucherBelegeBoard::SECTION_ACTION,
    'search' => '',
    'contact_id' => 0,
    'amount_min' => '',
    'amount_max' => '',
    'actionable_only' => false,
    'action_total' => 0,
    'focus' => '',
    'status' => '',
    'invoice_kind' => '',
    'pay' => '',
    'sections' => [[
        'id' => VoucherBelegeBoard::SECTION_ACTION,
        'label' => 'Handlungsbedarf',
        'meta' => (string) $metaOn,
        'count' => 0,
        'gross_sum' => 0.0,
        'is_open' => true,
        'url' => '/app?page=buchhaltung-belege&section=action',
    ]],
    'chips' => [],
    'invoice_kind_chips' => [],
    'pay_chips' => [],
    'contacts' => [],
    'list' => ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 25, 'total_pages' => 1, 'gross_sum' => 0.0],
];

$htmlOn = ab8bRenderBoard($renderBase + ['order_overdue_hint' => $hint]);
assertAb8b(str_contains($htmlOn, '2 Aufträge sind überfällig.'), 'Gerenderter Handlungsbedarf zeigt den Hinweis');
assertAb8b(
    str_contains($htmlOn, 'page=auftraege&amp;ueberfaellig=1') || str_contains($htmlOn, 'page=auftraege&ueberfaellig=1'),
    'Gerenderter Hinweis verlinkt die überfälligen Aufträge'
);
assertAb8b(str_contains($htmlOn, 'dg-button dg-button--small'), 'Gerenderter Hinweis nutzt den Katalog-Button');

$htmlOff = ab8bRenderBoard($renderBase + ['order_overdue_hint' => null]);
assertAb8b(!str_contains($htmlOff, 'Aufträge sind überfällig.'), 'Ohne Hinweis bleibt der Handlungsbedarf ohne Auftragstext');
assertAb8b(!str_contains($htmlOff, 'Überfällige Aufträge'), 'Ohne Hinweis fehlt der Link zu den Aufträgen');

$invoiceBoard = $renderBase;
$invoiceBoard['section'] = VoucherBelegeBoard::SECTION_INVOICES;
$invoiceBoard['sections'] = [[
    'id' => VoucherBelegeBoard::SECTION_INVOICES,
    'label' => 'Rechnungen',
    'meta' => 'Abschlag, Rechnung, Schlussrechnung',
    'count' => 0,
    'gross_sum' => 0.0,
    'is_open' => true,
    'url' => '/app?page=buchhaltung-belege&section=invoices',
]];
$invoiceBoard['order_overdue_hint'] = $hint;
$htmlInvoice = ab8bRenderBoard($invoiceBoard);
assertAb8b(!str_contains($htmlInvoice, '2 Aufträge sind überfällig.'), 'Außerhalb des Handlungsbedarfs erscheint der Hinweis nicht');

echo "AB8b Selftest bestanden.\n";
exit(0);
