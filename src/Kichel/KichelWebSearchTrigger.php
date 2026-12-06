<?php
declare(strict_types=1);

/**
 * KW3a — Wann Live-Web-Suche fachlich sinnvoll ist (ohne HTTP / ohne Merge).
 *
 * Intent explain|general und (§5):
 * - Aktualitätsmarker, oder
 * - Rechts-/Arbeits-/Steuer-Keywords und Offline not_found / schwacher Score.
 *
 * Nicht: navigate, calculate, Money-/Legal-/Ledger-Pflichtpfade.
 * Config-Gate `web_search_enabled` steuert `needed` (eligible bleibt prüfbar).
 * Abruf/Merge: {@see KichelWebSearchMerge} (KW3b) · Budget-Fein: KW3c.
 */
final class KichelWebSearchTrigger
{
    /**
     * Rechts-/Arbeits-/Steuer-/SV-/GoBD-Stichworte (Teilstrings, kleingeschrieben).
     *
     * @var list<string>
     */
    public const TOPIC_NEEDLES = [
        'steuer', 'ust', 'umsatzsteuer', 'einkommensteuer', 'vorsteuer', 'estg', 'ustg',
        'gobd', 'ao ', ' abgabenordnung', 'hgb', 'bilanz', 'eür', 'eur ',
        'lohn', 'gehalt', 'mindestlohn', 'milog', 'milov', 'arbeitsrecht', 'arbeitnehmer',
        'arbeitgeber', 'kündigung', 'urlaub', 'sgb', 'sozialversicherung', 'beitragsgruppe',
        'krankenkasse', 'krankenversicherung', 'rentenversicherung', 'pflegeversicherung',
        'arbeitslosenversicherung', 'sv-melde', 'sv melde', 'elster', 'ustva', 'voranmeldung',
        'finanzamt', 'bmf', 'bmas', 'zoll', 'datev', 'belegpflicht', 'aufbewahrung',
        'kleinunternehmer', 'ist-versteuerung', 'soll-versteuerung', 'skonto',
        'rechtsprechung', 'urteil', 'bfh', 'bag', 'gesetz', 'verordnung', 'paragraph', '§',
    ];

    /**
     * Explizite Aktualität (§5.2) — reicht allein (mit Intent-Gate).
     *
     * @var list<string>
     */
    public const FRESHNESS_NEEDLES = [
        'aktuell', '2025', '2026', 'mindestlohn', 'bmf', 'beitragssatz', 'bemessungsgrenze',
        'bmas', 'destatis',
    ];

    /** Rank-Meta-Gründe, die als Offline-Leerfall zählen. */
    private const WEAK_REASONS = [
        'none',
        'below_min_score',
        'filtered_empty',
        'no_facts',
    ];

    /**
     * @param array{top_score?: int, kept?: int, rejected?: int, reason?: string} $rankMeta
     * @param bool|null $needsWeb KW8 — LLM-Flag (null = aus/Soft-Fail); nur additiv, blockiert nicht
     * @return array{
     *   eligible: bool,
     *   needed: bool,
     *   reason: string,
     *   topic_hit: bool,
     *   freshness_hit: bool,
     *   offline_weak: bool,
     *   enabled: bool,
     *   intent: string,
     *   path: string,
     *   needs_web: bool|null
     * }
     */
    public static function decide(
        string $query,
        string $intent,
        array $rankMeta = [],
        string $path = '',
        ?bool $needsWeb = null
    ): array {
        $query = trim($query);
        $intent = trim($intent);
        $path = trim($path);
        $enabled = KichelWebSearch::isEnabled();
        $topicHit = self::hasTopicKeywords($query);
        $freshnessHit = self::hasFreshnessMarkers($query);
        $offlineWeak = self::isOfflineWeak($rankMeta, $path);

        $base = [
            'eligible' => false,
            'needed' => false,
            'reason' => 'no_trigger',
            'topic_hit' => $topicHit,
            'freshness_hit' => $freshnessHit,
            'offline_weak' => $offlineWeak,
            'enabled' => $enabled,
            'intent' => $intent,
            'path' => $path,
            'needs_web' => $needsWeb,
        ];

        if ($query === '') {
            return array_merge($base, ['reason' => 'empty']);
        }

        if ($intent === KichelIntent::NAVIGATE) {
            return array_merge($base, ['reason' => 'navigate']);
        }

        if ($intent === KichelIntent::CALCULATE) {
            return array_merge($base, ['reason' => 'calculate']);
        }

        if ($intent !== KichelIntent::EXPLAIN && $intent !== KichelIntent::GENERAL) {
            return array_merge($base, ['reason' => 'intent']);
        }

        // Pflichtpfade: PHP liefert gesicherte Antwort — kein Web (auch nicht bei „aktuell“).
        if (in_array($path, ['legal', 'ledger', 'money'], true)) {
            return array_merge($base, ['reason' => 'special_path', 'offline_weak' => false]);
        }

        if ($freshnessHit) {
            return self::accept($base, 'freshness', $enabled);
        }

        if ($topicHit && $offlineWeak) {
            return self::accept($base, 'offline_gap', $enabled);
        }

        // KW8: LLM sagt Live-Web nötig — auch ohne Keyword/Lücke (additiv; false unterdrückt nichts).
        if ($needsWeb === true) {
            return self::accept($base, 'intent_needs_web', $enabled);
        }

        if ($topicHit && !$offlineWeak) {
            return array_merge($base, ['reason' => 'offline_strong']);
        }

        if ($offlineWeak && !$topicHit) {
            return array_merge($base, ['reason' => 'no_topic']);
        }

        return $base;
    }

    public static function hasTopicKeywords(string $query): bool
    {
        $normalized = self::normalize($query);
        if ($normalized === '') {
            return false;
        }

        // Wortgrenze für sehr kurze Treffer (ao, ust) vermeiden False-Positives in „Hausnummer“.
        if (preg_match('/\b(ust|ao|sv|hgb|estg|ustg|sgb\s*[0-9ivx]+)\b/u', $normalized) === 1) {
            return true;
        }

        foreach (self::TOPIC_NEEDLES as $needle) {
            $needle = trim($needle);
            if ($needle === '') {
                continue;
            }
            if (mb_strpos($normalized, $needle, 0, 'UTF-8') !== false) {
                return true;
            }
        }

        return false;
    }

    public static function hasFreshnessMarkers(string $query): bool
    {
        $normalized = self::normalize($query);
        if ($normalized === '') {
            return false;
        }

        foreach (self::FRESHNESS_NEEDLES as $needle) {
            if (mb_strpos($normalized, $needle, 0, 'UTF-8') !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{top_score?: int, kept?: int, rejected?: int, reason?: string} $rankMeta
     */
    public static function isOfflineWeak(array $rankMeta, string $path = ''): bool
    {
        $path = trim($path);
        if (in_array($path, ['legal', 'ledger', 'money', 'candidates'], true)) {
            if ($path !== 'candidates') {
                return false;
            }
            $kept = (int) ($rankMeta['kept'] ?? 0);
            $top = (int) ($rankMeta['top_score'] ?? 0);
            $reason = (string) ($rankMeta['reason'] ?? '');
            if ($kept > 0 && $top >= KichelRanker::MIN_ACCEPT_SCORE && $reason === 'ok') {
                return false;
            }
        }

        if ($path === 'empty' || $path === '') {
            $reason = (string) ($rankMeta['reason'] ?? 'none');
            $kept = (int) ($rankMeta['kept'] ?? 0);
            $top = (int) ($rankMeta['top_score'] ?? 0);
            if ($kept === 0) {
                return true;
            }
            if ($top < KichelRanker::MIN_ACCEPT_SCORE) {
                return true;
            }
            if (in_array($reason, self::WEAK_REASONS, true)) {
                return true;
            }

            return false;
        }

        $reason = (string) ($rankMeta['reason'] ?? '');
        $kept = (int) ($rankMeta['kept'] ?? 0);
        $top = (int) ($rankMeta['top_score'] ?? 0);

        if ($kept === 0) {
            return true;
        }
        if ($top < KichelRanker::MIN_ACCEPT_SCORE) {
            return true;
        }
        if (in_array($reason, self::WEAK_REASONS, true)) {
            return true;
        }

        return false;
    }

    /**
     * @param array{
     *   eligible: bool,
     *   needed: bool,
     *   reason: string,
     *   topic_hit: bool,
     *   freshness_hit: bool,
     *   offline_weak: bool,
     *   enabled: bool,
     *   intent: string,
     *   path: string,
     *   needs_web: bool|null
     * } $base
     * @return array{
     *   eligible: bool,
     *   needed: bool,
     *   reason: string,
     *   topic_hit: bool,
     *   freshness_hit: bool,
     *   offline_weak: bool,
     *   enabled: bool,
     *   intent: string,
     *   path: string,
     *   needs_web: bool|null
     * }
     */
    private static function accept(array $base, string $reason, bool $enabled): array
    {
        $base['eligible'] = true;
        $base['needed'] = $enabled;
        $base['reason'] = $reason;

        return $base;
    }

    private static function normalize(string $query): string
    {
        $normalized = mb_strtolower(trim($query), 'UTF-8');
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;

        return $normalized;
    }
}
