<?php
declare(strict_types=1);

/**
 * BI3c — Dev-Smoke Review-Liste:
 *   1) nach Import: Lücken sichtbar
 *   2) nach manuellem Ausfüllen: aus offener Lücken-Liste weg
 *   3) Geprüft / Ausblenden / Wieder anzeigen (ohne Buchung)
 *
 * Usage (Instanz mit DB, z. B. ganz-om.de):
 *   php bin/voucher-import-review-bi3c-smoke.php
 *   php bin/voucher-import-review-bi3c-smoke.php --cleanup
 */

require dirname(__DIR__) . '/bootstrap.php';

$cleanupOnly = in_array('--cleanup', $argv ?? [], true);
$doCleanup = $cleanupOnly || in_array('--cleanup-after', $argv ?? [], true);

function bi3c_ok(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

bi3c_ok(Database::isConfigured(), 'Datenbank konfiguriert');
bi3c_ok(class_exists('VoucherImportReviewService'), 'VoucherImportReviewService geladen');
bi3c_ok(class_exists('VoucherDraftImportService'), 'VoucherDraftImportService geladen');
bi3c_ok(defined('VoucherImportReviewService::STATUS_OPEN'), 'STATUS_OPEN vorhanden (BI3b)');
bi3c_ok(method_exists('VoucherImportReviewService', 'markReviewed'), 'markReviewed vorhanden');

$marker = 'BI3c-Smoke';
$pdo = Database::pdo();
MigrationRunner::runPending();

// Spalten aus Migration 170
$colStmt = $pdo->query("SHOW COLUMNS FROM dg_vouchers LIKE 'import_reviewed_at'");
bi3c_ok($colStmt !== false && $colStmt->fetch() !== false, 'Spalte import_reviewed_at (Migration 170)');
$colStmt = $pdo->query("SHOW COLUMNS FROM dg_vouchers LIKE 'import_hidden_at'");
bi3c_ok($colStmt !== false && $colStmt->fetch() !== false, 'Spalte import_hidden_at (Migration 170)');

if ($cleanupOnly) {
    $stmt = $pdo->prepare(
        'SELECT id FROM dg_vouchers WHERE is_draft = 1 AND notes LIKE :m ORDER BY id'
    );
    $stmt->execute(['m' => '%' . $marker . '%']);
    $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    foreach ($ids as $id) {
        VoucherFileStorage::deleteAllForVoucher($id);
        $pdo->prepare('DELETE FROM dg_vouchers WHERE id = :id')->execute(['id' => $id]);
    }
    echo 'CLEANUP: ' . count($ids) . " Smoke-Entwürfe entfernt.\n";
    exit(0);
}

$contactId = (int) ($pdo->query('SELECT id FROM dg_contacts ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 0);
bi3c_ok($contactId > 0, 'Mindestens 1 Kontakt in DB (id=' . $contactId . ')');

$tmp = sys_get_temp_dir() . '/dg-bi3c-' . bin2hex(random_bytes(4));
bi3c_ok(@mkdir($tmp, 0755, true) || is_dir($tmp), 'Temp-Verzeichnis');

$fixtures = [
    ['name' => 'bi3c-luecken.pdf', 'body' => "%PDF-1.4\n% BI3c gaps\ntrailer<<>>\n%%EOF\n"],
    ['name' => 'bi3c-geprueft.pdf', 'body' => "%PDF-1.4\n% BI3c reviewed\ntrailer<<>>\n%%EOF\n"],
    ['name' => 'bi3c-ausblenden.png', 'body' => base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
    )],
];

$paths = [];
foreach ($fixtures as $fx) {
    $p = $tmp . '/' . $fx['name'];
    file_put_contents($p, $fx['body']);
    $paths[] = ['path' => $p, 'name' => $fx['name']];
}

VoucherDraftImportService::ensureStagingDirs();
foreach ($paths as $item) {
    VoucherDraftImportService::stageLocalCopy($item['path'], $item['name']);
}

$result = VoucherDraftImportService::processCrmBatch(null, true);
for ($i = 0; $i < 6 && empty($result['done']); $i++) {
    $more = VoucherDraftImportService::processCrmBatch(null, false);
    $result['imported'] += $more['imported'];
    $result['skipped'] += $more['skipped'];
    $result['voucher_ids'] = array_values(array_unique(array_merge(
        $result['voucher_ids'],
        $more['voucher_ids']
    )));
    $result['errors'] = array_merge($result['errors'], $more['errors']);
    $result['done'] = $more['done'];
}

bi3c_ok($result['imported'] === 3, 'imported === 3 (ist ' . $result['imported'] . ')');
bi3c_ok(count($result['voucher_ids']) === 3, '3 voucher_ids');

$ids = array_map('intval', $result['voucher_ids']);
[$idGaps, $idReview, $idHide] = $ids;

foreach ($ids as $vid) {
    $pdo->prepare('UPDATE dg_vouchers SET notes = CONCAT(IFNULL(notes, \'\'), :m) WHERE id = :id')
        ->execute(['m' => "\n{$marker}", 'id' => $vid]);
}

// --- 1) Nach Import: offene Liste zeigt Lücken ---
$openBefore = VoucherImportReviewService::listImportDrafts([
    'gap' => VoucherImportReviewService::GAP_ANY,
    'status' => VoucherImportReviewService::STATUS_OPEN,
    'limit' => 200,
]);
$openIds = array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $openBefore['items']);
bi3c_ok(in_array($idGaps, $openIds, true), "Entwurf {$idGaps} in offener Lücken-Liste");
bi3c_ok(in_array($idReview, $openIds, true), "Entwurf {$idReview} in offener Lücken-Liste");
bi3c_ok(in_array($idHide, $openIds, true), "Entwurf {$idHide} in offener Lücken-Liste");

$gapItem = null;
foreach ($openBefore['items'] as $item) {
    if ((int) ($item['id'] ?? 0) === $idGaps) {
        $gapItem = $item;
        break;
    }
}
bi3c_ok(is_array($gapItem), 'Gap-Item gefunden');
bi3c_ok(!empty($gapItem['gaps']['contact']), 'Lücke Kontakt');
bi3c_ok(!empty($gapItem['gaps']['amount']), 'Lücke Betrag');
bi3c_ok(!empty($gapItem['gaps']['date']), 'Lücke Datum (Import-Tag)');
bi3c_ok(empty($gapItem['gaps']['file']), 'Datei vorhanden → keine Datei-Lücke');

// --- 2) Manuelles Ausfüllen → verschwindet aus offener Lücken-Liste ---
// Simuliert Feldpflege am Entwurf (kein Buchen / is_draft bleibt 1)
$fillDate = '2026-01-15';
$upd = $pdo->prepare(
    'UPDATE dg_vouchers
     SET contact_id = :cid,
         gross_amount = 119.00,
         net_amount = 100.00,
         tax_amount = 19.00,
         voucher_date = :vd
     WHERE id = :id AND is_draft = 1'
);
$upd->execute(['cid' => $contactId, 'vd' => $fillDate, 'id' => $idGaps]);

$rowFilled = VoucherRepository::findById($idGaps);
bi3c_ok(is_array($rowFilled) && !empty($rowFilled['is_draft']), "{$idGaps} bleibt Entwurf nach Ausfüllen");
bi3c_ok((int) ($rowFilled['contact_id'] ?? 0) === $contactId, 'contact_id gesetzt');
bi3c_ok(abs((float) ($rowFilled['gross_amount'] ?? 0) - 119.0) < 0.01, 'gross_amount gesetzt');

$gapsAfterFill = VoucherImportReviewService::gapsForRow([
    'contact_id' => $rowFilled['contact_id'] ?? 0,
    'gross_amount' => $rowFilled['gross_amount'] ?? 0,
    'net_amount' => $rowFilled['net_amount'] ?? 0,
    'voucher_date' => $rowFilled['voucher_date'] ?? '',
    'created_at' => $rowFilled['created_at'] ?? '',
    'file_count' => 1,
]);
bi3c_ok($gapsAfterFill['has_any'] === false, 'keine Lücken nach Ausfüllen');

$openAfterFill = VoucherImportReviewService::listImportDrafts([
    'gap' => VoucherImportReviewService::GAP_ANY,
    'status' => VoucherImportReviewService::STATUS_OPEN,
    'limit' => 200,
]);
$openIdsAfter = array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $openAfterFill['items']);
bi3c_ok(!in_array($idGaps, $openIdsAfter, true), "{$idGaps} nicht mehr in offener Lücken-Liste");
bi3c_ok(in_array($idReview, $openIdsAfter, true), "{$idReview} noch offen (nicht ausgefüllt)");

// --- 3) Geprüft → Status wechselt, keine Buchung ---
VoucherImportReviewService::markReviewed($idReview, null);
$rowRev = VoucherRepository::findById($idReview);
bi3c_ok(is_array($rowRev) && !empty($rowRev['is_draft']), "{$idReview} nach Geprüft weiterhin Entwurf");
bi3c_ok(trim((string) ($rowRev['import_reviewed_at'] ?? '')) !== '', 'import_reviewed_at gesetzt');

$openAfterMark = VoucherImportReviewService::listImportDrafts([
    'status' => VoucherImportReviewService::STATUS_OPEN,
    'limit' => 200,
]);
$reviewedList = VoucherImportReviewService::listImportDrafts([
    'status' => VoucherImportReviewService::STATUS_REVIEWED,
    'limit' => 200,
]);
$openMarkIds = array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $openAfterMark['items']);
$reviewedIds = array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $reviewedList['items']);
bi3c_ok(!in_array($idReview, $openMarkIds, true), "{$idReview} nicht mehr offen");
bi3c_ok(in_array($idReview, $reviewedIds, true), "{$idReview} in Ansicht Geprüft");

// --- 4) Ausblenden ---
VoucherImportReviewService::hideFromReview($idHide, null);
$rowHide = VoucherRepository::findById($idHide);
bi3c_ok(is_array($rowHide) && !empty($rowHide['is_draft']), "{$idHide} nach Ausblenden weiterhin Entwurf");
$hiddenList = VoucherImportReviewService::listImportDrafts([
    'status' => VoucherImportReviewService::STATUS_HIDDEN,
    'limit' => 200,
]);
$hiddenIds = array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $hiddenList['items']);
bi3c_ok(in_array($idHide, $hiddenIds, true), "{$idHide} in Ansicht Ausgeblendet");

// --- 5) Wieder anzeigen ---
VoucherImportReviewService::reopen($idHide, null);
$reopenList = VoucherImportReviewService::listImportDrafts([
    'status' => VoucherImportReviewService::STATUS_OPEN,
    'limit' => 200,
]);
$reopenIds = array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $reopenList['items']);
bi3c_ok(in_array($idHide, $reopenIds, true), "{$idHide} nach Wieder anzeigen wieder offen");

echo 'IDS: ' . implode(',', $ids) . "\n";
echo "CONTACT: {$contactId}\n";

foreach ($paths as $item) {
    @unlink($item['path']);
}
@rmdir($tmp);

if ($doCleanup) {
    foreach ($ids as $id) {
        VoucherFileStorage::deleteAllForVoucher($id);
        $pdo->prepare('DELETE FROM dg_vouchers WHERE id = :id')->execute(['id' => $id]);
    }
    echo "CLEANUP-AFTER: 3 Smoke-Entwürfe entfernt.\n";
}

echo "voucher-import-review-bi3c-smoke OK (BI3c)\n";
exit(0);
