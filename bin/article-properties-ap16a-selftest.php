<?php
declare(strict_types=1);

/**
 * AP16a Guard: Schema Einkauf (Mindestmenge, Lieferzeit, Bestelleinheit).
 *
 * Usage: php bin/article-properties-ap16a-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp16a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$mig = DG_ROOT . '/database/migrations/186_article_purchase_order_fields.sql';
assertAp16a(is_readable($mig), 'Migration 186 vorhanden');
$migBody = (string) file_get_contents($mig);
foreach ([
    'dg_article_purchase_sources',
    'min_order_qty DECIMAL(18,6)',
    'lead_time_days INT',
    'order_unit_code VARCHAR(32)',
    'NULL',
] as $needle) {
    assertAp16a(str_contains($migBody, $needle), "Migration: {$needle}");
}
assertAp16a(!preg_match('/\bUPDATE\b/i', $migBody), 'Kein Backfill per UPDATE');
assertAp16a(!preg_match('/\bINSERT\b/i', $migBody), 'Kein Backfill per INSERT');

$runner = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
assertAp16a(substr_count($runner, '186_article_purchase_order_fields.sql') >= 2, 'MigrationRunner kennt 186');
assertAp16a(
    str_contains($runner, "columnExists(\$pdo, 'dg_article_purchase_sources', 'min_order_qty')"),
    'Runner prüft min_order_qty'
);
assertAp16a(
    str_contains($runner, "columnExists(\$pdo, 'dg_article_purchase_sources', 'lead_time_days')"),
    'Runner prüft lead_time_days'
);
assertAp16a(
    str_contains($runner, "columnExists(\$pdo, 'dg_article_purchase_sources', 'order_unit_code')"),
    'Runner prüft order_unit_code'
);

$view = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp16a(!preg_match('/\bAP16a\b/', $view), 'Keine Plan-Codes in der View');
assertAp16a(!str_contains($view, 'min_order_qty'), 'Noch keine Maske für die Mindestmenge');
assertAp16a(!str_contains($view, 'lead_time_days'), 'Noch keine Maske für die Lieferzeit');
assertAp16a(!str_contains($view, 'order_unit_code'), 'Noch keine Maske für die Bestelleinheit');

$sourceRepo = (string) file_get_contents(DG_ROOT . '/src/Inventory/ArticlePurchaseSourceRepository.php');
assertAp16a($sourceRepo !== '', 'Einkaufsquellen bleiben der Speicherort');
assertAp16a(!str_contains($sourceRepo, 'min_order_qty'), 'Speichern der Einkaufsfelder folgt erst in AP16b');
assertAp16a(!str_contains($sourceRepo, 'lead_time_days'), 'Speichern der Lieferzeit folgt erst in AP16b');
assertAp16a(!str_contains($sourceRepo, 'order_unit_code'), 'Speichern der Bestelleinheit folgt erst in AP16b');

$purchaseList = (string) file_get_contents(DG_ROOT . '/src/Inventory/PurchaseListService.php');
assertAp16a(str_contains($purchaseList, 'min_stock'), 'Einkaufsliste rechnet weiter mit dem Mindestbestand');
assertAp16a(!str_contains($purchaseList, 'min_order_qty'), 'Einkaufsliste liest die Mindestmenge noch nicht');
assertAp16a(!str_contains($purchaseList, 'lead_time_days'), 'Einkaufsliste liest die Lieferzeit noch nicht');
assertAp16a(!str_contains($purchaseList, 'order_unit_code'), 'Einkaufsliste liest die Bestelleinheit noch nicht');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Schema (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP16a Selftest OK (statisch)\n";
    exit(0);
}

$pdo = Database::pdo();
$columns = [
    'min_order_qty' => ['type' => 'decimal(18,6)', 'null' => 'YES'],
    'lead_time_days' => ['type' => 'int', 'null' => 'YES'],
    'order_unit_code' => ['type' => 'varchar(32)', 'null' => 'NO'],
];

$columnMeta = static function (PDO $pdo, string $column): ?array {
    $stmt = $pdo->query('SHOW COLUMNS FROM `dg_article_purchase_sources` LIKE ' . $pdo->quote($column));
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

$dropOrderFields = static function (PDO $pdo) use ($columns, $columnMeta): void {
    foreach (array_keys($columns) as $column) {
        if ($columnMeta($pdo, $column) !== null) {
            $pdo->exec('ALTER TABLE dg_article_purchase_sources DROP COLUMN `' . $column . '`');
        }
    }
    $pdo->prepare('DELETE FROM dg_migrations WHERE id = :id')->execute(['id' => '186_article_purchase_order_fields.sql']);
};

$articleId = 0;
$legacySourceId = 0;

try {
    MigrationRunner::runPending();
    foreach ($columns as $column => $expect) {
        $meta = $columnMeta($pdo, $column);
        assertAp16a($meta !== null, "Spalte {$column} da");
        $fieldType = strtolower((string) ($meta['Type'] ?? ''));
        if ($expect['type'] === 'int') {
            assertAp16a(str_starts_with($fieldType, 'int'), "Spalte {$column} Typ INT");
        } else {
            assertAp16a($fieldType === $expect['type'], "Spalte {$column} Typ {$expect['type']}");
        }
        assertAp16a(($meta['Null'] ?? '') === $expect['null'], "Spalte {$column} Leer-Regel");
        $default = $meta['Default'] ?? null;
        if ($column === 'order_unit_code') {
            assertAp16a($default === '' || $default === null, "Spalte {$column} leer bleibt leer");
        } else {
            assertAp16a($default === null || strtoupper((string) $default) === 'NULL', "Spalte {$column} ohne Vorgabewert-Backfill");
        }
    }

    $applied = $pdo->query("SELECT COUNT(*) FROM dg_migrations WHERE id = '186_article_purchase_order_fields.sql'");
    assertAp16a($applied !== false && (int) $applied->fetchColumn() === 1, 'Migration 186 registriert');

    // Alte Quelle: Tabelle ohne die neuen Spalten, Zeile anlegen, dann Migration erneut anwenden.
    $dropOrderFields($pdo);
    foreach (array_keys($columns) as $column) {
        assertAp16a($columnMeta($pdo, $column) === null, "Vorbereitung ohne {$column}");
    }

    $legacyNumber = 'AP16A-L-' . strtoupper(bin2hex(random_bytes(2)));
    $insArticle = $pdo->prepare(
        'INSERT INTO dg_calendar_articles
            (article_number, catalog_kind, gtin, title, unit, tax_type, price_gross, work_minutes, is_active, track_stock, stock_qty, min_stock)
         VALUES
            (:article_number, :catalog_kind, :gtin, :title, :unit, :tax_type, :price_gross, :work_minutes, 1, 1, 1, 2)'
    );
    $insArticle->execute([
        'article_number' => $legacyNumber,
        'catalog_kind' => 'product',
        'gtin' => '',
        'title' => 'Selftest alte Einkaufsquelle ohne Mindestmenge',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
    ]);
    $articleId = (int) $pdo->lastInsertId();
    assertAp16a($articleId > 0, 'Artikel für alte Einkaufsquelle angelegt');

    $insSource = $pdo->prepare(
        'INSERT INTO dg_article_purchase_sources
            (article_id, supplier_name, purchase_price, currency, order_url, external_sku, is_preferred, sort_order, note)
         VALUES
            (:article_id, :supplier_name, :purchase_price, :currency, :order_url, :external_sku, 1, 0, :note)'
    );
    $insSource->execute([
        'article_id' => $articleId,
        'supplier_name' => 'Selftest Lieferant',
        'purchase_price' => 1.2500,
        'currency' => 'EUR',
        'order_url' => '',
        'external_sku' => 'ALT-1',
        'note' => '',
    ]);
    $legacySourceId = (int) $pdo->lastInsertId();
    assertAp16a($legacySourceId > 0, 'Alte Einkaufsquelle ohne Mindestmenge angelegt');

    $applyMigrationSql($pdo, $mig);
    $pdo->prepare('INSERT INTO dg_migrations (id) VALUES (:id)')->execute(['id' => '186_article_purchase_order_fields.sql']);
    assertAp16a($columnMeta($pdo, 'min_order_qty') !== null, 'Migration 186 nach Altbestand erneut angewendet');

    $legacy = $pdo->prepare('SELECT * FROM dg_article_purchase_sources WHERE id = :id');
    $legacy->execute(['id' => $legacySourceId]);
    $legacyRow = $legacy->fetch(PDO::FETCH_ASSOC);
    assertAp16a(is_array($legacyRow), 'Alte Einkaufsquelle bleibt lesbar');
    assertAp16a((string) ($legacyRow['supplier_name'] ?? '') === 'Selftest Lieferant', 'Alte Einkaufsquelle behält den Lieferanten');
    assertAp16a((string) ($legacyRow['external_sku'] ?? '') === 'ALT-1', 'Alte Einkaufsquelle behält die Lieferantennummer');
    assertAp16a((float) ($legacyRow['purchase_price'] ?? 0) === 1.25, 'Alte Einkaufsquelle behält den Einkaufspreis');
    assertAp16a(
        array_key_exists('min_order_qty', $legacyRow) && $legacyRow['min_order_qty'] === null,
        'Alte Quelle ohne Mindestmenge gültig'
    );
    assertAp16a(
        array_key_exists('lead_time_days', $legacyRow) && $legacyRow['lead_time_days'] === null,
        'Alte Quelle ohne Lieferzeit gültig'
    );
    assertAp16a(
        array_key_exists('order_unit_code', $legacyRow) && trim((string) $legacyRow['order_unit_code']) === '',
        'Alte Quelle ohne Bestelleinheit bleibt bei der Lagereinheit'
    );

    $stock = $pdo->prepare('SELECT stock_qty, min_stock FROM dg_calendar_articles WHERE id = :id');
    $stock->execute(['id' => $articleId]);
    $stockRow = $stock->fetch(PDO::FETCH_ASSOC);
    assertAp16a(is_array($stockRow) && (float) ($stockRow['stock_qty'] ?? -1) === 1.0, 'Bestand nach Schema unverändert');
    assertAp16a((float) ($stockRow['min_stock'] ?? -1) === 2.0, 'Mindestbestand nach Schema unverändert');

    $sources = ArticlePurchaseSourceRepository::forArticle($articleId);
    assertAp16a(count($sources) === 1, 'Bestehendes Lesen der Einkaufsquellen bleibt gültig');
    assertAp16a((string) ($sources[0]['supplier_name'] ?? '') === 'Selftest Lieferant', 'Bestehendes Lesen findet die alte Quelle');

    ArticlePurchaseSourceRepository::replaceFromInput($articleId, [
        'purchase_sources' => [
            [
                'supplier_name' => 'Selftest Lieferant',
                'purchase_price' => '1.25',
                'currency' => 'EUR',
                'external_sku' => 'ALT-1',
                'is_preferred' => 1,
            ],
        ],
    ]);
    $saved = $pdo->prepare(
        'SELECT supplier_name, min_order_qty, lead_time_days, order_unit_code
         FROM dg_article_purchase_sources WHERE article_id = :aid ORDER BY sort_order ASC, id ASC'
    );
    $saved->execute(['aid' => $articleId]);
    $savedRows = $saved->fetchAll(PDO::FETCH_ASSOC) ?: [];
    assertAp16a(count($savedRows) === 1, 'Bestehendes Speichern der Einkaufsquellen bleibt gültig');
    $savedRow = $savedRows[0];
    assertAp16a((string) ($savedRow['supplier_name'] ?? '') === 'Selftest Lieferant', 'Gespeicherte Quelle behält den Lieferanten');
    assertAp16a($savedRow['min_order_qty'] === null, 'Neue Quelle ohne Mindestmenge bleibt gültig');
    assertAp16a($savedRow['lead_time_days'] === null, 'Neue Quelle ohne Lieferzeit bleibt gültig');
    assertAp16a(trim((string) ($savedRow['order_unit_code'] ?? '')) === '', 'Neue Quelle ohne Bestelleinheit bleibt gültig');
    $legacySourceId = 0;

    $stock->execute(['id' => $articleId]);
    $afterSave = $stock->fetch(PDO::FETCH_ASSOC);
    assertAp16a(is_array($afterSave) && (float) ($afterSave['stock_qty'] ?? -1) === 1.0, 'Quellen-Speichern ändert den Bestand nicht');

    PurchaseListService::rebuildFromStock();
    $open = $pdo->prepare(
        "SELECT suggested_qty FROM dg_purchase_list_items
         WHERE article_id = :aid AND status = 'open' ORDER BY id DESC LIMIT 1"
    );
    $open->execute(['aid' => $articleId]);
    $suggested = $open->fetchColumn();
    assertAp16a($suggested !== false, 'Einkaufsliste nimmt den Artikel weiter über den Mindestbestand auf');
    assertAp16a((float) $suggested === 2.0, 'Einkaufsliste schlägt weiter die Fehlmenge zum Mindestbestand vor');
    $stock->execute(['id' => $articleId]);
    $afterList = $stock->fetch(PDO::FETCH_ASSOC);
    assertAp16a(is_array($afterList) && (float) ($afterList['stock_qty'] ?? -1) === 1.0, 'Einkaufsliste ändert den Bestand nicht');
} finally {
    if ($articleId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_purchase_list_items WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_article_purchase_sources WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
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
        if ($columnMeta($pdo, 'min_order_qty') === null) {
            $applyMigrationSql($pdo, $mig);
        }
        $pdo->prepare('INSERT IGNORE INTO dg_migrations (id) VALUES (:id)')
            ->execute(['id' => '186_article_purchase_order_fields.sql']);
    } catch (Throwable) {
    }
}

echo "AP16a Selftest OK\n";
exit(0);
