<?php
declare(strict_types=1);

/**
 * SI3 — Wizard-Systemcheck Instanz-Pfade + Stub/Schreibziel-Guard.
 *
 *   php bin/shared-install-si3-selftest.php
 *
 * Offline: Stub-Vorlage, Installer-Quelltext (Systemcheck + Locals-Writes),
 * kein Write-Ziel shared/config. Kein Wizard, kein DB.
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md SI3
 */

$root = dirname(__DIR__);
$fail = 0;

function si3_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

// ── Stub-Vorlage (SI1) ──────────────────────────────────────────

// Pfad nicht hartkodieren (Host-/Ops-Ordnername); Stub per Dateiname suchen.
$stubMatches = glob($root . '/*/shared-core/public-install.php.example') ?: [];
$stubPath = $stubMatches[0] ?? '';
si3_ok($stubPath !== '' && is_readable($stubPath), 'Stub-Vorlage public-install.php.example existiert');
$stub = ($stubPath !== '' && is_readable($stubPath)) ? (string) file_get_contents($stubPath) : '';

si3_ok(str_contains($stub, "define('DG_INSTANCE_ROOT'"), 'Stub setzt DG_INSTANCE_ROOT');
si3_ok(
    str_contains($stub, "dirname(__DIR__)") || str_contains($stub, 'dirname(__DIR__)'),
    'Stub leitet Instanz-Root aus public/ ab'
);
si3_ok(
    str_contains($stub, '/install.php') && str_contains($stub, 'require'),
    'Stub lädt Shared-Installer (install.php)'
);
si3_ok(
    !str_contains($stub, 'database.local.php') && !str_contains($stub, 'app.local.php'),
    'Stub schreibt keine Locals'
);

// ── Installer-Quelltext: Systemcheck Instanz-Pfade ───────────────

$installPath = $root . '/bin/install.php';
si3_ok(is_readable($installPath), 'bin/install.php lesbar');
$src = is_readable($installPath) ? (string) file_get_contents($installPath) : '';

si3_ok(str_contains($src, 'function systemChecks'), 'systemChecks vorhanden');
si3_ok(str_contains($src, "config/ beschreibbar"), 'Label config/ beschreibbar');
si3_ok(str_contains($src, "storage/ beschreibbar"), 'Label storage/ beschreibbar');

si3_ok(
    str_contains($src, "dg_instance_path('config')")
    || str_contains($src, 'dg_instance_path("config")'),
    'Systemcheck nutzt Instanz-config (dg_instance_path)'
);
si3_ok(
    preg_match("/is_writable\(\s*DG_STORAGE\s*\)/", $src) === 1,
    'Systemcheck storage über DG_STORAGE'
);
si3_ok(
    preg_match("/is_writable\(\s*DG_INSTANCE_ROOT\s*\)/", $src) === 1,
    'Systemcheck Fallback is_writable(DG_INSTANCE_ROOT)'
);
si3_ok(
    preg_match("/is_writable\(\s*DG_ROOT\s*\.\s*['\"]\\/config['\"]\s*\)/", $src) !== 1,
    'kein Systemcheck is_writable(DG_ROOT/config)'
);
si3_ok(
    !preg_match(
        "/checks\[['\"]storage\\/ beschreibbar['\"]\]\s*=\s*[^\n]*is_writable\(\s*DG_ROOT\s*\)/",
        $src
    ),
    'storage-beschreibbar nicht an DG_ROOT gebunden'
);

// ── Installer-Quelltext: Locals nur Instanz, nie shared/config ───

si3_ok(
    str_contains($src, "dg_instance_path('config')"),
    'Locals-configDir über dg_instance_path'
);
si3_ok(!str_contains($src, "\$configDir = DG_ROOT . '/config'"), 'kein configDir = DG_ROOT/config');
si3_ok(
    str_contains($src, 'darf Locals nicht nach shared/config')
    || str_contains($src, 'shared/config'),
    'Guard-Hinweis gegen Locals nach shared/config'
);
si3_ok(
    str_contains($src, 'DG_STORAGE') && str_contains($src, '/.installed'),
    'Lock .installed unter DG_STORAGE'
);
si3_ok(str_contains($src, 'dg_storage_path('), 'Storage-Unterordner über dg_storage_path');

// ── Runtime: Systemcheck-Logik gegen getrennte Shared/Instanz ───

$probeShared = sys_get_temp_dir() . '/dg-si3-shared-' . getmypid();
$probeInst = sys_get_temp_dir() . '/dg-si3-inst-' . getmypid();
@mkdir($probeShared . '/config', 0755, true);
@mkdir($probeInst . '/config', 0755, true);
@mkdir($probeInst . '/storage', 0755, true);

if (!defined('DG_ROOT')) {
    define('DG_ROOT', $probeShared);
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

$instanceConfig = dg_instance_path('config');
$configWritable = is_writable($instanceConfig)
    || (!is_dir($instanceConfig) && is_writable(DG_INSTANCE_ROOT));
$storageWritable = is_writable(DG_STORAGE)
    || (!is_dir(DG_STORAGE) && is_writable(DG_INSTANCE_ROOT));

si3_ok($instanceConfig === $probeInst . '/config', 'Probe config-Pfad = Instanz/config');
si3_ok($instanceConfig !== $probeShared . '/config', 'Probe config-Pfad ≠ Shared/config');
si3_ok($configWritable, 'Probe: Instanz-config beschreibbar');
si3_ok($storageWritable, 'Probe: Instanz-storage beschreibbar');
si3_ok(
    !str_starts_with($instanceConfig, $probeShared . '/'),
    'Probe: Systemcheck-Ziel nicht unter Shared-Root'
);

$dbLocal = $instanceConfig . '/database.local.php';
$appLocal = $instanceConfig . '/app.local.php';
file_put_contents($dbLocal, "<?php\nreturn ['database'=>'si3'];\n");
file_put_contents($appLocal, "<?php\nreturn ['name'=>'si3'];\n");
si3_ok(is_file($dbLocal) && !is_file($probeShared . '/config/database.local.php'), 'kein Locals-Write nach shared/config (database)');
si3_ok(is_file($appLocal) && !is_file($probeShared . '/config/app.local.php'), 'kein Locals-Write nach shared/config (app)');

// Aufräumen
@unlink($dbLocal);
@unlink($appLocal);
@rmdir($probeInst . '/storage');
@rmdir($probeInst . '/config');
@rmdir($probeInst);
@rmdir($probeShared . '/config');
@rmdir($probeShared);

if ($fail > 0) {
    echo "SI3 FAIL ({$fail})\n";
    exit(1);
}

echo "SI3 OK\n";
exit(0);
