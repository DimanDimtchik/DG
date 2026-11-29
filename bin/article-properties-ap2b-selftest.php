<?php
declare(strict_types=1);

/**
 * AP2b Guard: Merkmal-Blöcke im Artikel-Formular + Save/Load.
 *
 * Usage: php bin/article-properties-ap2b-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertAp2b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$view = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
foreach ([
    'dg_article_property_fields',
    'property_values_present',
    'property_values[',
    'data-property-id',
    'Keine aktiven Eigenschaftsgruppen',
    'property_values',
] as $needle) {
    assertAp2b(str_contains($view, $needle), 'View enthält ' . $needle);
}

$js = (string) file_get_contents(DG_ROOT . '/assets/js/settings-calendar-articles.js');
foreach (['fillPropertyValues', 'clearPropertyValues', 'data.property_values'] as $needle) {
    assertAp2b(str_contains($js, $needle), 'JS enthält ' . $needle);
}

$repo = (string) file_get_contents(DG_ROOT . '/src/Catalog/ArticlePropertyRepository.php');
foreach ([
    'function activeFormGroups',
    'function valuesMapForArticle',
    'function valuesMapsForArticles',
    'function replaceValuesFromInput',
    'property_values_present',
] as $needle) {
    assertAp2b(str_contains($repo, $needle), 'Repository enthält ' . $needle);
}

$articleRepo = (string) file_get_contents(DG_ROOT . '/src/Calendar/CalendarArticleRepository.php');
assertAp2b(
    str_contains($articleRepo, 'ArticlePropertyRepository::replaceValuesFromInput'),
    'CalendarArticleRepository speichert Property-Werte'
);

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertAp2b(str_contains($index, 'activeFormGroups'), 'Index lädt activeFormGroups');
assertAp2b(str_contains($index, 'valuesMapsForArticles'), 'Index lädt Property-Werte für Edit');

if (!Database::isConfigured()) {
    echo "SKIP: Live Save/Load (keine DB-Konfiguration in dieser Umgebung)\n";
    exit(0);
}

MigrationRunner::runPending();
$suffix = 'ap2b_' . bin2hex(random_bytes(3));
$groupId = ArticlePropertyRepository::saveGroup([
    'code' => $suffix . '_grp',
    'label' => 'Selftest AP2b',
]);
$propText = ArticlePropertyRepository::saveProperty([
    'group_id' => $groupId,
    'code' => 'farbe',
    'label' => 'Farbe',
    'data_type' => 'text',
]);
$propBool = ArticlePropertyRepository::saveProperty([
    'group_id' => $groupId,
    'code' => 'bio',
    'label' => 'Bio',
    'data_type' => 'boolean',
]);
ArticlePropertyRepository::setGroupActive($groupId, true);

$formGroups = ArticlePropertyRepository::activeFormGroups();
$found = false;
foreach ($formGroups as $g) {
    if ((int) $g['id'] === $groupId) {
        $found = true;
        assertAp2b(count($g['properties']) === 2, 'activeFormGroups enthält beide Eigenschaften');
    }
}
assertAp2b($found, 'activeFormGroups enthält Testgruppe');

$articleNumber = 'TST-AP2B-' . strtoupper(substr($suffix, -6));
$articleId = CalendarArticleRepository::save([
    'catalog_kind' => 'product',
    'article_number' => $articleNumber,
    'title' => 'Selftest AP2b Artikel',
    'unit' => 'Stück',
    'tax_type' => 'ust19',
    'price_gross' => 1.0,
    'work_minutes' => 0,
    'is_active' => 1,
    'track_stock' => 0,
    'property_values_present' => '1',
    'property_values' => [
        $propText => 'braun',
        $propBool => '1',
    ],
]);
assertAp2b($articleId > 0, 'Artikel mit Property-Werten gespeichert');

$propDec = ArticlePropertyRepository::saveProperty([
    'group_id' => $groupId,
    'code' => 'gewicht',
    'label' => 'Gewicht',
    'data_type' => 'decimal',
    'unit' => 'g',
]);
ArticlePropertyRepository::setValue($articleId, $propDec, '250');
$map = ArticlePropertyRepository::valuesMapForArticle($articleId, true);
assertAp2b(($map[$propText] ?? null) === 'braun', 'Textwert geladen');
assertAp2b(($map[$propBool] ?? null) === true, 'Boolean-Wert geladen');
assertAp2b(($map[$propDec] ?? null) === '250', 'Dezimalwert ohne Nullen geladen');

CalendarArticleRepository::save([
    'article_id' => $articleId,
    'catalog_kind' => 'product',
    'article_number' => $articleNumber,
    'title' => 'Selftest AP2b Artikel',
    'unit' => 'Stück',
    'tax_type' => 'ust19',
    'price_gross' => 1.0,
    'work_minutes' => 0,
    'is_active' => 1,
    'track_stock' => 0,
    'property_values_present' => '1',
    'property_values' => [
        $propText => 'schwarz',
        // bool unchecked → 0
    ],
]);
$map2 = ArticlePropertyRepository::valuesMapForArticle($articleId, true);
assertAp2b(($map2[$propText] ?? null) === 'schwarz', 'Textwert aktualisiert');
assertAp2b(($map2[$propBool] ?? null) === false, 'Boolean unchecked speichert false');

// Cleanup
$pdo = Database::pdo();
$pdo->prepare('DELETE FROM dg_article_property_values WHERE article_id = :id')->execute(['id' => $articleId]);
$pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $articleId]);
$pdo->prepare('DELETE FROM dg_article_properties WHERE id = :id')->execute(['id' => $propText]);
$pdo->prepare('DELETE FROM dg_article_properties WHERE id = :id')->execute(['id' => $propBool]);
$pdo->prepare('DELETE FROM dg_article_properties WHERE id = :id')->execute(['id' => $propDec]);
ArticlePropertyRepository::setGroupActive($groupId, false);
$del = ArticlePropertyRepository::deleteGroup($groupId);
assertAp2b(!empty($del['ok']), 'Testgruppe gelöscht');

echo "AP2b Selftest: Form + Save/Load OK\n";
