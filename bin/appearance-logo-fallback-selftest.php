<?php
declare(strict_types=1);

/**
 * Produkt-Fallback-Logo (Vendor), wenn kein Instanz-Firmenlogo gesetzt ist.
 *
 *   php bin/appearance-logo-fallback-selftest.php
 */
$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
require_once DG_ROOT . '/src/autoload.php';

$fail = 0;
$ok = static function (bool $cond, string $msg) use (&$fail): void {
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
};

$png = DG_ROOT . '/assets/img/logo.png';
$svg = DG_ROOT . '/assets/img/logo.svg';
$ok(is_file($png), 'assets/img/logo.png vorhanden');
$ok(is_file($svg), 'assets/img/logo.svg Legacy vorhanden');

$size = is_file($png) ? @getimagesize($png) : false;
$ok(is_array($size) && ($size['mime'] ?? '') === 'image/png', 'logo.png ist PNG');
$ok(is_array($size) && (int) ($size[0] ?? 0) >= 280 && (int) ($size[1] ?? 0) >= 100, 'logo.png Querformat für Login (wide)');

$ok(AppearanceSettings::fallbackLogoRelativePath() === '/assets/img/logo.png', 'fallbackLogoRelativePath → PNG');
$abs = AppearanceSettings::fallbackLogoAbsolutePath();
$ok(is_string($abs) && is_file($abs), 'fallbackLogoAbsolutePath lesbar');

$ratio = is_array($size) && (int) ($size[1] ?? 0) > 0
    ? ((int) $size[0] / (int) $size[1])
    : 0.0;
$ok($ratio >= 1.25, 'logo.png ratio ≥ 1.25 → AppearanceSettings::logoShape wide');

$src = (string) file_get_contents(DG_ROOT . '/src/Settings/AppearanceSettings.php');
$ok(str_contains($src, 'fallbackLogoRelativePath'), 'AppearanceSettings enthält Fallback-Helfer');
$ok(str_contains($src, 'Asset::url(self::fallbackLogoRelativePath())'), 'logoUrl nutzt Fallback-Helfer');
$ok(!preg_match("/return Asset::url\\('\\/assets\\/img\\/logo\\.svg'\\);/", $src), 'logoUrl hardcodiert nicht mehr nur SVG');

$login = (string) file_get_contents(DG_ROOT . '/views/login.php');
$ok(str_contains($login, 'AppearanceSettings::logoUrl()'), 'Login nutzt AppearanceSettings::logoUrl');

if ($fail > 0) {
    fwrite(STDERR, "appearance-logo-fallback-selftest: {$fail} Fehler\n");
    exit(1);
}

echo "appearance-logo-fallback-selftest: OK\n";
exit(0);
