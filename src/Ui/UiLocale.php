<?php
declare(strict_types=1);

/**
 * Oberflächensprache und Kataloge.
 *
 * Reihenfolge: Benutzer, sonst Cookie vor dem Login, sonst Instanzstandard.
 * Fehlende Übersetzung zeigt den deutschen Text. Der Schlüssel erscheint nicht.
 * Speichern der Wahl: Cookie immer, Benutzerkonto wenn angemeldet.
 * Datum bleibt unberührt.
 */
final class UiLocale
{
    public const DEFAULT = 'de';

    public const COOKIE = 'dg_ui_locale';

    public const SESSION_CHOICE = 'dg_ui_locale_choice';

    /** @var list<string> */
    public const SUPPORTED = ['de', 'en'];

    private static ?string $catalogRoot = null;

    private static ?string $current = null;

    private static ?string $instanceOverride = null;

    /** @var array<string, array<string, string>> */
    private static array $catalogs = [];

    public static function catalogRoot(): string
    {
        return self::$catalogRoot ?? (DG_ROOT . '/locales');
    }

    public static function setCatalogRoot(?string $root): void
    {
        self::$catalogRoot = $root !== null && $root !== '' ? rtrim($root, '/') : null;
        self::$catalogs = [];
    }

    public static function setInstanceLocale(?string $locale): void
    {
        $normalized = self::normalize($locale);
        self::$instanceOverride = $normalized;
    }

    public static function instanceLocale(): string
    {
        return self::$instanceOverride ?? self::DEFAULT;
    }

    /**
     * Sprache nach E2. Ungültige Werte fallen durch.
     */
    public static function resolve(?string $userLocale, ?string $cookieLocale, ?string $instanceLocale, bool $loggedIn): string
    {
        if ($loggedIn) {
            $user = self::normalize($userLocale);
            if ($user !== null) {
                return $user;
            }
        } else {
            $cookie = self::normalize($cookieLocale);
            if ($cookie !== null) {
                return $cookie;
            }
        }

        return self::normalize($instanceLocale) ?? self::DEFAULT;
    }

    public static function boot(): void
    {
        $loggedIn = false;
        $userLocale = null;
        try {
            $user = AuthService::user();
            if ($user !== null) {
                $loggedIn = true;
                $userLocale = self::storedUserLocale($user->id);
                if ($userLocale === null && ($user->id < 1 || !Database::isConfigured())) {
                    $userLocale = self::sessionChoice();
                }
            }
        } catch (Throwable) {
            $loggedIn = false;
            $userLocale = null;
        }

        $cookie = isset($_COOKIE[self::COOKIE]) ? (string) $_COOKIE[self::COOKIE] : null;
        self::use(self::resolve($userLocale, $cookie, self::instanceLocale(), $loggedIn));
    }

    public static function use(string $locale): void
    {
        self::$current = self::normalize($locale) ?? self::DEFAULT;
    }

    public static function current(): string
    {
        if (self::$current === null) {
            self::boot();
        }

        return self::$current ?? self::DEFAULT;
    }

    /** Seitensprache für `html lang`. Folgt der Oberflächensprache. */
    public static function htmlLang(): string
    {
        return self::current();
    }

    public static function reset(): void
    {
        self::$catalogRoot = null;
        self::$current = null;
        self::$instanceOverride = null;
        self::$catalogs = [];
    }

    /**
     * Katalogtext. Fehlt die Übersetzung, gilt Deutsch. Fehlt auch Deutsch, bleibt die Ausgabe leer.
     */
    public static function t(string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            return '';
        }

        $locale = self::current();
        $text = self::lookup($locale, $key);
        if ($text !== null) {
            return $text;
        }
        if ($locale !== self::DEFAULT) {
            $fallback = self::lookup(self::DEFAULT, $key);
            if ($fallback !== null) {
                return $fallback;
            }
        }

        return '';
    }

    /**
     * Katalogtext mit deutschem Rückfall aus dem Aufrufer.
     * Fehlt der Schlüssel, erscheint der übergebene deutsche Text, nie der Schlüssel.
     */
    public static function text(string $key, string $german = ''): string
    {
        $shown = self::t($key);
        if ($shown !== '') {
            return $shown;
        }

        return $german;
    }

    /**
     * Katalogtext mit Platzhaltern `{name}`.
     *
     * @param array<string, scalar|null> $vars
     */
    public static function tf(string $key, array $vars, string $german = ''): string
    {
        $text = self::text($key, $german);
        foreach ($vars as $name => $value) {
            if (!is_string($name) || $name === '') {
                continue;
            }
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }

        return $text;
    }

    /** Katalogtext einer Sprache, ohne Oberflächenwahl. */
    public static function catalogText(string $locale, string $key): string
    {
        $locale = self::normalize($locale) ?? self::DEFAULT;
        $text = self::lookup($locale, trim($key));

        return $text ?? '';
    }

    /**
     * Seitentitel des Rahmens. Stimmt der deutsche Titel mit einem Menü- oder Rahmentitel überein,
     * folgt er der Oberflächensprache. Andere Titel bleiben, bis die Masken folgen.
     */
    public static function frameTitle(string $title, string $pageSlug = ''): string
    {
        $keys = [];
        if ($pageSlug !== '') {
            $keys[] = 'crm.menu.' . $pageSlug;
        }
        $keys[] = 'crm.menu.dashboard';
        $keys[] = 'crm.menu.artikel';
        $keys[] = 'crm.profile.title';
        $keys[] = 'crm.settings.title';
        $keys[] = 'crm.title.articles';

        foreach ($keys as $key) {
            $german = self::catalogText(self::DEFAULT, $key);
            if ($german !== '' && $title === $german) {
                return self::text($key, $title);
            }
        }

        return $title;
    }

    /**
     * Menüwort. Der Slug gilt, wenn der deutsche Katalogtext zum sichtbaren Wort passt.
     * Sonst zählt das deutsche Wort, falls ein eigener Schlüssel denselben Wortlaut hat.
     */
    public static function menuLabel(string $slug, string $german): string
    {
        $slug = trim($slug);
        $bySlug = $slug !== '' ? 'crm.menu.' . $slug : '';
        if ($bySlug !== '') {
            $catalogGerman = self::catalogText(self::DEFAULT, $bySlug);
            if ($catalogGerman !== '' && ($german === '' || $catalogGerman === $german)) {
                return self::text($bySlug, $german !== '' ? $german : $catalogGerman);
            }
        }

        if ($german !== '' && $german === self::catalogText(self::DEFAULT, 'crm.menu.artikel')) {
            return self::text('crm.menu.artikel', $german);
        }

        if ($bySlug !== '' && self::catalogText(self::DEFAULT, $bySlug) !== '') {
            return self::text($bySlug, $german);
        }

        return $german;
    }

    public static function normalize(?string $locale): ?string
    {
        if ($locale === null) {
            return null;
        }
        $locale = strtolower(trim($locale));
        if ($locale === '' || !in_array($locale, self::SUPPORTED, true)) {
            return null;
        }

        return $locale;
    }

    /**
     * Speichert die Oberflächensprache. Cookie gilt vor dem Login.
     * Angemeldet zusätzlich am Benutzer, bei Datei-Login und Support in der Session.
     */
    public static function saveChoice(?string $locale): bool
    {
        $normalized = self::normalize($locale);
        if ($normalized === null) {
            return false;
        }

        self::rememberCookie($normalized);
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[self::SESSION_CHOICE] = $normalized;
        }

        try {
            $support = class_exists('SupportSession') && SupportSession::isActive();
            $user = AuthService::user();
            if (!$support && $user !== null && $user->id > 0) {
                self::persistUserLocale($user->id, $normalized);
            }
        } catch (Throwable) {
            // Cookie und Session halten die Wahl, auch wenn das Konto gerade nicht schreibbar ist.
        }

        self::use($normalized);

        return true;
    }

    public static function rememberCookie(string $locale): void
    {
        $normalized = self::normalize($locale) ?? self::DEFAULT;
        $secure = class_exists('App') ? App::isHttpsRequest() : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        if (!headers_sent()) {
            setcookie(self::COOKIE, $normalized, [
                'expires' => time() + 365 * 86400,
                'path' => '/',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        $_COOKIE[self::COOKIE] = $normalized;
    }

    public static function forgetSessionChoice(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION[self::SESSION_CHOICE]);
        }
    }

    /**
     * Nur eigene Pfade. Sonst Login oder App.
     */
    public static function safeReturnPath(?string $candidate, bool $loggedIn): string
    {
        $fallback = $loggedIn ? '/app' : '/login';
        if ($candidate === null) {
            return $fallback;
        }
        $candidate = trim($candidate);
        if ($candidate === '' || !str_starts_with($candidate, '/') || str_starts_with($candidate, '//')) {
            return $fallback;
        }
        if (str_contains($candidate, '\\') || preg_match('/[\x00-\x1f]/', $candidate) === 1) {
            return $fallback;
        }
        $path = parse_url($candidate, PHP_URL_PATH);
        if (!is_string($path) || $path === '' || !str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return $fallback;
        }

        return $candidate;
    }

    public static function storedUserLocale(int $userId): ?string
    {
        if ($userId < 1) {
            return null;
        }

        if (Database::isConfigured()) {
            try {
                MigrationRunner::runPending();
                $stmt = Database::pdo()->prepare(
                    'SELECT ui_locale FROM dg_users WHERE id = :id LIMIT 1'
                );
                $stmt->execute(['id' => $userId]);
                $value = $stmt->fetchColumn();

                return is_string($value) ? self::normalize($value) : null;
            } catch (Throwable) {
                return null;
            }
        }

        $file = DG_INSTANCE_ROOT . '/config/users.php';
        if (!is_readable($file)) {
            return null;
        }
        $data = require $file;
        if (!is_array($data)) {
            return null;
        }
        $record = $data['users'][$userId] ?? null;
        if (!is_array($record)) {
            return null;
        }

        return self::normalize(isset($record['ui_locale']) ? (string) $record['ui_locale'] : null);
    }

    private static function sessionChoice(): ?string
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !isset($_SESSION[self::SESSION_CHOICE])) {
            return null;
        }

        return self::normalize((string) $_SESSION[self::SESSION_CHOICE]);
    }

    private static function persistUserLocale(int $userId, string $locale): void
    {
        if ($userId < 1 || !Database::isConfigured()) {
            return;
        }

        MigrationRunner::runPending();
        $stmt = Database::pdo()->prepare(
            'UPDATE dg_users SET ui_locale = :ui_locale WHERE id = :id'
        );
        $stmt->execute([
            'ui_locale' => $locale,
            'id' => $userId,
        ]);
    }

    private static function lookup(string $locale, string $key): ?string
    {
        $catalog = self::catalog($locale);
        if (!isset($catalog[$key])) {
            return null;
        }
        $text = $catalog[$key];

        return $text !== '' ? $text : null;
    }

    /**
     * @return array<string, string>
     */
    private static function catalog(string $locale): array
    {
        $locale = self::normalize($locale) ?? self::DEFAULT;
        if (isset(self::$catalogs[$locale])) {
            return self::$catalogs[$locale];
        }

        $dir = self::catalogRoot() . '/' . $locale;
        $merged = [];
        if (is_dir($dir)) {
            $files = glob($dir . '/*.json') ?: [];
            sort($files, SORT_STRING);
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
                foreach (self::flatten($data) as $flatKey => $text) {
                    $merged[$flatKey] = $text;
                }
            }
        }

        self::$catalogs[$locale] = $merged;

        return $merged;
    }

    /**
     * @param array<mixed> $data
     * @return array<string, string>
     */
    private static function flatten(array $data, string $prefix = ''): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (!is_string($key) && !is_int($key)) {
                continue;
            }
            $key = (string) $key;
            if ($key === '' || str_starts_with($key, '_') || str_contains($key, '/') || str_contains($key, '\\')) {
                continue;
            }
            $path = $prefix === '' ? $key : $prefix . '.' . $key;
            if (is_array($value)) {
                foreach (self::flatten($value, $path) as $childKey => $childText) {
                    $out[$childKey] = $childText;
                }
                continue;
            }
            if (!is_string($value) && !is_numeric($value)) {
                continue;
            }
            $text = trim((string) $value);
            if ($text === '') {
                continue;
            }
            $out[$path] = (string) $value;
        }

        return $out;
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
