<?php
declare(strict_types=1);

/**
 * BI6b — Selftest Konto-/Steuer-Hinweis (ohne Live-DB / ohne Writes).
 *
 * Usage: php bin/voucher-account-tax-suggest-bi6b-selftest.php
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

$ok(class_exists('VoucherAccountTaxSuggestService'), 'Klasse geladen');
$ok(VoucherAccountTaxSuggestService::API_ACTION === 'account_tax_suggest', 'API_ACTION');
$ok(method_exists('VoucherApi', 'handle'), 'VoucherApi handle');

$ok(VoucherAccountTaxSuggestService::normalizeAnalyzedTaxRate(19) === 19, 'Tax 19 ok');
$ok(VoucherAccountTaxSuggestService::normalizeAnalyzedTaxRate(7) === 7, 'Tax 7 ok');
$ok(VoucherAccountTaxSuggestService::normalizeAnalyzedTaxRate(0) === 0, 'Tax 0 ok');
$ok(VoucherAccountTaxSuggestService::normalizeAnalyzedTaxRate('19 %') === 19, 'Tax String 19 %');
$ok(VoucherAccountTaxSuggestService::normalizeAnalyzedTaxRate(20) === null, 'Tax 20 kein Fallback');
$ok(VoucherAccountTaxSuggestService::normalizeAnalyzedTaxRate('') === null, 'Tax leer → null');
$ok(VoucherAccountTaxSuggestService::normalizeAnalyzedTaxRate(null) === null, 'Tax null → null');
$ok(VoucherTaxKeys::sanitizeTaxRate(20) === 19, 'sanitizeTaxRate fällt auf 19 — darf nicht als Analyse gelten');

$income = VoucherAccountTaxSuggestService::buildSuggestion(
    'income',
    19,
    'skr03',
    ['account_number' => '8400', 'name' => 'Erlöse 19 %'],
    [
        ['account_number' => '8400', 'name' => 'Erlöse 19 %'],
        ['account_number' => '8401', 'name' => 'Sonstige Erlöse 19 %'],
    ]
);
$ok(($income['account']['number'] ?? null) === '8400', 'Einnahme: revenue_default 8400');
$ok(($income['account']['match_key'] ?? null) === VoucherAccountTaxSuggestService::MATCH_REVENUE_DEFAULT, 'match_key revenue_default');
$ok($income['tax_rate'] === 19, 'Einnahme: Steuersatz aus Analyse');
$ok($income['tax_source'] === VoucherAccountTaxSuggestService::TAX_SOURCE_ANALYSIS, 'tax_source analysis');
$ok($income['account_candidates'] === [], 'Einnahme eindeutig: keine Kandidatenliste');

$expenseUnique = VoucherAccountTaxSuggestService::buildSuggestion(
    'expense',
    7,
    'skr03',
    null,
    [['account_number' => '3400', 'name' => 'Wareneingang 7 %']]
);
$ok(($expenseUnique['account']['number'] ?? null) === '3400', 'Aufwand: einziges tax-Konto');
$ok(
    ($expenseUnique['account']['match_key'] ?? null) === VoucherAccountTaxSuggestService::MATCH_TAX_FILTERED_UNIQUE,
    'match_key tax_filtered_unique'
);

$expenseAmbiguous = VoucherAccountTaxSuggestService::buildSuggestion(
    'expense',
    19,
    'skr03',
    null,
    [
        ['account_number' => '3401', 'name' => 'Wareneingang 19 %'],
        ['account_number' => '4930', 'name' => 'Bürobedarf 19 %'],
        ['account_number' => '4980', 'name' => 'Sonstiger Aufwand 19 %'],
    ]
);
$ok($expenseAmbiguous['account'] === null, 'Aufwand mehrdeutig: kein Auto-Pick');
$ok(count($expenseAmbiguous['account_candidates']) === 3, 'Aufwand mehrdeutig: Kandidaten');
$ok(
    str_contains($expenseAmbiguous['hints']['account'], 'Mehrere passende Konten'),
    'Hinweis mehrdeutig'
);
$ok(
    ($expenseAmbiguous['account_candidates'][0]['number'] ?? '') === '3401',
    'Kandidaten nicht nach kleinster Nummer umsortiert erzwingen — Reihenfolge Eingabe'
);

$empty = VoucherAccountTaxSuggestService::buildSuggestion('expense', null, 'skr03', null, []);
$ok($empty['tax_rate'] === null, 'ohne Analyse: kein Steuersatz');
$ok($empty['account'] === null, 'ohne Analyse: kein Konto');
$ok($empty['hints']['tax'] === VoucherAccountTaxSuggestService::HINT_TAX_CHECK, 'Hinweis Steuersatz prüfen');
$ok($empty['hints']['account'] === VoucherAccountTaxSuggestService::HINT_ACCOUNT_CHOOSE, 'Hinweis Konto wählen');

$fromAccount = VoucherAccountTaxSuggestService::buildSuggestion(
    'expense',
    null,
    'skr03',
    null,
    [['account_number' => '4930', 'name' => 'Bürobedarf 19 %']]
);
// ohne Steuersatz keine tax-filtered Stufe → kein Konto aus Liste
$ok($fromAccount['account'] === null, 'ohne Steuersatz: keine tax-filtered Vorauswahl');

$inferTax = VoucherAccountTaxSuggestService::buildSuggestion(
    'income',
    null,
    'skr03',
    ['account_number' => '8400', 'name' => 'Erlöse 19 %'],
    []
);
// ohne Steuersatz greift revenue_default nicht
$ok($inferTax['account'] === null, 'ohne Steuersatz: kein revenue_default');

$withAccountThenTax = VoucherAccountTaxSuggestService::buildSuggestion(
    'expense',
    19,
    'skr03',
    null,
    [['account_number' => '4980', 'name' => 'Sonstiger Aufwand 19 %']]
);
$ok($withAccountThenTax['tax_rate'] === 19, 'Steuersatz bleibt Analyse');
$ok($withAccountThenTax['tax_source'] === VoucherAccountTaxSuggestService::TAX_SOURCE_ANALYSIS, 'Quelle Analyse');

foreach (
    [
        $income['hints']['tax'],
        $income['hints']['account'],
        $expenseAmbiguous['hints']['account'],
        $empty['hints']['tax'],
        $empty['hints']['account'],
        VoucherAccountTaxSuggestService::HINT_TAX_CHECK,
        VoucherAccountTaxSuggestService::HINT_ACCOUNT_CHOOSE,
        VoucherAccountTaxSuggestService::HINT_ACCOUNT_AMBIGUOUS,
    ] as $text
) {
    $ok(!str_contains((string) $text, 'BI6'), 'kein Plan-Code in Hinweis: ' . $text);
}

$noDb = VoucherAccountTaxSuggestService::suggest('expense', 19, 'skr03');
$ok(is_array($noDb), 'suggest() liefert Array auch ohne/mit DB');
$ok(array_key_exists('account', $noDb), 'suggest() hat account-Key');
$ok(array_key_exists('tax_rate', $noDb), 'suggest() hat tax_rate-Key');

if ($fail > 0) {
    echo "FAIL count={$fail}\n";
    exit(1);
}

echo "ALL OK\n";
exit(0);
