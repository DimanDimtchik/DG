<?php
declare(strict_types=1);

/**
 * Legt vor dem Install-Wizard den Inhaber-Admin an und erzeugt einen Einladungs-Token.
 * Schreibt kein `.installed` — Installation bleibt fortsetzbar und abort-sicher.
 *
 * @see docs/INSTALL-AUTH-REST-PLAN.md
 */
final class InstallOwnerBootstrap
{
    public const MARKER_FILE = 'install-owner.json';

    /**
     * @param array{
     *   email: string,
     *   display_name?: string,
     *   company_name?: string,
     *   base_url?: string,
     *   domain?: string,
     *   force?: bool
     * } $opts
     * @return array{
     *   ok: bool,
     *   created: bool,
     *   reused: bool,
     *   user_id: int,
     *   email: string,
     *   display_name: string,
     *   token: string,
     *   activate_url: string,
     *   detail: string,
     *   error: string|null
     * }
     */
    public static function ensureOwnerInvite(array $opts): array
    {
        $empty = [
            'ok' => false,
            'created' => false,
            'reused' => false,
            'user_id' => 0,
            'email' => '',
            'display_name' => '',
            'token' => '',
            'activate_url' => '',
            'detail' => '',
            'error' => null,
        ];

        try {
            $email = strtolower(trim((string) ($opts['email'] ?? '')));
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                return $empty + ['error' => 'Gültige Inhaber-E-Mail fehlt.', 'detail' => 'E-Mail fehlt.'];
            }

            if (!defined('DG_INSTANCE_ROOT') || !defined('DG_STORAGE') || !defined('DG_ROOT')) {
                return $empty + ['error' => 'Instanz-Pfade fehlen (DG_INSTANCE_ROOT/DG_STORAGE/DG_ROOT).'];
            }

            $configDir = function_exists('dg_instance_path')
                ? dg_instance_path('config')
                : (rtrim((string) DG_INSTANCE_ROOT, '/') . '/config');
            if (!is_dir($configDir) && !mkdir($configDir, 0755, true) && !is_dir($configDir)) {
                throw new RuntimeException('config/ nicht anlegbar.');
            }

            if (!is_readable($configDir . '/database.local.php')) {
                return $empty + [
                    'error' => 'database.local.php fehlt — zuerst GEX/MariaDB-Provision.',
                    'detail' => 'Keine DB-Local.',
                ];
            }

            self::ensureMinimalAppLocal(
                $configDir,
                (string) ($opts['company_name'] ?? ''),
                (string) ($opts['base_url'] ?? ''),
                (string) ($opts['domain'] ?? '')
            );

            if (!is_dir((string) DG_STORAGE) && !mkdir((string) DG_STORAGE, 0755, true) && !is_dir((string) DG_STORAGE)) {
                throw new RuntimeException('Storage nicht anlegbar.');
            }

            require_once DG_ROOT . '/src/App.php';
            App::reloadConfig();
            Database::reset();

            if (!Database::isConfigured()) {
                return $empty + ['error' => 'Datenbank nicht konfiguriert.', 'detail' => 'DB nicht konfiguriert.'];
            }

            MigrationRunner::runPending();
            if (class_exists('DepartmentRepository')) {
                DepartmentRepository::ensureMissingDefaults();
            }

            $displayName = trim((string) ($opts['display_name'] ?? ''));
            if ($displayName === '') {
                $displayName = (string) (strstr($email, '@', true) ?: 'Administrator');
            }

            $existing = UserRepository::findByEmail($email);
            $created = false;
            $reused = false;
            $user = $existing;

            if ($user === null) {
                $user = self::createAdminUser($email, $displayName);
                $created = true;
            } else {
                $reused = true;
                if (!RoleResolver::isAdmin($user)) {
                    return $empty + [
                        'error' => 'E-Mail gehört bereits einem Nicht-Admin-Benutzer.',
                        'detail' => 'Rolle unpassend.',
                        'email' => $email,
                        'user_id' => $user->id,
                    ];
                }
            }

            self::writeUsersLocal($configDir);

            $force = !empty($opts['force']);
            $marker = self::readMarker();
            if (
                !$force
                && $reused
                && is_array($marker)
                && (int) ($marker['user_id'] ?? 0) === $user->id
                && trim((string) ($marker['email'] ?? '')) === $email
                && trim((string) ($marker['activate_url'] ?? '')) !== ''
                && empty($marker['token'])
            ) {
                // Token wurde bereits ausgegeben und nicht erneut angefordert.
                return [
                    'ok' => true,
                    'created' => false,
                    'reused' => true,
                    'user_id' => $user->id,
                    'email' => $email,
                    'display_name' => $user->displayName !== '' ? $user->displayName : $displayName,
                    'token' => '',
                    'activate_url' => (string) $marker['activate_url'],
                    'detail' => 'Inhaber bereits eingeladen (Token nicht erneut ausgegeben).',
                    'error' => null,
                ];
            }

            $token = PasswordResetService::issueInviteToken($user->id, 604800);
            $baseUrl = self::resolveBaseUrl(
                (string) ($opts['base_url'] ?? ''),
                (string) ($opts['domain'] ?? '')
            );
            $activateUrl = rtrim($baseUrl, '/') . '/konto-aktivieren?token=' . rawurlencode($token);

            self::writeMarker([
                'user_id' => $user->id,
                'email' => $email,
                'display_name' => $user->displayName !== '' ? $user->displayName : $displayName,
                'activate_url' => $activateUrl,
                'invited_at' => date('c'),
                'company_name' => trim((string) ($opts['company_name'] ?? '')),
            ]);

            // Prefill anreichern (ohne Token)
            self::mergePrefill([
                'contact_email' => $email,
                'contact_name' => $user->displayName !== '' ? $user->displayName : $displayName,
                'company_name' => trim((string) ($opts['company_name'] ?? '')),
                'domain' => trim((string) ($opts['domain'] ?? '')),
                'owner_bootstrapped' => true,
            ]);

            return [
                'ok' => true,
                'created' => $created,
                'reused' => $reused,
                'user_id' => $user->id,
                'email' => $email,
                'display_name' => $user->displayName !== '' ? $user->displayName : $displayName,
                'token' => $token,
                'activate_url' => $activateUrl,
                'detail' => $created
                    ? 'Inhaber angelegt und Einladung erzeugt.'
                    : 'Inhaber vorhanden — neue Einladung erzeugt.',
                'error' => null,
            ];
        } catch (Throwable $e) {
            return $empty + [
                'error' => $e->getMessage(),
                'detail' => $e->getMessage(),
            ];
        }
    }

    public static function isInstalled(): bool
    {
        $lock = defined('DG_STORAGE')
            ? (rtrim((string) DG_STORAGE, '/') . '/.installed')
            : '';

        return $lock !== '' && is_file($lock);
    }

    public static function hasOwnerUser(): bool
    {
        try {
            if (!Database::isConfigured()) {
                return false;
            }
            MigrationRunner::runPending();
            $pdo = Database::pdo();
            $adminRole = (string) App::config('roles.admin', 'administrator');
            $stmt = $pdo->prepare(
                'SELECT id FROM dg_users WHERE role = :role ORDER BY id ASC LIMIT 1'
            );
            $stmt->execute(['role' => $adminRole]);
            $id = (int) ($stmt->fetchColumn() ?: 0);

            return $id > 0;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function readMarker(): ?array
    {
        $path = self::markerPath();
        if (!is_readable($path)) {
            return null;
        }
        $raw = json_decode((string) file_get_contents($path), true);

        return is_array($raw) ? $raw : null;
    }

    public static function markerPath(): string
    {
        if (defined('DG_STORAGE')) {
            return rtrim((string) DG_STORAGE, '/') . '/' . self::MARKER_FILE;
        }
        if (function_exists('dg_storage_path')) {
            return dg_storage_path(self::MARKER_FILE);
        }

        throw new RuntimeException('DG_STORAGE fehlt.');
    }

    /**
     * Ob Shared-Core-Hülle mit DB-Local den offenen Wizard verbietet.
     */
    public static function requiresAuthGate(): bool
    {
        if (self::isInstalled()) {
            return true;
        }
        $dbLocal = function_exists('dg_instance_path')
            ? dg_instance_path('config/database.local.php')
            : (defined('DG_INSTANCE_ROOT')
                ? rtrim((string) DG_INSTANCE_ROOT, '/') . '/config/database.local.php'
                : '');
        if ($dbLocal !== '' && is_readable($dbLocal)) {
            // GEX/Shared-Core oder vorbereitete Local → kein öffentlicher Wizard
            if (defined('DG_INSTANCE_ROOT') && defined('DG_ROOT') && DG_INSTANCE_ROOT !== DG_ROOT) {
                return true;
            }
            if (self::hasOwnerUser()) {
                return true;
            }
            // Local da, aber Full-Tree: trotzdem Gate wenn Prefill/Marker Einladung erwarten
            $marker = self::readMarker();
            if ($marker !== null) {
                return true;
            }
            $prefill = self::readPrefill();
            if (!empty($prefill['owner_bootstrapped']) || !empty($prefill['contact_email'])) {
                return true;
            }
        }

        return self::hasOwnerUser();
    }

    /**
     * @return array<string, mixed>
     */
    public static function readPrefill(): array
    {
        $path = defined('DG_STORAGE')
            ? rtrim((string) DG_STORAGE, '/') . '/install-prefill.json'
            : '';
        if ($path === '' || !is_readable($path)) {
            return [];
        }
        $raw = json_decode((string) file_get_contents($path), true);

        return is_array($raw) ? $raw : [];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function writePrefill(array $data): void
    {
        if (!defined('DG_STORAGE')) {
            throw new RuntimeException('DG_STORAGE fehlt.');
        }
        $dir = (string) DG_STORAGE;
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Storage nicht anlegbar.');
        }
        $path = rtrim($dir, '/') . '/install-prefill.json';
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false || file_put_contents($path, $json . "\n") === false) {
            throw new RuntimeException('install-prefill.json schreiben fehlgeschlagen.');
        }
    }

    /**
     * @param array<string, mixed> $extra
     */
    public static function mergePrefill(array $extra): void
    {
        $merged = array_merge(self::readPrefill(), $extra);
        foreach ($extra as $k => $v) {
            if ($v === '' || $v === null) {
                continue;
            }
            $merged[$k] = $v;
        }
        self::writePrefill($merged);
    }

    private static function createAdminUser(string $email, string $displayName): User
    {
        $usernameBase = strtolower((string) (strstr($email, '@', true) ?: 'admin'));
        $usernameBase = preg_replace('/[^a-z0-9._-]/', '', $usernameBase) ?: 'admin';
        $username = $usernameBase;
        $n = 0;
        while (UserRepository::usernameExists($username)) {
            ++$n;
            $username = $usernameBase . $n;
            if ($n > 50) {
                $username = $usernameBase . '-' . bin2hex(random_bytes(2));
                break;
            }
        }

        $role = (string) App::config('roles.admin', 'administrator');
        $hash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO dg_users (username, password_hash, email, display_name, role, employee_active)
             VALUES (:username, :password_hash, :email, :display_name, :role, 1)'
        );
        $stmt->execute([
            'username' => $username,
            'password_hash' => $hash,
            'email' => $email,
            'display_name' => $displayName,
            'role' => $role,
        ]);
        $user = UserRepository::findById((int) $pdo->lastInsertId());
        if ($user === null) {
            throw new RuntimeException('Inhaber-Benutzer konnte nicht angelegt werden.');
        }

        return $user;
    }

    private static function writeUsersLocal(string $configDir): void
    {
        $pdo = Database::pdo();
        $rows = $pdo->query(
            'SELECT id, username, display_name, email, password_hash, role, employee_active
             FROM dg_users ORDER BY id ASC'
        )->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            $rows = [];
        }

        $usersPhp = "<?php\ndeclare(strict_types=1);\n\nreturn [\n    'department_members' => [],\n    'users' => [\n";
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $role = (string) ($row['role'] ?? 'administrator');
            $usersPhp .= "        {$id} => [\n";
            $usersPhp .= "            'id' => {$id},\n";
            $usersPhp .= '            \'username\' => ' . var_export((string) ($row['username'] ?? ''), true) . ",\n";
            $usersPhp .= '            \'display_name\' => ' . var_export((string) ($row['display_name'] ?? ''), true) . ",\n";
            $usersPhp .= '            \'email\' => ' . var_export((string) ($row['email'] ?? ''), true) . ",\n";
            $usersPhp .= '            \'password_hash\' => ' . var_export((string) ($row['password_hash'] ?? ''), true) . ",\n";
            $usersPhp .= '            \'roles\' => ' . var_export([$role], true) . ",\n";
            $usersPhp .= '            \'employee_active\' => ' . (!empty($row['employee_active']) ? 'true' : 'false') . ",\n";
            $usersPhp .= "        ],\n";
        }
        $usersPhp .= "    ],\n];\n";
        file_put_contents($configDir . '/users.php', $usersPhp);
        App::reloadConfig();
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function writeMarker(array $data): void
    {
        $path = self::markerPath();
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Storage nicht anlegbar.');
        }
        // Token nie dauerhaft im Marker speichern
        unset($data['token']);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false || file_put_contents($path, $json . "\n") === false) {
            throw new RuntimeException('install-owner.json schreiben fehlgeschlagen.');
        }
    }

    private static function ensureMinimalAppLocal(
        string $configDir,
        string $companyName,
        string $baseUrl,
        string $domain
    ): void {
        $path = $configDir . '/app.local.php';
        if (is_readable($path)) {
            return;
        }
        $baseUrl = self::resolveBaseUrl($baseUrl, $domain);
        $name = $companyName !== '' ? $companyName : 'CRM';
        $sessionName = preg_replace('/[^a-z0-9_]/', '_', strtolower($name)) ?: 'dg_crm';
        $sessionName .= '_session';
        file_put_contents($path, sprintf(
            "<?php\ndeclare(strict_types=1);\n\nreturn [\n    'name' => %s,\n    'crm_name' => %s,\n    'home_url' => %s,\n    'session_name' => %s,\n];\n",
            var_export($name, true),
            var_export($name, true),
            var_export($baseUrl, true),
            var_export($sessionName, true)
        ));
    }

    private static function resolveBaseUrl(string $baseUrl, string $domain): string
    {
        $baseUrl = rtrim(trim($baseUrl), '/');
        if ($baseUrl !== '') {
            return $baseUrl;
        }
        $domain = strtolower(trim($domain));
        $domain = preg_replace('#^https?://#', '', $domain) ?? $domain;
        $domain = explode('/', $domain, 2)[0];
        if ($domain !== '') {
            return 'https://' . $domain;
        }
        if (class_exists('App')) {
            try {
                $fromApp = App::publicBaseUrl();
                if ($fromApp !== '') {
                    return rtrim($fromApp, '/');
                }
            } catch (Throwable) {
            }
        }
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host !== '') {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

            return ($https ? 'https' : 'http') . '://' . $host;
        }

        return 'https://localhost';
    }
}
