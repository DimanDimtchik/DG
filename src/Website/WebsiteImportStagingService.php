<?php

declare(strict_types=1);

/**
 * Website-Import → Staging (ZIP und/oder Start-URL).
 * Nur Vorschläge unter Instanz-storage; kein Publish, kein Wartungsmodus, keine dg_website_pages-Schreibvorgänge.
 *
 * @see docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md IM8 Spec / IM9
 */
final class WebsiteImportStagingService
{
    public const STAGING_VERSION = 1;

    public const SOURCE = 'website_import';

    public const MAX_ZIP_BYTES = 15_728_640; // 15 MiB

    public const MAX_ZIP_FILES = 200;

    public const MAX_PAGES = 40;

    public const MAX_URL_PAGES = 15;

    public const MAX_URL_DEPTH = 2;

    public const URL_TIMEOUT_SEC = 8;

    /** System-/CRM-Slugs — Konflikt → alternativer Vorschlag + Warnung. */
    private const RESERVED_SLUGS = [
        'terminkalender',
        'stempeluhr',
        'preislisten',
        'apps',
        'login',
        'app',
        'install',
        'media',
        'api',
    ];

    public static function sessionKey(): string
    {
        return WebsiteImportStagingStore::SESSION_KEY;
    }

    public static function acceptAttribute(): string
    {
        return '.zip,application/zip,application/x-zip-compressed';
    }

    public static function hasOpenImportAttention(?string $sessionKey = null): bool
    {
        return self::pendingPageCount($sessionKey) > 0;
    }

    public static function pendingPageCount(?string $sessionKey = null): int
    {
        $key = $sessionKey !== null && $sessionKey !== '' ? $sessionKey : self::sessionKey();
        $staging = WebsiteImportStagingStore::load($key);
        if (!is_array($staging)) {
            return 0;
        }
        $n = 0;
        foreach ($staging['pages'] ?? [] as $page) {
            if (!is_array($page)) {
                continue;
            }
            if (trim((string) ($page['status'] ?? '')) === 'pending') {
                $n++;
            }
        }

        return $n;
    }

    /**
     * ZIP (HTML + relative Assets) → Staging-Manifest.
     *
     * @param array{session_key?: string} $options
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   filename: string|null,
     *   staging: array<string, mixed>|null,
     *   summary: array<string, int>
     * }
     */
    public static function stageFromZip(string $zipPath, array $options = []): array
    {
        $empty = self::emptySummary();
        $filename = basename($zipPath);
        if ($zipPath === '' || !is_file($zipPath) || !is_readable($zipPath)) {
            return self::fail('ZIP-Datei nicht gefunden.', $filename, $empty);
        }
        $size = filesize($zipPath);
        if ($size === false || $size < 1) {
            return self::fail('ZIP-Datei ist leer.', $filename, $empty);
        }
        if ($size > self::MAX_ZIP_BYTES) {
            return self::fail('ZIP ist zu groß (max. 15 MB).', $filename, $empty);
        }
        if (!class_exists(ZipArchive::class)) {
            return self::fail('PHP-ZipArchive fehlt — ZIP-Import nicht möglich.', $filename, $empty);
        }

        $extractDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dg-webimp-' . bin2hex(random_bytes(6));
        if (!@mkdir($extractDir, 0775, true) && !is_dir($extractDir)) {
            return self::fail('Temporärer Entpack-Ordner konnte nicht angelegt werden.', $filename, $empty);
        }

        $zip = new ZipArchive();
        $open = $zip->open($zipPath);
        if ($open !== true) {
            self::rmTree($extractDir);

            return self::fail('ZIP konnte nicht geöffnet werden.', $filename, $empty);
        }
        if ($zip->numFiles > self::MAX_ZIP_FILES) {
            $zip->close();
            self::rmTree($extractDir);

            return self::fail('ZIP enthält zu viele Dateien (max. ' . self::MAX_ZIP_FILES . ').', $filename, $empty);
        }
        if (!$zip->extractTo($extractDir)) {
            $zip->close();
            self::rmTree($extractDir);

            return self::fail('ZIP konnte nicht entpackt werden.', $filename, $empty);
        }
        $zip->close();

        try {
            $pages = self::collectPagesFromDirectory($extractDir, 'zip');
            if ($pages === []) {
                return self::fail('Im ZIP wurden keine HTML-Seiten gefunden.', $filename, $empty);
            }

            return self::persistStaging($pages, [
                'zip' => true,
                'url' => false,
                'filename' => $filename,
                'start_url' => null,
            ], $options, $extractDir);
        } finally {
            self::rmTree($extractDir);
        }
    }

    /**
     * Start-URL (same-origin, Limits) → Staging. Fetch injizierbar für Offline-Selftests.
     *
     * @param array{
     *   session_key?: string,
     *   fetcher?: callable(string): (string|false|null),
     *   merge_with_existing?: bool
     * } $options
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   filename: string|null,
     *   staging: array<string, mixed>|null,
     *   summary: array<string, int>
     * }
     */
    public static function stageFromUrl(string $startUrl, array $options = []): array
    {
        $empty = self::emptySummary();
        $startUrl = trim($startUrl);
        $parsed = self::normalizeStartUrl($startUrl);
        if ($parsed === null) {
            return self::fail('Bitte eine gültige http(s)-Start-URL angeben.', $startUrl, $empty);
        }
        [$canonical, $originHost] = $parsed;

        /** @var callable(string): (string|false|null)|null $fetcher */
        $fetcher = $options['fetcher'] ?? null;
        if (!is_callable($fetcher)) {
            $fetcher = static fn (string $url): string|false|null => self::defaultFetch($url);
        }

        $queue = [['url' => $canonical, 'depth' => 0]];
        $seen = [];
        $pages = [];
        $warnings = [];

        while ($queue !== [] && count($pages) < self::MAX_URL_PAGES && count($pages) < self::MAX_PAGES) {
            $item = array_shift($queue);
            $url = (string) ($item['url'] ?? '');
            $depth = (int) ($item['depth'] ?? 0);
            $normKey = self::normalizeUrlKey($url);
            if ($url === '' || isset($seen[$normKey])) {
                continue;
            }
            $seen[$normKey] = true;

            $html = null;
            try {
                $html = $fetcher($url);
            } catch (Throwable $e) {
                $warnings[] = 'Abruf fehlgeschlagen (' . $url . '): ' . $e->getMessage();
                continue;
            }
            if (!is_string($html) || $html === '') {
                $warnings[] = 'Keine HTML-Antwort für ' . $url . '.';
                continue;
            }

            $slug = self::slugFromUrl($url);
            $page = self::mapHtmlToPage($html, [
                'source' => 'url',
                'source_path' => null,
                'source_url' => $url,
                'slug_hint' => $slug,
                'asset_base_dir' => null,
            ]);
            $pages[] = $page;

            if ($depth >= self::MAX_URL_DEPTH) {
                continue;
            }
            foreach (self::extractSameOriginLinks($html, $url, $originHost) as $link) {
                $linkKey = self::normalizeUrlKey($link);
                if (!isset($seen[$linkKey])) {
                    $queue[] = ['url' => $link, 'depth' => $depth + 1];
                }
            }
        }

        if ($pages === []) {
            $msg = $warnings !== []
                ? 'Keine Seiten geladen. ' . $warnings[0]
                : 'Keine Seiten von der Start-URL geladen.';

            return self::fail($msg, $canonical, $empty);
        }

        $merge = !empty($options['merge_with_existing']);
        $existing = $merge ? (WebsiteImportStagingStore::load(
            trim((string) ($options['session_key'] ?? '')) !== ''
                ? (string) $options['session_key']
                : self::sessionKey()
        ) ?? null) : null;
        if (is_array($existing) && is_array($existing['pages'] ?? null)) {
            $pages = self::mergePagesBySlug($existing['pages'], $pages, 'zip');
        }

        $result = self::persistStaging($pages, [
            'zip' => $merge && is_array($existing),
            'url' => true,
            'filename' => $canonical,
            'start_url' => $canonical,
            'warnings' => $warnings,
        ], $options, null);

        return $result;
    }

    /**
     * ZIP und optional Start-URL in einem Lauf (ZIP gewinnt bei Slug-Konflikt).
     *
     * @param array{session_key?: string, fetcher?: callable(string): (string|false|null)} $options
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   filename: string|null,
     *   staging: array<string, mixed>|null,
     *   summary: array<string, int>
     * }
     */
    public static function stageFromZipAndUrl(?string $zipPath, ?string $startUrl, array $options = []): array
    {
        $zipPath = $zipPath !== null ? trim($zipPath) : '';
        $startUrl = $startUrl !== null ? trim($startUrl) : '';
        if ($zipPath === '' && $startUrl === '') {
            return self::fail('Bitte ZIP und/oder Start-URL angeben.', null, self::emptySummary());
        }

        if ($zipPath !== '') {
            $zipResult = self::stageFromZip($zipPath, $options);
            if (!$zipResult['ok']) {
                if ($startUrl === '') {
                    return $zipResult;
                }
                // ZIP fehlgeschlagen, URL allein versuchen
                return self::stageFromUrl($startUrl, $options);
            }
            if ($startUrl === '') {
                return $zipResult;
            }
            $options['merge_with_existing'] = true;

            return self::stageFromUrl($startUrl, $options);
        }

        return self::stageFromUrl($startUrl, $options);
    }

    /**
     * @param list<array<string, mixed>> $pages
     * @param array<string, mixed> $meta
     * @param array{session_key?: string} $options
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   filename: string|null,
     *   staging: array<string, mixed>|null,
     *   summary: array<string, int>
     * }
     */
    private static function persistStaging(
        array $pages,
        array $meta,
        array $options,
        ?string $assetSourceDir
    ): array {
        $sessionKey = trim((string) ($options['session_key'] ?? ''));
        if ($sessionKey === '') {
            $sessionKey = self::sessionKey();
        }

        // Neuer Lauf ersetzt Staging derselben Session (Idempotenz ohne Doppel-Seiten in DB).
        if (empty($options['merge_with_existing'])) {
            WebsiteImportStagingStore::clear($sessionKey);
        }

        // Token anlegen (leeres Manifest), dann Assets, dann finales Manifest.
        if (!WebsiteImportStagingStore::hasFile($sessionKey)) {
            WebsiteImportStagingStore::store($sessionKey, [
                'version' => self::STAGING_VERSION,
                'source' => self::SOURCE,
                'pages' => [],
                'summary' => self::emptySummary(),
            ]);
        }

        $pages = self::applyReservedSlugRules($pages);
        $pages = array_slice($pages, 0, self::MAX_PAGES);

        $copiedAssets = [];
        if ($assetSourceDir !== null && is_dir($assetSourceDir)) {
            $copiedAssets = self::copyReferencedAssets($pages, $assetSourceDir, $sessionKey);
            $pages = self::rewriteAssetRefsInPages($pages, $copiedAssets);
        }

        $summary = [
            'pages' => count($pages),
            'pending' => count($pages),
            'assets' => count($copiedAssets),
            'warnings' => count($meta['warnings'] ?? []),
        ];

        $staging = [
            'version' => self::STAGING_VERSION,
            'source' => self::SOURCE,
            'created_at' => date('c'),
            'filename' => (string) ($meta['filename'] ?? ''),
            'start_url' => $meta['start_url'] ?? null,
            'inputs' => [
                'zip' => !empty($meta['zip']),
                'url' => !empty($meta['url']),
            ],
            'pages' => $pages,
            'assets' => array_values($copiedAssets),
            'warnings' => array_values(array_map('strval', $meta['warnings'] ?? [])),
            'summary' => $summary,
            // Explizit: Staging schreibt keine CRM-Seiten und ändert Wartung nicht.
            'publish' => false,
            'maintenance_untouched' => true,
        ];

        WebsiteImportStagingStore::store($sessionKey, $staging);

        return [
            'ok' => true,
            'error' => null,
            'filename' => (string) ($staging['filename'] ?? ''),
            'staging' => $staging,
            'summary' => $summary,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function collectPagesFromDirectory(string $root, string $source): array
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $files = [];
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $ext = strtolower($file->getExtension());
            if ($ext !== 'html' && $ext !== 'htm') {
                continue;
            }
            $full = str_replace('\\', '/', $file->getPathname());
            $rel = ltrim(substr($full, strlen($root)), '/');
            if ($rel === '' || str_contains($rel, '..')) {
                continue;
            }
            $files[] = ['full' => $full, 'rel' => $rel];
        }

        usort($files, static function (array $a, array $b): int {
            $ai = self::isIndexPath($a['rel']) ? 0 : 1;
            $bi = self::isIndexPath($b['rel']) ? 0 : 1;
            if ($ai !== $bi) {
                return $ai <=> $bi;
            }

            return strcmp($a['rel'], $b['rel']);
        });

        $pages = [];
        foreach ($files as $file) {
            if (count($pages) >= self::MAX_PAGES) {
                break;
            }
            $html = (string) file_get_contents($file['full']);
            if ($html === '') {
                continue;
            }
            $pages[] = self::mapHtmlToPage($html, [
                'source' => $source,
                'source_path' => $file['rel'],
                'source_url' => null,
                'slug_hint' => self::slugFromRelativePath($file['rel']),
                'asset_base_dir' => dirname($file['full']),
            ]);
        }

        return $pages;
    }

    /**
     * @param array{
     *   source: string,
     *   source_path: ?string,
     *   source_url: ?string,
     *   slug_hint: string,
     *   asset_base_dir: ?string
     * } $ctx
     * @return array<string, mixed>
     */
    private static function mapHtmlToPage(string $html, array $ctx): array
    {
        $html = self::stripDangerousMarkup($html);
        $title = self::extractTitle($html);
        $slug = WebsitePageRepository::sanitizeSlug((string) ($ctx['slug_hint'] ?? ''));
        if ($slug === '') {
            $slug = 'seite';
        }
        if ($title === '') {
            $title = ucwords(str_replace('-', ' ', $slug));
        }

        $blocks = self::extractBlocks($html, $ctx['asset_base_dir'] ?? null);
        if ($blocks === []) {
            $plain = WebsiteContent::normalizePlainText($html);
            if ($plain !== '') {
                $blocks[] = [
                    'id' => self::newId('blk'),
                    'type' => 'text',
                    'text' => mb_substr($plain, 0, 8000),
                ];
            }
        }

        $layout = [
            'rows' => [[
                'id' => self::newId('row'),
                'columns' => [[
                    'id' => self::newId('col'),
                    'width' => 12,
                    'blocks' => $blocks,
                ]],
            ]],
        ];

        $nav = self::extractNavHints($html);

        return [
            'id' => self::newId('page'),
            'status' => 'pending',
            'source' => (string) $ctx['source'],
            'source_path' => $ctx['source_path'],
            'source_url' => $ctx['source_url'],
            'slug' => $slug,
            'slug_warning' => null,
            'title' => $title,
            'layout' => $layout,
            'nav_links' => $nav,
            'notes' => [],
            'target_status' => WebsitePageRepository::STATUS_DRAFT,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function extractBlocks(string $html, ?string $assetBaseDir): array
    {
        $blocks = [];
        if (!class_exists(DOMDocument::class)) {
            return $blocks;
        }

        $dom = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $loaded = @$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!$loaded) {
            return $blocks;
        }

        $xpath = new DOMXPath($dom);
        $body = $dom->getElementsByTagName('body')->item(0);
        if ($body === null) {
            return $blocks;
        }

        // Skripte/iframes entfernen
        foreach (['script', 'iframe', 'noscript', 'style'] as $tag) {
            $nodes = $body->getElementsByTagName($tag);
            $remove = [];
            foreach ($nodes as $n) {
                $remove[] = $n;
            }
            foreach ($remove as $n) {
                $n->parentNode?->removeChild($n);
            }
        }

        $walker = $xpath->query('.//h1|.//h2|.//h3|.//h4|.//h5|.//h6|.//p|.//img|.//li', $body);
        if ($walker === false) {
            return $blocks;
        }

        $seenText = [];
        foreach ($walker as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($node->tagName);
            if (preg_match('/^h([1-6])$/', $tag, $m) === 1) {
                $text = WebsiteContent::normalizePlainText($node->textContent ?? '');
                if ($text === '' || isset($seenText[$text])) {
                    continue;
                }
                $seenText[$text] = true;
                $blocks[] = [
                    'id' => self::newId('blk'),
                    'type' => 'heading',
                    'text' => mb_substr($text, 0, 500),
                    'level' => 'h' . $m[1],
                ];
                continue;
            }
            if ($tag === 'p' || $tag === 'li') {
                $text = WebsiteContent::normalizePlainText($node->textContent ?? '');
                if ($text === '' || isset($seenText[$text])) {
                    continue;
                }
                $seenText[$text] = true;
                $blocks[] = [
                    'id' => self::newId('blk'),
                    'type' => 'text',
                    'text' => mb_substr($text, 0, 4000),
                ];
                continue;
            }
            if ($tag === 'img') {
                $src = trim((string) $node->getAttribute('src'));
                $alt = WebsiteContent::normalizePlainText((string) $node->getAttribute('alt'));
                if ($src === '' || preg_match('#^(https?:)?//#i', $src) === 1 || str_starts_with($src, 'data:')) {
                    // Fremd-URLs / data-URI: nur Hinweis, kein Remote-Fetch in Welle 1
                    if ($src !== '' && !str_starts_with(strtolower($src), 'javascript:')) {
                        $blocks[] = [
                            'id' => self::newId('blk'),
                            'type' => 'image',
                            'src' => '',
                            'alt' => $alt,
                            'source_ref' => $src,
                        ];
                    }
                    continue;
                }
                $rel = self::normalizeRelativeAsset($src);
                $blocks[] = [
                    'id' => self::newId('blk'),
                    'type' => 'image',
                    'src' => $rel,
                    'alt' => $alt,
                    'source_ref' => $rel,
                    'source_file' => $assetBaseDir !== null
                        ? self::resolveLocalAsset($assetBaseDir, $rel)
                        : null,
                ];
            }
            if (count($blocks) >= 80) {
                break;
            }
        }

        return $blocks;
    }

    private static function extractTitle(string $html): string
    {
        if (preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m) === 1) {
            $t = WebsiteContent::normalizePlainText($m[1]);
            if ($t !== '') {
                return mb_substr($t, 0, 200);
            }
        }
        if (preg_match('#<h1[^>]*>(.*?)</h1>#is', $html, $m) === 1) {
            return mb_substr(WebsiteContent::normalizePlainText($m[1]), 0, 200);
        }

        return '';
    }

    /**
     * @return list<array{label: string, href: string}>
     */
    private static function extractNavHints(string $html): array
    {
        $out = [];
        if (preg_match_all('#<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', $html, $matches, PREG_SET_ORDER) !== false) {
            foreach ($matches as $m) {
                $href = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $label = WebsiteContent::normalizePlainText($m[2]);
                if ($href === '' || str_starts_with(strtolower($href), 'javascript:')) {
                    continue;
                }
                if ($label === '') {
                    $label = $href;
                }
                $out[] = ['label' => mb_substr($label, 0, 80), 'href' => mb_substr($href, 0, 300)];
                if (count($out) >= 30) {
                    break;
                }
            }
        }

        return $out;
    }

    private static function stripDangerousMarkup(string $html): string
    {
        $html = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html) ?? $html;
        $html = preg_replace('#<iframe\b[^>]*>.*?</iframe>#is', '', $html) ?? $html;
        $html = preg_replace('/\son\w+\s*=\s*(["\']).*?\1/is', '', $html) ?? $html;
        $html = preg_replace('/\son\w+\s*=\s*[^\s>]+/is', '', $html) ?? $html;

        return $html;
    }

    /**
     * @param list<array<string, mixed>> $pages
     * @return list<array<string, mixed>>
     */
    private static function applyReservedSlugRules(array $pages): array
    {
        $used = [];
        foreach ($pages as &$page) {
            $slug = WebsitePageRepository::sanitizeSlug((string) ($page['slug'] ?? ''));
            if ($slug === '') {
                $slug = 'seite';
            }
            $warning = null;
            if (in_array($slug, self::RESERVED_SLUGS, true)) {
                $warning = 'System-Slug „' . $slug . '“ ist reserviert — alternativer Vorschlag.';
                $slug = $slug . '-import';
            }
            $base = $slug;
            $n = 2;
            while (isset($used[$slug])) {
                $slug = $base . '-' . $n;
                $n++;
            }
            $used[$slug] = true;
            $page['slug'] = $slug;
            if ($warning !== null) {
                $page['slug_warning'] = $warning;
                $notes = is_array($page['notes'] ?? null) ? $page['notes'] : [];
                $notes[] = $warning;
                $page['notes'] = $notes;
            }
        }
        unset($page);

        return $pages;
    }

    /**
     * @param list<array<string, mixed>> $preferred
     * @param list<array<string, mixed>> $extra
     * @return list<array<string, mixed>>
     */
    private static function mergePagesBySlug(array $preferred, array $extra, string $preferSource): array
    {
        $bySlug = [];
        foreach ($preferred as $page) {
            if (!is_array($page)) {
                continue;
            }
            $slug = WebsitePageRepository::sanitizeSlug((string) ($page['slug'] ?? ''));
            if ($slug === '') {
                continue;
            }
            $bySlug[$slug] = $page;
        }
        foreach ($extra as $page) {
            if (!is_array($page)) {
                continue;
            }
            $slug = WebsitePageRepository::sanitizeSlug((string) ($page['slug'] ?? ''));
            if ($slug === '') {
                continue;
            }
            if (isset($bySlug[$slug])) {
                $existingSource = (string) ($bySlug[$slug]['source'] ?? '');
                if ($existingSource === $preferSource) {
                    continue; // ZIP behalten
                }
            }
            if (!isset($bySlug[$slug])) {
                $bySlug[$slug] = $page;
            }
        }

        return array_values($bySlug);
    }

    /**
     * @param list<array<string, mixed>> $pages
     * @return array<string, array{ref: string, stored: string, bytes: int}>
     */
    private static function copyReferencedAssets(array $pages, string $extractRoot, string $sessionKey): array
    {
        $extractRoot = rtrim(str_replace('\\', '/', $extractRoot), '/');
        $assetDir = WebsiteImportStagingStore::ensureAssetsDirectory($sessionKey);
        $copied = [];

        foreach ($pages as $page) {
            if (!is_array($page)) {
                continue;
            }
            $layout = $page['layout'] ?? [];
            if (!is_array($layout)) {
                continue;
            }
            foreach (($layout['rows'] ?? []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                foreach (($row['columns'] ?? []) as $col) {
                    if (!is_array($col)) {
                        continue;
                    }
                    foreach (($col['blocks'] ?? []) as $block) {
                        if (!is_array($block) || (string) ($block['type'] ?? '') !== 'image') {
                            continue;
                        }
                        $srcFile = $block['source_file'] ?? null;
                        $ref = (string) ($block['source_ref'] ?? $block['src'] ?? '');
                        if (!is_string($srcFile) || $srcFile === '' || !is_file($srcFile)) {
                            continue;
                        }
                        $srcFile = str_replace('\\', '/', $srcFile);
                        if (!str_starts_with($srcFile, $extractRoot . '/') && $srcFile !== $extractRoot) {
                            continue;
                        }
                        $safeName = self::safeAssetName($ref !== '' ? $ref : basename($srcFile));
                        if (isset($copied[$ref])) {
                            continue;
                        }
                        $dest = $assetDir . '/' . $safeName;
                        if (!is_dir(dirname($dest))) {
                            @mkdir(dirname($dest), 0775, true);
                        }
                        if (!@copy($srcFile, $dest)) {
                            continue;
                        }
                        $copied[$ref !== '' ? $ref : $safeName] = [
                            'ref' => $ref !== '' ? $ref : $safeName,
                            'stored' => $safeName,
                            'bytes' => (int) (filesize($dest) ?: 0),
                        ];
                    }
                }
            }
        }

        return $copied;
    }

    /**
     * @param list<array<string, mixed>> $pages
     * @param array<string, array{ref: string, stored: string, bytes: int}> $copied
     * @return list<array<string, mixed>>
     */
    private static function rewriteAssetRefsInPages(array $pages, array $copied): array
    {
        foreach ($pages as &$page) {
            if (!is_array($page)) {
                continue;
            }
            $layout = $page['layout'] ?? null;
            if (!is_array($layout)) {
                continue;
            }
            foreach ($layout['rows'] as &$row) {
                if (!is_array($row)) {
                    continue;
                }
                foreach ($row['columns'] as &$col) {
                    if (!is_array($col)) {
                        continue;
                    }
                    foreach ($col['blocks'] as &$block) {
                        if (!is_array($block) || (string) ($block['type'] ?? '') !== 'image') {
                            continue;
                        }
                        $ref = (string) ($block['source_ref'] ?? $block['src'] ?? '');
                        if ($ref !== '' && isset($copied[$ref])) {
                            $block['src'] = 'staging://' . $copied[$ref]['stored'];
                            $block['asset_stored'] = $copied[$ref]['stored'];
                        }
                        unset($block['source_file']);
                    }
                    unset($block);
                }
                unset($col);
            }
            unset($row);
            $page['layout'] = $layout;
        }
        unset($page);

        return $pages;
    }

    private static function slugFromRelativePath(string $rel): string
    {
        $rel = str_replace('\\', '/', $rel);
        if (self::isIndexPath($rel)) {
            // Wurzel-index → Startseite; Unterordner-index → Ordnername
            $dir = trim(dirname($rel), '/.');
            if ($dir === '' || $dir === '.') {
                return 'startseite';
            }

            return WebsitePageRepository::sanitizeSlug($dir);
        }
        $base = pathinfo($rel, PATHINFO_FILENAME);

        return WebsitePageRepository::sanitizeSlug((string) $base);
    }

    private static function isIndexPath(string $rel): bool
    {
        $base = strtolower(basename(str_replace('\\', '/', $rel)));

        return $base === 'index.html' || $base === 'index.htm';
    }

    private static function slugFromUrl(string $url): string
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '/');
        $path = trim($path, '/');
        if ($path === '' || strtolower($path) === 'index.html' || strtolower($path) === 'index.htm') {
            return 'startseite';
        }
        if (preg_match('#^(.*)/(index\.html?)$#i', $path, $m) === 1) {
            return WebsitePageRepository::sanitizeSlug($m[1]);
        }
        $path = preg_replace('#\.html?$#i', '', $path) ?? $path;

        return WebsitePageRepository::sanitizeSlug($path);
    }

    /**
     * @return array{0: string, 1: string}|null canonical URL + host
     */
    private static function normalizeStartUrl(string $url): ?array
    {
        if ($url === '') {
            return null;
        }
        if (!preg_match('#^https?://#i', $url)) {
            return null;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }
        $host = strtolower((string) $parts['host']);
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        $path = (string) ($parts['path'] ?? '/');
        if ($path === '') {
            $path = '/';
        }
        $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';
        $canonical = $scheme . '://' . $host . $port . $path . $query;

        return [$canonical, $host];
    }

    private static function normalizeUrlKey(string $url): string
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return strtolower($url);
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '/');
        if ($path === '') {
            $path = '/';
        }
        // Fragment ignorieren
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';

        return $scheme . '://' . $host . $path . $query;
    }

    /**
     * @return list<string>
     */
    private static function extractSameOriginLinks(string $html, string $baseUrl, string $originHost): array
    {
        $out = [];
        if (preg_match_all('#href=["\']([^"\']+)["\']#i', $html, $m) < 1) {
            return [];
        }
        foreach ($m[1] as $href) {
            $href = trim(html_entity_decode((string) $href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($href === '' || str_starts_with($href, '#') || str_starts_with(strtolower($href), 'mailto:')) {
                continue;
            }
            if (preg_match('#^javascript:#i', $href) === 1) {
                continue;
            }
            $abs = self::resolveUrl($baseUrl, $href);
            if ($abs === null) {
                continue;
            }
            $host = strtolower((string) (parse_url($abs, PHP_URL_HOST) ?? ''));
            if ($host !== $originHost) {
                continue;
            }
            $path = (string) (parse_url($abs, PHP_URL_PATH) ?? '');
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            // Nur HTML / Pfade ohne Endung (keine Bilder/CSS)
            if ($ext !== '' && !in_array($ext, ['html', 'htm', 'php'], true)) {
                continue;
            }
            $out[] = $abs;
            if (count($out) >= 40) {
                break;
            }
        }

        return array_values(array_unique($out));
    }

    private static function resolveUrl(string $base, string $href): ?string
    {
        if (preg_match('#^https?://#i', $href) === 1) {
            return $href;
        }
        $baseParts = parse_url($base);
        if (!is_array($baseParts) || empty($baseParts['scheme']) || empty($baseParts['host'])) {
            return null;
        }
        $scheme = $baseParts['scheme'];
        $host = $baseParts['host'];
        $port = isset($baseParts['port']) ? ':' . (int) $baseParts['port'] : '';
        if (str_starts_with($href, '//')) {
            return $scheme . ':' . $href;
        }
        if (str_starts_with($href, '/')) {
            return $scheme . '://' . $host . $port . $href;
        }
        $basePath = (string) ($baseParts['path'] ?? '/');
        if (!str_ends_with($basePath, '/')) {
            $basePath = dirname($basePath);
            if ($basePath === '\\' || $basePath === '.') {
                $basePath = '/';
            }
            $basePath = rtrim(str_replace('\\', '/', $basePath), '/') . '/';
        }
        $path = $basePath . $href;
        $parts = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $seg;
        }

        return $scheme . '://' . $host . $port . '/' . implode('/', $parts);
    }

    private static function defaultFetch(string $url): string|false|null
    {
        $ctx = stream_context_create([
            'http' => [
                'timeout' => self::URL_TIMEOUT_SEC,
                'follow_location' => 1,
                'max_redirects' => 3,
                'user_agent' => 'DG-CRM-WebsiteImport/1.0',
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        return $raw;
    }

    private static function normalizeRelativeAsset(string $src): string
    {
        $src = str_replace('\\', '/', $src);
        $src = preg_replace('#^\./#', '', $src) ?? $src;

        return ltrim($src, '/');
    }

    private static function resolveLocalAsset(string $baseDir, string $rel): ?string
    {
        $baseDir = rtrim(str_replace('\\', '/', $baseDir), '/');
        $rel = self::normalizeRelativeAsset($rel);
        if ($rel === '' || str_contains($rel, '..')) {
            return null;
        }
        $full = $baseDir . '/' . $rel;
        if (!is_file($full)) {
            // relativ zur Entpack-Wurzel versuchen (baseDir = Seitenordner)
            return null;
        }

        return $full;
    }

    private static function safeAssetName(string $ref): string
    {
        $ref = str_replace('\\', '/', $ref);
        $ref = ltrim($ref, '/');
        $ref = preg_replace('#[^a-zA-Z0-9._/-]+#', '-', $ref) ?? 'asset';
        $ref = trim($ref, '/');
        if ($ref === '') {
            $ref = 'asset-' . bin2hex(random_bytes(4));
        }

        return $ref;
    }

    private static function newId(string $prefix): string
    {
        return $prefix . '-' . bin2hex(random_bytes(4));
    }

    /** @return array{pages: int, pending: int, assets: int, warnings: int} */
    private static function emptySummary(): array
    {
        return [
            'pages' => 0,
            'pending' => 0,
            'assets' => 0,
            'warnings' => 0,
        ];
    }

    /**
     * @param array{pages: int, pending: int, assets: int, warnings: int} $summary
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   filename: string|null,
     *   staging: null,
     *   summary: array<string, int>
     * }
     */
    private static function fail(string $error, ?string $filename, array $summary): array
    {
        return [
            'ok' => false,
            'error' => $error,
            'filename' => $filename,
            'staging' => null,
            'summary' => $summary,
        ];
    }

    private static function rmTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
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
}
