<?php
declare(strict_types=1);

/**
 * Guard: Stammdaten-Einheiten (Einstellungen → Lager → Einheiten).
 *
 * Usage: php bin/units-catalog-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertUnits(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$mig = DG_ROOT . '/database/migrations/173_units.sql';
assertUnits(is_readable($mig), 'Migration 173 vorhanden');
$migBody = (string) file_get_contents($mig);
assertUnits(str_contains($migBody, 'dg_units'), 'Migration: Tabelle dg_units');
assertUnits(str_contains($migBody, "'Stück'"), 'Migration: Seed Stück');
assertUnits(str_contains($migBody, "'Pauschale'"), 'Migration: Seed Pauschale');
assertUnits(str_contains($migBody, "'Manntag'"), 'Migration: Seed Manntag');

assertUnits(is_readable(DG_ROOT . '/src/Catalog/UnitCatalogRepository.php'), 'UnitCatalogRepository Datei');
assertUnits(class_exists('UnitCatalogRepository'), 'UnitCatalogRepository ladbar');

$seeds = UnitCatalogRepository::systemSeedRows();
assertUnits(count($seeds) >= 21, 'Mind. 21 System-Einheiten');
$byCode = [];
foreach ($seeds as $row) {
    $byCode[$row['code']] = $row;
}
assertUnits(isset($byCode['stk']) && (int) $byCode['stk']['is_locked'] === 1, 'Stück gesperrt');
assertUnits((int) $byCode['stk']['is_active'] === 1, 'Stück default aktiv');
assertUnits((int) $byCode['stunde']['is_active'] === 1, 'Stunde default aktiv');
assertUnits((int) $byCode['pauschale']['is_active'] === 1, 'Pauschale default aktiv');
assertUnits((int) $byCode['garnitur']['is_active'] === 0, 'Garnitur default inaktiv');
assertUnits((int) $byCode['einheit']['is_active'] === 0, 'Legacy Einheit default inaktiv');

$autoload = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
assertUnits(str_contains($autoload, 'UnitCatalogRepository.php'), 'Autoload UnitCatalog');

$registry = (string) file_get_contents(DG_ROOT . '/src/Settings/SettingsRegistry.php');
assertUnits(str_contains($registry, "'einheiten'"), 'SettingsRegistry Tab einheiten');
assertUnits(str_contains($registry, 'units_save_active'), 'SettingsRegistry POST-Erkennung');

$view = DG_ROOT . '/views/settings/tab-einheiten.php';
assertUnits(is_readable($view), 'View tab-einheiten');
$viewBody = (string) file_get_contents($view);
assertUnits(str_contains($viewBody, 'units_save_active'), 'UI Speichern Aktiv');
assertUnits(str_contains($viewBody, 'units_create'), 'UI Anlegen');
assertUnits(str_contains($viewBody, 'Eigene Einheit'), 'UI Endnutzer-Text');
assertUnits(!str_contains($viewBody, 'AP8') && !str_contains($viewBody, 'dg_units'), 'UI ohne interne Codes');

$einst = (string) file_get_contents(DG_ROOT . '/views/modules/einstellungen.php');
assertUnits(str_contains($einst, "template'] === 'einheiten'"), 'einstellungen.php Tab-Render');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertUnits(str_contains($index, 'units_save_active'), 'index.php POST Einheiten');
assertUnits(str_contains($index, 'UnitCatalogRepository::saveActiveFlags'), 'index.php saveActiveFlags');

$validator = (string) file_get_contents(DG_ROOT . '/src/Calendar/CalendarArticleValidator.php');
assertUnits(str_contains($validator, 'UnitCatalogRepository::labelsForSelect'), 'Validator units() aus Katalog');
assertUnits(str_contains($validator, 'UnitCatalogRepository::isKnownLabel'), 'Validator validateUnit Katalog');

$runner = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
assertUnits(str_contains($runner, '173_units.sql'), 'MigrationRunner 173');
assertUnits(str_contains($runner, 'hasUnitCatalogSeeds'), 'MigrationRunner Seed-Check');

$labels = CalendarArticleValidator::units();
assertUnits(in_array('Stück', $labels, true), 'units() enthält Stück (Fallback ok)');
assertUnits(CalendarArticleValidator::validateUnit('') === 'Stück', 'Leere Einheit → Stück');
$importedKg = CalendarArticleValidator::normalizeUnitForImport('kg');
assertUnits($importedKg === 'Kilogramm' || $importedKg === 'kg', 'Import-Alias kg');
$importedStk = CalendarArticleValidator::normalizeUnitForImport('Stck');
assertUnits($importedStk === 'Stück', 'Import-Alias Stck → Stück');

echo "\nAlle Einheiten-Checks OK.\n";
exit(0);
