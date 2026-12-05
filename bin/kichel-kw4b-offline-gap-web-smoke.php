<?php
declare(strict_types=1);

/**
 * KW4b — Dev-Smoke: Offline-Lücke / Aktualitätsfrage → Web-Quellen mit URL.
 *
 * Usage (GEX Shared Core):
 *   DG_INSTANCE_ROOT=/var/www/dg-crm/instances/ganz-om.de \
 *     php /var/www/dg-crm/shared/bin/kichel-kw4b-offline-gap-web-smoke.php
 *
 * Erwartung (Plan KW4b / §5 / KW5-Abnahme):
 * - web_search_enabled=true
 * - Freshness oder Offline-Lücke → needed=true, Live-Fetch
 * - ≥1 TYPE_WEB mit https-URL
 * - Assistant sources/action_links tragen URL (Widget/Super-Kichel-Pipeline)
 */
require dirname(__DIR__) . '/bootstrap.php';

$failed = 0;
$report = [];

function kw4b_assert(bool $ok, string $label, mixed $detail = null): void
{
    global $failed, $report;
    $row = ['ok' => $ok, 'label' => $label];
    if ($detail !== null) {
        $row['detail'] = $detail;
    }
    $report[] = $row;
    if ($ok) {
        echo "OK  {$label}\n";
        return;
    }
    $failed++;
    $extra = $detail === null ? '' : ' · ' . json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    echo "FAIL {$label}{$extra}\n";
}

/**
 * @param list<array<string, mixed>> $facts
 * @return list<array{href: string, host: string}>
 */
function kw4b_web_urls(array $facts): array
{
    $out = [];
    foreach ($facts as $f) {
        if (($f['type'] ?? '') !== KichelRagFact::TYPE_WEB) {
            continue;
        }
        $href = trim((string) ($f['href'] ?? ''));
        if ($href === '' || !preg_match('#^https?://#i', $href)) {
            continue;
        }
        $host = strtolower((string) (parse_url($href, PHP_URL_HOST) ?: ''));
        $out[] = ['href' => $href, 'host' => $host];
    }

    return $out;
}

function kw4b_host_preferred(string $host): bool
{
    foreach (KichelWebSearch::PREFERRED_DOMAINS as $suffix) {
        $suffix = strtolower($suffix);
        if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
            return true;
        }
    }

    return false;
}

$user = UserRepository::findById(1);
if (!$user) {
    fwrite(STDERR, "FAIL: kein User id=1\n");
    exit(1);
}

$enabled = KichelWebSearch::isEnabled();
$baseUrlHost = parse_url(KichelWebSearch::baseUrl(), PHP_URL_HOST) ?: '';
kw4b_assert($enabled === true, 'Dev web_search_enabled=true (KW4b-Soll)', [
    'enabled' => $enabled,
    'host' => $baseUrlHost,
]);
kw4b_assert(
    $baseUrlHost === 'search.ganz-soft.de',
    'web_search_url = search.ganz-soft.de Proxy',
    $baseUrlHost
);

// Freshness-/BMF-/BMAS-Probes (Plan-Beispiel). Korpus kann „weich“ mit-matchen —
// Freshness erzwingt Web trotzdem (KW3a §5.2).
$probes = [
    [
        'q' => 'Was veröffentlicht das BMAS aktuell zum Mindestlohn 2026?',
        'label' => 'BMAS Mindestlohn 2026',
        'expect_reason' => 'freshness',
        'host_needles' => ['bmas.de'],
    ],
    [
        'q' => 'Aktueller Beitragssatz Pflegeversicherung BMAS 2026',
        'label' => 'BMAS Beitragssatz Pflege 2026',
        'expect_reason' => 'freshness',
        'host_needles' => ['bmas.de'],
    ],
    [
        'q' => 'BMF Schreiben zur umsatzsteuerlichen Behandlung von Gutscheinen aktuell',
        'label' => 'BMF Gutscheine aktuell',
        'expect_reason' => 'freshness',
        'host_needles' => ['bundesfinanzministerium.de'],
    ],
];

$protocolIds = [];

foreach ($probes as $probe) {
    $q = $probe['q'];
    $label = $probe['label'];
    $expectReason = (string) $probe['expect_reason'];
    /** @var list<string> $hostNeedles */
    $hostNeedles = $probe['host_needles'];

    kw4b_assert(
        KichelWebSearchTrigger::hasFreshnessMarkers($q)
        || KichelWebSearchTrigger::hasTopicKeywords($q),
        "{$label}: Freshness oder Topic",
        $q
    );

    $pack = KichelRetriever::retrieve($user, $q);
    $ws = is_array($pack['web_search'] ?? null) ? $pack['web_search'] : [];
    $facts = is_array($pack['facts'] ?? null) ? $pack['facts'] : [];
    $webUrls = kw4b_web_urls($facts);

    kw4b_assert($ws !== [], "{$label}: web_search Meta vorhanden");
    kw4b_assert(
        in_array((string) ($ws['reason'] ?? ''), [$expectReason, 'offline_gap', 'freshness'], true),
        "{$label}: Trigger reason Web-Pfad",
        $ws['reason'] ?? null
    );
    kw4b_assert(($ws['needed'] ?? false) === true, "{$label}: needed=true", $ws);
    kw4b_assert(($ws['eligible'] ?? false) === true, "{$label}: eligible=true", $ws);
    kw4b_assert((int) ($ws['fetched'] ?? 0) >= 1, "{$label}: fetched≥1 (Live-GET)", $ws);
    kw4b_assert((int) ($ws['merged'] ?? 0) >= 1, "{$label}: merged≥1", $ws);
    kw4b_assert($webUrls !== [], "{$label}: ≥1 TYPE_WEB mit URL", [
        'merged' => $ws['merged'] ?? null,
        'fact_count' => count($facts),
    ]);

    $preferredHit = false;
    foreach ($webUrls as $row) {
        if (kw4b_host_preferred($row['host'])) {
            $preferredHit = true;
            break;
        }
    }
    kw4b_assert($preferredHit, "{$label}: Preferierte Domain unter Web-URLs", array_column($webUrls, 'host'));

    $needleHit = false;
    foreach ($webUrls as $row) {
        foreach ($hostNeedles as $needle) {
            if ($row['host'] === $needle || str_ends_with($row['host'], '.' . $needle)) {
                $needleHit = true;
                break 2;
            }
        }
    }
    kw4b_assert($needleHit, "{$label}: erwartete Host-Familie", [
        'needles' => $hostNeedles,
        'hosts' => array_column($webUrls, 'host'),
    ]);

    $answer = KichelAssistant::answer($user, $q);
    $answerWs = is_array($answer['web_search'] ?? null) ? $answer['web_search'] : [];
    $answerText = trim((string) ($answer['answer'] ?? ''));
    $sources = is_array($answer['sources'] ?? null) ? $answer['sources'] : [];
    $actionLinks = is_array($answer['action_links'] ?? null) ? $answer['action_links'] : [];
    $ragFacts = is_array($answer['rag_facts'] ?? null) ? $answer['rag_facts'] : [];
    $answerWebUrls = kw4b_web_urls($ragFacts !== [] ? $ragFacts : (is_array($answer['facts'] ?? null) ? $answer['facts'] : []));

    kw4b_assert(($answerWs['needed'] ?? false) === true, "{$label}: Assistant needed=true", $answerWs);
    kw4b_assert((int) ($answerWs['merged'] ?? 0) >= 1, "{$label}: Assistant merged≥1", $answerWs);
    kw4b_assert($answerText !== '', "{$label}: Antwort nicht leer", mb_substr($answerText, 0, 160));

    $sourceWithUrl = 0;
    foreach ($sources as $src) {
        $href = trim((string) ($src['href'] ?? ''));
        if ($href !== '' && preg_match('#^https?://#i', $href)) {
            $sourceWithUrl++;
        }
    }
    $actionWithUrl = 0;
    foreach ($actionLinks as $link) {
        $href = trim((string) ($link['href'] ?? ''));
        if ($href !== '' && preg_match('#^https?://#i', $href)) {
            $actionWithUrl++;
        }
    }

    kw4b_assert(
        $sourceWithUrl >= 1 || $actionWithUrl >= 1 || $answerWebUrls !== [],
        "{$label}: UI-Quellen/Links mit URL",
        [
            'sources_with_url' => $sourceWithUrl,
            'actions_with_url' => $actionWithUrl,
            'web_in_answer_facts' => count($answerWebUrls),
        ]
    );

    $logId = KichelProtocolRepository::record($user->id, $q, $answerText, $answer);
    kw4b_assert($logId !== null && $logId > 0, "{$label}: Protokoll", $logId);
    if (is_int($logId) && $logId > 0) {
        $protocolIds[] = $logId;
    }
}

$summary = [
    'ok' => $failed === 0,
    'failed' => $failed,
    'instance' => defined('DG_INSTANCE_ROOT') ? DG_INSTANCE_ROOT : '',
    'web_search_enabled' => $enabled,
    'web_search_host' => $baseUrlHost,
    'protocol_ids' => $protocolIds,
    'checks' => $report,
];
echo json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
echo $failed === 0 ? "OK KW4b offline-gap web smoke\n" : "FAILED KW4b offline-gap web smoke ({$failed})\n";
exit($failed === 0 ? 0 : 1);
