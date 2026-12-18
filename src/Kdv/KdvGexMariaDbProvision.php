<?php
declare(strict_types=1);

/**
 * Auto-MariaDB + Instanz-Locals für GEX-Provision (NP4).
 *
 * Legt DB/User an, schreibt nur Instanz-`config/database.local.php`,
 * setzt Storage-Rechte. Secrets weder loggen noch in Git.
 *
 * Admin-Zugang (Reihenfolge): Opts → Env → `crm_root/config/mariadb-admin.local.php`
 * → Unix-Socket ohne Passwort (CLI/root).
 *
 * @see docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md NP4
 * @see docs/SHARED-CORE-REST-PLAN.md SC5a
 */
final class KdvGexMariaDbProvision
{
    public const ADMIN_LOCAL_REL = 'config/mariadb-admin.local.php';
    public const MAX_DB_NAME_LEN = 64;
    public const MAX_USER_LEN = 32;

    /**
     * @param array{
     *   crm_root?: string,
     *   db_host?: string,
     *   unix_socket?: string,
     *   admin_pdo?: PDO,
     *   skip_server?: bool,
     *   admin_user?: string,
     *   admin_password?: string,
     *   admin_host?: string,
     *   admin_unix_socket?: string
     * } $opts
     * @return array{
     *   ok: bool,
     *   db_name: string,
     *   db_user: string,
     *   local_path: string,
     *   reused_local: bool,
     *   server_applied: bool,
     *   storage_ok: bool,
     *   detail: string,
     *   error: string|null
     * }
     */
    public static function ensureForInstance(
        string $fqdn,
        string $instanceRoot,
        string $storagePath,
        array $opts = []
    ): array {
        $fqdn = self::normalizeFqdn($fqdn);
        $instanceRoot = self::normalizePath($instanceRoot);
        $storagePath = self::normalizePath($storagePath);
        $dbName = self::databaseNameForFqdn($fqdn);
        $dbUser = self::databaseUserForName($dbName);
        $configDir = $instanceRoot . '/config';
        $localPath = $configDir . '/database.local.php';

        $empty = [
            'ok' => false,
            'db_name' => $dbName,
            'db_user' => $dbUser,
            'local_path' => $localPath,
            'reused_local' => false,
            'server_applied' => false,
            'storage_ok' => false,
            'detail' => '',
            'error' => null,
        ];

        if ($fqdn === '' || $dbName === '' || $dbUser === '') {
            return array_merge($empty, ['error' => 'FQDN/DB-Name ungültig.']);
        }

        try {
            if (!is_dir($configDir) && !mkdir($configDir, 0775, true) && !is_dir($configDir)) {
                throw new RuntimeException('config/ nicht anlegbar: ' . $configDir);
            }
            if (!is_dir($storagePath) && !mkdir($storagePath, 0775, true) && !is_dir($storagePath)) {
                throw new RuntimeException('Storage nicht anlegbar: ' . $storagePath);
            }

            $existing = self::readLocalCredentials($localPath);
            $reused = false;
            $password = '';
            if (
                is_array($existing)
                && ($existing['database'] ?? '') === $dbName
                && ($existing['username'] ?? '') === $dbUser
                && ($existing['password'] ?? '') !== ''
            ) {
                $password = (string) $existing['password'];
                $reused = true;
            } else {
                $password = self::generatePassword(24);
            }

            $dbHost = trim((string) ($opts['db_host'] ?? 'localhost')) ?: 'localhost';
            $unixSocket = trim((string) ($opts['unix_socket'] ?? ''));
            $skipServer = !empty($opts['skip_server']);
            $serverApplied = false;

            if (!$skipServer) {
                $admin = $opts['admin_pdo'] ?? null;
                if (!$admin instanceof PDO) {
                    $admin = self::connectAdmin($opts);
                }
                self::applyServerGrants($admin, $dbName, $dbUser, $password);
                $serverApplied = true;
            }

            self::writeDatabaseLocal($localPath, $dbName, $dbUser, $password, $dbHost, $unixSocket);
            $storageOk = self::ensureStorageWritable($storagePath);

            $detailParts = [
                'DB/User ' . $dbName,
                $reused ? 'Locals wiederverwendet' : 'database.local.php geschrieben',
                $skipServer ? 'Server-Schritt übersprungen' : 'MariaDB angelegt/aktualisiert',
                'Storage-Rechte ' . ($storageOk ? 'OK' : 'teilweise'),
            ];

            return [
                'ok' => true,
                'db_name' => $dbName,
                'db_user' => $dbUser,
                'local_path' => $localPath,
                'reused_local' => $reused,
                'server_applied' => $serverApplied,
                'storage_ok' => $storageOk,
                'detail' => implode(' · ', $detailParts),
                'error' => null,
            ];
        } catch (Throwable $e) {
            // array_merge (nicht +): error/detail müssen die leeren Defaults überschreiben
            return array_merge($empty, [
                'error' => $e->getMessage(),
                'detail' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Dry-Run-Beschreibung ohne Secrets.
     *
     * @return array{db_name: string, db_user: string, local_path: string, detail: string}
     */
    public static function planForInstance(string $fqdn, string $instanceRoot): array
    {
        $fqdn = self::normalizeFqdn($fqdn);
        $dbName = self::databaseNameForFqdn($fqdn);
        $dbUser = self::databaseUserForName($dbName);
        $localPath = self::normalizePath($instanceRoot) . '/config/database.local.php';

        return [
            'db_name' => $dbName,
            'db_user' => $dbUser,
            'local_path' => $localPath,
            'detail' => 'DB/User ' . $dbName . ' + ' . $localPath . ' (+ Storage-Rechte) — Passwort nicht loggen',
        ];
    }

    public static function databaseNameForFqdn(string $fqdn): string
    {
        $fqdn = self::normalizeFqdn($fqdn);
        $slug = strtolower(str_replace(['.', '-'], '_', $fqdn));
        $slug = preg_replace('/[^a-z0-9_]/', '', $slug) ?? '';
        $slug = trim($slug, '_');
        if ($slug === '') {
            $slug = 'instance';
        }
        $name = 'dg_' . $slug;
        if (strlen($name) <= self::MAX_DB_NAME_LEN) {
            return $name;
        }

        $hash = substr(hash('sha256', $fqdn), 0, 8);

        return substr($name, 0, self::MAX_DB_NAME_LEN - 9) . '_' . $hash;
    }

    public static function databaseUserForName(string $dbName): string
    {
        $dbName = strtolower(preg_replace('/[^a-z0-9_]/', '', $dbName) ?? '');
        if ($dbName === '') {
            return 'dg_instance';
        }
        if (strlen($dbName) <= self::MAX_USER_LEN) {
            return $dbName;
        }
        $hash = substr(hash('sha256', $dbName), 0, 7);

        return substr($dbName, 0, self::MAX_USER_LEN - 8) . '_' . $hash;
    }

    /**
     * Liest vorbereitete Instanz-Locals (für Install-Wizard).
     *
     * @return array{host: string, database: string, username: string, password: string, unix_socket: string}|null
     */
    public static function readPreparedLocal(?string $instanceRoot = null): ?array
    {
        $root = $instanceRoot ?? (defined('DG_INSTANCE_ROOT') ? (string) DG_INSTANCE_ROOT : '');
        if ($root === '') {
            return null;
        }
        $path = self::normalizePath($root) . '/config/database.local.php';
        $cfg = self::readLocalCredentials($path);
        if ($cfg === null) {
            return null;
        }
        $database = (string) ($cfg['database'] ?? '');
        $username = (string) ($cfg['username'] ?? '');
        $password = (string) ($cfg['password'] ?? '');
        if ($database === '' || $username === '' || $password === '') {
            return null;
        }

        return [
            'host' => (string) ($cfg['host'] ?? 'localhost') ?: 'localhost',
            'database' => $database,
            'username' => $username,
            'password' => $password,
            'unix_socket' => (string) ($cfg['unix_socket'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $opts
     */
    public static function connectAdmin(array $opts = []): PDO
    {
        if (isset($opts['admin_pdo']) && $opts['admin_pdo'] instanceof PDO) {
            return $opts['admin_pdo'];
        }

        $user = trim((string) ($opts['admin_user'] ?? getenv('DG_MARIADB_ADMIN_USER') ?: ''));
        $pass = (string) ($opts['admin_password'] ?? getenv('DG_MARIADB_ADMIN_PASSWORD') ?: '');
        $host = trim((string) ($opts['admin_host'] ?? getenv('DG_MARIADB_ADMIN_HOST') ?: 'localhost')) ?: 'localhost';
        $socket = trim((string) ($opts['admin_unix_socket'] ?? getenv('DG_MARIADB_ADMIN_SOCKET') ?: ''));

        $crmRoot = self::normalizePath((string) ($opts['crm_root'] ?? KdvGexProvisionService::DEFAULT_CRM_ROOT));
        $adminFile = $crmRoot . '/' . self::ADMIN_LOCAL_REL;
        if (($user === '' || $pass === '') && is_readable($adminFile)) {
            $fileCfg = require $adminFile;
            if (is_array($fileCfg)) {
                if ($user === '') {
                    $user = trim((string) ($fileCfg['username'] ?? $fileCfg['user'] ?? ''));
                }
                if ($pass === '') {
                    $pass = (string) ($fileCfg['password'] ?? $fileCfg['pass'] ?? '');
                }
                if ($socket === '') {
                    $socket = trim((string) ($fileCfg['unix_socket'] ?? ''));
                }
                $fileHost = trim((string) ($fileCfg['host'] ?? ''));
                if ($fileHost !== '') {
                    $host = $fileHost;
                }
            }
        }

        $candidates = [];
        if ($socket !== '') {
            $candidates[] = ['dsn' => 'mysql:unix_socket=' . $socket . ';charset=utf8mb4', 'user' => $user !== '' ? $user : 'root', 'pass' => $pass];
        }
        if ($user !== '') {
            $candidates[] = ['dsn' => 'mysql:host=' . $host . ';charset=utf8mb4', 'user' => $user, 'pass' => $pass];
        }
        // Unix-Socket root ohne Passwort (typisch CLI mit sudo / debian-sys)
        foreach (['/run/mysqld/mysqld.sock', '/var/run/mysqld/mysqld.sock'] as $sockPath) {
            if (is_string($sockPath) && file_exists($sockPath)) {
                $candidates[] = ['dsn' => 'mysql:unix_socket=' . $sockPath . ';charset=utf8mb4', 'user' => 'root', 'pass' => ''];
            }
        }
        $candidates[] = ['dsn' => 'mysql:host=localhost;charset=utf8mb4', 'user' => 'root', 'pass' => ''];

        $lastError = 'Kein MariaDB-Admin erreichbar.';
        foreach ($candidates as $cand) {
            try {
                $pdo = new PDO($cand['dsn'], $cand['user'], $cand['pass'], [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                ]);
                $pdo->query('SELECT 1');

                return $pdo;
            } catch (Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        throw new RuntimeException(
            'MariaDB-Admin fehlt: ' . $lastError
            . ' — Datei ' . self::ADMIN_LOCAL_REL . ' oder Env DG_MARIADB_ADMIN_* setzen.'
        );
    }

    public static function applyServerGrants(PDO $admin, string $dbName, string $dbUser, string $password): void
    {
        self::assertSafeIdent($dbName, 'DB');
        self::assertSafeIdent($dbUser, 'User');

        $admin->exec(
            'CREATE DATABASE IF NOT EXISTS `' . $dbName . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );

        // User anlegen bzw. Passwort setzen (idempotent).
        $passLiteral = $admin->quote($password);
        try {
            $admin->exec(
                'CREATE USER IF NOT EXISTS `' . $dbUser . '`@\'localhost\' IDENTIFIED BY ' . $passLiteral
            );
        } catch (Throwable) {
            // Ältere MariaDB ohne IF NOT EXISTS
            try {
                $admin->exec(
                    'CREATE USER `' . $dbUser . '`@\'localhost\' IDENTIFIED BY ' . $passLiteral
                );
            } catch (Throwable $e) {
                if (!str_contains(strtolower($e->getMessage()), 'exists')) {
                    throw $e;
                }
            }
        }
        try {
            $admin->exec(
                'ALTER USER `' . $dbUser . '`@\'localhost\' IDENTIFIED BY ' . $passLiteral
            );
        } catch (Throwable) {
            // Ältere MariaDB: SET PASSWORD mit literalem Passwort
            $admin->exec(
                'SET PASSWORD FOR `' . $dbUser . '`@\'localhost\' = ' . $passLiteral
            );
        }

        $admin->exec(
            'GRANT ALL PRIVILEGES ON `' . $dbName . '`.* TO `' . $dbUser . '`@\'localhost\''
        );
        $admin->exec('FLUSH PRIVILEGES');
    }

    public static function writeDatabaseLocal(
        string $path,
        string $database,
        string $username,
        string $password,
        string $host = 'localhost',
        string $unixSocket = ''
    ): void {
        $data = [
            'host' => $host !== '' ? $host : 'localhost',
            'port' => 3306,
            'database' => $database,
            'username' => $username,
            'password' => $password,
            'charset' => 'utf8mb4',
        ];
        if ($unixSocket !== '') {
            $data['unix_socket'] = $unixSocket;
        }
        $export = var_export($data, true);
        $php = "<?php\ndeclare(strict_types=1);\n\nreturn {$export};\n";
        if (file_put_contents($path, $php) === false) {
            throw new RuntimeException('database.local.php konnte nicht geschrieben werden.');
        }
        @chmod($path, 0640);
    }

    public static function ensureStorageWritable(string $storagePath): bool
    {
        $storagePath = self::normalizePath($storagePath);
        if (!is_dir($storagePath) && !mkdir($storagePath, 0775, true) && !is_dir($storagePath)) {
            return false;
        }
        @chmod($storagePath, 02775);
        $ok = true;
        foreach (['logs', 'media', 'contacts', 'vouchers', 'mail', 'mail/sent', 'mail/inbox', 'install-import'] as $rel) {
            $dir = $storagePath . '/' . $rel;
            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                $ok = false;
                continue;
            }
            @chmod($dir, 02775);
        }
        $probe = $storagePath . '/.dg-write-probe';
        if (@file_put_contents($probe, 'ok') === false) {
            return false;
        }
        @unlink($probe);

        return $ok;
    }

    public static function generatePassword(int $length = 24): string
    {
        $length = max(16, $length);

        return bin2hex(random_bytes((int) ceil($length / 2)));
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function readLocalCredentials(string $path): ?array
    {
        if (!is_readable($path)) {
            return null;
        }
        $cfg = require $path;
        if (!is_array($cfg)) {
            return null;
        }
        // Legacy-Keys aus KAS-Deploy tolerieren
        if (!isset($cfg['database']) && isset($cfg['name'])) {
            $cfg['database'] = $cfg['name'];
        }
        if (!isset($cfg['username']) && isset($cfg['user'])) {
            $cfg['username'] = $cfg['user'];
        }
        if (!isset($cfg['password']) && isset($cfg['pass'])) {
            $cfg['password'] = $cfg['pass'];
        }

        return $cfg;
    }

    private static function assertSafeIdent(string $ident, string $label): void
    {
        if ($ident === '' || !preg_match('/^[a-z0-9_]+$/', $ident)) {
            throw new InvalidArgumentException($label . '-Name ungültig.');
        }
    }

    private static function normalizeFqdn(string $fqdn): string
    {
        $fqdn = strtolower(trim($fqdn));
        $fqdn = preg_replace('#^https?://#', '', $fqdn) ?? $fqdn;
        $fqdn = explode('/', $fqdn, 2)[0];

        return rtrim($fqdn, '.');
    }

    private static function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = rtrim($path, '/');

        return $path === '' ? '/' : $path;
    }
}
