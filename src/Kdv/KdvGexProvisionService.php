<?php
declare(strict_types=1);

/**
 * GEX Shared-Core Provision für Auto-Subdomains (DS6).
 *
 * Plant Instanz-Hülle + nginx-vHost + Cert-Befehl (kein KAS).
 * Low-Level: Apply nur mit apply=true (CLI/Gate). Kauf/Gate-Default = Live-Apply (NP5).
 * NP4: bei Apply automatisch MariaDB-DB/User + Instanz-`database.local.php`
 * (+ Storage-Rechte); Secrets nicht loggen.
 *
 * @see docs/KUNDE-SUBDOMAIN-REST-PLAN.md
 * @see docs/KUNDE-SUBDOMAIN-DS5-DNS-TLS.md
 * @see docs/SHARED-CORE-REST-PLAN.md SC5a
 * @see docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md NP4 · NP5
 */
final class KdvGexProvisionService
{
    public const DEFAULT_CRM_ROOT = '/var/www/dg-crm';
    public const DEFAULT_SHARED_ROOT = '/var/www/dg-crm/shared';
    public const DEFAULT_STORAGE_ROOT = '/mnt/data/crm-storage';
    public const DEFAULT_PHP_FPM = 'unix:/run/php/php8.5-fpm.sock';
    public const DEFAULT_NGINX_AVAILABLE = '/etc/nginx/sites-available';
    public const DEFAULT_NGINX_ENABLED = '/etc/nginx/sites-enabled';
    /** GEX45 IPv4 (DS5 / NP3 Wildcard-Ziel). */
    public const DEFAULT_IPV4 = '2.29.242.28';
    /** GEX45 IPv6. */
    public const DEFAULT_IPV6 = '2a01:4f9:3120:23ae::2';

    /**
     * @param array{
     *   crm_root?: string,
     *   shared_root?: string,
     *   storage_root?: string,
     *   php_fpm?: string,
     *   nginx_available?: string,
     *   nginx_enabled?: string,
     *   customer_id?: int,
     *   allow_custom_fqdn?: bool,
     *   apply?: bool,
     *   tls?: bool,
     *   skip_nginx_reload?: bool,
     *   mariadb_skip_server?: bool,
     *   mariadb_admin_pdo?: PDO
     * } $opts
     * @return array{
     *   ok: bool,
     *   fqdn: string,
     *   login_url: string,
     *   install_url: string,
     *   instance_root: string,
     *   storage_path: string,
     *   nginx_available_path: string,
     *   nginx_enabled_path: string,
     *   db_name_hint: string,
     *   nginx_conf: string,
     *   certbot_cmd: string,
     *   applied: bool,
     *   steps: list<array{step: string, ok: bool, detail: string}>,
     *   error: string|null
     * }
     */
    public static function buildPlan(string $fqdn, array $opts = []): array
    {
        $fqdn = self::normalizeFqdn($fqdn);
        $customerId = (int) ($opts['customer_id'] ?? 0);
        $allowCustom = !empty($opts['allow_custom_fqdn']);
        $empty = self::emptyResult($fqdn);

        if ($fqdn === '') {
            return $empty + ['ok' => false, 'error' => 'FQDN fehlt.'];
        }

        $hostError = self::validateFqdnForPlan($fqdn, $customerId, $allowCustom);
        if ($hostError !== null) {
            return $empty + ['ok' => false, 'error' => $hostError];
        }

        $crmRoot = self::normalizePath((string) ($opts['crm_root'] ?? self::DEFAULT_CRM_ROOT));
        $sharedRoot = self::normalizePath((string) ($opts['shared_root'] ?? self::DEFAULT_SHARED_ROOT));
        $storageRoot = self::normalizePath((string) ($opts['storage_root'] ?? self::DEFAULT_STORAGE_ROOT));
        $phpFpm = trim((string) ($opts['php_fpm'] ?? self::DEFAULT_PHP_FPM));
        if ($phpFpm === '') {
            $phpFpm = self::DEFAULT_PHP_FPM;
        }
        $nginxAvailable = self::normalizePath((string) ($opts['nginx_available'] ?? self::DEFAULT_NGINX_AVAILABLE));
        $nginxEnabled = self::normalizePath((string) ($opts['nginx_enabled'] ?? self::DEFAULT_NGINX_ENABLED));

        $instanceRoot = $crmRoot . '/instances/' . $fqdn;
        $storagePath = $storageRoot . '/' . $fqdn;
        $nginxAvailablePath = $nginxAvailable . '/' . $fqdn;
        $nginxEnabledPath = $nginxEnabled . '/' . $fqdn;
        $dbNameHint = self::databaseNameForFqdn($fqdn);
        $loginUrl = 'https://' . $fqdn . '/login';
        $installUrl = 'https://' . $fqdn . '/install.php';
        $certbotCmd = 'certbot --nginx -d ' . $fqdn;
        $nginxConf = self::renderNginxConf($fqdn, $instanceRoot, $sharedRoot, $phpFpm);

        $steps = [
            [
                'step' => 'Instanz-Hülle',
                'ok' => true,
                'detail' => $instanceRoot . '/{public,config,logs} + public/index.php-Stub',
            ],
            [
                'step' => 'Storage-Symlink',
                'ok' => true,
                'detail' => $instanceRoot . '/storage → ' . $storagePath,
            ],
            [
                'step' => 'nginx-vHost',
                'ok' => true,
                'detail' => $nginxAvailablePath . ' → sites-enabled · root …/public',
            ],
            [
                'step' => 'MariaDB + Locals',
                'ok' => true,
                'detail' => KdvGexMariaDbProvision::planForInstance($fqdn, $instanceRoot)['detail'],
            ],
            [
                'step' => 'TLS (certbot)',
                'ok' => true,
                'detail' => $certbotCmd . ' — nur nach DNS (DS5) und Freigabe',
            ],
        ];

        $result = [
            'ok' => true,
            'fqdn' => $fqdn,
            'login_url' => $loginUrl,
            'install_url' => $installUrl,
            'instance_root' => $instanceRoot,
            'storage_path' => $storagePath,
            'nginx_available_path' => $nginxAvailablePath,
            'nginx_enabled_path' => $nginxEnabledPath,
            'db_name_hint' => $dbNameHint,
            'nginx_conf' => $nginxConf,
            'certbot_cmd' => $certbotCmd,
            'applied' => false,
            'steps' => $steps,
            'error' => null,
        ];

        $apply = !empty($opts['apply']);
        $tls = !empty($opts['tls']);
        if (!$apply) {
            return $result;
        }

        return self::applyLocally($result, $tls, $opts);
    }

    /**
     * Plan aus KDV-Kundennummer (Hostname über KdvKundeSubdomain).
     *
     * @param array<string, mixed> $opts
     * @return array<string, mixed>
     */
    public static function buildPlanForCustomerId(int $customerId, array $opts = []): array
    {
        if ($customerId < 1) {
            return self::emptyResult('') + [
                'ok' => false,
                'error' => 'KDV-Kundennummer muss >= 1 sein.',
            ];
        }
        $opts['customer_id'] = $customerId;
        $fqdn = KdvKundeSubdomain::hostnameForId($customerId);

        return self::buildPlan($fqdn, $opts);
    }

    public static function databaseNameForFqdn(string $fqdn): string
    {
        return KdvGexMariaDbProvision::databaseNameForFqdn($fqdn);
    }

    /**
     * Erwartete Host-IPs für „DNS zeigt auf GEX“ (Env überschreibbar für Tests/Ops).
     *
     * @return list<string>
     */
    public static function expectedHostIps(): array
    {
        $v4 = trim((string) (getenv('DG_GEX_IPV4') ?: self::DEFAULT_IPV4));
        $v6 = trim((string) (getenv('DG_GEX_IPV6') ?: self::DEFAULT_IPV6));
        $out = [];
        if ($v4 !== '') {
            $out[] = $v4;
        }
        if ($v6 !== '') {
            $out[] = $v6;
        }

        return $out;
    }

    /**
     * A/AAAA des FQDN auflösen (ohne Secrets).
     *
     * @return list<string>
     */
    public static function resolveHostIps(string $fqdn): array
    {
        $fqdn = self::normalizeFqdn($fqdn);
        if ($fqdn === '' || !function_exists('dns_get_record')) {
            return [];
        }
        try {
            $records = @dns_get_record($fqdn, DNS_A | DNS_AAAA);
        } catch (Throwable) {
            return [];
        }
        if (!is_array($records)) {
            return [];
        }
        $ips = [];
        foreach ($records as $rec) {
            if (!is_array($rec)) {
                continue;
            }
            if (!empty($rec['ip'])) {
                $ips[] = (string) $rec['ip'];
            }
            if (!empty($rec['ipv6'])) {
                $ips[] = (string) $rec['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * True, wenn mindestens eine aufgelöste IP der GEX-Ziel-IP entspricht.
     * $resolvedIps = Injektion für Offline-Tests (kein Live-DNS).
     *
     * @param list<string>|null $resolvedIps
     */
    public static function dnsPointsToGex(string $fqdn, ?array $resolvedIps = null): bool
    {
        $fqdn = self::normalizeFqdn($fqdn);
        if ($fqdn === '') {
            return false;
        }
        $expected = [];
        foreach (self::expectedHostIps() as $ip) {
            $expected[strtolower($ip)] = true;
        }
        if ($expected === []) {
            return false;
        }
        $ips = $resolvedIps ?? self::resolveHostIps($fqdn);
        foreach ($ips as $ip) {
            if (isset($expected[strtolower(trim((string) $ip))])) {
                return true;
            }
        }

        return false;
    }

    public static function nginxTemplatePath(): string
    {
        $root = defined('DG_ROOT') ? DG_ROOT : dirname(__DIR__, 2);

        return $root . '/deploy/shared-core/nginx-instance.conf.example';
    }

    public static function publicIndexTemplatePath(): string
    {
        $root = defined('DG_ROOT') ? DG_ROOT : dirname(__DIR__, 2);

        return $root . '/deploy/shared-core/public-index.php.example';
    }

    public static function publicInstallTemplatePath(): string
    {
        return dirname(self::publicIndexTemplatePath()) . '/public-install.php.example';
    }

    /**
     * @param array{
     *   fqdn: string,
     *   instance_root: string,
     *   storage_path: string,
     *   nginx_available_path: string,
     *   nginx_enabled_path: string,
     *   nginx_conf: string,
     *   certbot_cmd: string,
     *   login_url: string,
     *   install_url: string,
     *   db_name_hint: string,
     *   steps: list<array{step: string, ok: bool, detail: string}>,
     *   ...
     * } $plan
     * @return array<string, mixed>
     */
    /**
     * @param array<string, mixed> $opts
     */
    private static function applyLocally(array $plan, bool $tls, array $opts = []): array
    {
        $steps = [];
        $instanceRoot = (string) $plan['instance_root'];
        $storagePath = (string) $plan['storage_path'];
        $nginxAvailablePath = (string) $plan['nginx_available_path'];
        $nginxEnabledPath = (string) $plan['nginx_enabled_path'];
        $nginxConf = (string) $plan['nginx_conf'];
        $crmRoot = self::normalizePath((string) ($opts['crm_root'] ?? self::DEFAULT_CRM_ROOT));

        try {
            self::ensureDir($instanceRoot . '/public');
            self::ensureDir($instanceRoot . '/config');
            self::ensureDir($instanceRoot . '/logs');
            self::ensureDir($storagePath);

            $stubSrc = self::publicIndexTemplatePath();
            $stubDst = $instanceRoot . '/public/index.php';
            if (!is_readable($stubSrc)) {
                throw new RuntimeException('public-index Stub fehlt: ' . $stubSrc);
            }
            if (!is_file($stubDst)) {
                if (!copy($stubSrc, $stubDst)) {
                    throw new RuntimeException('Stub konnte nicht nach public/index.php kopiert werden.');
                }
            }

            $installSrc = self::publicInstallTemplatePath();
            $installDst = $instanceRoot . '/public/install.php';
            if (!is_readable($installSrc)) {
                throw new RuntimeException('public-install Stub fehlt: ' . $installSrc);
            }
            if (!is_file($installDst)) {
                if (!copy($installSrc, $installDst)) {
                    throw new RuntimeException('Stub konnte nicht nach public/install.php kopiert werden.');
                }
            }

            $storageLink = $instanceRoot . '/storage';
            if (!(is_link($storageLink) || is_dir($storageLink) || is_file($storageLink))) {
                if (!self::linkStorage($storagePath, $storageLink)) {
                    throw new RuntimeException('Storage-Symlink fehlgeschlagen: ' . $storageLink);
                }
            }

            $steps[] = [
                'step' => 'Instanz-Hülle',
                'ok' => true,
                'detail' => $instanceRoot . ' angelegt',
            ];
            $steps[] = [
                'step' => 'Storage-Symlink',
                'ok' => true,
                'detail' => $storageLink . ' → ' . $storagePath,
            ];
        } catch (Throwable $e) {
            $steps[] = [
                'step' => 'Instanz-Hülle',
                'ok' => false,
                'detail' => $e->getMessage(),
            ];

            return array_merge($plan, [
                'ok' => false,
                'applied' => false,
                'steps' => $steps,
                'error' => $e->getMessage(),
            ]);
        }

        try {
            $nginxDir = dirname($nginxAvailablePath);
            if (!is_dir($nginxDir)) {
                throw new RuntimeException('nginx sites-available fehlt: ' . $nginxDir);
            }
            if (file_put_contents($nginxAvailablePath, $nginxConf) === false) {
                throw new RuntimeException('nginx-Config schreiben fehlgeschlagen.');
            }
            if (!is_link($nginxEnabledPath) && !is_file($nginxEnabledPath)) {
                if (!self::linkOrCopyFile($nginxAvailablePath, $nginxEnabledPath)) {
                    throw new RuntimeException('sites-enabled Symlink fehlgeschlagen.');
                }
            }
            $reloadDetail = self::maybeReloadNginx($opts, $nginxAvailablePath);
            $steps[] = [
                'step' => 'nginx-vHost',
                'ok' => true,
                'detail' => $nginxAvailablePath . ($reloadDetail !== '' ? ' · ' . $reloadDetail : ''),
            ];
        } catch (Throwable $e) {
            $steps[] = [
                'step' => 'nginx-vHost',
                'ok' => false,
                'detail' => $e->getMessage(),
            ];

            return array_merge($plan, [
                'ok' => false,
                'applied' => false,
                'steps' => array_merge($steps, [
                    [
                        'step' => 'MariaDB + Locals',
                        'ok' => false,
                        'detail' => 'übersprungen (nginx fehlgeschlagen)',
                    ],
                    [
                        'step' => 'TLS (certbot)',
                        'ok' => false,
                        'detail' => 'übersprungen (nginx fehlgeschlagen)',
                    ],
                ]),
                'error' => $e->getMessage(),
            ]);
        }

        $mariadbOpts = [
            'crm_root' => $crmRoot,
            'skip_server' => !empty($opts['mariadb_skip_server']),
        ];
        if (isset($opts['mariadb_admin_pdo']) && $opts['mariadb_admin_pdo'] instanceof PDO) {
            $mariadbOpts['admin_pdo'] = $opts['mariadb_admin_pdo'];
        }
        foreach (['admin_user', 'admin_password', 'admin_host', 'admin_unix_socket', 'db_host', 'unix_socket'] as $key) {
            if (array_key_exists($key, $opts)) {
                $mariadbOpts[$key] = $opts[$key];
            }
        }
        $mariadb = KdvGexMariaDbProvision::ensureForInstance(
            (string) $plan['fqdn'],
            $instanceRoot,
            $storagePath,
            $mariadbOpts
        );
        $steps[] = [
            'step' => 'MariaDB + Locals',
            'ok' => !empty($mariadb['ok']),
            'detail' => (string) ($mariadb['detail'] ?? ($mariadb['error'] ?? 'unbekannt')),
        ];
        if (empty($mariadb['ok'])) {
            return array_merge($plan, [
                'ok' => false,
                'applied' => true,
                'steps' => array_merge($steps, [
                    [
                        'step' => 'TLS (certbot)',
                        'ok' => false,
                        'detail' => 'übersprungen (MariaDB fehlgeschlagen)',
                    ],
                ]),
                'error' => (string) ($mariadb['error'] ?? 'MariaDB/Locals fehlgeschlagen'),
                'db_name_hint' => (string) ($mariadb['db_name'] ?? $plan['db_name_hint']),
            ]);
        }

        if ($tls) {
            $cmd = (string) $plan['certbot_cmd'];
            $out = [];
            $code = 1;
            exec($cmd . ' 2>&1', $out, $code);
            $steps[] = [
                'step' => 'TLS (certbot)',
                'ok' => $code === 0,
                'detail' => $code === 0 ? 'Zertifikat OK' : ('Exit ' . $code . ': ' . implode(' ', $out)),
            ];
            if ($code !== 0) {
                return array_merge($plan, [
                    'ok' => false,
                    'applied' => true,
                    'steps' => $steps,
                    'error' => 'certbot fehlgeschlagen',
                ]);
            }
        } else {
            $steps[] = [
                'step' => 'TLS (certbot)',
                'ok' => true,
                'detail' => 'nicht ausgeführt (tls=false) — ' . $plan['certbot_cmd'],
            ];
        }

        $invite = self::maybeBootstrapOwnerInvite($plan, $opts);
        if ($invite !== null) {
            $steps[] = [
                'step' => 'Inhaber-Einladung',
                'ok' => !empty($invite['ok']),
                'detail' => (string) ($invite['detail'] ?? ($invite['error'] ?? '')),
            ];
            if (!empty($invite['ok'])) {
                $plan['activate_url'] = (string) ($invite['activate_url'] ?? '');
                $plan['owner_email'] = (string) ($invite['email'] ?? '');
            } elseif (!empty($opts['require_owner_invite'])) {
                return array_merge($plan, [
                    'ok' => false,
                    'applied' => true,
                    'steps' => $steps,
                    'error' => (string) ($invite['error'] ?? 'Inhaber-Einladung fehlgeschlagen'),
                    'activate_url' => '',
                ]);
            }
        }

        return array_merge($plan, [
            'ok' => true,
            'applied' => true,
            'steps' => $steps,
            'error' => null,
            'activate_url' => (string) ($plan['activate_url'] ?? ''),
        ]);
    }

    /**
     * Prefill + Owner-Bootstrap auf der Ziel-Instanz (Subprozess — isoliert von Betreiber-DG_*).
     *
     * @param array<string, mixed> $plan
     * @param array<string, mixed> $opts
     * @return array<string, mixed>|null
     */
    private static function maybeBootstrapOwnerInvite(array $plan, array $opts): ?array
    {
        $email = trim((string) ($opts['contact_email'] ?? ''));
        if ($email === '') {
            return null;
        }

        $instanceRoot = self::normalizePath((string) ($plan['instance_root'] ?? ''));
        $storagePath = self::normalizePath((string) ($plan['storage_path'] ?? ''));
        if ($storagePath === '' && $instanceRoot !== '') {
            $storagePath = $instanceRoot . '/storage';
        }
        $fqdn = (string) ($plan['fqdn'] ?? '');
        $sharedRoot = self::normalizePath((string) ($opts['shared_root'] ?? self::DEFAULT_SHARED_ROOT));
        $cli = $sharedRoot . '/bin/install-owner-invite.php';
        if (!is_readable($cli)) {
            return [
                'ok' => false,
                'error' => 'CLI install-owner-invite.php fehlt.',
                'detail' => $cli,
            ];
        }

        try {
            if (!is_dir($storagePath) && !mkdir($storagePath, 0775, true) && !is_dir($storagePath)) {
                throw new RuntimeException('Storage nicht anlegbar: ' . $storagePath);
            }
            $prefill = [
                'company_name' => trim((string) ($opts['company_name'] ?? '')),
                'contact_email' => $email,
                'contact_name' => trim((string) ($opts['contact_name'] ?? '')),
                'domain' => $fqdn,
            ];
            $json = json_encode($prefill, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            if ($json === false || file_put_contents($storagePath . '/install-prefill.json', $json . "\n") === false) {
                throw new RuntimeException('install-prefill.json schreiben fehlgeschlagen.');
            }
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'error' => 'Prefill: ' . $e->getMessage(),
                'detail' => $e->getMessage(),
            ];
        }

        $args = [
            PHP_BINARY !== '' ? PHP_BINARY : 'php',
            $cli,
            '--email=' . $email,
            '--instance-root=' . $instanceRoot,
            '--shared-root=' . $sharedRoot,
            '--storage=' . $storagePath,
            '--json',
        ];
        $company = trim((string) ($opts['company_name'] ?? ''));
        $name = trim((string) ($opts['contact_name'] ?? ''));
        if ($company !== '') {
            $args[] = '--company=' . $company;
        }
        if ($name !== '') {
            $args[] = '--name=' . $name;
        }
        if ($fqdn !== '') {
            $args[] = '--domain=' . $fqdn;
        }
        if (!empty($opts['force_owner_invite'])) {
            $args[] = '--force';
        }

        $cmd = '';
        foreach ($args as $arg) {
            $cmd .= ($cmd === '' ? '' : ' ') . escapeshellarg($arg);
        }
        $out = [];
        $code = 1;
        exec($cmd . ' 2>&1', $out, $code);
        $raw = trim(implode("\n", $out));
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [
                'ok' => false,
                'error' => 'Owner-Bootstrap CLI fehlgeschlagen (Exit ' . $code . ').',
                'detail' => $raw !== '' ? $raw : 'keine Ausgabe',
            ];
        }

        return $decoded;
    }

    /**
     * nginx -t + reload nach vHost-Schreiben (Live auf GEX).
     * Temp-/Dev-Pfade und skip_nginx_reload überspringen den Reload.
     *
     * @param array<string, mixed> $opts
     */
    private static function maybeReloadNginx(array $opts, string $nginxAvailablePath): string
    {
        if (!empty($opts['skip_nginx_reload'])) {
            return 'Reload übersprungen (skip_nginx_reload)';
        }
        $defaultAvail = self::normalizePath(self::DEFAULT_NGINX_AVAILABLE);
        $usedAvail = self::normalizePath((string) ($opts['nginx_available'] ?? self::DEFAULT_NGINX_AVAILABLE));
        if ($usedAvail !== $defaultAvail) {
            return 'Reload übersprungen (kein Produktiv-nginx-Pfad)';
        }
        if (!is_dir($defaultAvail)) {
            return 'Reload übersprungen (sites-available fehlt)';
        }

        $testOut = [];
        $testCode = 1;
        @exec('nginx -t 2>&1', $testOut, $testCode);
        if ($testCode !== 0) {
            throw new RuntimeException(
                'nginx -t fehlgeschlagen: ' . trim(implode(' ', $testOut))
            );
        }
        $reloadOut = [];
        $reloadCode = 1;
        @exec('systemctl reload nginx 2>&1', $reloadOut, $reloadCode);
        if ($reloadCode !== 0) {
            throw new RuntimeException(
                'nginx reload fehlgeschlagen: ' . trim(implode(' ', $reloadOut))
            );
        }

        return 'nginx getestet und neu geladen';
    }

    /**
     * Symlink auf Unix; unter Windows Junction bzw. leeres Dir + Zielmarker (Selftest).
     */
    private static function linkStorage(string $target, string $link): bool
    {
        if (@symlink($target, $link)) {
            return true;
        }
        if (DIRECTORY_SEPARATOR !== '\\') {
            return false;
        }
        // Fehlgeschlagener Symlink kann eine leere Datei hinterlassen
        clearstatcache(true, $link);
        if (is_file($link) && !is_dir($link) && !is_link($link)) {
            @unlink($link);
        }
        $linkWin = str_replace('/', '\\', $link);
        $targetWin = str_replace('/', '\\', $target);
        $cmd = 'cmd /c mklink /J "' . $linkWin . '" "' . $targetWin . '"';
        $out = [];
        $code = 1;
        @exec($cmd, $out, $code);
        clearstatcache(true, $link);
        if ($code === 0 && (is_link($link) || is_dir($link))) {
            return true;
        }
        // Letzter Fallback (Dev/Windows): echtes Verzeichnis + Marker
        clearstatcache(true, $link);
        if (is_dir($link) || @mkdir($link, 0775, true)) {
            @file_put_contents($link . DIRECTORY_SEPARATOR . '.storage-target', $target . "\n");

            return true;
        }

        return false;
    }

    /** Symlink für Dateien; Windows-Fallback: Kopie (nur Selftest/Dev). */
    private static function linkOrCopyFile(string $target, string $link): bool
    {
        if (@symlink($target, $link)) {
            return true;
        }

        return @copy($target, $link);
    }

    public static function renderNginxConf(
        string $fqdn,
        string $instanceRoot,
        string $sharedRoot,
        string $phpFpm = self::DEFAULT_PHP_FPM
    ): string {
        $path = self::nginxTemplatePath();
        if (!is_readable($path)) {
            throw new RuntimeException('nginx-Vorlage fehlt: ' . $path);
        }
        $tpl = (string) file_get_contents($path);
        $map = [
            '__FQDN__' => self::normalizeFqdn($fqdn),
            '__INSTANCE_ROOT__' => self::normalizePath($instanceRoot),
            '__SHARED_ROOT__' => self::normalizePath($sharedRoot),
            '__PHP_FPM__' => trim($phpFpm) !== '' ? trim($phpFpm) : self::DEFAULT_PHP_FPM,
        ];

        return str_replace(array_keys($map), array_values($map), $tpl);
    }

    private static function ensureDir(string $path): void
    {
        if (is_dir($path)) {
            return;
        }
        if (!mkdir($path, 0775, true) && !is_dir($path)) {
            throw new RuntimeException('Verzeichnis nicht anlegbar: ' . $path);
        }
    }

    /**
     * Auto-Host (DS6) immer; optional eigener Kunden-FQDN (kein Ops-/Apex/Reserved).
     */
    private static function validateFqdnForPlan(string $fqdn, int $customerId, bool $allowCustom): ?string
    {
        if ($customerId > 0 && KdvKundeSubdomain::isManagedAutoHost($fqdn, $customerId)) {
            return null;
        }
        if ($customerId < 1 && KdvKundeSubdomain::isManagedAutoHost($fqdn)) {
            return null;
        }
        if ($customerId > 0 && KdvKundeSubdomain::isManagedAutoHost($fqdn) && !KdvKundeSubdomain::isManagedAutoHost($fqdn, $customerId)) {
            return 'FQDN passt nicht zur Auto-Subdomain der Kundennummer.';
        }
        if (!$allowCustom) {
            if ($customerId > 0) {
                return 'FQDN passt nicht zur Auto-Subdomain der Kundennummer.';
            }

            return 'Nur Auto-Subdomains {id}.{base} — kein Ops-/Kunden-FQDN.';
        }

        if (!self::isValidCustomerFqdn($fqdn)) {
            return 'FQDN ungültig.';
        }
        if (self::isBlockedOpsOrApexHost($fqdn)) {
            return 'Ops-/Apex-Host darf nicht als Kundeninstanz provisioniert werden.';
        }

        return null;
    }

    public static function isValidCustomerFqdn(string $fqdn): bool
    {
        $fqdn = self::normalizeFqdn($fqdn);
        if ($fqdn === '' || !str_contains($fqdn, '.') || strlen($fqdn) > 253) {
            return false;
        }

        return (bool) preg_match(
            '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/i',
            $fqdn
        );
    }

    /** Reservierte Labels unter base_domain sowie Apex. */
    public static function isBlockedOpsOrApexHost(string $fqdn): bool
    {
        $fqdn = self::normalizeFqdn($fqdn);
        $base = KdvKundeSubdomain::baseDomain();
        if ($base !== '' && $fqdn === $base) {
            return true;
        }
        if ($base !== '' && str_ends_with($fqdn, '.' . $base)) {
            $label = substr($fqdn, 0, -(strlen($base) + 1));
            if ($label !== '' && !str_contains($label, '.') && KdvKundeSubdomain::isReservedLabel($label)) {
                return true;
            }
        }

        return false;
    }

    private static function normalizeFqdn(string $fqdn): string
    {
        $fqdn = strtolower(trim($fqdn));
        $fqdn = preg_replace('#^https?://#', '', $fqdn) ?? $fqdn;
        $fqdn = explode('/', $fqdn, 2)[0];
        $fqdn = rtrim($fqdn, '.');

        return $fqdn;
    }

    private static function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = rtrim($path, '/');

        return $path === '' ? '/' : $path;
    }

    /**
     * @return array{
     *   ok: bool,
     *   fqdn: string,
     *   login_url: string,
     *   install_url: string,
     *   instance_root: string,
     *   storage_path: string,
     *   nginx_available_path: string,
     *   nginx_enabled_path: string,
     *   db_name_hint: string,
     *   nginx_conf: string,
     *   certbot_cmd: string,
     *   applied: bool,
     *   steps: list<array{step: string, ok: bool, detail: string}>,
     *   error: string|null
     * }
     */
    private static function emptyResult(string $fqdn): array
    {
        return [
            'ok' => false,
            'fqdn' => $fqdn,
            'login_url' => $fqdn !== '' ? 'https://' . $fqdn . '/login' : '',
            'install_url' => $fqdn !== '' ? 'https://' . $fqdn . '/install.php' : '',
            'instance_root' => '',
            'storage_path' => '',
            'nginx_available_path' => '',
            'nginx_enabled_path' => '',
            'db_name_hint' => '',
            'nginx_conf' => '',
            'certbot_cmd' => '',
            'applied' => false,
            'steps' => [],
            'error' => null,
        ];
    }
}
