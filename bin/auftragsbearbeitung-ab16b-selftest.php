<?php
declare(strict_types=1);

/**
 * AB16b — Schema Durchgang, Abnahmekriterium und Foto. Ohne fremde Instanz-DB.
 * Vertrag der SQL-Datei und des MigrationRunner. Optional lokale Wegwerf-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab16b-selftest.php
 */

function assertAb16b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$root = dirname(__DIR__);
$migrationName = '181_order_job_acceptance.sql';
$path = $root . '/database/migrations/' . $migrationName;
assertAb16b(is_file($path), $migrationName . ' ist vorhanden');
assertAb16b(is_file($root . '/database/migrations/180_order_job_snapshots.sql'), 'Vorgänger 180 ist vorhanden');

$files = glob($root . '/database/migrations/*.sql') ?: [];
assertAb16b(
    count(array_filter($files, static fn (string $file): bool => str_starts_with(basename($file), '181_'))) === 1,
    'genau eine Migration 181'
);

$sql = (string) file_get_contents($path);
assertAb16b(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_order_job_passages'), 'Tabelle dg_order_job_passages');
assertAb16b(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_order_job_acceptance_items'), 'Tabelle dg_order_job_acceptance_items');
assertAb16b(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_order_job_acceptance_photos'), 'Tabelle dg_order_job_acceptance_photos');

$passagesSql = ab16bTableSql($sql, 'dg_order_job_passages');
$itemsSql = ab16bTableSql($sql, 'dg_order_job_acceptance_items');
$photosSql = ab16bTableSql($sql, 'dg_order_job_acceptance_photos');

foreach (['job_id', 'fulfillment_status', 'started_at', 'ended_at', 'created_at', 'created_by'] as $column) {
    assertAb16b(str_contains($passagesSql, $column), 'Durchgangsspalte ' . $column);
}
assertAb16b(str_contains($passagesSql, 'ended_at DATETIME NULL'), 'Ende bleibt leer, solange der Durchgang aktuell ist');
assertAb16b(!str_contains($passagesSql, 'UNIQUE'), 'erneuter Eintritt in denselben Stand bleibt ein neuer Durchgang');
assertAb16b(!str_contains($passagesSql, 'updated_at'), 'Durchgang ohne updated_at');

foreach ([
    'passage_id',
    'label',
    'is_required',
    'origin',
    'is_fulfilled',
    'fulfilled_by',
    'fulfilled_at',
    'created_at',
    'created_by',
] as $column) {
    assertAb16b(str_contains($itemsSql, $column), 'Kriteriumsspalte ' . $column);
}
assertAb16b(str_contains($itemsSql, 'label VARCHAR(120) NOT NULL'), 'Bezeichnung hält die Länge der Vorlage');
assertAb16b(str_contains($itemsSql, "origin VARCHAR(16) NOT NULL"), 'Herkunft ist Pflicht');
assertAb16b(str_contains($itemsSql, "origin IN ('template', 'manual')"), 'Herkunft nur template oder manual');
assertAb16b(str_contains($itemsSql, 'is_required TINYINT(1) NOT NULL DEFAULT 0'), 'Pflicht startet als nein');
assertAb16b(str_contains($itemsSql, 'is_fulfilled TINYINT(1) NOT NULL DEFAULT 0'), 'Erfüllung startet als nein');
assertAb16b(str_contains($itemsSql, 'fulfilled_by INT UNSIGNED NULL'), 'Person der Erfüllung bleibt leer, solange offen');
assertAb16b(str_contains($itemsSql, 'fulfilled_at DATETIME NULL'), 'Zeitpunkt der Erfüllung bleibt leer, solange offen');
assertAb16b(!str_contains($itemsSql, 'updated_at'), 'Kriterium ohne updated_at');

foreach (['item_id', 'original_name', 'stored_path', 'created_at', 'created_by'] as $column) {
    assertAb16b(str_contains($photosSql, $column), 'Fotospalte ' . $column);
}
assertAb16b(!str_contains($photosSql, 'updated_at'), 'Foto ohne updated_at');

assertAb16b(str_contains($sql, 'ON DELETE RESTRICT'), 'Durchgang, Kriterium und Foto bleiben an ihrem Bezug');
assertAb16b(!preg_match('/\bINSERT\b/i', $sql), 'kein Backfill');
assertAb16b(!preg_match('/\bDELETE\s+FROM\b/i', $sql), 'Migration löscht keine Zeilen');
assertAb16b(!preg_match('/\b(UPDATE|DELETE FROM|ALTER TABLE)\s+dg_(vouchers|order_jobs|voucher_files)\b/i', $sql), 'Migration ändert weder Beleg noch Kopf noch Belegdatei');
assertAb16b(!str_contains($photosSql, 'dg_voucher_files'), 'Foto liegt nicht in der Belegablage');
assertAb16b(!str_contains($photosSql, 'REFERENCES dg_voucher_files'), 'Foto hängt nicht an der Belegdatei');
assertAb16b(!str_contains($sql, 'VoucherFileStorage'), 'kein Upload über die Belegablage');

foreach ([
    'dg_order_job_milestones',
    'dg_order_job_customer_tokens',
    'dg_order_job_steps',
] as $laterTable) {
    assertAb16b(!str_contains($sql, $laterTable), 'keine spätere Tabelle ' . $laterTable);
}

$runner = (string) file_get_contents($root . '/src/Database/MigrationRunner.php');
assertAb16b(substr_count($runner, $migrationName) >= 2, 'MigrationRunner kennt 181 in Heuristik und bekannten IDs');
assertAb16b(str_contains($runner, "tableExists(\$pdo, 'dg_order_job_passages')"), 'Heuristik prüft dg_order_job_passages');
assertAb16b(str_contains($runner, "tableExists(\$pdo, 'dg_order_job_acceptance_items')"), 'Heuristik prüft dg_order_job_acceptance_items');
assertAb16b(str_contains($runner, "tableExists(\$pdo, 'dg_order_job_acceptance_photos')"), 'Heuristik prüft dg_order_job_acceptance_photos');

$akte = (string) file_get_contents($root . '/views/modules/auftrag.php');
$index = (string) file_get_contents($root . '/index.php');
assertAb16b(!str_contains($akte, 'dg_order_job_passages'), 'Akte schreibt den Durchgang nicht selbst');
assertAb16b(!str_contains($akte, 'dg_order_job_acceptance_items'), 'Akte schreibt das Kriterium nicht selbst');
assertAb16b(!str_contains($akte, 'order_job_acceptance_delete'), 'Akte löscht kein Foto');
assertAb16b(
    !str_contains($index, 'order_job_acceptance') || !str_contains($index, 'VoucherFileStorage::attachFromPath'),
    'Abnahme-Routing hängt Fotos nicht an Belege'
);

$optionalDb = ab16bTryLocalDatabase();
if ($optionalDb instanceof PDO) {
    ab16bAssertLiveSchema($optionalDb, $root, $path);
} else {
    echo "OK: keine lokale Wegwerf-DB, Vertrag der Datei geprüft\n";
}

echo "AB16b Selftest bestanden.\n";
exit(0);

function ab16bTableSql(string $sql, string $table): string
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

function ab16bTryLocalDatabase(): ?PDO
{
    $host = getenv('DG_AB16B_DB_HOST') ?: '127.0.0.1';
    $user = getenv('DG_AB16B_DB_USER') ?: 'root';
    $pass = getenv('DG_AB16B_DB_PASS');
    if ($pass === false) {
        $pass = '';
    }
    $name = 'dg_ab16b_selftest';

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

function ab16bApplyMigrationSql(PDO $pdo, string $migrationPath): void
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

function ab16bAssertLiveSchema(PDO $pdo, string $root, string $migrationPath): void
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

    ab16bApplyMigrationSql($pdo, $root . '/database/migrations/176_order_jobs.sql');
    ab16bApplyMigrationSql($pdo, $migrationPath);
    ab16bApplyMigrationSql($pdo, $migrationPath);
    echo "OK: Migration ist erneut anwendbar\n";

    $passageCount = (int) $pdo->query('SELECT COUNT(*) FROM dg_order_job_passages')->fetchColumn();
    $itemCount = (int) $pdo->query('SELECT COUNT(*) FROM dg_order_job_acceptance_items')->fetchColumn();
    $photoCount = (int) $pdo->query('SELECT COUNT(*) FROM dg_order_job_acceptance_photos')->fetchColumn();
    assertAb16b($passageCount === 0 && $itemCount === 0 && $photoCount === 0, 'Migration legt keine Durchgänge, Kriterien oder Fotos an');

    $pdo->exec('INSERT INTO dg_users (id) VALUES (1)');
    $pdo->exec('INSERT INTO dg_vouchers (id) VALUES (10)');
    $pdo->exec('INSERT INTO dg_order_jobs (root_voucher_id, created_by) VALUES (10, 1)');
    $jobId = (int) $pdo->query('SELECT id FROM dg_order_jobs WHERE root_voucher_id = 10')->fetchColumn();

    $pdo->exec(
        "INSERT INTO dg_order_job_passages (job_id, fulfillment_status, created_by)
         VALUES ({$jobId}, 'done', 1)"
    );
    $firstPassageId = (int) $pdo->query('SELECT id FROM dg_order_job_passages WHERE job_id = ' . $jobId . ' ORDER BY id ASC LIMIT 1')->fetchColumn();
    $endedAt = $pdo->query('SELECT ended_at FROM dg_order_job_passages WHERE id = ' . $firstPassageId)->fetchColumn();
    assertAb16b($endedAt === null, 'aktueller Durchgang hat kein Ende');

    $pdo->exec('UPDATE dg_order_job_passages SET ended_at = NOW() WHERE id = ' . $firstPassageId);
    $pdo->exec(
        "INSERT INTO dg_order_job_passages (job_id, fulfillment_status, created_by)
         VALUES ({$jobId}, 'done', 1)"
    );
    $passageCount = (int) $pdo->query('SELECT COUNT(*) FROM dg_order_job_passages WHERE job_id = ' . $jobId)->fetchColumn();
    assertAb16b($passageCount === 2, 'neuer Eintritt in denselben Stand bleibt ein zweiter Durchgang');

    $openPassageId = (int) $pdo->query(
        'SELECT id FROM dg_order_job_passages WHERE job_id = ' . $jobId . ' AND ended_at IS NULL'
    )->fetchColumn();
    $pdo->exec(
        "INSERT INTO dg_order_job_acceptance_items
            (passage_id, label, is_required, origin, created_by)
         VALUES ({$openPassageId}, 'Sichtprüfung', 1, 'template', 1)"
    );
    $itemId = (int) $pdo->query('SELECT id FROM dg_order_job_acceptance_items WHERE passage_id = ' . $openPassageId)->fetchColumn();
    $item = $pdo->query('SELECT is_required, origin, is_fulfilled, fulfilled_by, fulfilled_at FROM dg_order_job_acceptance_items WHERE id = ' . $itemId)->fetch(PDO::FETCH_ASSOC);
    assertAb16b((int) ($item['is_required'] ?? 0) === 1, 'Pflichtzeile ist als Pflicht gespeichert');
    assertAb16b((string) ($item['origin'] ?? '') === 'template', 'Pflichtzeile merkt die Herkunft template');
    assertAb16b((int) ($item['is_fulfilled'] ?? 1) === 0, 'neues Kriterium startet unerfüllt');
    assertAb16b($item['fulfilled_by'] === null && $item['fulfilled_at'] === null, 'offenes Kriterium hat weder Person noch Zeitpunkt');

    $pdo->exec(
        "INSERT INTO dg_order_job_acceptance_items
            (passage_id, label, is_required, origin, created_by)
         VALUES ({$openPassageId}, 'Zusatzfoto', 0, 'manual', 1)"
    );
    $manualOrigin = (string) $pdo->query(
        "SELECT origin FROM dg_order_job_acceptance_items WHERE passage_id = {$openPassageId} AND origin = 'manual'"
    )->fetchColumn();
    assertAb16b($manualOrigin === 'manual', 'Zusatz merkt die Herkunft manual');

    $badOriginRejected = false;
    try {
        $pdo->exec(
            "INSERT INTO dg_order_job_acceptance_items
                (passage_id, label, is_required, origin, created_by)
             VALUES ({$openPassageId}, 'Fremd', 0, 'copy', 1)"
        );
    } catch (Throwable) {
        $badOriginRejected = true;
    }
    assertAb16b($badOriginRejected, 'fremde Herkunft wird abgelehnt');

    $pdo->exec(
        "INSERT INTO dg_order_job_acceptance_photos (item_id, original_name, stored_path, created_by)
         VALUES ({$itemId}, 'nachweis.jpg', 'order-jobs/{$jobId}/nachweis.jpg', 1)"
    );
    $pdo->exec(
        "INSERT INTO dg_order_job_acceptance_photos (item_id, original_name, stored_path, created_by)
         VALUES ({$itemId}, 'nachweis-2.jpg', 'order-jobs/{$jobId}/nachweis-2.jpg', 1)"
    );
    $photoCount = (int) $pdo->query('SELECT COUNT(*) FROM dg_order_job_acceptance_photos WHERE item_id = ' . $itemId)->fetchColumn();
    assertAb16b($photoCount === 2, 'zweites Foto bleibt neben dem ersten');

    $photoCols = $pdo->query('SHOW COLUMNS FROM dg_order_job_acceptance_photos')->fetchAll(PDO::FETCH_COLUMN);
    assertAb16b(!in_array('updated_at', $photoCols, true), 'lebende Fototabelle ohne updated_at');

    $jobDeleteBlocked = false;
    try {
        $pdo->exec('DELETE FROM dg_order_jobs WHERE id = ' . $jobId);
    } catch (Throwable) {
        $jobDeleteBlocked = true;
    }
    assertAb16b($jobDeleteBlocked, 'Kopf mit Durchgang lässt sich nicht löschen');

    $passageDeleteBlocked = false;
    try {
        $pdo->exec('DELETE FROM dg_order_job_passages WHERE id = ' . $openPassageId);
    } catch (Throwable) {
        $passageDeleteBlocked = true;
    }
    assertAb16b($passageDeleteBlocked, 'Durchgang mit Kriterium lässt sich nicht löschen');

    $itemDeleteBlocked = false;
    try {
        $pdo->exec('DELETE FROM dg_order_job_acceptance_items WHERE id = ' . $itemId);
    } catch (Throwable) {
        $itemDeleteBlocked = true;
    }
    assertAb16b($itemDeleteBlocked, 'Kriterium mit Foto lässt sich nicht löschen');

    $pdo->exec('DROP DATABASE IF EXISTS dg_ab16b_selftest');
    echo "OK: lokale Wegwerf-DB hat Durchgang, Abschrift, Foto und Löschsperre geprüft\n";
}
