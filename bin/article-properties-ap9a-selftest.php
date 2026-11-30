<?php
declare(strict_types=1);

/**
 * AP9a Guard: Schema Chargen/Serien/MHD (ohne Buchungslogik).
 *
 * Usage: php bin/article-properties-ap9a-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertAp9a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$mig = DG_ROOT . '/database/migrations/168_stock_lots.sql';
assertAp9a(is_readable($mig), 'Migration 168 vorhanden');
$migBody = (string) file_get_contents($mig);
foreach ([
    'track_lot',
    'track_serial',
    'track_expiry',
    'dg_stock_lots',
    "lot_kind ENUM('batch', 'serial')",
    'lot_code',
    'expiry_date',
    'dg_stock_movements',
    'dg_voucher_items',
    'lot_id',
] as $needle) {
    assertAp9a(str_contains($migBody, $needle), "Migration enthält: {$needle}");
}

$runnerBody = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
assertAp9a(str_contains($runnerBody, '168_stock_lots.sql'), 'MigrationRunner kennt 168');

$plan = (string) file_get_contents(DG_ROOT . '/docs/ARTIKEL-EIGENSCHAFTEN-PLAN.md');
assertAp9a(str_contains($plan, '### AP9a'), 'Plan hat Abschnitt AP9a');
assertAp9a(str_contains($plan, 'dg_stock_lots'), 'Plan erwähnt dg_stock_lots');
assertAp9a(str_contains($plan, 'AP9b'), 'Plan erwähnt AP9b');

echo "\nAP9a Selftest OK\n";
exit(0);
