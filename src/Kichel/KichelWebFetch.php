<?php
declare(strict_types=1);

/**
 * KW6 — Whitelist-Fetch: HTML→Text für Top-1–2 Web-URLs.
 *
 * Nur Prefer-/Whitelist-Hosts ({@see KichelWebSearchBudget::allowsHost}).
 * Default aus (`web_fetch_enabled`). Soft-Fail: Fetch-Fehler → Snippet bleibt.
 */
final class KichelWebFetch
{
    public const DEFAULT_MAX_URLS = 2;
    public const MAX_URLS_CAP = 2;
    public const DEFAULT_MAX_CHARS = 4000;
    public const DEFAULT_TIMEOUT_SECONDS = 8;
    public const RAW_HTML_MAX_BYTES = 524288; // 512 KiB

    /** @var array<string, mixed>|null nur Selftests */
    private static ?array $testConfigOverride = null;

    /** @var array<string, string>|null URL → HTML (Selftests, kein Netz) */
    private static ?array $testHtmlByUrl = null;

    /**
     * @param array<string, mixed>|null $cfg
     */
    public static function setTestConfigOverride(?array $cfg): void
    {
        self::$testConfigOverride = $cfg;
    }

    /**
     * @param array<string, string>|null $map absolute URL → HTML
     */
    public static function setTestHtmlByUrl(?array $map): void
    {
        self::$testHtmlByUrl = $map;
    }

    public static function isEnabled(): bool
    {
        $cfg = self::config();

        return (bool) ($cfg['web_fetch_enabled'] ?? false);
    }

    /** 0–2; Default 2. */
    public static function maxUrls(): int
    {
        $cfg = self::config();
        $n = (int) ($cfg['web_fetch_max_urls'] ?? self::DEFAULT_MAX_URLS);
        if ($n < 0) {
            return 0;
        }

        return min($n, self::MAX_URLS_CAP);
    }

    public static function maxChars(): int
    {
        $cfg = self::config();
        $n = (int) ($cfg['web_fetch_max_chars'] ?? self::DEFAULT_MAX_CHARS);

        return $n > 0 ? $n : self::DEFAULT_MAX_CHARS;
    }

    public static function timeoutSeconds(): int
    {
        $cfg = self::config();
        if (array_key_exists('web_fetch_timeout_seconds', $cfg)) {
            $n = (int) $cfg['web_fetch_timeout_seconds'];
        } else {
            $n = KichelWebSearchBudget::timeoutSeconds();
        }
        if ($n < KichelWebSearchBudget::TIMEOUT_MIN) {
            return KichelWebSearchBudget::TIMEOUT_MIN;
        }
        if ($n > KichelWebSearchBudget::TIMEOUT_MAX) {
            return KichelWebSearchBudget::TIMEOUT_MAX;
        }

        return $n;
    }

    /**
     * HTML → lesbarer Fließtext (Scripts/Styles weg, Entities, Whitespace).
     */
    public static function htmlToText(string $html, ?int $maxChars = null): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        $limit = $maxChars ?? self::maxChars();
        if ($limit < 1) {
            $limit = self::DEFAULT_MAX_CHARS;
        }

        // BOM / null bytes
        $html = str_replace("\0", '', $html);
        if (str_starts_with($html, "\xEF\xBB\xBF")) {
            $html = substr($html, 3);
        }

        $chunk = self::extractMainHtml($html);
        $chunk = preg_replace('#<(script|style|noscript|template|svg|iframe)[^>]*>.*?</\1>#is', ' ', $chunk) ?? $chunk;
        $chunk = preg_replace('#<!--.*?-->#s', ' ', $chunk) ?? $chunk;
        $chunk = preg_replace('/<(br|BR)\s*\/?>/u', "\n", $chunk) ?? $chunk;
        $chunk = preg_replace('/<\/(p|div|h[1-6]|li|tr|section|article|header|footer|main|nav|td|th)\s*>/iu', "\n", $chunk) ?? $chunk;
        $chunk = preg_replace('/<(p|div|h[1-6]|li|tr|section|article|header|footer|main|nav|td|th)[^>]*>/iu', "\n", $chunk) ?? $chunk;

        $text = html_entity_decode(strip_tags($chunk), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\xc2\xa0", ' ', $text);
        $text = preg_replace("/[ \t]+/u", ' ', $text) ?? $text;
        $text = preg_replace("/\n[ \t]+/u", "\n", $text) ?? $text;
        $text = preg_replace("/[ \t]+\n/u", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text;
        $text = trim($text);

        if ($text === '') {
            return '';
        }

        if (mb_strlen($text, 'UTF-8') <= $limit) {
            return $text;
        }

        $cut = mb_substr($text, 0, $limit, 'UTF-8');
        $lastSpace = mb_strrpos($cut, ' ', 0, 'UTF-8');
        if ($lastSpace !== false && $lastSpace > (int) ($limit * 0.6)) {
            $cut = mb_substr($cut, 0, $lastSpace, 'UTF-8');
        }

        return rtrim($cut) . '…';
    }

    /**
     * Live-GET HTML. Soft-Fail → null. Nur http(s) + Whitelist-Host.
     */
    public static function fetchHtml(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return null;
        }
        if (!KichelWebSearchBudget::allowsHost($url)) {
            return null;
        }

        if (self::$testHtmlByUrl !== null) {
            if (!array_key_exists($url, self::$testHtmlByUrl)) {
                return null;
            }
            $html = self::$testHtmlByUrl[$url];

            return is_string($html) && $html !== '' ? $html : null;
        }

        if (!self::isEnabled()) {
            return null;
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "Accept: text/html,application/xhtml+xml;q=0.9,*/*;q=0.8\r\n"
                    . "User-Agent: DG-CRM-KichelWebFetch/1.0\r\n",
                'timeout' => self::timeoutSeconds(),
                'ignore_errors' => true,
                'follow_location' => 1,
                'max_redirects' => 3,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $raw = @file_get_contents($url, false, $ctx, 0, self::RAW_HTML_MAX_BYTES);
        if ($raw === false || $raw === '') {
            return null;
        }

        return $raw;
    }

    /**
     * Top-N Whitelist-Web-Fakten: Body mit Seiten-Text anreichern (Snippet bleibt Fallback).
     *
     * @param list<array<string, mixed>> $facts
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
    public static function enrichFacts(array $facts): array
    {
        $facts = KichelRagFact::normalizeList($facts);
        if ($facts === [] || !self::isEnabled()) {
            return $facts;
        }

        $max = self::maxUrls();
        if ($max < 1) {
            return $facts;
        }

        $webIndexes = [];
        foreach ($facts as $i => $fact) {
            if (($fact['type'] ?? '') !== KichelRagFact::TYPE_WEB) {
                continue;
            }
            $href = trim((string) ($fact['href'] ?? ''));
            if ($href === '' || !KichelWebSearchBudget::allowsHost($href)) {
                continue;
            }
            $webIndexes[] = [
                'i' => $i,
                'score' => self::domainScoreOf($fact),
                'href' => $href,
            ];
        }

        usort($webIndexes, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }

            return $a['i'] <=> $b['i'];
        });

        $fetched = 0;
        $stand = gmdate('Y-m-d H:i') . ' UTC';
        foreach ($webIndexes as $item) {
            if ($fetched >= $max) {
                break;
            }
            $i = (int) $item['i'];
            $href = (string) $item['href'];
            $html = self::fetchHtml($href);
            if ($html === null) {
                continue;
            }
            $plain = self::htmlToText($html);
            if ($plain === '') {
                continue;
            }

            $snippet = trim((string) ($facts[$i]['body'] ?? ''));
            // „Stand Abruf“-Zeile aus Snippet-Body nicht doppelt führen
            $snippetCore = self::stripStandLine($snippet);
            $body = $plain;
            if ($snippetCore !== '' && !str_contains($plain, mb_substr($snippetCore, 0, min(40, mb_strlen($snippetCore, 'UTF-8')), 'UTF-8'))) {
                $body = $plain . "\n\n(Such-Snippet: " . $snippetCore . ')';
            }
            $body .= "\n\nStand Abruf: " . $stand . '.';

            $numbers = is_array($facts[$i]['numbers'] ?? null) ? $facts[$i]['numbers'] : [];
            $numbers['domain_score'] = isset($numbers['domain_score'])
                ? (float) $numbers['domain_score']
                : self::domainScoreOf($facts[$i]);
            $numbers['fetched_chars'] = mb_strlen($plain, 'UTF-8');
            $numbers['body_source'] = 1; // 1 = html fetch (0/absent = snippet)

            $facts[$i] = KichelRagFact::make(
                KichelRagFact::TYPE_WEB,
                (string) $facts[$i]['title'],
                $body,
                (string) $facts[$i]['source_label'],
                (string) $facts[$i]['source_ref'],
                $href,
                (float) ($facts[$i]['confidence'] ?? 0.9),
                $numbers
            );
            $fetched++;
        }

        return $facts;
    }

    private static function extractMainHtml(string $html): string
    {
        foreach (['main', 'article', 'body'] as $tag) {
            if (preg_match('#<' . $tag . '\b[^>]*>(.*)</' . $tag . '>#is', $html, $m)) {
                $inner = trim((string) ($m[1] ?? ''));
                if ($inner !== '') {
                    return $inner;
                }
            }
        }

        return $html;
    }

    private static function stripStandLine(string $body): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $body) ?: [];
        $kept = [];
        foreach ($lines as $line) {
            $trim = trim($line);
            if ($trim === '') {
                continue;
            }
            if (str_starts_with($trim, 'Stand Abruf:')) {
                continue;
            }
            $kept[] = $trim;
        }

        return trim(implode(' ', $kept));
    }

    /**
     * @param array<string, mixed> $fact
     */
    private static function domainScoreOf(array $fact): float
    {
        $numbers = is_array($fact['numbers'] ?? null) ? $fact['numbers'] : [];
        if (isset($numbers['domain_score'])) {
            return (float) $numbers['domain_score'];
        }

        return (float) ($fact['confidence'] ?? 0.0);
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
