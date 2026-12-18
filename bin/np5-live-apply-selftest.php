<?php
declare(strict_types=1);

/**
 * NP5 — Live-Apply Default nach Kauf/Gate (offline Selftest).
 *
 *   php bin/np5-live-apply-selftest.php
 *
 * Kein Live-nginx/MariaDB/Certbot. Dry-Run nur explizit; TLS wenn DNS→GEX.
 *
 * @see docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md NP5
 */

$root = dirname(__DIR__);
$fail = 0;

function np5_ok(bool $cond, string $msg): void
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

// --- Resolve Apply / TLS ---
np5_ok(KdvProvisionGateService::resolveGexApply([]) === true, 'Default: Apply an');
np5_ok(KdvProvisionGateService::resolveGexApply(['gex_dry_run' => true]) === false, 'Dry-Run Flag → kein Apply');
np5_ok(KdvProvisionGateService::resolveGexApply(['gex_apply' => false]) === false, 'gex_apply=false → kein Apply');
np5_ok(KdvProvisionGateService::resolveGexApply(['gex_apply' => true]) === true, 'gex_apply=true → Apply');
np5_ok(
    KdvProvisionGateService::resolveGexApply(['gex_dry_run' => true, 'gex_apply' => true]) === true,
    'explizites gex_apply schlägt dry_run'
);

$gexIp = KdvGexProvisionService::DEFAULT_IPV4;
np5_ok(
    KdvProvisionGateService::resolveGexTls([], '42.ganz-soft.de', true, [$gexIp]) === true,
    'TLS auto wenn DNS→GEX'
);
np5_ok(
    KdvProvisionGateService::resolveGexTls([], 'kunde.beispiel.test', true, ['1.2.3.4']) === false,
    'TLS aus wenn DNS nicht GEX'
);
np5_ok(
    KdvProvisionGateService::resolveGexTls([], '42.ganz-soft.de', false, [$gexIp]) === false,
    'TLS aus ohne Apply'
);
np5_ok(
    KdvProvisionGateService::resolveGexTls(['gex_tls' => false], '42.ganz-soft.de', true, [$gexIp]) === false,
    'gex_tls=false überschreibt Auto'
);
np5_ok(
    KdvProvisionGateService::resolveGexTls(['gex_tls' => true], 'kunde.beispiel.test', true, ['1.2.3.4']) === true,
    'gex_tls=true erzwingt TLS'
);

np5_ok(
    KdvGexProvisionService::dnsPointsToGex('x.example', [$gexIp]) === true,
    'dnsPointsToGex mit injizierter GEX-IP'
);
np5_ok(
    KdvGexProvisionService::dnsPointsToGex('x.example', ['9.9.9.9']) === false,
    'dnsPointsToGex falsch-negativ'
);
np5_ok(
    in_array(KdvGexProvisionService::DEFAULT_IPV4, KdvGexProvisionService::expectedHostIps(), true),
    'expectedHostIps enthält Default-IPv4'
);

// --- Temp Apply idempotent (ohne nginx reload / MariaDB-Server) ---
$tmp = sys_get_temp_dir() . '/dg-np5-' . bin2hex(random_bytes(4));
$crm = $tmp . '/dg-crm';
$storage = $tmp . '/crm-storage';
$nginxA = $tmp . '/sites-available';
$nginxE = $tmp . '/sites-enabled';
mkdir($crm . '/instances', 0777, true);
mkdir($storage, 0777, true);
mkdir($nginxA, 0777, true);
mkdir($nginxE, 0777, true);

$opts = [
    'customer_id' => 42,
    'crm_root' => $crm,
    'shared_root' => $crm . '/shared',
    'storage_root' => $storage,
    'nginx_available' => $nginxA,
    'nginx_enabled' => $nginxE,
    'apply' => true,
    'tls' => false,
    'mariadb_skip_server' => true,
    'skip_nginx_reload' => true,
];

$first = KdvGexProvisionService::buildPlan('42.ganz-soft.de', $opts);
np5_ok(!empty($first['ok']) && !empty($first['applied']), '1. Apply ok', (string) ($first['error'] ?? ''));
$inst = (string) ($first['instance_root'] ?? '');
np5_ok(is_readable($inst . '/public/install.php'), 'install.php nach Apply');
np5_ok(is_file($nginxA . '/42.ganz-soft.de'), 'nginx-vHost nach Apply');

$second = KdvGexProvisionService::buildPlan('42.ganz-soft.de', $opts);
np5_ok(!empty($second['ok']) && !empty($second['applied']), '2. Apply idempotent ok', (string) ($second['error'] ?? ''));

$dry = KdvGexProvisionService::buildPlan('42.ganz-soft.de', array_merge($opts, ['apply' => false]));
np5_ok(!empty($dry['ok']) && empty($dry['applied']), 'Low-Level ohne apply = Plan');

// --- Quelltext-Guards ---
$gateSrc = (string) file_get_contents($root . '/src/Kdv/KdvProvisionGateService.php');
np5_ok(str_contains($gateSrc, 'resolveGexApply'), 'Gate resolveGexApply');
np5_ok(str_contains($gateSrc, 'resolveGexTls'), 'Gate resolveGexTls');
np5_ok(str_contains($gateSrc, 'gex_dry_run'), 'Gate kennt gex_dry_run');

$apiSrc = (string) file_get_contents($root . '/src/Kdv/KdvProvisionApi.php');
np5_ok(str_contains($apiSrc, 'Live-Apply'), 'API erwähnt Live-Apply');
np5_ok(str_contains($apiSrc, 'gex_applied'), 'API liefert gex_applied');

$indexSrc = (string) file_get_contents($root . '/index.php');
np5_ok(str_contains($indexSrc, 'gex_dry_run'), 'index POST gex_dry_run');
np5_ok(!str_contains($indexSrc, "'gex_apply' => !empty(\$_POST['gex_apply'])"), 'index ohne erzwungenes gex_apply=false');

$viewSrc = (string) file_get_contents($root . '/views/modules/kdv-provision.php');
np5_ok(str_contains($viewSrc, 'gex_dry_run'), 'UI Dry-Run-Checkbox');
np5_ok(str_contains($viewSrc, 'GEX-Bereitstellung starten'), 'UI Primary Apply');
np5_ok(!str_contains($viewSrc, 'NP5'), 'UI ohne Plan-Code');
np5_ok(!str_contains($viewSrc, 'Live-Apply nur mit Freigabe'), 'UI ohne alten Dry-Run-Default-Text');

$svcSrc = (string) file_get_contents($root . '/src/Kdv/KdvGexProvisionService.php');
np5_ok(str_contains($svcSrc, 'maybeReloadNginx'), 'Service nginx reload');
np5_ok(str_contains($svcSrc, 'dnsPointsToGex'), 'Service dnsPointsToGex');

// Aufräumen
$rm = static function (string $path) use (&$rm): void {
    if (!file_exists($path)) {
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
    echo "\nNP5 selftest: {$fail} Fehler\n";
    exit(1);
}
echo "\nNP5 selftest: OK\n";
exit(0);
