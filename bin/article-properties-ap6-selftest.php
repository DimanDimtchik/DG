<?php
declare(strict_types=1);

/**
 * AP6 Guard: Anlagevermögen-Rolle am Stamm + AfA-Hooks (keine Buchung).
 *
 * Usage: php bin/article-properties-ap6-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertAp6(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$mig = DG_ROOT . '/database/migrations/165_article_fixed_asset.sql';
assertAp6(is_readable($mig), 'Migration 165 vorhanden');
$migBody = (string) file_get_contents($mig);
assertAp6(str_contains($migBody, 'is_fixed_asset'), 'Migration: is_fixed_asset');
assertAp6(str_contains($migBody, 'fixed_asset_afa_preset'), 'Migration: AfA-Preset-Hook');
assertAp6(str_contains($migBody, 'fixed_asset_useful_life_years'), 'Migration: Nutzungsdauer-Hook');

$hooksFile = DG_ROOT . '/src/Accounting/Acquisition/ArticleFixedAssetHooks.php';
assertAp6(is_readable($hooksFile), 'ArticleFixedAssetHooks vorhanden');
$hooksBody = (string) file_get_contents($hooksFile);
foreach ([
    'function postsDepreciation',
    'function normalizeFromInput',
    'function resolveAfaHint',
    'function listEligibleArticleIds',
    'function roleHint',
] as $needle) {
    assertAp6(str_contains($hooksBody, $needle), "Hooks: {$needle}");
}
assertAp6(ArticleFixedAssetHooks::postsDepreciation() === false, 'postsDepreciation() = false');

$autoload = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
assertAp6(str_contains($autoload, 'ArticleFixedAssetHooks.php'), 'Autoload ArticleFixedAssetHooks');

$repoBody = (string) file_get_contents(DG_ROOT . '/src/Calendar/CalendarArticleRepository.php');
assertAp6(str_contains($repoBody, 'ArticleFixedAssetHooks::normalizeFromInput'), 'Repository speichert Anlage-Rolle');
assertAp6(str_contains($repoBody, 'is_fixed_asset'), 'Repository SQL is_fixed_asset');

$viewBody = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp6(str_contains($viewBody, 'Als Anlagevermögen führen'), 'UI-Checkbox Endnutzer-Text');
assertAp6(str_contains($viewBody, 'dg_article_is_fixed_asset'), 'UI Checkbox-ID');
assertAp6(str_contains($viewBody, 'ArticleFixedAssetHooks::roleHint'), 'UI nutzt roleHint');

$jsBody = (string) file_get_contents(DG_ROOT . '/assets/js/settings-calendar-articles.js');
assertAp6(str_contains($jsBody, 'dg_article_is_fixed_asset'), 'JS bindet Anlage-Checkbox');
assertAp6(str_contains($jsBody, 'is_fixed_asset'), 'JS lädt is_fixed_asset');

$runnerBody = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
assertAp6(str_contains($runnerBody, '165_article_fixed_asset.sql'), 'MigrationRunner kennt 165');

$plan = (string) file_get_contents(DG_ROOT . '/docs/ARTIKEL-EIGENSCHAFTEN-PLAN.md');
assertAp6(str_contains($plan, '**AP6**'), 'Plan erwähnt AP6');

$roadmap = (string) file_get_contents(DG_ROOT . '/docs/IQ-STROM-HETZNER-TODO.md');
assertAp6(
    str_contains($roadmap, 'Anlagenbuch / AfA'),
    'Roadmap D1 Anlagenbuch-Eintrag vorhanden (Vollbuchung später)'
);

$off = ArticleFixedAssetHooks::normalizeFromInput(['is_fixed_asset' => 1], 'service');
assertAp6($off['is_fixed_asset'] === 0, 'Leistung: Anlage-Flag wird verworfen');

$on = ArticleFixedAssetHooks::normalizeFromInput([
    'is_fixed_asset' => 1,
    'fixed_asset_afa_preset' => 'pkw',
    'fixed_asset_useful_life_years' => '',
], 'product');
assertAp6($on['is_fixed_asset'] === 1, 'Artikel: Anlage-Flag erlaubt');
assertAp6($on['fixed_asset_afa_preset'] === 'pkw', 'Preset pkw übernommen');

$hint = ArticleFixedAssetHooks::resolveAfaHint([
    'is_fixed_asset' => true,
    'fixed_asset_afa_preset' => 'pkw',
    'fixed_asset_useful_life_years' => null,
]);
assertAp6($hint !== null && $hint['posts_depreciation'] === false, 'resolveAfaHint ohne Buchung');
assertAp6(($hint['useful_life_years'] ?? 0) === 6, 'Pkw-Preset: 6 Jahre');
assertAp6(($hint['useful_life_source'] ?? '') === 'preset', 'Nutzungsdauer aus Preset');

$hintOverride = ArticleFixedAssetHooks::resolveAfaHint([
    'is_fixed_asset' => 1,
    'fixed_asset_afa_preset' => 'pkw',
    'fixed_asset_useful_life_years' => 8,
]);
assertAp6(($hintOverride['useful_life_years'] ?? 0) === 8, 'Override Nutzungsdauer');
assertAp6(($hintOverride['useful_life_source'] ?? '') === 'override', 'Quelle override');

assertAp6(ArticleFixedAssetHooks::resolveAfaHint(['is_fixed_asset' => 0]) === null, 'ohne Flag kein Hint');

$caught = false;
try {
    ArticleFixedAssetHooks::normalizeFromInput([
        'is_fixed_asset' => 1,
        'fixed_asset_afa_preset' => 'kein-echter-typ',
    ], 'product');
} catch (InvalidArgumentException) {
    $caught = true;
}
assertAp6($caught, 'Unbekannter AfA-Typ wird abgelehnt');

$bothOk = ArticleFixedAssetHooks::normalizeFromInput([
    'is_fixed_asset' => 1,
    'track_stock' => 1,
    'fixed_asset_afa_preset' => 'laptop',
], 'product');
assertAp6($bothOk['is_fixed_asset'] === 1, 'Anlage + lagergeführt kombiniert erlaubt (Rollen unabhängig)');

if (!Database::isConfigured()) {
    echo "SKIP: Live-AP6-Check (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP6 Selftest OK (statisch)\n";
    exit(0);
}

MigrationRunner::runPending();
assertAp6(ArticleFixedAssetHooks::columnsReady(), 'Spalten is_fixed_asset bereit');

$pdo = Database::pdo();
$articleId = 0;
$stockOnlyId = 0;
try {
    $num = 'AP6-GUARD-' . substr(bin2hex(random_bytes(3)), 0, 6);
    $articleId = CalendarArticleRepository::save([
        'catalog_kind' => 'product',
        'article_number' => $num,
        'title' => 'AP6 Guard Firmenwagen',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 0,
        'is_fixed_asset' => 1,
        'fixed_asset_afa_preset' => 'pkw',
        'fixed_asset_useful_life_years' => 6,
        'property_values_present' => '1',
        'property_values' => [],
    ]);
    assertAp6($articleId > 0, 'Anlage-Artikel gespeichert');

    $row = CalendarArticleRepository::findById($articleId);
    assertAp6($row !== null && !empty($row['is_fixed_asset']), 'is_fixed_asset geladen');
    assertAp6(($row['fixed_asset_afa_preset'] ?? '') === 'pkw', 'Preset persistiert');
    assertAp6((int) ($row['fixed_asset_useful_life_years'] ?? 0) === 6, 'Nutzungsdauer persistiert');
    assertAp6(
        is_array($row['fixed_asset_hint'] ?? null) && ($row['fixed_asset_hint']['posts_depreciation'] ?? true) === false,
        'enrichRow liefert Hook ohne Buchung'
    );

    // Kombination: lagergeführt + Anlage auf demselben Stamm
    CalendarArticleRepository::save([
        'article_id' => $articleId,
        'catalog_kind' => 'product',
        'article_number' => $num,
        'title' => 'AP6 Guard Firmenwagen',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 1,
        'min_stock' => 0,
        'is_fixed_asset' => 1,
        'fixed_asset_afa_preset' => 'pkw',
        'fixed_asset_useful_life_years' => 6,
        'property_values_present' => '1',
        'property_values' => [],
    ]);
    $row2 = CalendarArticleRepository::findById($articleId);
    assertAp6(!empty($row2['track_stock']) && !empty($row2['is_fixed_asset']), 'Lager + Anlage kombiniert speicherbar');

    $eligible = ArticleFixedAssetHooks::listEligibleArticleIds(true);
    assertAp6(in_array($articleId, $eligible, true), 'listEligibleArticleIds enthält Testartikel');

    $stockOnlyId = CalendarArticleRepository::save([
        'catalog_kind' => 'product',
        'article_number' => 'AP6-STOCK-' . substr(bin2hex(random_bytes(3)), 0, 6),
        'title' => 'AP6 Guard Ersatzrad',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 1,
        'is_fixed_asset' => 0,
        'property_values_present' => '1',
        'property_values' => [],
    ]);
    assertAp6($stockOnlyId > 0, 'rein lagergeführter Artikel speicherbar');
    assertAp6(
        !in_array($stockOnlyId, ArticleFixedAssetHooks::listEligibleArticleIds(true), true),
        'lagergeführt ohne Anlage nicht in Eligible-Liste'
    );
} finally {
    foreach ([$articleId, $stockOnlyId] as $cleanupId) {
        if ($cleanupId > 0) {
            try {
                $pdo->prepare('DELETE FROM dg_article_property_values WHERE article_id = :aid')
                    ->execute(['aid' => $cleanupId]);
            } catch (Throwable) {
            }
            try {
                $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $cleanupId]);
            } catch (Throwable) {
            }
        }
    }
}

echo "AP6 Selftest OK\n";
exit(0);
