<?php
declare(strict_types=1);

/**
 * CV5: Identitäts-Abweichung Name/Steuernummer bei Update (ohne Live-DB).
 *
 * Usage: php bin/contact-import-validierung-cv5-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCv5(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertCv5(
    ContactImportSonstigesNumbers::normalizeTaxNumberForCompare('127/219/40770')
        === ContactImportSonstigesNumbers::normalizeTaxNumberForCompare('127 219 40770'),
    'Steuernummer-Normalisierung ignoriert Trenner'
);
assertCv5(
    ContactImportSonstigesNumbers::normalizeTaxNumberForCompare('127/219/40770')
        !== ContactImportSonstigesNumbers::normalizeTaxNumberForCompare('127/219/40771'),
    'andere Steuernummer bleibt unterschiedlich'
);

assertCv5(
    !ContactImportSonstigesNumbers::isStrongNameDeviation('Müller GmbH', 'Mueller GmbH'),
    'Umlaut-Variante kein starker Name-Abweich'
);
assertCv5(
    !ContactImportSonstigesNumbers::isStrongNameDeviation('Muster GmbH', 'Muster'),
    'Teilstring-Name kein starker Abweich'
);
assertCv5(
    ContactImportSonstigesNumbers::isStrongNameDeviation('Anna Beispiel', 'XYZ Holding AG'),
    'völlig anderer Name = stark abweichend'
);

$same = ContactImportSonstigesNumbers::detectIdentityMismatch(
    ['display_name' => 'Anna Beispiel', 'tax_number' => '127/219/40770'],
    ['display_name' => 'Anna Beispiel', 'tax_number' => '127 219 40770']
);
assertCv5($same === null, 'gleiche Identität → kein Verdacht');

$taxOnly = ContactImportSonstigesNumbers::detectIdentityMismatch(
    [
        'display_name' => 'Anna Beispiel',
        'first_name' => 'Anna',
        'last_name' => 'Beispiel',
        'company_name' => '',
        'tax_number' => '127/219/40770',
    ],
    [
        'display_name' => 'Anna Beispiel',
        'first_name' => 'Anna',
        'last_name' => 'Beispiel',
        'company_name' => '',
        'tax_number' => '133/444/55555',
    ]
);
assertCv5(is_array($taxOnly) && $taxOnly['reasons'] === ['tax_number'], 'nur Steuernummer-Abweichung');

$nameOnly = ContactImportSonstigesNumbers::detectIdentityMismatch(
    [
        'display_name' => 'Anna Beispiel',
        'tax_number' => '',
    ],
    [
        'display_name' => 'Ganz Andere Firma AG',
        'tax_number' => '',
    ]
);
assertCv5(is_array($nameOnly) && $nameOnly['reasons'] === ['name'], 'nur Name-Abweichung');

$emptyIncomingTax = ContactImportSonstigesNumbers::detectIdentityMismatch(
    ['display_name' => 'Anna', 'tax_number' => '127/219/40770'],
    ['display_name' => 'Anna', 'tax_number' => '']
);
assertCv5($emptyIncomingTax === null, 'leere Datei-Steuernummer kein Verdacht');

$staging = [
    'created_at' => date('c'),
    'import_mode' => 'kunde',
    'remaps' => [],
    'conflicts' => [],
    'proposals' => [
        [
            'row' => 2,
            'display_name' => 'Datei Name',
            'match_hint' => '#12, E-Mail',
            'existing_id' => 12,
            'identity_suspect' => true,
            'identity_reasons' => ['name', 'tax_number'],
            'identity_existing' => [
                'display_name' => 'Bestand Name',
                'first_name' => 'Bestand',
                'last_name' => 'Name',
                'company_name' => '',
                'tax_number' => '127/219/40770',
            ],
            'identity_incoming' => [
                'display_name' => 'Datei Name',
                'first_name' => 'Datei',
                'last_name' => 'Name',
                'company_name' => '',
                'tax_number' => '133/444/55555',
            ],
            'payload' => [
                'display_name' => 'Datei Name',
                'first_name' => 'Datei',
                'last_name' => 'Name',
                'company_name' => '',
                'tax_number' => '133/444/55555',
                'customer_number' => 'K-100010',
            ],
        ],
        [
            'row' => 3,
            'display_name' => 'Nur Steuer',
            'match_hint' => '#13, KdNr',
            'existing_id' => 13,
            'identity_suspect' => true,
            'identity_reasons' => ['tax_number'],
            'identity_existing' => [
                'display_name' => 'Nur Steuer',
                'first_name' => '',
                'last_name' => '',
                'company_name' => '',
                'tax_number' => '111/222/33333',
            ],
            'identity_incoming' => [
                'display_name' => 'Nur Steuer',
                'first_name' => '',
                'last_name' => '',
                'company_name' => '',
                'tax_number' => '999/888/77777',
            ],
            'payload' => [
                'display_name' => 'Nur Steuer',
                'tax_number' => '999/888/77777',
                'customer_number' => 'K-100020',
            ],
        ],
        [
            'row' => 4,
            'display_name' => 'Ohne Verdacht',
            'existing_id' => null,
            'identity_suspect' => false,
            'payload' => [
                'display_name' => 'Ohne Verdacht',
                'customer_number' => 'K-100030',
            ],
        ],
    ],
];

assertCv5(ContactImportSonstigesNumbers::hasOpenReviews($staging), 'Identität offen → hasOpenReviews');
$rows = ContactImportSonstigesNumbers::identityReviewRows($staging);
assertCv5(count($rows) === 2, 'zwei offene Identitätszeilen');
assertCv5((int) $rows[0]['row'] === 2 && in_array('name', $rows[0]['reasons'], true), 'Zeile 2 Name-Grund');

$result = ContactImportSonstigesNumbers::applyIdentityDecisions($staging, [
    2 => ['decision' => 'keep'],
    3 => ['decision' => 'accept'],
]);
assertCv5($result['decided'] === 2, 'beide Entscheidungen gezählt');
assertCv5($result['kept'] === 1 && $result['accepted'] === 1, 'keep + accept');
assertCv5($result['pending'] === 0, 'keine offenen Identitäten mehr');
assertCv5(
    (string) ($result['staging']['proposals'][0]['payload']['tax_number'] ?? '') === '127/219/40770',
    'keep stellt Bestand-Steuernummer wieder her'
);
assertCv5(
    (string) ($result['staging']['proposals'][0]['payload']['display_name'] ?? '') === 'Bestand Name',
    'keep stellt Bestand-Name wieder her'
);
assertCv5(
    (string) ($result['staging']['proposals'][1]['payload']['tax_number'] ?? '') === '999/888/77777',
    'accept behält Datei-Steuernummer'
);
assertCv5(!ContactImportSonstigesNumbers::hasOpenReviews($result['staging']), 'nach Entscheidung keine offenen Reviews');

$skipStaging = $staging;
$skipResult = ContactImportSonstigesNumbers::applyIdentityDecisions($skipStaging, [
    2 => ['decision' => 'skip'],
    3 => ['decision' => 'skip'],
]);
assertCv5($skipResult['skipped_rows'] === 2, 'skip markiert Zeilen');
assertCv5(!empty($skipResult['staging']['proposals'][0]['skipped']), 'Proposal 2 skipped');

$numbersSrc = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactImportSonstigesNumbers.php');
assertCv5(str_contains($numbersSrc, 'function detectIdentityMismatch'), 'detectIdentityMismatch vorhanden');
assertCv5(str_contains($numbersSrc, 'function identityReviewRows'), 'identityReviewRows vorhanden');
assertCv5(str_contains($numbersSrc, 'function resolveIdentityFromPost'), 'resolveIdentityFromPost vorhanden');
assertCv5(str_contains($numbersSrc, 'function hasOpenImportAttention'), 'hasOpenImportAttention vorhanden');
assertCv5(ContactImportSonstigesNumbers::hasOpenImportAttention() === false, 'ohne Staging keine Attention');

$importerSrc = (string) file_get_contents(DG_ROOT . '/src/Install/InstallContactImporter.php');
assertCv5(str_contains($importerSrc, 'identity_suspect'), 'Importer setzt identity_suspect');

$indexSrc = (string) file_get_contents(DG_ROOT . '/index.php');
assertCv5(str_contains($indexSrc, 'contact_import_sonstiges_identity_resolve'), 'POST-Handler Identität');
assertCv5(str_contains($indexSrc, "'contactImportSonstigesIdentities'"), 'Identitäten im Layout-compact');
assertCv5(str_contains($indexSrc, "'contactImportSonstigesRemaps'"), 'Remaps im Layout-compact (UI-Fix)');

$partial = DG_ROOT . '/views/partials/contact-import-sonstiges-identity.php';
assertCv5(is_file($partial), 'Identity-Partial vorhanden');

echo "\nAlle CV5-Selftests OK.\n";
