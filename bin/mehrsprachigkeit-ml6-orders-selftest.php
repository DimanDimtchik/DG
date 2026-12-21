<?php
declare(strict_types=1);

/** ML6 Dienstleistungen / Auftrag: Masken lesen den Katalog. Deutsch bleibt der Rückfall. */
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
function ml6_orders_catalog(string $locale): array
{
    $path = DG_ROOT . '/locales/' . $locale . '/orders.json';
    $data = json_decode((string) file_get_contents($path), true);
    ok(is_array($data), $locale . ' Auftragskatalog ist lesbar');

    return $data;
}

$de = ml6_orders_catalog('de');
$en = ml6_orders_catalog('en');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Auftragsschlüssel');

foreach ($de as $key => $text) {
    ok(is_string($key) && str_starts_with($key, 'crm.orders.'), 'Schlüssel ist sprachneutral: ' . $key);
    ok(is_string($text) && trim($text) !== '', 'Deutscher Auftragstext ist gesetzt: ' . $key);
    ok(isset($en[$key]) && is_string($en[$key]) && trim($en[$key]) !== '', 'Englischer Auftragstext ist gesetzt: ' . $key);
    ok($en[$key] !== $key && $text !== $key, 'Schlüssel erscheint nicht als Text: ' . $key);
}

UiLocale::reset();
UiLocale::use('de');
ok(OrderUiText::shown('Stand') === 'Stand', 'Stand bleibt deutsch');
ok(OrderUiText::shown('Auftrag') === 'Auftrag', 'Auftrag bleibt deutsch');
ok(OrderUiText::message('Auftrag nicht gefunden.') === 'Auftrag nicht gefunden.', 'Auftragsmeldung bleibt deutsch');
ok(OrderUiText::statusLabel('new', 'Neu') === 'Neu', 'Katalogstand bleibt deutsch');
ok(OrderUiText::statusLabel('new', 'Montage') === 'Montage', 'Eigene Standbezeichnung bleibt');
ok(OrderJobService::statusLabels()['new'] === 'Neu', 'Fachstand bleibt intern deutsch');

UiLocale::use('en');
ok(OrderUiText::shown('Stand') === 'Status', 'Stand wird englisch');
ok(OrderUiText::shown('Auftrag') === 'Order', 'Auftrag wird englisch');
ok(OrderUiText::shown('Zusatz') === 'Additional', 'Zusatz folgt dem Auftragskatalog');
ok(OrderUiText::shown('Vorgang') === 'Process', 'Vorgang folgt dem Auftragskatalog');
ok(OrderUiText::message('Auftrag nicht gefunden.') === 'Order not found.', 'Auftragsmeldung wird englisch');
ok(OrderUiText::message('2 Aufträge sind überfällig.') === '2 orders are overdue.', 'Überfälligkeit wird englisch');
ok(OrderUiText::message('Die Marke hat keinen Beginn. Die Bestätigung setzt Beginn und Frist.') === 'The marker has no start. Confirmation sets the start and Due date.', 'Markenhinweis wird englisch');
ok(OrderUiText::message('Unbekannte Fachmeldung bleibt.') === 'Unbekannte Fachmeldung bleibt.', 'unbekannte Meldung bleibt deutsch');
ok(OrderUiText::statusLabel('new', 'Neu') === 'New', 'Katalogstand wird englisch');
ok(OrderUiText::statusLabel('new', 'Montage') === 'Montage', 'Eigene Standbezeichnung bleibt englisch unübersetzt');
ok(UiLocale::text('crm.orders.fehlt', 'Deutscher Rückfall') === 'Deutscher Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(!str_contains(UiLocale::text('crm.orders.fehlt', ''), 'crm.orders.fehlt'), 'fehlender Schlüssel erscheint nicht');

$views = [
    'views/modules/buchhaltung-belege.php',
    'views/modules/auftraege.php',
    'views/modules/auftrag.php',
    'views/modules/auftraege-board.php',
    'views/modules/auftraege-auswertung.php',
    'views/modules/auftraege-pipeline.php',
    'views/modules/auftraege-zeitplan.php',
    'views/public/kundenstand.php',
    'views/partials/auftrag-zeitplan-schritte.php',
    'views/partials/auftrag-zeitplan-verschieben.php',
];
foreach ($views as $view) {
    $html = (string) file_get_contents(DG_ROOT . '/' . $view);
    ok(str_contains($html, 'OrderUiText::'), $view . ' liest den Katalog');
}

$akte = (string) file_get_contents(DG_ROOT . '/views/modules/auftrag.php');
$liste = (string) file_get_contents(DG_ROOT . '/views/modules/auftraege.php');
$zeitplan = (string) file_get_contents(DG_ROOT . '/views/modules/auftraege-zeitplan.php');
$public = (string) file_get_contents(DG_ROOT . '/views/public/kundenstand.php');
$index = (string) file_get_contents(DG_ROOT . '/index.php');
ok(str_contains($akte, "'Stand'") && str_contains($akte, "'Nummer'"), 'Akte behält den deutschen Rückfall');
ok(str_contains($liste, 'nur eigene Aufträge'), 'Liste behält den Hinweis auf eigene Aufträge');
ok(str_contains($zeitplan, 'Bitte den Filter enger setzen'), 'Zeitplan behält den Filterhinweis');
ok(str_contains($public, 'UiLocale::htmlLang()'), 'Kundenstand setzt die Seitensprache');
ok(str_contains($public, 'Dieser Link ist ungültig oder nicht mehr gültig.') || str_contains($public, 'Stand und Termin dieses Auftrags.'), 'Kundenstand behält den deutschen Rückfall');
ok(str_contains($index, 'OrderUiText::message'), 'Auftragsmeldungen laufen über den Katalogrückfall');
ok(str_contains($index, "OrderUiText::shown('Angebote')"), 'Pipeline-Titel liest den Katalog');

UiLocale::reset();
echo "ML6 Auftrag Selftest bestanden.\n";
