<?php
declare(strict_types=1);

/**
 * NP4 — Auto-MariaDB + Locals bei GEX-Provision (offline Selftest).
 *
 *   php bin/np4-gex-mariadb-selftest.php
 *
 * Kein Live-MariaDB-Server nötig (skip_server). Secrets dürfen nicht in Steps stehen.
 *
 * @see docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md NP4
 */

$root = dirname(__DIR__);
$fail = 0;

function np4_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
if (!defined('DG_INSTANCE_ROOT')) {
    define('DG_INSTANCE_ROOT', DG_ROOT);
}
if (!function_exists('dg_instance_path')) {
    function dg_instance_path(string $rel = ''): string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');

        return $rel === '' ? DG_INSTANCE_ROOT : DG_INSTANCE_ROOT . '/' . $rel;
    }
}
require_once $root . '/src/autoload.php';

KdvKundeSubdomain::useConfigForTests([
    'base_domain' => 'ganz-soft.de',
    'reserved_labels' => ['www', 'shop', 'dg'],
]);

np4_ok(
    KdvGexMariaDbProvision::databaseNameForFqdn('42.ganz-soft.de') === 'dg_42_ganz_soft_de',
    'DB-Name aus FQDN'
);
np4_ok(
    KdvGexMariaDbProvision::databaseUserForName('dg_42_ganz_soft_de') === 'dg_42_ganz_soft_de',
    'User = DB-Name (kurz)'
);
$longName = KdvGexMariaDbProvision::databaseNameForFqdn(
    '123456789012345678901234567890.ganz-soft.de'
);
np4_ok(strlen($longName) <= KdvGexMariaDbProvision::MAX_DB_NAME_LEN, 'DB-Name Länge ≤ 64');
$longUser = KdvGexMariaDbProvision::databaseUserForName(str_repeat('a', 40));
np4_ok(strlen($longUser) <= KdvGexMariaDbProvision::MAX_USER_LEN, 'User Länge ≤ 32');

$plan = KdvGexProvisionService::buildPlan('42.ganz-soft.de', ['customer_id' => 42]);
np4_ok(!empty($plan['ok']), 'Dry-Run Plan ok');
$mariaStep = null;
foreach ($plan['steps'] as $step) {
    if (($step['step'] ?? '') === 'MariaDB + Locals') {
        $mariaStep = $step;
        break;
    }
}
np4_ok($mariaStep !== null, 'Plan-Schritt MariaDB + Locals');
np4_ok(
    is_array($mariaStep) && str_contains((string) ($mariaStep['detail'] ?? ''), 'database.local.php'),
    'Plan-Detail nennt Locals'
);
np4_ok(
    is_array($mariaStep) && !preg_match('/password|passwort\s*[:=]/i', (string) ($mariaStep['detail'] ?? '')),
    'Plan-Detail ohne Passwort'
);

$tmp = sys_get_temp_dir() . '/dg-np4-' . bin2hex(random_bytes(4));
$crm = $tmp . '/dg-crm';
$storage = $tmp . '/crm-storage';
$nginxA = $tmp . '/sites-available';
$nginxE = $tmp . '/sites-enabled';
mkdir($crm . '/instances', 0777, true);
mkdir($storage, 0777, true);
mkdir($nginxA, 0777, true);
mkdir($nginxE, 0777, true);

$applied = KdvGexProvisionService::buildPlan('42.ganz-soft.de', [
    'customer_id' => 42,
    'crm_root' => $crm,
    'shared_root' => $crm . '/shared',
    'storage_root' => $storage,
    'nginx_available' => $nginxA,
    'nginx_enabled' => $nginxE,
    'apply' => true,
    'tls' => false,
    'mariadb_skip_server' => true,
]);
np4_ok(!empty($applied['ok']) && !empty($applied['applied']), 'Temp Apply mit MariaDB-Locals');

$inst = (string) ($applied['instance_root'] ?? '');
$localPath = $inst . '/config/database.local.php';
np4_ok(is_readable($localPath), 'database.local.php geschrieben');

$localCfg = is_readable($localPath) ? require $localPath : null;
np4_ok(is_array($localCfg), 'Locals ist Array');
np4_ok(is_array($localCfg) && ($localCfg['database'] ?? '') === 'dg_42_ganz_soft_de', 'Locals database');
np4_ok(is_array($localCfg) && ($localCfg['username'] ?? '') === 'dg_42_ganz_soft_de', 'Locals username');
np4_ok(is_array($localCfg) && ($localCfg['password'] ?? '') !== '', 'Locals password gesetzt');
np4_ok(is_array($localCfg) && ($localCfg['host'] ?? '') === 'localhost', 'Locals host');

$secret = is_array($localCfg) ? (string) $localCfg['password'] : '';
$stepsBlob = json_encode($applied['steps'] ?? [], JSON_UNESCAPED_UNICODE);
np4_ok($secret !== '' && !str_contains((string) $stepsBlob, $secret), 'Passwort nicht in Steps');

$storagePath = (string) ($applied['storage_path'] ?? '');
np4_ok(is_dir($storagePath . '/logs'), 'Storage logs/ angelegt');
np4_ok(is_dir($storagePath . '/vouchers'), 'Storage vouchers/ angelegt');

$prepared = KdvGexMariaDbProvision::readPreparedLocal($inst);
np4_ok($prepared !== null && ($prepared['database'] ?? '') === 'dg_42_ganz_soft_de', 'readPreparedLocal');

$preparedInstall = InstallDbHosting::preparedDatabase($inst);
np4_ok($preparedInstall !== null, 'InstallDbHosting::preparedDatabase');

// Idempotenz: zweiter Apply behält Passwort
$pass1 = $secret;
$applied2 = KdvGexProvisionService::buildPlan('42.ganz-soft.de', [
    'customer_id' => 42,
    'crm_root' => $crm,
    'shared_root' => $crm . '/shared',
    'storage_root' => $storage,
    'nginx_available' => $nginxA,
    'nginx_enabled' => $nginxE,
    'apply' => true,
    'tls' => false,
    'mariadb_skip_server' => true,
]);
$localCfg2 = require $localPath;
np4_ok(!empty($applied2['ok']), 'Zweiter Apply ok');
np4_ok(
    is_array($localCfg2) && ($localCfg2['password'] ?? '') === $pass1,
    'Idempotent: Passwort unverändert'
);

// Install-UI Quelltext: vorbereitete DB ohne Passwort im Markup
$installSrc = (string) file_get_contents($root . '/bin/install.php');
np4_ok(str_contains($installSrc, 'use_prepared_db'), 'Installer kennt use_prepared_db');
np4_ok(str_contains($installSrc, 'bereits vorbereitet'), 'Installer-Text vorbereitet');
np4_ok(!str_contains($installSrc, 'NP4'), 'Installer ohne Plan-Code');

$sh = (string) file_get_contents($root . '/bin/gex-provision-kunde-instance.sh');
np4_ok(str_contains($sh, 'gex-provision-mariadb-apply.php'), 'Shell ruft MariaDB-Apply');
np4_ok(str_contains($sh, 'Passwort nicht loggen'), 'Shell Dry-Run ohne Secret-Echo');

$cli = $root . '/bin/gex-provision-mariadb-apply.php';
np4_ok(is_readable($cli), 'CLI gex-provision-mariadb-apply.php');

$rm = static function (string $path) use (&$rm): void {
    if (!file_exists($path) && !is_link($path)) {
        return;
    }
    if (is_file($path) || is_link($path)) {
        @unlink($path);

        return;
    }
    foreach (scandir($path) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $rm($path . DIRECTORY_SEPARATOR . $item);
    }
    @rmdir($path);
};
$rm($tmp);

if ($fail > 0) {
    echo "\nNP4 FAIL ({$fail})\n";
    exit(1);
}
echo "\nNP4 OK\n";
exit(0);
