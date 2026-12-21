<?php
declare(strict_types=1);

/**
 * GT2 — Schema Beginn, Schritte und Abhängigkeiten. Ohne fremde Instanz-DB.
 * Vertrag der SQL-Datei und des MigrationRunner. Optional lokale Wegwerf-DB.
 *
 * Usage: php bin/zeitplan-gt2-selftest.php
 */

function assertGt2(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$root = dirname(__DIR__);
$migrationName = '191_order_job_schedule.sql';
$path = $root . '/database/migrations/' . $migrationName;
assertGt2(is_file($path), $migrationName . ' ist vorhanden');
assertGt2(is_file($root . '/database/migrations/190_article_standard_import.sql'), 'Vorgänger 190 ist vorhanden');
assertGt2(is_file($root . '/database/migrations/176_order_jobs.sql'), 'Kopf aus AB2 ist vorhanden');

$files = glob($root . '/database/migrations/*.sql') ?: [];
assertGt2(
    count(array_filter($files, static fn (string $file): bool => str_starts_with(basename($file), '191_'))) === 1,
    'genau eine Migration 191'
);

$sql = (string) file_get_contents($path);
assertGt2(str_contains($sql, 'ADD COLUMN IF NOT EXISTS start_date DATE NULL'), 'Beginn am Kopf bleibt optional');
assertGt2(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_order_job_steps'), 'Tabelle dg_order_job_steps');
assertGt2(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_order_job_step_links'), 'Tabelle dg_order_job_step_links');

foreach (['job_id', 'title', 'start_date', 'end_date', 'sort_order', 'done_at', 'created_at', 'updated_at', 'created_by'] as $column) {
    assertGt2(str_contains($sql, $column), 'Schrittspalte ' . $column);
}
foreach (['job_id', 'predecessor_step_id', 'successor_step_id', 'created_at', 'created_by'] as $column) {
    assertGt2(str_contains($sql, $column), 'Kantenspalte ' . $column);
}

assertGt2(str_contains($sql, 'UNIQUE KEY uq_order_job_step_links_pair (predecessor_step_id, successor_step_id)'), 'Unique auf das Schrittpaar');
assertGt2(str_contains($sql, 'predecessor_step_id <> successor_step_id'), 'Selbstbezug ist verboten');
assertGt2(str_contains($sql, 'end_date >= start_date'), 'Ende vor Beginn ist im Schema gesperrt');
assertGt2(str_contains($sql, 'REFERENCES dg_order_job_steps (id, job_id)'), 'beide Schritte gehören zum genannten Kopf');
assertGt2(str_contains($sql, 'ON DELETE RESTRICT'), 'Schritt und Kante bleiben am Kopf');
assertGt2(!preg_match('/\bINSERT\b/i', $sql), 'kein Backfill');
assertGt2(!preg_match('/\bDELETE\s+FROM\b/i', $sql), 'Migration löscht keine Zeilen');
assertGt2(!preg_match('/\bUPDATE\s+dg_order_jobs\b/i', $sql), 'Migration setzt keinen Beginn');
assertGt2(!preg_match('/\b(UPDATE|DELETE FROM|ALTER TABLE)\s+dg_vouchers\b/i', $sql), 'Migration ändert keinen Beleg');

$view = (string) file_get_contents($root . '/views/modules/auftraege-zeitplan.php');
assertGt2(!str_contains($view, 'dg_order_job_steps'), 'Zeitplan-Seite liest noch keine Schritte');
assertGt2(!str_contains($view, 'dg-gantt'), 'Noch kein Diagramm');

$runner = (string) file_get_contents($root . '/src/Database/MigrationRunner.php');
assertGt2(substr_count($runner, $migrationName) >= 2, 'MigrationRunner kennt 191 in Heuristik und bekannten IDs');
assertGt2(str_contains($runner, "columnExists(\$pdo, 'dg_order_jobs', 'start_date')"), 'Heuristik prüft den Beginn am Kopf');
assertGt2(str_contains($runner, "tableExists(\$pdo, 'dg_order_job_steps')"), 'Heuristik prüft dg_order_job_steps');
assertGt2(str_contains($runner, "tableExists(\$pdo, 'dg_order_job_step_links')"), 'Heuristik prüft dg_order_job_step_links');

$optionalDb = gt2TryLocalDatabase();
if ($optionalDb instanceof PDO) {
    gt2AssertLiveSchema($optionalDb, $root);
} else {
    echo "OK: keine lokale Wegwerf-DB, Vertrag der Datei geprüft\n";
}

echo "GT2 Selftest bestanden.\n";
exit(0);

function gt2TryLocalDatabase(): ?PDO
{
    $host = getenv('DG_GT2_DB_HOST') ?: '127.0.0.1';
    $user = getenv('DG_GT2_DB_USER') ?: 'root';
    $pass = getenv('DG_GT2_DB_PASS');
    if ($pass === false) {
        $pass = '';
    }
    $name = 'dg_gt2_selftest';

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

function gt2ApplyMigrationSql(PDO $pdo, string $migrationPath): void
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

function gt2Rejected(PDO $pdo, string $sql): bool
{
    try {
        $pdo->exec($sql);
    } catch (Throwable) {
        return true;
    }

    return false;
}

function gt2AssertLiveSchema(PDO $pdo, string $root): void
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
            delivery_date DATE NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    gt2ApplyMigrationSql($pdo, $root . '/database/migrations/176_order_jobs.sql');
    $pdo->exec('INSERT INTO dg_users (id) VALUES (1)');
    $pdo->exec('INSERT INTO dg_vouchers (id, delivery_date) VALUES (10, \'2026-12-31\')');
    $pdo->exec('INSERT INTO dg_order_jobs (root_voucher_id, due_date) VALUES (10, \'2026-12-20\')');

    $schedule = $root . '/database/migrations/191_order_job_schedule.sql';
    gt2ApplyMigrationSql($pdo, $schedule);
    gt2ApplyMigrationSql($pdo, $schedule);
    echo "OK: Migration ist erneut anwendbar\n";

    $start = $pdo->query('SELECT start_date FROM dg_order_jobs WHERE root_voucher_id = 10')->fetchColumn();
    assertGt2($start === null, 'bestehender Kopf behält leeren Beginn');
    $stepCount = (int) $pdo->query('SELECT COUNT(*) FROM dg_order_job_steps')->fetchColumn();
    $linkCount = (int) $pdo->query('SELECT COUNT(*) FROM dg_order_job_step_links')->fetchColumn();
    assertGt2($stepCount === 0 && $linkCount === 0, 'Migration legt keine Schritte und keine Kanten an');

    $delivery = (string) $pdo->query('SELECT delivery_date FROM dg_vouchers WHERE id = 10')->fetchColumn();
    assertGt2($delivery === '2026-12-31', 'Lieferdatum am Beleg bleibt unverändert');

    $jobId = (int) $pdo->query('SELECT id FROM dg_order_jobs WHERE root_voucher_id = 10')->fetchColumn();
    $pdo->exec(
        "INSERT INTO dg_order_job_steps (job_id, title, start_date, end_date, sort_order, created_by)
         VALUES ({$jobId}, 'Zuschnitt', '2026-12-01', '2026-12-02', 1, 1),
                ({$jobId}, 'Montage', '2026-12-03', '2026-12-03', 2, 1),
                ({$jobId}, 'Ohne Datum', NULL, NULL, 3, 1)"
    );
    $sameDay = (string) $pdo->query("SELECT end_date FROM dg_order_job_steps WHERE title = 'Montage'")->fetchColumn();
    assertGt2($sameDay === '2026-12-03', 'Beginn und Ende am selben Tag bleiben erlaubt');

    assertGt2(
        gt2Rejected(
            $pdo,
            "INSERT INTO dg_order_job_steps (job_id, title, start_date, end_date)
             VALUES ({$jobId}, 'Falsch', '2026-12-05', '2026-12-04')"
        ),
        'Ende vor Beginn wird abgelehnt'
    );

    $first = (int) $pdo->query("SELECT id FROM dg_order_job_steps WHERE title = 'Zuschnitt'")->fetchColumn();
    $second = (int) $pdo->query("SELECT id FROM dg_order_job_steps WHERE title = 'Montage'")->fetchColumn();
    $pdo->exec(
        "INSERT INTO dg_order_job_step_links (job_id, predecessor_step_id, successor_step_id, created_by)
         VALUES ({$jobId}, {$first}, {$second}, 1)"
    );

    assertGt2(
        gt2Rejected(
            $pdo,
            "INSERT INTO dg_order_job_step_links (job_id, predecessor_step_id, successor_step_id)
             VALUES ({$jobId}, {$first}, {$second})"
        ),
        'dasselbe Schrittpaar wird nur einmal gespeichert'
    );
    assertGt2(
        gt2Rejected(
            $pdo,
            "INSERT INTO dg_order_job_step_links (job_id, predecessor_step_id, successor_step_id)
             VALUES ({$jobId}, {$first}, {$first})"
        ),
        'Selbstbezug wird abgelehnt'
    );

    $pdo->exec('INSERT INTO dg_vouchers (id) VALUES (11)');
    $pdo->exec('INSERT INTO dg_order_jobs (root_voucher_id) VALUES (11)');
    $otherJob = (int) $pdo->query('SELECT id FROM dg_order_jobs WHERE root_voucher_id = 11')->fetchColumn();
    $pdo->exec(
        "INSERT INTO dg_order_job_steps (job_id, title, start_date, end_date)
         VALUES ({$otherJob}, 'Fremd', '2026-12-04', '2026-12-04')"
    );
    $foreign = (int) $pdo->query("SELECT id FROM dg_order_job_steps WHERE title = 'Fremd'")->fetchColumn();
    assertGt2(
        gt2Rejected(
            $pdo,
            "INSERT INTO dg_order_job_step_links (job_id, predecessor_step_id, successor_step_id)
             VALUES ({$jobId}, {$first}, {$foreign})"
        ),
        'Kante zu einem Schritt eines anderen Vorgangs wird abgelehnt'
    );

    assertGt2(
        gt2Rejected($pdo, 'DELETE FROM dg_order_job_steps WHERE id = ' . $first),
        'Schritt mit Kante lässt sich nicht löschen'
    );
    assertGt2(
        gt2Rejected($pdo, 'DELETE FROM dg_order_jobs WHERE id = ' . $jobId),
        'Kopf mit Schritt lässt sich nicht löschen'
    );

    $pdo->exec('DROP DATABASE IF EXISTS dg_gt2_selftest');
    echo "OK: lokale Wegwerf-DB hat leeren Beginn, Datumsgrenze und Kanten geprüft\n";
}
