<?php
declare(strict_types=1);

/**
 * CV1/CV4/CV6: Import-Validierung alle Modi (resolveForMode, hasOpenReviews, Persist-Ready).
 *
 * Usage: php bin/contact-import-validierung-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCv(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertCv(ContactImportSonstigesNumbers::normalizeImportMode('mitarbeiter') === 'mitarbeiter', 'mode mitarbeiter');
assertCv(ContactImportSonstigesNumbers::normalizeImportMode('kunde') === 'kunde', 'mode kunde');
assertCv(ContactImportSonstigesNumbers::normalizeImportMode('lieferant') === 'lieferant', 'mode lieferant');
assertCv(ContactImportSonstigesNumbers::normalizeImportMode('sonstiges') === 'sonstiges', 'mode sonstiges');
assertCv(ContactImportSonstigesNumbers::modeLabel('lieferant') === 'Lieferant', 'label Lieferant');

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

// Kunde: leere LiefNr bleibt leer (kein Zwang)
$kunde = ContactImportSonstigesNumbers::resolveForMode(
    'kunde',
    '112233',
    '',
    $customerDoc,
    $supplierDoc,
    $nextCustomer,
    $nextSupplier
);
assertCv($kunde['customer_number'] === 'K-100200', 'Kunde Fremdformat → neue KdNr');
assertCv($kunde['supplier_number'] === '', 'Kunde ohne LiefNr in Datei → leer');
assertCv(count($kunde['remaps']) === 1 && $kunde['remaps'][0]['kind'] === 'customer', 'Kunde Remap nur KdNr');

// Mitarbeiter: passende KdNr bleibt
$ma = ContactImportSonstigesNumbers::resolveForMode(
    'mitarbeiter',
    'K-100250',
    '',
    $customerDoc,
    $supplierDoc,
    $nextCustomer,
    $nextSupplier
);
assertCv($ma['customer_number'] === 'K-100250', 'MA passende Nr behalten');
assertCv($ma['remaps'] === [], 'MA ohne Remap');

// Lieferant: beide Nummern (wie Sonstiges)
$lief = ContactImportSonstigesNumbers::resolveForMode(
    'lieferant',
    '',
    '998877',
    $customerDoc,
    $supplierDoc,
    $nextCustomer,
    $nextSupplier
);
assertCv(str_starts_with($lief['customer_number'], 'K-'), 'Lieferant bekommt KdNr');
assertCv(str_starts_with($lief['supplier_number'], 'L-'), 'Lieferant Fremdformat → neue LiefNr');
assertCv(count($lief['remaps']) >= 1, 'Lieferant Remap LiefNr');

// resolveOne
$one = ContactImportSonstigesNumbers::resolveOne('customer', '', $customerDoc, $nextCustomer);
assertCv($one['allocated'] === true && $one['number'] !== '', 'resolveOne leer → allocate');

// Staging Persist-Ready: keine offenen Listen → hasOpenReviews false
$happyStaging = [
    'created_at' => date('c'),
    'import_mode' => 'kunde',
    'proposals' => [[
        'row' => 2,
        'display_name' => 'Test Kunde',
        'payload' => [
            'display_name' => 'Test Kunde',
            'contact_role' => 'dg_kunde',
            'customer_number' => 'K-100999',
            'supplier_number' => '',
            'login' => 'test-kunde-cv',
        ],
        'remaps' => [],
        'existing_id' => null,
        'staff_suspect' => false,
        'create_calendar' => false,
        'calendar_area_id' => 0,
    ]],
    'remaps' => [],
    'conflicts' => [],
];
assertCv(!ContactImportSonstigesNumbers::hasOpenReviews($happyStaging), 'Happy-Path keine offenen Reviews');

$openRemap = $happyStaging;
$openRemap['remaps'] = [[
    'kind' => 'customer',
    'alt' => '112233',
    'neu' => 'K-100200',
    'row' => 2,
    'display_name' => 'Test',
]];
assertCv(ContactImportSonstigesNumbers::hasOpenReviews($openRemap), 'Remap offen → hasOpenReviews');

$openStaff = $happyStaging;
$openStaff['proposals'][0]['staff_suspect'] = true;
assertCv(ContactImportSonstigesNumbers::hasOpenReviews($openStaff), 'MA-Verdacht offen → hasOpenReviews');

$openIdentity = $happyStaging;
$openIdentity['proposals'][0]['identity_suspect'] = true;
$openIdentity['proposals'][0]['identity_reasons'] = ['tax_number'];
$openIdentity['proposals'][0]['identity_existing'] = [
    'display_name' => 'Test Kunde',
    'tax_number' => '127/219/40770',
];
$openIdentity['proposals'][0]['identity_incoming'] = [
    'display_name' => 'Test Kunde',
    'tax_number' => '133/444/55555',
];
assertCv(ContactImportSonstigesNumbers::hasOpenReviews($openIdentity), 'Identität offen → hasOpenReviews');

// persistStaging ohne DB / ohne Session: null wenn Reviews offen
assertCv(
    ContactImportSonstigesNumbers::persistStaging($openRemap) === null,
    'persist bei offenen Reviews = null'
);

// Engine: stage_reviews Flag in Importer
$importer = (string) file_get_contents(DG_ROOT . '/src/Install/InstallContactImporter.php');
assertCv(str_contains($importer, 'stage_reviews'), 'Importer kennt stage_reviews');
assertCv(str_contains($importer, 'resolveForMode'), 'Importer nutzt resolveForMode');
assertCv(str_contains($importer, 'linkCalendarStaff'), 'linkCalendarStaff öffentlich');

$svc = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactFileImportService.php');
assertCv(str_contains($svc, "'stage_reviews' => true"), 'CRM-Service staged immer');
assertCv(str_contains($svc, 'tryPersistIfReady'), 'CRM-Service Auto-Persist Happy-Path');

$numbers = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactImportSonstigesNumbers.php');
assertCv(str_contains($numbers, 'function persistStaging'), 'persistStaging vorhanden');
assertCv(str_contains($numbers, 'function resolveForMode'), 'resolveForMode vorhanden');

echo "\nAlle CV-Selftests OK.\n";
