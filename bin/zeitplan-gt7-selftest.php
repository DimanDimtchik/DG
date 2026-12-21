<?php
declare(strict_types=1);

/**
 * GT7 — Meilenstein- und Einsatzmarken, nur lesen. Ohne fremde Instanz-DB.
 * Baustein aus blendet die Marke. Ein offener Meilenstein erfindet keinen Tag.
 * Der Zeitplan legt keinen Termin an und ändert weder Lieferdatum noch Belegstatus.
 *
 * Usage: php bin/zeitplan-gt7-selftest.php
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

final class Csrf
{
    public static function token(): string
    {
        return 'test-token';
    }
}

$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
if (!defined('DG_INSTANCE_ROOT')) {
    define('DG_INSTANCE_ROOT', DG_ROOT);
}
require $root . '/src/autoload.php';

function assertGt7(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertGt7(str_contains($autoload, 'OrderJobScheduleMarkService'), 'Autoload kennt den Markendienst');

$service = (string) file_get_contents($root . '/src/Order/OrderJobScheduleMarkService.php');
assertGt7(str_contains($service, 'OrderJobMilestoneService::listForJob'), 'Dienst liest den Meilenstein');
assertGt7(str_contains($service, 'OrderJobDispatchService::listForJob'), 'Dienst liest den Einsatz');
assertGt7(!preg_match('/INSERT\s+INTO\s+dg_bookings/i', $service), 'Dienst legt keinen Termin an');
assertGt7(!preg_match('/UPDATE\s+dg_vouchers/i', $service), 'Dienst ändert keinen Beleg');
assertGt7(!preg_match('/document_status\s*=/', $service), 'Dienst setzt keinen Belegstatus');
assertGt7(!preg_match('/\bGT\d/', $service), 'Dienst ohne Plan-Codes');

$overview = (string) file_get_contents($root . '/views/modules/auftraege-zeitplan.php');
assertGt7(!str_contains($overview, 'OrderJobScheduleMarkService'), 'Übersicht bleibt ohne Marken');

$partial = (string) file_get_contents($root . '/views/partials/auftrag-zeitplan-schritte.php');
assertGt7(str_contains($partial, 'Meilenstein öffnen'), 'Klick führt zum Meilenstein');
assertGt7(str_contains($partial, 'Termin öffnen'), 'Klick führt zum Kalendertermin');
assertGt7(str_contains($partial, 'terminkalender&action=view'), 'Terminlink nutzt die bestehende Ansicht');
assertGt7(str_contains($partial, 'CrmDataTable::actionButton'), 'Öffnen ist ein Katalog-Button');
assertGt7(str_contains($partial, 'legt keinen Termin an'), 'Akte sagt, dass kein Termin entsteht');
assertGt7(!str_contains($partial, 'booking_save') && !str_contains($partial, 'order_job_booking'), 'Zeitplan legt keinen Termin an');
assertGt7(!preg_match('/\bGT\d/', $partial), 'Akte ohne Plan-Codes');
assertGt7(!preg_match('/<a\s+href="[^"]*"(?![^>]*\bdg-button\b)[^>]*>\s*(Meilenstein öffnen|Termin öffnen)\s*<\/a>/iu', $partial), 'Kein nackter Öffnen-Link');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertGt7(str_contains($view, 'OrderJobScheduleMarkService::listForJob'), 'Akte liest die Marken');
assertGt7(str_contains($view, 'id="meilenstein-'), 'Meilenstein hat ein Sprungziel');
assertGt7(str_contains($view, 'id="meilensteine"'), 'Meilensteinblock bleibt erreichbar');

$index = (string) file_get_contents($root . '/index.php');
assertGt7(!str_contains($index, 'order_job_schedule_booking'), 'Routing legt aus dem Zeitplan keinen Termin an');

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

Database::pdo()->exec(
    'CREATE TABLE dg_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        display_name TEXT NOT NULL DEFAULT \'\',
        username TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_contacts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        email TEXT NOT NULL DEFAULT \'\',
        email_2 TEXT NOT NULL DEFAULT \'\',
        phone_1 TEXT NOT NULL DEFAULT \'\',
        phone_2 TEXT NOT NULL DEFAULT \'\',
        display_name TEXT NOT NULL DEFAULT \'\',
        company_name TEXT NOT NULL DEFAULT \'\',
        first_name TEXT NOT NULL DEFAULT \'\',
        last_name TEXT NOT NULL DEFAULT \'\'
    )'
);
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
    'CREATE TABLE dg_order_jobs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        root_voucher_id INTEGER NOT NULL UNIQUE,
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
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_steps (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        title TEXT NOT NULL DEFAULT \'\',
        start_date TEXT NULL,
        end_date TEXT NULL,
        sort_order INTEGER NOT NULL DEFAULT 0,
        done_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_step_links (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        predecessor_step_id INTEGER NOT NULL,
        successor_step_id INTEGER NOT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_milestones (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        label TEXT NOT NULL DEFAULT \'\',
        is_reached INTEGER NOT NULL DEFAULT 0,
        reached_at TEXT NULL,
        reached_by INTEGER NULL,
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

Database::pdo()->exec("INSERT INTO dg_users (id, display_name, username) VALUES (1, 'Prüfer', 'pruefer')");
Database::pdo()->exec(
    "INSERT INTO dg_contacts (id, email, display_name, first_name, last_name)
     VALUES (1, 'kunde@example.test', 'Kunde Eins', 'Kunde', 'Eins')"
);
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, document_kind, document_status, contact_id, delivery_date, invoice_number)
     VALUES (10, 'work_order', 'open', 1, '2026-12-31', 'AB-10')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, due_date, start_date, title)
     VALUES (1, 10, 1, 'in_progress', '2026-12-15', '2026-12-02', 'Zuschnitt')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_milestones (id, job_id, label, is_reached, reached_at, reached_by, created_by)
     VALUES
        (31, 1, 'Rohbau fertig', 1, '2026-12-18 16:40:00', 1, 1),
        (32, 1, 'Abnahme offen', 0, NULL, NULL, 1)"
);
Database::pdo()->exec("INSERT INTO dg_calendar_employees (id, name, contact_id) VALUES (7, 'Einsatz Person', 70)");
Database::pdo()->exec(
    "INSERT INTO dg_bookings (id, employee_id, slot_datetime, customer_name, customer_email, status) VALUES
        (21, 7, '2026-12-22 09:00:00', 'Kunde Eins', 'kunde@example.test', 'gebucht'),
        (25, 7, '2026-12-25 10:00:00', 'Kunde Eins', 'kunde@example.test', 'storniert')"
);

$bookingCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_bookings')->fetchColumn();
$milestoneCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_milestones')->fetchColumn();

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'gantt' => true,
        'milestones' => false,
        'dispatch' => false,
    ],
];
assertGt7(OrderJobScheduleMarkService::listForJob(1) === [], 'Bausteine aus blenden die Marken');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'gantt' => false,
        'milestones' => true,
        'dispatch' => true,
    ],
];
assertGt7(OrderJobScheduleMarkService::listForJob(1) === [], 'Zeitplan aus blendet die Marken');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'gantt' => true,
        'milestones' => true,
        'dispatch' => false,
    ],
];
$onlyMilestones = OrderJobScheduleMarkService::listForJob(1);
$milestoneKinds = array_values(array_unique(array_map(
    static fn (array $row): string => (string) ($row['kind'] ?? ''),
    $onlyMilestones
)));
assertGt7($milestoneKinds === ['milestone'], 'Ohne Einsatz nur Meilensteinmarken');
assertGt7(count($onlyMilestones) === 2, 'Beide Meilensteine sind lesbar');

$reached = null;
$open = null;
foreach ($onlyMilestones as $row) {
    if ((int) ($row['id'] ?? 0) === 31) {
        $reached = $row;
    }
    if ((int) ($row['id'] ?? 0) === 32) {
        $open = $row;
    }
}
assertGt7(is_array($reached) && ($reached['marker_date'] ?? '') === '2026-12-18', 'Erreichter Meilenstein liegt auf dem Tag des Erreichens');
assertGt7(is_array($reached) && ($reached['shape'] ?? '') === 'marker', 'Erreichter Meilenstein ist eine Marke');
assertGt7(is_array($reached) && ($reached['status_label'] ?? '') === 'erreicht', 'Stand erreicht bleibt lesbar');
assertGt7(is_array($open) && ($open['marker_date'] ?? 'x') === '', 'Offener Meilenstein erfindet keinen Tag');
assertGt7(is_array($open) && ($open['shape'] ?? '') === 'none', 'Offener Meilenstein steht ohne Marke auf der Achse');
assertGt7(is_array($open) && ($open['hint'] ?? '') === 'ohne Termin', 'Offener Meilenstein nennt den fehlenden Tag');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'gantt' => true,
        'milestones' => false,
        'dispatch' => true,
    ],
];
$onlyDispatch = OrderJobScheduleMarkService::listForJob(1);
assertGt7(count($onlyDispatch) === 1, 'Stornierter Termin erscheint nicht');
assertGt7(($onlyDispatch[0]['kind'] ?? '') === 'dispatch', 'Einsatz ist eine Marke');
assertGt7(($onlyDispatch[0]['id'] ?? 0) === 21, 'Marke zeigt den bestehenden Termin');
assertGt7(($onlyDispatch[0]['marker_date'] ?? '') === '2026-12-22', 'Einsatz liegt auf dem Kalendertag');
assertGt7(str_contains((string) ($onlyDispatch[0]['label'] ?? ''), 'Einsatz Person'), 'Person kommt vom Kalender');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'gantt' => true,
        'milestones' => true,
        'dispatch' => true,
    ],
];
$chart = OrderJobStepService::chartForJob(1, 'tag', '2026-12-21');
assertGt7(($chart['from'] ?? '') <= '2026-12-18' && ($chart['to'] ?? '') >= '2026-12-22', 'Achse nimmt die Markentage auf');
$chartKinds = [];
$chartIds = [];
foreach ($chart['rows'] as $row) {
    $kind = (string) ($row['kind'] ?? '');
    if ($kind === 'milestone' || $kind === 'dispatch') {
        $chartKinds[] = $kind;
        $chartIds[] = (int) ($row['id'] ?? 0);
        assertGt7(($row['shape'] ?? '') === 'marker', 'Marke auf der Achse ist eine Marke');
        assertGt7((int) ($row['span'] ?? 0) === 1, 'Marke belegt einen Achsenplatz');
    }
}
assertGt7(in_array(31, $chartIds, true), 'Erreichter Meilenstein steht auf der Achse');
assertGt7(!in_array(32, $chartIds, true), 'Offener Meilenstein steht nicht auf der Achse');
assertGt7(in_array(21, $chartIds, true), 'Einsatz steht auf der Achse');
assertGt7(in_array('milestone', $chartKinds, true) && in_array('dispatch', $chartKinds, true), 'Achse zeigt beide Markenarten');

OrderJobScheduleMarkService::listForJob(1);
assertGt7(
    (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_bookings')->fetchColumn() === $bookingCount,
    'Lesen legt keinen Termin an'
);
assertGt7(
    (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_milestones')->fetchColumn() === $milestoneCount,
    'Lesen ändert keinen Meilenstein'
);
$voucher = OrderJobRepository::findVoucher(10);
assertGt7(is_array($voucher) && ($voucher['delivery_date'] ?? '') === '2026-12-31', 'Lieferdatum bleibt');
assertGt7(is_array($voucher) && ($voucher['document_status'] ?? '') === 'open', 'Belegstatus bleibt');
$job = OrderJobRepository::findById(1);
assertGt7(is_array($job) && ($job['start_date'] ?? '') === '2026-12-02', 'Beginn am Kopf bleibt');
assertGt7(is_array($job) && ($job['due_date'] ?? '') === '2026-12-15', 'Frist am Kopf bleibt');

$fmtDate = static function (string $iso): string {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) !== 1) {
        return $iso !== '' ? $iso : '—';
    }

    return $m[3] . '.' . $m[2] . '.' . $m[1];
};
$jobId = 1;
$orderJobStepChart = $chart;
$orderJobStepRows = OrderJobStepService::listForJob(1, '2026-12-21');
$orderJobStepLinks = [];
$orderJobStepEdit = null;
$orderJobScheduleMarks = OrderJobScheduleMarkService::listForJob(1);
$orderJobCanOpenCalendar = true;
ob_start();
require $root . '/views/partials/auftrag-zeitplan-schritte.php';
$html = (string) ob_get_clean();
assertGt7(str_contains($html, 'Rohbau fertig'), 'Gerenderte Marke zeigt den Meilenstein');
assertGt7(str_contains($html, 'ohne Termin'), 'Gerenderte Liste nennt den fehlenden Tag');
assertGt7(str_contains($html, '#meilenstein-31'), 'Gerenderter Klick führt zum Meilenstein');
assertGt7(str_contains($html, 'page=terminkalender&amp;action=view&amp;id=21') || str_contains($html, 'page=terminkalender&action=view&id=21'), 'Gerenderter Klick führt zum Termin');
assertGt7(str_contains($html, 'dg-button'), 'Gerenderte Aktion ist ein Katalog-Button');
assertGt7(!str_contains($html, 'GT7'), 'Gerenderte Akte ohne Plan-Code');
assertGt7(!str_contains($html, 'Termin anlegen'), 'Gerenderte Akte legt keinen Termin an');

$orderJobCanOpenCalendar = false;
ob_start();
require $root . '/views/partials/auftrag-zeitplan-schritte.php';
$htmlLocked = (string) ob_get_clean();
assertGt7(!str_contains($htmlLocked, 'page=terminkalender'), 'Ohne Kalenderrecht kein Terminlink');
assertGt7(str_contains($htmlLocked, 'Einsatz Person'), 'Einsatz bleibt ohne Kalenderrecht lesbar');

echo "GT7 Selftest bestanden.\n";
