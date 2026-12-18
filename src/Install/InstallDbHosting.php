<?php
declare(strict_types=1);

/**
 * Hosting-Erkennung für den Installer-Datenbankschritt.
 *
 * Shared Core (GEX): vorbereitete/bestehende DB, kein KAS.
 * Full-Tree: Legacy All-Inkl-KAS möglich.
 * NP4: vorbereitete `database.local.php` aus GEX-Provision nutzen.
 */
final class InstallDbHosting
{
    public static function isSharedCore(?string $instanceRoot = null, ?string $codeRoot = null): bool
    {
        $instance = $instanceRoot ?? (defined('DG_INSTANCE_ROOT') ? (string) DG_INSTANCE_ROOT : '');
        $code = $codeRoot ?? (defined('DG_ROOT') ? (string) DG_ROOT : '');

        return $instance !== '' && $code !== '' && $instance !== $code;
    }

    /**
     * @return array{allow_kas: bool, require_existing_db: bool, default_use_existing: bool}
     */
    public static function mode(?string $instanceRoot = null, ?string $codeRoot = null): array
    {
        if (self::isSharedCore($instanceRoot, $codeRoot)) {
            return [
                'allow_kas' => false,
                'require_existing_db' => true,
                'default_use_existing' => true,
            ];
        }

        return [
            'allow_kas' => true,
            'require_existing_db' => false,
            'default_use_existing' => false,
        ];
    }

    /**
     * Vorbereitete Locals aus GEX-Provision (keine Secrets in HTML).
     *
     * @return array{host: string, database: string, username: string, password: string, unix_socket: string}|null
     */
    public static function preparedDatabase(?string $instanceRoot = null): ?array
    {
        return KdvGexMariaDbProvision::readPreparedLocal($instanceRoot);
    }
}
