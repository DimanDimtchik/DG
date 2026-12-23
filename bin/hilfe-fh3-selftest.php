<?php
declare(strict_types=1);

/**
 * FH3 — Taste Hilfe an den Feldern der Einstellungen.
 * Usage: php bin/hilfe-fh3-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

$root = dirname(__DIR__);
$files = [];
foreach (array_merge(glob($root . '/views/settings/tab-*.php') ?: [], glob($root . '/views/settings/partials/*.php') ?: []) as $path) {
    $files[] = $path;
}

$settingsFields = [];
foreach (HelpFieldScanner::scan() as $field) {
    if ((string) (($field['place']['page'] ?? '')) !== 'einstellungen') {
        continue;
    }
    $settingsFields[] = $field;
}
ok(count($settingsFields) === 535, 'Einstellungen haben 535 Katalogfelder');

$blobByFile = [];
foreach ($settingsFields as $field) {
    $file = (string) $field['file'];
    if (!isset($blobByFile[$file])) {
        ok(is_file($file), 'Maske liegt vor: ' . str_replace($root . '/', '', $file));
        $source = (string) file_get_contents($file);
        ok(str_contains($source, 'partials/help-field.php'), 'Maske ruft die Taste Hilfe auf: ' . str_replace($root . '/', '', $file));
        ok(!preg_match('/\bFH[0-9]/', $source), 'Maske zeigt keinen Plan-Code: ' . str_replace($root . '/', '', $file));
        $offset = 0;
        while (($hit = strpos($source, 'partials/help-field.php', $offset)) !== false) {
            $before = substr($source, 0, $hit);
            $lastOpen = strripos($before, '<label');
            $lastClose = strripos($before, '</label>');
            $insideLabel = $lastOpen !== false && ($lastClose === false || $lastOpen > $lastClose);
            ok(!$insideLabel, 'Taste steht außerhalb von label: ' . str_replace($root . '/', '', $file));
            $offset = $hit + 1;
        }
        $blobByFile[$file] = $source;
    }

    $source = $blobByFile[$file];
    $name = (string) $field['name'];
    $found = str_contains($source, "\$helpFieldName = '" . $name . "'");
    if (!$found && str_starts_with($name, 'footer_social_')) {
        $found = str_contains($source, "\$helpFieldName = 'footer_social_' . \$networkKey");
    }
    if (!$found && (str_ends_with($file, 'tab-crm-appearance.php') || str_ends_with($file, 'tab-calendar-appearance.php'))) {
        $found = str_contains($source, '$helpFieldName = $key');
    }
    ok($found, 'Taste kennt das Einstellungsfeld ' . $field['id']);

    $href = (string) (($field['place']['href'] ?? ''));
    $tab = '';
    $query = parse_url($href, PHP_URL_QUERY);
    if (is_string($query)) {
        $params = [];
        parse_str($query, $params);
        $tab = trim((string) ($params['tab'] ?? ''));
    }
    ok(HelpCatalog::fieldId('einstellungen', $name, $tab) === (string) $field['id'], 'Kennung folgt Seite, Reiter und Feldname: ' . $field['id']);
    ok(is_array(HelpCatalog::find((string) $field['id'], 'de')), 'Katalog kennt ' . $field['id']);
}

$company = (string) file_get_contents($root . '/views/settings/tab-company.php');
ok(str_contains($company, 'dg-field-hint'), 'Kurzer Hinweis in den Firmendaten bleibt');
ok(str_contains($company, "\$helpFieldName = 'tax_numbers[ust]'"), 'Umsatzsteuerfeld der Firma hat die Taste');
ok(str_contains($company, 'name="tax_numbers[ust]"'), 'Umsatzsteuerfeld der Firma behält den Feldnamen');
ok(str_contains($company, "\$helpFieldName = 'employee_count_mode'"), 'Mitarbeiterzählung hat die Taste');
ok(!str_contains($company, "helpFieldName = 'employee_count_mode'") || strpos($company, 'employee_count_mode') < strpos($company, "\$helpFieldName = 'employee_count_mode'"), 'Taste der Mitarbeiterzählung steht beim Feld');

$loginView = (string) file_get_contents($root . '/views/login.php');
ok(!str_contains($loginView, 'partials/help-field.php'), 'Anmeldung bleibt ohne Taste Hilfe');
$articles = (string) file_get_contents($root . '/views/settings/tab-calendar-articles.php');
ok(!str_contains($articles, 'partials/help-field.php'), 'Artikelmaske erhält die Taste in diesem Schritt noch nicht');

HelpCatalog::setRoot(null);
UiLocale::reset();
UiLocale::use('de');

$adminRole = (string) App::config('roles.admin', 'administrator');
$customerRole = (string) App::config('roles.customer', 'dg_kunde');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$customer = new User(3, 'kunde', 'Kunde', '', [$customerRole], true);

$dbConfig = [
    'host' => '127.0.0.1',
    'port' => 3306,
    'database' => 'crm',
    'username' => 'crm',
    'password' => '',
    'charset' => 'utf8mb4',
];
$dbConnected = false;

ob_start();
$user = $admin;
require $root . '/views/settings/tab-system.php';
$adminHtml = (string) ob_get_clean();
ok(str_contains($adminHtml, 'eintrag=einstellungen-host'), 'Administrator sieht Hilfe beim Datenbank-Host');
ok(str_contains($adminHtml, 'von=maske'), 'Hilfe von den Einstellungen merkt den Rückweg');
ok(str_contains($adminHtml, 'dg-button dg-button--small'), 'Einstellungen zeigen die kleine Taste');
ok(str_contains($adminHtml, '>Hilfe<'), 'Einstellungen beschriften die Taste mit Hilfe');
ok(str_contains($adminHtml, 'name="host"'), 'Gerenderte Datenbankmaske behält das Feld Host');
$hostPos = strpos($adminHtml, 'eintrag=einstellungen-host');
ok($hostPos !== false, 'Gerenderte Datenbankmaske enthält die Hilfe des Hosts');
$hostBefore = substr($adminHtml, 0, (int) $hostPos);
$hostLabelOpen = strripos($hostBefore, '<label');
$hostLabelClose = strripos($hostBefore, '</label>');
ok($hostLabelClose !== false && ($hostLabelOpen === false || $hostLabelClose > $hostLabelOpen), 'Taste des Hosts steht nicht im Label');

ob_start();
$user = $customer;
require $root . '/views/settings/tab-system.php';
$customerHtml = (string) ob_get_clean();
ok(!str_contains($customerHtml, 'eintrag=einstellungen-'), 'Kundenkonto sieht keine Taste Hilfe in den Einstellungen');
ok(str_contains($customerHtml, 'name="host"'), 'Kundenkonto sieht das Feld weiter');

UiLocale::use('en');
ob_start();
$user = $admin;
require $root . '/views/settings/tab-system.php';
$englishHtml = (string) ob_get_clean();
ok(str_contains($englishHtml, '>Help<'), 'Englische Einstellungen beschriften die Taste mit Help');

UiLocale::use('de');
$dateDisplayConfig = DateDisplaySettings::forForm();
ob_start();
$user = $admin;
require $root . '/views/settings/tab-date-display.php';
$dateHtml = (string) ob_get_clean();
ok(str_contains($dateHtml, 'eintrag=einstellungen-datum-uhrzeit-date-format'), 'Datumsformat zeigt die Hilfe einmal bei der Gruppe');
ok(substr_count($dateHtml, 'eintrag=einstellungen-datum-uhrzeit-date-format') === 1, 'Datumsformat wiederholt die Taste nicht je Auswahl');
ok(str_contains($dateHtml, 'dg-field-hint'), 'Kurzer Hinweis bei Datum und Uhrzeit bleibt');

HelpCatalog::setRoot(null);
UiLocale::reset();

echo "OK FH3 Hilfe selftest\n";
