<?php
declare(strict_types=1);

/**
 * MAA6b — Mitarbeiter-App vollständig Deutsch und Englisch.
 * Sichtbare Texte liegen im Katalog. Tests dürfen Beispieltexte behalten.
 *
 * Usage: php bin/mitarbeiter-app-maa6b-selftest.php
 */

function assertMaa6b(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

$root = dirname(__DIR__);
$plan = (string) file_get_contents($root . '/docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md');
$dePath = $root . '/apps/mitarbeiter/assets/locales/de.json';
$enPath = $root . '/apps/mitarbeiter/assets/locales/en.json';
$lib = $root . '/apps/mitarbeiter/lib';
$testPath = $root . '/apps/mitarbeiter/test/maa6b_language_test.dart';

assertMaa6b(is_file($dePath) && is_file($enPath), 'beide Kataloge sind vorhanden');
assertMaa6b(is_file($testPath), 'Flutter-Test für die englische App ist vorhanden');
assertMaa6b(preg_match('/\|\s*MAA6b\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA6b ab');
assertMaa6b(preg_match('/\|\s*MAA6c\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt die Kalender-App-Sprache ab');

$de = json_decode((string) file_get_contents($dePath), true);
$en = json_decode((string) file_get_contents($enPath), true);
assertMaa6b(is_array($de) && is_array($en), 'beide Kataloge sind JSON-Objekte');
assertMaa6b(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Schlüssel');

$sameAllowed = [
    'language.de',
    'language.en',
    'login.pin',
    'date.hint',
    'setup.address_hint',
    'month.4',
    'month.8',
    'month.9',
    'month.11',
];
foreach ($de as $key => $german) {
    $english = $en[$key] ?? '';
    assertMaa6b(is_string($german) && trim($german) !== '', 'deutscher Text fehlt nicht: ' . $key);
    assertMaa6b(is_string($english) && trim($english) !== '', 'englischer Text fehlt nicht: ' . $key);
    if (!in_array($key, $sameAllowed, true)) {
        assertMaa6b($german !== $english, 'englischer Text unterscheidet sich: ' . $key);
    }
}
assertMaa6b(($de['date.hint'] ?? '') === 'TT.MM.JJJJ' && ($en['date.hint'] ?? '') === 'TT.MM.JJJJ', 'Datumshinweis bleibt TT.MM.JJJJ');
assertMaa6b(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', (string) file_get_contents($dePath) . (string) file_get_contents($enPath)), 'Katalog ohne Tenant-Hardcode');
assertMaa6b(!preg_match('/\bMAA[0-9]/', (string) file_get_contents($dePath) . (string) file_get_contents($enPath)), 'Katalog ohne Plan-Code');

$allowedLiterals = [
    'Deutsch' => true,
    'English' => true,
    'PIN' => true,
    'Authorization' => true,
    'AppLocaleScope missing' => true,
    'dd.MM.yyyy HH:mm' => true,
];
$detectNeedles = [
    'nicht verfügbar' => true,
    'nicht mehr frei' => true,
    'bereits belegt' => true,
    'token ungültig' => true,
    'token abgelaufen' => true,
    'token is invalid' => true,
    'token has expired' => true,
    'token is invalid or expired' => true,
    'zu viele versuche' => true,
    'too many attempts' => true,
    'online appointment booking' => true,
    'switched off' => true,
    'no longer free' => true,
    'already taken' => true,
    'online-terminbuchung' => true,
    'ausgeschaltet' => true,
    'deaktiviert' => true,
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
assertMaa6b($leftovers === [], 'kein festes Benutzer-Literal mehr in den Dart-Dateien der App' . ($leftovers === [] ? '' : ' — ' . implode(' | ', $leftovers)));

$usedKeys = [];
foreach (glob($lib . '/*.dart') ?: [] as $file) {
    $src = (string) file_get_contents($file);
    if (preg_match_all("/'(?:language|app|common|nav|login|push|setup|clock|account|absence|weekday|month|date|shift|jobs|inventory|docs|profile|signature|api|url)\\.[a-z0-9_.]+'/", $src, $keyMatches)) {
        foreach ($keyMatches[0] as $quoted) {
            $usedKeys[trim($quoted, "'")] = true;
        }
    }
}
foreach (array_keys($usedKeys) as $usedKey) {
    assertMaa6b(isset($de[$usedKey]) && isset($en[$usedKey]), 'Katalog enthält den verwendeten Schlüssel: ' . $usedKey);
}

$jobs = (string) file_get_contents($lib . '/jobs_tab.dart');
$inventory = (string) file_get_contents($lib . '/inventory_tab.dart');
$shell = (string) file_get_contents($lib . '/shell_page.dart');
assertMaa6b(str_contains($jobs, "appText(context, 'jobs.none')"), 'Auftragsliste liest den Katalog');
assertMaa6b(str_contains($inventory, "appText(context, 'inventory.none')"), 'Inventar liest den Katalog');
assertMaa6b(str_contains($shell, "appText(context, 'nav.jobs')"), 'Shell liest den Katalog');
assertMaa6b(str_contains($jobs, 'formatDeDate'), 'Frist bleibt TT.MM.JJJJ');
assertMaa6b(!preg_match('/\b(amount|price|margin|labor_rate|unit_price|EUR|€)\b/u', $jobs . $inventory), 'App nennt keine Beträge');

$test = (string) file_get_contents($testPath);
assertMaa6b(str_contains($test, 'No open jobs.'), 'Test prüft die englische Auftragsliste');
assertMaa6b(str_contains($test, 'TT.MM.JJJJ'), 'Test prüft das unveränderte Datumsformat');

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
    assertMaa6b($rc === 0, 'flutter test in der Mitarbeiter-App');
} else {
    fwrite(STDERR, "FEHLER: flutter SDK fehlt — MAA6b verlangt flutter test.\n");
    exit(1);
}

echo "MAA6b Selftest bestanden.\n";
