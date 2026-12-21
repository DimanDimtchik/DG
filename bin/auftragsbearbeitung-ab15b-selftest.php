<?php
declare(strict_types=1);

/**
 * AB15b — Abwesenheitshinweis am Einsatztag. Ohne fremde Instanz-DB.
 * Hinweis nur lesen. Termin und Abwesenheit bleiben.
 *
 * Usage: php bin/auftragsbearbeitung-ab15b-selftest.php
 */

final class Ab15bSqlitePdo extends PDO
{
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (preg_match("/^SHOW TABLES LIKE '([^']+)'$/i", trim($query), $match) === 1) {
            $stmt = parent::prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name");
            $stmt->execute(['name' => $match[1]]);
            if ($fetchMode !== null) {
                $stmt->setFetchMode($fetchMode, ...$fetchModeArgs);
            }

            return $stmt;
        }
        if ($fetchMode === null) {
            return parent::query($query);
        }

        return parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
}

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
        ];
        if ($key === null) {
            return $config;
        }

        return $config[$key] ?? $default;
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

function assertAb15b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

date_default_timezone_set('Europe/Berlin');

$service = (string) file_get_contents($root . '/src/Order/OrderJobDispatchService.php');
assertAb15b(str_contains($service, 'CalendarStaffRepository::isEmployeeAbsentOnDate'), 'Einsatz liest die bestehende Abwesenheitsprüfung');
assertAb15b(!preg_match('/\b(INSERT INTO|UPDATE |DELETE FROM)\b/', $service), 'Einsatzdienst schreibt nicht');
assertAb15b(!str_contains($service, 'BookingRepository::save'), 'Einsatzdienst legt keinen Termin an');

$staff = (string) file_get_contents($root . '/src/Calendar/CalendarStaffRepository.php');
assertAb15b(str_contains($staff, 'function isEmployeeAbsentOnDate'), 'Kalenderprüfung der Abwesenheit bleibt die Quelle');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb15b(str_contains($view, 'absence_hint'), 'Akte zeigt den Abwesenheitshinweis');
assertAb15b(str_contains($view, 'Der Termin bleibt'), 'Akte sagt, dass der Termin bleibt');
assertAb15b(str_contains($view, 'dg-field-hint--warn'), 'Akte nutzt den Katalog-Hinweis');
assertAb15b(str_contains($view, "OrderUiText::e('Einsatz')") || str_contains($view, 'dg-subsection-title">Einsatz'), 'Akte behält den Abschnitt Einsatz');
assertAb15b(!str_contains($view, 'booking_save'), 'Akte legt keinen Kalendertermin an');
assertAb15b(!preg_match('/\bAB\d/', $view), 'Akte ohne Plan-Codes');

$index = (string) file_get_contents($root . '/index.php');
assertAb15b(!str_contains($index, 'order_job_dispatch'), 'Akte speichert keinen eigenen Einsatztermin');

Database::$pdo = new Ab15bSqlitePdo('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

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
Database::pdo()->exec('CREATE TABLE dg_calendar_areas (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL DEFAULT \'\')');
Database::pdo()->exec(
    'CREATE TABLE dg_calendar_employees (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL DEFAULT \'\',
        contact_id INTEGER NOT NULL DEFAULT 0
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
        absence_type TEXT NOT NULL DEFAULT \'other\',
        start_date TEXT NOT NULL,
        end_date TEXT NOT NULL,
        note TEXT NOT NULL DEFAULT \'\'
    )'
);

Database::pdo()->exec(
    "INSERT INTO dg_contacts (id, email, display_name, first_name, last_name)
     VALUES (1, 'kunde@example.test', 'Kunde Eins', 'Kunde', 'Eins')"
);
Database::pdo()->exec(
    "INSERT INTO dg_calendar_employees (id, name, contact_id) VALUES
        (7, 'Einsatz Person', 0),
        (8, 'Andere Person', 0)"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, title) VALUES (11, 101, 1, 'Auftrag Eins')"
);
Database::pdo()->exec(
    "INSERT INTO dg_bookings (id, employee_id, slot_datetime, customer_name, customer_email, status) VALUES
        (21, 7, '2026-12-21 09:00:00', 'Kunde Eins', 'kunde@example.test', 'gebucht'),
        (22, 7, '2026-12-22 11:30:00', 'Kunde Eins', 'kunde@example.test', 'bestätigt'),
        (27, 0, '2026-12-21 15:00:00', 'Kunde Eins', 'kunde@example.test', 'gebucht')"
);
Database::pdo()->exec(
    "INSERT INTO dg_calendar_employee_absences (id, employee_id, absence_type, start_date, end_date, note) VALUES
        (1, 7, 'vacation', '2026-12-21', '2026-12-21', 'Urlaub'),
        (2, 8, 'sick', '2026-12-22', '2026-12-22', 'Krank')"
);

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'dispatch' => true,
        'stats' => false,
        'time_material' => false,
        'equipment' => false,
    ],
];

$rows = OrderJobDispatchService::listForJob(11);
$byId = [];
foreach ($rows as $row) {
    $byId[(int) $row['id']] = $row;
}
assertAb15b(isset($byId[21], $byId[22], $byId[27]), 'Einsatzzeilen bleiben sichtbar');
assertAb15b(($byId[21]['absence_hint'] ?? '') === OrderJobDispatchService::ABSENCE_HINT, 'Abwesenheit derselben Person am Einsatztag zeigt den Hinweis');
assertAb15b(($byId[22]['absence_hint'] ?? 'x') === '', 'Anderer Tag derselben Person hat keinen Hinweis');
assertAb15b(($byId[27]['absence_hint'] ?? 'x') === '', 'Termin ohne Person hat keinen Abwesenheitshinweis');
assertAb15b(($byId[21]['status'] ?? '') === 'gebucht', 'Hinweis lässt den Kalenderstand');
assertAb15b(($byId[22]['status'] ?? '') === 'bestätigt', 'Termin ohne Abwesenheit behält den Stand');

$bookingCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_bookings')->fetchColumn();
$absenceCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_calendar_employee_absences')->fetchColumn();
$statusBefore = (string) Database::pdo()->query('SELECT status FROM dg_bookings WHERE id = 21')->fetchColumn();
$absenceBefore = (string) Database::pdo()->query('SELECT start_date || end_date || note FROM dg_calendar_employee_absences WHERE id = 1')->fetchColumn();
OrderJobDispatchService::listForJob(11);
assertAb15b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_bookings')->fetchColumn() === $bookingCount, 'Hinweis legt keinen Termin an und löscht keinen');
assertAb15b((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_calendar_employee_absences')->fetchColumn() === $absenceCount, 'Hinweis ändert die Abwesenheitsliste nicht');
assertAb15b((string) Database::pdo()->query('SELECT status FROM dg_bookings WHERE id = 21')->fetchColumn() === $statusBefore, 'Hinweis überschreibt den Termin nicht');
assertAb15b((string) Database::pdo()->query('SELECT start_date || end_date || note FROM dg_calendar_employee_absences WHERE id = 1')->fetchColumn() === $absenceBefore, 'Hinweis überschreibt die Abwesenheit nicht');
assertAb15b((string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 11')->fetchColumn() === 'new', 'Hinweis ändert den Bearbeitungsstand nicht');

$orderJobFile = [
    'id' => 11,
    'number' => 'AU-15',
    'title' => 'Auftrag Eins',
    'customer' => 'Kunde Eins',
    'owner' => '',
    'fulfillment_status' => 'new',
    'status_label' => 'Neu',
    'contact_id' => 1,
    'due_date' => '2026-12-21',
    'chain' => [],
    'history' => [],
    'next_statuses' => [],
];
$orderJobCanOpenVoucher = false;
$orderJobCanOpenContact = false;
$flash = null;
$dbConnected = true;
$user = null;
ob_start();
require $root . '/views/modules/auftrag.php';
$html = (string) ob_get_clean();
assertAb15b(str_contains($html, '21.12.2026 09:00'), 'Gerenderte Akte zeigt den Termin trotz Abwesenheit');
assertAb15b(str_contains($html, 'Einsatz Person'), 'Gerenderte Akte zeigt die Person');
assertAb15b(str_contains($html, OrderJobDispatchService::ABSENCE_HINT), 'Gerenderte Akte zeigt den Abwesenheitshinweis');
assertAb15b(str_contains($html, 'Der Termin bleibt, bis er im Kalender geändert wird'), 'Gerenderte Akte sagt, dass nichts still überschrieben wird');
assertAb15b(str_contains($html, '22.12.2026 11:30'), 'Gerenderte Akte zeigt den Termin ohne Abwesenheit');
assertAb15b(!str_contains($html, 'booking_save'), 'Gerenderte Akte hat kein Kalenderformular');

Database::pdo()->exec('DELETE FROM dg_calendar_employee_absences');
Database::pdo()->exec(
    'CREATE TABLE dg_time_absences (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        contact_id INTEGER NOT NULL,
        type TEXT NOT NULL DEFAULT \'vacation\',
        status TEXT NOT NULL DEFAULT \'requested\',
        date_from TEXT NOT NULL,
        date_to TEXT NOT NULL
    )'
);
Database::pdo()->exec("UPDATE dg_calendar_employees SET contact_id = 70 WHERE id = 7");
Database::pdo()->exec(
    "INSERT INTO dg_time_absences (contact_id, type, status, date_from, date_to) VALUES
        (70, 'vacation', 'requested', '2026-12-21', '2026-12-21'),
        (70, 'sick', 'approved', '2026-12-22', '2026-12-22')"
);
Database::pdo()->exec(
    "INSERT INTO dg_calendar_employee_absences (employee_id, absence_type, start_date, end_date)
     VALUES (7, 'vacation', '2026-12-21', '2026-12-21')"
);

$z4Rows = OrderJobDispatchService::listForJob(11);
$z4ById = [];
foreach ($z4Rows as $row) {
    $z4ById[(int) $row['id']] = $row;
}
assertAb15b(($z4ById[21]['absence_hint'] ?? 'x') === '', 'Nur beantragte Abwesenheit zeigt keinen Hinweis');
assertAb15b(($z4ById[22]['absence_hint'] ?? '') === OrderJobDispatchService::ABSENCE_HINT, 'Genehmigte Abwesenheit derselben Person zeigt den Hinweis');
assertAb15b((string) Database::pdo()->query('SELECT status FROM dg_time_absences WHERE status = \'approved\'')->fetchColumn() === 'approved', 'Hinweis lässt die genehmigte Abwesenheit');
assertAb15b((string) Database::pdo()->query('SELECT status FROM dg_bookings WHERE id = 22')->fetchColumn() === 'bestätigt', 'Hinweis überschreibt den Termin am Abwesenheitstag nicht');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'dispatch' => false,
        'stats' => false,
    ],
];
ob_start();
require $root . '/views/modules/auftrag.php';
$htmlOff = (string) ob_get_clean();
assertAb15b(!str_contains($htmlOff, 'dg-subsection-title">Einsatz'), 'Baustein aus blendet den Abschnitt Einsatz');
assertAb15b(!str_contains($htmlOff, OrderJobDispatchService::ABSENCE_HINT), 'Baustein aus blendet den Abwesenheitshinweis');

echo "AB15b Selftest bestanden.\n";
exit(0);
