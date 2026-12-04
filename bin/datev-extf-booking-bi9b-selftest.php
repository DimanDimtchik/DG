<?php
declare(strict_types=1);

/**
 * BI9b — Selftest ohne Live-DB: EXTF-Header, Zeilenmodell, Summen, Warnungen (kein Write).
 *
 * Usage: php bin/datev-extf-booking-bi9b-selftest.php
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

$ok(class_exists('DatevExtfBookingParser'), 'Klasse geladen');
$ok(DatevExtfBookingParser::SOURCE_LABEL === 'DATEV-Buchungsstapel', 'SOURCE_LABEL');
$ok(method_exists('DatevExtfBookingParser', 'parseContent'), 'parseContent');
$ok(method_exists('DatevExtfBookingParser', 'parseFile'), 'parseFile');

$metaBad = DatevExtfBookingParser::parseMetaRow(['CSV', '1', '2', 'Daten']);
$ok($metaBad['ok'] === false, 'ohne EXTF ablehnen');
$ok(str_contains((string) ($metaBad['error'] ?? ''), 'EXTF'), 'Hinweis EXTF');

$metaWrong = DatevExtfBookingParser::parseMetaRow(['EXTF', '700', '16', 'Debitoren/Kreditoren']);
$ok($metaWrong['ok'] === false, 'Stammdaten-Kategorie ablehnen');
$ok(str_contains((string) ($metaWrong['error'] ?? ''), 'Buchungsstapel'), 'Hinweis Buchungsstapel');

$metaOk = DatevExtfBookingParser::parseMetaRow([
    'EXTF', '700', '21', 'Buchungsstapel', '13',
    '20260315120000', '20260101', '20261231',
    '12345', '67890', '', 'Demo Firma', '', 'EUR',
]);
$ok($metaOk['ok'] === true, 'Meta Buchungsstapel ok');
$ok(($metaOk['meta']['period_from'] ?? '') === '2026-01-01', 'period_from');
$ok(($metaOk['meta']['period_to'] ?? '') === '2026-12-31', 'period_to');
$ok(($metaOk['meta']['consultant_number'] ?? '') === '12345', 'Berater aus Meta');
$ok(($metaOk['meta']['client_number'] ?? '') === '67890', 'Mandant aus Meta');

$ok(DatevExtfBookingParser::resolvePostingDate('1503', '2026-01-01', '2026-12-31') === '2026-03-15', 'Kurzdatum TTMM');
$ok(DatevExtfBookingParser::parseAmount('1234,56') === 1234.56, 'Betrag DE');

// Synthetischer Stapel wie DatevExtfExporter
$headerMeta = 'EXTF;700;21;Buchungsstapel;13;20260315120000;20260101;20261231;12345;67890;;Demo Firma;;EUR';
$columns = 'Umsatz (ohne Soll/Haben-Kz);Soll/Haben-Kennzeichen;WKZ Umsatz;Kurs;Basis-Umsatz;WKZ Basis-Umsatz;Konto;Gegenkonto (ohne BU-Schlüssel);BU-Schlüssel;Belegdatum;Belegfeld 1;Belegfeld 2;Buchungstext';
$line1 = '119,00;S;EUR;1;;;8400;10000;3;1503;RE-100;;Erlöse Demo';
$line2 = '119,00;H;EUR;1;;;10000;8400;3;1503;RE-100;;Zahlung/Gegenbuchung';
$line0 = '0,00;S;EUR;1;;;8400;10000;;1603;RE-0;;Null';
$lineUsd = '50,00;S;USD;1;;;8400;10000;;1703;RE-USD;;Fremdwährung';
$lineBu = '50,00;S;EUR;1;;;8400;10000;77;1803;RE-BU;;Unbekannter BU';

$csv = implode("\r\n", [$headerMeta, $columns, $line1, $line2, $line0, $lineUsd, $lineBu]) . "\r\n";

$accounts = ['8400' => true, '10000' => true];
$parsed = DatevExtfBookingParser::parseContent($csv, 'demo-extf.csv', [
    'consultant_number' => '12345',
    'client_number' => '67890',
    'account_exists' => static fn (string $a): bool => isset($accounts[$a]),
]);

$ok($parsed['ok'] === true, 'parseContent ok');
$ok(($parsed['consultant_match'] ?? false) === true, 'Berater match');
$ok(($parsed['client_match'] ?? false) === true, 'Mandant match');
$ok(($parsed['stats']['total'] ?? 0) === 5, '5 Datenzeilen');
$ok(($parsed['stats']['candidates'] ?? 0) === 3, '3 Kandidaten (0 + USD skip)');
$ok(($parsed['stats']['skipped'] ?? 0) === 2, '2 übersprungen');
$ok(($parsed['stats']['sum_soll'] ?? 0) === 169.0, 'Summe Soll 119+50');
$ok(($parsed['stats']['sum_haben'] ?? 0) === 119.0, 'Summe Haben 119');
$ok(is_string($parsed['content_hash'] ?? null) && strlen((string) $parsed['content_hash']) === 64, 'content_hash');

$byDoc = [];
foreach ($parsed['rows'] as $row) {
    $key = (string) ($row['document_field1'] ?? '') . '|' . (string) ($row['side_code'] ?? '');
    $byDoc[$key] = $row;
}

$ok(($byDoc['RE-100|S']['import_candidate'] ?? false) === true, 'RE-100 S Kandidat');
$ok(($byDoc['RE-100|S']['posting_date'] ?? '') === '2026-03-15', 'RE-100 Datum');
$ok(($byDoc['RE-100|S']['account_number'] ?? '') === '8400', 'RE-100 Konto');
$ok(($byDoc['RE-100|S']['account_exists'] ?? false) === true, 'RE-100 Konto existiert');
$ok(($byDoc['RE-0|S']['import_candidate'] ?? true) === false, '0-Betrag skip');
$ok(($byDoc['RE-USD|S']['import_candidate'] ?? true) === false, 'USD skip');
$ok(($byDoc['RE-BU|S']['tax_key_known'] ?? true) === false, 'unbekannter BU');
$ok(
    count(array_filter($byDoc['RE-BU|S']['hints'] ?? [], static fn ($h): bool => str_contains((string) $h, '77'))) === 1,
    'BU-Hinweis'
);

$mismatch = DatevExtfBookingParser::parseContent($csv, 'demo-extf.csv', [
    'consultant_number' => '99999',
    'client_number' => '11111',
]);
$ok($mismatch['ok'] === true, 'Mismatch Datei trotzdem lesbar');
$ok(($mismatch['consultant_match'] ?? true) === false, 'Berater mismatch');
$ok(($mismatch['client_match'] ?? true) === false, 'Mandant mismatch');
$ok(count($mismatch['warnings'] ?? []) >= 2, 'zwei Warnungen');

$missingAccount = DatevExtfBookingParser::parseContent(
    implode("\r\n", [$headerMeta, $columns, '10,00;S;EUR;1;;;9999;8400;;1903;RE-X;;fehlendes Konto']) . "\r\n",
    'missing.csv',
    ['account_exists' => static fn (string $a): bool => $a === '8400']
);
$ok(($missingAccount['rows'][0]['account_exists'] ?? true) === false, 'fehlendes Konto markiert');
$ok(in_array('account', $missingAccount['rows'][0]['gaps'] ?? [], true), 'gap account');

$ref = new ReflectionClass('DatevExtfBookingParser');
$src = file_get_contents($ref->getFileName() ?: '');
$ok(is_string($src) && !str_contains($src, 'LedgerExportRepository'), 'kein Ledger-Export-Write');
$ok(is_string($src) && !preg_match('/\bINSERT\b/i', $src), 'kein INSERT');
$ok(is_string($src) && !str_contains($src, 'createDraft'), 'kein createDraft');

if ($fail > 0) {
    fwrite(STDERR, "BI9b Selftest: {$fail} Fehler\n");
    exit(1);
}

echo "BI9b Selftest: PASS\n";
exit(0);
