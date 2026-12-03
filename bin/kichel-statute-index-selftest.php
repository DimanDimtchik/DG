<?php
declare(strict_types=1);

/**
 * KL2 — JSONL laden + Volltext-Suche (offline Fixtures).
 * Usage: php bin/kichel-statute-index-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

$failed = 0;
$xmlMini = DG_ROOT . '/tests/fixtures/kichel/gii-ustg-mini.xml';
$xmlMilov5 = DG_ROOT . '/tests/fixtures/kichel/gii-milov5-mini.xml';
$xmlSgb4 = DG_ROOT . '/tests/fixtures/kichel/gii-sgb4-mini.xml';
$xmlSgb5 = DG_ROOT . '/tests/fixtures/kichel/gii-sgb5-mini.xml';
$workDir = sys_get_temp_dir() . '/kichel-kl2-' . bin2hex(random_bytes(4));

function kl2_assert(bool $ok, string $label, mixed $detail = null): void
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

try {
    if (!is_dir($workDir) && !mkdir($workDir, 0775, true) && !is_dir($workDir)) {
        throw new RuntimeException('workDir');
    }

    KichelStatuteIndex::reset();
    kl2_assert(KichelStatuteIndex::count($workDir) === 0, 'empty dir → 0 chunks');

    $chunks = KichelGiiXmlParser::parseFile($xmlMini, 'UStG', 'ustg_1980', '2026-11-27T12:00:00+00:00');
    // writeChunks schreibt nach storage/… — hier manuell JSONL in Temp
    $jsonl = $workDir . '/ustg.jsonl';
    $fh = fopen($jsonl, 'wb');
    if ($fh === false) {
        throw new RuntimeException('jsonl open');
    }
    foreach ($chunks as $c) {
        fwrite($fh, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    }
    fclose($fh);
    file_put_contents($workDir . '/ustg.manifest.json', json_encode([
        'law' => 'UStG',
        'chunk_count' => count($chunks),
        'source' => 'fixture',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    KichelStatuteIndex::reset();
    $loaded = KichelStatuteIndex::loadFromDir($workDir);
    kl2_assert(count($loaded) === count($chunks), 'load count', [count($loaded), count($chunks)]);
    kl2_assert(KichelStatuteIndex::count($workDir) === count($chunks), 'count cache');
    kl2_assert(KichelStatuteIndex::manifests($workDir) !== [], 'manifest loaded');

    // § 19 UStG Kleinunternehmer
    $hits19 = KichelStatuteIndex::searchQuery('§ 19 UStG Kleinunternehmer', 5, $workDir);
    kl2_assert($hits19 !== [], 'search §19 hits', array_map(static fn ($h) => $h['chunk']['source_ref'] ?? '', $hits19));
    $top19 = $hits19[0]['chunk']['enbez'] ?? '';
    kl2_assert($top19 === '§ 19', 'top hit enbez § 19', $top19);
    kl2_assert(str_starts_with((string) ($hits19[0]['chunk']['source_ref'] ?? ''), 'gii:ustg:§19'), 'top ref §19');

    $facts = KichelStatuteIndex::factsFromHits($hits19);
    kl2_assert($facts !== [] && ($facts[0]['type'] ?? '') === 'statute', 'facts type statute');
    kl2_assert(($facts[0]['source_label'] ?? '') === 'GII UStG', 'facts source_label');

    // Inhalts-Suche ohne §
    $hitsFahr = KichelStatuteIndex::searchQuery('neuer Fahrzeuge innergemeinschaftlicher Erwerb UStG', 5, $workDir);
    kl2_assert($hitsFahr !== [], 'search fahrzeug hits');
    $topFahr = (string) ($hitsFahr[0]['chunk']['enbez'] ?? '');
    kl2_assert($topFahr === '§ 1b', 'fahrzeug → § 1b', $topFahr);

    // Anderes Gesetz in Query → UStG-Chunks abgewertet / keine Fantasie
    $emptyAo = KichelStatuteIndex::searchQuery('§ 19 AO', 5, $workDir);
    // Index hat nur UStG — bei AO-Hint Score negativ/0
    $aoTopIs19 = $emptyAo !== [] && (($emptyAo[0]['chunk']['enbez'] ?? '') === '§ 19');
    kl2_assert(!$aoTopIs19 || ($emptyAo[0]['score'] ?? 0) < ($hits19[0]['score'] ?? 0), 'AO query does not prefer UStG §19 strongly', $emptyAo[0]['score'] ?? null);

    // Bad JSONL line ignored
    file_put_contents($workDir . '/noise.jsonl', "not-json\n");
    KichelStatuteIndex::reset();
    $again = KichelStatuteIndex::loadFromDir($workDir);
    kl2_assert(count($again) === count($chunks), 'bad lines skipped', count($again));

    // Dedup by source_ref
    file_put_contents($workDir . '/dup.jsonl', json_encode($chunks[0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    KichelStatuteIndex::reset();
    $deduped = KichelStatuteIndex::loadFromDir($workDir);
    kl2_assert(count($deduped) === count($chunks), 'dedupe source_ref', count($deduped));

    // MS2b — MiLoV5 Index: „Mindestlohn Euro“ / „Höhe Mindestlohn“ → Betrags-Fact
    $milovChunks = KichelGiiXmlParser::parseFile($xmlMilov5, 'MiLoV5', 'milov5', '2026-12-03T12:00:00+00:00');
    $milovJsonl = $workDir . '/milov5.jsonl';
    $fhM = fopen($milovJsonl, 'wb');
    if ($fhM === false) {
        throw new RuntimeException('milov5 jsonl open');
    }
    foreach ($milovChunks as $c) {
        fwrite($fhM, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    }
    fclose($fhM);
    file_put_contents($workDir . '/milov5.manifest.json', json_encode([
        'law' => 'MiLoV5',
        'chunk_count' => count($milovChunks),
        'source' => 'fixture',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    KichelStatuteIndex::reset();
    $withMilov = KichelStatuteIndex::loadFromDir($workDir);
    kl2_assert(count($withMilov) === count($chunks) + count($milovChunks), 'load UStG+MiLoV5', count($withMilov));

    $hitsEuro = KichelStatuteIndex::searchQuery('Mindestlohn Euro', 5, $workDir);
    kl2_assert($hitsEuro !== [], 'search Mindestlohn Euro hits');
    $topEuroBody = (string) ($hitsEuro[0]['chunk']['body'] ?? '');
    $topEuroRef = (string) ($hitsEuro[0]['chunk']['source_ref'] ?? '');
    kl2_assert(str_starts_with($topEuroRef, 'gii:milov5:'), 'top Mindestlohn Euro → milov5', $topEuroRef);
    kl2_assert(str_contains($topEuroBody, '13,90') || str_contains($topEuroBody, '14,60'), 'top hit has Betrag', $topEuroBody);

    $hitsHoehe = KichelStatuteIndex::searchQuery('Höhe Mindestlohn', 5, $workDir);
    kl2_assert($hitsHoehe !== [], 'search Höhe Mindestlohn hits');
    $topHoeheRef = (string) ($hitsHoehe[0]['chunk']['source_ref'] ?? '');
    kl2_assert(str_starts_with($topHoeheRef, 'gii:milov5:'), 'top Höhe Mindestlohn → milov5', $topHoeheRef);
    kl2_assert(str_contains((string) ($hitsHoehe[0]['chunk']['body'] ?? ''), 'Euro'), 'Höhe hit has Euro');

    // MS2c — SGB IV Index: Meldepflicht / Beitragsmaßstab → gii:sgb4:
    $sgb4Chunks = KichelGiiXmlParser::parseFile($xmlSgb4, 'SGB4', 'sgb_4', '2026-12-03T12:00:00+00:00');
    $sgb4Jsonl = $workDir . '/sgb4.jsonl';
    $fhS = fopen($sgb4Jsonl, 'wb');
    if ($fhS === false) {
        throw new RuntimeException('sgb4 jsonl open');
    }
    foreach ($sgb4Chunks as $c) {
        fwrite($fhS, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    }
    fclose($fhS);
    file_put_contents($workDir . '/sgb4.manifest.json', json_encode([
        'law' => 'SGB4',
        'chunk_count' => count($sgb4Chunks),
        'source' => 'fixture',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    KichelStatuteIndex::reset();
    $withSgb4 = KichelStatuteIndex::loadFromDir($workDir);
    kl2_assert(
        count($withSgb4) === count($chunks) + count($milovChunks) + count($sgb4Chunks),
        'load UStG+MiLoV5+SGB4',
        count($withSgb4)
    );

    $hitsMelde = KichelStatuteIndex::searchQuery('Meldepflicht Arbeitgeber Einzugsstelle', 5, $workDir);
    kl2_assert($hitsMelde !== [], 'search Meldepflicht hits');
    $topMeldeRef = (string) ($hitsMelde[0]['chunk']['source_ref'] ?? '');
    kl2_assert(str_starts_with($topMeldeRef, 'gii:sgb4:'), 'top Meldepflicht → sgb4', $topMeldeRef);
    kl2_assert(($hitsMelde[0]['chunk']['enbez'] ?? '') === '§ 28a' || str_contains($topMeldeRef, '§28a'), 'Meldepflicht § 28a', $hitsMelde[0]['chunk']['enbez'] ?? null);

    $hitsBeitrag = KichelStatuteIndex::searchQuery('Bemessung der Beiträge Versicherungsträger', 5, $workDir);
    kl2_assert($hitsBeitrag !== [], 'search Beitragsmaßstab hits');
    $topBeitragRef = (string) ($hitsBeitrag[0]['chunk']['source_ref'] ?? '');
    kl2_assert(str_starts_with($topBeitragRef, 'gii:sgb4:'), 'top Beitragsmaßstab → sgb4', $topBeitragRef);
    kl2_assert(($hitsBeitrag[0]['chunk']['enbez'] ?? '') === '§ 21', 'Beitragsmaßstab § 21', $hitsBeitrag[0]['chunk']['enbez'] ?? null);

    // MS2d — SGB V Index: Krankenkasse / Versicherungspflicht → gii:sgb5:
    $sgb5Chunks = KichelGiiXmlParser::parseFile($xmlSgb5, 'SGB5', 'sgb_5', '2026-12-03T12:00:00+00:00');
    $sgb5Jsonl = $workDir . '/sgb5.jsonl';
    $fh5 = fopen($sgb5Jsonl, 'wb');
    if ($fh5 === false) {
        throw new RuntimeException('sgb5 jsonl open');
    }
    foreach ($sgb5Chunks as $c) {
        fwrite($fh5, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    }
    fclose($fh5);
    file_put_contents($workDir . '/sgb5.manifest.json', json_encode([
        'law' => 'SGB5',
        'chunk_count' => count($sgb5Chunks),
        'source' => 'fixture',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    KichelStatuteIndex::reset();
    $withSgb5 = KichelStatuteIndex::loadFromDir($workDir);
    kl2_assert(
        count($withSgb5) === count($chunks) + count($milovChunks) + count($sgb4Chunks) + count($sgb5Chunks),
        'load UStG+MiLoV5+SGB4+SGB5',
        count($withSgb5)
    );

    $hitsKasse = KichelStatuteIndex::searchQuery('Krankenkassen Körperschaften Selbstverwaltung', 5, $workDir);
    kl2_assert($hitsKasse !== [], 'search Krankenkasse hits');
    $topKasseRef = (string) ($hitsKasse[0]['chunk']['source_ref'] ?? '');
    kl2_assert(str_starts_with($topKasseRef, 'gii:sgb5:'), 'top Krankenkasse → sgb5', $topKasseRef);
    kl2_assert(($hitsKasse[0]['chunk']['enbez'] ?? '') === '§ 4', 'Krankenkasse § 4', $hitsKasse[0]['chunk']['enbez'] ?? null);

    $hitsPflicht = KichelStatuteIndex::searchQuery('Versicherungspflicht Beschäftigte Arbeitsentgelt', 5, $workDir);
    kl2_assert($hitsPflicht !== [], 'search Versicherungspflicht hits');
    $topPflichtRef = (string) ($hitsPflicht[0]['chunk']['source_ref'] ?? '');
    kl2_assert(str_starts_with($topPflichtRef, 'gii:sgb5:'), 'top Versicherungspflicht → sgb5', $topPflichtRef);
    kl2_assert(($hitsPflicht[0]['chunk']['enbez'] ?? '') === '§ 5', 'Versicherungspflicht § 5', $hitsPflicht[0]['chunk']['enbez'] ?? null);

    KichelStatuteIndex::reset();
} finally {
    foreach (glob($workDir . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($workDir);
}

if ($failed > 0) {
    echo "FAILED: {$failed}\n";
    exit(1);
}
echo "OK KL2 selftest\n";
exit(0);
