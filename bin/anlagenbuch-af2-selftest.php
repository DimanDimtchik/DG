<?php
declare(strict_types=1);

/**
 * AF2: Anlagenkarte Repository/Service CRUD + Filter — ohne Ledger, ohne UI.
 */
final class Database
{
    public static PDO $pdo;

    public static function isConfigured(): bool
    {
        return true;
    }

    public static function pdo(): PDO
    {
        return self::$pdo;
    }
}

final class MigrationRunner
{
    public static function runPending(): void
    {
        // Selftest legt Schema selbst an.
    }
}

require dirname(__DIR__) . '/src/Ui/DateDisplay.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/AfaCatalog.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/FixedAssetRepository.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/FixedAssetService.php';

function assertAf2(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

Database::pdo()->exec(
    'CREATE TABLE dg_fixed_assets (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        asset_number TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT \'active\',
        acquisition_date TEXT NOT NULL,
        acquisition_cost_net REAL NOT NULL DEFAULT 0,
        useful_life_years INTEGER NOT NULL DEFAULT 1,
        afa_method TEXT NOT NULL DEFAULT \'linear\',
        afa_preset TEXT NOT NULL DEFAULT \'\',
        asset_account TEXT NOT NULL DEFAULT \'\',
        expense_account TEXT NOT NULL DEFAULT \'\',
        article_id INTEGER NULL,
        source_voucher_id INTEGER NULL,
        accumulated_depreciation REAL NOT NULL DEFAULT 0,
        disposed_at TEXT NULL,
        disposal_note TEXT NOT NULL DEFAULT \'\',
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);

$base = [
    'asset_number' => 'AN-2026-001',
    'name' => 'Notebook Buchhaltung',
    'acquisition_date' => '2026-03-15',
    'acquisition_cost_net' => '1.249,90',
    'useful_life_years' => 1,
    'afa_method' => FixedAssetRepository::METHOD_IT_IMMEDIATE,
    'afa_preset' => 'laptop',
    'asset_account' => '0480',
    'expense_account' => '6000',
];

$id = FixedAssetService::create($base, 7);
$got = FixedAssetService::get($id);
assertAf2($id > 0 && is_array($got), 'Anlage anlegen und lesen');
assertAf2(($got['asset_number'] ?? '') === 'AN-2026-001', 'Anlagennummer gespeichert');
assertAf2((float) ($got['acquisition_cost_net'] ?? 0) === 1249.90, 'Kosten DE-Format normalisiert');
assertAf2((int) ($got['created_by'] ?? 0) === 7, 'created_by gesetzt');
assertAf2((float) ($got['book_value_net'] ?? -1) === 1249.90, 'Restbuchwert = AK ohne AfA');
assertAf2(($got['status'] ?? '') === FixedAssetRepository::STATUS_ACTIVE, 'Status active');

FixedAssetService::update($id, [
    'name' => 'Notebook FiBu',
    'useful_life_years' => 3,
    'afa_method' => FixedAssetRepository::METHOD_LINEAR,
    'asset_account' => '0480',
    'expense_account' => '6000',
    'acquisition_date' => '2026-03-15',
    'acquisition_cost_net' => 1249.90,
    'asset_number' => 'AN-2026-001',
]);
$updated = FixedAssetService::get($id);
assertAf2(($updated['name'] ?? '') === 'Notebook FiBu', 'Bezeichnung aktualisiert');
assertAf2((int) ($updated['useful_life_years'] ?? 0) === 3, 'Nutzungsdauer aktualisiert');
assertAf2(($updated['afa_method'] ?? '') === FixedAssetRepository::METHOD_LINEAR, 'Methode linear');

$id2 = FixedAssetService::create([
    'asset_number' => 'AN-2025-010',
    'name' => 'Bürostuhl',
    'acquisition_date' => '2025-11-01',
    'acquisition_cost_net' => 450,
    'useful_life_years' => 13,
    'afa_method' => FixedAssetRepository::METHOD_GWG,
    'asset_account' => '0420',
    'expense_account' => '6000',
]);
assertAf2($id2 > 0, 'Zweite Anlage (Vorjahr) angelegt');

$byYear = FixedAssetService::list(['year' => 2026]);
assertAf2(count($byYear) === 1 && (int) $byYear[0]['id'] === $id, 'Filter Jahr = Anschaffungsjahr 2026');

$byStatus = FixedAssetService::list(['status' => FixedAssetRepository::STATUS_ACTIVE]);
assertAf2(count($byStatus) === 2, 'Filter status=active liefert beide');

$failed = false;
try {
    FixedAssetService::create($base);
} catch (InvalidArgumentException $e) {
    $failed = str_contains($e->getMessage(), 'bereits vergeben');
}
assertAf2($failed, 'Doppelte Anlagennummer abgelehnt');

$failed = false;
try {
    FixedAssetService::create([
        'asset_number' => 'AN-BAD',
        'name' => 'Zu teuer für GWG',
        'acquisition_date' => '2026-01-10',
        'acquisition_cost_net' => 900,
        'useful_life_years' => 1,
        'afa_method' => FixedAssetRepository::METHOD_GWG,
        'asset_account' => '0420',
        'expense_account' => '6000',
    ]);
} catch (InvalidArgumentException $e) {
    $failed = str_contains($e->getMessage(), 'GWG');
}
assertAf2($failed, 'GWG über Limit abgelehnt');

$germanId = FixedAssetService::create([
    'asset_number' => 'AN-DEDATE',
    'name' => 'Deutsches Datum',
    'acquisition_date' => '15.03.2026',
    'acquisition_cost_net' => 100,
    'useful_life_years' => 5,
    'afa_method' => 'linear',
    'asset_account' => '0320',
    'expense_account' => '6000',
]);
$german = FixedAssetService::get($germanId);
assertAf2(($german['acquisition_date'] ?? '') === '2026-03-15', 'Deutsches Anschaffungsdatum wird ISO gespeichert');

$failed = false;
try {
    FixedAssetService::create([
        'asset_number' => 'AN-SLASH',
        'name' => 'Schrägstrich',
        'acquisition_date' => '03/15/2026',
        'acquisition_cost_net' => 100,
        'useful_life_years' => 5,
        'afa_method' => 'linear',
        'asset_account' => '0320',
        'expense_account' => '6000',
    ]);
} catch (InvalidArgumentException $e) {
    $failed = str_contains($e->getMessage(), 'Anschaffungsdatum');
}
assertAf2($failed, 'Schrägstrich-Datum abgelehnt');

$failed = false;
try {
    FixedAssetService::create([
        'asset_number' => 'AN-NOACC',
        'name' => 'Ohne Konto',
        'acquisition_date' => '2026-02-01',
        'acquisition_cost_net' => 100,
        'useful_life_years' => 5,
        'afa_method' => 'linear',
        'asset_account' => '',
        'expense_account' => '6000',
    ]);
} catch (InvalidArgumentException $e) {
    $failed = str_contains($e->getMessage(), 'Bestandskonto');
}
assertAf2($failed, 'Leeres Bestandskonto abgelehnt');

$failed = false;
try {
    FixedAssetService::update($id, [
        'status' => FixedAssetRepository::STATUS_DISPOSED,
        'asset_number' => 'AN-2026-001',
        'name' => 'Notebook FiBu',
        'acquisition_date' => '2026-03-15',
        'acquisition_cost_net' => 1249.90,
        'useful_life_years' => 3,
        'afa_method' => 'linear',
        'asset_account' => '0480',
        'expense_account' => '6000',
    ]);
} catch (InvalidArgumentException $e) {
    $failed = str_contains($e->getMessage(), 'Abgang');
}
assertAf2($failed, 'Stiller Abgang über Update abgelehnt');

assertAf2(
    !method_exists(FixedAssetService::class, 'postDepreciation')
    && !method_exists(FixedAssetRepository::class, 'insertEvent'),
    'Kein Ledger-/Event-API in AF2'
);

echo "Fertig.\n";
