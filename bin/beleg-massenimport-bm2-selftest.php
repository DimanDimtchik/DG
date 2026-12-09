<?php

declare(strict_types=1);

/**
 * BM2: VoucherTableImportStagingStore — store → load → clear (ohne DB, ohne Parser).
 *
 * Usage: php bin/beleg-massenimport-bm2-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertBm2(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$key = VoucherTableImportStagingStore::SESSION_KEY;
$payload = [
    'version' => 1,
    'rows' => [
        ['line' => 1, 'number' => 'R-100', 'gaps' => []],
        ['line' => 2, 'number' => '', 'gaps' => ['number']],
    ],
    'summary' => ['candidates' => 2, 'skipped' => 0],
];

assertBm2(
    VoucherTableImportStagingStore::DIR_REL === 'storage/belege-import/staging',
    'DIR_REL = storage/belege-import/staging'
);
assertBm2(VoucherTableImportStagingStore::load($key) === null, 'load ohne Store = null');
assertBm2(!VoucherTableImportStagingStore::hasFile($key), 'hasFile ohne Store = false');

VoucherTableImportStagingStore::store($key, $payload);
assertBm2(VoucherTableImportStagingStore::hasFile($key), 'hasFile nach store = true');

$loaded = VoucherTableImportStagingStore::load($key);
assertBm2(is_array($loaded), 'load liefert Array');
assertBm2(($loaded['version'] ?? null) === 1, 'version = 1');
assertBm2(count($loaded['rows'] ?? []) === 2, 'zwei Zeilen');
assertBm2(($loaded['rows'][1]['gaps'][0] ?? null) === 'number', 'gap number erhalten');

// Session/Memory hält nur Zeiger, nicht die Payload
$dir = VoucherTableImportStagingStore::directoryPath();
$files = glob($dir . DIRECTORY_SEPARATOR . 'staging-table-*.json') ?: [];
assertBm2(count($files) >= 1, 'Staging-JSON unter storage/belege-import/staging/');

// Erneutes store überschreibt dieselbe Datei (Token wiederverwendet)
VoucherTableImportStagingStore::store($key, array_merge($payload, ['summary' => ['candidates' => 3, 'skipped' => 1]]));
$loaded2 = VoucherTableImportStagingStore::load($key);
assertBm2(($loaded2['summary']['candidates'] ?? null) === 3, 'store aktualisiert Payload');
$filesAfter = glob($dir . DIRECTORY_SEPARATOR . 'staging-table-*.json') ?: [];
assertBm2(count($filesAfter) === count($files), 'kein zusätzliches Token bei Update');

VoucherTableImportStagingStore::clear($key);
assertBm2(VoucherTableImportStagingStore::load($key) === null, 'load nach clear = null');
assertBm2(!VoucherTableImportStagingStore::hasFile($key), 'hasFile nach clear = false');
$filesCleared = array_filter(
    $filesAfter,
    static fn (string $f): bool => is_file($f)
);
assertBm2($filesCleared === [], 'Staging-Datei nach clear gelöscht');

echo "BM2 Selftest OK\n";
exit(0);
