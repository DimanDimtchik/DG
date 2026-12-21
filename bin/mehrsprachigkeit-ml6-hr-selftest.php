<?php
declare(strict_types=1);

/** ML6 HR / Zeit / Lohn: Masken lesen den Katalog. Deutsch bleibt der Rückfall. */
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
function ml6_hr_catalog(string $locale): array
{
    $path = DG_ROOT . '/locales/' . $locale . '/hr.json';
    $data = json_decode((string) file_get_contents($path), true);
    ok(is_array($data), $locale . ' HR-Katalog ist lesbar');

    return $data;
}

$de = ml6_hr_catalog('de');
$en = ml6_hr_catalog('en');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben HR-Schlüssel');

foreach ($de as $key => $text) {
    ok(is_string($key) && str_starts_with($key, 'crm.hr.'), 'Schlüssel ist sprachneutral: ' . $key);
    ok(is_string($text) && trim($text) !== '', 'Deutscher HR-Text ist gesetzt: ' . $key);
    ok(isset($en[$key]) && is_string($en[$key]) && trim($en[$key]) !== '', 'Englischer HR-Text ist gesetzt: ' . $key);
    ok($en[$key] !== $key && $text !== $key, 'Schlüssel erscheint nicht als Text: ' . $key);
}

UiLocale::reset();
UiLocale::use('de');
ok(HrUiText::shown('Teams') === 'Teams', 'Teams bleibt deutsch');
ok(HrUiText::shown('Zeiterfassung') === 'Zeiterfassung', 'Zeiterfassung bleibt deutsch');
ok(HrUiText::shown('Lohnarten') === 'Lohnarten', 'Lohnarten bleibt deutsch');
ok(HrUiText::shown('Akademie') === 'Akademie', 'Akademie bleibt deutsch');
ok(HrUiText::message('Lohnart gespeichert.') === 'Lohnart gespeichert.', 'Lohnmeldung bleibt deutsch');
ok(HrUiText::message('2 Lohnart-Position(en) aus Stamm übernommen.') === '2 Lohnart-Position(en) aus Stamm übernommen.', 'Lohnart-Positionen bleiben deutsch');

UiLocale::use('en');
ok(HrUiText::shown('Teams') === 'Teams', 'Teams bleibt Teams auf Englisch');
ok(HrUiText::shown('Zeiterfassung') === 'Time tracking', 'Zeiterfassung wird englisch');
ok(HrUiText::shown('Lohnarten') === 'Pay types', 'Lohnarten wird englisch');
ok(HrUiText::shown('Akademie') === 'Academy', 'Akademie wird englisch');
ok(HrUiText::shown('Speichern') === 'Save', 'Speichern folgt dem Katalog oder Rahmen');
ok(HrUiText::message('Lohnart gespeichert.') === 'Pay type saved.', 'Lohnmeldung wird englisch');
ok(HrUiText::message('2 Lohnart-Position(en) aus Stamm übernommen.') === '2 pay type line(s) taken from master data.', 'Lohnart-Positionen werden englisch');
ok(HrUiText::message('Storno-Lauf angelegt.') === 'Reversal run created.', 'Storno-Lauf wird englisch');
ok(HrUiText::message('Unbekannte Fachmeldung bleibt.') === 'Unbekannte Fachmeldung bleibt.', 'unbekannte Meldung bleibt deutsch');
ok(HrUiText::shown('Eigene Teambezeichnung') === 'Eigene Teambezeichnung', 'gespeicherter Name bleibt');
ok(UiLocale::text('crm.hr.fehlt', 'Deutscher Rückfall') === 'Deutscher Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(!str_contains(UiLocale::text('crm.hr.fehlt', ''), 'crm.hr.fehlt'), 'fehlender Schlüssel erscheint nicht');

$views = [
    'views/modules/hr-teams.php',
    'views/modules/hr-abteilungen.php',
    'views/modules/hr-stellen.php',
    'views/modules/hr-bewerber.php',
    'views/modules/hr-vertragsvorlagen.php',
    'views/modules/zeiterfassung.php',
    'views/modules/zeiterfassung-urlaub.php',
    'views/modules/lohn-lohnarten.php',
    'views/modules/lohn-monatslauf.php',
    'views/modules/akademie.php',
];
foreach ($views as $view) {
    $html = (string) file_get_contents(DG_ROOT . '/' . $view);
    ok(str_contains($html, 'HrUiText::'), $view . ' liest den Katalog');
}

$teams = (string) file_get_contents(DG_ROOT . '/views/modules/hr-teams.php');
$bewerber = (string) file_get_contents(DG_ROOT . '/views/modules/hr-bewerber.php');
$lohnarten = (string) file_get_contents(DG_ROOT . '/views/modules/lohn-lohnarten.php');
$personnel = (string) file_get_contents(DG_ROOT . '/views/partials/hr-personnel-events.php');
$index = (string) file_get_contents(DG_ROOT . '/index.php');
ok(str_contains($teams, "'Teams je Abteilung"), 'Teams behält den deutschen Rückfall');
ok(str_contains($bewerber, "HrUiText::shown('Bewerber')"), 'Bewerber-Titel liest den Katalog');
ok(str_contains($lohnarten, "'Lohnart bearbeiten'"), 'Lohnarten behält den deutschen Rückfall');
ok(!str_contains($personnel, 'HrUiText::'), 'Personalereignisse bleiben beim Kontaktkatalog');
ok(str_contains($index, 'HrUiText::message'), 'HR-Meldungen laufen über den Katalogrückfall');
ok(str_contains($index, "HrUiText::shown('Zeiterfassung')"), 'Zeiterfassungs-Titel liest den Katalog');
ok(!str_contains($index, "HrUiText::shown('Dashboard')"), 'Dashboard-Titel bleibt außerhalb dieses Blocks');
ok(!str_contains($index, "HrUiText::message('Einkaufs-Einstellungen"), 'Einkaufs-Einstellungen bleiben außerhalb dieses Blocks');

UiLocale::reset();
echo "ML6 HR/Zeit/Lohn Selftest bestanden.\n";
