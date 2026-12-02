<?php
declare(strict_types=1);

/**
 * BI3b — Selftest Review-Aktionen (geprüft / ausblenden / wieder anzeigen), ohne Live-DB-Zwang.
 *
 * Usage: php bin/voucher-import-review-bi3b-selftest.php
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
$ok(VoucherImportReviewService::STATUS_PARAM === 'import_review', 'Status-Param import_review');
$ok(VoucherImportReviewService::ACTION_MARK === 'import_review_mark', 'ACTION_MARK');
$ok(VoucherImportReviewService::ACTION_HIDE === 'import_review_hide', 'ACTION_HIDE');
$ok(VoucherImportReviewService::ACTION_REOPEN === 'import_review_reopen', 'ACTION_REOPEN');

$ok(
    VoucherImportReviewService::sanitizeStatusFilter('REVIEWED') === VoucherImportReviewService::STATUS_REVIEWED,
    'sanitizeStatusFilter reviewed'
);
$ok(
    VoucherImportReviewService::sanitizeStatusFilter('hidden') === VoucherImportReviewService::STATUS_HIDDEN,
    'sanitizeStatusFilter hidden'
);
$ok(
    VoucherImportReviewService::sanitizeStatusFilter('nonsense') === VoucherImportReviewService::STATUS_OPEN,
    'sanitizeStatusFilter Fallback open'
);
$ok(
    VoucherImportReviewService::sanitizeStatusFilter('') === VoucherImportReviewService::STATUS_OPEN,
    'sanitizeStatusFilter leer → open'
);

$ok(VoucherImportReviewService::statusLabel('open') === 'Offen', 'statusLabel Offen');
$ok(VoucherImportReviewService::statusLabel('reviewed') === 'Geprüft', 'statusLabel Geprüft');
$ok(VoucherImportReviewService::statusLabel('hidden') === 'Ausgeblendet', 'statusLabel Ausgeblendet');
foreach (['open', 'reviewed', 'hidden'] as $st) {
    $ok(!str_contains(VoucherImportReviewService::statusLabel($st), 'BI3'), 'kein Plan-Code in statusLabel: ' . $st);
}

$ok(
    VoucherImportReviewService::reviewStatusForRow([]) === VoucherImportReviewService::STATUS_OPEN,
    'leere Zeile → open'
);
$ok(
    VoucherImportReviewService::reviewStatusForRow(['import_reviewed_at' => '2026-12-02 10:00:00'])
        === VoucherImportReviewService::STATUS_REVIEWED,
    'reviewed_at → reviewed'
);
$ok(
    VoucherImportReviewService::reviewStatusForRow([
        'import_reviewed_at' => '2026-12-02 10:00:00',
        'import_hidden_at' => '2026-12-02 11:00:00',
    ]) === VoucherImportReviewService::STATUS_HIDDEN,
    'hidden_at hat Vorrang'
);

$statusOpts = VoucherImportReviewService::statusFilterOptions();
$ok(count($statusOpts) === 3, '3 Status-Filter');
foreach ($statusOpts as $opt) {
    $label = (string) ($opt['label'] ?? '');
    $ok($label !== '' && !str_contains($label, 'BI3'), 'Endnutzer-Statuslabel: ' . $label);
}

$ok(method_exists('VoucherImportReviewService', 'markReviewed'), 'markReviewed');
$ok(method_exists('VoucherImportReviewService', 'hideFromReview'), 'hideFromReview');
$ok(method_exists('VoucherImportReviewService', 'reopen'), 'reopen');

$migrationPath = DG_ROOT . '/database/migrations/170_voucher_import_review.sql';
$ok(is_file($migrationPath), 'Migration 170 vorhanden');
$migSrc = (string) file_get_contents($migrationPath);
$ok(str_contains($migSrc, 'import_reviewed_at'), 'Migration import_reviewed_at');
$ok(str_contains($migSrc, 'import_hidden_at'), 'Migration import_hidden_at');
$ok(!str_contains(strtolower($migSrc), 'is_draft = 0'), 'Migration bucht nicht (kein is_draft=0)');

$runnerSrc = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
$ok(str_contains($runnerSrc, '170_voucher_import_review.sql'), 'MigrationRunner kennt 170');

$partialPath = DG_ROOT . '/views/partials/belege-import-review.php';
$ok(is_file($partialPath), 'Partial vorhanden');
$partialSrc = (string) file_get_contents($partialPath);
$ok(str_contains($partialSrc, 'Geprüft'), 'Button-Text Geprüft');
$ok(str_contains($partialSrc, 'Ausblenden'), 'Button-Text Ausblenden');
$ok(str_contains($partialSrc, 'Wieder anzeigen'), 'Button-Text Wieder anzeigen');
$ok(str_contains($partialSrc, 'ohne zu buchen'), 'Hinweis ohne Buchung');
$ok(str_contains($partialSrc, 'dg-inline-form'), 'Inline-Form Katalog');
$ok(str_contains($partialSrc, 'dg-table__actions-group'), 'Aktionsgruppe Katalog');
$ok(str_contains($partialSrc, 'VoucherImportReviewService::ACTION_MARK'), 'ACTION_MARK im Partial');
$ok(str_contains($partialSrc, 'VoucherImportReviewService::ACTION_HIDE'), 'ACTION_HIDE im Partial');
$ok(str_contains($partialSrc, 'VoucherImportReviewService::ACTION_REOPEN'), 'ACTION_REOPEN im Partial');
$ok(!str_contains($partialSrc, 'BI3b') && !str_contains($partialSrc, 'BI3'), 'kein Plan-Code im Partial');

$indexSrc = (string) file_get_contents(DG_ROOT . '/index.php');
$ok(str_contains($indexSrc, 'VoucherImportReviewService::markReviewed'), 'POST markReviewed verdrahtet');
$ok(str_contains($indexSrc, 'VoucherImportReviewService::hideFromReview'), 'POST hideFromReview verdrahtet');
$ok(str_contains($indexSrc, 'VoucherImportReviewService::reopen'), 'POST reopen verdrahtet');
$ok(str_contains($indexSrc, 'nicht gebucht'), 'Flash-Text ohne Buchung');

$viewSrc = (string) file_get_contents(DG_ROOT . '/views/modules/buchhaltung-belege.php');
$ok(str_contains($viewSrc, "'canEdit' => \$canEdit"), 'Partial erhält canEdit');

$svcSrc = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherImportReviewService.php');
$ok(str_contains($svcSrc, 'AuditLog::record'), 'Audit-Protokoll bei Review-Aktion');
$ok(str_contains($svcSrc, "'booked' => false"), 'Audit booked=false');
$ok(!preg_match('/is_draft\s*=\s*0/', $svcSrc), 'Service setzt is_draft nicht auf 0');

if (Database::isConfigured()) {
    try {
        MigrationRunner::runPending();
        $ok(
            class_exists('Database') && method_exists('MigrationRunner', 'runPending'),
            'MigrationRunner erreichbar mit DB'
        );
        $list = VoucherImportReviewService::listImportDrafts(['limit' => 5]);
        $ok(isset($list['status_filter'], $list['status_counts']), 'listImportDrafts liefert Status-Felder');
        $ok(is_array($list['status_counts'] ?? null), 'status_counts Array');
    } catch (Throwable $e) {
        $ok(false, 'DB-Pfad: ' . $e->getMessage());
    }
} else {
    echo "SKIP: keine Instanz-DB — reine Code-Checks\n";
}

if ($fail > 0) {
    fwrite(STDERR, "BI3b Selftest: {$fail} Fehler\n");
    exit(1);
}

echo "BI3b Selftest: OK\n";
exit(0);
