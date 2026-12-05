<?php
declare(strict_types=1);

/**
 * KW2b — SearXNG-JSON → KichelRagFact (Titel, Snippet, URL, domain_score), offline.
 * Usage: php bin/kichel-web-search-facts-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

$failed = 0;

function kw2b_assert(bool $ok, string $label, mixed $detail = null): void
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

// domain_score
kw2b_assert(
    abs(KichelWebSearch::domainScore('https://www.bmas.de/x') - KichelWebSearch::DOMAIN_SCORE_PREFERRED) < 0.001,
    'domainScore preferred bmas'
);
kw2b_assert(
    abs(KichelWebSearch::domainScore('https://beispiel-steuerblog.example/x') - KichelWebSearch::DOMAIN_SCORE_OTHER) < 0.001,
    'domainScore other blog'
);
kw2b_assert(KichelWebSearch::domainScore('') === 0.0, 'domainScore empty');

// empty fixture
$empty = KichelWebSearch::loadJsonFixture($fixDir . '/searxng-empty.json');
kw2b_assert($empty !== null, 'load empty fixture');
$emptyFacts = $empty !== null ? KichelWebSearch::factsFromJson($empty) : [];
kw2b_assert($emptyFacts === [], 'empty → no facts');

// BMAS fixture → all preferred, schema
$bmas = KichelWebSearch::loadJsonFixture($fixDir . '/searxng-bmas-mindestlohn.json');
kw2b_assert($bmas !== null, 'load bmas fixture');
$bmasFacts = $bmas !== null ? KichelWebSearch::factsFromJson($bmas, 5, '2026-12-05 12:00 UTC') : [];
kw2b_assert(count($bmasFacts) === 3, 'bmas fact count', count($bmasFacts));

$first = $bmasFacts[0] ?? null;
kw2b_assert(is_array($first), 'bmas first fact');
if (is_array($first)) {
    kw2b_assert(($first['type'] ?? '') === KichelRagFact::TYPE_WEB, 'type=web', $first['type'] ?? null);
    kw2b_assert(($first['title'] ?? '') !== '', 'title set');
    kw2b_assert(($first['body'] ?? '') !== '', 'body/snippet set');
    kw2b_assert(is_string($first['href'] ?? null) && str_starts_with((string) $first['href'], 'http'), 'href URL', $first['href'] ?? null);
    kw2b_assert(str_starts_with((string) ($first['source_label'] ?? ''), 'Web ('), 'source_label Web(host)', $first['source_label'] ?? null);
    kw2b_assert(str_starts_with((string) ($first['source_ref'] ?? ''), 'web:'), 'source_ref web:', $first['source_ref'] ?? null);
    $ds = (float) ($first['numbers']['domain_score'] ?? 0);
    kw2b_assert(
        abs($ds - KichelWebSearch::DOMAIN_SCORE_PREFERRED) < 0.001,
        'numbers.domain_score preferred',
        $ds
    );
    kw2b_assert(
        abs((float) ($first['confidence'] ?? 0) - $ds) < 0.001,
        'confidence mirrors domain_score'
    );
    kw2b_assert(str_contains((string) $first['body'], 'Stand Abruf:'), 'retrievedAt in body');
}

// mixed: KW3c default prefer_only → Blog raus; mit Override Ranking inkl. Blog
$mixed = KichelWebSearch::loadJsonFixture($fixDir . '/searxng-mixed-domains.json');
kw2b_assert($mixed !== null, 'load mixed fixture');
$mixedPreferred = $mixed !== null ? KichelWebSearch::factsFromJson($mixed) : [];
kw2b_assert(count($mixedPreferred) === 3, 'prefer_only drops blog', count($mixedPreferred));
foreach ($mixedPreferred as $fact) {
    kw2b_assert(
        !str_contains((string) ($fact['source_label'] ?? ''), 'beispiel-steuerblog'),
        'no blog in prefer_only facts',
        $fact['source_label'] ?? null
    );
}

KichelWebSearchBudget::setTestConfigOverride(['web_search_prefer_only' => false]);
$mixedFacts = $mixed !== null ? KichelWebSearch::factsFromJson($mixed) : [];
kw2b_assert(count($mixedFacts) === 4, 'mixed fact count with prefer_only=false', count($mixedFacts));

$scores = [];
foreach ($mixedFacts as $fact) {
    $scores[] = (float) ($fact['numbers']['domain_score'] ?? 0);
}
$sorted = $scores;
rsort($sorted, SORT_NUMERIC);
kw2b_assert($scores === $sorted, 'facts sorted by domain_score desc', $scores);

$last = $mixedFacts[count($mixedFacts) - 1] ?? null;
kw2b_assert(
    is_array($last)
    && abs((float) ($last['numbers']['domain_score'] ?? 0) - KichelWebSearch::DOMAIN_SCORE_OTHER) < 0.001
    && str_contains((string) ($last['source_label'] ?? ''), 'beispiel-steuerblog.example'),
    'blog ranked last when prefer_only=false',
    $last['source_label'] ?? null
);

// maxFacts budget (prefer_only off for ranking; cap still preferred first)
$capped = $mixed !== null ? KichelWebSearch::factsFromJson($mixed, 2) : [];
kw2b_assert(count($capped) === 2, 'maxFacts=2', count($capped));
foreach ($capped as $fact) {
    kw2b_assert(
        abs((float) ($fact['numbers']['domain_score'] ?? 0) - KichelWebSearch::DOMAIN_SCORE_PREFERRED) < 0.001,
        'capped keeps preferred only',
        $fact['source_label'] ?? null
    );
}
KichelWebSearchBudget::setTestConfigOverride(null);

// normalize / sources UI
$ui = KichelRagFact::sourcesForUi($bmasFacts);
kw2b_assert($ui !== [] && ($ui[0]['href'] ?? null) !== null, 'sourcesForUi keeps href', $ui[0] ?? null);

// search() soft-fail when disabled (default without local config)
kw2b_assert(KichelWebSearch::isEnabled() === false, 'web_search disabled by default');
kw2b_assert(KichelWebSearch::search('Mindestlohn') === [], 'search soft-fail when disabled');
kw2b_assert(KichelWebSearch::fetchJson('x') === null, 'fetchJson null when disabled');

// junk rows skipped
$junk = KichelWebSearch::factsFromJson([
    'results' => [
        ['title' => 'No URL', 'content' => 'x'],
        ['url' => 'not-a-url', 'title' => 'Bad', 'content' => 'y'],
        ['url' => 'https://www.elster.de/help', 'title' => 'ELSTER', 'content' => 'Hilfe'],
    ],
]);
kw2b_assert(count($junk) === 1 && ($junk[0]['href'] ?? '') === 'https://www.elster.de/help', 'skip invalid URLs', count($junk));

echo $failed === 0 ? "ALL OK\n" : "FAILED {$failed}\n";
exit($failed === 0 ? 0 : 1);
