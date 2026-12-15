<?php

declare(strict_types=1);

/**
 * BM7: Kontakt-Prüfliste — kein Treffer / mehrdeutig / nur Name → Assign / Later / Skip.
 *
 * Usage: php bin/beleg-massenimport-bm7-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertBm7(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$partial = DG_ROOT . '/views/partials/belege-table-import-contacts.php';
assertBm7(is_file($partial), 'Partial belege-table-import-contacts.php');
$src = file_get_contents($partial) ?: '';
assertBm7(str_contains($src, 'class="dg-form"'), 'Kontakt-UI: dg-form');
assertBm7(str_contains($src, 'dg-form-actions'), 'Kontakt-UI: dg-form-actions');
assertBm7(str_contains($src, 'crm_voucher_table_import_contacts'), 'Kontakt-UI: POST-Key');
assertBm7(str_contains($src, 'Kontakt prüfen'), 'Kontakt-UI: Titel ohne Plan-Code');
assertBm7(!str_contains($src, 'BM7'), 'kein Plan-Code BM7 in UI');
assertBm7(str_contains($src, 'dg-table'), 'Kontakt-UI: Tabelle');
assertBm7(str_contains($src, 'dg-button'), 'Kontakt-UI: Button');
assertBm7(str_contains($src, 'Später (ohne Kontakt)'), 'Kontakt-UI: Später-Aktion');
assertBm7(str_contains($src, 'Kontakt zuordnen'), 'Kontakt-UI: Zuordnen-Aktion');

$parent = file_get_contents(DG_ROOT . '/views/partials/belege-table-import.php') ?: '';
assertBm7(str_contains($parent, 'belege-table-import-contacts'), 'Haupt-Partial bindet Kontakte');
assertBm7(str_contains($parent, 'contactReviewRows'), 'Haupt-Partial nutzt contactReviewRows');
assertBm7(!str_contains($parent, 'Weitere Prüfliste (Kontakt) folgt'), 'Platzhalter-Text Kontakt entfernt');

$index = file_get_contents(DG_ROOT . '/index.php') ?: '';
assertBm7(str_contains($index, 'crm_voucher_table_import_contacts'), 'index: Kontakt-Handler');
assertBm7(str_contains($index, 'applyContactActions'), 'index: applyContactActions');

assertBm7(
    method_exists('VoucherTableImportService', 'contactReviewRows'),
    'contactReviewRows vorhanden'
);
assertBm7(
    method_exists('VoucherTableImportService', 'applyContactActions'),
    'applyContactActions vorhanden'
);
assertBm7(
    method_exists('VoucherTableImportService', 'contactActionsFromPost'),
    'contactActionsFromPost vorhanden'
);
assertBm7(
    method_exists('VoucherTableImportService', 'rowNeedsContactReview'),
    'rowNeedsContactReview vorhanden'
);

$key = VoucherTableImportStagingStore::SESSION_KEY . '_bm7';
VoucherTableImportStagingStore::clear($key);

$contacts = [
    [
        'id' => 101,
        'company_name' => 'Alpha GmbH',
        'display_name' => '',
        'first_name' => '',
        'last_name' => '',
        'vat_id' => 'DE111111111',
        'supplier_number' => 'L-101',
    ],
    [
        'id' => 102,
        'company_name' => 'Doppel Name AG',
        'display_name' => '',
        'first_name' => '',
        'last_name' => '',
        'vat_id' => 'DE222222222',
        'supplier_number' => 'L-102A',
    ],
    [
        'id' => 103,
        'company_name' => 'Doppel Name AG',
        'display_name' => '',
        'first_name' => '',
        'last_name' => '',
        'vat_id' => 'DE333333333',
        'supplier_number' => 'L-102B',
    ],
    [
        'id' => 104,
        'company_name' => 'Nur Name Handel',
        'display_name' => '',
        'first_name' => '',
        'last_name' => '',
        'vat_id' => '',
        'supplier_number' => '',
    ],
];

// 1) Mix: kein Treffer / mehrdeutig / nur Name / starker USt-Treffer (kein Review)
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm7-mix-' . bin2hex(random_bytes(4)) . '.csv';
$csv = "Typ;Rechnungsnummer;Rechnungsdatum;Name;USt-IdNr.;Brutto;Status;Währung\n"
    . "Ausgangsrechnung;AR-NONE;01.03.2026;Unbekannt GmbH;;10,00;offen;EUR\n"
    . "Ausgangsrechnung;AR-AMB;02.03.2026;Doppel Name AG;;20,00;offen;EUR\n"
    . "Eingangsrechnung;ER-NAME;03.03.2026;Nur Name Handel;;30,00;offen;EUR\n"
    . "Eingangsrechnung;ER-VAT;04.03.2026;Irgendwas;DE111111111;40,00;offen;EUR\n";
file_put_contents($tmp, $csv);
$stage = VoucherTableImportService::stageFromFile($tmp, [
    'session_key' => $key,
    'contacts' => $contacts,
]);
@unlink($tmp);
assertBm7($stage['ok'] === true, 'Mix staging ok');
$st = VoucherTableImportStagingStore::load($key);
assertBm7(is_array($st), 'Staging geladen');

$reviews = VoucherTableImportService::contactReviewRows($st, $contacts);
assertBm7(count($reviews) === 3, 'drei Kontakt-Prüfzeilen (ohne USt-Einzel-Treffer)');
$byInvoice = [];
foreach ($reviews as $r) {
    $byInvoice[(string) ($r['invoice_number'] ?? '')] = $r;
}
assertBm7(isset($byInvoice['AR-NONE']), 'kein Treffer in Liste');
assertBm7(($byInvoice['AR-NONE']['reason'] ?? '') === 'none', 'Grund none');
assertBm7(isset($byInvoice['AR-AMB']), 'Mehrfachtreffer in Liste');
assertBm7(($byInvoice['AR-AMB']['reason'] ?? '') === 'ambiguous', 'Grund ambiguous');
assertBm7(count($byInvoice['AR-AMB']['candidates'] ?? []) >= 2, 'Mehrfach-Kandidaten');
assertBm7(isset($byInvoice['ER-NAME']), 'Nur-Name in Liste');
assertBm7(($byInvoice['ER-NAME']['reason'] ?? '') === 'name', 'Grund name');
assertBm7(!isset($byInvoice['ER-VAT']), 'USt-Einzel-Treffer nicht in Prüfliste');

$summaryHints = (int) ($st['summary']['contact_hints'] ?? -1);
assertBm7($summaryHints === 3, 'Summary contact_hints = 3');

// Starken USt-Treffer prüfen: contact_id noch nicht gesetzt
$vatRow = null;
foreach ($st['rows'] as $row) {
    if (($row['invoice_number'] ?? '') === 'ER-VAT') {
        $vatRow = $row;
        break;
    }
}
assertBm7($vatRow !== null, 'USt-Zeile gefunden');
assertBm7((int) ($vatRow['contact_id'] ?? 0) === 0, 'kein Auto-contact_id bei USt-Treffer');
assertBm7(is_array($vatRow['contact_match'] ?? null), 'USt-Vorschlag in contact_match');
assertBm7((int) ($vatRow['contact_match']['id'] ?? 0) === 101, 'USt-Match = Kontakt 101');
assertBm7(
    VoucherTableImportService::rowNeedsContactReview($vatRow) === false,
    'USt-Zeile braucht keine Kontakt-Prüfung'
);

// 2) Assign: Nur-Name → contact_id setzen
$lineName = (int) ($byInvoice['ER-NAME']['line'] ?? 0);
$assign = VoucherTableImportService::applyContactActions(
    $st,
    [
        $lineName => [
            'action' => 'assign',
            'contact_id' => 104,
        ],
    ],
    $key,
    $contacts
);
assertBm7($assign['ok'] === true, 'Assign ok');
assertBm7((int) ($assign['assigned'] ?? 0) === 1, 'eine Zuordnung');
$stAssign = VoucherTableImportStagingStore::load($key);
assertBm7(is_array($stAssign), 'Staging nach Assign');
$afterAssign = VoucherTableImportService::contactReviewRows($stAssign, $contacts);
assertBm7(count($afterAssign) === 2, 'nach Assign noch zwei offen');
$assignedRow = null;
foreach ($stAssign['rows'] as $row) {
    if ((int) ($row['line'] ?? 0) === $lineName) {
        $assignedRow = $row;
        break;
    }
}
assertBm7($assignedRow !== null, 'Assign-Zeile gefunden');
assertBm7((int) ($assignedRow['contact_id'] ?? 0) === 104, 'contact_id gesetzt');
assertBm7(empty($assignedRow['contact_later']), 'kein later-Flag nach Assign');
assertBm7(
    VoucherTableImportService::rowNeedsContactReview($assignedRow) === false,
    'Assign-Zeile nicht mehr in Prüfung'
);

// 3) Later: kein Treffer → ohne contact_id aus Liste
$byInv2 = [];
foreach ($afterAssign as $r) {
    $byInv2[(string) ($r['invoice_number'] ?? '')] = $r;
}
$lineNone = (int) ($byInv2['AR-NONE']['line'] ?? 0);
$later = VoucherTableImportService::applyContactActions(
    $stAssign,
    [
        $lineNone => ['action' => 'later'],
    ],
    $key,
    $contacts
);
assertBm7($later['ok'] === true, 'Later ok');
assertBm7((int) ($later['later'] ?? 0) === 1, 'eine Later-Entscheidung');
$stLater = VoucherTableImportStagingStore::load($key);
$afterLater = VoucherTableImportService::contactReviewRows($stLater, $contacts);
assertBm7(count($afterLater) === 1, 'nach Later noch eine offen');
$laterRow = null;
foreach ($stLater['rows'] as $row) {
    if ((int) ($row['line'] ?? 0) === $lineNone) {
        $laterRow = $row;
        break;
    }
}
assertBm7($laterRow !== null && !empty($laterRow['contact_later']), 'contact_later gesetzt');
assertBm7((int) ($laterRow['contact_id'] ?? 0) === 0, 'Later ohne contact_id');

// 4) Skip: Mehrfachtreffer
$lineAmb = (int) ($afterLater[0]['line'] ?? 0);
$skip = VoucherTableImportService::applyContactActions(
    $stLater,
    [
        $lineAmb => ['action' => 'skip'],
    ],
    $key,
    $contacts
);
assertBm7($skip['ok'] === true, 'Skip ok');
assertBm7((int) ($skip['skipped'] ?? 0) === 1, 'eine Skip-Zeile');
$stSkip = VoucherTableImportStagingStore::load($key);
assertBm7(
    VoucherTableImportService::contactReviewRows($stSkip, $contacts) === [],
    'nach Skip keine Kontakt-Prüfung mehr'
);
$skippedRow = null;
foreach ($stSkip['rows'] as $row) {
    if ((int) ($row['line'] ?? 0) === $lineAmb) {
        $skippedRow = $row;
        break;
    }
}
assertBm7($skippedRow !== null && !empty($skippedRow['user_skipped']), 'Skip-Flag gesetzt');

// 5) Assign ohne ID → Fehler
VoucherTableImportStagingStore::clear($key);
$tmp2 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm7-bad-' . bin2hex(random_bytes(4)) . '.csv';
$csv2 = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Ausgangsrechnung;AR-BAD;10.04.2026;Unbekannt X;5,00;offen;EUR\n";
file_put_contents($tmp2, $csv2);
$stage2 = VoucherTableImportService::stageFromFile($tmp2, [
    'session_key' => $key,
    'contacts' => $contacts,
]);
@unlink($tmp2);
$st2 = VoucherTableImportStagingStore::load($key);
$r2 = VoucherTableImportService::contactReviewRows($st2, $contacts);
assertBm7(count($r2) === 1, 'Bad-Fixture: eine Kontaktzeile');
$lineBad = (int) ($r2[0]['line'] ?? 0);
$bad = VoucherTableImportService::applyContactActions(
    $st2,
    [
        $lineBad => ['action' => 'assign'],
    ],
    $key,
    $contacts
);
assertBm7($bad['ok'] === false, 'Assign ohne ID abgelehnt');
assertBm7(is_string($bad['error'] ?? null) && $bad['error'] !== '', 'Fehlermeldung bei Assign ohne ID');

// 6) Unbekannte Kontakt-ID bei expliziter Kontaktliste abgelehnt
$badId = VoucherTableImportService::applyContactActions(
    $st2,
    [
        $lineBad => [
            'action' => 'assign',
            'contact_id' => 99999,
        ],
    ],
    $key,
    $contacts
);
assertBm7($badId['ok'] === false, 'unbekannte Kontakt-ID abgelehnt');

// 7) Assign über match_contact_id (Vorschlags-Select)
VoucherTableImportStagingStore::clear($key);
$tmp3 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm7-match-' . bin2hex(random_bytes(4)) . '.csv';
$csv3 = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Eingangsrechnung;ER-MATCH;11.04.2026;Nur Name Handel;8,00;offen;EUR\n";
file_put_contents($tmp3, $csv3);
$stage3 = VoucherTableImportService::stageFromFile($tmp3, [
    'session_key' => $key,
    'contacts' => $contacts,
]);
@unlink($tmp3);
$st3 = VoucherTableImportStagingStore::load($key);
$r3 = VoucherTableImportService::contactReviewRows($st3, $contacts);
$lineMatch = (int) ($r3[0]['line'] ?? 0);
$viaMatch = VoucherTableImportService::applyContactActions(
    $st3,
    [
        $lineMatch => [
            'action' => 'assign',
            'match_contact_id' => 104,
        ],
    ],
    $key,
    $contacts
);
assertBm7($viaMatch['ok'] === true, 'Assign über match_contact_id ok');
$stMatch = VoucherTableImportStagingStore::load($key);
$matchRow = null;
foreach ($stMatch['rows'] as $row) {
    if ((int) ($row['line'] ?? 0) === $lineMatch) {
        $matchRow = $row;
        break;
    }
}
assertBm7((int) ($matchRow['contact_id'] ?? 0) === 104, 'match_contact_id → contact_id');
assertBm7(
    VoucherTableImportService::contactReviewRows($stMatch, $contacts) === [],
    'nach match-Assign Liste leer'
);

VoucherTableImportStagingStore::clear($key);
assertBm7(!VoucherTableImportStagingStore::hasFile($key), 'Staging aufgeräumt');

echo "BM7 Selftest OK\n";
exit(0);
