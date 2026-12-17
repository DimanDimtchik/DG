<?php
declare(strict_types=1);

/**
 * IM7: Freigabe-Hub + Attention + Staging-Token nach Login (Offline).
 *
 * Usage: php bin/install-im7-freigabe-hub-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function im7_ok(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

im7_ok(class_exists('ImportFreigabeHub'), 'ImportFreigabeHub geladen');
im7_ok(ImportFreigabeHub::PAGE_SLUG === 'import-freigabe', 'PAGE_SLUG');
im7_ok(ImportFreigabeHub::ATTENTION_LABEL === 'Offene Import-Prüfungen', 'Attention-Label ohne Plan-Code');
im7_ok(!str_contains(ImportFreigabeHub::ATTENTION_LABEL, 'IM7'), 'kein IM7 im Label');

im7_ok(
    method_exists('VoucherTableImportStagingStore', 'adoptToken'),
    'adoptToken vorhanden'
);
im7_ok(
    method_exists('InstallVoucherTableImporter', 'ensureSessionFromPending'),
    'ensureSessionFromPending vorhanden'
);
im7_ok(
    method_exists('InstallVoucherTableImporter', 'clearPending'),
    'clearPending vorhanden'
);

$key = VoucherTableImportStagingStore::SESSION_KEY;
VoucherTableImportStagingStore::clear($key);
im7_ok(!ImportFreigabeHub::hasOpenItems(), 'Hub leer ohne Staging');

$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'im7-' . bin2hex(random_bytes(4)) . '.csv';
$csv = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Ausgangsrechnung;;15.03.2026;Unbekannte Firma;119,00;offen;EUR\n"
    . "Ausgangsrechnung;AR-IM7-OK;16.03.2026;Muster GmbH;50,00;offen;EUR\n";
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

im7_ok($stage['ok'] === true, 'stageFromFile ok');
$token = VoucherTableImportStagingStore::currentToken($key);
im7_ok(is_string($token) && $token !== '', 'Staging-Token gesetzt');

// Session-Zeiger weg → wie nach neuem Login
VoucherTableImportStagingStore::clear($key);
// clear löscht die Datei — neu stagen und Token behalten ohne Pointer:
$tmp2 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'im7b-' . bin2hex(random_bytes(4)) . '.csv';
file_put_contents($tmp2, $csv);
$stage2 = VoucherTableImportService::stageFromFile($tmp2, [
    'session_key' => $key,
    'contacts' => [
        ['id' => 42, 'display_name' => 'Muster GmbH', 'company' => 'Muster GmbH'],
    ],
]);
@unlink($tmp2);
im7_ok($stage2['ok'] === true, 'zweites Staging ok');
$token2 = VoucherTableImportStagingStore::currentToken($key);
im7_ok(is_string($token2), 'Token2');

// Pointer nur löschen, Datei behalten (Simulate Session-Verlust)
$ref = new ReflectionClass('VoucherTableImportStagingStore');
$clearPointer = $ref->getMethod('clearPointer');
$clearPointer->invoke(null, $key);
im7_ok(VoucherTableImportStagingStore::currentToken($key) === null, 'Pointer weg');
im7_ok(is_file(VoucherTableImportStagingStore::directoryPath() . DIRECTORY_SEPARATOR . $token2), 'Datei bleibt');

im7_ok(VoucherTableImportStagingStore::adoptToken($key, $token2), 'adoptToken bindet Datei');
im7_ok(VoucherTableImportStagingStore::currentToken($key) === $token2, 'Pointer wieder gesetzt');
im7_ok(VoucherTableImportService::hasOpenImportAttention($key), 'Attention nach adopt');

ImportFreigabeHub::ensureVisible();
$items = ImportFreigabeHub::items();
$ids = array_map(static fn (array $i): string => (string) ($i['id'] ?? ''), $items);
im7_ok(in_array('vouchers_table', $ids, true), 'Hub enthält Belegtabelle');

foreach ($items as $item) {
    $blob = ($item['title'] ?? '') . ($item['detail'] ?? '') . ($item['action_label'] ?? '');
    im7_ok(!preg_match('/\bIM\d+\b/', $blob), 'kein Plan-Code in Hub-Text: ' . ($item['id'] ?? '?'));
}

VoucherTableImportStagingStore::clear($key);

$menu = (string) file_get_contents(DG_ROOT . '/src/Menu/MenuRegistry.php');
im7_ok(str_contains($menu, 'ImportFreigabeHub'), 'MenuRegistry nutzt Hub');
im7_ok(str_contains($menu, 'Import-Freigabe'), 'Menü-Label ohne Plan-Code');
im7_ok(str_contains($menu, 'ATTENTION_LABEL'), 'Attention-Label aus Hub');

$dash = (string) file_get_contents(DG_ROOT . '/views/dashboard.php');
im7_ok(str_contains($dash, 'ImportFreigabeHub'), 'Dashboard zeigt Hub');
im7_ok(str_contains($dash, 'Import noch freigeben'), 'Dashboard-Überschrift ohne Plan-Code');
im7_ok(!str_contains($dash, 'IM7'), 'kein IM7 im Dashboard');

$view = (string) file_get_contents(DG_ROOT . '/views/modules/import-freigabe.php');
im7_ok(str_contains($view, 'dg-panel'), 'Hub-View Katalog-Panel');
im7_ok(str_contains($view, 'dg-button'), 'Hub-View Button-Klassen');
im7_ok(!str_contains($view, 'IM7'), 'kein IM7 in Hub-View');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
im7_ok(str_contains($index, "page === 'import-freigabe'"), 'index.php Route');
im7_ok(str_contains($index, 'ImportFreigabeHub::ensureVisible'), 'ensureVisible im App-Einstieg');

$store = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherTableImportStagingStore.php');
im7_ok(str_contains($store, 'function adoptToken'), 'adoptToken im Store');

echo "IM7 Selftest OK\n";
exit(0);
