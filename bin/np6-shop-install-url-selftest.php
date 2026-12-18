<?php
declare(strict_types=1);

/**
 * NP6 — Shop bezahlt → Provision idempotent + Install-URL (offline Selftest).
 *
 *   php bin/np6-shop-install-url-selftest.php
 *
 * Kein Stripe-Live, kein KDV-HTTP. Prüft Schlüssel, Install-URL-Normalisierung,
 * Idempotenz (Session + PaymentIntent) und gespeicherte Antwort.
 *
 * @see docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md NP6
 */

$root = dirname(__DIR__);
$fail = 0;

function np6_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

if (!defined('SHOP_ROOT')) {
    define('SHOP_ROOT', $root . '/shop');
}
require_once SHOP_ROOT . '/src/ShopApp.php';
require_once SHOP_ROOT . '/src/ShopStripe.php';

$tmpDir = sys_get_temp_dir() . '/dg-np6-' . bin2hex(random_bytes(4));
@mkdir($tmpDir, 0750, true);
$logPath = $tmpDir . '/stripe-provisions.json';
ShopStripe::useProvisionLogPathForTests($logPath);

// --- Install-URL Extraktion ---
np6_ok(
    ShopStripe::extractInstallUrl(['install_url' => 'https://12345.ganz-soft.de/install.php'])
        === 'https://12345.ganz-soft.de/install.php',
    'extractInstallUrl: explizite install_url'
);
np6_ok(
    ShopStripe::extractInstallUrl(['domain' => '12345.ganz-soft.de'])
        === 'https://12345.ganz-soft.de/install.php',
    'extractInstallUrl: Domain-Fallback'
);
np6_ok(
    ShopStripe::extractInstallUrl(['domain' => 'https://crm.example.de/'])
        === 'https://crm.example.de/install.php',
    'extractInstallUrl: Domain mit Schema'
);
np6_ok(ShopStripe::extractInstallUrl([]) === '', 'extractInstallUrl: leer ohne Domain');

$norm = ShopStripe::normalizeProvisionResponse([
    'customer_id' => '42',
    'domain' => '42.ganz-soft.de',
    'login_url' => 'https://42.ganz-soft.de/login',
]);
np6_ok(($norm['install_url'] ?? '') === 'https://42.ganz-soft.de/install.php', 'normalize: install_url ergänzt');
np6_ok((int) ($norm['customer_id'] ?? 0) === 42, 'normalize: customer_id int');

// --- Idempotenz-Schlüssel ---
$session = [
    'id' => 'cs_test_abc123',
    'payment_intent' => 'pi_test_xyz789',
    'subscription' => 'sub_test_sub001',
    'metadata' => [
        'company_name' => 'Test GmbH',
        'contact_email' => 'test@example.com',
        'domain' => '',
        'tariff' => 'basic',
        'billing_cycle' => 'monatlich',
        'monthly_price' => '29.9',
    ],
    'customer' => 'cus_test',
];
$keys = ShopStripe::idempotencyKeysFromSession($session);
np6_ok(in_array('cs_test_abc123', $keys, true), 'Keys enthalten Session');
np6_ok(in_array('pi_test_xyz789', $keys, true), 'Keys enthalten PaymentIntent');
np6_ok(in_array('sub_test_sub001', $keys, true), 'Keys enthalten Subscription');
np6_ok(count($keys) === 3, 'genau 3 Idempotenz-Keys');

// Ungültige IDs ignorieren
$badKeys = ShopStripe::idempotencyKeysFromSession([
    'id' => 'not-a-session',
    'payment_intent' => 'evil',
    'subscription' => '',
]);
np6_ok($badKeys === [], 'ungültige Keys verworfen');

// --- Idempotenz: gespeicherte Antwort zurück (ohne zweiten KDV-Call) ---
$fakeResponse = [
    'success' => true,
    'customer_id' => 99901,
    'domain' => '99901.ganz-soft.de',
    'login_url' => 'https://99901.ganz-soft.de/login',
    'install_url' => 'https://99901.ganz-soft.de/install.php',
];

// mark via Reflection auf private markProvisioned — oder öffentlichen Pfad:
// provisionFromSession mit bereits gesetztem Log simulieren durch direkten Write + zweiten Aufruf.
$record = [
    'at' => date('c'),
    'keys' => $keys,
    'customer_id' => 99901,
    'install_url' => $fakeResponse['install_url'],
    'domain' => $fakeResponse['domain'],
    'response' => $fakeResponse,
];
$log = [];
foreach ($keys as $k) {
    $log[$k] = $record;
}
file_put_contents($logPath, json_encode($log, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

$first = ShopStripe::provisionFromSession($session);
np6_ok(!empty($first['ok']), 'Idempotent-Hit ok');
np6_ok(!empty($first['response']['idempotent']), 'Flag idempotent');
np6_ok(
    ($first['response']['install_url'] ?? '') === 'https://99901.ganz-soft.de/install.php',
    'Idempotent liefert install_url'
);
np6_ok((int) ($first['response']['customer_id'] ?? 0) === 99901, 'Idempotent liefert customer_id');

// Treffer nur über PaymentIntent (andere Session-ID, gleiches PI)
$altSession = $session;
$altSession['id'] = 'cs_test_other999';
$viaPi = ShopStripe::provisionFromSession($altSession);
np6_ok(!empty($viaPi['ok']) && !empty($viaPi['response']['idempotent']), 'Idempotent über PaymentIntent');
np6_ok(
    ($viaPi['response']['install_url'] ?? '') === 'https://99901.ganz-soft.de/install.php',
    'PaymentIntent-Hit behält Install-URL'
);

// Success-View: Install-CTA vor Login (Quelltext-Check)
$view = (string) file_get_contents(SHOP_ROOT . '/views/checkout-success.php');
np6_ok(str_contains($view, 'installUrl'), 'Success-View kennt installUrl');
np6_ok(
    str_contains($view, 'Zur Installation') || str_contains($view, 'labelInstallCta'),
    'Success-View CTA Installation'
);
$ctaPos = strpos($view, 'labelInstallCta');
if ($ctaPos === false) {
    $ctaPos = strpos($view, 'Zur Installation');
}
$loginPos = strpos($view, 'Zur CRM-Anmeldung');
np6_ok(
    $ctaPos !== false && $loginPos !== false && $ctaPos < $loginPos,
    'Install-CTA vor Login-CTA'
);

$index = (string) file_get_contents(SHOP_ROOT . '/index.php');
np6_ok(str_contains($index, 'extractInstallUrl'), 'Success-Handler nutzt extractInstallUrl');
np6_ok(str_contains($index, "'installUrl'"), 'Success-Handler übergibt installUrl');

ShopStripe::useProvisionLogPathForTests(null);
@unlink($logPath);
@rmdir($tmpDir);

if ($fail > 0) {
    echo "\nNP6 Selftest: {$fail} Fehler\n";
    exit(1);
}
echo "\nNP6 Selftest: OK\n";
exit(0);
