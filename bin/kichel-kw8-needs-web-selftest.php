<?php
declare(strict_types=1);

/**
 * KW8 — Intent-Flag needs_web (KI1-Schnitt), offline.
 * Usage: php bin/kichel-kw8-needs-web-selftest.php
 *
 * Kein Netz, kein Ollama. Kill-Switch Default aus.
 */
require_once dirname(__DIR__) . '/bootstrap.php';

$failed = 0;
$adminRole = (string) App::config('roles.admin', 'administrator');
$user = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$fixDir = DG_ROOT . '/tests/fixtures/kichel';

function kw8_assert(bool $ok, string $label, mixed $detail = null): void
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

KichelIntentNeedsWeb::setTestConfigOverride(null);
KichelIntentNeedsWeb::setTestRawResponse(null);
KichelIntentNeedsWeb::setTestSkipGenerate(false);

// --- Defaults ---
kw8_assert(KichelIntentNeedsWeb::isEnabled() === false, 'default intent_needs_web_enabled=false');

$off = KichelIntentNeedsWeb::evaluate('Was gilt aktuell für den Mindestlohn?');
kw8_assert(
    array_key_exists('needs_web', $off)
    && $off['needs_web'] === null
    && ($off['source'] ?? '') === 'none'
    && ($off['soft_fail'] ?? true) === false,
    'disabled → needs_web null, no soft_fail',
    $off
);

// --- Schema parse ---
$trueRaw = (string) file_get_contents($fixDir . '/intent-needs-web-true.json');
$falseRaw = (string) file_get_contents($fixDir . '/intent-needs-web-false.json');
$garbage = (string) file_get_contents($fixDir . '/intent-needs-web-garbage.txt');

kw8_assert(KichelIntentNeedsWeb::parse($trueRaw) === true, 'parse true');
kw8_assert(KichelIntentNeedsWeb::parse($falseRaw) === false, 'parse false');
kw8_assert(KichelIntentNeedsWeb::parse($garbage) === null, 'parse garbage → null');
kw8_assert(KichelIntentNeedsWeb::parse("```json\n{\"needs_web\": true}\n```") === true, 'parse fenced');
kw8_assert(KichelIntentNeedsWeb::parse('{"needs_web":"ja"}') === true, 'parse ja string');
kw8_assert(KichelIntentNeedsWeb::parse('{"foo":1}') === null, 'parse missing key');
kw8_assert(str_contains(KichelIntentNeedsWeb::buildPrompt('Testfrage'), 'needs_web'), 'prompt has needs_web');
kw8_assert(!str_contains(KichelIntentNeedsWeb::buildPrompt("Zeile1\nZeile2"), "\nZeile"), 'prompt flattens newlines');

// --- Soft-Fail: enabled but ollama off / no inject ---
KichelIntentNeedsWeb::setTestConfigOverride(['intent_needs_web_enabled' => true]);
KichelIntentNeedsWeb::setTestSkipGenerate(true);
KichelIntentNeedsWeb::setTestRawResponse(null);
$sf = KichelIntentNeedsWeb::evaluate('Aktuelle BMF-Hinweise zur E-Rechnung?');
kw8_assert(
    array_key_exists('needs_web', $sf)
    && $sf['needs_web'] === null
    && ($sf['soft_fail'] ?? false) === true
    && ($sf['source'] ?? '') === 'soft_fail'
    && ($sf['soft_fail_reason'] ?? '') === 'no_response',
    'enabled + no response → soft_fail',
    $sf
);

// --- LLM true inject ---
KichelIntentNeedsWeb::setTestRawResponse($trueRaw);
$okTrue = KichelIntentNeedsWeb::evaluate('Wie hoch ist der gesetzliche Mindestlohn ohne Jahreszahl?');
kw8_assert(
    ($okTrue['needs_web'] ?? false) === true
    && ($okTrue['source'] ?? '') === 'llm'
    && ($okTrue['soft_fail'] ?? true) === false,
    'inject true → llm',
    $okTrue
);

KichelIntentNeedsWeb::setTestRawResponse($garbage);
$bad = KichelIntentNeedsWeb::evaluate('Irgendwas Rechtliches unklar');
kw8_assert(
    array_key_exists('needs_web', $bad)
    && $bad['needs_web'] === null
    && ($bad['soft_fail_reason'] ?? '') === 'invalid_schema',
    'garbage → invalid_schema',
    $bad
);

// --- Trigger: intent_needs_web additive ---
$trig = KichelWebSearchTrigger::decide(
    'Was sollte ich dazu wissen, ohne Offline-Treffer?',
    KichelIntent::EXPLAIN,
    ['top_score' => 18, 'kept' => 2, 'reason' => 'ok'],
    'candidates',
    true
);
kw8_assert(
    ($trig['eligible'] ?? false) === true
    && ($trig['reason'] ?? '') === 'intent_needs_web'
    && ($trig['needs_web'] ?? false) === true
    && ($trig['needed'] ?? true) === false,
    'LLM true overrides offline_strong → intent_needs_web, needed off',
    $trig
);

$trigFalse = KichelWebSearchTrigger::decide(
    'Erklär mir die Kleinunternehmerregelung',
    KichelIntent::EXPLAIN,
    ['top_score' => 18, 'kept' => 2, 'reason' => 'ok'],
    'candidates',
    false
);
kw8_assert(
    ($trigFalse['eligible'] ?? true) === false
    && ($trigFalse['reason'] ?? '') === 'offline_strong',
    'LLM false does not suppress offline_strong',
    $trigFalse
);

$trigFresh = KichelWebSearchTrigger::decide(
    'Aktueller Mindestlohn 2026?',
    KichelIntent::EXPLAIN,
    ['top_score' => 20, 'kept' => 2, 'reason' => 'ok'],
    'candidates',
    true
);
kw8_assert(
    ($trigFresh['reason'] ?? '') === 'freshness',
    'freshness still wins before intent_needs_web',
    $trigFresh
);

$trigMoney = KichelWebSearchTrigger::decide(
    'Skonto 3 % von 1000 Euro',
    KichelIntent::CALCULATE,
    [],
    'money',
    true
);
kw8_assert(
    ($trigMoney['eligible'] ?? true) === false
    && ($trigMoney['reason'] ?? '') === 'calculate',
    'LLM true cannot open calculate/money',
    $trigMoney
);

$trigNav = KichelWebSearchTrigger::decide(
    'Wo finde ich Belege?',
    KichelIntent::NAVIGATE,
    ['top_score' => 0, 'kept' => 0, 'reason' => 'none'],
    'empty',
    true
);
kw8_assert(
    ($trigNav['eligible'] ?? true) === false
    && ($trigNav['reason'] ?? '') === 'navigate',
    'LLM true cannot open navigate',
    $trigNav
);

// --- Retriever wiring (inject, no Ollama); Query ohne Topic-/Freshness-Needle ---
KichelIntentNeedsWeb::setTestConfigOverride(['intent_needs_web_enabled' => true]);
KichelIntentNeedsWeb::setTestRawResponse($trueRaw);
$hit = KichelRetriever::retrieve($user, 'Was sollte ich dazu wissen, ohne Offline-Treffer?');
kw8_assert(isset($hit['web_search']) && is_array($hit['web_search']), 'retriever web_search');
kw8_assert(
    ($hit['web_search']['needs_web'] ?? false) === true
    && ($hit['web_search']['needs_web_source'] ?? '') === 'llm'
    && ($hit['web_search']['reason'] ?? '') === 'intent_needs_web'
    && ($hit['web_search']['eligible'] ?? false) === true
    && ($hit['web_search']['needed'] ?? true) === false,
    'retriever merges KW8 meta, needed still false (web_search off)',
    $hit['web_search'] ?? null
);

// Money path still blocked even with inject true
$hitMoney = KichelRetriever::retrieve($user, 'Skonto 3 % von 1000 Euro');
kw8_assert(
    ($hitMoney['path'] ?? '') === 'money'
    && ($hitMoney['web_search']['eligible'] ?? true) === false,
    'money still not eligible with LLM true',
    $hitMoney['web_search'] ?? null
);

// Reset + PHP Intent stays LLM-free
KichelIntentNeedsWeb::setTestConfigOverride(null);
KichelIntentNeedsWeb::setTestRawResponse(null);
KichelIntentNeedsWeb::setTestSkipGenerate(false);
$intentSrc = (string) file_get_contents(DG_ROOT . '/src/Kichel/KichelIntent.php');
kw8_assert(
    !str_contains($intentSrc, 'Ollama') && !str_contains($intentSrc, 'ollama'),
    'KichelIntent stays PHP-only'
);
kw8_assert(
    !str_contains((string) file_get_contents(DG_ROOT . '/src/Kichel/KichelIntentNeedsWeb.php'), 'Brave')
    && !str_contains((string) file_get_contents(DG_ROOT . '/src/Kichel/KichelIntentNeedsWeb.php'), 'Tavily'),
    'no Brave/Tavily'
);

$example = (string) file_get_contents(DG_ROOT . '/config/kichel.local.php.example');
kw8_assert(str_contains($example, 'intent_needs_web_enabled'), 'example has kill-switch');

echo $failed === 0 ? "ALL OK KW8\n" : "FAILED {$failed}\n";
exit($failed === 0 ? 0 : 1);
