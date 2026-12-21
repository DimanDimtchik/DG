<?php
declare(strict_types=1);

/** ML6 Buchhaltung: Masken lesen den Katalog. Deutsch bleibt der Rückfall. */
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
function ml6_accounting_catalog(string $locale): array
{
    $path = DG_ROOT . '/locales/' . $locale . '/accounting.json';
    $data = json_decode((string) file_get_contents($path), true);
    ok(is_array($data), $locale . ' Buchhaltungskatalog ist lesbar');

    return $data;
}

$de = ml6_accounting_catalog('de');
$en = ml6_accounting_catalog('en');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Buchhaltungsschlüssel');

foreach ($de as $key => $text) {
    ok(is_string($key) && str_starts_with($key, 'crm.accounting.'), 'Schlüssel ist sprachneutral: ' . $key);
    ok(is_string($text) && trim($text) !== '', 'Deutscher Buchhaltungstext ist gesetzt: ' . $key);
    ok(isset($en[$key]) && is_string($en[$key]) && trim($en[$key]) !== '', 'Englischer Buchhaltungstext ist gesetzt: ' . $key);
    ok($en[$key] !== $key && $text !== $key, 'Schlüssel erscheint nicht als Text: ' . $key);
}

UiLocale::reset();
UiLocale::use('de');
ok(AccountingUiText::shown('Offene Posten (OPOS)') === 'Offene Posten (OPOS)', 'OPOS bleibt deutsch');
ok(AccountingUiText::shown('Belege') === 'Belege', 'Belege bleibt deutsch');
ok(AccountingUiText::shown('Speichern') === 'Speichern', 'Speichern bleibt der deutsche Rahmenbutton');
ok(AccountingUiText::message('Beleg gespeichert.') === 'Beleg gespeichert.', 'Belegmeldung bleibt deutsch');
ok(AccountingUiText::message('Anlagenkarte angelegt.') === 'Anlagenkarte angelegt.', 'Anlagenmeldung bleibt deutsch');

UiLocale::use('en');
ok(AccountingUiText::shown('Offene Posten (OPOS)') === 'Open items (OPOS)', 'OPOS wird englisch');
ok(AccountingUiText::shown('Belege') === 'Documents' || AccountingUiText::shown('Belege') === 'Belege', 'Belege folgt Katalog oder Rahmen');
ok(AccountingUiText::shown('Speichern') === 'Save', 'Speichern folgt dem Rahmenkatalog');
ok(AccountingUiText::shown('Bankabgleich') === 'Bank reconciliation', 'Bankabgleich wird englisch');
ok(AccountingUiText::shown('Kassenbuch') === 'Cash book', 'Kassenbuch wird englisch');
ok(AccountingUiText::shown('Manuelle Buchungen') === 'Manual entries', 'Manuelle Buchungen werden englisch');
ok(AccountingUiText::shown('Anlagenbuch') === 'Fixed assets', 'Anlagenbuch wird englisch');
ok(AccountingUiText::shown('Gutscheine') === 'Gift vouchers', 'Gutscheine werden englisch');
ok(AccountingUiText::message('Beleg gespeichert.') === 'Document saved.', 'Belegmeldung wird englisch');
ok(AccountingUiText::message('Anlagenkarte angelegt.') === 'Asset card created.', 'Anlagenmeldung wird englisch');
ok(AccountingUiText::message('Gutschein ausgestellt.') === 'Gift voucher issued.', 'Gutscheinmeldung wird englisch');
ok(AccountingUiText::message('3 T. überf.') === '3 d overdue', 'Überfälligkeit wird englisch');
ok(AccountingUiText::message('Beleg nicht gespeichert: Testfehler') === 'Document not saved: Testfehler', 'Speicherfehler wird englisch');
ok(AccountingUiText::message('Unbekannte Fachmeldung bleibt.') === 'Unbekannte Fachmeldung bleibt.', 'unbekannte Meldung bleibt deutsch');
ok(AccountingUiText::shown('Eigene Bezeichnung bleibt') === 'Eigene Bezeichnung bleibt', 'gespeicherter Name bleibt');
ok(UiLocale::text('crm.accounting.missing_key_xyz', 'Deutscher Rückfall') === 'Deutscher Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(!str_contains(UiLocale::text('crm.accounting.missing_key_xyz', ''), 'crm.accounting.missing_key_xyz'), 'fehlender Schlüssel erscheint nicht');

$views = [
    'views/modules/buchhaltung-beleg-form.php',
    'views/modules/buchhaltung-opos.php',
    'views/modules/buchhaltung-bankabgleich.php',
    'views/modules/buchhaltung-kassenbuch.php',
    'views/modules/buchhaltung-manuelle-buchung.php',
    'views/modules/buchhaltung-anlagenbuch.php',
    'views/modules/buchhaltung-anlagenbuch-form.php',
    'views/modules/buchhaltung-anschaffungsrechner.php',
    'views/modules/buchhaltung-auswertungen.php',
    'views/modules/buchhaltung-bwa.php',
    'views/modules/buchhaltung-susa.php',
    'views/modules/buchhaltung-ustva.php',
    'views/modules/buchhaltung-steuerberater-export.php',
    'views/modules/buchhaltung-jahresabschluss.php',
    'views/modules/buchhaltung-ueberweisungen.php',
    'views/modules/buchhaltung-konten.php',
    'views/modules/buchhaltung-kontenuebersicht.php',
    'views/modules/gutscheine.php',
    'views/modules/gutscheine-form.php',
    'views/partials/accounting-period-filter.php',
    'views/partials/belege-table-import.php',
    'views/partials/voucher-document-chain.php',
];
foreach ($views as $view) {
    $html = (string) file_get_contents(DG_ROOT . '/' . $view);
    ok(str_contains($html, 'AccountingUiText::'), $view . ' liest den Katalog');
}

$opos = (string) file_get_contents(DG_ROOT . '/views/modules/buchhaltung-opos.php');
$bwa = (string) file_get_contents(DG_ROOT . '/views/modules/buchhaltung-bwa.php');
$ustva = (string) file_get_contents(DG_ROOT . '/views/modules/buchhaltung-ustva.php');
$manual = (string) file_get_contents(DG_ROOT . '/views/modules/buchhaltung-manuelle-buchung.php');
$printUstva = (string) file_get_contents(DG_ROOT . '/views/print/ustva.php');
$printBwa = (string) file_get_contents(DG_ROOT . '/views/print/bwa.php');
$printSusa = (string) file_get_contents(DG_ROOT . '/views/print/susa.php');
$printKasse = (string) file_get_contents(DG_ROOT . '/views/print/kassenbuch.php');
$index = (string) file_get_contents(DG_ROOT . '/index.php');

ok(str_contains($opos, "'Offene Posten (OPOS)'"), 'OPOS behält den deutschen Rückfall');
ok(str_contains($bwa, "'BWA'") || str_contains($bwa, 'BWA'), 'BWA behält den deutschen Rückfall');
ok(str_contains($ustva, "'Umsatzsteuer-Voranmeldung'"), 'UStVA behält den deutschen Rückfall');
ok(str_contains($manual, "'Manuelle Buchungen'"), 'Manuelle Buchungen behalten den deutschen Rückfall');
ok(!str_contains($printUstva, 'AccountingUiText::'), 'UStVA-Druck bleibt deutsch');
ok(!str_contains($printBwa, 'AccountingUiText::'), 'BWA-Druck bleibt deutsch');
ok(!str_contains($printSusa, 'AccountingUiText::'), 'SuSa-Druck bleibt deutsch');
ok(!str_contains($printKasse, 'AccountingUiText::'), 'Kassenbuch-Druck bleibt deutsch');
ok(str_contains($index, 'AccountingUiText::message'), 'Buchhaltungsmeldungen laufen über den Katalogrückfall');
ok(str_contains($index, "AccountingUiText::shown('Anlagenbuch')"), 'Anlagenbuch-Titel liest den Katalog');
ok(str_contains($index, "AccountingUiText::shown('Offene Posten')"), 'OPOS-Titel liest den Katalog');
ok(str_contains($index, "AccountingUiText::shown('Gutscheine')"), 'Gutschein-Titel liest den Katalog');

UiLocale::reset();
echo "ML6 Buchhaltung Selftest bestanden.\n";
