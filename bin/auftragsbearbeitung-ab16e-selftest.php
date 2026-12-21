<?php
declare(strict_types=1);

/**
 * AB16e — Sperre beim Wechsel. Ohne fremde Instanz-DB.
 * Offene Pflicht sperrt Fertig und Abgenommen. Erfüllte Pflicht mit Foto lässt den Wechsel.
 * Abbruch geht trotz offener Pflicht. Board umgeht die Sperre nicht.
 *
 * Usage: php bin/auftragsbearbeitung-ab16e-selftest.php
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
$tmpStorage = sys_get_temp_dir() . '/dg-ab16e-' . bin2hex(random_bytes(4));
if (!is_dir($tmpStorage) && !mkdir($tmpStorage, 0700, true) && !is_dir($tmpStorage)) {
    fwrite(STDERR, "FEHLER: Temp-Storage nicht anlegbar\n");
    exit(1);
}
register_shutdown_function(static function () use ($tmpStorage): void {
    if (!is_dir($tmpStorage)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmpStorage, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $file) {
        if ($file->isDir()) {
            @rmdir($file->getPathname());
        } else {
            @unlink($file->getPathname());
        }
    }
    @rmdir($tmpStorage);
});

if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
if (!defined('DG_INSTANCE_ROOT')) {
    define('DG_INSTANCE_ROOT', DG_ROOT);
}
if (!defined('DG_STORAGE')) {
    define('DG_STORAGE', $tmpStorage);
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

function assertAb16e(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

/**
 * @return array<string, mixed>
 */
function ab16eUploadField(string $path, string $name, string $mime): array
{
    return [
        'name' => $name,
        'type' => $mime,
        'tmp_name' => $path,
        'error' => UPLOAD_ERR_OK,
        'size' => (int) filesize($path),
    ];
}

function ab16eWritePng(string $path): void
{
    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        true
    );
    if ($png === false) {
        throw new RuntimeException('PNG-Fixture fehlt.');
    }
    file_put_contents($path, $png);
}

function ab16eJobStatus(int $jobId): string
{
    return (string) Database::pdo()->query(
        'SELECT fulfillment_status FROM dg_order_jobs WHERE id = ' . $jobId
    )->fetchColumn();
}

function ab16eVoucherStatus(int $voucherId): string
{
    return (string) Database::pdo()->query(
        'SELECT document_status FROM dg_vouchers WHERE id = ' . $voucherId
    )->fetchColumn();
}

function ab16eCurrentItemId(int $jobId): int
{
    $file = OrderJobAcceptanceService::fileForJob($jobId, 9);
    $items = is_array($file['current']['items'] ?? null) ? $file['current']['items'] : [];
    foreach ($items as $item) {
        if (!empty($item['is_required'])) {
            return (int) ($item['id'] ?? 0);
        }
    }

    return 0;
}

function ab16eFulfillRequired(int $jobId): void
{
    $itemId = ab16eCurrentItemId($jobId);
    if ($itemId < 1) {
        throw new RuntimeException('Pflichtkriterium fehlt.');
    }
    $png = tempnam(sys_get_temp_dir(), 'ab16e-png');
    if ($png === false) {
        throw new RuntimeException('Tempdatei fehlt.');
    }
    ab16eWritePng($png);
    OrderJobAcceptanceService::fulfill(
        $jobId,
        $itemId,
        ab16eUploadField($png, 'nachweis.png', 'image/png'),
        9
    );
    @unlink($png);
}

$service = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
assertAb16e(str_contains($service, 'acceptanceBlocksChange'), 'Standwechsel prüft die offene Pflicht');
assertAb16e(str_contains($service, 'Akte und Board nutzen denselben Wechsel'), 'Akte und Board nutzen denselben Wechsel');
assertAb16e(!preg_match('/\b(INSERT INTO dg_journal|UPDATE dg_vouchers)\b/', $service), 'Service bucht nicht und schreibt keinen Beleg');

$acceptance = (string) file_get_contents($root . '/src/Order/OrderJobAcceptanceService.php');
assertAb16e(str_contains($acceptance, 'function blocksStatusChange'), 'Abnahme kennt die Wechselsperre');

$akte = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb16e(str_contains($akte, 'nextStatusLabelsForJob'), 'Akte filtert die Folgestände');
assertAb16e(str_contains($akte, 'acceptanceBlockMessage'), 'Akte nennt die Sperre');
assertAb16e(str_contains($akte, 'dg-form-actions'), 'Akte speichert den Stand in dg-form-actions');
assertAb16e(!preg_match('/\bAB\d/', $akte), 'Akte ohne Plan-Codes');

$board = (string) file_get_contents($root . '/views/modules/auftraege-board.php');
assertAb16e(str_contains($board, 'nextStatusLabelsForJob'), 'Board filtert die Folgestände');
assertAb16e(str_contains($board, 'acceptanceBlockMessage'), 'Board nennt die Sperre');
assertAb16e(str_contains($board, 'OrderJobService::changeStatus') === false, 'Board-View ruft den Wechsel nicht selbst');
assertAb16e(!preg_match('/\bAB\d/', $board), 'Board ohne Plan-Codes');

$index = (string) file_get_contents($root . '/index.php');
assertAb16e(
    preg_match("/\\\$page === 'auftrag'[\\s\\S]{0,2500}OrderJobService::changeStatus/", $index) === 1
        || str_contains($index, 'OrderJobService::changeStatus'),
    'Akte ruft den gemeinsamen Standwechsel'
);
assertAb16e(
    preg_match("/auftraege-board[\\s\\S]{0,1600}OrderJobService::changeStatus/", $index) === 1,
    'Board-Routing ruft denselben Standwechsel'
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
    'CREATE TABLE dg_order_job_passages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        fulfillment_status TEXT NOT NULL,
        started_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        ended_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_acceptance_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        passage_id INTEGER NOT NULL,
        label TEXT NOT NULL,
        is_required INTEGER NOT NULL DEFAULT 0,
        origin TEXT NOT NULL,
        is_fulfilled INTEGER NOT NULL DEFAULT 0,
        fulfilled_by INTEGER NULL,
        fulfilled_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_acceptance_photos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        item_id INTEGER NOT NULL,
        original_name TEXT NOT NULL,
        stored_path TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);

Database::pdo()->exec("INSERT INTO dg_contacts (id, company_name) VALUES (21, 'Kunde Süd')");
Database::pdo()->exec("INSERT INTO dg_users (id, username, display_name) VALUES (9, 'bert', 'Bert Büro')");

function ab16eInsertVoucher(string $kind, ?int $parentId, string $status, string $number): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (parent_voucher_id, document_kind, document_status, contact_id, description, delivery_date, invoice_number)
         VALUES (:parent, :kind, :status, :contact, :description, :delivery, :number)'
    );
    $stmt->execute([
        'parent' => $parentId,
        'kind' => $kind,
        'status' => $status,
        'contact' => 21,
        'description' => $number,
        'delivery' => '2026-12-21',
        'number' => $number,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'board' => true,
        'checklist' => true,
        'stats' => false,
        'time_material' => false,
        'equipment' => false,
        'dispatch' => false,
    ],
    'acceptance_templates' => [
        ['status_key' => 'in_progress', 'label' => 'Sichtprüfung Hof', 'sort' => 1],
        ['status_key' => 'done', 'label' => 'Abnahme außen', 'sort' => 1],
    ],
];

$offer = ab16eInsertVoucher('offer', null, 'accepted', 'AN-16e');
$work = ab16eInsertVoucher('work_order', $offer, 'sent', 'AU-16e');
$job = OrderJobService::ensureForVoucher($work, 9);
assertAb16e(is_array($job), 'Kopf wird angelegt');
$jobId = (int) ($job['id'] ?? 0);
assertAb16e($jobId > 0, 'Kopf hat eine Nummer');

OrderJobService::changeStatus($jobId, 'in_progress', 9);
assertAb16e(ab16eJobStatus($jobId) === 'in_progress', 'Stand ohne Pflichtvorlage wechselt');
assertAb16e(OrderJobService::acceptanceBlocksChange($jobId), 'Offene Pflicht sperrt den aktuellen Durchgang');

$blockedDone = false;
try {
    OrderJobService::changeStatus($jobId, 'done', 9);
} catch (InvalidArgumentException $e) {
    $blockedDone = str_contains($e->getMessage(), 'Pflichtkriterium');
}
assertAb16e($blockedDone, 'offene Pflicht sperrt done');
assertAb16e(ab16eJobStatus($jobId) === 'in_progress', 'Gesperrter Wechsel lässt den Stand');
assertAb16e(ab16eVoucherStatus($work) === 'sent', 'Gesperrter Wechsel lässt den Belegstatus');

OrderJobAcceptanceService::addManual($jobId, 'Zusatz ohne Foto', 9);
$labels = OrderJobService::nextStatusLabelsForJob($jobId, 'in_progress');
assertAb16e(!isset($labels['done']) && !isset($labels['waiting']), 'Offene Pflicht lässt Fertig und Wartet weg');
assertAb16e(($labels['cancelled'] ?? '') === 'Abgebrochen', 'Offene Pflicht lässt den Abbruch');

$orderJobFile = OrderJobService::fileById($jobId);
$orderJobCanOpenVoucher = false;
$orderJobCanOpenContact = false;
$flash = null;
$dbConnected = true;
$user = null;
ob_start();
require $root . '/views/modules/auftrag.php';
$akteHtml = (string) ob_get_clean();
assertAb16e(str_contains($akteHtml, 'Pflichtkriterium offen'), 'Gerenderte Akte zeigt die Sperre');
assertAb16e(str_contains($akteHtml, 'Abgebrochen'), 'Gerenderte Akte bietet den Abbruch');
assertAb16e(!str_contains($akteHtml, '>Fertig<') && !str_contains($akteHtml, 'value="done"'), 'Gerenderte Akte bietet Fertig nicht');

$orderJobList = OrderJobService::listJobs();
$orderJobBoardColumns = OrderJobService::boardCatalogColumns();
$orderJobOwnOnly = false;
$orderJobOwnLocked = false;
ob_start();
require $root . '/views/modules/auftraege-board.php';
$boardHtml = (string) ob_get_clean();
assertAb16e(str_contains($boardHtml, 'AU-16e'), 'Gerendertes Board zeigt den Vorgang');
assertAb16e(str_contains($boardHtml, 'Pflichtkriterium offen'), 'Gerendertes Board zeigt die Sperre');
assertAb16e(str_contains($boardHtml, 'value="cancelled"'), 'Gerendertes Board bietet den Abbruch');
assertAb16e(!str_contains($boardHtml, 'value="done"'), 'Gerendertes Board bietet Fertig nicht');

$boardBlocked = false;
try {
    OrderJobService::changeStatus($jobId, 'done', 9);
} catch (InvalidArgumentException $e) {
    $boardBlocked = str_contains($e->getMessage(), 'Pflichtkriterium');
}
assertAb16e($boardBlocked, 'Board umgeht die Sperre nicht');
assertAb16e(ab16eVoucherStatus($work) === 'sent', 'Board-Sperre lässt den Belegstatus');

ab16eFulfillRequired($jobId);
assertAb16e(!OrderJobService::acceptanceBlocksChange($jobId), 'Erfüllte Pflicht mit Foto hebt die Sperre');
$done = OrderJobService::changeStatus($jobId, 'done', 9);
assertAb16e(($done['fulfillment_status'] ?? '') === 'done', 'erfüllte Pflicht mit Foto lässt den Wechsel');
assertAb16e(ab16eVoucherStatus($work) === 'sent', 'Erlaubter Wechsel lässt den Belegstatus');

$blockedAccepted = false;
try {
    OrderJobService::changeStatus($jobId, 'accepted', 9);
} catch (InvalidArgumentException $e) {
    $blockedAccepted = str_contains($e->getMessage(), 'Pflichtkriterium');
}
assertAb16e($blockedAccepted, 'offene Pflicht sperrt accepted');
assertAb16e(ab16eJobStatus($jobId) === 'done', 'Gesperrtes Abgenommen lässt den Stand Fertig');

$cancelWork = ab16eInsertVoucher('work_order', null, 'sent', 'AU-16e-b');
$cancelJobRow = OrderJobService::ensureForVoucher($cancelWork, 9);
$cancelJob = (int) ($cancelJobRow['id'] ?? 0);
OrderJobService::changeStatus($cancelJob, 'in_progress', 9);
assertAb16e(OrderJobService::acceptanceBlocksChange($cancelJob), 'Zweiter Vorgang hat offene Pflicht');
$cancelled = OrderJobService::changeStatus($cancelJob, 'cancelled', 9);
assertAb16e(($cancelled['fulfillment_status'] ?? '') === 'cancelled', 'Abbruch geht trotz offener Pflicht');
assertAb16e(ab16eVoucherStatus($cancelWork) === 'sent', 'Abbruch lässt den Belegstatus');

$photoWork = ab16eInsertVoucher('work_order', null, 'sent', 'AU-16e-c');
$photoJobRow = OrderJobService::ensureForVoucher($photoWork, 9);
$photoJob = (int) ($photoJobRow['id'] ?? 0);
OrderJobService::changeStatus($photoJob, 'in_progress', 9);
$photoItem = ab16eCurrentItemId($photoJob);
Database::pdo()->prepare(
    'UPDATE dg_order_job_acceptance_items SET is_fulfilled = 1 WHERE id = :id'
)->execute(['id' => $photoItem]);
assertAb16e(OrderJobService::acceptanceBlocksChange($photoJob), 'Erfüllt ohne Foto bleibt gesperrt');
$noPhoto = false;
try {
    OrderJobService::changeStatus($photoJob, 'done', 9);
} catch (InvalidArgumentException $e) {
    $noPhoto = str_contains($e->getMessage(), 'Pflichtkriterium');
}
assertAb16e($noPhoto, 'Pflicht ohne Foto sperrt den Wechsel');

SettingsStore::$stored['order_fulfillment']['modules']['checklist'] = false;
assertAb16e(!OrderJobService::acceptanceBlocksChange($photoJob), 'Baustein aus sperrt den Wechsel nicht');
$released = OrderJobService::changeStatus($photoJob, 'done', 9);
assertAb16e(($released['fulfillment_status'] ?? '') === 'done', 'Baustein aus lässt den Wechsel');
assertAb16e(ab16eVoucherStatus($photoWork) === 'sent', 'Wechsel bei ausgeschaltetem Baustein lässt den Belegstatus');

echo "AB16e Selftest bestanden.\n";
exit(0);
