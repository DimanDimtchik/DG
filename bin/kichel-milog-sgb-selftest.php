<?php
declare(strict_types=1);

/**
 * MS3b — MiLoG / MiLoV5 / SGB IV–V: Parser + Index + Retriever (offline Fixtures).
 * Usage: php bin/kichel-milog-sgb-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

$failed = 0;
$fixDir = DG_ROOT . '/tests/fixtures/kichel';
$xmlMilog = $fixDir . '/gii-milog-mini.xml';
$xmlMilov5 = $fixDir . '/gii-milov5-mini.xml';
$xmlSgb4 = $fixDir . '/gii-sgb4-mini.xml';
$xmlSgb5 = $fixDir . '/gii-sgb5-mini.xml';
$workDir = sys_get_temp_dir() . '/kichel-ms3b-' . bin2hex(random_bytes(4));
$fetched = '2026-12-03T12:00:00+00:00';
$adminRole = (string) App::config('roles.admin', 'administrator');
$user = new User(1, 'admin', 'Administrator', '', [$adminRole], true);

function ms3b_assert(bool $ok, string $label, mixed $detail = null): void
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

/**
 * @param list<array<string, mixed>> $chunks
 */
function ms3b_write_jsonl(string $path, array $chunks, string $law): void
{
    $fh = fopen($path, 'wb');
    if ($fh === false) {
        throw new RuntimeException('jsonl open ' . $path);
    }
    foreach ($chunks as $c) {
        fwrite($fh, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    }
    fclose($fh);
    $manifest = preg_replace('/\.jsonl$/', '.manifest.json', $path) ?: ($path . '.manifest.json');
    file_put_contents($manifest, json_encode([
        'law' => $law,
        'chunk_count' => count($chunks),
        'source' => 'fixture-ms3b',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

try {
    if (!is_dir($workDir) && !mkdir($workDir, 0775, true) && !is_dir($workDir)) {
        throw new RuntimeException('workDir');
    }

    ms3b_assert(is_readable($xmlMilog), 'fixture milog readable');
    ms3b_assert(is_readable($xmlMilov5), 'fixture milov5 readable');
    ms3b_assert(is_readable($xmlSgb4), 'fixture sgb4 readable');
    ms3b_assert(is_readable($xmlSgb5), 'fixture sgb5 readable');

    // --- Parser ---
    $milogChunks = KichelGiiImporter::importLawFromXmlFile($xmlMilog, 'MiLoG', 'milog', $fetched);
    $milovChunks = KichelGiiImporter::importLawFromXmlFile($xmlMilov5, 'MiLoV5', 'milov5', $fetched);
    $sgb4Chunks = KichelGiiImporter::importLawFromXmlFile($xmlSgb4, 'SGB4', 'sgb_4', $fetched);
    $sgb5Chunks = KichelGiiImporter::importLawFromXmlFile($xmlSgb5, 'SGB5', 'sgb_5', $fetched);

    ms3b_assert($milogChunks !== [], 'parser milog chunks', count($milogChunks));
    ms3b_assert($milovChunks !== [], 'parser milov5 chunks', count($milovChunks));
    ms3b_assert($sgb4Chunks !== [], 'parser sgb4 chunks', count($sgb4Chunks));
    ms3b_assert($sgb5Chunks !== [], 'parser sgb5 chunks', count($sgb5Chunks));

    $milogRefs = array_column($milogChunks, 'source_ref');
    $milovRefs = array_column($milovChunks, 'source_ref');
    $sgb4Refs = array_column($sgb4Chunks, 'source_ref');
    $sgb5Refs = array_column($sgb5Chunks, 'source_ref');

    ms3b_assert(
        (bool) array_filter($milogRefs, static fn ($r) => str_starts_with((string) $r, 'gii:milog:')),
        'parser milog refs',
        $milogRefs
    );
    ms3b_assert(
        (bool) array_filter($milovRefs, static fn ($r) => str_starts_with((string) $r, 'gii:milov5:')),
        'parser milov5 refs',
        $milovRefs
    );
    ms3b_assert(
        (bool) array_filter($sgb4Refs, static fn ($r) => str_starts_with((string) $r, 'gii:sgb4:')),
        'parser sgb4 refs',
        $sgb4Refs
    );
    ms3b_assert(
        (bool) array_filter($sgb5Refs, static fn ($r) => str_starts_with((string) $r, 'gii:sgb5:')),
        'parser sgb5 refs',
        $sgb5Refs
    );

    $milogOne = null;
    $milogThree = null;
    foreach ($milogChunks as $c) {
        if (($c['enbez'] ?? '') === '§ 1' && $milogOne === null) {
            $milogOne = $c;
        }
        if (($c['enbez'] ?? '') === '§ 3') {
            $milogThree = $c;
        }
    }
    ms3b_assert($milogOne !== null && ($milogOne['type'] ?? '') === KichelRagFact::TYPE_STATUTE, 'parser MiLoG §1 statute');
    ms3b_assert(
        str_contains(mb_strtolower((string) ($milogOne['body'] ?? ''), 'UTF-8'), 'mindestlohn'),
        'parser MiLoG §1 body'
    );
    ms3b_assert($milogThree !== null, 'parser MiLoG §3 exists');
    ms3b_assert(
        str_contains(mb_strtolower((string) ($milogThree['body'] ?? ''), 'UTF-8'), 'unabdingbar')
            || str_contains(mb_strtolower((string) ($milogThree['body'] ?? ''), 'UTF-8'), 'unwirksam'),
        'parser MiLoG §3 Unabdingbarkeit'
    );

    $milovOne = null;
    foreach ($milovChunks as $c) {
        if (($c['enbez'] ?? '') === '§ 1') {
            $milovOne = $c;
            break;
        }
    }
    ms3b_assert($milovOne !== null, 'parser MiLoV5 §1 exists');
    ms3b_assert(
        str_contains((string) ($milovOne['body'] ?? ''), '13,90')
            && str_contains((string) ($milovOne['body'] ?? ''), 'Euro'),
        'parser MiLoV5 Betrag'
    );

    // --- Index ---
    ms3b_write_jsonl($workDir . '/milog.jsonl', $milogChunks, 'MiLoG');
    ms3b_write_jsonl($workDir . '/milov5.jsonl', $milovChunks, 'MiLoV5');
    ms3b_write_jsonl($workDir . '/sgb4.jsonl', $sgb4Chunks, 'SGB4');
    ms3b_write_jsonl($workDir . '/sgb5.jsonl', $sgb5Chunks, 'SGB5');

    KichelStatuteIndex::reset();
    $loaded = KichelStatuteIndex::loadFromDir($workDir);
    $expected = count($milogChunks) + count($milovChunks) + count($sgb4Chunks) + count($sgb5Chunks);
    ms3b_assert(count($loaded) === $expected, 'index load all four', [count($loaded), $expected]);

    $hitsUnab = KichelStatuteIndex::searchQuery('Unabdingbarkeit Mindestlohn Vereinbarung', 5, $workDir);
    ms3b_assert($hitsUnab !== [], 'index Unabdingbarkeit hits');
    $topUnabRef = (string) ($hitsUnab[0]['chunk']['source_ref'] ?? '');
    ms3b_assert(str_starts_with($topUnabRef, 'gii:milog:'), 'index Unabdingbarkeit → milog', $topUnabRef);

    $hitsMilog1 = KichelStatuteIndex::searchQuery('§ 1 MiLoG Anspruch Mindestlohn', 5, $workDir);
    ms3b_assert($hitsMilog1 !== [], 'index §1 MiLoG hits');
    $topMilog1Ref = (string) ($hitsMilog1[0]['chunk']['source_ref'] ?? '');
    ms3b_assert(str_starts_with($topMilog1Ref, 'gii:milog:'), 'index §1 MiLoG → milog', $topMilog1Ref);

    // Mit MiLoG+MiLoV im Index: Betrag oft in Top-N (nicht immer Platz 1) — MS6: MiLoV und/oder MiLoG
    $hitsEuro = KichelStatuteIndex::searchQuery('Höhe Mindestlohn Euro', 5, $workDir);
    ms3b_assert($hitsEuro !== [], 'index Mindestlohn Euro hits');
    $milovAmong = null;
    foreach ($hitsEuro as $h) {
        $ref = (string) ($h['chunk']['source_ref'] ?? '');
        if (str_starts_with($ref, 'gii:milov5:')) {
            $milovAmong = $h;
            break;
        }
    }
    ms3b_assert($milovAmong !== null, 'index Mindestlohn Euro hat milov5 in Top-N', array_map(
        static fn ($h) => $h['chunk']['source_ref'] ?? '',
        $hitsEuro
    ));
    $milovBody = (string) ($milovAmong['chunk']['body'] ?? '');
    ms3b_assert(
        str_contains($milovBody, '13,90') || str_contains($milovBody, '14,60'),
        'index milov5 Betrag in hit'
    );

    $hitsBetrag = KichelStatuteIndex::searchQuery('gesetzlicher Mindestlohn Euro brutto Zeitstunde 2026', 5, $workDir);
    ms3b_assert($hitsBetrag !== [], 'index Betragsfrage hits');
    ms3b_assert(
        (int) ($hitsBetrag[0]['score'] ?? 0) >= 8,
        'index Betragsfrage score ≥ statute-min',
        $hitsBetrag[0]['score'] ?? null
    );

    $hitsMelde = KichelStatuteIndex::searchQuery('Meldepflicht Arbeitgeber Einzugsstelle', 5, $workDir);
    ms3b_assert($hitsMelde !== [], 'index Meldepflicht hits');
    ms3b_assert(
        str_starts_with((string) ($hitsMelde[0]['chunk']['source_ref'] ?? ''), 'gii:sgb4:'),
        'index Meldepflicht → sgb4',
        $hitsMelde[0]['chunk']['source_ref'] ?? null
    );

    $hitsKv = KichelStatuteIndex::searchQuery('Versicherungspflicht Beschäftigte Krankenkasse', 5, $workDir);
    ms3b_assert($hitsKv !== [], 'index Versicherungspflicht hits');
    ms3b_assert(
        str_starts_with((string) ($hitsKv[0]['chunk']['source_ref'] ?? ''), 'gii:sgb5:'),
        'index Versicherungspflicht → sgb5',
        $hitsKv[0]['chunk']['source_ref'] ?? null
    );

    $facts = KichelStatuteIndex::factsFromHits($hitsEuro);
    ms3b_assert($facts !== [] && ($facts[0]['type'] ?? '') === KichelRagFact::TYPE_STATUTE, 'index facts statute');

    // --- Retriever ---
    KichelStatuteIndex::setDirOverride($workDir);
    ms3b_assert(KichelRetriever::isStatuteEnabled(), 'retriever statute enabled');

    // LegalPages darf Melde-/Versicherungspflicht nicht als Website-Pflichtseiten kapern
    ms3b_assert(
        KichelLegalPages::tryAnswer('Versicherungspflicht Krankenversicherung', KichelKnowledge::tokenize('Versicherungspflicht Krankenversicherung')) === null,
        'LegalPages ignores Versicherungspflicht'
    );
    ms3b_assert(
        KichelLegalPages::tryAnswer('Meldepflicht Arbeitgeber', KichelKnowledge::tokenize('Meldepflicht Arbeitgeber')) === null,
        'LegalPages ignores Meldepflicht'
    );

    // MS6-Alltagsfrage: Hint mindestlohn → milog/milov5 (ohne Abkürzung in der Query)
    $packAlltag = KichelRetriever::retrieve($user, 'Wie hoch ist der gesetzliche Mindestlohn?');
    ms3b_assert(($packAlltag['path'] ?? '') === 'candidates', 'retriever Alltag path candidates', $packAlltag['path'] ?? null);
    $statuteAlltag = null;
    foreach ($packAlltag['facts'] ?? [] as $f) {
        if (($f['type'] ?? '') !== KichelRagFact::TYPE_STATUTE) {
            continue;
        }
        $ref = (string) ($f['source_ref'] ?? '');
        if (str_starts_with($ref, 'gii:milov5:') || str_starts_with($ref, 'gii:milog:')) {
            $statuteAlltag = $f;
            break;
        }
    }
    ms3b_assert($statuteAlltag !== null, 'retriever Alltag milov5 oder milog', array_map(
        static fn (array $f): string => (string) (($f['type'] ?? '') . ':' . ($f['source_ref'] ?? '')),
        $packAlltag['facts'] ?? []
    ));

    // Betragsfrage: genug Tokens für Score ≥ STATUTE_MIN_SCORE; MiLoV und/oder MiLoG
    $packBetrag = KichelRetriever::retrieve($user, 'gesetzlicher Mindestlohn Euro brutto Zeitstunde 2026');
    ms3b_assert(($packBetrag['path'] ?? '') === 'candidates', 'retriever Betrag path candidates', $packBetrag['path'] ?? null);
    $typesBetrag = array_map(static fn (array $f): string => (string) ($f['type'] ?? ''), $packBetrag['facts'] ?? []);
    ms3b_assert(in_array(KichelRagFact::TYPE_STATUTE, $typesBetrag, true), 'retriever Betrag has statute', $typesBetrag);
    $statuteBetragMilov = null;
    $statuteBetragAny = null;
    foreach ($packBetrag['facts'] ?? [] as $f) {
        if (($f['type'] ?? '') !== KichelRagFact::TYPE_STATUTE) {
            continue;
        }
        $ref = (string) ($f['source_ref'] ?? '');
        if ($statuteBetragAny === null && (str_starts_with($ref, 'gii:milov5:') || str_starts_with($ref, 'gii:milog:'))) {
            $statuteBetragAny = $f;
        }
        if (str_starts_with($ref, 'gii:milov5:')) {
            $statuteBetragMilov = $f;
        }
    }
    ms3b_assert($statuteBetragAny !== null, 'retriever Betrag milov5 oder milog', $typesBetrag);
    if ($statuteBetragMilov !== null) {
        ms3b_assert(
            str_contains((string) ($statuteBetragMilov['body'] ?? ''), '13,90')
                || str_contains((string) ($statuteBetragMilov['body'] ?? ''), '14,60')
                || str_contains((string) ($statuteBetragMilov['body'] ?? ''), 'Euro'),
            'retriever milov5 Betrag body'
        );
    }

    $packMilog = KichelRetriever::retrieve($user, 'Was regelt § 1 MiLoG zum Anspruch auf Mindestlohn?');
    $statuteMilog = null;
    $laborMilogBeside = null;
    foreach ($packMilog['facts'] ?? [] as $f) {
        if (($f['type'] ?? '') === KichelRagFact::TYPE_STATUTE
            && str_starts_with((string) ($f['source_ref'] ?? ''), 'gii:milog:')) {
            $statuteMilog = $f;
        }
        if (($f['source_ref'] ?? '') === 'labor:labor-milog') {
            $laborMilogBeside = $f;
        }
    }
    ms3b_assert($statuteMilog !== null, 'retriever §1 MiLoG fact');
    ms3b_assert(str_starts_with((string) ($statuteMilog['source_label'] ?? ''), 'GII'), 'retriever MiLoG label');
    // MS4a: Normfrage behält Statute; Kurztext darf mitlaufen, ersetzt die Norm nicht
    ms3b_assert($statuteMilog !== null, 'MS4a Normfrage Statute bleibt');
    if ($laborMilogBeside !== null) {
        ms3b_assert(
            !preg_match('/\b\d{1,2}[,.]\d\s*%|\b\d{1,2}\s*%/', (string) ($laborMilogBeside['body'] ?? '')),
            'MS4a labor-milog ohne %-Hardcode neben Statute'
        );
    }

    $packKv = KichelRetriever::retrieve($user, 'Was ist Versicherungspflicht in der gesetzlichen Krankenversicherung?');
    ms3b_assert(($packKv['path'] ?? '') !== 'legal', 'retriever KV nicht LegalPages', $packKv['path'] ?? null);
    $statuteKv = null;
    foreach ($packKv['facts'] ?? [] as $f) {
        if (($f['type'] ?? '') === KichelRagFact::TYPE_STATUTE
            && str_starts_with((string) ($f['source_ref'] ?? ''), 'gii:sgb5:')) {
            $statuteKv = $f;
            break;
        }
    }
    ms3b_assert($statuteKv !== null, 'retriever Versicherungspflicht sgb5 fact', array_map(
        static fn (array $f): string => (string) (($f['type'] ?? '') . ':' . ($f['source_ref'] ?? '')),
        $packKv['facts'] ?? []
    ));
    $kvBody = mb_strtolower((string) ($statuteKv['body'] ?? ''), 'UTF-8');
    ms3b_assert(
        !preg_match('/\b\d{1,2}[,.]\d\s*%|\b\d{1,2}\s*%/', $kvBody),
        'retriever KV ohne Fantasie-%',
        $statuteKv['body'] ?? null
    );

    $packMelde = KichelRetriever::retrieve($user, 'Meldepflicht Arbeitgeber Einzugsstelle SGB4');
    ms3b_assert(($packMelde['path'] ?? '') !== 'legal', 'retriever Meldepflicht nicht LegalPages', $packMelde['path'] ?? null);
    $statuteMelde = null;
    foreach ($packMelde['facts'] ?? [] as $f) {
        if (($f['type'] ?? '') === KichelRagFact::TYPE_STATUTE
            && str_starts_with((string) ($f['source_ref'] ?? ''), 'gii:sgb4:')) {
            $statuteMelde = $f;
            break;
        }
    }
    ms3b_assert($statuteMelde !== null, 'retriever Meldepflicht sgb4 fact');

    $packNonsense = KichelRetriever::retrieve($user, 'xyzzy-qwerty-kein-gesetz-foobar');
    $topNonsenseStatute = ($packNonsense['facts'][0]['type'] ?? '') === KichelRagFact::TYPE_STATUTE
        && (
            str_starts_with((string) ($packNonsense['facts'][0]['source_ref'] ?? ''), 'gii:milog:')
            || str_starts_with((string) ($packNonsense['facts'][0]['source_ref'] ?? ''), 'gii:milov5:')
            || str_starts_with((string) ($packNonsense['facts'][0]['source_ref'] ?? ''), 'gii:sgb4:')
            || str_starts_with((string) ($packNonsense['facts'][0]['source_ref'] ?? ''), 'gii:sgb5:')
        );
    // Leerfall / schwache Treffer ok — aber kein erfundener %-Satz in Top-statute
    if ($topNonsenseStatute) {
        $nBody = (string) ($packNonsense['facts'][0]['body'] ?? '');
        ms3b_assert(
            !preg_match('/\b\d{1,2}[,.]\d\s*%|\b\d{1,2}\s*%/', $nBody),
            'retriever nonsense ohne Fantasie-%'
        );
    } else {
        ms3b_assert(true, 'retriever nonsense kein erzwungenes MiLo/SGB-Top');
    }
} finally {
    KichelStatuteIndex::setDirOverride(null);
    KichelStatuteIndex::reset();
    foreach (glob($workDir . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($workDir);
}

if ($failed > 0) {
    echo "FAILED: {$failed}\n";
    exit(1);
}
echo "OK MS3b milog-sgb selftest\n";
exit(0);
