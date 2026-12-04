<?php
declare(strict_types=1);

/**
 * BI9d — Selftest ohne Live-DB-Write: Commit-Plan, Bestätigungsregeln, Mapping, kein Auto-Commit.
 *
 * Usage: php bin/datev-extf-booking-bi9d-selftest.php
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

$ok(class_exists('DatevExtfBookingImportService'), 'Klasse geladen');
$ok(DatevExtfBookingImportService::LEDGER_SOURCE === 'datev_extf', 'LEDGER_SOURCE');
$ok(method_exists('DatevExtfBookingImportService', 'buildCommitPlan'), 'buildCommitPlan');
$ok(method_exists('DatevExtfBookingImportService', 'assertCommitAllowed'), 'assertCommitAllowed');
$ok(method_exists('DatevExtfBookingImportService', 'commitFromFile'), 'commitFromFile');
$ok(method_exists('DatevExtfBookingImportService', 'rowIsCommitable'), 'rowIsCommitable');
$ok(!str_contains(DatevExtfBookingImportService::userPhraseCommitConfirm(), 'BI9'), 'keine Plan-Codes Phrase');
$ok(!str_contains(DatevExtfBookingImportService::userMessageCommitted(2, 1), 'BI9'), 'keine Plan-Codes Message');

$ok(DatevExtfBookingImportService::rowIsCommitable([
    'import_candidate' => true,
    'account_exists' => true,
    'contra_exists' => true,
    'account_number' => '8400',
    'contra_account' => '10000',
    'side' => 'debit',
    'amount' => 119.0,
    'posting_date' => '2026-03-15',
]), 'commitable ok');

$ok(!DatevExtfBookingImportService::rowIsCommitable([
    'import_candidate' => true,
    'account_exists' => false,
    'contra_exists' => true,
    'account_number' => '9999',
    'contra_account' => '10000',
    'side' => 'debit',
    'amount' => 10.0,
    'posting_date' => '2026-03-15',
]), 'Konto fehlt blockiert');

$ok(!DatevExtfBookingImportService::rowIsCommitable([
    'import_candidate' => true,
    'account_exists' => true,
    'contra_exists' => true,
    'account_number' => '8400',
    'contra_account' => '',
    'side' => 'debit',
    'amount' => 10.0,
    'posting_date' => '2026-03-15',
]), 'Gegenkonto leer blockiert');

$previewOk = [
    'ok' => true,
    'filename' => 'demo-extf.csv',
    'content_hash' => str_repeat('a', 64),
    'consultant_match' => true,
    'client_match' => true,
    'rows' => [
        [
            'line' => 3,
            'import_candidate' => true,
            'account_exists' => true,
            'contra_exists' => true,
            'account_number' => '8400',
            'contra_account' => '10000',
            'side' => 'debit',
            'amount' => 119.0,
            'tax_key' => '3',
            'tax_key_known' => true,
            'posting_date' => '2026-03-15',
            'document_field1' => 'RE-100',
            'document_field2' => '',
            'description' => 'Erlöse Demo',
        ],
        [
            'line' => 4,
            'import_candidate' => true,
            'account_exists' => true,
            'contra_exists' => true,
            'account_number' => '10000',
            'contra_account' => '8400',
            'side' => 'credit',
            'amount' => 119.0,
            'tax_key' => '3',
            'tax_key_known' => true,
            'posting_date' => '2026-03-15',
            'document_field1' => 'RE-100',
            'document_field2' => '',
            'description' => 'Gegenbuchung',
        ],
        [
            'line' => 5,
            'import_candidate' => true,
            'account_exists' => false,
            'contra_exists' => true,
            'account_number' => '9999',
            'contra_account' => '8400',
            'side' => 'debit',
            'amount' => 10.0,
            'tax_key' => '',
            'tax_key_known' => null,
            'posting_date' => '2026-03-16',
            'document_field1' => 'RE-GAP',
            'document_field2' => '',
            'description' => 'fehlt',
        ],
    ],
];

$plan = DatevExtfBookingImportService::buildCommitPlan($previewOk);
$ok($plan['ok'] === true, 'Commit-Plan ok (Gap-Zeile übersprungen)');
$ok((int) ($plan['stats']['commitable'] ?? 0) === 2, '2 übernehmbar');
$ok((int) ($plan['stats']['skipped'] ?? 0) === 1, '1 übersprungen');
$ok(($plan['stats']['balanced'] ?? false) === true, 'ausgeglichen');
$ok(empty($plan['requires_mismatch_confirm']), 'kein Mismatch');
$ok(($plan['lines'][0]['posting_date'] ?? '') === '2026-03-15', 'posting_date gemappt');
$ok(($plan['lines'][0]['document_field1'] ?? '') === 'RE-100', 'Belegfeld gemappt');

$unknownBu = $previewOk;
$unknownBu['rows'][0]['tax_key'] = '77';
$unknownBu['rows'][0]['tax_key_known'] = false;
$planBu = DatevExtfBookingImportService::buildCommitPlan($unknownBu);
$ok(($planBu['lines'][0]['tax_key'] ?? 'x') === '', 'unbekannter BU nicht übernommen');

$mismatchPreview = $previewOk;
$mismatchPreview['consultant_match'] = false;
$mismatchPreview['client_match'] = true;
$planMis = DatevExtfBookingImportService::buildCommitPlan($mismatchPreview);
$ok(!empty($planMis['requires_mismatch_confirm']), 'Mismatch-Confirm nötig');

$threw = false;
try {
    DatevExtfBookingImportService::assertCommitAllowed($planMis, []);
} catch (InvalidArgumentException $e) {
    $threw = true;
    $ok(str_contains($e->getMessage(), 'weicht ab'), 'Mismatch-Fehlertext');
}
$ok($threw, 'ohne Confirm blockiert');

DatevExtfBookingImportService::assertCommitAllowed($planMis, ['confirm_mismatch' => true]);
$ok(true, 'mit Confirm erlaubt');

$unbalanced = $previewOk;
unset($unbalanced['rows'][1]);
$planUnbal = DatevExtfBookingImportService::buildCommitPlan($unbalanced);
$ok(empty($planUnbal['ok']), 'unbalanciert blockiert');

// ManualLedger: per-line posting_date + document_field2 in Signatur
$refMl = new ReflectionClass('ManualLedgerService');
$srcMl = (string) file_get_contents($refMl->getFileName() ?: '');
$ok(str_contains($srcMl, 'posting_date'), 'ManualLedger posting_date');
$ok(str_contains($srcMl, 'document_field2'), 'ManualLedger document_field2');
$ok(str_contains($srcMl, 'assertLinesInFiscalYear'), 'Fiscal-Year-Check');

$view = (string) file_get_contents(DG_ROOT . '/views/partials/datev-extf-booking-import.php');
$ok(str_contains($view, 'crm_datev_extf_commit'), 'Commit-POST in UI');
$ok(str_contains($view, 'confirm_mismatch'), 'Mismatch-Checkbox');
$ok(str_contains($view, 'confirm_duplicate'), 'Duplikat-Checkbox');
$viewVisible = preg_replace('/<\?php[\s\S]*?\?>/', '', $view) ?? $view;
$ok(!str_contains($viewVisible, 'BI9'), 'keine Plan-Codes im sichtbaren UI');
$ok(str_contains($view, 'dg-form-actions'), 'Form-Actions');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
$ok(str_contains($index, 'crm_datev_extf_commit'), 'Commit-Handler');
$ok(str_contains($index, 'commitPending'), 'commitPending-Aufruf');

$svc = (string) file_get_contents((new ReflectionClass('DatevExtfBookingImportService'))->getFileName() ?: '');
$ok(str_contains($svc, 'AuditLog::record'), 'Audit-Protokoll');
$ok(str_contains($svc, 'datev_extf_booking_imported'), 'Audit-Action');
$ok(str_contains($svc, 'ManualLedgerService::createBatch'), 'Write nur über ManualLedger');
$ok(!str_contains($svc, 'createDraft'), 'kein Beleg-Entwurf');

if ($fail > 0) {
    fwrite(STDERR, "BI9d Selftest: {$fail} Fehler\n");
    exit(1);
}

echo "BI9d Selftest: PASS\n";
exit(0);
