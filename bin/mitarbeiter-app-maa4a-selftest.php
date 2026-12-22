<?php
declare(strict_types=1);

/**
 * MAA4a — Schema Halter, Ort, Kennzeichen und Ortshistorie. Ohne fremde Instanz-DB.
 * Vertrag der SQL-Datei und des MigrationRunner. Optional lokale Wegwerf-DB.
 *
 * Usage: php bin/mitarbeiter-app-maa4a-selftest.php
 */

function assertMaa4a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$root = dirname(__DIR__);
$migrationName = '196_team_asset_location.sql';
$path = $root . '/database/migrations/' . $migrationName;
assertMaa4a(is_file($path), $migrationName . ' ist vorhanden');
assertMaa4a(is_file($root . '/database/migrations/195_order_job_event_contact.sql'), 'Vorgänger 195 ist vorhanden');

$files = glob($root . '/database/migrations/*.sql') ?: [];
assertMaa4a(
    count(array_filter($files, static fn (string $file): bool => str_starts_with(basename($file), '196_'))) === 1,
    'genau eine Migration 196'
);

$sql = (string) file_get_contents($path);
$holdersSql = maa4aTableSql($sql, 'dg_team_asset_holders');
$eventsSql = maa4aTableSql($sql, 'dg_team_asset_location_events');

foreach ([
    'license_plate',
    'location_kind',
    'stock_place_id',
    'location_vehicle_id',
] as $column) {
    assertMaa4a(str_contains($sql, $column), 'Ortsspalte ' . $column);
}

assertMaa4a(str_contains($sql, "location_kind VARCHAR(16) NOT NULL DEFAULT 'unknown'"), 'unbekannter Ort ist der Start');
assertMaa4a(str_contains($sql, "license_plate VARCHAR(32) NOT NULL DEFAULT ''"), 'Kennzeichen startet leer');
assertMaa4a(str_contains($sql, "'warehouse', 'vehicle', 'holder', 'unknown'"), 'Ort kennt Lager, Fahrzeug, Halter und unbekannt');
assertMaa4a(str_contains($sql, 'REFERENCES dg_stock_places (id)'), 'Lagerplatz zeigt auf die bestehende Lagerstruktur');
assertMaa4a(str_contains($sql, 'location_vehicle_id'), 'Ort kann ein Fahrzeug-Inventar nennen');
assertMaa4a(!preg_match('/ADD COLUMN[^;]*parent_asset_id|DROP COLUMN[^;]*parent_asset_id|CHANGE[^;]*parent_asset_id/i', $sql), 'Team-Gliederung bleibt unberührt');

assertMaa4a(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_team_asset_holders'), 'Tabelle dg_team_asset_holders');
foreach ([
    'team_asset_id',
    'contact_id',
    'held_from',
    'held_until',
    'created_by',
] as $column) {
    assertMaa4a(str_contains($holdersSql, $column), 'Halter-Spalte ' . $column);
}
assertMaa4a(str_contains($holdersSql, 'held_until DATETIME NULL'), 'Halter-Ende bleibt leer, solange gehalten');
assertMaa4a(!str_contains($holdersSql, 'updated_at'), 'Halter ohne updated_at');

assertMaa4a(str_contains($sql, 'CREATE TABLE IF NOT EXISTS dg_team_asset_location_events'), 'Tabelle dg_team_asset_location_events');
foreach ([
    'team_asset_id',
    'prev_location_kind',
    'prev_stock_place_id',
    'prev_location_vehicle_id',
    'location_kind',
    'stock_place_id',
    'location_vehicle_id',
    'contact_id',
    'created_by',
    'created_at',
    'note',
] as $column) {
    assertMaa4a(str_contains($eventsSql, $column), 'Ortshistorie-Spalte ' . $column);
}
assertMaa4a(!str_contains($eventsSql, 'updated_at'), 'Ortshistorie ohne updated_at');
assertMaa4a(!preg_match('/\bINSERT\b/i', $sql), 'kein Backfill');
assertMaa4a(!preg_match('/\bDELETE\s+FROM\b/i', $sql), 'Migration löscht keine Zeilen');
assertMaa4a(!preg_match('/\bUPDATE\s+dg_team_assets\b/i', $sql), 'kein geratener Ort per UPDATE');

$runner = (string) file_get_contents($root . '/src/Database/MigrationRunner.php');
assertMaa4a(substr_count($runner, $migrationName) >= 2, 'MigrationRunner kennt 196 in Heuristik und bekannten IDs');
assertMaa4a(str_contains($runner, "tableExists(\$pdo, 'dg_team_asset_holders')"), 'Heuristik prüft dg_team_asset_holders');
assertMaa4a(str_contains($runner, "tableExists(\$pdo, 'dg_team_asset_location_events')"), 'Heuristik prüft dg_team_asset_location_events');
assertMaa4a(str_contains($runner, "columnExists(\$pdo, 'dg_team_assets', 'location_kind')"), 'Heuristik prüft location_kind');
assertMaa4a(str_contains($runner, "columnExists(\$pdo, 'dg_team_assets', 'license_plate')"), 'Heuristik prüft license_plate');

$optionalDb = maa4aTryLocalDatabase();
if ($optionalDb instanceof PDO) {
    maa4aAssertLiveSchema($optionalDb, $path);
} else {
    echo "OK: keine lokale Wegwerf-DB, Vertrag der Datei geprüft\n";
}

echo "MAA4a Selftest bestanden.\n";
exit(0);

function maa4aTableSql(string $sql, string $table): string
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

function maa4aTryLocalDatabase(): ?PDO
{
    $host = getenv('DG_MAA4A_DB_HOST') ?: '127.0.0.1';
    $user = getenv('DG_MAA4A_DB_USER') ?: 'root';
    $pass = getenv('DG_MAA4A_DB_PASS');
    if ($pass === false) {
        $pass = '';
    }
    $name = 'dg_maa4a_selftest';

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

function maa4aApplyMigrationSql(PDO $pdo, string $migrationPath): void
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
        if (preg_match('/^(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|WITH)\b/i', $statement) === 1) {
            $stmt = $pdo->query($statement);
            if ($stmt instanceof PDOStatement) {
                $stmt->closeCursor();
            }
            continue;
        }
        $pdo->exec($statement);
    }
}

function maa4aAssertLiveSchema(PDO $pdo, string $migrationPath): void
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
        'CREATE TABLE dg_stock_places (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE dg_team_assets (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            team_id INT UNSIGNED NOT NULL,
            parent_asset_id INT UNSIGNED NULL,
            kind VARCHAR(32) NOT NULL DEFAULT \'other\',
            name VARCHAR(191) NOT NULL,
            inventory_no VARCHAR(64) NOT NULL DEFAULT \'\',
            notes TEXT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $pdo->exec(
        "INSERT INTO dg_team_assets (id, team_id, parent_asset_id, kind, name, inventory_no) VALUES
            (40, 1, NULL, 'vehicle', 'Bus', 'F-40'),
            (41, 1, 40, 'device', 'Messgerät', 'G-41')"
    );

    maa4aApplyMigrationSql($pdo, $migrationPath);
    maa4aApplyMigrationSql($pdo, $migrationPath);
    echo "OK: Migration ist erneut anwendbar\n";

    $columns = $pdo->query('SHOW COLUMNS FROM dg_team_assets')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['license_plate', 'location_kind', 'stock_place_id', 'location_vehicle_id', 'parent_asset_id'] as $column) {
        assertMaa4a(in_array($column, $columns, true), 'lebende Spalte ' . $column);
    }

    $rows = $pdo->query(
        'SELECT id, parent_asset_id, license_plate, location_kind, stock_place_id, location_vehicle_id
         FROM dg_team_assets ORDER BY id'
    )->fetchAll(PDO::FETCH_ASSOC);
    assertMaa4a(count($rows) === 2, 'bestehende Inventarzeilen bleiben');
    foreach ($rows as $row) {
        assertMaa4a((string) $row['location_kind'] === 'unknown', 'bestehende Zeile ' . $row['id'] . ' startet mit unbekanntem Ort');
        assertMaa4a((string) $row['license_plate'] === '', 'bestehende Zeile ' . $row['id'] . ' hat leeres Kennzeichen');
        assertMaa4a($row['stock_place_id'] === null, 'bestehende Zeile ' . $row['id'] . ' erhält keinen geratenen Lagerplatz');
        assertMaa4a($row['location_vehicle_id'] === null, 'bestehende Zeile ' . $row['id'] . ' rät kein Fahrzeug aus der Gliederung');
    }
    assertMaa4a((int) $rows[1]['parent_asset_id'] === 40, 'parent_asset_id bleibt die Team-Gliederung');

    assertMaa4a((int) $pdo->query('SELECT COUNT(*) FROM dg_team_asset_holders')->fetchColumn() === 0, 'Migration legt keinen Halter an');
    assertMaa4a((int) $pdo->query('SELECT COUNT(*) FROM dg_team_asset_location_events')->fetchColumn() === 0, 'Migration legt keine Ortshistorie an');

    $holderColumns = $pdo->query('SHOW COLUMNS FROM dg_team_asset_holders')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['id', 'team_asset_id', 'contact_id', 'held_from', 'held_until', 'created_by'] as $column) {
        assertMaa4a(in_array($column, $holderColumns, true), 'lebende Halter-Spalte ' . $column);
    }
    $eventColumns = $pdo->query('SHOW COLUMNS FROM dg_team_asset_location_events')->fetchAll(PDO::FETCH_COLUMN);
    foreach ([
        'id',
        'team_asset_id',
        'prev_location_kind',
        'prev_stock_place_id',
        'prev_location_vehicle_id',
        'location_kind',
        'stock_place_id',
        'location_vehicle_id',
        'contact_id',
        'created_by',
        'created_at',
        'note',
    ] as $column) {
        assertMaa4a(in_array($column, $eventColumns, true), 'lebende Ortshistorie-Spalte ' . $column);
    }

    $fks = $pdo->query(
        "SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME
         FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE()
           AND REFERENCED_TABLE_NAME IS NOT NULL
           AND TABLE_NAME IN ('dg_team_assets', 'dg_team_asset_holders', 'dg_team_asset_location_events')"
    )->fetchAll(PDO::FETCH_ASSOC);
    $fkMap = [];
    foreach ($fks as $fk) {
        $fkMap[$fk['TABLE_NAME'] . '.' . $fk['COLUMN_NAME']] = (string) $fk['REFERENCED_TABLE_NAME'];
    }
    assertMaa4a(($fkMap['dg_team_assets.stock_place_id'] ?? '') === 'dg_stock_places', 'Fremdschlüssel stock_place_id auf dg_stock_places');
    assertMaa4a(($fkMap['dg_team_assets.location_vehicle_id'] ?? '') === 'dg_team_assets', 'Fremdschlüssel location_vehicle_id auf dg_team_assets');
    assertMaa4a(($fkMap['dg_team_asset_holders.team_asset_id'] ?? '') === 'dg_team_assets', 'Halter zeigt auf das Inventar');
    assertMaa4a(($fkMap['dg_team_asset_holders.contact_id'] ?? '') === 'dg_contacts', 'Halter zeigt auf den Kontakt');
    assertMaa4a(($fkMap['dg_team_asset_location_events.team_asset_id'] ?? '') === 'dg_team_assets', 'Ortshistorie zeigt auf das Inventar');

    $pdo->exec('INSERT INTO dg_users (id) VALUES (1)');
    $pdo->exec('INSERT INTO dg_contacts (id) VALUES (7)');
    $pdo->exec('INSERT INTO dg_stock_places (id) VALUES (3)');

    $badKind = false;
    try {
        $pdo->exec("UPDATE dg_team_assets SET location_kind = 'desk' WHERE id = 41");
    } catch (Throwable) {
        $badKind = true;
    }
    assertMaa4a($badKind, 'unbekannte Ortsart wird abgelehnt');

    $pdo->exec("UPDATE dg_team_assets SET license_plate = 'B-DG 40' WHERE id = 40");
    $plate = (string) $pdo->query('SELECT license_plate FROM dg_team_assets WHERE id = 40')->fetchColumn();
    assertMaa4a($plate === 'B-DG 40', 'Kennzeichen steht am Fahrzeug');

    $devicePlate = false;
    try {
        $pdo->exec("UPDATE dg_team_assets SET license_plate = 'X' WHERE id = 41");
    } catch (Throwable) {
        $devicePlate = true;
    }
    assertMaa4a($devicePlate, 'Kennzeichen an einem Gerät wird abgelehnt');

    $pdo->exec(
        "UPDATE dg_team_assets
         SET location_kind = 'warehouse', stock_place_id = 3
         WHERE id = 41"
    );
    $pdo->exec(
        "UPDATE dg_team_assets
         SET location_kind = 'vehicle', location_vehicle_id = 40, stock_place_id = NULL
         WHERE id = 41"
    );
    $place = $pdo->query('SELECT location_kind, location_vehicle_id FROM dg_team_assets WHERE id = 41')->fetch(PDO::FETCH_ASSOC);
    assertMaa4a(($place['location_kind'] ?? '') === 'vehicle' && (int) $place['location_vehicle_id'] === 40, 'Gerät kann im Fahrzeug liegen');

    $pdo->exec(
        'INSERT INTO dg_team_asset_holders (team_asset_id, contact_id, created_by)
         VALUES (41, 7, 1)'
    );
    $heldUntil = $pdo->query('SELECT held_until FROM dg_team_asset_holders WHERE team_asset_id = 41')->fetchColumn();
    assertMaa4a($heldUntil === null, 'neuer Halter bleibt offen');

    $pdo->exec(
        "INSERT INTO dg_team_asset_location_events
            (team_asset_id, prev_location_kind, location_kind, location_vehicle_id, contact_id, created_by, note)
         VALUES (41, 'unknown', 'vehicle', 40, 7, 1, 'Im Fahrzeug belassen')"
    );
    $eventCount = (int) $pdo->query('SELECT COUNT(*) FROM dg_team_asset_location_events WHERE team_asset_id = 41')->fetchColumn();
    assertMaa4a($eventCount === 1, 'Ortshistorie nimmt eine Zeile auf');

    $assetDeleteBlocked = false;
    try {
        $pdo->exec('DELETE FROM dg_team_assets WHERE id = 41');
    } catch (Throwable) {
        $assetDeleteBlocked = true;
    }
    assertMaa4a($assetDeleteBlocked, 'Inventar mit Halter oder Ortshistorie bleibt erhalten');

    $pdo->exec('DROP DATABASE IF EXISTS dg_maa4a_selftest');
    echo "OK: lokale Wegwerf-DB hat Startort, Spalten und Fremdschlüssel geprüft\n";
}
