<?php
declare(strict_types=1);

/**
 * LDAP Telefonbuch-Writer (LT4) — Dry-Run ohne Netz-Bind.
 *
 * Plant Upsert/Delete laut ContactToLdapMapper. Live-Apply = LT5/LT6.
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
    public static function dryRunSync(Contact $contact, array $config): array
    {
        $baseDn = trim((string) ($config['base_dn'] ?? ''));
        if ($baseDn === '') {
            throw new InvalidArgumentException('base_dn must not be empty');
        }

        $action = ContactToLdapMapper::syncAction($contact);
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

        // Secrets nie in Dry-Run-Ergebnis
        unset($result['bind_password'], $result['bind_dn']);

        return $result;
    }

    /**
     * Sync-Einstieg: LT4 nur Dry-Run. Live-Write wird abgelehnt.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     *
     * @throws RuntimeException bei dryRun=false (noch nicht freigegeben)
     */
    public static function sync(Contact $contact, array $config, bool $dryRun = true): array
    {
        if (!$dryRun) {
            throw new RuntimeException(
                'Live LDAP phonebook write is not available yet (LT4 dry-run only; apply = LT5/LT6).'
            );
        }

        return self::dryRunSync($contact, $config);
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
}
