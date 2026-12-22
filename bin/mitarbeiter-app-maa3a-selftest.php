<?php
declare(strict_types=1);

/**
 * MAA3a — Staff-API schreibt eine Bemerkung am eigenen offenen Auftrag.
 * Nur anhängen. Ohne fremde Instanz-DB. Noch keine Abnahme, kein Foto, kein Standwechsel.
 *
 * Usage: php bin/mitarbeiter-app-maa3a-selftest.php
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

function assertMaa3a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$migration = '195_order_job_event_contact.sql';
$migrationPath = $root . '/database/migrations/' . $migration;
assertMaa3a(is_file($migrationPath), $migration . ' ist vorhanden');
assertMaa3a(is_file($root . '/database/migrations/194_order_job_assignees.sql'), 'Vorgänger 194 ist vorhanden');

$files = glob($root . '/database/migrations/*.sql') ?: [];
assertMaa3a(
    count(array_filter($files, static fn (string $file): bool => str_starts_with(basename($file), '195_'))) === 1,
    'genau eine Migration 195'
);

$sql = (string) file_get_contents($migrationPath);
assertMaa3a(str_contains($sql, 'created_by_contact_id'), 'Kontakt steht am Ereignis');
assertMaa3a(str_contains($sql, 'dg_order_job_events'), 'Spalte gehört zur bestehenden Historie');
assertMaa3a(!preg_match('/\bupdated_at\b/', preg_replace('/--.*$/m', '', $sql) ?? ''), 'Historie ohne updated_at');
assertMaa3a(!preg_match('/\bINSERT\b/i', $sql), 'kein Backfill');
assertMaa3a(!preg_match('/\bDELETE\s+FROM\b/i', $sql), 'Migration löscht keine Zeilen');
assertMaa3a(!preg_match('/dg_team_asset_holders|dg_team_asset_location_events/', $sql), 'kein Inventarschema');

$runner = (string) file_get_contents($root . '/src/Database/MigrationRunner.php');
assertMaa3a(substr_count($runner, $migration) >= 2, 'MigrationRunner kennt 195 in Heuristik und bekannten IDs');
assertMaa3a(str_contains($runner, "columnExists(\$pdo, 'dg_order_job_events', 'created_by_contact_id')"), 'Heuristik prüft den Kontakt am Ereignis');

$apiPath = $root . '/src/Mobile/MobileStaffApi.php';
$api = (string) file_get_contents($apiPath);
assertMaa3a(str_contains($api, "\$jobPath === 'notes'"), 'Bemerkung hat einen eigenen Pfad');
assertMaa3a(str_contains($api, "REQUEST_METHOD'] ?? '') === 'POST'"), 'Bemerkung ist ein POST');
assertMaa3a(str_contains($api, 'OrderJobService::appendStaffNote'), 'POST schreibt über den Auftragdienst');
assertMaa3a(str_contains($api, "MobileApi::fail(404, 'Auftrag nicht gefunden.'"), 'fremder Kopf antwortet mit 404');
assertMaa3a(!preg_match('/DELETE\s+FROM\s+dg_order_job_events/i', $api), 'App löscht keine Bemerkung');
assertMaa3a(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $api), 'Staff-API ohne Tenant-Hardcode');

$service = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
assertMaa3a(str_contains($service, 'function appendStaffNote('), 'Auftragdienst hängt die Bemerkung an');
assertMaa3a(str_contains($service, "'kind' => 'note'"), 'Ereignisart ist note');
assertMaa3a(str_contains($service, 'created_by_contact_id'), 'Person ist der Kontakt');
assertMaa3a(str_contains($service, 'Bitte eine Bemerkung eingeben.'), 'leerer Text wird abgelehnt');
assertMaa3a(!preg_match('/DELETE\s+FROM\s+dg_order_job_events/i', $service), 'Dienst löscht keine Historie');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertMaa3a(str_contains($view, "OrderUiText::shown('Bemerkung')"), 'CRM-Akte zeigt die Bemerkung');
assertMaa3a(str_contains($view, "(\$row['kind'] ?? '') !== 'note'"), 'Historie zeigt den Bemerkungstext');
assertMaa3a(str_contains($view, 'jede Bemerkung bleibt mit Person und Zeitpunkt lesbar.'), 'Hinweis nennt die Bemerkung');

$de = json_decode((string) file_get_contents($root . '/locales/de/orders.json'), true);
$en = json_decode((string) file_get_contents($root . '/locales/en/orders.json'), true);
assertMaa3a(is_array($de) && is_array($en), 'Auftragskatalog Deutsch und Englisch ist lesbar');
assertMaa3a(($de['crm.orders.bemerkung'] ?? '') === 'Bemerkung', 'Deutsch nennt die Bemerkung');
assertMaa3a(trim((string) ($en['crm.orders.bemerkung'] ?? '')) !== '' && ($en['crm.orders.bemerkung'] ?? '') !== 'Bemerkung', 'Englisch nennt die Bemerkung');

$plan = (string) file_get_contents($root . '/docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md');
assertMaa3a(preg_match('/\|\s*MAA3a\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA3a ab');
assertMaa3a(preg_match('/\|\s*MAA3b\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt die Abnahme der Staff-API ab');

assertMaa3a(preg_match('/\|\s*MAA3d\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt die Ausführung in der App ab');
$app = (string) file_get_contents($root . '/apps/mitarbeiter/lib/jobs_tab.dart');
assertMaa3a(str_contains($app, '/notes'), 'App schreibt die Bemerkung am eigenen Auftrag');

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
        (21, 101, 10, 'planned', 'Fremder Kopf'),
        (22, 102, 10, 'waiting', 'Geloester Kopf'),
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
    "INSERT INTO dg_order_job_events (job_id, kind, note, created_by) VALUES
        (20, 'note', 'Bitte Seiteneingang nutzen.', 1)"
);

$modulesOn = [
    'enabled' => true,
    'modules' => [
        'dispatch' => false,
        'time_material' => false,
        'equipment' => false,
        'checklist' => false,
    ],
];
SettingsStore::$values['order_fulfillment'] = $modulesOn;

$beforeStatus = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 100')->fetchColumn();
$beforeJob = (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 20')->fetchColumn();

$emptyRejected = false;
try {
    OrderJobService::appendStaffNote(20, 1, '   ');
} catch (InvalidArgumentException $e) {
    $emptyRejected = $e->getMessage() === 'Bitte eine Bemerkung eingeben.';
}
assertMaa3a($emptyRejected, 'leerer Text wird abgelehnt');
assertMaa3a(
    (int) Database::pdo()->query("SELECT COUNT(*) FROM dg_order_job_events WHERE job_id = 20 AND kind = 'note'")->fetchColumn() === 1,
    'abgelehnter Text schreibt keine Zeile'
);

assertMaa3a(OrderJobService::appendStaffNote(21, 1, 'Fremd') === null, 'fremder Kopf wird abgelehnt');
assertMaa3a(OrderJobService::appendStaffNote(22, 1, 'Geloest') === null, 'gelöster Kopf wird abgelehnt');
assertMaa3a(OrderJobService::appendStaffNote(20, 2, 'Anderer Kontakt') === null, 'anderer Kontakt schreibt nicht am fremden Kopf');

$closedRejected = false;
try {
    OrderJobService::appendStaffNote(23, 1, 'Nach Abschluss');
} catch (InvalidArgumentException $e) {
    $closedRejected = str_contains($e->getMessage(), 'keine Bemerkung mehr');
}
assertMaa3a($closedRejected, 'abgeschlossener Kopf nimmt keine Bemerkung');

$first = OrderJobService::appendStaffNote(20, 1, 'Schluessel liegt beim Empfang.');
assertMaa3a(is_array($first), 'eigene Bemerkung wird geschrieben');
assertMaa3a(($first['note'] ?? '') === 'Schluessel liegt beim Empfang.', 'Text steht in der Historie');
assertMaa3a(($first['actor'] ?? '') === 'Anna Beispiel', 'Person ist der Kontakt');
assertMaa3a(($first['kind'] ?? '') === 'note', 'Art bleibt note');
assertMaa3a(trim((string) ($first['created_at'] ?? '')) !== '', 'Zeitpunkt steht dabei');

$second = OrderJobService::appendStaffNote(20, 1, 'Bitte klingeln.');
assertMaa3a(is_array($second) && ($second['note'] ?? '') === 'Bitte klingeln.', 'zweiter Text wird angehängt');

$history = OrderJobService::historyForJob(20);
$notes = array_values(array_filter(
    $history,
    static fn (array $row): bool => (string) ($row['kind'] ?? '') === 'note'
));
assertMaa3a(count($notes) === 3, 'Historie behält jede Bemerkung');
assertMaa3a(($notes[0]['note'] ?? '') === 'Bitte Seiteneingang nutzen.', 'erste Bemerkung bleibt');
assertMaa3a(($notes[0]['actor'] ?? '') === 'Büro Beispiel', 'CRM-Bemerkung nennt weiter den Benutzer');
assertMaa3a(($notes[1]['note'] ?? '') === 'Schluessel liegt beim Empfang.', 'zweiter Text lässt den ersten stehen');
assertMaa3a(($notes[2]['note'] ?? '') === 'Bitte klingeln.', 'neuer Text steht dahinter');
assertMaa3a(($notes[1]['kind_label'] ?? '') === 'Bemerkung', 'Historie nennt die Art Bemerkung');

$file = MobileStaffApi::jobFilePayload(1, 20);
$fileNotes = is_array($file) ? ($file['notes'] ?? null) : null;
assertMaa3a(is_array($fileNotes) && count($fileNotes) === 3, 'Akte liest alle Bemerkungen');
assertMaa3a(($fileNotes[1]['actor'] ?? '') === 'Anna Beispiel', 'Akte nennt den Kontakt');
assertMaa3a(($fileNotes[2]['text'] ?? '') === 'Bitte klingeln.', 'Akte zeigt den zweiten Text');

$contactId = (int) Database::pdo()->query(
    "SELECT created_by_contact_id FROM dg_order_job_events WHERE note = 'Bitte klingeln.'"
)->fetchColumn();
assertMaa3a($contactId === 1, 'Ereignis speichert den Kontakt');
$createdBy = Database::pdo()->query(
    "SELECT created_by FROM dg_order_job_events WHERE note = 'Bitte klingeln.'"
)->fetchColumn();
assertMaa3a($createdBy === null || (int) $createdBy === 0, 'Bemerkung der App setzt keinen CRM-Benutzer');

assertMaa3a(
    (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = 100')->fetchColumn() === $beforeStatus,
    'Belegstatus bleibt'
);
assertMaa3a(
    (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 20')->fetchColumn() === $beforeJob,
    'Bearbeitungsstand bleibt'
);

SettingsStore::$values['order_fulfillment'] = ['enabled' => false];
assertMaa3a(OrderJobService::appendStaffNote(20, 1, 'Schalter aus') === null, 'Hauptswitch aus schreibt nicht');

echo "MAA3a Selftest bestanden.\n";
