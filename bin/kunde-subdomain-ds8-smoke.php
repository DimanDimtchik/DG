<?php
declare(strict_types=1);

/**
 * DS8 — Smoke: leerer Domainwunsch → Host lebt · /login · Kunde sieht URL.
 *
 *   php bin/kunde-subdomain-ds8-smoke.php
 *   php bin/kunde-subdomain-ds8-smoke.php --offline-only
 *   DS8_PROBE_ID=99999 php bin/kunde-subdomain-ds8-smoke.php
 *
 * Offline: API/Shop/Wizard zeigen login_url (kein Stripe, keine DB).
 * Live: DNS für {id}.ganz-soft.de → GEX · HTTPS /login erreichbar.
 *
 * @see docs/KUNDE-SUBDOMAIN-REST-PLAN.md
 * @see docs/KUNDE-SUBDOMAIN-DS5-DNS-TLS.md
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

$fail = 0;
$offlineOnly = in_array('--offline-only', $argv ?? [], true)
    || getenv('DS8_OFFLINE_ONLY') === '1';

$probeId = (int) (getenv('DS8_PROBE_ID') ?: '99999');
if ($probeId < 1) {
    $probeId = 99999;
}

/** @var list<string> GEX45 A-Records (DS5 T1) */
$expectIps = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) (getenv('DS8_EXPECT_IP') ?: '2.29.242.28'))
)));

function ds8_ok(bool $cond, string $msg, mixed $detail = null): void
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

function ds8_note(string $msg): void
{
    echo 'NOTE ' . $msg . "\n";
}

KdvKundeSubdomain::useConfigForTests(null);

// ---------------------------------------------------------------------------
// A) Offline — leere Domain → Kunde sieht URL
// ---------------------------------------------------------------------------
echo "== Offline: leere Domain → Login-URL sichtbar ==\n";

$prepared = KdvProvisionApi::prepareRequest([
    'company_name' => 'Smoke DS8 GmbH',
    'domain' => '',
    'contact_email' => 'smoke-ds8@example.com',
    'website_intent' => true,
]);
ds8_ok($prepared['auto_assign'] === true, 'prepareRequest auto_assign');
ds8_ok($prepared['website_intent'] === false, 'prepareRequest website_intent=false');
ds8_ok($prepared['domain_input'] === '', 'prepareRequest domain empty');

$payload = KdvProvisionApi::autoDomainPayload($probeId);
$host = (string) $payload['domain'];
$loginUrl = (string) $payload['login_url'];
ds8_ok($host === KdvKundeSubdomain::hostnameForId($probeId), 'auto host formula', $host);
ds8_ok($loginUrl === 'https://' . $host . '/login', 'login_url shape', $loginUrl);
ds8_ok(($payload['auto_subdomain'] ?? false) === true, 'auto_subdomain flag');
ds8_ok(($payload['website_intent'] ?? true) === false, 'payload website_intent false');

$shopSuccess = (string) file_get_contents(DG_ROOT . '/shop/views/checkout-success.php');
ds8_ok(str_contains($shopSuccess, '$loginUrl'), 'checkout-success uses $loginUrl');
ds8_ok(str_contains($shopSuccess, '$crmDomain'), 'checkout-success uses $crmDomain');
ds8_ok(str_contains($shopSuccess, 'Zur CRM-Anmeldung'), 'checkout-success CTA label');
ds8_ok(!preg_match('/\bDS[0-9]+\b/', $shopSuccess), 'no plan codes in shop success');

$wizard = InstallKundeSubdomainWizard::textsForHost($host);
ds8_ok($wizard['auto_host'] === true, 'wizard auto_host');
ds8_ok($wizard['login_url'] === $loginUrl, 'wizard login_url', $wizard['login_url']);
ds8_ok(str_contains($wizard['info_body'], $host), 'wizard info shows host');
ds8_ok(str_contains($wizard['confirm_label'], $loginUrl), 'wizard confirm shows login');
ds8_ok(str_contains($wizard['success_body'], $loginUrl), 'wizard success shows login');
ds8_ok(!preg_match('/\bDS[0-9]+\b/', $wizard['info_body'] . $wizard['confirm_label'] . $wizard['success_body']), 'no plan codes in wizard texts');

$installPhp = (string) file_get_contents(DG_ROOT . '/bin/install.php');
ds8_ok(str_contains($installPhp, 'auto_crm_confirm'), 'install confirm field');
ds8_ok(str_contains($installPhp, 'InstallKundeSubdomainWizard'), 'install uses wizard helper');

if ($offlineOnly) {
    ds8_note('Live-Checks übersprungen (--offline-only).');
    if ($fail > 0) {
        fwrite(STDERR, "kunde-subdomain-ds8-smoke: {$fail} Fehler (offline)\n");
        exit(1);
    }
    echo "kunde-subdomain-ds8-smoke: OK (offline-only)\n";
    exit(0);
}

// ---------------------------------------------------------------------------
// B) Live — DNS → GEX
// ---------------------------------------------------------------------------
echo "== Live: DNS {$host} → GEX ==\n";

/**
 * A-Records: System-Resolver + optional DoH (lokaler CNAME-Cache umgehen).
 *
 * @return list<string>
 */
$resolveA = static function (string $hostname): array {
    $ips = [];
    $sys = @gethostbynamel($hostname);
    if (is_array($sys)) {
        foreach ($sys as $ip) {
            $ips[] = (string) $ip;
        }
    }
    $recs = @dns_get_record($hostname, DNS_A);
    if (is_array($recs)) {
        foreach ($recs as $rec) {
            if (!empty($rec['ip'])) {
                $ips[] = (string) $rec['ip'];
            }
        }
    }
    // Cloudflare DoH — unabhängig von Fritzbox/CNAME-Cache
    $dohUrl = 'https://cloudflare-dns.com/dns-query?name=' . rawurlencode($hostname) . '&type=A';
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 8,
            'header' => "Accept: application/dns-json\r\nUser-Agent: DG-DS8-Smoke\r\n",
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents($dohUrl, false, $ctx);
    if (is_string($raw) && $raw !== '') {
        $json = json_decode($raw, true);
        if (is_array($json) && isset($json['Answer']) && is_array($json['Answer'])) {
            foreach ($json['Answer'] as $ans) {
                if ((int) ($ans['type'] ?? 0) === 1 && !empty($ans['data'])) {
                    $ips[] = (string) $ans['data'];
                }
            }
        }
    }
    $override = trim((string) (getenv('DS8_RESOLVED_IP') ?: ''));
    if ($override !== '') {
        foreach (explode(',', $override) as $ip) {
            $ip = trim($ip);
            if ($ip !== '') {
                $ips[] = $ip;
            }
        }
    }

    return array_values(array_unique($ips));
};

$resolved = $resolveA($host);
ds8_ok($resolved !== [], 'DNS resolves A', $resolved === [] ? 'NXDOMAIN/empty' : $resolved);

$hitsGex = false;
foreach ($resolved as $ip) {
    if (in_array($ip, $expectIps, true)) {
        $hitsGex = true;
        break;
    }
}
ds8_ok($hitsGex, 'DNS points to GEX', [
    'resolved' => $resolved,
    'expect' => $expectIps,
]);

if (!$hitsGex) {
    ds8_note('Blocker: Catch-all zeigt vermutlich noch All-Inkl (CNAME w0….kasserver.com), nicht Wildcard-A → GEX.');
    ds8_note('Freigabe nötig: docs/KUNDE-SUBDOMAIN-DS5-DNS-TLS.md D5-3 (Wildcard A/AAAA → 2.29.242.28).');
    ds8_note('Optional kleiner: nur Testlabel ' . $host . ' A → GEX, dann Provision DS6 --apply --tls.');
}

// ---------------------------------------------------------------------------
// C) Live — HTTPS /login
// ---------------------------------------------------------------------------
echo "== Live: HTTPS /login ==\n";

$loginReachable = false;
$loginStatus = null;
$loginError = null;
$loginVia = null;

if ($hitsGex) {
    // Direkt gegen GEX-IP mit SNI/Host = FQDN — lokaler CNAME-Cache (All-Inkl) umgehen
    $gexIp = null;
    foreach ($resolved as $ip) {
        if (in_array($ip, $expectIps, true)) {
            $gexIp = $ip;
            break;
        }
    }
    $probeUrls = [];
    if ($gexIp !== null) {
        $probeUrls[] = ['url' => 'https://' . $gexIp . '/login', 'via' => 'gex-ip+sni'];
    }
    $probeUrls[] = ['url' => $loginUrl, 'via' => 'system-dns'];

    foreach ($probeUrls as $probe) {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 15,
                'ignore_errors' => true,
                'follow_location' => 0,
                'header' => "Host: {$host}\r\nUser-Agent: DG-DS8-Smoke\r\nAccept: text/html\r\n",
            ],
            'ssl' => [
                'peer_name' => $host,
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $body = @file_get_contents($probe['url'], false, $ctx);
        $headers = $http_response_header ?? [];
        $status = null;
        foreach ($headers as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m) === 1) {
                $status = (int) $m[1];
            }
        }
        if ($body === false && $headers === []) {
            $loginError = 'unreachable or TLS failure via ' . $probe['via'];
            continue;
        }
        // 200 Login-Form · 503 Wartung · 302→Login ok — Hauptsache Host antwortet unter FQDN
        if (in_array($status, [200, 301, 302, 303, 307, 308, 401, 403, 503], true)) {
            $loginReachable = true;
            $loginStatus = $status;
            $loginVia = $probe['via'];
            $loginError = null;
            break;
        }
        $loginError = 'unexpected status via ' . $probe['via'];
        $loginStatus = $status;
    }
} else {
    $loginError = 'skipped: DNS not on GEX';
}

ds8_ok($loginReachable, 'HTTPS /login responds on auto-host', [
    'url' => $loginUrl,
    'status' => $loginStatus,
    'via' => $loginVia,
    'error' => $loginError,
]);

if ($hitsGex && $loginReachable) {
    ds8_note('Kunde-sichtbare URL (Smoke): ' . $loginUrl);
}

// ---------------------------------------------------------------------------
if ($fail > 0) {
    fwrite(STDERR, "kunde-subdomain-ds8-smoke: {$fail} Fehler\n");
    exit(1);
}

echo "kunde-subdomain-ds8-smoke: OK\n";
exit(0);
