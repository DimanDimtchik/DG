<?php
declare(strict_types=1);

/**
 * DS7 — Install-Wizard Abfrage/Bestätigung + Info-Texte Auto-Subdomain (offline).
 *
 *   php bin/kunde-subdomain-ds7-selftest.php
 *
 * Kein DNS, keine DB, kein Browser.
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

function ds7_ok(bool $cond, string $msg, mixed $detail = null): void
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

// --- resolveCrmHost ---
ds7_ok(
    InstallKundeSubdomainWizard::resolveCrmHost(['domain' => '42.ganz-soft.de'], []) === '42.ganz-soft.de',
    'prefill domain wins'
);
ds7_ok(
    InstallKundeSubdomainWizard::resolveCrmHost([], ['HTTP_HOST' => '99.ganz-soft.de']) === '99.ganz-soft.de',
    'HTTP_HOST fallback'
);
ds7_ok(
    InstallKundeSubdomainWizard::resolveCrmHost(['domain' => 'Pending-aaaaaaaaaaaaaaaa.invalid'], ['HTTP_HOST' => '7.ganz-soft.de']) === '7.ganz-soft.de',
    'pending placeholder ignored'
);
ds7_ok(
    InstallKundeSubdomainWizard::resolveCrmHost([], []) === '',
    'empty host'
);

// --- login / auto detect ---
ds7_ok(
    InstallKundeSubdomainWizard::loginUrlForHost('42.ganz-soft.de') === 'https://42.ganz-soft.de/login',
    'loginUrlForHost'
);
ds7_ok(InstallKundeSubdomainWizard::isAutoCrmHost('42.ganz-soft.de'), 'managed auto host');
ds7_ok(!InstallKundeSubdomainWizard::isAutoCrmHost('firma.de'), 'customer fqdn not auto');
ds7_ok(!InstallKundeSubdomainWizard::isAutoCrmHost('shop.ganz-soft.de'), 'reserved not auto');

// --- texts (auto host) ---
$autoTexts = InstallKundeSubdomainWizard::textsForHost('42.ganz-soft.de');
ds7_ok($autoTexts['auto_host'] === true, 'texts auto_host');
ds7_ok($autoTexts['host'] === '42.ganz-soft.de', 'texts host');
ds7_ok($autoTexts['login_url'] === 'https://42.ganz-soft.de/login', 'texts login_url');
ds7_ok(str_contains($autoTexts['radio_label'], 'Keine eigene Domain'), 'radio label');
ds7_ok(str_contains($autoTexts['info_body'], '42.ganz-soft.de'), 'info body has host');
ds7_ok(str_contains($autoTexts['confirm_label'], '42.ganz-soft.de'), 'confirm has host');
ds7_ok(str_contains($autoTexts['success_body'], 'https://42.ganz-soft.de/login'), 'success has login');
ds7_ok(!str_contains($autoTexts['info_body'], 'DS7'), 'no plan code in info');
ds7_ok(!str_contains($autoTexts['confirm_label'], 'DS7'), 'no plan code in confirm');
ds7_ok(!str_contains($autoTexts['success_body'], 'DS7'), 'no plan code in success');

// --- texts (unknown / localhost) ---
$generic = InstallKundeSubdomainWizard::textsForHost('localhost');
ds7_ok($generic['auto_host'] === false, 'localhost not auto');
ds7_ok(str_contains($generic['example_host'], 'ganz-soft.de'), 'example host uses base');
ds7_ok(str_contains($generic['info_body'], 'Nummer.'), 'generic info mentions form');
ds7_ok($generic['login_url'] === '', 'generic no login_url');

// --- validateStep ---
ds7_ok(
    InstallKundeSubdomainWizard::validateStep(['has_domain' => '1']) === [],
    'own domain no confirm needed'
);
$missing = InstallKundeSubdomainWizard::validateStep(['has_domain' => '0']);
ds7_ok($missing !== [] && str_contains($missing[0], 'bestätigen'), 'auto path requires confirm', $missing);
ds7_ok(
    InstallKundeSubdomainWizard::validateStep(['has_domain' => '0', 'auto_crm_confirm' => '1']) === [],
    'auto path with confirm ok'
);

ds7_ok(InstallKundeSubdomainWizard::wantsAutoCrm([]), 'empty migration wants auto');
ds7_ok(InstallKundeSubdomainWizard::wantsAutoCrm(['has_domain' => false]), 'has_domain false wants auto');
ds7_ok(!InstallKundeSubdomainWizard::wantsAutoCrm(['has_domain' => true]), 'has_domain true no auto');

// --- Source wiring ---
$wizardSrc = (string) file_get_contents(DG_ROOT . '/src/Install/InstallKundeSubdomainWizard.php');
ds7_ok(str_contains($wizardSrc, 'function textsForHost'), 'helper textsForHost');
ds7_ok(str_contains($wizardSrc, 'function validateStep'), 'helper validateStep');
// Docblock darf DS7 nennen — Endnutzer-Strings nicht:
ds7_ok(!preg_match('/[\'"][^\'"]*DS7[^\'"]*[\'"]/', $wizardSrc), 'no DS7 in quoted user strings');

$installSrc = (string) file_get_contents(DG_ROOT . '/bin/install.php');
ds7_ok(str_contains($installSrc, 'InstallKundeSubdomainWizard'), 'install uses helper');
ds7_ok(str_contains($installSrc, 'auto_crm_confirm'), 'install confirm field');
ds7_ok(str_contains($installSrc, 'auto-crm-details'), 'install auto info block');
ds7_ok(str_contains($installSrc, 'success_title'), 'install success CRM block');
ds7_ok(!str_contains($installSrc, 'DS7'), 'no plan code in install.php');
ds7_ok(!str_contains($installSrc, 'Nein, ich brauche eine neue Domain'), 'old misleading radio removed');

$autoloadSrc = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
ds7_ok(str_contains($autoloadSrc, 'InstallKundeSubdomainWizard'), 'autoload maps helper');

$deploySrc = (string) file_get_contents(DG_ROOT . '/src/Kdv/KdvDeployService.php');
ds7_ok(str_contains($deploySrc, "'domain' => KdvKundeSubdomain::normalizeHostname"), 'deploy prefill writes domain');

if ($fail > 0) {
    fwrite(STDERR, "kunde-subdomain-ds7-selftest: {$fail} Fehler\n");
    exit(1);
}

echo "kunde-subdomain-ds7-selftest: OK\n";
exit(0);
