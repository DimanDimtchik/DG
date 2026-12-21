<?php
declare(strict_types=1);

/** ML6 Registerkasse: Masken lesen den Katalog. Deutsch bleibt der Rückfall. */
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
function ml6_cash_catalog(string $locale): array
{
    $path = DG_ROOT . '/locales/' . $locale . '/cash.json';
    $data = json_decode((string) file_get_contents($path), true);
    ok(is_array($data), $locale . ' Registerkassenkatalog ist lesbar');

    return $data;
}

$de = ml6_cash_catalog('de');
$en = ml6_cash_catalog('en');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Registerkassenschlüssel');

foreach ($de as $key => $text) {
    ok(is_string($key) && str_starts_with($key, 'crm.cash.'), 'Schlüssel ist sprachneutral: ' . $key);
    ok(is_string($text) && trim($text) !== '', 'Deutscher Registerkassentext ist gesetzt: ' . $key);
    ok(isset($en[$key]) && is_string($en[$key]) && trim($en[$key]) !== '', 'Englischer Registerkassentext ist gesetzt: ' . $key);
    ok($en[$key] !== $key && $text !== $key, 'Schlüssel erscheint nicht als Text: ' . $key);
}

UiLocale::reset();
UiLocale::use('de');
ok(CashRegisterUiText::shown('Filialen') === 'Filialen', 'Filialen bleibt deutsch');
ok(CashRegisterUiText::shown('Kassen') === 'Kassen', 'Kassen bleibt deutsch');
ok(CashRegisterUiText::shown('Bons') === 'Bons', 'Bons bleibt deutsch');
ok(CashRegisterUiText::shown('Speichern') === 'Speichern', 'Speichern bleibt der deutsche Rahmenbutton');
ok(CashRegisterUiText::message('Filiale gespeichert.') === 'Filiale gespeichert.', 'Filialmeldung bleibt deutsch');
ok(CashRegisterUiText::message('Bon als Entwurf gestartet.') === 'Bon als Entwurf gestartet.', 'Bonmeldung bleibt deutsch');
ok(CashRegisterUiText::shown('Ladenkasse') === 'Ladenkasse', 'Kassentyp bleibt deutsch');

UiLocale::use('en');
ok(CashRegisterUiText::shown('Filialen') === 'Branches', 'Filialen wird Branches');
ok(CashRegisterUiText::shown('Kassen') === 'Registers', 'Kassen wird Registers');
ok(CashRegisterUiText::shown('Bons') === 'Receipts', 'Bons wird Receipts');
ok(CashRegisterUiText::shown('Tagesabschluss') === 'Daily close', 'Tagesabschluss wird englisch');
ok(CashRegisterUiText::shown('TSE-Zuordnung') === 'TSE assignment', 'TSE-Zuordnung wird englisch');
ok(CashRegisterUiText::shown('Bon-Journal') === 'Receipt journal', 'Bon-Journal wird englisch');
ok(CashRegisterUiText::shown('Speichern') === 'Save', 'Speichern folgt dem Katalog oder Rahmen');
ok(CashRegisterUiText::shown('Ladenkasse') === 'Store register', 'Kassentyp wird englisch');
ok(CashRegisterUiText::message('Filiale gespeichert.') === 'Branch saved.', 'Filialmeldung wird englisch');
ok(CashRegisterUiText::message('Bon als Entwurf gestartet.') === 'Receipt started as draft.', 'Bonmeldung wird englisch');
ok(CashRegisterUiText::message('Kasse geöffnet (Sitzung #12).') === 'Register opened (session #12).', 'Sitzungsöffnung wird englisch');
ok(CashRegisterUiText::message('Sitzung geschlossen (#9).') === 'Session closed (#9).', 'Sitzungsschluss wird englisch');
ok(CashRegisterUiText::message('Tagesabschluss gespeichert (#3).') === 'Daily close saved (#3).', 'Tagesabschlussmeldung wird englisch');
ok(CashRegisterUiText::message('Unbekannte Fachmeldung bleibt.') === 'Unbekannte Fachmeldung bleibt.', 'unbekannte Meldung bleibt deutsch');
ok(CashRegisterUiText::shown('Eigene Bezeichnung bleibt') === 'Eigene Bezeichnung bleibt', 'gespeicherter Name bleibt');
ok(UiLocale::text('crm.cash.missing_key_xyz', 'Deutscher Rückfall') === 'Deutscher Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(!str_contains(UiLocale::text('crm.cash.missing_key_xyz', ''), 'crm.cash.missing_key_xyz'), 'fehlender Schlüssel erscheint nicht');

$views = [
    'views/modules/registerkasse-filialen.php',
    'views/modules/registerkasse-filiale-form.php',
    'views/modules/registerkasse-kassen.php',
    'views/modules/registerkasse-kasse-form.php',
    'views/modules/registerkasse-bons.php',
    'views/modules/registerkasse-bon.php',
    'views/modules/registerkasse-journal.php',
    'views/modules/registerkasse-sitzung-oeffnen.php',
    'views/modules/registerkasse-sitzung-schliessen.php',
    'views/modules/registerkasse-tagesabschluss.php',
    'views/modules/registerkasse-tse.php',
    'views/modules/registerkasse-tse-form.php',
    'views/modules/registerkasse-meldung.php',
    'views/modules/registerkasse-meldung-form.php',
    'views/settings/tab-registerkasse-fibu.php',
    'views/settings/tab-tse.php',
    'views/partials/cash-tse-outage-banner.php',
];
foreach ($views as $view) {
    $html = (string) file_get_contents(DG_ROOT . '/' . $view);
    ok(str_contains($html, 'CashRegisterUiText::'), $view . ' liest den Katalog');
}

$filialen = (string) file_get_contents(DG_ROOT . '/views/modules/registerkasse-filialen.php');
$bons = (string) file_get_contents(DG_ROOT . '/views/modules/registerkasse-bons.php');
$journal = (string) file_get_contents(DG_ROOT . '/views/modules/registerkasse-journal.php');
$index = (string) file_get_contents(DG_ROOT . '/index.php');

ok(str_contains($filialen, "'Filialen'"), 'Filialen behält den deutschen Rückfall');
ok(str_contains($bons, "'Bon starten'") || str_contains($bons, 'Bon starten'), 'Bons behält den deutschen Rückfall');
ok(str_contains($journal, "'Bon-Journal'") || str_contains($journal, 'Bon-Journal'), 'Journal behält den deutschen Rückfall');
ok(str_contains($index, 'CashRegisterUiText::message'), 'Registerkassenmeldungen laufen über den Katalogrückfall');
ok(str_contains($index, "CashRegisterUiText::shown('Filialen')"), 'Filialen-Titel liest den Katalog');
ok(str_contains($index, "CashRegisterUiText::shown('Tagesabschluss')"), 'Tagesabschluss-Titel liest den Katalog');
ok(str_contains($index, "CashRegisterUiText::shown('TSE-Zuordnung')"), 'TSE-Titel liest den Katalog');

$printBon = DG_ROOT . '/src/CashRegister/CashReceiptPrintService.php';
ok(is_readable($printBon), 'Bon-Druckdienst liegt vor');
$printSrc = (string) file_get_contents($printBon);
ok(!str_contains($printSrc, 'CashRegisterUiText::'), 'Bon-Druck bleibt deutsch');

UiLocale::reset();
echo "ML6 Registerkasse Selftest bestanden.\n";
