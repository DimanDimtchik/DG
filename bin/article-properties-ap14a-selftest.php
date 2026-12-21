<?php
declare(strict_types=1);

/**
 * AP14a Guard: Schema Klassifikation, Zoll, Ursprung, Herstellernummer.
 *
 * Usage: php bin/article-properties-ap14a-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp14a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$mig = DG_ROOT . '/database/migrations/184_article_classification.sql';
assertAp14a(is_readable($mig), 'Migration 184 vorhanden');
$migBody = (string) file_get_contents($mig);
foreach ([
    'class_system VARCHAR(16)',
    'class_code VARCHAR(64)',
    'class_label VARCHAR(191)',
    'hs_code VARCHAR(16)',
    'origin_country CHAR(2)',
    'manufacturer_sku VARCHAR(64)',
    'dg_calendar_articles',
] as $needle) {
    assertAp14a(str_contains($migBody, $needle), "Migration: {$needle}");
}
assertAp14a(!preg_match('/\bUPDATE\b/i', $migBody), 'Kein Backfill per UPDATE');
assertAp14a(!preg_match('/\bINSERT\b/i', $migBody), 'Kein Backfill per INSERT');

$runner = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
assertAp14a(substr_count($runner, '184_article_classification.sql') >= 2, 'MigrationRunner kennt 184');
assertAp14a(str_contains($runner, "columnExists(\$pdo, 'dg_calendar_articles', 'class_system')"), 'Runner prüft class_system');
assertAp14a(str_contains($runner, "columnExists(\$pdo, 'dg_calendar_articles', 'manufacturer_sku')"), 'Runner prüft manufacturer_sku');

$view = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp14a(!str_contains($view, 'class_system'), 'Noch keine Maske: class_system');
assertAp14a(!str_contains($view, 'manufacturer_sku'), 'Noch keine Maske: manufacturer_sku');
assertAp14a(!preg_match('/\bAP14a\b/', $view), 'Keine Plan-Codes in der View');

$repo = (string) file_get_contents(DG_ROOT . '/src/Calendar/CalendarArticleRepository.php');
assertAp14a(!str_contains($repo, 'class_system'), 'Speichern schreibt die Kennung noch nicht');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Schema (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP14a Selftest OK (statisch)\n";
    exit(0);
}

$pdo = Database::pdo();
$columns = [
    'class_system' => 'varchar(16)',
    'class_code' => 'varchar(64)',
    'class_label' => 'varchar(191)',
    'hs_code' => 'varchar(16)',
    'origin_country' => 'char(2)',
    'manufacturer_sku' => 'varchar(64)',
];

$columnMeta = static function (PDO $pdo, string $column): ?array {
    $stmt = $pdo->query('SHOW COLUMNS FROM `dg_calendar_articles` LIKE ' . $pdo->quote($column));
    $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;

    return is_array($row) ? $row : null;
};

$dropKennung = static function (PDO $pdo) use ($columns): void {
    foreach (array_keys($columns) as $column) {
        $meta = $pdo->query('SHOW COLUMNS FROM `dg_calendar_articles` LIKE ' . $pdo->quote($column));
        if ($meta !== false && $meta->fetchColumn() !== false) {
            $pdo->exec('ALTER TABLE dg_calendar_articles DROP COLUMN `' . $column . '`');
        }
    }
    $pdo->prepare('DELETE FROM dg_migrations WHERE id = :id')->execute(['id' => '184_article_classification.sql']);
};

$articleId = 0;
$legacyId = 0;

try {
    MigrationRunner::runPending();
    foreach ($columns as $column => $type) {
        $meta = $columnMeta($pdo, $column);
        assertAp14a($meta !== null, "Spalte {$column} da");
        $fieldType = strtolower((string) ($meta['Type'] ?? ''));
        assertAp14a($fieldType === $type, "Spalte {$column} Typ {$type}");
        assertAp14a(($meta['Null'] ?? '') === 'NO', "Spalte {$column} leer bleibt leer");
        $default = $meta['Default'] ?? null;
        assertAp14a($default === '' || $default === null, "Spalte {$column} ohne Vorgabewert-Backfill");
    }

    $applied = $pdo->query("SELECT COUNT(*) FROM dg_migrations WHERE id = '184_article_classification.sql'");
    assertAp14a($applied !== false && (int) $applied->fetchColumn() === 1, 'Migration 184 registriert');

    // Alter Artikel: Stamm ohne die neuen Spalten anlegen, dann Migration erneut anwenden.
    $dropKennung($pdo);
    foreach (array_keys($columns) as $column) {
        assertAp14a($columnMeta($pdo, $column) === null, "Vorbereitung ohne {$column}");
    }

    $legacyNumber = 'AP14A-L-' . strtoupper(bin2hex(random_bytes(2)));
    $ins = $pdo->prepare(
        'INSERT INTO dg_calendar_articles
            (article_number, catalog_kind, gtin, title, unit, tax_type, price_gross, work_minutes, is_active, track_stock, stock_qty)
         VALUES
            (:article_number, :catalog_kind, :gtin, :title, :unit, :tax_type, :price_gross, :work_minutes, 1, 0, 0)'
    );
    $ins->execute([
        'article_number' => $legacyNumber,
        'catalog_kind' => 'product',
        'gtin' => '',
        'title' => 'Selftest alter Artikel ohne Klassifikation',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
    ]);
    $legacyId = (int) $pdo->lastInsertId();
    assertAp14a($legacyId > 0, 'Alter Artikel ohne Klassifikationsspalten angelegt');

    $sql = (string) file_get_contents($mig);
    foreach (preg_split('/;\s*\n/', $sql) ?: [] as $statement) {
        $statement = trim(preg_replace('/^--.*$/m', '', $statement) ?? '');
        if ($statement === '' || str_starts_with($statement, 'SET NAMES')) {
            if (str_starts_with($statement, 'SET NAMES')) {
                $pdo->exec($statement);
            }
            continue;
        }
        $pdo->exec($statement);
    }
    $pdo->prepare('INSERT INTO dg_migrations (id) VALUES (:id)')->execute(['id' => '184_article_classification.sql']);
    assertAp14a(true, 'Migration 184 nach Altbestand erneut angewendet');
    foreach (array_keys($columns) as $column) {
        assertAp14a($columnMeta($pdo, $column) !== null, "Nach Altbestand Spalte {$column} da");
    }

    $legacy = $pdo->prepare('SELECT * FROM dg_calendar_articles WHERE id = :id');
    $legacy->execute(['id' => $legacyId]);
    $legacyRow = $legacy->fetch(PDO::FETCH_ASSOC);
    assertAp14a(is_array($legacyRow), 'Alter Artikel bleibt lesbar');
    assertAp14a((string) ($legacyRow['title'] ?? '') === 'Selftest alter Artikel ohne Klassifikation', 'Alter Artikel behält die Bezeichnung');
    assertAp14a((string) ($legacyRow['tax_type'] ?? '') === 'ust19', 'Alter Artikel bleibt ohne Klassifikation gültig');
    foreach (array_keys($columns) as $column) {
        assertAp14a(trim((string) ($legacyRow[$column] ?? '')) === '', "Alter Artikel {$column} bleibt leer");
    }
    assertAp14a((float) ($legacyRow['stock_qty'] ?? -1) === 0.0, 'Alter Artikel Bestand unverändert');

    $articleId = CalendarArticleRepository::save([
        'catalog_kind' => 'product',
        'article_number' => 'AP14A-N-' . strtoupper(bin2hex(random_bytes(2))),
        'title' => 'Selftest neuer Artikel ohne Klassifikation',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 0,
    ]);
    assertAp14a($articleId > 0, 'Neuer Artikel ohne Klassifikation angelegt');
    $fresh = $pdo->prepare('SELECT * FROM dg_calendar_articles WHERE id = :id');
    $fresh->execute(['id' => $articleId]);
    $freshRow = $fresh->fetch(PDO::FETCH_ASSOC);
    assertAp14a(is_array($freshRow), 'Neuer Artikel bleibt lesbar');
    foreach (array_keys($columns) as $column) {
        assertAp14a(trim((string) ($freshRow[$column] ?? '')) === '', "Neuer Artikel {$column} bleibt leer");
    }
    $stockBefore = (string) ($freshRow['stock_qty'] ?? '');
    $loaded = CalendarArticleRepository::findById($articleId);
    assertAp14a(is_array($loaded) && (int) ($loaded['id'] ?? 0) === $articleId, 'Artikel ohne Klassifikation bleibt gültig');
    $fresh->execute(['id' => $articleId]);
    $after = $fresh->fetch(PDO::FETCH_ASSOC);
    assertAp14a((string) ($after['stock_qty'] ?? '') === $stockBefore, 'Lesen ändert den Bestand nicht');
} finally {
    foreach ([$articleId, $legacyId] as $aid) {
        if ($aid > 0) {
            try {
                $pdo->prepare('DELETE FROM dg_article_property_history WHERE article_id = :id')->execute(['id' => $aid]);
            } catch (Throwable) {
            }
            try {
                $pdo->prepare('DELETE FROM dg_article_property_values WHERE article_id = :id')->execute(['id' => $aid]);
            } catch (Throwable) {
            }
            $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $aid]);
        }
    }
    try {
        foreach (array_keys($columns) as $column) {
            if ($columnMeta($pdo, $column) === null) {
                $sql = (string) file_get_contents($mig);
                foreach (preg_split('/;\s*\n/', $sql) ?: [] as $statement) {
                    $statement = trim(preg_replace('/^--.*$/m', '', $statement) ?? '');
                    if ($statement === '') {
                        continue;
                    }
                    $pdo->exec($statement);
                }
                break;
            }
        }
        $pdo->prepare('INSERT IGNORE INTO dg_migrations (id) VALUES (:id)')
            ->execute(['id' => '184_article_classification.sql']);
    } catch (Throwable) {
    }
}

echo "AP14a Selftest OK\n";
exit(0);
