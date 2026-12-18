<?php
declare(strict_types=1);

/**
 * KB13 — KDV-Provision Default = GEX Shared-Core (nicht All-Inkl-Full-Tree).
 *
 *   php bin/kdv-kb13-gex-provision-selftest.php
 *
 * Offline: Dry-Run/Plan, Quelltext-Guards. Kein Live-Apply, kein IQ-Cutover.
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB13
 */

$root = dirname(__DIR__);
$fail = 0;

function kb13_ok(bool $cond, string $msg): void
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

kb13_ok(
    KdvCustomerRepository::STATUSES['installiert'] === 'CRM installiert',
    'Status-Label „CRM installiert“'
);
kb13_ok(
    KdvCustomerRepository::STATUS_FLOW_UNTIL_INSTALLED === ['neu', 'dns_pending', 'installiert'],
    'Status-Ablauf bis CRM installiert'
);

kb13_ok(
    KdvProvisionGateService::resolveEngine([], true) === KdvProvisionGateService::ENGINE_GEX,
    'Auto-Host erzwingt GEX'
);
kb13_ok(
    KdvProvisionGateService::resolveEngine([], false) === KdvProvisionGateService::ENGINE_GEX,
    'Default-Engine = GEX'
);
kb13_ok(
    KdvProvisionGateService::resolveEngine(['engine' => 'kas'], false) === KdvProvisionGateService::ENGINE_KAS,
    'Legacy engine=kas möglich'
);
kb13_ok(
    KdvProvisionGateService::resolveEngine(['engine' => 'kas'], true) === KdvProvisionGateService::ENGINE_GEX,
    'Auto-Host ignoriert engine=kas'
);

// Gates: Auto ohne KAS → ok (GEX)
$autoCustomer = [
    'id' => 42,
    'domain' => '',
    'status' => 'neu',
    'firm_slot_status' => 'active',
    'firm_relation' => 'standalone',
];
$gateAuto = KdvProvisionGateService::evaluate($autoCustomer, ['mode' => 'manual']);
kb13_ok(!empty($gateAuto['ok']), 'Gate Auto ohne KAS ok');
kb13_ok(($gateAuto['engine'] ?? '') === 'gex', 'Gate Auto engine=gex');
kb13_ok(!empty($gateAuto['auto_subdomain']), 'Gate Auto auto_subdomain');

// Gates: Custom GEX ohne KAS → ok
$customCustomer = [
    'id' => 7,
    'domain' => 'kunde-beispiel.test',
    'status' => 'neu',
    'firm_slot_status' => 'active',
    'firm_relation' => 'standalone',
];
$gateGex = KdvProvisionGateService::evaluate($customCustomer, ['mode' => 'manual', 'engine' => 'gex']);
kb13_ok(!empty($gateGex['ok']), 'Gate Custom GEX ohne KAS ok');
kb13_ok(($gateGex['engine'] ?? '') === 'gex', 'Gate Custom engine=gex');

// Gates: Custom KAS ohne Passwort → G7 fail
$gateKas = KdvProvisionGateService::evaluate($customCustomer, [
    'mode' => 'manual',
    'engine' => 'kas',
    'kas_login' => 'w01',
]);
kb13_ok(empty($gateKas['ok']), 'Gate Legacy-KAS ohne Passwort fail');
$g7 = false;
foreach ($gateKas['failures'] as $f) {
    if (($f['code'] ?? '') === 'G7') {
        $g7 = true;
        break;
    }
}
kb13_ok($g7, 'Gate Legacy-KAS meldet G7');

// GEX-Plan Auto + Custom
$planAuto = KdvGexProvisionService::buildPlan('42.ganz-soft.de', ['customer_id' => 42]);
kb13_ok(!empty($planAuto['ok']), 'GEX-Plan Auto ok');
kb13_ok(($planAuto['install_url'] ?? '') === 'https://42.ganz-soft.de/install.php', 'Install-URL Auto');

$planCustom = KdvGexProvisionService::buildPlan('kunde-beispiel.test', [
    'customer_id' => 7,
    'allow_custom_fqdn' => true,
]);
kb13_ok(!empty($planCustom['ok']), 'GEX-Plan Custom ok');
kb13_ok(
    ($planCustom['install_url'] ?? '') === 'https://kunde-beispiel.test/install.php',
    'Install-URL Custom'
);

$blocked = KdvGexProvisionService::buildPlan('shop.ganz-soft.de', [
    'customer_id' => 7,
    'allow_custom_fqdn' => true,
]);
kb13_ok(empty($blocked['ok']), 'Ops-Host trotz allow_custom abgelehnt');

$noAllow = KdvGexProvisionService::buildPlan('kunde-beispiel.test', ['customer_id' => 7]);
kb13_ok(empty($noAllow['ok']), 'Custom ohne allow_custom abgelehnt');

// Dry-Run Apply in Temp (Shell-Äquivalent)
$tmp = sys_get_temp_dir() . '/dg-kb13-' . bin2hex(random_bytes(4));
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
kb13_ok(!empty($applied['ok']) && !empty($applied['applied']), 'Temp Apply ok');
$inst = (string) ($applied['instance_root'] ?? '');
kb13_ok(is_readable($inst . '/public/install.php'), 'Temp public/install.php');
kb13_ok(
    ($applied['install_url'] ?? '') === 'https://42.ganz-soft.de/install.php',
    'Temp install_url'
);

// Quelltext-Guards
$provView = (string) file_get_contents($root . '/views/modules/kdv-provision.php');
kb13_ok(str_contains($provView, 'GEX Shared-Core'), 'Provision-UI nennt GEX');
kb13_ok(str_contains($provView, 'engine" value="gex"') || str_contains($provView, "engine\" value=\"gex\""), 'Provision-UI engine=gex');
kb13_ok(str_contains($provView, 'Legacy'), 'Provision-UI Legacy-Abschnitt');
kb13_ok(str_contains($provView, 'install.php'), 'Provision-UI Install-URL');
kb13_ok(!str_contains($provView, 'folgt später'), 'Provision-UI ohne „folgt später“');
kb13_ok(!str_contains($provView, 'KB13'), 'Provision-UI ohne Plan-Code');

$formSrc = (string) file_get_contents($root . '/views/modules/kdv-kunde-form.php');
kb13_ok(str_contains($formSrc, 'Als CRM installiert markieren'), 'Akte-Button markieren');
kb13_ok(str_contains($formSrc, 'STATUS_FLOW_UNTIL_INSTALLED'), 'Akte zeigt Status-Ablauf');
kb13_ok(str_contains($formSrc, 'kdv_provision_action'), 'Akte POST mark_installed');
kb13_ok(!str_contains($formSrc, 'KB13'), 'Akte ohne Plan-Code');

$gateSrc = (string) file_get_contents($root . '/src/Kdv/KdvProvisionGateService.php');
kb13_ok(str_contains($gateSrc, 'ENGINE_GEX'), 'GateService ENGINE_GEX');
kb13_ok(str_contains($gateSrc, 'markCrmInstalled'), 'GateService markCrmInstalled');
kb13_ok(str_contains($gateSrc, 'runGex'), 'GateService runGex');
kb13_ok(str_contains($gateSrc, 'runKasLegacy'), 'GateService runKasLegacy');
kb13_ok(str_contains($gateSrc, 'resolveGexApply'), 'GateService resolveGexApply (NP5)');

$apiSrc = (string) file_get_contents($root . '/src/Kdv/KdvProvisionApi.php');
kb13_ok(str_contains($apiSrc, 'ENGINE_GEX'), 'API nutzt GEX-Default');
kb13_ok(!str_contains($apiSrc, 'Die technische Bereitstellung folgt'), 'API ohne „folgt“-Text');
kb13_ok(str_contains($apiSrc, 'gex_applied'), 'API meldet gex_applied');

$script = $root . '/bin/gex-provision-kunde-instance.sh';
kb13_ok(is_readable($script), 'gex-provision-kunde-instance.sh lesbar');
$sh = (string) file_get_contents($script);
kb13_ok(str_contains($sh, 'install.php'), 'Skript erwähnt install.php');

$planDoc = (string) file_get_contents($root . '/docs/KDV-BETREIBER-REST-PLAN.md');
kb13_ok(str_contains($planDoc, '**KB13**'), 'Plan enthält KB13');

// Aufräumen Temp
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
    echo "\nKB13 FAIL ({$fail})\n";
    exit(1);
}
echo "\nKB13 OK\n";
exit(0);
