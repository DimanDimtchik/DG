<?php
declare(strict_types=1);

/**
 * MAA3c — Staff-API setzt den Bearbeitungsstand am eigenen offenen Auftrag.
 * Derselbe Wechsel wie die CRM-Akte. Abschluss und Abbruch bleiben im Büro.
 * Ohne fremde Instanz-DB. Noch keine App-Maske.
 *
 * Usage: php bin/mitarbeiter-app-maa3c-selftest.php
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
    public static array $values = [];

    public static function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, self::$values) ? self::$values[$key] : $default;
    }
}

$root = dirname(__DIR__);
$tmpStorage = sys_get_temp_dir() . '/dg-maa3c-' . bin2hex(random_bytes(4));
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
if (!defined('DG_STORAGE')) {
    define('DG_STORAGE', $tmpStorage);
}

function assertMaa3c(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

/**
 * @return array<string, mixed>|null
 */
function maa3cLastStatusEvent(int $jobId): ?array
{
    $stmt = Database::pdo()->prepare(
        "SELECT kind, from_value, to_value, note, created_by, created_by_contact_id
         FROM dg_order_job_events
         WHERE job_id = :job AND kind = 'status'
         ORDER BY id DESC
         LIMIT 1"
    );
    $stmt->execute(['job' => $jobId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : null;
}

function maa3cStatusEventCount(int $jobId): int
{
    $stmt = Database::pdo()->prepare(
        "SELECT COUNT(*) FROM dg_order_job_events WHERE job_id = :job AND kind = 'status'"
    );
    $stmt->execute(['job' => $jobId]);

    return (int) $stmt->fetchColumn();
}

$apiPath = $root . '/src/Mobile/MobileStaffApi.php';
$api = (string) file_get_contents($apiPath);
assertMaa3c(str_contains($api, "\$jobPath === 'status'"), 'Standwechsel hat einen eigenen Pfad');
assertMaa3c(str_contains($api, 'changeStaffJobStatus'), 'Staff-API wechselt den Stand');
assertMaa3c(str_contains($api, 'OrderJobService::changeStatus'), 'Wechsel ruft denselben Dienst wie die Akte');
assertMaa3c(str_contains($api, 'OrderJobService::isCloseOrCancelStatus'), 'Abschluss und Abbruch werden an der Rolle erkannt');
assertMaa3c(str_contains($api, 'Abschluss und Abbruch bleiben im Büro.'), 'Abschluss und Abbruch werden abgelehnt');
assertMaa3c(str_contains($api, "MobileApi::fail(404, 'Auftrag nicht gefunden.'"), 'fremder Kopf antwortet mit 404');
assertMaa3c(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $api), 'Staff-API ohne Tenant-Hardcode');
assertMaa3c(!preg_match('/\b(unit_price|gross_amount|labor_rate|signed_net)\b/', $api), 'Staff-API liest keine Betragsspalten');

$service = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
assertMaa3c(str_contains($service, 'function changeStatus('), 'Auftragdienst kennt den Standwechsel');
assertMaa3c(str_contains($service, 'created_by_contact_id'), 'Standwechsel kann den Kontakt schreiben');
assertMaa3c(str_contains($service, 'acceptanceBlocksChange'), 'offene Pflicht bleibt die Sperre der Akte');
assertMaa3c(str_contains($service, 'function isCloseOrCancelStatus('), 'Auftragdienst kennt Abschluss und Abbruch');

$plan = (string) file_get_contents($root . '/docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md');
assertMaa3c(preg_match('/\|\s*MAA3c\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA3c ab');
assertMaa3c(preg_match('/\|\s*MAA3d\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt die Ausführung in der App ab');

$app = (string) file_get_contents($root . '/apps/mitarbeiter/lib/jobs_tab.dart');
assertMaa3c(str_contains($app, '/status'), 'App setzt den nächsten Stand');
assertMaa3c(!str_contains($app, 'Abschließen') && !str_contains($app, 'Abbrechen'), 'App bietet Abschluss und Abbruch nicht an');

require $root . '/src/Settings/OrderFulfillmentSettings.php';
require $root . '/src/Accounting/VoucherDocumentKind.php';
require $root . '/src/Accounting/VoucherDocumentStatus.php';
require $root . '/src/Order/OrderJobRepository.php';
require $root . '/src/Order/OrderJobService.php';
require $root . '/src/Order/OrderJobAcceptanceService.php';
require $root . '/src/Order/OrderJobAcceptancePhotoStorage.php';
require $root . '/src/Mobile/MobileStaffApi.php';

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

Database::pdo()->exec(
    'CREATE TABLE dg_vouchers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        parent_voucher_id INTEGER NULL,
        document_kind TEXT NOT NULL DEFAULT \'\',
        document_status TEXT NOT NULL DEFAULT \'draft\',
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
        display_name TEXT NOT NULL DEFAULT \'\',
        username TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_jobs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        root_voucher_id INTEGER NOT NULL,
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
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        kind TEXT NOT NULL,
        from_value TEXT NOT NULL DEFAULT \'\',
        to_value TEXT NOT NULL DEFAULT \'\',
        note TEXT NOT NULL DEFAULT \'\',
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL,
        created_by_contact_id INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_voucher_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        voucher_id INTEGER NOT NULL,
        line_no INTEGER NOT NULL DEFAULT 1,
        article_number TEXT NOT NULL DEFAULT \'\',
        title TEXT NOT NULL DEFAULT \'\',
        unit TEXT NOT NULL DEFAULT \'Stück\',
        quantity TEXT NOT NULL DEFAULT \'1\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_assignees (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        contact_id INTEGER NOT NULL,
        assigned_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        released_at TEXT NULL,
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
        origin TEXT NOT NULL DEFAULT \'template\',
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
        original_name TEXT NOT NULL DEFAULT \'\',
        stored_path TEXT NOT NULL DEFAULT \'\',
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);

Database::pdo()->exec("INSERT INTO dg_users (id, display_name, username) VALUES (1, 'Büro Beispiel', 'buero')");
Database::pdo()->exec(
    "INSERT INTO dg_contacts (id, display_name) VALUES
        (1, 'Anna Beispiel'),
        (2, 'Bernd Beispiel'),
        (10, 'Kunde Nord')"
);
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, contact_id, document_kind, document_status, description, invoice_number) VALUES
        (100, 10, 'work_order', 'confirmed', 'Kopf Nord', 'AB-100'),
        (101, 10, 'work_order', 'confirmed', 'Kopf Fremd', 'AB-101'),
        (102, 10, 'work_order', 'confirmed', 'Kopf geloest', 'AB-102'),
        (103, 10, 'work_order', 'confirmed', 'Kopf fertig', 'AB-103'),
        (104, 10, 'work_order', 'confirmed', 'Kopf Pflicht', 'AB-104'),
        (105, 10, 'work_order', 'confirmed', 'Kopf Akte', 'AB-105'),
        (106, 10, 'work_order', 'confirmed', 'Kopf Abschluss', 'AB-106')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, title) VALUES
        (20, 100, 10, 'in_progress', 'Eigener offener Kopf'),
        (21, 101, 10, 'in_progress', 'Fremder Kopf'),
        (22, 102, 10, 'in_progress', 'Geloester Kopf'),
        (23, 103, 10, 'closed', 'Abgeschlossener Kopf'),
        (24, 104, 10, 'in_progress', 'Kopf mit Pflicht'),
        (25, 105, 10, 'in_progress', 'Kopf der Akte'),
        (26, 106, 10, 'done', 'Kopf vor dem Abschluss')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_assignees (job_id, contact_id, released_at) VALUES
        (20, 1, NULL),
        (21, 2, NULL),
        (22, 1, '2026-12-22 10:00:00'),
        (23, 1, NULL),
        (24, 1, NULL),
        (25, 1, NULL),
        (26, 1, NULL)"
);

$modulesOn = [
    'enabled' => true,
    'modules' => [
        'dispatch' => false,
        'time_material' => false,
        'equipment' => false,
        'checklist' => true,
    ],
    'acceptance_templates' => [
        ['status_key' => 'in_progress', 'label' => 'Foto der Anlage', 'sort' => 1],
    ],
];
SettingsStore::$values['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'dispatch' => false,
        'time_material' => false,
        'equipment' => false,
        'checklist' => false,
    ],
];

$beforeStatus = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 100')->fetchColumn();

assertMaa3c(MobileStaffApi::changeStaffJobStatus(1, 21, 'waiting') === null, 'fremder Kopf bleibt verborgen');
assertMaa3c(MobileStaffApi::changeStaffJobStatus(1, 22, 'waiting') === null, 'gelöster Kopf bleibt verborgen');
assertMaa3c(MobileStaffApi::changeStaffJobStatus(2, 20, 'waiting') === null, 'anderer Kontakt wechselt den fremden Kopf nicht');
assertMaa3c(
    (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 21')->fetchColumn() === 'in_progress',
    'fremder Kopf behält den Stand'
);
assertMaa3c(maa3cStatusEventCount(21) === 0, 'fremder Kopf schreibt kein Ereignis');

$changed = MobileStaffApi::changeStaffJobStatus(1, 20, 'waiting');
assertMaa3c(is_array($changed), 'erlaubter Wechsel liefert die Akte');
assertMaa3c(($changed['status'] ?? '') === 'waiting', 'Akte zeigt den neuen Stand');
$nextKeys = [];
foreach (($changed['next_statuses'] ?? []) as $nextRow) {
    if (is_array($nextRow)) {
        $nextKeys[] = strtolower(trim((string) ($nextRow['key'] ?? '')));
    }
}
assertMaa3c($nextKeys !== [], 'Akte nennt die Folgestände');
assertMaa3c(!in_array('closed', $nextKeys, true) && !in_array('cancelled', $nextKeys, true), 'Folgestände ohne Abschluss und ohne Abbruch');
assertMaa3c(($changed['status_label'] ?? '') === 'Wartet', 'Akte zeigt die Bezeichnung');
assertMaa3c(
    (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 20')->fetchColumn() === 'waiting',
    'Kopf speichert den neuen Stand'
);
assertMaa3c(
    (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 100')->fetchColumn() === $beforeStatus,
    'Belegstatus bleibt'
);
$staffEvent = maa3cLastStatusEvent(20);
assertMaa3c(is_array($staffEvent), 'erlaubter Wechsel schreibt ein Ereignis');
assertMaa3c(($staffEvent['kind'] ?? '') === 'status', 'Ereignis ist ein Standwechsel');
assertMaa3c(($staffEvent['from_value'] ?? '') === 'in_progress', 'Ereignis nennt den bisherigen Stand');
assertMaa3c(($staffEvent['to_value'] ?? '') === 'waiting', 'Ereignis nennt den neuen Stand');
assertMaa3c((int) ($staffEvent['created_by_contact_id'] ?? 0) === 1, 'Ereignis nennt den Kontakt');
assertMaa3c(($staffEvent['created_by'] ?? null) === null || (int) $staffEvent['created_by'] === 0, 'App setzt keinen CRM-Benutzer');

$office = OrderJobService::changeStatus(25, 'waiting', 1);
assertMaa3c(($office['fulfillment_status'] ?? '') === 'waiting', 'Akte setzt denselben Folgestand');
$officeEvent = maa3cLastStatusEvent(25);
assertMaa3c(is_array($officeEvent), 'Akte schreibt ein Ereignis');
assertMaa3c(($officeEvent['kind'] ?? '') === ($staffEvent['kind'] ?? ''), 'App und Akte schreiben dieselbe Ereignisart');
assertMaa3c(($officeEvent['from_value'] ?? '') === ($staffEvent['from_value'] ?? ''), 'App und Akte nennen denselben bisherigen Stand');
assertMaa3c(($officeEvent['to_value'] ?? '') === ($staffEvent['to_value'] ?? ''), 'App und Akte nennen denselben neuen Stand');
$history = OrderJobService::historyForJob(20);
$statusHistory = array_values(array_filter(
    $history,
    static fn (array $row): bool => ($row['kind'] ?? '') === 'status'
));
assertMaa3c(count($statusHistory) === 1, 'Historie zeigt den Standwechsel');
assertMaa3c(($statusHistory[0]['from_label'] ?? '') === 'In Arbeit', 'Historie zeigt den bisherigen Stand');
assertMaa3c(($statusHistory[0]['to_label'] ?? '') === 'Wartet', 'Historie zeigt den neuen Stand');
assertMaa3c(($statusHistory[0]['actor'] ?? '') === 'Anna Beispiel', 'Historie zeigt den Kontakt');

$changedJson = json_encode($changed, JSON_UNESCAPED_UNICODE);
assertMaa3c(
    is_string($changedJson) && !preg_match(
        '/"(amount|unit_price|unit_price_gross|gross_amount|price|margin|labor_rate|signed_net|netto|brutto|snapshot|tax_rate)"\s*:/i',
        $changedJson
    ),
    'Antwort ohne Betrag'
);
assertMaa3c(is_string($changedJson) && !str_contains($changedJson, '"chain"'), 'Antwort ohne Belegkette');

$closeRejected = false;
try {
    MobileStaffApi::changeStaffJobStatus(1, 26, 'closed');
} catch (InvalidArgumentException $e) {
    $closeRejected = $e->getMessage() === 'Abschluss und Abbruch bleiben im Büro.';
}
assertMaa3c($closeRejected, 'Abschluss aus der App wird abgelehnt');
assertMaa3c(
    (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 26')->fetchColumn() === 'done',
    'abgelehnter Abschluss lässt den Stand'
);
assertMaa3c(maa3cStatusEventCount(26) === 0, 'abgelehnter Abschluss schreibt kein Ereignis');
assertMaa3c(OrderJobService::canTransition('done', 'closed'), 'CRM darf denselben Abschluss setzen');

$cancelRejected = false;
try {
    MobileStaffApi::changeStaffJobStatus(1, 26, 'cancelled');
} catch (InvalidArgumentException $e) {
    $cancelRejected = $e->getMessage() === 'Abschluss und Abbruch bleiben im Büro.';
}
assertMaa3c($cancelRejected, 'Abbruch aus der App wird abgelehnt');
assertMaa3c(
    (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 26')->fetchColumn() === 'done',
    'abgelehnter Abbruch lässt den Stand'
);
assertMaa3c(OrderJobService::canTransition('done', 'cancelled'), 'CRM darf denselben Abbruch setzen');

$closedWrite = false;
try {
    MobileStaffApi::changeStaffJobStatus(1, 23, 'waiting');
} catch (InvalidArgumentException $e) {
    $closedWrite = str_contains($e->getMessage(), 'nicht mehr geändert');
}
assertMaa3c($closedWrite, 'abgeschlossener Kopf wechselt den Stand nicht');

SettingsStore::$values['order_fulfillment'] = $modulesOn;
$blockedFile = MobileStaffApi::jobFilePayload(1, 24);
assertMaa3c(is_array($blockedFile) && ($blockedFile['status_change_blocked'] ?? false) === true, 'offene Pflicht markiert den Wechsel als gesperrt');
assertMaa3c(
    ($blockedFile['status_change_block_reason'] ?? '') === OrderJobService::acceptanceBlockMessage(),
    'gesperrte Akte nennt den Grund'
);
$blockedNext = [];
foreach (($blockedFile['next_statuses'] ?? []) as $nextRow) {
    if (is_array($nextRow)) {
        $blockedNext[] = strtolower(trim((string) ($nextRow['key'] ?? '')));
    }
}
assertMaa3c($blockedNext !== [], 'gesperrte Akte zeigt weiter die Folgestände');
assertMaa3c(!in_array('cancelled', $blockedNext, true), 'gesperrte Akte bietet den Abbruch nicht an');
$blocked = false;
try {
    MobileStaffApi::changeStaffJobStatus(1, 24, 'waiting');
} catch (InvalidArgumentException $e) {
    $blocked = $e->getMessage() === OrderJobService::acceptanceBlockMessage();
}
assertMaa3c($blocked, 'offene Pflicht sperrt den Wechsel');
assertMaa3c(
    (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 24')->fetchColumn() === 'in_progress',
    'gesperrter Wechsel lässt den Stand'
);
assertMaa3c(maa3cStatusEventCount(24) === 0, 'gesperrter Wechsel schreibt kein Ereignis');
assertMaa3c(
    (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 104')->fetchColumn() === 'confirmed',
    'gesperrter Wechsel lässt den Belegstatus'
);

$cancelDespiteOpenDuty = false;
try {
    MobileStaffApi::changeStaffJobStatus(1, 24, 'cancelled');
} catch (InvalidArgumentException $e) {
    $cancelDespiteOpenDuty = $e->getMessage() === 'Abschluss und Abbruch bleiben im Büro.';
}
assertMaa3c($cancelDespiteOpenDuty, 'offene Pflicht öffnet den Abbruch in der App nicht');

SettingsStore::$values['order_fulfillment'] = ['enabled' => false];
assertMaa3c(MobileStaffApi::changeStaffJobStatus(1, 20, 'in_progress') === null, 'Hauptswitch aus liefert keinen Wechsel');

echo "MAA3c Selftest bestanden.\n";
