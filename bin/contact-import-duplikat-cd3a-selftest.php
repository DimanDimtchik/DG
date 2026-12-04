<?php
declare(strict_types=1);

/**
 * CD3a: findExistingContact hart; findSoftMatchHint nur wenn hart leer;
 * Ergebnis {existing_id, score, reasons, match_kind}. Keine View, kein Auto-Merge.
 *
 * Usage: php bin/contact-import-duplikat-cd3a-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCd3a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

function reasonCodesCd3a(array $result): array
{
    return array_map(static fn (array $r): string => (string) $r['code'], $result['reasons'] ?? []);
}

function cd3aFakeContact(
    int $id,
    string $email = '',
    string $login = '',
    string $customerNumber = '',
    string $supplierNumber = '',
    string $vatId = '',
    string $taxNumber = '',
    string $company = '',
    string $first = '',
    string $last = '',
    string $phone = '',
    string $postal = '',
    string $city = '',
    string $street = ''
): Contact {
    return new Contact(
        $id,
        $login,
        '',
        $first,
        $last,
        trim($first . ' ' . $last),
        $company,
        $email,
        '',
        $phone,
        '',
        $customerNumber,
        $supplierNumber,
        $taxNumber,
        $vatId,
        '',
        '',
        $street,
        $postal,
        $city,
        'DE',
        '',
        '',
        '',
        '',
        'DE',
        '',
        'dg_kunde',
        [],
        [],
        [],
        [],
        []
    );
}

// --- pickBestSoftMatch am Matcher ---
$incomingVat = ContactDuplicateMatcher::buildSnapshot(['vat_id' => 'DE123456789']);
$pick = ContactDuplicateMatcher::pickBestSoftMatch($incomingVat, [
    ['id' => 10, 'snapshot' => ContactDuplicateMatcher::buildSnapshot(['vat_id' => 'DE123456780'])],
    ['id' => 20, 'snapshot' => ContactDuplicateMatcher::buildSnapshot(['vat_id' => 'DE 123 456 789'])],
]);
assertCd3a($pick !== null && $pick['existing_id'] === 20, 'pickBestSoftMatch → USt-Treffer #20');
assertCd3a($pick['score'] === 40 && $pick['tier'] === 'strong', 'pickBestSoftMatch Score/Tier stark');

$pickNone = ContactDuplicateMatcher::pickBestSoftMatch(
    ContactDuplicateMatcher::buildSnapshot(['company' => 'Alpha']),
    [['id' => 1, 'snapshot' => ContactDuplicateMatcher::buildSnapshot(['company' => 'Beta'])]]
);
assertCd3a($pickNone === null, 'pickBestSoftMatch unter Schwelle → null');

// --- Soft-Hint über Importer (Array-Kandidaten, ohne DB) ---
$soft = InstallContactImporter::findSoftMatchHint(
    [
        'vat_id' => 'DE123456789',
        'company' => 'Acme GmbH',
        'phone' => '+49 9771 555111',
        'postal' => 'DE-97616',
        'city' => 'Bad Neustadt a.d.S.',
        'street' => 'Bahnhofstr. 5',
    ],
    [
        [
            'id' => 42,
            'vat_id' => 'de.123.456.789',
            'company' => 'ACME',
            'phone' => '09771 555111',
            'postal' => '97616',
            'city' => 'Bad Neustadt an der Saale',
            'street' => 'Bahnhofstraße 5',
        ],
    ]
);
assertCd3a($soft !== null, 'findSoftMatchHint liefert Treffer');
assertCd3a($soft['match_kind'] === 'soft', 'match_kind soft');
assertCd3a($soft['existing_id'] === 42, 'soft existing_id');
assertCd3a(is_int($soft['score']) && $soft['score'] >= ContactDuplicateMatcher::THRESHOLD_STRONG, 'soft score stark');
assertCd3a(in_array('vat_exact', reasonCodesCd3a($soft), true), 'soft reasons vat_exact');

$softLow = InstallContactImporter::findSoftMatchHint(
    ['person' => 'Hans Mueller'],
    [['id' => 7, 'person' => 'Hans Muller']]
);
assertCd3a($softLow === null, 'Fuzzy Person allein → kein Soft-Hint');

$softEmpty = InstallContactImporter::findSoftMatchHint(['vat_id' => 'DE123456789'], []);
assertCd3a($softEmpty === null, 'keine Kandidaten → null');

// --- Hart gewinnt: Soft wird ignoriert ---
$hardContact = cd3aFakeContact(
    99,
    email: 'anna@beispiel.de',
    login: 'anna',
    customerNumber: 'K-1',
    vatId: 'DE999999999'
);
$hardResult = InstallContactImporter::resolveMatchResult(
    $hardContact,
    'anna@beispiel.de',
    'anna',
    'K-1',
    '',
    ['vat_id' => 'DE123456789'],
    [['id' => 42, 'vat_id' => 'DE123456789']]
);
assertCd3a($hardResult !== null && $hardResult['match_kind'] === 'hard', 'Hart vor Soft');
assertCd3a($hardResult['existing_id'] === 99, 'Hart existing_id');
assertCd3a($hardResult['score'] === null, 'Hart score null');
assertCd3a(in_array('hard_email', reasonCodesCd3a($hardResult), true), 'Hart Grund E-Mail');
assertCd3a(in_array('hard_login', reasonCodesCd3a($hardResult), true), 'Hart Grund Login');
assertCd3a(in_array('hard_customer_number', reasonCodesCd3a($hardResult), true), 'Hart Grund KdNr');

// --- Nur Soft, wenn hart null ---
$onlySoft = InstallContactImporter::resolveMatchResult(
    null,
    '',
    '',
    '',
    '',
    ['tax_number' => '127/219/40770'],
    [['id' => 55, 'tax_number' => '127 219 40770']]
);
assertCd3a($onlySoft !== null && $onlySoft['match_kind'] === 'soft', 'ohne Hart → Soft');
assertCd3a($onlySoft['existing_id'] === 55 && $onlySoft['score'] === 35, 'Steuer Soft score 35');
assertCd3a(in_array('tax_exact', reasonCodesCd3a($onlySoft), true), 'Steuer soft reason');

// --- Weder Hart noch Soft ---
$none = InstallContactImporter::resolveMatchResult(
    null,
    '',
    '',
    '',
    '',
    ['company' => 'X'],
    [['id' => 1, 'company' => 'Y']]
);
assertCd3a($none === null, 'kein Treffer → null');

// --- Contact-Objekt als Soft-Kandidat ---
$candContact = cd3aFakeContact(
    77,
    vatId: 'DE123456789',
    company: 'Acme',
    phone: '09771555111',
    postal: '97616',
    city: 'Bad Neustadt an der Saale',
    street: 'Bahnhofstraße 5'
);
$viaContact = InstallContactImporter::findSoftMatchHint(
    [
        'vat_id' => 'DE123456789',
        'company' => 'Acme GmbH',
        'phone' => '+49 9771 555111',
        'postal' => '97616',
        'city' => 'Bad Neustadt a.d.S.',
        'street' => 'Bahnhofstr. 5',
    ],
    [$candContact]
);
assertCd3a($viaContact !== null && $viaContact['existing_id'] === 77, 'Soft-Kandidat als Contact');

// --- findExistingContact bleibt hart (Quell-Guard) ---
$importerSrc = (string) file_get_contents(DG_ROOT . '/src/Install/InstallContactImporter.php');
assertCd3a(str_contains($importerSrc, 'function findExistingContact'), 'findExistingContact vorhanden');
assertCd3a(str_contains($importerSrc, 'function findSoftMatchHint'), 'findSoftMatchHint vorhanden');
assertCd3a(str_contains($importerSrc, 'function resolveContactMatch'), 'resolveContactMatch vorhanden');
assertCd3a(str_contains($importerSrc, "'match_kind' => 'hard'"), 'match_kind hard');
assertCd3a(str_contains($importerSrc, "'match_kind' => 'soft'"), 'match_kind soft');
assertCd3a(
    str_contains($importerSrc, 'findByEmailMatch')
        && str_contains($importerSrc, 'findByLogin')
        && str_contains($importerSrc, 'findByCustomerNumber')
        && str_contains($importerSrc, 'findBySupplierNumber'),
    'Hart-Keys unverändert E-Mail/Login/KdNr/LiefNr'
);
// Soft darf findExistingContact nicht erweitern (Körper bis vor nächstem CD3a-Docblock)
$hardFnPos = strpos($importerSrc, 'private static function findExistingContact');
$hardDocEnd = strpos($importerSrc, 'CD3a: Hart zuerst', (int) $hardFnPos);
assertCd3a($hardFnPos !== false && $hardDocEnd !== false, 'Hart-Funktion vor CD3a-Resolve');
$hardBody = substr($importerSrc, (int) $hardFnPos, (int) $hardDocEnd - (int) $hardFnPos);
assertCd3a(str_contains($hardBody, 'findByEmailMatch'), 'Hart-Körper enthält E-Mail-Lookup');
assertCd3a(!str_contains($hardBody, 'ContactDuplicateMatcher'), 'findExistingContact ohne Soft-Matcher');
assertCd3a(!str_contains($hardBody, 'vat_id'), 'findExistingContact ohne vat_id');
assertCd3a(!str_contains($hardBody, 'tax_number'), 'findExistingContact ohne tax_number');
assertCd3a(!str_contains($hardBody, 'findSoftMatchHint'), 'findExistingContact ruft Soft nicht auf');
assertCd3a(!str_contains($importerSrc, 'views/'), 'keine View in CD3a');

$matcherSrc = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactDuplicateMatcher.php');
assertCd3a(str_contains($matcherSrc, 'function pickBestSoftMatch'), 'pickBestSoftMatch vorhanden');

echo "CD3a Selftest OK\n";
exit(0);
