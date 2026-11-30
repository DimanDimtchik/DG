<?php
declare(strict_types=1);

/**
 * AP7 Guard: GoBD-Historie Merkmal- und Rollenänderungen.
 *
 * Usage: php bin/article-properties-ap7-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertAp7(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$mig = DG_ROOT . '/database/migrations/166_article_property_history.sql';
assertAp7(is_readable($mig), 'Migration 166 vorhanden');
$migBody = (string) file_get_contents($mig);
assertAp7(str_contains($migBody, 'dg_article_property_history'), 'Migration: Tabelle');
assertAp7(str_contains($migBody, 'change_kind'), 'Migration: change_kind');
assertAp7(str_contains($migBody, 'old_value'), 'Migration: old_value');
assertAp7(str_contains($migBody, 'new_value'), 'Migration: new_value');
assertAp7(str_contains($migBody, 'changed_by'), 'Migration: changed_by');

$histFile = DG_ROOT . '/src/Catalog/ArticlePropertyHistoryRepository.php';
assertAp7(is_readable($histFile), 'ArticlePropertyHistoryRepository vorhanden');
$histBody = (string) file_get_contents($histFile);
foreach ([
    'KIND_PROPERTY',
    'KIND_ROLE',
    'function recordPropertyChange',
    'function recordRoleChanges',
    'function listForArticle',
    'function auditorHint',
    'track_stock',
    'is_fixed_asset',
] as $needle) {
    assertAp7(str_contains($histBody, $needle), "History-Repo: {$needle}");
}

$autoload = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
assertAp7(str_contains($autoload, 'ArticlePropertyHistoryRepository.php'), 'Autoload History');

$propBody = (string) file_get_contents(DG_ROOT . '/src/Catalog/ArticlePropertyRepository.php');
assertAp7(str_contains($propBody, 'ArticlePropertyHistoryRepository::recordPropertyChange'), 'setValue protokolliert');
assertAp7(str_contains($propBody, 'rawValueForArticleProperty'), 'Rohwert-Lesen für Diff');

$calBody = (string) file_get_contents(DG_ROOT . '/src/Calendar/CalendarArticleRepository.php');
assertAp7(str_contains($calBody, 'ArticlePropertyHistoryRepository::recordRoleChanges'), 'Rollen-Protokoll im Save');

$runnerBody = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
assertAp7(str_contains($runnerBody, '166_article_property_history.sql'), 'MigrationRunner kennt 166');

$plan = (string) file_get_contents(DG_ROOT . '/docs/ARTIKEL-EIGENSCHAFTEN-PLAN.md');
assertAp7(str_contains($plan, '**AP7**'), 'Plan erwähnt AP7');
assertAp7(str_contains($plan, 'Prüfer'), 'Plan hat Prüfer-Hinweis');

$hint = ArticlePropertyHistoryRepository::auditorHint();
assertAp7($hint !== '', 'auditorHint nicht leer');
assertAp7(str_contains($hint, 'dg_article_property_history'), 'auditorHint nennt Tabelle');
assertAp7(str_contains($hint, 'dg_stock_movements'), 'auditorHint grenzt Bestand ab');

assertAp7(ArticlePropertyHistoryRepository::canonicalize(null) === null, 'canonicalize null');
assertAp7(ArticlePropertyHistoryRepository::canonicalize(true) === '1', 'canonicalize bool');
assertAp7(ArticlePropertyHistoryRepository::canonicalize(['b', 'a']) === '["a","b"]', 'canonicalize multi sortiert');
assertAp7(
    ArticlePropertyHistoryRepository::canonicalize('1,50')
        === ArticlePropertyHistoryRepository::canonicalize(1.5),
    'canonicalize Dezimal Komma/Punkt'
);

if (!Database::isConfigured()) {
    echo "SKIP: Live-AP7-Check (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP7 Selftest OK (statisch)\n";
    exit(0);
}

MigrationRunner::runPending();
assertAp7(ArticlePropertyHistoryRepository::tableReady(), 'Historie-Tabelle bereit');
assertAp7(ArticlePropertyRepository::tablesReady(), 'Property-Tabellen bereit');

$pdo = Database::pdo();
$articleId = 0;
$groupId = 0;
$propertyId = 0;
$createdGroup = false;
$createdProp = false;
$restoreGroupActive = null;

try {
    // Testgruppe / Merkmal (oder vorhandene Seed-Gruppe nutzen)
    $group = ArticlePropertyRepository::findGroupByCode('allgemein');
    if ($group === null) {
        $groupId = ArticlePropertyRepository::saveGroup([
            'code' => 'ap7_guard_' . substr(bin2hex(random_bytes(2)), 0, 4),
            'label' => 'AP7 Guard Gruppe',
            'is_system' => 0,
        ]);
        $createdGroup = true;
    } else {
        $groupId = (int) $group['id'];
        $restoreGroupActive = !empty($group['instance_active']);
    }
    assertAp7($groupId > 0, 'Gruppe für Merkmal-Test');

    ArticlePropertyRepository::setGroupActive($groupId, true);

    $propCode = 'ap7_guard_mat_' . substr(bin2hex(random_bytes(2)), 0, 4);
    $propertyId = ArticlePropertyRepository::saveProperty([
        'group_id' => $groupId,
        'code' => $propCode,
        'label' => 'AP7 Guard Material',
        'data_type' => ArticlePropertyRepository::TYPE_TEXT,
    ]);
    $createdProp = true;
    assertAp7($propertyId > 0, 'Test-Merkmal angelegt');

    $num = 'AP7-GUARD-' . substr(bin2hex(random_bytes(3)), 0, 6);
    $articleId = CalendarArticleRepository::save([
        'catalog_kind' => 'product',
        'article_number' => $num,
        'title' => 'AP7 Guard Artikel',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 0,
        'is_fixed_asset' => 0,
        'property_values_present' => '1',
        'property_values' => [
            $propertyId => 'Holz',
        ],
    ]);
    assertAp7($articleId > 0, 'Artikel mit Merkmal gespeichert');

    $hist = ArticlePropertyHistoryRepository::listForArticle($articleId, 20);
    $propEntries = array_values(array_filter(
        $hist,
        static fn (array $r): bool => ($r['change_kind'] ?? '') === ArticlePropertyHistoryRepository::KIND_PROPERTY
            && ($r['field_key'] ?? '') === $propCode
    ));
    assertAp7($propEntries !== [], 'Merkmal-Historie geschrieben');
    assertAp7(($propEntries[0]['old_value'] ?? 'x') === null, 'Erstes Merkmal: alt leer');
    assertAp7(($propEntries[0]['new_value'] ?? '') === 'Holz', 'Erstes Merkmal: neu Holz');

    // Unveränderte Speicherung erzeugt keinen weiteren Property-Eintrag
    $countBefore = count($propEntries);
    ArticlePropertyRepository::setValue($articleId, $propertyId, 'Holz');
    $hist2 = ArticlePropertyHistoryRepository::listForArticle($articleId, 20);
    $propEntries2 = array_values(array_filter(
        $hist2,
        static fn (array $r): bool => ($r['change_kind'] ?? '') === ArticlePropertyHistoryRepository::KIND_PROPERTY
            && ($r['field_key'] ?? '') === $propCode
    ));
    assertAp7(count($propEntries2) === $countBefore, 'Identischer Wert ohne neuen History-Eintrag');

    ArticlePropertyRepository::setValue($articleId, $propertyId, 'Stahl');
    $hist3 = ArticlePropertyHistoryRepository::listForArticle($articleId, 20);
    $latestProp = null;
    foreach ($hist3 as $row) {
        if (($row['change_kind'] ?? '') === ArticlePropertyHistoryRepository::KIND_PROPERTY
            && ($row['field_key'] ?? '') === $propCode) {
            $latestProp = $row;
            break;
        }
    }
    assertAp7($latestProp !== null, 'Änderungs-Eintrag Holz→Stahl');
    assertAp7(($latestProp['old_value'] ?? '') === 'Holz', 'alt = Holz');
    assertAp7(($latestProp['new_value'] ?? '') === 'Stahl', 'neu = Stahl');

    // Rollenänderung: Anlagevermögen an
    CalendarArticleRepository::save([
        'article_id' => $articleId,
        'catalog_kind' => 'product',
        'article_number' => $num,
        'title' => 'AP7 Guard Artikel',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 0,
        'is_fixed_asset' => 1,
        'fixed_asset_afa_preset' => 'pkw',
        'fixed_asset_useful_life_years' => 6,
        'property_values_present' => '1',
        'property_values' => [
            $propertyId => 'Stahl',
        ],
    ]);
    $histRole = ArticlePropertyHistoryRepository::listForArticle($articleId, 50);
    $roleFixed = array_values(array_filter(
        $histRole,
        static fn (array $r): bool => ($r['change_kind'] ?? '') === ArticlePropertyHistoryRepository::KIND_ROLE
            && ($r['field_key'] ?? '') === 'is_fixed_asset'
            && ($r['new_value'] ?? '') === '1'
    ));
    assertAp7($roleFixed !== [], 'Rollen-Historie is_fixed_asset');
    $rolePreset = array_values(array_filter(
        $histRole,
        static fn (array $r): bool => ($r['change_kind'] ?? '') === ArticlePropertyHistoryRepository::KIND_ROLE
            && ($r['field_key'] ?? '') === 'fixed_asset_afa_preset'
            && ($r['new_value'] ?? '') === 'pkw'
    ));
    assertAp7($rolePreset !== [], 'Rollen-Historie AfA-Preset');
} finally {
    if ($articleId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_article_property_history WHERE article_id = :aid')
                ->execute(['aid' => $articleId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_article_property_values WHERE article_id = :aid')
                ->execute(['aid' => $articleId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
    }
    if ($createdProp && $propertyId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_article_property_values WHERE property_id = :pid')
                ->execute(['pid' => $propertyId]);
            $pdo->prepare('DELETE FROM dg_article_property_history WHERE property_id = :pid')
                ->execute(['pid' => $propertyId]);
            $pdo->prepare('DELETE FROM dg_article_properties WHERE id = :id')->execute(['id' => $propertyId]);
        } catch (Throwable) {
        }
    }
    if ($createdGroup && $groupId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_instance_property_groups WHERE group_id = :gid')
                ->execute(['gid' => $groupId]);
            $pdo->prepare('DELETE FROM dg_article_properties WHERE group_id = :gid')
                ->execute(['gid' => $groupId]);
            $pdo->prepare('DELETE FROM dg_article_property_groups WHERE id = :id')->execute(['id' => $groupId]);
        } catch (Throwable) {
        }
    } elseif ($groupId > 0 && $restoreGroupActive !== null) {
        try {
            ArticlePropertyRepository::setGroupActive($groupId, $restoreGroupActive);
        } catch (Throwable) {
        }
    }
}

echo "AP7 Selftest OK\n";
exit(0);
