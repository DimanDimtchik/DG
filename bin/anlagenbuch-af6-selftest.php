<?php
declare(strict_types=1);

/**
 * AF6: AfA-Berechnung linear / GWG / IT-Sofort — Cent-genau, kein Ledger.
 */
require dirname(__DIR__) . '/src/Ui/DateDisplay.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/AfaCatalog.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/FixedAssetRepository.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/FixedAssetDepreciationCalculator.php';

function assertAf6(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

function assertMoney(float $actual, float $expected, string $message): void
{
    assertAf6(
        abs($actual - $expected) < 0.001,
        $message . ' (ist ' . number_format($actual, 2, '.', '') . ', erwartet ' . number_format($expected, 2, '.', '') . ')'
    );
}

// —— Linear: AK 1.200 € / 5 J., Anschaffung 15.04.2026 ——
$linear = [
    'acquisition_date' => '2026-04-15',
    'acquisition_cost_net' => 1200.00,
    'useful_life_years' => 5,
    'afa_method' => FixedAssetRepository::METHOD_LINEAR,
    'accumulated_depreciation' => 0.0,
    'status' => FixedAssetRepository::STATUS_ACTIVE,
];

$y2026 = FixedAssetDepreciationCalculator::forFiscalYear($linear, 2026);
assertMoney($y2026['annual_full'], 240.00, 'Linear Jahres-AfA = 1200/5');
assertAf6($y2026['months_in_year'] === 9, 'Linear Anschaffungsjahr April → 9/12 Monate');
assertMoney($y2026['amount'], 180.00, 'Linear 2026: 240 × 9/12 = 180');
assertMoney($y2026['book_value_before'], 1200.00, 'Linear 2026 BV vor');
assertMoney($y2026['book_value_after'], 1020.00, 'Linear 2026 BV nach');
assertAf6($y2026['eligible'] === true, 'Linear 2026 eligible');

$linear['accumulated_depreciation'] = 180.00;
$y2027 = FixedAssetDepreciationCalculator::forFiscalYear($linear, 2027);
assertAf6($y2027['months_in_year'] === 12, 'Linear Folgejahr 12 Monate');
assertMoney($y2027['amount'], 240.00, 'Linear 2027 volle Jahres-AfA');
assertMoney($y2027['book_value_after'], 780.00, 'Linear 2027 BV nach');

$linear['accumulated_depreciation'] = 1140.00; // 180+240*4
$y2031 = FixedAssetDepreciationCalculator::forFiscalYear($linear, 2031);
assertMoney($y2031['amount'], 60.00, 'Linear Restbuchwert-Kappe im letzten Jahr');
assertMoney($y2031['book_value_after'], 0.00, 'Linear Restbuchwert ≥ 0 und 0 nach letzter AfA');

$beforeAcq = FixedAssetDepreciationCalculator::forFiscalYear([
    'acquisition_date' => '2026-04-15',
    'acquisition_cost_net' => 1200.00,
    'useful_life_years' => 5,
    'afa_method' => 'linear',
    'accumulated_depreciation' => 0.0,
], 2025);
assertAf6($beforeAcq['eligible'] === false && $beforeAcq['amount'] === 0.0, 'Jahr vor Anschaffung: 0');

$jan = FixedAssetDepreciationCalculator::forFiscalYear([
    'acquisition_date' => '2026-01-01',
    'acquisition_cost_net' => 1200.00,
    'useful_life_years' => 5,
    'afa_method' => 'linear',
    'accumulated_depreciation' => 0.0,
], 2026);
assertAf6($jan['months_in_year'] === 12, 'Januar → 12/12');
assertMoney($jan['amount'], 240.00, 'Januar: volle Jahres-AfA');

$dec = FixedAssetDepreciationCalculator::forFiscalYear([
    'acquisition_date' => '2026-12-20',
    'acquisition_cost_net' => 1200.00,
    'useful_life_years' => 5,
    'afa_method' => 'linear',
    'accumulated_depreciation' => 0.0,
], 2026);
assertAf6($dec['months_in_year'] === 1, 'Dezember → 1/12');
assertMoney($dec['amount'], 20.00, 'Dezember: 240 × 1/12 = 20');

// Cent-Rundung: 1000 / 3 = 333,33; April → 9/12
$cent = FixedAssetDepreciationCalculator::forFiscalYear([
    'acquisition_date' => '2026-04-01',
    'acquisition_cost_net' => 1000.00,
    'useful_life_years' => 3,
    'afa_method' => 'linear',
    'accumulated_depreciation' => 0.0,
], 2026);
assertMoney($cent['annual_full'], 333.33, 'Cent: 1000/3 → 333,33');
assertMoney($cent['amount'], 250.00, 'Cent: 333,33 × 9/12 → 249,9975 → 250,00');

// —— GWG ——
$gwg = FixedAssetDepreciationCalculator::forFiscalYear([
    'acquisition_date' => '2026-06-10',
    'acquisition_cost_net' => 799.99,
    'useful_life_years' => 1,
    'afa_method' => FixedAssetRepository::METHOD_GWG,
    'accumulated_depreciation' => 0.0,
], 2026);
assertMoney($gwg['amount'], 799.99, 'GWG Anschaffungsjahr voller Betrag');
assertMoney($gwg['book_value_after'], 0.00, 'GWG BV nach = 0');

$gwgNext = FixedAssetDepreciationCalculator::forFiscalYear([
    'acquisition_date' => '2026-06-10',
    'acquisition_cost_net' => 799.99,
    'useful_life_years' => 1,
    'afa_method' => 'gwg',
    'accumulated_depreciation' => 799.99,
], 2027);
assertAf6($gwgNext['amount'] === 0.0 && $gwgNext['eligible'] === false, 'GWG Folgejahr 0');

$gwgLimit = FixedAssetDepreciationCalculator::forFiscalYear([
    'acquisition_date' => '2026-03-01',
    'acquisition_cost_net' => 800.00,
    'useful_life_years' => 1,
    'afa_method' => 'gwg',
    'accumulated_depreciation' => 0.0,
], 2026);
assertMoney($gwgLimit['amount'], 800.00, 'GWG Grenze 800,00 ok');

$gwgOverThrown = false;
try {
    FixedAssetDepreciationCalculator::forFiscalYear([
        'acquisition_date' => '2026-03-01',
        'acquisition_cost_net' => 800.01,
        'useful_life_years' => 1,
        'afa_method' => 'gwg',
        'accumulated_depreciation' => 0.0,
    ], 2026);
} catch (InvalidArgumentException $e) {
    $gwgOverThrown = str_contains($e->getMessage(), 'linear');
}
assertAf6($gwgOverThrown, 'GWG über Limit → Ablehnung mit Hinweis auf linear');

// —— IT-Sofort ——
$it = FixedAssetDepreciationCalculator::forFiscalYear([
    'acquisition_date' => '2026-02-14',
    'acquisition_cost_net' => 4500.00,
    'useful_life_years' => 1,
    'afa_method' => FixedAssetRepository::METHOD_IT_IMMEDIATE,
    'accumulated_depreciation' => 0.0,
], 2026);
assertMoney($it['amount'], 4500.00, 'IT-Sofort Anschaffungsjahr voll');
assertMoney($it['book_value_after'], 0.00, 'IT-Sofort BV nach = 0');

$itNext = FixedAssetDepreciationCalculator::forFiscalYear([
    'acquisition_date' => '2026-02-14',
    'acquisition_cost_net' => 4500.00,
    'useful_life_years' => 1,
    'afa_method' => 'it_immediate',
    'accumulated_depreciation' => 4500.00,
], 2027);
assertAf6($itNext['amount'] === 0.0, 'IT-Sofort Folgejahr 0');

// —— Abgang vor Jahr / kumuliert voll ——
$disposed = FixedAssetDepreciationCalculator::forFiscalYear([
    'acquisition_date' => '2024-01-01',
    'acquisition_cost_net' => 1000.00,
    'useful_life_years' => 5,
    'afa_method' => 'linear',
    'accumulated_depreciation' => 200.00,
    'status' => FixedAssetRepository::STATUS_DISPOSED,
    'disposed_at' => '2025-06-01',
], 2026);
assertAf6($disposed['amount'] === 0.0 && $disposed['eligible'] === false, 'Abgang Vorjahr → keine AfA');

assertMoney(
    FixedAssetDepreciationCalculator::bookValue(100.00, 40.55),
    59.45,
    'bookValue Ableitung'
);
assertMoney(
    FixedAssetDepreciationCalculator::bookValue(100.00, 150.00),
    0.00,
    'bookValue nie negativ'
);

echo "AF6 Selftest grün.\n";
exit(0);
