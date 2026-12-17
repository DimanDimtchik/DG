<?php
declare(strict_types=1);

/**
 * IM5 — Quellsystem-Presets Sage + Buhl (Aliasse, Fixtures, Hinweise).
 *
 *   php bin/install-im5-source-presets-selftest.php
 *
 * Offline: Klasse + CSV-Fixtures + Spalten-Mapping (kein DB/Netz).
 *
 * @see docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md IM5
 */

$root = dirname(__DIR__);
$fail = 0;

function im5_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
if (!defined('DG_INSTANCE_ROOT')) {
    define('DG_INSTANCE_ROOT', DG_ROOT);
}

require_once $root . '/src/autoload.php';

$all = InstallImportSourcePresets::all();

im5_ok(InstallImportSourcePresets::SOURCE_SAGE === 'sage', 'Konstante SOURCE_SAGE');
im5_ok(InstallImportSourcePresets::SOURCE_BUHL === 'buhl', 'Konstante SOURCE_BUHL');

im5_ok(isset($all['sage']), 'Preset sage in all()');
im5_ok(isset($all['buhl']), 'Preset buhl in all()');

$sage = $all['sage'] ?? [];
$buhl = $all['buhl'] ?? [];

im5_ok(str_contains((string) ($sage['label'] ?? ''), 'Sage'), 'Sage-Label nennt Sage');
im5_ok(
    str_contains((string) ($buhl['label'] ?? ''), 'Buhl')
    || str_contains((string) ($buhl['label'] ?? ''), 'WISO'),
    'Buhl-Label nennt Buhl/WISO'
);

im5_ok(
    str_contains((string) ($sage['hint'] ?? ''), 'Export')
    || str_contains((string) ($sage['hint'] ?? ''), 'export'),
    'Sage-Hinweis nennt Export'
);
im5_ok(
    str_contains((string) ($buhl['hint'] ?? ''), 'Export')
    || str_contains((string) ($buhl['hint'] ?? ''), 'exportieren'),
    'Buhl-Hinweis nennt Export'
);

$uiBlob = ($sage['label'] ?? '') . ($sage['hint'] ?? '') . ($buhl['label'] ?? '') . ($buhl['hint'] ?? '');
im5_ok(!preg_match('/\bIM\d+\b/', $uiBlob), 'Keine Plan-Codes in Endnutzer-Texten');

im5_ok(InstallImportSourcePresets::normalize('sage') === 'sage', 'normalize sage');
im5_ok(InstallImportSourcePresets::normalize('buhl') === 'buhl', 'normalize buhl');
im5_ok(InstallImportSourcePresets::normalize('unknown-xyz') === 'other', 'normalize unbekannt → other');

$sageAliases = InstallImportSourcePresets::contactAliases('sage');
$buhlAliases = InstallImportSourcePresets::contactAliases('buhl');

im5_ok(in_array('matchcode', $sageAliases['company_name'] ?? [], true), 'Sage-Alias matchcode');
im5_ok(in_array('debitorenkonto', $sageAliases['customer_number'] ?? [], true), 'Sage-Alias debitorenkonto');
im5_ok(in_array('telefon1', $sageAliases['phone_1'] ?? [], true), 'Sage-Alias telefon1');
im5_ok(in_array('e_mail_1', $sageAliases['email'] ?? [], true), 'Sage-Alias e_mail_1');

im5_ok(in_array('kunde_firma', $buhlAliases['company_name'] ?? [], true), 'Buhl-Alias kunde_firma');
im5_ok(in_array('kd_nr', $buhlAliases['customer_number'] ?? [], true), 'Buhl-Alias kd_nr');
im5_ok(in_array('anschrift', $buhlAliases['street'] ?? [], true), 'Buhl-Alias anschrift');
im5_ok(in_array('mobiltelefon', $buhlAliases['phone_1'] ?? [], true), 'Buhl-Alias mobiltelefon');
im5_ok(in_array('ust_identnr', $buhlAliases['vat_id'] ?? [], true), 'Buhl-Alias ust_identnr');

im5_ok(InstallImportSourcePresets::articleAliases('sage') !== [], 'Sage articleAliases nicht leer');
im5_ok(InstallImportSourcePresets::articleAliases('buhl') !== [], 'Buhl articleAliases nicht leer');
im5_ok(InstallImportSourcePresets::employeeAliases('sage') !== [], 'Sage employeeAliases nicht leer');
im5_ok(InstallImportSourcePresets::employeeAliases('buhl') !== [], 'Buhl employeeAliases nicht leer');

$sageFixture = $root . '/docs/testdata/import-fixtures/kontakte/kontakte-sage.csv';
$buhlFixture = $root . '/docs/testdata/import-fixtures/kontakte/kontakte-buhl.csv';

im5_ok(is_readable($sageFixture), 'Fixture kontakte-sage.csv lesbar');
im5_ok(is_readable($buhlFixture), 'Fixture kontakte-buhl.csv lesbar');

$baseContactAliases = [
    'salutation' => ['anrede', 'salutation'],
    'first_name' => ['vorname', 'first_name'],
    'last_name' => ['nachname', 'last_name'],
    'company_name' => ['firma', 'firmenname', 'company', 'company_name'],
    'display_name' => ['anzeigename', 'display_name', 'name', 'mitarbeiter', 'employee', 'full_name'],
    'email' => ['email', 'e_mail', 'mail'],
    'phone_1' => ['telefon', 'phone', 'phone_1', 'tel'],
    'customer_number' => [
        'kundennummer', 'customer_number', 'kdnr',
        'mitarbeiternummer', 'mitarbeiter_nr', 'employee_number', 'personal_nr',
    ],
    'supplier_number' => ['lieferantennummer', 'supplier_number', 'liefnr'],
    'tax_number' => ['steuernummer', 'tax_number'],
    'vat_id' => ['ust_idnr', 'ust_id', 'vat_id', 'ustid'],
    'street' => ['strasse', 'straße', 'street', 'address1_street'],
    'postal' => ['plz', 'postal', 'postleitzahl'],
    'city' => ['ort', 'stadt', 'city'],
    'country' => ['land', 'country'],
    'contact_role' => ['rolle', 'contact_role', 'typ'],
    'login' => ['login', 'benutzername', 'username', 'personalnummer'],
];

if (is_readable($sageFixture)) {
    $sageLines = file($sageFixture, FILE_IGNORE_NEW_LINES);
    im5_ok(is_array($sageLines) && count($sageLines) === 2, 'Sage-Fixture: Kopf + 1 Datenzeile');
    $sageHeader = str_getcsv((string) ($sageLines[0] ?? ''), ';', '"', '\\');
    $sageRow = str_getcsv((string) ($sageLines[1] ?? ''), ';', '"', '\\');
    $sageMap = InstallCsvHelper::mapColumns(
        $sageHeader,
        InstallCsvHelper::mergeAliases($baseContactAliases, InstallImportSourcePresets::contactAliases('sage'))
    );
    $sageData = InstallCsvHelper::rowFromMap($sageMap, $sageRow);
    im5_ok(($sageMap['company_name'] ?? null) !== null, 'Sage: company_name gemappt');
    im5_ok(($sageMap['customer_number'] ?? null) !== null, 'Sage: customer_number gemappt');
    im5_ok(($sageMap['email'] ?? null) !== null, 'Sage: email gemappt');
    im5_ok(($sageMap['phone_1'] ?? null) !== null, 'Sage: phone_1 gemappt');
    im5_ok(($sageData['customer_number'] ?? '') === 'SAGE-KD-01', 'Sage: Debitorenkonto gelesen');
    im5_ok(str_contains((string) ($sageData['email'] ?? ''), 'kontakt.sage@'), 'Sage: E-Mail gelesen');

    $sageMapBare = InstallCsvHelper::mapColumns($sageHeader, $baseContactAliases);
    im5_ok(($sageMapBare['customer_number'] ?? null) === null, 'Ohne Sage-Aliasse: Debitorenkonto ungemappt');
    im5_ok(($sageMapBare['phone_1'] ?? null) === null, 'Ohne Sage-Aliasse: Telefon1 ungemappt');
}

if (is_readable($buhlFixture)) {
    $buhlLines = file($buhlFixture, FILE_IGNORE_NEW_LINES);
    im5_ok(is_array($buhlLines) && count($buhlLines) === 2, 'Buhl-Fixture: Kopf + 1 Datenzeile');
    $buhlHeader = str_getcsv((string) ($buhlLines[0] ?? ''), ';', '"', '\\');
    $buhlRow = str_getcsv((string) ($buhlLines[1] ?? ''), ';', '"', '\\');
    $buhlMap = InstallCsvHelper::mapColumns(
        $buhlHeader,
        InstallCsvHelper::mergeAliases($baseContactAliases, InstallImportSourcePresets::contactAliases('buhl'))
    );
    $buhlData = InstallCsvHelper::rowFromMap($buhlMap, $buhlRow);
    im5_ok(($buhlMap['company_name'] ?? null) !== null, 'Buhl: company_name gemappt');
    im5_ok(($buhlMap['customer_number'] ?? null) !== null, 'Buhl: customer_number gemappt');
    im5_ok(($buhlMap['street'] ?? null) !== null, 'Buhl: street gemappt');
    im5_ok(($buhlMap['phone_1'] ?? null) !== null, 'Buhl: phone_1 gemappt');
    im5_ok(($buhlData['customer_number'] ?? '') === 'BUHL-001', 'Buhl: Kd-Nr. gelesen');
    im5_ok(($buhlData['first_name'] ?? '') === 'Erika', 'Buhl: Vorname gelesen');
    im5_ok(str_contains((string) ($buhlData['email'] ?? ''), 'erika.buhl@'), 'Buhl: E-Mail gelesen');

    $buhlMapBare = InstallCsvHelper::mapColumns($buhlHeader, $baseContactAliases);
    im5_ok(($buhlMapBare['customer_number'] ?? null) === null, 'Ohne Buhl-Aliasse: Kd-Nr. ungemappt');
    im5_ok(($buhlMapBare['street'] ?? null) === null, 'Ohne Buhl-Aliasse: Anschrift ungemappt');
    im5_ok(($buhlMapBare['phone_1'] ?? null) === null, 'Ohne Buhl-Aliasse: Mobiltelefon ungemappt');
}

if ($fail > 0) {
    fwrite(STDERR, "install-im5-source-presets-selftest FAIL ({$fail})\n");
    exit(1);
}

echo "install-im5-source-presets-selftest OK (IM5)\n";
exit(0);
