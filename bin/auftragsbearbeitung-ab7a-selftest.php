<?php
declare(strict_types=1);

/**
 * AB7a — Board-Seite und Spalten. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab7a-selftest.php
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

final class App
{
    public static function config(?string $key = null, mixed $default = null): mixed
    {
        $config = [
            'roles' => [
                'admin' => 'administrator',
                'employee' => 'dg_eigenmitarbeiter',
                'customer' => 'dg_kunde',
            ],
        ];
        if ($key === null) {
            return $config;
        }

        return $config[$key] ?? $default;
    }
}

$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
require $root . '/src/autoload.php';

function assertAb7a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertAb7a(is_file($root . '/views/modules/auftraege-board.php'), 'Board-Seite ist vorhanden');
assertAb7a(
    OrderFulfillmentSettings::BOARD_COLUMN_KEYS === array_keys(OrderJobService::statusLabels()),
    'Board-Spalten folgen den Bearbeitungsständen'
);

$missing = OrderFulfillmentSettings::normalize([]);
assertAb7a(
    ($missing['board_columns'] ?? []) === OrderFulfillmentSettings::BOARD_COLUMN_KEYS,
    'Fehlende Spaltenwahl zeigt alle Stände'
);
assertAb7a(($missing['modules']['board'] ?? true) === false, 'Board bleibt Standard aus');

$picked = OrderFulfillmentSettings::normalize([
    'board_columns' => ['waiting', 'new', 'nope', 'waiting'],
]);
assertAb7a(($picked['board_columns'] ?? null) === ['new', 'waiting'], 'Spalten behalten die Stand-Reihenfolge');

$none = OrderFulfillmentSettings::normalize(['board_columns' => []]);
assertAb7a(($none['board_columns'] ?? null) === [], 'Leere Spaltenwahl bleibt leer');

$saved = OrderFulfillmentSettings::storedFromPost([
    'enabled' => '1',
    'modules' => ['board' => '1', 'stats' => '1'],
    'board_columns_set' => '1',
    'board_columns' => ['in_progress', 'done'],
    'labor_rate' => '42',
]);
assertAb7a(($saved['board_columns'] ?? null) === ['in_progress', 'done'], 'Speichern hält die gewählten Spalten');
assertAb7a(($saved['modules']['board'] ?? false) === true, 'Speichern hält den Baustein Board');
assertAb7a(!array_key_exists('labor_rate', $saved), 'Speichern legt keinen Kalkulationssatz an');

$kept = OrderFulfillmentSettings::storedFromPost(
    ['enabled' => '1', 'modules' => ['stats' => '1']],
    ['board_columns' => ['ready'], 'labor_rate' => '35.5']
);
assertAb7a(($kept['board_columns'] ?? null) === ['ready'], 'Ohne Spaltenfeld bleiben vorhandene Spalten');
assertAb7a(($kept['labor_rate'] ?? '') === '35.5', 'Vorhandener Satz bleibt');

$cleared = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'modules' => ['board' => '1'],
        'board_columns_set' => '1',
    ],
    ['board_columns' => ['new', 'done']]
);
assertAb7a(($cleared['board_columns'] ?? null) === [], 'Abgewählte Spalten werden gespeichert');

$admin = new User(1, 'admin', 'Administrator', '', ['administrator'], true);
assertAb7a(
    !MenuRegistry::auftraegeBoardAccessAllowed(true, false, $admin),
    'Baustein aus: Board bleibt zu'
);
assertAb7a(
    !MenuRegistry::auftraegeBoardAccessAllowed(false, true, $admin),
    'Kern aus: Board bleibt zu'
);
assertAb7a(
    MenuRegistry::auftraegeBoardAccessAllowed(true, true, $admin),
    'Kern, Board und Recht öffnen das Board'
);
assertAb7a(
    !MenuRegistry::auftraegeAccessAllowed(true, new User(3, 'kunde', 'Kunde', '', ['dg_kunde'], true)),
    'Kundenkonto hat keinen Board-Zugang über das Kernrecht'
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
    "INSERT INTO dg_contacts (id, company_name, display_name, first_name, last_name) VALUES
        (11, 'Kunde Nord', '', '', ''),
        (22, '', 'Kunde Süd', '', '')"
);
Database::pdo()->exec(
    "INSERT INTO dg_users (id, username, display_name) VALUES
        (7, 'anna', 'Anna Büro')"
);

function ab7aInsertVoucher(int $contactId, string $status, string $number): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (document_kind, document_status, contact_id, description, delivery_date, invoice_number)
         VALUES (\'work_order\', :status, :contact, :description, :delivery, :number)'
    );
    $stmt->execute([
        'status' => $status,
        'contact' => $contactId,
        'description' => $number,
        'delivery' => '2026-12-18',
        'number' => $number,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

function ab7aInsertJob(int $rootId, int $contactId, string $status, ?int $ownerId): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_order_jobs (root_voucher_id, contact_id, fulfillment_status, owner_user_id, due_date, title)
         VALUES (:root, :contact, :status, :owner, :due, :title)'
    );
    $stmt->execute([
        'root' => $rootId,
        'contact' => $contactId,
        'status' => $status,
        'owner' => $ownerId,
        'due' => '2026-12-21',
        'title' => '',
    ]);

    return (int) Database::pdo()->lastInsertId();
}

$workA = ab7aInsertVoucher(11, 'sent', 'AU-100');
$workB = ab7aInsertVoucher(22, 'accepted', 'AU-200');
$workC = ab7aInsertVoucher(11, 'draft', 'AU-300');
$jobA = ab7aInsertJob($workA, 11, 'in_progress', 7);
$jobB = ab7aInsertJob($workB, 22, 'waiting', null);
$jobC = ab7aInsertJob($workC, 11, 'new', 7);

$jobs = OrderJobService::listJobs();
assertAb7a(count($jobs) === 3, 'Board liest dieselben Vorgänge wie die Liste');

$allColumns = OrderJobService::groupJobsForBoard($jobs, OrderFulfillmentSettings::BOARD_COLUMN_KEYS);
assertAb7a(array_keys($allColumns) === OrderFulfillmentSettings::BOARD_COLUMN_KEYS, 'Alle Stände bilden Spalten');
assertAb7a(count($allColumns['in_progress']) === 1 && (int) $allColumns['in_progress'][0]['id'] === $jobA, 'In Arbeit liegt in der eigenen Spalte');
assertAb7a(count($allColumns['waiting']) === 1 && (int) $allColumns['waiting'][0]['id'] === $jobB, 'Wartet liegt in der eigenen Spalte');
assertAb7a(count($allColumns['new']) === 1 && (int) $allColumns['new'][0]['id'] === $jobC, 'Neu liegt in der eigenen Spalte');
assertAb7a($allColumns['done'] === [], 'Leere Spalte bleibt sichtbar');

$visible = OrderJobService::groupJobsForBoard($jobs, ['new', 'in_progress']);
assertAb7a(!isset($visible['waiting']), 'Ausgeblendete Spalte fehlt auf dem Board');
assertAb7a(count($visible['new']) === 1 && count($visible['in_progress']) === 1, 'Sichtbare Spalten behalten ihre Vorgänge');

$listIds = array_map(static fn (array $row): int => (int) $row['id'], OrderJobService::listJobs());
assertAb7a(in_array($jobB, $listIds, true), 'Vorgang in ausgeblendeter Spalte bleibt in der Liste');

$statusB = (string) Database::pdo()->query(
    'SELECT document_status FROM dg_vouchers WHERE id = ' . $workB
)->fetchColumn();
assertAb7a($statusB === 'accepted', 'Board-Lesen ändert den Belegstatus nicht');
$fulfillmentB = (string) Database::pdo()->query(
    'SELECT fulfillment_status FROM dg_order_jobs WHERE id = ' . $jobB
)->fetchColumn();
assertAb7a($fulfillmentB === 'waiting', 'Board-Lesen ändert den Bearbeitungsstand nicht');

$jobCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn();
assertAb7a($jobCount === 3, 'Board legt keinen Kopf an');

$view = (string) file_get_contents($root . '/views/modules/auftraege-board.php');
assertAb7a(str_contains($view, 'CrmAppScreen::make'), 'Board nutzt die Seiten-Schale');
assertAb7a(str_contains($view, 'dg-grid'), 'Board nutzt dg-grid');
assertAb7a(str_contains($view, 'dg-panel'), 'Board nutzt dg-panel');
assertAb7a(str_contains($view, 'dg-panel--nested'), 'Karte nutzt dg-panel--nested');
assertAb7a(str_contains($view, 'dg-button dg-button--small'), 'Karte öffnet mit kleinem Button');
assertAb7a(str_contains($view, 'page=auftrag&amp;id='), 'Karte verlinkt die Akte');
assertAb7a(str_contains($view, 'Zur Liste'), 'Board führt zurück zur Liste');
assertAb7a(str_contains($view, 'Keine Board-Spalte ist ausgewählt'), 'Leere Spaltenwahl hat einen Hinweis');
assertAb7a(!str_contains($view, 'name="fulfillment_status"'), 'Board hat noch keinen Standwechsel');
assertAb7a(!str_contains($view, 'order_job_status_save'), 'Board speichert noch keinen Stand');
assertAb7a(!str_contains($view, 'draggable'), 'Board zieht die Karte noch nicht');
assertAb7a(!str_contains($view, 'Auftragsergebnis') && !str_contains($view, 'Marge'), 'Board zeigt kein Ergebnis');
assertAb7a(!preg_match('/\bAB\d/', $view), 'Board ohne Plan-Codes');
assertAb7a(!str_contains($view, 'name="document_status"'), 'Board ändert den Belegstatus nicht');

$list = (string) file_get_contents($root . '/views/modules/auftraege.php');
assertAb7a(str_contains($list, "moduleEnabled('board')"), 'Liste zeigt den Board-Link nur bei Baustein Board');
assertAb7a(str_contains($list, 'page=auftraege-board'), 'Liste verlinkt das Board');

$tab = (string) file_get_contents($root . '/views/settings/tab-order-fulfillment.php');
assertAb7a(str_contains($tab, 'class="dg-form"'), 'Einstellungen nutzen dg-form');
assertAb7a(str_contains($tab, 'dg-form-actions'), 'Speichern steht in dg-form-actions');
assertAb7a(str_contains($tab, 'name="board_columns[]"'), 'Einstellungen wählen die Board-Spalten');
assertAb7a(str_contains($tab, 'name="board_columns_set"'), 'Einstellungen senden die Spaltenwahl');
assertAb7a(str_contains($tab, 'Board-Spalten'), 'Einstellungen nennen die Board-Spalten');
assertAb7a(str_contains($tab, 'bleibt in der Liste sichtbar'), 'Hinweis: ausgeblendete Spalte bleibt in der Liste');
assertAb7a(!str_contains($tab, 'labor_rate'), 'Einstellungen zeigen noch keinen Kalkulationssatz');
assertAb7a(!preg_match('/\bAB\d/', $tab), 'Einstellungen ohne Plan-Codes');

$index = (string) file_get_contents($root . '/index.php');
assertAb7a(
    str_contains($index, "\$page === 'auftraege-board' && MenuRegistry::canAccess(\$user, 'auftraege-board')"),
    'Routing öffnet das Board nur mit Zugang'
);
assertAb7a(str_contains($index, 'modules/auftraege-board'), 'Routing bindet das Board ein');
assertAb7a(str_contains($index, 'OrderFulfillmentSettings::boardColumns'), 'Routing lädt die sichtbaren Spalten');
assertAb7a(
    str_contains($index, "'orderJobBoardColumns'"),
    'Spalten erreichen die Board-Seite'
);
assertAb7a(
    preg_match("/\\\$page === 'auftraege-board'\\) \\{\\s*header\\('Location: \\/app'/s", $index) === 1,
    'Ohne Zugang geht es zurück, ohne Teilmaske'
);
assertAb7a(
    str_contains($index, "moduleLevel(\$user, 'auftragsbearbeitung') === 'partial'"),
    'Teilrecht beschränkt das Board auf eigene Aufträge'
);
assertAb7a(!str_contains($index, "page === 'auftraege-board'") || !preg_match("/auftraege-board[\\s\\S]{0,800}order_job_status_save/", $index), 'Board-Routing speichert keinen Stand');

$menu = (string) file_get_contents($root . '/src/Menu/MenuRegistry.php');
assertAb7a(str_contains($menu, "canAccess(\$user, 'auftraege-board')"), 'Menü Board nur mit Zugang');
assertAb7a(str_contains($menu, "moduleEnabled('board')"), 'Zugang prüft den Baustein Board');
assertAb7a(str_contains($menu, 'dienstleistungen-auftraege'), 'Beleg-Einstieg Auftrag/Angebot bleibt');

$layout = (string) file_get_contents($root . '/views/layout/app.php');
assertAb7a(
    str_contains($layout, "\$item['slug'] === 'auftraege-board' && \$page === 'auftraege-board'"),
    'Menüpunkt Board wird aktiv markiert'
);

$registry = (string) file_get_contents($root . '/src/Ui/crm-page-registry-pages.php');
assertAb7a(str_contains($registry, "register('auftraege-board'"), 'Board ist als Seite registriert');

echo "AB7a Selftest bestanden.\n";
exit(0);
