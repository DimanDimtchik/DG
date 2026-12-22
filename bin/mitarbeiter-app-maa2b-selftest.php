<?php
declare(strict_types=1);

/**
 * MAA2b — Mitarbeiter-App zeigt Auftragsliste und Akte. Ohne Beträge.
 * Noch keine Abnahme, kein Foto, kein Standwechsel, kein Inventar.
 *
 * Usage: php bin/mitarbeiter-app-maa2b-selftest.php
 */

function assertMaa2b(bool $condition, string $message): void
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
$jobsPath = $root . '/apps/mitarbeiter/lib/jobs_tab.dart';
$testPath = $root . '/apps/mitarbeiter/test/jobs_tab_test.dart';

assertMaa2b(is_file($jobsPath), 'Liste und Akte liegen in der Mitarbeiter-App');
assertMaa2b(is_file($testPath), 'Flutter-Test für Liste und Akte ist vorhanden');
assertMaa2b(preg_match('/\|\s*MAA2b\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA2b ab');
assertMaa2b(preg_match('/\|\s*MAA3a\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt die Bemerkung der Staff-API ab');

assertMaa2b(str_contains($shell, "import 'jobs_tab.dart'"), 'Shell bindet den Auftragsbereich ein');
assertMaa2b(str_contains($shell, 'JobsTab('), 'Shell zeigt die Auftragsliste');
assertMaa2b(str_contains($shell, "label: 'Aufträge'"), 'Shell nennt den Bereich Aufträge');

$jobs = (string) file_get_contents($jobsPath);
assertMaa2b(str_contains($jobs, "/api/mobile/staff/jobs'"), 'Liste liest die eigenen Aufträge');
assertMaa2b(str_contains($jobs, '/api/mobile/staff/jobs/${widget.jobId}'), 'Akte liest den gewählten Auftrag');
assertMaa2b(str_contains($jobs, 'Keine offenen Aufträge.'), 'Leere Liste hat einen kurzen Satz');
assertMaa2b(str_contains($jobs, 'JobFilePage'), 'Tipp öffnet die Akte');
assertMaa2b(str_contains($jobs, 'formatDeDate'), 'Frist erscheint als TT.MM.JJJJ');
assertMaa2b(str_contains($jobs, 'Positionen'), 'Akte zeigt die Positionen');
assertMaa2b(!preg_match('/\b(amount|price|margin|labor_rate|unit_price|EUR|€)\b/u', $jobs), 'App-Maske nennt keine Beträge');
assertMaa2b(!str_contains($jobs, '.post('), 'Akte schreibt in diesem Schritt nicht');
assertMaa2b(!str_contains($jobs, 'Checkbox'), 'noch keine Abnahme zum Abhaken');
assertMaa2b(!str_contains($jobs, 'image_picker') && !str_contains($jobs, 'FilePicker'), 'noch kein Foto');
assertMaa2b(!str_contains($jobs, 'changeStatus') && !str_contains($jobs, 'fulfillment_status'), 'noch kein Standwechsel');
assertMaa2b(!str_contains($jobs, '/api/mobile/staff/inventory'), 'noch kein Inventar');
assertMaa2b(!str_contains($jobs, 'Fundhinweis') && !str_contains($jobs, 'location_hint'), 'noch kein Fundhinweis');
assertMaa2b(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $jobs), 'App ohne Tenant-Hardcode');
assertMaa2b(!preg_match('/\bMAA[0-9]/', $jobs), 'Endnutzertext ohne Plan-Code');

$test = (string) file_get_contents($testPath);
assertMaa2b(str_contains($test, 'Keine offenen Aufträge.'), 'Test prüft die leere Liste');
assertMaa2b(str_contains($test, 'BackButton'), 'Test geht von der Akte zurück zur Liste');
assertMaa2b(str_contains($test, 'Filter wechseln'), 'Test sieht die Position ohne Preis');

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
    assertMaa2b($rc === 0, 'flutter test in der Mitarbeiter-App');
} else {
    fwrite(STDERR, "FEHLER: flutter SDK fehlt — MAA2b verlangt flutter test.\n");
    exit(1);
}

echo "MAA2b Selftest bestanden.\n";
