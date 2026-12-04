<?php
declare(strict_types=1);

/**
 * BI8b — Selftest ohne Live-DB: Alias-Map, Offen-Filter, Beträge DE/EN, Zeilenmodell (kein Write).
 *
 * Usage: php bin/voucher-opos-csv-bi8b-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

$fail = 0;
$ok = static function (bool $cond, string $msg) use (&$fail): void {
    if ($cond) {
        echo "OK: {$msg}\n";

        return;
    }
    echo "FAIL: {$msg}\n";
    $fail++;
};

$ok(class_exists('VoucherOposCsvParser'), 'Klasse geladen');
$ok(VoucherOposCsvParser::SOURCE_LABEL === 'CSV Lexoffice/sevDesk', 'SOURCE_LABEL');
$ok(method_exists('VoucherOposCsvParser', 'parseFile'), 'parseFile');
$ok(method_exists('VoucherOposCsvParser', 'parseRows'), 'parseRows');
$ok(method_exists('VoucherOposCsvParser', 'aliases'), 'aliases');

$aliases = VoucherOposCsvParser::aliases();
$ok(isset($aliases['invoice_number'], $aliases['status'], $aliases['gross_amount']), 'Pflicht-Aliasse');
$ok(in_array('rechnungsnummer', $aliases['invoice_number'], true), 'Alias Rechnungsnummer');
$ok(in_array('payment_status', $aliases['status'], true), 'Alias payment_status');

// Beträge DE / EN
$ok(VoucherOposCsvParser::parseAmount('1.234,56') === 1234.56, 'Betrag DE 1.234,56');
$ok(VoucherOposCsvParser::parseAmount('1,234.56') === 1234.56, 'Betrag EN 1,234.56');
$ok(VoucherOposCsvParser::parseAmount('119,00') === 119.0, 'Betrag DE 119,00');
$ok(VoucherOposCsvParser::parseAmount('119.00') === 119.0, 'Betrag EN 119.00');
$ok(VoucherOposCsvParser::parseAmount('') === null, 'Betrag leer → null');
$ok(VoucherOposCsvParser::parseAmount('1.100') === 1100.0, 'Betrag DE Tausender ohne Nachkomma');

$ok(VoucherOposCsvParser::parseTaxRate('19%') === 19, 'Steuersatz 19%');
$ok(VoucherOposCsvParser::parseTaxRate('7') === 7, 'Steuersatz 7');
$ok(VoucherOposCsvParser::parseTaxRate('16') === null, 'Steuersatz 16 abgelehnt');

$ok(VoucherOposCsvParser::parseDate('15.03.2026') === '2026-03-15', 'Datum DE');
$ok(VoucherOposCsvParser::parseDate('2026-03-15') === '2026-03-15', 'Datum ISO');

$ok(VoucherOposCsvParser::mapDirection('Ausgangsrechnung') === 'income', 'Richtung Ausgang');
$ok(VoucherOposCsvParser::mapDirection('Eingang') === 'expense', 'Richtung Eingang');
$ok(VoucherOposCsvParser::mapDirection('foobar') === null, 'Richtung unklar');

$open = VoucherOposCsvParser::classifyOpenStatus('offen', '', '', false);
$ok($open['kind'] === 'open', 'Status offen');
$paid = VoucherOposCsvParser::classifyOpenStatus('bezahlt', '', '', false);
$ok($paid['kind'] === 'excluded', 'Status bezahlt ausgeschlossen');
$partial = VoucherOposCsvParser::classifyOpenStatus('teilbezahlt', '', '119,00', false);
$ok($partial['kind'] === 'partial', 'Status teilbezahlt');
$openAmt = VoucherOposCsvParser::classifyOpenStatus('', '50,00', '119,00', false);
$ok($openAmt['kind'] === 'partial', 'Offenbetrag < Brutto → Teilzahlung');
$openFull = VoucherOposCsvParser::classifyOpenStatus('', '119,00', '119,00', false);
$ok($openFull['kind'] === 'open', 'Offenbetrag = Brutto → offen');
$storno = VoucherOposCsvParser::classifyOpenStatus('storniert', '', '', false);
$ok($storno['kind'] === 'excluded', 'Storno ausgeschlossen');
$draft = VoucherOposCsvParser::classifyOpenStatus('draft', '', '', false);
$ok($draft['kind'] === 'excluded', 'Draft ausgeschlossen');

// Datei ohne Status-Spalte → ablehnen
$noStatus = VoucherOposCsvParser::parseRows([
    ['Rechnungsnummer', 'Datum', 'Name', 'Brutto', 'Typ'],
    ['RE-1', '01.01.2026', 'Demo GmbH', '119,00', 'Ausgang'],
], 'test-no-status.csv');
$ok($noStatus['ok'] === false, 'ohne Status: ok=false');
$ok(str_contains((string) $noStatus['error'], 'Status-Spalte fehlt'), 'ohne Status: Hinweis');

$forced = VoucherOposCsvParser::parseRows([
    ['Rechnungsnummer', 'Datum', 'Name', 'Brutto', 'Typ'],
    ['RE-1', '01.01.2026', 'Demo GmbH', '119,00', 'Ausgang'],
], 'test-force.csv', ['treat_all_as_open' => true]);
$ok($forced['ok'] === true, 'treat_all_as_open: ok');
$ok(($forced['stats']['candidates'] ?? 0) === 1, 'treat_all_as_open: 1 Kandidat');

// Temp-CSV mit gemischten Zeilen
$tmp = sys_get_temp_dir() . '/dg-bi8b-' . bin2hex(random_bytes(4)) . '.csv';
$csv = "Typ;Rechnungsnummer;Rechnungsdatum;Name;USt-IdNr.;Brutto;Netto;MwSt;Steuersatz;Status;Währung\r\n"
    . "Ausgang;RE-100;15.03.2026;Kunde Alpha;DE111222333;1.234,56;1.037,45;197,11;19;offen;EUR\r\n"
    . "Eingang;ER-200;16.03.2026;Liefer Beta;;119,00;100,00;19,00;19;bezahlt;EUR\r\n"
    . "Ausgang;RE-101;17.03.2026;Kunde Gamma;;200,00;168,07;31,93;19;teilbezahlt;EUR\r\n"
    . "Sales;INV-9;2026-04-01;Customer Delta;;1,234.56;;;19;open;EUR\r\n"
    . "Ausgang;RE-USD;18.03.2026;Kunde USD;;100,00;;;19;offen;USD\r\n"
    . "Unklar;RE-X;19.03.2026;Firma;;50,00;;;19;offen;EUR\r\n";
file_put_contents($tmp, $csv);

$parsed = VoucherOposCsvParser::parseFile($tmp);
@unlink($tmp);

$ok($parsed['ok'] === true, 'parseFile ok');
$ok($parsed['has_status_column'] === true, 'Status-Spalte erkannt');
$ok(($parsed['stats']['total'] ?? 0) === 6, '6 Datenzeilen');
$ok(($parsed['stats']['candidates'] ?? 0) === 2, '2 Import-Kandidaten (offen DE + open EN)');
$ok(($parsed['stats']['skipped'] ?? 0) === 4, '4 übersprungen');

$byInvoice = [];
foreach ($parsed['rows'] as $row) {
    $byInvoice[(string) ($row['invoice_number'] ?? '')] = $row;
}

$ok(($byInvoice['RE-100']['import_candidate'] ?? false) === true, 'RE-100 Kandidat');
$ok(($byInvoice['RE-100']['voucher_type'] ?? '') === 'income', 'RE-100 income');
$ok(($byInvoice['RE-100']['gross_amount'] ?? 0) === 1234.56, 'RE-100 Brutto');
$ok(($byInvoice['RE-100']['tax_rate'] ?? 0) === 19, 'RE-100 Steuersatz');

$ok(($byInvoice['ER-200']['import_candidate'] ?? true) === false, 'ER-200 bezahlt skip');
$ok(($byInvoice['ER-200']['skip_reason'] ?? '') !== '', 'ER-200 skip_reason');

$ok(($byInvoice['RE-101']['import_candidate'] ?? true) === false, 'RE-101 Teilzahlung skip');
$ok(str_contains((string) ($byInvoice['RE-101']['skip_reason'] ?? ''), 'Teilzahlung'), 'RE-101 Teilzahlung Hinweis');

$ok(($byInvoice['INV-9']['import_candidate'] ?? false) === true, 'INV-9 EN Kandidat');
$ok(($byInvoice['INV-9']['gross_amount'] ?? 0) === 1234.56, 'INV-9 EN Brutto');
$ok(($byInvoice['INV-9']['net_amount'] ?? null) === null || is_float($byInvoice['INV-9']['net_amount']), 'INV-9 Netto optional');

$ok(($byInvoice['RE-USD']['import_candidate'] ?? true) === false, 'USD skip');
$ok(($byInvoice['RE-X']['import_candidate'] ?? true) === false, 'unklare Belegart skip');

// Lücken: fehlender Kontakt/Brutto
$gap = VoucherOposCsvParser::parseRows([
    ['Typ', 'Rechnungsnummer', 'Datum', 'Name', 'Brutto', 'Status'],
    ['Ausgang', 'RE-GAP', '01.02.2026', '', '', 'offen'],
], 'gap.csv');
$ok(($gap['rows'][0]['import_candidate'] ?? false) === true, 'Lücken-Zeile bleibt Kandidat');
$ok(in_array('contact_name', $gap['rows'][0]['gaps'] ?? [], true), 'Lücke contact_name');
$ok(in_array('gross_amount', $gap['rows'][0]['gaps'] ?? [], true), 'Lücke gross_amount');
$ok(($gap['stats']['gaps'] ?? 0) === 1, 'stats.gaps = 1');

// Kein Write-Pfad in der Klasse
$ref = new ReflectionClass('VoucherOposCsvParser');
$src = file_get_contents($ref->getFileName() ?: '');
$ok(is_string($src) && !str_contains($src, 'VoucherRepository::'), 'kein VoucherRepository-Write');
$ok(is_string($src) && !str_contains($src, 'createDraft'), 'kein createDraft');
$ok(is_string($src) && !preg_match('/\bINSERT\b/i', $src), 'kein INSERT');

if ($fail > 0) {
    fwrite(STDERR, "BI8b Selftest: {$fail} Fehler\n");
    exit(1);
}

echo "BI8b Selftest: PASS\n";
exit(0);
