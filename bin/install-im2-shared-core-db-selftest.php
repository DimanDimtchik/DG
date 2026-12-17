<?php
declare(strict_types=1);

/**
 * IM2 — Installer DB-Schritt: Shared Core ohne KAS-Zwang.
 *
 *   php bin/install-im2-shared-core-db-selftest.php
 *
 * Offline: Quelltext + InstallDbHosting-Probe (kein Wizard, kein DB).
 *
 * @see docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md IM2
 */

$root = dirname(__DIR__);
$fail = 0;

function im2_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

$installPath = $root . '/bin/install.php';
$classPath = $root . '/src/Install/InstallDbHosting.php';
im2_ok(is_readable($installPath), 'bin/install.php lesbar');
im2_ok(is_readable($classPath), 'src/Install/InstallDbHosting.php lesbar');

$src = is_readable($installPath) ? (string) file_get_contents($installPath) : '';
im2_ok(str_contains($src, 'InstallDbHosting::isSharedCore'), 'Installer nutzt InstallDbHosting::isSharedCore');
im2_ok(str_contains($src, 'InstallDbHosting::mode'), 'Installer nutzt InstallDbHosting::mode');
im2_ok(str_contains($src, '$installSharedCore'), 'UI-Zweig installSharedCore');
im2_ok(
    str_contains($src, 'vorbereitet') || str_contains($src, 'vorbereitete'),
    'GEX-Hinweis vorbereitete Datenbank'
);
im2_ok(
    str_contains($src, '$dbMode[\'allow_kas\']') || str_contains($src, '$dbMode["allow_kas"]')
        || str_contains($src, "\$dbMode['allow_kas']"),
    'POST-Pfad prüft allow_kas'
);
im2_ok(str_contains($src, 'require_existing_db'), 'POST/Mode: require_existing_db');

require_once $classPath;

$sharedRoot = '/var/www/dg-crm/shared';
$sharedInst = '/var/www/dg-crm/instances/example.de';
im2_ok(InstallDbHosting::isSharedCore($sharedInst, $sharedRoot) === true, 'Klasse: Shared Core erkannt');
$modeShared = InstallDbHosting::mode($sharedInst, $sharedRoot);
im2_ok($modeShared['allow_kas'] === false, 'Klasse Shared: kein KAS');
im2_ok($modeShared['require_existing_db'] === true, 'Klasse Shared: bestehende DB Pflicht');
im2_ok($modeShared['default_use_existing'] === true, 'Klasse Shared: Default bestehende DB');

$fullTree = '/www/htdocs/w0217246';
im2_ok(InstallDbHosting::isSharedCore($fullTree, $fullTree) === false, 'Klasse: Full-Tree kein Shared Core');
$modeFull = InstallDbHosting::mode($fullTree, $fullTree);
im2_ok($modeFull['allow_kas'] === true, 'Klasse Full-Tree: KAS erlaubt');
im2_ok($modeFull['require_existing_db'] === false, 'Klasse Full-Tree: bestehende DB optional');
im2_ok($modeFull['default_use_existing'] === false, 'Klasse Full-Tree: Default Create/KAS');

if ($fail > 0) {
    fwrite(STDERR, "install-im2-shared-core-db-selftest FAIL ({$fail})\n");
    exit(1);
}

echo "install-im2-shared-core-db-selftest OK (IM2)\n";
exit(0);
