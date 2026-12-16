<?php
declare(strict_types=1);

/**
 * DS4 — KDV-Gates/UI: Auto-Host erlauben · Provision ohne Kunden-FQDN (offline).
 *
 *   php bin/kunde-subdomain-ds4-selftest.php
 *
 * Kein DNS, keine DB, kein KAS live.
 *
 * @see docs/KUNDE-SUBDOMAIN-REST-PLAN.md
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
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
require_once DG_ROOT . '/src/autoload.php';

$fail = 0;

function ds4_ok(bool $cond, string $msg, mixed $detail = null): void
{
    global $fail;
    if (!$cond) {
        $fail++;
    }
    $suffix = $detail !== null
        ? ' → ' . json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        : '';
    echo ($cond ? 'OK  ' : 'FAIL') . '  ' . $msg . $suffix . "\n";
}

KdvKundeSubdomain::useConfigForTests(null);

// --- Helpers ---
$pending = KdvProvisionApi::pendingDomainPlaceholder();
ds4_ok(KdvKundeSubdomain::isPendingPlaceholder($pending), 'pending placeholder detected', $pending);
ds4_ok(!KdvKundeSubdomain::isPendingPlaceholder('42.ganz-soft.de'), 'real host not pending');
ds4_ok(KdvKundeSubdomain::isManagedAutoHost('42.ganz-soft.de'), 'managed auto host');
ds4_ok(KdvKundeSubdomain::isManagedAutoHost('42.ganz-soft.de', 42), 'managed auto host matches id');
ds4_ok(!KdvKundeSubdomain::isManagedAutoHost('42.ganz-soft.de', 7), 'managed auto host wrong id');
ds4_ok(!KdvKundeSubdomain::isManagedAutoHost('firma.de'), 'customer fqdn not auto');
ds4_ok(!KdvKundeSubdomain::isManagedAutoHost('shop.ganz-soft.de'), 'reserved label not auto');
ds4_ok(KdvKundeSubdomain::wantsAutoSubdomain(''), 'empty wants auto');
ds4_ok(KdvKundeSubdomain::wantsAutoSubdomain($pending), 'pending wants auto');
ds4_ok(KdvKundeSubdomain::wantsAutoSubdomain('99.ganz-soft.de', 99), 'assigned auto wants auto');
ds4_ok(!KdvKundeSubdomain::wantsAutoSubdomain('kunde.example'), 'fqdn no auto');

$resolvedEmpty = KdvProvisionGateService::resolveAutoDomain(42, '');
ds4_ok($resolvedEmpty['wants_auto'] === true, 'resolve empty wants_auto');
ds4_ok($resolvedEmpty['domain'] === '42.ganz-soft.de', 'resolve empty domain', $resolvedEmpty);
ds4_ok($resolvedEmpty['error'] === null, 'resolve empty no error');

$resolvedPending = KdvProvisionGateService::resolveAutoDomain(7, $pending);
ds4_ok($resolvedPending['domain'] === '7.ganz-soft.de', 'resolve pending');

$resolvedFqdn = KdvProvisionGateService::resolveAutoDomain(1, 'firma.de');
ds4_ok($resolvedFqdn['wants_auto'] === false, 'resolve fqdn no auto');

$noId = KdvProvisionGateService::resolveAutoDomain(0, '');
ds4_ok($noId['wants_auto'] === true && $noId['error'] !== null, 'resolve without id errors');

// --- Gate evaluate: empty domain → G4 ok, G7 skipped ---
$customerAuto = [
    'id' => 42,
    'domain' => '',
    'status' => 'neu',
    'firm_slot_status' => 'active',
    'firm_relation' => 'standalone',
    'related_customer_id' => 0,
    'kas_login' => '',
];
$gateAuto = KdvProvisionGateService::evaluate($customerAuto, [
    'mode' => 'manual',
    'kas_login' => '',
    'kas_pass' => '',
]);
ds4_ok(!empty($gateAuto['auto_subdomain']), 'gate auto_subdomain flag');
ds4_ok(($gateAuto['effective_domain'] ?? '') === '42.ganz-soft.de', 'gate effective_domain');
$codesAuto = array_map(static fn (array $f): string => (string) ($f['code'] ?? ''), $gateAuto['failures'] ?? []);
ds4_ok(!in_array('G4', $codesAuto, true), 'gate empty domain no G4', $codesAuto);
ds4_ok(!in_array('G7', $codesAuto, true), 'gate auto skips G7', $codesAuto);
ds4_ok(!in_array('D1', $codesAuto, true), 'gate auto skips D1', $codesAuto);
ds4_ok(!empty($gateAuto['ok']), 'gate auto ok without KAS', $gateAuto['failures'] ?? []);

$customerFqdn = [
    'id' => 10,
    'domain' => 'kunde.example',
    'status' => 'neu',
    'firm_slot_status' => 'active',
    'firm_relation' => 'standalone',
    'related_customer_id' => 0,
    'kas_login' => '',
];
$gateFqdn = KdvProvisionGateService::evaluate($customerFqdn, [
    'mode' => 'manual',
    'kas_login' => '',
    'kas_pass' => '',
]);
ds4_ok(empty($gateFqdn['auto_subdomain']), 'fqdn not auto_subdomain');
$codesFqdn = array_map(static fn (array $f): string => (string) ($f['code'] ?? ''), $gateFqdn['failures'] ?? []);
// KB13: Default-Engine GEX — Custom-FQDN ohne KAS ok; G7 nur bei engine=kas
ds4_ok(!in_array('G7', $codesFqdn, true), 'fqdn GEX-default skips G7', $codesFqdn);
ds4_ok(($gateFqdn['engine'] ?? '') === 'gex', 'fqdn default engine gex');
$gateFqdnKas = KdvProvisionGateService::evaluate($customerFqdn, [
    'mode' => 'manual',
    'engine' => 'kas',
    'kas_login' => '',
    'kas_pass' => '',
]);
$codesFqdnKas = array_map(static fn (array $f): string => (string) ($f['code'] ?? ''), $gateFqdnKas['failures'] ?? []);
ds4_ok(in_array('G7', $codesFqdnKas, true), 'fqdn legacy kas needs G7', $codesFqdnKas);

$customerAssigned = $customerAuto;
$customerAssigned['domain'] = '42.ganz-soft.de';
$gateAssigned = KdvProvisionGateService::evaluate($customerAssigned, ['mode' => 'manual']);
ds4_ok(!empty($gateAssigned['auto_subdomain']), 'assigned auto host flagged');
ds4_ok(!empty($gateAssigned['ok']), 'assigned auto host gate ok');

// --- UI / source wiring ---
$formSrc = (string) file_get_contents(DG_ROOT . '/views/modules/kdv-kunde-form.php');
ds4_ok(str_contains($formSrc, 'leer lassen'), 'kunde-form hint leer lassen');
ds4_ok(!preg_match('/name="domain"[^>]*\brequired\b/', $formSrc), 'domain input not required');
ds4_ok(str_contains($formSrc, 'KdvKundeSubdomain'), 'kunde-form uses KdvKundeSubdomain');
ds4_ok(!str_contains($formSrc, 'DS4'), 'no plan code in kunde-form');

$provSrc = (string) file_get_contents(DG_ROOT . '/views/modules/kdv-provision.php');
ds4_ok(
    str_contains($provSrc, 'GEX-Bereitstellung planen') || str_contains($provSrc, 'Adresse zuweisen'),
    'provision UI auto/GEX path'
);
ds4_ok(str_contains($provSrc, 'wantsAutoSubdomain'), 'provision UI detects auto');
ds4_ok(!str_contains($provSrc, 'DS4'), 'no plan code in provision view');

$gateSrc = (string) file_get_contents(DG_ROOT . '/src/Kdv/KdvProvisionGateService.php');
ds4_ok(str_contains($gateSrc, 'resolveAutoDomain'), 'gate has resolveAutoDomain');
ds4_ok(str_contains($gateSrc, 'auto_subdomain'), 'gate returns auto_subdomain');
ds4_ok(str_contains($gateSrc, 'applyAutoDomainAfterInsert'), 'gate run assigns auto domain');

$repoSrc = (string) file_get_contents(DG_ROOT . '/src/Kdv/KdvCustomerRepository.php');
ds4_ok(str_contains($repoSrc, 'needsAutoAssign'), 'repository auto-assign on empty domain');
ds4_ok(str_contains($repoSrc, 'pendingDomainPlaceholder'), 'repository pending placeholder');

$subSrc = (string) file_get_contents(DG_ROOT . '/src/Kdv/KdvKundeSubdomain.php');
ds4_ok(str_contains($subSrc, 'function wantsAutoSubdomain'), 'wantsAutoSubdomain helper');
ds4_ok(str_contains($subSrc, 'function isManagedAutoHost'), 'isManagedAutoHost helper');

if ($fail > 0) {
    fwrite(STDERR, "kunde-subdomain-ds4-selftest: {$fail} Fehler\n");
    exit(1);
}

echo "kunde-subdomain-ds4-selftest: OK\n";
exit(0);
