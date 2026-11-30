<?php
declare(strict_types=1);

/**
 * AP9d Guard: WE/WA Charge-Pflicht + FEFO + Scan lot_code.
 *
 * Usage: php bin/article-properties-ap9d-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertAp9d(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$riBody = (string) file_get_contents(DG_ROOT . '/src/Inventory/StockReceiptIssueService.php');
assertAp9d(str_contains($riBody, 'StockLotService::resolveLotIdForMovement'), 'WE/WA resolveLot');
assertAp9d(str_contains($riBody, 'fefoDeviationNoteRequired'), 'FEFO-Abweichung Notiz');
assertAp9d(str_contains($riBody, '$lotId'), 'lotId an insert');

$bcBody = (string) file_get_contents(DG_ROOT . '/src/Inventory/StockBarcodeService.php');
assertAp9d(str_contains($bcBody, 'findUniqueByCode'), 'Scan Lot-Code');
assertAp9d(str_contains($bcBody, "'type' => 'lot'"), 'Scan type lot');

$scanBody = (string) file_get_contents(DG_ROOT . '/src/Inventory/StockScanApi.php');
assertAp9d(str_contains($scanBody, 'track_lot'), 'Scan API track_lot');
assertAp9d(str_contains($scanBody, 'fefo_lot_code'), 'Scan API FEFO');
assertAp9d(str_contains($scanBody, 'open_lots'), 'Scan API open_lots');

$jsBody = (string) file_get_contents(DG_ROOT . '/assets/js/lager-scan.js');
assertAp9d(str_contains($jsBody, 'lotFieldsHtml'), 'JS lotFieldsHtml');
assertAp9d(str_contains($jsBody, 'lot_code'), 'JS lot_code');
assertAp9d(str_contains($jsBody, "type === 'lot'"), 'JS type lot');
assertAp9d(str_contains($jsBody, 'FEFO'), 'JS FEFO-Hinweis');

$viewBody = (string) file_get_contents(DG_ROOT . '/views/modules/lager.php');
assertAp9d(str_contains($viewBody, 'Charge/Serie'), 'UI Spalte Charge/Serie');
assertAp9d(str_contains($viewBody, 'Notiz (FEFO)'), 'UI FEFO-Notiz');

$repoBody = (string) file_get_contents(DG_ROOT . '/src/Inventory/StockLotRepository.php');
assertAp9d(str_contains($repoBody, 'function findUniqueByCode'), 'Repo findUniqueByCode');

echo "\nAP9d Selftest OK\n";
exit(0);
