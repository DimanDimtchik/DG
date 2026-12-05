<?php
declare(strict_types=1);

/**
 * KW4a — Dev-Smoke: starker Offline-Treffer → Web nicht nötig / nicht störend.
 *
 * Usage (GEX Shared Core):
 *   DG_INSTANCE_ROOT=/var/www/dg-crm/instances/ganz-om.de \
 *     php /var/www/dg-crm/shared/bin/kichel-kw4a-offline-strong-smoke.php
 *
 * Erwartung (Plan §4.8 / KW4a):
 * - Topic-Frage ohne Freshness-Needle, Offline stark → reason=offline_strong
 * - needed=false (auch wenn web_search_enabled=true)
 * - keine Live-Fetch/Merge (fetched=0, keine TYPE_WEB)
 * - Antwort weiter aus Offline-Index
 */
require dirname(__DIR__) . '/bootstrap.php';

$failed = 0;
$report = [];

function kw4a_assert(bool $ok, string $label, mixed $detail = null): void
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

function kw4a_web_types(array $facts): int
{
    $n = 0;
    foreach ($facts as $f) {
        if (($f['type'] ?? '') === KichelRagFact::TYPE_WEB) {
            $n++;
        }
    }

    return $n;
}

function kw4a_offline_types(array $facts): array
{
    $types = [];
    foreach ($facts as $f) {
        $t = (string) ($f['type'] ?? '');
        if ($t !== '' && $t !== KichelRagFact::TYPE_WEB) {
            $types[$t] = ($types[$t] ?? 0) + 1;
        }
    }

    return $types;
}

$user = UserRepository::findById(1);
if (!$user) {
    fwrite(STDERR, "FAIL: kein User id=1\n");
    exit(1);
}

$enabled = KichelWebSearch::isEnabled();
$baseUrlHost = parse_url(KichelWebSearch::baseUrl(), PHP_URL_HOST) ?: '';
kw4a_assert($enabled === true, 'Dev web_search_enabled=true (KW4a-Soll)', [
    'enabled' => $enabled,
    'host' => $baseUrlHost,
]);
kw4a_assert(
    $baseUrlHost === 'search.ganz-soft.de' || $baseUrlHost === '127.0.0.1',
    'web_search_url Host Proxy/Tunnel',
    $baseUrlHost
);

// Ohne Freshness-Needle — sonst greift §5.2 (freshness) vor offline_strong.
$probes = [
    [
        'q' => 'Erklär mir die Kleinunternehmerregelung nach UStG',
        'label' => 'Kleinunternehmer UStG',
    ],
    [
        'q' => 'Was regelt die GoBD zur Aufbewahrung von Belegen?',
        'label' => 'GoBD Aufbewahrung',
    ],
    [
        'q' => 'Was regelt § 1 MiLoG?',
        'label' => '§ 1 MiLoG',
    ],
];

$protocolIds = [];

foreach ($probes as $probe) {
    $q = $probe['q'];
    $label = $probe['label'];

    // Freshness darf hier nicht greifen (sonst kein offline_strong).
    kw4a_assert(
        !KichelWebSearchTrigger::hasFreshnessMarkers($q),
        "{$label}: keine Freshness-Needle in Probe",
        $q
    );
    kw4a_assert(
        KichelWebSearchTrigger::hasTopicKeywords($q),
        "{$label}: Topic-Keywords",
        $q
    );

    $pack = KichelRetriever::retrieve($user, $q);
    $ws = is_array($pack['web_search'] ?? null) ? $pack['web_search'] : [];
    $facts = is_array($pack['facts'] ?? null) ? $pack['facts'] : [];
    $path = (string) ($pack['path'] ?? '');
    $rank = is_array($pack['rank_meta'] ?? null) ? $pack['rank_meta'] : [];

    kw4a_assert($ws !== [], "{$label}: web_search Meta vorhanden");
    kw4a_assert(($ws['reason'] ?? '') === 'offline_strong', "{$label}: reason=offline_strong", $ws);
    kw4a_assert(($ws['eligible'] ?? true) === false, "{$label}: eligible=false", $ws);
    kw4a_assert(($ws['needed'] ?? true) === false, "{$label}: needed=false trotz enabled", $ws);
    kw4a_assert(($ws['offline_weak'] ?? true) === false, "{$label}: offline_weak=false", $ws);
    kw4a_assert((int) ($ws['fetched'] ?? 0) === 0, "{$label}: fetched=0 (kein Live-GET)", $ws);
    kw4a_assert((int) ($ws['merged'] ?? 0) === 0, "{$label}: merged=0", $ws);
    kw4a_assert(kw4a_web_types($facts) === 0, "{$label}: keine TYPE_WEB Fakten", kw4a_web_types($facts));

    $offlineTypes = kw4a_offline_types($facts);
    kw4a_assert(
        $facts !== [] && $offlineTypes !== [],
        "{$label}: Offline-Fakten vorhanden",
        ['path' => $path, 'rank' => $rank, 'types' => $offlineTypes]
    );
    kw4a_assert(
        in_array($path, ['candidates', 'legal', 'ledger', 'money'], true),
        "{$label}: sinnvoller Offline-Pfad",
        $path
    );

    $answer = KichelAssistant::answer($user, $q);
    $answerWs = is_array($answer['web_search'] ?? null) ? $answer['web_search'] : [];
    $answerText = trim((string) ($answer['answer'] ?? ''));
    $answerFacts = is_array($answer['facts'] ?? null) ? $answer['facts'] : [];

    kw4a_assert(($answerWs['reason'] ?? '') === 'offline_strong', "{$label}: Assistant web_search offline_strong", $answerWs);
    kw4a_assert(($answerWs['needed'] ?? true) === false, "{$label}: Assistant needed=false", $answerWs);
    kw4a_assert($answerText !== '', "{$label}: Antwort nicht leer", mb_substr($answerText, 0, 160));
    kw4a_assert(kw4a_web_types($answerFacts) === 0, "{$label}: Assistant ohne TYPE_WEB", kw4a_web_types($answerFacts));

    // Quellenzeile: keine Web-URLs als Störung
    $sources = is_array($answer['sources'] ?? null) ? $answer['sources'] : [];
    $webSource = 0;
    foreach ($sources as $src) {
        $kind = (string) ($src['kind'] ?? $src['type'] ?? '');
        if ($kind === KichelRagFact::TYPE_WEB) {
            $webSource++;
        }
    }
    kw4a_assert($webSource === 0, "{$label}: Quellen ohne Web", $webSource);

    $logId = KichelProtocolRepository::record($user->id, $q, $answerText, $answer);
    kw4a_assert($logId !== null && $logId > 0, "{$label}: Protokoll", $logId);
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
echo $failed === 0 ? "OK KW4a offline-strong smoke\n" : "FAILED KW4a offline-strong smoke ({$failed})\n";
exit($failed === 0 ? 0 : 1);
