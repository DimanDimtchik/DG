<?php

declare(strict_types=1);

/**
 * BM3: VoucherTableImportService — CSV → Staging (kein createDraft).
 *
 * Usage: php bin/beleg-massenimport-bm3-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertBm3(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$key = VoucherTableImportStagingStore::SESSION_KEY;
VoucherTableImportStagingStore::clear($key);

assertBm3(class_exists('VoucherTableImportService'), 'VoucherTableImportService geladen');
assertBm3(VoucherTableImportService::SOURCE === 'table_csv', 'SOURCE = table_csv');
assertBm3(
    method_exists('VoucherTableImportService', 'stageFromFile'),
    'stageFromFile vorhanden'
);
assertBm3(
    !method_exists('VoucherTableImportService', 'createDraft')
        && !method_exists('VoucherTableImportService', 'createDraftsFromFile'),
    'kein createDraft am Tabellen-Service'
);

$src = file_get_contents(DG_ROOT . '/src/Accounting/VoucherTableImportService.php') ?: '';
// stageFromFile darf keine Entwürfe schreiben; Persist (tryPersistIfReady) darf createDraft.
if (!preg_match('/function stageFromFile\b[\s\S]*?(?=\n    public static function )/u', $src, $stageMatch)) {
    fwrite(STDERR, "FEHLER: stageFromFile-Block nicht gefunden\n");
    exit(1);
}
$stageChunk = $stageMatch[0];
assertBm3(!str_contains($stageChunk, 'createDraft'), 'stageFromFile ohne createDraft');
assertBm3(!str_contains($stageChunk, 'VoucherRepository::'), 'stageFromFile ohne VoucherRepository');

$fixture = DG_ROOT . '/docs/testdata/import-fixtures/belege/opos-lexoffice-offen.csv';
assertBm3(is_file($fixture), 'Fixture opos-lexoffice-offen.csv');

$result = VoucherTableImportService::stageFromFile($fixture, [
    'session_key' => $key,
    'contacts' => [],
]);
assertBm3($result['ok'] === true, 'stageFromFile Fixture ok');
assertBm3($result['error'] === null, 'kein Parser-Fehler');
assertBm3(VoucherTableImportStagingStore::hasFile($key), 'Staging-Datei entstanden');

$loaded = VoucherTableImportStagingStore::load($key);
assertBm3(is_array($loaded), 'Staging geladen');
assertBm3(($loaded['version'] ?? null) === 1, 'version = 1');
assertBm3(($loaded['source'] ?? null) === 'table_csv', 'source = table_csv');
assertBm3(($loaded['filename'] ?? '') === 'opos-lexoffice-offen.csv', 'filename Fixture');
assertBm3(is_array($loaded['rows'] ?? null), 'rows Array');
assertBm3(count($loaded['rows']) === 9, '9 Datenzeilen');

$summary = $loaded['summary'] ?? [];
assertBm3((int) ($summary['total'] ?? 0) === 9, 'summary.total = 9');
assertBm3((int) ($summary['candidates'] ?? 0) === 4, 'summary.candidates = 4');
assertBm3((int) ($summary['skipped'] ?? 0) === 5, 'summary.skipped = 5');
assertBm3((int) ($summary['gaps'] ?? 0) === 1, 'summary.gaps = 1');

$gapRow = null;
$okRow = null;
$skippedCount = 0;
foreach ($loaded['rows'] as $row) {
    if (!empty($row['import_candidate']) && in_array('invoice_number', $row['gaps'] ?? [], true)) {
        $gapRow = $row;
    }
    if (($row['invoice_number'] ?? null) === 'AR-DEMO-1001') {
        $okRow = $row;
    }
    if (empty($row['import_candidate'])) {
        $skippedCount++;
        assertBm3(
            trim((string) ($row['skip_reason'] ?? '')) !== '',
            'Skip-Zeile hat skip_reason (Zeile ' . (int) ($row['line'] ?? 0) . ')'
        );
    }
}
assertBm3($gapRow !== null, 'Lücken-Zeile ohne Belegnummer');
assertBm3($skippedCount === 5, 'fünf übersprungene Zeilen mit Grund');

assertBm3($okRow !== null, 'Kandidat AR-DEMO-1001');
assertBm3(array_key_exists('contact_match_hint', $okRow), 'Kontakt-Hint-Feld gesetzt');
assertBm3(array_key_exists('contact_match', $okRow), 'contact_match-Feld gesetzt');
assertBm3(array_key_exists('duplicate_voucher_id', $okRow), 'Duplikat-Hinweis-Feld (DB)');
assertBm3(array_key_exists('duplicate_in_file', $okRow), 'Duplikat-Hinweis-Feld (Datei)');
assertBm3(
    ($okRow['contact_match_hint'] ?? null) === VoucherContactMatchService::HINT_EMPTY,
    'ohne Kontakte: HINT_EMPTY'
);

// Temp-CSV: doppelte Belegnummer in Datei
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm3-dup-' . bin2hex(random_bytes(4)) . '.csv';
$csv = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Ausgangsrechnung;DUP-100;01.03.2026;Firma A;119,00;offen;EUR\n"
    . "Ausgangsrechnung;DUP-100;02.03.2026;Firma B;238,00;offen;EUR\n"
    . "Eingangsrechnung;OK-200;03.03.2026;Firma C;50,00;offen;EUR\n";
file_put_contents($tmp, $csv);

$dupResult = VoucherTableImportService::stageFromFile($tmp, [
    'session_key' => $key,
    'contacts' => [],
]);
assertBm3($dupResult['ok'] === true, 'Duplikat-CSV staging ok');
$dupLoaded = VoucherTableImportStagingStore::load($key);
assertBm3(is_array($dupLoaded), 'Duplikat-Staging geladen');
assertBm3((int) ($dupLoaded['summary']['duplicates'] ?? 0) === 2, 'zwei Datei-Duplikat-Zeilen');
$dupMarked = 0;
foreach ($dupLoaded['rows'] as $row) {
    if (!empty($row['duplicate_in_file'])) {
        $dupMarked++;
        assertBm3(($row['invoice_number'] ?? '') === 'DUP-100', 'Duplikat-Nr. DUP-100');
        assertBm3(($row['can_create'] ?? true) === false, 'Duplikat nicht can_create');
    }
}
assertBm3($dupMarked === 2, 'beide DUP-100 markiert');
@unlink($tmp);

// Ohne Status → Fehler, kein Staging-Overwrite mit ok=false? stageFromFile bei Fehler speichert nicht.
VoucherTableImportStagingStore::clear($key);
$noStatus = DG_ROOT . '/docs/testdata/import-fixtures/belege/opos-ohne-status.csv';
$fail = VoucherTableImportService::stageFromFile($noStatus, ['session_key' => $key]);
assertBm3($fail['ok'] === false, 'ohne Status: ok=false');
assertBm3(!empty($fail['needs_treat_all_as_open']), 'needs_treat_all_as_open');
assertBm3(!VoucherTableImportStagingStore::hasFile($key), 'bei Fehler keine Staging-Datei');

$forced = VoucherTableImportService::stageFromFile($noStatus, [
    'session_key' => $key,
    'treat_all_as_open' => true,
    'contacts' => [],
]);
assertBm3($forced['ok'] === true, 'treat_all_as_open staging ok');
assertBm3((int) ($forced['summary']['candidates'] ?? 0) === 2, 'zwei Kandidaten ohne Status');

VoucherTableImportStagingStore::clear($key);
assertBm3(!VoucherTableImportStagingStore::hasFile($key), 'Staging nach clear weg');

echo "BM3 Selftest OK\n";
exit(0);
