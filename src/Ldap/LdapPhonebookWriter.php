<?php
declare(strict_types=1);

/**
 * LDAP Telefonbuch-Writer — Dry-Run (LT4) + Live-Apply bei enabled (LT5).
 *
 * Plant/schreibt Upsert/Delete laut ContactToLdapMapper.
 * Auth-Client (LdapAuthenticator) nicht wiederverwenden.
 *
 * @see docs/LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md
 * @see docs/LDAP-PHASE2-REST-PLAN.md
 */
final class LdapPhonebookWriter
{
    public const ACTION_UPSERT = ContactToLdapMapper::ACTION_UPSERT;
    public const ACTION_DELETE = ContactToLdapMapper::ACTION_DELETE;

    /**
     * @return array<string, mixed>
     */
    public static function localConfig(): array
    {
        $path = self::configPath();
        if ($path === '' || !is_file($path)) {
            return [];
        }

        $config = require $path;

        return is_array($config) ? $config : [];
    }

    public static function configPath(): string
    {
        if (function_exists('dg_instance_path')) {
            return dg_instance_path('config/ldap-phonebook.local.php');
        }

        if (defined('DG_ROOT')) {
            return DG_ROOT . '/config/ldap-phonebook.local.php';
        }

        return '';
    }

    public static function isConfigured(array $config): bool
    {
        return trim((string) ($config['host'] ?? '')) !== ''
            && trim((string) ($config['base_dn'] ?? '')) !== '';
    }

    public static function isEnabled(array $config): bool
    {
        return !empty($config['enabled']) && self::isConfigured($config);
    }

    /**
     * Dry-Run: geplante LDAP-Aktion ohne ldap_connect / ldap_bind.
     *
     * @param array<string, mixed> $config aus ldap-phonebook.local.php (oder Example)
     * @return array{
     *   dry_run: true,
     *   action: 'upsert'|'delete',
     *   dn: string,
     *   attributes?: array<string, list<string>>,
     *   enabled: bool,
     *   would_write: bool,
     *   host: string,
     *   base_dn: string
     * }
     *
     * @throws InvalidArgumentException wenn base_dn leer
     */
    public static function dryRunSync(Contact $contact, array $config, bool $forceDelete = false): array
    {
        $baseDn = trim((string) ($config['base_dn'] ?? ''));
        if ($baseDn === '') {
            throw new InvalidArgumentException('base_dn must not be empty');
        }

        $action = $forceDelete
            ? self::ACTION_DELETE
            : ContactToLdapMapper::syncAction($contact);
        $dn = ContactToLdapMapper::buildDn($contact, $baseDn);
        $enabled = self::isEnabled($config);
        $host = trim((string) ($config['host'] ?? ''));

        $result = [
            'dry_run' => true,
            'action' => $action,
            'dn' => $dn,
            'enabled' => $enabled,
            'would_write' => $enabled,
            'host' => $host,
            'base_dn' => $baseDn,
        ];

        if ($action === self::ACTION_UPSERT) {
            $mapped = ContactToLdapMapper::mapForUpsert($contact, $baseDn);
            if ($mapped === null) {
                throw new RuntimeException('syncAction upsert but mapForUpsert returned null');
            }
            $result['attributes'] = $mapped['attributes'];
        }

        return $result;
    }

    /**
     * Sync für Kontakt-Hook/CLI.
     *
     * - dryRun=true → nur Plan
     * - dryRun=false + nicht enabled → No-Op (Plan, applied=false)
     * - dryRun=false + enabled → Live-Bind/Write
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function sync(
        Contact $contact,
        array $config,
        bool $dryRun = true,
        bool $forceDelete = false
    ): array {
        $plan = self::dryRunSync($contact, $config, $forceDelete);

        if ($dryRun) {
            return array_merge($plan, [
                'applied' => false,
                'skipped' => false,
                'reason' => 'dry_run',
            ]);
        }

        if (!self::isEnabled($config)) {
            return array_merge($plan, [
                'applied' => false,
                'skipped' => true,
                'reason' => 'disabled',
            ]);
        }

        return self::applyPlan($plan, $config);
    }

    /**
     * Hook-/CLI-Einstieg mit Instanz-Config.
     * Ohne Config oder disabled → No-Op. Enabled → Live-Apply.
     *
     * @return array<string, mixed>
     */
    public static function syncContact(Contact $contact, bool $forceDelete = false): array
    {
        $config = self::localConfig();
        if ($config === [] || !self::isConfigured($config)) {
            return [
                'applied' => false,
                'skipped' => true,
                'reason' => 'not_configured',
                'dry_run' => true,
                'action' => $forceDelete ? self::ACTION_DELETE : ContactToLdapMapper::syncAction($contact),
            ];
        }

        // dryRun=false: enabled → Live-Apply; disabled → No-Op (reason=disabled)
        return self::sync($contact, $config, false, $forceDelete);
    }

    /**
     * Config für Logs/UI — ohne Bind-Passwort.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function redactConfig(array $config): array
    {
        $safe = $config;
        if (array_key_exists('bind_password', $safe)) {
            $safe['bind_password'] = $safe['bind_password'] === '' || $safe['bind_password'] === null
                ? ''
                : '***';
        }

        return $safe;
    }

    /**
     * @param array<string, mixed> $plan aus dryRunSync
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private static function applyPlan(array $plan, array $config): array
    {
        if (!extension_loaded('ldap')) {
            return array_merge($plan, [
                'dry_run' => false,
                'applied' => false,
                'skipped' => true,
                'reason' => 'ldap_extension_missing',
                'error' => 'PHP-Extension ldap fehlt.',
            ]);
        }

        $connection = self::connect($config);
        if ($connection === null) {
            return array_merge($plan, [
                'dry_run' => false,
                'applied' => false,
                'skipped' => false,
                'reason' => 'connect_failed',
                'error' => 'LDAP-Verbindung/Bind fehlgeschlagen.',
            ]);
        }

        try {
            $dn = (string) ($plan['dn'] ?? '');
            $action = (string) ($plan['action'] ?? '');
            if ($dn === '' || ($action !== self::ACTION_UPSERT && $action !== self::ACTION_DELETE)) {
                return array_merge($plan, [
                    'dry_run' => false,
                    'applied' => false,
                    'skipped' => true,
                    'reason' => 'invalid_plan',
                    'error' => 'Ungültiger Sync-Plan.',
                ]);
            }

            if ($action === self::ACTION_DELETE) {
                self::applyDelete($connection, $dn);
            } else {
                /** @var array<string, list<string>> $attributes */
                $attributes = is_array($plan['attributes'] ?? null) ? $plan['attributes'] : [];
                self::applyUpsert($connection, $dn, $attributes);
            }

            return array_merge($plan, [
                'dry_run' => false,
                'applied' => true,
                'skipped' => false,
                'reason' => 'applied',
            ]);
        } catch (Throwable $e) {
            return array_merge($plan, [
                'dry_run' => false,
                'applied' => false,
                'skipped' => false,
                'reason' => 'apply_failed',
                'error' => $e->getMessage(),
            ]);
        } finally {
            @ldap_unbind($connection);
        }
    }

    /**
     * @param \LDAP\Connection|resource $connection
     * @param array<string, list<string>> $attributes
     */
    private static function applyUpsert($connection, string $dn, array $attributes): void
    {
        if (self::entryExists($connection, $dn)) {
            if (!@ldap_delete($connection, $dn)) {
                throw new RuntimeException('LDAP delete before upsert failed: ' . self::ldapError($connection));
            }
        }

        if (!@ldap_add($connection, $dn, $attributes)) {
            throw new RuntimeException('LDAP add failed: ' . self::ldapError($connection));
        }
    }

    /**
     * @param \LDAP\Connection|resource $connection
     */
    private static function applyDelete($connection, string $dn): void
    {
        if (!self::entryExists($connection, $dn)) {
            return;
        }

        if (!@ldap_delete($connection, $dn)) {
            throw new RuntimeException('LDAP delete failed: ' . self::ldapError($connection));
        }
    }

    /**
     * @param \LDAP\Connection|resource $connection
     */
    private static function entryExists($connection, string $dn): bool
    {
        $result = @ldap_read($connection, $dn, '(objectClass=*)', ['dn']);
        if ($result === false) {
            return false;
        }

        return @ldap_count_entries($connection, $result) > 0;
    }

    /**
     * @param array<string, mixed> $config
     * @return \LDAP\Connection|resource|null
     */
    private static function connect(array $config)
    {
        $host = trim((string) ($config['host'] ?? ''));
        if ($host === '') {
            return null;
        }

        $port = (int) ($config['port'] ?? 389);
        $uri = (!empty($config['use_ssl']) ? 'ldaps://' : 'ldap://') . $host . ':' . $port;

        $connection = @ldap_connect($uri);
        if ($connection === false) {
            return null;
        }

        @ldap_set_option($connection, LDAP_OPT_PROTOCOL_VERSION, 3);
        @ldap_set_option($connection, LDAP_OPT_REFERRALS, 0);
        $timeout = max(1, (int) ($config['timeout_seconds'] ?? 5));
        @ldap_set_option($connection, LDAP_OPT_NETWORK_TIMEOUT, $timeout);

        if (!empty($config['use_tls']) && empty($config['use_ssl'])) {
            if (!@ldap_start_tls($connection)) {
                return null;
            }
        }

        $bindDn = trim((string) ($config['bind_dn'] ?? ''));
        $bindPassword = (string) ($config['bind_password'] ?? '');
        if ($bindDn !== '') {
            if (!@ldap_bind($connection, $bindDn, $bindPassword)) {
                return null;
            }
        } elseif (!@ldap_bind($connection)) {
            return null;
        }

        return $connection;
    }

    /**
     * @param \LDAP\Connection|resource $connection
     */
    private static function ldapError($connection): string
    {
        $message = @ldap_error($connection);
        if (!is_string($message) || $message === '') {
            return 'unknown';
        }

        return $message;
    }
}
