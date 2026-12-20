<?php
declare(strict_types=1);

/**
 * AB2 — Schema Kopf und Ereignisse. Ohne fremde Instanz-DB.
 * Vertrag der SQL-Datei und des MigrationRunner. Optional lokale Wegwerf-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab2-selftest.php
 */

function assertAb2(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$root = dirname(__DIR__);
$migrationName = '176_order_jobs.sql';
$path = $root . '/database/migrations/' . $migrationName;
assertAb2(is_file($path), $migrationName . ' ist vorhanden');

$files = glob($root . '/database/migrations/*.sql') ?: [];
assertAb2(
    count(array_filter($files, static fn (string $file): bool => str_starts_with(basename($file), '176_'))) === 1,
    'genau eine Migration 176'
);
assertAb2(is_file($root . '/database/migrations/175_fixed_assets.sql'), 'Vorgänger 175 ist vorhanden');

$sql = (string) file_get_contents($path);
assertAb2(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_order_jobs'), 'Tabelle dg_order_jobs');
assertAb2(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_order_job_events'), 'Tabelle dg_order_job_events');

foreach ([
    'root_voucher_id',
    'contact_id',
    'fulfillment_status',
    'owner_user_id',
    'due_date',
    'title',
    'closed_at',
    'created_at',
    'updated_at',
    'created_by',
] as $column) {
    assertAb2(str_contains($sql, $column), 'Kopfspalte ' . $column);
}

assertAb2(str_contains($sql, 'UNIQUE KEY uq_order_jobs_root_voucher (root_voucher_id)'), 'Unique auf root_voucher_id');
assertAb2(str_contains($sql, "fulfillment_status VARCHAR(24) NOT NULL DEFAULT 'new'"), 'Stand beginnt bei new');
assertAb2(str_contains($sql, 'due_date DATE NULL'), 'Frist bleibt optional');
assertAb2(str_contains($sql, "title VARCHAR(255) NOT NULL DEFAULT ''"), 'leere Bezeichnung bleibt erlaubt');

foreach (['job_id', 'kind', 'from_value', 'to_value', 'note', 'created_at', 'created_by'] as $column) {
    assertAb2(str_contains($sql, $column), 'Ereignisspalte ' . $column);
}

$eventsSql = substr($sql, (int) strpos($sql, 'CREATE TABLE IF NOT EXISTS dg_order_job_events'));
assertAb2(!str_contains($eventsSql, 'updated_at'), 'Ereignisse haben kein updated_at');
assertAb2(str_contains($sql, 'ON DELETE RESTRICT'), 'Kopf und Historie bleiben am Beleg bzw. am Kopf');
assertAb2(!preg_match('/\bINSERT\b/i', $sql), 'kein Backfill');
assertAb2(!preg_match('/\bDELETE\s+FROM\b/i', $sql), 'Migration löscht keine Zeilen');

foreach ([
    'dg_order_job_time',
    'dg_order_job_material',
    'dg_order_job_snapshots',
    'dg_order_job_checklist_items',
    'dg_order_job_milestones',
    'dg_order_job_customer_tokens',
    'dg_order_job_steps',
] as $laterTable) {
    assertAb2(!str_contains($sql, $laterTable), 'keine spätere Tabelle ' . $laterTable);
}

$runner = (string) file_get_contents($root . '/src/Database/MigrationRunner.php');
assertAb2(substr_count($runner, $migrationName) >= 2, 'MigrationRunner kennt 176 in Heuristik und bekannten IDs');
assertAb2(str_contains($runner, "tableExists(\$pdo, 'dg_order_jobs')"), 'Heuristik prüft dg_order_jobs');
assertAb2(str_contains($runner, "tableExists(\$pdo, 'dg_order_job_events')"), 'Heuristik prüft dg_order_job_events');

$optionalDb = ab2TryLocalDatabase();
if ($optionalDb instanceof PDO) {
    ab2AssertLiveSchema($optionalDb, $path);
} else {
    echo "OK: keine lokale Wegwerf-DB, Vertrag der Datei geprüft\n";
}

echo "AB2 Selftest bestanden.\n";
exit(0);

function ab2TryLocalDatabase(): ?PDO
{
    $host = getenv('DG_AB2_DB_HOST') ?: '127.0.0.1';
    $user = getenv('DG_AB2_DB_USER') ?: 'root';
    $pass = getenv('DG_AB2_DB_PASS');
    if ($pass === false) {
        $pass = '';
    }
    $name = 'dg_ab2_selftest';

    try {
        $pdo = new PDO(
            'mysql:host=' . $host . ';charset=utf8mb4',
            $user,
            $pass,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    } catch (Throwable) {
        return null;
    }

    $pdo->exec('DROP DATABASE IF EXISTS `' . $name . '`');
    $pdo->exec('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE `' . $name . '`');

    return $pdo;
}

function ab2ApplyMigrationSql(PDO $pdo, string $migrationPath): void
{
    $sql = (string) file_get_contents($migrationPath);
    foreach (preg_split('/;\s*\n/', $sql . "\n") ?: [] as $statement) {
        $lines = preg_split('/\R/', $statement) ?: [];
        $kept = [];
        foreach ($lines as $line) {
            $trimmed = ltrim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--')) {
                continue;
            }
            $kept[] = $line;
        }
        $statement = trim(implode("\n", $kept));
        if ($statement === '') {
            continue;
        }
        $pdo->exec($statement);
    }
}

function ab2AssertLiveSchema(PDO $pdo, string $migrationPath): void
{
    $pdo->exec(
        'CREATE TABLE dg_users (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE dg_contacts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE dg_vouchers (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    ab2ApplyMigrationSql($pdo, $migrationPath);
    ab2ApplyMigrationSql($pdo, $migrationPath);
    echo "OK: Migration ist erneut anwendbar\n";

    $jobCount = (int) $pdo->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn();
    $eventCount = (int) $pdo->query('SELECT COUNT(*) FROM dg_order_job_events')->fetchColumn();
    assertAb2($jobCount === 0 && $eventCount === 0, 'Migration legt keine Vorgänge an');

    $pdo->exec('INSERT INTO dg_users (id) VALUES (1)');
    $pdo->exec('INSERT INTO dg_contacts (id) VALUES (1)');
    $pdo->exec('INSERT INTO dg_vouchers (id) VALUES (10), (11)');
    $pdo->exec(
        "INSERT INTO dg_order_jobs (root_voucher_id, contact_id, created_by)
         VALUES (10, 1, 1)"
    );
    $status = (string) $pdo->query('SELECT fulfillment_status FROM dg_order_jobs WHERE root_voucher_id = 10')->fetchColumn();
    assertAb2($status === 'new', 'neuer Kopf startet mit Stand new');

    $duplicateRejected = false;
    try {
        $pdo->exec('INSERT INTO dg_order_jobs (root_voucher_id) VALUES (10)');
    } catch (Throwable) {
        $duplicateRejected = true;
    }
    assertAb2($duplicateRejected, 'zweiter Kopf an derselben Kette wird abgelehnt');

    $pdo->exec('INSERT INTO dg_order_jobs (root_voucher_id) VALUES (11)');
    $jobId = (int) $pdo->query('SELECT id FROM dg_order_jobs WHERE root_voucher_id = 10')->fetchColumn();
    $pdo->exec(
        "INSERT INTO dg_order_job_events (job_id, kind, from_value, to_value, created_by)
         VALUES ({$jobId}, 'status', 'new', 'planned', 1)"
    );
    $eventCols = $pdo->query('SHOW COLUMNS FROM dg_order_job_events')->fetchAll(PDO::FETCH_COLUMN);
    assertAb2(!in_array('updated_at', $eventCols, true), 'lebende Ereignistabelle ohne updated_at');

    $voucherDeleteBlocked = false;
    try {
        $pdo->exec('DELETE FROM dg_vouchers WHERE id = 10');
    } catch (Throwable) {
        $voucherDeleteBlocked = true;
    }
    assertAb2($voucherDeleteBlocked, 'Kopfbeleg mit Vorgang lässt sich nicht löschen');

    $jobDeleteBlocked = false;
    try {
        $pdo->exec('DELETE FROM dg_order_jobs WHERE id = ' . $jobId);
    } catch (Throwable) {
        $jobDeleteBlocked = true;
    }
    assertAb2($jobDeleteBlocked, 'Kopf mit Historie lässt sich nicht löschen');

    $pdo->exec('DROP DATABASE IF EXISTS dg_ab2_selftest');
    echo "OK: lokale Wegwerf-DB hat Unique, Startstand und Löschsperre geprüft\n";
}
