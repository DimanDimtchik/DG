<?php

declare(strict_types=1);

/**
 * Kontakt-Import Review-Staging: große Payloads als JSON-Datei unter storage/contact-import/.
 * Session hält nur den Datei-Zeiger (kein volles Staging — Session war zu klein / ging beim Reload verloren).
 */
final class ContactImportStagingStore
{
    public const DIR_REL = 'storage/contact-import';

    /** Erlaubte Staging-Dateinamen. */
    private const FILE_PATTERN = '/^staging-(sonstiges|soft-match)-[a-f0-9]{32}\.json$/';

    /** Prozess-Fallback wenn keine PHP-Session (CLI/Selftest). */
    /** @var array<string, string> */
    private static array $memoryPointers = [];

    /**
     * @param array<string, mixed> $staging
     */
    public static function store(string $sessionKey, string $kind, array $staging): void
    {
        $kind = self::normalizeKind($kind);
        $dir = self::ensureDirectory();
        $token = self::pointerFromSession($sessionKey);
        if ($token === null || !self::isValidToken($token) || !str_starts_with($token, 'staging-' . $kind . '-')) {
            $token = self::newToken($kind);
        }
        $path = $dir . DIRECTORY_SEPARATOR . $token;
        $json = json_encode($staging, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Kontakt-Import-Staging konnte nicht als JSON kodiert werden.');
        }
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $json, LOCK_EX) === false) {
            throw new RuntimeException('Kontakt-Import-Staging-Datei konnte nicht geschrieben werden.');
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Kontakt-Import-Staging-Datei konnte nicht gespeichert werden.');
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
        $path = self::directoryPath() . DIRECTORY_SEPARATOR . $token;
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public static function directoryPath(): string
    {
        return rtrim(str_replace('\\', '/', DG_ROOT), '/') . '/' . self::DIR_REL;
    }

    private static function ensureDirectory(): string
    {
        $dir = self::directoryPath();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Ordner für Kontakt-Import-Staging fehlt: ' . self::DIR_REL);
        }

        return $dir;
    }

    private static function normalizeKind(string $kind): string
    {
        $kind = strtolower(trim($kind));
        if ($kind !== 'sonstiges' && $kind !== 'soft-match') {
            throw new InvalidArgumentException('Unbekannte Staging-Art.');
        }

        return $kind;
    }

    private static function newToken(string $kind): string
    {
        return 'staging-' . $kind . '-' . bin2hex(random_bytes(16)) . '.json';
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
                // Legacy/fehlertolerant: nur Dateiname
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
