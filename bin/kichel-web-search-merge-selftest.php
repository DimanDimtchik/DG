<?php
declare(strict_types=1);

/**
 * KW3b — Web-Fakten hinter Statute/CRM mergen (Ranking + Quellen), offline.
 * Usage: php bin/kichel-web-search-merge-selftest.php
 */
require_once dirname(__DIR__) . '/bootstrap.php';

$failed = 0;
$adminRole = (string) App::config('roles.admin', 'administrator');
$user = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$fixDir = DG_ROOT . '/tests/fixtures/kichel';

function kw3b_assert(bool $ok, string $label, mixed $detail = null): void
{
    global $failed;
    if (!$ok) {
        $failed++;
    }
    $suffix = $detail !== null
        ? ' → ' . json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        : '';
    echo ($ok ? 'OK  ' : 'FAIL') . '  ' . $label . $suffix . "\n";
}

$statute = KichelRagFact::make(
    KichelRagFact::TYPE_STATUTE,
    '§ 1 MiLoG',
    'Anspruch auf Mindestlohn.',
    'GII MiLoG',
    'gii:milog:1',
    'https://www.gesetze-im-internet.de/milog/__1.html',
    0.95
);
$crm = KichelRagFact::make(
    KichelRagFact::TYPE_TOPIC,
    'USt-ID',
    'Unter Firmendaten eintragen.',
    'CRM-Hilfe',
    'topic:ust-id',
    '/app?page=einstellungen',
    0.8
);

$bmasPayload = KichelWebSearch::loadJsonFixture($fixDir . '/searxng-bmas-mindestlohn.json');
kw3b_assert($bmasPayload !== null, 'load bmas fixture');
$webFacts = $bmasPayload !== null ? KichelWebSearch::factsFromJson($bmasPayload, 5, '2026-12-05 12:00 UTC') : [];
kw3b_assert($webFacts !== [] && ($webFacts[0]['type'] ?? '') === KichelRagFact::TYPE_WEB, 'web facts from fixture', count($webFacts));

// Merge: offline vor Web
$merged = KichelWebSearchMerge::mergeFacts([$statute, $crm], $webFacts);
$types = array_map(static fn (array $f): string => (string) ($f['type'] ?? ''), $merged);
kw3b_assert(
    ($types[0] ?? '') === KichelRagFact::TYPE_STATUTE
    && ($types[1] ?? '') === KichelRagFact::TYPE_TOPIC
    && in_array(KichelRagFact::TYPE_WEB, $types, true),
    'offline before web',
    $types
);

// Reserve: viele Offline → trotzdem Web-Slots
$manyOffline = [];
for ($i = 0; $i < 8; $i++) {
    $manyOffline[] = KichelRagFact::make(
        KichelRagFact::TYPE_TOPIC,
        'Thema ' . $i,
        'Body ' . $i,
        'CRM-Hilfe',
        'topic:t' . $i,
        null,
        0.7
    );
}
$capped = KichelWebSearchMerge::mergeFacts($manyOffline, $webFacts, 5);
$webCount = 0;
foreach ($capped as $f) {
    if (($f['type'] ?? '') === KichelRagFact::TYPE_WEB) {
        $webCount++;
    }
}
kw3b_assert(
    count($capped) <= 5 && $webCount >= 1 && $webCount <= KichelWebSearchMerge::WEB_SLOT_RESERVE,
    'reserve web slots when offline full',
    ['n' => count($capped), 'web' => $webCount]
);

// Dedupe by href
$dupWeb = $webFacts;
$dupWeb[] = $webFacts[0];
$deduped = KichelWebSearchMerge::mergeFacts([], $dupWeb);
$hrefs = [];
foreach ($deduped as $f) {
    $h = (string) ($f['href'] ?? '');
    if ($h !== '') {
        $hrefs[$h] = ($hrefs[$h] ?? 0) + 1;
    }
}
$dup = false;
foreach ($hrefs as $c) {
    if ($c > 1) {
        $dup = true;
        break;
    }
}
kw3b_assert(!$dup, 'dedupe web by href', $hrefs);

// domain_score ordering among web (prefer_only aus, sonst fällt Blog weg)
KichelWebSearchBudget::setTestConfigOverride(['web_search_prefer_only' => false]);
$mixedPayload = KichelWebSearch::loadJsonFixture($fixDir . '/searxng-mixed-domains.json');
$mixedWeb = $mixedPayload !== null ? KichelWebSearch::factsFromJson($mixedPayload) : [];
$onlyWeb = KichelWebSearchMerge::mergeFacts([], $mixedWeb, 4);
kw3b_assert($onlyWeb !== [], 'mixed web merge');
if ($onlyWeb !== []) {
    $scores = [];
    foreach ($onlyWeb as $f) {
        $scores[] = (float) (($f['numbers']['domain_score'] ?? $f['confidence'] ?? 0));
    }
    $sorted = $scores;
    rsort($sorted);
    kw3b_assert($scores === $sorted, 'web sorted by domain_score desc', $scores);
}
KichelWebSearchBudget::setTestConfigOverride(null);

// candidatesFromWebFacts
$cands = KichelWebSearchMerge::candidatesFromWebFacts($webFacts);
kw3b_assert(
    $cands !== []
    && ($cands[0]['kind'] ?? '') === KichelRagFact::TYPE_WEB
    && ($cands[0]['href'] ?? '') !== ''
    && ($cands[0]['action_label'] ?? '') === 'Quelle öffnen',
    'candidates from web facts',
    $cands[0] ?? null
);

// applyToPack: needed=false → no merge without override
$packOff = [
    'path' => 'empty',
    'query' => 'Was sagt das BMF?',
    'intent' => KichelIntent::EXPLAIN,
    'facts' => [],
    'candidates' => [],
    'rank_meta' => ['top_score' => 0, 'kept' => 0, 'reason' => 'below_min_score'],
    'web_search' => [
        'eligible' => true,
        'needed' => false,
        'reason' => 'offline_gap',
        'enabled' => false,
    ],
];
$noMerge = KichelWebSearchMerge::applyToPack($packOff);
kw3b_assert(
    ($noMerge['facts'] ?? []) === []
    && (int) ($noMerge['web_search']['fetched'] ?? -1) === 0
    && (int) ($noMerge['web_search']['merged'] ?? -1) === 0,
    'needed=false without override → no fetch',
    $noMerge['web_search'] ?? null
);

// applyToPack with override (selftest inject) → path candidates + sources
$withWeb = KichelWebSearchMerge::applyToPack($packOff, $webFacts);
kw3b_assert(
    ($withWeb['path'] ?? '') === 'candidates'
    && ($withWeb['web_search']['merged'] ?? 0) >= 1
    && ($withWeb['facts'][0]['type'] ?? '') === KichelRagFact::TYPE_WEB
    && ($withWeb['candidates'][0]['kind'] ?? '') === KichelRagFact::TYPE_WEB,
    'override merge promotes empty→candidates',
    [
        'path' => $withWeb['path'] ?? null,
        'merged' => $withWeb['web_search']['merged'] ?? null,
        'types' => array_map(static fn (array $f): string => (string) ($f['type'] ?? ''), $withWeb['facts'] ?? []),
    ]
);

$sources = KichelRagFact::sourcesForUi($withWeb['facts'] ?? []);
kw3b_assert(
    $sources !== []
    && ($sources[0]['href'] ?? null) !== null
    && str_contains((string) ($sources[0]['label'] ?? ''), 'Web'),
    'sourcesForUi keeps web URL',
    $sources[0] ?? null
);

// Offline + web: statute remains first
$packStrong = [
    'path' => 'candidates',
    'query' => 'Mindestlohn aktuell 2026',
    'intent' => KichelIntent::EXPLAIN,
    'facts' => [$statute, $crm],
    'candidates' => [
        ['kind' => 'statute', 'score' => 16, 'title' => '§ 1 MiLoG', 'body' => 'x', 'href' => '', 'action_label' => '', 'dedupe' => 'gii:milog:1'],
    ],
    'rank_meta' => ['top_score' => 16, 'kept' => 1, 'reason' => 'ok'],
    'web_search' => [
        'eligible' => true,
        'needed' => true,
        'reason' => 'freshness',
        'enabled' => true,
    ],
];
$mixedPack = KichelWebSearchMerge::applyToPack($packStrong, $webFacts);
$mixedTypes = array_map(static fn (array $f): string => (string) ($f['type'] ?? ''), $mixedPack['facts'] ?? []);
kw3b_assert(
    ($mixedTypes[0] ?? '') === KichelRagFact::TYPE_STATUTE
    && in_array(KichelRagFact::TYPE_WEB, $mixedTypes, true)
    && count($mixedPack['candidates'] ?? []) >= 2,
    'freshness merge keeps statute first + appends web candidates',
    $mixedTypes
);

// Retriever: default config → needed false, no live HTTP side effects
$hit = KichelRetriever::retrieve($user, 'Was ist der aktuelle Beitragssatz 2026?');
kw3b_assert(isset($hit['web_search']), 'retriever still has web_search');
kw3b_assert(
    ($hit['web_search']['needed'] ?? true) === false
    && (int) ($hit['web_search']['fetched'] ?? -1) === 0,
    'default disabled → no fetch in retrieve',
    $hit['web_search'] ?? null
);

// Assistant answers web-only pack via wrapEmptyOrWeb / candidates
$ans = KichelAssistant::answer($user, 'asdf qwer zxcv');
kw3b_assert(isset($ans['web_search']), 'assistant keeps web_search meta');

// Simulate assistant with merged pack path
$fakeHitFacts = $withWeb['facts'];
$fakeCands = $withWeb['candidates'];
$wrapped = (static function () use ($user, $fakeHitFacts, $fakeCands): array {
    // Exercise public answer path indirectly: merge already tested; check compose fallback sources
    $out = [
        'presentation' => 'simple',
        'kind' => 'web',
        'answer' => KichelRagFact::fallbackAnswer($fakeHitFacts),
        'rag_facts' => $fakeHitFacts,
        'action_links' => [],
        'rag_used' => true,
    ];
    $out['sources'] = KichelRagFact::sourcesForUi($fakeHitFacts);

    return $out;
})();
kw3b_assert(
    ($wrapped['sources'][0]['href'] ?? '') !== ''
    && str_contains((string) ($wrapped['answer'] ?? ''), 'Mindestlohn'),
    'fallback answer + sources from web facts',
    ['href' => $wrapped['sources'][0]['href'] ?? null, 'answer' => mb_substr((string) ($wrapped['answer'] ?? ''), 0, 80)]
);

kw3b_assert(
    !str_contains((string) file_get_contents(DG_ROOT . '/src/Kichel/KichelWebSearchMerge.php'), 'file_get_contents'),
    'merge class has no HTTP'
);

echo $failed === 0 ? "ALL OK KW3b\n" : "FAILED {$failed}\n";
exit($failed === 0 ? 0 : 1);
