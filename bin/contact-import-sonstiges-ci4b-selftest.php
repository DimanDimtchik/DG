<?php
declare(strict_types=1);

/**
 * CI4b: Allocator spart Datei-/belegte Nummern aus + Sammel-Neuvergabe.
 *
 * Usage: php bin/contact-import-sonstiges-ci4b-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCi4b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$supplierDoc = [
    'prefix' => '',
    'number_pattern' => '{NR}',
    'suffix' => '',
    'counter' => '70000',
    'number_display' => 'decimal',
    'number_pad' => 0,
    'country_code' => 'DE',
];
$customerDoc = [
    'prefix' => '',
    'number_pattern' => '{NR}',
    'suffix' => '',
    'counter' => '10000',
    'number_display' => 'decimal',
    'number_pad' => 0,
    'country_code' => 'DE',
];

// Simuliere Datei: 70000 und 70001 schon vergeben → Allokation muss 70002 liefern
$usedSupplier = ['70000' => true, '70001' => true];
$alloc = ContactImportSonstigesNumbers::makeAvoidingAllocator($supplierDoc, $usedSupplier);
$n1 = $alloc['next']();
assertCi4b($n1 === '70002', 'Allocator überspringt 70000/70001 → 70002');
assertCi4b(isset($usedSupplier['70002']), '70002 als belegt markiert');

$usedCustomer = ['10000' => true];
$allocC = ContactImportSonstigesNumbers::makeAvoidingAllocator($customerDoc, $usedCustomer);
assertCi4b($allocC['next']() === '10001', 'KdNr-Allocator überspringt 10000');

// Prescan: Format-passende Dateinummer wird reserviert
$tmp = sys_get_temp_dir() . '/dg-ci4b-prescan.csv';
file_put_contents(
    $tmp,
    "Kundennummer;Lieferantennummer;Firmenname\n"
    . "10297;70012;Amazon\n"
    . ";;Ohne Nummer\n"
    . "ALT-1;LIEF-X;Fremd\n"
);
$prescan = ContactImportSonstigesNumbers::prescanFileClaimedNumbers(
    $tmp,
    'lexware',
    $customerDoc,
    $supplierDoc
);
@unlink($tmp);
assertCi4b(isset($prescan['customer']['10297']), 'Prescan reserviert KdNr 10297');
assertCi4b(isset($prescan['supplier']['70012']), 'Prescan reserviert LiefNr 70012');
assertCi4b(!isset($prescan['customer']['ALT-1']), 'Prescan ignoriert format-fremde KdNr');
assertCi4b(!isset($prescan['supplier']['LIEF-X']), 'Prescan ignoriert format-fremde LiefNr');

// End-to-End: leere Zeile allokiert nicht in Datei-Nummern
$usedS = $prescan['supplier'];
$usedC = $prescan['customer'];
$nextS = ContactImportSonstigesNumbers::makeAvoidingAllocator($supplierDoc, $usedS)['next'];
$nextC = ContactImportSonstigesNumbers::makeAvoidingAllocator($customerDoc, $usedC)['next'];
$resolved = ContactImportSonstigesNumbers::resolveBoth(
    '',
    '',
    $customerDoc,
    $supplierDoc,
    $nextC,
    $nextS
);
assertCi4b($resolved['supplier_number'] !== '70012', 'Leerzeile bekommt nicht Datei-LiefNr 70012');
assertCi4b($resolved['customer_number'] !== '10297', 'Leerzeile bekommt nicht Datei-KdNr 10297');

// Sammel-Neuvergabe Logik
$proposals = [
    [
        'row' => 2,
        'display_name' => 'A',
        'existing_id' => null,
        'payload' => ['customer_number' => 'K1', 'supplier_number' => '70012'],
    ],
    [
        'row' => 3,
        'display_name' => 'B',
        'existing_id' => null,
        'payload' => ['customer_number' => 'K2', 'supplier_number' => '70012'],
    ],
];
$findC = static fn (string $n): ?array => null;
$findS = static fn (string $n): ?array => null;
$conflicts = ContactImportSonstigesNumbers::buildConflicts($proposals, $findC, $findS);
assertCi4b(count($conflicts) >= 1, 'Datei-Duplikat LiefNr erzeugt Konflikt');

$staging = ['proposals' => $proposals, 'remaps' => [], 'conflicts' => $conflicts];
$posted = [];
foreach (ContactImportSonstigesNumbers::conflictReviewRows($staging, $findC, $findS) as $c) {
    $row = (int) ($c['row'] ?? 0);
    $kind = (string) ($c['kind'] ?? '');
    $suggested = trim((string) ($c['suggested_number'] ?? ''));
    $current = trim((string) ($c['number'] ?? ''));
    assertCi4b($row > 0 && $kind !== '' && $suggested !== '' && $suggested !== $current, 'Konfliktzeile hat freien Vorschlag');
    $posted[(string) $row][$kind] = [
        'action' => 'correct',
        'number' => $suggested,
    ];
}
$usedCust = [];
$usedSupp = [];
$nextCust = ContactImportSonstigesNumbers::makeAvoidingAllocator($customerDoc, $usedCust)['next'];
$nextSupp = ContactImportSonstigesNumbers::makeAvoidingAllocator($supplierDoc, $usedSupp)['next'];
$after = ContactImportSonstigesNumbers::applyConflictActions(
    $staging,
    $posted,
    $nextCust,
    $nextSupp,
    $findC,
    $findS
);
assertCi4b($after['pending'] === 0, 'nach Sammel-Neuvergabe keine Konflikte');
$nums = [];
foreach ($after['staging']['proposals'] as $p) {
    $nums[] = (string) ($p['payload']['supplier_number'] ?? '');
}
assertCi4b($nums[0] !== $nums[1], 'beide Zeilen haben unterschiedliche LiefNr');
$partial = (string) file_get_contents(DG_ROOT . '/views/partials/contact-import-sonstiges-conflict.php');
assertCi4b(str_contains($partial, 'contact_import_sonstiges_conflict_reallocate_all'), 'Bulk-Button POST');
assertCi4b(str_contains($partial, 'Alle'), 'Bulk-Button Text');
assertCi4b(!str_contains($partial, 'CI4'), 'kein Plan-Code in UI');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertCi4b(str_contains($index, 'contact_import_sonstiges_conflict_reallocate_all'), 'index POST Bulk');
assertCi4b(str_contains($index, 'reallocateAllOpenConflictsFromPost'), 'index ruft Sammelmethode');

$crm = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactFileImportService.php');
assertCi4b(str_contains($crm, 'prescanFileClaimedNumbers'), 'CRM Prescan vor Import');
assertCi4b(str_contains($crm, 'makeAvoidingAllocator'), 'CRM Avoiding-Allocator');

echo "CI4b Selftest bestanden.\n";
exit(0);
