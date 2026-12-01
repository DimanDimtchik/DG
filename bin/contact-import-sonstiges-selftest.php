<?php
declare(strict_types=1);

/**
 * CI6: Aggregat-Nachweis Kontakt-Import „Sonstiges“ (ohne Live-DB).
 * Fixture + Happy-Path + Review-Kette CI2–CI5 + UI-Guards.
 *
 * Usage: php bin/contact-import-sonstiges-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCi6(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

function runSubSelftest(string $relative): void
{
    $path = DG_ROOT . '/' . $relative;
    assertCi6(is_file($path), 'Selftest existiert: ' . $relative);
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($path);
    $output = [];
    $code = 0;
    exec($cmd . ' 2>&1', $output, $code);
    assertCi6($code === 0, $relative . ' exit 0');
    echo '--- ' . $relative . " ---\n";
    echo implode("\n", $output) . "\n";
}

// --- CI6a: Fixture ---
$fixture = DG_ROOT . '/docs/testdata/import-fixtures/kontakte/kontakte-sonstiges.csv';
assertCi6(is_file($fixture), 'Fixture kontakte-sonstiges.csv vorhanden');
$csv = (string) file_get_contents($fixture);
assertCi6(str_contains($csv, 'Kundennummer'), 'Spalte Kundennummer');
assertCi6(str_contains($csv, 'Lieferantennummer'), 'Spalte Lieferantennummer');
assertCi6(str_contains($csv, 'K-100501') && str_contains($csv, 'L-70501'), 'Zeile beide Nummern');
assertCi6(str_contains($csv, '112233') && str_contains($csv, '998877'), 'Zeile Format-fremd');
assertCi6(str_contains($csv, 'kurt.konflikt@'), 'Zeile Konflikt (gleiche KdNr wie Vera)');
assertCi6(str_contains($csv, 'mitarbeiter'), 'Zeile Mitarbeiter-Rolle');
assertCi6(substr_count($csv, "\n") >= 5, 'mindestens 5 Datenzeilen inkl. Header-Umbruch');
$lines = preg_split("/\r\n|\n|\r/", trim($csv)) ?: [];
assertCi6(count($lines) === 6, 'Header + 5 Datenzeilen');

// --- Unter-Selftests CI2–CI5 ---
runSubSelftest('bin/contact-import-sonstiges-ci2-selftest.php');
runSubSelftest('bin/contact-import-sonstiges-ci3-selftest.php');
runSubSelftest('bin/contact-import-sonstiges-ci4-selftest.php');
runSubSelftest('bin/contact-import-sonstiges-ci5-selftest.php');

// --- End-to-End Staging (ohne DB): Remap → Konflikt → MA ---
$customerDoc = [
    'prefix' => 'K-',
    'number_pattern' => '{NR}',
    'suffix' => '',
    'counter' => '100600',
    'number_display' => 'decimal',
    'number_pad' => 0,
    'country_code' => 'DE',
];
$supplierDoc = [
    'prefix' => 'L-',
    'number_pattern' => '{NR}',
    'suffix' => '',
    'counter' => '70600',
    'number_display' => 'decimal',
    'number_pad' => 0,
    'country_code' => 'DE',
];
$custSeq = 100600;
$suppSeq = 70600;
$nextC = static function () use (&$custSeq): string {
    return 'K-' . $custSeq++;
};
$nextS = static function () use (&$suppSeq): string {
    return 'L-' . $suppSeq++;
};

$vera = ContactImportSonstigesNumbers::resolveBoth('K-100501', 'L-70501', $customerDoc, $supplierDoc, $nextC, $nextS);
$otto = ContactImportSonstigesNumbers::resolveBoth('112233', '998877', $customerDoc, $supplierDoc, $nextC, $nextS);
$paula = ContactImportSonstigesNumbers::resolveBoth('', '', $customerDoc, $supplierDoc, $nextC, $nextS);
$kurt = ContactImportSonstigesNumbers::resolveBoth('K-100501', 'L-70599', $customerDoc, $supplierDoc, $nextC, $nextS);
$mara = ContactImportSonstigesNumbers::resolveBoth('', '', $customerDoc, $supplierDoc, $nextC, $nextS);

assertCi6($vera['remaps'] === [], 'Vera: kein Remap (Format passt)');
assertCi6(count($otto['remaps']) === 2, 'Otto: Remap KdNr + LiefNr');
assertCi6($paula['customer_number'] !== '' && $paula['supplier_number'] !== '', 'Paula: beide Nummern aus Kreis');
assertCi6($kurt['customer_number'] === 'K-100501', 'Kurt: gleiche KdNr wie Vera (Konflikt-Kandidat)');

$staging = [
    'created_at' => date('c'),
    'source' => 'other',
    'create_calendar_requested' => true,
    'remaps' => [],
    'proposals' => [
        [
            'row' => 2,
            'display_name' => 'Vera BeideNr',
            'staff_suspect' => false,
            'create_calendar' => false,
            'existing_id' => null,
            'payload' => [
                'login' => 'vera.beide',
                'display_name' => 'Vera BeideNr',
                'contact_role' => 'dg_kunde',
                'customer_number' => $vera['customer_number'],
                'supplier_number' => $vera['supplier_number'],
            ],
            'remaps' => $vera['remaps'],
        ],
        [
            'row' => 3,
            'display_name' => 'Otto FremdFormat',
            'staff_suspect' => false,
            'create_calendar' => false,
            'existing_id' => null,
            'payload' => [
                'login' => 'otto.fremd',
                'display_name' => 'Otto FremdFormat',
                'contact_role' => 'dg_kunde',
                'customer_number' => $otto['customer_number'],
                'supplier_number' => $otto['supplier_number'],
                'contact_note' => $otto['note_append'],
            ],
            'remaps' => $otto['remaps'],
        ],
        [
            'row' => 4,
            'display_name' => 'Paula FehltNr',
            'staff_suspect' => false,
            'create_calendar' => false,
            'existing_id' => null,
            'payload' => [
                'login' => 'paula.fehlt',
                'display_name' => 'Paula FehltNr',
                'contact_role' => 'dg_kunde',
                'customer_number' => $paula['customer_number'],
                'supplier_number' => $paula['supplier_number'],
            ],
            'remaps' => $paula['remaps'],
        ],
        [
            'row' => 5,
            'display_name' => 'Kurt Konflikt',
            'staff_suspect' => false,
            'create_calendar' => false,
            'existing_id' => null,
            'payload' => [
                'login' => 'kurt.konflikt',
                'display_name' => 'Kurt Konflikt',
                'contact_role' => 'dg_kunde',
                'customer_number' => $kurt['customer_number'],
                'supplier_number' => $kurt['supplier_number'],
            ],
            'remaps' => $kurt['remaps'],
        ],
        [
            'row' => 6,
            'display_name' => 'Mara Mitarbeiter',
            'staff_suspect' => true,
            'create_calendar' => true,
            'existing_id' => null,
            'payload' => [
                'login' => 'mara.ma',
                'display_name' => 'Mara Mitarbeiter',
                'contact_role' => 'dg_eigenmitarbeiter',
                'customer_number' => $mara['customer_number'],
                'supplier_number' => $mara['supplier_number'],
            ],
            'remaps' => $mara['remaps'],
        ],
    ],
];
foreach ($staging['proposals'] as $proposal) {
    foreach ($proposal['remaps'] ?? [] as $remap) {
        if (is_array($remap)) {
            $staging['remaps'][] = array_merge($remap, [
                'row' => (int) $proposal['row'],
                'display_name' => (string) $proposal['display_name'],
            ]);
        }
    }
}

$remapRows = ContactImportSonstigesNumbers::remapReviewRows($staging);
assertCi6(count($remapRows) === 1, 'CI3: eine Remap-Zeile (Otto)');
assertCi6((int) $remapRows[0]['row'] === 3, 'Remap betrifft Otto Zeile 3');

$accept = ContactImportSonstigesNumbers::applyRemapAccept(
    $staging,
    [
        '3' => [
            'accept' => '1',
            'customer_neu' => $otto['customer_number'],
            'supplier_neu' => $otto['supplier_number'],
        ],
    ],
    $customerDoc,
    $supplierDoc,
    static fn (): ?array => null,
    static fn (): ?array => null
);
$staging = $accept['staging'];
assertCi6(($accept['errors'] ?? []) === [], 'CI3: Remap ohne Validierungsfehler');
assertCi6($accept['pending'] === 0, 'CI3: Remaps übernommen');

$dbOwners = [
    'customer' => [],
    'supplier' => [],
];
$findCustomer = static function (string $n) use (&$dbOwners): ?array {
    return $dbOwners['customer'][$n] ?? null;
};
$findSupplier = static function (string $n) use (&$dbOwners): ?array {
    return $dbOwners['supplier'][$n] ?? null;
};
$staging = ContactImportSonstigesNumbers::attachConflicts($staging, $findCustomer, $findSupplier);
$conflicts = ContactImportSonstigesNumbers::conflictReviewRows($staging);
$conflictKeys = array_map(static fn (array $c): string => (string) $c['key'], $conflicts);
assertCi6(in_array('5:customer', $conflictKeys, true), 'CI4: Kurt vs Vera KdNr (Datei-Duplikat)');

// Korrigieren auf freie Nummer im Instanz-Kreis (Default {NR}, ohne K-/L-Präfix).
$afterConflict = ContactImportSonstigesNumbers::applyConflictActions(
    $staging,
    ['5' => ['customer' => ['action' => 'correct', 'number' => '100601']]],
    $nextC,
    $nextS,
    $findCustomer,
    $findSupplier
);
$staging = $afterConflict['staging'];
assertCi6(($afterConflict['errors'] ?? []) === [], 'CI4: Korrektur ohne Validierungsfehler');
assertCi6($afterConflict['pending'] === 0, 'CI4: Konflikt gelöst');

$staffRows = ContactImportSonstigesNumbers::staffSuspectReviewRows($staging);
assertCi6(count($staffRows) === 1, 'CI5: ein Mitarbeiter-Verdacht (Mara)');
assertCi6((int) $staffRows[0]['row'] === 6, 'Verdacht Zeile 6');

$afterStaff = ContactImportSonstigesNumbers::applyStaffDecisions(
    $staging,
    ['6' => ['decision' => 'employee']],
    $nextC,
    $nextS,
    $customerDoc,
    $supplierDoc
);
$staging = $afterStaff['staging'];
assertCi6($afterStaff['pending'] === 0, 'CI5: MA-Entscheidung erledigt');
assertCi6($afterStaff['as_employee'] === 1, 'Mara als Mitarbeiter');

$maraProposal = null;
foreach ($staging['proposals'] as $p) {
    if ((int) ($p['row'] ?? 0) === 6) {
        $maraProposal = $p;
        break;
    }
}
assertCi6(!empty($maraProposal['create_calendar']), 'CI5b: Kalender bei MA + Haken');
assertCi6(count(ContactImportSonstigesNumbers::remapReviewRows($staging)) === 0, 'keine offenen Remaps');
assertCi6(count(ContactImportSonstigesNumbers::conflictReviewRows($staging)) === 0, 'keine offenen Konflikte');
assertCi6(count(ContactImportSonstigesNumbers::staffSuspectReviewRows($staging)) === 0, 'keine offenen MA-Verdachte');

// Happy-Path ohne Konflikt/Remap/MA → „ein Schritt“ (Staging bereit, keine Review-Listen)
$happy = ContactImportSonstigesNumbers::resolveBoth('K-100701', 'L-70701', $customerDoc, $supplierDoc, $nextC, $nextS);
$happyStaging = [
    'created_at' => date('c'),
    'source' => 'other',
    'create_calendar_requested' => false,
    'remaps' => [],
    'proposals' => [
        [
            'row' => 2,
            'display_name' => 'Happy Partner',
            'staff_suspect' => false,
            'create_calendar' => false,
            'existing_id' => null,
            'payload' => [
                'login' => 'happy.partner',
                'contact_role' => 'dg_kunde',
                'customer_number' => $happy['customer_number'],
                'supplier_number' => $happy['supplier_number'],
            ],
            'remaps' => [],
        ],
    ],
];
$happyStaging = ContactImportSonstigesNumbers::attachConflicts($happyStaging, $findCustomer, $findSupplier);
assertCi6(ContactImportSonstigesNumbers::remapReviewRows($happyStaging) === [], 'Happy-Path: keine Remap-Liste');
assertCi6(ContactImportSonstigesNumbers::conflictReviewRows($happyStaging) === [], 'Happy-Path: keine Konflikt-Liste');
assertCi6(ContactImportSonstigesNumbers::staffSuspectReviewRows($happyStaging) === [], 'Happy-Path: keine MA-Liste');
assertCi6(count($happyStaging['proposals']) === 1, 'Happy-Path: ein Kontakt-Vorschlag (kein Doppel Kunde/Lieferant)');

// UI / Wiring
$partials = [
    'views/partials/contact-import-sonstiges-remap.php',
    'views/partials/contact-import-sonstiges-conflict.php',
    'views/partials/contact-import-sonstiges-skipped.php',
    'views/partials/contact-import-sonstiges-staff.php',
    'views/partials/contact-import-sonstiges-commit.php',
];
foreach ($partials as $rel) {
    $body = (string) file_get_contents(DG_ROOT . '/' . $rel);
    assertCi6($body !== '', $rel . ' lesbar');
    assertCi6(!preg_match('/\bCI[0-9]\b/', $body), $rel . ': kein Plan-Code');
    assertCi6(str_contains($body, 'dg-form-actions'), $rel . ': form-actions');
}

$kontakte = (string) file_get_contents(DG_ROOT . '/views/modules/kontakte.php');
assertCi6(str_contains($kontakte, 'value="sonstiges"'), 'UI-Option Sonstiges');
assertCi6(str_contains($kontakte, 'contact-import-sonstiges-remap'), 'Remap-Partial gebunden');
assertCi6(str_contains($kontakte, 'contact-import-sonstiges-conflict'), 'Konflikt-Partial gebunden');
assertCi6(str_contains($kontakte, 'contact-import-sonstiges-staff'), 'Staff-Partial gebunden');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertCi6(str_contains($index, 'contact_import_sonstiges_remap_accept'), 'POST Remap');
assertCi6(str_contains($index, 'contact_import_sonstiges_conflict_resolve'), 'POST Konflikt');
assertCi6(str_contains($index, 'contact_import_sonstiges_staff_resolve'), 'POST Staff');
assertCi6(str_contains($index, 'contact_import_sonstiges_discard'), 'POST Verwerfen');
assertCi6(str_contains($index, 'contact_import_sonstiges_commit'), 'POST Commit CI8');
assertCi6(ContactImportSonstigesNumbers::isReadyToCommit($staging), 'nach Reviews speicherbereit');
assertCi6(ContactImportSonstigesNumbers::isReadyToCommit($happyStaging), 'Happy-Path speicherbereit');

$readme = (string) file_get_contents(DG_ROOT . '/docs/testdata/import-fixtures/README.md');
assertCi6(str_contains($readme, 'kontakte-sonstiges.csv'), 'README nennt Sonstiges-Fixture');

echo "CI6 Selftest bestanden.\n";
exit(0);
