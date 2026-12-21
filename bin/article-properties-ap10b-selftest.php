<?php
declare(strict_types=1);

/**
 * AP10b Guard: Schema Importlauf und Prüfliste.
 *
 * Usage: php bin/article-properties-ap10b-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp10b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$mig = DG_ROOT . '/database/migrations/190_article_standard_import.sql';
assertAp10b(is_readable($mig), 'Migration 190 vorhanden');
$migBody = (string) file_get_contents($mig);
foreach ([
    'dg_article_standard_imports',
    'dg_article_standard_import_rows',
    'source_system VARCHAR(16)',
    'file_name VARCHAR(191)',
    'status VARCHAR(16)',
    'created_at DATETIME',
    'created_by INT UNSIGNED',
    'import_id INT UNSIGNED',
    'article_id INT UNSIGNED',
    'match_key VARCHAR(64)',
    'field_key VARCHAR(64)',
    'group_code VARCHAR(64)',
    'old_value TEXT',
    'new_value TEXT',
    'row_status VARCHAR(16)',
    'reject_reason VARCHAR(191)',
    "'preview'",
    "'applied'",
    "'discarded'",
    "'new'",
    "'same'",
    "'conflict'",
    "'unmatched'",
    "'rejected'",
    "'kept'",
] as $needle) {
    assertAp10b(str_contains($migBody, $needle), "Migration: {$needle}");
}
assertAp10b(!preg_match('/\bUPDATE\b/i', $migBody), 'Kein Backfill per UPDATE');
assertAp10b(!preg_match('/\bINSERT\b/i', $migBody), 'Kein Backfill per INSERT');
assertAp10b(!preg_match('/\bALTER TABLE\s+dg_calendar_articles\b/i', $migBody), 'Stamm wird nicht verändert');
assertAp10b(!preg_match('/dg_stock_movements/i', $migBody), 'Keine Bestandsbewegung');

$runner = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
assertAp10b(substr_count($runner, '190_article_standard_import.sql') >= 2, 'MigrationRunner kennt 190');
assertAp10b(
    str_contains($runner, "tableExists(\$pdo, 'dg_article_standard_imports')"),
    'Runner prüft den Importlauf'
);
assertAp10b(
    str_contains($runner, "tableExists(\$pdo, 'dg_article_standard_import_rows')"),
    'Runner prüft die Prüfliste'
);
assertAp10b(
    str_contains($runner, "columnExists(\$pdo, 'dg_article_standard_import_rows', 'reject_reason')"),
    'Runner prüft reject_reason'
);
assertAp10b(
    str_contains($runner, "columnExists(\$pdo, 'dg_article_standard_import_rows', 'group_code')"),
    'Runner prüft group_code'
);

$view = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp10b(!preg_match('/\bAP10b\b/', $view), 'Keine Plan-Codes in der View');
assertAp10b(!str_contains($view, 'dg_article_standard_imports'), 'Noch keine Maske für den Importlauf');
assertAp10b(!str_contains($view, 'Klassifikation einlesen'), 'Noch keine Maske zum Einlesen');

assertAp10b(
    !is_readable(DG_ROOT . '/src/Catalog/ArticleStandardImportService.php'),
    'Noch kein Leser für den Standards-Import'
);

if (!Database::isConfigured()) {
    echo "SKIP: Live-Schema (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP10b Selftest OK (statisch)\n";
    exit(0);
}

$pdo = Database::pdo();

$columnMeta = static function (PDO $pdo, string $table, string $column): ?array {
    $stmt = $pdo->query('SHOW COLUMNS FROM `' . $table . '` LIKE ' . $pdo->quote($column));
    $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;

    return is_array($row) ? $row : null;
};

$tableExists = static function (PDO $pdo, string $table): bool {
    $stmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table));

    return $stmt !== false && $stmt->fetchColumn() !== false;
};

$applyMigrationSql = static function (PDO $pdo, string $mig): void {
    $sql = (string) file_get_contents($mig);
    foreach (preg_split('/;\s*\n/', $sql) ?: [] as $statement) {
        $statement = trim(preg_replace('/^--.*$/m', '', $statement) ?? '');
        if ($statement === '') {
            continue;
        }
        $pdo->exec($statement);
    }
};

$dropImportTables = static function (PDO $pdo) use ($tableExists): void {
    if ($tableExists($pdo, 'dg_article_standard_import_rows')) {
        $pdo->exec('DROP TABLE dg_article_standard_import_rows');
    }
    if ($tableExists($pdo, 'dg_article_standard_imports')) {
        $pdo->exec('DROP TABLE dg_article_standard_imports');
    }
    $pdo->prepare('DELETE FROM dg_migrations WHERE id = :id')->execute(['id' => '190_article_standard_import.sql']);
};

$articleId = 0;
$importId = 0;

try {
    MigrationRunner::runPending();

    $importColumns = [
        'id' => ['null' => 'NO'],
        'source_system' => ['type' => 'varchar(16)', 'null' => 'NO'],
        'file_name' => ['type' => 'varchar(191)', 'null' => 'NO'],
        'status' => ['type' => 'varchar(16)', 'null' => 'NO'],
        'created_at' => ['null' => 'NO'],
        'created_by' => ['null' => 'YES'],
    ];
    $rowColumns = [
        'id' => ['null' => 'NO'],
        'import_id' => ['null' => 'NO'],
        'article_id' => ['null' => 'YES'],
        'match_key' => ['type' => 'varchar(64)', 'null' => 'NO'],
        'field_key' => ['type' => 'varchar(64)', 'null' => 'NO'],
        'group_code' => ['type' => 'varchar(64)', 'null' => 'NO'],
        'old_value' => ['type' => 'text', 'null' => 'YES'],
        'new_value' => ['type' => 'text', 'null' => 'YES'],
        'row_status' => ['type' => 'varchar(16)', 'null' => 'NO'],
        'reject_reason' => ['type' => 'varchar(191)', 'null' => 'NO'],
    ];

    assertAp10b($tableExists($pdo, 'dg_article_standard_imports'), 'Tabelle Importlauf da');
    assertAp10b($tableExists($pdo, 'dg_article_standard_import_rows'), 'Tabelle Prüfliste da');

    foreach ($importColumns as $column => $expect) {
        $meta = $columnMeta($pdo, 'dg_article_standard_imports', $column);
        assertAp10b($meta !== null, "Lauf-Spalte {$column} da");
        if (isset($expect['type'])) {
            assertAp10b(strtolower((string) ($meta['Type'] ?? '')) === $expect['type'], "Lauf-Spalte {$column} Typ {$expect['type']}");
        }
        assertAp10b(($meta['Null'] ?? '') === $expect['null'], "Lauf-Spalte {$column} Leer-Regel");
    }
    foreach ($rowColumns as $column => $expect) {
        $meta = $columnMeta($pdo, 'dg_article_standard_import_rows', $column);
        assertAp10b($meta !== null, "Prüflist-Spalte {$column} da");
        if (isset($expect['type'])) {
            assertAp10b(strtolower((string) ($meta['Type'] ?? '')) === $expect['type'], "Prüflist-Spalte {$column} Typ {$expect['type']}");
        }
        assertAp10b(($meta['Null'] ?? '') === $expect['null'], "Prüflist-Spalte {$column} Leer-Regel");
    }

    $statusDefault = $columnMeta($pdo, 'dg_article_standard_imports', 'status');
    assertAp10b(($statusDefault['Default'] ?? '') === 'preview', 'Neuer Lauf beginnt als Vorschau');

    $applied = $pdo->query("SELECT COUNT(*) FROM dg_migrations WHERE id = '190_article_standard_import.sql'");
    assertAp10b($applied !== false && (int) $applied->fetchColumn() === 1, 'Migration 190 registriert');

    $articleCountBefore = (int) $pdo->query('SELECT COUNT(*) FROM dg_calendar_articles')->fetchColumn();

    $legacyNumber = 'AP10B-L-' . strtoupper(bin2hex(random_bytes(2)));
    $insArticle = $pdo->prepare(
        'INSERT INTO dg_calendar_articles
            (article_number, catalog_kind, gtin, title, unit, tax_type, price_gross, work_minutes, is_active, track_stock, stock_qty, class_system, class_code, class_label)
         VALUES
            (:article_number, :catalog_kind, :gtin, :title, :unit, :tax_type, :price_gross, :work_minutes, 1, 1, 3, :class_system, :class_code, :class_label)'
    );
    $insArticle->execute([
        'article_number' => $legacyNumber,
        'catalog_kind' => 'product',
        'gtin' => '4006381333931',
        'title' => 'Selftest Artikel vor Importschema',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 2.5,
        'work_minutes' => 0,
        'class_system' => 'gpc',
        'class_code' => '10001234',
        'class_label' => 'Getränk',
    ]);
    $articleId = (int) $pdo->lastInsertId();
    assertAp10b($articleId > 0, 'Artikel für den Schema-Lauf angelegt');

    $before = $pdo->prepare('SELECT * FROM dg_calendar_articles WHERE id = :id');
    $before->execute(['id' => $articleId]);
    $beforeRow = $before->fetch(PDO::FETCH_ASSOC);
    assertAp10b(is_array($beforeRow), 'Artikel vor dem erneuten Schema lesbar');

    $dropImportTables($pdo);
    assertAp10b(!$tableExists($pdo, 'dg_article_standard_imports'), 'Vorbereitung ohne Importlauf');
    assertAp10b(!$tableExists($pdo, 'dg_article_standard_import_rows'), 'Vorbereitung ohne Prüfliste');

    $applyMigrationSql($pdo, $mig);
    $pdo->prepare('INSERT INTO dg_migrations (id) VALUES (:id)')->execute(['id' => '190_article_standard_import.sql']);
    assertAp10b($tableExists($pdo, 'dg_article_standard_imports'), 'Migration 190 nach Altbestand erneut angewendet');
    assertAp10b($tableExists($pdo, 'dg_article_standard_import_rows'), 'Prüfliste nach Altbestand erneut angelegt');

    $after = $pdo->prepare('SELECT * FROM dg_calendar_articles WHERE id = :id');
    $after->execute(['id' => $articleId]);
    $afterRow = $after->fetch(PDO::FETCH_ASSOC);
    assertAp10b(is_array($afterRow), 'Artikel nach dem Schema lesbar');
    foreach (['article_number', 'gtin', 'title', 'tax_type', 'price_gross', 'stock_qty', 'class_system', 'class_code', 'class_label', 'track_stock'] as $field) {
        assertAp10b((string) ($afterRow[$field] ?? '') === (string) ($beforeRow[$field] ?? ''), "Artikel {$field} unverändert");
    }

    $articleCountAfter = (int) $pdo->query('SELECT COUNT(*) FROM dg_calendar_articles')->fetchColumn();
    assertAp10b($articleCountAfter === $articleCountBefore + 1, 'Schema legt keinen Artikel an');

    $importCount = (int) $pdo->query('SELECT COUNT(*) FROM dg_article_standard_imports')->fetchColumn();
    $rowCount = (int) $pdo->query('SELECT COUNT(*) FROM dg_article_standard_import_rows')->fetchColumn();
    assertAp10b($importCount === 0, 'Schema legt keinen Importlauf an');
    assertAp10b($rowCount === 0, 'Schema legt keine Prüflistzeile an');

    $pdo->prepare(
        'INSERT INTO dg_article_standard_imports (source_system, file_name, status, created_by)
         VALUES (:source_system, :file_name, :status, NULL)'
    )->execute([
        'source_system' => 'gpc',
        'file_name' => 'klassifikation.csv',
        'status' => 'preview',
    ]);
    $importId = (int) $pdo->lastInsertId();
    assertAp10b($importId > 0, 'Leerer Lauf lässt sich anlegen');

    $pdo->prepare(
        'INSERT INTO dg_article_standard_import_rows
            (import_id, article_id, match_key, field_key, group_code, old_value, new_value, row_status, reject_reason)
         VALUES
            (:import_id, :article_id, :match_key, :field_key, :group_code, :old_value, :new_value, :row_status, :reject_reason)'
    )->execute([
        'import_id' => $importId,
        'article_id' => $articleId,
        'match_key' => $legacyNumber,
        'field_key' => 'class_code',
        'group_code' => '',
        'old_value' => '10001234',
        'new_value' => '10009999',
        'row_status' => 'conflict',
        'reject_reason' => '',
    ]);
    $pdo->prepare(
        'INSERT INTO dg_article_standard_import_rows
            (import_id, article_id, match_key, field_key, group_code, old_value, new_value, row_status, reject_reason)
         VALUES
            (:import_id, NULL, :match_key, :field_key, :group_code, NULL, :new_value, :row_status, :reject_reason)'
    )->execute([
        'import_id' => $importId,
        'match_key' => 'UNBEKANNT',
        'field_key' => 'class_code',
        'group_code' => '',
        'new_value' => '10000000',
        'row_status' => 'unmatched',
        'reject_reason' => '',
    ]);

    $stored = $pdo->prepare(
        'SELECT article_id, row_status, old_value, new_value FROM dg_article_standard_import_rows
         WHERE import_id = :id ORDER BY id ASC'
    );
    $stored->execute(['id' => $importId]);
    $storedRows = $stored->fetchAll(PDO::FETCH_ASSOC) ?: [];
    assertAp10b(count($storedRows) === 2, 'Prüfliste nimmt Konflikt und fehlenden Treffer auf');
    assertAp10b((string) ($storedRows[0]['row_status'] ?? '') === 'conflict', 'Konfliktzeile bleibt Konflikt');
    assertAp10b((string) ($storedRows[0]['old_value'] ?? '') === '10001234', 'Konflikt zeigt den alten Wert');
    assertAp10b($storedRows[1]['article_id'] === null, 'Ohne Treffer bleibt der Artikel leer');

    $still = $pdo->prepare('SELECT class_code, stock_qty, price_gross FROM dg_calendar_articles WHERE id = :id');
    $still->execute(['id' => $articleId]);
    $stillRow = $still->fetch(PDO::FETCH_ASSOC);
    assertAp10b(is_array($stillRow) && (string) ($stillRow['class_code'] ?? '') === '10001234', 'Prüfliste ändert die Klassifikation nicht');
    assertAp10b((float) ($stillRow['stock_qty'] ?? -1) === 3.0, 'Prüfliste ändert den Bestand nicht');
    assertAp10b((float) ($stillRow['price_gross'] ?? -1) === 2.5, 'Prüfliste ändert den Preis nicht');

    $rejectedStatus = false;
    try {
        $pdo->prepare(
            'INSERT INTO dg_article_standard_imports (source_system, file_name, status) VALUES (:source_system, :file_name, :status)'
        )->execute([
            'source_system' => 'gpc',
            'file_name' => 'ungueltig.csv',
            'status' => 'offen',
        ]);
    } catch (Throwable) {
        $rejectedStatus = true;
    }
    assertAp10b($rejectedStatus, 'Unbekannter Laufstatus wird abgelehnt');

    $rejectedSource = false;
    try {
        $pdo->prepare(
            'INSERT INTO dg_article_standard_imports (source_system, file_name, status) VALUES (:source_system, :file_name, :status)'
        )->execute([
            'source_system' => 'fremd',
            'file_name' => 'fremd.csv',
            'status' => 'preview',
        ]);
    } catch (Throwable) {
        $rejectedSource = true;
    }
    assertAp10b($rejectedSource, 'Unbekanntes Quellsystem wird abgelehnt');
} finally {
    if ($importId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_article_standard_import_rows WHERE import_id = :id')->execute(['id' => $importId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_article_standard_imports WHERE id = :id')->execute(['id' => $importId]);
        } catch (Throwable) {
        }
    }
    try {
        $pdo->exec("DELETE FROM dg_article_standard_imports WHERE file_name IN ('ungueltig.csv', 'fremd.csv', 'klassifikation.csv')");
    } catch (Throwable) {
    }
    if ($articleId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_article_property_history WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_article_property_values WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
        $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $articleId]);
    }
    try {
        if (!$tableExists($pdo, 'dg_article_standard_imports') || !$tableExists($pdo, 'dg_article_standard_import_rows')) {
            $applyMigrationSql($pdo, $mig);
        }
        $pdo->prepare('INSERT IGNORE INTO dg_migrations (id) VALUES (:id)')
            ->execute(['id' => '190_article_standard_import.sql']);
    } catch (Throwable) {
    }
}

echo "AP10b Selftest OK\n";
exit(0);
