<?php
declare(strict_types=1);

/**
 * KL1 — GII TOC-Auflösung + XML→§-Chunks (offline Fixtures).
 * Usage: php bin/kichel-gii-import-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

$failed = 0;
$fixDir = DG_ROOT . '/tests/fixtures/kichel';
$tocMini = $fixDir . '/gii-toc-mini.xml';
$xmlMini = $fixDir . '/gii-ustg-mini.xml';
$xmlMilog = $fixDir . '/gii-milog-mini.xml';
$xmlMilov5 = $fixDir . '/gii-milov5-mini.xml';
$xmlSgb4 = $fixDir . '/gii-sgb4-mini.xml';
$xmlSgb5 = $fixDir . '/gii-sgb5-mini.xml';

function kl1_assert(bool $ok, string $label, mixed $detail = null): void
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

kl1_assert(is_readable($tocMini), 'fixture toc readable', $tocMini);
kl1_assert(is_readable($xmlMini), 'fixture xml readable', $xmlMini);
kl1_assert(is_readable($xmlMilog), 'fixture milog xml readable', $xmlMilog);
kl1_assert(is_readable($xmlMilov5), 'fixture milov5 xml readable', $xmlMilov5);
kl1_assert(is_readable($xmlSgb4), 'fixture sgb4 xml readable', $xmlSgb4);
kl1_assert(is_readable($xmlSgb5), 'fixture sgb5 xml readable', $xmlSgb5);

// KL1a — Whitelist / TOC
$resolved = KichelGiiImporter::resolveFromTocFile($tocMini, ['AO', 'UStG', 'EStG']);
kl1_assert(count($resolved) === 3, 'toc resolves pilot 3', array_column($resolved, 'abbr'));
kl1_assert(($resolved[0]['slug'] ?? '') === 'ao_1977', 'AO slug ao_1977');
kl1_assert(str_contains((string) ($resolved[1]['link'] ?? ''), '/ustg_1980/xml.zip'), 'UStG link', $resolved[1]['link'] ?? null);
kl1_assert(str_starts_with((string) ($resolved[1]['link'] ?? ''), 'https://'), 'links https');

$withHgb = KichelGiiImporter::resolveFromTocFile($tocMini, ['HGB']);
kl1_assert(($withHgb[0]['slug'] ?? '') === 'hgb', 'optional HGB');

// MS2a — MiLoG Whitelist, Alias, Pilot unverändert
kl1_assert(KichelGiiImporter::PILOT_LAWS === ['AO', 'UStG', 'EStG'], 'pilot default unchanged');
kl1_assert(KichelGiiImporter::normalizeLawList(null) === ['AO', 'UStG', 'EStG'], 'normalize null = pilot');
kl1_assert(KichelGiiImporter::canonicalizeLawAbbr('milog') === 'MiLoG', 'alias milog→MiLoG');
kl1_assert(KichelGiiImporter::normalizeLawList(['milog']) === ['MiLoG'], 'normalize milog→MiLoG');
$withMilog = KichelGiiImporter::resolveFromTocFile($tocMini, ['MiLoG']);
kl1_assert(($withMilog[0]['slug'] ?? '') === 'milog', 'MiLoG slug milog');
kl1_assert(str_contains((string) ($withMilog[0]['title'] ?? ''), 'allgemeinen Mindestlohns'), 'MiLoG title needle');
kl1_assert(str_contains((string) ($withMilog[0]['link'] ?? ''), '/milog/xml.zip'), 'MiLoG link');
$dryMilog = KichelGiiImporter::run(['MiLoG'], $tocMini, false);
kl1_assert(($dryMilog['resolved'][0]['abbr'] ?? '') === 'MiLoG', 'dry-run MiLoG resolve');
kl1_assert(!empty($dryMilog['results'][0]['skipped_download']), 'dry-run MiLoG skips download');

// MS2b — aktuelle MiLoV5 Whitelist + Alias; Pilot weiterhin ohne MiLo*
kl1_assert(KichelGiiImporter::canonicalizeLawAbbr('milov5') === 'MiLoV5', 'alias milov5→MiLoV5');
kl1_assert(KichelGiiImporter::normalizeLawList(['MiLoV5']) === ['MiLoV5'], 'normalize MiLoV5');
kl1_assert(!in_array('MiLoV5', KichelGiiImporter::PILOT_LAWS, true), 'MiLoV5 not in pilot');
$withMilov = KichelGiiImporter::resolveFromTocFile($tocMini, ['MiLoV5']);
kl1_assert(($withMilov[0]['slug'] ?? '') === 'milov5', 'MiLoV5 slug milov5');
kl1_assert(str_contains((string) ($withMilov[0]['title'] ?? ''), 'Anpassung der Höhe des Mindestlohns'), 'MiLoV5 title needle');
kl1_assert(str_contains((string) ($withMilov[0]['link'] ?? ''), '/milov5/xml.zip'), 'MiLoV5 link');
$dryMilov = KichelGiiImporter::run(['MiLoV5'], $tocMini, false);
kl1_assert(($dryMilov['resolved'][0]['abbr'] ?? '') === 'MiLoV5', 'dry-run MiLoV5 resolve');
kl1_assert(!empty($dryMilov['results'][0]['skipped_download']), 'dry-run MiLoV5 skips download');

// MS2c — SGB IV Whitelist; Pilot ohne SGB4; Ref-Schema gii:sgb4:
kl1_assert(KichelGiiImporter::normalizeLawList(['SGB4']) === ['SGB4'], 'normalize SGB4');
kl1_assert(!in_array('SGB4', KichelGiiImporter::PILOT_LAWS, true), 'SGB4 not in pilot');
$withSgb4 = KichelGiiImporter::resolveFromTocFile($tocMini, ['SGB4']);
kl1_assert(($withSgb4[0]['slug'] ?? '') === 'sgb_4', 'SGB4 slug sgb_4');
kl1_assert(str_contains((string) ($withSgb4[0]['title'] ?? ''), 'Viertes Buch'), 'SGB4 title needle');
kl1_assert(str_contains((string) ($withSgb4[0]['link'] ?? ''), '/sgb_4/xml.zip'), 'SGB4 link');
$drySgb4 = KichelGiiImporter::run(['SGB4'], $tocMini, false);
kl1_assert(($drySgb4['resolved'][0]['abbr'] ?? '') === 'SGB4', 'dry-run SGB4 resolve');
kl1_assert(!empty($drySgb4['results'][0]['skipped_download']), 'dry-run SGB4 skips download');

// MS2d — SGB V Whitelist; Pilot ohne SGB5; Ref-Schema gii:sgb5:
kl1_assert(KichelGiiImporter::normalizeLawList(['SGB5']) === ['SGB5'], 'normalize SGB5');
kl1_assert(!in_array('SGB5', KichelGiiImporter::PILOT_LAWS, true), 'SGB5 not in pilot');
$withSgb5 = KichelGiiImporter::resolveFromTocFile($tocMini, ['SGB5']);
kl1_assert(($withSgb5[0]['slug'] ?? '') === 'sgb_5', 'SGB5 slug sgb_5');
kl1_assert(str_contains((string) ($withSgb5[0]['title'] ?? ''), 'Fünftes Buch'), 'SGB5 title needle');
kl1_assert(str_contains((string) ($withSgb5[0]['link'] ?? ''), '/sgb_5/xml.zip'), 'SGB5 link');
$drySgb5 = KichelGiiImporter::run(['SGB5'], $tocMini, false);
kl1_assert(($drySgb5['resolved'][0]['abbr'] ?? '') === 'SGB5', 'dry-run SGB5 resolve');
kl1_assert(!empty($drySgb5['results'][0]['skipped_download']), 'dry-run SGB5 skips download');

$threw = false;
try {
    KichelGiiImporter::normalizeLawList(['BGB']);
} catch (InvalidArgumentException $e) {
    $threw = true;
}
kl1_assert($threw, 'unknown law rejected');

// KL1b — Parser
$fetched = '2026-11-27T12:00:00+00:00';
$chunks = KichelGiiXmlParser::parseFile($xmlMini, 'UStG', 'ustg_1980', $fetched);
kl1_assert($chunks !== [], 'chunks non-empty', count($chunks));

$refs = array_column($chunks, 'source_ref');
kl1_assert(in_array('gii:ustg:§1b', $refs, true) || (bool) array_filter($refs, static fn ($r) => str_starts_with((string) $r, 'gii:ustg:§1b')), 'has §1b ref', $refs);

$oneB = null;
foreach ($chunks as $c) {
    if (($c['enbez'] ?? '') === '§ 1b') {
        $oneB = $c;
        break;
    }
}
kl1_assert($oneB !== null, '§ 1b chunk exists');
kl1_assert(($oneB['type'] ?? '') === KichelRagFact::TYPE_STATUTE, 'type statute');
kl1_assert(($oneB['source_label'] ?? '') === 'GII UStG', 'source_label');
kl1_assert(str_contains((string) ($oneB['body'] ?? ''), 'innergemeinschaftlicher Erwerb') || str_contains((string) ($oneB['body'] ?? ''), 'Innergemeinschaftlicher Erwerb') || str_contains(mb_strtolower((string) ($oneB['body'] ?? ''), 'UTF-8'), 'fahrzeug'), '§1b body has content');
kl1_assert(($oneB['href'] ?? null) === 'https://www.gesetze-im-internet.de/ustg_1980/__1b.html', 'href §1b', $oneB['href'] ?? null);
kl1_assert(str_contains((string) ($oneB['body'] ?? ''), 'konsolidiert GII'), 'standhinweis in body');

$hasAbsSplit = false;
foreach ($chunks as $c) {
    if (($c['enbez'] ?? '') === '§ 1b' && ($c['absatz'] ?? null) !== null) {
        $hasAbsSplit = true;
        break;
    }
}
kl1_assert($hasAbsSplit, '§ 1b split into Absätze');

kl1_assert(KichelGiiXmlParser::isChunkableEnbez('§ 19'), 'chunkable §');
kl1_assert(KichelGiiXmlParser::isChunkableEnbez('Anlage 1'), 'chunkable Anlage');
kl1_assert(!KichelGiiXmlParser::isChunkableEnbez('Inhaltsübersicht'), 'skip Inhaltsübersicht');
kl1_assert(!KichelGiiXmlParser::isChunkableEnbez(''), 'skip empty enbez');

// KL1c — writeChunks + CLI offline
$written = KichelGiiImporter::writeChunks('UStG', $chunks, [
    'slug' => 'ustg_1980',
    'mode' => 'selftest',
    'fetched_at' => $fetched,
]);
kl1_assert(is_readable($written['jsonl']), 'jsonl written', $written['jsonl']);
kl1_assert(is_readable($written['manifest']), 'manifest written');
$lines = file($written['jsonl'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
kl1_assert(count($lines) === count($chunks), 'jsonl line count', count($lines));
$first = json_decode((string) $lines[0], true);
kl1_assert(is_array($first) && ($first['type'] ?? '') === 'statute', 'jsonl first statute');

$manifest = json_decode((string) file_get_contents($written['manifest']), true);
kl1_assert(is_array($manifest) && (int) ($manifest['chunk_count'] ?? 0) === count($chunks), 'manifest count');

// dry-run gegen Mini-TOC
$dry = KichelGiiImporter::run(['UStG'], $tocMini, false);
kl1_assert(($dry['resolved'][0]['abbr'] ?? '') === 'UStG', 'dry-run resolve');
kl1_assert(!empty($dry['results'][0]['skipped_download']), 'dry-run skips download');

// MS2a — Offline-Parse MiLoG → statute + gii:milog:…
$milogChunks = KichelGiiImporter::importLawFromXmlFile($xmlMilog, 'MiLoG', 'milog', $fetched);
kl1_assert($milogChunks !== [], 'milog chunks non-empty', count($milogChunks));
$milogRefs = array_column($milogChunks, 'source_ref');
$hasMilogRef = (bool) array_filter($milogRefs, static fn ($r) => str_starts_with((string) $r, 'gii:milog:'));
kl1_assert($hasMilogRef, 'milog source_ref gii:milog:…', $milogRefs);
$milogOne = null;
foreach ($milogChunks as $c) {
    if (($c['enbez'] ?? '') === '§ 1') {
        $milogOne = $c;
        break;
    }
}
kl1_assert($milogOne !== null, 'MiLoG § 1 chunk exists');
kl1_assert(($milogOne['type'] ?? '') === KichelRagFact::TYPE_STATUTE, 'MiLoG type statute');
kl1_assert(($milogOne['source_label'] ?? '') === 'GII MiLoG', 'MiLoG source_label');
kl1_assert(str_contains(mb_strtolower((string) ($milogOne['body'] ?? ''), 'UTF-8'), 'mindestlohn'), 'MiLoG §1 body');

// MS2b — Offline-Parse MiLoV5 → Betrag in statute-Fact
$milovChunks = KichelGiiImporter::importLawFromXmlFile($xmlMilov5, 'MiLoV5', 'milov5', $fetched);
kl1_assert($milovChunks !== [], 'milov5 chunks non-empty', count($milovChunks));
$milovRefs = array_column($milovChunks, 'source_ref');
$hasMilovRef = (bool) array_filter($milovRefs, static fn ($r) => str_starts_with((string) $r, 'gii:milov5:'));
kl1_assert($hasMilovRef, 'milov5 source_ref gii:milov5:…', $milovRefs);
$milovOne = null;
foreach ($milovChunks as $c) {
    if (($c['enbez'] ?? '') === '§ 1') {
        $milovOne = $c;
        break;
    }
}
kl1_assert($milovOne !== null, 'MiLoV5 § 1 chunk exists');
kl1_assert(($milovOne['type'] ?? '') === KichelRagFact::TYPE_STATUTE, 'MiLoV5 type statute');
kl1_assert(str_contains((string) ($milovOne['body'] ?? ''), '13,90'), 'MiLoV5 Betrag 13,90 in body');
kl1_assert(str_contains((string) ($milovOne['body'] ?? ''), 'Euro'), 'MiLoV5 Euro in body');

// MS2c — Offline-Parse SGB4 → Meldepflicht / Beitragsmaßstab, Ref gii:sgb4:
$sgb4Chunks = KichelGiiImporter::importLawFromXmlFile($xmlSgb4, 'SGB4', 'sgb_4', $fetched);
kl1_assert($sgb4Chunks !== [], 'sgb4 chunks non-empty', count($sgb4Chunks));
$sgb4Refs = array_column($sgb4Chunks, 'source_ref');
$hasSgb4Ref = (bool) array_filter($sgb4Refs, static fn ($r) => str_starts_with((string) $r, 'gii:sgb4:'));
kl1_assert($hasSgb4Ref, 'sgb4 source_ref gii:sgb4:…', $sgb4Refs);
$sgb4Melde = null;
$sgb4Beitrag = null;
foreach ($sgb4Chunks as $c) {
    if (($c['enbez'] ?? '') === '§ 28a') {
        $sgb4Melde = $c;
    }
    if (($c['enbez'] ?? '') === '§ 21') {
        $sgb4Beitrag = $c;
    }
}
kl1_assert($sgb4Melde !== null, 'SGB4 § 28a Meldepflicht exists');
kl1_assert(($sgb4Melde['type'] ?? '') === KichelRagFact::TYPE_STATUTE, 'SGB4 Meldepflicht statute');
kl1_assert(str_contains(mb_strtolower((string) ($sgb4Melde['body'] ?? ''), 'UTF-8'), 'melde'), 'SGB4 Meldepflicht body');
kl1_assert($sgb4Beitrag !== null, 'SGB4 § 21 Bemessung exists');
$sgb4BeitragBody = mb_strtolower((string) ($sgb4Beitrag['body'] ?? ''), 'UTF-8');
kl1_assert(
    str_contains($sgb4BeitragBody, 'beiträge') || str_contains($sgb4BeitragBody, 'bemessung'),
    'SGB4 Beitragsmaßstab body'
);

// MS2d — Offline-Parse SGB5 → Krankenkasse / Versicherungspflicht, Ref gii:sgb5:
$sgb5Chunks = KichelGiiImporter::importLawFromXmlFile($xmlSgb5, 'SGB5', 'sgb_5', $fetched);
kl1_assert($sgb5Chunks !== [], 'sgb5 chunks non-empty', count($sgb5Chunks));
$sgb5Refs = array_column($sgb5Chunks, 'source_ref');
$hasSgb5Ref = (bool) array_filter($sgb5Refs, static fn ($r) => str_starts_with((string) $r, 'gii:sgb5:'));
kl1_assert($hasSgb5Ref, 'sgb5 source_ref gii:sgb5:…', $sgb5Refs);
$sgb5Kasse = null;
$sgb5Pflicht = null;
foreach ($sgb5Chunks as $c) {
    if (($c['enbez'] ?? '') === '§ 4') {
        $sgb5Kasse = $c;
    }
    if (($c['enbez'] ?? '') === '§ 5') {
        $sgb5Pflicht = $c;
    }
}
kl1_assert($sgb5Kasse !== null, 'SGB5 § 4 Krankenkassen exists');
kl1_assert(($sgb5Kasse['type'] ?? '') === KichelRagFact::TYPE_STATUTE, 'SGB5 Krankenkassen statute');
kl1_assert(str_contains(mb_strtolower((string) ($sgb5Kasse['body'] ?? ''), 'UTF-8'), 'krankenkasse'), 'SGB5 Krankenkassen body');
kl1_assert($sgb5Pflicht !== null, 'SGB5 § 5 Versicherungspflicht exists');
kl1_assert(str_contains(mb_strtolower((string) ($sgb5Pflicht['body'] ?? ''), 'UTF-8'), 'versicherungspflicht'), 'SGB5 Versicherungspflicht body');

if ($failed > 0) {
    echo "FAILED: {$failed}\n";
    exit(1);
}
echo "OK KL1+MS2a–d selftest\n";
exit(0);
