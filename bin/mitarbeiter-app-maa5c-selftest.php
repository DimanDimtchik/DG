<?php
declare(strict_types=1);

/**
 * MAA5c — Mitarbeiter-App zeigt eigenes Inventar, den Fundhinweis am Auftrag
 * und meldet den Ort. Texte noch Deutsch. Keine Beträge.
 *
 * Usage: php bin/mitarbeiter-app-maa5c-selftest.php
 */

function assertMaa5c(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

$root = dirname(__DIR__);
$plan = (string) file_get_contents($root . '/docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md');
$shell = (string) file_get_contents($root . '/apps/mitarbeiter/lib/shell_page.dart');
$inventoryPath = $root . '/apps/mitarbeiter/lib/inventory_tab.dart';
$jobsPath = $root . '/apps/mitarbeiter/lib/jobs_tab.dart';
$testPath = $root . '/apps/mitarbeiter/test/inventory_tab_test.dart';
$api = (string) file_get_contents($root . '/src/Mobile/MobileStaffApi.php');

assertMaa5c(is_file($inventoryPath), 'Inventarbereich der Mitarbeiter-App ist vorhanden');
assertMaa5c(is_file($testPath), 'Flutter-Test für das Inventar ist vorhanden');
assertMaa5c(preg_match('/\|\s*MAA5c\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA5c ab');
assertMaa5c(preg_match('/\|\s*MAA6a\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt die Sprachwahl ab');

assertMaa5c(str_contains($shell, "import 'inventory_tab.dart'"), 'Shell bindet den Inventarbereich ein');
assertMaa5c(str_contains($shell, 'InventoryTab('), 'Shell zeigt das Inventar');
assertMaa5c(str_contains($shell, "appText(context, 'nav.inventory')"), 'Shell nennt den Bereich Inventar');

$inventory = (string) file_get_contents($inventoryPath);
$deCatalog = (string) file_get_contents($root . '/apps/mitarbeiter/assets/locales/de.json');
assertMaa5c(str_contains($inventory, "/api/mobile/staff/inventory'"), 'Inventar liest die eigene Liste');
assertMaa5c(str_contains($inventory, '/location'), 'Inventar meldet den Ort');
assertMaa5c(str_contains($inventory, 'location_hint'), 'Inventar zeigt den Fundhinweis');
assertMaa5c(str_contains($inventory, "appText(context, 'inventory.taken')") && str_contains($deCatalog, 'Mitgenommen'), 'Ort melden bietet mitgenommen');
assertMaa5c(str_contains($inventory, "appText(context, 'inventory.left_vehicle')") && str_contains($deCatalog, 'Im Fahrzeug belassen'), 'Ort melden bietet das Fahrzeug');
assertMaa5c(str_contains($inventory, "appText(context, 'inventory.return_place')") && str_contains($deCatalog, 'An den Lagerplatz zurück'), 'Ort melden bietet den Lagerplatz');
assertMaa5c(str_contains($inventory, 'stock_place_id'), 'Lagermeldung nennt den Lagerplatz');
assertMaa5c(str_contains($inventory, 'location_vehicle_id'), 'Fahrzeugmeldung nennt das Fahrzeug');
assertMaa5c(str_contains($inventory, "appText(context, 'inventory.none')") && str_contains($deCatalog, 'Dir ist kein Inventar zugewiesen.'), 'Leere Liste hat einen kurzen Satz');
assertMaa5c(str_contains($inventory, "appText(context, 'inventory.location_unknown')") && str_contains($deCatalog, 'Ort noch nicht erfasst.'), 'fehlender Ort hat den Hinweis');
assertMaa5c(str_contains($inventory, 'formatDeDate'), 'Beginn erscheint als TT.MM.JJJJ');
assertMaa5c(!preg_match('/\b(amount|price|margin|labor_rate|unit_price|EUR|€)\b/u', $inventory), 'Inventarmaske nennt keine Beträge');
assertMaa5c(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $inventory), 'Inventar ohne Tenant-Hardcode');
assertMaa5c(!preg_match('/\bMAA[0-9]/', $inventory), 'Endnutzertext ohne Plan-Code');

$jobs = (string) file_get_contents($jobsPath);
assertMaa5c(str_contains($jobs, 'location_hint'), 'Akte zeigt den Fundhinweis');
assertMaa5c(str_contains($jobs, "appText(context, 'jobs.no_equipment')") && str_contains($deCatalog, 'Am Auftrag ist noch kein Gerät zugeordnet.'), 'fehlende Zuordnung hat den Hinweis');
assertMaa5c(str_contains($jobs, "appText(context, 'inventory.report')") && str_contains($deCatalog, 'Ort melden'), 'Akte meldet den Ort des Mittels');
assertMaa5c(str_contains($jobs, 'team_asset_id'), 'Akte kennt das Mittel für die Meldung');
assertMaa5c(!preg_match('/\b(amount|price|margin|labor_rate|unit_price|EUR|€)\b/u', $jobs), 'Akte nennt keine Beträge');
assertMaa5c(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $jobs), 'Akte ohne Tenant-Hardcode');
assertMaa5c(!preg_match('/\bMAA[0-9]/', $jobs), 'Akte ohne Plan-Code');

assertMaa5c(str_contains($api, "'places'"), 'Inventarliste liefert die Lagerplätze');
assertMaa5c(str_contains($api, "'vehicles'"), 'Inventarliste liefert die Fahrzeuge');
assertMaa5c(str_contains($api, "'team_asset_id'"), 'Akte liefert die Inventarkennung des Mittels');
assertMaa5c(str_contains($api, 'equipment_enabled'), 'Akte sagt, ob Einsatzmittel an sind');

$test = (string) file_get_contents($testPath);
assertMaa5c(str_contains($test, 'Dir ist kein Inventar zugewiesen.'), 'Test prüft die leere Liste');
assertMaa5c(str_contains($test, 'Das benötigte Gerät liegt im Fahrzeug B-DG 40.'), 'Test prüft den Fahrzeughinweis');
assertMaa5c(str_contains($test, 'Das benötigte Gerät liegt in Lager Hauptlager, Regal R2, Platz P4.'), 'Test prüft den Lagerhinweis');
assertMaa5c(str_contains($test, 'Ort speichern'), 'Test meldet den Ort');

$flutter = trim((string) shell_exec('command -v flutter 2>/dev/null || true'));
if ($flutter === '' && is_file(getenv('HOME') . '/sdk/flutter/bin/flutter')) {
    $flutter = getenv('HOME') . '/sdk/flutter/bin/flutter';
}
if ($flutter !== '') {
    $app = $root . '/apps/mitarbeiter';
    $cmd = 'export PATH=' . escapeshellarg(dirname($flutter) . ':' . getenv('PATH'))
        . '; cd ' . escapeshellarg($app)
        . ' && flutter pub get && flutter test';
    passthru($cmd, $rc);
    assertMaa5c($rc === 0, 'flutter test in der Mitarbeiter-App');
} else {
    fwrite(STDERR, "FEHLER: flutter SDK fehlt — MAA5c verlangt flutter test.\n");
    exit(1);
}

echo "MAA5c Selftest bestanden.\n";
