<?php
declare(strict_types=1);

/**
 * BI9c — Selftest ohne Live-DB-Write: Preview-Service, SKR-Abgleich, kein Journal-Write.
 *
 * Usage: php bin/datev-extf-booking-bi9c-selftest.php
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

$ok(class_exists('DatevExtfBookingImportService'), 'Klasse geladen');
$ok(DatevExtfBookingImportService::SOURCE === 'datev_extf_booking', 'SOURCE');
$ok(DatevExtfBookingImportService::PENDING_KEY === 'crm_datev_extf_booking_pending', 'PENDING_KEY');
$ok(method_exists('DatevExtfBookingImportService', 'buildPreview'), 'buildPreview');
$ok(method_exists('DatevExtfBookingImportService', 'stageLocalCopy'), 'stageLocalCopy');
$ok(DatevExtfBookingImportService::isAllowedFilename('stapel.csv'), 'csv erlaubt');
$ok(DatevExtfBookingImportService::isAllowedFilename('stapel.txt'), 'txt erlaubt');
$ok(!DatevExtfBookingImportService::isAllowedFilename('stapel.pdf'), 'pdf nicht erlaubt');
$ok(str_contains(DatevExtfBookingImportService::acceptAttribute(), '.csv'), 'accept csv');
$ok(!str_contains(DatevExtfBookingImportService::userPhrasePreviewOnly(), 'BI9'), 'keine Plan-Codes Phrase');
$ok(!str_contains(DatevExtfBookingImportService::userHintMissingReceipts(), 'BI9'), 'keine Plan-Codes Hint');

$headerMeta = 'EXTF;700;21;Buchungsstapel;13;20260315120000;20260101;20261231;12345;67890;;Demo Firma;;EUR';
$columns = 'Umsatz (ohne Soll/Haben-Kz);Soll/Haben-Kennzeichen;WKZ Umsatz;Kurs;Basis-Umsatz;WKZ Basis-Umsatz;Konto;Gegenkonto (ohne BU-Schlüssel);BU-Schlüssel;Belegdatum;Belegfeld 1;Belegfeld 2;Buchungstext';
$line1 = '119,00;S;EUR;1;;;8400;10000;3;1503;RE-100;;Erlöse Demo';
$line2 = '119,00;H;EUR;1;;;10000;8400;3;1503;RE-100;;Zahlung/Gegenbuchung';
$lineGap = '10,00;S;EUR;1;;;9999;8400;;1603;RE-GAP;;fehlendes Konto';
$csv = implode("\r\n", [$headerMeta, $columns, $line1, $line2, $lineGap]) . "\r\n";

$tmpDir = sys_get_temp_dir() . '/dg-bi9c-' . bin2hex(random_bytes(4));
$ok(@mkdir($tmpDir, 0755, true) || is_dir($tmpDir), 'Temp-Dir');
$tmpFile = $tmpDir . '/demo-extf.csv';
$ok(file_put_contents($tmpFile, $csv) !== false, 'Temp-Datei geschrieben');

$accounts = ['8400' => true, '10000' => true];
$opts = [
    'consultant_number' => '12345',
    'client_number' => '67890',
    'account_exists' => static fn (string $a): bool => isset($accounts[$a]),
    'previous_content_hash' => '',
];

$staged = DatevExtfBookingImportService::stageLocalCopy($tmpFile, 'demo-extf.csv');
$ok(is_file($staged), 'stageLocalCopy');
$preview = DatevExtfBookingImportService::buildPreview($staged, $opts);
$ok($preview['ok'] === true, 'buildPreview ok');
$ok(($preview['consultant_match'] ?? false) === true, 'Berater match');
$ok(($preview['client_match'] ?? false) === true, 'Mandant match');
$ok(($preview['write_enabled'] ?? true) === false, 'write_enabled false');
$ok((int) ($preview['stats']['total'] ?? 0) === 3, '3 Zeilen');
$ok((int) ($preview['stats']['candidates'] ?? 0) === 3, '3 Kandidaten');
$ok((int) ($preview['stats']['account_gaps'] ?? 0) === 1, '1 Kontenlücke');
$ok(($preview['stats']['balanced'] ?? false) === false, 'Soll/Haben ungleich wegen Gap-Zeile');
$ok(is_string($preview['content_hash'] ?? null) && strlen((string) $preview['content_hash']) === 64, 'content_hash');

$statuses = [];
foreach ($preview['rows'] as $row) {
    $statuses[(string) ($row['document_field1'] ?? '')] = (string) ($row['preview_status'] ?? '');
}
$ok(($statuses['RE-100'] ?? '') === 'Vorschau ok', 'Status ok Zeile');
$ok(($statuses['RE-GAP'] ?? '') === 'Konto prüfen', 'Status Gap Zeile');

$mismatch = DatevExtfBookingImportService::buildPreview($staged, [
    'consultant_number' => '99999',
    'client_number' => '11111',
    'account_exists' => static fn (string $a): bool => isset($accounts[$a]),
]);
$ok($mismatch['ok'] === true, 'Mismatch lesbar');
$ok(($mismatch['consultant_match'] ?? true) === false, 'Berater mismatch');
$ok(count($mismatch['warnings'] ?? []) >= 2, 'Mismatch-Warnungen');

$dup = DatevExtfBookingImportService::buildPreview($staged, array_merge($opts, [
    'previous_content_hash' => (string) $preview['content_hash'],
]));
$ok(!empty($dup['duplicate_hash']), 'duplicate_hash erkannt');
$ok(
    count(array_filter($dup['warnings'] ?? [], static fn ($w): bool => str_contains((string) $w, 'Doppelbuchung'))) === 1,
    'Doppel-Warnung'
);

$enriched = DatevExtfBookingImportService::enrichPreviewRow([
    'import_candidate' => true,
    'account_exists' => true,
    'contra_exists' => true,
    'gaps' => [],
    'skip_reason' => null,
]);
$ok(($enriched['preview_status'] ?? '') === 'Vorschau ok', 'enrich ok');
$ok(($enriched['has_skr_gap'] ?? true) === false, 'enrich kein Gap');

$parserOpts = DatevExtfBookingImportService::parserOptions([
    'consultant_number' => '12-345',
    'client_number' => '67 890',
    'account_exists' => static fn (string $a): bool => $a === '8400',
]);
$ok($parserOpts['consultant_number'] === '12345', 'parserOptions Berater sanitize');
$ok($parserOpts['client_number'] === '67890', 'parserOptions Mandant sanitize');
$ok(is_callable($parserOpts['account_exists']), 'parserOptions Callback');

$ref = new ReflectionClass('DatevExtfBookingImportService');
$src = (string) file_get_contents($ref->getFileName() ?: '');
$ok(!str_contains($src, 'createDraft'), 'kein createDraft');
$ok(!str_contains($src, 'LedgerRepository::'), 'kein direkter LedgerRepository-Write');
$ok(($preview['write_enabled'] ?? true) === false, 'Preview write_enabled false');

$view = (string) file_get_contents(DG_ROOT . '/views/partials/datev-extf-booking-import.php');
$ok(str_contains($view, 'DATEV-Buchungsstapel prüfen'), 'UI Titel');
$ok(str_contains($view, 'crm_datev_extf_preview'), 'UI Preview-POST');
$viewVisible = preg_replace('/<\?php[\s\S]*?\?>/', '', $view) ?? $view;
$ok(!str_contains($viewVisible, 'BI9'), 'keine Plan-Codes im sichtbaren UI');
$ok(str_contains($view, 'dg-form-actions'), 'Form-Actions');

$page = (string) file_get_contents(DG_ROOT . '/views/modules/buchhaltung-steuerberater-export.php');
$ok(str_contains($page, 'datev-extf-booking-import'), 'Partial auf Steuerberater-Export');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
$ok(str_contains($index, 'crm_datev_extf_preview'), 'POST-Handler');
$ok(str_contains($index, 'DatevExtfBookingImportService::buildPreview'), 'Preview-Aufruf');

@unlink($staged);
@unlink($tmpFile);
@rmdir($tmpDir);

if ($fail > 0) {
    fwrite(STDERR, "BI9c Selftest: {$fail} Fehler\n");
    exit(1);
}

echo "BI9c Selftest: PASS\n";
exit(0);
