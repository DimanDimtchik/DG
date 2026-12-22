<?php
declare(strict_types=1);

/**
 * MAA6c — Kalender-App vollständig Deutsch und Englisch.
 * Katalog, Sprachwahl und sichtbare Texte. Kein Auftragsfeature, kein iOS-Ordner.
 *
 * Usage: php bin/mitarbeiter-app-maa6c-selftest.php
 */

function assertMaa6c(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

$root = dirname(__DIR__);
$plan = (string) file_get_contents($root . '/docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md');
$dePath = $root . '/apps/kalender/assets/locales/de.json';
$enPath = $root . '/apps/kalender/assets/locales/en.json';
$lib = $root . '/apps/kalender/lib';
$main = (string) file_get_contents($lib . '/main.dart');
$loaderPath = $lib . '/app_locale.dart';
$choicePath = $lib . '/language_choice.dart';
$pubspec = (string) file_get_contents($root . '/apps/kalender/pubspec.yaml');
$testPath = $root . '/apps/kalender/test/maa6c_language_test.dart';
$localeTest = $root . '/apps/kalender/test/app_locale_test.dart';

assertMaa6c(is_file($dePath) && is_file($enPath), 'beide Kataloge sind vorhanden');
assertMaa6c(is_file($loaderPath), 'Lader ist vorhanden');
assertMaa6c(is_file($choicePath), 'Sprachwahl ist vorhanden');
assertMaa6c(is_file($testPath), 'Flutter-Test für die englische Kalender-App ist vorhanden');
assertMaa6c(is_file($localeTest), 'Flutter-Test für Lader und Fallback ist vorhanden');
assertMaa6c(preg_match('/\|\s*MAA6c\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA6c ab');
assertMaa6c(str_contains($plan, 'Nächste Mini-ID: **MAA6d**'), 'Plan nennt MAA6d als nächsten Schritt');
assertMaa6c(!is_dir($root . '/apps/kalender/ios'), 'Kalender-App hat keinen iOS-Ordner');

$de = json_decode((string) file_get_contents($dePath), true);
$en = json_decode((string) file_get_contents($enPath), true);
assertMaa6c(is_array($de) && is_array($en), 'beide Kataloge sind JSON-Objekte');
assertMaa6c(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Schlüssel');

$sameAllowed = [
    'language.de',
    'language.en',
    'login.name',
    'setup.address_hint',
    'date.hint',
    'bookings.code',
];
foreach ($de as $key => $german) {
    $english = $en[$key] ?? '';
    assertMaa6c(is_string($german) && trim($german) !== '', 'deutscher Text fehlt nicht: ' . $key);
    assertMaa6c(is_string($english) && trim($english) !== '', 'englischer Text fehlt nicht: ' . $key);
    if (!in_array($key, $sameAllowed, true)) {
        assertMaa6c($german !== $english, 'englischer Text unterscheidet sich: ' . $key);
    }
}
assertMaa6c(($de['date.hint'] ?? '') === 'TT.MM.JJJJ' && ($en['date.hint'] ?? '') === 'TT.MM.JJJJ', 'Datumshinweis bleibt TT.MM.JJJJ');
assertMaa6c(($de['slot.full'] ?? '') === '{date} · {time} Uhr', 'deutsche Uhrzeit behält das Datum TT.MM.JJJJ');
assertMaa6c(str_contains((string) ($en['slot.full'] ?? ''), '{date}'), 'englische Uhrzeit behält das Datum');
assertMaa6c(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', (string) file_get_contents($dePath) . (string) file_get_contents($enPath)), 'Katalog ohne Tenant-Hardcode');
assertMaa6c(!preg_match('/\bMAA[0-9]/', (string) file_get_contents($dePath) . (string) file_get_contents($enPath)), 'Katalog ohne Plan-Code');
assertMaa6c(!preg_match('/auftrag|inventar|jobs\./i', (string) file_get_contents($dePath) . (string) file_get_contents($enPath)), 'Katalog ohne Auftragsfeature');

$loader = (string) file_get_contents($loaderPath);
assertMaa6c(str_contains($loader, 'assets/locales/de.json'), 'Lader liest den deutschen Katalog');
assertMaa6c(str_contains($loader, 'assets/locales/en.json'), 'Lader liest den englischen Katalog');
assertMaa6c(str_contains($loader, 'app_language'), 'Wahl wird am Gerät gespeichert');
assertMaa6c(str_contains($loader, 'resolveAppLanguage'), 'Lader ermittelt die Sprache');
assertMaa6c(str_contains($loader, "return _clean(_de[trimmed]) ?? ''"), 'fehlender Text fällt auf Deutsch zurück und zeigt den Schlüssel nicht');
assertMaa6c(str_contains($pubspec, 'assets/locales/de.json'), 'pubspec bindet den deutschen Katalog ein');
assertMaa6c(str_contains($pubspec, 'assets/locales/en.json'), 'pubspec bindet den englischen Katalog ein');

assertMaa6c(str_contains($main, "Locale('en')"), 'App unterstützt Englisch');
assertMaa6c(str_contains($main, "Locale('de')"), 'App unterstützt Deutsch');
assertMaa6c(!str_contains($main, 'supportedLocales: const [_localeDe]'), 'App ist nicht mehr nur Deutsch');
assertMaa6c(str_contains($main, 'AppLocaleController'), 'Start lädt die App-Sprache');
assertMaa6c(str_contains($main, 'locale: _locale.locale'), 'MaterialApp folgt der gewählten Sprache');
assertMaa6c(str_contains($main, 'LanguageChoice'), 'Kalender-App bietet die Sprachwahl');
assertMaa6c(str_contains($main, "appText(context, 'bookings.none_title')"), 'Terminliste liest den Katalog');
assertMaa6c(str_contains($main, "'slot.pick'"), 'Buchungsmaske liest den Katalog');
assertMaa6c(str_contains($main, "AppCopy.fill('slot.full'"), 'Datum bleibt TT.MM.JJJJ');
assertMaa6c(!str_contains($main, '/api/mobile/staff/jobs'), 'Kalender-App hat kein Auftragsfeature');

$choice = (string) file_get_contents($choicePath);
assertMaa6c(str_contains($choice, 'language.label'), 'Sprachwahl liest den Katalog');
assertMaa6c(str_contains($choice, 'choose('), 'Sprachwahl speichert die Wahl');
assertMaa6c(!preg_match('/\bMAA[0-9]/', $choice), 'Sprachwahl ohne Plan-Code');
assertMaa6c(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $main . $choice . $loader), 'Sprachwahl ohne Tenant-Hardcode');

$allowedLiterals = [
    'Deutsch' => true,
    'English' => true,
    'Authorization' => true,
    'AppLocaleScope missing' => true,
];
$detectNeedles = [
    'nicht verfügbar' => true,
    'nicht mehr frei' => true,
    'bereits belegt' => true,
    'no longer free' => true,
    'already taken' => true,
    'token ungültig' => true,
    'token abgelaufen' => true,
    'token is invalid' => true,
    'token has expired' => true,
    'token is invalid or expired' => true,
    'zu viele versuche' => true,
    'too many attempts' => true,
    'online-terminbuchung' => true,
    'online appointment booking' => true,
    'ausgeschaltet' => true,
    'deaktiviert' => true,
    'switched off' => true,
    'gebucht' => true,
    'booked' => true,
    'storn' => true,
    'cancel' => true,
    'Failed host lookup' => true,
    'Connection refused' => true,
    'Network is unreachable' => true,
    'Connection reset' => true,
    'Software caused connection abort' => true,
    'Connection timed out' => true,
    'OS Error' => true,
    'Invalid argument(s): ' => true,
    'failed host lookup' => true,
    'network is unreachable' => true,
    'connection refused' => true,
    'connection reset' => true,
    'connection timed out' => true,
    'timed out' => true,
    'network error' => true,
    'xmlhttprequest error' => true,
    'failed to fetch' => true,
    'Exception: ' => true,
    'FormatException: ' => true,
    'HttpException: ' => true,
];

$leftovers = [];
foreach (glob($lib . '/*.dart') ?: [] as $file) {
    $src = (string) file_get_contents($file);
    $src = preg_replace('/\/\*.*?\*\//s', '', $src) ?? $src;
    $lines = preg_split("/\r\n|\n|\r/", $src) ?: [];
    foreach ($lines as $line) {
        $trim = ltrim($line);
        if (str_starts_with($trim, '//')) {
            continue;
        }
        if (!preg_match_all("/'((?:\\\\'|[^'])*)'/", $line, $matches)) {
            continue;
        }
        foreach ($matches[1] as $literal) {
            if ($literal === '' || isset($allowedLiterals[$literal]) || isset($detectNeedles[$literal])) {
                continue;
            }
            if (str_contains($literal, '$')
                || str_contains($literal, '{')
                || str_contains($literal, '}')
                || str_contains($literal, '??')
                || str_contains($literal, '_fmt')
            ) {
                continue;
            }
            $looksUi = (bool) preg_match('/[ÄÖÜäöüß]/u', $literal)
                || (bool) preg_match('/[A-Za-zÄÖÜäöüß].*\s+[A-Za-zÄÖÜäöüß]/u', $literal);
            if ($looksUi) {
                $leftovers[] = basename($file) . ': ' . $literal;
            }
        }
    }
}
assertMaa6c($leftovers === [], 'kein festes Benutzer-Literal mehr in den Dart-Dateien der App' . ($leftovers === [] ? '' : ' — ' . implode(' | ', $leftovers)));

$usedKeys = [];
foreach (glob($lib . '/*.dart') ?: [] as $file) {
    $src = (string) file_get_contents($file);
    if (preg_match_all("/'(?:language|app|common|nav|login|push|setup|home|bookings|catalog|slot|weekday|date|api|url)\\.[a-z0-9_.]+'/", $src, $keyMatches)) {
        foreach ($keyMatches[0] as $quoted) {
            $usedKeys[trim($quoted, "'")] = true;
        }
    }
}
foreach (array_keys($usedKeys) as $usedKey) {
    assertMaa6c(isset($de[$usedKey]) && isset($en[$usedKey]), 'Katalog enthält den verwendeten Schlüssel: ' . $usedKey);
}

$test = (string) file_get_contents($testPath);
assertMaa6c(str_contains($test, 'No appointments yet'), 'Test prüft die englische Terminliste');
assertMaa6c(str_contains($test, 'Choose a time'), 'Test prüft die englische Buchungsmaske');
assertMaa6c(str_contains($test, 'TT.MM.JJJJ'), 'Test prüft das unveränderte Datumsformat');
assertMaa6c(str_contains($test, 'chipDate'), 'Test prüft das Datum in der Buchungsmaske');

$flutter = trim((string) shell_exec('command -v flutter 2>/dev/null || true'));
if ($flutter === '' && is_file(getenv('HOME') . '/sdk/flutter/bin/flutter')) {
    $flutter = getenv('HOME') . '/sdk/flutter/bin/flutter';
}
if ($flutter !== '') {
    $app = $root . '/apps/kalender';
    $cmd = 'export PATH=' . escapeshellarg(dirname($flutter) . ':' . getenv('PATH'))
        . '; cd ' . escapeshellarg($app)
        . ' && flutter pub get && flutter test';
    passthru($cmd, $rc);
    assertMaa6c($rc === 0, 'flutter test in der Kalender-App');
} else {
    fwrite(STDERR, "FEHLER: flutter SDK fehlt — MAA6c verlangt flutter test.\n");
    exit(1);
}

echo "MAA6c Selftest bestanden.\n";
