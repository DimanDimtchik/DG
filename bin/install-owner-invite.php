<?php
declare(strict_types=1);

/**
 * Owner-Bootstrap + Einladungs-Token für eine Instanz-Hülle (CLI).
 *
 * Isoliert von einer laufenden Betreiber-CRM-Session: setzt DG_* aus Argumenten/Env.
 *
 *   php bin/install-owner-invite.php \
 *     --email=kunde@example.de \
 *     --instance-root=/var/www/dg-crm/instances/office.example.de \
 *     --shared-root=/var/www/dg-crm/shared \
 *     --domain=office.example.de \
 *     --json
 *
 * @see docs/INSTALL-AUTH-REST-PLAN.md IA5
 */

$opts = [
    'email' => '',
    'name' => '',
    'company' => '',
    'domain' => '',
    'instance-root' => '',
    'shared-root' => '',
    'storage' => '',
    'force' => false,
    'json' => false,
];

foreach ($argv as $i => $arg) {
    if ($i === 0) {
        continue;
    }
    if ($arg === '--force') {
        $opts['force'] = true;
        continue;
    }
    if ($arg === '--json') {
        $opts['json'] = true;
        continue;
    }
    if (str_starts_with($arg, '--') && str_contains($arg, '=')) {
        [$k, $v] = explode('=', substr($arg, 2), 2);
        if (array_key_exists($k, $opts) && !is_bool($opts[$k])) {
            $opts[$k] = $v;
        }
    }
}

$sharedRoot = rtrim(str_replace('\\', '/', (string) $opts['shared-root']), '/');
if ($sharedRoot === '') {
    $sharedRoot = dirname(__DIR__);
}
$instanceRoot = rtrim(str_replace('\\', '/', (string) $opts['instance-root']), '/');
if ($instanceRoot === '') {
    $fromEnv = getenv('DG_INSTANCE_ROOT');
    $instanceRoot = is_string($fromEnv) ? rtrim(str_replace('\\', '/', $fromEnv), '/') : '';
}
$storage = rtrim(str_replace('\\', '/', (string) $opts['storage']), '/');
if ($storage === '' && $instanceRoot !== '') {
    $storage = $instanceRoot . '/storage';
}

if ($instanceRoot === '' || $storage === '') {
    fwrite(STDERR, "instance-root und storage erforderlich.\n");
    exit(2);
}

putenv('DG_INSTANCE_ROOT=' . $instanceRoot);
$_SERVER['DG_INSTANCE_ROOT'] = $instanceRoot;

if (!defined('DG_ROOT')) {
    define('DG_ROOT', $sharedRoot);
}
if (!defined('DG_INSTANCE_ROOT')) {
    define('DG_INSTANCE_ROOT', $instanceRoot);
}
if (!defined('DG_STORAGE')) {
    define('DG_STORAGE', $storage);
}

if (!function_exists('dg_instance_path')) {
    function dg_instance_path(string $rel = ''): string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');

        return $rel === '' ? DG_INSTANCE_ROOT : DG_INSTANCE_ROOT . '/' . $rel;
    }
}
if (!function_exists('dg_storage_path')) {
    function dg_storage_path(string $rel = ''): string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');

        return $rel === '' ? DG_STORAGE : DG_STORAGE . '/' . $rel;
    }
}

require_once DG_ROOT . '/src/autoload.php';

$result = InstallOwnerBootstrap::ensureOwnerInvite([
    'email' => (string) $opts['email'],
    'display_name' => (string) $opts['name'],
    'company_name' => (string) $opts['company'],
    'domain' => (string) $opts['domain'],
    'base_url' => $opts['domain'] !== '' ? ('https://' . $opts['domain']) : '',
    'force' => !empty($opts['force']),
]);

if (!empty($opts['json'])) {
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
} else {
    if (!empty($result['ok'])) {
        echo "OK  " . ($result['detail'] ?? '') . "\n";
        echo "email: " . ($result['email'] ?? '') . "\n";
        echo "activate_url: " . ($result['activate_url'] ?? '') . "\n";
        if (!empty($result['token'])) {
            echo "token: (nur einmal — siehe activate_url)\n";
        }
    } else {
        echo "FAIL " . ($result['error'] ?? 'unbekannt') . "\n";
    }
}

exit(!empty($result['ok']) ? 0 : 1);
