<?php
declare(strict_types=1);

/**
 * AF7: AfA-Vorschau → Ledger source=depreciation; closed year blockiert; eine AfA je Anlage+Jahr.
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

function assertAf7(bool $condition, string $message): void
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

assertAf7(
    str_contains(FixedAssetDepreciationPostingService::previewNotice(), 'Vorschau'),
    'Endnutzer-Hinweis AfA-Vorschau'
);
assertAf7(
    FixedAssetDepreciationPostingService::SOURCE === 'depreciation',
    'Ledger-source = depreciation'
);
assertAf7(ArticleFixedAssetHooks::postsDepreciation() === false, 'postsDepreciation bleibt false (Artikel allein)');

$assetId = FixedAssetService::create([
    'asset_number' => 'AN-AF7-001',
    'name' => 'Laptop AfA-Test',
    'acquisition_date' => '2026-04-01',
    'acquisition_cost_net' => 1200.00,
    'useful_life_years' => 3,
    'afa_method' => FixedAssetRepository::METHOD_LINEAR,
    'afa_preset' => '',
    'asset_account' => '0480',
    'expense_account' => '6000',
], 7);

$preview = FixedAssetDepreciationPostingService::previewAsset($assetId, 2026);
assertAf7(!empty($preview['can_post']), 'Vorschau: buchbar');
assertAf7(abs((float) $preview['amount'] - 300.00) < 0.001, 'Vorschau Betrag 9/12 von 400 = 300');
assertAf7(count($preview['lines']) === 2, 'Vorschau hat Soll/Haben-Zeilen');
assertAf7(
    (string) $preview['lines'][0]['side'] === 'debit'
    && (string) $preview['lines'][0]['account_number'] === '6000',
    'Soll = Aufwandskonto'
);
assertAf7(
    (string) $preview['lines'][1]['side'] === 'credit'
    && (string) $preview['lines'][1]['account_number'] === '0480',
    'Haben = Bestandskonto'
);

$yearPreview = FixedAssetDepreciationPostingService::previewYear(2026);
assertAf7(count($yearPreview) >= 1, 'Jahresvorschau enthält Anlage');

$posted = FixedAssetDepreciationPostingService::postAsset($assetId, 2026, 7);
assertAf7((int) $posted['manual_batch_id'] > 0, 'Batch-ID nach Buchen');
assertAf7(abs((float) $posted['amount'] - 300.00) < 0.001, 'Gebuchter Betrag = Vorschau');
assertAf7((string) $posted['posting_date'] === '2026-12-31', 'Buchungsdatum Jahresende');

$event = FixedAssetRepository::findEvent($assetId, FixedAssetRepository::EVENT_DEPRECIATION, 2026);
assertAf7($event !== null, 'Event depreciation gespeichert');
assertAf7((int) ($event['manual_batch_id'] ?? 0) === (int) $posted['manual_batch_id'], 'Event verweist auf Batch');

$asset = FixedAssetService::get($assetId);
assertAf7(
    abs((float) ($asset['accumulated_depreciation'] ?? 0) - 300.00) < 0.001,
    'Kumulierte AfA-Cache aktualisiert'
);

$postings = Database::pdo()->query(
    'SELECT source, side, account_number, amount FROM dg_ledger_postings ORDER BY id ASC'
)->fetchAll(PDO::FETCH_ASSOC);
assertAf7(count($postings) === 2, 'Zwei Ledger-Zeilen');
assertAf7((string) ($postings[0]['source'] ?? '') === 'depreciation', 'Posting source=depreciation');
assertAf7(
    abs((float) ($postings[0]['amount'] ?? 0) - 300.00) < 0.001
    && abs((float) ($postings[1]['amount'] ?? 0) - 300.00) < 0.001,
    'Ledger-Beträge stimmen'
);

$dupThrown = false;
try {
    FixedAssetDepreciationPostingService::postAsset($assetId, 2026, 7);
} catch (InvalidArgumentException $e) {
    $dupThrown = str_contains($e->getMessage(), 'bereits');
}
assertAf7($dupThrown, 'Idempotenz: zweite AfA gleiches Jahr blockiert');

$afterDup = Database::pdo()->query('SELECT COUNT(*) FROM dg_ledger_postings')->fetchColumn();
assertAf7((int) $afterDup === 2, 'Kein zweites Journal bei Doppelversuch');

FiscalYearService::$closedYears = [2027];
$closedPreview = FixedAssetDepreciationPostingService::previewAsset($assetId, 2027);
assertAf7(!empty($closedPreview['year_closed']), 'Vorschau markiert closed year');
assertAf7(empty($closedPreview['can_post']), 'Closed year: can_post=false');

$closedThrown = false;
try {
    FixedAssetDepreciationPostingService::postAsset($assetId, 2027, 7);
} catch (InvalidArgumentException $e) {
    $closedThrown = str_contains($e->getMessage(), 'abgeschlossen');
}
assertAf7($closedThrown, 'Closed year: Buchen wirft');

FiscalYearService::$closedYears = [];
$posted2027 = FixedAssetDepreciationPostingService::postAsset($assetId, 2027, 7);
assertAf7(abs((float) $posted2027['amount'] - 400.00) < 0.001, 'Folgejahr volle lineare AfA 400');

$listView = (string) file_get_contents(dirname(__DIR__) . '/views/modules/buchhaltung-anlagenbuch.php');
assertAf7(str_contains($listView, 'Abschreibung buchen'), 'UI hat Buchen-Button');
assertAf7(str_contains($listView, 'fixed_asset_afa_post'), 'UI POST-Feld AfA');
assertAf7(str_contains($listView, 'Abschreibung — Vorschau'), 'UI Vorschau-Abschnitt ohne Plan-Code');
assertAf7(!str_contains($listView, 'AF7'), 'Kein Plan-Code AF7 in Endnutzer-UI');

$indexPhp = (string) file_get_contents(dirname(__DIR__) . '/index.php');
assertAf7(
    str_contains($indexPhp, 'FixedAssetDepreciationPostingService::postAsset'),
    'index.php bucht über PostingService'
);

echo "AF7 Selftest OK\n";
exit(0);
