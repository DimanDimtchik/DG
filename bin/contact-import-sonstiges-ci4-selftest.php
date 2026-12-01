<?php
declare(strict_types=1);

/**
 * CI4: Nummernkonflikt-Erkennung + Aktionen (ohne Live-DB).
 *
 * Usage: php bin/contact-import-sonstiges-ci4-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCi4(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$dbOwners = [
    'customer' => [
        'K-100200' => ['id' => 15, 'label' => 'Bestehend Alpha (#15)'],
    ],
    'supplier' => [
        'L-70000' => ['id' => 22, 'label' => 'Bestehend Beta (#22)'],
    ],
];

$findCustomer = static function (string $n) use ($dbOwners): ?array {
    return $dbOwners['customer'][$n] ?? null;
};
$findSupplier = static function (string $n) use ($dbOwners): ?array {
    return $dbOwners['supplier'][$n] ?? null;
};

$proposals = [
    [
        'row' => 2,
        'display_name' => 'Neu Alpha',
        'existing_id' => null,
        'payload' => [
            'customer_number' => 'K-100200',
            'supplier_number' => 'L-70010',
        ],
    ],
    [
        'row' => 3,
        'display_name' => 'Neu Beta',
        'existing_id' => null,
        'payload' => [
            'customer_number' => 'K-100250',
            'supplier_number' => 'L-70000',
        ],
    ],
    [
        'row' => 4,
        'display_name' => 'Duplikat in Datei',
        'existing_id' => null,
        'payload' => [
            'customer_number' => 'K-100250',
            'supplier_number' => 'L-70020',
        ],
    ],
    [
        'row' => 5,
        'display_name' => 'Update eigener Kontakt',
        'existing_id' => 15,
        'payload' => [
            'customer_number' => 'K-100200',
            'supplier_number' => 'L-70030',
        ],
    ],
];

$conflicts = ContactImportSonstigesNumbers::buildConflicts($proposals, $findCustomer, $findSupplier);
$keys = array_map(static fn (array $c): string => (string) $c['key'], $conflicts);
sort($keys);
assertCi4(in_array('2:customer', $keys, true), 'Konflikt Zeile 2 KdNr vs DB');
assertCi4(in_array('3:supplier', $keys, true), 'Konflikt Zeile 3 LiefNr vs DB');
assertCi4(in_array('4:customer', $keys, true), 'Konflikt Zeile 4 KdNr vs Import-Zeile 3');
assertCi4(!in_array('5:customer', $keys, true), 'Update eigener Kontakt = kein Konflikt');
assertCi4(count($conflicts) === 3, 'genau drei Konflikte');

$staging = [
    'proposals' => $proposals,
    'remaps' => [],
    'conflicts' => $conflicts,
];

$review = ContactImportSonstigesNumbers::conflictReviewRows($staging, $findCustomer, $findSupplier);
assertCi4(count($review) === 3, 'Review-Zeilen = Konflikte');
$seenSuggestions = [];
foreach ($review as $row) {
    $kind = (string) ($row['kind'] ?? 'customer');
    $conflictNr = (string) ($row['number'] ?? '');
    $suggested = (string) ($row['suggested_number'] ?? '');
    $uniq = $kind . ':' . $suggested;
    assertCi4($suggested !== '', 'Vorschlag gesetzt für ' . ($row['key'] ?? ''));
    assertCi4($suggested !== $conflictNr, 'Vorschlag ≠ Konfliktnummer (' . $conflictNr . ')');
    assertCi4(!isset($seenSuggestions[$uniq]), 'Vorschläge je Art eindeutig: ' . $uniq);
    $seenSuggestions[$uniq] = true;
}

$custSeq = 100300;
$suppSeq = 70100;
$nextC = static function () use (&$custSeq): string {
    return 'K-' . $custSeq++;
};
$nextS = static function () use (&$suppSeq): string {
    return 'L-' . $suppSeq++;
};

// Korrektur-Nummern im Format des Instanz-Defaults ({NR}, DATEV-Start) — nicht K-/L-Präfix.
$afterCorrect = ContactImportSonstigesNumbers::applyConflictActions(
    $staging,
    [
        '2' => ['customer' => ['action' => 'correct', 'number' => '100301']],
    ],
    $nextC,
    $nextS,
    $findCustomer,
    $findSupplier
);
assertCi4(($afterCorrect['errors'] ?? []) === [], 'Korrektur ohne Validierungsfehler');
assertCi4($afterCorrect['pending'] === 2, 'nach Korrigieren Zeile 2: zwei Konflikte offen');
$p2 = null;
foreach ($afterCorrect['staging']['proposals'] as $p) {
    if ((int) ($p['row'] ?? 0) === 2) {
        $p2 = $p;
        break;
    }
}
assertCi4(($p2['payload']['customer_number'] ?? '') === '100301', 'KdNr Zeile 2 korrigiert');

$afterCorrect2 = ContactImportSonstigesNumbers::applyConflictActions(
    $afterCorrect['staging'],
    [
        '3' => ['supplier' => ['action' => 'correct', 'number' => '70110']],
    ],
    $nextC,
    $nextS,
    $findCustomer,
    $findSupplier
);
assertCi4(($afterCorrect2['errors'] ?? []) === [], 'LiefNr-Korrektur ohne Fehler');
$p3 = null;
foreach ($afterCorrect2['staging']['proposals'] as $p) {
    if ((int) ($p['row'] ?? 0) === 3) {
        $p3 = $p;
        break;
    }
}
assertCi4(($p3['payload']['supplier_number'] ?? '') === '70110', 'LiefNr korrigiert');
assertCi4($afterCorrect2['pending'] === 1, 'noch Konflikt Zeile 4');

$rejectSame = ContactImportSonstigesNumbers::applyConflictActions(
    $afterCorrect2['staging'],
    [
        '4' => ['customer' => ['action' => 'correct', 'number' => 'K-100250']],
    ],
    $nextC,
    $nextS,
    $findCustomer,
    $findSupplier
);
assertCi4(($rejectSame['errors'] ?? []) !== [], 'Altnummer als Korrektur abgelehnt');
assertCi4($rejectSame['pending'] === 1, 'Konflikt Zeile 4 bleibt nach ungültiger Korrektur');

$badFormat = ContactImportSonstigesNumbers::numberValidationError(
    'XYZ',
    'customer',
    ['prefix' => 'K-', 'number_pattern' => '{NR}', 'suffix' => '', 'counter' => '1', 'number_display' => 'decimal', 'number_pad' => 0],
    null,
    $findCustomer
);
assertCi4($badFormat !== null && str_contains((string) $badFormat, 'Nummernkreis'), 'Format außerhalb Kreis');

$tooLong = ContactImportSonstigesNumbers::numberValidationError(
    str_repeat('1', 51),
    'customer',
    ['prefix' => '', 'number_pattern' => '{NR}', 'suffix' => '', 'counter' => '1', 'number_display' => 'decimal', 'number_pad' => 0],
    null,
    $findCustomer
);
assertCi4($tooLong !== null && str_contains((string) $tooLong, '50'), 'Länge > 50 abgelehnt');

$afterSkip = ContactImportSonstigesNumbers::applyConflictActions(
    $afterCorrect2['staging'],
    [
        '4' => ['customer' => ['action' => 'skip']],
    ],
    $nextC,
    $nextS,
    $findCustomer,
    $findSupplier
);
assertCi4($afterSkip['pending'] === 0, 'nach Nicht-Importieren keine Konflikte');
assertCi4($afterSkip['skipped_rows'] === 1, 'eine Zeile nicht importiert');
$p4 = null;
foreach ($afterSkip['staging']['proposals'] as $p) {
    if ((int) ($p['row'] ?? 0) === 4) {
        $p4 = $p;
        break;
    }
}
assertCi4(!empty($p4['skipped']), 'Proposal Zeile 4 als skipped');

$skippedList = ContactImportSonstigesNumbers::skippedReviewRows($afterSkip['staging']);
assertCi4(count($skippedList) === 1 && (int) $skippedList[0]['row'] === 4, 'Skipped-Liste Zeile 4');

$restored = ContactImportSonstigesNumbers::restoreSkippedRows($afterSkip['staging'], [4]);
assertCi4($restored['restored'] === 1, 'Zeile 4 wieder aufgenommen');
assertCi4(ContactImportSonstigesNumbers::skippedReviewRows($restored['staging']) === [], 'Skipped-Liste leer');
assertCi4(
    count(ContactImportSonstigesNumbers::conflictReviewRows($restored['staging'], $findCustomer, $findSupplier)) === 1,
    'Konflikt Zeile 4 wieder offen'
);

$bulkExpanded = ContactImportSonstigesNumbers::expandConflictBulkPost(
    [
        '2' => ['customer' => ['number' => '100301']],
        '3' => ['supplier' => ['number' => '70110']],
        '4' => ['customer' => ['number' => '100401']],
    ],
    'correct',
    [
        '2' => ['customer' => '1'],
        '4' => ['customer' => '1'],
    ]
);
assertCi4(isset($bulkExpanded['2']['customer']['action']) && $bulkExpanded['2']['customer']['action'] === 'correct', 'Bulk expand Aktion');
assertCi4(($bulkExpanded['2']['customer']['number'] ?? '') === '100301', 'Bulk expand Nummer');
assertCi4(isset($bulkExpanded['4']['customer']), 'Bulk expand markierte Zeile 4');
assertCi4(!isset($bulkExpanded['3']), 'Bulk expand lässt unmarkierte Zeile weg');

$bulkSkipOnly = ContactImportSonstigesNumbers::expandConflictBulkPost(
    ['4' => ['customer' => ['number' => '100401']]],
    'skip',
    ['4' => ['customer' => '1']]
);
$bulkApply = ContactImportSonstigesNumbers::applyConflictActions(
    $restored['staging'],
    $bulkSkipOnly,
    $nextC,
    $nextS,
    $findCustomer,
    $findSupplier
);
assertCi4($bulkApply['skipped_rows'] === 1 && $bulkApply['pending'] === 0, 'Bulk Nicht-Importieren nur markierte');

$partial = (string) file_get_contents(DG_ROOT . '/views/partials/contact-import-sonstiges-conflict.php');
assertCi4(str_contains($partial, 'Nummernkonflikt'), 'UI-Titel');
assertCi4(str_contains($partial, 'Korrigieren'), 'Aktion Korrigieren');
assertCi4(!str_contains($partial, 'Neu vergeben'), 'keine Aktion Neu vergeben');
assertCi4(str_contains($partial, 'Nicht importieren'), 'Aktion Nicht importieren');
assertCi4(!str_contains($partial, 'Überspringen'), 'kein Label Überspringen');
assertCi4(str_contains($partial, 'conflict_bulk_action'), 'Bulk-Aktion Feld');
assertCi4(str_contains($partial, 'conflict_sel['), 'Zeilen-Checkboxen');
assertCi4(str_contains($partial, 'data-conflict-select-all'), 'Alle-markieren Checkbox');
assertCi4(str_contains($partial, 'Auf markierte anwenden'), 'Bulk-Submit');
assertCi4(str_contains($partial, 'Belegt durch'), 'Spalte Belegt durch');
assertCi4(str_contains($partial, 'suggested_number'), 'UI nutzt Vorschlagsfeld');
assertCi4(str_contains($partial, 'freier Vorschlag'), 'UI-Hinweis freier Vorschlag');
assertCi4(str_contains($partial, 'dg-form-actions'), 'Submit in form-actions');
assertCi4(str_contains($partial, 'contact_import_sonstiges_conflict_resolve'), 'POST-Action');
assertCi4(!str_contains($partial, 'CI4'), 'kein Plan-Code in UI');

$skippedPartial = (string) file_get_contents(DG_ROOT . '/views/partials/contact-import-sonstiges-skipped.php');
assertCi4(str_contains($skippedPartial, 'Nicht importiert'), 'Skipped-UI-Titel');
assertCi4(str_contains($skippedPartial, 'Wieder aufnehmen'), 'Skipped-UI Wieder aufnehmen');
assertCi4(str_contains($skippedPartial, 'contact_import_sonstiges_skip_restore'), 'Skipped POST');
assertCi4(str_contains($skippedPartial, 'dg-form-actions'), 'Skipped form-actions');
assertCi4(!preg_match('/\bCI[0-9]\b/', $skippedPartial), 'Skipped ohne Plan-Code');

$kontakte = (string) file_get_contents(DG_ROOT . '/views/modules/kontakte.php');
assertCi4(str_contains($kontakte, 'contact-import-sonstiges-conflict'), 'kontakte bindet Conflict-Partial');
assertCi4(str_contains($kontakte, 'contact-import-sonstiges-skipped'), 'kontakte bindet Skipped-Partial');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertCi4(str_contains($index, 'contact_import_sonstiges_conflict_resolve'), 'index POST Konflikt');
assertCi4(str_contains($index, 'conflict_bulk_action'), 'index liest Bulk-Aktion');
assertCi4(str_contains($index, 'conflict_sel'), 'index liest Markierung');
assertCi4(str_contains($index, 'contact_import_sonstiges_skip_restore'), 'index POST Skip-Restore');
assertCi4(str_contains($index, 'conflictReviewRows'), 'index lädt Konflikte');
assertCi4(str_contains($index, 'skippedReviewRows'), 'index lädt Skipped');

$crm = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactFileImportService.php');
assertCi4(str_contains($crm, 'attachConflicts'), 'CRM hängt Konflikte an Staging');

echo "CI4 Selftest bestanden.\n";
exit(0);
