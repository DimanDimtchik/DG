<?php
declare(strict_types=1);

/**
 * Auto-Subdomain für Kunden ohne eigene Domain (DS2).
 *
 * Formel: {dg_kdv_customers.id}.{base_domain}
 * Config: config/kunde-subdomain.local.php (Fallback: .local.example.php / Defaults).
 * Kein Tenant-Firmenname im Kern · kein DNS · keine Shop/API-Provision hier.
 *
 * @see docs/KUNDE-SUBDOMAIN-REST-PLAN.md
 */
final class KdvKundeSubdomain
{
    public const DEFAULT_BASE_DOMAIN = 'ganz-soft.de';

    /** @var list<string> */
    public const DEFAULT_RESERVED_LABELS = [
        'www',
        'dg',
        'shop',
        'kasse',
        'license-server',
        'mail',
        'smtp',
        'imap',
        'llm',
        'search',
        'agent',
        'crm-gex',
        'api',
        'wg',
    ];

    /** @var array{base_domain: string, reserved_labels: list<string>}|null */
    private static ?array $cached = null;

    /** @var array{base_domain: string, reserved_labels: list<string>}|null */
    private static ?array $configOverride = null;

    /**
     * Nur Selftests: Config injizieren oder Cache leeren (null).
     *
     * @param array{base_domain?: string, reserved_labels?: list<string>}|null $config
     */
    public static function useConfigForTests(?array $config): void
    {
        self::$configOverride = $config;
        self::$cached = null;
    }

    /**
     * @return array{base_domain: string, reserved_labels: list<string>}
     */
    public static function config(): array
    {
        if (self::$configOverride !== null) {
            return self::normalizeConfig(self::$configOverride);
        }
        if (self::$cached !== null) {
            return self::$cached;
        }

        $raw = self::loadRawConfig();
        self::$cached = self::normalizeConfig($raw);

        return self::$cached;
    }

    public static function baseDomain(): string
    {
        return self::config()['base_domain'];
    }

    /**
     * @return list<string>
     */
    public static function reservedLabels(): array
    {
        return self::config()['reserved_labels'];
    }

    /**
     * Host-Label aus KDV-ID (dezimal, ohne führende Nullen).
     */
    public static function labelForId(int $customerId): string
    {
        if ($customerId < 1) {
            throw new InvalidArgumentException('KDV-Kundennummer muss >= 1 sein.');
        }

        return strtolower((string) $customerId);
    }

    /**
     * FQDN: {id}.{base_domain}
     */
    public static function hostnameForId(int $customerId, ?string $baseDomain = null): string
    {
        $base = self::normalizeBaseDomain($baseDomain ?? self::baseDomain());
        $label = self::labelForId($customerId);

        return $label . '.' . $base;
    }

    public static function loginUrlForId(int $customerId, ?string $baseDomain = null): string
    {
        return 'https://' . self::hostnameForId($customerId, $baseDomain) . '/login';
    }

    public static function isReservedLabel(string $label): bool
    {
        $label = strtolower(trim($label));
        if ($label === '') {
            return false;
        }

        return in_array($label, self::reservedLabels(), true);
    }

    /**
     * Offline-Uniqueness: reserved Label + belegte Hosts (ohne DB/DNS).
     *
     * @param list<string> $occupiedHosts bereits vergebene FQDNs (lowercase empfohlen)
     * @return array{ok: true, hostname: string, label: string, login_url: string}|array{ok: false, hostname: string, label: string, login_url: string, error: string}
     */
    public static function evaluateAssignment(int $customerId, array $occupiedHosts = []): array
    {
        try {
            $label = self::labelForId($customerId);
            $hostname = self::hostnameForId($customerId);
        } catch (InvalidArgumentException $e) {
            return [
                'ok' => false,
                'hostname' => '',
                'label' => '',
                'login_url' => '',
                'error' => $e->getMessage(),
            ];
        }

        $loginUrl = 'https://' . $hostname . '/login';

        if (self::isReservedLabel($label)) {
            return [
                'ok' => false,
                'hostname' => $hostname,
                'label' => $label,
                'login_url' => $loginUrl,
                'error' => 'Host-Label ist reserviert und darf nicht als Kunden-Subdomain vergeben werden.',
            ];
        }

        $occupied = [];
        foreach ($occupiedHosts as $host) {
            if (!is_string($host)) {
                continue;
            }
            $norm = self::normalizeHostname($host);
            if ($norm !== '') {
                $occupied[$norm] = true;
            }
        }

        if (isset($occupied[$hostname])) {
            return [
                'ok' => false,
                'hostname' => $hostname,
                'label' => $label,
                'login_url' => $loginUrl,
                'error' => 'Hostname bereits vergeben.',
            ];
        }

        return [
            'ok' => true,
            'hostname' => $hostname,
            'label' => $label,
            'login_url' => $loginUrl,
        ];
    }

    /**
     * Wie evaluateAssignment, wirft bei Konflikt (Provision fail-hard, D4).
     *
     * @param list<string> $occupiedHosts
     */
    public static function assignOrFail(int $customerId, array $occupiedHosts = []): string
    {
        $result = self::evaluateAssignment($customerId, $occupiedHosts);
        if (empty($result['ok'])) {
            throw new InvalidArgumentException((string) ($result['error'] ?? 'Hostname nicht zuweisbar.'));
        }

        return (string) $result['hostname'];
    }

    public static function normalizeHostname(string $host): string
    {
        $host = strtolower(trim($host));
        if ($host === '') {
            return '';
        }
        if (str_contains($host, '://')) {
            $parsed = parse_url($host, PHP_URL_HOST);
            $host = is_string($parsed) ? strtolower($parsed) : '';
        }
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        return $host;
    }

    /** Temporärer UNIQUE-Platzhalter bis ID bekannt (D3a / DS4). */
    public static function isPendingPlaceholder(string $host): bool
    {
        $host = self::normalizeHostname($host);

        return (bool) preg_match('/^pending-[a-f0-9]{16}\.invalid$/', $host);
    }

    /**
     * Host unter dem konfigurierten Stamm mit numerischem Label (Auto-Subdomain).
     * Mit $customerId: Label muss genau diese KDV-ID sein.
     */
    public static function isManagedAutoHost(string $host, ?int $customerId = null): bool
    {
        $host = self::normalizeHostname($host);
        if ($host === '') {
            return false;
        }
        $base = self::baseDomain();
        $suffix = '.' . $base;
        if ($base === '' || !str_ends_with($host, $suffix)) {
            return false;
        }
        $label = substr($host, 0, -strlen($suffix));
        if ($label === '' || !ctype_digit($label) || self::isReservedLabel($label)) {
            return false;
        }
        if ($customerId !== null && $customerId > 0) {
            return $label === self::labelForId($customerId);
        }

        return true;
    }

    /**
     * Leer, Pending-Platzhalter oder bereits zugewiesener Auto-Host → Auto-Subdomain-Pfad.
     */
    public static function wantsAutoSubdomain(string $host, ?int $customerId = null): bool
    {
        $host = self::normalizeHostname($host);
        if ($host === '' || self::isPendingPlaceholder($host)) {
            return true;
        }

        return self::isManagedAutoHost($host, $customerId);
    }

    /**
     * @return array<string, mixed>
     */
    private static function loadRawConfig(): array
    {
        foreach (self::configCandidatePaths() as $path) {
            if (!is_readable($path)) {
                continue;
            }
            $raw = require $path;
            if (is_array($raw)) {
                return $raw;
            }
        }

        return [
            'base_domain' => self::DEFAULT_BASE_DOMAIN,
            'reserved_labels' => self::DEFAULT_RESERVED_LABELS,
        ];
    }

    /**
     * @return list<string>
     */
    private static function configCandidatePaths(): array
    {
        $paths = [];
        if (function_exists('dg_instance_path')) {
            $paths[] = dg_instance_path('config/kunde-subdomain.local.php');
        }
        $roots = [];
        if (defined('DG_ROOT')) {
            $roots[] = (string) DG_ROOT;
        }
        $roots[] = dirname(__DIR__, 2);
        foreach ($roots as $root) {
            $root = rtrim(str_replace('\\', '/', $root), '/');
            $paths[] = $root . '/config/kunde-subdomain.local.php';
            $paths[] = $root . '/config/kunde-subdomain.local.example.php';
        }

        return array_values(array_unique($paths));
    }

    /**
     * @param array<string, mixed> $raw
     * @return array{base_domain: string, reserved_labels: list<string>}
     */
    private static function normalizeConfig(array $raw): array
    {
        $base = self::normalizeBaseDomain((string) ($raw['base_domain'] ?? self::DEFAULT_BASE_DOMAIN));
        $labels = [];
        $rawLabels = $raw['reserved_labels'] ?? self::DEFAULT_RESERVED_LABELS;
        if (is_array($rawLabels)) {
            foreach ($rawLabels as $label) {
                if (!is_string($label) && !is_int($label)) {
                    continue;
                }
                $norm = strtolower(trim((string) $label));
                if ($norm !== '' && !in_array($norm, $labels, true)) {
                    $labels[] = $norm;
                }
            }
        }

        return [
            'base_domain' => $base !== '' ? $base : self::DEFAULT_BASE_DOMAIN,
            'reserved_labels' => $labels !== [] ? $labels : self::DEFAULT_RESERVED_LABELS,
        ];
    }

    private static function normalizeBaseDomain(string $base): string
    {
        $base = strtolower(trim($base));
        $base = ltrim($base, '.');
        if (str_contains($base, '://')) {
            $parsed = parse_url($base, PHP_URL_HOST);
            $base = is_string($parsed) ? strtolower($parsed) : '';
        }

        return rtrim($base, '.');
    }
}
