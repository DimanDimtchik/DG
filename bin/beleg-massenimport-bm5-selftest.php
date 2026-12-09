<?php

declare(strict_types=1);

/**
 * BM5: Pflichtlücken-Prüfliste — Staging mit Lücke → Korrektur → Lücke weg.
 *
 * Usage: php bin/beleg-massenimport-bm5-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertBm5(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$partial = DG_ROOT . '/views/partials/belege-table-import-gaps.php';
assertBm5(is_file($partial), 'Partial belege-table-import-gaps.php');
$gapSrc = file_get_contents($partial) ?: '';
assertBm5(str_contains($gapSrc, 'class="dg-form"'), 'Gaps-UI: dg-form');
assertBm5(str_contains($gapSrc, 'dg-form-actions'), 'Gaps-UI: dg-form-actions');
assertBm5(str_contains($gapSrc, 'crm_voucher_table_import_gaps'), 'Gaps-UI: POST-Key');
assertBm5(str_contains($gapSrc, 'Pflichtfelder nachtragen'), 'Gaps-UI: Titel ohne Plan-Code');
assertBm5(!str_contains($gapSrc, 'BM5'), 'kein Plan-Code BM5 in UI');
assertBm5(str_contains($gapSrc, 'dg-table'), 'Gaps-UI: Tabelle');
assertBm5(str_contains($gapSrc, 'dg-button'), 'Gaps-UI: Button');

$parent = file_get_contents(DG_ROOT . '/views/partials/belege-table-import.php') ?: '';
assertBm5(str_contains($parent, 'belege-table-import-gaps'), 'Haupt-Partial bindet Gaps');
assertBm5(str_contains($parent, 'gapReviewRows'), 'Haupt-Partial nutzt gapReviewRows');

$index = file_get_contents(DG_ROOT . '/index.php') ?: '';
assertBm5(str_contains($index, 'crm_voucher_table_import_gaps'), 'index: Gaps-Handler');
assertBm5(str_contains($index, 'applyGapActions'), 'index: applyGapActions');

assertBm5(
    method_exists('VoucherTableImportService', 'gapReviewRows'),
    'gapReviewRows vorhanden'
);
assertBm5(
    method_exists('VoucherTableImportService', 'applyGapActions'),
    'applyGapActions vorhanden'
);
assertBm5(
    method_exists('VoucherTableImportService', 'refreshRowAfterGapEdit'),
    'refreshRowAfterGapEdit vorhanden'
);

$key = VoucherTableImportStagingStore::SESSION_KEY . '_bm5';
VoucherTableImportStagingStore::clear($key);

$fixture = DG_ROOT . '/docs/testdata/import-fixtures/belege/opos-lexoffice-offen.csv';
$result = VoucherTableImportService::stageFromFile($fixture, [
    'session_key' => $key,
    'contacts' => [],
]);
assertBm5($result['ok'] === true, 'Fixture staging ok');
$staging = VoucherTableImportStagingStore::load($key);
assertBm5(is_array($staging), 'Staging geladen');

$gapsBefore = VoucherTableImportService::gapReviewRows($staging);
assertBm5(count($gapsBefore) === 1, 'eine Pflichtlücke vor Korrektur');
assertBm5((int) ($gapsBefore[0]['line'] ?? 0) > 0, 'Lücken-Zeile hat line');
assertBm5(
    in_array('invoice_number', $gapsBefore[0]['gaps'] ?? [], true),
    'Lücke = Belegnummer'
);

$line = (int) $gapsBefore[0]['line'];
$apply = VoucherTableImportService::applyGapActions(
    $staging,
    [
        $line => [
            'action' => 'save',
            'invoice_number' => 'ER-DEMO-GAP-FIXED',
        ],
    ],
    $key
);
assertBm5($apply['ok'] === true, 'Korrektur speichern ok');
assertBm5((int) ($apply['saved'] ?? 0) === 1, 'eine Zeile gespeichert');
assertBm5((int) ($apply['skipped'] ?? 0) === 0, 'keine Skip bei save');

$after = VoucherTableImportStagingStore::load($key);
assertBm5(is_array($after), 'Staging nach Korrektur');
$gapsAfter = VoucherTableImportService::gapReviewRows($after);
assertBm5($gapsAfter === [], 'Pflichtlücken nach Korrektur leer');

$fixed = null;
foreach ($after['rows'] as $row) {
    if ((int) ($row['line'] ?? 0) === $line) {
        $fixed = $row;
        break;
    }
}
assertBm5($fixed !== null, 'korrigierte Zeile gefunden');
assertBm5(($fixed['invoice_number'] ?? '') === 'ER-DEMO-GAP-FIXED', 'Belegnummer gesetzt');
assertBm5(($fixed['gaps'] ?? []) === [] || !in_array('invoice_number', $fixed['gaps'] ?? [], true), 'invoice_number-Lücke weg');
assertBm5(!empty($fixed['import_candidate']), 'weiterhin Import-Kandidat');

// Skip-Pfad: Staging mit künstlicher Lücke
VoucherTableImportStagingStore::clear($key);
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm5-gap-' . bin2hex(random_bytes(4)) . '.csv';
$csv = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Ausgangsrechnung;;15.03.2026;Firma Gap;119,00;offen;EUR\n"
    . "Eingangsrechnung;OK-1;16.03.2026;Firma Ok;50,00;offen;EUR\n";
file_put_contents($tmp, $csv);
$stage2 = VoucherTableImportService::stageFromFile($tmp, ['session_key' => $key, 'contacts' => []]);
@unlink($tmp);
assertBm5($stage2['ok'] === true, 'Temp-CSV staging ok');
$st2 = VoucherTableImportStagingStore::load($key);
$g2 = VoucherTableImportService::gapReviewRows($st2);
assertBm5(count($g2) === 1, 'eine Lücke im Temp-CSV');
$line2 = (int) $g2[0]['line'];
$skip = VoucherTableImportService::applyGapActions(
    $st2,
    [$line2 => ['action' => 'skip']],
    $key
);
assertBm5($skip['ok'] === true, 'Skip ok');
assertBm5((int) ($skip['skipped'] ?? 0) === 1, 'eine Zeile übersprungen');
$st3 = VoucherTableImportStagingStore::load($key);
assertBm5(VoucherTableImportService::gapReviewRows($st3) === [], 'nach Skip keine Pflichtlücke');
$skippedRow = null;
foreach ($st3['rows'] as $row) {
    if ((int) ($row['line'] ?? 0) === $line2) {
        $skippedRow = $row;
        break;
    }
}
assertBm5($skippedRow !== null, 'Skip-Zeile vorhanden');
assertBm5(!empty($skippedRow['user_skipped']), 'user_skipped gesetzt');
assertBm5(empty($skippedRow['import_candidate']), 'kein Kandidat nach Skip');
assertBm5(
    ($skippedRow['skip_reason'] ?? '') === 'Vom Nutzer übersprungen',
    'Skip-Grund gesetzt'
);

// Mehrfach-Lücke inkl. Belegart/Datum/Betrag
VoucherTableImportStagingStore::clear($key);
$tmp2 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm5-multi-' . bin2hex(random_bytes(4)) . '.csv';
$csv2 = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . ";;Firma Multi;;;offen;EUR\n";
file_put_contents($tmp2, $csv2);
$stage3 = VoucherTableImportService::stageFromFile($tmp2, [
    'session_key' => $key,
    'contacts' => [],
    'treat_all_as_open' => true,
]);
@unlink($tmp2);
assertBm5($stage3['ok'] === true, 'Multi-Lücke staging ok');
$stMulti = VoucherTableImportStagingStore::load($key);
$gMulti = VoucherTableImportService::gapReviewRows($stMulti);
assertBm5(count($gMulti) === 1, 'eine Multi-Lücken-Zeile');
$need = $gMulti[0]['gaps'] ?? [];
assertBm5(in_array('document_type', $need, true), 'Belegart fehlt');
$lineM = (int) $gMulti[0]['line'];
$fixMulti = VoucherTableImportService::applyGapActions(
    $stMulti,
    [
        $lineM => [
            'action' => 'save',
            'voucher_type' => 'expense',
            'invoice_number' => 'MULTI-1',
            'voucher_date' => '01.09.2026',
            'gross_amount' => '99,00',
        ],
    ],
    $key
);
assertBm5($fixMulti['ok'] === true, 'Multi-Korrektur ok');
$stDone = VoucherTableImportStagingStore::load($key);
assertBm5(VoucherTableImportService::gapReviewRows($stDone) === [], 'Multi: Pflichtlücken weg');
$doneRow = null;
foreach ($stDone['rows'] as $row) {
    if ((int) ($row['line'] ?? 0) === $lineM) {
        $doneRow = $row;
        break;
    }
}
assertBm5($doneRow !== null, 'Multi-Zeile gefunden');
assertBm5(($doneRow['voucher_type'] ?? '') === 'expense', 'Belegart expense');
assertBm5(($doneRow['invoice_number'] ?? '') === 'MULTI-1', 'Belegnummer MULTI-1');
assertBm5(($doneRow['voucher_date'] ?? '') === '2026-09-01', 'Datum normalisiert');
assertBm5((float) ($doneRow['gross_amount'] ?? 0) === 99.0, 'Betrag 99');
assertBm5(!empty($doneRow['import_candidate']), 'Multi wird Kandidat');
// contact_name kann noch als Lücke stehen — nicht in Pflichtliste BM5
$leftGaps = is_array($doneRow['gaps'] ?? null) ? $doneRow['gaps'] : [];
foreach (VoucherTableImportService::PFLICHT_GAP_KEYS as $pk) {
    assertBm5(!in_array($pk, $leftGaps, true), "Pflicht-Key {$pk} nicht mehr in gaps");
}

VoucherTableImportStagingStore::clear($key);
assertBm5(!VoucherTableImportStagingStore::hasFile($key), 'Staging aufgeräumt');

echo "BM5 Selftest OK\n";
exit(0);
