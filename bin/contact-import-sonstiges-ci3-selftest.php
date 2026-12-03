<?php
declare(strict_types=1);

/**
 * CI3: Remap-Review-Liste (Gruppierung + Übernehmen, ohne Live-DB).
 *
 * Usage: php bin/contact-import-sonstiges-ci3-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCi3(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$staging = [
    'created_at' => '2026-12-01T00:00:00+00:00',
    'proposals' => [
        [
            'row' => 2,
            'display_name' => 'Firma Alpha',
            'payload' => [
                'display_name' => 'Firma Alpha',
                'customer_number' => 'K-100200',
                'supplier_number' => 'L-70000',
                'contact_note' => 'Import Alt-KdNr: 112233',
            ],
            'remaps' => [
                ['kind' => 'customer', 'alt' => '112233', 'neu' => 'K-100200'],
            ],
        ],
        [
            'row' => 3,
            'display_name' => 'Firma Beta',
            'payload' => [
                'display_name' => 'Firma Beta',
                'customer_number' => 'K-100201',
                'supplier_number' => 'L-70001',
            ],
            'remaps' => [
                ['kind' => 'customer', 'alt' => '999', 'neu' => 'K-100201'],
                ['kind' => 'supplier', 'alt' => '888', 'neu' => 'L-70001'],
            ],
        ],
    ],
    'remaps' => [
        [
            'kind' => 'customer',
            'alt' => '112233',
            'neu' => 'K-100200',
            'row' => 2,
            'display_name' => 'Firma Alpha',
        ],
        [
            'kind' => 'customer',
            'alt' => '999',
            'neu' => 'K-100201',
            'row' => 3,
            'display_name' => 'Firma Beta',
        ],
        [
            'kind' => 'supplier',
            'alt' => '888',
            'neu' => 'L-70001',
            'row' => 3,
            'display_name' => 'Firma Beta',
        ],
    ],
];

$rows = ContactImportSonstigesNumbers::remapReviewRows($staging);
assertCi3(count($rows) === 2, 'zwei Review-Zeilen (gruppiert)');
assertCi3((int) $rows[0]['row'] === 2, 'erste Zeile = 2');
assertCi3($rows[0]['customer']['alt'] === '112233', 'Alt-KdNr Zeile 2');
assertCi3($rows[0]['supplier'] === null, 'keine LiefNr-Remap Zeile 2');
assertCi3($rows[1]['customer'] !== null && $rows[1]['supplier'] !== null, 'Zeile 3 beide Remaps');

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
$findNone = static fn (): ?array => null;

$onlyRow3 = ContactImportSonstigesNumbers::applyRemapAccept(
    $staging,
    [
        '3' => [
            'accept' => '1',
            'customer_neu' => 'K-100299',
            'supplier_neu' => 'L-70099',
        ],
    ],
    $customerDoc,
    $supplierDoc,
    $findNone,
    $findNone
);
assertCi3(($onlyRow3['errors'] ?? []) === [], 'Remap Zeile 3 ohne Validierungsfehler');
assertCi3($onlyRow3['accepted'] === 2, 'zwei Remaps in Zeile 3 übernommen');
assertCi3($onlyRow3['pending'] === 1, 'Zeile 2 bleibt offen');

$pendingAfter = ContactImportSonstigesNumbers::remapReviewRows($onlyRow3['staging']);
assertCi3(count($pendingAfter) === 1 && (int) $pendingAfter[0]['row'] === 2, 'nur Zeile 2 noch offen');

$proposal3 = null;
foreach ($onlyRow3['staging']['proposals'] as $p) {
    if ((int) ($p['row'] ?? 0) === 3) {
        $proposal3 = $p;
        break;
    }
}
assertCi3(is_array($proposal3), 'Proposal Zeile 3 vorhanden');
assertCi3(
    ($proposal3['payload']['customer_number'] ?? '') === 'K-100299'
    && ($proposal3['payload']['supplier_number'] ?? '') === 'L-70099',
    'Neu-Nummern in Proposal geschrieben'
);

$rejectAlt = ContactImportSonstigesNumbers::applyRemapAccept(
    $onlyRow3['staging'],
    [
        '2' => ['accept' => '1', 'customer_neu' => '112233'],
    ],
    $customerDoc,
    $supplierDoc,
    $findNone,
    $findNone
);
assertCi3(($rejectAlt['errors'] ?? []) !== [], 'Altnummer als Neu-KdNr abgelehnt');
assertCi3($rejectAlt['accepted'] === 0, 'ungültiges Remap nicht übernommen');

$all = ContactImportSonstigesNumbers::applyRemapAccept(
    $onlyRow3['staging'],
    [
        '2' => ['accept' => '1', 'customer_neu' => 'K-100200'],
    ],
    $customerDoc,
    $supplierDoc,
    $findNone,
    $findNone
);
assertCi3(($all['errors'] ?? []) === [], 'Remap Zeile 2 ohne Fehler');
assertCi3($all['accepted'] === 1 && $all['pending'] === 0, 'alles übernommen');
assertCi3(ContactImportSonstigesNumbers::remapReviewRows($all['staging']) === [], 'keine offenen Remaps');

$partial = (string) file_get_contents(DG_ROOT . '/views/partials/contact-import-sonstiges-remap.php');
assertCi3(str_contains($partial, 'Nummern anpassen'), 'UI-Titel ohne Plan-Code');
assertCi3(str_contains($partial, 'Alt-KdNr'), 'Spalte Alt-KdNr');
assertCi3(str_contains($partial, 'Neu-KdNr'), 'Spalte Neu-KdNr');
assertCi3(str_contains($partial, 'Übernehmen'), 'Spalte Übernehmen');
assertCi3(str_contains($partial, 'dg-table'), 'Katalog-Tabelle');
assertCi3(str_contains($partial, 'dg-form-actions'), 'Submit in form-actions');
assertCi3(str_contains($partial, 'contact_import_sonstiges_remap_accept'), 'POST-Action Remap');
assertCi3(!str_contains($partial, 'CI3'), 'kein Plan-Code in UI');

$kontakte = (string) file_get_contents(DG_ROOT . '/views/modules/kontakte.php');
assertCi3(str_contains($kontakte, 'contact-import-sonstiges-remap'), 'kontakte bindet Partial');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertCi3(str_contains($index, 'contact_import_sonstiges_remap_accept'), 'index POST Remap');
assertCi3(str_contains($index, 'contact_import_sonstiges_discard'), 'index POST Verwerfen');
assertCi3(str_contains($index, 'remapReviewRows'), 'index lädt Review-Zeilen');

echo "CI3 Selftest bestanden.\n";
exit(0);
