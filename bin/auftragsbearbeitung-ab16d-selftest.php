<?php
declare(strict_types=1);

/**
 * AB16d — Fotonachweis und Erfüllung. Ohne fremde Instanz-DB.
 * Erfüllung ohne Foto wird abgelehnt. Fremder Dateityp wird abgelehnt.
 * Zweites Foto löscht das erste nicht. Noch keine Wechselsperre.
 *
 * Usage: php bin/auftragsbearbeitung-ab16d-selftest.php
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
$tmpStorage = sys_get_temp_dir() . '/dg-ab16d-' . bin2hex(random_bytes(4));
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

function assertAb16d(bool $ok, string $msg): void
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
function ab16dUploadField(string $path, string $name, string $mime): array
{
    return [
        'name' => $name,
        'type' => $mime,
        'tmp_name' => $path,
        'error' => UPLOAD_ERR_OK,
        'size' => (int) filesize($path),
    ];
}

function ab16dWritePng(string $path): void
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

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertAb16d(str_contains($autoload, 'OrderJobAcceptancePhotoStorage'), 'Autoload kennt die Fotoablage');
assertAb16d(is_file($root . '/src/Order/OrderJobAcceptancePhotoStorage.php'), 'Fotoablage ist vorhanden');

$storage = (string) file_get_contents($root . '/src/Order/OrderJobAcceptancePhotoStorage.php');
assertAb16d(str_contains($storage, 'MAX_BYTES = 26_214_400'), 'Fotoablage begrenzt auf 25 MB');
assertAb16d(str_contains($storage, 'image/webp'), 'Fotoablage erlaubt WebP');
assertAb16d(str_contains($storage, 'order-jobs/'), 'Fotoablage liegt am Kopf');
assertAb16d(!str_contains($storage, 'VoucherFileStorage'), 'Fotoablage nutzt nicht die Belegablage');
assertAb16d(!preg_match('/\bfunction\s+delete\b/', $storage), 'Fotoablage hat kein Löschen');

$service = (string) file_get_contents($root . '/src/Order/OrderJobAcceptanceService.php');
assertAb16d(str_contains($service, 'function fulfill'), 'Dienst erfüllt ein Kriterium');
assertAb16d(str_contains($service, 'function attachPhoto'), 'Dienst hängt ein weiteres Foto an');
assertAb16d(str_contains($service, 'Erfüllung braucht mindestens ein Foto'), 'Dienst verlangt Foto zur Erfüllung');
assertAb16d(!preg_match('/\bDELETE\s+FROM\b/i', $service), 'Dienst löscht kein Kriterium');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb16d(str_contains($view, 'type="file"'), 'Akte lädt ein Foto');
assertAb16d(str_contains($view, 'name="acceptance_photo"'), 'Akte hat den Fotonachweis');
assertAb16d(str_contains($view, 'order_job_acceptance_fulfill'), 'Akte erfüllt mit Foto');
assertAb16d(str_contains($view, 'order_job_acceptance_photo_save'), 'Akte hängt weiteres Foto an');
assertAb16d(str_contains($view, 'download_acceptance_photo'), 'Akte bietet Foto-Download');
assertAb16d(str_contains($view, 'enctype="multipart/form-data"'), 'Fotoformular ist multipart');
assertAb16d(str_contains($view, 'dg-form-actions'), 'Speichern steht in dg-form-actions');
assertAb16d(!str_contains($view, 'order_job_acceptance_delete'), 'Akte löscht kein Foto');
assertAb16d(!preg_match('/\bAB\d/', $view), 'Akte ohne Plan-Codes');

$index = (string) file_get_contents($root . '/index.php');
assertAb16d(str_contains($index, 'order_job_acceptance_fulfill'), 'Routing erfüllt das Kriterium');
assertAb16d(str_contains($index, 'order_job_acceptance_photo_save'), 'Routing speichert ein Foto');
assertAb16d(str_contains($index, 'download_acceptance_photo'), 'Routing liefert den Download');
assertAb16d(str_contains($index, 'OrderJobAcceptancePhotoStorage::sendDownload'), 'Routing nutzt die Fotoablage');
assertAb16d(str_contains($index, 'OrderJobAcceptanceService::fulfill'), 'Routing ruft die Erfüllung');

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

function ab16dInsertVoucher(string $kind, ?int $parentId, string $status, string $number): int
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
        'checklist' => true,
        'stats' => false,
        'time_material' => false,
        'equipment' => false,
        'dispatch' => false,
    ],
    'acceptance_templates' => [
        ['status_key' => 'new', 'label' => 'Sichtprüfung Hof', 'sort' => 1],
    ],
];

$offer = ab16dInsertVoucher('offer', null, 'accepted', 'AN-16d');
$work = ab16dInsertVoucher('work_order', $offer, 'sent', 'AU-16d');
$job = OrderJobService::ensureForVoucher($work, 9);
assertAb16d(is_array($job), 'Kopf wird angelegt');
$jobId = (int) ($job['id'] ?? 0);
assertAb16d($jobId > 0, 'Kopf hat eine Nummer');

$file = OrderJobAcceptanceService::fileForJob($jobId, 9);
$items = is_array($file['current']['items'] ?? null) ? $file['current']['items'] : [];
assertAb16d(count($items) === 1, 'Pflichtkriterium ist vorhanden');
$itemId = (int) ($items[0]['id'] ?? 0);
assertAb16d($itemId > 0, 'Kriterium hat eine Nummer');
assertAb16d(empty($items[0]['is_fulfilled']), 'Kriterium startet offen');

$withoutPhoto = false;
try {
    OrderJobAcceptanceService::fulfill($jobId, $itemId, [], 9);
} catch (InvalidArgumentException $e) {
    $withoutPhoto = str_contains($e->getMessage(), 'Foto');
}
assertAb16d($withoutPhoto, 'Erfüllung ohne Foto wird abgelehnt');

$badPdf = tempnam(sys_get_temp_dir(), 'ab16d-pdf');
assertAb16d($badPdf !== false, 'Tempdatei für PDF');
file_put_contents($badPdf, '%PDF-1.4 fake');
$badType = false;
try {
    OrderJobAcceptanceService::fulfill(
        $jobId,
        $itemId,
        ab16dUploadField($badPdf, 'plan.pdf', 'application/pdf'),
        9
    );
} catch (InvalidArgumentException $e) {
    $badType = str_contains($e->getMessage(), 'Dateityp') || str_contains($e->getMessage(), 'Erlaubt');
}
@unlink($badPdf);
assertAb16d($badType, 'fremder Dateityp wird abgelehnt');

$png1 = tempnam(sys_get_temp_dir(), 'ab16d-png1');
assertAb16d($png1 !== false, 'Tempdatei für erstes Foto');
ab16dWritePng($png1);
$fulfilled = OrderJobAcceptanceService::fulfill(
    $jobId,
    $itemId,
    ab16dUploadField($png1, 'nachweis.png', 'image/png'),
    9
);
@unlink($png1);
assertAb16d(!empty($fulfilled['is_fulfilled']), 'Erfüllung mit Foto speichert den Stand');
assertAb16d((int) ($fulfilled['fulfilled_by'] ?? 0) === 9, 'Erfüllung merkt die Person');
assertAb16d(trim((string) ($fulfilled['fulfilled_at'] ?? '')) !== '', 'Erfüllung merkt den Zeitpunkt');
assertAb16d((int) ($fulfilled['photo_count'] ?? 0) === 1, 'Erstes Foto hängt am Kriterium');

$firstPhotos = OrderJobAcceptancePhotoStorage::listForItem($itemId);
assertAb16d(count($firstPhotos) === 1, 'Fotoablage kennt das erste Foto');
$firstPath = OrderJobAcceptancePhotoStorage::absolutePath($firstPhotos[0]);
assertAb16d(is_file($firstPath), 'Erstes Foto liegt physisch am Kopf');
assertAb16d(str_starts_with((string) ($firstPhotos[0]['stored_path'] ?? ''), 'order-jobs/' . $jobId . '/'), 'Pfad liegt unter dem Kopf');

$png2 = tempnam(sys_get_temp_dir(), 'ab16d-png2');
assertAb16d($png2 !== false, 'Tempdatei für zweites Foto');
ab16dWritePng($png2);
$second = OrderJobAcceptanceService::attachPhoto(
    $jobId,
    $itemId,
    ab16dUploadField($png2, 'nachweis-2.png', 'image/png'),
    9
);
@unlink($png2);
assertAb16d((int) ($second['id'] ?? 0) > 0, 'Zweites Foto wird gespeichert');
$allPhotos = OrderJobAcceptancePhotoStorage::listForItem($itemId);
assertAb16d(count($allPhotos) === 2, 'zweites Foto löscht das erste nicht');
assertAb16d(is_file($firstPath), 'Erstes Foto bleibt physisch erhalten');
$secondPath = OrderJobAcceptancePhotoStorage::absolutePath($allPhotos[1]);
assertAb16d(is_file($secondPath), 'Zweites Foto liegt physisch am Kopf');

$found = OrderJobAcceptancePhotoStorage::findForJob($jobId, (int) ($allPhotos[0]['id'] ?? 0));
assertAb16d($found !== null, 'Download findet Foto am Vorgang');
$foreign = OrderJobAcceptancePhotoStorage::findForJob($jobId + 99, (int) ($allPhotos[0]['id'] ?? 0));
assertAb16d($foreign === null, 'Download lehnt fremden Vorgang ab');

$shown = OrderJobAcceptanceService::fileForJob($jobId, 9);
$shownItems = is_array($shown['current']['items'] ?? null) ? $shown['current']['items'] : [];
assertAb16d(($shownItems[0]['status_label'] ?? '') === 'Erfüllt', 'Akte liest den Erfüllungsstand');
assertAb16d((int) ($shownItems[0]['photo_count'] ?? 0) === 2, 'Akte liest beide Fotos');

$orderJobFile = OrderJobService::fileById($jobId);
$orderJobCanOpenVoucher = false;
$orderJobCanOpenContact = false;
$flash = null;
$dbConnected = true;
$user = null;
ob_start();
require $root . '/views/modules/auftrag.php';
$html = (string) ob_get_clean();
assertAb16d(str_contains($html, 'Abnahme'), 'Gerenderte Akte zeigt die Abnahme');
assertAb16d(str_contains($html, 'Sichtprüfung Hof'), 'Gerenderte Akte zeigt das Kriterium');
assertAb16d(str_contains($html, 'Erfüllt'), 'Gerenderte Akte zeigt den Stand');
assertAb16d(str_contains($html, 'type="file"'), 'Gerenderte Akte hat den Foto-Upload');
assertAb16d(str_contains($html, 'name="order_job_acceptance_photo_save"'), 'Gerenderte Akte hängt weiteres Foto an');
assertAb16d(str_contains($html, 'download_acceptance_photo'), 'Gerenderte Akte bietet Download');
assertAb16d(str_contains($html, 'name="order_job_acceptance_save"'), 'Gerenderte Akte kann Zusatz speichern');
assertAb16d(!str_contains($html, 'order_job_acceptance_delete'), 'Gerenderte Akte löscht kein Foto');

$jobService = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
assertAb16d(!str_contains($jobService, 'OrderJobAcceptancePhotoStorage'), 'Standwechsel sperrt noch nicht über Fotos');
assertAb16d(
    (string) Database::pdo()->query(
        'SELECT fulfillment_status FROM dg_order_jobs WHERE id = ' . $jobId
    )->fetchColumn() === 'new',
    'Offene Erfüllung sperrt den Wechsel noch nicht'
);

echo "AB16d Selftest bestanden.\n";
exit(0);
