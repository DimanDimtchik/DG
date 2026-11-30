<?php
declare(strict_types=1);

/**
 * AP9c Guard: Artikel-UI Flags + Chargen-Liste + Rollenhistorie.
 *
 * Usage: php bin/article-properties-ap9c-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertAp9c(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$repoBody = (string) file_get_contents(DG_ROOT . '/src/Calendar/CalendarArticleRepository.php');
assertAp9c(str_contains($repoBody, 'StockLotService::normalizeFlagsFromInput'), 'Save normalisiert Lot-Flags');
assertAp9c(str_contains($repoBody, 'track_lot = :track_lot'), 'UPDATE track_lot');
assertAp9c(str_contains($repoBody, 'track_serial'), 'SQL track_serial');
assertAp9c(str_contains($repoBody, 'track_expiry'), 'SQL track_expiry');
assertAp9c(str_contains($repoBody, "'track_lot'"), 'Rollenhistorie track_lot');

$histBody = (string) file_get_contents(DG_ROOT . '/src/Catalog/ArticlePropertyHistoryRepository.php');
assertAp9c(str_contains($histBody, "'track_lot'"), 'History ROLE_FIELDS track_lot');
assertAp9c(str_contains($histBody, "'track_serial'"), 'History ROLE_FIELDS track_serial');
assertAp9c(str_contains($histBody, "'track_expiry'"), 'History ROLE_FIELDS track_expiry');

$viewBody = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp9c(str_contains($viewBody, 'dg_article_track_lot'), 'UI Charge-Checkbox');
assertAp9c(str_contains($viewBody, 'dg_article_track_serial'), 'UI Serie-Checkbox');
assertAp9c(str_contains($viewBody, 'dg_article_track_expiry'), 'UI MHD-Checkbox');
assertAp9c(str_contains($viewBody, 'Charge führen'), 'UI Endnutzer Charge');
assertAp9c(str_contains($viewBody, 'Seriennummer führen'), 'UI Endnutzer Serie');
assertAp9c(str_contains($viewBody, 'Mindesthaltbarkeit'), 'UI Endnutzer MHD');
assertAp9c(str_contains($viewBody, 'dg_article_stock_lots'), 'UI Chargen-Liste');
assertAp9c(str_contains($viewBody, 'StockLotService::flagsHint'), 'UI flagsHint');
assertAp9c(!str_contains($viewBody, 'AP9'), 'UI ohne Plan-Code AP9');

$jsBody = (string) file_get_contents(DG_ROOT . '/assets/js/settings-calendar-articles.js');
assertAp9c(str_contains($jsBody, 'dg_article_track_lot'), 'JS track_lot');
assertAp9c(str_contains($jsBody, 'renderStockLots'), 'JS renderStockLots');
assertAp9c(str_contains($jsBody, 'track_expiry'), 'JS track_expiry');

$indexBody = (string) file_get_contents(DG_ROOT . '/index.php');
assertAp9c(str_contains($indexBody, 'StockLotRepository::forArticle'), 'index lädt stock_lots');

echo "\nAP9c Selftest OK\n";
exit(0);
