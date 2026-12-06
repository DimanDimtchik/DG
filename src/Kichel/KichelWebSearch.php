<?php
declare(strict_types=1);

/**
 * KW2 — SearXNG-Client für Kichel-Websuche.
 *
 * KW2a: Config + Offline-Fixtures.
 * KW2b: JSON→KichelRagFact (Titel, Snippet, URL, domain_score) + Live-GET soft-fail.
 * KW3a: Trigger → {@see KichelWebSearchTrigger}.
 * KW3b: Merge → {@see KichelWebSearchMerge}.
 * KW3c: Budget → {@see KichelWebSearchBudget} (max N, Whitelist/Blacklist, Timeout).
 * KW6: optional HTML→Text → {@see KichelWebFetch} (Top-1–2 Whitelist-URLs).
 *
 * CRM-URL (Dev): https://search.ganz-soft.de/<path-token> — Token nie in Git.
 */
final class KichelWebSearch
{
    public const DEFAULT_URL = 'http://127.0.0.1:8080';
    public const DEFAULT_TIMEOUT_SECONDS = 8;
    public const DEFAULT_MAX_FACTS = 5;

    public const DOMAIN_SCORE_PREFERRED = 0.9;
    public const DOMAIN_SCORE_OTHER = 0.35;

    /**
     * Preferierte Host-Suffixe (Plan §1) — domain_score / KW3c.
     *
     * @var list<string>
     */
    public const PREFERRED_DOMAINS = [
        'gesetze-im-internet.de',
        'rechtsprechung-im-internet.de',
        'bundesfinanzministerium.de',
        'bmas.de',
        'destatis.de',
        'zoll.de',
        'elster.de',
        'datev.de',
    ];

    public static function isEnabled(): bool
    {
        $cfg = self::config();

        return (bool) ($cfg['web_search_enabled'] ?? false);
    }

    public static function baseUrl(): string
    {
        $cfg = self::config();
        $url = trim((string) ($cfg['web_search_url'] ?? self::DEFAULT_URL));
        if ($url === '') {
            return self::DEFAULT_URL;
        }

        return rtrim($url, '/');
    }

    public static function timeoutSeconds(): int
    {
        return KichelWebSearchBudget::timeoutSeconds();
    }

    public static function maxFacts(): int
    {
        return KichelWebSearchBudget::maxFacts();
    }

    /**
     * Offline: SearXNG-JSON-Fixture laden (kein Netz).
     *
     * @return array<string, mixed>|null
     */
    public static function loadJsonFixture(string $absolutePath): ?array
    {
        if ($absolutePath === '' || !is_readable($absolutePath)) {
            return null;
        }

        $raw = file_get_contents($absolutePath);
        if ($raw === false || $raw === '') {
            return null;
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return null;
        }

        return $data;
    }

    /**
     * Rohe Trefferzeilen aus SearXNG-JSON (Titel/URL/Snippet).
     *
     * @param array<string, mixed> $payload
     * @return list<array{title: string, url: string, content: string, engine: string}>
     */
    public static function resultsFromJson(array $payload): array
    {
        $rows = $payload['results'] ?? null;
        if (!is_array($rows)) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? ''));
            $url = trim((string) ($row['url'] ?? ''));
            $content = trim((string) ($row['content'] ?? $row['snippet'] ?? ''));
            if ($title === '' && $url === '' && $content === '') {
                continue;
            }
            $out[] = [
                'title' => $title,
                'url' => $url,
                'content' => $content,
                'engine' => trim((string) ($row['engine'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * Domain-Score 0..1 — Preferierte Hosts hoch, Blog/SEO niedrig.
     */
    public static function domainScore(string $hostOrUrl): float
    {
        if (self::isPreferredHost($hostOrUrl)) {
            return self::DOMAIN_SCORE_PREFERRED;
        }

        $host = self::hostFromUrlOrHost($hostOrUrl);

        return $host !== '' ? self::DOMAIN_SCORE_OTHER : 0.0;
    }

    /**
     * Host-Suffix gegen PREFERRED_DOMAINS.
     */
    public static function isPreferredHost(string $hostOrUrl): bool
    {
        $host = self::hostFromUrlOrHost($hostOrUrl);
        if ($host === '') {
            return false;
        }

        foreach (self::PREFERRED_DOMAINS as $suffix) {
            $suffix = strtolower($suffix);
            if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * KW2b — SearXNG-JSON → KichelRagFact (Titel, Snippet, URL, domain_score).
     * Sortiert nach domain_score absteigend; ohne URL verworfen.
     *
     * @param array<string, mixed> $payload
     * @return list<array{
     *   type: string,
     *   title: string,
     *   body: string,
     *   source_label: string,
     *   source_ref: string,
     *   href: string|null,
     *   confidence: float,
     *   numbers: array<string, float|int>
     * }>
     */
    public static function factsFromJson(array $payload, ?int $maxFacts = null, ?string $retrievedAt = null): array
    {
        return self::factsFromResults(self::resultsFromJson($payload), $maxFacts, $retrievedAt);
    }

    /**
     * @param list<array{title: string, url: string, content: string, engine?: string}> $results
     * @return list<array{
     *   type: string,
     *   title: string,
     *   body: string,
     *   source_label: string,
     *   source_ref: string,
     *   href: string|null,
     *   confidence: float,
     *   numbers: array<string, float|int>
     * }>
     */
    public static function factsFromResults(array $results, ?int $maxFacts = null, ?string $retrievedAt = null): array
    {
        $limit = $maxFacts ?? self::maxFacts();
        if ($limit < 1) {
            $limit = self::DEFAULT_MAX_FACTS;
        }

        $stand = $retrievedAt !== null ? trim($retrievedAt) : '';
        $scored = [];
        $i = 0;
        foreach ($results as $row) {
            $url = trim((string) ($row['url'] ?? ''));
            if ($url === '' || !preg_match('#^https?://#i', $url)) {
                $i++;
                continue;
            }
            $title = trim((string) ($row['title'] ?? ''));
            $snippet = trim((string) ($row['content'] ?? ''));
            if ($title === '' && $snippet === '') {
                $i++;
                continue;
            }
            $host = self::hostFromUrlOrHost($url);
            $score = self::domainScore($url);
            $scored[] = [
                'ord' => $i,
                'score' => $score,
                'title' => $title !== '' ? $title : ($host !== '' ? $host : 'Web-Treffer'),
                'snippet' => $snippet,
                'url' => $url,
                'host' => $host,
            ];
            $i++;
        }

        usort($scored, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }

            return $a['ord'] <=> $b['ord'];
        });

        // KW3c — Domain-Budget vor Cap (Whitelist/prefer_only + Blacklist)
        $scored = array_values(array_filter(
            $scored,
            static fn (array $item): bool => KichelWebSearchBudget::allowsHost((string) ($item['url'] ?? ''))
        ));

        $out = [];
        foreach ($scored as $item) {
            if (count($out) >= $limit) {
                break;
            }
            $body = (string) $item['snippet'];
            if ($stand !== '') {
                $body = ($body !== '' ? $body . "\n\n" : '') . 'Stand Abruf: ' . $stand . '.';
            }
            $labelHost = (string) $item['host'];
            $sourceLabel = $labelHost !== '' ? 'Web (' . $labelHost . ')' : 'Web';
            $sourceRef = 'web:' . substr(hash('sha256', (string) $item['url']), 0, 16);
            $out[] = KichelRagFact::make(
                KichelRagFact::TYPE_WEB,
                (string) $item['title'],
                $body,
                $sourceLabel,
                $sourceRef,
                (string) $item['url'],
                (float) $item['score'],
                ['domain_score' => (float) $item['score']]
            );
        }

        return $out;
    }

    /**
     * Live-Suche → RagFacts. Soft-Fail: aus / Fehler → [].
     *
     * @return list<array{
     *   type: string,
     *   title: string,
     *   body: string,
     *   source_label: string,
     *   source_ref: string,
     *   href: string|null,
     *   confidence: float,
     *   numbers: array<string, float|int>
     * }>
     */
    public static function search(string $query, ?int $maxFacts = null): array
    {
        $payload = self::fetchJson($query);
        if ($payload === null) {
            return [];
        }

        return self::factsFromJson($payload, $maxFacts, gmdate('Y-m-d H:i') . ' UTC');
    }

    /**
     * Live-GET SearXNG `format=json`. null wenn aus/Fehler (kein Exception).
     *
     * @return array<string, mixed>|null
     */
    public static function fetchJson(string $query): ?array
    {
        if (!self::isEnabled()) {
            return null;
        }

        $q = trim($query);
        if ($q === '') {
            return null;
        }

        $url = self::baseUrl() . '/search?q=' . rawurlencode($q) . '&format=json';
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "Accept: application/json\r\n",
                'timeout' => self::timeoutSeconds(),
                'ignore_errors' => true,
            ],
        ]);

        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false || $raw === '') {
            return null;
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return null;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private static function config(): array
    {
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

    private static function hostFromUrlOrHost(string $value): string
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
}
