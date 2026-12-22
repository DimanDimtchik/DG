<?php
declare(strict_types=1);

/**
 * MAA3d — Mitarbeiter-App hakt die Abnahme ab, hängt ein Foto an,
 * schreibt eine Bemerkung und setzt den nächsten Stand.
 * Gesperrter Wechsel zeigt den Grund. Kein Inventar, keine Beträge.
 *
 * Usage: php bin/mitarbeiter-app-maa3d-selftest.php
 */

function assertMaa3d(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

$root = dirname(__DIR__);
$plan = (string) file_get_contents($root . '/docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md');
$jobsPath = $root . '/apps/mitarbeiter/lib/jobs_tab.dart';
$testPath = $root . '/apps/mitarbeiter/test/jobs_tab_test.dart';
$api = (string) file_get_contents($root . '/src/Mobile/MobileStaffApi.php');
$manifest = (string) file_get_contents($root . '/apps/mitarbeiter/android/app/src/main/AndroidManifest.xml');

assertMaa3d(is_file($jobsPath), 'Akte der Mitarbeiter-App ist vorhanden');
assertMaa3d(is_file($testPath), 'Flutter-Test für die Ausführung ist vorhanden');
assertMaa3d(preg_match('/\|\s*MAA3d\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA3d ab');
assertMaa3d(preg_match('/\|\s*MAA5c\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt das Inventar in der App ab');

$jobs = (string) file_get_contents($jobsPath);
assertMaa3d(str_contains($jobs, '/acceptance/fulfill'), 'Akte erfüllt ein Abnahmekriterium');
assertMaa3d(str_contains($jobs, 'Checkbox'), 'Abnahme lässt sich abhaken');
assertMaa3d(str_contains($jobs, '/acceptance/photo'), 'Akte hängt ein Foto an');
assertMaa3d(str_contains($jobs, 'acceptance_photo'), 'Foto nutzt dasselbe Feld wie die CRM-Abnahme');
$deCatalog = (string) file_get_contents($root . '/apps/mitarbeiter/assets/locales/de.json');
assertMaa3d(str_contains($jobs, "appText(ctx, 'jobs.camera')") && str_contains($jobs, "appText(ctx, 'jobs.gallery')") && str_contains($deCatalog, '"jobs.camera": "Kamera"') && str_contains($deCatalog, '"jobs.gallery": "Galerie"'), 'Foto kommt aus Kamera oder Galerie');
assertMaa3d(str_contains($jobs, '/notes'), 'Akte schreibt eine Bemerkung');
assertMaa3d(str_contains($jobs, '/status'), 'Akte setzt den nächsten Stand');
assertMaa3d(str_contains($jobs, 'next_statuses'), 'Akte liest die erlaubten Folgestände');
assertMaa3d(str_contains($jobs, 'status_change_block_reason'), 'gesperrter Wechsel zeigt den Grund');
assertMaa3d(str_contains($jobs, 'await _load()'), 'Erfolg lädt die Akte neu');
assertMaa3d(!str_contains($jobs, 'Abschließen') && !str_contains($jobs, 'Abbrechen'), 'Abschluss und Abbruch fehlen');
assertMaa3d(!preg_match('/\b(amount|price|margin|labor_rate|unit_price|EUR|€)\b/u', $jobs), 'App-Maske nennt keine Beträge');
assertMaa3d(str_contains($jobs, 'location_hint'), 'Akte zeigt den Fundhinweis');
assertMaa3d(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $jobs), 'App ohne Tenant-Hardcode');
assertMaa3d(!preg_match('/\bMAA[0-9]/', $jobs), 'Endnutzertext ohne Plan-Code');

assertMaa3d(str_contains($api, 'staffNextStatuses'), 'Staff-API liefert die Folgestände ohne Abschluss');
assertMaa3d(str_contains($api, 'isCloseOrCancelStatus'), 'Folgestände lassen Abschluss und Abbruch weg');
assertMaa3d(str_contains($api, 'acceptanceBlockMessage'), 'Akte nennt den Sperrgrund');

assertMaa3d(!str_contains($manifest, 'ACCESS_FINE_LOCATION'), 'kein Standort');

$test = (string) file_get_contents($testPath);
assertMaa3d(str_contains($test, 'Gesperrter Standwechsel zeigt den Grund'), 'Test prüft den Sperrgrund');
assertMaa3d(str_contains($test, 'Erfüllung braucht mindestens ein Foto.'), 'Test prüft die Abnahme ohne Foto');
assertMaa3d(str_contains($test, 'acceptance_photo'), 'Test hängt ein Foto an');
assertMaa3d(str_contains($test, 'Bemerkung speichern'), 'Test schreibt eine Bemerkung');
assertMaa3d(str_contains($test, 'Stand setzen'), 'Test setzt den Stand');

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
    assertMaa3d($rc === 0, 'flutter test in der Mitarbeiter-App');
} else {
    fwrite(STDERR, "FEHLER: flutter SDK fehlt — MAA3d verlangt flutter test.\n");
    exit(1);
}

echo "MAA3d Selftest bestanden.\n";
