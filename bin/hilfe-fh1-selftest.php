<?php
declare(strict_types=1);

/**
 * FH1 — Kennung und Taste Hilfe, Rückweg von der Detailansicht.
 * Usage: php bin/hilfe-fh1-selftest.php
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

function hilfeFh1Write(string $path, array $data): void
{
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        fwrite(STDERR, "FEHLER: Ordner {$dir} fehlt\n");
        exit(1);
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if (!is_string($json) || file_put_contents($path, $json . "\n") === false) {
        fwrite(STDERR, "FEHLER: Datei {$path} nicht geschrieben\n");
        exit(1);
    }
}

function hilfeFh1RemoveTree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir) ?: [];
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            hilfeFh1RemoveTree($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

$root = dirname(__DIR__);
$index = (string) file_get_contents($root . '/index.php');
$catalogSource = (string) file_get_contents($root . '/src/Help/HelpCatalog.php');
$scannerSource = (string) file_get_contents($root . '/src/Help/HelpFieldScanner.php');
$partialPath = $root . '/views/partials/help-field.php';
$partial = (string) file_get_contents($partialPath);
$detailView = (string) file_get_contents($root . '/views/modules/hilfe-detail.php');
$contactForm = (string) file_get_contents($root . '/views/modules/kontakte-form.php');
$loginView = (string) file_get_contents($root . '/views/login.php');

ok(is_file($partialPath), 'Taste Hilfe liegt als Partial vor');
ok(str_contains($catalogSource, 'function fieldId'), 'Katalog macht die Kennungsregel aufrufbar');
ok(str_contains($scannerSource, 'HelpCatalog::fieldId'), 'Scanner bildet die Kennung über den Katalog');
ok(str_contains($partial, 'dg-button dg-button--small'), 'Taste Hilfe ist ein kleiner Knopf');
ok(str_contains($partial, 'HelpCatalog::fieldId'), 'Partial bildet die Kennung über den Katalog');
ok(str_contains($partial, 'HelpCatalog::fieldHelpVisible'), 'Partial zeigt die Taste nur bei bekanntem Eintrag und Recht');
ok(str_contains($partial, 'crm.help.field_button'), 'Tastenbeschriftung kommt aus dem Sprachkatalog');
ok(!str_contains($partial, 'label class="dg-field"'), 'Partial steht nicht in label.dg-field');
ok(str_contains($index, "\$_GET['von']"), 'Detailansicht liest den Aufruf von der Maske');
ok(str_contains($index, "'hilfeFromMask'"), 'Aufruf von der Maske geht an die Detailansicht');
ok(str_contains($detailView, 'hilfeFromMask'), 'Detailansicht kennt den Aufruf von der Maske');
ok(str_contains($detailView, 'crm.help.back_form'), 'Rückweg zur Maske kommt aus dem Sprachkatalog');
ok(str_contains($detailView, 'crm.help.back_list'), 'Zurück zur Liste bleibt in der Detailansicht');
ok(!str_contains($contactForm, 'partials/help-field'), 'Kontaktmaske ruft die Taste in diesem Schritt noch nicht auf');
ok(!str_contains($loginView, 'partials/help-field'), 'Anmeldung bleibt ohne Taste Hilfe');
ok(!preg_match('/\bFH[0-9]/', $partial . $detailView), 'Taste und Detailansicht zeigen keinen Plan-Code');

$de = json_decode((string) file_get_contents($root . '/locales/de/frame.json'), true);
$en = json_decode((string) file_get_contents($root . '/locales/en/frame.json'), true);
ok(is_array($de) && ($de['crm.help.field_button'] ?? '') === 'Hilfe', 'Deutscher Tastentext steht im Katalog');
ok(is_array($en) && ($en['crm.help.field_button'] ?? '') === 'Help', 'Englischer Tastentext steht im Katalog');
ok(is_array($de) && ($de['crm.help.back_form'] ?? '') === 'Zurück zur Maske', 'Deutscher Rückweg zur Maske steht im Katalog');
ok(is_array($en) && ($en['crm.help.back_form'] ?? '') === 'Back to the form', 'Englischer Rückweg zur Maske steht im Katalog');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Rahmenschlüssel');

ok(HelpCatalog::fieldId('kontakte', 'vat_id') === 'kontakte-vat-id', 'Kontaktfeld Umsatzsteuer folgt Seite und Feldname');
ok(
    HelpCatalog::fieldId('einstellungen', 'tax_numbers[ust]', 'firmendaten') === 'einstellungen-firmendaten-tax-numbers-ust',
    'Einstellungsfeld folgt Seite, Reiter und Feldname'
);
ok(HelpCatalog::fieldId('', '') === 'feld', 'Leere Angaben fallen auf die Kennung feld zurück');
ok(HelpCatalog::fieldHelpHref('kontakte-vat-id') === '/app?page=hilfe&eintrag=kontakte-vat-id&von=maske', 'Aufruf von der Maske trägt Kennung und Rückweg');
ok(HelpCatalog::fieldHelpHref('../kontakte-vat-id') === '', 'Kennung mit Pfad öffnet keine Hilfeadresse');

HelpCatalog::setRoot(null);
UiLocale::reset();
UiLocale::use('de');

$contact = HelpCatalog::find('kontakte-vat-id', 'de');
$company = HelpCatalog::find('einstellungen-firmendaten-tax-numbers-ust', 'de');
ok(is_array($contact), 'Katalog kennt das Kontaktfeld der Umsatzsteuer');
ok(is_array($company), 'Katalog kennt das Firmenfeld der Umsatzsteuer');

$adminRole = (string) App::config('roles.admin', 'administrator');
$employeeRole = (string) App::config('roles.employee', 'dg_eigenmitarbeiter');
$customerRole = (string) App::config('roles.customer', 'dg_kunde');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$staff = new User(2, 'mitarbeiter', 'Mitarbeiter', '', [$employeeRole], true);
$customer = new User(3, 'kunde', 'Kunde', '', [$customerRole], true);

ok(HelpCatalog::fieldHelpVisible('kontakte-vat-id', $admin), 'Administrator sieht die Taste am bekannten Feld');
ok(HelpCatalog::fieldHelpVisible('kontakte-vat-id', $staff), 'Mitarbeiter sieht die Taste am bekannten Feld');
ok(!HelpCatalog::fieldHelpVisible('kontakte-vat-id', $customer), 'Kundenkonto sieht die Taste nicht');
ok(!HelpCatalog::fieldHelpVisible('fehlt-nicht-im-katalog', $admin), 'Unbekannte Kennung bleibt ohne Taste');
ok(!HelpCatalog::fieldHelpVisible('kontakte-vat-id', null), 'Ohne Benutzer bleibt die Taste weg');

ob_start();
$helpFieldPage = 'kontakte';
$helpFieldTab = '';
$helpFieldName = 'vat_id';
$helpFieldUser = $admin;
$user = $admin;
require $partialPath;
$adminHtml = (string) ob_get_clean();
ok(str_contains($adminHtml, 'dg-button dg-button--small'), 'Probe zeigt die kleine Taste');
ok(str_contains($adminHtml, 'Hilfe'), 'Probe zeigt den Tastentext Hilfe');
ok(str_contains($adminHtml, 'eintrag=kontakte-vat-id'), 'Probe öffnet den vorhandenen Eintrag');
ok(str_contains($adminHtml, 'von=maske'), 'Probe merkt den Aufruf von der Maske');
ok(!str_contains($adminHtml, '<label'), 'Probe legt die Taste nicht in ein Label');

ob_start();
$helpFieldPage = 'einstellungen';
$helpFieldTab = 'firmendaten';
$helpFieldName = 'tax_numbers[ust]';
$helpFieldUser = $staff;
$user = $staff;
require $partialPath;
$staffHtml = (string) ob_get_clean();
ok(str_contains($staffHtml, 'eintrag=einstellungen-firmendaten-tax-numbers-ust'), 'Mitarbeiter-Probe nutzt Seite, Reiter und Feldname');

ob_start();
$helpFieldPage = 'kontakte';
$helpFieldTab = '';
$helpFieldName = 'vat_id';
$helpFieldUser = $customer;
$user = $customer;
require $partialPath;
$customerHtml = (string) ob_get_clean();
ok(trim($customerHtml) === '', 'Kundenkonto erhält keine Taste');

ob_start();
$helpFieldPage = 'kontakte';
$helpFieldTab = '';
$helpFieldName = 'nicht-vorhanden';
$helpFieldUser = $admin;
$user = $admin;
require $partialPath;
$unknownHtml = (string) ob_get_clean();
ok(trim($unknownHtml) === '', 'Unbekanntes Feld erhält keine Taste');

$tmp = sys_get_temp_dir() . '/dg-hilfe-fh1-' . bin2hex(random_bytes(4));
hilfeFh1Write($tmp . '/de/help/kontakt-name.json', [
    'id' => 'kontakt-name',
    'label' => 'Name',
    'bereich' => 'Kontakte',
    'feld' => 'Eingabe',
    'typ' => 'Text',
    'muster' => '',
    'validierung' => 'Leerzeichen werden gekürzt',
    'zweck' => 'Anzeigename der Person',
    'abhaengigkeiten' => ['Kontaktliste'],
    'pflegeort_text' => 'Kontaktmaske',
    'pflegeort_href' => '/app?page=kontakte',
    'videos' => [],
]);
hilfeFh1Write($tmp . '/de/help/firma-ort.json', [
    'id' => 'firma-ort',
    'label' => 'Ort',
    'bereich' => 'Firma',
    'feld' => 'Eingabe',
    'typ' => 'Text',
    'muster' => '',
    'validierung' => '',
    'zweck' => 'Sitz der Firma',
    'abhaengigkeiten' => [],
    'pflegeort_text' => 'Einstellungen, Firmendaten',
    'pflegeort_href' => '/app?page=einstellungen',
    'videos' => [],
]);

HelpCatalog::setRoot($tmp);
UiLocale::use('de');

ob_start();
$hilfeEntry = HelpCatalog::find('kontakt-name', 'de');
$hilfeEntryId = 'kontakt-name';
$hilfeSearch = '';
$hilfeCareAllowed = true;
$hilfeFromMask = true;
$user = $admin;
require $root . '/views/modules/hilfe-detail.php';
$fromMaskHtml = (string) ob_get_clean();
ok(str_contains($fromMaskHtml, 'Zurück zur Liste'), 'Aufruf von der Maske behält den Rückweg zur Liste');
ok(str_contains($fromMaskHtml, 'Zurück zur Maske'), 'Aufruf von der Maske zeigt den Rückweg zur Maske');
ok(str_contains($fromMaskHtml, 'href="/app?page=kontakte"'), 'Rückweg zur Maske führt zum Pflegeort');

ob_start();
$hilfeEntry = HelpCatalog::find('firma-ort', 'de');
$hilfeEntryId = 'firma-ort';
$hilfeSearch = '';
$hilfeCareAllowed = false;
$hilfeFromMask = true;
$user = $staff;
require $root . '/views/modules/hilfe-detail.php';
$deniedHtml = (string) ob_get_clean();
ok(str_contains($deniedHtml, 'Zurück zur Liste'), 'Ohne Maskenrecht bleibt Zurück zur Liste');
ok(!str_contains($deniedHtml, 'Zurück zur Maske'), 'Ohne Maskenrecht fehlt der Rückweg zur Maske');
ok(!str_contains($deniedHtml, 'href="/app?page=einstellungen"'), 'Ohne Maskenrecht fehlt der Link zum Pflegeort');

ob_start();
$hilfeEntry = HelpCatalog::find('kontakt-name', 'de');
$hilfeEntryId = 'kontakt-name';
$hilfeSearch = 'Name';
$hilfeCareAllowed = true;
$hilfeFromMask = false;
$user = $admin;
require $root . '/views/modules/hilfe-detail.php';
$listHtml = (string) ob_get_clean();
ok(str_contains($listHtml, 'Zurück zur Liste'), 'Aufruf aus der Liste behält Zurück zur Liste');
ok(!str_contains($listHtml, 'Zurück zur Maske'), 'Aufruf aus der Liste zeigt keinen zweiten Rückweg');
ok(str_contains($listHtml, 'q=Name'), 'Rückweg aus der Liste behält die Suche');

UiLocale::use('en');
ob_start();
$helpFieldPage = 'kontakte';
$helpFieldTab = '';
$helpFieldName = 'vat_id';
$helpFieldUser = $admin;
$user = $admin;
HelpCatalog::setRoot(null);
require $partialPath;
$englishButton = (string) ob_get_clean();
ok(str_contains($englishButton, '>Help<'), 'Englische Oberfläche beschriftet die Taste mit Help');

ob_start();
HelpCatalog::setRoot($tmp);
$hilfeEntry = HelpCatalog::find('kontakt-name', 'en');
$hilfeEntryId = 'kontakt-name';
$hilfeSearch = '';
$hilfeCareAllowed = true;
$hilfeFromMask = true;
$user = $admin;
require $root . '/views/modules/hilfe-detail.php';
$englishDetail = (string) ob_get_clean();
ok(str_contains($englishDetail, 'Back to the form'), 'Englische Detailansicht nennt den Rückweg zur Maske');
ok(str_contains($englishDetail, 'Back to the list'), 'Englische Detailansicht behält den Rückweg zur Liste');

HelpCatalog::setRoot(null);
UiLocale::reset();
hilfeFh1RemoveTree($tmp);

echo "OK FH1 Hilfe selftest\n";
