<?php
declare(strict_types=1);

/**
 * HP6 — Foto am Auftrag und am Kriterium.
 *
 * Usage: php bin/hausmeister-probe-hp6-selftest.php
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
$tmpStorage = sys_get_temp_dir() . '/dg-hp6-' . bin2hex(random_bytes(4));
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

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

/**
 * @return array<string, mixed>
 */
function hp6Upload(string $path, string $name, string $mime): array
{
    return [
        'name' => $name,
        'type' => $mime,
        'tmp_name' => $path,
        'error' => UPLOAD_ERR_OK,
        'size' => (int) filesize($path),
    ];
}

function hp6WritePng(string $path): void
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

$plan = (string) file_get_contents($root . '/docs/HAUSMEISTER-PROBE-REST-PLAN.md');
$todos = (string) file_get_contents($root . '/docs/TODOS.md');
$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
$settingsView = (string) file_get_contents($root . '/views/settings/tab-order-fulfillment.php');
$index = (string) file_get_contents($root . '/index.php');
$service = (string) file_get_contents($root . '/src/Order/OrderJobAcceptanceService.php');

ok(preg_match('/\|\s*HP5\s*\|\s*\[x\]/u', $plan) === 1, 'Plan lässt HP5 abgehakt');
ok(preg_match('/\|\s*HP6\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt HP6 ab');
ok(preg_match('/\|\s*HP7\s*\|\s*\[\s\]/u', $plan) === 1, 'Plan lässt HP7 offen');
ok(str_contains($todos, '**HP6 ✅**'), 'TODOS nennt HP6 als erledigt');
ok(str_contains($todos, 'HP7'), 'TODOS zeigt als Nächstes HP7');
ok(is_file($root . '/database/migrations/200_order_job_acceptance_proof.sql'), 'Migration 200 liegt bereit');
ok(str_contains($view, 'name="job_photo"'), 'Akte lädt ein freies Foto am Auftrag');
ok(str_contains($view, 'download_job_photo'), 'Akte bietet den Download des Auftragsfotos');
ok(str_contains($view, 'name="acceptance_file"'), 'Akte lädt die Datei am Kriterium');
ok(str_contains($view, 'Bestätigung ohne Foto'), 'Akte erlaubt die Bestätigung ohne Foto');
ok(str_contains($view, 'dg-form-actions'), 'Speichern steht in dg-form-actions');
ok(!preg_match('/unterschrift|signature/i', $view), 'Akte hat noch keine Unterschrift');
ok(str_contains($settingsView, 'name="acceptance_new_proof_kind"'), 'Einstellungen wählen die Art des Kriteriums');
ok(str_contains($settingsView, 'Foto als Nachweis'), 'Einstellungen schalten den Fotonachweis');
ok(str_contains($index, 'order_job_photo_save'), 'Routing speichert das Auftragsfoto');
ok(str_contains($index, 'order_job_acceptance_file_save'), 'Routing speichert die Datei am Kriterium');
ok(str_contains($index, 'OrderJobAcceptanceService::attachJobPhoto'), 'Routing ruft das freie Auftragsfoto');
ok(str_contains($service, 'function attachJobPhoto'), 'Dienst hängt das freie Foto am Auftrag');
ok(!str_contains($service, 'signature'), 'Dienst hat noch keine Unterschrift');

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
        proof_kind TEXT NOT NULL DEFAULT \'confirm\',
        requires_photo INTEGER NOT NULL DEFAULT 0,
        requires_file INTEGER NOT NULL DEFAULT 0,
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
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_photos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        original_name TEXT NOT NULL,
        stored_path TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_acceptance_files (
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

function hp6InsertVoucher(string $kind, ?int $parentId, string $status, string $number): int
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
        'delivery' => '2026-12-24',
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
        [
            'status_key' => 'new',
            'label' => 'Fläche bestätigt',
            'sort' => 1,
            'proof_kind' => 'confirm',
            'requires_photo' => false,
        ],
        [
            'status_key' => 'new',
            'label' => 'Foto hochladen',
            'sort' => 2,
            'proof_kind' => 'photo',
        ],
        [
            'status_key' => 'new',
            'label' => 'Maß prüfen',
            'sort' => 3,
            'proof_kind' => 'confirm',
            'requires_photo' => true,
        ],
        [
            'status_key' => 'new',
            'label' => 'Entsorgungsrechnung',
            'sort' => 4,
            'proof_kind' => 'file',
        ],
    ],
];

$offer = hp6InsertVoucher('offer', null, 'accepted', 'AN-HP6');
$work = hp6InsertVoucher('work_order', $offer, 'sent', 'AU-HP6');
$job = OrderJobService::ensureForVoucher($work, 9);
ok(is_array($job), 'Kopf wird angelegt');
$jobId = (int) ($job['id'] ?? 0);
ok($jobId > 0, 'Kopf hat eine Nummer');

$file = OrderJobAcceptanceService::fileForJob($jobId, 9);
$items = is_array($file['current']['items'] ?? null) ? $file['current']['items'] : [];
ok(count($items) === 4, 'Vier Kriterien stehen im Durchgang');

$byLabel = [];
foreach ($items as $item) {
    if (is_array($item)) {
        $byLabel[(string) ($item['label'] ?? '')] = $item;
    }
}
ok(isset($byLabel['Fläche bestätigt'], $byLabel['Foto hochladen'], $byLabel['Maß prüfen'], $byLabel['Entsorgungsrechnung']), 'Vorlage schreibt die vier Arten ab');

$pngJob = tempnam(sys_get_temp_dir(), 'hp6-job');
ok($pngJob !== false, 'Tempdatei für das Auftragsfoto');
hp6WritePng($pngJob);
$jobPhoto = OrderJobAcceptanceService::attachJobPhoto($jobId, hp6Upload($pngJob, 'auftrag.png', 'image/png'), 9);
@unlink($pngJob);
ok((int) ($jobPhoto['job_id'] ?? 0) === $jobId, 'Freies Auftragsfoto hängt am Auftrag');
ok((int) ($jobPhoto['id'] ?? 0) > 0, 'Freies Auftragsfoto hat eine Nummer');
$listed = OrderJobPhotoStorage::listForJob($jobId);
ok(count($listed) === 1, 'Auftragsliste kennt das freie Foto');
ok((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_acceptance_photos')->fetchColumn() === 0, 'Freies Foto hängt an keinem Kriterium');
$fileAfterPhoto = OrderJobAcceptanceService::fileForJob($jobId, 9);
ok(count($fileAfterPhoto['job_photos'] ?? []) === 1, 'Akte liest das freie Auftragsfoto');

$photoItemId = (int) ($byLabel['Foto hochladen']['id'] ?? 0);
$photoOpen = false;
try {
    OrderJobAcceptanceService::fulfill($jobId, $photoItemId, [], 9);
} catch (InvalidArgumentException $e) {
    $photoOpen = str_contains($e->getMessage(), 'Foto');
}
ok($photoOpen, 'Kriterium Foto hochladen ohne Foto bleibt offen');
$freshPhoto = OrderJobAcceptanceService::fileForJob($jobId, 9);
$photoStillOpen = false;
foreach (($freshPhoto['current']['items'] ?? []) as $item) {
    if (is_array($item) && (int) ($item['id'] ?? 0) === $photoItemId) {
        $photoStillOpen = empty($item['is_fulfilled']);
    }
}
ok($photoStillOpen, 'Kriterium Foto hochladen bleibt ohne Foto unerfüllt');

$proofItemId = (int) ($byLabel['Maß prüfen']['id'] ?? 0);
$proofOpen = false;
try {
    OrderJobAcceptanceService::fulfill($jobId, $proofItemId, [], 9);
} catch (InvalidArgumentException $e) {
    $proofOpen = str_contains($e->getMessage(), 'Foto');
}
ok($proofOpen, 'Kriterium mit Foto-Nachweis ohne Foto bleibt offen');

$confirmId = (int) ($byLabel['Fläche bestätigt']['id'] ?? 0);
$confirmed = OrderJobAcceptanceService::fulfill($jobId, $confirmId, [], 9);
ok(!empty($confirmed['is_fulfilled']), 'Bestätigung ohne Foto erfüllt');
ok((int) ($confirmed['photo_count'] ?? -1) === 0, 'Bestätigung braucht kein Foto');

$legacyPng = tempnam(sys_get_temp_dir(), 'hp6-legacy');
ok($legacyPng !== false, 'Tempdatei für das vorhandene Foto');
hp6WritePng($legacyPng);
OrderJobAcceptanceService::attachPhoto($jobId, $confirmId, hp6Upload($legacyPng, 'alt.png', 'image/png'), 9);
@unlink($legacyPng);
$afterLegacy = OrderJobAcceptanceService::fileForJob($jobId, 9);
$legacyReadable = false;
foreach (($afterLegacy['current']['items'] ?? []) as $item) {
    if (is_array($item) && (int) ($item['id'] ?? 0) === $confirmId) {
        $legacyReadable = (int) ($item['photo_count'] ?? 0) === 1;
    }
}
ok($legacyReadable, 'Vorhandenes Foto am Kriterium bleibt lesbar');

$fileItemId = (int) ($byLabel['Entsorgungsrechnung']['id'] ?? 0);
$fileOpen = false;
try {
    OrderJobAcceptanceService::fulfill($jobId, $fileItemId, [], 9);
} catch (InvalidArgumentException $e) {
    $fileOpen = str_contains($e->getMessage(), 'Datei');
}
ok($fileOpen, 'Dateikriterium ohne Datei bleibt offen');

$pdf = tempnam(sys_get_temp_dir(), 'hp6-pdf');
ok($pdf !== false, 'Tempdatei für PDF');
file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
$filed = OrderJobAcceptanceService::fulfill(
    $jobId,
    $fileItemId,
    [],
    9,
    hp6Upload($pdf, 'entsorgung.pdf', 'application/pdf')
);
@unlink($pdf);
ok(!empty($filed['is_fulfilled']), 'PDF erfüllt das Dateikriterium');
ok((int) ($filed['file_count'] ?? 0) === 1, 'PDF hängt am Dateikriterium');

$pngCriterion = tempnam(sys_get_temp_dir(), 'hp6-crit');
ok($pngCriterion !== false, 'Tempdatei für das Kriteriumsfoto');
hp6WritePng($pngCriterion);
$photoDone = OrderJobAcceptanceService::fulfill(
    $jobId,
    $photoItemId,
    hp6Upload($pngCriterion, 'baum.png', 'image/png'),
    9
);
@unlink($pngCriterion);
ok(!empty($photoDone['is_fulfilled']), 'Kriterium Foto hochladen ist mit Foto erfüllt');

echo "HP6 Selftest bestanden.\n";
exit(0);
