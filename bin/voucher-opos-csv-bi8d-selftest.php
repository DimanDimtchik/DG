<?php
declare(strict_types=1);

/**
 * BI8d — Selftest gegen synthetische Fixture-CSVs unter docs/testdata/import-fixtures/belege/.
 * Kein Live-DB-Write.
 *
 * Usage: php bin/voucher-opos-csv-bi8d-selftest.php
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

$fixtureDir = DG_ROOT . '/docs/testdata/import-fixtures/belege';
$lex = $fixtureDir . '/opos-lexoffice-offen.csv';
$sev = $fixtureDir . '/opos-sevdesk-offen.csv';
$noStatus = $fixtureDir . '/opos-ohne-status.csv';

$ok(is_file($lex), 'Fixture opos-lexoffice-offen.csv');
$ok(is_file($sev), 'Fixture opos-sevdesk-offen.csv');
$ok(is_file($noStatus), 'Fixture opos-ohne-status.csv');

$ok(class_exists('VoucherOposCsvParser'), 'Parser geladen');
$ok(class_exists('VoucherOposCsvImportService'), 'ImportService geladen');

// --- Lexoffice-Stil (DE, Semikolon) ---
$lexParsed = VoucherOposCsvParser::parseFile($lex);
$ok($lexParsed['ok'] === true, 'Lexoffice: parse ok');
$ok((bool) $lexParsed['has_status_column'] === true, 'Lexoffice: Status-Spalte');
$ok((int) ($lexParsed['stats']['total'] ?? -1) === 9, 'Lexoffice: 9 Datenzeilen');
// offen: AR-1001, ER-2001, AR-1004, Lücken-Zeile → 4; Rest skip
$ok((int) ($lexParsed['stats']['candidates'] ?? -1) === 4, 'Lexoffice: 4 Kandidaten (offen inkl. Lücken)');
$ok((int) ($lexParsed['stats']['skipped'] ?? -1) === 5, 'Lexoffice: 5 übersprungen');
$ok((int) ($lexParsed['stats']['gaps'] ?? -1) === 1, 'Lexoffice: 1 Lücken-Kandidat');

$lexByInvoice = [];
foreach ($lexParsed['rows'] as $row) {
    $nr = (string) ($row['invoice_number'] ?? '');
    if ($nr !== '') {
        $lexByInvoice[$nr] = $row;
    }
}
$ok(($lexByInvoice['AR-DEMO-1001']['import_candidate'] ?? false) === true, 'AR-DEMO-1001 Kandidat');
$ok(($lexByInvoice['AR-DEMO-1001']['voucher_type'] ?? '') === 'income', 'AR-DEMO-1001 income');
$ok((float) ($lexByInvoice['AR-DEMO-1001']['gross_amount'] ?? 0) === 119.0, 'AR-DEMO-1001 Brutto DE');
$ok(($lexByInvoice['ER-DEMO-2001']['voucher_type'] ?? '') === 'expense', 'ER-DEMO-2001 expense');
$ok(($lexByInvoice['AR-DEMO-1002']['import_candidate'] ?? true) === false, 'bezahlt ausgeschlossen');
$ok(($lexByInvoice['ER-DEMO-2002']['skip_reason'] ?? '') === 'Teilzahlung — manuell', 'teilbezahlt skip');
$ok(str_contains((string) ($lexByInvoice['AR-DEMO-1003']['skip_reason'] ?? ''), 'Nicht offen'), 'storniert ausgeschlossen');
$ok(($lexByInvoice['ER-DEMO-2003']['skip_reason'] ?? '') === 'Nur Euro möglich', 'USD skip');
$ok(($lexByInvoice['X-DEMO-1']['skip_reason'] ?? '') === 'Belegart prüfen', 'unklare Belegart');

$gapRow = null;
foreach ($lexParsed['rows'] as $row) {
    if (($row['import_candidate'] ?? false) && in_array('invoice_number', $row['gaps'] ?? [], true)) {
        $gapRow = $row;
        break;
    }
}
$ok($gapRow !== null, 'Lücken-Zeile als Kandidat mit gaps');

$lexPreview = VoucherOposCsvImportService::buildPreview($lex);
$ok($lexPreview['ok'] === true, 'Lexoffice Preview ok');
$ok((int) ($lexPreview['stats']['creatable'] ?? -1) === 4, 'Lexoffice Preview: 4 creatable (ohne DB-Duplikat)');

$payload = null;
foreach ($lexPreview['rows'] as $row) {
    if (($row['invoice_number'] ?? '') === 'AR-DEMO-1001' && !empty($row['can_create'])) {
        $payload = VoucherOposCsvImportService::draftPayloadForRow($row, 'opos-lexoffice-offen.csv');
        break;
    }
}
$ok(is_array($payload), 'Draft-Payload AR-DEMO-1001');
if (is_array($payload)) {
    $ok(($payload['voucher_type'] ?? '') === 'income', 'Payload income');
    $ok(($payload['invoice_number'] ?? '') === 'AR-DEMO-1001', 'Payload Belegnr');
    $ok((float) ($payload['gross_amount'] ?? 0) === 119.0, 'Payload Brutto');
    $ok(!array_key_exists('contact_id', $payload), 'Payload ohne contact_id');
    $ok(str_contains((string) ($payload['notes'] ?? ''), 'CSV Lexoffice/sevDesk'), 'Payload Notes Quelle');
    $ok(!str_contains((string) ($payload['notes'] ?? ''), 'BI8'), 'keine Plan-Codes in Payload');
}

// --- sevDesk-Stil (EN Aliasse, Komma, EN-Beträge) ---
$sevParsed = VoucherOposCsvParser::parseFile($sev);
$ok($sevParsed['ok'] === true, 'sevDesk: parse ok');
$ok((int) ($sevParsed['stats']['total'] ?? -1) === 6, 'sevDesk: 6 Zeilen');
$ok((int) ($sevParsed['stats']['candidates'] ?? -1) === 2, 'sevDesk: 2 Kandidaten');
$ok((int) ($sevParsed['stats']['skipped'] ?? -1) === 4, 'sevDesk: 4 übersprungen');

$sevByInvoice = [];
foreach ($sevParsed['rows'] as $row) {
    $nr = (string) ($row['invoice_number'] ?? '');
    if ($nr !== '') {
        $sevByInvoice[$nr] = $row;
    }
}
$ok(($sevByInvoice['AP-DEMO-3001']['voucher_type'] ?? '') === 'expense', 'AP-DEMO-3001 expense');
$ok((float) ($sevByInvoice['AP-DEMO-3001']['gross_amount'] ?? 0) === 1234.56, 'EN Brutto 1,234.56');
$ok(($sevByInvoice['INV-DEMO-4001']['voucher_type'] ?? '') === 'income', 'INV-DEMO-4001 income');
$ok(($sevByInvoice['AP-DEMO-3002']['import_candidate'] ?? true) === false, 'paid excluded');
$ok(($sevByInvoice['AP-DEMO-3003']['skip_reason'] ?? '') === 'Teilzahlung — manuell', 'partial skip');
$ok(str_contains((string) ($sevByInvoice['INV-DEMO-4002']['skip_reason'] ?? ''), 'Nicht offen'), 'draft excluded');
$ok(($sevByInvoice['AP-DEMO-3004']['skip_reason'] ?? '') === 'Nur Euro möglich', 'CHF skip');

$sevPreview = VoucherOposCsvImportService::buildPreview($sev);
$ok($sevPreview['ok'] === true, 'sevDesk Preview ok');
$ok((int) ($sevPreview['stats']['creatable'] ?? -1) === 2, 'sevDesk Preview: 2 creatable');

// --- ohne Status ---
$noParsed = VoucherOposCsvParser::parseFile($noStatus);
$ok($noParsed['ok'] === false, 'ohne Status: parse ablehnen');
$ok(str_contains((string) ($noParsed['error'] ?? ''), 'Status-Spalte fehlt'), 'ohne Status: Hinweis');

$noForced = VoucherOposCsvParser::parseFile($noStatus, ['treat_all_as_open' => true]);
$ok($noForced['ok'] === true, 'ohne Status + treat_all_as_open: ok');
$ok((int) ($noForced['stats']['total'] ?? -1) === 2, 'ohne Status treat: 2 Zeilen');
$ok((int) ($noForced['stats']['candidates'] ?? -1) === 2, 'ohne Status treat: 2 Kandidaten');
$ok((float) ($noForced['rows'][0]['gross_amount'] ?? 0) === 220.15, 'RH-ähnlich Brutto 220,15');

$noPreview = VoucherOposCsvImportService::buildPreview($noStatus);
$ok($noPreview['ok'] === false, 'Preview ohne Status: ok=false');
$ok(!empty($noPreview['needs_treat_all_as_open']), 'Preview needs_treat_all_as_open');

$noPreviewForce = VoucherOposCsvImportService::buildPreview($noStatus, ['treat_all_as_open' => true]);
$ok($noPreviewForce['ok'] === true, 'Preview treat: ok');
$ok((int) ($noPreviewForce['stats']['creatable'] ?? -1) === 2, 'Preview treat: 2 creatable');

// Kein Write in diesem Selftest
$srcParser = file_get_contents(DG_ROOT . '/src/Accounting/VoucherOposCsvParser.php') ?: '';
$srcImport = file_get_contents(DG_ROOT . '/src/Accounting/VoucherOposCsvImportService.php') ?: '';
$ok(!str_contains($srcParser, 'createDraft'), 'Parser ohne createDraft');
$ok(str_contains($srcImport, 'createDraft'), 'ImportService hat createDraft (BI8c) — hier nicht aufgerufen');
$ok(!preg_match('/\bINSERT\b/i', $srcParser), 'Parser ohne INSERT');

if ($fail > 0) {
    echo "FAIL count={$fail}\n";
    exit(1);
}

echo "PASS BI8d\n";
exit(0);
