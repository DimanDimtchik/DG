<?php
declare(strict_types=1);

/**
 * MS6 — Dev-Smoke MiLoG/MiLoV/SGB gegen Live-Storage (ganz-om.de).
 *
 * Usage: php bin/kichel-milog-ms6-smoke.php
 */
define('DG_ROOT', dirname(__DIR__));
require DG_ROOT . '/bootstrap.php';

$failed = 0;
$report = [];

function ms6_assert(bool $ok, string $label, mixed $detail = null): void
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

function ms6_statute_refs(array $facts): array
{
    $refs = [];
    foreach ($facts as $f) {
        if (($f['type'] ?? '') !== KichelRagFact::TYPE_STATUTE) {
            continue;
        }
        $refs[] = (string) ($f['source_ref'] ?? '');
    }

    return $refs;
}

function ms6_has_fantasy_pct(string $body): bool
{
    return (bool) preg_match('/\b\d{1,2}[,.]\d\s*%|\b\d{1,2}\s*%/', $body);
}

$user = UserRepository::findById(1);
if (!$user) {
    fwrite(STDERR, "FAIL: kein User id=1\n");
    exit(1);
}

KichelStatuteIndex::reset();
ms6_assert(KichelRetriever::isStatuteEnabled(), 'statute index enabled');

$chunkCounts = [];
foreach (['milog' => 'MiLoG', 'milov5' => 'MiLoV5', 'sgb4' => 'SGB4', 'sgb5' => 'SGB5'] as $file => $law) {
    $manifestPath = KichelGiiImporter::baseDir() . '/' . $file . '.manifest.json';
    $manifest = is_readable($manifestPath)
        ? json_decode((string) file_get_contents($manifestPath), true)
        : null;
    $count = (int) ($manifest['chunk_count'] ?? 0);
    $chunkCounts[$law] = $count;
    ms6_assert($count > 0, "manifest {$law} chunks>0", $count);
}

// Probe 1: Mindestlohn-Betrag
$q1 = 'Wie hoch ist der gesetzliche Mindestlohn?';
$a1 = KichelAssistant::answer($user, $q1);
$r1 = KichelRetriever::retrieve($user, $q1);
$refs1 = ms6_statute_refs($r1['facts'] ?? []);
$hasMilovOrMilog = false;
foreach ($refs1 as $ref) {
    if (str_starts_with($ref, 'gii:milov5:') || str_starts_with($ref, 'gii:milog:')) {
        $hasMilovOrMilog = true;
        break;
    }
}
$sources1 = $a1['sources'] ?? $a1['facts'] ?? [];
ms6_assert($hasMilovOrMilog, 'probe Mindestlohn: statute milov5/milog', $refs1);
ms6_assert(($r1['path'] ?? '') === 'candidates', 'probe Mindestlohn: path candidates', $r1['path'] ?? null);
ms6_assert(is_array($sources1), 'probe Mindestlohn: answer hat Quellenstruktur');

$log1 = KichelProtocolRepository::record($user->id, $q1, (string) ($a1['answer'] ?? ''), $a1);
ms6_assert($log1 !== null && $log1 > 0, 'probe Mindestlohn: Protokoll log_id', $log1);

// Probe 2: § 1 MiLoG
$q2 = 'Was regelt § 1 MiLoG?';
$a2 = KichelAssistant::answer($user, $q2);
$r2 = KichelRetriever::retrieve($user, $q2);
$refs2 = ms6_statute_refs($r2['facts'] ?? []);
$hasMilog = false;
foreach ($refs2 as $ref) {
    if (str_starts_with($ref, 'gii:milog:')) {
        $hasMilog = true;
        break;
    }
}
ms6_assert($hasMilog, 'probe §1 MiLoG: statute milog', $refs2);
$log2 = KichelProtocolRepository::record($user->id, $q2, (string) ($a2['answer'] ?? ''), $a2);
ms6_assert($log2 !== null && $log2 > 0, 'probe §1 MiLoG: Protokoll', $log2);

// Probe 3: Versicherungspflicht KV — kein Fantasie-%
$q3 = 'Was ist Versicherungspflicht in der KV?';
$a3 = KichelAssistant::answer($user, $q3);
$r3 = KichelRetriever::retrieve($user, $q3);
ms6_assert(($r3['path'] ?? '') !== 'legal', 'probe KV: nicht LegalPages', $r3['path'] ?? null);
$hasSgb5OrLabor = false;
$bodies = [];
foreach ($r3['facts'] ?? [] as $f) {
    $ref = (string) ($f['source_ref'] ?? '');
    $type = (string) ($f['type'] ?? '');
    $body = (string) ($f['body'] ?? '');
    $bodies[] = $body;
    if ($type === KichelRagFact::TYPE_STATUTE && str_starts_with($ref, 'gii:sgb5:')) {
        $hasSgb5OrLabor = true;
    }
    if ($ref === 'labor:labor-sv') {
        $hasSgb5OrLabor = true;
    }
    ms6_assert(!ms6_has_fantasy_pct($body), 'probe KV: kein Fantasie-% in Fact', [
        'ref' => $ref,
        'snippet' => mb_substr($body, 0, 120),
    ]);
}
ms6_assert($hasSgb5OrLabor, 'probe KV: sgb5 oder labor-sv', ms6_statute_refs($r3['facts'] ?? []));
$answerBody3 = (string) ($a3['answer'] ?? '');
ms6_assert(!ms6_has_fantasy_pct($answerBody3), 'probe KV: Antwort ohne Fantasie-%', mb_substr($answerBody3, 0, 200));
$log3 = KichelProtocolRepository::record($user->id, $q3, $answerBody3, $a3);
ms6_assert($log3 !== null && $log3 > 0, 'probe KV: Protokoll', $log3);

// Probe 4: Nonsense — kein erfundener §
$q4 = 'xyzzy-qwerty-kein-gesetz-foobar';
$a4 = KichelAssistant::answer($user, $q4);
$r4 = KichelRetriever::retrieve($user, $q4);
$top = $r4['facts'][0] ?? null;
$topForced = false;
if (is_array($top) && ($top['type'] ?? '') === KichelRagFact::TYPE_STATUTE) {
    $ref = (string) ($top['source_ref'] ?? '');
    $topForced = str_starts_with($ref, 'gii:milog:')
        || str_starts_with($ref, 'gii:milov5:')
        || str_starts_with($ref, 'gii:sgb4:')
        || str_starts_with($ref, 'gii:sgb5:');
}
if ($topForced) {
    ms6_assert(!ms6_has_fantasy_pct((string) ($top['body'] ?? '')), 'probe nonsense: Top-statute ohne Fantasie-%');
} else {
    ms6_assert(true, 'probe nonsense: kein erzwungenes MiLo/SGB-Top');
}
$log4 = KichelProtocolRepository::record($user->id, $q4, (string) ($a4['answer'] ?? ''), $a4);
ms6_assert($log4 !== null && $log4 > 0, 'probe nonsense: Protokoll', $log4);

$summary = [
    'ok' => $failed === 0,
    'failed' => $failed,
    'chunk_counts' => $chunkCounts,
    'protocol_ids' => array_filter([$log1 ?? null, $log2 ?? null, $log3 ?? null, $log4 ?? null]),
    'checks' => $report,
];
echo json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
echo $failed === 0 ? "OK MS6 milog-sgb smoke\n" : "FAILED MS6 milog-sgb smoke ({$failed})\n";
exit($failed === 0 ? 0 : 1);
