<?php
declare(strict_types=1);

/**
 * CI5: Mitarbeiter-Verdacht Review + Kalender nur bei MA + Haken (ohne Live-DB).
 *
 * Usage: php bin/contact-import-sonstiges-ci5-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCi5(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$customerDoc = [
    'prefix' => 'K-',
    'pattern' => '{NR}',
    'suffix' => '',
    'number_pad' => 6,
    'number_display' => 'decimal',
    'counter' => '100400',
];
$supplierDoc = [
    'prefix' => 'L-',
    'pattern' => '{NR}',
    'suffix' => '',
    'number_pad' => 5,
    'number_display' => 'decimal',
    'counter' => '70200',
];

$custSeq = 100400;
$suppSeq = 70200;
$nextC = static function () use (&$custSeq): string {
    return 'K-' . str_pad((string) $custSeq++, 6, '0', STR_PAD_LEFT);
};
$nextS = static function () use (&$suppSeq): string {
    return 'L-' . str_pad((string) $suppSeq++, 5, '0', STR_PAD_LEFT);
};

$staging = [
    'created_at' => date('c'),
    'source' => 'other',
    'create_calendar_requested' => true,
    'remaps' => [],
    'conflicts' => [],
    'proposals' => [
        [
            'row' => 2,
            'display_name' => 'Anna MA',
            'staff_suspect' => true,
            'create_calendar' => true,
            'payload' => [
                'display_name' => 'Anna MA',
                'contact_role' => 'dg_eigenmitarbeiter',
                'customer_number' => 'K-100010',
                'supplier_number' => 'L-70010',
            ],
        ],
        [
            'row' => 3,
            'display_name' => 'Bruno Partner?',
            'staff_suspect' => true,
            'create_calendar' => true,
            'payload' => [
                'display_name' => 'Bruno Partner?',
                'contact_role' => 'dg_eigenmitarbeiter',
                'customer_number' => 'K-100020',
                'supplier_number' => 'L-70020',
            ],
        ],
        [
            'row' => 4,
            'display_name' => 'Clara Kunde',
            'staff_suspect' => false,
            'create_calendar' => false,
            'payload' => [
                'display_name' => 'Clara Kunde',
                'contact_role' => 'dg_kunde',
                'customer_number' => 'K-100030',
                'supplier_number' => 'L-70030',
            ],
        ],
        [
            'row' => 5,
            'display_name' => 'Doris Skip',
            'staff_suspect' => true,
            'skipped' => true,
            'create_calendar' => true,
            'payload' => [
                'contact_role' => 'dg_eigenmitarbeiter',
                'customer_number' => 'K-100040',
                'supplier_number' => 'L-70040',
            ],
        ],
    ],
];

$rows = ContactImportSonstigesNumbers::staffSuspectReviewRows($staging);
assertCi5(count($rows) === 2, 'zwei offene Mitarbeiter-Verdachte (Skip/Nicht-Verdacht raus)');
assertCi5((int) $rows[0]['row'] === 2 && (int) $rows[1]['row'] === 3, 'Zeilen 2 und 3');
assertCi5($rows[0]['create_calendar_requested'] === true, 'Kalender geplant aus Staging/Proposal');
assertCi5($rows[0]['role_hint'] === 'Mitarbeiter', 'Hinweis Mitarbeiter');

$after = ContactImportSonstigesNumbers::applyStaffDecisions(
    $staging,
    [
        '2' => ['decision' => 'employee'],
        '3' => ['decision' => 'partner'],
    ],
    $nextC,
    $nextS,
    $customerDoc,
    $supplierDoc
);
assertCi5($after['decided'] === 2, 'zwei Entscheidungen');
assertCi5($after['pending'] === 0, 'keine offenen Verdachte');
assertCi5($after['as_employee'] === 1, 'einer als Mitarbeiter');
assertCi5($after['as_partner'] === 1, 'einer als Geschäftspartner');

$p2 = null;
$p3 = null;
foreach ($after['staging']['proposals'] as $p) {
    if ((int) ($p['row'] ?? 0) === 2) {
        $p2 = $p;
    }
    if ((int) ($p['row'] ?? 0) === 3) {
        $p3 = $p;
    }
}
assertCi5(($p2['staff_decision'] ?? '') === 'employee', 'Zeile 2 Entscheidung Mitarbeiter');
assertCi5(($p2['payload']['contact_role'] ?? '') === 'dg_eigenmitarbeiter', 'Zeile 2 Rolle MA');
assertCi5(!empty($p2['create_calendar']), 'CI5b: Kalender bei MA + Haken');

assertCi5(($p3['staff_decision'] ?? '') === 'partner', 'Zeile 3 Entscheidung Partner');
assertCi5(($p3['payload']['contact_role'] ?? '') === 'dg_kunde', 'Zeile 3 Rolle Kunde');
assertCi5(empty($p3['create_calendar']), 'CI5b: kein Kalender bei Geschäftspartner');
assertCi5(trim((string) ($p3['payload']['customer_number'] ?? '')) !== '', 'Partner behält/hat KdNr');
assertCi5(trim((string) ($p3['payload']['supplier_number'] ?? '')) !== '', 'Partner behält/hat LiefNr');

// Ohne Import-Haken: auch bestätigter MA ohne Kalender
$noCalStaging = $staging;
$noCalStaging['create_calendar_requested'] = false;
foreach ($noCalStaging['proposals'] as $i => $p) {
    $p['create_calendar'] = false;
    $p['staff_decision'] = null;
    unset($p['staff_decision']);
    $noCalStaging['proposals'][$i] = $p;
}
$afterNoCal = ContactImportSonstigesNumbers::applyStaffDecisions(
    $noCalStaging,
    ['2' => ['decision' => 'employee']],
    $nextC,
    $nextS,
    $customerDoc,
    $supplierDoc
);
$p2b = null;
foreach ($afterNoCal['staging']['proposals'] as $p) {
    if ((int) ($p['row'] ?? 0) === 2) {
        $p2b = $p;
        break;
    }
}
assertCi5(($p2b['staff_decision'] ?? '') === 'employee', 'MA ohne Haken bestätigt');
assertCi5(empty($p2b['create_calendar']), 'CI5b: kein Kalender ohne Import-Haken');

$partial = (string) file_get_contents(DG_ROOT . '/views/partials/contact-import-sonstiges-staff.php');
assertCi5(str_contains($partial, 'Mitarbeiter prüfen'), 'UI-Titel');
assertCi5(str_contains($partial, 'Geschäftspartner'), 'Option Geschäftspartner');
assertCi5(str_contains($partial, 'Kalender geplant'), 'Spalte Kalender');
assertCi5(str_contains($partial, 'dg-form-actions'), 'Submit in form-actions');
assertCi5(str_contains($partial, 'contact_import_sonstiges_staff_resolve'), 'POST-Action');
assertCi5(!str_contains($partial, 'CI5'), 'kein Plan-Code in UI');

$kontakte = (string) file_get_contents(DG_ROOT . '/views/modules/kontakte.php');
assertCi5(str_contains($kontakte, 'contact-import-sonstiges-staff'), 'kontakte bindet Staff-Partial');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertCi5(str_contains($index, 'contact_import_sonstiges_staff_resolve'), 'index POST Staff');
assertCi5(str_contains($index, 'staffSuspectReviewRows'), 'index lädt Staff-Verdachte');

$crm = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactFileImportService.php');
assertCi5(str_contains($crm, 'create_calendar_requested'), 'CRM speichert Kalender-Haken im Staging');
assertCi5(str_contains($crm, 'staffSuspectReviewRows'), 'CRM zählt Mitarbeiter-Verdacht');

$importer = (string) file_get_contents(DG_ROOT . '/src/Install/InstallContactImporter.php');
assertCi5(str_contains($importer, 'forcedStaff'), 'Importer: erzwungener MA-Default → Verdacht');

echo "CI5 Selftest bestanden.\n";
exit(0);
