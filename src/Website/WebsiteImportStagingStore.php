<?php

declare(strict_types=1);

/**
 * Website-Import Review-Staging: Manifest-JSON unter storage/website-import/staging/.
 * Assets unter storage/website-import/assets/{token}/.
 * Kein Schreiben in dg_website_pages, kein Publish, kein Wartungsmodus.
 */
final class WebsiteImportStagingStore
{
    public const DIR_REL = 'storage/website-import/staging';

    public const ASSETS_DIR_REL = 'storage/website-import/assets';

    public const SESSION_KEY = 'dg_website_import';

    private const FILE_PATTERN = '/^staging-website-[a-f0-9]{32}\.json$/';

    /** @var array<string, string> */
    private static array $memoryPointers = [];

    /**
     * @param array<string, mixed> $staging
     */
    public static function store(string $sessionKey, array $staging): void
    {
        $dir = self::ensureDirectory();
        $token = self::pointerFromSession($sessionKey);
        if ($token === null || !self::isValidToken($token)) {
            $token = self::newToken();
        }
        $path = $dir . DIRECTORY_SEPARATOR . $token;
        $json = json_encode($staging, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Website-Import-Staging konnte nicht als JSON kodiert werden.');
        }
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $json, LOCK_EX) === false) {
            throw new RuntimeException('Website-Import-Staging-Datei konnte nicht geschrieben werden.');
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Website-Import-Staging-Datei konnte nicht gespeichert werden.');
        }
        self::setPointer($sessionKey, $token);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function load(string $sessionKey): ?array
    {
        $token = self::pointerFromSession($sessionKey);
        if ($token === null || !self::isValidToken($token)) {
            return null;
        }
        $path = self::ensureDirectory() . DIRECTORY_SEPARATOR . $token;
        if (!is_file($path)) {
            self::clearPointer($sessionKey);

            return null;
        }
        $raw = file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    public static function clear(string $sessionKey): void
    {
        $token = self::pointerFromSession($sessionKey);
        self::clearPointer($sessionKey);
        if ($token === null || !self::isValidToken($token)) {
            return;
        }
        self::clearAssetsForToken($token);
        $path = self::directoryPath() . DIRECTORY_SEPARATOR . $token;
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public static function storageRoot(): string
    {
        if (defined('DG_STORAGE') && is_string(DG_STORAGE) && DG_STORAGE !== '') {
            return rtrim(str_replace('\\', '/', DG_STORAGE), '/');
        }

        return rtrim(str_replace('\\', '/', DG_ROOT), '/') . '/storage';
    }

    public static function directoryPath(): string
    {
        return self::storageRoot() . '/website-import/staging';
    }

    public static function assetsRootPath(): string
    {
        return self::storageRoot() . '/website-import/assets';
    }

    public static function currentToken(string $sessionKey): ?string
    {
        return self::pointerFromSession($sessionKey);
    }

    public static function adoptToken(string $sessionKey, string $token): bool
    {
        if (!self::isValidToken($token)) {
            return false;
        }
        $path = self::directoryPath() . DIRECTORY_SEPARATOR . $token;
        if (!is_file($path)) {
            return false;
        }
        self::setPointer($sessionKey, $token);

        return true;
    }

    public static function hasFile(string $sessionKey): bool
    {
        $token = self::pointerFromSession($sessionKey);
        if ($token === null || !self::isValidToken($token)) {
            return false;
        }

        return is_file(self::directoryPath() . DIRECTORY_SEPARATOR . $token);
    }

    public static function ensureAssetsDirectory(string $sessionKey): string
    {
        $token = self::pointerFromSession($sessionKey);
        if ($token === null || !self::isValidToken($token)) {
            throw new RuntimeException('Kein Website-Import-Staging — Assets können nicht abgelegt werden.');
        }
        $dir = self::assetsDirectoryForToken($token);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Ordner für Website-Import-Assets fehlt: ' . self::ASSETS_DIR_REL);
        }

        return $dir;
    }

    public static function clearAssets(string $sessionKey): void
    {
        $token = self::pointerFromSession($sessionKey);
        if ($token === null || !self::isValidToken($token)) {
            return;
        }
        self::clearAssetsForToken($token);
    }

    private static function assetsDirectoryForToken(string $token): string
    {
        $slug = preg_replace('/\.json$/', '', $token) ?? $token;

        return self::assetsRootPath() . '/' . $slug;
    }

    private static function clearAssetsForToken(string $token): void
    {
        $dir = self::assetsDirectoryForToken($token);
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

    private static function ensureDirectory(): string
    {
        $dir = self::directoryPath();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Ordner für Website-Import-Staging fehlt: ' . self::DIR_REL);
        }

        return $dir;
    }

    private static function newToken(): string
    {
        return 'staging-website-' . bin2hex(random_bytes(16)) . '.json';
    }

    private static function isValidToken(string $token): bool
    {
        return preg_match(self::FILE_PATTERN, $token) === 1;
    }

    private static function pointerFromSession(string $sessionKey): ?string
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $raw = $_SESSION[$sessionKey] ?? null;
            if (is_string($raw) && self::isValidToken($raw)) {
                return $raw;
            }
            if (is_array($raw)) {
                $file = trim((string) ($raw['file'] ?? ''));
                if (self::isValidToken($file)) {
                    return $file;
                }
            }
        }
        $mem = self::$memoryPointers[$sessionKey] ?? null;

        return is_string($mem) && self::isValidToken($mem) ? $mem : null;
    }

    private static function setPointer(string $sessionKey, string $token): void
    {
        self::$memoryPointers[$sessionKey] = $token;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[$sessionKey] = ['file' => $token];
        }
    }

    private static function clearPointer(string $sessionKey): void
    {
        unset(self::$memoryPointers[$sessionKey]);
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION[$sessionKey]);
        }
    }
}
