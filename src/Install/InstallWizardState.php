<?php
declare(strict_types=1);

/**
 * Persistiert den Install-Wizard-Stand unter Instanz-Storage.
 * Ermöglicht Abbruch und Fortsetzen nach erneutem Login (nicht nur PHP-Session).
 *
 * @see docs/INSTALL-AUTH-REST-PLAN.md
 */
final class InstallWizardState
{
    public const FILENAME = 'install-wizard-state.json';

    public static function path(): string
    {
        if (defined('DG_STORAGE')) {
            return rtrim((string) DG_STORAGE, '/') . '/' . self::FILENAME;
        }
        if (function_exists('dg_storage_path')) {
            return dg_storage_path(self::FILENAME);
        }

        throw new RuntimeException('DG_STORAGE fehlt für Install-Wizard-State.');
    }

    /**
     * @return array<string, mixed>
     */
    public static function load(): array
    {
        $path = self::path();
        if (!is_readable($path)) {
            return [];
        }
        $raw = json_decode((string) file_get_contents($path), true);

        return is_array($raw) ? $raw : [];
    }

    /**
     * @param array<string, mixed> $wizard
     */
    public static function save(array $wizard): void
    {
        $dir = dirname(self::path());
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Install-Storage nicht anlegbar: ' . $dir);
        }

        $payload = $wizard;
        // Keine Klartext-KAS/DB-Passwörter dauerhaft auf Disk spiegeln, falls gesetzt.
        if (isset($payload['db']) && is_array($payload['db'])) {
            unset($payload['db']['kas_pass']);
            if (isset($payload['db']['db_pass']) && is_string($payload['db']['db_pass'])) {
                // Passwort bleibt nötig für Abschluss auf Shared-Core-Resume —
                // bei GEX kommt es aus database.local.php, nicht aus dem State.
                if (class_exists('InstallDbHosting') && InstallDbHosting::isSharedCore()) {
                    $payload['db']['db_pass'] = '';
                }
            }
        }
        if (isset($payload['smtp']) && is_array($payload['smtp'])) {
            unset($payload['smtp']['password'], $payload['smtp']['pass']);
        }

        $payload['_saved_at'] = date('c');
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            throw new RuntimeException('Install-Wizard-State konnte nicht kodiert werden.');
        }
        if (file_put_contents(self::path(), $json . "\n") === false) {
            throw new RuntimeException('Install-Wizard-State konnte nicht geschrieben werden.');
        }
    }

    public static function clear(): void
    {
        $path = self::path();
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Session mit Disk-Stand mergen (Disk füllt Lücken; Session gewinnt bei Konflikt).
     *
     * @param array<string, mixed> $sessionWizard
     * @return array<string, mixed>
     */
    public static function mergeWithSession(array $sessionWizard): array
    {
        $disk = self::load();
        if ($disk === []) {
            return $sessionWizard;
        }
        if ($sessionWizard === []) {
            return $disk;
        }

        $merged = $disk;
        foreach ($sessionWizard as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            $merged[$key] = $value;
        }

        return $merged;
    }
}
