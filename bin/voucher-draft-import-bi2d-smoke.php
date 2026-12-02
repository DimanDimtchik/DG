<?php
declare(strict_types=1);

/**
 * BI2d — Dev-Smoke: 2× PDF + 1× Bild → 3 Beleg-Entwürfe mit Anhang (crm_import).
 *
 * Usage (auf Instanz mit DB, z. B. ganz-om.de):
 *   php bin/voucher-draft-import-bi2d-smoke.php
 *   php bin/voucher-draft-import-bi2d-smoke.php --cleanup
 */

require dirname(__DIR__) . '/bootstrap.php';

$cleanupOnly = in_array('--cleanup', $argv ?? [], true);
$doCleanup = $cleanupOnly || in_array('--cleanup-after', $argv ?? [], true);

function bi2d_ok(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

bi2d_ok(Database::isConfigured(), 'Datenbank konfiguriert');
bi2d_ok(class_exists('VoucherDraftImportService'), 'VoucherDraftImportService geladen');

$marker = 'BI2d-Smoke';
$pdo = Database::pdo();

if ($cleanupOnly) {
    $stmt = $pdo->prepare(
        "SELECT id FROM dg_vouchers WHERE is_draft = 1 AND notes LIKE :m ORDER BY id"
    );
    $stmt->execute(['m' => '%' . $marker . '%']);
    $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    foreach ($ids as $id) {
        VoucherFileStorage::deleteAllForVoucher($id);
        $pdo->prepare('DELETE FROM dg_vouchers WHERE id = :id')->execute(['id' => $id]);
    }
    echo "CLEANUP: " . count($ids) . " Smoke-Entwürfe entfernt.\n";
    exit(0);
}

$tmp = sys_get_temp_dir() . '/dg-bi2d-' . bin2hex(random_bytes(4));
bi2d_ok(@mkdir($tmp, 0755, true) || is_dir($tmp), 'Temp-Verzeichnis');

$fixtures = [
    ['name' => 'bi2d-rechnung-a.pdf', 'body' => "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n"],
    ['name' => 'bi2d-rechnung-b.pdf', 'body' => "%PDF-1.4\n% BI2d second\ntrailer<<>>\n%%EOF\n"],
    ['name' => 'bi2d-scan.png', 'body' => base64_decode(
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

$before = VoucherRepository::countDrafts();
$result = VoucherDraftImportService::processCrmBatch(null, true);
// Folgebatches bis leer (max. 40 / 8)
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
    $result['message'] = $more['message'];
}

$after = VoucherRepository::countDrafts();
$delta = $after - $before;

bi2d_ok($result['imported'] === 3, 'imported === 3 (ist ' . $result['imported'] . ')');
bi2d_ok($result['skipped'] === 0, 'skipped === 0');
bi2d_ok(count($result['voucher_ids']) === 3, '3 voucher_ids');
bi2d_ok($delta === 3, 'Draft-Count +3 (vorher ' . $before . ', nachher ' . $after . ')');

// Marker in Notes setzen (für Cleanup / Notiz) + Anhang prüfen
foreach ($result['voucher_ids'] as $vid) {
    $row = VoucherRepository::findById($vid);
    bi2d_ok(is_array($row) && !empty($row['is_draft']), "Voucher {$vid} ist Entwurf");
    bi2d_ok(($row['voucher_type'] ?? '') === 'expense', "Voucher {$vid} expense");

    $files = VoucherFileStorage::listForVoucher($vid);
    bi2d_ok(count($files) >= 1, "Voucher {$vid} hat Anhang");
    $srcStmt = $pdo->prepare(
        'SELECT source FROM dg_voucher_files WHERE voucher_id = :vid ORDER BY id ASC LIMIT 1'
    );
    $srcStmt->execute(['vid' => $vid]);
    $src = (string) ($srcStmt->fetchColumn() ?: '');
    bi2d_ok($src === VoucherDraftImportService::SOURCE_CRM, "Voucher {$vid} source=crm_import (ist {$src})");

    $notes = (string) ($row['notes'] ?? '');
    if (!str_contains($notes, $marker)) {
        $pdo->prepare('UPDATE dg_vouchers SET notes = CONCAT(notes, :m) WHERE id = :id')
            ->execute(['m' => "\n{$marker}", 'id' => $vid]);
    }
}

echo "IDS: " . implode(',', $result['voucher_ids']) . "\n";
echo "MSG: " . $result['message'] . "\n";

// Temp aufräumen
foreach ($paths as $item) {
    @unlink($item['path']);
}
@rmdir($tmp);

if ($doCleanup) {
    foreach ($result['voucher_ids'] as $id) {
        VoucherFileStorage::deleteAllForVoucher($id);
        $pdo->prepare('DELETE FROM dg_vouchers WHERE id = :id')->execute(['id' => $id]);
    }
    echo "CLEANUP-AFTER: 3 Smoke-Entwürfe entfernt.\n";
}

echo "voucher-draft-import-bi2d-smoke OK (BI2d)\n";
exit(0);
