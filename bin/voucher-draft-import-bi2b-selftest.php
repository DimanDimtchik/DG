<?php
declare(strict_types=1);

/**
 * BI2b — Selftest ohne Live-DB: Endungen, ZIP-Expand, Staging-Pfade, Draft-Payload.
 *
 * Usage: php bin/voucher-draft-import-bi2b-selftest.php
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

$ok(class_exists('VoucherDraftImportService'), 'Klasse geladen');
$ok(VoucherDraftImportService::BATCH_SIZE === 8, 'BATCH_SIZE = 8');
$ok(VoucherDraftImportService::MAX_FILES_PER_REQUEST === 40, 'MAX_FILES_PER_REQUEST = 40');
$ok(VoucherDraftImportService::MAX_ZIP_ENTRIES === 100, 'MAX_ZIP_ENTRIES = 100');
$ok(VoucherDraftImportService::MAX_ZIP_BYTES === 104_857_600, 'MAX_ZIP_BYTES = 100 MB');
$ok(VoucherDraftImportService::SOURCE_CRM === 'crm_import', 'source crm_import');
$ok(VoucherDraftImportService::SOURCE_INSTALL === 'install_import', 'source install_import');
$ok(VoucherDraftImportService::API_ACTION === 'crm_draft_import', 'API_ACTION crm_draft_import');
$ok(VoucherDraftImportService::PENDING_KEY_CRM === 'crm_voucher_import_pending', 'Pending-Key getrennt von Install');
$ok(method_exists('VoucherDraftImportService', 'stageUploadedFiles'), 'stageUploadedFiles');
$ok(method_exists('VoucherDraftImportService', 'importCrmUploads'), 'importCrmUploads');
$ok(method_exists('VoucherApi', 'handle'), 'VoucherApi handle');

$exts = VoucherDraftImportService::allowedExtensions();
$storageExts = VoucherFileStorage::allowedExtensions();
sort($exts);
$storageSorted = $storageExts;
sort($storageSorted);
$ok($exts === $storageSorted, 'Endungen = VoucherFileStorage');
$ok(VoucherDraftImportService::isAllowedExtension('PDF'), 'PDF erlaubt');
$ok(VoucherDraftImportService::isAllowedExtension('xml'), 'xml erlaubt');
$ok(!VoucherDraftImportService::isAllowedExtension('exe'), 'exe verboten');
$ok(VoucherDraftImportService::isZipExtension('ZIP'), 'zip erkannt');
$ok(str_contains(VoucherDraftImportService::acceptAttribute(), '.zip'), 'accept enthält .zip');
$ok(str_contains(VoucherDraftImportService::acceptAttribute(), '.pdf'), 'accept enthält .pdf');

$ok(
    VoucherDraftImportService::labelFromFilename('rechnung_mueller-2024.PDF') === 'rechnung mueller 2024',
    'labelFromFilename bereinigt'
);

$crm = VoucherDraftImportService::draftPayloadFor('beleg.pdf', VoucherDraftImportService::SOURCE_CRM);
$ok(($crm['voucher_type'] ?? '') === 'expense', 'CRM Draft expense');
$ok(str_contains((string) ($crm['notes'] ?? ''), 'CRM-Import'), 'CRM Notes erwähnen CRM-Import');
$ok(str_contains((string) ($crm['notes'] ?? ''), VoucherDraftImportService::userPhraseReviewDrafts()), 'CRM Notes Review-Phrase');
$ok(!str_contains((string) ($crm['notes'] ?? ''), 'BI2'), 'keine Plan-Codes in Notes');

$inst = VoucherDraftImportService::draftPayloadFor('beleg.pdf', VoucherDraftImportService::SOURCE_INSTALL);
$ok(str_contains((string) ($inst['notes'] ?? ''), 'Installationsimport'), 'Install Notes');
$ok(str_contains((string) ($inst['notes'] ?? ''), VoucherDraftImportService::userPhraseReviewDrafts()), 'Install Notes Review-Phrase');

$ok(VoucherDraftImportService::safeZipEntryBasename('folder/ok.pdf') === 'ok.pdf', 'ZIP Basename flach');
$ok(VoucherDraftImportService::safeZipEntryBasename('../etc/passwd') === null, 'ZIP .. abgelehnt');
$ok(VoucherDraftImportService::safeZipEntryBasename('__MACOSX/._x.pdf') === null, '__MACOSX abgelehnt');
$ok(VoucherDraftImportService::safeZipEntryBasename('.hidden.pdf') === null, 'Dotfile abgelehnt');
$ok(VoucherDraftImportService::safeZipEntryBasename('dir/') === null, 'Verzeichnis-Eintrag abgelehnt');

$tmpRoot = sys_get_temp_dir() . '/dg-bi2b-' . bin2hex(random_bytes(4));
@mkdir($tmpRoot, 0755, true);
$expanded = $tmpRoot . '/expanded';
@mkdir($expanded, 0755, true);

if (!class_exists('ZipArchive')) {
    echo "FAIL: ZipArchive fehlt\n";
    $fail++;
} else {
    $zipPath = $tmpRoot . '/sample.zip';
    $zip = new ZipArchive();
    $ok($zip->open($zipPath, ZipArchive::CREATE) === true, 'Test-ZIP anlegen');
    $zip->addFromString('sub/rechnung.pdf', '%PDF-1.4 bi2b-test');
    $zip->addFromString('foto.PNG', 'fakepng');
    $zip->addFromString('inner.zip', 'nested');
    $zip->addFromString('__MACOSX/._skip.pdf', 'mac');
    $zip->addFromString('../escape.pdf', 'bad');
    $zip->addFromString('readme.txt', 'ignore');
    $zip->close();

    $result = VoucherDraftImportService::expandZipToDir($zipPath, $expanded, 0);
    $names = array_map(static fn (array $f): string => $f['name'], $result['files']);
    sort($names);
    $ok($result['extracted'] === 2, 'ZIP extrahiert 2 Nutzdateien');
    $ok($names === ['foto.PNG', 'rechnung.pdf'], 'ZIP liefert pdf+png Basenames');
    $ok(
        count(array_filter($result['errors'], static fn (string $e): bool => str_contains($e, 'innere ZIP'))) === 1,
        'innere ZIP gemeldet'
    );
    foreach ($result['files'] as $f) {
        $ok(is_file($f['path']), 'Extrakt existiert: ' . $f['name']);
        $ok(!str_contains($f['path'], '..'), 'kein .. im Zielpfad');
    }
}

// Staging-Pfade unter DG_ROOT
$ok(
    str_ends_with(VoucherDraftImportService::stagingRoot(), '/storage/belege-import'),
    'stagingRoot storage/belege-import'
);
$ok(
    str_ends_with(VoucherDraftImportService::incomingDir(), '/incoming'),
    'incomingDir'
);
$ok(
    str_ends_with(VoucherDraftImportService::expandedDir(), '/expanded'),
    'expandedDir'
);
$ok(
    str_ends_with(VoucherDraftImportService::failedDir(), '/failed'),
    'failedDir'
);

// stageLocalCopy + prepareCrmFilesFromIncoming (ohne DB-Import)
$prevIncoming = [];
VoucherDraftImportService::ensureStagingDirs();
foreach (new DirectoryIterator(VoucherDraftImportService::incomingDir()) as $f) {
    if ($f->isDot() || !$f->isFile()) {
        continue;
    }
    $prevIncoming[] = $f->getPathname();
}
foreach (new DirectoryIterator(VoucherDraftImportService::expandedDir()) as $f) {
    if ($f->isDot() || !$f->isFile()) {
        continue;
    }
    @unlink($f->getPathname());
}

$fixture = $tmpRoot . '/solo.xml';
file_put_contents($fixture, '<?xml version="1.0"?><Invoice/>');
$staged = VoucherDraftImportService::stageLocalCopy($fixture, 'solo.xml');
$ok(is_file($staged), 'stageLocalCopy nach Incoming');

$prep = VoucherDraftImportService::prepareCrmFilesFromIncoming();
$prepNames = array_map(static fn (array $f): string => $f['name'], $prep['files']);
$ok(in_array('solo.xml', $prepNames, true), 'prepareCrmFiles übernimmt XML');
$ok(VoucherDraftImportService::listAllowedFiles(VoucherDraftImportService::expandedDir()) !== [], 'expanded hat Dateien');

// Aufräumen Selftest-Spuren in Instanz-Staging (nur unsere Testfiles)
foreach (VoucherDraftImportService::listAllowedFiles(VoucherDraftImportService::expandedDir()) as $p) {
    if (str_contains(basename($p), 'solo') || str_contains(basename($p), 'rechnung') || str_contains(basename($p), 'foto')) {
        @unlink($p);
    }
}
foreach ($prevIncoming as $p) {
    // unberührt lassen
}

// Temp löschen
$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($tmpRoot, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
);
foreach ($it as $file) {
    $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
}
@rmdir($tmpRoot);

if ($fail > 0) {
    fwrite(STDERR, "voucher-draft-import-bi2b-selftest FAILED ({$fail})\n");
    exit(1);
}
echo "voucher-draft-import-bi2b-selftest OK (BI2b)\n";
exit(0);
