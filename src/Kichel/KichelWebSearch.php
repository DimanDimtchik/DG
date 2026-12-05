<?php
declare(strict_types=1);

/**
 * KW2a — Config + Offline-Fixtures für SearXNG-Websuche (kein Live-HTTP hier).
 *
 * Live-GET + JSON→KichelRagFact: KW2b. Retriever-Hook: KW3.
 * CRM-URL (Dev): https://search.ganz-soft.de/<path-token> — Token nie in Git.
 */
final class KichelWebSearch
{
    public const DEFAULT_URL = 'http://127.0.0.1:8080';
    public const DEFAULT_TIMEOUT_SECONDS = 8;

    /**
     * Preferierte Host-Suffixe (Plan §1) — Ranking/domain_score ab KW2b/KW3c.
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
        $cfg = self::config();
        $n = (int) ($cfg['web_search_timeout_seconds'] ?? self::DEFAULT_TIMEOUT_SECONDS);

        return $n > 0 ? $n : self::DEFAULT_TIMEOUT_SECONDS;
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
     * Rohe Trefferzeilen aus SearXNG-JSON (Titel/URL/Snippet) — ohne RagFact (KW2b).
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
     * Host-Suffix gegen PREFERRED_DOMAINS (Vorbereitung domain_score / KW2b).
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
