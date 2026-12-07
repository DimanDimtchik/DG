<?php
declare(strict_types=1);

/**
 * DS8 Ops — einmalig: A-Record Testlabel → GEX via KAS-API.
 *
 *   php bin/ds8-kas-dns-smoke-label.php
 *   DS8_PROBE_ID=99999 DS8_EXPECT_IP=2.29.242.28 php bin/ds8-kas-dns-smoke-label.php
 *
 * Liest config/kas.local.php (oder DS8_KAS_CONFIG). Gibt keine Secrets aus.
 * Nur numerisches Label unter ganz-soft.de. Kein Wildcard.
 */
$probeId = (int) (getenv('DS8_PROBE_ID') ?: '99999');
$expectIp = (string) (getenv('DS8_EXPECT_IP') ?: '2.29.242.28');
$zone = (string) (getenv('DS8_ZONE') ?: 'ganz-soft.de.');
$base = (string) (getenv('DS8_BASE_DOMAIN') ?: 'ganz-soft.de');

if ($probeId < 1) {
    fwrite(STDERR, "FAIL invalid probe id\n");
    exit(1);
}

$label = (string) $probeId;
$host = $label . '.' . $base;
$configPath = getenv('DS8_KAS_CONFIG') ?: '';
if ($configPath === '') {
    $candidates = [
        dirname(__DIR__) . '/config/kas.local.php',
        '/var/www/dg-crm/instances/dg.ganz-om.de/config/kas.local.php',
        '/var/www/dg-crm/instances/ganz-soft.de/config/kas.local.php',
        '/var/www/dg-crm/instances/dg.ganz-soft.de/config/kas.local.php',
    ];
    foreach ($candidates as $cand) {
        if (is_readable($cand)) {
            $configPath = $cand;
            break;
        }
    }
}
if ($configPath === '' || !is_readable($configPath)) {
    fwrite(STDERR, "FAIL kas.local.php not found\n");
    exit(1);
}

$cfg = require $configPath;
if (!is_array($cfg)) {
    fwrite(STDERR, "FAIL kas config not array\n");
    exit(1);
}

$login = trim((string) ($cfg['kas_login'] ?? $cfg['login'] ?? ''));
$pass = trim((string) ($cfg['kas_auth_data'] ?? $cfg['kas_pass'] ?? $cfg['password'] ?? $cfg['auth_data'] ?? ''));
if ($login === '' || $pass === '') {
    fwrite(STDERR, "FAIL kas credentials incomplete (keys only checked)\n");
    exit(1);
}

echo "OK  config=" . basename(dirname($configPath)) . "/kas.local.php login_set=yes\n";
echo "OK  target host={$host} A={$expectIp} zone={$zone}\n";

if (!class_exists(SoapClient::class)) {
    fwrite(STDERR, "FAIL SoapClient missing (php-soap)\n");
    exit(1);
}

$authClient = new SoapClient('https://kasapi.kasserver.com/soap/wsdl/KasAuth.wsdl', [
    'exceptions' => true,
    'connection_timeout' => 30,
]);
$token = $authClient->KasAuth(json_encode([
    'kas_login' => $login,
    'kas_auth_type' => 'plain',
    'kas_auth_data' => $pass,
    'session_lifetime' => 600,
    'session_update_lifetime' => 'Y',
]));
if (!is_string($token) || $token === '') {
    fwrite(STDERR, "FAIL KasAuth empty token\n");
    exit(1);
}
echo "OK  KasAuth\n";

$api = new SoapClient('https://kasapi.kasserver.com/soap/wsdl/KasApi.wsdl', [
    'exceptions' => true,
    'connection_timeout' => 30,
]);

$kasCall = static function (string $action, array $params) use ($api, $login, $token): mixed {
    $response = $api->KasApi(json_encode([
        'kas_login' => $login,
        'kas_auth_type' => 'session',
        'kas_auth_data' => $token,
        'kas_action' => $action,
        'KasRequestParams' => $params,
    ]));
    if (is_array($response) && isset($response['Response']['ReturnInfo'])) {
        return $response['Response']['ReturnInfo'];
    }
    return $response;
};

echo "OK  KasApi ready\n";
sleep(2);

$existing = $kasCall('get_dns_settings', ['zone_host' => $zone]);
$records = [];
if (is_array($existing)) {
    if (isset($existing['Response']['ReturnInfo']) && is_array($existing['Response']['ReturnInfo'])) {
        $payload = $existing['Response']['ReturnInfo'];
    } else {
        $payload = $existing;
    }
    $records = array_is_list($payload) ? $payload : [$payload];
}
echo "OK  DNS zone records loaded count=" . count($records) . "\n";
sleep(2);

$normalizeName = static function (string $name) use ($base): string {
    $name = strtolower(trim($name));
    $name = rtrim($name, '.');
    $suffix = '.' . $base;
    if ($name === $base || $name === '') {
        return '';
    }
    if (str_ends_with($name, $suffix)) {
        $name = substr($name, 0, -strlen($suffix));
    }
    return $name;
};

$foundId = null;
$foundType = null;
$foundData = null;
foreach ($records as $rec) {
    if (!is_array($rec)) {
        continue;
    }
    $name = $normalizeName((string) ($rec['record_name'] ?? $rec['name'] ?? ''));
    if ($name !== $label) {
        continue;
    }
    $foundId = (string) ($rec['record_id'] ?? $rec['id'] ?? '');
    $foundType = strtoupper((string) ($rec['record_type'] ?? $rec['type'] ?? ''));
    $foundData = (string) ($rec['record_data'] ?? $rec['data'] ?? '');
    break;
}

if ($foundId !== null && $foundId !== '') {
    echo "OK  existing record id={$foundId} type={$foundType} data={$foundData}\n";
    if ($foundType === 'A' && $foundData === $expectIp) {
        echo "OK  already correct — nothing to change\n";
        echo "DONE {$host} → {$expectIp}\n";
        exit(0);
    }
    // update in place when possible
    try {
        $kasCall('update_dns_settings', [
            'record_id' => $foundId,
            'record_name' => $label,
            'record_data' => $expectIp,
            'record_aux' => 0,
        ]);
        echo "OK  update_dns_settings → A {$expectIp}\n";
        echo "DONE {$host} → {$expectIp}\n";
        exit(0);
    } catch (Throwable $e) {
        // type change may require delete+add
        echo "NOTE update failed: " . $e->getMessage() . "\n";
        try {
            $kasCall('delete_dns_settings', ['record_id' => $foundId]);
            echo "OK  deleted old record id={$foundId}\n";
        } catch (Throwable $e2) {
            fwrite(STDERR, "FAIL delete old: " . $e2->getMessage() . "\n");
            exit(1);
        }
    }
} else {
    echo "OK  no existing label record — will add\n";
}

try {
    $kasCall('add_dns_settings', [
        'zone_host' => $zone,
        'record_type' => 'A',
        'record_name' => $label,
        'record_data' => $expectIp,
        'record_aux' => 0,
    ]);
    echo "OK  add_dns_settings A {$label} → {$expectIp}\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL add_dns_settings: " . $e->getMessage() . "\n");
    exit(1);
}

echo "DONE {$host} → {$expectIp}\n";
exit(0);
