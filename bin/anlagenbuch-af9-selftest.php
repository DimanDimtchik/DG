<?php
declare(strict_types=1);

/**
 * AF9: FiscalCloseService-Checkliste AfA + Deep-Link Anlagenbuch; closeYear ohne Auto-AfA.
 */

final class Database
{
    public static bool $configured = true;

    public static function isConfigured(): bool
    {
        return self::$configured;
    }

    public static function pdo(): PDO
    {
        throw new RuntimeException('PDO nicht nötig für AF9-Checklistenpunkt.');
    }
}

final class MigrationRunner
{
    public static function runPending(): void
    {
    }
}

final class FixedAssetRepository
{
    public static bool $tablesReady = true;

    /** @var list<array<string, mixed>> */
    public static array $assets = [];

    public static function ensureReady(): void
    {
    }

    public static function tablesReady(): bool
    {
        return self::$tablesReady;
    }

    /**
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>>
     */
    public static function list(array $filters = []): array
    {
        return self::$assets;
    }
}

final class FixedAssetDepreciationPostingService
{
    /** @var list<array<string, mixed>> */
    public static array $preview = [];

    public static ?Throwable $throwOnPreview = null;

    /**
     * @return list<array<string, mixed>>
     */
    public static function previewYear(int $fiscalYear): array
    {
        if (self::$throwOnPreview !== null) {
            throw self::$throwOnPreview;
        }

        return self::$preview;
    }
}

require dirname(__DIR__) . '/src/Accounting/FiscalCloseService.php';

function assertAf9(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

/**
 * @return array{id: string, label: string, status: string, detail: string, href: string}
 */
function invokeAfaChecklistItem(int $year): array
{
    $ref = new ReflectionMethod(FiscalCloseService::class, 'itemFixedAssetDepreciation');
    /** @var array{id: string, label: string, status: string, detail: string, href: string} $item */
    $item = $ref->invoke(null, $year);

    return $item;
}

$year = 2025;
$expectedHref = '/app?page=buchhaltung-anlagenbuch&year=' . $year . '&afa_year=' . $year;

FixedAssetRepository::$tablesReady = false;
FixedAssetRepository::$assets = [];
FixedAssetDepreciationPostingService::$preview = [];
FixedAssetDepreciationPostingService::$throwOnPreview = null;
$item = invokeAfaChecklistItem($year);
assertAf9($item['id'] === 'fixed_asset_afa', 'Checklisten-ID fixed_asset_afa');
assertAf9($item['label'] === 'AfA prüfen/freigeben', 'Label ohne Plan-Code');
assertAf9($item['href'] === $expectedHref, 'Deep-Link Jahr + afa_year');
assertAf9($item['status'] === 'ok', 'Ohne Tabellen: ok');
assertAf9(!str_contains($item['detail'], 'AF9'), 'Kein Plan-Code im Detail');

FixedAssetRepository::$tablesReady = true;
FixedAssetRepository::$assets = [];
$item = invokeAfaChecklistItem($year);
assertAf9($item['status'] === 'ok', 'Ohne Anlagenkarten: ok');
assertAf9($item['href'] === $expectedHref, 'Deep-Link bleibt bei leerer Liste');

FixedAssetRepository::$assets = [['id' => 1]];
FixedAssetDepreciationPostingService::$preview = [
    ['can_post' => true, 'already_posted' => false],
    ['can_post' => false, 'already_posted' => true],
];
$item = invokeAfaChecklistItem($year);
assertAf9($item['status'] === 'warn', 'Offene AfA: warn (blockiert Abschluss nicht)');
assertAf9(str_contains($item['detail'], '1 Anlage'), 'Detail nennt offene Anzahl');
assertAf9(str_contains($item['detail'], 'nicht automatisch'), 'Hinweis: kein Auto-AfA beim Abschluss');
assertAf9($item['href'] === $expectedHref, 'Deep-Link bei offener AfA');

FixedAssetDepreciationPostingService::$preview = [
    ['can_post' => false, 'already_posted' => true],
    ['can_post' => false, 'already_posted' => true],
];
$item = invokeAfaChecklistItem($year);
assertAf9($item['status'] === 'ok', 'Alles freigegeben: ok');
assertAf9(str_contains($item['detail'], (string) $year), 'Detail nennt Jahr');

FixedAssetDepreciationPostingService::$preview = [];
$item = invokeAfaChecklistItem($year);
assertAf9($item['status'] === 'ok', 'Keine offenen Beträge: ok');

FixedAssetDepreciationPostingService::$throwOnPreview = new RuntimeException('preview fail');
$item = invokeAfaChecklistItem($year);
assertAf9($item['status'] === 'warn', 'Preview-Fehler: warn mit Link');
assertAf9($item['href'] === $expectedHref, 'Deep-Link bei Preview-Fehler');
FixedAssetDepreciationPostingService::$throwOnPreview = null;

$closeSrc = (string) file_get_contents(dirname(__DIR__) . '/src/Accounting/FiscalYearService.php');
assertAf9(
    str_contains($closeSrc, 'function closeYear'),
    'FiscalYearService::closeYear vorhanden'
);
assertAf9(
    !str_contains($closeSrc, 'FixedAssetDepreciationPostingService'),
    'closeYear ohne Auto-AfA (kein FixedAssetDepreciationPostingService)'
);
assertAf9(
    !str_contains($closeSrc, 'FixedAssetDisposalPostingService'),
    'closeYear ohne Auto-Abgang'
);

$fiscalCloseSrc = (string) file_get_contents(dirname(__DIR__) . '/src/Accounting/FiscalCloseService.php');
assertAf9(
    str_contains($fiscalCloseSrc, 'itemFixedAssetDepreciation'),
    'FiscalCloseService enthält AfA-Checklistenpunkt'
);
assertAf9(
    str_contains($fiscalCloseSrc, 'buchhaltung-anlagenbuch'),
    'Checkliste verlinkt Anlagenbuch-Seite'
);
assertAf9(
    !str_contains($fiscalCloseSrc, 'AF9'),
    'Kein Plan-Code AF9 in FiscalCloseService'
);

$jaView = (string) file_get_contents(dirname(__DIR__) . '/views/modules/buchhaltung-jahresabschluss.php');
assertAf9(str_contains($jaView, 'href'), 'Jahresabschluss-UI rendert Checklisten-Links');
assertAf9(!str_contains($jaView, 'AF9'), 'Kein Plan-Code AF9 in Jahresabschluss-UI');

echo "AF9 Selftest OK\n";
exit(0);
