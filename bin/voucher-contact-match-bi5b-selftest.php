<?php
declare(strict_types=1);

/**
 * BI5b — Selftest Kontakt-Match (ohne Live-DB).
 *
 * Usage: php bin/voucher-contact-match-bi5b-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

$fail = 0;
$ok = static function (bool $cond, string $msg) use (&$fail): void {
    if ($cond) {
        echo "OK: {$msg}\n";
        return;
    }
    echo "FAIL: {$msg}\n";
    $fail++;
};

$ok(class_exists('VoucherContactMatchService'), 'Klasse geladen');
$ok(VoucherContactMatchService::API_ACTION === 'contact_match', 'API_ACTION contact_match');
$ok(
    VoucherContactMatchService::normalizeVatId('de 123.456-789') === 'DE123456789',
    'normalizeVatId Spaces/Punkte/Bindestriche'
);
$ok(
    VoucherContactMatchService::normalizeName("  Acme   GmbH  ") === 'acme gmbh',
    'normalizeName collapse + lower'
);
$ok(
    VoucherContactMatchService::normalizeSupplierNumber('  L-100  ') === 'L-100',
    'normalizeSupplierNumber trim'
);
$ok(
    VoucherContactMatchService::matchKeyLabel(VoucherContactMatchService::KEY_VAT_ID) === 'USt-IdNr.',
    'Label USt-IdNr.'
);
$ok(
    !str_contains(VoucherContactMatchService::HINT_EMPTY, 'BI5'),
    'kein Plan-Code in HINT_EMPTY'
);

$contacts = [
    [
        'id' => 1,
        'company_name' => 'Acme GmbH',
        'display_name' => '',
        'first_name' => '',
        'last_name' => '',
        'vat_id' => 'DE123456789',
        'supplier_number' => 'L-100',
    ],
    [
        'id' => 2,
        'company_name' => 'Acme GmbH',
        'display_name' => 'Acme Duplikat',
        'first_name' => '',
        'last_name' => '',
        'vat_id' => 'DE 123 456 789',
        'supplier_number' => 'L-200',
    ],
    [
        'id' => 3,
        'company_name' => '',
        'display_name' => 'Büro Schmidt',
        'first_name' => 'Anna',
        'last_name' => 'Schmidt',
        'vat_id' => '',
        'supplier_number' => 'L-300',
    ],
    [
        'id' => 4,
        'company_name' => 'Beta AG',
        'display_name' => '',
        'first_name' => '',
        'last_name' => '',
        'vat_id' => 'DE999999999',
        'supplier_number' => 'L-100',
    ],
];

$byVat = VoucherContactMatchService::suggest(
    ['vat_id' => 'de-123.456.789', 'name' => 'Beta AG', 'supplier_number' => 'L-300'],
    $contacts
);
$ok($byVat['match_key'] === VoucherContactMatchService::KEY_VAT_ID, 'Stufe 1 USt-IdNr. gewinnt vor Name');
$ok(count($byVat['items']) === 2, 'USt-IdNr. Mehrdeutigkeit = 2 Treffer');
$ok($byVat['ambiguous'] === true, 'ambiguous bei ≥2');
$ok(($byVat['items'][0]['id'] ?? 0) === 1, 'erster USt-Treffer id 1');
$ok(($byVat['items'][0]['match_key'] ?? '') === 'vat_id', 'item.match_key vat_id');
$ok(str_contains((string) ($byVat['items'][0]['meta'] ?? ''), 'USt-IdNr.'), 'meta mit USt-IdNr.');

$byName = VoucherContactMatchService::suggest(
    ['vat_id' => '', 'name' => 'büro schmidt', 'supplier_number' => 'L-100'],
    $contacts
);
$ok($byName['match_key'] === VoucherContactMatchService::KEY_NAME, 'Stufe 2 Name wenn keine USt');
$ok(count($byName['items']) === 1, 'exakter Name ein Treffer');
$ok(($byName['items'][0]['id'] ?? 0) === 3, 'Name-Treffer id 3');
$ok($byName['ambiguous'] === false, 'nicht ambiguous bei 1');

$byPerson = VoucherContactMatchService::suggest(
    ['name' => 'Anna Schmidt'],
    $contacts
);
$ok(($byPerson['items'][0]['id'] ?? 0) === 3, 'Vor+Nachname exakt');

$noFuzzy = VoucherContactMatchService::suggest(['name' => 'Acme'], $contacts);
$ok($noFuzzy['items'] === [] && $noFuzzy['hint'] === VoucherContactMatchService::HINT_EMPTY, 'kein Teilstring/Fuzzy');

$bySup = VoucherContactMatchService::suggest(
    ['supplier_number' => 'L-100'],
    $contacts
);
$ok($bySup['match_key'] === VoucherContactMatchService::KEY_SUPPLIER_NUMBER, 'Stufe 3 Lieferantennummer');
$ok(count($bySup['items']) === 2, 'LiefNr. alle Treffer (kein LIMIT 1)');
$ids = array_map(static fn (array $i): int => (int) $i['id'], $bySup['items']);
$ok($ids === [1, 4], 'LiefNr. ids 1 und 4');

$empty = VoucherContactMatchService::suggest([], $contacts);
$ok($empty['items'] === [] && $empty['hint'] === VoucherContactMatchService::HINT_EMPTY, 'leere Eingaben → Hinweis');

$ok(
    VoucherContactMatchService::contactLabel([
        'company_name' => 'Firma',
        'display_name' => 'Anzeige',
        'first_name' => 'A',
        'last_name' => 'B',
    ]) === 'Firma',
    'Label bevorzugt company_name'
);

$apiSrc = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherApi.php');
$ok(str_contains($apiSrc, 'VoucherContactMatchService::API_ACTION'), 'VoucherApi hängt contact_match');
$ok(str_contains($apiSrc, 'handleContactMatch'), 'VoucherApi handleContactMatch');

$formSrc = (string) file_get_contents(DG_ROOT . '/views/modules/buchhaltung-beleg-form.php');
$ok(str_contains($formSrc, 'dg-voucher-contact-match'), 'Form: Match-Bereich');
$ok(!str_contains($formSrc, 'BI5b'), 'kein Plan-Code in Form');
$ok(str_contains($formSrc, 'Kontaktvorschlag prüfen'), 'Form: Button Endnutzertext');

$jsSrc = (string) file_get_contents(DG_ROOT . '/assets/js/buchhaltung-belege.js');
$ok(str_contains($jsSrc, 'contact_match'), 'JS ruft contact_match');
$ok(str_contains($jsSrc, 'dgVoucherContactMatch'), 'JS Export dgVoucherContactMatch');

$importSrc = (string) file_get_contents(DG_ROOT . '/assets/js/buchhaltung-import.mjs');
$ok(str_contains($importSrc, 'dgVoucherContactMatch'), 'Import-Apply triggert Match');

$autoloadSrc = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
$ok(str_contains($autoloadSrc, 'VoucherContactMatchService'), 'autoload Map');

if ($fail > 0) {
    echo "FAILED: {$fail}\n";
    exit(1);
}
echo "ALL OK\n";
exit(0);
