<?php
declare(strict_types=1);

/**
 * AP9e Guard: Belegposition lot_id + Sync-Pflicht.
 *
 * Usage: php bin/article-properties-ap9e-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertAp9e(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$posBody = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherIncomePositions.php');
assertAp9e(str_contains($posBody, 'StockLotService::resolveLotIdForMovement'), 'parseItemRows resolveLot');
assertAp9e(str_contains($posBody, "'lot_id'"), 'parseItemRows lot_id');

$vrBody = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherRepository.php');
assertAp9e(str_contains($vrBody, 'lot_id'), 'VoucherRepository lot_id');
assertAp9e(str_contains($vrBody, 'StockLotRepository::findById'), 'itemsForVoucher lädt Lot');

$movBody = (string) file_get_contents(DG_ROOT . '/src/Inventory/StockMovementService.php');
assertAp9e(str_contains($movBody, 'articleRequiresLot'), 'Sync prüft Lot-Pflicht');
assertAp9e(str_contains($movBody, 'Charge/Seriennummer fehlt'), 'Sync Fehlermeldung');
assertAp9e(str_contains($movBody, '$lotId > 0 ? $lotId : null'), 'Sync übergibt lotId');

$viewBody = (string) file_get_contents(DG_ROOT . '/views/modules/buchhaltung-beleg-form.php');
assertAp9e(str_contains($viewBody, 'Charge / Serie'), 'UI Spalte Charge');
assertAp9e(str_contains($viewBody, 'dg-voucher-items-lot-code'), 'UI lot-code');
assertAp9e(str_contains($viewBody, 'dg-voucher-items-expiry'), 'UI MHD');
assertAp9e(!str_contains($viewBody, 'AP9e'), 'UI ohne Plan-Code');

$jsBody = (string) file_get_contents(DG_ROOT . '/assets/js/buchhaltung-belege.js');
assertAp9e(str_contains($jsBody, 'dg-voucher-items-lot-code'), 'JS reindex lot-code');
assertAp9e(str_contains($jsBody, "'lot_id'"), 'JS name lot_id');

echo "\nAP9e Selftest OK\n";
exit(0);
