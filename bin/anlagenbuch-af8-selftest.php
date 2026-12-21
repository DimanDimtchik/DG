<?php
declare(strict_types=1);

/**
 * AF8: Abgang/Verkauf — Vorschau → Bestätigung → status disposed + source=asset_disposal; keine AfA danach.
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

final class FiscalYearService
{
    /** @var list<int> */
    public static array $closedYears = [];

    public static function isClosed(int $year): bool
    {
        return in_array($year, self::$closedYears, true);
    }
}

final class ManualLedgerService
{
    /**
     * @param list<array<string, mixed>> $lines
     */
    public static function createBatch(
        string $batchDate,
        string $description,
        array $lines,
        ?int $userId,
        string $source = 'manual',
    ): int {
        $year = (int) substr($batchDate, 0, 4);
        if (FiscalYearService::isClosed($year)) {
            throw new InvalidArgumentException('Geschäftsjahr ' . $year . ' ist abgeschlossen.');
        }
        if (count($lines) < 2) {
            throw new InvalidArgumentException('Mindestens zwei Buchungszeilen erforderlich.');
        }
        $debit = 0.0;
        $credit = 0.0;
        foreach ($lines as $line) {
            $amt = round((float) ($line['amount'] ?? 0), 2);
            if ((string) ($line['side'] ?? '') === 'credit') {
                $credit += $amt;
            } else {
                $debit += $amt;
            }
        }
        if (abs($debit - $credit) >= 0.01) {
            throw new InvalidArgumentException('Buchungssatz ist nicht ausgeglichen.');
        }
        $pdo = Database::pdo();
        $pdo->prepare(
            'INSERT INTO dg_manual_journal_batches (batch_date, description, fiscal_year, created_by)
             VALUES (:d, :desc, :y, :uid)'
        )->execute([
            'd' => $batchDate,
            'desc' => $description,
            'y' => $year,
            'uid' => $userId,
        ]);
        $batchId = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare(
            'INSERT INTO dg_ledger_postings
                (fiscal_year, posting_date, manual_batch_id, account_number, contra_account,
                 side, amount, description, document_field1, document_field2, source)
             VALUES
                (:y, :pd, :bid, :acc, :contra, :side, :amt, :desc, :df1, :df2, :src)'
        );
        foreach ($lines as $line) {
            $ins->execute([
                'y' => $year,
                'pd' => (string) ($line['posting_date'] ?? $batchDate),
                'bid' => $batchId,
                'acc' => (string) ($line['account_number'] ?? ''),
                'contra' => (string) ($line['contra_account'] ?? ''),
                'side' => (string) ($line['side'] ?? 'debit'),
                'amt' => round((float) ($line['amount'] ?? 0), 2),
                'desc' => (string) ($line['description'] ?? ''),
                'df1' => (string) ($line['document_field1'] ?? ''),
                'df2' => (string) ($line['document_field2'] ?? ''),
                'src' => $source,
            ]);
        }

        return $batchId;
    }
}

if (!class_exists('CalendarArticleCatalog', false)) {
    final class CalendarArticleCatalog
    {
        public const KIND_PRODUCT = 'product';

        public static function normalizeKind(string $kind): string
        {
            return $kind;
        }
    }
}

require dirname(__DIR__) . '/src/Ui/DateDisplay.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/AfaCatalog.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/ArticleFixedAssetHooks.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/FixedAssetRepository.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/FixedAssetService.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/FixedAssetDepreciationCalculator.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/FixedAssetDepreciationPostingService.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/FixedAssetDisposalPostingService.php';

function assertAf8(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
FiscalYearService::$closedYears = [];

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

Database::pdo()->exec(
    'CREATE TABLE dg_fixed_asset_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        asset_id INTEGER NOT NULL,
        kind TEXT NOT NULL,
        fiscal_year INTEGER NOT NULL,
        event_date TEXT NOT NULL,
        amount REAL NOT NULL DEFAULT 0,
        manual_batch_id INTEGER NULL,
        note TEXT NOT NULL DEFAULT \'\',
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL,
        UNIQUE (asset_id, kind, fiscal_year)
    )'
);

Database::pdo()->exec(
    'CREATE TABLE dg_manual_journal_batches (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        batch_date TEXT NOT NULL,
        description TEXT NOT NULL DEFAULT \'\',
        fiscal_year INTEGER NOT NULL,
        created_by INTEGER NULL
    )'
);

Database::pdo()->exec(
    'CREATE TABLE dg_ledger_postings (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        fiscal_year INTEGER NOT NULL,
        posting_date TEXT NOT NULL,
        manual_batch_id INTEGER NULL,
        account_number TEXT NOT NULL,
        contra_account TEXT NOT NULL DEFAULT \'\',
        side TEXT NOT NULL,
        amount REAL NOT NULL,
        description TEXT NOT NULL DEFAULT \'\',
        document_field1 TEXT NOT NULL DEFAULT \'\',
        document_field2 TEXT NOT NULL DEFAULT \'\',
        source TEXT NOT NULL DEFAULT \'manual\'
    )'
);

assertAf8(
    str_contains(FixedAssetDisposalPostingService::previewNotice(), 'Vorschau'),
    'Endnutzer-Hinweis Abgang-Vorschau'
);
assertAf8(
    FixedAssetDisposalPostingService::SOURCE === 'asset_disposal',
    'Ledger-source = asset_disposal'
);

$assetId = FixedAssetService::create([
    'asset_number' => 'AN-AF8-001',
    'name' => 'Notebook Abgang-Test',
    'acquisition_date' => '2025-01-01',
    'acquisition_cost_net' => 1200.00,
    'useful_life_years' => 3,
    'afa_method' => FixedAssetRepository::METHOD_LINEAR,
    'afa_preset' => '',
    'asset_account' => '0480',
    'expense_account' => '6000',
], 7);

// Teilweise AfA-Cache simulieren (Restbuchwert 900)
Database::pdo()->prepare(
    'UPDATE dg_fixed_assets SET accumulated_depreciation = 300 WHERE id = :id'
)->execute(['id' => $assetId]);

$scrapPreview = FixedAssetDisposalPostingService::preview($assetId, [
    'disposal_date' => '2026-06-15',
    'sale_proceeds' => 0,
    'pnl_account' => '6000',
]);
assertAf8(!empty($scrapPreview['can_post']), 'Ausbuchung: buchbar');
assertAf8(abs((float) $scrapPreview['book_value'] - 900.00) < 0.001, 'Restbuchwert 900');
assertAf8(count($scrapPreview['lines']) === 2, 'Ausbuchung: zwei Zeilen');
assertAf8(
    (string) $scrapPreview['lines'][0]['side'] === 'debit'
    && (string) $scrapPreview['lines'][0]['account_number'] === '6000',
    'Soll = GuV/Aufwand'
);
assertAf8(
    (string) $scrapPreview['lines'][1]['side'] === 'credit'
    && (string) $scrapPreview['lines'][1]['account_number'] === '0480',
    'Haben = Bestand'
);

$salePreview = FixedAssetDisposalPostingService::preview($assetId, [
    'disposal_date' => '2026-06-15',
    'sale_proceeds' => 1000.00,
    'proceeds_account' => '1200',
    'pnl_account' => '6000',
]);
assertAf8(!empty($salePreview['can_post']), 'Verkauf mit Gewinn: buchbar');
assertAf8(count($salePreview['lines']) === 3, 'Verkauf Gewinn: drei Zeilen');
assertAf8(abs((float) $salePreview['pnl_difference'] - 100.00) < 0.001, 'Buchgewinn 100');

$lossPreview = FixedAssetDisposalPostingService::preview($assetId, [
    'disposal_date' => '2026-06-15',
    'sale_proceeds' => 700.00,
    'proceeds_account' => '1200',
    'pnl_account' => '6000',
]);
assertAf8(count($lossPreview['lines']) === 3, 'Verkauf Verlust: drei Zeilen');
assertAf8(abs((float) $lossPreview['pnl_difference'] - (-200.00)) < 0.001, 'Buchverlust -200');

$posted = FixedAssetDisposalPostingService::post($assetId, [
    'disposal_date' => '2026-06-15',
    'sale_proceeds' => 1000.00,
    'proceeds_account' => '1200',
    'pnl_account' => '6000',
    'disposal_note' => 'Verkauf Test',
], 7);
assertAf8((int) ($posted['manual_batch_id'] ?? 0) > 0, 'Batch-ID nach Abgang');
assertAf8((string) ($posted['status'] ?? '') === FixedAssetRepository::STATUS_DISPOSED, 'Status disposed');
assertAf8((string) ($posted['posting_date'] ?? '') === '2026-06-15', 'Abgangsdatum');

$asset = FixedAssetService::get($assetId);
assertAf8((string) ($asset['status'] ?? '') === FixedAssetRepository::STATUS_DISPOSED, 'Karte status disposed');
assertAf8((string) ($asset['disposed_at'] ?? '') === '2026-06-15', 'disposed_at gesetzt');
assertAf8(abs((float) ($asset['book_value_net'] ?? -1)) < 0.001, 'Restbuchwert nach Abgang 0');

$event = FixedAssetRepository::findEvent($assetId, FixedAssetRepository::EVENT_DISPOSAL, 2026);
assertAf8($event !== null, 'Event disposal gespeichert');
assertAf8((int) ($event['manual_batch_id'] ?? 0) === (int) $posted['manual_batch_id'], 'Event verweist auf Batch');

$postings = Database::pdo()->query(
    'SELECT source, side, account_number, amount FROM dg_ledger_postings ORDER BY id ASC'
)->fetchAll(PDO::FETCH_ASSOC);
assertAf8(count($postings) === 3, 'Drei Ledger-Zeilen');
assertAf8((string) ($postings[0]['source'] ?? '') === 'asset_disposal', 'Posting source=asset_disposal');

$dupThrown = false;
try {
    FixedAssetDisposalPostingService::post($assetId, [
        'disposal_date' => '2026-07-01',
        'sale_proceeds' => 0,
        'pnl_account' => '6000',
    ], 7);
} catch (InvalidArgumentException $e) {
    $dupThrown = str_contains($e->getMessage(), 'bereits')
        || str_contains($e->getMessage(), 'abgegangen');
}
assertAf8($dupThrown, 'Idempotenz: zweiter Abgang blockiert');

$afaAfter = FixedAssetDepreciationPostingService::previewAsset($assetId, 2026);
assertAf8(empty($afaAfter['can_post']), 'Keine AfA nach Abgang (can_post=false)');
assertAf8(
    str_contains((string) ($afaAfter['reason'] ?? ''), 'abgegangen'),
    'AfA-Grund nennt Abgang'
);

$calcAfter = FixedAssetDepreciationCalculator::forFiscalYear($asset, 2027);
assertAf8($calcAfter['eligible'] === false && abs((float) $calcAfter['amount']) < 0.001, 'Rechner: keine AfA Folgejahr');

FiscalYearService::$closedYears = [2026];
$closedAssetId = FixedAssetService::create([
    'asset_number' => 'AN-AF8-002',
    'name' => 'Closed-Year Abgang',
    'acquisition_date' => '2025-01-01',
    'acquisition_cost_net' => 500.00,
    'useful_life_years' => 5,
    'afa_method' => FixedAssetRepository::METHOD_LINEAR,
    'asset_account' => '0480',
    'expense_account' => '6000',
], 7);
$closedPreview = FixedAssetDisposalPostingService::preview($closedAssetId, [
    'disposal_date' => '2026-03-01',
    'sale_proceeds' => 0,
    'pnl_account' => '6000',
]);
assertAf8(!empty($closedPreview['year_closed']), 'Vorschau markiert closed year');
assertAf8(empty($closedPreview['can_post']), 'Closed year: can_post=false');
$closedThrown = false;
try {
    FixedAssetDisposalPostingService::post($closedAssetId, [
        'disposal_date' => '2026-03-01',
        'sale_proceeds' => 0,
        'pnl_account' => '6000',
    ], 7);
} catch (InvalidArgumentException $e) {
    $closedThrown = str_contains($e->getMessage(), 'abgeschlossen');
}
assertAf8($closedThrown, 'Closed year: Buchen wirft');

FiscalYearService::$closedYears = [];
$zeroId = FixedAssetService::create([
    'asset_number' => 'AN-AF8-003',
    'name' => 'Null-Restbuchwert',
    'acquisition_date' => '2024-01-01',
    'acquisition_cost_net' => 100.00,
    'useful_life_years' => 1,
    'afa_method' => FixedAssetRepository::METHOD_LINEAR,
    'asset_account' => '0480',
    'expense_account' => '6000',
], 7);
Database::pdo()->prepare(
    'UPDATE dg_fixed_assets SET accumulated_depreciation = 100 WHERE id = :id'
)->execute(['id' => $zeroId]);
$zeroPosted = FixedAssetDisposalPostingService::post($zeroId, [
    'disposal_date' => '2026-01-10',
    'sale_proceeds' => 0,
], 7);
assertAf8($zeroPosted['manual_batch_id'] === null, 'Restbuchwert 0: kein Journal-Batch');
$zeroAsset = FixedAssetService::get($zeroId);
assertAf8((string) ($zeroAsset['status'] ?? '') === FixedAssetRepository::STATUS_DISPOSED, 'Null-RBW: Status disposed');

$formView = (string) file_get_contents(dirname(__DIR__) . '/views/modules/buchhaltung-anlagenbuch-form.php');
assertAf8(str_contains($formView, 'Abgang buchen'), 'UI hat Abgang-buchen-Button');
assertAf8(str_contains($formView, 'fixed_asset_disposal_post'), 'UI POST-Feld Abgang');
assertAf8(str_contains($formView, 'Abgang / Verkauf — Vorschau'), 'UI Vorschau-Abschnitt ohne Plan-Code');
assertAf8(!str_contains($formView, 'AF8'), 'Kein Plan-Code AF8 in Endnutzer-UI');

$indexPhp = (string) file_get_contents(dirname(__DIR__) . '/index.php');
assertAf8(
    str_contains($indexPhp, 'FixedAssetDisposalPostingService::post'),
    'index.php bucht Abgang über DisposalPostingService'
);

echo "AF8 Selftest OK\n";
exit(0);
