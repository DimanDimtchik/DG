<?php
declare(strict_types=1);

/**
 * AF4: optionale Artikel-Verknüpfung + Prefill aus AP6 — ohne Ledger.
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
require dirname(__DIR__) . '/src/Calendar/CalendarArticleCatalog.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/AfaCatalog.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/ArticleFixedAssetHooks.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/FixedAssetRepository.php';
require dirname(__DIR__) . '/src/Accounting/Acquisition/FixedAssetService.php';

function assertAf4(bool $condition, string $message): void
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
    'CREATE TABLE dg_calendar_articles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT NOT NULL DEFAULT \'\',
        article_number TEXT NOT NULL DEFAULT \'\',
        catalog_kind TEXT NOT NULL DEFAULT \'product\',
        is_active INTEGER NOT NULL DEFAULT 1,
        is_fixed_asset INTEGER NOT NULL DEFAULT 0,
        fixed_asset_afa_preset TEXT NOT NULL DEFAULT \'\',
        fixed_asset_useful_life_years INTEGER NULL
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
    'INSERT INTO dg_calendar_articles
        (title, article_number, catalog_kind, is_active, is_fixed_asset, fixed_asset_afa_preset, fixed_asset_useful_life_years)
     VALUES (:title, :num, :kind, 1, :fixed, :preset, :years)'
);
$ins->execute([
    'title' => 'Firmenwagen Golf',
    'num' => 'FA-PKW-01',
    'kind' => CalendarArticleCatalog::KIND_PRODUCT,
    'fixed' => 1,
    'preset' => 'pkw',
    'years' => 6,
]);
$pkwId = (int) Database::pdo()->lastInsertId();

$ins->execute([
    'title' => 'Notebook Buchhaltung',
    'num' => 'FA-IT-01',
    'kind' => CalendarArticleCatalog::KIND_PRODUCT,
    'fixed' => 1,
    'preset' => 'laptop',
    'years' => null,
]);
$laptopId = (int) Database::pdo()->lastInsertId();

$ins->execute([
    'title' => 'Bürostuhl ohne Anlage-Flag',
    'num' => 'ART-STUHL',
    'kind' => CalendarArticleCatalog::KIND_PRODUCT,
    'fixed' => 0,
    'preset' => '',
    'years' => null,
]);
$stuhlId = (int) Database::pdo()->lastInsertId();

$ins->execute([
    'title' => 'Beratungspaket',
    'num' => 'LEI-01',
    'kind' => CalendarArticleCatalog::KIND_SERVICE,
    'fixed' => 0,
    'preset' => '',
    'years' => null,
]);

assertAf4(ArticleFixedAssetHooks::postsDepreciation() === false, 'postsDepreciation bleibt false');
assertAf4(str_contains(FixedAssetService::articleLinkNotice(), 'keine Abschreibung'), 'Endnutzer-Hinweis ohne Buchung');

$linked = FixedAssetService::findArticleForLink($pkwId);
assertAf4($linked !== null && ($linked['article_number'] ?? '') === 'FA-PKW-01', 'Artikel für Link laden');
assertAf4(!empty($linked['is_fixed_asset']), 'Anlagevermögen-Flag erkannt');

$prefillPkw = FixedAssetService::prefillFromArticleId($pkwId);
assertAf4(($prefillPkw['afa_preset'] ?? '') === 'pkw', 'Prefill Preset pkw');
assertAf4((int) ($prefillPkw['useful_life_years'] ?? 0) === 6, 'Prefill Nutzungsdauer 6');
assertAf4(($prefillPkw['afa_method'] ?? '') === FixedAssetRepository::METHOD_LINEAR, 'Prefill Methode linear (Pkw)');
assertAf4(($prefillPkw['posts_depreciation'] ?? true) === false, 'Prefill ohne Buchungsflag');
assertAf4(str_contains((string) ($prefillPkw['hint'] ?? ''), 'keine Abschreibung'), 'Prefill-Hinweis');

$prefillIt = FixedAssetService::prefillFromArticleId($laptopId);
assertAf4(($prefillIt['afa_preset'] ?? '') === 'laptop', 'Prefill Preset laptop');
assertAf4((int) ($prefillIt['useful_life_years'] ?? 0) === 1, 'Prefill ND aus Preset (1 J.)');
assertAf4(($prefillIt['afa_method'] ?? '') === FixedAssetRepository::METHOD_IT_IMMEDIATE, 'Prefill IT Sofort');

$hits = FixedAssetService::searchArticlesForLink('Notebook', 10);
assertAf4(count($hits) === 1 && (int) $hits[0]['id'] === $laptopId, 'Suche findet Notebook');

$hitsEmpty = FixedAssetService::searchArticlesForLink('', 10);
$hitIds = array_map(static fn (array $r): int => (int) $r['id'], $hitsEmpty);
assertAf4(in_array($pkwId, $hitIds, true) && in_array($stuhlId, $hitIds, true), 'Leere Suche listet Produkte');
assertAf4(!in_array((int) Database::pdo()->query('SELECT id FROM dg_calendar_articles WHERE catalog_kind = \'service\' LIMIT 1')->fetchColumn(), $hitIds, true), 'Leistungen nicht in Artikelsuche');

$assetId = FixedAssetService::create([
    'asset_number' => 'AN-AF4-001',
    'name' => 'Firmenwagen Golf',
    'acquisition_date' => '2026-01-15',
    'acquisition_cost_net' => 18500,
    'useful_life_years' => 6,
    'afa_method' => FixedAssetRepository::METHOD_LINEAR,
    'afa_preset' => 'pkw',
    'asset_account' => '0320',
    'expense_account' => '6000',
    'article_id' => $pkwId,
], 3);
$got = FixedAssetService::get($assetId);
assertAf4((int) ($got['article_id'] ?? 0) === $pkwId, 'article_id gespeichert');

FixedAssetService::update($assetId, [
    'asset_number' => 'AN-AF4-001',
    'name' => 'Firmenwagen Golf',
    'acquisition_date' => '2026-01-15',
    'acquisition_cost_net' => 18500,
    'useful_life_years' => 6,
    'afa_method' => FixedAssetRepository::METHOD_LINEAR,
    'afa_preset' => 'pkw',
    'asset_account' => '0320',
    'expense_account' => '6000',
    'article_id' => '',
]);
$cleared = FixedAssetService::get($assetId);
assertAf4(($cleared['article_id'] ?? null) === null, 'Artikel-Verknüpfung entfernbar');

$failed = false;
try {
    FixedAssetService::create([
        'asset_number' => 'AN-AF4-BAD',
        'name' => 'Ohne Artikel',
        'acquisition_date' => '2026-02-01',
        'acquisition_cost_net' => 100,
        'useful_life_years' => 5,
        'afa_method' => 'linear',
        'asset_account' => '0320',
        'expense_account' => '6000',
        'article_id' => 999999,
    ]);
} catch (InvalidArgumentException $e) {
    $failed = str_contains($e->getMessage(), 'Artikel');
}
assertAf4($failed, 'Unbekannte article_id abgelehnt');

$stuhlPrefill = FixedAssetService::prefillFromArticleId($stuhlId);
assertAf4(($stuhlPrefill['afa_preset'] ?? 'x') === '', 'Ohne Anlage-Flag kein Preset-Prefill');
assertAf4(($stuhlPrefill['name'] ?? '') === 'Bürostuhl ohne Anlage-Flag', 'Name trotzdem aus Artikel');

assertAf4(
    !method_exists(FixedAssetService::class, 'postDepreciation')
    && ArticleFixedAssetHooks::postsDepreciation() === false,
    'Kein Ledger-/AfA-Buchungspfad in AF4'
);

$formView = (string) file_get_contents(dirname(__DIR__) . '/views/modules/buchhaltung-anlagenbuch-form.php');
assertAf4(str_contains($formView, 'article_id'), 'Formular enthält article_id');
assertAf4(str_contains($formView, 'articleLinkNotice') || str_contains($formView, 'keine Abschreibung'), 'Formular-Hinweis Artikel');
assertAf4(!str_contains($formView, 'AF4'), 'Keine Plan-Codes in UI');

echo "Fertig.\n";
