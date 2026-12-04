<?php
declare(strict_types=1);

/**
 * CD2b: findSoftCandidates — Vorfilter + Cap; In-Memory-Pool (kein Full-Scan ohne Signal).
 *
 * Usage: php bin/contact-import-duplikat-cd2b-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCd2b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertCd2b(ContactDuplicateMatcher::CANDIDATE_CAP === 25, 'CANDIDATE_CAP = 25');
assertCd2b(ContactRepository::SOFT_DUPLICATE_CANDIDATE_CAP === 25, 'Repository Cap = 25');

$pool = [
    [
        'id' => 1,
        'vat_id' => 'DE 123 456 789',
        'tax_number' => '',
        'company' => 'Andere GmbH',
        'postal' => '10115',
        'city' => 'Berlin',
        'phone' => '0301111111',
    ],
    [
        'id' => 2,
        'vat_id' => 'DE999999999',
        'tax_number' => '127/219/40770',
        'company' => 'Steuer Partner',
        'postal' => '80331',
        'city' => 'Muenchen',
        'phone' => '0892222222',
    ],
    [
        'id' => 3,
        'vat_id' => '',
        'tax_number' => '',
        'company' => 'Acme Handel GmbH',
        'postal' => 'DE-97616',
        'city' => 'Bad Neustadt a.d.S.',
        'phone' => '+49 9771 555111',
        'street' => 'Bahnhofstr. 5',
    ],
    [
        'id' => 4,
        'vat_id' => '',
        'tax_number' => '',
        'company' => 'Beta Soft',
        'postal' => '97616',
        'city' => 'Bad Neustadt an der Saale',
        'phone' => '09771 999888',
    ],
    [
        'id' => 5,
        'vat_id' => '',
        'tax_number' => '',
        'company' => 'Unrelated',
        'postal' => '20095',
        'city' => 'Hamburg',
        'phone' => '04012345678',
    ],
];

// Kein Signal → leer (kein Scan)
$empty = ContactDuplicateMatcher::findSoftCandidates(['first_name' => 'Nur', 'last_name' => 'Name'], $pool);
assertCd2b($empty === [], 'ohne Filter-Signal → leere Liste');

$filtersVat = ContactDuplicateMatcher::softFiltersFromRow(['vat_id' => 'de.123.456.789']);
assertCd2b(($filtersVat['vat_id'] ?? '') === 'DE123456789', 'Filter USt normiert');

$byVat = ContactDuplicateMatcher::findSoftCandidates(['vat_id' => 'DE123456789'], $pool);
assertCd2b(count($byVat) === 1 && $byVat[0]['id'] === 1, 'Vorfilter USt → #1');

$byTax = ContactDuplicateMatcher::findSoftCandidates(['tax_number' => '127 219 40770'], $pool);
assertCd2b(count($byTax) === 1 && $byTax[0]['id'] === 2, 'Vorfilter Steuer → #2');

$byPlz = ContactDuplicateMatcher::findSoftCandidates([
    'postal' => '97616',
    'city' => 'Bad Neustadt',
], $pool);
$plzIds = array_map(static fn (array $c): int => $c['id'], $byPlz);
sort($plzIds);
assertCd2b($plzIds === [3, 4], 'Vorfilter PLZ → #3+#4');

$byPhone = ContactDuplicateMatcher::findSoftCandidates(['phone' => '00499771555111'], $pool);
assertCd2b(count($byPhone) === 1 && $byPhone[0]['id'] === 3, 'Vorfilter Telefon-Suffix → #3');

$byCompany = ContactDuplicateMatcher::findSoftCandidates(['company' => 'Acme XYZ'], $pool);
assertCd2b(count($byCompany) === 1 && $byCompany[0]['id'] === 3, 'Vorfilter Firma-Präfix → #3');

// Cap
$fatPool = [];
for ($i = 1; $i <= 40; $i++) {
    $fatPool[] = [
        'id' => $i,
        'postal' => '97616',
        'company' => 'Firma ' . $i,
        'phone' => '',
        'vat_id' => '',
        'tax_number' => '',
    ];
}
$capped = ContactDuplicateMatcher::findSoftCandidates(['postal' => '97616'], $fatPool, 10);
assertCd2b(count($capped) === 10, 'Cap 10 greift');

$cappedDefault = ContactDuplicateMatcher::findSoftCandidates(['postal' => '97616'], $fatPool);
assertCd2b(count($cappedDefault) === ContactDuplicateMatcher::CANDIDATE_CAP, 'Default-Cap 25');

// Snapshot-Form für CD3a pickBest (buildSnapshot: postal_code; softFilters: auch postal)
$comboRow = [
    'company' => 'Acme GmbH',
    'phone' => '+49 9771 555111',
    'postal' => 'DE-97616',
    'postal_code' => 'DE-97616',
    'city' => 'Bad Neustadt a.d.S.',
    'street' => 'Bahnhofstr. 5',
];
$cands = ContactDuplicateMatcher::findSoftCandidates($comboRow, $pool);
assertCd2b($cands !== [], 'Combo liefert Kandidaten');
$best = ContactDuplicateMatcher::pickBestSoftMatch(
    ContactDuplicateMatcher::buildSnapshot($comboRow),
    $cands
);
assertCd2b($best !== null && $best['existing_id'] === 3, 'pickBest nach Vorfilter → #3');
assertCd2b(
    $best['tier'] === 'strong' || $best['score'] >= ContactDuplicateMatcher::THRESHOLD_MEDIUM,
    'Combo nach Vorfilter ≥ mittel (Firma+Telefon+PLZ/Ort/Straße)'
);
assertCd2b($best['score'] >= ContactDuplicateMatcher::THRESHOLD_STRONG, 'Combo → stark');

// Repository: ohne Signal / ohne DB → leer
$repoEmpty = ContactRepository::findSoftDuplicateCandidates([]);
assertCd2b($repoEmpty === [], 'Repository ohne Filter → []');

// Quell-Guards
$matcherSrc = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactDuplicateMatcher.php');
assertCd2b(str_contains($matcherSrc, 'function findSoftCandidates'), 'findSoftCandidates vorhanden');
assertCd2b(str_contains($matcherSrc, 'function softFiltersFromRow'), 'softFiltersFromRow vorhanden');

$repoSrc = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactRepository.php');
assertCd2b(str_contains($repoSrc, 'function findSoftDuplicateCandidates'), 'Repository-Methode vorhanden');
assertCd2b(str_contains($repoSrc, 'querySoftCandidatesByVat'), 'Query USt');
assertCd2b(str_contains($repoSrc, 'querySoftCandidatesByTax'), 'Query Steuer');
assertCd2b(str_contains($repoSrc, 'querySoftCandidatesByPostal'), 'Query PLZ');
assertCd2b(str_contains($repoSrc, 'querySoftCandidatesByPhoneSuffix'), 'Query Telefon');
assertCd2b(str_contains($repoSrc, 'querySoftCandidatesByCompanyPrefix'), 'Query Firma');
assertCd2b(str_contains($repoSrc, 'kein Full-Table-Scan') || str_contains($repoSrc, 'kein Full-Scan') || str_contains($repoSrc, 'Full-Table-Scan'), 'Full-Scan-Verbot dokumentiert');

$importerSrc = (string) file_get_contents(DG_ROOT . '/src/Install/InstallContactImporter.php');
assertCd2b(str_contains($importerSrc, 'findSoftCandidates'), 'Importer nutzt findSoftCandidates bei leerer Liste');

echo "CD2b Selftest OK\n";
exit(0);
