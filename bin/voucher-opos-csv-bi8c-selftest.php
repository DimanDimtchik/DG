<?php
declare(strict_types=1);

/**
 * BI8c — Selftest ohne Live-DB-Write: Preview-Enrichment, Draft-Payload, treat_all_as_open.
 *
 * Usage: php bin/voucher-opos-csv-bi8c-selftest.php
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

$ok(class_exists('VoucherOposCsvImportService'), 'Klasse geladen');
$ok(VoucherOposCsvImportService::SOURCE === 'opos_csv', 'SOURCE');
$ok(VoucherOposCsvImportService::PENDING_KEY === 'crm_opos_csv_import_pending', 'PENDING_KEY');
$ok(method_exists('VoucherOposCsvImportService', 'buildPreview'), 'buildPreview');
$ok(method_exists('VoucherOposCsvImportService', 'createDraftsFromFile'), 'createDraftsFromFile');
$ok(method_exists('VoucherOposCsvImportService', 'draftPayloadForRow'), 'draftPayloadForRow');
$ok(method_exists('VoucherOposCsvImportService', 'enrichPreviewRow'), 'enrichPreviewRow');
$ok(VoucherOposCsvImportService::isAllowedFilename('open.csv'), 'csv erlaubt');
$ok(VoucherOposCsvImportService::isAllowedFilename('open.xlsx'), 'xlsx erlaubt');
$ok(!VoucherOposCsvImportService::isAllowedFilename('open.pdf'), 'pdf nicht für OPOS-CSV');
$ok(str_contains(VoucherOposCsvImportService::acceptAttribute(), '.csv'), 'accept csv');

$ok(
    method_exists('VoucherRepository', 'findByInvoiceNumberAndType'),
    'Duplikat-Lookup createDraft-Erweiterung'
);

// Draft-Payload ohne Plan-Codes / ohne contact_id
$row = [
    'line' => 2,
    'import_candidate' => true,
    'voucher_type' => 'expense',
    'invoice_number' => 'ER-100',
    'voucher_date' => '2026-03-15',
    'contact_name' => 'Demo Lieferant GmbH',
    'gross_amount' => 119.0,
    'net_amount' => 100.0,
    'tax_amount' => 19.0,
    'tax_rate' => 19,
    'account_number_resolved' => '3400',
    'hints' => ['MwSt aus Brutto minus Netto vorgeschlagen.'],
    'contact_match_hint' => 'Demo Lieferant GmbH (Name)',
    'gaps' => [],
];
$payload = VoucherOposCsvImportService::draftPayloadForRow($row, 'open.csv');
$ok(($payload['voucher_type'] ?? '') === 'expense', 'Payload Richtung');
$ok(($payload['invoice_number'] ?? '') === 'ER-100', 'Payload Belegnr');
$ok(($payload['supplier_name'] ?? '') === 'Demo Lieferant GmbH', 'Payload Lieferant');
$ok((float) ($payload['gross_amount'] ?? 0) === 119.0, 'Payload Brutto');
$ok((float) ($payload['net_amount'] ?? 0) === 100.0, 'Payload Netto');
$ok((int) ($payload['tax_rate'] ?? 0) === 19, 'Payload Steuersatz');
$ok(($payload['account_number'] ?? '') === '3400', 'Payload Konto nur resolved');
$ok(!array_key_exists('contact_id', $payload), 'kein contact_id im Payload');
$ok(str_contains((string) ($payload['notes'] ?? ''), 'CSV Lexoffice/sevDesk'), 'Notes Quelle');
$ok(str_contains((string) ($payload['notes'] ?? ''), 'open.csv'), 'Notes Dateiname');
$ok(str_contains((string) ($payload['notes'] ?? ''), 'Zeile: 2'), 'Notes Zeile');
$ok(!str_contains((string) ($payload['notes'] ?? ''), 'BI8'), 'keine Plan-Codes in Notes');
$ok(
    str_contains((string) ($payload['notes'] ?? ''), VoucherDraftImportService::userPhraseReviewDrafts()),
    'Notes Review-Phrase'
);

// Enrichment mit Kontaktliste (ohne DB)
$contacts = [
    [
        'id' => 42,
        'company_name' => 'Demo Lieferant GmbH',
        'display_name' => '',
        'first_name' => '',
        'last_name' => '',
        'vat_id' => 'DE123456789',
        'supplier_number' => 'L-9',
    ],
];
$parserRow = [
    'line' => 3,
    'import_candidate' => true,
    'skip_reason' => null,
    'voucher_type' => 'expense',
    'invoice_number' => 'ER-101',
    'voucher_date' => '2026-04-01',
    'contact_name' => 'Demo Lieferant GmbH',
    'vat_id' => 'DE123456789',
    'partner_number' => '',
    'gross_amount' => 50.0,
    'net_amount' => null,
    'tax_amount' => null,
    'tax_rate' => null,
    'account_number' => '3400',
    'hints' => [],
    'gaps' => [],
];
$enriched = VoucherOposCsvImportService::enrichPreviewRow($parserRow, $contacts, 't.csv');
$ok(!empty($enriched['can_create']), 'Enrichment can_create ohne Duplikat-DB');
$ok(is_array($enriched['contact_match'] ?? null), 'Kontakt-Match gesetzt');
$ok((int) ($enriched['contact_match']['id'] ?? 0) === 42, 'Kontakt-Match ID');
$ok(($enriched['account_number_resolved'] ?? '') === '3400', 'Konto ohne DB als Vorschlag');

$skipped = VoucherOposCsvImportService::enrichPreviewRow([
    'line' => 4,
    'import_candidate' => false,
    'skip_reason' => 'Teilzahlung — manuell',
    'voucher_type' => 'expense',
    'invoice_number' => 'ER-102',
], $contacts, 't.csv');
$ok(empty($skipped['can_create']), 'Skip-Zeile nicht can_create');
$ok(($skipped['create_block_reason'] ?? '') === 'Teilzahlung — manuell', 'Skip-Grund');

// Preview-Datei: Status fehlt → needs_treat; mit treat → ok
$tmp = sys_get_temp_dir() . '/dg-bi8c-' . bin2hex(random_bytes(4));
@mkdir($tmp, 0755, true);
$csvNoStatus = $tmp . '/no-status.csv';
file_put_contents(
    $csvNoStatus,
    "Typ;Rechnungsnummer;Datum;Name;Brutto\n"
    . "Eingang;ER-1;01.02.2026;Alpha GmbH;119,00\n"
);
$prevNo = VoucherOposCsvImportService::buildPreview($csvNoStatus);
$ok($prevNo['ok'] === false, 'Preview ohne Status: ok=false');
$ok(!empty($prevNo['needs_treat_all_as_open']), 'Preview ohne Status: needs_treat_all_as_open');

$prevForce = VoucherOposCsvImportService::buildPreview($csvNoStatus, ['treat_all_as_open' => true]);
$ok($prevForce['ok'] === true, 'Preview mit treat_all_as_open: ok');
$ok((int) ($prevForce['stats']['candidates'] ?? 0) === 1, 'Preview treat: 1 Kandidat');
$ok((int) ($prevForce['stats']['creatable'] ?? 0) === 1, 'Preview treat: 1 creatable (ohne DB-Duplikat)');

$csvOk = $tmp . '/open.csv';
file_put_contents(
    $csvOk,
    "Typ;Rechnungsnummer;Datum;Name;Brutto;Status;USt-IdNr.;Konto\n"
    . "Eingang;ER-200;15.03.2026;Beta AG;238,00;offen;DE998877665;3400\n"
    . "Eingang;ER-201;16.03.2026;Beta AG;50,00;bezahlt;DE998877665;3400\n"
    . "Eingang;ER-202;17.03.2026;Beta AG;80,00;teilbezahlt;DE998877665;3400\n"
);
$prevOk = VoucherOposCsvImportService::buildPreview($csvOk);
$ok($prevOk['ok'] === true, 'Preview mit Status: ok');
$ok((int) ($prevOk['stats']['total'] ?? 0) === 3, 'Preview 3 Zeilen');
$ok((int) ($prevOk['stats']['candidates'] ?? 0) === 1, 'Preview 1 offener Kandidat');
$ok((int) ($prevOk['stats']['skipped'] ?? 0) === 2, 'Preview 2 übersprungen');

$creatableRows = array_values(array_filter(
    $prevOk['rows'],
    static fn (array $r): bool => !empty($r['can_create'])
));
$ok(count($creatableRows) === 1, 'eine can_create-Zeile');
if ($creatableRows !== []) {
    $p = VoucherOposCsvImportService::draftPayloadForRow($creatableRows[0], 'open.csv');
    $ok(($p['invoice_number'] ?? '') === 'ER-200', 'creatable Belegnr ER-200');
    $ok((float) ($p['gross_amount'] ?? 0) === 238.0, 'creatable Brutto');
}

// Review-Erkennung
$ok(
    in_array(VoucherOposCsvImportService::SOURCE, VoucherImportReviewService::importSources(), true),
    'Review importSources enthält opos_csv'
);
$ok(
    VoucherImportReviewService::sourceLabel(VoucherOposCsvImportService::SOURCE) === 'CSV-Import',
    'sourceLabel CSV-Import'
);

// Aufräumen
foreach ([$csvNoStatus, $csvOk] as $f) {
    if (is_file($f)) {
        @unlink($f);
    }
}
@rmdir($tmp);

if ($fail > 0) {
    echo "FAIL count={$fail}\n";
    exit(1);
}

echo "PASS BI8c\n";
exit(0);
