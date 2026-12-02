<?php
declare(strict_types=1);

/**
 * BI3a — Selftest Lücken-Logik + Filter-Labels (ohne Live-DB).
 *
 * Usage: php bin/voucher-import-review-bi3a-selftest.php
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

$ok(class_exists('VoucherImportReviewService'), 'Klasse geladen');
$ok(VoucherImportReviewService::FILTER_PARAM === 'import_gap', 'Filter-Param import_gap');
$ok(
    VoucherImportReviewService::sanitizeGapFilter('CONTACT') === VoucherImportReviewService::GAP_CONTACT,
    'sanitizeGapFilter contact'
);
$ok(
    VoucherImportReviewService::sanitizeGapFilter('nonsense') === VoucherImportReviewService::GAP_ANY,
    'sanitizeGapFilter Fallback any'
);
$ok(
    VoucherImportReviewService::sanitizeGapFilter('') === VoucherImportReviewService::GAP_ANY,
    'sanitizeGapFilter leer → any'
);

$ok(
    VoucherImportReviewService::sourceLabel(VoucherDraftImportService::SOURCE_CRM) === 'CRM-Import',
    'sourceLabel CRM'
);
$ok(
    VoucherImportReviewService::sourceLabel(VoucherDraftImportService::SOURCE_INSTALL) === 'Installation',
    'sourceLabel Install'
);
$ok(
    !str_contains(VoucherImportReviewService::sourceLabel(VoucherDraftImportService::SOURCE_CRM), 'BI3'),
    'keine Plan-Codes in sourceLabel'
);

$fullGaps = VoucherImportReviewService::gapsForRow([
    'contact_id' => null,
    'gross_amount' => 0,
    'net_amount' => 0,
    'voucher_date' => '2026-12-02',
    'created_at' => '2026-12-02 10:00:00',
    'file_count' => 0,
]);
$ok($fullGaps['contact'] === true, 'Lücke Kontakt');
$ok($fullGaps['amount'] === true, 'Lücke Betrag');
$ok($fullGaps['date'] === true, 'Lücke Datum (Import-Tag = Belegdatum)');
$ok($fullGaps['file'] === true, 'Lücke Datei');
$ok($fullGaps['has_any'] === true, 'has_any bei allen Lücken');
$ok(in_array('Kontakt fehlt', $fullGaps['labels'], true), 'Label Kontakt fehlt');
$ok(in_array('Betrag fehlt', $fullGaps['labels'], true), 'Label Betrag fehlt');
$ok(in_array('Datum prüfen', $fullGaps['labels'], true), 'Label Datum prüfen');
$ok(in_array('Datei fehlt', $fullGaps['labels'], true), 'Label Datei fehlt');
foreach ($fullGaps['labels'] as $label) {
    $ok(!str_contains($label, 'BI3'), 'kein Plan-Code in Label: ' . $label);
}

$filled = VoucherImportReviewService::gapsForRow([
    'contact_id' => 12,
    'gross_amount' => 119.0,
    'net_amount' => 100.0,
    'voucher_date' => '2026-11-15',
    'created_at' => '2026-12-02 10:00:00',
    'file_count' => 1,
]);
$ok($filled['has_any'] === false, 'keine Lücken wenn Felder gesetzt');
$ok($filled['labels'] === [], 'leere Labels wenn vollständig');

$ok(
    VoucherImportReviewService::isDateGap('', '2026-12-02 10:00:00') === true,
    'leeres Datum = Lücke'
);
$ok(
    VoucherImportReviewService::isDateGap('2026-12-02', '2026-12-02 18:00:00') === true,
    'gleicher Kalendertag = Lücke'
);
$ok(
    VoucherImportReviewService::isDateGap('2026-11-01', '2026-12-02 18:00:00') === false,
    'anderes Datum = keine Lücke'
);

$opts = VoucherImportReviewService::gapFilterOptions();
$ok(count($opts) === 5, '5 Filter-Optionen');
$labels = array_map(static fn (array $o): string => (string) ($o['label'] ?? ''), $opts);
foreach ($labels as $label) {
    $ok($label !== '' && !str_contains($label, 'BI3'), 'Endnutzer-Filterlabel: ' . $label);
}

$ok(
    VoucherImportReviewService::importSources() === [
        VoucherDraftImportService::SOURCE_CRM,
        VoucherDraftImportService::SOURCE_INSTALL,
    ],
    'Import-Quellen CRM + Install'
);

$partialPath = DG_ROOT . '/views/partials/belege-import-review.php';
$ok(is_file($partialPath), 'Partial belege-import-review.php vorhanden');
$partialSrc = (string) file_get_contents($partialPath);
$ok(
    str_contains($partialSrc, 'VoucherDraftImportService::userPhraseReviewDrafts')
        || str_contains($partialSrc, 'Importierte Entwürfe prüfen'),
    'Partial-Titel Endnutzer'
);
$ok(!str_contains($partialSrc, 'BI3a'), 'kein Plan-Code im Partial');
$ok(str_contains($partialSrc, 'dg-table__actions-group'), 'Aktionsgruppe Katalog');
$ok(str_contains($partialSrc, 'dg-button dg-button--small'), 'Öffnen-Button Katalog');
$ok(str_contains($partialSrc, 'dg-form-actions') || str_contains($partialSrc, 'dg-field--actions'), 'Filter-Aktionen Katalog');
$ok(str_contains($partialSrc, 'Öffnen'), 'Öffnen-Link vorhanden');

$viewSrc = (string) file_get_contents(DG_ROOT . '/views/modules/buchhaltung-belege.php');
$ok(str_contains($viewSrc, 'partials/belege-import-review'), 'Belege-View bindet Partial ein');
$ok(str_contains($viewSrc, '#dg-belege-import-review'), 'Flash-Link zur Review-Liste');

if ($fail > 0) {
    fwrite(STDERR, "BI3a Selftest: {$fail} Fehler\n");
    exit(1);
}

echo "BI3a Selftest: OK\n";
exit(0);
