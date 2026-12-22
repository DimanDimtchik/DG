<?php
declare(strict_types=1);

/**
 * MAA6a — Sprachkatalog und Wahl in der Mitarbeiter-App.
 * Lader und Fallback Deutsch. Noch nicht alle Masken.
 *
 * Usage: php bin/mitarbeiter-app-maa6a-selftest.php
 */

function assertMaa6a(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

$root = dirname(__DIR__);
$plan = (string) file_get_contents($root . '/docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md');
$main = (string) file_get_contents($root . '/apps/mitarbeiter/lib/main.dart');
$loaderPath = $root . '/apps/mitarbeiter/lib/app_locale.dart';
$choicePath = $root . '/apps/mitarbeiter/lib/language_choice.dart';
$login = (string) file_get_contents($root . '/apps/mitarbeiter/lib/login_page.dart');
$profile = (string) file_get_contents($root . '/apps/mitarbeiter/lib/profile_tab.dart');
$pubspec = (string) file_get_contents($root . '/apps/mitarbeiter/pubspec.yaml');
$dePath = $root . '/apps/mitarbeiter/assets/locales/de.json';
$enPath = $root . '/apps/mitarbeiter/assets/locales/en.json';
$testPath = $root . '/apps/mitarbeiter/test/app_locale_test.dart';

assertMaa6a(is_file($dePath), 'deutscher Katalog ist vorhanden');
assertMaa6a(is_file($enPath), 'englischer Katalog ist vorhanden');
assertMaa6a(is_file($loaderPath), 'Lader ist vorhanden');
assertMaa6a(is_file($choicePath), 'Sprachwahl ist vorhanden');
assertMaa6a(is_file($testPath), 'Flutter-Test für Lader und Fallback ist vorhanden');
assertMaa6a(preg_match('/\|\s*MAA6a\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA6a ab');
assertMaa6a(preg_match('/\|\s*MAA6b\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt die Mitarbeiter-App-Sprache ab');

$de = json_decode((string) file_get_contents($dePath), true);
$en = json_decode((string) file_get_contents($enPath), true);
assertMaa6a(is_array($de) && is_array($en), 'beide Kataloge sind JSON-Objekte');
assertMaa6a(($de['language.label'] ?? '') === 'Sprache', 'deutscher Katalog nennt die Sprache');
assertMaa6a(($en['language.label'] ?? '') === 'Language', 'englischer Katalog nennt die Sprache');
assertMaa6a(($de['language.de'] ?? '') === 'Deutsch' && ($en['language.de'] ?? '') === 'Deutsch', 'Deutsch bleibt als Name der Sprache');
assertMaa6a(($de['language.en'] ?? '') === 'English' && ($en['language.en'] ?? '') === 'English', 'English bleibt als Name der Sprache');
assertMaa6a(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', (string) file_get_contents($dePath) . (string) file_get_contents($enPath)), 'Katalog ohne Tenant-Hardcode');
assertMaa6a(!preg_match('/\bMAA[0-9]/', (string) file_get_contents($dePath) . (string) file_get_contents($enPath)), 'Katalog ohne Plan-Code');

$loader = (string) file_get_contents($loaderPath);
assertMaa6a(str_contains($loader, 'assets/locales/de.json'), 'Lader liest den deutschen Katalog');
assertMaa6a(str_contains($loader, 'assets/locales/en.json'), 'Lader liest den englischen Katalog');
assertMaa6a(str_contains($loader, 'app_language'), 'Wahl wird am Gerät gespeichert');
assertMaa6a(str_contains($loader, 'resolveAppLanguage'), 'Lader ermittelt die Sprache');
assertMaa6a(str_contains($loader, 'Fehlt der englische Text, gilt Deutsch') || str_contains($loader, 'Fehlt Englisch'), 'Lader beschreibt den Fallback auf Deutsch');
assertMaa6a(str_contains($loader, "return _clean(_de[trimmed]) ?? ''"), 'fehlender Text fällt auf Deutsch zurück und zeigt den Schlüssel nicht');
assertMaa6a(str_contains($pubspec, 'assets/locales/de.json'), 'pubspec bindet den deutschen Katalog ein');
assertMaa6a(str_contains($pubspec, 'assets/locales/en.json'), 'pubspec bindet den englischen Katalog ein');

assertMaa6a(str_contains($main, "Locale('en')"), 'App unterstützt Englisch');
assertMaa6a(str_contains($main, "Locale('de')"), 'App unterstützt Deutsch');
assertMaa6a(!str_contains($main, 'supportedLocales: const [_localeDe]'), 'App ist nicht mehr nur Deutsch');
assertMaa6a(str_contains($main, 'AppLocaleController'), 'Start lädt die App-Sprache');
assertMaa6a(str_contains($main, 'locale: _locale.locale'), 'MaterialApp folgt der gewählten Sprache');

$choice = (string) file_get_contents($choicePath);
assertMaa6a(str_contains($choice, 'language.label'), 'Sprachwahl liest den Katalog');
assertMaa6a(str_contains($choice, 'choose('), 'Sprachwahl speichert die Wahl');
assertMaa6a(!preg_match('/\bMAA[0-9]/', $choice), 'Sprachwahl ohne Plan-Code');

assertMaa6a(str_contains($login, 'LanguageChoice'), 'Login bietet die Sprachwahl');
assertMaa6a(str_contains($profile, 'LanguageChoice'), 'Profil bietet die Sprachwahl');
assertMaa6a(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $login . $profile . $choice . $loader), 'Sprachwahl ohne Tenant-Hardcode');

$test = (string) file_get_contents($testPath);
assertMaa6a(str_contains($test, 'Fehlender englischer Text fällt auf Deutsch zurück'), 'Test prüft den Fallback auf Deutsch');
assertMaa6a(str_contains($test, 'Nur Deutsch'), 'Test prüft den deutschen Rückfalltext');
assertMaa6a(str_contains($test, 'isNot(\'missing.key\')'), 'Test prüft, dass der Schlüssel nicht erscheint');
assertMaa6a(str_contains($test, 'appLanguagePrefKey'), 'Test prüft das Speichern am Gerät');
assertMaa6a(str_contains($test, 'Gerätesprache'), 'Test prüft die Gerätesprache vor der Wahl');

$flutter = trim((string) shell_exec('command -v flutter 2>/dev/null || true'));
if ($flutter === '' && is_file(getenv('HOME') . '/sdk/flutter/bin/flutter')) {
    $flutter = getenv('HOME') . '/sdk/flutter/bin/flutter';
}
if ($flutter !== '') {
    $app = $root . '/apps/mitarbeiter';
    $cmd = 'export PATH=' . escapeshellarg(dirname($flutter) . ':' . getenv('PATH'))
        . '; cd ' . escapeshellarg($app)
        . ' && flutter pub get && flutter test';
    passthru($cmd, $rc);
    assertMaa6a($rc === 0, 'flutter test in der Mitarbeiter-App');
} else {
    fwrite(STDERR, "FEHLER: flutter SDK fehlt — MAA6a verlangt flutter test.\n");
    exit(1);
}

echo "MAA6a Selftest bestanden.\n";
