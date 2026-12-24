<?php
declare(strict_types=1);

/**
 * HP7 — Unterschrift am Auftrag und am Kriterium.
 *
 * Usage: php bin/hausmeister-probe-hp7-selftest.php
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
$tmpStorage = sys_get_temp_dir() . '/dg-hp7-' . bin2hex(random_bytes(4));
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

function hp7PngDataUrl(): string
{
    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        true
    );
    if ($png === false) {
        throw new RuntimeException('PNG-Fixture fehlt.');
    }

    return 'data:image/png;base64,' . base64_encode($png);
}

$plan = (string) file_get_contents($root . '/docs/HAUSMEISTER-PROBE-REST-PLAN.md');
$todos = (string) file_get_contents($root . '/docs/TODOS.md');
$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
$settingsView = (string) file_get_contents($root . '/views/settings/tab-order-fulfillment.php');
$index = (string) file_get_contents($root . '/index.php');
$service = (string) file_get_contents($root . '/src/Order/OrderJobAcceptanceService.php');
$jobService = (string) file_get_contents($root . '/src/Order/OrderJobService.php');

ok(preg_match('/\|\s*HP6\s*\|\s*\[x\]/u', $plan) === 1, 'Plan lässt HP6 abgehakt');
ok(preg_match('/\|\s*HP7\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt HP7 ab');
ok(preg_match('/\|\s*HP8\s*\|\s*\[\s\]/u', $plan) === 1, 'Plan lässt HP8 offen');
ok(str_contains($todos, '**HP7 ✅**'), 'TODOS nennt HP7 als erledigt');
ok(str_contains($todos, 'HP8'), 'TODOS zeigt als Nächstes HP8');
ok(is_file($root . '/database/migrations/201_order_job_acceptance_signature.sql'), 'Migration 201 liegt bereit');
ok(str_contains($view, 'name="requires_customer_signature"'), 'Akte schaltet die Kundenunterschrift am Auftrag');
ok(str_contains($view, 'name="job_signer_name"'), 'Akte nimmt die Person der Auftragsunterschrift');
ok(str_contains($view, 'download_job_signature'), 'Akte bietet den Download der Auftragsunterschrift');
ok(str_contains($view, 'download_acceptance_signature'), 'Akte bietet den Download der Kriteriumsunterschrift');
ok(str_contains($view, 'name="acceptance_signer_name"'), 'Akte nimmt die Person der Kriteriumsunterschrift');
ok(str_contains($view, 'dg-form-actions'), 'Speichern steht in dg-form-actions');
ok(str_contains($settingsView, 'name="acceptance_new_requires_signature"'), 'Einstellungen schalten die Unterschrift am Kriterium');
ok(str_contains($index, 'order_job_signature_save'), 'Routing speichert die Auftragsunterschrift');
ok(str_contains($index, 'OrderJobAcceptanceService::saveJobSignature'), 'Routing ruft die Auftragsunterschrift');
ok(str_contains($service, 'function saveJobSignature'), 'Dienst speichert die Auftragsunterschrift');
ok(str_contains($service, 'function saveItemSignature'), 'Dienst speichert die Kriteriumsunterschrift');
ok(str_contains($jobService, 'blocksClose'), 'Abschluss prüft die Auftragsunterschrift');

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
        requires_customer_signature INTEGER NOT NULL DEFAULT 0,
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
        requires_signature INTEGER NOT NULL DEFAULT 0,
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
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_signatures (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        item_id INTEGER NULL,
        signer_name TEXT NOT NULL DEFAULT \'\',
        original_name TEXT NOT NULL,
        stored_path TEXT NOT NULL,
        signed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);

Database::pdo()->exec("INSERT INTO dg_contacts (id, company_name) VALUES (21, 'Kunde Süd')");
Database::pdo()->exec("INSERT INTO dg_users (id, username, display_name) VALUES (9, 'bert', 'Bert Büro')");

function hp7InsertVoucher(string $kind, ?int $parentId, string $status, string $number): int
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
        ],
        [
            'status_key' => 'new',
            'label' => 'Abnahme vor Ort',
            'sort' => 2,
            'proof_kind' => 'confirm',
            'requires_signature' => true,
        ],
    ],
];

$offer = hp7InsertVoucher('offer', null, 'accepted', 'AN-HP7');
$work = hp7InsertVoucher('work_order', $offer, 'sent', 'AU-HP7');
$job = OrderJobService::ensureForVoucher($work, 9);
ok(is_array($job), 'Kopf wird angelegt');
$jobId = (int) ($job['id'] ?? 0);
ok($jobId > 0, 'Kopf hat eine Nummer');

$file = OrderJobAcceptanceService::fileForJob($jobId, 9);
$items = is_array($file['current']['items'] ?? null) ? $file['current']['items'] : [];
ok(count($items) === 2, 'Zwei Kriterien stehen im Durchgang');

$byLabel = [];
foreach ($items as $item) {
    if (is_array($item)) {
        $byLabel[(string) ($item['label'] ?? '')] = $item;
    }
}
ok(isset($byLabel['Fläche bestätigt'], $byLabel['Abnahme vor Ort']), 'Vorlage schreibt beide Kriterien ab');
ok(empty($byLabel['Fläche bestätigt']['requires_signature']), 'Kriterium ohne Schalter verlangt keine eigene Unterschrift');
ok(!empty($byLabel['Abnahme vor Ort']['requires_signature']), 'Kriterium mit Schalter verlangt die Unterschrift');

$plainId = (int) ($byLabel['Fläche bestätigt']['id'] ?? 0);
$plain = OrderJobAcceptanceService::fulfill($jobId, $plainId, [], 9);
ok(!empty($plain['is_fulfilled']), 'Kriterium ohne diesen Schalter braucht keine eigene Unterschrift');
ok((int) ($plain['signature_count'] ?? -1) === 0, 'Kriterium ohne Schalter bleibt ohne eigene Unterschrift');

$signId = (int) ($byLabel['Abnahme vor Ort']['id'] ?? 0);
$signOpen = false;
try {
    OrderJobAcceptanceService::fulfill($jobId, $signId, [], 9);
} catch (InvalidArgumentException $e) {
    $signOpen = str_contains($e->getMessage(), 'Unterschrift');
}
ok($signOpen, 'Kriterium mit Unterschriftspflicht ohne Unterschrift bleibt offen');
$fresh = OrderJobAcceptanceService::fileForJob($jobId, 9);
$stillOpen = false;
foreach (($fresh['current']['items'] ?? []) as $item) {
    if (is_array($item) && (int) ($item['id'] ?? 0) === $signId) {
        $stillOpen = empty($item['is_fulfilled']);
    }
}
ok($stillOpen, 'Kriterium mit Unterschriftspflicht bleibt ohne Unterschrift unerfüllt');

$signedItem = OrderJobAcceptanceService::fulfill(
    $jobId,
    $signId,
    [],
    9,
    [],
    hp7PngDataUrl(),
    'Kundin vor Ort'
);
ok(!empty($signedItem['is_fulfilled']), 'Kriterium mit Unterschrift ist erfüllt');
ok((int) ($signedItem['signature_count'] ?? 0) === 1, 'Kriteriumsunterschrift hängt am Kriterium');
ok((string) (($signedItem['signatures'][0]['signer_name'] ?? '')) === 'Kundin vor Ort', 'Kriteriumsunterschrift nennt die Person');
ok(trim((string) ($signedItem['signatures'][0]['signed_at'] ?? '')) !== '', 'Kriteriumsunterschrift nennt den Zeitpunkt');

OrderJobAcceptanceService::setRequiresCustomerSignature($jobId, true);
ok(OrderJobAcceptanceService::jobRequiresCustomerSignature($jobId), 'Auftrag verlangt die Kundenunterschrift am Ende');
ok(OrderJobAcceptanceService::blocksClose($jobId), 'Ohne Auftragsunterschrift bleibt der Abschluss gesperrt');

$moved = OrderJobService::changeStatus($jobId, 'in_progress', 9);
ok(($moved['fulfillment_status'] ?? '') === 'in_progress', 'Ohne Auftragsunterschrift bleibt der Wechsel in Arbeit möglich');
OrderJobService::changeStatus($jobId, 'done', 9);
OrderJobService::changeStatus($jobId, 'accepted', 9);

$closeBlocked = false;
try {
    OrderJobService::changeStatus($jobId, 'closed', 9);
} catch (InvalidArgumentException $e) {
    $closeBlocked = str_contains($e->getMessage(), 'Kundenunterschrift');
}
ok($closeBlocked, 'Ohne Auftragsunterschrift kein Abschlusswechsel');
$statusAfterBlock = (string) Database::pdo()->query(
    'SELECT fulfillment_status FROM dg_order_jobs WHERE id = ' . $jobId
)->fetchColumn();
ok($statusAfterBlock === 'accepted', 'Gesperrter Abschluss lässt den Stand stehen');

$next = OrderJobService::nextStatusLabelsForJob($jobId, 'accepted');
ok(!isset($next['closed']), 'Abschluss fehlt in den Folgeständen ohne Auftragsunterschrift');
ok(isset($next['cancelled']), 'Abbruch bleibt ohne Auftragsunterschrift möglich');

$jobSignature = OrderJobAcceptanceService::saveJobSignature($jobId, hp7PngDataUrl(), 'Kunde Süd', 9);
ok((int) ($jobSignature['job_id'] ?? 0) === $jobId, 'Auftragsunterschrift hängt am Auftrag');
ok((int) ($jobSignature['item_id'] ?? 0) === 0, 'Auftragsunterschrift hängt an keinem Kriterium');
ok((string) ($jobSignature['signer_name'] ?? '') === 'Kunde Süd', 'Auftragsunterschrift nennt die Person');
ok(trim((string) ($jobSignature['signed_at'] ?? '')) !== '', 'Auftragsunterschrift nennt den Zeitpunkt');

$fileAfter = OrderJobAcceptanceService::fileForJob($jobId, 9);
ok(count($fileAfter['job_signatures'] ?? []) === 1, 'Akte liest die Auftragsunterschrift');
$itemStillSeparate = false;
$passagesAfter = [];
if (is_array($fileAfter['current'] ?? null)) {
    $passagesAfter[] = $fileAfter['current'];
}
foreach (($fileAfter['earlier'] ?? []) as $earlierPassage) {
    if (is_array($earlierPassage)) {
        $passagesAfter[] = $earlierPassage;
    }
}
foreach ($passagesAfter as $passageAfter) {
    foreach (($passageAfter['items'] ?? []) as $item) {
        if (is_array($item) && (int) ($item['id'] ?? 0) === $signId) {
            $itemStillSeparate = (int) ($item['signature_count'] ?? 0) === 1
                && (int) (($item['signatures'][0]['item_id'] ?? 0)) === $signId;
        }
    }
}
ok($itemStillSeparate, 'Kriteriumsunterschrift bleibt getrennt lesbar');
ok((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_signatures WHERE item_id IS NULL')->fetchColumn() === 1, 'Eine Auftragsunterschrift liegt getrennt');
ok((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_signatures WHERE item_id IS NOT NULL')->fetchColumn() === 1, 'Eine Kriteriumsunterschrift liegt getrennt');
ok(!OrderJobAcceptanceService::blocksClose($jobId), 'Auftragsunterschrift hebt die Abschlusssperre');

$closed = OrderJobService::changeStatus($jobId, 'closed', 9);
ok(($closed['fulfillment_status'] ?? '') === 'closed', 'Mit Auftragsunterschrift geht der Abschluss');
ok((string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = ' . $work)->fetchColumn() === 'sent', 'Abschluss lässt den Belegstatus');

$offerCancel = hp7InsertVoucher('offer', null, 'accepted', 'AN-HP7-B');
$workCancel = hp7InsertVoucher('work_order', $offerCancel, 'sent', 'AU-HP7-B');
$jobCancel = OrderJobService::ensureForVoucher($workCancel, 9);
$cancelId = (int) ($jobCancel['id'] ?? 0);
ok($cancelId > 0, 'Zweiter Kopf hat eine Nummer');
OrderJobAcceptanceService::setRequiresCustomerSignature($cancelId, true);
$cancelled = OrderJobService::changeStatus($cancelId, 'cancelled', 9);
ok(($cancelled['fulfillment_status'] ?? '') === 'cancelled', 'Abbruch geht ohne Auftragsunterschrift');

echo "HP7 Selftest bestanden.\n";
exit(0);
