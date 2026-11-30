<?php
declare(strict_types=1);

/**
 * AP9b Guard: StockLotService/Repo + Movement lot_id Pflicht.
 *
 * Usage: php bin/article-properties-ap9b-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertAp9b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

foreach ([
    'StockLotRepository' => '/src/Inventory/StockLotRepository.php',
    'StockLotService' => '/src/Inventory/StockLotService.php',
] as $class => $rel) {
    assertAp9b(is_readable(DG_ROOT . $rel), "{$class} Datei");
    assertAp9b(class_exists($class), "{$class} ladbar");
}

$repoBody = (string) file_get_contents(DG_ROOT . '/src/Inventory/StockLotRepository.php');
foreach (['function findById', 'function findByCode', 'function forArticle', 'function openWithStock', 'function create', 'KIND_BATCH', 'KIND_SERIAL'] as $n) {
    assertAp9b(str_contains($repoBody, $n), "Repo: {$n}");
}

$svcBody = (string) file_get_contents(DG_ROOT . '/src/Inventory/StockLotService.php');
foreach ([
    'function articleRequiresLot',
    'function normalizeFlagsFromInput',
    'function qtyForLot',
    'function assertConsistent',
    'function resolveLotIdForMovement',
    'function assertLotAllowedForInsert',
    'function suggestFefoLot',
    'function fefoDeviationNoteRequired',
] as $n) {
    assertAp9b(str_contains($svcBody, $n), "Service: {$n}");
}

$movBody = (string) file_get_contents(DG_ROOT . '/src/Inventory/StockMovementRepository.php');
assertAp9b(str_contains($movBody, '?int $lotId = null'), 'Movement insert hat lotId');
assertAp9b(str_contains($movBody, 'StockLotService::assertLotAllowedForInsert'), 'Movement prüft Lot-Pflicht');
assertAp9b(str_contains($movBody, 'lot_id'), 'Movement SQL lot_id');

$autoload = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
assertAp9b(str_contains($autoload, 'StockLotRepository.php'), 'Autoload Repo');
assertAp9b(str_contains($autoload, 'StockLotService.php'), 'Autoload Service');

$flagsOff = StockLotService::normalizeFlagsFromInput(['track_lot' => 1], 'service', 1);
assertAp9b($flagsOff['track_lot'] === 0, 'Leistung: Lot-Flag verworfen');

$flagsOn = StockLotService::normalizeFlagsFromInput([
    'track_lot' => 1,
    'track_serial' => 1,
    'track_expiry' => 1,
], 'product', 1);
assertAp9b($flagsOn['track_lot'] === 1 && $flagsOn['track_serial'] === 1 && $flagsOn['track_expiry'] === 1, 'Ware: Flags ok');

$serialOnly = StockLotService::normalizeFlagsFromInput(['track_serial' => 1], 'product', 1);
assertAp9b($serialOnly['track_lot'] === 1 && $serialOnly['track_serial'] === 1, 'Serial setzt track_lot');

$noStock = StockLotService::normalizeFlagsFromInput(['track_lot' => 1], 'product', 0);
assertAp9b($noStock['track_lot'] === 0, 'Ohne track_stock keine Lot-Flags');

assertAp9b(StockLotRepository::normalizeCode('  AB 12  ') === 'AB 12', 'normalizeCode');
assertAp9b(StockLotRepository::sanitizeKind('SERIAL') === 'serial', 'sanitizeKind serial');
assertAp9b(StockLotService::flagsHint() !== '', 'flagsHint');

$articleLot = ['id' => 1, 'track_stock' => true, 'track_lot' => true, 'track_serial' => false];
$threw = false;
try {
    StockLotService::assertLotAllowedForInsert($articleLot, null);
} catch (InvalidArgumentException) {
    $threw = true;
}
assertAp9b($threw, 'Flag ohne lot_id → Exception');

$articlePlain = ['id' => 1, 'track_stock' => true, 'track_lot' => false, 'track_serial' => false];
StockLotService::assertLotAllowedForInsert($articlePlain, null);
assertAp9b(true, 'Ohne Flag lot_id optional');

$plan = (string) file_get_contents(DG_ROOT . '/docs/ARTIKEL-EIGENSCHAFTEN-PLAN.md');
assertAp9b(str_contains($plan, '#### AP9b'), 'Plan AP9b');

echo "\nAP9b Selftest OK\n";
exit(0);
