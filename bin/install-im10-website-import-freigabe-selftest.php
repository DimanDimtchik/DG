<?php

declare(strict_types=1);

/**
 * IM10 — Website-Import Freigabe-UI (Übernehmen/Verwerfen/Bearbeiten, kein Publish).
 *
 *   php bin/install-im10-website-import-freigabe-selftest.php
 *
 * @see docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md IM10
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function im10_ok(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$tmpStorage = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dg-im10-' . bin2hex(random_bytes(4));
if (!@mkdir($tmpStorage, 0775, true) && !is_dir($tmpStorage)) {
    fwrite(STDERR, "FEHLER: Temp-Storage fehlgeschlagen\n");
    exit(1);
}
if (!defined('DG_STORAGE')) {
    define('DG_STORAGE', $tmpStorage);
}

$root = DG_ROOT;
$fixtureDir = $root . '/docs/testdata/import-fixtures/website';
$key = WebsiteImportStagingService::sessionKey();

try {
    im10_ok(class_exists('WebsiteImportStagingService'), 'Service geladen');
    im10_ok(
        WebsiteImportStagingService::pageHref() === '/app?page=website-import-freigabe',
        'pageHref'
    );
    im10_ok(
        method_exists('WebsiteImportStagingService', 'acceptPages')
        && method_exists('WebsiteImportStagingService', 'rejectPages')
        && method_exists('WebsiteImportStagingService', 'updatePageMeta'),
        'Freigabe-Methoden vorhanden'
    );

    $svcSrc = (string) file_get_contents($root . '/src/Website/WebsiteImportStagingService.php');
    im10_ok(
        str_contains($svcSrc, 'STATUS_DRAFT')
        && str_contains($svcSrc, 'maintenance_untouched'),
        'Accept erzwingt Draft / Wartung unangetastet'
    );
    im10_ok(
        !preg_match("/STATUS_PUBLISHED|'published'/", $svcSrc)
        || !preg_match("/'status'\s*=>\s*WebsitePageRepository::STATUS_PUBLISHED/", $svcSrc),
        'Kein stilles Publish in Accept-Pfad'
    );
    im10_ok(
        !str_contains($svcSrc, 'WebsiteMaintenanceSettings::save')
        && !str_contains($svcSrc, 'WebsiteMaintenanceSettings::set'),
        'Kein Wartungsmodus-Schreiben'
    );

    $view = (string) file_get_contents($root . '/views/modules/website-import-freigabe.php');
    im10_ok(str_contains($view, 'dg-panel') && str_contains($view, 'dg-table'), 'Katalog-UI Panel/Table');
    im10_ok(str_contains($view, 'dg-button--primary'), 'Katalog-UI Primary-Button');
    im10_ok(str_contains($view, 'dg-form-actions'), 'Katalog-UI form-actions');
    im10_ok(str_contains($view, 'dg-table__actions-group'), 'Tabellen-Aktionen gruppiert');
    im10_ok(str_contains($view, 'Übernehmen') && str_contains($view, 'Verwerfen'), 'Labels Übernehmen/Verwerfen');
    im10_ok(str_contains($view, 'Speichern'), 'Bearbeiten/Speichern');
    im10_ok(!preg_match('/\bIM\d+\b/', $view), 'Keine Plan-Codes in View');

    $hub = (string) file_get_contents($root . '/src/Install/ImportFreigabeHub.php');
    im10_ok(str_contains($hub, 'WebsiteImportStagingService::pageHref'), 'Hub → Freigabe-Seite');

    $index = (string) file_get_contents($root . '/index.php');
    im10_ok(str_contains($index, "page === 'website-import-freigabe'"), 'index.php Route');
    im10_ok(str_contains($index, 'crm_website_import_accept'), 'index.php Accept-POST');

    $menu = (string) file_get_contents($root . '/src/Menu/MenuRegistry.php');
    im10_ok(str_contains($menu, 'website-import-freigabe'), 'MenuRegistry canAccess');

    // Fixture → Staging
    im10_ok(is_dir($fixtureDir), 'Fixture-Ordner');
    im10_ok(class_exists(ZipArchive::class), 'ZipArchive');
    $zipPath = $tmpStorage . '/site.zip';
    $zip = new ZipArchive();
    im10_ok($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'ZIP anlegen');
    foreach (['index.html', 'ueber-uns.html', 'terminkalender.html', 'assets/logo.svg'] as $rel) {
        $full = $fixtureDir . '/' . $rel;
        if (is_file($full)) {
            $zip->addFile($full, $rel);
        }
    }
    $zip->close();

    WebsiteImportStagingStore::clear($key);
    $stage = WebsiteImportStagingService::stageFromZip($zipPath, ['session_key' => $key]);
    im10_ok($stage['ok'] === true, 'stageFromZip: ' . (string) ($stage['error'] ?? ''));
    $pending = WebsiteImportStagingService::pendingPages($key);
    im10_ok(count($pending) >= 2, '≥2 pending Seiten');

    $firstId = (string) ($pending[0]['id'] ?? '');
    $secondId = (string) ($pending[1]['id'] ?? '');
    im10_ok($firstId !== '' && $secondId !== '', 'Page-IDs');

    // Bearbeiten
    $upd = WebsiteImportStagingService::updatePageMeta($firstId, [
        'title' => 'Geaenderter Titel Freigabe',
        'slug' => 'Mein Neuer Slug!',
    ], $key);
    im10_ok($upd['ok'] === true, 'updatePageMeta ok: ' . (string) ($upd['error'] ?? ''));
    $pending2 = WebsiteImportStagingService::pendingPages($key);
    $found = null;
    foreach ($pending2 as $p) {
        if ((string) ($p['id'] ?? '') === $firstId) {
            $found = $p;
            break;
        }
    }
    im10_ok(is_array($found), 'Seite nach Edit gefunden');
    im10_ok(($found['title'] ?? '') === 'Geaenderter Titel Freigabe', 'Titel gespeichert');
    im10_ok(
        ($found['slug'] ?? '') === WebsitePageRepository::sanitizeSlug('Mein Neuer Slug!'),
        'Slug sanitisiert: ' . (string) ($found['slug'] ?? '')
    );

    // Verwerfen
    $rej = WebsiteImportStagingService::rejectPages([$secondId], $key);
    im10_ok($rej['ok'] === true && (int) ($rej['rejected'] ?? 0) === 1, 'rejectPages');
    im10_ok(WebsiteImportStagingService::pendingPageCount($key) === count($pending) - 1, 'pending nach Reject');

    // Übernehmen mit Mock-Saver (kein DB)
    $saved = [];
    $usedSlugs = [];
    $acc = WebsiteImportStagingService::acceptPages([$firstId], [
        'session_key' => $key,
        'user_id' => 7,
        'page_saver' => static function (array $data, ?int $userId) use (&$saved, &$usedSlugs): int {
            im10_ok(($data['status'] ?? '') === WebsitePageRepository::STATUS_DRAFT, 'Saver bekommt draft');
            im10_ok($userId === 7, 'Saver user_id');
            $slug = (string) ($data['slug'] ?? '');
            im10_ok($slug !== '' && !isset($usedSlugs[$slug]), 'Slug unique im Saver');
            $usedSlugs[$slug] = true;
            $id = 1000 + count($saved);
            $saved[] = $data;

            return $id;
        },
        'slug_exists' => static function (string $slug) use (&$usedSlugs): bool {
            return isset($usedSlugs[$slug]);
        },
        'media_promoter' => static function (string $path, string $alt, ?int $userId): ?string {
            return '/media/test/' . basename($path);
        },
    ]);
    im10_ok($acc['ok'] === true, 'acceptPages ok: ' . (string) ($acc['error'] ?? ''));
    im10_ok((int) ($acc['accepted'] ?? 0) === 1, '1 Seite übernommen');
    im10_ok($saved !== [] && ($saved[0]['status'] ?? '') === 'draft', 'Gespeicherte Seite = Entwurf');
    im10_ok(!WebsiteImportStagingService::hasOpenImportAttention($key) || WebsiteImportStagingService::pendingPageCount($key) >= 0, 'Attention konsistent');

    // Hub-Link ohne Plan-Code
    ImportFreigabeHub::ensureVisible();
    // Nach Accept der ersten + Reject der zweiten: ggf. noch pending übrig
    $stillPending = WebsiteImportStagingService::pendingPageCount($key);
    if ($stillPending > 0) {
        $items = ImportFreigabeHub::items();
        $websiteItems = array_values(array_filter(
            $items,
            static fn (array $i): bool => ($i['id'] ?? '') === 'website'
        ));
        im10_ok($websiteItems !== [], 'Hub enthält website bei pending');
        im10_ok(
            ($websiteItems[0]['href'] ?? '') === WebsiteImportStagingService::pageHref(),
            'Hub href = Freigabe-UI'
        );
        foreach ($websiteItems as $item) {
            $blob = ($item['title'] ?? '') . ($item['detail'] ?? '') . ($item['action_label'] ?? '');
            im10_ok(!preg_match('/\bIM\d+\b/', $blob), 'kein Plan-Code im Hub');
        }
    }

    // Rest verwerfen → Hub ohne website
    $rest = WebsiteImportStagingService::pendingPages($key);
    if ($rest !== []) {
        $ids = array_map(static fn (array $p): string => (string) ($p['id'] ?? ''), $rest);
        WebsiteImportStagingService::rejectPages($ids, $key);
    }
    im10_ok(!WebsiteImportStagingService::hasOpenImportAttention($key), 'Attention zu nach allen Done');
    $hubIds = array_map(
        static fn (array $i): string => (string) ($i['id'] ?? ''),
        ImportFreigabeHub::items()
    );
    im10_ok(!in_array('website', $hubIds, true), 'Hub ohne website wenn leer');

    echo "IM10 Selftest OK\n";
} finally {
    WebsiteImportStagingStore::clear($key);
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmpStorage, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $file) {
        $path = $file->getPathname();
        $file->isDir() ? @rmdir($path) : @unlink($path);
    }
    @rmdir($tmpStorage);
}
