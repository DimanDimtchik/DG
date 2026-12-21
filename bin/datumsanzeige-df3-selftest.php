<?php
declare(strict_types=1);

/** DF3: FiBu-Anzeige und Eingabe deutsch, Speicherung ISO, Export bleibt maschinell. */
require dirname(__DIR__) . '/bootstrap.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

$posted = [
    'voucher_date' => '03.04.2026',
    'date_from' => '2026-04-01',
    'items' => [
        ['expiry_date' => '1.5.2026'],
    ],
    'gap_row' => [
        4 => ['voucher_date' => '04/03/2026'],
    ],
    'note' => '03.04.2026',
];
DateDisplay::normalizeSubmittedDates($posted);
ok($posted['voucher_date'] === '2026-04-03', 'deutsche Belegdatum-Eingabe wird ISO');
ok($posted['date_from'] === '2026-04-01', 'ISO-Filter bleibt ISO');
ok($posted['items'][0]['expiry_date'] === '2026-05-01', 'MHD ohne führende Null wird ISO');
ok($posted['gap_row'][4]['voucher_date'] === '04/03/2026', 'Schrägstrich bleibt stehen und wird nicht geraten');
ok($posted['note'] === '03.04.2026', 'Freitext wird nicht als Datum umgeschrieben');

ok(DateDisplay::parseDateDe('04/03/2026') === null, 'Schrägstrich wird beim Speichern abgelehnt');
ok(DateDisplay::inputValue('2026-04-03') === '03.04.2026', 'Formular zeigt den gespeicherten Tag deutsch');
ok(View::formatDateDeLabel('2026-04-03') === '03.04.2026', 'Liste zeigt TT.MM.JJJJ');
ok(View::formatDateDeLabel('') === '—', 'leeres Datum bleibt Strich, nicht der heutige Tag');
ok(View::formatDateTimeDeLabel('2026-04-03 11:40:59') === '03.04.2026 11:40', 'Zeitstempel ohne Sekunden');

$html = View::dateInputDe('voucher_date', '2026-04-03', ['id' => 'dg-voucher-date', 'required' => true]);
ok(str_contains($html, 'value="03.04.2026"'), 'sichtbarer Feldwert ist deutsch');
ok(str_contains($html, 'placeholder="TT.MM.JJJJ"'), 'Platzhalter nennt die eindeutige Form');
ok(!str_contains($html, 'type="date"'), 'sichtbares Feld folgt nicht der Browser-Locale');
ok(str_contains($html, 'name="voucher_date"'), 'Feldname bleibt erhalten');

$period = AccountingPeriodFilter::fromRequest([
    'year' => 2026,
    'date_from' => '03.04.2026',
    'date_to' => '30.04.2026',
]);
ok($period->dateFrom === '2026-04-03' && $period->dateTo === '2026-04-30', 'Zeitraumfilter liest TT.MM.JJJJ und speichert ISO');
ok($period->label === '03.04.2026 – 30.04.2026', 'Zeitraumkopf bleibt deutsch');

$slashPeriod = AccountingPeriodFilter::fromRequest([
    'year' => 2026,
    'date_from' => '04/03/2026',
    'date_to' => '04/30/2026',
]);
ok($slashPeriod->dateFrom === '2026-01-01' && $slashPeriod->label === 'Jahr 2026', 'Schrägstrich im Filter wird nicht als Zeitraum gelesen');

$fibuViews = [
    'views/modules/buchhaltung-belege.php',
    'views/modules/buchhaltung-beleg-form.php',
    'views/modules/buchhaltung-opos.php',
    'views/modules/buchhaltung-bankabgleich.php',
    'views/modules/buchhaltung-kassenbuch.php',
    'views/modules/buchhaltung-kontenuebersicht.php',
    'views/modules/buchhaltung-manuelle-buchung.php',
    'views/modules/buchhaltung-anlagenbuch.php',
    'views/modules/buchhaltung-anlagenbuch-form.php',
    'views/modules/buchhaltung-gutscheine.php',
    'views/modules/buchhaltung-jahresabschluss.php',
    'views/partials/accounting-period-filter.php',
    'views/partials/voucher-document-chain.php',
    'views/print/voucher-document.php',
    'views/print/kassenbuch.php',
    'views/print/kontoauszug.php',
    'views/modules/registerkasse-journal.php',
    'views/modules/registerkasse-tagesabschluss.php',
    'views/modules/registerkasse-sitzung-oeffnen.php',
    'views/settings/tab-elster.php',
    'views/modules/lohn-monatslauf.php',
];
foreach ($fibuViews as $relative) {
    $source = (string) file_get_contents(DG_ROOT . '/' . $relative);
    ok(!str_contains($source, 'type="date"'), $relative . ' ohne Browser-Datumsfeld');
    ok(!str_contains($source, 'JJJJ-MM-TT'), $relative . ' ohne ISO-Hinweis für Endnutzer');
}

$datev = (string) file_get_contents(DG_ROOT . '/src/Accounting/DatevExtfExporter.php');
ok(str_contains($datev, "date('Ymd'"), 'DATEV-Export bleibt maschinell');

echo "Fertig.\n";
