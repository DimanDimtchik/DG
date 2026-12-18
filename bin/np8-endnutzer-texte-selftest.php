<?php
declare(strict_types=1);

/**
 * NP8 — Endnutzer-Texte Shop/KDV/Mail (offline Selftest).
 *
 *   php bin/np8-endnutzer-texte-selftest.php
 *
 * Kein SMTP, kein Stripe, kein Live-DNS.
 *
 * @see docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md NP8
 */

$root = dirname(__DIR__);
$fail = 0;

function np8_ok(bool $cond, string $msg): void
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
require_once SHOP_ROOT . '/src/ShopNeukundeCopy.php';

// --- Statische CRM-Texte ohne Plan-Codes ---
foreach (KdvNeukundeCopy::allStaticTexts() as $i => $text) {
    np8_ok($text !== '', "CRM-Text #{$i} nicht leer");
    np8_ok(!KdvNeukundeCopy::containsPlanCode($text), "CRM-Text #{$i} ohne Plan-Code");
}

// --- Shop-Texte abgestimmt ---
foreach (ShopNeukundeCopy::allStaticTexts() as $i => $text) {
    np8_ok($text !== '', "Shop-Text #{$i} nicht leer");
    np8_ok(!ShopNeukundeCopy::containsPlanCode($text), "Shop-Text #{$i} ohne Plan-Code");
}
np8_ok(
    ShopNeukundeCopy::paidInstallReady() === KdvNeukundeCopy::shopPaidInstallReady(),
    'Shop/CRM Install-ready Text gleich'
);
np8_ok(
    ShopNeukundeCopy::paidDnsPending() === KdvNeukundeCopy::shopPaidDnsPending(),
    'Shop/CRM DNS-pending Text gleich'
);
np8_ok(
    ShopNeukundeCopy::labelInstallCta() === KdvNeukundeCopy::labelInstallCta(),
    'CTA-Label gleich'
);

// --- Kundenhinweis Ready / DNS ---
$msgReady = KdvNeukundeCopy::customerMessageFromProvision([
    'domain' => '42.ganz-soft.de',
    'install_ready' => true,
    'dns_status' => 'managed',
]);
np8_ok(str_contains($msgReady, 'Installationsseite'), 'customer_message ready nennt Installationsseite');
np8_ok(!KdvNeukundeCopy::containsPlanCode($msgReady), 'customer_message ready ohne Plan-Code');

$msgDns = KdvNeukundeCopy::customerMessageFromProvision([
    'domain' => 'crm.kunde.test',
    'install_ready' => false,
    'dns_status' => 'pending',
]);
np8_ok(str_contains(mb_strtolower($msgDns), 'dns'), 'customer_message pending erwähnt DNS');
np8_ok(str_contains($msgDns, 'nicht kaputt'), 'customer_message pending: nicht kaputt');
np8_ok(!KdvNeukundeCopy::containsPlanCode($msgDns), 'customer_message pending ohne Plan-Code');

// --- Mail HTML: Ready ---
$htmlReady = KdvNeukundeCopy::mailHtml([
    'company' => 'Demo GmbH',
    'name' => 'Max',
    'domain' => '42.ganz-soft.de',
    'install_url' => 'https://42.ganz-soft.de/install.php',
    'activate_url' => 'https://42.ganz-soft.de/konto-aktivieren?token=demo',
    'login_url' => 'https://42.ganz-soft.de/login',
    'install_ready' => true,
]);
np8_ok(str_contains($htmlReady, 'konto-aktivieren?token=demo'), 'Mail ready enthält Aktivierungs-URL');
np8_ok(str_contains($htmlReady, KdvNeukundeCopy::labelActivateCta()), 'Mail ready enthält Passwort-CTA');
np8_ok(str_contains($htmlReady, 'ohne Anmeldung gesperrt'), 'Mail ready: Install ohne Login gesperrt');
np8_ok(!KdvNeukundeCopy::containsPlanCode(strip_tags($htmlReady)), 'Mail ready ohne Plan-Code');

$htmlReadyLegacy = KdvNeukundeCopy::mailHtml([
    'company' => 'Demo GmbH',
    'name' => 'Max',
    'domain' => '42.ganz-soft.de',
    'install_url' => 'https://42.ganz-soft.de/install.php',
    'login_url' => 'https://42.ganz-soft.de/login',
    'install_ready' => true,
]);
np8_ok(str_contains($htmlReadyLegacy, 'https://42.ganz-soft.de/install.php'), 'Mail legacy: Install-URL');
np8_ok(str_contains($htmlReadyLegacy, KdvNeukundeCopy::labelInstallCta()), 'Mail legacy: Install-CTA');
np8_ok(
    KdvNeukundeCopy::mailSubject('Demo GmbH') === 'Ihr CRM für Demo GmbH — nächste Schritte',
    'Mail-Betreff'
);

// --- Mail HTML: DNS pending + Anleitung ---
$htmlDns = KdvNeukundeCopy::mailHtml([
    'company' => 'Kunde AG',
    'name' => 'Erika',
    'domain' => 'crm.kunde.test',
    'install_url' => 'https://crm.kunde.test/install.php',
    'install_ready' => false,
    'wait_message' => KdvNeukundeCopy::dnsWaitFallback(),
    'dns_instructions' => [
        'summary' => 'Setzen Sie den A-Record für crm.kunde.test auf 2.29.242.28.',
        'steps' => [
            'Öffnen Sie die DNS-Verwaltung bei Ihrem Domain-Anbieter.',
            'Legen Sie einen A-Eintrag an.',
        ],
        'ipv4' => '2.29.242.28',
        'ipv6' => '',
    ],
]);
np8_ok(str_contains($htmlDns, KdvNeukundeCopy::labelDnsPendingTitle()), 'Mail DNS: Titel');
np8_ok(str_contains($htmlDns, '2.29.242.28'), 'Mail DNS: IPv4');
np8_ok(str_contains($htmlDns, 'https://crm.kunde.test/install.php'), 'Mail DNS: Install-Link trotzdem');
np8_ok(str_contains($htmlDns, 'nicht kaputt'), 'Mail DNS: Warte-Hinweis');
np8_ok(!KdvNeukundeCopy::containsPlanCode(strip_tags($htmlDns)), 'Mail DNS ohne Plan-Code');

// --- Mail-Versand idempotent (Hooks) ---
$sentLog = [];
$marked = [];
KdvNeukundeMail::useSenderForTests(static function (string $to, string $subject, string $html, array $attachments) use (&$sentLog): void {
    $sentLog[] = ['to' => $to, 'subject' => $subject, 'html' => $html];
});
KdvNeukundeMail::useAlreadySentForTests(static function (int $id) use (&$marked): bool {
    return isset($marked[$id]);
});
KdvNeukundeMail::useMarkSentForTests(static function (int $id) use (&$marked): void {
    $marked[$id] = true;
});

$customer = [
    'company_name' => 'Hook GmbH',
    'contact_name' => 'Test',
    'contact_email' => 'kunde@example.test',
    'domain' => '99.ganz-soft.de',
];
$prov = [
    'gex_applied' => true,
    'domain' => '99.ganz-soft.de',
    'install_url' => 'https://99.ganz-soft.de/install.php',
    'login_url' => 'https://99.ganz-soft.de/login',
    'install_ready' => true,
    'dns_status' => 'managed',
];
$r1 = KdvNeukundeMail::sendAfterProvisionIfNeeded(99, $customer, $prov);
np8_ok(!empty($r1['sent']) && empty($r1['skipped']), 'Mail 1. Lauf gesendet');
np8_ok(count($sentLog) === 1, 'Sender 1× aufgerufen');
$r2 = KdvNeukundeMail::sendAfterProvisionIfNeeded(99, $customer, $prov);
np8_ok(empty($r2['sent']) && !empty($r2['skipped']), 'Mail 2. Lauf idempotent übersprungen');
np8_ok(count($sentLog) === 1, 'Sender nicht erneut');

$dry = KdvNeukundeMail::sendAfterProvisionIfNeeded(100, $customer, [
    'gex_applied' => false,
    'install_url' => 'https://x.test/install.php',
]);
np8_ok(!empty($dry['skipped']) && empty($dry['sent']), 'Dry-Run keine Mail');

KdvNeukundeMail::resetTestHooks();

// --- Plan-Code-Detektor Sanity ---
np8_ok(KdvNeukundeCopy::containsPlanCode('Bitte NP8 beachten'), 'Detektor findet NP8');
np8_ok(KdvNeukundeCopy::containsPlanCode('GEX-Hülle angelegt'), 'Detektor findet GEX-Hülle');
np8_ok(!KdvNeukundeCopy::containsPlanCode('Öffnen Sie die Installationsseite.'), 'Detektor lässt Normaltext');

if ($fail > 0) {
    echo "\nNP8 FAIL ({$fail})\n";
    exit(1);
}
echo "\nNP8 OK\n";
exit(0);
