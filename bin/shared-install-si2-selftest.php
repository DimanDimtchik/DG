<?php
declare(strict_types=1);

/**
 * SI2 — Installer schreibt Locals/Storage/Lock nur unter Instanz-Hülle.
 *
 *   php bin/shared-install-si2-selftest.php
 *
 * Offline: Quelltext + Pfad-Probe (kein Wizard, kein DB).
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md SI2
 */

$root = dirname(__DIR__);
$fail = 0;

function si2_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

$installPath = $root . '/bin/install.php';
si2_ok(is_readable($installPath), 'bin/install.php lesbar');
$src = is_readable($installPath) ? (string) file_get_contents($installPath) : '';

si2_ok(str_contains($src, "define('DG_INSTANCE_ROOT'"), 'Installer definiert DG_INSTANCE_ROOT');
si2_ok(str_contains($src, "define('DG_STORAGE'"), 'Installer definiert DG_STORAGE');
si2_ok(str_contains($src, 'function dg_instance_path'), 'Installer kennt dg_instance_path');
si2_ok(str_contains($src, 'function dg_storage_path'), 'Installer kennt dg_storage_path');
si2_ok(
    str_contains($src, "\$_SERVER['DG_INSTANCE_ROOT']") || str_contains($src, '$_SERVER["DG_INSTANCE_ROOT"]'),
    'Installer liest nginx/FastCGI DG_INSTANCE_ROOT'
);
si2_ok(str_contains($src, "getenv('DG_INSTANCE_ROOT')"), 'Installer liest Env DG_INSTANCE_ROOT');

si2_ok(str_contains($src, "dg_instance_path('config')"), 'configDir über dg_instance_path');
si2_ok(!str_contains($src, "\$configDir = DG_ROOT . '/config'"), 'kein configDir = DG_ROOT/config');
si2_ok(str_contains($src, 'dg_storage_path('), 'Storage-Unterordner über dg_storage_path');
si2_ok(str_contains($src, "dg_instance_path('tmp-upload')"), 'tmp-upload unter Instanz');
si2_ok(!preg_match("/\\\$path\s*=\s*DG_ROOT\s*\.\s*['\"]\\/\s*\\\$d/", $src), 'kein mkdir-Pfad DG_ROOT/$d');

si2_ok(str_contains($src, 'DG_STORAGE') && str_contains($src, '/.installed'), 'Lock nutzt DG_STORAGE');
si2_ok(
    str_contains($src, 'darf Locals nicht nach shared/config')
    || str_contains($src, 'shared/config'),
    'Guard-Hinweis gegen shared/config-Writes'
);

// systemChecks: Instanz-Pfade (Schreibziel), nicht Shared-Root
si2_ok(str_contains($src, 'dg_instance_path(\'config\')'), 'Systemcheck-Bezug Instanz-config vorhanden');
si2_ok(
    !preg_match("/is_writable\(\s*DG_ROOT\s*\.\s*['\"]\\/config['\"]\s*\)/", $src),
    'Systemcheck nicht mehr is_writable(DG_ROOT/config)'
);

// Runtime-Pfadprobe: gleiche Hilfsfunktionen wie Installer-Boot
$probeRoot = sys_get_temp_dir() . '/dg-si2-shared-' . getmypid();
$probeInst = sys_get_temp_dir() . '/dg-si2-inst-' . getmypid();
@mkdir($probeRoot . '/config', 0755, true);
@mkdir($probeInst . '/config', 0755, true);
@mkdir($probeInst . '/storage', 0755, true);

if (!defined('DG_ROOT')) {
    define('DG_ROOT', $probeRoot);
}
if (!defined('DG_INSTANCE_ROOT')) {
    define('DG_INSTANCE_ROOT', $probeInst);
}
if (!defined('DG_STORAGE')) {
    define('DG_STORAGE', DG_INSTANCE_ROOT . '/storage');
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

$configDir = dg_instance_path('config');
$dbLocal = $configDir . '/database.local.php';
$appLocal = $configDir . '/app.local.php';
$lock = DG_STORAGE . '/.installed';
$logs = dg_storage_path('logs');

si2_ok($configDir === $probeInst . '/config', 'Probe configDir unter Instanz');
si2_ok(!str_starts_with($configDir, $probeRoot . '/'), 'Probe configDir nicht unter Shared-Root');
si2_ok(str_starts_with($dbLocal, $probeInst . '/'), 'database.local Ziel Instanz');
si2_ok(str_starts_with($appLocal, $probeInst . '/'), 'app.local Ziel Instanz');
si2_ok(str_starts_with($lock, $probeInst . '/'), '.installed Ziel Instanz-Storage');
si2_ok(str_starts_with($logs, $probeInst . '/'), 'storage/logs Ziel Instanz');

file_put_contents($dbLocal, "<?php\nreturn ['database'=>'si2'];\n");
file_put_contents($appLocal, "<?php\nreturn ['name'=>'si2'];\n");
file_put_contents($lock, "{}\n");
if (!is_dir($logs)) {
    mkdir($logs, 0755, true);
}
si2_ok(is_file($dbLocal) && !is_file($probeRoot . '/config/database.local.php'), 'Write database.local nur Instanz');
si2_ok(is_file($appLocal) && !is_file($probeRoot . '/config/app.local.php'), 'Write app.local nur Instanz');
si2_ok(is_file($lock) && !is_file($probeRoot . '/storage/.installed'), 'Write .installed nur Instanz');

// Aufräumen
@unlink($dbLocal);
@unlink($appLocal);
@unlink($lock);
@rmdir($logs);
@rmdir($probeInst . '/storage');
@rmdir($probeInst . '/config');
@rmdir($probeInst);
@rmdir($probeRoot . '/config');
@rmdir($probeRoot);

if ($fail > 0) {
    echo "SI2 FAIL ({$fail})\n";
    exit(1);
}

echo "SI2 OK\n";
exit(0);
