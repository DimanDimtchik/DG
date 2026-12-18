<?php
declare(strict_types=1);

/**
 * NP4 — MariaDB + database.local.php für eine GEX-Instanz (CLI, von gex-provision-kunde-instance.sh).
 *
 *   php bin/gex-provision-mariadb-apply.php --fqdn 42.ganz-soft.de \
 *     --instance-root /var/www/dg-crm/instances/42.ganz-soft.de \
 *     --storage-path /mnt/data/crm-storage/42.ganz-soft.de
 *
 * Secrets werden nicht ausgegeben. Exit 0 nur bei Erfolg.
 *
 * @see docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md NP4
 */

$root = dirname(__DIR__);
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

$fqdn = '';
$instanceRoot = '';
$storagePath = '';
$crmRoot = getenv('DG_CRM_ROOT') ?: KdvGexProvisionService::DEFAULT_CRM_ROOT;
$skipServer = false;

$argvList = array_slice($argv, 1);
for ($i = 0, $n = count($argvList); $i < $n; $i++) {
    $arg = $argvList[$i];
    $next = $argvList[$i + 1] ?? null;
    switch ($arg) {
        case '--fqdn':
            $fqdn = (string) $next;
            $i++;
            break;
        case '--instance-root':
            $instanceRoot = (string) $next;
            $i++;
            break;
        case '--storage-path':
            $storagePath = (string) $next;
            $i++;
            break;
        case '--crm-root':
            $crmRoot = (string) $next;
            $i++;
            break;
        case '--skip-server':
            $skipServer = true;
            break;
        case '--help':
        case '-h':
            fwrite(STDOUT, "Usage: php bin/gex-provision-mariadb-apply.php --fqdn HOST --instance-root PATH --storage-path PATH [--crm-root PATH]\n");
            exit(0);
        default:
            fwrite(STDERR, "Unbekanntes Argument: {$arg}\n");
            exit(1);
    }
}

$fqdn = strtolower(trim($fqdn));
if ($fqdn === '' || $instanceRoot === '' || $storagePath === '') {
    fwrite(STDERR, "Fehler: --fqdn, --instance-root und --storage-path sind Pflicht.\n");
    exit(1);
}

$result = KdvGexMariaDbProvision::ensureForInstance($fqdn, $instanceRoot, $storagePath, [
    'crm_root' => $crmRoot,
    'skip_server' => $skipServer,
]);

// Niemals Passwort ausgeben — nur Statuszeile.
$line = (!empty($result['ok']) ? 'OK' : 'FAIL')
    . ' MariaDB/Locals'
    . ' db=' . ($result['db_name'] ?? '')
    . ' · ' . ($result['detail'] ?? ($result['error'] ?? ''));
fwrite((!empty($result['ok']) ? STDOUT : STDERR), $line . "\n");

exit(!empty($result['ok']) ? 0 : 1);
