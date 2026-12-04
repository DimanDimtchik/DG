<?php
declare(strict_types=1);

/**
 * CI2: Nummern-Logik Sonstiges (Format-Heuristik + resolveBoth, ohne Live-DB).
 *
 * Usage: php bin/contact-import-sonstiges-ci2-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function assertCi2(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertCi2(ContactImportSonstigesNumbers::isMode('sonstiges'), 'isMode sonstiges');
assertCi2(ContactImportSonstigesNumbers::isMode('Sonstiges'), 'isMode Sonstiges');
assertCi2(!ContactImportSonstigesNumbers::isMode('kunde'), 'isMode kunde = false');
assertCi2(
    ContactImportSonstigesNumbers::ALT_NOTE_FIELD === 'contact_note',
    'Alt-Feld = contact_note'
);

$customerDoc = [
    'prefix' => 'K-',
    'number_pattern' => '{NR}',
    'suffix' => '',
    'counter' => '100200',
    'number_display' => 'decimal',
    'number_pad' => 0,
    'country_code' => 'DE',
];
$supplierDoc = [
    'prefix' => 'L-',
    'number_pattern' => '{NR}',
    'suffix' => '',
    'counter' => '70000',
    'number_display' => 'decimal',
    'number_pad' => 0,
    'country_code' => 'DE',
];

assertCi2(
    ContactImportSonstigesNumbers::matchesFormat('K-100200', $customerDoc),
    'Format match K-100200'
);
assertCi2(
    !ContactImportSonstigesNumbers::matchesFormat('112233', $customerDoc),
    'Format mismatch 112233 vs K-'
);
assertCi2(
    ContactImportSonstigesNumbers::matchesFormat('L-70001', $supplierDoc),
    'Format match L-70001'
);

$custSeq = 100200;
$suppSeq = 70000;
$nextCustomer = static function () use (&$custSeq): string {
    $n = 'K-' . $custSeq;
    $custSeq++;

    return $n;
};
$nextSupplier = static function () use (&$suppSeq): string {
    $n = 'L-' . $suppSeq;
    $suppSeq++;

    return $n;
};

$resolved = ContactImportSonstigesNumbers::resolveBoth(
    '112233',
    '',
    $customerDoc,
    $supplierDoc,
    $nextCustomer,
    $nextSupplier
);

assertCi2($resolved['customer_number'] === 'K-100200', 'fremd KdNr → eigene aus Kreis');
assertCi2($resolved['supplier_number'] === 'L-70000', 'fehlende LiefNr → Kreis');
assertCi2(count($resolved['remaps']) === 1, 'ein Remap Alt→Neu');
assertCi2(
    ($resolved['remaps'][0]['kind'] ?? '') === 'customer'
    && ($resolved['remaps'][0]['alt'] ?? '') === '112233'
    && ($resolved['remaps'][0]['neu'] ?? '') === 'K-100200',
    'Remap Alt 112233 → K-100200'
);
assertCi2(
    str_contains($resolved['note_append'], 'Import Alt-KdNr: 112233'),
    'Alt in note_append'
);

$resolvedKeep = ContactImportSonstigesNumbers::resolveBoth(
    'K-100250',
    'L-70010',
    $customerDoc,
    $supplierDoc,
    $nextCustomer,
    $nextSupplier
);
assertCi2($resolvedKeep['customer_number'] === 'K-100250', 'passende KdNr behalten');
assertCi2($resolvedKeep['supplier_number'] === 'L-70010', 'passende LiefNr behalten');
assertCi2($resolvedKeep['remaps'] === [], 'kein Remap bei passendem Format');
assertCi2($resolvedKeep['note_append'] === '', 'kein Note-Append');

$second = $nextCustomer();
assertCi2($second === 'K-100201', 'Allocator zählt lokal weiter (nach Remap-Allokation)');

$src = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactImportSonstigesNumbers.php');
assertCi2(str_contains($src, "SESSION_KEY = 'dg_contact_import_sonstiges'"), 'Legacy Session-Key gesetzt');
assertCi2(str_contains($src, 'sonstiges-staging.json'), 'Dauer-Staging-Datei vorgesehen');
assertCi2(str_contains($src, 'storeStaging'), 'storeStaging vorhanden');
assertCi2(str_contains($src, 'hasOpenImportAttention'), 'Menü-Attention-Hilfsfunktion');

// Dauer-Staging in Instanz-Datei (+ optionaler Session-Spiegel)
$stagingTmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dg-ci2-staging-' . bin2hex(random_bytes(4)) . '.json';
ContactImportSonstigesNumbers::setStagingPathOverride($stagingTmp);
ContactImportSonstigesNumbers::clearStaging();
ContactImportSonstigesNumbers::storeStaging([
    'created_at' => date('c'),
    'proposals' => [['row' => 2, 'display_name' => 'Test', 'payload' => ['customer_number' => '1']]],
    'remaps' => [],
]);
$loaded = ContactImportSonstigesNumbers::getStaging();
assertCi2(is_array($loaded), 'Staging aus Datei geladen');
assertCi2(is_file($stagingTmp), 'Staging-JSON existiert');
assertCi2(isset($_SESSION[ContactImportSonstigesNumbers::SESSION_KEY]), 'Session-Spiegel gesetzt');
ContactImportSonstigesNumbers::clearStaging();
assertCi2(!is_file($stagingTmp), 'Staging-JSON nach clear gelöscht');
assertCi2(ContactImportSonstigesNumbers::getStaging() === null, 'Staging leer nach clear');
ContactImportSonstigesNumbers::setStagingPathOverride(null);
if (is_file($stagingTmp)) {
    @unlink($stagingTmp);
}
$importer = (string) file_get_contents(DG_ROOT . '/src/Install/InstallContactImporter.php');
assertCi2(str_contains($importer, 'ContactImportSonstigesNumbers::resolveForMode'), 'Importer nutzt resolveForMode');
assertCi2(
    str_contains((string) file_get_contents(DG_ROOT . '/src/Contact/ContactImportSonstigesNumbers.php'), 'function resolveBoth'),
    'resolveBoth bleibt für Sonstiges/Lieferant'
);
assertCi2(str_contains($importer, 'sonstiges_proposals'), 'Importer liefert Staging-Vorschläge');

$crm = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactFileImportService.php');
assertCi2(str_contains($crm, 'ContactImportSonstigesNumbers::storeStaging'), 'CRM speichert Staging');
assertCi2(str_contains($crm, 'ContactImportSonstigesNumbers::clearStaging'), 'CRM leert Staging vor Lauf');

echo "CI2 Selftest bestanden.\n";
exit(0);
