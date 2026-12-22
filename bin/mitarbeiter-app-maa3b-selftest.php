<?php
declare(strict_types=1);

/**
 * MAA3b — Staff-API liest die Abnahme, hängt Fotos an und erfüllt nur mit Foto.
 * Ohne fremde Instanz-DB. Noch kein Standwechsel, noch keine App-Maske.
 *
 * Usage: php bin/mitarbeiter-app-maa3b-selftest.php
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
$tmpStorage = sys_get_temp_dir() . '/dg-maa3b-' . bin2hex(random_bytes(4));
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

function assertMaa3b(bool $ok, string $msg): void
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
function maa3bUploadField(string $path, string $name, string $mime): array
{
    return [
        'name' => $name,
        'type' => $mime,
        'tmp_name' => $path,
        'error' => UPLOAD_ERR_OK,
        'size' => (int) filesize($path),
    ];
}

function maa3bWritePng(string $path): void
{
    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        true
    );
    if (!is_string($png) || $png === '') {
        fwrite(STDERR, "FEHLER: PNG-Fixture fehlt\n");
        exit(1);
    }
    file_put_contents($path, $png);
}

$apiPath = $root . '/src/Mobile/MobileStaffApi.php';
$api = (string) file_get_contents($apiPath);
assertMaa3b(str_contains($api, "\$jobPath === 'acceptance'"), 'Abnahme hat einen eigenen Pfad');
assertMaa3b(str_contains($api, 'jobAcceptancePayload'), 'Staff-API liest die Kriterien');
assertMaa3b(str_contains($api, 'OrderJobAcceptanceService::attachPhoto'), 'Foto geht über den Abnahmedienst');
assertMaa3b(str_contains($api, 'OrderJobAcceptanceService::fulfill'), 'Erfüllung geht über den Abnahmedienst');
assertMaa3b(str_contains($api, 'OrderJobAcceptancePhotoStorage::findForJob'), 'Download prüft das Foto am Kopf');
assertMaa3b(str_contains($api, 'Die Abnahme ist ausgeschaltet.'), 'Checkliste aus lehnt die Route ab');
assertMaa3b(str_contains($api, "MobileApi::fail(404, 'Auftrag nicht gefunden.'"), 'fremder Kopf antwortet mit 404');
assertMaa3b(!str_contains($api, 'changeStatus'), 'noch kein Standwechsel');
assertMaa3b(!str_contains($api, 'addManual'), 'App legt kein Zusatzkriterium an');
assertMaa3b(!preg_match('/DELETE\s+FROM\s+dg_order_job_acceptance_photos/i', $api), 'App löscht kein Foto');
assertMaa3b(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $api), 'Staff-API ohne Tenant-Hardcode');

$service = (string) file_get_contents($root . '/src/Order/OrderJobAcceptanceService.php');
assertMaa3b(str_contains($service, 'Erfüllung braucht mindestens ein Foto.'), 'Erfüllung ohne Foto bleibt abgelehnt');
$storage = (string) file_get_contents($root . '/src/Order/OrderJobAcceptancePhotoStorage.php');
assertMaa3b(str_contains($storage, 'Erlaubt: JPEG, PNG, WebP.'), 'fremder Dateityp bleibt abgelehnt');
assertMaa3b(str_contains($storage, 'Mehrere Aufrufe hängen an'), 'Fotoablage hängt nur an');

$plan = (string) file_get_contents($root . '/docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md');
assertMaa3b(preg_match('/\|\s*MAA3b\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA3b ab');
assertMaa3b(str_contains($plan, 'Nächste Mini-ID: **MAA3c**'), 'Plan nennt MAA3c als nächsten Schritt');

$app = (string) file_get_contents($root . '/apps/mitarbeiter/lib/jobs_tab.dart');
assertMaa3b(!str_contains($app, 'acceptance/photo') && !str_contains($app, 'acceptance/fulfill'), 'App schreibt die Abnahme in diesem Schritt noch nicht');
assertMaa3b(!str_contains($app, 'image_picker'), 'App wählt in diesem Schritt noch kein Foto');

require $root . '/src/Settings/OrderFulfillmentSettings.php';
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
    "INSERT INTO dg_vouchers (id, contact_id, document_status, description, invoice_number) VALUES
        (100, 10, 'confirmed', 'Kopf Nord', 'AB-100'),
        (101, 10, 'confirmed', 'Kopf Fremd', 'AB-101'),
        (102, 10, 'confirmed', 'Kopf geloest', 'AB-102'),
        (103, 10, 'confirmed', 'Kopf fertig', 'AB-103')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, title) VALUES
        (20, 100, 10, 'in_progress', 'Eigener offener Kopf'),
        (21, 101, 10, 'in_progress', 'Fremder Kopf'),
        (22, 102, 10, 'in_progress', 'Geloester Kopf'),
        (23, 103, 10, 'closed', 'Abgeschlossener Kopf')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_assignees (job_id, contact_id, released_at) VALUES
        (20, 1, NULL),
        (21, 2, NULL),
        (22, 1, '2026-12-22 10:00:00'),
        (23, 1, NULL)"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_passages (id, job_id, fulfillment_status, ended_at) VALUES
        (8, 21, 'in_progress', NULL)"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_acceptance_items (id, passage_id, label, is_required, is_fulfilled) VALUES
        (80, 8, 'Fremdes Kriterium', 1, 0)"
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
SettingsStore::$values['order_fulfillment'] = $modulesOn;

$beforeStatus = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 100')->fetchColumn();
$beforeJob = (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 20')->fetchColumn();

assertMaa3b(MobileStaffApi::jobAcceptancePayload(1, 21) === null, 'fremder Kopf bleibt verborgen');
assertMaa3b(MobileStaffApi::jobAcceptancePayload(1, 22) === null, 'gelöster Kopf bleibt verborgen');
assertMaa3b(MobileStaffApi::jobAcceptancePayload(2, 20) === null, 'anderer Kontakt sieht den fremden Kopf nicht');

$pngSeed = tempnam(sys_get_temp_dir(), 'maa3b-seed');
assertMaa3b($pngSeed !== false, 'Tempdatei für die Absage');
maa3bWritePng($pngSeed);
assertMaa3b(
    MobileStaffApi::attachStaffAcceptancePhoto(1, 21, 80, maa3bUploadField($pngSeed, 'fremd.png', 'image/png')) === null,
    'fremder Kopf nimmt kein Foto'
);
assertMaa3b(
    MobileStaffApi::fulfillStaffAcceptance(1, 21, 80, []) === null,
    'fremder Kopf wird bei der Erfüllung abgelehnt'
);
@unlink($pngSeed);
assertMaa3b(
    (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_acceptance_photos')->fetchColumn() === 0,
    'abgelehnter fremder Kopf speichert kein Foto'
);

$read = MobileStaffApi::jobAcceptancePayload(1, 20);
assertMaa3b(is_array($read), 'eigener Kopf liefert die Abnahme');
$items = $read['items'] ?? null;
assertMaa3b(is_array($items) && count($items) === 1, 'Kriterien des aktuellen Durchgangs');
assertMaa3b(($items[0]['label'] ?? '') === 'Foto der Anlage', 'Pflicht aus der Vorlage');
assertMaa3b(($items[0]['is_required'] ?? false) === true, 'Pflicht ist markiert');
assertMaa3b(($items[0]['is_fulfilled'] ?? true) === false, 'Kriterium startet offen');
$itemId = (int) ($items[0]['id'] ?? 0);
assertMaa3b($itemId > 0, 'Kriterium hat eine Nummer');
$readJson = json_encode($read, JSON_UNESCAPED_UNICODE);
assertMaa3b(is_string($readJson) && !str_contains($readJson, 'order-jobs/'), 'Lesen nennt keinen Ablagepfad');

$withoutPhoto = false;
try {
    MobileStaffApi::fulfillStaffAcceptance(1, 20, $itemId, []);
} catch (InvalidArgumentException $e) {
    $withoutPhoto = str_contains($e->getMessage(), 'Foto');
}
assertMaa3b($withoutPhoto, 'Erfüllung ohne Foto wird abgelehnt');
assertMaa3b(
    (int) Database::pdo()->query('SELECT is_fulfilled FROM dg_order_job_acceptance_items WHERE id = ' . $itemId)->fetchColumn() === 0,
    'abgelehnte Erfüllung lässt das Kriterium offen'
);

$badPdf = tempnam(sys_get_temp_dir(), 'maa3b-pdf');
assertMaa3b($badPdf !== false, 'Tempdatei für PDF');
file_put_contents($badPdf, '%PDF-1.4 fake');
$badType = false;
try {
    MobileStaffApi::attachStaffAcceptancePhoto(
        1,
        20,
        $itemId,
        maa3bUploadField($badPdf, 'plan.pdf', 'application/pdf')
    );
} catch (InvalidArgumentException $e) {
    $badType = str_contains($e->getMessage(), 'Dateityp') || str_contains($e->getMessage(), 'Erlaubt');
}
@unlink($badPdf);
assertMaa3b($badType, 'fremder Dateityp wird abgelehnt');
assertMaa3b(
    (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_acceptance_photos WHERE item_id = ' . $itemId)->fetchColumn() === 0,
    'fremder Dateityp speichert kein Foto'
);

$png1 = tempnam(sys_get_temp_dir(), 'maa3b-png1');
assertMaa3b($png1 !== false, 'Tempdatei für erstes Foto');
maa3bWritePng($png1);
$afterFirst = MobileStaffApi::attachStaffAcceptancePhoto(
    1,
    20,
    $itemId,
    maa3bUploadField($png1, 'nachweis.png', 'image/png')
);
@unlink($png1);
assertMaa3b(is_array($afterFirst), 'erstes Foto wird angehängt');
$firstItems = $afterFirst['items'] ?? [];
assertMaa3b((int) ($firstItems[0]['photo_count'] ?? 0) === 1, 'erstes Foto zählt');
$firstPhotoId = (int) ($firstItems[0]['photos'][0]['id'] ?? 0);
assertMaa3b($firstPhotoId > 0, 'erstes Foto hat eine Nummer');
assertMaa3b(($firstItems[0]['photos'][0]['original_name'] ?? '') === 'nachweis.png', 'erstes Foto nennt den Dateinamen');
$firstStored = OrderJobAcceptancePhotoStorage::listForItem($itemId);
assertMaa3b(count($firstStored) === 1, 'Fotoablage kennt das erste Foto');
$firstPath = OrderJobAcceptancePhotoStorage::absolutePath($firstStored[0]);
assertMaa3b(is_file($firstPath), 'erstes Foto liegt am Kopf');
$photoUser = Database::pdo()->query(
    'SELECT created_by FROM dg_order_job_acceptance_photos WHERE id = ' . $firstPhotoId
)->fetchColumn();
assertMaa3b($photoUser === null || (int) $photoUser === 0, 'Foto der App setzt keinen CRM-Benutzer');

$png2 = tempnam(sys_get_temp_dir(), 'maa3b-png2');
assertMaa3b($png2 !== false, 'Tempdatei für zweites Foto');
maa3bWritePng($png2);
$afterSecond = MobileStaffApi::attachStaffAcceptancePhoto(
    1,
    20,
    $itemId,
    maa3bUploadField($png2, 'nachweis-2.png', 'image/png')
);
@unlink($png2);
$secondItems = is_array($afterSecond) ? ($afterSecond['items'] ?? []) : [];
assertMaa3b((int) ($secondItems[0]['photo_count'] ?? 0) === 2, 'zweites Foto löscht das erste nicht');
assertMaa3b(is_file($firstPath), 'erstes Foto bleibt physisch erhalten');
assertMaa3b(
    (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_acceptance_photos WHERE item_id = ' . $itemId)->fetchColumn() === 2,
    'beide Fotos bleiben gespeichert'
);

$fulfilled = MobileStaffApi::fulfillStaffAcceptance(1, 20, $itemId, []);
$fulfilledItems = is_array($fulfilled) ? ($fulfilled['items'] ?? []) : [];
assertMaa3b(($fulfilledItems[0]['is_fulfilled'] ?? false) === true, 'Erfüllung mit vorhandenem Foto speichert den Stand');
assertMaa3b((int) ($fulfilledItems[0]['photo_count'] ?? 0) === 2, 'Erfüllung behält beide Fotos');

$ownPhoto = MobileStaffApi::staffAcceptancePhoto(1, 20, $firstPhotoId);
assertMaa3b(is_array($ownPhoto) && (int) ($ownPhoto['id'] ?? 0) === $firstPhotoId, 'eigenes Foto ist lesbar');
assertMaa3b(!array_key_exists('stored_path', $ownPhoto), 'Fotoantwort ohne Ablagepfad');
assertMaa3b(MobileStaffApi::staffAcceptancePhoto(2, 20, $firstPhotoId) === null, 'fremder Kontakt lädt das Foto nicht');
assertMaa3b(MobileStaffApi::staffAcceptancePhoto(1, 21, $firstPhotoId) === null, 'Foto am fremden Kopf wird abgelehnt');

$closedWrite = false;
try {
    MobileStaffApi::fulfillStaffAcceptance(1, 23, 1, []);
} catch (InvalidArgumentException $e) {
    $closedWrite = str_contains($e->getMessage(), 'nicht mehr geändert');
}
assertMaa3b($closedWrite, 'abgeschlossener Kopf ändert die Abnahme nicht');

$file = MobileStaffApi::jobFilePayload(1, 20);
$fileAcceptance = is_array($file) ? ($file['acceptance']['items'][0] ?? null) : null;
assertMaa3b(is_array($fileAcceptance) && ($fileAcceptance['is_fulfilled'] ?? false) === true, 'Akte liest die Erfüllung');
assertMaa3b((int) ($fileAcceptance['photo_count'] ?? 0) === 2, 'Akte liest beide Fotos');
$fileJson = json_encode($file, JSON_UNESCAPED_UNICODE);
assertMaa3b(is_string($fileJson) && !str_contains($fileJson, 'order-jobs/'), 'Akte nennt keinen Ablagepfad');

assertMaa3b(
    (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 100')->fetchColumn() === $beforeStatus,
    'Belegstatus bleibt'
);
assertMaa3b(
    (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 20')->fetchColumn() === $beforeJob,
    'Bearbeitungsstand bleibt'
);

SettingsStore::$values['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'checklist' => false,
    ],
];
$checklistOff = false;
try {
    MobileStaffApi::jobAcceptancePayload(1, 20);
} catch (InvalidArgumentException $e) {
    $checklistOff = $e->getMessage() === 'Die Abnahme ist ausgeschaltet.';
}
assertMaa3b($checklistOff, 'Checkliste aus lehnt das Lesen ab');
$checklistOffWrite = false;
try {
    MobileStaffApi::attachStaffAcceptancePhoto(1, 20, $itemId, []);
} catch (InvalidArgumentException $e) {
    $checklistOffWrite = $e->getMessage() === 'Die Abnahme ist ausgeschaltet.';
}
assertMaa3b($checklistOffWrite, 'Checkliste aus lehnt das Foto ab');

SettingsStore::$values['order_fulfillment'] = ['enabled' => false];
assertMaa3b(MobileStaffApi::jobAcceptancePayload(1, 20) === null, 'Hauptswitch aus liefert keine Abnahme');

echo "MAA3b Selftest bestanden.\n";
