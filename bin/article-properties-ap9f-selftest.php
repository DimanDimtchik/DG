<?php
declare(strict_types=1);

/**
 * AP9f Guard: Inventur je Charge.
 *
 * Usage: php bin/article-properties-ap9f-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertAp9f(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$mig = DG_ROOT . '/database/migrations/169_stock_inventory_lots.sql';
assertAp9f(is_readable($mig), 'Migration 169 vorhanden');
$migBody = (string) file_get_contents($mig);
assertAp9f(str_contains($migBody, 'lot_id'), 'Migration lot_id');
assertAp9f(str_contains($migBody, 'uq_stock_inv_line_lot'), 'Migration Unique lot');

$runner = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
assertAp9f(str_contains($runner, '169_stock_inventory_lots.sql'), 'MigrationRunner 169');

$svc = (string) file_get_contents(DG_ROOT . '/src/Inventory/StockInventoryService.php');
assertAp9f(str_contains($svc, 'articleRequiresLot'), 'start/close Lot-Logik');
assertAp9f(str_contains($svc, 'lot_id'), 'Service lot_id');
assertAp9f(str_contains($svc, 'StockLotRepository::forArticle'), 'start lädt Lots');
assertAp9f(str_contains($svc, 'WHERE inventory_id = :inv AND id = :lid'), 'saveCounts per Zeilen-ID');

$view = (string) file_get_contents(DG_ROOT . '/views/modules/lager.php');
assertAp9f(str_contains($view, 'Charge/Serie'), 'UI Inventur Charge');
assertAp9f(str_contains($view, 'lot_expiry_date') || str_contains($view, 'lot_code'), 'UI MHD/Charge');
assertAp9f(str_contains($view, 'counted[<?= $lineId'), 'UI counted per line id');

echo "\nAP9f Selftest OK\n";
exit(0);
