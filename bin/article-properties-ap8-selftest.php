<?php
declare(strict_types=1);

/**
 * AP8 Guard: Varianten (Eltern-SKU) + Verpackungseinheiten / Umrechnung.
 *
 * Usage: php bin/article-properties-ap8-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertAp8(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$mig = DG_ROOT . '/database/migrations/167_article_variants_units.sql';
assertAp8(is_readable($mig), 'Migration 167 vorhanden');
$migBody = (string) file_get_contents($mig);
assertAp8(str_contains($migBody, 'variant_parent_id'), 'Migration: variant_parent_id');
assertAp8(str_contains($migBody, 'variant_label'), 'Migration: variant_label');
assertAp8(str_contains($migBody, 'dg_article_pack_units'), 'Migration: Pack-Einheiten-Tabelle');
assertAp8(str_contains($migBody, 'factor_to_stock'), 'Migration: factor_to_stock');

foreach ([
    'ArticlePackUnitRepository' => '/src/Catalog/ArticlePackUnitRepository.php',
    'ArticleUnitConversion' => '/src/Catalog/ArticleUnitConversion.php',
    'ArticleVariantHooks' => '/src/Catalog/ArticleVariantHooks.php',
] as $class => $rel) {
    assertAp8(is_readable(DG_ROOT . $rel), "{$class} Datei");
    assertAp8(class_exists($class), "{$class} ladbar");
}

$packBody = (string) file_get_contents(DG_ROOT . '/src/Catalog/ArticlePackUnitRepository.php');
foreach (['function forArticle', 'function replaceFromInput', 'function deleteForArticle', 'pack_units_present'] as $needle) {
    assertAp8(str_contains($packBody, $needle), "PackUnitRepo: {$needle}");
}

$convBody = (string) file_get_contents(DG_ROOT . '/src/Catalog/ArticleUnitConversion.php');
foreach (['function toStockQty', 'function fromStockQty', 'function factorToStock', 'function postsStockMovement', 'function explain'] as $needle) {
    assertAp8(str_contains($convBody, $needle), "Conversion: {$needle}");
}
assertAp8(ArticleUnitConversion::postsStockMovement() === false, 'postsStockMovement() = false');

$varBody = (string) file_get_contents(DG_ROOT . '/src/Catalog/ArticleVariantHooks.php');
foreach (['function normalizeFromInput', 'function listChildren', 'function parentOptions', 'function hint'] as $needle) {
    assertAp8(str_contains($varBody, $needle), "VariantHooks: {$needle}");
}

$autoload = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
assertAp8(str_contains($autoload, 'ArticlePackUnitRepository.php'), 'Autoload PackUnit');
assertAp8(str_contains($autoload, 'ArticleUnitConversion.php'), 'Autoload Conversion');
assertAp8(str_contains($autoload, 'ArticleVariantHooks.php'), 'Autoload VariantHooks');

$repoBody = (string) file_get_contents(DG_ROOT . '/src/Calendar/CalendarArticleRepository.php');
assertAp8(str_contains($repoBody, 'ArticleVariantHooks::normalizeFromInput'), 'Save: Varianten normalisieren');
assertAp8(str_contains($repoBody, 'ArticlePackUnitRepository::replaceFromInput'), 'Save: Pack-Einheiten');
assertAp8(str_contains($repoBody, 'variant_parent_id'), 'Save SQL variant_parent_id');
assertAp8(str_contains($repoBody, 'ArticlePackUnitRepository::deleteForArticle'), 'Delete räumt Pack-Einheiten');

$viewBody = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp8(str_contains($viewBody, 'dg_article_variant_fields'), 'UI Varianten-Block');
assertAp8(str_contains($viewBody, 'dg_article_pack_unit_fields'), 'UI Pack-Einheiten-Block');
assertAp8(str_contains($viewBody, 'pack_units_present'), 'UI pack_units_present');
assertAp8(str_contains($viewBody, 'Verpackungskette / Verkaufseinheiten'), 'UI Endnutzer-Text Pack');
assertAp8(str_contains($viewBody, 'Eltern-Artikel'), 'UI Endnutzer-Text Variante');
assertAp8(!str_contains($viewBody, 'AP8'), 'UI ohne Plan-Code AP8');

$jsBody = (string) file_get_contents(DG_ROOT . '/assets/js/settings-calendar-articles.js');
assertAp8(str_contains($jsBody, 'dg_article_variant_parent'), 'JS Varianten-Eltern');
assertAp8(str_contains($jsBody, 'renderPackUnits'), 'JS renderPackUnits');
assertAp8(str_contains($jsBody, 'buildPackUnitRow'), 'JS buildPackUnitRow');
assertAp8(str_contains($jsBody, 'pack_units'), 'JS pack_units Felder');

$indexBody = (string) file_get_contents(DG_ROOT . '/index.php');
assertAp8(str_contains($indexBody, 'ArticlePackUnitRepository::forArticles'), 'index lädt Pack-Einheiten');

$runnerBody = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
assertAp8(str_contains($runnerBody, '167_article_variants_units.sql'), 'MigrationRunner kennt 167');

$plan = (string) file_get_contents(DG_ROOT . '/docs/ARTIKEL-EIGENSCHAFTEN-PLAN.md');
assertAp8(str_contains($plan, '**AP8**'), 'Plan erwähnt AP8');
assertAp8(str_contains($plan, 'dg_article_pack_units') || str_contains($plan, 'Pack-Einheiten'), 'Plan dokumentiert Pack-Einheiten');

assertAp8(ArticlePackUnitRepository::normalizeCode('Karton!') === 'karton', 'normalizeCode');
assertAp8(ArticlePackUnitRepository::codeFromLabel('Innen-Karton') === 'innen_karton', 'codeFromLabel');
assertAp8(ArticlePackUnitRepository::parseFactor('12,5') === 12.5, 'parseFactor Komma');
assertAp8(ArticleUnitConversion::hint() !== '', 'Conversion-Hinweis');
assertAp8(ArticleVariantHooks::hint() !== '', 'Varianten-Hinweis');
assertAp8(
    str_contains(ArticleUnitConversion::explain(0, [
        ['label' => 'Karton', 'factor_to_stock' => 12],
        ['label' => 'Palette', 'factor_to_stock' => 120],
    ], 'Stück'), '1 Karton = 12 Stück'),
    'explain Karton'
);

$serviceVariant = ArticleVariantHooks::normalizeFromInput([
    'variant_parent_id' => 5,
    'variant_label' => 'M',
], 'service');
assertAp8($serviceVariant['variant_parent_id'] === null, 'Leistung: Variante verworfen');

if (!Database::isConfigured()) {
    echo "SKIP: Live-AP8-Check (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP8 Selftest: STATISCH OK\n";
    exit(0);
}

$pdo = Database::pdo();
MigrationRunner::runPending();

assertAp8(ArticlePackUnitRepository::tableReady(), 'Tabelle dg_article_pack_units bereit');
assertAp8(ArticleVariantHooks::columnsReady(), 'Varianten-Spalten bereit');

$suffix = substr(bin2hex(random_bytes(4)), 0, 8);
$parentId = CalendarArticleRepository::save([
    'catalog_kind' => 'product',
    'article_number' => 'AP8P-' . $suffix,
    'title' => 'AP8 Eltern ' . $suffix,
    'unit' => 'Stück',
    'tax_type' => 'ust19',
    'price_gross' => '1,00',
    'is_active' => 1,
    'price_list_online' => 1,
    'pack_units_present' => '1',
    'pack_units' => [
        ['code' => 'carton', 'label' => 'Karton', 'factor_to_stock' => '12', 'is_sales_default' => 1],
        ['code' => 'pallet', 'label' => 'Palette', 'factor_to_stock' => '120'],
    ],
]);
assertAp8($parentId > 0, 'Eltern-Artikel gespeichert');

$units = ArticlePackUnitRepository::forArticle($parentId);
assertAp8(count($units) === 2, 'Zwei Pack-Einheiten gespeichert');
assertAp8(ArticleUnitConversion::toStockQty($parentId, 2, 'carton') === 24.0, '2 Karton → 24 Stück');
assertAp8(ArticleUnitConversion::fromStockQty($parentId, 120, 'pallet') === 1.0, '120 Stück → 1 Palette');
assertAp8(ArticleUnitConversion::toStockQty($parentId, 5, 'stock') === 5.0, 'Lagereinheit Faktor 1');

$childId = CalendarArticleRepository::save([
    'catalog_kind' => 'product',
    'article_number' => 'AP8C-' . $suffix,
    'title' => 'AP8 Kind ' . $suffix,
    'unit' => 'Stück',
    'tax_type' => 'ust19',
    'price_gross' => '1,00',
    'is_active' => 1,
    'price_list_online' => 1,
    'variant_parent_id' => $parentId,
    'variant_label' => 'Größe M',
    'pack_units_present' => '1',
    'pack_units' => [],
]);
assertAp8($childId > 0, 'Varianten-Artikel gespeichert');
$child = CalendarArticleRepository::findById($childId);
assertAp8((int) ($child['variant_parent_id'] ?? 0) === $parentId, 'variant_parent_id gesetzt');
assertAp8((string) ($child['variant_label'] ?? '') === 'Größe M', 'variant_label gesetzt');
$children = ArticleVariantHooks::listChildren($parentId);
assertAp8(count($children) >= 1, 'listChildren findet Variante');

$cycleFailed = false;
try {
    CalendarArticleRepository::save([
        'id' => $parentId,
        'catalog_kind' => 'product',
        'article_number' => 'AP8P-' . $suffix,
        'title' => 'AP8 Eltern ' . $suffix,
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => '1,00',
        'is_active' => 1,
        'price_list_online' => 1,
        'variant_parent_id' => $childId,
        'variant_label' => 'Zyklus',
        'pack_units_present' => '1',
        'pack_units' => ArticlePackUnitRepository::forArticle($parentId),
    ]);
} catch (InvalidArgumentException $e) {
    $cycleFailed = true;
}
assertAp8($cycleFailed, 'Zyklus Eltern↔Kind abgelehnt');

$deepFailed = false;
try {
    CalendarArticleRepository::save([
        'catalog_kind' => 'product',
        'article_number' => 'AP8D-' . $suffix,
        'title' => 'AP8 Enkel ' . $suffix,
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => '1,00',
        'is_active' => 1,
        'price_list_online' => 1,
        'variant_parent_id' => $childId,
        'variant_label' => 'zu tief',
        'pack_units_present' => '1',
        'pack_units' => [],
    ]);
} catch (InvalidArgumentException $e) {
    $deepFailed = true;
}
assertAp8($deepFailed, 'Zweite Varianten-Ebene abgelehnt');

CalendarArticleRepository::delete($childId);
CalendarArticleRepository::delete($parentId);
assertAp8(ArticlePackUnitRepository::forArticle($parentId) === [], 'Pack-Einheiten nach Delete weg');

echo "AP8 Selftest: OK\n";
