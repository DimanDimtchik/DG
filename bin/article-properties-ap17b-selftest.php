<?php
declare(strict_types=1);

/**
 * AP17b Guard: Seed Gruppe Qualität und Recht (Default inaktiv, keine Artikelwerte).
 *
 * Usage: php bin/article-properties-ap17b-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp17b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$migration = DG_ROOT . '/database/migrations/188_article_property_quality_seed.sql';
assertAp17b(is_readable($migration), 'Migration 188_article_property_quality_seed.sql vorhanden');
$migBody = (string) file_get_contents($migration);

assertAp17b(str_contains($migBody, "'qualitaet'"), 'Seed enthält Gruppe qualitaet');
assertAp17b(str_contains($migBody, "'Qualität und Recht'"), 'Seed enthält Label Qualität und Recht');

$requiredPropertyCodes = [
    'ce_hinweis' => 'CE-Hinweis',
    'norm' => 'Norm',
    'warnhinweis' => 'Warnhinweis',
    'sicherheitsdatenblatt' => 'Sicherheitsdatenblatt',
];
foreach ($requiredPropertyCodes as $code => $label) {
    assertAp17b(str_contains($migBody, "'" . $code . "'"), "Seed enthält Merkmal {$code}");
    assertAp17b(str_contains($migBody, "'" . $label . "'"), "Seed enthält Label {$label}");
}

assertAp17b(str_contains($migBody, "'boolean'"), 'Seed nutzt Ja/Nein');
assertAp17b(str_contains($migBody, "'text'"), 'Seed nutzt Text');
assertAp17b(!preg_match("/'(file|upload|attachment|datei)'/i", $migBody), 'Kein Datei-Upload-Merkmal');
assertAp17b(!str_contains($migBody, "'nachhaltigkeit'"), 'Kein Vorgriff auf die Gruppe Nachhaltigkeit');
assertAp17b(str_contains($migBody, 'ON DUPLICATE KEY UPDATE'), 'Seeds idempotent (ON DUPLICATE KEY UPDATE)');
assertAp17b(str_contains($migBody, 'is_system'), 'Gruppe Qualität als System markiert');
assertAp17b(
    str_contains($migBody, 'default inaktiv') || str_contains($migBody, 'kein dg_instance_property_groups'),
    'Dokumentiert: Default inaktiv'
);
assertAp17b(
    !preg_match('/INSERT\s+INTO\s+dg_article_property_values/i', $migBody),
    'Seed legt keine Artikelwerte an'
);
assertAp17b(
    !preg_match('/INSERT\s+INTO\s+dg_instance_property_groups/i', $migBody),
    'Seed aktiviert die Gruppe nicht'
);

$runner = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
assertAp17b(substr_count($runner, '188_article_property_quality_seed.sql') >= 2, 'MigrationRunner kennt 188');
assertAp17b(str_contains($runner, 'hasArticlePropertyQualitySeed'), 'Satisfaction-Heuristik AP17b');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Seed-Check (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP17b Selftest OK (statisch)\n";
    exit(0);
}

$pdo = Database::pdo();
$articleId = 0;

try {
    MigrationRunner::runPending();
    assertAp17b(ArticlePropertyRepository::tablesReady(), 'Eigenschafts-Tabellen bereit');

    $applied = $pdo->query("SELECT COUNT(*) FROM dg_migrations WHERE id = '188_article_property_quality_seed.sql'");
    assertAp17b($applied !== false && (int) $applied->fetchColumn() === 1, 'Migration 188 registriert');

    $group = ArticlePropertyRepository::findGroupByCode('qualitaet');
    assertAp17b($group !== null, 'Gruppe qualitaet in DB');
    assertAp17b(!empty($group['is_system']), 'Gruppe qualitaet is_system');
    assertAp17b(empty($group['instance_active']), 'Gruppe qualitaet default inaktiv');

    $instance = $pdo->prepare(
        'SELECT is_active FROM dg_instance_property_groups WHERE group_id = :gid LIMIT 1'
    );
    $instance->execute(['gid' => (int) ($group['id'] ?? 0)]);
    $instanceRow = $instance->fetch(PDO::FETCH_ASSOC);
    assertAp17b(
        $instanceRow === false || (int) ($instanceRow['is_active'] ?? 1) === 0,
        'Keine aktive Instanz-Aktivierung für qualitaet'
    );

    $defsByCode = [];
    foreach (ArticlePropertyRepository::listProperties((int) $group['id'], false) as $def) {
        $defsByCode[(string) ($def['code'] ?? '')] = $def;
    }
    $expect = [
        'ce_hinweis' => 'boolean',
        'norm' => 'text',
        'warnhinweis' => 'text',
        'sicherheitsdatenblatt' => 'boolean',
    ];
    foreach ($expect as $code => $type) {
        assertAp17b(isset($defsByCode[$code]), "Definition qualitaet.{$code} in DB");
        assertAp17b(
            (string) ($defsByCode[$code]['data_type'] ?? '') === $type,
            "Definition qualitaet.{$code} Typ {$type}"
        );
        assertAp17b(empty($defsByCode[$code]['is_required']), "Merkmal {$code} nicht Pflicht");
    }
    foreach ($defsByCode as $code => $def) {
        $type = (string) ($def['data_type'] ?? '');
        assertAp17b(
            $type === 'text' || $type === 'boolean',
            "Merkmal {$code} nur Text oder Ja/Nein"
        );
    }

    $valueCount = $pdo->prepare(
        'SELECT COUNT(*) FROM dg_article_property_values v
         INNER JOIN dg_article_properties p ON p.id = v.property_id
         WHERE p.group_id = :gid'
    );
    $valueCount->execute(['gid' => (int) $group['id']]);
    assertAp17b((int) $valueCount->fetchColumn() === 0, 'Seed hat keinen Artikelwert angelegt');

    $activeOnly = ArticlePropertyRepository::listActiveDefinitions();
    $seedActive = array_filter(
        $activeOnly,
        static fn (array $d): bool => (string) ($d['group_code'] ?? '') === 'qualitaet'
    );
    assertAp17b(count($seedActive) === 0, 'Qualitäts-Seed ohne Aktivierung nicht in listActiveDefinitions');

    $articleNumber = 'AP17B-' . strtoupper(bin2hex(random_bytes(2)));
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
        'title' => 'Selftest Artikel ohne Qualitätswert',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
    ]);
    $articleId = (int) $pdo->lastInsertId();
    assertAp17b($articleId > 0, 'Testartikel angelegt');

    $valueCount->execute(['gid' => (int) $group['id']]);
    assertAp17b((int) $valueCount->fetchColumn() === 0, 'Neuer Artikel erhält keinen Qualitätswert');

    $stock = $pdo->prepare('SELECT stock_qty FROM dg_calendar_articles WHERE id = :id');
    $stock->execute(['id' => $articleId]);
    assertAp17b((float) $stock->fetchColumn() === 3.0, 'Bestand nach Seed unverändert');

    $sql = (string) file_get_contents($migration);
    foreach (preg_split('/;\s*\n/', $sql) ?: [] as $statement) {
        $statement = trim(preg_replace('/^--.*$/m', '', $statement) ?? '');
        if ($statement === '') {
            continue;
        }
        $pdo->exec($statement);
    }
    $groupAgain = ArticlePropertyRepository::findGroupByCode('qualitaet');
    assertAp17b($groupAgain !== null && empty($groupAgain['instance_active']), 'Erneutes Seed lässt die Gruppe inaktiv');
    $valueCount->execute(['gid' => (int) $group['id']]);
    assertAp17b((int) $valueCount->fetchColumn() === 0, 'Erneutes Seed legt keinen Artikelwert an');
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

echo "AP17b Selftest OK\n";
exit(0);
