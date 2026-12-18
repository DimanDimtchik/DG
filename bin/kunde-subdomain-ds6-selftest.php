<?php
declare(strict_types=1);

/**
 * DS6 — GEX-Provision-Pfad: Hülle + vHost/Cert-Plan (offline, kein Live).
 *
 *   php bin/kunde-subdomain-ds6-selftest.php
 *
 * Kein DNS, kein nginx, kein certbot, kein KAS.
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

function ds6_ok(bool $cond, string $msg, mixed $detail = null): void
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

KdvKundeSubdomain::useConfigForTests([
    'base_domain' => 'ganz-soft.de',
    'reserved_labels' => ['www', 'shop', 'dg'],
]);

// --- Vorlagen ---
$nginxTpl = DG_ROOT . '/deploy/shared-core/nginx-instance.conf.example';
$publicTpl = DG_ROOT . '/deploy/shared-core/public-index.php.example';
$installTpl = dirname($publicTpl) . '/public-install.php.example';
$script = DG_ROOT . '/bin/gex-provision-kunde-instance.sh';
ds6_ok(is_readable($nginxTpl), 'nginx-instance.conf.example lesbar');
ds6_ok(is_readable($publicTpl), 'public-index.php.example lesbar');
ds6_ok(is_readable($installTpl), 'public-install.php.example lesbar');
ds6_ok(is_readable($script), 'gex-provision-kunde-instance.sh lesbar');

$nginxBody = is_readable($nginxTpl) ? (string) file_get_contents($nginxTpl) : '';
ds6_ok(str_contains($nginxBody, '__FQDN__'), 'nginx Vorlage Platzhalter FQDN');
ds6_ok(str_contains($nginxBody, '__INSTANCE_ROOT__'), 'nginx Vorlage INSTANCE_ROOT');
ds6_ok(str_contains($nginxBody, '__SHARED_ROOT__'), 'nginx Vorlage SHARED_ROOT');
ds6_ok(str_contains($nginxBody, 'DG_INSTANCE_ROOT'), 'nginx fastcgi DG_INSTANCE_ROOT');
ds6_ok(str_contains($nginxBody, 'DG_SHARED_ROOT'), 'nginx fastcgi DG_SHARED_ROOT');
ds6_ok(!str_contains($nginxBody, 'root /var/www/dg-crm/shared'), 'nginx ohne Shared als root');

$shBody = is_readable($script) ? (string) file_get_contents($script) : '';
ds6_ok(str_contains($shBody, '--apply'), 'Skript kennt --apply');
ds6_ok(str_contains($shBody, '--tls'), 'Skript kennt --tls');
ds6_ok(str_contains($shBody, 'DRY-RUN') || str_contains($shBody, 'dry-run'), 'Skript Dry-Run Default');
ds6_ok(!str_contains($shBody, 'kasapi'), 'Skript ohne KAS-API');
ds6_ok(str_contains($shBody, 'public-install.php.example'), 'Skript kennt public-install Stub');
ds6_ok(str_contains($shBody, 'public/install.php'), 'Skript kopiert public/install.php');

// --- Plan Auto-Host ---
$plan = KdvGexProvisionService::buildPlan('42.ganz-soft.de', ['customer_id' => 42]);
ds6_ok(!empty($plan['ok']), 'Plan 42.ganz-soft.de ok', $plan['error'] ?? null);
ds6_ok(($plan['fqdn'] ?? '') === '42.ganz-soft.de', 'Plan fqdn');
ds6_ok(($plan['login_url'] ?? '') === 'https://42.ganz-soft.de/login', 'login_url');
ds6_ok(($plan['install_url'] ?? '') === 'https://42.ganz-soft.de/install.php', 'install_url');
ds6_ok(($plan['instance_root'] ?? '') === '/var/www/dg-crm/instances/42.ganz-soft.de', 'instance_root');
ds6_ok(($plan['storage_path'] ?? '') === '/mnt/data/crm-storage/42.ganz-soft.de', 'storage_path');
ds6_ok(($plan['db_name_hint'] ?? '') === 'dg_42_ganz_soft_de', 'db_name_hint');
ds6_ok(($plan['applied'] ?? true) === false, 'Plan ohne apply');
ds6_ok(str_contains((string) ($plan['nginx_conf'] ?? ''), 'server_name 42.ganz-soft.de'), 'nginx render server_name');
ds6_ok(str_contains((string) ($plan['nginx_conf'] ?? ''), '/var/www/dg-crm/instances/42.ganz-soft.de/public'), 'nginx render root');
ds6_ok(str_contains((string) ($plan['nginx_conf'] ?? ''), 'unix:/run/php/php8.5-fpm.sock'), 'nginx php8.5-fpm');
ds6_ok(($plan['certbot_cmd'] ?? '') === 'certbot --nginx -d 42.ganz-soft.de', 'certbot cmd');
ds6_ok(is_array($plan['steps'] ?? null) && count($plan['steps']) >= 4, 'Plan steps vorhanden');

$byId = KdvGexProvisionService::buildPlanForCustomerId(7);
ds6_ok(!empty($byId['ok']), 'Plan forCustomerId 7');
ds6_ok(($byId['fqdn'] ?? '') === '7.ganz-soft.de', 'hostname from id');

// --- Guards ---
$badOps = KdvGexProvisionService::buildPlan('shop.ganz-soft.de');
ds6_ok(empty($badOps['ok']), 'Ops-Host abgelehnt', $badOps['error'] ?? null);

$mismatch = KdvGexProvisionService::buildPlan('99.ganz-soft.de', ['customer_id' => 42]);
ds6_ok(empty($mismatch['ok']), 'ID/FQDN mismatch abgelehnt');

$apex = KdvGexProvisionService::buildPlan('ganz-soft.de');
ds6_ok(empty($apex['ok']), 'Apex abgelehnt');

ds6_ok(
    KdvGexProvisionService::databaseNameForFqdn('12.ganz-soft.de') === 'dg_12_ganz_soft_de',
    'databaseNameForFqdn'
);

// --- Apply in Temp (ohne nginx/certbot) ---
$tmp = sys_get_temp_dir() . '/dg-ds6-' . bin2hex(random_bytes(4));
$crm = $tmp . '/dg-crm';
$storage = $tmp . '/crm-storage';
$nginxA = $tmp . '/sites-available';
$nginxE = $tmp . '/sites-enabled';
mkdir($crm . '/instances', 0777, true);
mkdir($storage, 0777, true);
mkdir($nginxA, 0777, true);
mkdir($nginxE, 0777, true);

$applied = KdvGexProvisionService::buildPlan('42.ganz-soft.de', [
    'customer_id' => 42,
    'crm_root' => $crm,
    'shared_root' => $crm . '/shared',
    'storage_root' => $storage,
    'nginx_available' => $nginxA,
    'nginx_enabled' => $nginxE,
    'apply' => true,
    'tls' => false,
    // Offline: Locals schreiben ohne echten MariaDB-Admin (NP4 Server-Pfad = Live)
    'mariadb_skip_server' => true,
]);
ds6_ok(!empty($applied['ok']), 'Temp apply ok', $applied['error'] ?? null);
ds6_ok(!empty($applied['applied']), 'Temp applied flag');
$inst = (string) ($applied['instance_root'] ?? ($crm . '/instances/42.ganz-soft.de'));
$storageLink = $inst . '/storage';
ds6_ok(is_dir($inst . '/public'), 'Temp public/');
ds6_ok(is_dir($inst . '/config'), 'Temp config/');
ds6_ok(is_readable($inst . '/public/index.php'), 'Temp public/index.php');
ds6_ok(is_readable($inst . '/public/install.php'), 'Temp public/install.php');
ds6_ok(is_dir((string) ($applied['storage_path'] ?? ($storage . '/42.ganz-soft.de'))), 'Temp storage target');
clearstatcache(true, $storageLink);
$storageOk = is_link($storageLink) || is_dir($storageLink) || file_exists($storageLink);
ds6_ok($storageOk, 'Temp storage link', [
    'path' => $storageLink,
    'is_link' => is_link($storageLink),
    'is_dir' => is_dir($storageLink),
    'exists' => file_exists($storageLink),
]);
$nginxFile = (string) ($applied['nginx_available_path'] ?? ($nginxA . '/42.ganz-soft.de'));
ds6_ok(is_readable($nginxFile), 'Temp nginx available');
$tmpNginx = is_readable($nginxFile) ? (string) file_get_contents($nginxFile) : '';
ds6_ok(str_contains($tmpNginx, 'server_name 42.ganz-soft.de'), 'Temp nginx content');

// Cleanup best-effort
$rm = static function (string $path) use (&$rm): void {
    if (is_link($path) || is_file($path)) {
        @unlink($path);

        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (scandir($path) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $rm($path . DIRECTORY_SEPARATOR . $item);
    }
    @rmdir($path);
};
$rm($tmp);

if ($fail > 0) {
    fwrite(STDERR, "kunde-subdomain-ds6-selftest: {$fail} Fehler\n");
    exit(1);
}

echo "kunde-subdomain-ds6-selftest: OK\n";
exit(0);
