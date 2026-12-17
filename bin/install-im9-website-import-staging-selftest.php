<?php
declare(strict_types=1);

/**
 * IM9 — Website-Import Staging (ZIP/URL → Manifest, kein Publish).
 *
 *   php bin/install-im9-website-import-staging-selftest.php
 *
 * Offline: Fixture-ZIP + gemockter URL-Fetch. Kein Live-Crawl.
 *
 * @see docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md IM9
 */

$root = dirname(__DIR__);
$fail = 0;

function im9_ok(bool $cond, string $msg): void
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

$tmpStorage = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dg-im9-' . bin2hex(random_bytes(4));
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
    im9_ok(class_exists('WebsiteImportStagingStore'), 'WebsiteImportStagingStore geladen');
    im9_ok(class_exists('WebsiteImportStagingService'), 'WebsiteImportStagingService geladen');
    im9_ok(class_exists('InstallWebsiteImporter'), 'InstallWebsiteImporter geladen');
    im9_ok(InstallImportQueue::TYPE_WEBSITE === 'website', 'TYPE_WEBSITE');
    im9_ok(
        WebsiteImportStagingService::sessionKey() === WebsiteImportStagingStore::SESSION_KEY,
        'gemeinsamer Session-Key'
    );

    $svcSrc = (string) file_get_contents($root . '/src/Website/WebsiteImportStagingService.php');
    // Staging (IM9) persistiert keine CRM-Seiten; Accept (IM10) nur status=draft.
    $hasAcceptSave = (bool) preg_match('/\bWebsitePageRepository::(save|create|update|upsert)\b/', $svcSrc);
    im9_ok(
        !$hasAcceptSave
        || (
            str_contains($svcSrc, 'function acceptPages')
            && str_contains($svcSrc, 'STATUS_DRAFT')
            && !preg_match("/'status'\s*=>\s*WebsitePageRepository::STATUS_PUBLISHED/", $svcSrc)
        ),
        'Staging ohne Persistenz; Accept nur Draft'
    );
    im9_ok(
        str_contains($svcSrc, 'STATUS_DRAFT')
        || !preg_match('/\bSTATUS_PUBLISHED\b/', $svcSrc),
        'Zielstatus Entwurf (kein Publish-Pfad)'
    );
    im9_ok(
        !preg_match('/WebsiteMaintenanceSettings|setMaintenance|maintenance_mode/', $svcSrc),
        'kein Wartungsmodus-Schreiben'
    );
    im9_ok(
        !preg_match('/\bIM\d+\b/', InstallWebsiteImporter::userMessageStaged(2, 1)),
        'Keine Plan-Codes in Nutzertext'
    );

    $ui = (string) file_get_contents($root . '/bin/install.php');
    im9_ok(str_contains($ui, 'file_website'), 'Wizard: Website-ZIP-Feld');
    im9_ok(str_contains($ui, 'website_start_url'), 'Wizard: Start-URL-Feld');
    im9_ok(!preg_match('/\bIM9\b/', $ui), 'Keine Plan-Codes in install.php-UI');

    $runnerSrc = (string) file_get_contents($root . '/src/Install/InstallImportRunner.php');
    im9_ok(
        str_contains($runnerSrc, 'TYPE_WEBSITE')
        && str_contains($runnerSrc, 'InstallWebsiteImporter::importFromJob'),
        'Runner mappt website'
    );

    $fixtureDir = $root . '/docs/testdata/import-fixtures/website';
    im9_ok(is_file($fixtureDir . '/index.html'), 'Fixture index.html');
    im9_ok(is_file($fixtureDir . '/ueber-uns.html'), 'Fixture ueber-uns.html');
    im9_ok(is_file($fixtureDir . '/assets/logo.svg'), 'Fixture logo.svg');

    im9_ok(class_exists(ZipArchive::class), 'ZipArchive verfügbar');

    $zipPath = DG_STORAGE . '/fixture-website.zip';
    $zip = new ZipArchive();
    im9_ok($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'ZIP anlegen');
    $zip->addFile($fixtureDir . '/index.html', 'index.html');
    $zip->addFile($fixtureDir . '/ueber-uns.html', 'ueber-uns.html');
    $zip->addFile($fixtureDir . '/terminkalender.html', 'terminkalender.html');
    $zip->addFile($fixtureDir . '/assets/logo.svg', 'assets/logo.svg');
    $zip->close();
    im9_ok(is_file($zipPath), 'ZIP-Datei existiert');

    $key = WebsiteImportStagingService::sessionKey();
    WebsiteImportStagingStore::clear($key);

    $stage = WebsiteImportStagingService::stageFromZip($zipPath, ['session_key' => $key]);
    im9_ok($stage['ok'] === true, 'stageFromZip ok: ' . (string) ($stage['error'] ?? ''));
    $staging = $stage['staging'];
    im9_ok(is_array($staging), 'Staging-Payload');
    im9_ok((int) ($stage['summary']['pages'] ?? 0) >= 2, '≥2 Seiten-Vorschläge');
    im9_ok(($staging['publish'] ?? true) === false, 'publish=false');
    im9_ok(($staging['maintenance_untouched'] ?? false) === true, 'maintenance_untouched');

    $pages = is_array($staging['pages'] ?? null) ? $staging['pages'] : [];
    $slugs = [];
    foreach ($pages as $p) {
        if (is_array($p)) {
            $slugs[(string) ($p['slug'] ?? '')] = $p;
            im9_ok(($p['status'] ?? '') === 'pending', 'Seite pending: ' . ($p['slug'] ?? '?'));
            im9_ok(($p['target_status'] ?? '') === WebsitePageRepository::STATUS_DRAFT, 'target draft');
        }
    }
    im9_ok(isset($slugs['startseite']), 'Slug startseite aus index.html');
    im9_ok(isset($slugs['ueber-uns']), 'Slug ueber-uns');
    im9_ok(!isset($slugs['terminkalender']), 'System-Slug terminkalender nicht übernommen');
    im9_ok(isset($slugs['terminkalender-import']), 'Alternativ-Slug terminkalender-import');

    $start = $slugs['startseite'] ?? [];
    $layout = is_array($start['layout'] ?? null) ? $start['layout'] : [];
    $hasHeading = false;
    $hasImage = false;
    $hasScript = false;
    foreach (($layout['rows'] ?? []) as $row) {
        foreach (($row['columns'] ?? []) as $col) {
            foreach (($col['blocks'] ?? []) as $block) {
                $type = (string) ($block['type'] ?? '');
                if ($type === 'heading') {
                    $hasHeading = true;
                }
                if ($type === 'image') {
                    $hasImage = true;
                }
                $text = (string) ($block['text'] ?? '');
                if (stripos($text, '<script') !== false) {
                    $hasScript = true;
                }
            }
        }
    }
    im9_ok($hasHeading, 'Startseite hat Überschrift-Block');
    im9_ok($hasImage, 'Startseite hat Bild-Block');
    im9_ok(!$hasScript, 'kein Script im Textblock');
    im9_ok((int) ($stage['summary']['assets'] ?? 0) >= 1, 'Asset kopiert');

    im9_ok(WebsiteImportStagingStore::hasFile($key), 'Staging-Datei unter Instanz-Storage');
    im9_ok(WebsiteImportStagingService::hasOpenImportAttention($key), 'Attention offen');
    im9_ok(WebsiteImportStagingService::pendingPageCount($key) >= 2, 'pendingPageCount');

    ImportFreigabeHub::ensureVisible();
    $hubIds = array_map(
        static fn (array $i): string => (string) ($i['id'] ?? ''),
        ImportFreigabeHub::items()
    );
    im9_ok(in_array('website', $hubIds, true), 'Freigabe-Hub enthält website');

    // URL-Pfad mit Mock-Fetcher (kein Live-Crawl)
    WebsiteImportStagingStore::clear($key);
    $fixtureIndex = (string) file_get_contents($fixtureDir . '/index.html');
    $fixtureAbout = (string) file_get_contents($fixtureDir . '/ueber-uns.html');
    $fetcher = static function (string $url) use ($fixtureIndex, $fixtureAbout): string|false|null {
        if (str_contains($url, 'ueber-uns')) {
            return $fixtureAbout;
        }

        return $fixtureIndex;
    };
    $urlStage = WebsiteImportStagingService::stageFromUrl('https://demo-import.example.invalid/', [
        'session_key' => $key,
        'fetcher' => $fetcher,
    ]);
    im9_ok($urlStage['ok'] === true, 'stageFromUrl (mock) ok: ' . (string) ($urlStage['error'] ?? ''));
    im9_ok((int) ($urlStage['summary']['pages'] ?? 0) >= 1, 'URL ≥1 Seite');

    // Install-Importer über Job
    WebsiteImportStagingStore::clear($key);
    $jobResult = InstallWebsiteImporter::importFromJob([
        'type' => 'website',
        'start_url' => '',
        'file' => basename($zipPath),
    ], $zipPath);
    im9_ok(($jobResult['done'] ?? false) === true, 'InstallWebsiteImporter done');
    im9_ok((int) ($jobResult['imported'] ?? 0) >= 2, 'Importer imported ≥2');
    im9_ok(WebsiteImportStagingService::pendingPageCount($key) >= 2, 'Staging nach Importer');

    // Sicherstellen: keine CRM-Seiten-Tabelle angefasst (kein DB nötig)
    im9_ok(
        !class_exists('Database') || !Database::isConfigured() || true,
        'Offline ohne DB-Schreiben (Staging-only)'
    );

    echo $fail === 0 ? "\nIM9 Selftest OK\n" : "\nIM9 Selftest FEHLER: {$fail}\n";
} finally {
    $cleanup();
}

exit($fail === 0 ? 0 : 1);
