<?php
declare(strict_types=1);

/**
 * MAA6d — API-Meldungen folgen der App-Sprache.
 * Englische Anfrage erhält die englische Meldung.
 * Unbekannte Sprache erhält Deutsch. Der Schlüssel erscheint nicht.
 *
 * Usage: php bin/mitarbeiter-app-maa6d-selftest.php
 */

function assertMaa6d(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}

$plan = (string) file_get_contents($root . '/docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md');
$api = (string) file_get_contents($root . '/src/Mobile/MobileApi.php');
$localeSrc = (string) file_get_contents($root . '/src/Mobile/MobileApiLocale.php');
$staffClient = (string) file_get_contents($root . '/apps/mitarbeiter/lib/api_client.dart');
$calendarClient = (string) file_get_contents($root . '/apps/kalender/lib/main.dart');
$autoload = (string) file_get_contents($root . '/src/autoload.php');

assertMaa6d(is_file($root . '/src/Mobile/MobileApiLocale.php'), 'Sprachklasse der Mobile-API ist vorhanden');
assertMaa6d(str_contains($autoload, 'MobileApiLocale'), 'Autoload kennt die Sprachklasse');
assertMaa6d(preg_match('/\|\s*MAA6d\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt MAA6d ab');
assertMaa6d(str_contains($plan, 'Nächste Mini-ID: **MAA7a**'), 'Plan nennt MAA7a als nächsten Schritt');
assertMaa6d(str_contains($api, 'MobileApiLocale::bootFromRequest()'), 'API liest die Sprache aus der Anfrage');
assertMaa6d(str_contains($api, 'MobileApiLocale::message($error)'), 'Fehlermeldung folgt der Sprache');
assertMaa6d(str_contains($api, 'MobileApiLocale::localizeData($data)'), 'feste Erfolgsmeldung folgt der Sprache');
assertMaa6d(str_contains($staffClient, "X-App-Language"), 'Mitarbeiter-App sendet die gewählte Sprache');
assertMaa6d(str_contains($calendarClient, "X-App-Language"), 'Kalender-App sendet die gewählte Sprache');
assertMaa6d(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $localeSrc), 'Sprachklasse ohne Tenant-Hardcode');
assertMaa6d(!preg_match('/\bMAA[0-9]/', $localeSrc), 'Sprachklasse ohne Plan-Code');

require $root . '/src/autoload.php';

/**
 * @param array<string, string> $server
 */
function maa6dBoot(array $server): void
{
    foreach (['HTTP_X_APP_LANGUAGE', 'HTTP_ACCEPT_LANGUAGE'] as $key) {
        unset($_SERVER[$key]);
    }
    unset($_GET['lang']);
    foreach ($server as $key => $value) {
        if ($key === 'lang') {
            $_GET['lang'] = $value;
            continue;
        }
        $_SERVER[$key] = $value;
    }
    MobileApiLocale::reset();
    MobileApiLocale::bootFromRequest();
}

maa6dBoot(['HTTP_X_APP_LANGUAGE' => 'en']);
assertMaa6d(MobileApiLocale::current() === 'en', 'englische Anfrage setzt Englisch');
$englishPin = MobileApiLocale::message('PIN ungültig.');
assertMaa6d($englishPin === 'PIN is invalid.', 'englische Anfrage erhält die englische Meldung');
assertMaa6d($englishPin !== 'PIN ungültig.', 'englische Meldung ist nicht der deutsche Text');
assertMaa6d(!str_contains($englishPin, 'pin.invalid') && !preg_match('/^[a-z0-9_.]+$/', $englishPin), 'der Schlüssel erscheint nicht');

$englishHint = MobileApiLocale::message('Das benötigte Gerät liegt in Lager Halle, Regal A, Platz 2.');
assertMaa6d($englishHint === 'The required device is in warehouse Halle, shelf A, place 2.', 'Fundhinweis folgt der englischen Anfrage');
assertMaa6d(!str_contains($englishHint, 'location.'), 'Fundhinweis zeigt keinen Schlüssel');

$payload = MobileApiLocale::localizeData([
    'message' => 'Die Auftragsbearbeitung ist aus.',
    'location_hint' => 'Ort noch nicht erfasst.',
    'note' => 'Die Auftragsbearbeitung ist aus.',
]);
assertMaa6d(($payload['message'] ?? '') === 'Job processing is switched off.', 'feste Erfolgsmeldung ist englisch');
assertMaa6d(($payload['location_hint'] ?? '') === 'Location not yet recorded.', 'Hinweis am Auftrag ist englisch');
assertMaa6d(($payload['note'] ?? '') === 'Die Auftragsbearbeitung ist aus.', 'Freitext aus dem CRM bleibt unverändert');

maa6dBoot(['HTTP_X_APP_LANGUAGE' => 'fr']);
assertMaa6d(MobileApiLocale::current() === 'de', 'unbekannte Sprache fällt auf Deutsch');
assertMaa6d(MobileApiLocale::message('PIN ungültig.') === 'PIN ungültig.', 'unbekannte Sprache erhält Deutsch');

maa6dBoot(['lang' => 'en-US']);
assertMaa6d(MobileApiLocale::message('Online-Terminbuchung ist deaktiviert.') === 'Online appointment booking is switched off.', 'Kundenmeldung folgt der englischen Anfrage');

maa6dBoot([]);
assertMaa6d(MobileApiLocale::message('Token ungültig oder abgelaufen.') === 'Token ungültig oder abgelaufen.', 'ohne Sprachangabe bleibt Deutsch');

maa6dBoot(['HTTP_X_APP_LANGUAGE' => 'en']);
$unknown = MobileApiLocale::message('Ein freier Satz aus dem CRM.');
assertMaa6d($unknown === 'Ein freier Satz aus dem CRM.', 'fehlende Übersetzung bleibt Deutsch');
assertMaa6d($unknown !== 'mobile.unknown', 'fehlende Übersetzung zeigt keinen Schlüssel');

$child = <<<'PHP'
<?php
declare(strict_types=1);
$root = $argv[1];
define('DG_ROOT', $root);
require $root . '/src/autoload.php';
$_SERVER['HTTP_X_APP_LANGUAGE'] = $argv[2];
MobileApiLocale::reset();
MobileApi::fail(400, 'PIN ungültig.', 'invalid_credentials');
PHP;
$childFile = tempnam(sys_get_temp_dir(), 'maa6d');
assertMaa6d(is_string($childFile) && $childFile !== '', 'Hilfsdatei für die API-Antwort');
file_put_contents($childFile, $child);

$run = static function (string $language) use ($childFile, $root): string {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($childFile) . ' ' . escapeshellarg($root) . ' ' . escapeshellarg($language);
    $out = shell_exec($cmd);

    return is_string($out) ? $out : '';
};

$englishBody = $run('en');
$englishJson = json_decode($englishBody, true);
assertMaa6d(is_array($englishJson), 'englische API-Antwort ist JSON');
assertMaa6d(($englishJson['ok'] ?? true) === false, 'englische API-Antwort ist ein Fehler');
assertMaa6d(($englishJson['error'] ?? '') === 'PIN is invalid.', 'englische Anfrage erhält die englische API-Meldung');
assertMaa6d(($englishJson['code'] ?? '') === 'invalid_credentials', 'Fehlercode bleibt unverändert');
assertMaa6d(!str_contains($englishBody, 'pin.invalid'), 'API-Antwort zeigt den Schlüssel nicht');

$unknownBody = $run('fr');
$unknownJson = json_decode($unknownBody, true);
assertMaa6d(is_array($unknownJson) && ($unknownJson['error'] ?? '') === 'PIN ungültig.', 'unbekannte Sprache erhält die deutsche API-Meldung');
assertMaa6d(!str_contains($unknownBody, 'pin.invalid'), 'deutsche API-Antwort zeigt den Schlüssel nicht');

@unlink($childFile);

echo "MAA6d Selftest bestanden.\n";
