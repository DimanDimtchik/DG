<?php
declare(strict_types=1);

/**
 * AB7d — Liste, Akte, Historie und Board lesen den Katalog. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab7d-selftest.php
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

function assertAb7d(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

/**
 * @param list<array<string, mixed>> $catalog
 * @return array<string, array<string, mixed>>
 */
function ab7dByKey(array $catalog): array
{
    $out = [];
    foreach ($catalog as $row) {
        $out[(string) ($row['key'] ?? '')] = $row;
    }

    return $out;
}

assertAb7d(is_file($root . '/src/Order/OrderJobService.php'), 'OrderJobService ist vorhanden');
assertAb7d(
    OrderFulfillmentSettings::BOARD_COLUMN_KEYS === array_keys(OrderJobService::statusLabels()),
    'Startbezeichnungen bleiben die Wechselgrundlage'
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
    "INSERT INTO dg_contacts (id, company_name, display_name, first_name, last_name) VALUES
        (11, 'Kunde Nord', '', '', '')"
);
Database::pdo()->exec(
    "INSERT INTO dg_users (id, username, display_name) VALUES
        (7, 'anna', 'Anna Büro')"
);

function ab7dInsertVoucher(string $status, string $number): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (document_kind, document_status, contact_id, description, delivery_date, invoice_number)
         VALUES (\'work_order\', :status, 11, :description, :delivery, :number)'
    );
    $stmt->execute([
        'status' => $status,
        'description' => $number,
        'delivery' => '2026-12-18',
        'number' => $number,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

function ab7dInsertJob(int $rootId, string $status, string $title): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_order_jobs (root_voucher_id, contact_id, fulfillment_status, owner_user_id, due_date, title)
         VALUES (:root, 11, :status, 7, :due, :title)'
    );
    $stmt->execute([
        'root' => $rootId,
        'status' => $status,
        'due' => '2026-12-21',
        'title' => $title,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

$catalog = OrderFulfillmentSettings::startCatalog();
foreach ($catalog as $index => $row) {
    if (($row['key'] ?? '') === 'in_progress') {
        $catalog[$index]['label'] = 'Montage';
    }
    if (($row['key'] ?? '') === 'waiting') {
        $catalog[$index]['label'] = 'Rückfrage';
        $catalog[$index]['hidden'] = true;
        $catalog[$index]['board_visible'] = false;
    }
}
$catalog[] = [
    'key' => 'versandweg',
    'label' => 'Versandweg',
    'sort' => 4,
    'role' => 'open',
    'board_visible' => true,
    'hidden' => false,
];
$catalog[] = [
    'key' => 'abrechnung',
    'label' => 'Abrechnung',
    'sort' => 10,
    'role' => 'open',
    'board_visible' => false,
    'hidden' => true,
];
SettingsStore::$stored[OrderFulfillmentSettings::STORE_KEY] = [
    'enabled' => true,
    'modules' => ['board' => true],
    'status_catalog' => $catalog,
];

$labels = OrderJobService::catalogStatusLabels();
assertAb7d(($labels['in_progress'] ?? '') === 'Montage', 'Liste und Filter lesen die geänderte Bezeichnung');
assertAb7d(($labels['waiting'] ?? '') === 'Rückfrage', 'Ausgeblendeter Stand bleibt im Filter lesbar');
assertAb7d(($labels['versandweg'] ?? '') === 'Versandweg', 'Eigener Stand erscheint mit seiner Bezeichnung');
assertAb7d(($labels['abrechnung'] ?? '') === 'Abrechnung', 'Ausgeblendeter eigener Stand bleibt lesbar');
assertAb7d(array_key_first($labels) !== '' && isset($labels['versandweg']), 'Katalogreihenfolge enthält den eigenen Stand');
assertAb7d(OrderJobService::normalizeStatusFilter('versandweg') === 'versandweg', 'Filter nimmt den eigenen Stand');
assertAb7d(OrderJobService::normalizeStatusFilter('waiting') === 'waiting', 'Filter nimmt den ausgeblendeten Stand');
assertAb7d(OrderJobService::normalizeStatusFilter('fremdstand') === '', 'Unbekannter Filter wird nicht übernommen');
assertAb7d(OrderJobService::catalogStatusLabel('fremdstand') === 'Unbekannter Stand', 'Unbekannter Schlüssel heißt unbekannter Stand');
assertAb7d(OrderJobService::catalogStatusLabel('in_progress') === 'Montage', 'Bekannter Schlüssel zeigt die Katalogbezeichnung');

$columns = OrderJobService::boardCatalogColumns();
assertAb7d(in_array('versandweg', $columns, true), 'Sichtbarer eigener Stand hat eine Board-Spalte');
assertAb7d(!in_array('waiting', $columns, true), 'Ausgeblendeter Stand fehlt auf dem Board');
assertAb7d(!in_array('abrechnung', $columns, true), 'Ausgeblendeter eigener Stand fehlt auf dem Board');
assertAb7d(in_array('in_progress', $columns, true), 'Sichtbarer Startstand bleibt Board-Spalte');
$expectedColumns = [];
foreach (OrderJobService::statusCatalog() as $catalogRow) {
    if (!empty($catalogRow['hidden']) || empty($catalogRow['board_visible'])) {
        continue;
    }
    $expectedColumns[] = (string) ($catalogRow['key'] ?? '');
}
assertAb7d($columns === $expectedColumns, 'Board folgt der Katalogreihenfolge');
assertAb7d(array_keys($labels) === array_column(OrderJobService::statusCatalog(), 'key'), 'Filter folgt der Katalogreihenfolge');

$workMontage = ab7dInsertVoucher('sent', 'AU-100');
$workHidden = ab7dInsertVoucher('accepted', 'AU-200');
$workOwn = ab7dInsertVoucher('draft', 'AU-300');
$workUnknown = ab7dInsertVoucher('sent', 'AU-400');
$jobMontage = ab7dInsertJob($workMontage, 'in_progress', 'Montageauftrag');
$jobHidden = ab7dInsertJob($workHidden, 'waiting', 'Rückfrageauftrag');
$jobOwn = ab7dInsertJob($workOwn, 'versandweg', 'Versandauftrag');
$jobUnknown = ab7dInsertJob($workUnknown, 'fremdstand', 'Altbestand');

Database::pdo()->exec(
    "INSERT INTO dg_order_job_events (job_id, kind, from_value, to_value, note, created_by)
     VALUES ({$jobHidden}, 'status', 'in_progress', 'waiting', '', 7)"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_events (job_id, kind, from_value, to_value, note, created_by)
     VALUES ({$jobUnknown}, 'status', 'new', 'fremdstand', '', 7)"
);

$jobs = OrderJobService::listJobs();
$byId = [];
foreach ($jobs as $job) {
    $byId[(int) $job['id']] = $job;
}
assertAb7d(count($jobs) === 4, 'Liste zeigt auch ausgeblendete und unbekannte Stände');
assertAb7d(($byId[$jobMontage]['status_label'] ?? '') === 'Montage', 'Liste zeigt die Katalogbezeichnung');
assertAb7d(($byId[$jobHidden]['status_label'] ?? '') === 'Rückfrage', 'Ausgeblendeter Stand bleibt in der Liste lesbar');
assertAb7d(($byId[$jobOwn]['status_label'] ?? '') === 'Versandweg', 'Eigener Stand erscheint in der Liste');
assertAb7d(($byId[$jobUnknown]['status_label'] ?? '') === 'Unbekannter Stand', 'Unbekannter Stand bleibt als unbekannter Stand sichtbar');
assertAb7d(($byId[$jobUnknown]['fulfillment_status'] ?? '') === 'fremdstand', 'Unbekannter Schlüssel wird nicht umgeschrieben');

$filteredOwn = OrderJobService::listJobs(['status' => 'versandweg']);
assertAb7d(count($filteredOwn) === 1 && (int) $filteredOwn[0]['id'] === $jobOwn, 'Filter eigener Stand zeigt nur diesen Vorgang');
$filteredHidden = OrderJobService::listJobs(['status' => 'waiting']);
assertAb7d(count($filteredHidden) === 1 && (int) $filteredHidden[0]['id'] === $jobHidden, 'Filter ausgeblendeter Stand bleibt möglich');

$fileHidden = OrderJobService::fileById($jobHidden);
assertAb7d(is_array($fileHidden) && ($fileHidden['status_label'] ?? '') === 'Rückfrage', 'Akte zeigt die Katalogbezeichnung');
assertAb7d(($fileHidden['fulfillment_status'] ?? '') === 'waiting', 'Akte lässt den gespeicherten Schlüssel');
$historyHidden = is_array($fileHidden['history'] ?? null) ? $fileHidden['history'] : [];
assertAb7d(($historyHidden[0]['from_label'] ?? '') === 'Montage', 'Historie zeigt die bisherige Katalogbezeichnung');
assertAb7d(($historyHidden[0]['to_label'] ?? '') === 'Rückfrage', 'Historie zeigt den ausgeblendeten Stand');

$fileUnknown = OrderJobService::fileById($jobUnknown);
assertAb7d(is_array($fileUnknown) && ($fileUnknown['status_label'] ?? '') === 'Unbekannter Stand', 'Akte zeigt den unbekannten Stand');
assertAb7d(($fileUnknown['fulfillment_status'] ?? '') === 'fremdstand', 'Akte schreibt den unbekannten Schlüssel nicht um');
$historyUnknown = is_array($fileUnknown['history'] ?? null) ? $fileUnknown['history'] : [];
assertAb7d(($historyUnknown[0]['to_label'] ?? '') === 'Unbekannter Stand', 'Historie zeigt den unbekannten Stand');
assertAb7d(($historyUnknown[0]['to_value'] ?? '') === 'fremdstand', 'Historie behält den unbekannten Schlüssel');

$storedUnknown = (string) Database::pdo()->query(
    'SELECT fulfillment_status FROM dg_order_jobs WHERE id = ' . $jobUnknown
)->fetchColumn();
assertAb7d($storedUnknown === 'fremdstand', 'Lesen schreibt den unbekannten Stand nicht um');

$grouped = OrderJobService::groupJobsForBoard($jobs, $columns);
assertAb7d(count($grouped['in_progress'] ?? []) === 1 && (int) $grouped['in_progress'][0]['id'] === $jobMontage, 'Montage liegt in der Katalogspalte');
assertAb7d(count($grouped['versandweg'] ?? []) === 1 && (int) $grouped['versandweg'][0]['id'] === $jobOwn, 'Eigener Stand liegt in der eigenen Spalte');
assertAb7d(!isset($grouped['waiting']) && !isset($grouped['abrechnung']), 'Ausgeblendete Spalte fehlt in der Gruppierung');
$boardIds = [];
foreach ($grouped as $columnJobs) {
    foreach ($columnJobs as $columnJob) {
        $boardIds[] = (int) ($columnJob['id'] ?? 0);
    }
}
assertAb7d(!in_array($jobHidden, $boardIds, true), 'Vorgang im ausgeblendeten Stand fehlt auf dem Board');
assertAb7d(!in_array($jobUnknown, $boardIds, true), 'Unbekannter Stand bekommt keine Board-Spalte');
$listIds = array_map(static fn (array $row): int => (int) $row['id'], OrderJobService::listJobs());
assertAb7d(in_array($jobHidden, $listIds, true) && in_array($jobUnknown, $listIds, true), 'Board-Ausblendung lässt die Liste vollständig');

assertAb7d(!OrderJobService::canTransition('new', 'versandweg'), 'Eigener Stand ist noch kein neuer Wechsel');
assertAb7d(!OrderJobService::canTransition('versandweg', 'done'), 'Wechsel aus dem eigenen Stand folgt erst der späteren Regel');
assertAb7d(OrderJobService::canTransition('new', 'planned'), 'Startkatalog behält den bisherigen Wechsel');
$next = OrderJobService::nextStatusLabels('in_progress');
assertAb7d(($next['waiting'] ?? '') === 'Rückfrage', 'Folgestand zeigt die Katalogbezeichnung');
assertAb7d(!isset($next['versandweg']), 'Folgestände bleiben die bisherigen Wechsel');

$failed = false;
try {
    OrderJobService::changeStatus($jobMontage, 'versandweg', 7);
} catch (InvalidArgumentException) {
    $failed = true;
}
assertAb7d($failed, 'Wechsel auf den eigenen Stand wird noch abgelehnt');
$stillMontage = (string) Database::pdo()->query(
    'SELECT fulfillment_status FROM dg_order_jobs WHERE id = ' . $jobMontage
)->fetchColumn();
assertAb7d($stillMontage === 'in_progress', 'Abgelehnter Wechsel lässt den Stand');

$changed = OrderJobService::changeStatus($jobMontage, 'done', 7);
assertAb7d(($changed['fulfillment_status'] ?? '') === 'done', 'Bisheriger Wechsel bleibt möglich');
$docStatus = (string) Database::pdo()->query(
    'SELECT document_status FROM dg_vouchers WHERE id = ' . $workMontage
)->fetchColumn();
assertAb7d($docStatus === 'sent', 'Standwechsel lässt den Belegstatus');
$historyAfter = is_array($changed['history'] ?? null) ? $changed['history'] : [];
$lastHistory = $historyAfter !== [] ? $historyAfter[count($historyAfter) - 1] : [];
assertAb7d(($lastHistory['from_label'] ?? '') === 'Montage', 'Neue Historie zeigt die Katalogbezeichnung');

$listView = (string) file_get_contents($root . '/views/modules/auftraege.php');
$akteView = (string) file_get_contents($root . '/views/modules/auftrag.php');
$boardView = (string) file_get_contents($root . '/views/modules/auftraege-board.php');
assertAb7d(str_contains($listView, 'catalogStatusLabels'), 'Liste liest die Katalogbezeichnung');
assertAb7d(str_contains($listView, 'CrmAppScreen::make'), 'Liste nutzt die Listen-Schale');
assertAb7d(str_contains($listView, 'dg-form-actions'), 'Listenfilter steht in dg-form-actions');
assertAb7d(!preg_match('/\bAB\d/', $listView), 'Liste ohne Plan-Codes');
assertAb7d(str_contains($akteView, 'catalogStatusLabel'), 'Akte liest die Katalogbezeichnung');
assertAb7d(str_contains($akteView, 'dg-form-actions'), 'Aktenwechsel steht in dg-form-actions');
assertAb7d(!str_contains($akteView, 'name="document_status"'), 'Akte ändert den Belegstatus nicht');
assertAb7d(!preg_match('/\bAB\d/', $akteView), 'Akte ohne Plan-Codes');
assertAb7d(str_contains($boardView, 'boardCatalogColumns'), 'Board liest die Katalogspalten');
assertAb7d(str_contains($boardView, 'catalogStatusLabels'), 'Board liest die Katalogbezeichnung');
assertAb7d(str_contains($boardView, 'dg-form-actions'), 'Kartenknöpfe stehen in dg-form-actions');
assertAb7d(!str_contains($boardView, 'name="document_status"'), 'Board ändert den Belegstatus nicht');
assertAb7d(!preg_match('/\bAB\d/', $boardView), 'Board ohne Plan-Codes');

$orderJobList = OrderJobService::listJobs();
$orderJobStatusFilter = '';
$orderJobOwnOnly = false;
$orderJobOwnLocked = false;
$flash = null;
$dbConnected = true;
ob_start();
require $root . '/views/modules/auftraege.php';
$listHtml = (string) ob_get_clean();
assertAb7d(str_contains($listHtml, 'Montage'), 'Gerenderte Liste zeigt die Katalogbezeichnung');
assertAb7d(str_contains($listHtml, 'Rückfrage'), 'Gerenderte Liste zeigt den ausgeblendeten Stand');
assertAb7d(str_contains($listHtml, 'Versandweg'), 'Gerenderte Liste zeigt den eigenen Stand');
assertAb7d(str_contains($listHtml, 'Unbekannter Stand'), 'Gerenderte Liste zeigt den unbekannten Stand');
assertAb7d(str_contains($listHtml, 'AU-200') && str_contains($listHtml, 'AU-400'), 'Gerenderte Liste behält ausgeblendete und unbekannte Vorgänge');

$orderJobFile = OrderJobService::fileById($jobHidden);
$orderJobCanOpenVoucher = false;
$orderJobCanOpenContact = false;
ob_start();
require $root . '/views/modules/auftrag.php';
$akteHtml = (string) ob_get_clean();
assertAb7d(str_contains($akteHtml, 'Rückfrage'), 'Gerenderte Akte zeigt die Katalogbezeichnung');
assertAb7d(str_contains($akteHtml, 'Montage'), 'Gerenderte Historie zeigt die bisherige Bezeichnung');
assertAb7d(!str_contains($akteHtml, 'name="document_status"'), 'Gerenderte Akte ändert den Belegstatus nicht');

$orderJobFile = OrderJobService::fileById($jobUnknown);
ob_start();
require $root . '/views/modules/auftrag.php';
$unknownHtml = (string) ob_get_clean();
assertAb7d(str_contains($unknownHtml, 'Unbekannter Stand'), 'Gerenderte Akte zeigt den unbekannten Stand');

$orderJobList = OrderJobService::listJobs();
$orderJobBoardColumns = OrderFulfillmentSettings::BOARD_COLUMN_KEYS;
ob_start();
require $root . '/views/modules/auftraege-board.php';
$boardHtml = (string) ob_get_clean();
assertAb7d(str_contains($boardHtml, 'Montage'), 'Gerendertes Board zeigt die Katalogbezeichnung');
assertAb7d(str_contains($boardHtml, 'Versandweg'), 'Gerendertes Board zeigt den eigenen Stand');
assertAb7d(str_contains($boardHtml, 'AU-300'), 'Gerendertes Board zeigt den Vorgang im eigenen Stand');
assertAb7d(!str_contains($boardHtml, 'Rückfrage'), 'Gerendertes Board lässt die ausgeblendete Spalte weg');
assertAb7d(!str_contains($boardHtml, 'AU-200'), 'Vorgang im ausgeblendeten Stand fehlt auf dem gerenderten Board');
assertAb7d(!str_contains($boardHtml, 'AU-400'), 'Unbekannter Stand fehlt auf dem gerenderten Board');
assertAb7d(!str_contains($boardHtml, 'name="document_status"'), 'Gerendertes Board ändert den Belegstatus nicht');

$service = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
assertAb7d(str_contains($service, 'Unbekannter Stand'), 'Service benennt den unbekannten Stand');
assertAb7d(!str_contains($service, 'document_status ='), 'Service schreibt keinen Belegstatus');
assertAb7d(!preg_match('/\b(INSERT INTO dg_journal|UPDATE dg_vouchers)\b/', $service), 'Service bucht nicht');

$catalogAfter = ab7dByKey(OrderJobService::statusCatalog());
assertAb7d(($catalogAfter['waiting']['label'] ?? '') === 'Rückfrage', 'Lesen lässt den Katalog unverändert');

echo "AB7d Selftest bestanden.\n";
exit(0);
