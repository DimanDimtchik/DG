<?php
declare(strict_types=1);

/**
 * AP13b Guard: Katalogfilter über filterbare Merkmale aktiver Gruppen.
 *
 * Usage: php bin/article-properties-ap13b-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp13b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$repo = (string) file_get_contents(DG_ROOT . '/src/Catalog/ArticlePropertyRepository.php');
assertAp13b(str_contains($repo, 'function catalogFilterFields'), 'catalogFilterFields vorhanden');
assertAp13b(str_contains($repo, 'function filterCatalog'), 'filterCatalog vorhanden');
assertAp13b(str_contains($repo, 'p.is_filterable = 1'), 'Filter nur filterbare Merkmale');
assertAp13b(str_contains($repo, 'i.is_active = 1'), 'Filter nur aktive Gruppen');

$view = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp13b(str_contains($view, 'Merkmal filtern'), 'Filter-Text Merkmal filtern');
assertAp13b(str_contains($view, 'catalogFilterFields'), 'Filterfelder an der Katalogliste');
assertAp13b(str_contains($view, 'dg-form-grid--compact'), 'Filter als einfache Felder');
assertAp13b(str_contains($view, '— alle —'), 'Auswahl ohne Wert bleibt leer');
assertAp13b(str_contains($view, '>Ja</option>'), 'Ja/Nein als einfaches Feld');
assertAp13b(!preg_match('/\bAP13b?\b/', $view), 'Keine Plan-Codes in der View');
assertAp13b(!str_contains($view, 'page=artikel-filter'), 'Keine neue Filter-Seite');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertAp13b(str_contains($index, 'ArticlePropertyRepository::filterCatalog'), 'Katalog-Zweig ruft den Filter');
assertAp13b(str_contains($index, 'catalogFilterValues'), 'Filterwerte an die Seite');

$sample = [
    ['id' => 920000001, 'article_number' => 'AP13B-1', 'title' => 'Kupferdraht'],
    ['id' => 920000002, 'article_number' => 'AP13B-2', 'title' => 'Holzleiste'],
];
$empty = ArticlePropertyRepository::filterCatalog($sample, []);
assertAp13b(count($empty) === 2, 'Leerer Filter lässt die Liste');
$blank = ArticlePropertyRepository::filterCatalog($sample, [1 => '', 2 => '   ']);
assertAp13b(count($blank) === 2, 'Filter ohne Wert ändert die Liste nicht');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Filter (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP13b Selftest OK (statisch)\n";
    exit(0);
}

MigrationRunner::runPending();
assertAp13b(ArticlePropertyRepository::tablesReady(), 'Merkmal-Tabellen bereit');

$suffix = 'ap13b' . bin2hex(random_bytes(3));
$tokenActive = 'FilterMich' . $suffix;
$tokenInactive = 'NurInaktivFilter' . $suffix;
$tokenQuiet = 'NichtFilterbar' . $suffix;
$groupActive = 0;
$groupInactive = 0;
$propText = 0;
$propBool = 0;
$propSelect = 0;
$propQuiet = 0;
$propInactive = 0;
$articleHit = 0;
$articleMiss = 0;
$pdo = Database::pdo();

try {
    $groupActive = ArticlePropertyRepository::saveGroup([
        'code' => $suffix . '_an',
        'label' => 'Selftest Filter aktiv',
    ]);
    $groupInactive = ArticlePropertyRepository::saveGroup([
        'code' => $suffix . '_aus',
        'label' => 'Selftest Filter inaktiv',
    ]);
    $propText = ArticlePropertyRepository::saveProperty([
        'group_id' => $groupActive,
        'code' => 'farbe',
        'label' => 'Farbe',
        'data_type' => 'text',
        'is_filterable' => 1,
    ]);
    $propBool = ArticlePropertyRepository::saveProperty([
        'group_id' => $groupActive,
        'code' => 'gefahr',
        'label' => 'Gefahrstoff',
        'data_type' => 'boolean',
        'is_filterable' => 1,
    ]);
    $propSelect = ArticlePropertyRepository::saveProperty([
        'group_id' => $groupActive,
        'code' => 'kraftstoff',
        'label' => 'Kraftstoff',
        'data_type' => 'select',
        'allowed_values' => ['Benzin', 'Diesel'],
        'is_filterable' => 1,
    ]);
    $propQuiet = ArticlePropertyRepository::saveProperty([
        'group_id' => $groupActive,
        'code' => 'notiz',
        'label' => 'Notiz',
        'data_type' => 'text',
        'is_filterable' => 0,
    ]);
    $propInactive = ArticlePropertyRepository::saveProperty([
        'group_id' => $groupInactive,
        'code' => 'codewort',
        'label' => 'Codewort',
        'data_type' => 'text',
        'is_filterable' => 1,
    ]);
    ArticlePropertyRepository::setGroupActive($groupActive, true);
    ArticlePropertyRepository::setGroupActive($groupInactive, false);

    $fields = ArticlePropertyRepository::catalogFilterFields();
    $fieldIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $fields);
    assertAp13b(in_array($propText, $fieldIds, true), 'Filterbares Textmerkmal erscheint');
    assertAp13b(in_array($propBool, $fieldIds, true), 'Filterbares Ja/Nein erscheint');
    assertAp13b(in_array($propSelect, $fieldIds, true), 'Filterbare Auswahl erscheint');
    assertAp13b(!in_array($propQuiet, $fieldIds, true), 'Nicht filterbares Merkmal fehlt');
    assertAp13b(!in_array($propInactive, $fieldIds, true), 'Filter einer inaktiven Gruppe fehlt');

    $fromRequest = ArticlePropertyRepository::catalogFilterValuesFromRequest([
        ArticlePropertyRepository::catalogFilterQueryKey($propText) => $tokenActive,
        ArticlePropertyRepository::catalogFilterQueryKey($propInactive) => $tokenInactive,
        ArticlePropertyRepository::catalogFilterQueryKey($propQuiet) => $tokenQuiet,
        ArticlePropertyRepository::catalogFilterQueryKey($propBool) => '',
    ], $fields);
    assertAp13b(($fromRequest[$propText] ?? '') === $tokenActive, 'Gesetzter Filter wird gelesen');
    assertAp13b(!isset($fromRequest[$propInactive]), 'Anfragefilter der inaktiven Gruppe fehlt');
    assertAp13b(!isset($fromRequest[$propQuiet]), 'Anfragefilter ohne Filterflag fehlt');
    assertAp13b(!isset($fromRequest[$propBool]), 'Leerer Filter fällt weg');

    $articleHit = CalendarArticleRepository::save([
        'catalog_kind' => 'product',
        'article_number' => 'AP13B-H-' . strtoupper(substr($suffix, -4)),
        'title' => 'Selftest Katalogfilter Treffer',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 0,
    ]);
    $articleMiss = CalendarArticleRepository::save([
        'catalog_kind' => 'product',
        'article_number' => 'AP13B-M-' . strtoupper(substr($suffix, -4)),
        'title' => 'Selftest Katalogfilter anderer',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 0,
    ]);
    assertAp13b($articleHit > 0 && $articleMiss > 0, 'Testartikel angelegt');
    ArticlePropertyRepository::setValue($articleHit, $propText, $tokenActive);
    ArticlePropertyRepository::setValue($articleHit, $propBool, 1);
    ArticlePropertyRepository::setValue($articleHit, $propSelect, 'Diesel');
    ArticlePropertyRepository::setValue($articleHit, $propQuiet, $tokenQuiet);
    ArticlePropertyRepository::setValue($articleHit, $propInactive, $tokenInactive);
    ArticlePropertyRepository::setValue($articleMiss, $propText, 'AndereFarbe' . $suffix);
    ArticlePropertyRepository::setValue($articleMiss, $propBool, 0);
    ArticlePropertyRepository::setValue($articleMiss, $propSelect, 'Benzin');

    $catalog = CalendarArticleRepository::all(false, null);
    $idsOf = static function (array $rows): array {
        return array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $rows);
    };

    $unchanged = ArticlePropertyRepository::filterCatalog($catalog, []);
    assertAp13b($idsOf($unchanged) === $idsOf($catalog), 'Leerer Filter lässt die ganze Liste');

    $textHit = ArticlePropertyRepository::filterCatalog($catalog, [$propText => $tokenActive]);
    $textIds = $idsOf($textHit);
    assertAp13b(in_array($articleHit, $textIds, true), 'Textfilter findet den Artikel');
    assertAp13b(!in_array($articleMiss, $textIds, true), 'Textfilter blendet den anderen Artikel aus');

    $boolHit = ArticlePropertyRepository::filterCatalog($catalog, [$propBool => '1']);
    $boolIds = $idsOf($boolHit);
    assertAp13b(in_array($articleHit, $boolIds, true), 'Ja-Filter findet den Artikel');
    assertAp13b(!in_array($articleMiss, $boolIds, true), 'Ja-Filter blendet Nein aus');

    $selectHit = ArticlePropertyRepository::filterCatalog($catalog, [$propSelect => 'Diesel']);
    $selectIds = $idsOf($selectHit);
    assertAp13b(in_array($articleHit, $selectIds, true), 'Auswahlfilter findet den Artikel');
    assertAp13b(!in_array($articleMiss, $selectIds, true), 'Auswahlfilter blendet den anderen Wert aus');

    $inactiveIgnored = ArticlePropertyRepository::filterCatalog($catalog, [$propInactive => $tokenInactive]);
    assertAp13b($idsOf($inactiveIgnored) === $idsOf($catalog), 'Filter einer inaktiven Gruppe ändert die Liste nicht');

    $quietIgnored = ArticlePropertyRepository::filterCatalog($catalog, [$propQuiet => $tokenQuiet]);
    assertAp13b($idsOf($quietIgnored) === $idsOf($catalog), 'Nicht filterbares Merkmal ändert die Liste nicht');

    ArticlePropertyRepository::setGroupActive($groupInactive, true);
    $fieldsAfter = ArticlePropertyRepository::catalogFilterFields();
    $afterIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $fieldsAfter);
    assertAp13b(in_array($propInactive, $afterIds, true), 'Nach Aktivierung erscheint der Filter');
    $inactiveHit = ArticlePropertyRepository::filterCatalog($catalog, [$propInactive => $tokenInactive]);
    assertAp13b(in_array($articleHit, $idsOf($inactiveHit), true), 'Nach Aktivierung filtert das Merkmal');
    ArticlePropertyRepository::setGroupActive($groupInactive, false);

    $stockBefore = $pdo->prepare('SELECT stock_qty FROM dg_calendar_articles WHERE id = :id');
    $stockBefore->execute(['id' => $articleHit]);
    $qtyBefore = (string) $stockBefore->fetchColumn();
    ArticlePropertyRepository::filterCatalog($catalog, [$propText => $tokenActive]);
    $stockBefore->execute(['id' => $articleHit]);
    assertAp13b((string) $stockBefore->fetchColumn() === $qtyBefore, 'Filter ändert den Bestand nicht');
} finally {
    foreach ([$articleHit, $articleMiss] as $aid) {
        if ($aid > 0) {
            try {
                $pdo->prepare('DELETE FROM dg_article_property_history WHERE article_id = :id')->execute(['id' => $aid]);
            } catch (Throwable) {
            }
            $pdo->prepare('DELETE FROM dg_article_property_values WHERE article_id = :id')->execute(['id' => $aid]);
            $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $aid]);
        }
    }
    foreach ([$propText, $propBool, $propSelect, $propQuiet, $propInactive] as $pid) {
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

echo "AP13b Selftest OK\n";
exit(0);
