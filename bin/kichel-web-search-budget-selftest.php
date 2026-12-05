<?php
declare(strict_types=1);

/**
 * KW3c — Budget: max N, Whitelist/Blacklist, Timeout-Klammer.
 * Usage: php bin/kichel-web-search-budget-selftest.php
 */
require_once dirname(__DIR__) . '/bootstrap.php';

$failed = 0;
$fixDir = DG_ROOT . '/tests/fixtures/kichel';

function kw3c_assert(bool $ok, string $label, mixed $detail = null): void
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

KichelWebSearchBudget::setTestConfigOverride(null);

// Defaults
kw3c_assert(KichelWebSearchBudget::preferOnly() === true, 'default prefer_only=true');
kw3c_assert(KichelWebSearchBudget::maxFacts() === KichelWebSearchBudget::DEFAULT_MAX_FACTS, 'default maxFacts');
kw3c_assert(KichelWebSearchBudget::slotReserve() === KichelWebSearchBudget::DEFAULT_SLOT_RESERVE, 'default slotReserve');
kw3c_assert(KichelWebSearchBudget::timeoutSeconds() === 8, 'default timeout 8');
kw3c_assert(KichelWebSearchBudget::blacklist() === [], 'default blacklist empty');
kw3c_assert(
    KichelWebSearchBudget::allowedDomains() === KichelWebSearch::PREFERRED_DOMAINS,
    'default allowed = preferred'
);

kw3c_assert(KichelWebSearchBudget::allowsHost('https://www.bmas.de/x'), 'allows bmas');
kw3c_assert(!KichelWebSearchBudget::allowsHost('https://beispiel-steuerblog.example/x'), 'blocks blog by prefer_only');
kw3c_assert(!KichelWebSearchBudget::allowsHost(''), 'empty host denied');

// Timeout clamp
KichelWebSearchBudget::setTestConfigOverride(['web_search_timeout_seconds' => 0]);
kw3c_assert(KichelWebSearchBudget::timeoutSeconds() === KichelWebSearchBudget::TIMEOUT_MIN, 'timeout clamp min');
KichelWebSearchBudget::setTestConfigOverride(['web_search_timeout_seconds' => 99]);
kw3c_assert(KichelWebSearchBudget::timeoutSeconds() === KichelWebSearchBudget::TIMEOUT_MAX, 'timeout clamp max');
KichelWebSearchBudget::setTestConfigOverride(['web_search_timeout_seconds' => 12]);
kw3c_assert(KichelWebSearch::timeoutSeconds() === 12, 'WebSearch timeout delegates to Budget');

// max facts + slot reserve
KichelWebSearchBudget::setTestConfigOverride([
    'web_search_max_facts' => 3,
    'web_search_slot_reserve' => 10,
]);
kw3c_assert(KichelWebSearchBudget::maxFacts() === 3, 'maxFacts override');
kw3c_assert(KichelWebSearchBudget::slotReserve() === 2, 'slotReserve capped at max-1', KichelWebSearchBudget::slotReserve());

// Blacklist always wins
KichelWebSearchBudget::setTestConfigOverride([
    'web_search_prefer_only' => false,
    'web_search_domain_blacklist' => ['bmas.de', 'beispiel-steuerblog.example'],
]);
kw3c_assert(!KichelWebSearchBudget::allowsHost('https://www.bmas.de/DE'), 'blacklist blocks preferred');
kw3c_assert(KichelWebSearchBudget::allowsHost('https://www.elster.de/x'), 'non-blacklisted ok when prefer_only=false');

// Explicit whitelist
KichelWebSearchBudget::setTestConfigOverride([
    'web_search_prefer_only' => true,
    'web_search_domain_whitelist' => ['elster.de'],
]);
kw3c_assert(KichelWebSearchBudget::allowsHost('https://www.elster.de/help'), 'whitelist allows elster');
kw3c_assert(!KichelWebSearchBudget::allowsHost('https://www.bmas.de/x'), 'whitelist excludes other preferred');

// filterResults / factsFromJson under prefer_only
KichelWebSearchBudget::setTestConfigOverride(null);
$mixed = KichelWebSearch::loadJsonFixture($fixDir . '/searxng-mixed-domains.json');
kw3c_assert($mixed !== null, 'load mixed');
$rows = $mixed !== null ? KichelWebSearch::resultsFromJson($mixed) : [];
$filteredRows = KichelWebSearchBudget::filterResults($rows);
kw3c_assert(count($rows) === 4 && count($filteredRows) === 3, 'filterResults drops blog', [
    'raw' => count($rows),
    'filtered' => count($filteredRows),
]);

$facts = $mixed !== null ? KichelWebSearch::factsFromJson($mixed, 5) : [];
kw3c_assert(count($facts) === 3, 'factsFromJson applies prefer_only', count($facts));
foreach ($facts as $f) {
    kw3c_assert(KichelWebSearchBudget::allowsHost((string) ($f['href'] ?? '')), 'fact host allowed', $f['href'] ?? null);
}

// max N after filter
$capped = $mixed !== null ? KichelWebSearch::factsFromJson($mixed, 2) : [];
kw3c_assert(count($capped) === 2, 'max N after domain filter', count($capped));

// Merge respects blacklist on override inject
KichelWebSearchBudget::setTestConfigOverride([
    'web_search_prefer_only' => false,
    'web_search_domain_blacklist' => ['beispiel-steuerblog.example'],
]);
$allScored = $mixed !== null ? (static function () use ($mixed): array {
    // Temporarily allow all to build facts, then merge filters blacklist
    KichelWebSearchBudget::setTestConfigOverride(['web_search_prefer_only' => false]);
    $facts = KichelWebSearch::factsFromJson($mixed, 10);
    KichelWebSearchBudget::setTestConfigOverride([
        'web_search_prefer_only' => false,
        'web_search_domain_blacklist' => ['beispiel-steuerblog.example'],
    ]);

    return $facts;
})() : [];
$merged = KichelWebSearchMerge::mergeFacts([], $allScored, 5);
foreach ($merged as $f) {
    kw3c_assert(
        !str_contains((string) ($f['href'] ?? ''), 'beispiel-steuerblog'),
        'merge drops blacklisted blog',
        $f['href'] ?? null
    );
}

// Example config keys
$example = require DG_ROOT . '/config/kichel.local.php.example';
foreach ([
    'web_search_max_facts',
    'web_search_slot_reserve',
    'web_search_prefer_only',
    'web_search_domain_blacklist',
] as $key) {
    kw3c_assert(array_key_exists($key, $example), 'example has ' . $key);
}
kw3c_assert($example['web_search_prefer_only'] === true, 'example prefer_only true');
kw3c_assert((int) $example['web_search_max_facts'] === 5, 'example max_facts 5');

KichelWebSearchBudget::setTestConfigOverride(null);
kw3c_assert(
    !str_contains((string) file_get_contents(DG_ROOT . '/src/Kichel/KichelWebSearchBudget.php'), 'file_get_contents'),
    'budget has no HTTP'
);

echo $failed === 0 ? "ALL OK KW3c\n" : "FAILED {$failed}\n";
exit($failed === 0 ? 0 : 1);
