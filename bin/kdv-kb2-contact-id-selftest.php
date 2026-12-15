<?php
declare(strict_types=1);

/**
 * KB2 — contact_id an dg_kdv_customers: speichern + lesen (SQLite in-memory).
 *
 *   php bin/kdv-kb2-contact-id-selftest.php
 *
 * Offline: Stub-DB + Quelltext-Guards. Kein Live-CRM.
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB2
 */

$root = dirname(__DIR__);
$fail = 0;

function kb2_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

// ── Quelltext-Guards ────────────────────────────────────────────

$migration = $root . '/database/migrations/174_kdv_customers_contact_id.sql';
kb2_ok(is_readable($migration), 'Migration 174_kdv_customers_contact_id.sql vorhanden');
$migSql = is_readable($migration) ? (string) file_get_contents($migration) : '';
kb2_ok(str_contains($migSql, 'contact_id'), 'Migration definiert Spalte contact_id');
kb2_ok(str_contains($migSql, 'dg_contacts'), 'Migration FK auf dg_contacts');
kb2_ok(str_contains($migSql, 'ON DELETE SET NULL'), 'Migration ON DELETE SET NULL');

$repoSrc = (string) file_get_contents($root . '/src/Kdv/KdvCustomerRepository.php');
kb2_ok(str_contains($repoSrc, "fields['contact_id']"), 'Repository speichert contact_id');
kb2_ok(str_contains($repoSrc, 'contactIdColumnReady'), 'Repository contactIdColumnReady');
kb2_ok(str_contains($repoSrc, 'crmContactExists'), 'Repository prüft Kontakt-Existenz');

$formSrc = (string) file_get_contents($root . '/views/modules/kdv-kunde-form.php');
kb2_ok(str_contains($formSrc, 'name="contact_id"'), 'Formular Feld contact_id');
kb2_ok(str_contains($formSrc, 'dg-kdv-contact-search'), 'Formular Kontakt-Suche');
kb2_ok(str_contains($formSrc, 'kdv-contact-picker.js'), 'Formular lädt Picker-JS');
kb2_ok(str_contains($formSrc, 'CRM-Kontakt'), 'Formular Panel-Überschrift ohne Plan-Code');
kb2_ok(!str_contains($formSrc, 'KB2'), 'Formular ohne Plan-Code KB2');

$jsPath = $root . '/assets/js/kdv-contact-picker.js';
kb2_ok(is_readable($jsPath), 'assets/js/kdv-contact-picker.js vorhanden');
$jsSrc = is_readable($jsPath) ? (string) file_get_contents($jsPath) : '';
kb2_ok(str_contains($jsSrc, 'action=contacts'), 'Picker nutzt contacts-API');

// ── SQLite: speichern + lesen ───────────────────────────────────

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
    }
}

require $root . '/src/Kdv/KdvKundeSubdomain.php';
require $root . '/src/Kdv/KdvCustomerRepository.php';

KdvKundeSubdomain::useConfigForTests([
    'base_domain' => 'ganz-soft.de',
    'reserved_labels' => ['www', 'shop'],
]);

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->exec('PRAGMA foreign_keys = ON');

Database::$pdo->exec(
    'CREATE TABLE dg_contacts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        display_name TEXT NOT NULL DEFAULT ""
    )'
);
Database::$pdo->exec(
    'CREATE TABLE dg_kdv_customers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        company_name TEXT NOT NULL,
        domain TEXT NOT NULL,
        db_name TEXT NULL,
        contact_name TEXT NULL,
        contact_email TEXT NULL,
        contact_phone TEXT NULL,
        contact_id INTEGER NULL,
        kas_login TEXT NULL,
        crm_version TEXT NULL,
        status TEXT NOT NULL DEFAULT "neu",
        contract_start TEXT NULL,
        contract_end TEXT NULL,
        tariff TEXT DEFAULT "basic",
        monthly_price REAL DEFAULT 0,
        billing_cycle TEXT DEFAULT "monatlich",
        notes TEXT NULL,
        last_heartbeat TEXT NULL,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (contact_id) REFERENCES dg_contacts (id) ON DELETE SET NULL
    )'
);

Database::$pdo->exec("INSERT INTO dg_contacts (display_name) VALUES ('Musterkunde GmbH')");
$contactId = (int) Database::$pdo->lastInsertId();
kb2_ok($contactId > 0, 'Fixture-Kontakt angelegt');
kb2_ok(KdvCustomerRepository::contactIdColumnReady(), 'contactIdColumnReady = true (SQLite-Probe)');

$newId = KdvCustomerRepository::save([
    'company_name' => 'SaaS Probe GmbH',
    'domain' => 'probe-kb2.example',
    'contact_id' => $contactId,
    'status' => 'neu',
    'tariff' => 'basic',
    'monthly_price' => 49,
    'billing_cycle' => 'monatlich',
]);
kb2_ok($newId > 0, 'KDV-Kunde angelegt');

$row = KdvCustomerRepository::findById($newId);
kb2_ok(is_array($row), 'findById liefert Zeile');
kb2_ok((int) ($row['contact_id'] ?? 0) === $contactId, 'contact_id nach INSERT gelesen');

$updatedId = KdvCustomerRepository::save([
    'company_name' => 'SaaS Probe GmbH',
    'domain' => 'probe-kb2.example',
    'contact_id' => 0,
    'status' => 'neu',
    'tariff' => 'basic',
    'monthly_price' => 49,
    'billing_cycle' => 'monatlich',
], $newId);
kb2_ok($updatedId === $newId, 'UPDATE gleiche ID');
$row2 = KdvCustomerRepository::findById($newId);
kb2_ok(($row2['contact_id'] ?? null) === null || (int) ($row2['contact_id'] ?? 0) === 0, 'contact_id auf null gesetzt');

$reLink = KdvCustomerRepository::save([
    'company_name' => 'SaaS Probe GmbH',
    'domain' => 'probe-kb2.example',
    'contact_id' => $contactId,
    'status' => 'aktiv',
    'tariff' => 'basic',
    'monthly_price' => 49,
    'billing_cycle' => 'monatlich',
], $newId);
$row3 = KdvCustomerRepository::findById($reLink);
kb2_ok((int) ($row3['contact_id'] ?? 0) === $contactId, 'contact_id nach UPDATE erneut gesetzt');

$missingThrown = false;
try {
    KdvCustomerRepository::save([
        'company_name' => 'Ghost',
        'domain' => 'ghost.example',
        'contact_id' => 999999,
    ]);
} catch (InvalidArgumentException) {
    $missingThrown = true;
}
kb2_ok($missingThrown, 'ungültige contact_id wirft InvalidArgumentException');

if ($fail > 0) {
    fwrite(STDERR, "kdv-kb2-contact-id-selftest: {$fail} Fehler\n");
    exit(1);
}

echo "kdv-kb2-contact-id-selftest: OK\n";
exit(0);
