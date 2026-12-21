<?php
declare(strict_types=1);

/**
 * AB19b — Öffentliche Seite Kundenstand. Ohne fremde Instanz-DB.
 * Nur Bezeichnung, Stand und Termin. Wartungsmodus hält die Seite zu.
 *
 * Usage: php bin/auftragsbearbeitung-ab19b-selftest.php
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
            'timezone' => 'Europe/Berlin',
            'public_url' => 'https://beispiel.test',
        ];
        if ($key === null) {
            return $config;
        }

        return $config[$key] ?? $default;
    }

    public static function publicBaseUrl(): string
    {
        return 'https://beispiel.test';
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

function assertAb19b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

function ab19bInsertVoucher(string $kind, ?int $parentId, string $status, string $number): int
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

/**
 * @param array<string, mixed>|null $status
 */
function ab19bRenderPublic(bool $open, ?array $status, string $company = 'Beispielbetrieb'): string
{
    $customerStatusOpen = $open;
    $customerStatusCompany = $company;
    $customerStatus = $status;
    ob_start();
    require dirname(__DIR__) . '/views/public/kundenstand.php';

    return (string) ob_get_clean();
}

date_default_timezone_set('Europe/Berlin');

assertAb19b(is_file($root . '/views/public/kundenstand.php'), 'Öffentliche Ansicht Kundenstand ist vorhanden');
assertAb19b(is_file($root . '/src/Order/OrderJobCustomerStatusService.php'), 'Dienst der öffentlichen Seite ist vorhanden');
assertAb19b(!is_file($root . '/views/modules/kundenstand.php'), 'Keine interne Ansicht Kundenstand');

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertAb19b(str_contains($autoload, 'OrderJobCustomerStatusService'), 'Autoload kennt den Dienst der öffentlichen Seite');

$service = (string) file_get_contents($root . '/src/Order/OrderJobCustomerStatusService.php');
assertAb19b(str_contains($service, 'jobIdForPlainToken'), 'Seite prüft den Schlüssel');
assertAb19b(str_contains($service, 'moduleOn'), 'Seite achtet auf den Baustein');
assertAb19b(!preg_match('/\b(INSERT INTO|UPDATE |DELETE FROM)\b/', $service), 'Seite schreibt nicht');
assertAb19b(!preg_match('/error_log\s*\(/', $service), 'Seite schreibt den Schlüssel nicht ins Log');
assertAb19b(!str_contains($service, 'owner'), 'Dienst liest keine Namen von Mitarbeitenden');
assertAb19b(!str_contains($service, 'OrderJobResultService'), 'Dienst liest keine Kosten');
assertAb19b(!str_contains($service, 'OrderJobAcceptanceService'), 'Dienst liest keine Abnahme');
assertAb19b(!str_contains($service, 'history'), 'Dienst liest keine Historie');

$view = (string) file_get_contents($root . '/views/public/kundenstand.php');
assertAb19b(str_contains($view, 'Bezeichnung'), 'Ansicht zeigt die Bezeichnung');
assertAb19b(str_contains($view, 'Stand'), 'Ansicht zeigt den Stand');
assertAb19b(str_contains($view, 'Termin'), 'Ansicht zeigt den Termin');
assertAb19b(str_contains($view, 'dg-wrap'), 'Ansicht nutzt den Seitenrahmen');
assertAb19b(str_contains($view, 'dg-panel'), 'Ansicht nutzt das Panel');
assertAb19b(str_contains($view, 'dg-page-title'), 'Ansicht nutzt den Seitentitel');
assertAb19b(!preg_match('/\bAB\d/', $view), 'Ansicht ohne Plan-Codes');
assertAb19b(!str_contains($view, '/login'), 'Ansicht verlangt kein Login');
assertAb19b(!str_contains($view, 'Auftragsergebnis'), 'Ansicht zeigt kein Ergebnis');
assertAb19b(!str_contains($view, 'acceptance'), 'Ansicht zeigt keine Abnahme');
assertAb19b(!str_contains($view, 'history'), 'Ansicht zeigt keine Historie');

$index = (string) file_get_contents($root . '/index.php');
$routePos = strpos($index, "\$path === '/kundenstand'");
$maintPos = strpos($index, 'WebsiteMaintenanceSettings::isActive()', $routePos === false ? 0 : $routePos);
$sendPos = strpos($index, 'OrderJobCustomerStatusService::sendPublicPage');
assertAb19b($routePos !== false, 'Route /kundenstand ist öffentlich');
assertAb19b($maintPos !== false && $sendPos !== false && $maintPos < $sendPos, 'Wartungsmodus steht vor der Seite');
assertAb19b(str_contains($index, 'WebsiteMaintenanceSettings::renderAndExit()'), 'Wartungsmodus beendet den Request');
assertAb19b(!str_contains($index, 'page=kundenstand'), 'Kundenstand ist keine CRM-Seite');

$robots = (string) file_get_contents($root . '/src/Seo/SitemapGenerator.php');
assertAb19b(str_contains($robots, 'Disallow: /kundenstand'), 'Suchmaschinen sollen den Kundenstand nicht aufnehmen');

$akte = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb19b(str_contains($akte, 'OrderJobCustomerStatusService::publicUrl'), 'Akte zeigt den Link einmal mit dem Schlüssel');
assertAb19b(!str_contains($akte, 'Es gibt noch keinen öffentlichen Link'), 'Akte behauptet nicht mehr, der Link fehle');
assertAb19b(!preg_match('/\bAB\d/', $akte), 'Akte ohne Plan-Codes');

$defaults = OrderFulfillmentSettings::defaults();
assertAb19b(($defaults['modules']['customer_status'] ?? true) === false, 'Kundenstand Standard aus');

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
        email TEXT NOT NULL DEFAULT \'\',
        email_2 TEXT NOT NULL DEFAULT \'\',
        phone_1 TEXT NOT NULL DEFAULT \'\',
        phone_2 TEXT NOT NULL DEFAULT \'\',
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
        display_name TEXT NOT NULL DEFAULT \'\',
        email TEXT NOT NULL DEFAULT \'\',
        role TEXT NOT NULL DEFAULT \'\',
        employee_active INTEGER NOT NULL DEFAULT 1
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
    'CREATE TABLE dg_order_job_customer_tokens (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        token_hash TEXT NOT NULL UNIQUE,
        expires_at TEXT NOT NULL,
        revoked_at TEXT NULL,
        revoked_by INTEGER NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_bookings (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        booking_code TEXT NOT NULL DEFAULT \'\',
        article_id INTEGER NOT NULL DEFAULT 0,
        employee_id INTEGER NOT NULL DEFAULT 0,
        slot_datetime TEXT NOT NULL,
        customer_name TEXT NOT NULL DEFAULT \'\',
        customer_email TEXT NOT NULL DEFAULT \'\',
        customer_phone TEXT NOT NULL DEFAULT \'\',
        status TEXT NOT NULL DEFAULT \'gebucht\',
        admin_notes TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_calendar_employees (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL DEFAULT \'\',
        contact_id INTEGER NOT NULL DEFAULT 0
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_acceptance_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        passage_id INTEGER NOT NULL DEFAULT 0,
        job_id INTEGER NOT NULL,
        label TEXT NOT NULL DEFAULT \'\',
        is_required INTEGER NOT NULL DEFAULT 1,
        fulfilled_at TEXT NULL,
        fulfilled_by INTEGER NULL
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

Database::pdo()->exec(
    "INSERT INTO dg_contacts (id, email, company_name, display_name)
     VALUES (21, 'kunde@example.test', 'Kunde Süd', 'Kunde Süd')"
);
Database::pdo()->exec("INSERT INTO dg_users (id, username, display_name) VALUES (9, 'bert', 'Bert Büro')");
Database::pdo()->exec("INSERT INTO dg_calendar_employees (id, name, contact_id) VALUES (7, 'Einsatz Person', 70)");

SettingsStore::$stored['company'] = ['name' => 'Beispielbetrieb'];
SettingsStore::$stored['website.maintenance'] = ['enabled' => false];
SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'board' => false,
        'stats' => true,
        'time_material' => true,
        'equipment' => false,
        'dispatch' => false,
        'checklist' => true,
        'milestones' => false,
        'customer_status' => true,
    ],
];

$work = ab19bInsertVoucher('work_order', null, 'sent', 'AU-19B');
$job = OrderJobService::ensureForVoucher($work, 9);
assertAb19b(is_array($job), 'Kopf wird angelegt');
$jobId = (int) ($job['id'] ?? 0);
assertAb19b($jobId > 0, 'Kopf hat eine Nummer');

Database::pdo()->prepare(
    'UPDATE dg_order_jobs
     SET title = :title, fulfillment_status = :status, due_date = :due, owner_user_id = 9, contact_id = 21
     WHERE id = :id'
)->execute([
    'title' => 'Montage Dach',
    'status' => 'in_progress',
    'due' => '2026-12-28',
    'id' => $jobId,
]);
Database::pdo()->prepare(
    'INSERT INTO dg_order_job_events (job_id, kind, note, created_by)
     VALUES (:job, :kind, :note, 9)'
)->execute([
    'job' => $jobId,
    'kind' => 'note',
    'note' => 'Interne Notiz Geheim und Auftragsergebnis 999,00',
]);
Database::pdo()->prepare(
    'INSERT INTO dg_order_job_acceptance_items (job_id, label, is_required)
     VALUES (:job, :label, 1)'
)->execute([
    'job' => $jobId,
    'label' => 'Dichtheit geprüft',
]);
$itemId = (int) Database::pdo()->lastInsertId();
Database::pdo()->prepare(
    'INSERT INTO dg_order_job_acceptance_photos (item_id, original_name, stored_path, created_by)
     VALUES (:item, :name, :path, 9)'
)->execute([
    'item' => $itemId,
    'name' => 'nachweis-intern.jpg',
    'path' => 'order-jobs/nachweis-intern.jpg',
]);
Database::pdo()->exec(
    "INSERT INTO dg_bookings (employee_id, slot_datetime, customer_name, customer_email, status, admin_notes)
     VALUES (7, '2026-12-22 09:30:00', 'Kunde Süd', 'kunde@example.test', 'gebucht', 'Kalendernotiz intern')"
);

assertAb19b(WebsiteMaintenanceSettings::isActive() === false, 'Ohne Wartung ist die öffentliche Seite nicht gesperrt');
SettingsStore::$stored['website.maintenance'] = ['enabled' => true];
assertAb19b(WebsiteMaintenanceSettings::isActive() === true, 'Wartungsmodus ist erkennbar');
SettingsStore::$stored['website.maintenance'] = ['enabled' => false];

$expiry = date('Y-m-d', strtotime('+14 days') ?: time());
$created = OrderJobCustomerTokenService::create($jobId, $expiry, 9);
$plain = (string) ($created['token'] ?? '');
assertAb19b(strlen($plain) === 64, 'Schlüssel ist vorhanden');

$viewData = OrderJobCustomerStatusService::viewForPlainToken($plain);
assertAb19b(is_array($viewData), 'Gültiger Schlüssel öffnet die freigegebenen Felder');
assertAb19b(($viewData['title'] ?? '') === 'Montage Dach', 'Bezeichnung kommt vom Vorgang');
assertAb19b(($viewData['status_label'] ?? '') === 'In Arbeit', 'Stand kommt aus dem Katalog');
assertAb19b(($viewData['due_label'] ?? '') === '28.12.2026', 'Termin steht deutsch');
assertAb19b(($viewData['appointments'] ?? null) === [], 'Ohne Einsatz keine Kalenderzeit');
$dump = (string) json_encode($viewData);
assertAb19b(!str_contains($dump, 'Bert Büro'), 'Daten enthalten keinen Namen der Mitarbeitenden');
assertAb19b(!str_contains($dump, 'Kunde Süd'), 'Daten enthalten keinen Kundennamen');
assertAb19b(!str_contains($dump, '999,00'), 'Daten enthalten keinen Betrag');
assertAb19b(!str_contains($dump, 'Interne Notiz'), 'Daten enthalten keine interne Notiz');
assertAb19b(!str_contains($dump, 'Dichtheit'), 'Daten enthalten kein Abnahmekriterium');
assertAb19b(!str_contains($dump, 'nachweis-intern'), 'Daten enthalten kein Foto');
assertAb19b(!str_contains($dump, 'Einsatz Person'), 'Daten enthalten keine Einsatzperson');
assertAb19b(!str_contains($dump, $plain), 'Daten enthalten den Schlüssel nicht');

assertAb19b(OrderJobCustomerStatusService::viewForPlainToken('00' . substr($plain, 2)) === null, 'Falscher Schlüssel öffnet nichts');
assertAb19b(OrderJobCustomerStatusService::viewForPlainToken('') === null, 'Leerer Schlüssel öffnet nichts');

$html = ab19bRenderPublic(true, $viewData);
assertAb19b(str_contains($html, 'Montage Dach'), 'Gerenderte Seite zeigt die Bezeichnung');
assertAb19b(str_contains($html, 'In Arbeit'), 'Gerenderte Seite zeigt den Stand');
assertAb19b(str_contains($html, '28.12.2026'), 'Gerenderte Seite zeigt den Termin');
assertAb19b(str_contains($html, 'Beispielbetrieb'), 'Gerenderte Seite zeigt den Firmennamen der Instanz');
assertAb19b(str_contains($html, 'noindex'), 'Gerenderte Seite ist nicht für Suchmaschinen');
assertAb19b(!str_contains($html, 'Bert Büro'), 'Gerenderte Seite zeigt keinen Namen der Mitarbeitenden');
assertAb19b(!str_contains($html, 'Kunde Süd'), 'Gerenderte Seite zeigt keinen Kundennamen');
assertAb19b(!str_contains($html, '999,00'), 'Gerenderte Seite zeigt keinen Betrag');
assertAb19b(!str_contains($html, 'Interne Notiz'), 'Gerenderte Seite zeigt keine interne Notiz');
assertAb19b(!str_contains($html, 'Dichtheit geprüft'), 'Gerenderte Seite zeigt kein Abnahmekriterium');
assertAb19b(!str_contains($html, 'nachweis-intern.jpg'), 'Gerenderte Seite zeigt kein Foto');
assertAb19b(!str_contains($html, '22.12.2026'), 'Ohne Einsatz zeigt die Seite die Kalenderzeit nicht');
assertAb19b(!str_contains($html, '/login'), 'Gerenderte Seite verlangt kein Login');
assertAb19b(!str_contains($html, 'AB19'), 'Gerenderte Seite ohne Plan-Code');
assertAb19b(!str_contains($html, $plain), 'Gerenderte Seite wiederholt den Schlüssel nicht');

$closedHtml = ab19bRenderPublic(false, null);
assertAb19b(str_contains($closedHtml, OrderJobCustomerStatusService::CLOSED_MESSAGE), 'Ungültiger Link zeigt den geschlossenen Hinweis');
assertAb19b(!str_contains($closedHtml, 'Montage Dach'), 'Geschlossene Seite zeigt die Bezeichnung nicht');
assertAb19b(!str_contains($closedHtml, 'In Arbeit'), 'Geschlossene Seite zeigt den Stand nicht');

SettingsStore::$stored['order_fulfillment']['modules']['dispatch'] = true;
$withDispatch = OrderJobCustomerStatusService::viewForPlainToken($plain);
assertAb19b(is_array($withDispatch), 'Mit Einsatz bleibt der Schlüssel gültig');
assertAb19b(in_array('22.12.2026 09:30', $withDispatch['appointments'] ?? [], true), 'Einsatz zeigt die Kalenderzeit');
$dispatchDump = (string) json_encode($withDispatch);
assertAb19b(!str_contains($dispatchDump, 'Einsatz Person'), 'Kalenderzeit ohne Namen der Person');
assertAb19b(!str_contains($dispatchDump, 'Kalendernotiz'), 'Kalendernotiz bleibt intern');
$dispatchHtml = ab19bRenderPublic(true, $withDispatch);
assertAb19b(str_contains($dispatchHtml, '22.12.2026 09:30'), 'Gerenderte Seite zeigt die Kalenderzeit');
assertAb19b(!str_contains($dispatchHtml, 'Einsatz Person'), 'Gerenderte Seite zeigt die Person nicht');

$expiredPlain = bin2hex(random_bytes(32));
$insertExpired = Database::pdo()->prepare(
    'INSERT INTO dg_order_job_customer_tokens (job_id, token_hash, expires_at, created_by)
     VALUES (:job, :hash, :expires, 9)'
);
$insertExpired->execute([
    'job' => $jobId,
    'hash' => hash('sha256', $expiredPlain),
    'expires' => '2020-01-01 23:59:59',
]);
assertAb19b(OrderJobCustomerStatusService::viewForPlainToken($expiredPlain) === null, 'Abgelaufener Schlüssel öffnet die Seite nicht');

OrderJobCustomerTokenService::revoke($jobId, (int) $created['id'], 9);
assertAb19b(OrderJobCustomerStatusService::viewForPlainToken($plain) === null, 'Widerrufener Schlüssel öffnet die Seite nicht');

$second = OrderJobCustomerTokenService::create($jobId, $expiry, 9);
$secondPlain = (string) ($second['token'] ?? '');
assertAb19b(is_array(OrderJobCustomerStatusService::viewForPlainToken($secondPlain)), 'Neuer Schlüssel öffnet die Seite');

SettingsStore::$stored['order_fulfillment']['modules']['customer_status'] = false;
assertAb19b(OrderJobCustomerStatusService::viewForPlainToken($secondPlain) === null, 'Baustein aus schließt die Seite');
assertAb19b(
    (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_customer_tokens')->fetchColumn() === 3,
    'Baustein aus lässt die gespeicherten Schlüssel'
);
SettingsStore::$stored['order_fulfillment']['modules']['customer_status'] = true;
assertAb19b(is_array(OrderJobCustomerStatusService::viewForPlainToken($secondPlain)), 'Baustein wieder an öffnet den alten Schlüssel');

$workStatus = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = ' . $work)->fetchColumn();
assertAb19b($workStatus === 'sent', 'Öffentliche Seite lässt den Belegstatus');
$jobStatus = (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = ' . $jobId)->fetchColumn();
assertAb19b($jobStatus === 'in_progress', 'Öffentliche Seite ändert den Bearbeitungsstand nicht');

$admin = new User(1, 'admin', 'Admin', '', ['administrator'], true);
$orderJobFile = OrderJobService::fileById($jobId);
$orderJobCanOpenVoucher = false;
$orderJobCanOpenContact = false;
$orderJobCustomerTokenOnce = $secondPlain;
$flash = null;
$dbConnected = true;
$user = $admin;
ob_start();
require $root . '/views/modules/auftrag.php';
$akteHtml = (string) ob_get_clean();
$expectedUrl = 'https://beispiel.test/kundenstand?token=' . rawurlencode($secondPlain);
assertAb19b(str_contains($akteHtml, $expectedUrl), 'Gerenderte Akte zeigt den Link einmal');
assertAb19b(str_contains($akteHtml, $secondPlain), 'Gerenderte Akte zeigt den Schlüssel einmal');
assertAb19b(!str_contains($akteHtml, 'AB19'), 'Gerenderte Akte ohne Plan-Code');

$orderJobCustomerTokenOnce = '';
ob_start();
require $root . '/views/modules/auftrag.php';
$laterHtml = (string) ob_get_clean();
assertAb19b(!str_contains($laterHtml, $secondPlain), 'Späterer Abruf zeigt den Schlüssel nicht mehr');
assertAb19b(!str_contains($laterHtml, $expectedUrl), 'Späterer Abruf zeigt den Link nicht mehr');

$url = OrderJobCustomerStatusService::publicUrl($secondPlain);
assertAb19b($url === $expectedUrl, 'Link nutzt die öffentliche Adresse der Instanz');

echo "AB19b Selftest bestanden.\n";
exit(0);
