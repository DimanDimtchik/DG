<?php
declare(strict_types=1);

/**
 * KH2 — Katalog lesen, Liste, Suche.
 * Usage: php bin/hilfe-kh2-selftest.php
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

function hilfeKh2Write(string $path, array $data): void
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

function hilfeKh2RemoveTree(string $dir): void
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
            hilfeKh2RemoveTree($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

$autoload = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
$index = (string) file_get_contents(DG_ROOT . '/index.php');
$view = (string) file_get_contents(DG_ROOT . '/views/modules/hilfe.php');
$catalogSource = (string) file_get_contents(DG_ROOT . '/src/Help/HelpCatalog.php');

ok(str_contains($autoload, "'HelpCatalog' => '/src/Help/HelpCatalog.php'"), 'Autoload kennt den Hilfe-Katalog');
ok(class_exists('HelpCatalog'), 'Klasse HelpCatalog ist ladbar');
ok(str_contains($index, 'HelpCatalog::search'), 'Hilfeseite sucht über den Katalog');
ok(str_contains($index, "\$_GET['q']"), 'Suche liest den Suchtext aus der Adresse');
ok(str_contains($index, "'hilfeSearch'"), 'Suchtext geht an die Ansicht');
ok(str_contains($index, "'hilfeEntries'"), 'Trefferliste geht an die Ansicht');
ok(str_contains($index, "'hilfeCatalogEmpty'"), 'Leerer Katalog geht an die Ansicht');
ok(str_contains($view, 'dg-form'), 'Hilfeseite hat das Suchformular');
ok(str_contains($view, 'dg-field'), 'Suchfeld steht in einem Formularfeld');
ok(str_contains($view, 'dg-form-actions'), 'Suchknopf steht in der Aktionszeile');
ok(str_contains($view, 'dg-table'), 'Hilfeseite zeigt die Liste als Tabelle');
ok(str_contains($view, 'dg-table-wrap'), 'Tabelle steht im Tabellenrahmen');
ok(str_contains($view, 'name="q"'), 'Suchfeld heißt q');
ok(str_contains($view, "UiLocale::text('crm.help.search'"), 'Suchbeschriftung kommt aus dem Sprachkatalog');
ok(str_contains($view, "UiLocale::text('crm.help.empty'"), 'Leerer Katalog hat einen eigenen Satz');
ok(str_contains($view, 'Noch keine Einträge da.'), 'Leerer Katalog sagt, dass noch keine Einträge da sind');
ok(!str_contains($view, 'eintrag='), 'Liste öffnet in diesem Schritt noch keine Detailansicht');
ok(!preg_match('/\bKH[0-9]/', $view), 'Hilfeseite zeigt keinen Plan-Code');
ok(!str_contains($catalogSource, 'kontakte-ust-id'), 'Katalog legt in diesem Schritt keine Feldeinträge an');
ok(!is_dir(DG_ROOT . '/locales/de/help') || (glob(DG_ROOT . '/locales/de/help/*.json') ?: []) === [], 'Deutscher Hilfeordner hat noch keine Feldeinträge');
ok(!is_dir(DG_ROOT . '/locales/en/help') || (glob(DG_ROOT . '/locales/en/help/*.json') ?: []) === [], 'Englischer Hilfeordner hat noch keine Feldeinträge');

UiLocale::reset();
UiLocale::use('de');
HelpCatalog::setRoot(null);
$liveEmpty = HelpCatalog::all();
ok($liveEmpty === [], 'Ohne Feldeinträge ist der Katalog leer');
ok(HelpCatalog::search('') === [], 'Leere Suche zeigt die leere Liste');

$tmp = sys_get_temp_dir() . '/dg-hilfe-kh2-' . bin2hex(random_bytes(4));
hilfeKh2Write($tmp . '/de/help/kontakt-name.json', [
    'id' => 'kontakt-name',
    'label' => 'Name',
    'bereich' => 'Kontakte',
    'feld' => 'Eingabe',
    'typ' => 'Text',
    'muster' => 'Keines geprüft',
    'validierung' => 'Leerzeichen werden gekürzt',
    'zweck' => 'Anzeigename der Person',
    'abhaengigkeiten' => ['Kontaktliste'],
    'pflegeort_text' => 'Kontaktmaske',
    'pflegeort_href' => '/app?page=kontakte',
    'videos' => [],
]);
hilfeKh2Write($tmp . '/de/help/firma-ort.json', [
    'id' => 'firma-ort',
    'label' => 'Ort',
    'bereich' => 'Firma',
    'feld' => 'Eingabe',
    'typ' => 'Text',
    'muster' => 'Keines geprüft',
    'validierung' => 'Keine Formatprüfung',
    'zweck' => 'Sitz der Firma',
    'abhaengigkeiten' => [],
    'pflegeort_text' => 'Einstellungen, Firmendaten',
    'pflegeort_href' => '/app?page=einstellungen',
    'videos' => [],
]);
hilfeKh2Write($tmp . '/en/help/kontakt-name.json', [
    'id' => 'kontakt-name',
    'label' => 'Name',
    'bereich' => 'Contacts',
    'feld' => 'Input',
    'typ' => 'Text',
    'muster' => 'None checked',
    'validierung' => 'Spaces are trimmed',
    'zweck' => 'Display name of the person',
    'abhaengigkeiten' => ['Contact list'],
    'pflegeort_text' => 'Contact form',
    'pflegeort_href' => '/app?page=kontakte',
    'videos' => [],
]);
file_put_contents($tmp . '/de/help/kaputt.json', '{');
hilfeKh2Write($tmp . '/de/help/ohne-id.json', [
    'label' => 'Ohne Kennung',
    'bereich' => 'Test',
    'zweck' => 'Wird verworfen',
]);

HelpCatalog::setRoot($tmp);
UiLocale::use('de');
$all = HelpCatalog::all();
ok(count($all) === 2, 'Katalog liest die gültigen deutschen Einträge');
ok(($all[0]['id'] ?? '') === 'kontakt-name' && ($all[1]['id'] ?? '') === 'firma-ort', 'Liste ist nach Label sortiert');
ok(HelpCatalog::search('') === $all, 'Leere Suche zeigt die ganze Liste');
ok(count(HelpCatalog::search('name')) === 1 && (HelpCatalog::search('name')[0]['id'] ?? '') === 'kontakt-name', 'Suche trifft das Label');
ok(count(HelpCatalog::search('SITZ')) === 1 && (HelpCatalog::search('SITZ')[0]['id'] ?? '') === 'firma-ort', 'Suche trifft den Zweck ohne Großschreibung');
ok(count(HelpCatalog::search('kontakte')) === 1 && (HelpCatalog::search('kontakte')[0]['id'] ?? '') === 'kontakt-name', 'Suche trifft den Bereich');
ok(HelpCatalog::search('unbekannt') === [], 'Suche ohne Treffer bleibt leer');
ok(($all[0]['pflegeort_href'] ?? '') === '/app?page=kontakte', 'Eintrag behält den Pflegeort für die spätere Detailansicht');

UiLocale::use('en');
$english = HelpCatalog::all();
$byId = [];
foreach ($english as $entry) {
    $byId[(string) ($entry['id'] ?? '')] = $entry;
}
ok(($byId['kontakt-name']['bereich'] ?? '') === 'Contacts', 'Englische Oberfläche liest den englischen Eintrag');
ok(($byId['firma-ort']['label'] ?? '') === 'Ort', 'Fehlender englischer Eintrag fällt auf Deutsch zurück');
ok(count(HelpCatalog::search('display')) === 1, 'Englische Suche trifft den englischen Zweck');

ob_start();
$hilfeSearch = '';
$hilfeEntries = [];
$hilfeCatalogEmpty = true;
require DG_ROOT . '/views/modules/hilfe.php';
$emptyHtml = (string) ob_get_clean();
ok(str_contains($emptyHtml, 'Noch keine Einträge da.'), 'Leere Hilfeseite zeigt den Satz zum leeren Katalog');
ok(str_contains($emptyHtml, 'dg-form') && str_contains($emptyHtml, 'dg-table'), 'Leere Hilfeseite zeigt Suche und Liste');

ob_start();
$hilfeSearch = 'Name';
$hilfeEntries = HelpCatalog::search('Name', 'de');
$hilfeCatalogEmpty = false;
UiLocale::use('de');
require DG_ROOT . '/views/modules/hilfe.php';
$listHtml = (string) ob_get_clean();
ok(str_contains($listHtml, '>Name<'), 'Liste zeigt das Label');
ok(str_contains($listHtml, '>Kontakte<'), 'Liste zeigt den Bereich');
ok(str_contains($listHtml, 'Anzeigename der Person'), 'Liste zeigt den Zweck');
ok(!str_contains($listHtml, 'Noch keine Einträge da.'), 'Gefüllte Liste zeigt nicht den Satz zum leeren Katalog');

ob_start();
$hilfeSearch = 'xyz';
$hilfeEntries = [];
$hilfeCatalogEmpty = false;
require DG_ROOT . '/views/modules/hilfe.php';
$missHtml = (string) ob_get_clean();
ok(str_contains($missHtml, 'Keine Einträge zu dieser Suche.'), 'Suche ohne Treffer nennt den leeren Treffer');
ok(str_contains($missHtml, 'Zurücksetzen'), 'Aktive Suche bietet das Zurücksetzen');

HelpCatalog::setRoot(null);
UiLocale::reset();
hilfeKh2RemoveTree($tmp);

echo "OK KH2 Hilfe selftest\n";
