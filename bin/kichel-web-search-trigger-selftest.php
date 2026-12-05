<?php
declare(strict_types=1);

/**
 * KW3a — Web-Search-Trigger (Intent + Keywords/Freshness + Offline-Schwäche).
 * Usage: php bin/kichel-web-search-trigger-selftest.php
 *
 * Kein Netz, kein SearXNG. Config default: web_search_enabled=false → needed=false.
 */
require_once dirname(__DIR__) . '/bootstrap.php';

$failed = 0;
$adminRole = (string) App::config('roles.admin', 'administrator');
$user = new User(1, 'admin', 'Administrator', '', [$adminRole], true);

function kw3a_assert(bool $ok, string $label, mixed $detail = null): void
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

// --- Unit: Keywords / Freshness ---
kw3a_assert(KichelWebSearchTrigger::hasTopicKeywords('Was regelt § 19 UStG?'), 'topic UStG');
kw3a_assert(KichelWebSearchTrigger::hasTopicKeywords('GoBD Aufbewahrung'), 'topic GoBD');
kw3a_assert(KichelWebSearchTrigger::hasTopicKeywords('SV Meldepflicht Arbeitgeber'), 'topic SV');
kw3a_assert(!KichelWebSearchTrigger::hasTopicKeywords('asdf qwer zxcv'), 'no topic nonsense');
kw3a_assert(KichelWebSearchTrigger::hasFreshnessMarkers('aktueller Beitragssatz 2026'), 'freshness aktuell+2026');
kw3a_assert(KichelWebSearchTrigger::hasFreshnessMarkers('gesetzlicher Mindestlohn'), 'freshness Mindestlohn');
kw3a_assert(!KichelWebSearchTrigger::hasFreshnessMarkers('Wo ist das Menü Belege?'), 'no freshness nav');

// --- Unit: Offline weak ---
kw3a_assert(
    KichelWebSearchTrigger::isOfflineWeak(['top_score' => 0, 'kept' => 0, 'reason' => 'below_min_score'], 'empty'),
    'offline weak below_min'
);
kw3a_assert(
    !KichelWebSearchTrigger::isOfflineWeak(['top_score' => 16, 'kept' => 2, 'reason' => 'ok'], 'candidates'),
    'offline strong candidates'
);
kw3a_assert(
    !KichelWebSearchTrigger::isOfflineWeak([], 'money'),
    'money path not offline-weak'
);

// --- decide: navigate / calculate block ---
$nav = KichelWebSearchTrigger::decide(
    'Wo finde ich die Belege?',
    KichelIntent::NAVIGATE,
    ['top_score' => 0, 'kept' => 0, 'reason' => 'none'],
    'empty'
);
kw3a_assert(($nav['eligible'] ?? true) === false && ($nav['reason'] ?? '') === 'navigate', 'navigate blocked', $nav);

$calc = KichelWebSearchTrigger::decide(
    'Skonto 3 % von 1000 Euro',
    KichelIntent::CALCULATE,
    [],
    'money'
);
kw3a_assert(($calc['eligible'] ?? true) === false && ($calc['reason'] ?? '') === 'calculate', 'calculate blocked', $calc);

// --- decide: freshness alone ---
$fresh = KichelWebSearchTrigger::decide(
    'Wie hoch ist der aktuelle Mindestlohn 2026?',
    KichelIntent::EXPLAIN,
    ['top_score' => 20, 'kept' => 2, 'reason' => 'ok'],
    'candidates'
);
kw3a_assert(
    ($fresh['eligible'] ?? false) === true
    && ($fresh['reason'] ?? '') === 'freshness'
    && ($fresh['needed'] ?? true) === false,
    'freshness eligible, needed=false when config off',
    $fresh
);

// --- decide: topic + offline gap (ohne Freshness-Needle, sonst greift §5.2 zuerst) ---
$gap = KichelWebSearchTrigger::decide(
    'Was regelt die Ist-Versteuerung nach UStG?',
    KichelIntent::EXPLAIN,
    ['top_score' => 2, 'kept' => 0, 'reason' => 'below_min_score'],
    'empty'
);
kw3a_assert(
    ($gap['eligible'] ?? false) === true
    && ($gap['reason'] ?? '') === 'offline_gap'
    && ($gap['topic_hit'] ?? false) === true
    && ($gap['freshness_hit'] ?? true) === false
    && ($gap['offline_weak'] ?? false) === true
    && ($gap['needed'] ?? true) === false,
    'offline_gap eligible, needed off',
    $gap
);

// --- decide: topic + strong offline → no web ---
$strong = KichelWebSearchTrigger::decide(
    'Erklär mir die Kleinunternehmerregelung',
    KichelIntent::EXPLAIN,
    ['top_score' => 18, 'kept' => 2, 'reason' => 'ok'],
    'candidates'
);
kw3a_assert(
    ($strong['eligible'] ?? true) === false
    && ($strong['reason'] ?? '') === 'offline_strong',
    'strong offline + topic → no web',
    $strong
);

// --- decide: nonsense empty → no_topic ---
$nonsense = KichelWebSearchTrigger::decide(
    'xyzzy qwerty foobar',
    KichelIntent::GENERAL,
    ['top_score' => 0, 'kept' => 0, 'reason' => 'none'],
    'empty'
);
kw3a_assert(
    ($nonsense['eligible'] ?? true) === false
    && ($nonsense['reason'] ?? '') === 'no_topic',
    'nonsense empty → no_topic',
    $nonsense
);

// --- decide: special paths ---
$legal = KichelWebSearchTrigger::decide(
    'Welche Pflichtseiten brauche ich?',
    KichelIntent::EXPLAIN,
    [],
    'legal'
);
kw3a_assert(($legal['eligible'] ?? true) === false && ($legal['reason'] ?? '') === 'special_path', 'legal path blocked', $legal);

// --- Retriever integration ---
$hitNav = KichelRetriever::retrieve($user, 'Wo trage ich die USt-ID ein?');
kw3a_assert(isset($hitNav['web_search']) && is_array($hitNav['web_search']), 'retriever attaches web_search');
kw3a_assert(
    ($hitNav['intent'] ?? '') === KichelIntent::NAVIGATE
    || ($hitNav['web_search']['reason'] ?? '') === 'navigate'
    || ($hitNav['web_search']['eligible'] ?? true) === false
    || ($hitNav['path'] ?? '') === 'candidates',
    'ust-id query has web_search meta',
    $hitNav['web_search'] ?? null
);

$hitGap = KichelRetriever::retrieve($user, 'Was ist der aktuelle BMF-Hinweis zur E-Rechnung 2026?');
kw3a_assert(
    ($hitGap['web_search']['eligible'] ?? false) === true
    && in_array((string) ($hitGap['web_search']['reason'] ?? ''), ['freshness', 'offline_gap'], true)
    && ($hitGap['web_search']['needed'] ?? true) === false,
    'BMF 2026 query eligible, needed false',
    $hitGap['web_search'] ?? null
);

$hitMoney = KichelRetriever::retrieve($user, 'Skonto 3 % von 1000 Euro');
kw3a_assert(
    ($hitMoney['path'] ?? '') === 'money'
    && ($hitMoney['web_search']['eligible'] ?? true) === false,
    'money path not eligible',
    $hitMoney['web_search'] ?? null
);

$hitNonsense = KichelRetriever::retrieve($user, 'asdf qwer zxcv xyz');
kw3a_assert(
    ($hitNonsense['path'] ?? '') === 'empty'
    && ($hitNonsense['web_search']['eligible'] ?? true) === false
    && in_array((string) ($hitNonsense['web_search']['reason'] ?? ''), ['no_topic', 'navigate', 'intent'], true),
    'nonsense not eligible',
    $hitNonsense['web_search'] ?? null
);

// --- Assistant + RoleView ---
$ans = KichelAssistant::answer($user, 'Was ist der aktuelle Beitragssatz 2026?');
kw3a_assert(isset($ans['web_search']) && ($ans['web_search']['eligible'] ?? false) === true, 'assistant keeps web_search', $ans['web_search'] ?? null);

$employeeRole = (string) App::config('roles.employee', 'dg_eigenmitarbeiter');
$staff = new User(2, 'mitarbeiter', 'Mitarbeiter', '', [$employeeRole], true);
$staffView = KichelRoleView::forUser($staff, $ans);
kw3a_assert(!isset($staffView['web_search']), 'staff without web_search');
$adminView = KichelRoleView::forUser($user, $ans);
kw3a_assert(isset($adminView['web_search']), 'admin keeps web_search');

// Config default still disabled — no accidental live search from trigger alone
kw3a_assert(KichelWebSearch::isEnabled() === false, 'web_search still disabled by default');
kw3a_assert(
    !str_contains((string) file_get_contents(DG_ROOT . '/src/Kichel/KichelWebSearchTrigger.php'), 'fetchJson')
    && !str_contains((string) file_get_contents(DG_ROOT . '/src/Kichel/KichelWebSearchTrigger.php'), 'file_get_contents'),
    'trigger has no HTTP'
);

echo $failed === 0 ? "ALL OK KW3a\n" : "FAILED {$failed}\n";
exit($failed === 0 ? 0 : 1);
