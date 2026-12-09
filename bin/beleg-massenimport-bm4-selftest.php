<?php

declare(strict_types=1);

/**
 * BM4: UI-Partial Tabelle importieren — Form/Summary/kein Direkt-Commit.
 *
 * Usage: php bin/beleg-massenimport-bm4-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertBm4(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$partial = DG_ROOT . '/views/partials/belege-table-import.php';
assertBm4(is_file($partial), 'Partial belege-table-import.php');
$src = file_get_contents($partial) ?: '';
assertBm4(str_contains($src, 'class="dg-form"'), 'dg-form vorhanden');
assertBm4(str_contains($src, 'dg-form-actions'), 'dg-form-actions vorhanden');
assertBm4(str_contains($src, 'crm_voucher_table_import'), 'POST-Key Upload');
assertBm4(str_contains($src, 'voucher_table_file'), 'Datei-Feld');
assertBm4(str_contains($src, 'Belege aus Tabelle importieren'), 'Panel-Titel ohne Plan-Code');
assertBm4(
    str_contains($src, 'Prüflisten folgen') || str_contains($src, 'belege-table-import-gaps'),
    'Prüflisten-Hinweis oder Gaps-Partial'
);
assertBm4(!str_contains($src, 'crm_opos_csv_commit'), 'kein OPOS-Direkt-Commit im Partial');
assertBm4(!str_contains($src, 'BM4'), 'kein Plan-Code BM4 in UI');
assertBm4(!str_contains($src, 'BI8'), 'kein Plan-Code BI8 in UI');

$module = file_get_contents(DG_ROOT . '/views/modules/buchhaltung-belege.php') ?: '';
assertBm4(str_contains($module, 'belege-table-import'), 'Belege-Modul bindet Tabellen-Partial');
assertBm4(!str_contains($module, 'oposCsvPreview'), 'kein oposCsvPreview mehr im Modul');

$index = file_get_contents(DG_ROOT . '/index.php') ?: '';
assertBm4(str_contains($index, 'crm_voucher_table_import'), 'index: Upload-Handler');
assertBm4(str_contains($index, 'crm_voucher_table_import_discard'), 'index: Discard-Handler');
assertBm4(str_contains($index, 'VoucherTableImportService::stageFromUpload'), 'index: stageFromUpload');
assertBm4(
    !str_contains($index, 'VoucherOposCsvImportService::createDraftsFromFile'),
    'index: kein createDraftsFromFile mehr am Belege-POST'
);

// Staging-Summary-Pfad offline (kein HTTP-Upload)
$key = VoucherTableImportStagingStore::SESSION_KEY;
VoucherTableImportStagingStore::clear($key);
$fixture = DG_ROOT . '/docs/testdata/import-fixtures/belege/opos-lexoffice-offen.csv';
$result = VoucherTableImportService::stageFromFile($fixture, ['session_key' => $key, 'contacts' => []]);
assertBm4($result['ok'] === true, 'stageFromFile für Summary');
$loaded = VoucherTableImportStagingStore::load($key);
assertBm4(is_array($loaded), 'Staging für UI-Summary');
assertBm4((int) ($loaded['summary']['candidates'] ?? 0) === 4, 'Summary Kandidaten');
assertBm4((int) ($loaded['summary']['skipped'] ?? 0) === 5, 'Summary übersprungen');
VoucherTableImportStagingStore::clear($key);

echo "BM4 Selftest OK\n";
exit(0);
