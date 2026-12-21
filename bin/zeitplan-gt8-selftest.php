<?php
declare(strict_types=1);

/**
 * GT8 — Balken verschieben mit Bestätigung und Ereignis. Ohne fremde Instanz-DB.
 * Ohne Bestätigung keine Änderung. Eine Marke ohne Beginn setzt Beginn und Frist.
 * Eine brechende Abhängigkeit lehnt das Verschieben ab.
 * Verschieben ändert weder Belegstatus noch Lieferdatum und bucht nicht.
 *
 * Usage: php bin/zeitplan-gt8-selftest.php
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

function assertGt8(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertGt8(str_contains($autoload, 'OrderJobScheduleMoveService'), 'Autoload kennt den Verschiebedienst');

$service = (string) file_get_contents($root . '/src/Order/OrderJobScheduleMoveService.php');
assertGt8(str_contains($service, 'noch nicht bestätigt'), 'Ohne Bestätigung wird nicht gespeichert');
assertGt8(str_contains($service, 'assertStepKeepsLinks'), 'Verschieben prüft die Abhängigkeit');
assertGt8(str_contains($service, 'OrderJobScheduleService::save'), 'Vorgang schreibt über den Zeitraum');
assertGt8(str_contains($service, 'OrderJobStepService::save'), 'Schritt schreibt über den Schrittdienst');
assertGt8(str_contains($service, 'CalendarStaffRepository::isEmployeeAbsentOnDate'), 'Abwesenheit kommt aus der bestehenden Prüfung');
assertGt8(!preg_match('/UPDATE\s+dg_vouchers/i', $service), 'Dienst ändert keinen Beleg');
assertGt8(!preg_match('/document_status\s*=/', $service), 'Dienst setzt keinen Belegstatus');
assertGt8(!preg_match('/INSERT\s+INTO\s+dg_bookings/i', $service), 'Dienst legt keinen Termin an');
assertGt8(!preg_match('/\bGT\d/', $service), 'Dienst ohne Plan-Codes');

$partial = (string) file_get_contents($root . '/views/partials/auftrag-zeitplan-verschieben.php');
assertGt8(str_contains($partial, 'Verschieben bestätigen'), 'Bestätigung ist sichtbar');
assertGt8(str_contains($partial, 'Neue Tage prüfen'), 'Neue Tage werden zuerst geprüft');
assertGt8(str_contains($partial, 'dg-form-actions'), 'Bestätigen steht in der Aktionszeile');
assertGt8(str_contains($partial, 'schedule_move_confirmed'), 'Bestätigung ist ein eigenes Feld');
assertGt8(!preg_match('/\bGT\d/', $partial), 'Maske ohne Plan-Codes');
assertGt8(!preg_match('/<a\s+href="[^"]*"(?![^>]*\bdg-button\b)[^>]*>\s*Abbrechen\s*<\/a>/iu', $partial), 'Kein nackter Abbrechen-Link');

$overview = (string) file_get_contents($root . '/views/modules/auftraege-zeitplan.php');
assertGt8(str_contains($overview, 'Verschieben'), 'Übersicht bietet das Verschieben');
assertGt8(!str_contains($overview, 'dg_order_job_steps'), 'Übersicht liest keine Schritte');
assertGt8(!preg_match('/\bGT\d/', $overview), 'Übersicht ohne Plan-Codes');

$steps = (string) file_get_contents($root . '/views/partials/auftrag-zeitplan-schritte.php');
assertGt8(str_contains($steps, 'verschieben=schritt'), 'Akte verschiebt den Schrittbalken');
assertGt8(!preg_match('/\bGT\d/', $steps), 'Schritte ohne Plan-Codes');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertGt8(str_contains($view, 'verschieben=vorgang'), 'Akte verschiebt den Vorgangsbalken');
assertGt8(str_contains($view, 'Balken verschieben'), 'Akte nennt das Verschieben');
assertGt8(!preg_match('/\bGT\d/', $view), 'Akte ohne Plan-Codes');

$index = (string) file_get_contents($root . '/index.php');
assertGt8(str_contains($index, 'order_job_schedule_move_preview'), 'Routing prüft die neuen Tage');
assertGt8(str_contains($index, 'order_job_schedule_move_confirm'), 'Routing speichert erst nach Bestätigung');
assertGt8(str_contains($index, 'OrderJobScheduleMoveService::confirmJob'), 'Routing bestätigt den Vorgangsbalken');
assertGt8(str_contains($index, 'OrderJobScheduleMoveService::confirmStep'), 'Routing bestätigt den Schrittbalken');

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
    'CREATE TABLE dg_bookings (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        slot_datetime TEXT NOT NULL DEFAULT \'\',
        status TEXT NOT NULL DEFAULT \'gebucht\'
    )'
);
Database::pdo()->exec('CREATE TABLE dg_calendar_areas (id INTEGER PRIMARY KEY)');
Database::pdo()->exec(
    'CREATE TABLE dg_calendar_employees (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL DEFAULT \'\',
        contact_id INTEGER NOT NULL DEFAULT 0,
        user_id INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_calendar_employee_areas (
        employee_id INTEGER NOT NULL,
        area_id INTEGER NOT NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_calendar_employee_absences (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        employee_id INTEGER NOT NULL,
        start_date TEXT NOT NULL,
        end_date TEXT NOT NULL
    )'
);

Database::pdo()->exec("INSERT INTO dg_calendar_areas (id) VALUES (1)");
Database::pdo()->exec("INSERT INTO dg_users (id, display_name, username) VALUES (1, 'Prüfer', 'pruefer')");
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, document_kind, document_status, delivery_date, invoice_number) VALUES
        (10, 'work_order', 'open', '2026-12-31', 'AB-10'),
        (11, 'work_order', 'open', '2026-12-20', 'AB-11')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, fulfillment_status, owner_user_id, due_date, start_date, title) VALUES
        (1, 10, 'in_progress', 1, '2026-12-15', '2026-12-02', 'Zuschnitt'),
        (2, 11, 'new', 1, NULL, NULL, 'Marke')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_steps (id, job_id, title, start_date, end_date, sort_order) VALUES
        (21, 1, 'Sägen', '2026-12-03', '2026-12-06', 1),
        (22, 1, 'Kanten', '2026-12-07', '2026-12-09', 2),
        (23, 1, 'Nur Ende', NULL, '2026-12-12', 3)"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_step_links (id, job_id, predecessor_step_id, successor_step_id)
     VALUES (1, 1, 21, 22)"
);
Database::pdo()->exec("INSERT INTO dg_bookings (id, slot_datetime, status) VALUES (1, '2026-12-10 09:00:00', 'gebucht')");
Database::pdo()->exec("INSERT INTO dg_calendar_employees (id, name, contact_id, user_id) VALUES (7, 'Prüfer', 0, 1)");
Database::pdo()->exec(
    "INSERT INTO dg_calendar_employee_absences (id, employee_id, start_date, end_date)
     VALUES (1, 7, '2026-12-18', '2026-12-18')"
);

$bookingCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_bookings')->fetchColumn();
$absenceBefore = (string) Database::pdo()->query(
    'SELECT start_date || end_date FROM dg_calendar_employee_absences WHERE id = 1'
)->fetchColumn();

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['gantt' => true],
];

$unconfirmed = false;
try {
    OrderJobScheduleMoveService::confirmJob(1, '2026-12-04', '2026-12-16', false, 1);
} catch (InvalidArgumentException $e) {
    $unconfirmed = str_contains($e->getMessage(), 'nicht bestätigt');
}
assertGt8($unconfirmed, 'Ohne Bestätigung wird der Vorgang nicht verschoben');
$job = OrderJobRepository::findById(1);
assertGt8(is_array($job) && ($job['start_date'] ?? '') === '2026-12-02', 'Unbestätigter Beginn bleibt');
assertGt8(is_array($job) && ($job['due_date'] ?? '') === '2026-12-15', 'Unbestätigte Frist bleibt');
assertGt8((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_events')->fetchColumn() === 0, 'Ohne Bestätigung kein Ereignis');

$preview = OrderJobScheduleMoveService::previewJob(1, '2026-12-04', '2026-12-16');
assertGt8(($preview['to_start'] ?? '') === '2026-12-04', 'Vorschau nennt den neuen Beginn');
assertGt8(($preview['to_end'] ?? '') === '2026-12-16', 'Vorschau nennt die neue Frist');
assertGt8(($preview['absence_hint'] ?? 'x') === '', 'Ohne Abwesenheit kein Hinweis');
$job = OrderJobRepository::findById(1);
assertGt8(is_array($job) && ($job['start_date'] ?? '') === '2026-12-02', 'Vorschau ändert den Beginn nicht');

$moved = OrderJobScheduleMoveService::confirmJob(1, '2026-12-04', '2026-12-16', true, 1);
assertGt8(($moved['start_date'] ?? '') === '2026-12-04', 'Bestätigter Beginn wird gespeichert');
assertGt8(($moved['own_due_date'] ?? '') === '2026-12-16', 'Bestätigte Frist wird gespeichert');
$events = OrderJobRepository::listEvents(1);
assertGt8(count($events) === 1, 'Verschieben schreibt ein Ereignis');
assertGt8(($events[0]['kind'] ?? '') === 'schedule', 'Vorgang schreibt das Ereignis schedule');

$voucher = OrderJobRepository::findVoucher(10);
assertGt8(is_array($voucher) && ($voucher['delivery_date'] ?? '') === '2026-12-31', 'Lieferdatum bleibt');
assertGt8(is_array($voucher) && ($voucher['document_status'] ?? '') === 'open', 'Belegstatus bleibt');

$late = false;
try {
    OrderJobScheduleMoveService::confirmJob(1, '2026-12-20', '2026-12-16', true, 1);
} catch (InvalidArgumentException $e) {
    $late = str_contains($e->getMessage(), 'nach der Frist');
}
assertGt8($late, 'Beginn nach der Frist wird abgelehnt');
$job = OrderJobRepository::findById(1);
assertGt8(is_array($job) && ($job['start_date'] ?? '') === '2026-12-04', 'Abgelehnter Beginn bleibt unverändert');

$markerPreview = false;
try {
    OrderJobScheduleMoveService::previewJob(2, '', '2026-12-22');
} catch (InvalidArgumentException $e) {
    $markerPreview = str_contains($e->getMessage(), 'keinen Beginn');
}
assertGt8($markerPreview, 'Marke ohne Beginn verlangt Beginn und Frist');
$markerJob = OrderJobRepository::findById(2);
assertGt8(is_array($markerJob) && ($markerJob['start_date'] ?? 'x') === '', 'Abgelehnte Marke erfindet keinen Beginn');

$markerMoved = OrderJobScheduleMoveService::confirmJob(2, '2026-12-18', '2026-12-22', true, 1);
assertGt8(($markerMoved['start_date'] ?? '') === '2026-12-18', 'Bestätigung der Marke setzt den Beginn');
assertGt8(($markerMoved['own_due_date'] ?? '') === '2026-12-22', 'Bestätigung der Marke setzt die Frist');
assertGt8(($markerMoved['shape'] ?? '') === 'bar', 'Aus der Marke wird ein Balken');
$markerVoucher = OrderJobRepository::findVoucher(11);
assertGt8(is_array($markerVoucher) && ($markerVoucher['delivery_date'] ?? '') === '2026-12-20', 'Lieferdatum der Marke bleibt');
assertGt8(is_array($markerVoucher) && ($markerVoucher['document_status'] ?? '') === 'open', 'Belegstatus der Marke bleibt');

$break = false;
try {
    OrderJobScheduleMoveService::confirmStep(1, 22, '2026-12-06', '2026-12-09', true, 1);
} catch (InvalidArgumentException $e) {
    $break = str_contains($e->getMessage(), 'Folgetag') || str_contains($e->getMessage(), 'Nachfolger');
}
assertGt8($break, 'Kante die brechen würde lehnt das Verschieben ab');
$successor = OrderJobStepService::findForJob(1, 22);
assertGt8(is_array($successor) && ($successor['start_date'] ?? '') === '2026-12-07', 'Abgelehnter Schritt bleibt');

$stepMoved = OrderJobScheduleMoveService::confirmStep(1, 22, '2026-12-08', '2026-12-10', true, 1);
assertGt8(($stepMoved['start_date'] ?? '') === '2026-12-08', 'Bestätigter Schrittbeginn wird gespeichert');
assertGt8(($stepMoved['end_date'] ?? '') === '2026-12-10', 'Bestätigtes Schrittende wird gespeichert');
$stepEvents = array_values(array_filter(
    OrderJobRepository::listEvents(1),
    static fn (array $event): bool => ($event['kind'] ?? '') === 'step'
));
assertGt8($stepEvents !== [], 'Schritt verschieben schreibt das Ereignis step');

$markerStep = false;
try {
    OrderJobScheduleMoveService::previewStep(1, 23, '', '2026-12-14');
} catch (InvalidArgumentException $e) {
    $markerStep = str_contains($e->getMessage(), 'keinen Beginn');
}
assertGt8($markerStep, 'Schrittmarke verlangt Beginn und Ende');
$stepMarkerMoved = OrderJobScheduleMoveService::confirmStep(1, 23, '2026-12-11', '2026-12-14', true, 1);
assertGt8(($stepMarkerMoved['start_date'] ?? '') === '2026-12-11', 'Bestätigung der Schrittmarke setzt den Beginn');
assertGt8(($stepMarkerMoved['end_date'] ?? '') === '2026-12-14', 'Bestätigung der Schrittmarke setzt das Ende');

$absent = OrderJobScheduleMoveService::previewJob(1, '2026-12-16', '2026-12-18');
assertGt8(($absent['absence_hint'] ?? '') === OrderJobScheduleMoveService::ABSENCE_HINT, 'Abwesenheit am neuen Tag zeigt den Hinweis');
$absentSaved = OrderJobScheduleMoveService::confirmJob(1, '2026-12-16', '2026-12-18', true, 1);
assertGt8(($absentSaved['start_date'] ?? '') === '2026-12-16', 'Hinweis verhindert das Speichern nicht');
assertGt8(($absentSaved['own_due_date'] ?? '') === '2026-12-18', 'Neue Frist trotz Abwesenheit gespeichert');

assertGt8(
    (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_bookings')->fetchColumn() === $bookingCount,
    'Verschieben legt keinen Termin an'
);
assertGt8(
    (string) Database::pdo()->query('SELECT start_date || end_date FROM dg_calendar_employee_absences WHERE id = 1')->fetchColumn() === $absenceBefore,
    'Hinweis überschreibt die Abwesenheit nicht'
);
$voucherAfter = OrderJobRepository::findVoucher(10);
assertGt8(is_array($voucherAfter) && ($voucherAfter['delivery_date'] ?? '') === '2026-12-31', 'Lieferdatum bleibt nach dem Verschieben');
assertGt8(is_array($voucherAfter) && ($voucherAfter['document_status'] ?? '') === 'open', 'Belegstatus bleibt nach dem Verschieben');
$jobAfter = OrderJobRepository::findById(1);
assertGt8(is_array($jobAfter) && ($jobAfter['fulfillment_status'] ?? '') === 'in_progress', 'Bearbeitungsstand bleibt');

$screen = OrderJobScheduleMoveService::screen(1, 'job', 0, '2026-12-16', '2026-12-18', true);
assertGt8(is_array($screen) && !empty($screen['show_confirm']), 'Bestätigungsmaske zeigt die neuen Tage');
$fmtDate = static function (string $iso): string {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) !== 1) {
        return $iso !== '' ? $iso : '—';
    }

    return $m[3] . '.' . $m[2] . '.' . $m[1];
};
$scheduleMove = $screen;
$scheduleMoveAction = '/app?page=auftrag&id=1';
$scheduleMoveCancel = '/app?page=auftrag&id=1';
$scheduleMoveHidden = [];
ob_start();
require $root . '/views/partials/auftrag-zeitplan-verschieben.php';
$html = (string) ob_get_clean();
assertGt8(str_contains($html, '16.12.2026') && str_contains($html, '18.12.2026'), 'Gerenderte Bestätigung zeigt die neuen Tage');
assertGt8(str_contains($html, 'Verschieben bestätigen'), 'Gerenderte Maske verlangt die Bestätigung');
assertGt8(str_contains($html, OrderJobScheduleMoveService::ABSENCE_HINT), 'Gerenderte Maske zeigt den Abwesenheitshinweis');
assertGt8(str_contains($html, 'dg-button'), 'Gerenderte Aktion ist ein Katalog-Button');
assertGt8(!str_contains($html, 'GT8'), 'Gerenderte Maske ohne Plan-Code');

$markerScreen = OrderJobScheduleMoveService::screen(2, 'job', 0, '', '', false);
assertGt8(is_array($markerScreen) && empty($markerScreen['marker']), 'Nach dem Setzen ist die Marke kein Hinweis mehr');

echo "GT8 Selftest bestanden.\n";
