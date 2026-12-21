<?php
declare(strict_types=1);

/**
 * AP17c Guard: Seed Gruppe Nachhaltigkeit (Default inaktiv, keine Artikelwerte).
 *
 * Usage: php bin/article-properties-ap17c-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp17c(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$migration = DG_ROOT . '/database/migrations/189_article_property_sustainability_seed.sql';
assertAp17c(is_readable($migration), 'Migration 189_article_property_sustainability_seed.sql vorhanden');
$migBody = (string) file_get_contents($migration);

assertAp17c(str_contains($migBody, "'nachhaltigkeit'"), 'Seed enthält Gruppe nachhaltigkeit');
assertAp17c(str_contains($migBody, "'Nachhaltigkeit'"), 'Seed enthält Label Nachhaltigkeit');

$requiredPropertyCodes = [
    'recyclinganteil' => 'Recyclinganteil',
    'rohstoff_herkunft' => 'Herkunft der Rohstoffe',
    'entsorgungshinweis' => 'Entsorgungshinweis',
];
foreach ($requiredPropertyCodes as $code => $label) {
    assertAp17c(str_contains($migBody, "'" . $code . "'"), "Seed enthält Merkmal {$code}");
    assertAp17c(str_contains($migBody, "'" . $label . "'"), "Seed enthält Label {$label}");
}

assertAp17c(str_contains($migBody, "'decimal'"), 'Seed nutzt Dezimal für den Recyclinganteil');
assertAp17c(str_contains($migBody, "'text'"), 'Seed nutzt Text');
assertAp17c(str_contains($migBody, 'ON DUPLICATE KEY UPDATE'), 'Seeds idempotent (ON DUPLICATE KEY UPDATE)');
assertAp17c(str_contains($migBody, 'is_system'), 'Gruppe Nachhaltigkeit als System markiert');
assertAp17c(
    str_contains($migBody, 'default inaktiv') || str_contains($migBody, 'kein dg_instance_property_groups'),
    'Dokumentiert: Default inaktiv'
);
assertAp17c(
    !preg_match('/INSERT\s+INTO\s+dg_article_property_values/i', $migBody),
    'Seed legt keine Artikelwerte an'
);
assertAp17c(
    !preg_match('/INSERT\s+INTO\s+dg_instance_property_groups/i', $migBody),
    'Seed aktiviert die Gruppe nicht'
);

$runner = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
assertAp17c(substr_count($runner, '189_article_property_sustainability_seed.sql') >= 2, 'MigrationRunner kennt 189');
assertAp17c(str_contains($runner, 'hasArticlePropertySustainabilitySeed'), 'Satisfaction-Heuristik AP17c');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Seed-Check (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP17c Selftest OK (statisch)\n";
    exit(0);
}

$pdo = Database::pdo();
$articleId = 0;

try {
    MigrationRunner::runPending();
    assertAp17c(ArticlePropertyRepository::tablesReady(), 'Eigenschafts-Tabellen bereit');

    $applied = $pdo->query("SELECT COUNT(*) FROM dg_migrations WHERE id = '189_article_property_sustainability_seed.sql'");
    assertAp17c($applied !== false && (int) $applied->fetchColumn() === 1, 'Migration 189 registriert');

    $group = ArticlePropertyRepository::findGroupByCode('nachhaltigkeit');
    assertAp17c($group !== null, 'Gruppe nachhaltigkeit in DB');
    assertAp17c(!empty($group['is_system']), 'Gruppe nachhaltigkeit is_system');
    assertAp17c(empty($group['instance_active']), 'Gruppe nachhaltigkeit default inaktiv');

    $instance = $pdo->prepare(
        'SELECT is_active FROM dg_instance_property_groups WHERE group_id = :gid LIMIT 1'
    );
    $instance->execute(['gid' => (int) ($group['id'] ?? 0)]);
    $instanceRow = $instance->fetch(PDO::FETCH_ASSOC);
    assertAp17c(
        $instanceRow === false || (int) ($instanceRow['is_active'] ?? 1) === 0,
        'Keine aktive Instanz-Aktivierung für nachhaltigkeit'
    );

    $defsByCode = [];
    foreach (ArticlePropertyRepository::listProperties((int) $group['id'], false) as $def) {
        $defsByCode[(string) ($def['code'] ?? '')] = $def;
    }
    $expect = [
        'recyclinganteil' => 'decimal',
        'rohstoff_herkunft' => 'text',
        'entsorgungshinweis' => 'text',
    ];
    foreach ($expect as $code => $type) {
        assertAp17c(isset($defsByCode[$code]), "Definition nachhaltigkeit.{$code} in DB");
        assertAp17c(
            (string) ($defsByCode[$code]['data_type'] ?? '') === $type,
            "Definition nachhaltigkeit.{$code} Typ {$type}"
        );
        assertAp17c(empty($defsByCode[$code]['is_required']), "Merkmal {$code} nicht Pflicht");
    }
    assertAp17c(
        (string) ($defsByCode['recyclinganteil']['unit'] ?? '') === '%',
        'Recyclinganteil trägt die Einheit %'
    );

    $logistik = ArticlePropertyRepository::findGroupByCode('logistik');
    $qualitaet = ArticlePropertyRepository::findGroupByCode('qualitaet');
    assertAp17c($logistik !== null, 'Gruppe logistik bleibt vorhanden');
    assertAp17c($qualitaet !== null, 'Gruppe qualitaet bleibt vorhanden');

    $valueCount = $pdo->prepare(
        'SELECT COUNT(*) FROM dg_article_property_values v
         INNER JOIN dg_article_properties p ON p.id = v.property_id
         WHERE p.group_id = :gid'
    );
    $valueCount->execute(['gid' => (int) $group['id']]);
    assertAp17c((int) $valueCount->fetchColumn() === 0, 'Seed hat keinen Artikelwert angelegt');

    $activeOnly = ArticlePropertyRepository::listActiveDefinitions();
    $seedActive = array_filter(
        $activeOnly,
        static fn (array $d): bool => (string) ($d['group_code'] ?? '') === 'nachhaltigkeit'
    );
    assertAp17c(count($seedActive) === 0, 'Nachhaltigkeits-Seed ohne Aktivierung nicht in listActiveDefinitions');

    $articleNumber = 'AP17C-' . strtoupper(bin2hex(random_bytes(2)));
    $insArticle = $pdo->prepare(
        'INSERT INTO dg_calendar_articles
            (article_number, catalog_kind, gtin, title, unit, tax_type, price_gross, work_minutes, is_active, track_stock, stock_qty, min_stock)
         VALUES
            (:article_number, :catalog_kind, :gtin, :title, :unit, :tax_type, :price_gross, :work_minutes, 1, 1, 3, 1)'
    );
    $insArticle->execute([
        'article_number' => $articleNumber,
        'catalog_kind' => 'product',
        'gtin' => '',
        'title' => 'Selftest Artikel ohne Nachhaltigkeitswert',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
    ]);
    $articleId = (int) $pdo->lastInsertId();
    assertAp17c($articleId > 0, 'Testartikel angelegt');

    $valueCount->execute(['gid' => (int) $group['id']]);
    assertAp17c((int) $valueCount->fetchColumn() === 0, 'Neuer Artikel erhält keinen Nachhaltigkeitswert');

    $stock = $pdo->prepare('SELECT stock_qty FROM dg_calendar_articles WHERE id = :id');
    $stock->execute(['id' => $articleId]);
    assertAp17c((float) $stock->fetchColumn() === 3.0, 'Bestand nach Seed unverändert');

    $sql = (string) file_get_contents($migration);
    foreach (preg_split('/;\s*\n/', $sql) ?: [] as $statement) {
        $statement = trim(preg_replace('/^--.*$/m', '', $statement) ?? '');
        if ($statement === '') {
            continue;
        }
        $pdo->exec($statement);
    }
    $groupAgain = ArticlePropertyRepository::findGroupByCode('nachhaltigkeit');
    assertAp17c($groupAgain !== null && empty($groupAgain['instance_active']), 'Erneutes Seed lässt die Gruppe inaktiv');
    $valueCount->execute(['gid' => (int) $group['id']]);
    assertAp17c((int) $valueCount->fetchColumn() === 0, 'Erneutes Seed legt keinen Artikelwert an');
} finally {
    if ($articleId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_article_property_values WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_article_property_history WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
        $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $articleId]);
    }
}

echo "AP17c Selftest OK\n";
exit(0);
