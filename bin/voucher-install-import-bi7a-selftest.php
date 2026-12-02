<?php
declare(strict_types=1);

/**
 * BI7a — Selftest: Install-Importer nutzt gemeinsamen Kern, Pending-Key bleibt getrennt.
 * Ohne Live-DB / ohne createDraft.
 *
 * Usage: php bin/voucher-install-import-bi7a-selftest.php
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

$ok(class_exists('InstallVoucherImporter'), 'InstallVoucherImporter geladen');
$ok(class_exists('VoucherDraftImportService'), 'VoucherDraftImportService geladen');
$ok(InstallVoucherImporter::PENDING_KEY === 'install_voucher_import_pending', 'Install-Pending-Key unverändert');
$ok(
    VoucherDraftImportService::PENDING_KEY_INSTALL === InstallVoucherImporter::PENDING_KEY,
    'Service PENDING_KEY_INSTALL = Installer'
);
$ok(
    InstallVoucherImporter::PENDING_KEY !== VoucherDraftImportService::PENDING_KEY_CRM,
    'Install- und CRM-Pending getrennt'
);
$ok(method_exists('InstallVoucherImporter', 'importBatch'), 'importBatch vorhanden');
$ok(method_exists('VoucherDraftImportService', 'importBatchFromDir'), 'Kern importBatchFromDir');
$ok(method_exists('VoucherDraftImportService', 'listAllowedFiles'), 'Kern listAllowedFiles');
$ok(VoucherDraftImportService::SOURCE_INSTALL === 'install_import', 'source install_import');
$ok(VoucherDraftImportService::BATCH_SIZE === 8, 'BATCH_SIZE = 8');

$src = (string) file_get_contents(DG_ROOT . '/src/Install/InstallVoucherImporter.php');
$ok(str_contains($src, 'VoucherDraftImportService::importBatchFromDir'), 'Installer ruft Kern-Batch');
$ok(str_contains($src, 'VoucherDraftImportService::SOURCE_INSTALL'), 'Installer setzt SOURCE_INSTALL');
$ok(str_contains($src, 'VoucherDraftImportService::listAllowedFiles'), 'Installer listet über Kern');
$ok(!str_contains($src, 'VoucherRepository::createDraft'), 'kein paralleles createDraft im Installer');
$ok(!str_contains($src, 'VoucherFileStorage::attachFromPath'), 'kein paralleles attachFromPath im Installer');
$ok(str_contains($src, 'self::PENDING_KEY'), 'Pending weiter über Install-Key');
$ok(str_contains($src, 'storage/install-import/vouchers'), 'Staging-Pfad-Hinweis Install');
$ok(!str_contains($src, 'crm_voucher_import_pending'), 'kein CRM-Pending im Installer');

$tmp = sys_get_temp_dir() . '/dg-bi7a-' . bin2hex(random_bytes(4));
@mkdir($tmp, 0755, true);
file_put_contents($tmp . '/a.pdf', '%PDF-1.4 bi7a');
file_put_contents($tmp . '/b.PNG', 'png');
file_put_contents($tmp . '/skip.exe', 'x');
file_put_contents($tmp . '/notes.txt', 'ignore');

$listed = VoucherDraftImportService::listAllowedFiles($tmp);
$bases = array_map('basename', $listed);
sort($bases);
$ok($bases === ['a.pdf', 'b.PNG'], 'listAllowedFiles nur Nutzdateien');

$inst = VoucherDraftImportService::draftPayloadFor('rechnung.pdf', VoucherDraftImportService::SOURCE_INSTALL);
$ok(($inst['voucher_type'] ?? '') === 'expense', 'Install-Draft expense');
$ok(str_contains((string) ($inst['notes'] ?? ''), 'Installationsimport'), 'Install-Notes');
$ok(!str_contains((string) ($inst['notes'] ?? ''), 'BI7'), 'keine Plan-Codes in Notes');

foreach ([$tmp . '/a.pdf', $tmp . '/b.PNG', $tmp . '/skip.exe', $tmp . '/notes.txt'] as $p) {
    @unlink($p);
}
@rmdir($tmp);

if ($fail > 0) {
    fwrite(STDERR, "voucher-install-import-bi7a-selftest FAILED ({$fail})\n");
    exit(1);
}
echo "voucher-install-import-bi7a-selftest OK (BI7a)\n";
exit(0);
