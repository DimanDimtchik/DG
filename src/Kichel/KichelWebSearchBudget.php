<?php
declare(strict_types=1);

/**
 * KW3c — Budget für Live-Web: max. N Treffer, Domain-Whitelist/Blacklist, Timeout-Klammer.
 *
 * Default: nur Preferierte Domains (Plan §1 Haftung) · Blacklist immer · Timeout 1–30 s.
 */
final class KichelWebSearchBudget
{
    public const TIMEOUT_MIN = 1;
    public const TIMEOUT_MAX = 30;
    public const DEFAULT_MAX_FACTS = 5;
    public const DEFAULT_SLOT_RESERVE = 2;

    /** @var array<string, mixed>|null nur Selftests */
    private static ?array $testConfigOverride = null;

    /**
     * @param array<string, mixed>|null $cfg
     */
    public static function setTestConfigOverride(?array $cfg): void
    {
        self::$testConfigOverride = $cfg;
    }

    /**
     * @return list<string>
     */
    public static function preferredDomains(): array
    {
        return KichelWebSearch::PREFERRED_DOMAINS;
    }

    /** Nur Preferierte / Whitelist — Default an (Blog/SEO raus). */
    public static function preferOnly(): bool
    {
        $cfg = self::config();
        if (!array_key_exists('web_search_prefer_only', $cfg)) {
            return true;
        }

        return (bool) $cfg['web_search_prefer_only'];
    }

    /**
     * Explizite Whitelist (Host-Suffixe). Leer → Preferierte, wenn prefer_only; sonst alle (minus Blacklist).
     *
     * @return list<string>
     */
    public static function whitelist(): array
    {
        $cfg = self::config();

        return self::normalizeDomainList($cfg['web_search_domain_whitelist'] ?? null);
    }

    /**
     * Blacklist — immer verworfen.
     *
     * @return list<string>
     */
    public static function blacklist(): array
    {
        $cfg = self::config();

        return self::normalizeDomainList($cfg['web_search_domain_blacklist'] ?? null);
    }

    /**
     * Effektive Allow-Liste. Leer = alle Hosts erlaubt (nur Blacklist greift).
     *
     * @return list<string>
     */
    public static function allowedDomains(): array
    {
        $explicit = self::whitelist();
        if ($explicit !== []) {
            return $explicit;
        }
        if (self::preferOnly()) {
            return self::preferredDomains();
        }

        return [];
    }

    public static function maxFacts(): int
    {
        $cfg = self::config();
        $n = (int) ($cfg['web_search_max_facts'] ?? self::DEFAULT_MAX_FACTS);

        return $n > 0 ? $n : self::DEFAULT_MAX_FACTS;
    }

    public static function slotReserve(): int
    {
        $cfg = self::config();
        $n = (int) ($cfg['web_search_slot_reserve'] ?? self::DEFAULT_SLOT_RESERVE);
        if ($n < 0) {
            return 0;
        }
        $max = self::maxFacts();

        return min($n, max(0, $max - 1));
    }

    /** Timeout in Sekunden, geklemmt auf 1–30. */
    public static function timeoutSeconds(): int
    {
        $cfg = self::config();
        $n = (int) ($cfg['web_search_timeout_seconds'] ?? KichelWebSearch::DEFAULT_TIMEOUT_SECONDS);
        if ($n < self::TIMEOUT_MIN) {
            return self::TIMEOUT_MIN;
        }
        if ($n > self::TIMEOUT_MAX) {
            return self::TIMEOUT_MAX;
        }

        return $n;
    }

    public static function allowsHost(string $hostOrUrl): bool
    {
        $host = self::hostFrom($hostOrUrl);
        if ($host === '') {
            return false;
        }

        foreach (self::blacklist() as $suffix) {
            if (self::hostMatchesSuffix($host, $suffix)) {
                return false;
            }
        }

        $allowed = self::allowedDomains();
        if ($allowed === []) {
            return true;
        }

        foreach ($allowed as $suffix) {
            if (self::hostMatchesSuffix($host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{title?: string, url?: string, content?: string, engine?: string}> $results
     * @return list<array{title: string, url: string, content: string, engine: string}>
     */
    public static function filterResults(array $results): array
    {
        $out = [];
        foreach ($results as $row) {
            if (!is_array($row)) {
                continue;
            }
            $url = trim((string) ($row['url'] ?? ''));
            if ($url === '' || !self::allowsHost($url)) {
                continue;
            }
            $out[] = [
                'title' => trim((string) ($row['title'] ?? '')),
                'url' => $url,
                'content' => trim((string) ($row['content'] ?? '')),
                'engine' => trim((string) ($row['engine'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $facts
     * @return list<array<string, mixed>>
     */
    public static function filterFacts(array $facts): array
    {
        $out = [];
        foreach (KichelRagFact::normalizeList($facts) as $fact) {
            if (($fact['type'] ?? '') !== KichelRagFact::TYPE_WEB) {
                $out[] = $fact;
                continue;
            }
            $href = trim((string) ($fact['href'] ?? ''));
            if ($href === '' || !self::allowsHost($href)) {
                continue;
            }
            $out[] = $fact;
        }

        return $out;
    }

    /**
     * @param mixed $value
     * @return list<string>
     */
    private static function normalizeDomainList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        $seen = [];
        foreach ($value as $item) {
            if (!is_string($item) && !is_int($item)) {
                continue;
            }
            $host = self::hostFrom((string) $item);
            if ($host === '' || isset($seen[$host])) {
                continue;
            }
            $seen[$host] = true;
            $out[] = $host;
        }

        return $out;
    }

    private static function hostMatchesSuffix(string $host, string $suffix): bool
    {
        $suffix = strtolower(trim($suffix));
        if ($suffix === '') {
            return false;
        }

        return $host === $suffix || str_ends_with($host, '.' . $suffix);
    }

    private static function hostFrom(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (str_contains($value, '://')) {
            $host = parse_url($value, PHP_URL_HOST);
            $value = is_string($host) ? $host : '';
        }
        $value = strtolower($value);
        if (str_starts_with($value, 'www.')) {
            $value = substr($value, 4);
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    private static function config(): array
    {
        if (self::$testConfigOverride !== null) {
            return self::$testConfigOverride;
        }
        if (!function_exists('dg_instance_path')) {
            return [];
        }
        $file = dg_instance_path('config/kichel.local.php');
        if (!is_readable($file)) {
            return [];
        }
        $cfg = require $file;

        return is_array($cfg) ? $cfg : [];
    }
}
