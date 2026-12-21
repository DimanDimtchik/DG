<?php
declare(strict_types=1);

/**
 * AF5: Vorschlag aus gebuchtem Eingangsbeleg → Bestätigung legt Karte an; Ablehnen legt nichts an.
 * Kein Journal.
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

function assertAf5(bool $condition, string $message): void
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
    'CREATE TABLE dg_vouchers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        voucher_type TEXT NOT NULL DEFAULT \'expense\',
        voucher_date TEXT NOT NULL,
        invoice_number TEXT NOT NULL DEFAULT \'\',
        description TEXT NOT NULL DEFAULT \'\',
        supplier_name TEXT NOT NULL DEFAULT \'\',
        net_amount REAL NOT NULL DEFAULT 0,
        gross_amount REAL NOT NULL DEFAULT 0,
        account_number TEXT NOT NULL DEFAULT \'\',
        is_draft INTEGER NOT NULL DEFAULT 0
    )'
);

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

$ins = Database::pdo()->prepare(
    'INSERT INTO dg_vouchers
        (voucher_type, voucher_date, invoice_number, description, supplier_name, net_amount, gross_amount, account_number, is_draft)
     VALUES (:type, :date, :inv, :desc, :sup, :net, :gross, :acc, :draft)'
);

$ins->execute([
    'type' => 'expense',
    'date' => '2026-04-10',
    'inv' => 'ER-1001',
    'desc' => 'Laptop Buchhaltung',
    'sup' => 'Technik Handel GmbH',
    'net' => 749.00,
    'gross' => 891.31,
    'acc' => '0480',
    'draft' => 0,
]);
$bookedExpenseId = (int) Database::pdo()->lastInsertId();

$ins->execute([
    'type' => 'expense',
    'date' => '2026-04-11',
    'inv' => 'ER-DRAFT',
    'desc' => 'Entwurf Schreibtisch',
    'sup' => 'Möbel AG',
    'net' => 450.00,
    'gross' => 535.50,
    'acc' => '0480',
    'draft' => 1,
]);
$draftExpenseId = (int) Database::pdo()->lastInsertId();

$ins->execute([
    'type' => 'income',
    'date' => '2026-04-12',
    'inv' => 'AR-9',
    'desc' => 'Ausgang',
    'sup' => 'Kunde',
    'net' => 1000.00,
    'gross' => 1190.00,
    'acc' => '8400',
    'draft' => 0,
]);
$incomeId = (int) Database::pdo()->lastInsertId();

$ins->execute([
    'type' => 'expense',
    'date' => '2026-05-01',
    'inv' => 'ER-2000',
    'desc' => 'Maschine Presse',
    'sup' => 'Industrie GmbH',
    'net' => 12500.00,
    'gross' => 14875.00,
    'acc' => '0210',
    'draft' => 0,
]);
$machineVoucherId = (int) Database::pdo()->lastInsertId();

assertAf5(str_contains(FixedAssetService::voucherSuggestionNotice(), 'Bestätigung'), 'Endnutzer-Hinweis Beleg-Vorschlag');

$beforeCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_fixed_assets')->fetchColumn();
$suggestions = FixedAssetService::listVoucherSuggestions(50);
$sugIds = array_map(static fn (array $r): int => (int) $r['id'], $suggestions);
assertAf5(in_array($bookedExpenseId, $sugIds, true), 'Gebuchter Eingangsbeleg in Vorschlagsliste');
assertAf5(in_array($machineVoucherId, $sugIds, true), 'Zweiter gebuchter Eingangsbeleg in Liste');
assertAf5(!in_array($draftExpenseId, $sugIds, true), 'Entwurf nicht in Vorschlagsliste');
assertAf5(!in_array($incomeId, $sugIds, true), 'Ausgangsbeleg nicht in Vorschlagsliste');
assertAf5(
    (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_fixed_assets')->fetchColumn() === $beforeCount,
    'Vorschlagsliste allein legt keine Karte an'
);

$prefill = FixedAssetService::prefillFromVoucherId($bookedExpenseId);
assertAf5((int) ($prefill['source_voucher_id'] ?? 0) === $bookedExpenseId, 'Prefill source_voucher_id');
assertAf5(($prefill['acquisition_date'] ?? '') === '2026-04-10', 'Prefill Anschaffungsdatum aus Beleg');
assertAf5(abs((float) ($prefill['acquisition_cost_net'] ?? 0) - 749.0) < 0.001, 'Prefill AK netto');
assertAf5(($prefill['afa_method'] ?? '') === FixedAssetRepository::METHOD_GWG, 'Prefill GWG bei ≤ 800 €');
assertAf5(
    (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_fixed_assets')->fetchColumn() === $beforeCount,
    'Prefill allein legt keine Karte an'
);

FixedAssetService::rejectVoucherSuggestion($bookedExpenseId);
assertAf5(
    (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_fixed_assets')->fetchColumn() === $beforeCount,
    'Ablehnen legt keine Karte an'
);

$assetId = FixedAssetService::acceptVoucherSuggestion($bookedExpenseId, [
    'asset_number' => 'AN-AF5-001',
    'asset_account' => '0480',
    'expense_account' => '6000',
], 7);
$got = FixedAssetService::get($assetId);
assertAf5($got !== null, 'Karte nach Bestätigung vorhanden');
assertAf5((int) ($got['source_voucher_id'] ?? 0) === $bookedExpenseId, 'source_voucher_id gespeichert');
assertAf5(($got['acquisition_date'] ?? '') === '2026-04-10', 'Datum aus Beleg übernommen');
assertAf5(abs((float) ($got['acquisition_cost_net'] ?? 0) - 749.0) < 0.001, 'Kosten aus Beleg übernommen');
assertAf5(($got['name'] ?? '') === 'Laptop Buchhaltung', 'Bezeichnung aus Beleg-Beschreibung');
assertAf5((int) ($got['created_by'] ?? 0) === 7, 'created_by gesetzt');

$afterAccept = FixedAssetService::listVoucherSuggestions(50);
$afterIds = array_map(static fn (array $r): int => (int) $r['id'], $afterAccept);
assertAf5(!in_array($bookedExpenseId, $afterIds, true), 'Übernommener Beleg verschwindet aus Vorschlägen');
assertAf5(in_array($machineVoucherId, $afterIds, true), 'Anderer Beleg bleibt Vorschlag');

$dupFailed = false;
try {
    FixedAssetService::acceptVoucherSuggestion($bookedExpenseId, [
        'asset_number' => 'AN-AF5-DUP',
        'asset_account' => '0480',
        'expense_account' => '6000',
    ]);
} catch (InvalidArgumentException $e) {
    $dupFailed = str_contains($e->getMessage(), 'bereits');
}
assertAf5($dupFailed, 'Doppelte Übernahme desselben Belegs abgelehnt');

$draftFailed = false;
try {
    FixedAssetService::prefillFromVoucherId($draftExpenseId);
} catch (InvalidArgumentException $e) {
    $draftFailed = str_contains($e->getMessage(), 'gebucht');
}
assertAf5($draftFailed, 'Entwurf-Beleg als Prefill abgelehnt');

$incomeFailed = false;
try {
    FixedAssetService::acceptVoucherSuggestion($incomeId, [
        'asset_number' => 'AN-AF5-INC',
        'asset_account' => '0480',
        'expense_account' => '6000',
    ]);
} catch (InvalidArgumentException $e) {
    $incomeFailed = str_contains($e->getMessage(), 'Eingangs');
}
assertAf5($incomeFailed, 'Ausgangsbeleg als Anlage abgelehnt');

$machinePrefill = FixedAssetService::prefillFromVoucherId($machineVoucherId);
assertAf5(($machinePrefill['afa_method'] ?? '') === FixedAssetRepository::METHOD_LINEAR, 'Prefill linear über GWG-Grenze');
assertAf5((int) ($machinePrefill['useful_life_years'] ?? 0) === 3, 'Prefill ND 3 Jahre über GWG');

$machineId = FixedAssetService::acceptVoucherSuggestion($machineVoucherId, [
    'asset_number' => 'AN-AF5-002',
    'name' => 'Presse Override',
    'useful_life_years' => 8,
    'afa_method' => FixedAssetRepository::METHOD_LINEAR,
    'afa_preset' => '',
    'asset_account' => '0210',
    'expense_account' => '6000',
]);
$machineAsset = FixedAssetService::get($machineId);
assertAf5(($machineAsset['name'] ?? '') === 'Presse Override', 'Override Bezeichnung bei Bestätigung');
assertAf5((int) ($machineAsset['useful_life_years'] ?? 0) === 8, 'Override Nutzungsdauer');

assertAf5(
    !method_exists(FixedAssetService::class, 'postDepreciation')
    && !method_exists(FixedAssetService::class, 'postJournalFromVoucher'),
    'Kein Journal-/AfA-Buchungspfad in AF5'
);

$listView = (string) file_get_contents(dirname(__DIR__) . '/views/modules/buchhaltung-anlagenbuch.php');
$formView = (string) file_get_contents(dirname(__DIR__) . '/views/modules/buchhaltung-anlagenbuch-form.php');
assertAf5(str_contains($listView, 'Vorschläge aus Eingangsbelegen'), 'Liste zeigt Vorschlags-Panel');
assertAf5(str_contains($listView, 'Übernehmen') && str_contains($listView, 'Ablehnen'), 'Liste Bestätigen/Ablehnen');
assertAf5(str_contains($listView, 'fixed_asset_voucher_reject'), 'Ablehnen-POST vorhanden');
assertAf5(str_contains($formView, 'source_voucher_id'), 'Formular hält source_voucher_id');
assertAf5(str_contains($formView, 'Herkunftsbeleg'), 'Formular zeigt Herkunftsbeleg');
assertAf5(!str_contains($listView, 'AF5') && !str_contains($formView, 'AF5'), 'Keine Plan-Codes in UI');

echo "Fertig.\n";
