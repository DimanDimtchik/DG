<?php
declare(strict_types=1);

/**
 * Hilfe-Katalog aus JSON-Dateien unter locales/{sprache}/help/.
 * Die Suche filtert Label, Zweck und Bereich. Leere Suche zeigt die ganze Liste.
 */
final class HelpCatalog
{
    private static ?string $root = null;

    public static function setRoot(?string $root): void
    {
        self::$root = $root !== null && $root !== '' ? rtrim(str_replace('\\', '/', $root), '/') : null;
    }

    public static function catalogRoot(): string
    {
        if (self::$root !== null) {
            return self::$root;
        }

        return class_exists('UiLocale') ? UiLocale::catalogRoot() : (DG_ROOT . '/locales');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function all(?string $locale = null): array
    {
        $locale = self::normalizeLocale($locale);
        $entries = self::loadLocale(UiLocale::DEFAULT);
        if ($locale !== UiLocale::DEFAULT) {
            foreach (self::loadLocale($locale) as $id => $entry) {
                $entries[$id] = $entry;
            }
        }

        $list = array_values($entries);
        usort($list, static function (array $left, array $right): int {
            $byLabel = strcasecmp((string) ($left['label'] ?? ''), (string) ($right['label'] ?? ''));
            if ($byLabel !== 0) {
                return $byLabel;
            }

            return strcasecmp((string) ($left['id'] ?? ''), (string) ($right['id'] ?? ''));
        });

        return $list;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function search(string $query, ?string $locale = null): array
    {
        $query = trim($query);
        $entries = self::all($locale);
        if ($query === '') {
            return $entries;
        }

        $needle = self::fold($query);
        $hits = [];
        foreach ($entries as $entry) {
            $haystack = self::fold(
                (string) ($entry['label'] ?? '') . "\n"
                . (string) ($entry['zweck'] ?? '') . "\n"
                . (string) ($entry['bereich'] ?? '')
            );
            if ($haystack !== '' && str_contains($haystack, $needle)) {
                $hits[] = $entry;
            }
        }

        return $hits;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $id, ?string $locale = null): ?array
    {
        $id = trim($id);
        if ($id === '' || str_contains($id, '/') || str_contains($id, '\\') || str_contains($id, '..')) {
            return null;
        }

        foreach (self::all($locale) as $entry) {
            if ((string) ($entry['id'] ?? '') === $id) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Seiten-Slug aus dem Pflegeort, nur interne CRM-Adresse.
     */
    public static function carePageSlug(string $href): string
    {
        $href = trim($href);
        if ($href === '' || !str_starts_with($href, '/app')) {
            return '';
        }

        $query = parse_url($href, PHP_URL_QUERY);
        if (!is_string($query) || $query === '') {
            return '';
        }

        $params = [];
        parse_str($query, $params);
        $page = trim((string) ($params['page'] ?? ''));
        if ($page === '' || preg_match('/^[a-z0-9][a-z0-9_-]*$/', $page) !== 1) {
            return '';
        }

        return $page;
    }

    public static function careHrefAllowed(string $href, ?User $user): bool
    {
        if (!$user instanceof User) {
            return false;
        }

        $slug = self::carePageSlug($href);
        if ($slug === '') {
            return false;
        }

        return class_exists('MenuRegistry') && MenuRegistry::canAccess($user, $slug);
    }

    private static function normalizeLocale(?string $locale): string
    {
        if (class_exists('UiLocale')) {
            $normalized = UiLocale::normalize($locale);
            if ($normalized !== null) {
                return $normalized;
            }

            return UiLocale::current();
        }

        $locale = strtolower(trim((string) $locale));

        return $locale === 'en' ? 'en' : 'de';
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function loadLocale(string $locale): array
    {
        $dir = self::catalogRoot() . '/' . $locale . '/help';
        if (!is_dir($dir)) {
            return [];
        }

        $files = glob($dir . '/*.json') ?: [];
        sort($files, SORT_STRING);
        $entries = [];
        foreach ($files as $file) {
            if (!is_readable($file) || !self::fileInside($file, $dir)) {
                continue;
            }
            $raw = file_get_contents($file);
            if ($raw === false || trim($raw) === '') {
                continue;
            }
            $data = json_decode($raw, true);
            if (!is_array($data)) {
                continue;
            }
            $entry = self::normalizeEntry($data);
            if ($entry === null) {
                continue;
            }
            $entries[$entry['id']] = $entry;
        }

        return $entries;
    }

    /**
     * @param array<mixed> $data
     * @return array<string, mixed>|null
     */
    private static function normalizeEntry(array $data): ?array
    {
        $id = trim((string) ($data['id'] ?? ''));
        if ($id === '' || str_contains($id, '/') || str_contains($id, '\\') || str_contains($id, '..')) {
            return null;
        }

        $dependencies = [];
        if (isset($data['abhaengigkeiten']) && is_array($data['abhaengigkeiten'])) {
            foreach ($data['abhaengigkeiten'] as $item) {
                if (is_string($item) || is_numeric($item)) {
                    $text = trim((string) $item);
                    if ($text !== '') {
                        $dependencies[] = $text;
                    }
                }
            }
        }

        $videos = [];
        if (isset($data['videos']) && is_array($data['videos'])) {
            foreach ($data['videos'] as $video) {
                if (!is_array($video)) {
                    continue;
                }
                $slug = trim((string) ($video['slug'] ?? $video['akademie'] ?? ''));
                $title = trim((string) ($video['titel'] ?? $video['title'] ?? ''));
                if ($slug === '' && $title === '') {
                    continue;
                }
                $videos[] = [
                    'slug' => $slug,
                    'titel' => $title,
                ];
            }
        }

        return [
            'id' => $id,
            'label' => trim((string) ($data['label'] ?? '')),
            'bereich' => trim((string) ($data['bereich'] ?? '')),
            'feld' => trim((string) ($data['feld'] ?? '')),
            'typ' => trim((string) ($data['typ'] ?? '')),
            'muster' => trim((string) ($data['muster'] ?? '')),
            'validierung' => trim((string) ($data['validierung'] ?? '')),
            'zweck' => trim((string) ($data['zweck'] ?? '')),
            'abhaengigkeiten' => $dependencies,
            'pflegeort_text' => trim((string) ($data['pflegeort_text'] ?? '')),
            'pflegeort_href' => trim((string) ($data['pflegeort_href'] ?? '')),
            'videos' => $videos,
        ];
    }

    private static function fold(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        if (function_exists('mb_strtolower')) {
            return mb_strtolower($text, 'UTF-8');
        }

        return strtolower($text);
    }

    private static function fileInside(string $file, string $dir): bool
    {
        $realFile = realpath($file);
        $realDir = realpath($dir);
        if ($realFile === false || $realDir === false) {
            return false;
        }

        return str_starts_with($realFile, $realDir . DIRECTORY_SEPARATOR);
    }
}
