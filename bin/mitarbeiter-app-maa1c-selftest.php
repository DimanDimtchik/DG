<?php
declare(strict_types=1);

/**
 * MAA1c — Staff-API Liste der eigenen Aufträge. Ohne fremde Instanz-DB.
 * Keine Akte, keine App-Maske.
 *
 * Usage: php bin/mitarbeiter-app-maa1c-selftest.php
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
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}

function assertMaa1c(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$apiPath = $root . '/src/Mobile/MobileStaffApi.php';
assertMaa1c(is_file($apiPath), 'Staff-API ist vorhanden');
assertMaa1c(is_file($root . '/database/migrations/194_order_job_assignees.sql'), 'Schema der Zuweisung ist vorhanden');

$api = (string) file_get_contents($apiPath);
assertMaa1c(str_contains($api, "\$head === 'jobs'"), 'Staff-API kennt den Auftragsbereich');
assertMaa1c(str_contains($api, "\$sub === ''"), 'Liste ohne Aktenkennung');
assertMaa1c(str_contains($api, "REQUEST_METHOD'] ?? '') === 'GET'"), 'Liste ist ein GET');
assertMaa1c(str_contains($api, 'jobsPayload'), 'Liste baut die eigene Antwort');
assertMaa1c(str_contains($api, 'OrderFulfillmentSettings::isEnabled'), 'Hauptswitch wird gelesen');
assertMaa1c(str_contains($api, 'Die Auftragsbearbeitung ist aus.'), 'Hinweis bei ausgeschaltetem Hauptswitch');
assertMaa1c(str_contains($api, 'released_at IS NULL'), 'nur offene Zuweisungen');
assertMaa1c(str_contains($api, 'a.contact_id = :contact'), 'nur der angemeldete Kontakt');
assertMaa1c(!str_contains($api, "jobs/{id}"), 'noch keine Akte');
assertMaa1c(!preg_match('/\$head === \'jobs\' && \$sub !== \'\'/', $api), 'Aktenroute fehlt in diesem Schritt');
$jobsStart = strpos($api, 'function jobsPayload(');
$jobsSlice = $jobsStart === false ? '' : substr($api, $jobsStart);
assertMaa1c($jobsSlice !== '', 'Listenantwort ist vorhanden');
assertMaa1c(!preg_match('/\b(amount|price|margin|labor_rate|netto|brutto)\b/i', $jobsSlice), 'Auftragsliste nennt keine Beträge');
assertMaa1c(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $api), 'Staff-API ohne Tenant-Hardcode');

$index = (string) file_get_contents($root . '/index.php');
assertMaa1c(!str_contains($index, '/api/mobile/staff/jobs'), 'Liste liegt in der Staff-API, nicht in index.php');

$appDir = $root . '/apps/mitarbeiter/lib';
$appHit = false;
if (is_dir($appDir)) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($appDir));
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'dart') {
            continue;
        }
        $src = (string) file_get_contents($file->getPathname());
        if (str_contains($src, '/api/mobile/staff/jobs')) {
            $appHit = true;
            break;
        }
    }
}
assertMaa1c(!$appHit, 'noch keine App-Maske für die Auftragsliste');

require $root . '/src/Settings/OrderFulfillmentSettings.php';
require $root . '/src/Order/OrderJobRepository.php';
require $root . '/src/Order/OrderJobService.php';
require $root . '/src/Mobile/MobileStaffApi.php';

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

Database::pdo()->exec(
    'CREATE TABLE dg_vouchers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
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
    'CREATE TABLE dg_order_jobs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        root_voucher_id INTEGER NOT NULL,
        contact_id INTEGER NULL,
        fulfillment_status TEXT NOT NULL DEFAULT \'new\',
        owner_user_id INTEGER NULL,
        due_date TEXT NULL,
        title TEXT NOT NULL DEFAULT \'\'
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
    "INSERT INTO dg_contacts (id, company_name, display_name) VALUES
        (1, '', 'Anna Beispiel'),
        (2, '', 'Bernd Beispiel'),
        (10, 'Kunde Nord', 'Kunde Nord'),
        (11, '', 'Kunde Sued')"
);
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, delivery_date, invoice_number) VALUES
        (100, '2026-12-30', 'AB-100'),
        (101, '2026-12-28', 'AB-101'),
        (102, NULL, 'AB-102'),
        (103, NULL, 'AB-103'),
        (104, NULL, 'AB-104')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, due_date, title) VALUES
        (20, 100, 10, 'in_progress', '2026-12-24', 'Eigener offener Kopf'),
        (21, 101, 11, 'planned', NULL, 'Fremder Kopf'),
        (22, 102, 10, 'waiting', '2026-12-26', 'Geloester Kopf'),
        (23, 103, 10, 'closed', '2026-12-20', 'Abgeschlossener Kopf'),
        (24, 104, 10, 'cancelled', '2026-12-21', 'Abgebrochener Kopf')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_assignees (job_id, contact_id, released_at) VALUES
        (20, 1, NULL),
        (21, 2, NULL),
        (22, 1, '2026-12-22 10:00:00'),
        (23, 1, NULL),
        (24, 1, NULL)"
);

SettingsStore::$values['order_fulfillment'] = ['enabled' => false];
$off = MobileStaffApi::jobsPayload(1);
assertMaa1c(($off['enabled'] ?? true) === false, 'Hauptswitch aus setzt enabled false');
assertMaa1c(($off['jobs'] ?? null) === [], 'Hauptswitch aus liefert eine leere Liste');
assertMaa1c(
    str_contains((string) ($off['message'] ?? ''), 'Auftragsbearbeitung')
        && str_contains((string) ($off['message'] ?? ''), 'aus'),
    'Hauptswitch aus nennt den Hinweis'
);
$offJson = json_encode($off, JSON_UNESCAPED_UNICODE);
assertMaa1c(is_string($offJson) && !preg_match('/\b(amount|price|margin|EUR|€)\b/u', $offJson), 'Hinweis ohne Beträge');

SettingsStore::$values['order_fulfillment'] = ['enabled' => true];
$own = MobileStaffApi::jobsPayload(1);
assertMaa1c(($own['enabled'] ?? false) === true, 'Hauptswitch an setzt enabled true');
$jobs = $own['jobs'] ?? null;
assertMaa1c(is_array($jobs), 'eigene Liste ist lesbar');
$ids = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $jobs);
assertMaa1c($ids === [20], 'nur der eigene offene Kopf steht in der Liste');
assertMaa1c(!in_array(21, $ids, true), 'fremder Kopf fehlt');
assertMaa1c(!in_array(22, $ids, true), 'gelöste Zuweisung fehlt');
assertMaa1c(!in_array(23, $ids, true), 'Abschluss fehlt in der offenen Liste');
assertMaa1c(!in_array(24, $ids, true), 'Abbruch fehlt in der offenen Liste');

$first = $jobs[0] ?? [];
assertMaa1c((int) ($first['id'] ?? 0) === 20, 'Kennung des eigenen Kopfes');
assertMaa1c(($first['title'] ?? '') === 'Eigener offener Kopf', 'Bezeichnung des eigenen Kopfes');
assertMaa1c(($first['status'] ?? '') === 'in_progress', 'Standschlüssel des eigenen Kopfes');
assertMaa1c(($first['status_label'] ?? '') === 'In Arbeit', 'Stand des eigenen Kopfes');
assertMaa1c(($first['due_date'] ?? '') === '2026-12-24', 'Frist des eigenen Kopfes');
assertMaa1c(($first['customer'] ?? '') === 'Kunde Nord', 'Kunde des eigenen Kopfes');
foreach (['amount', 'price', 'margin', 'labor_rate', 'total', 'net', 'gross'] as $forbidden) {
    assertMaa1c(!array_key_exists($forbidden, $first), 'Liste ohne Feld ' . $forbidden);
}

$other = MobileStaffApi::jobsPayload(2);
$otherIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $other['jobs'] ?? []);
assertMaa1c($otherIds === [21], 'anderer Kontakt sieht nur den eigenen Kopf');

$none = MobileStaffApi::jobsPayload(99);
assertMaa1c(($none['jobs'] ?? null) === [], 'Kontakt ohne Zuweisung erhält eine leere Liste');

echo "MAA1c Selftest bestanden.\n";
