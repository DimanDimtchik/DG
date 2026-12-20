<?php
declare(strict_types=1);

/**
 * AB15a — Termin und Person am Vorgang. Ohne fremde Instanz-DB.
 * Kalender bleibt Quelle. Kein Abwesenheitshinweis. Kein zweiter Kalender.
 *
 * Usage: php bin/auftragsbearbeitung-ab15a-selftest.php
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

function assertAb15a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

date_default_timezone_set('Europe/Berlin');

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertAb15a(str_contains($autoload, 'OrderJobDispatchService'), 'Autoload kennt den Einsatzdienst');

$defaults = OrderFulfillmentSettings::defaults();
assertAb15a(($defaults['modules']['dispatch'] ?? true) === false, 'Einsatz Standard aus');
assertAb15a(OrderFulfillmentSettings::moduleEnabled('dispatch') === false, 'Ohne Schalter ist Einsatz aus');

$repo = (string) file_get_contents($root . '/src/Booking/BookingRepository.php');
assertAb15a(str_contains($repo, 'function listForCustomerLookup'), 'Kalender wird gelesen');
$lookupFn = '';
if (preg_match('/function listForCustomerLookup\(.*?\n    \}/s', $repo, $match) === 1) {
    $lookupFn = $match[0];
}
assertAb15a($lookupFn !== '', 'Lesemethode des Kalenders ist auffindbar');
assertAb15a(!preg_match('/\b(INSERT INTO|UPDATE |DELETE FROM)\b/', $lookupFn), 'Kalenderlesen schreibt nicht');
assertAb15a(!str_contains($lookupFn, 'backfillMissingCodes'), 'Kalenderlesen vergibt keinen Code');

$service = (string) file_get_contents($root . '/src/Order/OrderJobDispatchService.php');
assertAb15a(!preg_match('/\b(INSERT INTO|UPDATE |DELETE FROM)\b/', $service), 'Einsatzdienst schreibt nicht');
assertAb15a(!str_contains($service, 'isEmployeeAbsentOnDate'), 'Einsatzdienst prüft keine Abwesenheit');
assertAb15a(!str_contains($service, 'BookingRepository::save'), 'Einsatzdienst legt keinen Termin an');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb15a(str_contains($view, 'OrderJobDispatchService::moduleOn'), 'Akte zeigt den Einsatz nur beim Baustein');
assertAb15a(str_contains($view, 'dg-subsection-title">Einsatz'), 'Akte hat den Abschnitt Einsatz');
assertAb15a(str_contains($view, 'Termin und Person kommen aus dem Terminkalender'), 'Akte nennt den Kalender als Quelle');
assertAb15a(str_contains($view, 'CrmDataTable::make'), 'Akte nutzt die Tabellenvorlage');
assertAb15a(str_contains($view, 'Termin öffnen'), 'Akte öffnet den bestehenden Termin');
assertAb15a(str_contains($view, 'dg-button'), 'Termin öffnen ist ein Katalog-Button');
assertAb15a(!str_contains($view, 'Abwesenheit') && !str_contains($view, 'abwesend'), 'Akte zeigt noch keinen Abwesenheitshinweis');
assertAb15a(!str_contains($view, 'booking_save'), 'Akte legt keinen Kalendertermin an');
assertAb15a(!preg_match('/\bAB\d/', $view), 'Akte ohne Plan-Codes');

$index = (string) file_get_contents($root . '/index.php');
assertAb15a(!str_contains($index, 'order_job_dispatch'), 'Akte speichert keinen eigenen Einsatztermin');
assertAb15a(str_contains($index, "page=terminkalender&action=view"), 'Bestehende Terminansicht bleibt');

Database::$pdo = new PDO('sqlite::memory:');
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
Database::pdo()->exec(
    'CREATE TABLE dg_calendar_employees (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL DEFAULT \'\',
        contact_id INTEGER NOT NULL DEFAULT 0
    )'
);

Database::pdo()->exec(
    "INSERT INTO dg_contacts (id, email, email_2, phone_1, display_name, first_name, last_name)
     VALUES
        (1, 'kunde@example.test', 'zweite@example.test', '0151 2345678', 'Kunde Eins', 'Kunde', 'Eins'),
        (2, 'anderer@example.test', '', '030 1111111', 'Anderer Kunde', 'Anderer', 'Kunde')"
);
Database::pdo()->exec(
    "INSERT INTO dg_calendar_employees (id, name, contact_id) VALUES (7, 'Einsatz Person', 70)"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, title) VALUES
        (11, 101, 1, 'Auftrag Eins'),
        (12, 102, NULL, 'Ohne Kunde')"
);
Database::pdo()->exec(
    "INSERT INTO dg_bookings (id, employee_id, slot_datetime, customer_name, customer_email, customer_phone, status) VALUES
        (21, 7, '2026-12-21 09:00:00', 'Kunde Eins', 'Kunde@example.test', '', 'gebucht'),
        (22, 7, '2026-12-22 11:30:00', 'Kunde Eins', 'zweite@example.test', '', 'bestätigt'),
        (23, 7, '2026-12-23 08:00:00', 'Kunde Eins', '', '01512345678', 'gebucht'),
        (24, 7, '2026-12-24 10:00:00', 'Anderer Kunde', 'anderer@example.test', '', 'gebucht'),
        (25, 7, '2026-12-25 10:00:00', 'Kunde Eins', 'kunde@example.test', '', 'storniert'),
        (26, 0, '2026-12-26 14:00:00', 'Fremd', '', '01512345678', 'gebucht')"
);

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'dispatch' => false,
        'stats' => false,
        'time_material' => false,
        'equipment' => false,
    ],
];
assertAb15a(OrderJobDispatchService::moduleOn() === false, 'Baustein aus blendet den Einsatz');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'dispatch' => true,
        'stats' => false,
        'time_material' => false,
        'equipment' => false,
    ],
];
assertAb15a(OrderJobDispatchService::moduleOn() === true, 'Baustein Einsatz ist an');

$rows = OrderJobDispatchService::listForJob(11);
$ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
assertAb15a($ids === [21, 22, 23], 'Vorgang zeigt die Termine des Kunden in Kalenderreihenfolge');
assertAb15a(($rows[0]['person'] ?? '') === 'Einsatz Person', 'Person kommt vom Kalendermitarbeiter');
assertAb15a(($rows[0]['slot_label'] ?? '') === '21.12.2026 09:00', 'Termin steht im bestehenden Datumsformat');
assertAb15a(($rows[1]['status_label'] ?? '') === 'Bestätigt', 'Kalenderstand bleibt lesbar');
assertAb15a(!in_array(24, $ids, true), 'Termin eines anderen Kunden erscheint nicht');
assertAb15a(!in_array(25, $ids, true), 'Stornierter Termin erscheint nicht als Einsatz');
assertAb15a(!in_array(26, $ids, true), 'Telefon allein ohne passenden Namen reicht nicht');

$withoutContact = OrderJobDispatchService::listForJob(12);
assertAb15a($withoutContact === [], 'Ohne Kundenkontakt keine Einsatzzeile');

$bookingCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_bookings')->fetchColumn();
$statusBefore = (string) Database::pdo()->query('SELECT status FROM dg_bookings WHERE id = 21')->fetchColumn();
OrderJobDispatchService::listForJob(11);
$bookingCountAfter = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_bookings')->fetchColumn();
$statusAfter = (string) Database::pdo()->query('SELECT status FROM dg_bookings WHERE id = 21')->fetchColumn();
$codeAfter = (string) Database::pdo()->query('SELECT booking_code FROM dg_bookings WHERE id = 21')->fetchColumn();
assertAb15a($bookingCountAfter === $bookingCount, 'Lesen legt keinen Termin an');
assertAb15a($statusAfter === $statusBefore && $statusAfter === 'gebucht', 'Lesen ändert den Kalenderstand nicht');
assertAb15a($codeAfter === '', 'Lesen vergibt keinen Buchungscode');

$jobStatus = (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 11')->fetchColumn();
assertAb15a($jobStatus === 'new', 'Lesen ändert den Bearbeitungsstand nicht');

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
assertAb15a(str_contains($html, 'Einsatz'), 'Gerenderte Akte zeigt den Einsatz');
assertAb15a(str_contains($html, '21.12.2026 09:00'), 'Gerenderte Akte zeigt den Termin');
assertAb15a(str_contains($html, 'Einsatz Person'), 'Gerenderte Akte zeigt die Person');
assertAb15a(str_contains($html, '22.12.2026 11:30'), 'Gerenderte Akte zeigt den zweiten Termin');
assertAb15a(!str_contains($html, 'Anderer Kunde'), 'Gerenderte Akte zeigt den fremden Termin nicht');
assertAb15a(!str_contains($html, 'Abwesenheit'), 'Gerenderte Akte hat keinen Abwesenheitshinweis');
assertAb15a(!str_contains($html, 'booking_save'), 'Gerenderte Akte hat kein Kalenderformular');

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
assertAb15a(!str_contains($htmlOff, 'dg-subsection-title">Einsatz'), 'Baustein aus blendet den Abschnitt Einsatz');
assertAb15a(!str_contains($htmlOff, '21.12.2026 09:00'), 'Baustein aus blendet den Termin');

echo "AB15a Selftest bestanden.\n";
exit(0);
