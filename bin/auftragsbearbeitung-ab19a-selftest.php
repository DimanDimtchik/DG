<?php
declare(strict_types=1);

/**
 * AB19a — Token für den Kundenstand. Ohne fremde Instanz-DB.
 * Anlegen, Ablauf, Widerruf. Gespeichert wird der Hash.
 * Klartext nur einmal. Noch keine öffentliche Seite.
 *
 * Usage: php bin/auftragsbearbeitung-ab19a-selftest.php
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

function assertAb19a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

function ab19aInsertVoucher(string $kind, ?int $parentId, string $status, string $number): int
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

$migrationName = '183_order_job_customer_tokens.sql';
$path = $root . '/database/migrations/' . $migrationName;
assertAb19a(is_file($path), $migrationName . ' ist vorhanden');
assertAb19a(is_file($root . '/database/migrations/182_order_job_milestones.sql'), 'Vorgänger 182 ist vorhanden');

$files = glob($root . '/database/migrations/*.sql') ?: [];
assertAb19a(
    count(array_filter($files, static fn (string $file): bool => str_starts_with(basename($file), '183_'))) === 1,
    'genau eine Migration 183'
);

$sql = (string) file_get_contents($path);
assertAb19a(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_order_job_customer_tokens'), 'Tabelle dg_order_job_customer_tokens');
foreach (['job_id', 'token_hash', 'expires_at', 'revoked_at', 'revoked_by', 'created_at', 'created_by'] as $column) {
    assertAb19a(str_contains($sql, $column), 'Tokenspalte ' . $column);
}
assertAb19a(str_contains($sql, 'token_hash CHAR(64) NOT NULL'), 'Hash hat 64 Zeichen');
assertAb19a(str_contains($sql, 'expires_at DATETIME NOT NULL'), 'Ablauf ist Pflicht');
assertAb19a(str_contains($sql, 'revoked_at DATETIME NULL'), 'Widerruf bleibt leer, solange gültig');
assertAb19a(str_contains($sql, 'UNIQUE KEY uq_order_job_customer_token_hash'), 'Hash ist eindeutig');
assertAb19a(str_contains($sql, 'ON DELETE RESTRICT'), 'Token bleibt am Kopf');
assertAb19a(!preg_match('/\btoken\b(?!_hash)/', $sql), 'Migration speichert keinen Klartext');
assertAb19a(!preg_match('/\bINSERT\b/i', $sql), 'kein Backfill');
assertAb19a(!preg_match('/\bDELETE\s+FROM\b/i', $sql), 'Migration löscht keine Zeilen');
assertAb19a(!preg_match('/\b(UPDATE|DELETE FROM|ALTER TABLE)\s+dg_(vouchers|order_jobs)\b/i', $sql), 'Migration ändert weder Beleg noch Kopf');

$runner = (string) file_get_contents($root . '/src/Database/MigrationRunner.php');
assertAb19a(substr_count($runner, $migrationName) >= 2, 'MigrationRunner kennt 183 in Heuristik und bekannten IDs');
assertAb19a(str_contains($runner, "tableExists(\$pdo, 'dg_order_job_customer_tokens')"), 'Heuristik prüft dg_order_job_customer_tokens');

$service = (string) file_get_contents($root . '/src/Order/OrderJobCustomerTokenService.php');
assertAb19a(str_contains($service, "hash('sha256'"), 'Dienst speichert den Hash');
assertAb19a(str_contains($service, 'random_bytes(32)'), 'Dienst erzeugt einen zufälligen Schlüssel');
assertAb19a(!preg_match('/\b(INSERT INTO dg_vouchers|INSERT INTO dg_journal|UPDATE dg_vouchers)\b/', $service), 'Dienst legt keinen Beleg an und bucht nicht');
assertAb19a(!preg_match('/error_log\s*\(/', $service), 'Dienst schreibt den Schlüssel nicht ins Log');
assertAb19a(!str_contains($service, 'kundenstand'), 'Dienst öffnet keine öffentliche Seite');

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertAb19a(str_contains($autoload, 'OrderJobCustomerTokenService'), 'Autoload kennt den Token-Dienst');

$akte = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb19a(str_contains($akte, 'OrderJobCustomerTokenService::canManage'), 'Akte zeigt den Kundenstand nur mit vollem Recht');
assertAb19a(str_contains($akte, 'dg-form-actions'), 'Akte legt den Schlüssel in dg-form-actions an');
assertAb19a(str_contains($akte, 'dg-button'), 'Akte nutzt Katalog-Buttons');
assertAb19a(!preg_match('/\bAB\d/', $akte), 'Akte ohne Plan-Codes');
assertAb19a(!str_contains($akte, 'order_job_customer_token_delete'), 'Akte löscht keinen Schlüssel');
assertAb19a(!str_contains($akte, 'token_hash'), 'Akte zeigt den Hash nicht');

$index = (string) file_get_contents($root . '/index.php');
assertAb19a(str_contains($index, 'OrderJobCustomerTokenService::create'), 'Akte legt den Schlüssel an');
assertAb19a(str_contains($index, 'OrderJobCustomerTokenService::revoke'), 'Akte widerruft den Schlüssel');
assertAb19a(str_contains($index, 'OrderJobCustomerTokenService::canManage'), 'Anlegen und Widerruf prüfen das volle Recht');
assertAb19a(str_contains($index, "'orderJobFile'"), 'Layout reicht die Akte durch');
assertAb19a(str_contains($index, "'orderJobCustomerTokenOnce'"), 'Layout reicht den einmaligen Schlüssel durch');
assertAb19a(!preg_match('/order_job_customer_token[\s\S]{0,500}Flash::set\([^)]*\$createdToken/', $index), 'Flash enthält den Klartext nicht');
assertAb19a(!str_contains($index, 'page=kundenstand'), 'noch keine öffentliche Seite');
assertAb19a(!is_file($root . '/views/kundenstand.php'), 'keine öffentliche Ansicht Kundenstand');
assertAb19a(!is_file($root . '/views/modules/kundenstand.php'), 'keine interne Ansicht Kundenstand');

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

Database::pdo()->exec("INSERT INTO dg_contacts (id, company_name) VALUES (21, 'Kunde Süd')");
Database::pdo()->exec("INSERT INTO dg_users (id, username, display_name) VALUES (9, 'bert', 'Bert Büro')");

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'board' => false,
        'stats' => false,
        'time_material' => false,
        'equipment' => false,
        'dispatch' => false,
        'checklist' => false,
        'milestones' => false,
        'customer_status' => true,
    ],
];

$work = ab19aInsertVoucher('work_order', null, 'sent', 'AU-19');
$job = OrderJobService::ensureForVoucher($work, 9);
assertAb19a(is_array($job), 'Kopf wird angelegt');
$jobId = (int) ($job['id'] ?? 0);
assertAb19a($jobId > 0, 'Kopf hat eine Nummer');

$admin = new User(1, 'admin', 'Admin', '', ['administrator'], true);
$partial = new User(3, 'teil', 'Teilrecht', '', ['mitarbeiter'], true);
assertAb19a(OrderJobCustomerTokenService::canManage($admin), 'Volles Recht darf den Kundenstand führen');
assertAb19a(!OrderJobCustomerTokenService::canManage($partial), 'Teilrecht darf den Kundenstand nicht führen');
assertAb19a(!OrderJobCustomerTokenService::canManage(null), 'Ohne Anmeldung kein Kundenstand');

$expiry = date('Y-m-d', strtotime('+14 days') ?: time());
$created = OrderJobCustomerTokenService::create($jobId, $expiry, 9);
$plain = (string) ($created['token'] ?? '');
assertAb19a(strlen($plain) === 64 && ctype_xdigit($plain), 'Anlegen gibt den Klartext einmal zurück');
assertAb19a((int) ($created['id'] ?? 0) > 0, 'Anlegen speichert die Zeile');

$stored = Database::pdo()->query('SELECT token_hash, expires_at, revoked_at FROM dg_order_job_customer_tokens WHERE id = ' . (int) $created['id'])->fetch(PDO::FETCH_ASSOC);
assertAb19a(is_array($stored), 'Zeile ist lesbar');
assertAb19a((string) ($stored['token_hash'] ?? '') === hash('sha256', $plain), 'Gespeichert ist der Hash');
assertAb19a((string) ($stored['token_hash'] ?? '') !== $plain, 'Klartext steht nicht in der Tabelle');
assertAb19a(str_starts_with((string) ($stored['expires_at'] ?? ''), $expiry), 'Ablaufdatum wird gespeichert');
assertAb19a(str_ends_with((string) ($stored['expires_at'] ?? ''), '23:59:59'), 'Schlüssel gilt bis zum Ende des Tages');
assertAb19a(trim((string) ($stored['revoked_at'] ?? '')) === '', 'Neuer Schlüssel ist nicht widerrufen');

$dump = (string) json_encode(Database::pdo()->query('SELECT * FROM dg_order_job_customer_tokens')->fetchAll(PDO::FETCH_ASSOC));
assertAb19a(!str_contains($dump, $plain), 'Tabelle enthält den Klartext nicht');

$rows = OrderJobCustomerTokenService::listForJob($jobId);
assertAb19a(count($rows) === 1, 'Ein Schlüssel steht am Vorgang');
assertAb19a(($rows[0]['status_label'] ?? '') === 'gültig', 'Neuer Schlüssel ist gültig');
$listDump = (string) json_encode($rows);
assertAb19a(!str_contains($listDump, $plain), 'Liste gibt den Klartext nicht zurück');
assertAb19a(!str_contains($listDump, (string) ($stored['token_hash'] ?? 'hash-fehlt')), 'Liste gibt den Hash nicht zurück');

assertAb19a(OrderJobCustomerTokenService::jobIdForPlainToken($plain) === $jobId, 'Gültiger Schlüssel findet den Auftrag');
assertAb19a(OrderJobCustomerTokenService::jobIdForPlainToken('00' . substr($plain, 2)) === null, 'Falscher Schlüssel findet nichts');
assertAb19a(OrderJobCustomerTokenService::jobIdForPlainToken('') === null, 'Leerer Schlüssel findet nichts');

$past = false;
try {
    OrderJobCustomerTokenService::create($jobId, date('Y-m-d', strtotime('-1 day') ?: time()), 9);
} catch (InvalidArgumentException $e) {
    $past = str_contains($e->getMessage(), 'Vergangenheit');
}
assertAb19a($past, 'Ablauf in der Vergangenheit wird abgelehnt');

$badDate = false;
try {
    OrderJobCustomerTokenService::create($jobId, '31.12.2026', 9);
} catch (InvalidArgumentException $e) {
    $badDate = str_contains($e->getMessage(), 'Ablaufdatum');
}
assertAb19a($badDate, 'Unlesbares Ablaufdatum wird abgelehnt');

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
assertAb19a(OrderJobCustomerTokenService::jobIdForPlainToken($expiredPlain) === null, 'Abgelaufener Schlüssel gilt nicht');
$afterExpiry = OrderJobCustomerTokenService::listForJob($jobId);
$expiredRow = null;
foreach ($afterExpiry as $row) {
    if (($row['expires_date'] ?? '') === '2020-01-01') {
        $expiredRow = $row;
    }
}
assertAb19a(is_array($expiredRow) && ($expiredRow['status_label'] ?? '') === 'abgelaufen', 'Liste zeigt den Ablauf');

OrderJobCustomerTokenService::revoke($jobId, (int) $created['id'], 9);
assertAb19a(OrderJobCustomerTokenService::jobIdForPlainToken($plain) === null, 'Widerrufener Schlüssel gilt nicht');
$revokedRows = OrderJobCustomerTokenService::listForJob($jobId);
$revokedLabel = '';
foreach ($revokedRows as $row) {
    if ((int) ($row['id'] ?? 0) === (int) $created['id']) {
        $revokedLabel = (string) ($row['status_label'] ?? '');
    }
}
assertAb19a($revokedLabel === 'widerrufen', 'Liste zeigt den Widerruf');
assertAb19a(count($revokedRows) === 2, 'Widerruf löscht die Zeile nicht');

$again = false;
try {
    OrderJobCustomerTokenService::revoke($jobId, (int) $created['id'], 9);
} catch (InvalidArgumentException $e) {
    $again = str_contains($e->getMessage(), 'schon widerrufen');
}
assertAb19a($again, 'Zweiter Widerruf wird abgelehnt');

$second = OrderJobCustomerTokenService::create($jobId, $expiry, 9);
$secondPlain = (string) ($second['token'] ?? '');
assertAb19a($secondPlain !== '' && $secondPlain !== $plain, 'Neuer Schlüssel ist ein anderer Klartext');
assertAb19a(OrderJobCustomerTokenService::jobIdForPlainToken($secondPlain) === $jobId, 'Zweiter Schlüssel ist gültig');

$_SESSION = [];
OrderJobCustomerTokenService::rememberOnce($jobId, $secondPlain);
assertAb19a(OrderJobCustomerTokenService::pullOnce($jobId) === $secondPlain, 'Einmalanzeige gibt den Klartext zurück');
assertAb19a(OrderJobCustomerTokenService::pullOnce($jobId) === '', 'Zweiter Abruf zeigt den Klartext nicht mehr');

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
assertAb19a(str_contains($akteHtml, 'Kundenstand'), 'Gerenderte Akte zeigt den Kundenstand');
assertAb19a(str_contains($akteHtml, 'Schlüssel anlegen'), 'Gerenderte Akte bietet das Anlegen');
assertAb19a(str_contains($akteHtml, 'Widerrufen'), 'Gerenderte Akte bietet den Widerruf');
assertAb19a(str_contains($akteHtml, $secondPlain), 'Gerenderte Akte zeigt den Schlüssel einmal');
assertAb19a(str_contains($akteHtml, 'widerrufen'), 'Gerenderte Akte zeigt den widerrufenen Schlüssel');
assertAb19a(str_contains($akteHtml, 'abgelaufen'), 'Gerenderte Akte zeigt den abgelaufenen Schlüssel');
assertAb19a(!str_contains($akteHtml, (string) ($stored['token_hash'] ?? 'hash-fehlt')), 'Gerenderte Akte zeigt den Hash nicht');
assertAb19a(!str_contains($akteHtml, 'AB19'), 'Gerenderte Akte ohne Plan-Code');
assertAb19a(!str_contains($akteHtml, 'page=kundenstand'), 'Gerenderte Akte öffnet keine öffentliche Seite');

$workStatus = (string) Database::pdo()->query('SELECT document_status FROM dg_vouchers WHERE id = ' . $work)->fetchColumn();
assertAb19a($workStatus === 'sent', 'Schlüssel lässt den Belegstatus');

$user = $partial;
$orderJobCustomerTokenOnce = $secondPlain;
ob_start();
require $root . '/views/modules/auftrag.php';
$partialHtml = (string) ob_get_clean();
assertAb19a(!str_contains($partialHtml, 'Schlüssel anlegen'), 'Teilrecht sieht das Anlegen nicht');
assertAb19a(!str_contains($partialHtml, $secondPlain), 'Teilrecht sieht den einmaligen Schlüssel nicht');
assertAb19a(!str_contains($partialHtml, 'Kundenstand'), 'Teilrecht sieht den Abschnitt nicht');

$user = $admin;
SettingsStore::$stored['order_fulfillment']['modules']['customer_status'] = false;
$moduleOff = false;
try {
    OrderJobCustomerTokenService::create($jobId, $expiry, 9);
} catch (InvalidArgumentException $e) {
    $moduleOff = str_contains($e->getMessage(), 'ausgeschaltet');
}
assertAb19a($moduleOff, 'Baustein aus lehnt einen neuen Schlüssel ab');
assertAb19a(count(OrderJobCustomerTokenService::listForJob($jobId)) === 3, 'Baustein aus lässt die gespeicherten Zeilen');
assertAb19a(!OrderJobCustomerTokenService::canManage($admin), 'Baustein aus nimmt das Anlegen');

$orderJobFile = OrderJobService::fileById($jobId);
$orderJobCustomerTokenOnce = '';
ob_start();
require $root . '/views/modules/auftrag.php';
$hiddenHtml = (string) ob_get_clean();
assertAb19a(!str_contains($hiddenHtml, 'Schlüssel anlegen'), 'Baustein aus zeigt die Maske nicht');
assertAb19a(!str_contains($hiddenHtml, 'Kundenstand'), 'Baustein aus zeigt den Abschnitt nicht');

echo "AB19a Selftest bestanden.\n";
exit(0);
