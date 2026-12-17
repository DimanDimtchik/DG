<?php

declare(strict_types=1);

/**
 * IM11 — Offline-Suite: Fixtures-Check + Selftests IM5–IM9 (soweit gebaut).
 *
 *   php bin/install-im11-suite-selftest.php
 *
 * Kein Netz, keine DB. Läuft IM5/IM6/IM7/IM9 nacheinander (IM8 = nur Docs).
 *
 * @see docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md IM11
 * @see docs/testdata/import-fixtures/README.md
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

$fail = 0;

function im11_ok(bool $ok, string $msg): void
{
    global $fail;
    if ($ok) {
        echo "OK  {$msg}\n";
        return;
    }
    echo "FAIL {$msg}\n";
    $fail++;
}

$fixturesRoot = DG_ROOT . '/docs/testdata/import-fixtures';
$readme = $fixturesRoot . '/README.md';
$belegeReadme = $fixturesRoot . '/belege/README.md';

$requiredFiles = [
    'kontakte/kontakte-sage.csv' => 'Sage-Demo (IM5)',
    'kontakte/kontakte-buhl.csv' => 'Buhl-Demo (IM5)',
    'belege/opos-lexoffice-offen.csv' => 'Install-Tabelle / OPOS (IM6)',
    'belege/README.md' => 'Belege-Fixtures-README',
    'website/index.html' => 'Website Startseite (IM9)',
    'website/ueber-uns.html' => 'Website Unterseite (IM9)',
    'website/terminkalender.html' => 'Website reservierter Slug (IM9)',
    'website/assets/logo.svg' => 'Website Asset (IM9)',
    'README.md' => 'Fixtures-README',
];

echo "==== Fixtures + README ====\n";
foreach ($requiredFiles as $rel => $label) {
    im11_ok(is_file($fixturesRoot . '/' . $rel), "Fixture/Datei: {$rel} ({$label})");
}

$readmeText = is_file($readme) ? (string) file_get_contents($readme) : '';
$belegeText = is_file($belegeReadme) ? (string) file_get_contents($belegeReadme) : '';

im11_ok(str_contains($readmeText, 'kontakte-sage.csv'), 'README nennt kontakte-sage.csv');
im11_ok(str_contains($readmeText, 'kontakte-buhl.csv'), 'README nennt kontakte-buhl.csv');
im11_ok(
    str_contains($readmeText, 'install-im5-source-presets-selftest.php')
        || str_contains($readmeText, 'IM5'),
    'README verweist auf IM5-Selftest'
);
im11_ok(
    str_contains($belegeText, 'install-im6-voucher-table-staging-selftest.php')
        || str_contains($belegeText, 'IM6'),
    'belege/README verweist auf IM6-Selftest'
);
im11_ok(str_contains($readmeText, 'website/'), 'README nennt website/-Fixtures');
im11_ok(
    str_contains($readmeText, 'install-im9-website-import-staging-selftest.php')
        || str_contains($readmeText, 'IM9'),
    'README verweist auf IM9-Selftest'
);
im11_ok(
    str_contains($readmeText, 'install-im11-suite-selftest.php')
        || str_contains($readmeText, 'IM11'),
    'README verweist auf IM11-Suite'
);
im11_ok(
    str_contains($readmeText, 'install-im7-freigabe-hub-selftest.php')
        || str_contains($readmeText, 'Freigabe-Hub'),
    'README nennt Freigabe-Hub / IM7'
);

if ($fail > 0) {
    fwrite(STDERR, "IM11 Fixture/README-Check FAILED ({$fail})\n");
    exit(1);
}

$scripts = [
    'install-im5-source-presets-selftest.php',
    'install-im6-voucher-table-staging-selftest.php',
    'install-im7-freigabe-hub-selftest.php',
    'install-im9-website-import-staging-selftest.php',
];

$suiteFail = 0;
foreach ($scripts as $script) {
    $path = DG_ROOT . '/bin/' . $script;
    echo "\n==== {$script} ====\n";
    if (!is_file($path)) {
        echo "SUITE FAIL: fehlt {$script}\n";
        $suiteFail++;
        continue;
    }
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($path);
    passthru($cmd, $code);
    if ($code !== 0) {
        $suiteFail++;
        echo "SUITE FAIL: {$script} exit {$code}\n";
    }
}

echo "\n";
if ($suiteFail === 0) {
    echo "IM11 SUITE ALL OK\n";
    exit(0);
}

echo "IM11 SUITE FAILED ({$suiteFail})\n";
exit(1);
