<?php
declare(strict_types=1);

/**
 * BI9e — Selftest gegen synthetische EXTF-Fixtures (kein Live-DB-Write).
 *
 * Usage: php bin/datev-extf-booking-bi9e-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

$fail = 0;
$ok = static function (bool $cond, string $msg) use (&$fail): void {
    if ($cond) {
        echo "OK: {$msg}\n";

        return;
    }
    echo "FAIL: {$msg}\n";
    $fail++;
};

$fixtureDir = DG_ROOT . '/docs/testdata/import-fixtures/belege';
$demo = $fixtureDir . '/datev-extf-buchungsstapel-demo.csv';
$mismatch = $fixtureDir . '/datev-extf-buchungsstapel-mismatch.csv';

$ok(is_file($demo), 'Fixture datev-extf-buchungsstapel-demo.csv');
$ok(is_file($mismatch), 'Fixture datev-extf-buchungsstapel-mismatch.csv');

$demoRaw = (string) file_get_contents($demo);
$mismatchRaw = (string) file_get_contents($mismatch);
$ok(!str_contains($demoRaw, 'ganz-om') && !str_contains($demoRaw, 'iqstrom'), 'Demo anonym (kein Tenant)');
$ok(!str_contains($mismatchRaw, 'ganz-om') && !str_contains($mismatchRaw, 'iqstrom'), 'Mismatch anonym');
$ok(str_contains($demoRaw, 'EXTF-DEMO-'), 'Demo Belegfelder');
$ok(str_contains($demoRaw, 'Demo Fixture GmbH'), 'Demo Firma erfunden');

$accounts = [
    '1200' => true,
    '8400' => true,
    '3400' => true,
];
$opts = [
    'consultant_number' => '12345',
    'client_number' => '67890',
    'account_exists' => static fn (string $a): bool => isset($accounts[$a]),
];

$parsed = DatevExtfBookingParser::parseFile($demo, $opts);
$ok($parsed['ok'] === true, 'Demo parse ok');
$ok(($parsed['consultant_match'] ?? false) === true, 'Demo Berater match');
$ok(($parsed['client_match'] ?? false) === true, 'Demo Mandant match');
$ok((int) ($parsed['stats']['total'] ?? -1) === 9, 'Demo 9 Datenzeilen');
// Kandidaten: DEMO-100 S/H, DEMO-200 S/H, DEMO-BU S/H, GAP (Konto fehlt bleibt Kandidat im Parser) = 7; 0+USD skip = 2
$ok((int) ($parsed['stats']['candidates'] ?? -1) === 7, 'Demo 7 Parser-Kandidaten');
$ok((int) ($parsed['stats']['skipped'] ?? -1) === 2, 'Demo 2 übersprungen (0+USD)');

$byDoc = [];
foreach ($parsed['rows'] as $row) {
    $key = (string) ($row['document_field1'] ?? '') . '|' . (string) ($row['side_code'] ?? '');
    $byDoc[$key] = $row;
}
$ok(($byDoc['EXTF-DEMO-100|S']['account_number'] ?? '') === '1200', 'DEMO-100 Konto Bank');
$ok(($byDoc['EXTF-DEMO-100|S']['account_exists'] ?? false) === true, 'DEMO-100 Konto ok');
$ok(($byDoc['EXTF-DEMO-GAP|S']['account_exists'] ?? true) === false, 'GAP Konto fehlt');
$ok(($byDoc['EXTF-DEMO-0|S']['import_candidate'] ?? true) === false, '0-Betrag skip');
$ok(($byDoc['EXTF-DEMO-USD|S']['import_candidate'] ?? true) === false, 'USD skip');
$ok(($byDoc['EXTF-DEMO-BU|S']['tax_key_known'] ?? true) === false, 'BU 77 unbekannt');

$preview = DatevExtfBookingImportService::buildPreview($demo, $opts);
$ok($preview['ok'] === true, 'Demo Preview ok');
$ok(($preview['write_enabled'] ?? true) === false, 'Preview ohne Auto-Write');

$plan = DatevExtfBookingImportService::buildCommitPlan($preview);
$ok($plan['ok'] === true, 'Demo Commit-Plan ok');
// GAP nicht commitable → 6 Zeilen (3 Paare), balanced
$ok((int) ($plan['stats']['commitable'] ?? -1) === 6, 'Demo 6 übernehmbar');
$ok((int) ($plan['stats']['skipped'] ?? -1) === 3, 'Demo 3 Commit-Skip (GAP+0+USD)');
$ok(($plan['stats']['balanced'] ?? false) === true, 'Demo Commit ausgeglichen');
$ok((float) ($plan['stats']['sum_soll'] ?? 0) === 194.0, 'Demo Soll 119+50+25');
$ok((float) ($plan['stats']['sum_haben'] ?? 0) === 194.0, 'Demo Haben 119+50+25');

$buLine = null;
foreach ($plan['lines'] as $line) {
    if (($line['document_field1'] ?? '') === 'EXTF-DEMO-BU') {
        $buLine = $line;
        break;
    }
}
$ok(is_array($buLine), 'DEMO-BU in Commit-Plan');
$ok(($buLine['tax_key'] ?? 'x') === '', 'unbekannter BU geleert');

$misOpts = [
    'consultant_number' => '12345',
    'client_number' => '67890',
    'account_exists' => static fn (string $a): bool => isset($accounts[$a]),
];
$misPreview = DatevExtfBookingImportService::buildPreview($mismatch, $misOpts);
$ok($misPreview['ok'] === true, 'Mismatch Preview lesbar');
$ok(($misPreview['consultant_match'] ?? true) === false, 'Mismatch Berater');
$ok(($misPreview['client_match'] ?? true) === false, 'Mismatch Mandant');
$misPlan = DatevExtfBookingImportService::buildCommitPlan($misPreview);
$ok(!empty($misPlan['requires_mismatch_confirm']), 'Mismatch Confirm nötig');
$ok((int) ($misPlan['stats']['commitable'] ?? 0) === 2, 'Mismatch 2 Zeilen');

$threw = false;
try {
    DatevExtfBookingImportService::assertCommitAllowed($misPlan, []);
} catch (InvalidArgumentException $e) {
    $threw = true;
    $ok(str_contains($e->getMessage(), 'weicht ab'), 'Mismatch blockiert ohne Confirm');
}
$ok($threw, 'assert ohne Confirm wirft');
DatevExtfBookingImportService::assertCommitAllowed($misPlan, ['confirm_mismatch' => true]);
$ok(true, 'assert mit Confirm ok');

$readme = (string) file_get_contents($fixtureDir . '/README.md');
$ok(str_contains($readme, 'datev-extf-buchungsstapel-demo.csv'), 'README nennt Demo-Fixture');
$ok(str_contains($readme, 'datev-extf-booking-bi9e'), 'README nennt BI9e-Skript');

$smoke = DG_ROOT . '/bin/datev-extf-booking-bi9e-smoke.php';
$ok(is_file($smoke), 'Smoke-Skript vorhanden');
$smokeSrc = (string) file_get_contents($smoke);
$ok(str_contains($smokeSrc, '--file='), 'Smoke --file');
$ok(str_contains($smokeSrc, '--live'), 'Smoke --live');
$ok(str_contains($smokeSrc, '--cleanup'), 'Smoke --cleanup');
$ok(!str_contains($smokeSrc, 'Produktiv') || str_contains($smokeSrc, 'nie'), 'Smoke warnt vor Produktiv-Commit');

if ($fail > 0) {
    fwrite(STDERR, "BI9e Selftest: {$fail} Fehler\n");
    exit(1);
}

echo "BI9e Selftest: PASS\n";
exit(0);
