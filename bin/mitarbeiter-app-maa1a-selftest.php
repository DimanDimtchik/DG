<?php
declare(strict_types=1);

/**
 * MAA1a — Schema Zuweisung Kontakt am Bearbeitungskopf. Ohne fremde Instanz-DB.
 * Vertrag der SQL-Datei und des MigrationRunner. Optional lokale Wegwerf-DB.
 *
 * Usage: php bin/mitarbeiter-app-maa1a-selftest.php
 */

function assertMaa1a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$root = dirname(__DIR__);
$migrationName = '194_order_job_assignees.sql';
$path = $root . '/database/migrations/' . $migrationName;
assertMaa1a(is_file($path), $migrationName . ' ist vorhanden');
assertMaa1a(is_file($root . '/database/migrations/193_document_locale.sql'), 'Vorgänger 193 ist vorhanden');

$files = glob($root . '/database/migrations/*.sql') ?: [];
assertMaa1a(
    count(array_filter($files, static fn (string $file): bool => str_starts_with(basename($file), '194_'))) === 1,
    'genau eine Migration 194'
);

$sql = (string) file_get_contents($path);
$tableSql = maa1aTableSql($sql, 'dg_order_job_assignees');
assertMaa1a(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_order_job_assignees'), 'Tabelle dg_order_job_assignees');

foreach ([
    'job_id',
    'contact_id',
    'assigned_at',
    'released_at',
    'created_by',
] as $column) {
    assertMaa1a(str_contains($tableSql, $column), 'Spalte ' . $column);
}

assertMaa1a(str_contains($tableSql, 'job_id INT UNSIGNED NOT NULL'), 'Kopf ist Pflicht');
assertMaa1a(str_contains($tableSql, 'contact_id INT UNSIGNED NOT NULL'), 'Kontakt ist Pflicht');
assertMaa1a(str_contains($tableSql, 'assigned_at DATETIME NOT NULL'), 'Beginn ist Pflicht');
assertMaa1a(str_contains($tableSql, 'released_at DATETIME NULL'), 'Ende bleibt leer, solange zugewiesen');
assertMaa1a(str_contains($tableSql, 'created_by INT UNSIGNED NULL'), 'CRM-Benutzer der Zuweisung bleibt optional');
assertMaa1a(
    str_contains($tableSql, 'UNIQUE KEY uq_order_job_assignees_open (job_id, contact_id, open_assignment)'),
    'eine offene Zuweisung je Kopf und Kontakt'
);
assertMaa1a(str_contains($tableSql, 'GENERATED ALWAYS AS'), 'offene Zuweisung ist aus dem Ende abgeleitet');
assertMaa1a(str_contains($tableSql, 'REFERENCES dg_order_jobs (id) ON DELETE RESTRICT'), 'Kopf bleibt, solange eine Zuweisung existiert');
assertMaa1a(str_contains($tableSql, 'REFERENCES dg_contacts (id)'), 'Fremdschlüssel auf den Kontakt');
assertMaa1a(str_contains($tableSql, 'REFERENCES dg_users (id)'), 'Fremdschlüssel auf den CRM-Benutzer');
assertMaa1a(!str_contains($tableSql, 'updated_at'), 'Zuweisung ohne updated_at');
assertMaa1a(!str_contains($tableSql, 'owner_user_id'), 'Verantwortlicher im Büro bleibt unberührt');
assertMaa1a(!preg_match('/\bINSERT\b/i', $sql), 'kein Backfill');
assertMaa1a(!preg_match('/\bDELETE\s+FROM\b/i', $sql), 'Migration löscht keine Zeilen');
assertMaa1a(!preg_match('/\b(UPDATE|ALTER TABLE)\s+dg_(vouchers|order_jobs)\b/i', $sql), 'Migration ändert weder Beleg noch Kopf');

foreach ([
    'dg_team_asset_holders',
    'dg_team_asset_location_events',
    'dg_order_job_events',
] as $laterOrOther) {
    assertMaa1a(!str_contains($sql, $laterOrOther), 'keine andere Tabelle ' . $laterOrOther);
}

$runner = (string) file_get_contents($root . '/src/Database/MigrationRunner.php');
assertMaa1a(substr_count($runner, $migrationName) >= 2, 'MigrationRunner kennt 194 in Heuristik und bekannten IDs');
assertMaa1a(str_contains($runner, "tableExists(\$pdo, 'dg_order_job_assignees')"), 'Heuristik prüft dg_order_job_assignees');
assertMaa1a(str_contains($runner, "columnExists(\$pdo, 'dg_order_job_assignees', 'released_at')"), 'Heuristik prüft released_at');

$optionalDb = maa1aTryLocalDatabase();
if ($optionalDb instanceof PDO) {
    maa1aAssertLiveSchema($optionalDb, $path);
} else {
    echo "OK: keine lokale Wegwerf-DB, Vertrag der Datei geprüft\n";
}

echo "MAA1a Selftest bestanden.\n";
exit(0);

function maa1aTableSql(string $sql, string $table): string
{
    $needle = 'CREATE TABLE IF NOT EXISTS ' . $table;
    $start = strpos($sql, $needle);
    if ($start === false) {
        return '';
    }
    $rest = substr($sql, $start);
    $next = strpos($rest, 'CREATE TABLE IF NOT EXISTS ', strlen($needle));

    return $next === false ? $rest : substr($rest, 0, $next);
}

function maa1aTryLocalDatabase(): ?PDO
{
    $host = getenv('DG_MAA1A_DB_HOST') ?: '127.0.0.1';
    $user = getenv('DG_MAA1A_DB_USER') ?: 'root';
    $pass = getenv('DG_MAA1A_DB_PASS');
    if ($pass === false) {
        $pass = '';
    }
    $name = 'dg_maa1a_selftest';

    $attempts = [
        ['mysql:host=' . $host . ';charset=utf8mb4', $user, $pass],
        ['mysql:unix_socket=/run/mysqld/mysqld.sock;charset=utf8mb4', $user, $pass],
        ['mysql:unix_socket=/var/run/mysqld/mysqld.sock;charset=utf8mb4', $user, $pass],
    ];

    $pdo = null;
    foreach ($attempts as [$dsn, $attemptUser, $attemptPass]) {
        try {
            $pdo = new PDO(
                $dsn,
                $attemptUser,
                $attemptPass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
            break;
        } catch (Throwable) {
            $pdo = null;
        }
    }
    if (!$pdo instanceof PDO) {
        return null;
    }

    $pdo->exec('DROP DATABASE IF EXISTS `' . $name . '`');
    $pdo->exec('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE `' . $name . '`');

    return $pdo;
}

function maa1aApplyMigrationSql(PDO $pdo, string $migrationPath): void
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

function maa1aAssertLiveSchema(PDO $pdo, string $migrationPath): void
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
        'CREATE TABLE dg_order_jobs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    maa1aApplyMigrationSql($pdo, $migrationPath);
    maa1aApplyMigrationSql($pdo, $migrationPath);
    echo "OK: Migration ist erneut anwendbar\n";

    $count = (int) $pdo->query('SELECT COUNT(*) FROM dg_order_job_assignees')->fetchColumn();
    assertMaa1a($count === 0, 'Migration legt keine Zuweisung an');

    $columns = $pdo->query('SHOW COLUMNS FROM dg_order_job_assignees')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['id', 'job_id', 'contact_id', 'assigned_at', 'released_at', 'created_by'] as $column) {
        assertMaa1a(in_array($column, $columns, true), 'lebende Spalte ' . $column);
    }

    $fks = $pdo->query(
        "SELECT CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
         FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'dg_order_job_assignees'
           AND REFERENCED_TABLE_NAME IS NOT NULL"
    )->fetchAll(PDO::FETCH_ASSOC);
    $fkMap = [];
    foreach ($fks as $fk) {
        $fkMap[(string) $fk['COLUMN_NAME']] = (string) $fk['REFERENCED_TABLE_NAME'];
    }
    assertMaa1a(($fkMap['job_id'] ?? '') === 'dg_order_jobs', 'Fremdschlüssel job_id auf dg_order_jobs');
    assertMaa1a(($fkMap['contact_id'] ?? '') === 'dg_contacts', 'Fremdschlüssel contact_id auf dg_contacts');
    assertMaa1a(($fkMap['created_by'] ?? '') === 'dg_users', 'Fremdschlüssel created_by auf dg_users');

    $rules = $pdo->query(
        "SELECT CONSTRAINT_NAME, DELETE_RULE
         FROM information_schema.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE()
           AND TABLE_NAME = 'dg_order_job_assignees'"
    )->fetchAll(PDO::FETCH_KEY_PAIR);
    assertMaa1a(($rules['fk_order_job_assignees_job'] ?? '') === 'RESTRICT', 'Löschen des Kopfes bleibt gesperrt');
    assertMaa1a(($rules['fk_order_job_assignees_contact'] ?? '') === 'RESTRICT', 'Kontakt mit Zuweisung bleibt erhalten');

    $pdo->exec('INSERT INTO dg_users (id) VALUES (1)');
    $pdo->exec('INSERT INTO dg_contacts (id) VALUES (1), (2)');
    $pdo->exec('INSERT INTO dg_order_jobs (id) VALUES (10), (11)');
    $pdo->exec(
        'INSERT INTO dg_order_job_assignees (job_id, contact_id, created_by)
         VALUES (10, 1, 1)'
    );
    $released = $pdo->query('SELECT released_at FROM dg_order_job_assignees WHERE job_id = 10 AND contact_id = 1')->fetchColumn();
    assertMaa1a($released === null, 'neue Zuweisung bleibt offen');

    $duplicateRejected = false;
    try {
        $pdo->exec(
            'INSERT INTO dg_order_job_assignees (job_id, contact_id, created_by)
             VALUES (10, 1, 1)'
        );
    } catch (Throwable) {
        $duplicateRejected = true;
    }
    assertMaa1a($duplicateRejected, 'zweite offene Zeile desselben Kontakts am selben Kopf wird abgelehnt');

    $pdo->exec(
        'INSERT INTO dg_order_job_assignees (job_id, contact_id, created_by)
         VALUES (10, 2, 1)'
    );
    $pdo->exec(
        'INSERT INTO dg_order_job_assignees (job_id, contact_id, created_by)
         VALUES (11, 1, 1)'
    );
    echo "OK: anderer Kontakt am selben Kopf und derselbe Kontakt an anderem Kopf bleiben erlaubt\n";

    $pdo->exec(
        "UPDATE dg_order_job_assignees
         SET released_at = CURRENT_TIMESTAMP
         WHERE job_id = 10 AND contact_id = 1 AND released_at IS NULL"
    );
    $pdo->exec(
        'INSERT INTO dg_order_job_assignees (job_id, contact_id, created_by)
         VALUES (10, 1, 1)'
    );
    $rows = (int) $pdo->query(
        'SELECT COUNT(*) FROM dg_order_job_assignees WHERE job_id = 10 AND contact_id = 1'
    )->fetchColumn();
    $open = (int) $pdo->query(
        'SELECT COUNT(*) FROM dg_order_job_assignees WHERE job_id = 10 AND contact_id = 1 AND released_at IS NULL'
    )->fetchColumn();
    assertMaa1a($rows === 2 && $open === 1, 'erneutes Zuweisen nach dem Lösen ist eine neue Zeile, die alte bleibt');

    $jobDeleteBlocked = false;
    try {
        $pdo->exec('DELETE FROM dg_order_jobs WHERE id = 10');
    } catch (Throwable) {
        $jobDeleteBlocked = true;
    }
    assertMaa1a($jobDeleteBlocked, 'Kopf mit Zuweisung lässt sich nicht löschen');

    $missingJobRejected = false;
    try {
        $pdo->exec('INSERT INTO dg_order_job_assignees (job_id, contact_id) VALUES (99, 1)');
    } catch (Throwable) {
        $missingJobRejected = true;
    }
    assertMaa1a($missingJobRejected, 'Zuweisung ohne Kopf wird abgelehnt');

    $missingContactRejected = false;
    try {
        $pdo->exec('INSERT INTO dg_order_job_assignees (job_id, contact_id) VALUES (10, 99)');
    } catch (Throwable) {
        $missingContactRejected = true;
    }
    assertMaa1a($missingContactRejected, 'Zuweisung ohne Kontakt wird abgelehnt');

    $pdo->exec('DROP DATABASE IF EXISTS dg_maa1a_selftest');
    echo "OK: lokale Wegwerf-DB hat Tabelle, Fremdschlüssel und offene Unique-Zeile geprüft\n";
}
