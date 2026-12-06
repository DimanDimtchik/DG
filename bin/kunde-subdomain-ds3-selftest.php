<?php
declare(strict_types=1);

/**
 * DS3 — Shop/API leere Domain → Auto-Host · website_intent=false · Login-URL (offline).
 *
 *   php bin/kunde-subdomain-ds3-selftest.php
 *
 * Kein DNS, keine DB, kein Stripe live.
 *
 * @see docs/KUNDE-SUBDOMAIN-REST-PLAN.md
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

$fail = 0;

function ds3_ok(bool $cond, string $msg, mixed $detail = null): void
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

// --- prepareRequest: empty domain → auto ---
$auto = KdvProvisionApi::prepareRequest([
    'company_name' => 'Muster GmbH',
    'domain' => '',
    'contact_email' => 'a@example.com',
    'website_intent' => true, // muss ignoriert / false werden
]);
ds3_ok($auto['auto_assign'] === true, 'empty domain auto_assign');
ds3_ok($auto['website_intent'] === false, 'empty domain forces website_intent=false');
ds3_ok($auto['domain_input'] === '', 'domain_input empty');

$withDomain = KdvProvisionApi::prepareRequest([
    'company_name' => 'Muster GmbH',
    'domain' => 'Firma.Example',
    'contact_email' => 'a@example.com',
    'website_intent' => true,
]);
ds3_ok($withDomain['auto_assign'] === false, 'fqdn no auto_assign');
ds3_ok($withDomain['website_intent'] === true, 'fqdn keeps website_intent');
ds3_ok($withDomain['domain_input'] === 'firma.example', 'domain lowercased');

$missingCompany = false;
try {
    KdvProvisionApi::prepareRequest(['domain' => '', 'contact_email' => 'a@example.com']);
} catch (InvalidArgumentException) {
    $missingCompany = true;
}
ds3_ok($missingCompany, 'company_name required');

$missingEmail = false;
try {
    KdvProvisionApi::prepareRequest(['company_name' => 'X', 'domain' => '']);
} catch (InvalidArgumentException) {
    $missingEmail = true;
}
ds3_ok($missingEmail, 'contact_email required');

// --- Helpers ---
ds3_ok(KdvProvisionApi::shouldAutoAssignDomain('') === true, 'shouldAutoAssign empty');
ds3_ok(KdvProvisionApi::shouldAutoAssignDomain('a.de') === false, 'shouldAutoAssign fqdn');
ds3_ok(KdvProvisionApi::resolveWebsiteIntent('', true) === false, 'resolveWebsiteIntent empty');
ds3_ok(KdvProvisionApi::resolveWebsiteIntent('a.de', true) === true, 'resolveWebsiteIntent set');
ds3_ok(KdvProvisionApi::resolveWebsiteIntent('a.de', false) === false, 'resolveWebsiteIntent false');

$pending = KdvProvisionApi::pendingDomainPlaceholder();
ds3_ok(
    (bool) preg_match('/^pending-[a-f0-9]{16}\.invalid$/', $pending),
    'pending placeholder format',
    $pending
);

$payload = KdvProvisionApi::autoDomainPayload(42);
ds3_ok($payload['domain'] === '42.ganz-soft.de', 'autoDomainPayload domain');
ds3_ok($payload['login_url'] === 'https://42.ganz-soft.de/login', 'autoDomainPayload login_url');
ds3_ok($payload['auto_subdomain'] === true, 'autoDomainPayload flag');
ds3_ok($payload['website_intent'] === false, 'autoDomainPayload website_intent');

ds3_ok(
    KdvProvisionApi::loginUrlForDomain('https://WWW.Demo.example:443/x') === 'https://demo.example/login',
    'loginUrlForDomain normalizes'
);

$notes = KdvProvisionApi::encodeProvisionNotes('', [], false, true);
ds3_ok(is_string($notes) && str_contains((string) $notes, '"auto_subdomain":true'), 'notes auto_subdomain');
ds3_ok(is_string($notes) && str_contains((string) $notes, '"website_intent":false'), 'notes website_intent false');

// --- Source wiring (API + Shop) ---
$apiSrc = (string) file_get_contents(DG_ROOT . '/src/Kdv/KdvProvisionApi.php');
ds3_ok(str_contains($apiSrc, 'KdvKundeSubdomain'), 'ProvisionApi uses KdvKundeSubdomain');
ds3_ok(!str_contains($apiSrc, "domain ist erforderlich."), 'no hard 422 empty domain');
ds3_ok(str_contains($apiSrc, 'applyAutoDomainAfterInsert'), 'applyAutoDomainAfterInsert present');
ds3_ok(str_contains($apiSrc, "'login_url'"), 'response login_url');
ds3_ok(str_contains($apiSrc, 'shouldAutoAssignDomain'), 'shouldAutoAssignDomain helper');

$repoSrc = (string) file_get_contents(DG_ROOT . '/src/Kdv/KdvCustomerRepository.php');
ds3_ok(str_contains($repoSrc, 'function updateDomain'), 'updateDomain helper');

$stripeSrc = (string) file_get_contents(DG_ROOT . '/shop/src/ShopStripe.php');
ds3_ok(str_contains($stripeSrc, 'website_intent'), 'ShopStripe passes website_intent');

$successView = (string) file_get_contents(DG_ROOT . '/shop/views/checkout-success.php');
ds3_ok(str_contains($successView, 'loginUrl'), 'checkout-success shows loginUrl');
ds3_ok(str_contains($successView, 'crmDomain'), 'checkout-success shows crmDomain');
ds3_ok(!str_contains($successView, 'DS3'), 'no plan code in shop success view');

$indexSrc = (string) file_get_contents(DG_ROOT . '/shop/index.php');
ds3_ok(str_contains($indexSrc, "'website_intent' => \$form['domain'] !== ''"), 'shop payload website_intent');

if ($fail > 0) {
    fwrite(STDERR, "kunde-subdomain-ds3-selftest: {$fail} Fehler\n");
    exit(1);
}

echo "kunde-subdomain-ds3-selftest: OK\n";
exit(0);
