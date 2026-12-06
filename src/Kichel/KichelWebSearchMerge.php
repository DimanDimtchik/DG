<?php
declare(strict_types=1);

/**
 * KW3b — Web-Fakten hinter Statute/CRM mergen (Ranking + Quellen).
 * KW3c — Domain-Filter + Slot-Reserve aus {@see KichelWebSearchBudget}.
 * KW6 — optional HTML→Text für Top-1–2 Whitelist-URLs ({@see KichelWebFetch}).
 *
 * Offline zuerst; Web danach nach domain_score. Budget reserviert Platz für Web.
 */
final class KichelWebSearchMerge
{
    /** Fallback, wenn Budget-Klasse fehlt (Tests/Alt). */
    public const WEB_SLOT_RESERVE = 2;

    /**
     * Offline-Fakten (ohne Web) vorne behalten; Web hinten nach domain_score.
     *
     * @param list<array<string, mixed>> $offlineFacts
     * @param list<array<string, mixed>> $webFacts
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
    public static function mergeFacts(array $offlineFacts, array $webFacts, ?int $maxFacts = null): array
    {
        $max = $maxFacts ?? KichelRetriever::maxFacts();
        if ($max < 1) {
            $max = KichelRetriever::DEFAULT_MAX_FACTS;
        }

        $offline = [];
        $seen = [];
        foreach (KichelRagFact::normalizeList($offlineFacts) as $fact) {
            if (($fact['type'] ?? '') === KichelRagFact::TYPE_WEB) {
                continue;
            }
            $key = self::dedupeKey($fact);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $offline[] = $fact;
        }

        $web = [];
        foreach (KichelWebSearchBudget::filterFacts(KichelRagFact::normalizeList($webFacts)) as $fact) {
            if (($fact['type'] ?? '') !== KichelRagFact::TYPE_WEB) {
                continue;
            }
            $key = self::dedupeKey($fact);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $web[] = $fact;
        }

        usort($web, static function (array $a, array $b): int {
            $sa = self::domainScoreOf($a);
            $sb = self::domainScoreOf($b);
            if ($sa !== $sb) {
                return $sb <=> $sa;
            }

            return strcmp((string) ($a['source_ref'] ?? ''), (string) ($b['source_ref'] ?? ''));
        });

        $slotReserve = KichelWebSearchBudget::slotReserve();
        $reserve = $web === [] ? 0 : min($slotReserve, count($web), max(0, $max - 1));
        $offlineCap = $max - $reserve;
        $keptOffline = array_slice($offline, 0, $offlineCap);
        $remaining = $max - count($keptOffline);
        $keptWeb = $remaining > 0 ? array_slice($web, 0, $remaining) : [];

        return KichelRetriever::applyBudget(array_merge($keptOffline, $keptWeb));
    }

    /**
     * Web-Fakten → Kandidaten für Action-Links / wrapCandidates.
     *
     * @param list<array<string, mixed>> $webFacts
     * @return list<array{kind: string, score: int, title: string, body: string, href: string, action_label: string, dedupe: string}>
     */
    public static function candidatesFromWebFacts(array $webFacts): array
    {
        $out = [];
        foreach (KichelRagFact::normalizeList($webFacts) as $fact) {
            if (($fact['type'] ?? '') !== KichelRagFact::TYPE_WEB) {
                continue;
            }
            $href = trim((string) ($fact['href'] ?? ''));
            $title = trim((string) ($fact['title'] ?? ''));
            $body = trim((string) ($fact['body'] ?? ''));
            if ($href === '' && $title === '' && $body === '') {
                continue;
            }
            $score = (int) max(5, min(20, (int) round(self::domainScoreOf($fact) * 20)));
            $out[] = [
                'kind' => KichelRagFact::TYPE_WEB,
                'score' => $score,
                'title' => $title !== '' ? $title : 'Web-Quelle',
                'body' => $body,
                'href' => $href,
                'action_label' => 'Quelle öffnen',
                'dedupe' => trim((string) ($fact['source_ref'] ?? '')) !== ''
                    ? (string) $fact['source_ref']
                    : 'web:' . substr(hash('sha256', $href . '|' . $title), 0, 16),
            ];
        }

        return $out;
    }

    /**
     * Pack nach Trigger: bei needed Live-Suche (soft-fail) oder injizierte Web-Fakten mergen.
     *
     * @param array<string, mixed> $pack Retriever-Pack inkl. web_search
     * @param list<array<string, mixed>>|null $webFactsOverride null = Live `KichelWebSearch::search`
     * @return array<string, mixed>
     */
    public static function applyToPack(array $pack, ?array $webFactsOverride = null): array
    {
        $decision = is_array($pack['web_search'] ?? null) ? $pack['web_search'] : [];
        if ($decision === []) {
            return $pack;
        }

        $needed = (bool) ($decision['needed'] ?? false);
        $pack['web_search']['fetched'] = 0;
        $pack['web_search']['merged'] = 0;

        if (!$needed && $webFactsOverride === null) {
            return $pack;
        }

        // Override nur für Selftests; Live nur wenn needed.
        if ($webFactsOverride !== null) {
            $webFacts = KichelWebSearchBudget::filterFacts(KichelRagFact::normalizeList($webFactsOverride));
        } elseif ($needed) {
            $webFacts = KichelWebSearch::search((string) ($pack['query'] ?? ''));
        } else {
            return $pack;
        }

        // KW6 — Whitelist-HTML→Text (opt-in; Soft-Fail behält Snippet)
        $webFacts = KichelWebFetch::enrichFacts($webFacts);

        $pack['web_search']['fetched'] = count($webFacts);
        $pack['web_search']['prefer_only'] = KichelWebSearchBudget::preferOnly();
        $pack['web_search']['max_facts'] = KichelWebSearchBudget::maxFacts();
        $pack['web_search']['fetch_enabled'] = KichelWebFetch::isEnabled();
        $pack['web_search']['fetch_max_urls'] = KichelWebFetch::maxUrls();
        $htmlBodies = 0;
        foreach ($webFacts as $wf) {
            $nums = is_array($wf['numbers'] ?? null) ? $wf['numbers'] : [];
            if ((int) ($nums['body_source'] ?? 0) === 1) {
                $htmlBodies++;
            }
        }
        $pack['web_search']['fetch_enriched'] = $htmlBodies;
        if ($webFacts === []) {
            return $pack;
        }

        $offlineFacts = is_array($pack['facts'] ?? null) ? $pack['facts'] : [];
        $merged = self::mergeFacts($offlineFacts, $webFacts);
        $webInMerged = [];
        foreach ($merged as $fact) {
            if (($fact['type'] ?? '') === KichelRagFact::TYPE_WEB) {
                $webInMerged[] = $fact;
            }
        }
        $pack['facts'] = $merged;
        $pack['web_search']['merged'] = count($webInMerged);

        $webCandidates = self::candidatesFromWebFacts($webInMerged);
        $existing = is_array($pack['candidates'] ?? null) ? $pack['candidates'] : [];
        $pack['candidates'] = array_merge($existing, $webCandidates);

        if (($pack['path'] ?? '') === 'empty' && $merged !== []) {
            $pack['path'] = 'candidates';
            if (($pack['rank_meta']['reason'] ?? '') === 'none'
                || ($pack['rank_meta']['reason'] ?? '') === 'below_min_score'
                || ($pack['rank_meta']['kept'] ?? 0) === 0
            ) {
                $pack['rank_meta'] = array_merge(
                    is_array($pack['rank_meta'] ?? null) ? $pack['rank_meta'] : [],
                    [
                        'reason' => 'web_fallback',
                        'kept' => count($pack['candidates']),
                        'top_score' => $webCandidates !== [] ? (int) ($webCandidates[0]['score'] ?? 0) : 0,
                    ]
                );
            }
        }

        return $pack;
    }

    /**
     * @param array<string, mixed> $fact
     */
    private static function dedupeKey(array $fact): string
    {
        $href = trim((string) ($fact['href'] ?? ''));
        if ($href !== '') {
            return 'href:' . mb_strtolower($href, 'UTF-8');
        }
        $ref = trim((string) ($fact['source_ref'] ?? ''));
        if ($ref !== '') {
            return 'ref:' . mb_strtolower($ref, 'UTF-8');
        }
        $title = trim((string) ($fact['title'] ?? ''));

        return $title !== '' ? 'title:' . mb_strtolower($title, 'UTF-8') : '';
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
}
