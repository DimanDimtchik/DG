<?php
declare(strict_types=1);

/**
 * Hilfe-Katalog aus JSON-Dateien unter locales/{sprache}/help/.
 * Die Suche filtert Label, Zweck und Bereich. Leere Suche zeigt die ganze Liste.
 */
final class HelpCatalog
{
    private static ?string $root = null;

    /** @var array<string, array{playable: bool, href: string}>|null */
    private static ?array $videoProbe = null;

    /** @var array<string, array{playable: bool, href: string}>|null */
    private static ?array $videoIndex = null;

    public static function setRoot(?string $root): void
    {
        self::$root = $root !== null && $root !== '' ? rtrim(str_replace('\\', '/', $root), '/') : null;
        self::$videoIndex = null;
    }

    /**
     * Nur für den Selftest: Abspielbarkeit und Link je Clip setzen.
     *
     * @param array<string, array{playable?: bool, href?: string}>|null $probe
     */
    public static function setVideoProbe(?array $probe): void
    {
        self::$videoProbe = $probe;
        self::$videoIndex = null;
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
     * Kennung eines Maskenfeldes: Seite, Reiter falls vorhanden, Feldname.
     * Dieselbe Regel wie beim Aufbau des Katalogs.
     */
    public static function fieldId(string $page, string $name, string $tab = ''): string
    {
        $raw = $page . ($tab !== '' ? '-' . $tab : '') . '-' . $name;
        $id = strtolower($raw);
        $id = str_replace(['[', ']'], ['-', ''], $id);
        $id = preg_replace('/[^a-z0-9]+/', '-', $id) ?? $id;
        $id = trim($id, '-');
        if ($id === '') {
            $id = 'feld';
        }

        return $id;
    }

    /**
     * Adresse der Detailansicht, wenn der Aufruf von der Maske kommt.
     */
    public static function fieldHelpHref(string $id): string
    {
        $id = trim($id);
        if ($id === '' || str_contains($id, '/') || str_contains($id, '\\') || str_contains($id, '..')) {
            return '';
        }

        return '/app?page=hilfe&eintrag=' . rawurlencode($id) . '&von=maske';
    }

    /**
     * Taste nur, wenn der Katalog die Kennung kennt und der Benutzer Hilfe öffnen darf.
     */
    public static function fieldHelpVisible(string $id, ?User $user): bool
    {
        if (!$user instanceof User) {
            return false;
        }
        if (!class_exists('MenuRegistry') || !MenuRegistry::canAccess($user, 'hilfe')) {
            return false;
        }

        return self::find($id) !== null;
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
                $videos = is_array($entry['videos'] ?? null) ? $entry['videos'] : [];
                $entry['videos'] = self::resolveVideos($videos);

                return $entry;
            }
        }

        return null;
    }

    /**
     * Link nur, wenn der Clip auf dieser Instanz eine Datei hat und die Akademie erreichbar ist.
     */
    public static function videoHrefAllowed(string $href, ?User $user): bool
    {
        $href = trim($href);
        if ($href === '' || !str_starts_with($href, '/app?page=akademie&')) {
            return false;
        }
        if (!$user instanceof User) {
            return false;
        }

        return class_exists('MenuRegistry') && MenuRegistry::canAccess($user, 'akademie');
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
                if ($slug !== '' && preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug) !== 1) {
                    $slug = '';
                }
                if ($slug === '' && $title === '') {
                    continue;
                }
                $videos[] = [
                    'slug' => $slug,
                    'titel' => $title,
                    'href' => '',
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

    /**
     * @param list<array<string, mixed>> $videos
     * @return list<array{slug: string, titel: string, href: string}>
     */
    private static function resolveVideos(array $videos): array
    {
        $resolved = [];
        foreach ($videos as $video) {
            if (!is_array($video)) {
                continue;
            }
            $slug = trim((string) ($video['slug'] ?? ''));
            $title = trim((string) ($video['titel'] ?? ''));
            if ($slug === '' && $title === '') {
                continue;
            }
            $state = $slug !== '' ? self::videoState($slug) : ['playable' => false, 'href' => ''];
            $href = '';
            if (!empty($state['playable'])) {
                $candidate = trim((string) ($state['href'] ?? ''));
                if ($candidate !== '' && str_starts_with($candidate, '/app?page=akademie&') && !str_contains($candidate, '//')) {
                    $href = $candidate;
                }
            }
            $resolved[] = [
                'slug' => $slug,
                'titel' => $title,
                'href' => $href,
            ];
        }

        return $resolved;
    }

    /**
     * @return array{playable: bool, href: string}
     */
    private static function videoState(string $slug): array
    {
        if (self::$videoProbe !== null) {
            $row = self::$videoProbe[$slug] ?? null;
            if (!is_array($row)) {
                return ['playable' => false, 'href' => ''];
            }

            return [
                'playable' => !empty($row['playable']),
                'href' => trim((string) ($row['href'] ?? '')),
            ];
        }

        $index = self::videoIndex();

        return $index[$slug] ?? ['playable' => false, 'href' => ''];
    }

    /**
     * @return array<string, array{playable: bool, href: string}>
     */
    private static function videoIndex(): array
    {
        if (self::$videoIndex !== null) {
            return self::$videoIndex;
        }

        $index = [];
        if (class_exists('Database') && Database::isConfigured() && class_exists('AcademyRepository') && class_exists('AcademyModulePresentation')) {
            $index = self::videoIndexFromDatabase();
        } else {
            $index = self::videoIndexFromFiles();
        }
        self::$videoIndex = $index;

        return $index;
    }

    /**
     * Ohne Datenbank zählt die Datei im Speicher dieser Instanz. Ein Modul-Link braucht die Datenbank.
     *
     * @return array<string, array{playable: bool, href: string}>
     */
    private static function videoIndexFromFiles(): array
    {
        $index = [];
        if (!class_exists('AcademyTrainingCatalog')) {
            return $index;
        }
        foreach (AcademyTrainingCatalog::all() as $item) {
            $slug = trim((string) ($item['slug'] ?? ''));
            $path = trim((string) ($item['video_path'] ?? ''));
            if ($slug === '' || $path === '') {
                continue;
            }
            $index[$slug] = [
                'playable' => AcademyTrainingCatalog::mp4Exists($path),
                'href' => '',
            ];
        }

        return $index;
    }

    /**
     * @return array<string, array{playable: bool, href: string}>
     */
    private static function videoIndexFromDatabase(): array
    {
        $index = [];
        try {
            $modules = AcademyRepository::allVideos(true, false);
        } catch (Throwable) {
            return self::videoIndexFromFiles();
        }

        $courseByModule = self::publishedCourseByModule();
        foreach ($modules as $module) {
            if (!is_array($module)) {
                continue;
            }
            $slug = AcademyModulePresentation::videoSlug($module);
            if ($slug === '') {
                continue;
            }
            $playable = AcademyRepository::moduleHasPlayableVideo($module);
            $moduleId = (int) ($module['id'] ?? 0);
            $courseSlug = $courseByModule[$moduleId] ?? '';
            $href = '';
            if ($playable && $moduleId > 0 && $courseSlug !== '' && preg_match('/^[a-z0-9][a-z0-9-]*$/', $courseSlug) === 1) {
                $href = '/app?page=akademie&view=modul&slug=' . rawurlencode($courseSlug) . '&module_id=' . $moduleId;
            } elseif ($playable && $moduleId > 0) {
                // Schulungsclips liegen oft ohne Kurs vor. Der Clip bleibt trotzdem abspielbar.
                $href = '/app?page=akademie&view=clip&module_id=' . $moduleId;
            }
            $index[$slug] = [
                'playable' => $playable,
                'href' => $href,
            ];
        }

        return $index;
    }

    /**
     * @return array<int, string>
     */
    private static function publishedCourseByModule(): array
    {
        $map = [];
        try {
            $courses = AcademyRepository::publishedCourses();
        } catch (Throwable) {
            return $map;
        }
        foreach ($courses as $course) {
            if (!is_array($course)) {
                continue;
            }
            $courseId = (int) ($course['id'] ?? 0);
            $slug = trim((string) ($course['slug'] ?? ''));
            if ($courseId < 1 || $slug === '') {
                continue;
            }
            try {
                $moduleIds = AcademyRepository::moduleIdsForCourse($courseId);
            } catch (Throwable) {
                continue;
            }
            foreach ($moduleIds as $moduleId) {
                $moduleId = (int) $moduleId;
                if ($moduleId > 0 && !isset($map[$moduleId])) {
                    $map[$moduleId] = $slug;
                }
            }
        }

        return $map;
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
