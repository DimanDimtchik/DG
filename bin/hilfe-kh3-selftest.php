<?php
declare(strict_types=1);

/**
 * KH3 — Detailansicht mit allen Angaben aus dem Fachziel.
 * Usage: php bin/hilfe-kh3-selftest.php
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

function hilfeKh3Write(string $path, array $data): void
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

function hilfeKh3RemoveTree(string $dir): void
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
            hilfeKh3RemoveTree($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

$index = (string) file_get_contents(DG_ROOT . '/index.php');
$listView = (string) file_get_contents(DG_ROOT . '/views/modules/hilfe.php');
$detailView = (string) file_get_contents(DG_ROOT . '/views/modules/hilfe-detail.php');
$catalogSource = (string) file_get_contents(DG_ROOT . '/src/Help/HelpCatalog.php');

ok(is_file(DG_ROOT . '/views/modules/hilfe-detail.php'), 'Detailansicht liegt als eigene Ansicht vor');
ok(str_contains($index, "\$_GET['eintrag']"), 'Hilfeseite liest die Eintrags-Kennung aus der Adresse');
ok(str_contains($index, 'HelpCatalog::find'), 'Detailansicht liest den Eintrag aus dem Katalog');
ok(str_contains($index, "'modules/hilfe-detail'"), 'Bekannte Kennung öffnet die Detailansicht');
ok(str_contains($index, 'HelpCatalog::careHrefAllowed'), 'Pflegeort prüft den Zugriff auf die Maske');
ok(str_contains($index, "'hilfeEntry'"), 'Eintrag geht an die Detailansicht');
ok(str_contains($index, "'hilfeCareAllowed'"), 'Pflegeort-Zugriff geht an die Detailansicht');
ok(str_contains($listView, 'eintrag='), 'Liste öffnet die Detailansicht');
ok(str_contains($listView, 'dg-table__actions'), 'Liste hat eine Aktionsspalte');
ok(str_contains($listView, 'dg-button dg-button--small'), 'Aktion in der Liste ist ein kleiner Knopf');
ok(str_contains($detailView, 'dg-wrap'), 'Detailansicht nutzt den Seitenrahmen');
ok(str_contains($detailView, 'dg-dl'), 'Detailansicht zeigt die Angaben als Definitionsliste');
ok(str_contains($detailView, 'dg-panel'), 'Detailansicht steht in einem Panel');
ok(str_contains($detailView, 'partials/back-nav'), 'Detailansicht hat den Rückweg zur Liste');
ok(str_contains($detailView, "UiLocale::text('crm.help.pattern'"), 'Muster steht in der Detailansicht');
ok(str_contains($detailView, "UiLocale::text('crm.help.validation'"), 'Validierung steht in der Detailansicht');
ok(str_contains($detailView, "UiLocale::text('crm.help.dependencies'"), 'Abhängigkeiten stehen in der Detailansicht');
ok(str_contains($detailView, "UiLocale::text('crm.help.care_place'"), 'Pflegeort steht in der Detailansicht');
ok(str_contains($detailView, "UiLocale::text('crm.help.videos'"), 'Videos stehen in der Detailansicht');
ok(str_contains($detailView, 'Keines geprüft.'), 'Fehlendes Muster sagt, dass keines geprüft wird');
ok(!preg_match('/\bKH[0-9]/', $listView . $detailView), 'Hilfeseiten zeigen keinen Plan-Code');
ok(!str_contains($catalogSource, 'kontakte-ust-id'), 'Katalog legt in diesem Schritt keine Feldeinträge an');
ok(!is_dir(DG_ROOT . '/locales/de/help') || (glob(DG_ROOT . '/locales/de/help/*.json') ?: []) === [], 'Deutscher Hilfeordner hat noch keine Feldeinträge');
ok(!is_dir(DG_ROOT . '/locales/en/help') || (glob(DG_ROOT . '/locales/en/help/*.json') ?: []) === [], 'Englischer Hilfeordner hat noch keine Feldeinträge');

$de = json_decode((string) file_get_contents(DG_ROOT . '/locales/de/frame.json'), true);
$en = json_decode((string) file_get_contents(DG_ROOT . '/locales/en/frame.json'), true);
ok(is_array($de) && ($de['crm.help.care_place'] ?? '') === 'Pflegeort', 'Deutscher Text Pflegeort steht im Katalog');
ok(is_array($en) && ($en['crm.help.care_place'] ?? '') === 'Where to edit', 'Englischer Text zum Pflegeort steht im Katalog');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Rahmenschlüssel');

$adminRole = (string) App::config('roles.admin', 'administrator');
$employeeRole = (string) App::config('roles.employee', 'dg_eigenmitarbeiter');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$staff = new User(2, 'mitarbeiter', 'Mitarbeiter', '', [$employeeRole], true);

ok(HelpCatalog::carePageSlug('/app?page=kontakte') === 'kontakte', 'Pflegeort Kontakte liefert den Seitennamen');
ok(HelpCatalog::carePageSlug('/app?page=einstellungen&tab=firma') === 'einstellungen', 'Pflegeort Firma liefert die Einstellungsseite');
ok(HelpCatalog::carePageSlug('https://example.test/app?page=kontakte') === '', 'Fremde Adresse gilt nicht als Pflegeort');
ok(HelpCatalog::careHrefAllowed('/app?page=kontakte', $admin), 'Administrator darf den Pflegeort Kontakte öffnen');
ok(HelpCatalog::careHrefAllowed('/app?page=einstellungen', $admin), 'Administrator darf den Pflegeort Einstellungen öffnen');
ok(!HelpCatalog::careHrefAllowed('/app?page=einstellungen', $staff), 'Mitarbeiter ohne Einstellungsrecht öffnet den Pflegeort Einstellungen nicht');

$tmp = sys_get_temp_dir() . '/dg-hilfe-kh3-' . bin2hex(random_bytes(4));
hilfeKh3Write($tmp . '/de/help/kontakt-name.json', [
    'id' => 'kontakt-name',
    'label' => 'Name',
    'bereich' => 'Kontakte',
    'feld' => 'Eingabe',
    'typ' => 'Text',
    'muster' => '',
    'validierung' => 'Leerzeichen werden gekürzt',
    'zweck' => 'Anzeigename der Person',
    'abhaengigkeiten' => ['Kontaktliste', 'Belegkopf'],
    'pflegeort_text' => 'Kontaktmaske',
    'pflegeort_href' => '/app?page=kontakte',
    'videos' => [
        ['slug' => 'kontakt-name', 'titel' => 'Name eintragen'],
    ],
]);
hilfeKh3Write($tmp . '/de/help/firma-ort.json', [
    'id' => 'firma-ort',
    'label' => 'Ort',
    'bereich' => 'Firma',
    'feld' => 'Eingabe',
    'typ' => 'Text',
    'muster' => 'Keines geprüft',
    'validierung' => '',
    'zweck' => 'Sitz der Firma',
    'abhaengigkeiten' => [],
    'pflegeort_text' => 'Einstellungen, Firmendaten',
    'pflegeort_href' => '/app?page=einstellungen',
    'videos' => [],
]);
hilfeKh3Write($tmp . '/en/help/kontakt-name.json', [
    'id' => 'kontakt-name',
    'label' => 'Name',
    'bereich' => 'Contacts',
    'feld' => 'Input',
    'typ' => 'Text',
    'muster' => '',
    'validierung' => 'Spaces are trimmed',
    'zweck' => 'Display name of the person',
    'abhaengigkeiten' => ['Contact list'],
    'pflegeort_text' => 'Contact form',
    'pflegeort_href' => '/app?page=kontakte',
    'videos' => [
        ['slug' => 'kontakt-name', 'titel' => 'Enter the name'],
    ],
]);

HelpCatalog::setRoot($tmp);
UiLocale::reset();
UiLocale::use('de');

$found = HelpCatalog::find('kontakt-name');
ok(is_array($found) && ($found['label'] ?? '') === 'Name', 'Katalog findet den Eintrag über die Kennung');
ok(HelpCatalog::find('fehlt') === null, 'Unbekannte Kennung liefert keinen Eintrag');
ok(HelpCatalog::find('../kontakt-name') === null, 'Kennung mit Pfad wird verworfen');
ok(HelpCatalog::find('') === null, 'Leere Kennung liefert keinen Eintrag');

UiLocale::use('en');
$english = HelpCatalog::find('kontakt-name');
ok(is_array($english) && ($english['bereich'] ?? '') === 'Contacts', 'Englische Oberfläche liest den englischen Eintrag');
$fallback = HelpCatalog::find('firma-ort');
ok(is_array($fallback) && ($fallback['label'] ?? '') === 'Ort', 'Fehlender englischer Eintrag fällt auf Deutsch zurück');

UiLocale::use('de');
ob_start();
$hilfeSearch = 'Name';
$hilfeEntries = HelpCatalog::search('Name', 'de');
$hilfeCatalogEmpty = false;
require DG_ROOT . '/views/modules/hilfe.php';
$listHtml = (string) ob_get_clean();
ok(str_contains($listHtml, 'eintrag=kontakt-name'), 'Liste verlinkt den gefundenen Eintrag');
ok(str_contains($listHtml, 'Anzeigen'), 'Liste bietet die Aktion Anzeigen');
ok(str_contains($listHtml, 'q=Name'), 'Detail-Link behält die Suche');

ob_start();
$hilfeEntry = HelpCatalog::find('kontakt-name', 'de');
$hilfeEntryId = 'kontakt-name';
$hilfeSearch = 'Name';
$hilfeCareAllowed = true;
require DG_ROOT . '/views/modules/hilfe-detail.php';
$detailHtml = (string) ob_get_clean();
ok(str_contains($detailHtml, '>Name<'), 'Detail zeigt das Label');
ok(str_contains($detailHtml, '>Eingabe<'), 'Detail zeigt das Feld');
ok(str_contains($detailHtml, '>Text<'), 'Detail zeigt den Typ');
ok(str_contains($detailHtml, 'Keines geprüft.'), 'Leeres Muster sagt, dass keines geprüft wird');
ok(str_contains($detailHtml, 'Leerzeichen werden gekürzt'), 'Detail zeigt die Validierung');
ok(str_contains($detailHtml, 'Anzeigename der Person'), 'Detail zeigt den Zweck');
ok(str_contains($detailHtml, 'Kontaktliste') && str_contains($detailHtml, 'Belegkopf'), 'Detail zeigt die Abhängigkeiten');
ok(str_contains($detailHtml, 'href="/app?page=kontakte"'), 'Mit Zugriff ist der Pflegeort ein Link');
ok(str_contains($detailHtml, 'Kontaktmaske'), 'Pflegeort-Link trägt den Ortstext');
ok(str_contains($detailHtml, 'Name eintragen'), 'Detail nennt das hinterlegte Video');
ok(str_contains($detailHtml, 'page=hilfe') && str_contains($detailHtml, 'q=Name'), 'Rückweg behält die Suche');
ok(!str_contains($detailHtml, 'akademie'), 'Detail setzt in diesem Schritt noch keinen Akademie-Link');

ob_start();
$hilfeEntry = HelpCatalog::find('firma-ort', 'de');
$hilfeEntryId = 'firma-ort';
$hilfeSearch = '';
$hilfeCareAllowed = false;
require DG_ROOT . '/views/modules/hilfe-detail.php';
$deniedHtml = (string) ob_get_clean();
ok(str_contains($deniedHtml, 'Einstellungen, Firmendaten'), 'Ohne Zugriff bleibt der Pflegeort als Text');
ok(!str_contains($deniedHtml, 'href="/app?page=einstellungen"'), 'Ohne Zugriff fehlt der Link zum Pflegeort');
ok(str_contains($deniedHtml, 'Keine Prüfung im Programm hinterlegt.'), 'Leere Validierung sagt, dass keine Prüfung hinterlegt ist');
ok(str_contains($deniedHtml, 'Keine Abhängigkeit hinterlegt.'), 'Leere Abhängigkeiten haben einen eigenen Satz');
ok(str_contains($deniedHtml, 'Kein Video hinterlegt.'), 'Leere Videoliste hat einen eigenen Satz');

ob_start();
$hilfeEntry = null;
$hilfeEntryId = 'fehlt';
$hilfeSearch = '';
$hilfeCareAllowed = false;
require DG_ROOT . '/views/modules/hilfe-detail.php';
$missingHtml = (string) ob_get_clean();
ok(str_contains($missingHtml, 'Dieser Eintrag ist nicht vorhanden.'), 'Unbekannte Kennung nennt den fehlenden Eintrag');
ok(!str_contains($missingHtml, 'dg-dl'), 'Fehlender Eintrag zeigt keine Angabenliste');

UiLocale::use('en');
ob_start();
$hilfeEntry = HelpCatalog::find('kontakt-name', 'en');
$hilfeEntryId = 'kontakt-name';
$hilfeSearch = '';
$hilfeCareAllowed = true;
require DG_ROOT . '/views/modules/hilfe-detail.php';
$englishHtml = (string) ob_get_clean();
ok(str_contains($englishHtml, 'Where to edit'), 'Englische Detailansicht nennt den Pflegeort auf Englisch');
ok(str_contains($englishHtml, 'Display name of the person'), 'Englische Detailansicht zeigt den englischen Zweck');
ok(str_contains($englishHtml, 'None is checked.'), 'Englische Detailansicht sagt, dass kein Muster geprüft wird');

HelpCatalog::setRoot(null);
UiLocale::reset();
hilfeKh3RemoveTree($tmp);

echo "OK KH3 Hilfe selftest\n";
