<?php
declare(strict_types=1);

/**
 * AP13a Guard: Katalogsuche über suchbare Merkmale aktiver Gruppen.
 *
 * Usage: php bin/article-properties-ap13a-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp13a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$repo = (string) file_get_contents(DG_ROOT . '/src/Catalog/ArticlePropertyRepository.php');
assertAp13a(str_contains($repo, 'function searchCatalog'), 'searchCatalog vorhanden');
assertAp13a(str_contains($repo, 'CATALOG_SEARCH_LIMIT'), 'Grenze 200 vorhanden');
assertAp13a(str_contains($repo, 'is_searchable = 1'), 'Suche nur suchbare Merkmale');
assertAp13a(str_contains($repo, 'i.is_active = 1'), 'Suche nur aktive Gruppen');

$view = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp13a(str_contains($view, 'Merkmal suchen'), 'Suchfeld-Text Merkmal suchen');
assertAp13a(str_contains($view, 'dg-article-catalog-search'), 'Suchfeld an der Katalogliste');
assertAp13a(str_contains($view, 'name="q"'), 'Suchparameter q');
assertAp13a(str_contains($view, 'class="dg-search"'), 'Suche nutzt dg-search');
assertAp13a(!preg_match('/\bAP13a?\b/', $view), 'Keine Plan-Codes in der View');
assertAp13a(!str_contains($view, 'is_filterable'), 'Kein Katalogfilter in dieser ID');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertAp13a(str_contains($index, 'ArticlePropertyRepository::searchCatalog'), 'Katalog-Zweig ruft die Suche');
assertAp13a(str_contains($index, 'catalogSearchQuery'), 'Suchtext an die Seite');

assertAp13a(ArticlePropertyRepository::CATALOG_SEARCH_LIMIT === 200, 'Grenze ist 200');

$small = [
    ['id' => 900000001, 'article_number' => 'AP13A-1', 'title' => 'Kupferdraht', 'gtin' => '4006381333931'],
    ['id' => 900000002, 'article_number' => 'AP13A-2', 'title' => 'Holzleiste', 'gtin' => ''],
];
$byNumber = ArticlePropertyRepository::searchCatalog($small, 'AP13A-1');
assertAp13a(count($byNumber['articles']) === 1 && (int) $byNumber['articles'][0]['id'] === 900000001, 'Nummer findet den Artikel');
$byTitle = ArticlePropertyRepository::searchCatalog($small, 'holz');
assertAp13a(count($byTitle['articles']) === 1 && (int) $byTitle['articles'][0]['id'] === 900000002, 'Bezeichnung findet den Artikel');
$byGtin = ArticlePropertyRepository::searchCatalog($small, '4006381333931');
assertAp13a(count($byGtin['articles']) === 1, 'GTIN findet den Artikel');

$many = [];
for ($i = 1; $i <= 201; $i++) {
    $many[] = [
        'id' => 910000000 + $i,
        'article_number' => 'CAP-' . $i,
        'title' => 'Kappzeile ' . $i,
        'gtin' => '',
    ];
}
$overEmpty = ArticlePropertyRepository::searchCatalog($many, '');
assertAp13a($overEmpty['needs_query'] === true, 'Ohne Suchtext über 200: Suchtext verlangen');
assertAp13a($overEmpty['articles'] === [], 'Ohne Suchtext über 200: nichts still abschneiden');
assertAp13a($overEmpty['match_count'] === 201, 'Ohne Suchtext über 200: Zahl nennen');
$overMsg = ArticlePropertyRepository::catalogSearchLimitMessage(201, '');
assertAp13a(str_contains($overMsg, '201') && str_contains($overMsg, 'Suchtext'), 'Hinweis nennt die Zahl');

$overHit = ArticlePropertyRepository::searchCatalog($many, 'Kappzeile');
assertAp13a($overHit['needs_query'] === true && $overHit['match_count'] === 201, 'Treffer über 200 verlangen engeren Suchtext');
assertAp13a($overHit['articles'] === [], 'Treffer über 200 werden nicht still gekürzt');

$under = ArticlePropertyRepository::searchCatalog(array_slice($many, 0, 200), '');
assertAp13a($under['needs_query'] === false && count($under['articles']) === 200, 'Genau 200 Einträge bleiben sichtbar');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Suche (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP13a Selftest OK (statisch)\n";
    exit(0);
}

MigrationRunner::runPending();
assertAp13a(ArticlePropertyRepository::tablesReady(), 'Merkmal-Tabellen bereit');

$suffix = 'ap13a' . bin2hex(random_bytes(3));
$tokenActive = 'FindMich' . $suffix;
$tokenInactive = 'NurInaktiv' . $suffix;
$tokenQuiet = 'NichtSuchbar' . $suffix;
$groupActive = 0;
$groupInactive = 0;
$propSearch = 0;
$propQuiet = 0;
$propInactive = 0;
$articleId = 0;
$pdo = Database::pdo();

try {
    $groupActive = ArticlePropertyRepository::saveGroup([
        'code' => $suffix . '_an',
        'label' => 'Selftest Suche aktiv',
    ]);
    $groupInactive = ArticlePropertyRepository::saveGroup([
        'code' => $suffix . '_aus',
        'label' => 'Selftest Suche inaktiv',
    ]);
    $propSearch = ArticlePropertyRepository::saveProperty([
        'group_id' => $groupActive,
        'code' => 'farbe',
        'label' => 'Farbe',
        'data_type' => 'text',
        'is_searchable' => 1,
    ]);
    $propQuiet = ArticlePropertyRepository::saveProperty([
        'group_id' => $groupActive,
        'code' => 'notiz',
        'label' => 'Notiz',
        'data_type' => 'text',
        'is_searchable' => 0,
    ]);
    $propInactive = ArticlePropertyRepository::saveProperty([
        'group_id' => $groupInactive,
        'code' => 'codewort',
        'label' => 'Codewort',
        'data_type' => 'text',
        'is_searchable' => 1,
    ]);
    ArticlePropertyRepository::setGroupActive($groupActive, true);
    ArticlePropertyRepository::setGroupActive($groupInactive, false);

    $articleNumber = 'AP13A-' . strtoupper(substr($suffix, -6));
    $articleId = CalendarArticleRepository::save([
        'catalog_kind' => 'product',
        'article_number' => $articleNumber,
        'title' => 'Selftest Katalogsuche',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 0,
        'gtin' => '4006381333931',
    ]);
    assertAp13a($articleId > 0, 'Testartikel angelegt');
    ArticlePropertyRepository::setValue($articleId, $propSearch, $tokenActive);
    ArticlePropertyRepository::setValue($articleId, $propQuiet, $tokenQuiet);
    ArticlePropertyRepository::setValue($articleId, $propInactive, $tokenInactive);

    $catalog = CalendarArticleRepository::all(false, null);
    $hit = ArticlePropertyRepository::searchCatalog($catalog, $tokenActive);
    $hitIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $hit['articles']);
    assertAp13a(in_array($articleId, $hitIds, true), 'Suchbares Merkmal findet den Artikel');

    $missQuiet = ArticlePropertyRepository::searchCatalog($catalog, $tokenQuiet);
    $quietIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $missQuiet['articles']);
    assertAp13a(!in_array($articleId, $quietIds, true), 'Nicht suchbares Merkmal findet den Artikel nicht');

    $missInactive = ArticlePropertyRepository::searchCatalog($catalog, $tokenInactive);
    $inactiveIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $missInactive['articles']);
    assertAp13a(!in_array($articleId, $inactiveIds, true), 'Inaktive Gruppe liefert keinen Treffer über ihr Merkmal');

    ArticlePropertyRepository::setGroupActive($groupInactive, true);
    $hitAfter = ArticlePropertyRepository::searchCatalog($catalog, $tokenInactive);
    $afterIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $hitAfter['articles']);
    assertAp13a(in_array($articleId, $afterIds, true), 'Nach Aktivierung findet das suchbare Merkmal den Artikel');
    ArticlePropertyRepository::setGroupActive($groupInactive, false);

    $stockBefore = $pdo->prepare('SELECT stock_qty FROM dg_calendar_articles WHERE id = :id');
    $stockBefore->execute(['id' => $articleId]);
    $qtyBefore = (string) $stockBefore->fetchColumn();
    ArticlePropertyRepository::searchCatalog($catalog, $tokenActive);
    $stockBefore->execute(['id' => $articleId]);
    assertAp13a((string) $stockBefore->fetchColumn() === $qtyBefore, 'Suche ändert den Bestand nicht');
} finally {
    if ($articleId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_article_property_history WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
        $pdo->prepare('DELETE FROM dg_article_property_values WHERE article_id = :id')->execute(['id' => $articleId]);
        $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $articleId]);
    }
    foreach ([$propSearch, $propQuiet, $propInactive] as $pid) {
        if ($pid > 0) {
            $pdo->prepare('DELETE FROM dg_article_property_values WHERE property_id = :id')->execute(['id' => $pid]);
            $pdo->prepare('DELETE FROM dg_article_properties WHERE id = :id')->execute(['id' => $pid]);
        }
    }
    foreach ([$groupActive, $groupInactive] as $gid) {
        if ($gid > 0) {
            $pdo->prepare('DELETE FROM dg_instance_property_groups WHERE group_id = :id')->execute(['id' => $gid]);
            ArticlePropertyRepository::deleteGroup($gid);
        }
    }
}

echo "AP13a Selftest OK\n";
exit(0);
