<?php
declare(strict_types=1);

/**
 * AP15a Guard: Schema Verpackungskette (parent_pack_unit_id).
 *
 * Usage: php bin/article-properties-ap15a-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp15a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$mig = DG_ROOT . '/database/migrations/185_article_pack_chain.sql';
assertAp15a(is_readable($mig), 'Migration 185 vorhanden');
$migBody = (string) file_get_contents($mig);
foreach ([
    'dg_article_pack_units',
    'parent_pack_unit_id INT UNSIGNED',
    'NULL',
] as $needle) {
    assertAp15a(str_contains($migBody, $needle), "Migration: {$needle}");
}
assertAp15a(!preg_match('/\bUPDATE\b/i', $migBody), 'Kein Backfill per UPDATE');
assertAp15a(!preg_match('/\bINSERT\b/i', $migBody), 'Kein Backfill per INSERT');

$runner = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
assertAp15a(substr_count($runner, '185_article_pack_chain.sql') >= 2, 'MigrationRunner kennt 185');
assertAp15a(
    str_contains($runner, "columnExists(\$pdo, 'dg_article_pack_units', 'parent_pack_unit_id')"),
    'Runner prüft parent_pack_unit_id'
);

$view = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp15a(!preg_match('/\bAP15a\b/', $view), 'Keine Plan-Codes in der View');
assertAp15a(!str_contains($view, 'parent_pack_unit_id'), 'Noch keine Maske für die Verpackungskette');

$packRepo = (string) file_get_contents(DG_ROOT . '/src/Catalog/ArticlePackUnitRepository.php');
assertAp15a($packRepo !== '', 'Pack-Einheiten bleiben der Speicherort');
assertAp15a(!str_contains($packRepo, 'parent_pack_unit_id'), 'Speichern der Kette folgt erst in AP15b');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Schema (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP15a Selftest OK (statisch)\n";
    exit(0);
}

$pdo = Database::pdo();

$columnMeta = static function (PDO $pdo): ?array {
    $stmt = $pdo->query("SHOW COLUMNS FROM `dg_article_pack_units` LIKE 'parent_pack_unit_id'");
    $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;

    return is_array($row) ? $row : null;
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

$dropParent = static function (PDO $pdo) use ($columnMeta): void {
    if ($columnMeta($pdo) !== null) {
        $pdo->exec('ALTER TABLE dg_article_pack_units DROP COLUMN `parent_pack_unit_id`');
    }
    $pdo->prepare('DELETE FROM dg_migrations WHERE id = :id')->execute(['id' => '185_article_pack_chain.sql']);
};

$articleId = 0;
$legacyPackId = 0;

try {
    MigrationRunner::runPending();
    $meta = $columnMeta($pdo);
    assertAp15a($meta !== null, 'Spalte parent_pack_unit_id da');
    $fieldType = strtolower((string) ($meta['Type'] ?? ''));
    assertAp15a(str_contains($fieldType, 'int') && str_contains($fieldType, 'unsigned'), 'Spalte parent_pack_unit_id Typ INT UNSIGNED');
    assertAp15a(($meta['Null'] ?? '') === 'YES', 'Spalte parent_pack_unit_id darf leer sein');
    $default = $meta['Default'] ?? null;
    assertAp15a($default === null || strtoupper((string) $default) === 'NULL', 'Spalte parent_pack_unit_id ohne Vorgabewert-Backfill');

    $applied = $pdo->query("SELECT COUNT(*) FROM dg_migrations WHERE id = '185_article_pack_chain.sql'");
    assertAp15a($applied !== false && (int) $applied->fetchColumn() === 1, 'Migration 185 registriert');

    // Alte Pack-Zeile: Tabelle ohne die neue Spalte, Zeile anlegen, dann Migration erneut anwenden.
    $dropParent($pdo);
    assertAp15a($columnMeta($pdo) === null, 'Vorbereitung ohne parent_pack_unit_id');

    $legacyNumber = 'AP15A-L-' . strtoupper(bin2hex(random_bytes(2)));
    $insArticle = $pdo->prepare(
        'INSERT INTO dg_calendar_articles
            (article_number, catalog_kind, gtin, title, unit, tax_type, price_gross, work_minutes, is_active, track_stock, stock_qty)
         VALUES
            (:article_number, :catalog_kind, :gtin, :title, :unit, :tax_type, :price_gross, :work_minutes, 1, 1, 4)'
    );
    $insArticle->execute([
        'article_number' => $legacyNumber,
        'catalog_kind' => 'product',
        'gtin' => '',
        'title' => 'Selftest alte Pack-Zeile ohne Eltern',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
    ]);
    $articleId = (int) $pdo->lastInsertId();
    assertAp15a($articleId > 0, 'Artikel für alte Pack-Zeile angelegt');

    $insPack = $pdo->prepare(
        'INSERT INTO dg_article_pack_units
            (article_id, code, label, factor_to_stock, barcode, is_sales_default, sort_order)
         VALUES
            (:article_id, :code, :label, :factor_to_stock, :barcode, 1, 0)'
    );
    $insPack->execute([
        'article_id' => $articleId,
        'code' => 'carton',
        'label' => 'Karton',
        'factor_to_stock' => 12,
        'barcode' => '',
    ]);
    $legacyPackId = (int) $pdo->lastInsertId();
    assertAp15a($legacyPackId > 0, 'Alte Pack-Zeile ohne Elternspalte angelegt');

    $applyMigrationSql($pdo, $mig);
    $pdo->prepare('INSERT INTO dg_migrations (id) VALUES (:id)')->execute(['id' => '185_article_pack_chain.sql']);
    assertAp15a($columnMeta($pdo) !== null, 'Migration 185 nach Altbestand erneut angewendet');

    $legacy = $pdo->prepare('SELECT * FROM dg_article_pack_units WHERE id = :id');
    $legacy->execute(['id' => $legacyPackId]);
    $legacyRow = $legacy->fetch(PDO::FETCH_ASSOC);
    assertAp15a(is_array($legacyRow), 'Alte Pack-Zeile bleibt lesbar');
    assertAp15a((string) ($legacyRow['code'] ?? '') === 'carton', 'Alte Pack-Zeile behält den Code');
    assertAp15a((string) ($legacyRow['label'] ?? '') === 'Karton', 'Alte Pack-Zeile behält die Bezeichnung');
    assertAp15a((float) ($legacyRow['factor_to_stock'] ?? 0) === 12.0, 'Alte Pack-Zeile behält den Faktor');
    assertAp15a(
        array_key_exists('parent_pack_unit_id', $legacyRow) && $legacyRow['parent_pack_unit_id'] === null,
        'Alte Pack-Zeile bleibt ohne Eltern gültig'
    );

    $stock = $pdo->prepare('SELECT stock_qty FROM dg_calendar_articles WHERE id = :id');
    $stock->execute(['id' => $articleId]);
    assertAp15a((float) $stock->fetchColumn() === 4.0, 'Bestand nach Schema unverändert');

    $units = ArticlePackUnitRepository::forArticle($articleId);
    assertAp15a(count($units) === 1, 'Bestehendes Lesen der Pack-Einheiten bleibt gültig');
    assertAp15a((string) ($units[0]['code'] ?? '') === 'carton', 'Bestehendes Lesen findet die alte Pack-Zeile');

    ArticlePackUnitRepository::replaceFromInput($articleId, [
        'pack_units_present' => '1',
        'pack_units' => [
            ['code' => 'carton', 'label' => 'Karton', 'factor_to_stock' => '12', 'is_sales_default' => 1],
            ['code' => 'pallet', 'label' => 'Palette', 'factor_to_stock' => '120'],
        ],
    ]);
    $saved = $pdo->prepare(
        'SELECT code, parent_pack_unit_id FROM dg_article_pack_units WHERE article_id = :aid ORDER BY sort_order ASC, id ASC'
    );
    $saved->execute(['aid' => $articleId]);
    $savedRows = $saved->fetchAll(PDO::FETCH_ASSOC) ?: [];
    assertAp15a(count($savedRows) === 2, 'Bestehendes Speichern der Pack-Einheiten bleibt gültig');
    foreach ($savedRows as $savedRow) {
        assertAp15a(
            array_key_exists('parent_pack_unit_id', $savedRow) && $savedRow['parent_pack_unit_id'] === null,
            'Neue Pack-Zeile ohne Eltern bleibt gültig'
        );
    }
    $legacyPackId = 0;

    $stock->execute(['id' => $articleId]);
    assertAp15a((float) $stock->fetchColumn() === 4.0, 'Pack-Speichern ändert den Bestand nicht');
} finally {
    if ($articleId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_article_pack_units WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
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
        if ($columnMeta($pdo) === null) {
            $applyMigrationSql($pdo, $mig);
        }
        $pdo->prepare('INSERT IGNORE INTO dg_migrations (id) VALUES (:id)')
            ->execute(['id' => '185_article_pack_chain.sql']);
    } catch (Throwable) {
    }
}

echo "AP15a Selftest OK\n";
exit(0);
