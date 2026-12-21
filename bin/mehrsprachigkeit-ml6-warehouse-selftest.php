<?php
declare(strict_types=1);

/** ML6 Warenwirtschaft: Masken lesen den Katalog. Deutsch bleibt der Rückfall. */
require dirname(__DIR__) . '/bootstrap.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

/**
 * @return array<string, string>
 */
function ml6_warehouse_catalog(string $locale): array
{
    $path = DG_ROOT . '/locales/' . $locale . '/warehouse.json';
    $data = json_decode((string) file_get_contents($path), true);
    ok(is_array($data), $locale . ' Warenwirtschaftskatalog ist lesbar');

    return $data;
}

$de = ml6_warehouse_catalog('de');
$en = ml6_warehouse_catalog('en');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Warenwirtschaftsschlüssel');

foreach ($de as $key => $text) {
    ok(is_string($key) && str_starts_with($key, 'crm.warehouse.'), 'Schlüssel ist sprachneutral: ' . $key);
    ok(is_string($text) && trim($text) !== '', 'Deutscher Warenwirtschaftstext ist gesetzt: ' . $key);
    ok(isset($en[$key]) && is_string($en[$key]) && trim($en[$key]) !== '', 'Englischer Warenwirtschaftstext ist gesetzt: ' . $key);
    ok($en[$key] !== $key && $text !== $key, 'Schlüssel erscheint nicht als Text: ' . $key);
}

UiLocale::reset();
UiLocale::use('de');
ok(WarehouseUiText::shown('Lager') === 'Lager', 'Lager bleibt deutsch');
ok(WarehouseUiText::shown('Artikel') === 'Artikel', 'Artikel bleibt deutsch');
ok(WarehouseUiText::shown('Speichern') === 'Speichern', 'Speichern bleibt der deutsche Rahmenbutton');
ok(WarehouseUiText::message('Lagerkorrektur gebucht.') === 'Lagerkorrektur gebucht.', 'Lagermeldung bleibt deutsch');
ok(WarehouseUiText::message('Inventur #4 gestartet.') === 'Inventur #4 gestartet.', 'Inventurstart bleibt deutsch');
ok(StockMovementRepository::reasonLabel('receipt') !== '', 'Bewegungsgrund bleibt intern gesetzt');

UiLocale::use('en');
ok(WarehouseUiText::shown('Lager') === 'Warehouse', 'Lager wird englisch');
ok(WarehouseUiText::shown('Artikel') === 'Item', 'Artikel wird englisch');
ok(WarehouseUiText::shown('Speichern') === 'Save', 'Speichern folgt dem Rahmenkatalog');
ok(WarehouseUiText::shown('Rezeptur') === 'Recipes', 'Rezeptur wird englisch');
ok(WarehouseUiText::shown('Reklamation') === 'Complaint', 'Reklamation wird englisch');
ok(WarehouseUiText::message('Lagerkorrektur gebucht.') === 'Stock adjustment posted.', 'Lagermeldung wird englisch');
ok(WarehouseUiText::message('Inventur #4 gestartet.') === 'Stock count #4 started.', 'Inventurstart wird englisch');
ok(WarehouseUiText::message('3 Position(en) als Wareneingang gebucht.') === '3 line(s) posted as goods receipt.', 'Wareneingang wird englisch');
ok(WarehouseUiText::message('Einkaufsliste aktualisiert (2 Einträge).') === 'Purchase list updated (2 entries).', 'Einkaufsliste wird englisch');
ok(WarehouseUiText::message('Reklamation gespeichert (1 Datei).') === 'Complaint saved (1 file).', 'Reklamation mit einer Datei wird englisch');
ok(WarehouseUiText::message('Reklamation gespeichert (2 Dateien).') === 'Complaint saved (2 files).', 'Reklamation mit mehreren Dateien wird englisch');
ok(WarehouseUiText::message('Es sind 80 Einträge. Bitte einen Suchtext eingeben.') === 'There are 80 entries. Please enter a search text.', 'Suchgrenze wird englisch');
ok(WarehouseUiText::message('1 Stunde') === '1 hour', 'Dauer eine Stunde wird englisch');
ok(WarehouseUiText::message('45 Min.') === '45 min.', 'Dauer in Minuten wird englisch');
ok(WarehouseUiText::message('Unbekannte Fachmeldung bleibt.') === 'Unbekannte Fachmeldung bleibt.', 'unbekannte Meldung bleibt deutsch');
ok(WarehouseUiText::shown('Eigene Artikelbezeichnung') === 'Eigene Artikelbezeichnung', 'gespeicherter Name bleibt');
ok(UiLocale::text('crm.warehouse.fehlt', 'Deutscher Rückfall') === 'Deutscher Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(!str_contains(UiLocale::text('crm.warehouse.fehlt', ''), 'crm.warehouse.fehlt'), 'fehlender Schlüssel erscheint nicht');

$views = [
    'views/modules/artikel-leistungen.php',
    'views/settings/tab-calendar-articles.php',
    'views/modules/lager.php',
    'views/modules/rezeptur.php',
    'views/modules/rezeptur-form.php',
    'views/modules/rezeptur-maschinen.php',
    'views/modules/rezeptur-maschine-form.php',
    'views/modules/rezeptur-fliesslinien.php',
    'views/modules/reklamation.php',
    'views/modules/reklamation-form.php',
];
foreach ($views as $view) {
    $html = (string) file_get_contents(DG_ROOT . '/' . $view);
    ok(str_contains($html, 'WarehouseUiText::'), $view . ' liest den Katalog');
}

$articles = (string) file_get_contents(DG_ROOT . '/views/modules/artikel-leistungen.php');
$catalog = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
$lager = (string) file_get_contents(DG_ROOT . '/views/modules/lager.php');
$rezeptur = (string) file_get_contents(DG_ROOT . '/views/modules/rezeptur.php');
$print = (string) file_get_contents(DG_ROOT . '/views/print/inventur-zaehlliste.php');
$struktur = (string) file_get_contents(DG_ROOT . '/views/settings/tab-lager-struktur.php');
$einheiten = (string) file_get_contents(DG_ROOT . '/views/settings/tab-einheiten.php');
$index = (string) file_get_contents(DG_ROOT . '/index.php');
ok(str_contains($articles, "'Artikel & Leistungen'") || str_contains($articles, 'Artikel &amp; Leistungen') || str_contains($articles, 'Artikel & Leistungen'), 'Artikelseite behält den deutschen Rückfall');
ok(str_contains($catalog, 'Artikelnummer'), 'Artikelmaske behält den deutschen Rückfall Artikelnummer');
ok(str_contains($lager, "'Bestandsübersicht'"), 'Lager behält den deutschen Rückfall');
ok(str_contains($rezeptur, "'Neues Rezept'"), 'Rezeptur behält den deutschen Rückfall');
ok(!str_contains($print, 'WarehouseUiText::'), 'Inventurdruck bleibt deutsch');
ok(!str_contains($struktur, 'WarehouseUiText::'), 'Lagerstruktur bleibt beim Einstellungsblock');
ok(!str_contains($einheiten, 'WarehouseUiText::'), 'Einheiten bleiben beim Einstellungsblock');
ok(str_contains($index, 'WarehouseUiText::message'), 'Warenwirtschaftsmeldungen laufen über den Katalogrückfall');
ok(str_contains($index, "WarehouseUiText::shown('Lager')"), 'Lagertitel liest den Katalog');
ok(str_contains($index, "['Artikelnummer', 'Bezeichnung'"), 'Lager-CSV bleibt deutsch');
ok(str_contains($index, 'Einheiten-Auswahl gespeichert.'), 'Einheiten-Einstellungen bleiben deutsch');

UiLocale::reset();
echo "ML6 Warenwirtschaft Selftest bestanden.\n";
