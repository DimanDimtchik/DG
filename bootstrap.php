<?php
declare(strict_types=1);

/**
 * Shared-Core-Boot:
 * - DG_ROOT = Code (dieser Ordner; auf GEX45 = /var/www/dg-crm/shared)
 * - DG_INSTANCE_ROOT = Instanz-Hülle (Locals, logs, storage-Symlink)
 * All-Inkl Full-Tree: ohne gesetzte Instanz → DG_INSTANCE_ROOT = DG_ROOT.
 * Spec: docs/SHARED-CORE-REST-PLAN.md SC2a
 */

define('DG_ROOT', __DIR__);

if (!defined('DG_INSTANCE_ROOT')) {
    $fromServer = isset($_SERVER['DG_INSTANCE_ROOT']) ? trim((string) $_SERVER['DG_INSTANCE_ROOT']) : '';
    $fromEnv = getenv('DG_INSTANCE_ROOT');
    $fromEnv = is_string($fromEnv) ? trim($fromEnv) : '';
    $candidate = $fromServer !== '' ? $fromServer : $fromEnv;

    if ($candidate !== '') {
        define('DG_INSTANCE_ROOT', rtrim(str_replace('\\', '/', $candidate), '/'));
    } elseif (
        is_readable(DG_ROOT . '/config/database.local.php')
        || is_readable(DG_ROOT . '/config/users.php')
        || is_dir(DG_ROOT . '/storage')
    ) {
        // Klassisches Full-Tree (All-Inkl): Locals liegen unter dem Codebaum.
        define('DG_INSTANCE_ROOT', DG_ROOT);
    } else {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        echo "DG_INSTANCE_ROOT fehlt. Shared Core braucht nginx/CLI-Param oder Full-Tree-Locals.\n";
        exit(1);
    }
}

if (!defined('DG_STORAGE')) {
    define('DG_STORAGE', DG_INSTANCE_ROOT . '/storage');
}

/**
 * Pfad unter Shared/Code (DG_ROOT).
 */
function dg_shared_path(string $rel = ''): string
{
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    return $rel === '' ? DG_ROOT : DG_ROOT . '/' . $rel;
}

/**
 * Pfad unter der Instanz-Hülle (Locals, logs).
 */
function dg_instance_path(string $rel = ''): string
{
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    return $rel === '' ? DG_INSTANCE_ROOT : DG_INSTANCE_ROOT . '/' . $rel;
}

/**
 * Pfad unter Instanz-Storage (Belege, Medien, State).
 */
function dg_storage_path(string $rel = ''): string
{
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    return $rel === '' ? DG_STORAGE : DG_STORAGE . '/' . $rel;
}

$composerAutoload = DG_ROOT . '/vendor/autoload.php';
if (is_readable($composerAutoload)) {
    require_once $composerAutoload;
}

require_once DG_ROOT . '/src/autoload.php';
require_once DG_ROOT . '/src/App.php';
require_once DG_ROOT . '/src/Ui/crm-page-registry-pages.php';

App::boot();
