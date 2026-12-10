<?php
declare(strict_types=1);

/**
 * Leichte Registry für CRM-App-Seiten (Welle 3 / Vorbereitung).
 *
 * Routing und ACL bleiben in index.php + MenuRegistry.
 * Hier können Screens und Metadaten zentral nachgeschlagen werden,
 * ohne die elseif-Kette sofort ersetzen zu müssen.
 */
final class CrmPageRegistry
{
    /** @var array<string, array{title?:string, module?:string, screen?:callable}> */
    private static array $pages = [];

    /**
     * @param array{title?:string, module?:string, screen?:callable} $meta
     */
    public static function register(string $page, array $meta): void
    {
        $page = trim($page);
        if ($page === '') {
            return;
        }
        self::$pages[$page] = $meta;
    }

    public static function has(string $page): bool
    {
        return isset(self::$pages[trim($page)]);
    }

    /**
     * @return array{title?:string, module?:string, screen?:callable}|null
     */
    public static function get(string $page): ?array
    {
        $page = trim($page);

        return self::$pages[$page] ?? null;
    }

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_keys(self::$pages);
    }

    public static function title(string $page, string $fallback = ''): string
    {
        $meta = self::get($page);
        if ($meta === null) {
            return $fallback;
        }

        return trim((string) ($meta['title'] ?? '')) !== ''
            ? (string) $meta['title']
            : $fallback;
    }

    /**
     * Optional: Screen-Factory aufrufen (wenn registriert).
     *
     * @param array<string, mixed> $context
     */
    public static function buildScreen(string $page, array $context = []): ?CrmAppScreen
    {
        $meta = self::get($page);
        if ($meta === null || !isset($meta['screen']) || !is_callable($meta['screen'])) {
            return null;
        }
        $screen = ($meta['screen'])($context);

        return $screen instanceof CrmAppScreen ? $screen : null;
    }

    /** Nur für Tests. */
    public static function reset(): void
    {
        self::$pages = [];
    }
}
