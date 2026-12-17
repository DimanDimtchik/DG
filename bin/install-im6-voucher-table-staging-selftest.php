<?php
declare(strict_types=1);

/**
 * IM6 — Install-Belegtabelle → BM*-Staging (kein createDraft).
 *
 *   php bin/install-im6-voucher-table-staging-selftest.php
 *
 * Offline: Queue-Job + stageFromFile + Staging-Datei; PDF-Job-Pfad bleibt getrennt.
 *
 * @see docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md IM6
 */

$root = dirname(__DIR__);
$fail = 0;

function im6_ok(bool $cond, string $msg): void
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

$tmpStorage = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dg-im6-' . bin2hex(random_bytes(4));
if (!mkdir($tmpStorage, 0775, true) && !is_dir($tmpStorage)) {
    fwrite(STDERR, "FEHLER: Temp-Storage nicht anlegbar\n");
    exit(1);
}
if (!defined('DG_STORAGE')) {
    define('DG_STORAGE', str_replace('\\', '/', $tmpStorage));
}

if (!function_exists('dg_instance_path')) {
    function dg_instance_path(string $rel = ''): string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');

        return $rel === '' ? DG_INSTANCE_ROOT : DG_INSTANCE_ROOT . '/' . $rel;
    }
}
if (!function_exists('dg_storage_path')) {
    function dg_storage_path(string $rel = ''): string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');

        return $rel === '' ? DG_STORAGE : DG_STORAGE . '/' . $rel;
    }
}

require_once $root . '/src/autoload.php';

$cleanupDirs = [DG_STORAGE];
$cleanup = static function () use (&$cleanupDirs): void {
    foreach ($cleanupDirs as $dir) {
        if (!is_dir($dir)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $file) {
            $path = $file->getPathname();
            $file->isDir() ? @rmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
};

try {
    im6_ok(class_exists('InstallVoucherTableImporter'), 'InstallVoucherTableImporter geladen');
    im6_ok(
        InstallImportQueue::TYPE_VOUCHERS_TABLE === 'vouchers_table',
        'TYPE_VOUCHERS_TABLE'
    );
    im6_ok(
        InstallVoucherTableImporter::sessionKey() === VoucherTableImportStagingStore::SESSION_KEY,
        'gemeinsamer Staging-Session-Key'
    );

    $importerSrc = (string) file_get_contents($root . '/src/Install/InstallVoucherTableImporter.php');
    im6_ok(
        !preg_match('/\bVoucherRepository::createDraft\b|\bcreateDraftsFromFile\b/', $importerSrc),
        'Importer ohne createDraft-Aufruf'
    );
    im6_ok(
        str_contains($importerSrc, 'VoucherTableImportService::stageFromFile'),
        'Importer nutzt stageFromFile'
    );
    im6_ok(
        !preg_match('/\bIM\d+\b/', InstallVoucherTableImporter::userMessageStaged(1, 1, 0)),
        'Keine Plan-Codes in Nutzertext'
    );

    $ui = (string) file_get_contents($root . '/bin/install.php');
    im6_ok(str_contains($ui, 'file_vouchers_table'), 'Wizard: Tabellen-Upload-Feld');
    im6_ok(str_contains($ui, 'file_vouchers[]'), 'Wizard: PDF/XML-Upload bleibt');
    im6_ok(
        str_contains($ui, 'VoucherTableImportService::acceptAttribute'),
        'Wizard: Tabellen-Accept'
    );
    im6_ok(!preg_match('/\bIM6\b|\bBM\*/', $ui), 'Keine Plan-Codes in install.php-UI-Strings');

    $runnerSrc = (string) file_get_contents($root . '/src/Install/InstallImportRunner.php');
    im6_ok(
        str_contains($runnerSrc, 'TYPE_VOUCHERS_TABLE')
        && str_contains($runnerSrc, 'InstallVoucherTableImporter::importBatch'),
        'Runner mappt vouchers_table'
    );

    $fixture = $root . '/docs/testdata/import-fixtures/belege/opos-lexoffice-offen.csv';
    im6_ok(is_file($fixture), 'Fixture opos-lexoffice-offen.csv');

    // Isoliertes Install-Import-Verzeichnis unter Temp-Storage
    $installImport = DG_STORAGE . '/install-import';
    if (!is_dir($installImport) && !mkdir($installImport, 0775, true) && !is_dir($installImport)) {
        throw new RuntimeException('install-import Temp fehlt');
    }

    // buildJobsFromUploads erwartet InstallImportQueue::storageDir() = DG_STORAGE/install-import
    // → DG_STORAGE muss gesetzt sein (oben). Fixture als „Upload“ simulieren.
    $selection = [InstallImportQueue::TYPE_VOUCHERS => true];
    $uploads = [
        'file_vouchers_table' => [
            'name' => 'opos-lexoffice-offen.csv',
            'tmp_name' => $fixture,
            'error' => UPLOAD_ERR_OK,
        ],
    ];
    $jobs = InstallImportQueue::buildJobsFromUploads($selection, $uploads, [
        InstallImportQueue::TYPE_VOUCHERS => 'lexware',
    ]);
    im6_ok(count($jobs) === 1, 'ein Tabellen-Job aus Upload');
    im6_ok(($jobs[0]['type'] ?? '') === InstallImportQueue::TYPE_VOUCHERS_TABLE, 'Job-Typ vouchers_table');
    im6_ok(($jobs[0]['source'] ?? '') === 'lexware', 'Quellsystem am Job');
    $jobFile = DG_STORAGE . '/install-import/' . ($jobs[0]['file'] ?? '');
    im6_ok(is_file($jobFile), 'Tabellendatei unter install-import');

    $key = InstallVoucherTableImporter::sessionKey();
    VoucherTableImportStagingStore::clear($key);

    $batch = InstallVoucherTableImporter::importBatch($jobFile);
    im6_ok(!empty($batch['done']), 'importBatch done');
    im6_ok(($batch['errors'] ?? []) === [], 'keine Batch-Fehler: ' . json_encode($batch['errors'] ?? []));
    im6_ok((int) ($batch['imported'] ?? 0) === 4, '4 Vorschläge (candidates)');
    im6_ok((int) ($batch['skipped'] ?? 0) === 5, '5 übersprungen');
    im6_ok(VoucherTableImportStagingStore::hasFile($key), 'BM*-Staging-Datei vorhanden');

    $loaded = VoucherTableImportStagingStore::load($key);
    im6_ok(is_array($loaded), 'Staging geladen');
    im6_ok(($loaded['source'] ?? null) === VoucherTableImportService::SOURCE, 'source = table_csv');
    im6_ok(count($loaded['rows'] ?? []) === 9, '9 Staging-Zeilen');
    im6_ok(
        VoucherTableImportStagingStore::currentToken($key) !== null,
        'currentToken gesetzt'
    );

    // Kein stilles createDraft: Staging-Service-Pfad ohne VoucherRepository in Importer
    im6_ok(
        !str_contains($importerSrc, 'VoucherRepository'),
        'Importer ohne VoucherRepository'
    );

    // Parallel: nur PDF-Job ohne Tabelle
    $pdfTmp = DG_STORAGE . '/demo-beleg.pdf';
    file_put_contents($pdfTmp, '%PDF-1.4 demo');
    $fileJobs = InstallImportQueue::buildJobsFromUploads(
        [InstallImportQueue::TYPE_VOUCHERS => true],
        [
            'file_vouchers' => [
                'name' => ['demo-beleg.pdf'],
                'tmp_name' => [$pdfTmp],
                'error' => [UPLOAD_ERR_OK],
            ],
        ],
        [InstallImportQueue::TYPE_VOUCHERS => 'other']
    );
    im6_ok(count($fileJobs) === 1, 'nur PDF-Job ohne Tabelle');
    im6_ok(($fileJobs[0]['type'] ?? '') === InstallImportQueue::TYPE_VOUCHERS, 'PDF-Job-Typ vouchers');

    // Beide parallel
    $bothFixture = $root . '/docs/testdata/import-fixtures/belege/opos-sevdesk-offen.csv';
    $pdfTmp2 = DG_STORAGE . '/demo-beleg-2.pdf';
    file_put_contents($pdfTmp2, '%PDF-1.4 demo2');
    $bothJobs = InstallImportQueue::buildJobsFromUploads(
        [InstallImportQueue::TYPE_VOUCHERS => true],
        [
            'file_vouchers_table' => [
                'name' => 'opos-sevdesk-offen.csv',
                'tmp_name' => $bothFixture,
                'error' => UPLOAD_ERR_OK,
            ],
            'file_vouchers' => [
                'name' => ['demo-beleg-2.pdf'],
                'tmp_name' => [$pdfTmp2],
                'error' => [UPLOAD_ERR_OK],
            ],
        ],
        [InstallImportQueue::TYPE_VOUCHERS => 'sevdesk']
    );
    im6_ok(count($bothJobs) === 2, 'Tabelle + PDF → zwei Jobs');
    $types = array_column($bothJobs, 'type');
    im6_ok(in_array(InstallImportQueue::TYPE_VOUCHERS_TABLE, $types, true), 'beide: Tabelle');
    im6_ok(in_array(InstallImportQueue::TYPE_VOUCHERS, $types, true), 'beide: PDF');

    // Staging-Root unter DG_STORAGE (Shared-Core-tauglich)
    $stagingDir = VoucherTableImportStagingStore::directoryPath();
    im6_ok(
        str_starts_with(str_replace('\\', '/', $stagingDir), str_replace('\\', '/', DG_STORAGE)),
        'Staging unter DG_STORAGE'
    );

    VoucherTableImportStagingStore::clear($key);
} catch (Throwable $e) {
    echo 'FAIL Exception: ' . $e->getMessage() . "\n";
    $fail++;
} finally {
    $cleanup();
}

if ($fail > 0) {
    fwrite(STDERR, "install-im6-voucher-table-staging-selftest FAIL ({$fail})\n");
    exit(1);
}

echo "install-im6-voucher-table-staging-selftest OK (IM6)\n";
exit(0);
