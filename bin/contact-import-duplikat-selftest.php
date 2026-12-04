<?php
declare(strict_types=1);

/**
 * CD6b: Aggregat-Nachweis Kontakt-Import Doppelgänger (ohne Live-DB).
 * Fixture CD6a + Unter-Selftests CD1a–CD5a + Fixture-Match-Pfad + UI-Guards.
 *
 * Usage: php bin/contact-import-duplikat-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function assertCd6b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

function runSubSelftestCd6b(string $relative): void
{
    $path = DG_ROOT . '/' . $relative;
    assertCd6b(is_file($path), 'Selftest existiert: ' . $relative);
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($path);
    $output = [];
    $code = 0;
    exec($cmd . ' 2>&1', $output, $code);
    assertCd6b($code === 0, $relative . ' exit 0');
    echo '--- ' . $relative . " ---\n";
    echo implode("\n", $output) . "\n";
}

/**
 * @return list<array<string, string>>
 */
function cd6bLoadMappedRows(string $path): array
{
    $rows = InstallCsvHelper::readRows($path);
    assertCd6b(count($rows) >= 2, basename($path) . ': Header + Daten');
    $map = InstallCsvHelper::mapColumns($rows[0], InstallCsvHelper::mergeAliases([
        'salutation' => ['anrede', 'salutation'],
        'first_name' => ['vorname', 'first_name'],
        'last_name' => ['nachname', 'last_name'],
        'company_name' => ['firma', 'firmenname', 'company', 'company_name'],
        'email' => ['email', 'e_mail', 'mail'],
        'phone_1' => ['telefon', 'phone', 'phone_1', 'tel'],
        'customer_number' => ['kundennummer', 'customer_number', 'kdnr'],
        'supplier_number' => ['lieferantennummer', 'supplier_number', 'liefnr'],
        'tax_number' => ['steuernummer', 'tax_number'],
        'vat_id' => ['ust_idnr', 'ust_id', 'vat_id', 'ustid'],
        'street' => ['strasse', 'straße', 'street', 'address1_street'],
        'postal' => ['plz', 'postal', 'postleitzahl'],
        'city' => ['ort', 'stadt', 'city'],
        'login' => ['login', 'benutzername', 'username'],
        'contact_role' => ['rolle', 'contact_role', 'typ'],
    ], []));

    $out = [];
    for ($i = 1, $n = count($rows); $i < $n; $i++) {
        if (InstallCsvHelper::isEmptyRow($rows[$i])) {
            continue;
        }
        $raw = InstallCsvHelper::rowFromMap($map, $rows[$i]);
        $out[] = [
            'first_name' => (string) ($raw['first_name'] ?? ''),
            'last_name' => (string) ($raw['last_name'] ?? ''),
            'company' => (string) ($raw['company_name'] ?? ''),
            'company_name' => (string) ($raw['company_name'] ?? ''),
            'email' => (string) ($raw['email'] ?? ''),
            'phone' => (string) ($raw['phone_1'] ?? ''),
            'phone_1' => (string) ($raw['phone_1'] ?? ''),
            'login' => (string) ($raw['login'] ?? ''),
            'customer_number' => (string) ($raw['customer_number'] ?? ''),
            'supplier_number' => (string) ($raw['supplier_number'] ?? ''),
            'tax_number' => (string) ($raw['tax_number'] ?? ''),
            'vat_id' => (string) ($raw['vat_id'] ?? ''),
            'street' => (string) ($raw['street'] ?? ''),
            'postal' => (string) ($raw['postal'] ?? ''),
            'city' => (string) ($raw['city'] ?? ''),
            'contact_role' => (string) ($raw['contact_role'] ?? ''),
        ];
    }

    return $out;
}

/**
 * @param list<array<string, string>> $seedRows
 * @return list<array<string, mixed>>
 */
function cd6bSeedPool(array $seedRows): array
{
    $pool = [];
    $id = 1;
    foreach ($seedRows as $row) {
        $pool[] = array_merge($row, ['id' => $id]);
        $id++;
    }

    return $pool;
}

/**
 * @param list<array<string, mixed>> $pool
 */
function cd6bFindHardInPool(
    array $pool,
    string $email,
    string $login,
    string $customerNumber,
    string $supplierNumber
): ?array {
    $emailKey = $email !== '' ? strtolower(trim($email)) : '';
    foreach ($pool as $cand) {
        if ($emailKey !== '' && strtolower(trim((string) ($cand['email'] ?? ''))) === $emailKey) {
            return $cand;
        }
    }
    foreach ($pool as $cand) {
        if ($login !== '' && (string) ($cand['login'] ?? '') === $login) {
            return $cand;
        }
    }
    foreach ($pool as $cand) {
        if ($customerNumber !== '' && trim((string) ($cand['customer_number'] ?? '')) === $customerNumber) {
            return $cand;
        }
    }
    foreach ($pool as $cand) {
        if ($supplierNumber !== '' && trim((string) ($cand['supplier_number'] ?? '')) === $supplierNumber) {
            return $cand;
        }
    }

    return null;
}

function cd6bFakeContactFromPoolRow(array $row): Contact
{
    $id = (int) ($row['id'] ?? 0);
    $first = (string) ($row['first_name'] ?? '');
    $last = (string) ($row['last_name'] ?? '');

    return new Contact(
        $id,
        (string) ($row['login'] ?? ''),
        '',
        $first,
        $last,
        trim($first . ' ' . $last),
        (string) ($row['company'] ?? $row['company_name'] ?? ''),
        (string) ($row['email'] ?? ''),
        '',
        (string) ($row['phone'] ?? $row['phone_1'] ?? ''),
        '',
        (string) ($row['customer_number'] ?? ''),
        (string) ($row['supplier_number'] ?? ''),
        (string) ($row['tax_number'] ?? ''),
        (string) ($row['vat_id'] ?? ''),
        '',
        '',
        (string) ($row['street'] ?? ''),
        (string) ($row['postal'] ?? ''),
        (string) ($row['city'] ?? ''),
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

// --- CD6a Fixtures ---
$seedPath = DG_ROOT . '/docs/testdata/import-fixtures/kontakte/kontakte-duplikat-seed.csv';
$importPath = DG_ROOT . '/docs/testdata/import-fixtures/kontakte/kontakte-duplikat.csv';
assertCd6b(is_file($seedPath), 'Fixture kontakte-duplikat-seed.csv vorhanden');
assertCd6b(is_file($importPath), 'Fixture kontakte-duplikat.csv vorhanden');

$seedCsv = (string) file_get_contents($seedPath);
$importCsv = (string) file_get_contents($importPath);
assertCd6b(str_contains($seedCsv, 'Steuernummer') && str_contains($seedCsv, 'USt-IdNr'), 'Seed: Steuer/USt-Spalten');
assertCd6b(str_contains($importCsv, 'DE-97616') && str_contains($importCsv, 'a.d.S.'), 'Import: PLZ DE- + a.d.S.');
assertCd6b(str_contains($importCsv, '+49 9771'), 'Import: Telefon +49');
assertCd6b(str_contains($importCsv, 'DE 123 456 789'), 'Import: USt Schreibweise');
assertCd6b(str_contains($importCsv, '127 219 40770'), 'Import: Steuer ohne Slash');
assertCd6b(str_contains($importCsv, 'Acme Handl'), 'Import: Firma-Tippfehler');
assertCd6b(str_contains($importCsv, 'demo-cd-hard-02'), 'Import: hart Login');
assertCd6b(str_contains($importCsv, 'K-CD-KDNR'), 'Import: hart KdNr');
assertCd6b(str_contains($importCsv, 'Beta Süd'), 'Import: Negativkontrolle');

$seedRows = cd6bLoadMappedRows($seedPath);
$importRows = cd6bLoadMappedRows($importPath);
assertCd6b(count($seedRows) === 10, 'Seed: 10 Datenzeilen');
assertCd6b(count($importRows) === 10, 'Import: 10 Datenzeilen');

// --- Unter-Selftests CD1a–CD5a ---
foreach ([
    'bin/contact-import-duplikat-cd1a-selftest.php',
    'bin/contact-import-duplikat-cd1b-selftest.php',
    'bin/contact-import-duplikat-cd1c-selftest.php',
    'bin/contact-import-duplikat-cd1d-selftest.php',
    'bin/contact-import-duplikat-cd2a-selftest.php',
    'bin/contact-import-duplikat-cd2b-selftest.php',
    'bin/contact-import-duplikat-cd3a-selftest.php',
    'bin/contact-import-duplikat-cd3b-selftest.php',
    'bin/contact-import-duplikat-cd4a-selftest.php',
    'bin/contact-import-duplikat-cd5a-selftest.php',
] as $sub) {
    runSubSelftestCd6b($sub);
}

// --- Fixture-Match-Pfad (Seed-Pool, ohne DB) ---
$pool = cd6bSeedPool($seedRows);
$expected = [
    'demo-cd-hard-imp-email' => 'hard',
    'demo-cd-hard-02' => 'hard',
    'demo-cd-hard-imp-kdnr' => 'hard',
    'demo-cd-ust-imp' => 'soft',
    'demo-cd-tax-imp' => 'soft',
    'demo-cd-place-imp' => 'soft',
    'demo-cd-phone-imp' => 'soft',
    'demo-cd-firma-imp' => 'soft',
    'demo-cd-combo-imp' => 'soft',
    'demo-cd-neg-imp' => 'none',
];

$softProposals = [];
foreach ($importRows as $idx => $row) {
    $login = (string) $row['login'];
    assertCd6b(isset($expected[$login]), 'erwartete Login-Zeile: ' . $login);

    $hardRow = cd6bFindHardInPool(
        $pool,
        (string) $row['email'],
        $login,
        (string) $row['customer_number'],
        (string) $row['supplier_number']
    );
    $hardContact = $hardRow !== null ? cd6bFakeContactFromPoolRow($hardRow) : null;
    $match = InstallContactImporter::resolveMatchResult(
        $hardContact,
        (string) $row['email'],
        $login,
        (string) $row['customer_number'],
        (string) $row['supplier_number'],
        $row,
        $pool
    );

    $want = $expected[$login];
    if ($want === 'none') {
        assertCd6b($match === null, $login . ': kein Treffer');
        continue;
    }

    assertCd6b($match !== null, $login . ': Treffer erwartet (' . $want . ')');
    assertCd6b(($match['match_kind'] ?? '') === $want, $login . ': match_kind=' . $want);

    if ($want === 'hard') {
        assertCd6b(array_key_exists('score', $match) && $match['score'] === null, $login . ': Hart score null');
        $flag = ContactImportSoftMatch::proposalFlagFromMatch($match);
        assertCd6b($flag === null, $login . ': Hart ohne soft_match-Flag');
        continue;
    }

    assertCd6b(is_int($match['score'] ?? null), $login . ': Soft score int');
    assertCd6b(
        (int) $match['score'] >= ContactDuplicateMatcher::THRESHOLD_MEDIUM,
        $login . ': Soft ≥ Mittel-Schwelle'
    );
    $flag = ContactImportSoftMatch::proposalFlagFromMatch($match);
    assertCd6b($flag !== null, $login . ': soft_match-Flag gesetzt');
    $softProposals[] = [
        'row' => $idx + 2,
        'display_name' => trim($row['first_name'] . ' ' . $row['last_name'] . ' ' . $row['company']),
        'payload' => [
            'display_name' => trim($row['first_name'] . ' ' . $row['last_name']),
            'company_name' => $row['company'],
            'email' => $row['email'],
            'address1_city' => $row['city'],
        ],
        'existing_id' => null,
        'soft_match' => $flag,
    ];
}

assertCd6b(count($softProposals) === 6, '6 Soft-Prüflisten-Zeilen aus Fixture');

$staging = [
    'created_at' => date('c'),
    'source' => 'other',
    'on_duplicate' => 'skip',
    'proposals' => $softProposals,
];
$review = ContactImportSoftMatch::reviewRows($staging);
assertCd6b(count($review) === 6, 'reviewRows: 6 offene Soft-Zeilen');
foreach ($review as $r) {
    $label = (string) ($r['tier_label'] ?? '');
    assertCd6b($label !== '', 'Tier-Label gesetzt');
    assertCd6b(!preg_match('/\bCD[0-9]+\b/', $label), 'kein Plan-Code im Tier-Label');
    assertCd6b(!preg_match('/Score\s*\d+/i', $label), 'kein Roh-Score als Label');
}

// Soft nie still speichern: offene Review blockiert Commit
ContactImportSoftMatch::clearStaging();
ContactImportSoftMatch::storeStaging($staging);
$blocked = ContactImportSoftMatch::commitStaging();
assertCd6b($blocked !== null && ($blocked['ok'] ?? true) === false, 'Commit bei offenen Soft-Zeilen blockiert');
ContactImportSoftMatch::clearStaging();

// --- UI / Wiring ---
$partial = (string) file_get_contents(DG_ROOT . '/views/partials/contact-import-soft-match.php');
assertCd6b($partial !== '', 'Soft-Match Partial lesbar');
assertCd6b(!preg_match('/\bCD[0-9]+\b/', $partial), 'Partial: kein Plan-Code');
assertCd6b(str_contains($partial, 'dg-form-actions'), 'Partial: form-actions');
assertCd6b(str_contains($partial, 'Ähnlicher Kontakt') || str_contains($partial, 'ähnliche'), 'Partial: Endnutzer-Text');

$kontakte = (string) file_get_contents(DG_ROOT . '/views/modules/kontakte.php');
assertCd6b(str_contains($kontakte, 'contact-import-soft-match'), 'kontakte bindet Soft-Partial');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertCd6b(str_contains($index, 'contact_import_soft_match_resolve'), 'POST Soft resolve');
assertCd6b(str_contains($index, 'contact_import_soft_match_commit'), 'POST Soft commit');
assertCd6b(str_contains($index, 'contact_import_soft_match_discard'), 'POST Soft discard');
assertCd6b(str_contains($index, "'contactImportSoftMatches'"), 'layout compact enthält Soft-Matches');
assertCd6b(str_contains($index, "'contactImportSoftDecided'"), 'layout compact enthält Soft-Decided');

$readme = (string) file_get_contents(DG_ROOT . '/docs/testdata/import-fixtures/README.md');
assertCd6b(str_contains($readme, 'kontakte-duplikat-seed.csv'), 'README nennt Seed-Fixture');
assertCd6b(str_contains($readme, 'kontakte-duplikat.csv'), 'README nennt Import-Fixture');
assertCd6b(str_contains($readme, 'contact-import-duplikat-selftest.php'), 'README nennt Aggregat-Selftest');

echo "CD6b Selftest bestanden.\n";
exit(0);
