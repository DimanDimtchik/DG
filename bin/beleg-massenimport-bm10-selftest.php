<?php

declare(strict_types=1);

/**
 * BM10: hasOpenImportAttention + MenuRegistry gelbes Quadrat + Summary ohne Plan-Codes.
 *
 * Usage: php bin/beleg-massenimport-bm10-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertBm10(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertBm10(
    method_exists('VoucherTableImportService', 'hasOpenImportAttention'),
    'hasOpenImportAttention vorhanden'
);
assertBm10(
    method_exists('VoucherTableImportService', 'openImportAttentionSummary'),
    'openImportAttentionSummary vorhanden'
);

$key = VoucherTableImportStagingStore::SESSION_KEY . '_bm10';
VoucherTableImportStagingStore::clear($key);

assertBm10(
    !VoucherTableImportService::hasOpenImportAttention($key),
    'keine Attention ohne Staging'
);
assertBm10(
    VoucherTableImportService::openImportAttentionSummary(null, $key) === null,
    'Summary null ohne Staging'
);

$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm10-' . bin2hex(random_bytes(4)) . '.csv';
$csv = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Ausgangsrechnung;;15.03.2026;Unbekannte Firma;119,00;offen;EUR\n"
    . "Ausgangsrechnung;AR-BM10-OK;16.03.2026;Muster GmbH;50,00;offen;EUR\n";
file_put_contents($tmp, $csv);

$stage = VoucherTableImportService::stageFromFile($tmp, [
    'session_key' => $key,
    'contacts' => [
        [
            'id' => 42,
            'display_name' => 'Muster GmbH',
            'company' => 'Muster GmbH',
        ],
    ],
]);
@unlink($tmp);

assertBm10($stage['ok'] === true, 'stageFromFile ok');
assertBm10(
    VoucherTableImportService::hasOpenImportAttention($key),
    'Attention bei Staging-Datei'
);

$loaded = VoucherTableImportStagingStore::load($key);
assertBm10(is_array($loaded), 'Staging geladen');
$attn = VoucherTableImportService::openImportAttentionSummary($loaded, $key, [
    [
        'id' => 42,
        'display_name' => 'Muster GmbH',
        'company' => 'Muster GmbH',
    ],
]);
assertBm10(is_array($attn), 'Attention-Summary vorhanden');
assertBm10((int) ($attn['open_gaps'] ?? 0) >= 1, 'mindestens eine Pflichtlücke');
assertBm10((int) ($attn['open_total'] ?? 0) >= 1, 'open_total > 0');
assertBm10((int) ($attn['candidates'] ?? 0) >= 1, 'Kandidaten in Summary');

VoucherTableImportStagingStore::clear($key);
assertBm10(
    !VoucherTableImportService::hasOpenImportAttention($key),
    'Attention nach clear aus'
);
assertBm10(
    VoucherTableImportService::openImportAttentionSummary(null, $key) === null,
    'Summary nach clear null'
);

$menu = file_get_contents(DG_ROOT . '/src/Menu/MenuRegistry.php') ?: '';
assertBm10(str_contains($menu, 'VoucherTableImportService::hasOpenImportAttention'), 'MenuRegistry prüft Attention');
assertBm10(str_contains($menu, 'Offene Import-Prüfungen'), 'Attention-Label ohne Plan-Code');
assertBm10(str_contains($menu, "=== 'buchhaltung-belege'"), 'Attention am Belege-Menüpunkt');

$css = file_get_contents(DG_ROOT . '/assets/css/dg.css') ?: '';
assertBm10(str_contains($css, '.dg-sidebar__attention'), 'CSS Attention-Quadrat');

$sidebar = file_get_contents(DG_ROOT . '/views/partials/sidebar-section.php') ?: '';
assertBm10(str_contains($sidebar, 'dg-sidebar__attention'), 'Sidebar rendert Attention');

$partial = file_get_contents(DG_ROOT . '/views/partials/belege-table-import.php') ?: '';
assertBm10(str_contains($partial, 'openImportAttentionSummary'), 'Partial nutzt Attention-Summary');
assertBm10(str_contains($partial, 'dg-panel--notice'), 'Notice-Panel für offenes Staging');
assertBm10(str_contains($partial, 'Tabelle noch in Prüfung'), 'Summary-Überschrift ohne Plan-Code');
assertBm10(!str_contains($partial, 'BM10'), 'kein Plan-Code BM10 im Partial');

$module = file_get_contents(DG_ROOT . '/views/modules/buchhaltung-belege.php') ?: '';
assertBm10(str_contains($module, 'openImportAttentionSummary'), 'Belege-Seite Attention-Flash');
assertBm10(str_contains($module, 'Tabellenimport noch offen'), 'Flash-Text ohne Plan-Code');
assertBm10(str_contains($module, '#dg-belege-table-import'), 'Flash-Link zur Prüfung');
assertBm10(!str_contains($module, 'BM10'), 'kein Plan-Code BM10 im Modul');

echo "BM10 Selftest OK\n";
exit(0);
