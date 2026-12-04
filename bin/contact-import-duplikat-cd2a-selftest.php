<?php
declare(strict_types=1);

/**
 * CD2a: ContactDuplicateMatcher::score — Schwellen + Gründe, ohne DB/Importer/UI.
 *
 * Usage: php bin/contact-import-duplikat-cd2a-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCd2a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

function reasonCodes(array $result): array
{
    return array_map(static fn (array $r): string => (string) $r['code'], $result['reasons']);
}

// --- Konstanten / Entscheidungen ---
assertCd2a(ContactDuplicateMatcher::THRESHOLD_STRONG === 35, 'Schwelle stark = 35');
assertCd2a(ContactDuplicateMatcher::THRESHOLD_MEDIUM === 20, 'Schwelle mittel = 20');
assertCd2a(ContactDuplicateMatcher::SCORE_VAT_EXACT === 40, 'USt allein ≥ stark');
assertCd2a(ContactDuplicateMatcher::SCORE_TAX_EXACT === 35, 'Steuer allein = stark');
assertCd2a(
    ContactDuplicateMatcher::SCORE_VAT_EXACT >= ContactDuplicateMatcher::THRESHOLD_STRONG,
    'USt-Norm allein → stark'
);
assertCd2a(
    ContactDuplicateMatcher::SCORE_TAX_EXACT >= ContactDuplicateMatcher::THRESHOLD_STRONG,
    'Steuer-Norm allein → stark'
);

// --- USt / Steuer nur Norm ---
$vatA = ContactDuplicateMatcher::buildSnapshot(['vat_id' => 'DE 123 456 789']);
$vatB = ContactDuplicateMatcher::buildSnapshot(['vat_id' => 'de.123.456.789']);
$vat = ContactDuplicateMatcher::score($vatA, $vatB);
assertCd2a($vat['score'] === 40 && $vat['tier'] === 'strong', 'USt Schreibweisen → stark');
assertCd2a(reasonCodes($vat) === ['vat_exact'], 'USt Grund vat_exact');

$vatMiss = ContactDuplicateMatcher::score(
    ContactDuplicateMatcher::buildSnapshot(['vat_id' => 'DE123456789']),
    ContactDuplicateMatcher::buildSnapshot(['vat_id' => 'DE123456780'])
);
assertCd2a($vatMiss['tier'] === 'none' && $vatMiss['score'] === 0, 'USt keine Fuzzy (1 Ziffer anders)');

$taxA = ContactDuplicateMatcher::buildSnapshot(['tax_number' => '127/219/40770']);
$taxB = ContactDuplicateMatcher::buildSnapshot(['tax_number' => '127 219 40770']);
$tax = ContactDuplicateMatcher::score($taxA, $taxB);
assertCd2a($tax['score'] === 35 && $tax['tier'] === 'strong', 'Steuer Schreibweisen → stark');
assertCd2a(reasonCodes($tax) === ['tax_exact'], 'Steuer Grund tax_exact');

$taxFuzzy = ContactDuplicateMatcher::score(
    ContactDuplicateMatcher::buildSnapshot(['tax_number' => '12721940770']),
    ContactDuplicateMatcher::buildSnapshot(['tax_number' => '12721940771'])
);
assertCd2a($taxFuzzy['score'] === 0 && $taxFuzzy['tier'] === 'none', 'Steuer kein Fuzzy');

// --- Firma Fuzzy / Exact ---
$coExact = ContactDuplicateMatcher::score(
    ContactDuplicateMatcher::buildSnapshot(['company' => 'Müller GmbH']),
    ContactDuplicateMatcher::buildSnapshot(['company' => 'Mueller'])
);
assertCd2a($coExact['tier'] === 'medium' && in_array('company_exact', reasonCodes($coExact), true), 'Firma Rechtsform → exact mittel');

$coFuzzy = ContactDuplicateMatcher::score(
    ContactDuplicateMatcher::buildSnapshot(['company' => 'Acme Handel']),
    ContactDuplicateMatcher::buildSnapshot(['company' => 'Acme Handl'])
);
assertCd2a(
    $coFuzzy['score'] === ContactDuplicateMatcher::SCORE_COMPANY_FUZZY
        && $coFuzzy['tier'] === 'none'
        && in_array('company_fuzzy', reasonCodes($coFuzzy), true),
    'Firma Tippfehler allein → fuzzy unter Schwelle'
);

// --- Person allein ---
$personExact = ContactDuplicateMatcher::score(
    ContactDuplicateMatcher::buildSnapshot(['first_name' => 'Anna', 'last_name' => 'Duplikat']),
    ContactDuplicateMatcher::buildSnapshot(['person' => 'Anna Duplikat'])
);
assertCd2a(
    $personExact['score'] === ContactDuplicateMatcher::SCORE_PERSON_EXACT
        && $personExact['tier'] === 'medium',
    'Person exact allein → mittel'
);

$personFuzzy = ContactDuplicateMatcher::score(
    ContactDuplicateMatcher::buildSnapshot(['person' => 'Hans Mueller']),
    ContactDuplicateMatcher::buildSnapshot(['person' => 'Hans Muller'])
);
assertCd2a(
    $personFuzzy['score'] === ContactDuplicateMatcher::SCORE_PERSON_FUZZY
        && $personFuzzy['tier'] === 'none',
    'Person Fuzzy allein → unter Schwelle'
);

// --- Telefon +49 / Suffix ---
$phoneExact = ContactDuplicateMatcher::score(
    ContactDuplicateMatcher::buildSnapshot(['phone' => '+49 9771 123456']),
    ContactDuplicateMatcher::buildSnapshot(['phone' => '09771 123456'])
);
assertCd2a(
    $phoneExact['score'] === ContactDuplicateMatcher::SCORE_PHONE_EXACT
        && in_array('phone_exact', reasonCodes($phoneExact), true),
    'Telefon +49 vs. national → exact'
);

$phoneSuffix = ContactDuplicateMatcher::score(
    ['phone' => '09771123456', 'vat_id' => '', 'tax_number' => '', 'company' => '', 'person' => '', 'postal_code' => '', 'city' => '', 'street' => '', 'house_number' => ''],
    ['phone' => '00499771123456', 'vat_id' => '', 'tax_number' => '', 'company' => '', 'person' => '', 'postal_code' => '', 'city' => '', 'street' => '', 'house_number' => '']
);
// nach Norm oft exact; Suffix-Fall: unterschiedliche Vorwahl-Länge aber gleicher Kern
$phoneSuffixSnapA = ContactDuplicateMatcher::buildSnapshot(['phone' => '08912345678']);
$phoneSuffixSnapB = ContactDuplicateMatcher::buildSnapshot(['phone' => '00498912345678']);
$phoneNormEqual = ContactDuplicateMatcher::score($phoneSuffixSnapA, $phoneSuffixSnapB);
assertCd2a(
    $phoneNormEqual['score'] >= ContactDuplicateMatcher::SCORE_PHONE_SUFFIX,
    'Telefon DE-Varianten ≥ Suffix/Exact'
);

// Künstlicher Suffix-only: gleiche letzten 8, unterschiedliche Norm (nicht über Normalizer)
$suffixOnly = ContactDuplicateMatcher::score(
    [
        'vat_id' => '', 'tax_number' => '', 'company' => '', 'person' => '',
        'phone' => '011112345678', 'postal_code' => '', 'city' => '', 'street' => '', 'house_number' => '',
    ],
    [
        'vat_id' => '', 'tax_number' => '', 'company' => '', 'person' => '',
        'phone' => '022212345678', 'postal_code' => '', 'city' => '', 'street' => '', 'house_number' => '',
    ]
);
assertCd2a(
    in_array('phone_suffix', reasonCodes($suffixOnly), true)
        && $suffixOnly['score'] === ContactDuplicateMatcher::SCORE_PHONE_SUFFIX,
    'Telefon Suffix letzte 8 Ziffern'
);

// --- PLZ DE- + Ort a.d.S. ---
$place = ContactDuplicateMatcher::score(
    ContactDuplicateMatcher::buildSnapshot([
        'postal_code' => 'DE-97616',
        'city' => 'Bad Neustadt a.d.S.',
    ]),
    ContactDuplicateMatcher::buildSnapshot([
        'postal_code' => '97616',
        'city' => 'Bad Neustadt an der Saale',
    ])
);
assertCd2a(
    in_array('plz_city_exact', reasonCodes($place), true)
        && $place['score'] === ContactDuplicateMatcher::SCORE_PLZ_CITY_EXACT
        && $place['tier'] === 'none',
    'PLZ DE- + Ort a.d.S. → exact, allein unter Schwelle'
);

$placeFuzzy = ContactDuplicateMatcher::score(
    ContactDuplicateMatcher::buildSnapshot(['postal_code' => '97616', 'city' => 'Bad Neustadt']),
    ContactDuplicateMatcher::buildSnapshot(['postal_code' => '97616', 'city' => 'Bad Neustad'])
);
assertCd2a(
    in_array('plz_city_fuzzy', reasonCodes($placeFuzzy), true),
    'PLZ gleich + Ort Tippfehler → plz_city_fuzzy'
);

// --- Straße + Hnr ---
$street = ContactDuplicateMatcher::score(
    ContactDuplicateMatcher::buildSnapshot(['street' => 'Musterstr. 12']),
    ContactDuplicateMatcher::buildSnapshot(['street' => 'Musterstraße 12'])
);
assertCd2a(
    in_array('street_exact', reasonCodes($street), true)
        && $street['score'] === ContactDuplicateMatcher::SCORE_STREET_EXACT,
    'Straße Schreibweisen + gleiche Hnr → exact'
);

$streetHnrMiss = ContactDuplicateMatcher::score(
    ContactDuplicateMatcher::buildSnapshot(['street' => 'Musterstr. 12']),
    ContactDuplicateMatcher::buildSnapshot(['street' => 'Musterstr. 13'])
);
assertCd2a($streetHnrMiss['score'] === 0, 'Straße gleiche Norm, andere Hnr → kein Street-Score');

// --- Kombinierter starker Soft-Treffer (ohne USt/Steuer) ---
$combo = ContactDuplicateMatcher::score(
    ContactDuplicateMatcher::buildSnapshot([
        'company' => 'Acme GmbH',
        'phone' => '+49 9771 555111',
        'postal_code' => 'DE-97616',
        'city' => 'Bad Neustadt a.d.S.',
        'street' => 'Bahnhofstr. 5',
    ]),
    ContactDuplicateMatcher::buildSnapshot([
        'company' => 'ACME',
        'phone' => '09771 555111',
        'postal_code' => '97616',
        'city' => 'Bad Neustadt an der Saale',
        'street' => 'Bahnhofstraße 5',
    ])
);
assertCd2a(
    $combo['tier'] === 'strong' && $combo['score'] >= ContactDuplicateMatcher::THRESHOLD_STRONG,
    'Firma+Telefon+PLZ/Ort+Straße → stark'
);
$comboCodes = reasonCodes($combo);
assertCd2a(in_array('company_exact', $comboCodes, true), 'Combo: company_exact');
assertCd2a(in_array('phone_exact', $comboCodes, true), 'Combo: phone_exact');
assertCd2a(in_array('plz_city_exact', $comboCodes, true), 'Combo: plz_city_exact');
assertCd2a(in_array('street_exact', $comboCodes, true), 'Combo: street_exact');

// Unähnliche Partner → none
$none = ContactDuplicateMatcher::score(
    ContactDuplicateMatcher::buildSnapshot([
        'company' => 'Alpha',
        'person' => 'Max Mustermann',
        'postal_code' => '10115',
        'city' => 'Berlin',
    ]),
    ContactDuplicateMatcher::buildSnapshot([
        'company' => 'Beta',
        'person' => 'Erika Beispiel',
        'postal_code' => '80331',
        'city' => 'Muenchen',
    ])
);
assertCd2a($none['tier'] === 'none' && $none['score'] === 0, 'Unähnlich → none');

$src = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactDuplicateMatcher.php');
assertCd2a(str_contains($src, 'function score'), 'score vorhanden');
assertCd2a(str_contains($src, 'THRESHOLD_STRONG'), 'THRESHOLD_STRONG vorhanden');
assertCd2a(str_contains($src, 'kein Fuzzy'), 'Steuer/USt Fuzzy-Entscheidung dokumentiert');
// Score-Pfad bleibt DB-frei (CD2b nutzt ContactRepository nur in findSoftCandidates).
$scorePos = strpos($src, 'public static function score(');
$tierPos = strpos($src, 'public static function tierForScore(');
assertCd2a($scorePos !== false && $tierPos !== false && $tierPos > $scorePos, 'score vor tierForScore');
$scoreBody = substr($src, (int) $scorePos, (int) $tierPos - (int) $scorePos);
assertCd2a(!str_contains($scoreBody, 'ContactRepository'), 'score ohne DB/Repository');
assertCd2a(!str_contains($scoreBody, 'Database::'), 'score ohne Database');
assertCd2a(!str_contains($src, 'InstallContactImporter'), 'kein Importer in Matcher');

echo "CD2a Selftest OK\n";
exit(0);
