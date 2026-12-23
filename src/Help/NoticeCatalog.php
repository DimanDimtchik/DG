<?php
declare(strict_types=1);

/**
 * Vorankündigungen aus JSON-Dateien unter locales/{sprache}/notice/.
 * Eine kaputte Datei wird übersprungen. Fehlt die Übersetzung, gilt Deutsch.
 * Die Liste ist nach Datum sortiert, bei gleichem Datum nach Kennung.
 */
final class NoticeCatalog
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
     * @return list<array{id: string, datum: string, titel: string, text: string, ziel_text: string, ziel_href: string}>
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
            $byDate = strcmp((string) ($left['datum'] ?? ''), (string) ($right['datum'] ?? ''));
            if ($byDate !== 0) {
                return $byDate;
            }

            return strcmp((string) ($left['id'] ?? ''), (string) ($right['id'] ?? ''));
        });

        return $list;
    }

    /**
     * @return array{id: string, datum: string, titel: string, text: string, ziel_text: string, ziel_href: string}|null
     */
    public static function find(string $id, ?string $locale = null): ?array
    {
        $id = trim($id);
        if (!self::idAllowed($id)) {
            return null;
        }

        foreach (self::all($locale) as $entry) {
            if ($entry['id'] === $id) {
                return $entry;
            }
        }

        return null;
    }

    public static function idAllowed(string $id): bool
    {
        return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $id) === 1;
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
     * @return array<string, array{id: string, datum: string, titel: string, text: string, ziel_text: string, ziel_href: string}>
     */
    private static function loadLocale(string $locale): array
    {
        $dir = self::catalogRoot() . '/' . $locale . '/notice';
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
            if (!is_array($data) || array_is_list($data)) {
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
     * @return array{id: string, datum: string, titel: string, text: string, ziel_text: string, ziel_href: string}|null
     */
    private static function normalizeEntry(array $data): ?array
    {
        $id = trim((string) ($data['id'] ?? ''));
        if (!self::idAllowed($id)) {
            return null;
        }

        $datum = trim((string) ($data['datum'] ?? ''));
        if (!self::datumAllowed($datum)) {
            return null;
        }

        $titel = trim((string) ($data['titel'] ?? ''));
        $text = trim((string) ($data['text'] ?? ''));
        if ($titel === '' || $text === '') {
            return null;
        }

        return [
            'id' => $id,
            'datum' => $datum,
            'titel' => $titel,
            'text' => $text,
            'ziel_text' => trim((string) ($data['ziel_text'] ?? '')),
            'ziel_href' => trim((string) ($data['ziel_href'] ?? '')),
        ];
    }

    private static function datumAllowed(string $datum): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum) !== 1) {
            return false;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $datum);

        return $parsed instanceof DateTimeImmutable && $parsed->format('Y-m-d') === $datum;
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
