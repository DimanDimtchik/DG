<?php

declare(strict_types=1);

/**
 * Beleg-Tabellenimport Review-Staging: große Payloads als JSON unter storage/belege-import/staging/.
 * Session hält nur den Datei-Zeiger (kein volles Staging — Session wäre zu klein).
 *
 * Vorbild: ContactImportStagingStore. Kein Parser, kein createDraft.
 */
final class VoucherTableImportStagingStore
{
    public const DIR_REL = 'storage/belege-import/staging';

    /** Dateianhänge zum Tabellen-Staging (pro Staging-Token). */
    public const ATTACHMENTS_DIR_REL = 'storage/belege-import/attachments';

    /** Session-Key: nur Zeiger/Dateiname, nie die Payload. */
    public const SESSION_KEY = 'dg_voucher_table_import';

    /** Erlaubte Staging-Dateinamen. */
    private const FILE_PATTERN = '/^staging-table-[a-f0-9]{32}\.json$/';

    /** Prozess-Fallback wenn keine PHP-Session (CLI/Selftest). */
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
            throw new RuntimeException('Beleg-Tabellenimport-Staging konnte nicht als JSON kodiert werden.');
        }
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $json, LOCK_EX) === false) {
            throw new RuntimeException('Beleg-Tabellenimport-Staging-Datei konnte nicht geschrieben werden.');
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Beleg-Tabellenimport-Staging-Datei konnte nicht gespeichert werden.');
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
        self::clearAttachmentsForToken($token);
        $path = self::directoryPath() . DIRECTORY_SEPARATOR . $token;
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Storage-Wurzel: Instanz-`DG_STORAGE` (Shared Core), sonst `DG_ROOT/storage`.
     */
    public static function storageRoot(): string
    {
        if (defined('DG_STORAGE') && is_string(DG_STORAGE) && DG_STORAGE !== '') {
            return rtrim(str_replace('\\', '/', DG_STORAGE), '/');
        }

        return rtrim(str_replace('\\', '/', DG_ROOT), '/') . '/storage';
    }

    public static function directoryPath(): string
    {
        return self::storageRoot() . '/belege-import/staging';
    }

    public static function attachmentsRootPath(): string
    {
        return self::storageRoot() . '/belege-import/attachments';
    }

    /** Aktueller Staging-Dateiname (Token) für die Session — null wenn keiner. */
    public static function currentToken(string $sessionKey): ?string
    {
        return self::pointerFromSession($sessionKey);
    }

    /**
     * Bindet einen bestehenden Staging-Token an die Session (z. B. nach Install → Login).
     * Datei muss unter storage/belege-import/staging/ liegen.
     */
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

    /**
     * Ordner für Dateianhänge der aktuellen Staging-Session (Token muss existieren).
     */
    public static function attachmentsDirectoryForSession(string $sessionKey): ?string
    {
        $token = self::pointerFromSession($sessionKey);
        if ($token === null || !self::isValidToken($token)) {
            return null;
        }

        return self::attachmentsDirectoryForToken($token);
    }

    /**
     * Stellt den Anhang-Ordner für die Session bereit (legt an falls nötig).
     */
    public static function ensureAttachmentsDirectory(string $sessionKey): string
    {
        $token = self::pointerFromSession($sessionKey);
        if ($token === null || !self::isValidToken($token)) {
            throw new RuntimeException('Kein Tabellen-Staging — Anhänge können nicht abgelegt werden.');
        }
        $dir = self::attachmentsDirectoryForToken($token);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Ordner für Tabellenimport-Anhänge fehlt: ' . self::ATTACHMENTS_DIR_REL);
        }

        return $dir;
    }

    /**
     * Entfernt nur die Anhang-Dateien der Session (Staging-JSON bleibt).
     */
    public static function clearAttachments(string $sessionKey): void
    {
        $token = self::pointerFromSession($sessionKey);
        if ($token === null || !self::isValidToken($token)) {
            return;
        }
        self::clearAttachmentsForToken($token);
    }

    private static function attachmentsDirectoryForToken(string $token): string
    {
        $slug = preg_replace('/\.json$/', '', $token) ?? $token;

        return self::attachmentsRootPath() . '/' . $slug;
    }

    private static function clearAttachmentsForToken(string $token): void
    {
        $dir = self::attachmentsDirectoryForToken($token);
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_file($path)) {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    /**
     * Ob ein gültiger Zeiger und eine Staging-Datei existieren (ohne Payload zu laden).
     */
    public static function hasFile(string $sessionKey): bool
    {
        $token = self::pointerFromSession($sessionKey);
        if ($token === null || !self::isValidToken($token)) {
            return false;
        }

        return is_file(self::directoryPath() . DIRECTORY_SEPARATOR . $token);
    }

    private static function ensureDirectory(): string
    {
        $dir = self::directoryPath();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Ordner für Beleg-Tabellenimport-Staging fehlt: ' . self::DIR_REL);
        }

        return $dir;
    }

    private static function newToken(): string
    {
        return 'staging-table-' . bin2hex(random_bytes(16)) . '.json';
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
