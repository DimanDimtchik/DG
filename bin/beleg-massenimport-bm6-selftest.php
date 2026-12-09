<?php

declare(strict_types=1);

/**
 * BM6: Belegnummer-Konflikt — Datei-Duplikat / DB-Hinweis → Remap / Force / Skip.
 *
 * Usage: php bin/beleg-massenimport-bm6-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertBm6(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$partial = DG_ROOT . '/views/partials/belege-table-import-conflicts.php';
assertBm6(is_file($partial), 'Partial belege-table-import-conflicts.php');
$src = file_get_contents($partial) ?: '';
assertBm6(str_contains($src, 'class="dg-form"'), 'Konflikt-UI: dg-form');
assertBm6(str_contains($src, 'dg-form-actions'), 'Konflikt-UI: dg-form-actions');
assertBm6(str_contains($src, 'crm_voucher_table_import_conflicts'), 'Konflikt-UI: POST-Key');
assertBm6(str_contains($src, 'Belegnummer prüfen'), 'Konflikt-UI: Titel ohne Plan-Code');
assertBm6(!str_contains($src, 'BM6'), 'kein Plan-Code BM6 in UI');
assertBm6(str_contains($src, 'dg-table'), 'Konflikt-UI: Tabelle');
assertBm6(str_contains($src, 'dg-button'), 'Konflikt-UI: Button');
assertBm6(str_contains($src, 'Trotzdem neuen Entwurf'), 'Konflikt-UI: Force-Aktion');
assertBm6(str_contains($src, 'Nummer ändern'), 'Konflikt-UI: Remap-Aktion');

$parent = file_get_contents(DG_ROOT . '/views/partials/belege-table-import.php') ?: '';
assertBm6(str_contains($parent, 'belege-table-import-conflicts'), 'Haupt-Partial bindet Konflikte');
assertBm6(str_contains($parent, 'numberConflictReviewRows'), 'Haupt-Partial nutzt numberConflictReviewRows');

$index = file_get_contents(DG_ROOT . '/index.php') ?: '';
assertBm6(str_contains($index, 'crm_voucher_table_import_conflicts'), 'index: Konflikt-Handler');
assertBm6(str_contains($index, 'applyNumberConflictActions'), 'index: applyNumberConflictActions');

assertBm6(
    method_exists('VoucherTableImportService', 'numberConflictReviewRows'),
    'numberConflictReviewRows vorhanden'
);
assertBm6(
    method_exists('VoucherTableImportService', 'applyNumberConflictActions'),
    'applyNumberConflictActions vorhanden'
);
assertBm6(
    method_exists('VoucherTableImportService', 'numberConflictActionsFromPost'),
    'numberConflictActionsFromPost vorhanden'
);

$key = VoucherTableImportStagingStore::SESSION_KEY . '_bm6';
VoucherTableImportStagingStore::clear($key);

// 1) Datei-Duplikat: gleiche Nummer zweimal → Konflikt → Remap einer Zeile
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm6-file-' . bin2hex(random_bytes(4)) . '.csv';
$csv = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Ausgangsrechnung;AR-DUP-1;15.03.2026;Firma A;119,00;offen;EUR\n"
    . "Ausgangsrechnung;AR-DUP-1;16.03.2026;Firma B;50,00;offen;EUR\n"
    . "Eingangsrechnung;ER-OK-1;17.03.2026;Firma C;10,00;offen;EUR\n";
file_put_contents($tmp, $csv);
$stage = VoucherTableImportService::stageFromFile($tmp, ['session_key' => $key, 'contacts' => []]);
@unlink($tmp);
assertBm6($stage['ok'] === true, 'Datei-Duplikat staging ok');
$st = VoucherTableImportStagingStore::load($key);
assertBm6(is_array($st), 'Staging geladen');
$conflicts = VoucherTableImportService::numberConflictReviewRows($st);
assertBm6(count($conflicts) === 2, 'zwei Datei-Konflikte');
assertBm6(($conflicts[0]['kind'] ?? '') === 'file', 'Konflikt-Art = file');
$lineA = (int) $conflicts[0]['line'];
$lineB = (int) $conflicts[1]['line'];

$remap = VoucherTableImportService::applyNumberConflictActions(
    $st,
    [
        $lineA => [
            'action' => 'remap',
            'invoice_number' => 'AR-DUP-1-NEU',
        ],
    ],
    $key
);
assertBm6($remap['ok'] === true, 'Remap ok');
assertBm6((int) ($remap['remapped'] ?? 0) === 1, 'eine Zeile remapped');
$afterRemap = VoucherTableImportStagingStore::load($key);
assertBm6(is_array($afterRemap), 'Staging nach Remap');
$conflictsAfter = VoucherTableImportService::numberConflictReviewRows($afterRemap);
assertBm6($conflictsAfter === [], 'nach Remap keine Konflikte mehr');

$remappedRow = null;
$otherRow = null;
foreach ($afterRemap['rows'] as $row) {
    $line = (int) ($row['line'] ?? 0);
    if ($line === $lineA) {
        $remappedRow = $row;
    }
    if ($line === $lineB) {
        $otherRow = $row;
    }
}
assertBm6($remappedRow !== null && $otherRow !== null, 'beide Zeilen gefunden');
assertBm6(($remappedRow['invoice_number'] ?? '') === 'AR-DUP-1-NEU', 'neue Nummer gesetzt');
assertBm6(empty($remappedRow['duplicate_in_file']), 'Remap-Zeile kein Datei-Duplikat');
assertBm6(empty($otherRow['duplicate_in_file']), 'andere Zeile kein Datei-Duplikat mehr');
assertBm6(!empty($remappedRow['can_create']) || !empty($remappedRow['import_candidate']), 'Remap weiter Kandidat');

// 2) Force trotz DB-Duplikat-Hinweis (offline injiziert)
VoucherTableImportStagingStore::clear($key);
$tmp2 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm6-db-' . bin2hex(random_bytes(4)) . '.csv';
$csv2 = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Eingangsrechnung;ER-DB-9;01.04.2026;Firma Db;88,00;offen;EUR\n";
file_put_contents($tmp2, $csv2);
$stage2 = VoucherTableImportService::stageFromFile($tmp2, ['session_key' => $key, 'contacts' => []]);
@unlink($tmp2);
assertBm6($stage2['ok'] === true, 'DB-Duplikat-CSV staging ok');
$st2 = VoucherTableImportStagingStore::load($key);
assertBm6(is_array($st2), 'Staging 2 geladen');
assertBm6(VoucherTableImportService::numberConflictReviewRows($st2) === [], 'ohne DB zunächst kein Konflikt');

// Konflikt künstlich setzen (wie Enrichment mit vorhandenem Beleg)
foreach ($st2['rows'] as $i => $row) {
    if (($row['invoice_number'] ?? '') === 'ER-DB-9') {
        $st2['rows'][$i]['duplicate_voucher_id'] = 4242;
        $st2['rows'][$i]['can_create'] = false;
        $st2['rows'][$i]['create_block_reason'] = 'Belegnummer bereits vorhanden';
    }
}
$st2['summary'] = VoucherTableImportService::summarizeRows($st2['rows'], $st2['summary'] ?? []);
VoucherTableImportStagingStore::store($key, $st2);

$conflictsDb = VoucherTableImportService::numberConflictReviewRows($st2);
assertBm6(count($conflictsDb) === 1, 'ein DB-Konflikt nach Inject');
assertBm6(($conflictsDb[0]['kind'] ?? '') === 'db', 'Konflikt-Art = db');
$lineDb = (int) $conflictsDb[0]['line'];

$force = VoucherTableImportService::applyNumberConflictActions(
    $st2,
    [$lineDb => ['action' => 'force']],
    $key
);
assertBm6($force['ok'] === true, 'Force ok');
assertBm6((int) ($force['forced'] ?? 0) === 1, 'eine Force-Freigabe');
$stForce = VoucherTableImportStagingStore::load($key);
assertBm6(VoucherTableImportService::numberConflictReviewRows($stForce) === [], 'nach Force keine Konflikte');
$forcedRow = null;
foreach ($stForce['rows'] as $row) {
    if ((int) ($row['line'] ?? 0) === $lineDb) {
        $forcedRow = $row;
        break;
    }
}
assertBm6($forcedRow !== null, 'Force-Zeile gefunden');
assertBm6(!empty($forcedRow['duplicate_force_create']), 'Force-Flag gesetzt');
assertBm6((int) ($forcedRow['duplicate_voucher_id'] ?? 0) === 4242, 'DB-Hinweis bleibt für Nachvollzug');
assertBm6(!empty($forcedRow['can_create']), 'Force erlaubt can_create');
assertBm6((int) ($stForce['summary']['duplicates'] ?? -1) === 0, 'Summary zählt Force nicht als offenen Duplikat');

// 3) Skip-Pfad
VoucherTableImportStagingStore::clear($key);
$tmp3 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm6-skip-' . bin2hex(random_bytes(4)) . '.csv';
$csv3 = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Ausgangsrechnung;AR-SKIP;10.05.2026;Firma S1;10,00;offen;EUR\n"
    . "Ausgangsrechnung;AR-SKIP;11.05.2026;Firma S2;20,00;offen;EUR\n";
file_put_contents($tmp3, $csv3);
$stage3 = VoucherTableImportService::stageFromFile($tmp3, ['session_key' => $key, 'contacts' => []]);
@unlink($tmp3);
$st3 = VoucherTableImportStagingStore::load($key);
$c3 = VoucherTableImportService::numberConflictReviewRows($st3);
assertBm6(count($c3) === 2, 'Skip-Fixture: zwei Konflikte');
$lineSkip = (int) $c3[0]['line'];
$lineKeep = (int) $c3[1]['line'];
$skip = VoucherTableImportService::applyNumberConflictActions(
    $st3,
    [$lineSkip => ['action' => 'skip']],
    $key
);
assertBm6($skip['ok'] === true, 'Skip ok');
assertBm6((int) ($skip['skipped'] ?? 0) === 1, 'eine Skip-Zeile');
$stSkip = VoucherTableImportStagingStore::load($key);
$cSkip = VoucherTableImportService::numberConflictReviewRows($stSkip);
assertBm6($cSkip === [], 'nach einem Skip ist Datei-Duplikat aufgelöst');
$skippedRow = null;
$keptRow = null;
foreach ($stSkip['rows'] as $row) {
    $line = (int) ($row['line'] ?? 0);
    if ($line === $lineSkip) {
        $skippedRow = $row;
    }
    if ($line === $lineKeep) {
        $keptRow = $row;
    }
}
assertBm6($skippedRow !== null && !empty($skippedRow['user_skipped']), 'Skip-Flag gesetzt');
assertBm6($keptRow !== null && empty($keptRow['duplicate_in_file']), 'verbliebene Zeile frei');
assertBm6(empty($keptRow['user_skipped']), 'verbliebene Zeile nicht übersprungen');

// 4) Remap ohne echte Änderung → Fehler
VoucherTableImportStagingStore::clear($key);
$tmp4 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm6-same-' . bin2hex(random_bytes(4)) . '.csv';
$csv4 = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Ausgangsrechnung;AR-SAME;01.06.2026;A;1,00;offen;EUR\n"
    . "Ausgangsrechnung;AR-SAME;02.06.2026;B;2,00;offen;EUR\n";
file_put_contents($tmp4, $csv4);
$stage4 = VoucherTableImportService::stageFromFile($tmp4, ['session_key' => $key, 'contacts' => []]);
@unlink($tmp4);
$st4 = VoucherTableImportStagingStore::load($key);
$c4 = VoucherTableImportService::numberConflictReviewRows($st4);
$lineSame = (int) $c4[0]['line'];
$bad = VoucherTableImportService::applyNumberConflictActions(
    $st4,
    [
        $lineSame => [
            'action' => 'remap',
            'invoice_number' => 'AR-SAME',
        ],
    ],
    $key
);
assertBm6($bad['ok'] === false, 'Remap gleiche Nummer abgelehnt');
assertBm6(is_string($bad['error'] ?? null) && $bad['error'] !== '', 'Fehlermeldung bei gleichem Remap');

VoucherTableImportStagingStore::clear($key);
assertBm6(!VoucherTableImportStagingStore::hasFile($key), 'Staging aufgeräumt');

echo "BM6 Selftest OK\n";
exit(0);
