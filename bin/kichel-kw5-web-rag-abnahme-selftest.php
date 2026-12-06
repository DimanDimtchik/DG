<?php
declare(strict_types=1);

/**
 * KW5 — Abnahme „Web-RAG stabil“ (Plan §6), offline.
 *
 * Usage:
 *   php bin/kichel-kw5-web-rag-abnahme-selftest.php
 * GEX Shared Core:
 *   DG_INSTANCE_ROOT=/var/www/dg-crm/instances/ganz-om.de \
 *     php /var/www/dg-crm/shared/bin/kichel-kw5-web-rag-abnahme-selftest.php
 *
 * Live-Punkte Config-an (Offline-stark / Offline-Lücke+URL) → separat
 *   DG_INSTANCE_ROOT=…/instances/ganz-om.de php bin/kichel-kw4a-offline-strong-smoke.php
 *   DG_INSTANCE_ROOT=…/instances/ganz-om.de php bin/kichel-kw4b-offline-gap-web-smoke.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

$failed = 0;

/**
 * @param mixed $detail
 */
function kw5_assert(bool $ok, string $label, mixed $detail = null): void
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

function kw5_run_child(string $script): void
{
    global $failed;
    $path = DG_ROOT . '/bin/' . $script;
    echo "==== {$script} ====\n";
    if (!is_file($path)) {
        kw5_assert(false, "child missing: {$script}");
        return;
    }
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($path);
    // Shared Core: Child-Prozesse brauchen dieselbe Instanz-Umgebung.
    $envPrefix = '';
    $instance = getenv('DG_INSTANCE_ROOT');
    if (is_string($instance) && $instance !== '') {
        $envPrefix = 'DG_INSTANCE_ROOT=' . escapeshellarg($instance) . ' ';
    }
    passthru($envPrefix . $cmd, $code);
    kw5_assert($code === 0, "child exit 0: {$script}", $code);
    echo "\n";
}

// --- §6: Selftests offline (eigene Prozesse, eigenes Bootstrap) ---
$children = [
    'kichel-web-search-config-selftest.php',
    'kichel-web-search-facts-selftest.php',
    'kichel-web-search-trigger-selftest.php',
    'kichel-web-search-merge-selftest.php',
    'kichel-web-search-budget-selftest.php',
];
foreach ($children as $script) {
    kw5_run_child($script);
}

require_once DG_ROOT . '/bootstrap.php';

// --- §6: Config aus → Suche aus / Verhalten offline ---
kw5_assert(KichelWebSearch::isEnabled() === false, '§6 config default web_search_enabled=false');
kw5_assert(KichelWebSearch::search('Mindestlohn 2026') === [], '§6 search soft-fail when disabled');
kw5_assert(KichelWebSearch::fetchJson('x') === null, '§6 fetchJson null when disabled');

$adminRole = (string) App::config('roles.admin', 'administrator');
$user = new User(1, 'admin', 'Administrator', '', [$adminRole], true);

$fresh = KichelRetriever::retrieve($user, 'Aktueller BMF-Hinweis Gutscheine 2026');
kw5_assert(
    ($fresh['web_search']['eligible'] ?? false) === true
    && ($fresh['web_search']['needed'] ?? true) === false
    && (int) ($fresh['web_search']['fetched'] ?? -1) === 0,
    '§6 config off → eligible möglich, needed/fetched aus',
    $fresh['web_search'] ?? null
);

$strong = KichelWebSearchTrigger::decide(
    'Erklär mir die Kleinunternehmerregelung',
    KichelIntent::EXPLAIN,
    ['top_score' => 18, 'kept' => 2, 'reason' => 'ok'],
    'candidates'
);
kw5_assert(
    ($strong['reason'] ?? '') === 'offline_strong' && ($strong['needed'] ?? true) === false,
    '§6 Offline-stark → kein Web (auch bei Topic)',
    $strong
);

// --- §6: Keine Beträge aus Web-Snippets (Money/Calculate bleibt PHP) ---
$calc = KichelWebSearchTrigger::decide(
    'Skonto 3 % von 1000 Euro',
    KichelIntent::CALCULATE,
    [],
    'money'
);
kw5_assert(
    ($calc['eligible'] ?? true) === false && ($calc['reason'] ?? '') === 'calculate',
    '§6 calculate Intent blockiert Web',
    $calc
);

$moneyHit = KichelRetriever::retrieve($user, 'Skonto 3 % von 1000 Euro');
kw5_assert(
    ($moneyHit['path'] ?? '') === 'money'
    && ($moneyHit['web_search']['eligible'] ?? true) === false,
    '§6 money-Pfad ohne Web',
    $moneyHit['web_search'] ?? null
);

// --- §6: Kein Brave/Tavily · kein Tenant-Hardcode ---
$scanRoots = [
    DG_ROOT . '/src/Kichel/KichelWebSearch.php',
    DG_ROOT . '/src/Kichel/KichelWebSearchTrigger.php',
    DG_ROOT . '/src/Kichel/KichelWebSearchMerge.php',
    DG_ROOT . '/src/Kichel/KichelWebSearchBudget.php',
    DG_ROOT . '/config/kichel.local.php.example',
];
foreach ($scanRoots as $file) {
    if (!is_file($file)) {
        kw5_assert(false, 'scan file missing', $file);
        continue;
    }
    $base = basename($file);
    $text = (string) file_get_contents($file);
    foreach (['Brave', 'Tavily', 'SerpAPI', 'serpapi'] as $needle) {
        kw5_assert(!str_contains($text, $needle), "kein {$needle} in {$base}");
    }
    foreach (['kontur-cosmetics', 'iqstrom', 'IQ Strom', 'Ganz OM'] as $needle) {
        kw5_assert(!str_contains($text, $needle), "kein Tenant-Hardcode {$needle} in {$base}");
    }
    if (str_contains($base, 'KichelWebSearch')) {
        kw5_assert(!str_contains($text, 'ganz-om.de'), "kein Tenant-Host in {$base}");
    }
}

$prefs = implode(' ', KichelWebSearch::PREFERRED_DOMAINS);
kw5_assert(
    !str_contains($prefs, 'kontur') && !str_contains($prefs, 'iqstrom') && !str_contains($prefs, 'ganz-om'),
    'PREFERRED_DOMAINS ohne Tenant-Hosts',
    KichelWebSearch::PREFERRED_DOMAINS
);

// --- §6: UI-Guard unverändert (Views) ---
$uiGuard = DG_ROOT . '/bin/ui-form-spacing-selftest.php';
echo "==== ui-form-spacing-selftest.php ====\n";
if (is_file($uiGuard)) {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($uiGuard);
    passthru($cmd, $uiCode);
    kw5_assert($uiCode === 0, '§6 UI-Form-Spacing Guard grün', $uiCode);
} else {
    kw5_assert(false, 'UI guard script missing');
}

echo $failed === 0 ? "ALL OK KW5 Abnahme (offline)\n" : "FAILED {$failed} KW5\n";
exit($failed === 0 ? 0 : 1);
