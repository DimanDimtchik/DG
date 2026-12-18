<?php
declare(strict_types=1);

/**
 * NP9 — Smoke Weg A: öffentliche https://{id}.ganz-soft.de/install.php öffnet Wizard.
 *
 *   php bin/np9-weg-a-install-smoke.php
 *   php bin/np9-weg-a-install-smoke.php --offline-only
 *   NP9_PROBE_ID=99990 php bin/np9-weg-a-install-smoke.php
 *
 * Abnahme ohne Tricks: System-DNS + HTTPS-URL (kein Hosts, kein SSH-Tunnel, kein Host-Header).
 *
 * @see docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md NP9
 */

$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
require_once DG_ROOT . '/src/autoload.php';

$fail = 0;
$offlineOnly = in_array('--offline-only', $argv ?? [], true)
    || getenv('NP9_OFFLINE_ONLY') === '1';

$probeId = (int) (getenv('NP9_PROBE_ID') ?: '99990');
if ($probeId < 1) {
    $probeId = 99990;
}

/** @var list<string> */
$expectIps = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) (getenv('NP9_EXPECT_IP') ?: '2.29.242.28'))
)));

function np9_ok(bool $cond, string $msg, mixed $detail = null): void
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

function np9_note(string $msg): void
{
    echo 'NOTE ' . $msg . "\n";
}

KdvKundeSubdomain::useConfigForTests(null);

echo "== Offline: Weg A Install-URL ==\n";

$payload = KdvProvisionApi::autoDomainPayload($probeId);
$host = (string) ($payload['domain'] ?? '');
$installUrl = 'https://' . $host . '/install.php';
np9_ok($host === KdvKundeSubdomain::hostnameForId($probeId), 'auto host formula', $host);
np9_ok(($payload['auto_subdomain'] ?? false) === true, 'auto_subdomain');
np9_ok(str_ends_with($installUrl, '/install.php'), 'install_url shape', $installUrl);

$sh = (string) file_get_contents(DG_ROOT . '/bin/gex-provision-kunde-instance.sh');
np9_ok(str_contains($sh, 'sudo -n tee'), 'Shell: nginx via sudo tee');
np9_ok(str_contains($sh, 'sudo -n php') || str_contains($sh, 'sudo -n "${PHP_BIN}"'), 'Shell: MariaDB-Apply via sudo php');
np9_ok(str_contains($sh, 'chown deploy:www-data'), 'Shell: Locals für FPM chown');

$deploy = (string) file_get_contents(DG_ROOT . '/bin/deploy-shared-core.sh');
np9_ok(!str_contains($deploy, "--exclude 'deploy/shared-core/'"), 'Deploy: Vorlagen nicht ausgeschlossen');
np9_ok(str_contains($deploy, 'deploy/shared-core'), 'Deploy: tar enthält deploy/shared-core');

$tplNginx = DG_ROOT . '/deploy/shared-core/nginx-instance.conf.example';
$tplInstall = DG_ROOT . '/deploy/shared-core/public-install.php.example';
np9_ok(is_readable($tplNginx), 'nginx-Vorlage lokal');
np9_ok(is_readable($tplInstall), 'public-install Vorlage lokal');

$mdb = (string) file_get_contents(DG_ROOT . '/src/Kdv/KdvGexMariaDbProvision.php');
np9_ok(str_contains($mdb, 'array_merge($empty'), 'MariaDB: Fehler via array_merge (nicht +)');

if ($offlineOnly) {
    np9_note('Live-Checks übersprungen (--offline-only).');
    if ($fail > 0) {
        fwrite(STDERR, "np9-weg-a-install-smoke: {$fail} Fehler (offline)\n");
        exit(1);
    }
    echo "np9-weg-a-install-smoke: OK (offline-only)\n";
    exit(0);
}

echo "== Live: öffentliches DNS {$host} → GEX ==\n";

$resolveA = static function (string $hostname): array {
    $ips = [];
    $sys = @gethostbynamel($hostname);
    if (is_array($sys)) {
        foreach ($sys as $ip) {
            $ips[] = (string) $ip;
        }
    }
    $dohUrl = 'https://cloudflare-dns.com/dns-query?name=' . rawurlencode($hostname) . '&type=A';
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 8,
            'header' => "Accept: application/dns-json\r\nUser-Agent: DG-NP9-Smoke\r\n",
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

    return array_values(array_unique($ips));
};

$resolved = $resolveA($host);
np9_ok($resolved !== [], 'DNS A vorhanden', $resolved === [] ? 'empty' : $resolved);

$hitsGex = false;
foreach ($resolved as $ip) {
    if (in_array($ip, $expectIps, true)) {
        $hitsGex = true;
        break;
    }
}
np9_ok($hitsGex, 'DNS → GEX (Wildcard/öffentlich)', ['resolved' => $resolved, 'expect' => $expectIps]);

echo "== Live: öffentliche HTTPS {$installUrl} (ohne Host-Header-Trick) ==\n";

$status = null;
$body = '';
$error = null;
if ($hitsGex) {
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 20,
            'ignore_errors' => true,
            'follow_location' => 1,
            'header' => "User-Agent: DG-NP9-Smoke\r\nAccept: text/html\r\n",
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);
    $raw = @file_get_contents($installUrl, false, $ctx);
    $headers = $http_response_header ?? [];
    foreach ($headers as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m) === 1) {
            $status = (int) $m[1];
        }
    }
    if (is_string($raw)) {
        $body = $raw;
    } else {
        $error = 'unreachable or TLS failure';
    }
} else {
    $error = 'skipped: DNS not on GEX';
}

np9_ok($status === 200, 'HTTPS /install.php → 200', [
    'url' => $installUrl,
    'status' => $status,
    'error' => $error,
]);
np9_ok(
    str_contains($body, 'CRM Installation') && (str_contains($body, 'Schritt') || str_contains($body, 'Datenbank')),
    'Wizard-HTML (kein Gesperrt)',
    $status === 200 ? 'title/markers' : 'no body'
);
np9_ok(
    !str_contains($body, 'Installation bereits abgeschlossen'),
    'nicht gesperrt (.installed fehlt)'
);
np9_ok(
    str_contains($body, 'use_prepared_db') && str_contains($body, 'bereits vorbereitet'),
    'vorbereitete DB im Wizard'
);
np9_ok(!preg_match('/\bNP9\b|\bNP[0-9]+\b|\bDS[0-9]+\b/', $body), 'keine Plan-Codes in Wizard-HTML');

if ($status === 200) {
    np9_note('Öffentliche Install-URL (Smoke): ' . $installUrl);
}

if ($fail > 0) {
    fwrite(STDERR, "np9-weg-a-install-smoke: {$fail} Fehler\n");
    exit(1);
}

echo "np9-weg-a-install-smoke: OK\n";
exit(0);
