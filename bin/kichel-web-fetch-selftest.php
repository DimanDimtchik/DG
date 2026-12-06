<?php
declare(strict_types=1);

/**
 * KW6 — Whitelist-Fetch HTML→Text (Top-1–2), offline.
 * Usage: php bin/kichel-web-fetch-selftest.php
 */
require_once dirname(__DIR__) . '/bootstrap.php';

$failed = 0;

function kw6_assert(bool $ok, string $label, mixed $detail = null): void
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

$fixDir = DG_ROOT . '/tests/fixtures/kichel';
$bmasUrl = 'https://www.bmas.de/DE/Arbeit/Arbeitsrecht/Mindestlohn/mindestlohn.html';
$giiUrl = 'https://www.gesetze-im-internet.de/milog/__1.html';
$blogUrl = 'https://beispiel-steuerblog.example/seo';

KichelWebFetch::setTestConfigOverride(null);
KichelWebFetch::setTestHtmlByUrl(null);
KichelWebSearchBudget::setTestConfigOverride(null);

// Defaults
kw6_assert(KichelWebFetch::isEnabled() === false, 'default web_fetch_enabled=false');
kw6_assert(KichelWebFetch::maxUrls() === KichelWebFetch::DEFAULT_MAX_URLS, 'default maxUrls=2');
kw6_assert(KichelWebFetch::maxChars() === KichelWebFetch::DEFAULT_MAX_CHARS, 'default maxChars');
kw6_assert(KichelWebFetch::timeoutSeconds() === 8, 'default timeout via budget 8');

// htmlToText
$bmasHtml = (string) file_get_contents($fixDir . '/web-fetch-bmas-mindestlohn.html');
$plain = KichelWebFetch::htmlToText($bmasHtml);
kw6_assert(
    str_contains($plain, '13,90') && str_contains($plain, 'Mindestlohn') && !str_contains($plain, 'tracking'),
    'htmlToText keeps content, strips script',
    mb_substr($plain, 0, 120)
);
kw6_assert(!str_contains($plain, '<'), 'htmlToText no tags');

$capped = KichelWebFetch::htmlToText($bmasHtml, 40);
kw6_assert(
    mb_strlen($capped, 'UTF-8') <= 41 && str_ends_with($capped, '…'),
    'htmlToText maxChars truncates',
    $capped
);

// Config clamps
KichelWebFetch::setTestConfigOverride([
    'web_fetch_enabled' => true,
    'web_fetch_max_urls' => 9,
    'web_fetch_max_chars' => 100,
    'web_fetch_timeout_seconds' => 0,
]);
kw6_assert(KichelWebFetch::isEnabled() === true, 'override enabled');
kw6_assert(KichelWebFetch::maxUrls() === 2, 'maxUrls capped at 2');
kw6_assert(KichelWebFetch::maxChars() === 100, 'maxChars override');
kw6_assert(KichelWebFetch::timeoutSeconds() === KichelWebSearchBudget::TIMEOUT_MIN, 'timeout clamp min');

KichelWebFetch::setTestConfigOverride([
    'web_fetch_enabled' => true,
    'web_fetch_max_urls' => 1,
    'web_fetch_timeout_seconds' => 99,
]);
kw6_assert(KichelWebFetch::maxUrls() === 1, 'maxUrls=1');
kw6_assert(KichelWebFetch::timeoutSeconds() === KichelWebSearchBudget::TIMEOUT_MAX, 'timeout clamp max');

// Whitelist gate on fetchHtml
KichelWebSearchBudget::setTestConfigOverride(['web_search_prefer_only' => true]);
KichelWebFetch::setTestConfigOverride(['web_fetch_enabled' => true]);
KichelWebFetch::setTestHtmlByUrl([
    $bmasUrl => $bmasHtml,
    $blogUrl => (string) file_get_contents($fixDir . '/web-fetch-blog-noise.html'),
]);
kw6_assert(KichelWebFetch::fetchHtml($bmasUrl) !== null, 'fetchHtml preferred host ok');
kw6_assert(KichelWebFetch::fetchHtml($blogUrl) === null, 'fetchHtml blog blocked by prefer_only');
kw6_assert(KichelWebFetch::fetchHtml('ftp://www.bmas.de/x') === null, 'fetchHtml rejects non-http');
kw6_assert(KichelWebFetch::fetchHtml('') === null, 'fetchHtml empty');

// enrichFacts: disabled → unchanged
KichelWebFetch::setTestConfigOverride(['web_fetch_enabled' => false]);
$bmasPayload = KichelWebSearch::loadJsonFixture($fixDir . '/searxng-bmas-mindestlohn.json');
$facts = $bmasPayload !== null ? KichelWebSearch::factsFromJson($bmasPayload, 5, '2026-12-05 12:00 UTC') : [];
$unchanged = KichelWebFetch::enrichFacts($facts);
kw6_assert(
    count($unchanged) === count($facts)
    && ($unchanged[0]['body'] ?? '') === ($facts[0]['body'] ?? ''),
    'enrichFacts no-op when disabled'
);

// enrichFacts: top-1 only
KichelWebFetch::setTestConfigOverride([
    'web_fetch_enabled' => true,
    'web_fetch_max_urls' => 1,
    'web_fetch_max_chars' => 4000,
]);
KichelWebFetch::setTestHtmlByUrl([
    $bmasUrl => $bmasHtml,
    $giiUrl => '<html><body><main><p>Gesetzlicher Mindestlohn. Anspruch auf Mindestlohn laut MiLoG.</p></main></body></html>',
]);
$enriched = KichelWebFetch::enrichFacts($facts);
$first = $enriched[0] ?? [];
$second = $enriched[1] ?? [];
kw6_assert(
    str_contains((string) ($first['body'] ?? ''), '13,90')
    && (int) (($first['numbers']['body_source'] ?? 0)) === 1,
    'top-1 fact enriched from HTML',
    mb_substr((string) ($first['body'] ?? ''), 0, 100)
);
kw6_assert(
    (int) (($second['numbers']['body_source'] ?? 0)) !== 1,
    'second fact not fetched when max_urls=1',
    $second['numbers'] ?? null
);

// enrichFacts: top-2
KichelWebFetch::setTestConfigOverride([
    'web_fetch_enabled' => true,
    'web_fetch_max_urls' => 2,
]);
$enriched2 = KichelWebFetch::enrichFacts($facts);
$htmlCount = 0;
foreach ($enriched2 as $f) {
    if ((int) (($f['numbers']['body_source'] ?? 0)) === 1) {
        $htmlCount++;
    }
}
kw6_assert($htmlCount === 2, 'top-2 facts enriched', $htmlCount);

// Soft-fail missing HTML → snippet remains
KichelWebFetch::setTestHtmlByUrl([]); // map set but empty → fetch null
$soft = KichelWebFetch::enrichFacts($facts);
kw6_assert(
    str_contains((string) ($soft[0]['body'] ?? ''), 'Mindestlohn')
    && (int) (($soft[0]['numbers']['body_source'] ?? 0)) !== 1,
    'soft-fail keeps snippet'
);

// Merge applyToPack wires fetch meta
KichelWebFetch::setTestConfigOverride([
    'web_fetch_enabled' => true,
    'web_fetch_max_urls' => 2,
]);
KichelWebFetch::setTestHtmlByUrl([$bmasUrl => $bmasHtml, $giiUrl => '<html><body><p>MiLoG Text</p></body></html>']);
KichelWebSearchBudget::setTestConfigOverride(['web_search_prefer_only' => true]);

$pack = [
    'query' => 'Mindestlohn 2026',
    'path' => 'empty',
    'facts' => [],
    'candidates' => [],
    'rank_meta' => ['reason' => 'none', 'kept' => 0],
    'web_search' => [
        'eligible' => true,
        'needed' => true,
        'reason' => 'offline_gap',
    ],
];
$applied = KichelWebSearchMerge::applyToPack($pack, $facts);
kw6_assert(($applied['web_search']['fetch_enabled'] ?? false) === true, 'pack fetch_enabled');
kw6_assert((int) ($applied['web_search']['fetch_max_urls'] ?? 0) === 2, 'pack fetch_max_urls');
kw6_assert((int) ($applied['web_search']['fetch_enriched'] ?? 0) >= 1, 'pack fetch_enriched', $applied['web_search'] ?? null);
$mergedBodies = '';
foreach ($applied['facts'] ?? [] as $mf) {
    if (($mf['type'] ?? '') === KichelRagFact::TYPE_WEB) {
        $mergedBodies .= (string) ($mf['body'] ?? '');
    }
}
kw6_assert(str_contains($mergedBodies, '13,90'), 'merged pack contains fetched text');

// Example keys
$example = require DG_ROOT . '/config/kichel.local.php.example';
foreach (['web_fetch_enabled', 'web_fetch_max_urls', 'web_fetch_max_chars'] as $key) {
    kw6_assert(array_key_exists($key, $example), 'example has ' . $key);
}
kw6_assert($example['web_fetch_enabled'] === false, 'example fetch default off');
kw6_assert((int) $example['web_fetch_max_urls'] === 2, 'example max_urls 2');

// No tenant / no Brave in Fetch class
$fetchSrc = (string) file_get_contents(DG_ROOT . '/src/Kichel/KichelWebFetch.php');
kw6_assert(!str_contains($fetchSrc, 'Brave') && !str_contains($fetchSrc, 'Tavily'), 'no Brave/Tavily');
kw6_assert(
    !str_contains($fetchSrc, 'iqstrom') && !str_contains($fetchSrc, 'kontur-cosmetics'),
    'no tenant hosts in Fetch'
);

// Merge still has no raw page HTTP (only Fetch)
kw6_assert(
    !str_contains((string) file_get_contents(DG_ROOT . '/src/Kichel/KichelWebSearchMerge.php'), 'file_get_contents'),
    'merge class has no HTTP'
);

KichelWebFetch::setTestConfigOverride(null);
KichelWebFetch::setTestHtmlByUrl(null);
KichelWebSearchBudget::setTestConfigOverride(null);

echo $failed === 0 ? "ALL OK KW6\n" : "FAILED {$failed}\n";
exit($failed === 0 ? 0 : 1);
