<?php

declare(strict_types=1);

/**
 * BM8: Übersprungen-Liste — Gründe sichtbar; Force nur wo fachlich erlaubt.
 *
 * Usage: php bin/beleg-massenimport-bm8-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertBm8(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$partial = DG_ROOT . '/views/partials/belege-table-import-skipped.php';
assertBm8(is_file($partial), 'Partial belege-table-import-skipped.php');
$src = file_get_contents($partial) ?: '';
assertBm8(str_contains($src, 'class="dg-form"'), 'Skip-UI: dg-form');
assertBm8(str_contains($src, 'dg-form-actions'), 'Skip-UI: dg-form-actions');
assertBm8(str_contains($src, 'crm_voucher_table_import_skipped'), 'Skip-UI: POST-Key');
assertBm8(str_contains($src, 'Übersprungene Zeilen'), 'Skip-UI: Titel ohne Plan-Code');
assertBm8(!str_contains($src, 'BM8'), 'kein Plan-Code BM8 in UI');
assertBm8(str_contains($src, 'dg-table'), 'Skip-UI: Tabelle');
assertBm8(str_contains($src, 'dg-button'), 'Skip-UI: Button');
assertBm8(str_contains($src, 'Doch als Entwurf'), 'Skip-UI: Force-Aktion');
assertBm8(str_contains($src, 'Nur Hinweis'), 'Skip-UI: gesperrte Zeilen nur Hinweis');

$parent = file_get_contents(DG_ROOT . '/views/partials/belege-table-import.php') ?: '';
assertBm8(str_contains($parent, 'belege-table-import-skipped'), 'Haupt-Partial bindet Skip-Liste');
assertBm8(str_contains($parent, 'skippedReviewRows'), 'Haupt-Partial nutzt skippedReviewRows');

$index = file_get_contents(DG_ROOT . '/index.php') ?: '';
assertBm8(str_contains($index, 'crm_voucher_table_import_skipped'), 'index: Skip-Handler');
assertBm8(str_contains($index, 'applySkippedActions'), 'index: applySkippedActions');

assertBm8(
    method_exists('VoucherTableImportService', 'skippedReviewRows'),
    'skippedReviewRows vorhanden'
);
assertBm8(
    method_exists('VoucherTableImportService', 'applySkippedActions'),
    'applySkippedActions vorhanden'
);
assertBm8(
    method_exists('VoucherTableImportService', 'skippedActionsFromPost'),
    'skippedActionsFromPost vorhanden'
);
assertBm8(
    method_exists('VoucherTableImportService', 'canForceSkippedAsDraft'),
    'canForceSkippedAsDraft vorhanden'
);
assertBm8(
    method_exists('VoucherTableImportService', 'skipCategoryOfRow'),
    'skipCategoryOfRow vorhanden'
);

$key = VoucherTableImportStagingStore::SESSION_KEY . '_bm8';
VoucherTableImportStagingStore::clear($key);

// 1) Fixture-Mix: Teilzahlung / Storno / Draft / Fremdwährung / unklare Belegart / offen
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm8-mix-' . bin2hex(random_bytes(4)) . '.csv';
$csv = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Ausgangsrechnung;AR-OK;01.03.2026;Firma Ok;10,00;offen;EUR\n"
    . "Eingangsrechnung;ER-PART;02.03.2026;Firma Teil;20,00;teilbezahlt;EUR\n"
    . "Ausgangsrechnung;AR-STORNO;03.03.2026;Firma Storno;30,00;storniert;EUR\n"
    . "Eingangsrechnung;ER-DRAFT;04.03.2026;Firma Draft;40,00;draft;EUR\n"
    . "Eingangsrechnung;ER-USD;05.03.2026;Firma Usd;50,00;offen;USD\n"
    . "Unklar;X-ART;06.03.2026;Firma Art;60,00;offen;EUR\n"
    . "Ausgangsrechnung;AR-UNK;07.03.2026;Firma Unk;70,00;irgendwas;EUR\n";
file_put_contents($tmp, $csv);
$stage = VoucherTableImportService::stageFromFile($tmp, ['session_key' => $key, 'contacts' => []]);
@unlink($tmp);
assertBm8($stage['ok'] === true, 'Mix staging ok');
$st = VoucherTableImportStagingStore::load($key);
assertBm8(is_array($st), 'Staging geladen');

$skipped = VoucherTableImportService::skippedReviewRows($st);
assertBm8(count($skipped) >= 5, 'mindestens fünf übersprungene Zeilen');

$byInvoice = [];
foreach ($skipped as $row) {
    $inv = (string) ($row['invoice_number'] ?? '');
    if ($inv !== '') {
        $byInvoice[$inv] = $row;
    }
}

assertBm8(isset($byInvoice['ER-PART']), 'Teilzahlung in Skip-Liste');
assertBm8(($byInvoice['ER-PART']['category'] ?? '') === 'partial', 'Teilzahlung-Kategorie');
assertBm8(empty($byInvoice['ER-PART']['can_force']), 'Teilzahlung: kein Force');

assertBm8(isset($byInvoice['AR-STORNO']), 'Storno in Skip-Liste');
assertBm8(($byInvoice['AR-STORNO']['category'] ?? '') === 'excluded', 'Storno-Kategorie excluded');
assertBm8(empty($byInvoice['AR-STORNO']['can_force']), 'Storno: kein Force');

assertBm8(isset($byInvoice['ER-DRAFT']), 'Draft in Skip-Liste');
assertBm8(($byInvoice['ER-DRAFT']['category'] ?? '') === 'excluded', 'Draft-Kategorie excluded');
assertBm8(empty($byInvoice['ER-DRAFT']['can_force']), 'Draft: kein Force');

assertBm8(isset($byInvoice['ER-USD']), 'Fremdwährung in Skip-Liste');
assertBm8(($byInvoice['ER-USD']['category'] ?? '') === 'currency', 'Fremdwährung-Kategorie');
assertBm8(empty($byInvoice['ER-USD']['can_force']), 'Fremdwährung: kein Force');
assertBm8(str_contains((string) ($byInvoice['ER-USD']['skip_reason'] ?? ''), 'Euro'), 'Fremdwährung-Grund');

assertBm8(isset($byInvoice['X-ART']), 'unklare Belegart in Skip-Liste');
assertBm8(($byInvoice['X-ART']['category'] ?? '') === 'document_type', 'Belegart-Kategorie');
assertBm8(!empty($byInvoice['X-ART']['can_force']), 'Belegart: Force erlaubt');

assertBm8(isset($byInvoice['AR-UNK']), 'unklarer Status in Skip-Liste');
assertBm8(($byInvoice['AR-UNK']['category'] ?? '') === 'unknown_status', 'Status-unbekannt-Kategorie');
assertBm8(!empty($byInvoice['AR-UNK']['can_force']), 'Status unklar: Force erlaubt');

$okStillCandidate = false;
foreach ($st['rows'] as $row) {
    if (($row['invoice_number'] ?? '') === 'AR-OK' && !empty($row['import_candidate'])) {
        $okStillCandidate = true;
        break;
    }
}
assertBm8($okStillCandidate, 'offene OK-Zeile bleibt Kandidat (nicht in Skip)');

// 2) Force Belegart → Kandidat
$lineArt = (int) ($byInvoice['X-ART']['line'] ?? 0);
$forceArt = VoucherTableImportService::applySkippedActions(
    $st,
    [
        $lineArt => [
            'action' => 'force',
            'voucher_type' => 'expense',
        ],
    ],
    $key
);
assertBm8($forceArt['ok'] === true, 'Force Belegart ok');
assertBm8((int) ($forceArt['forced'] ?? 0) === 1, 'eine Force-Freigabe Belegart');
$stArt = VoucherTableImportStagingStore::load($key);
assertBm8(is_array($stArt), 'Staging nach Belegart-Force');
$artRow = null;
foreach ($stArt['rows'] as $row) {
    if ((int) ($row['line'] ?? 0) === $lineArt) {
        $artRow = $row;
        break;
    }
}
assertBm8($artRow !== null && !empty($artRow['import_candidate']), 'Belegart-Zeile ist Kandidat');
assertBm8(($artRow['voucher_type'] ?? '') === 'expense', 'Belegart expense gesetzt');
$skippedAfterArt = VoucherTableImportService::skippedReviewRows($stArt);
$stillArt = false;
foreach ($skippedAfterArt as $row) {
    if ((int) ($row['line'] ?? 0) === $lineArt) {
        $stillArt = true;
        break;
    }
}
assertBm8(!$stillArt, 'freigegebene Belegart-Zeile nicht mehr in Skip-Liste');

// 3) Force unklarer Status
$unkLine = null;
foreach ($skippedAfterArt as $row) {
    if (($row['invoice_number'] ?? '') === 'AR-UNK') {
        $unkLine = (int) $row['line'];
        break;
    }
}
assertBm8($unkLine !== null && $unkLine > 0, 'unklarer Status noch in Liste');
$forceUnk = VoucherTableImportService::applySkippedActions(
    $stArt,
    [$unkLine => ['action' => 'force']],
    $key
);
assertBm8($forceUnk['ok'] === true, 'Force Status unklar ok');
$stUnk = VoucherTableImportStagingStore::load($key);
$unkRow = null;
foreach ($stUnk['rows'] as $row) {
    if ((int) ($row['line'] ?? 0) === $unkLine) {
        $unkRow = $row;
        break;
    }
}
assertBm8($unkRow !== null && !empty($unkRow['import_candidate']), 'Status-unklar-Zeile ist Kandidat');
assertBm8(($unkRow['open_status'] ?? '') === 'open', 'open_status nach Force = open');

// 4) Force auf Teilzahlung / Fremdwährung abgelehnt
$stBlocked = VoucherTableImportStagingStore::load($key);
$partLine = null;
$usdLine = null;
foreach (VoucherTableImportService::skippedReviewRows($stBlocked) as $row) {
    if (($row['invoice_number'] ?? '') === 'ER-PART') {
        $partLine = (int) $row['line'];
    }
    if (($row['invoice_number'] ?? '') === 'ER-USD') {
        $usdLine = (int) $row['line'];
    }
}
assertBm8($partLine !== null && $usdLine !== null, 'gesperrte Skip-Zeilen gefunden');
$badPart = VoucherTableImportService::applySkippedActions(
    $stBlocked,
    [$partLine => ['action' => 'force']],
    $key
);
assertBm8($badPart['ok'] === false, 'Force Teilzahlung abgelehnt');
$badUsd = VoucherTableImportService::applySkippedActions(
    $stBlocked,
    [$usdLine => ['action' => 'force']],
    $key
);
assertBm8($badUsd['ok'] === false, 'Force Fremdwährung abgelehnt');

// 5) Nutzer-Skip rückgängig (Force erlaubt)
VoucherTableImportStagingStore::clear($key);
$tmp2 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm8-user-' . bin2hex(random_bytes(4)) . '.csv';
$csv2 = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Ausgangsrechnung;AR-USER;10.04.2026;Firma User;15,00;offen;EUR\n";
file_put_contents($tmp2, $csv2);
$stage2 = VoucherTableImportService::stageFromFile($tmp2, ['session_key' => $key, 'contacts' => []]);
@unlink($tmp2);
$st2 = VoucherTableImportStagingStore::load($key);
assertBm8($stage2['ok'] === true && is_array($st2), 'User-Skip Fixture staging');
$userLine = (int) ($st2['rows'][0]['line'] ?? 0);
$st2['rows'][0]['user_skipped'] = true;
$st2['rows'][0]['import_candidate'] = false;
$st2['rows'][0]['skip_reason'] = 'Vom Nutzer übersprungen';
$st2['summary'] = VoucherTableImportService::summarizeRows($st2['rows'], $st2['summary'] ?? []);
VoucherTableImportStagingStore::store($key, $st2);

$userSkipped = VoucherTableImportService::skippedReviewRows($st2);
assertBm8(count($userSkipped) === 1, 'Nutzer-Skip in Liste');
assertBm8(($userSkipped[0]['category'] ?? '') === 'user', 'Nutzer-Skip-Kategorie');
assertBm8(!empty($userSkipped[0]['can_force']), 'Nutzer-Skip: Force erlaubt');

$forceUser = VoucherTableImportService::applySkippedActions(
    $st2,
    [$userLine => ['action' => 'force']],
    $key
);
assertBm8($forceUser['ok'] === true, 'Force Nutzer-Skip ok');
$stUser = VoucherTableImportStagingStore::load($key);
assertBm8(VoucherTableImportService::skippedReviewRows($stUser) === [], 'nach Undo keine Skip-Zeilen');
assertBm8(!empty($stUser['rows'][0]['import_candidate']), 'Nutzer-Skip-Zeile wieder Kandidat');
assertBm8(empty($stUser['rows'][0]['user_skipped']), 'user_skipped gelöscht');

// 6) Belegart-Force ohne Typ → Fehler
VoucherTableImportStagingStore::clear($key);
$tmp3 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm8-notype-' . bin2hex(random_bytes(4)) . '.csv';
$csv3 = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Unklar;X-NOTYPE;01.05.2026;Firma;5,00;offen;EUR\n";
file_put_contents($tmp3, $csv3);
$stage3 = VoucherTableImportService::stageFromFile($tmp3, ['session_key' => $key, 'contacts' => []]);
@unlink($tmp3);
$st3 = VoucherTableImportStagingStore::load($key);
$s3 = VoucherTableImportService::skippedReviewRows($st3);
assertBm8(count($s3) === 1 && !empty($s3[0]['can_force']), 'Belegart ohne Typ forcebar');
$lineNoType = (int) $s3[0]['line'];
$badType = VoucherTableImportService::applySkippedActions(
    $st3,
    [$lineNoType => ['action' => 'force']],
    $key
);
assertBm8($badType['ok'] === false, 'Force Belegart ohne Typ abgelehnt');
assertBm8(is_string($badType['error'] ?? null) && str_contains((string) $badType['error'], 'Belegart'), 'Fehlermeldung Belegart');

VoucherTableImportStagingStore::clear($key);
assertBm8(!VoucherTableImportStagingStore::hasFile($key), 'Staging aufgeräumt');

echo "BM8 Selftest OK\n";
exit(0);
