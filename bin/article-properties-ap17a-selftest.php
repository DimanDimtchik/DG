<?php
declare(strict_types=1);

/**
 * AP17a Guard: Seed Gruppe Logistik (Default inaktiv, keine Artikelwerte).
 *
 * Usage: php bin/article-properties-ap17a-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp17a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$migration = DG_ROOT . '/database/migrations/187_article_property_logistics_seed.sql';
assertAp17a(is_readable($migration), 'Migration 187_article_property_logistics_seed.sql vorhanden');
$migBody = (string) file_get_contents($migration);

assertAp17a(str_contains($migBody, "'logistik'"), 'Seed enthält Gruppe logistik');
assertAp17a(str_contains($migBody, "'Logistik'"), 'Seed enthält Label Logistik');

$requiredPropertyCodes = [
    'versandgewicht_kg' => 'Versandgewicht',
    'sperrgut' => 'Sperrgut',
    'zerbrechlich' => 'Zerbrechlich',
    'kuehltransport' => 'Kühltransport',
];
foreach ($requiredPropertyCodes as $code => $label) {
    assertAp17a(str_contains($migBody, "'" . $code . "'"), "Seed enthält Merkmal {$code}");
    assertAp17a(str_contains($migBody, "'" . $label . "'"), "Seed enthält Label {$label}");
}

assertAp17a(!str_contains($migBody, "'gefahrstoff'"), 'Kein zweites Gefahrstoff-Feld in der Gruppe Logistik');
assertAp17a(!str_contains($migBody, "'qualitaet'"), 'Kein Vorgriff auf die Gruppe Qualität');
assertAp17a(!str_contains($migBody, "'nachhaltigkeit'"), 'Kein Vorgriff auf die Gruppe Nachhaltigkeit');
assertAp17a(str_contains($migBody, 'ON DUPLICATE KEY UPDATE'), 'Seeds idempotent (ON DUPLICATE KEY UPDATE)');
assertAp17a(str_contains($migBody, 'is_system'), 'Gruppe Logistik als System markiert');
assertAp17a(
    str_contains($migBody, 'default inaktiv') || str_contains($migBody, 'kein dg_instance_property_groups'),
    'Dokumentiert: Default inaktiv'
);
assertAp17a(
    !preg_match('/INSERT\s+INTO\s+dg_article_property_values/i', $migBody),
    'Seed legt keine Artikelwerte an'
);
assertAp17a(
    !preg_match('/INSERT\s+INTO\s+dg_instance_property_groups/i', $migBody),
    'Seed aktiviert die Gruppe nicht'
);

$runner = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
assertAp17a(substr_count($runner, '187_article_property_logistics_seed.sql') >= 2, 'MigrationRunner kennt 187');
assertAp17a(str_contains($runner, 'hasArticlePropertyLogisticsSeed'), 'Satisfaction-Heuristik AP17a');

$storage = (string) file_get_contents(DG_ROOT . '/database/migrations/163_article_property_base_seeds.sql');
assertAp17a(str_contains($storage, "'gefahrstoff'"), 'Gefahrstoff bleibt in der Gruppe Lagerung');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Seed-Check (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP17a Selftest OK (statisch)\n";
    exit(0);
}

$pdo = Database::pdo();
$articleId = 0;

try {
    MigrationRunner::runPending();
    assertAp17a(ArticlePropertyRepository::tablesReady(), 'Eigenschafts-Tabellen bereit');

    $applied = $pdo->query("SELECT COUNT(*) FROM dg_migrations WHERE id = '187_article_property_logistics_seed.sql'");
    assertAp17a($applied !== false && (int) $applied->fetchColumn() === 1, 'Migration 187 registriert');

    $group = ArticlePropertyRepository::findGroupByCode('logistik');
    assertAp17a($group !== null, 'Gruppe logistik in DB');
    assertAp17a(!empty($group['is_system']), 'Gruppe logistik is_system');
    assertAp17a(empty($group['instance_active']), 'Gruppe logistik default inaktiv');

    $instance = $pdo->prepare(
        'SELECT is_active FROM dg_instance_property_groups WHERE group_id = :gid LIMIT 1'
    );
    $instance->execute(['gid' => (int) ($group['id'] ?? 0)]);
    $instanceRow = $instance->fetch(PDO::FETCH_ASSOC);
    assertAp17a(
        $instanceRow === false || (int) ($instanceRow['is_active'] ?? 1) === 0,
        'Keine aktive Instanz-Aktivierung für logistik'
    );

    $defsByCode = [];
    foreach (ArticlePropertyRepository::listProperties((int) $group['id'], false) as $def) {
        $defsByCode[(string) ($def['code'] ?? '')] = $def;
    }
    $expect = [
        'versandgewicht_kg' => 'decimal',
        'sperrgut' => 'boolean',
        'zerbrechlich' => 'boolean',
        'kuehltransport' => 'boolean',
    ];
    foreach ($expect as $code => $type) {
        assertAp17a(isset($defsByCode[$code]), "Definition logistik.{$code} in DB");
        assertAp17a(
            (string) ($defsByCode[$code]['data_type'] ?? '') === $type,
            "Definition logistik.{$code} Typ {$type}"
        );
        assertAp17a(empty($defsByCode[$code]['is_required']), "Merkmal {$code} nicht Pflicht");
    }
    assertAp17a(!isset($defsByCode['gefahrstoff']), 'Gruppe logistik hat kein Merkmal gefahrstoff');

    $storageGroup = ArticlePropertyRepository::findGroupByCode('lagerung');
    assertAp17a($storageGroup !== null, 'Gruppe lagerung bleibt vorhanden');
    $storageDefs = [];
    foreach (ArticlePropertyRepository::listProperties((int) $storageGroup['id'], false) as $def) {
        $storageDefs[(string) ($def['code'] ?? '')] = $def;
    }
    assertAp17a(isset($storageDefs['gefahrstoff']), 'Gefahrstoff bleibt an der Gruppe Lagerung');

    $valueCount = $pdo->prepare(
        'SELECT COUNT(*) FROM dg_article_property_values v
         INNER JOIN dg_article_properties p ON p.id = v.property_id
         WHERE p.group_id = :gid'
    );
    $valueCount->execute(['gid' => (int) $group['id']]);
    assertAp17a((int) $valueCount->fetchColumn() === 0, 'Seed hat keinen Artikelwert angelegt');

    $activeOnly = ArticlePropertyRepository::listActiveDefinitions();
    $seedActive = array_filter(
        $activeOnly,
        static fn (array $d): bool => (string) ($d['group_code'] ?? '') === 'logistik'
    );
    assertAp17a(count($seedActive) === 0, 'Logistik-Seed ohne Aktivierung nicht in listActiveDefinitions');

    $articleNumber = 'AP17A-' . strtoupper(bin2hex(random_bytes(2)));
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
        'title' => 'Selftest Artikel ohne Logistikwert',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
    ]);
    $articleId = (int) $pdo->lastInsertId();
    assertAp17a($articleId > 0, 'Testartikel angelegt');

    $valueCount->execute(['gid' => (int) $group['id']]);
    assertAp17a((int) $valueCount->fetchColumn() === 0, 'Neuer Artikel erhält keinen Logistikwert');

    $stock = $pdo->prepare('SELECT stock_qty FROM dg_calendar_articles WHERE id = :id');
    $stock->execute(['id' => $articleId]);
    assertAp17a((float) $stock->fetchColumn() === 3.0, 'Bestand nach Seed unverändert');

    $sql = (string) file_get_contents($migration);
    foreach (preg_split('/;\s*\n/', $sql) ?: [] as $statement) {
        $statement = trim(preg_replace('/^--.*$/m', '', $statement) ?? '');
        if ($statement === '') {
            continue;
        }
        $pdo->exec($statement);
    }
    $groupAgain = ArticlePropertyRepository::findGroupByCode('logistik');
    assertAp17a($groupAgain !== null && empty($groupAgain['instance_active']), 'Erneutes Seed lässt die Gruppe inaktiv');
    $valueCount->execute(['gid' => (int) $group['id']]);
    assertAp17a((int) $valueCount->fetchColumn() === 0, 'Erneutes Seed legt keinen Artikelwert an');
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

echo "AP17a Selftest OK\n";
exit(0);
