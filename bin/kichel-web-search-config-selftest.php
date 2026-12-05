<?php
declare(strict_types=1);

/**
 * KW2a — Config-Keys + Offline-Fixtures (kein SearXNG-Netz, kein Path-Token).
 * Usage: php bin/kichel-web-search-config-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

$failed = 0;

function kw2a_assert(bool $ok, string $label, mixed $detail = null): void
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

// --- Example-Config Keys ---
$examplePath = DG_ROOT . '/config/kichel.local.php.example';
kw2a_assert(is_readable($examplePath), 'example config readable');
$example = require $examplePath;
kw2a_assert(is_array($example), 'example returns array');
kw2a_assert(array_key_exists('web_search_enabled', $example), 'key web_search_enabled');
kw2a_assert(array_key_exists('web_search_url', $example), 'key web_search_url');
kw2a_assert(array_key_exists('web_search_timeout_seconds', $example), 'key web_search_timeout_seconds');
kw2a_assert($example['web_search_enabled'] === false, 'example default enabled=false');
kw2a_assert(
    is_string($example['web_search_url'] ?? null)
    && str_contains((string) $example['web_search_url'], '127.0.0.1:8080'),
    'example URL is localhost SearXNG (no path-token)',
    $example['web_search_url'] ?? null
);
kw2a_assert(
    (int) ($example['web_search_timeout_seconds'] ?? 0) === 8,
    'example timeout 8s',
    $example['web_search_timeout_seconds'] ?? null
);
$exampleRaw = (string) file_get_contents($examplePath);
kw2a_assert(
    !str_contains($exampleRaw, 'search.ganz-soft.de/')
    || !preg_match('#search\.ganz-soft\.de/[A-Za-z0-9_\-]{16,}#', $exampleRaw),
    'example has no path-token secret'
);

// --- Class defaults ohne Instanz-Config ---
kw2a_assert(KichelWebSearch::isEnabled() === false, 'default isEnabled=false without local config');
kw2a_assert(
    KichelWebSearch::baseUrl() === KichelWebSearch::DEFAULT_URL,
    'default baseUrl',
    KichelWebSearch::baseUrl()
);
kw2a_assert(
    KichelWebSearch::timeoutSeconds() === KichelWebSearch::DEFAULT_TIMEOUT_SECONDS,
    'default timeout',
    KichelWebSearch::timeoutSeconds()
);

// --- Preferred domains (Plan §1) ---
kw2a_assert(
    KichelWebSearch::isPreferredHost('https://www.bmas.de/DE/Arbeit/x'),
    'preferred bmas.de'
);
kw2a_assert(
    KichelWebSearch::isPreferredHost('gesetze-im-internet.de'),
    'preferred gii host'
);
kw2a_assert(
    !KichelWebSearch::isPreferredHost('https://beispiel-steuerblog.example/seo'),
    'blog not preferred'
);

// --- Offline fixtures ---
$fixDir = DG_ROOT . '/tests/fixtures/kichel';
$fixtures = [
    'searxng-bmas-mindestlohn.json' => 3,
    'searxng-empty.json' => 0,
    'searxng-mixed-domains.json' => 4,
];
foreach ($fixtures as $name => $minCount) {
    $path = $fixDir . '/' . $name;
    $payload = KichelWebSearch::loadJsonFixture($path);
    kw2a_assert($payload !== null, 'load fixture ' . $name);
    if ($payload === null) {
        continue;
    }
    kw2a_assert(array_key_exists('query', $payload), $name . ' has query');
    kw2a_assert(array_key_exists('results', $payload) && is_array($payload['results']), $name . ' has results[]');
    $rows = KichelWebSearch::resultsFromJson($payload);
    kw2a_assert(count($rows) === $minCount, $name . ' result count', count($rows));
}

$bmas = KichelWebSearch::loadJsonFixture($fixDir . '/searxng-bmas-mindestlohn.json');
$bmasRows = $bmas !== null ? KichelWebSearch::resultsFromJson($bmas) : [];
$preferredHits = 0;
foreach ($bmasRows as $row) {
    if (($row['title'] ?? '') === '' || ($row['url'] ?? '') === '') {
        kw2a_assert(false, 'bmas row needs title+url', $row);
        continue;
    }
    if (KichelWebSearch::isPreferredHost((string) $row['url'])) {
        $preferredHits++;
    }
}
kw2a_assert($preferredHits === 3, 'bmas fixture all preferred hosts', $preferredHits);

$mixed = KichelWebSearch::loadJsonFixture($fixDir . '/searxng-mixed-domains.json');
$mixedRows = $mixed !== null ? KichelWebSearch::resultsFromJson($mixed) : [];
$mixedPreferred = 0;
$mixedOther = 0;
foreach ($mixedRows as $row) {
    if (KichelWebSearch::isPreferredHost((string) ($row['url'] ?? ''))) {
        $mixedPreferred++;
    } else {
        $mixedOther++;
    }
}
kw2a_assert($mixedPreferred >= 2 && $mixedOther >= 1, 'mixed fixture has preferred + other', [
    'preferred' => $mixedPreferred,
    'other' => $mixedOther,
]);

kw2a_assert(KichelWebSearch::loadJsonFixture($fixDir . '/missing.json') === null, 'missing fixture → null');
kw2a_assert(KichelWebSearch::resultsFromJson([]) === [], 'empty payload → no rows');

// Kein Live-HTTP in dieser Klasse (KW2a)
$classSrc = (string) file_get_contents(DG_ROOT . '/src/Kichel/KichelWebSearch.php');
kw2a_assert(
    !str_contains($classSrc, 'file_get_contents($url')
    && !str_contains($classSrc, 'curl_')
    && !str_contains($classSrc, 'stream_context_create'),
    'KW2a class has no live HTTP client'
);

echo $failed === 0 ? "ALL OK\n" : "FAILED {$failed}\n";
exit($failed === 0 ? 0 : 1);
