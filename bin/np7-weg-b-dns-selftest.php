<?php
declare(strict_types=1);

/**
 * NP7 — Weg B DNS-Anleitung + Wartezustand + Check (offline Selftest).
 *
 *   php bin/np7-weg-b-dns-selftest.php
 *
 * Kein Live-DNS, kein certbot, kein Shop-HTTP.
 *
 * @see docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md NP7
 */

$root = dirname(__DIR__);
$fail = 0;

function np7_ok(bool $cond, string $msg): void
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

if (!defined('SHOP_ROOT')) {
    define('SHOP_ROOT', $root . '/shop');
}
require_once SHOP_ROOT . '/src/ShopApp.php';
require_once SHOP_ROOT . '/src/ShopStripe.php';

KdvKundeSubdomain::useConfigForTests([
    'base_domain' => 'ganz-soft.de',
    'reserved_labels' => ['www', 'shop', 'dg'],
]);

$gexIp = KdvGexProvisionService::DEFAULT_IPV4;

// --- Anleitung ---
$instr = KdvWegBDnsService::buildInstructions('crm.beispiel-firma.test');
np7_ok($instr['fqdn'] === 'crm.beispiel-firma.test', 'Anleitung FQDN');
np7_ok($instr['ipv4'] === $gexIp, 'Anleitung IPv4 = GEX');
np7_ok($instr['leave_mx_txt'] === true, 'Anleitung MX/TXT lassen');
np7_ok(str_contains($instr['summary'], $gexIp), 'Summary enthält IP');
np7_ok(!str_contains(strtolower($instr['summary']), 'np7'), 'keine Plan-Codes in Summary');
np7_ok($instr['steps'] !== [], 'Anleitung Schritte');

// --- Evaluate Weg A ---
$evalA = KdvWegBDnsService::evaluate('42.ganz-soft.de', true, ['9.9.9.9']);
np7_ok($evalA['path'] === 'a', 'Weg A path');
np7_ok($evalA['dns_status'] === KdvWegBDnsService::STATUS_MANAGED, 'Weg A managed');
np7_ok($evalA['install_ready'] === true, 'Weg A install_ready');
np7_ok($evalA['instructions'] === null, 'Weg A keine DNS-Anleitung');

// --- Evaluate Weg B pending ---
$evalPend = KdvWegBDnsService::evaluate('crm.kunde.test', false, ['1.2.3.4']);
np7_ok($evalPend['path'] === 'b', 'Weg B path');
np7_ok($evalPend['dns_status'] === KdvWegBDnsService::STATUS_PENDING, 'Weg B pending');
np7_ok($evalPend['install_ready'] === false, 'Weg B nicht ready');
np7_ok(is_array($evalPend['instructions']), 'Weg B Anleitung');
np7_ok(is_string($evalPend['wait_message']) && $evalPend['wait_message'] !== '', 'Warte-Text');
np7_ok(str_contains(strtolower($evalPend['wait_message'] ?? ''), 'nicht kaputt')
    || str_contains(strtolower($evalPend['wait_message'] ?? ''), 'normal'), 'Warte-Text ohne Alarm');

// --- Evaluate Weg B ready ---
$evalReady = KdvWegBDnsService::evaluate('crm.kunde.test', false, [$gexIp]);
np7_ok($evalReady['dns_status'] === KdvWegBDnsService::STATUS_READY, 'Weg B ready');
np7_ok($evalReady['install_ready'] === true, 'Weg B install_ready bei GEX-IP');
np7_ok($evalReady['dns_points_to_gex'] === true, 'dns_points_to_gex');

$fields = KdvWegBDnsService::responseFields($evalPend);
np7_ok(($fields['dns_status'] ?? '') === 'pending', 'responseFields dns_status');
np7_ok(($fields['install_ready'] ?? true) === false, 'responseFields install_ready');
np7_ok(is_array($fields['dns_instructions'] ?? null), 'responseFields instructions');

// --- Shop URL + Normalisierung ---
$shopCfg = require SHOP_ROOT . '/config/app.php';
$provUrl = (string) ($shopCfg['kdv_provision_url'] ?? '');
$derivedDns = preg_match('#/api/kdv/provision/?$#i', $provUrl)
    ? (string) preg_replace('#/provision/?$#i', '/dns-check', $provUrl)
    : '';
np7_ok($derivedDns === 'https://dg.ganz-om.de/api/kdv/dns-check', 'dns-check aus provision-URL ableitbar');
$shopStripeSrc = (string) file_get_contents(SHOP_ROOT . '/src/ShopStripe.php');
np7_ok(str_contains($shopStripeSrc, 'kdvDnsCheckUrl'), 'ShopStripe kdvDnsCheckUrl');
np7_ok(str_contains($shopStripeSrc, 'refreshDnsFromSession'), 'ShopStripe refreshDnsFromSession');

$normPend = ShopStripe::normalizeProvisionResponse([
    'customer_id' => 7,
    'domain' => 'crm.kunde.test',
    'install_url' => 'https://crm.kunde.test/install.php',
    'auto_subdomain' => false,
    'dns_status' => 'pending',
    'install_ready' => false,
    'dns_instructions' => $instr,
]);
np7_ok($normPend['install_ready'] === false, 'Shop: pending → install_ready false');
np7_ok(($normPend['dns_status'] ?? '') === 'pending', 'Shop: dns_status pending');

$normA = ShopStripe::normalizeProvisionResponse([
    'customer_id' => 42,
    'domain' => '42.ganz-soft.de',
    'auto_subdomain' => true,
]);
np7_ok($normA['install_ready'] === true, 'Shop: Auto-Host → install_ready');
np7_ok(($normA['dns_status'] ?? '') === 'managed', 'Shop: Auto-Host → managed');

// --- Quelltext-Guards ---
$svcSrc = (string) file_get_contents($root . '/src/Kdv/KdvWegBDnsService.php');
np7_ok(str_contains($svcSrc, 'checkAndAdvance'), 'Service checkAndAdvance');
np7_ok(str_contains($svcSrc, 'buildInstructions'), 'Service buildInstructions');

$apiSrc = (string) file_get_contents($root . '/src/Kdv/KdvProvisionApi.php');
np7_ok(str_contains($apiSrc, 'handleDnsCheck'), 'API handleDnsCheck');

$idxSrc = (string) file_get_contents($root . '/index.php');
np7_ok(str_contains($idxSrc, "/api/kdv/dns-check"), 'index Route dns-check');
np7_ok(str_contains($idxSrc, "dns_check"), 'KDV UI Action dns_check');

$viewSrc = (string) file_get_contents($root . '/views/modules/kdv-kunde-form.php');
np7_ok(str_contains($viewSrc, 'kdv-dns-warte'), 'KDV Warte-Panel');
np7_ok(
    str_contains($viewSrc, 'labelDnsCheck') || str_contains($viewSrc, 'DNS prüfen'),
    'KDV Button DNS prüfen'
);
np7_ok(!str_contains($viewSrc, 'NP7'), 'keine Plan-Codes in KDV-View');

$shopView = (string) file_get_contents($root . '/shop/views/checkout-success.php');
np7_ok(
    str_contains($shopView, 'labelDnsPendingTitle')
        || str_contains($shopView, 'DNS noch ausstehend')
        || str_contains($shopView, 'Domain noch nicht verbunden'),
    'Shop Wartezustand'
);
np7_ok(
    str_contains($shopView, 'labelDnsCheck') || str_contains($shopView, 'DNS prüfen'),
    'Shop DNS prüfen'
);
$shopCopy = (string) file_get_contents($root . '/shop/src/ShopNeukundeCopy.php');
np7_ok(
    str_contains($shopView, 'nicht kaputt') || str_contains($shopCopy, 'nicht kaputt'),
    'Shop: nicht kaputt'
);
np7_ok(!str_contains($shopView, 'NP7'), 'keine Plan-Codes in Shop-Success');

$shopIdx = (string) file_get_contents($root . '/shop/index.php');
np7_ok(str_contains($shopIdx, '/checkout/dns-check'), 'Shop Route dns-check');

echo $fail === 0 ? "\nNP7 selftest OK\n" : "\nNP7 selftest FAIL ($fail)\n";
exit($fail === 0 ? 0 : 1);
