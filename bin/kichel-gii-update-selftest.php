<?php
declare(strict_types=1);

/**
 * KL4 / MS5a–b — TOC-Diff / Snapshot (offline Fixtures).
 * Usage: php bin/kichel-gii-update-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

$failed = 0;
$fixDir = DG_ROOT . '/tests/fixtures/kichel';
$tocA = $fixDir . '/gii-toc-mini.xml';
$workDir = sys_get_temp_dir() . '/kichel-kl4-' . bin2hex(random_bytes(4));
$workDirMs = sys_get_temp_dir() . '/kichel-ms5a-' . bin2hex(random_bytes(4));
$workDirMsNew = sys_get_temp_dir() . '/kichel-ms5b-' . bin2hex(random_bytes(4));
$tocB = $workDir . '/gii-toc-changed.xml';
$tocMsChanged = $workDirMs . '/gii-toc-milog-changed.xml';

function kl4_assert(bool $ok, string $label, mixed $detail = null): void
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
    if (!is_dir($workDirMs) && !mkdir($workDirMs, 0775, true) && !is_dir($workDirMs)) {
        throw new RuntimeException('workDirMs');
    }
    if (!is_dir($workDirMsNew) && !mkdir($workDirMsNew, 0775, true) && !is_dir($workDirMsNew)) {
        throw new RuntimeException('workDirMsNew');
    }

    // Erster Stand: Snapshot aus Mini-TOC
    $check1 = KichelGiiUpdater::check(['AO', 'UStG', 'EStG'], $tocA, $workDir, false);
    kl4_assert($check1['previous'] === null, 'no previous snapshot');
    kl4_assert($check1['diff']['added'] === ['AO', 'EStG', 'UStG'], 'first run all added', $check1['diff']['added']);
    kl4_assert($check1['to_import'] === ['AO', 'EStG', 'UStG'] || $check1['to_import'] === ['AO', 'UStG', 'EStG'], 'to_import all', $check1['to_import']);

    $apply1 = KichelGiiUpdater::apply(['AO', 'UStG', 'EStG'], $tocA, $workDir, false, false);
    kl4_assert(is_readable($apply1['snapshot_path']), 'snapshot written', $apply1['snapshot_path']);
    kl4_assert(($apply1['diff']['added'] ?? []) !== [] || ($apply1['to_import'] ?? []) !== [], 'apply1 imported list');

    $check2 = KichelGiiUpdater::check(['AO', 'UStG', 'EStG'], $tocA, $workDir, false);
    kl4_assert($check2['previous'] !== null, 'previous loaded');
    kl4_assert($check2['diff']['changed'] === [], 'unchanged after same toc', $check2['diff']);
    kl4_assert($check2['diff']['added'] === [], 'no added');
    kl4_assert($check2['to_import'] === [], 'nothing to import');

    // TOC ändern: UStG-Titel
    $xml = file_get_contents($tocA);
    if ($xml === false) {
        throw new RuntimeException('tocA');
    }
    $xmlChanged = str_replace('Umsatzsteuergesetz', 'Umsatzsteuergesetz (geändert)', $xml);
    file_put_contents($tocB, $xmlChanged);

    $check3 = KichelGiiUpdater::check(['AO', 'UStG', 'EStG'], $tocB, $workDir, false);
    kl4_assert($check3['diff']['changed'] === ['UStG'], 'UStG changed', $check3['diff']['changed']);
    kl4_assert($check3['to_import'] === ['UStG'], 'only UStG to import', $check3['to_import']);
    kl4_assert(in_array('AO', $check3['diff']['unchanged'], true), 'AO unchanged');

    $apply2 = KichelGiiUpdater::apply(['AO', 'UStG', 'EStG'], $tocB, $workDir, false, false);
    kl4_assert($apply2['to_import'] === ['UStG'], 'apply2 only UStG');

    $check4 = KichelGiiUpdater::check(['AO', 'UStG', 'EStG'], $tocB, $workDir, false);
    kl4_assert($check4['to_import'] === [], 'stable after apply2');

    // force
    $checkForce = KichelGiiUpdater::check(['UStG'], $tocB, $workDir, true);
    kl4_assert($checkForce['to_import'] === ['UStG'], 'force reimports', $checkForce['to_import']);

    // removed: Snapshot hat HGB, TOC ohne
    $snap = KichelGiiUpdater::loadSnapshot(KichelGiiUpdater::snapshotPath($workDir));
    kl4_assert($snap !== null, 'snap load');
    $snap['laws']['HGB'] = [
        'abbr' => 'HGB',
        'slug' => 'hgb',
        'title' => 'Handelsgesetzbuch',
        'link' => 'https://www.gesetze-im-internet.de/hgb/xml.zip',
        'fingerprint' => KichelGiiUpdater::fingerprint([
            'slug' => 'hgb',
            'title' => 'Handelsgesetzbuch',
            'link' => 'https://www.gesetze-im-internet.de/hgb/xml.zip',
        ]),
    ];
    KichelGiiUpdater::saveSnapshot($snap, KichelGiiUpdater::snapshotPath($workDir));
    $checkRem = KichelGiiUpdater::check(['AO', 'UStG', 'EStG'], $tocB, $workDir, false);
    kl4_assert($checkRem['diff']['removed'] === ['HGB'], 'HGB removed from toc view', $checkRem['diff']['removed']);

    // fingerprint stable
    $fp1 = KichelGiiUpdater::fingerprint(['slug' => 'a', 'title' => 't', 'link' => 'l']);
    $fp2 = KichelGiiUpdater::fingerprint(['slug' => 'a', 'title' => 't', 'link' => 'l']);
    $fp3 = KichelGiiUpdater::fingerprint(['slug' => 'a', 'title' => 't2', 'link' => 'l']);
    kl4_assert($fp1 === $fp2 && $fp1 !== $fp3, 'fingerprint differs on title');

    // MS5a — Updater/Snapshot kennt Whitelist-Keys MiLoG/MiLoV5/SGB4/SGB5
    $msLaws = KichelGiiImporter::MS_LAWS;
    kl4_assert($msLaws === ['MiLoG', 'MiLoV5', 'SGB4', 'SGB5'], 'MS_LAWS constant', $msLaws);
    kl4_assert(
        array_intersect($msLaws, KichelGiiImporter::PILOT_LAWS) === [],
        'MS_LAWS not in pilot'
    );
    foreach ($msLaws as $abbr) {
        kl4_assert(isset(KichelGiiImporter::WHITELIST[$abbr]), 'whitelist has ' . $abbr);
    }

    $checkMs1 = KichelGiiUpdater::check($msLaws, $tocA, $workDirMs, false);
    $expectedAdded = $msLaws;
    sort($expectedAdded);
    kl4_assert($checkMs1['previous'] === null, 'MS5a no previous snapshot');
    kl4_assert($checkMs1['diff']['added'] === $expectedAdded, 'MS5a first run all added', $checkMs1['diff']['added']);
    $toImportMs = $checkMs1['to_import'];
    sort($toImportMs);
    kl4_assert($toImportMs === $expectedAdded, 'MS5a to_import all MS keys', $checkMs1['to_import']);

    $slugsByAbbr = [];
    foreach ($checkMs1['resolved'] as $row) {
        $slugsByAbbr[(string) $row['abbr']] = (string) $row['slug'];
    }
    kl4_assert(($slugsByAbbr['MiLoG'] ?? '') === 'milog', 'MS5a resolve MiLoG→milog');
    kl4_assert(($slugsByAbbr['MiLoV5'] ?? '') === 'milov5', 'MS5a resolve MiLoV5→milov5');
    kl4_assert(($slugsByAbbr['SGB4'] ?? '') === 'sgb_4', 'MS5a resolve SGB4→sgb_4');
    kl4_assert(($slugsByAbbr['SGB5'] ?? '') === 'sgb_5', 'MS5a resolve SGB5→sgb_5');

    $applyMs = KichelGiiUpdater::apply($msLaws, $tocA, $workDirMs, false, false);
    kl4_assert(is_readable($applyMs['snapshot_path']), 'MS5a snapshot written');
    $snapMs = KichelGiiUpdater::loadSnapshot($applyMs['snapshot_path']);
    kl4_assert($snapMs !== null, 'MS5a snapshot load');
    $snapKeys = array_keys($snapMs['laws'] ?? []);
    sort($snapKeys);
    kl4_assert($snapKeys === $expectedAdded, 'MS5a snapshot keys', $snapKeys);
    kl4_assert(($snapMs['laws']['MiLoG']['slug'] ?? '') === 'milog', 'MS5a snap MiLoG slug');
    kl4_assert(($snapMs['laws']['MiLoV5']['slug'] ?? '') === 'milov5', 'MS5a snap MiLoV5 slug');
    kl4_assert(($snapMs['laws']['SGB4']['slug'] ?? '') === 'sgb_4', 'MS5a snap SGB4 slug');
    kl4_assert(($snapMs['laws']['SGB5']['slug'] ?? '') === 'sgb_5', 'MS5a snap SGB5 slug');
    foreach ($expectedAdded as $abbr) {
        $fp = (string) ($snapMs['laws'][$abbr]['fingerprint'] ?? '');
        kl4_assert($fp !== '' && strlen($fp) === 64, 'MS5a fingerprint ' . $abbr);
    }

    $checkMs2 = KichelGiiUpdater::check($msLaws, $tocA, $workDirMs, false);
    kl4_assert($checkMs2['diff']['added'] === [], 'MS5a no re-add after apply');
    kl4_assert($checkMs2['diff']['changed'] === [], 'MS5a unchanged after same toc');
    kl4_assert($checkMs2['to_import'] === [], 'MS5a nothing to import');
    $unchangedMs = $checkMs2['diff']['unchanged'];
    sort($unchangedMs);
    kl4_assert($unchangedMs === $expectedAdded, 'MS5a all MS keys unchanged', $unchangedMs);

    // MS5b — Diff: Titeländerung (MiLoG) bei gleichbleibendem Needle
    $tocXml = file_get_contents($tocA);
    if ($tocXml === false) {
        throw new RuntimeException('tocA for MS5b');
    }
    $tocMsXml = str_replace(
        'Gesetz zur Regelung eines allgemeinen Mindestlohns',
        'Gesetz zur Regelung eines allgemeinen Mindestlohns (geändert)',
        $tocXml
    );
    kl4_assert($tocMsXml !== $tocXml, 'MS5b toc title mutated');
    file_put_contents($tocMsChanged, $tocMsXml);

    $checkMsTitle = KichelGiiUpdater::check($msLaws, $tocMsChanged, $workDirMs, false);
    kl4_assert($checkMsTitle['diff']['changed'] === ['MiLoG'], 'MS5b MiLoG title changed', $checkMsTitle['diff']['changed']);
    kl4_assert($checkMsTitle['to_import'] === ['MiLoG'], 'MS5b only MiLoG to import', $checkMsTitle['to_import']);
    kl4_assert($checkMsTitle['diff']['added'] === [], 'MS5b no added on title change');
    kl4_assert(in_array('MiLoV5', $checkMsTitle['diff']['unchanged'], true), 'MS5b MiLoV5 unchanged');
    kl4_assert(in_array('SGB4', $checkMsTitle['diff']['unchanged'], true), 'MS5b SGB4 unchanged');
    kl4_assert(in_array('SGB5', $checkMsTitle['diff']['unchanged'], true), 'MS5b SGB5 unchanged');
    $newTitle = (string) ($checkMsTitle['diff']['details']['MiLoG']['new']['title'] ?? '');
    kl4_assert(str_contains($newTitle, '(geändert)'), 'MS5b detail new title', $newTitle);

    $applyMsTitle = KichelGiiUpdater::apply($msLaws, $tocMsChanged, $workDirMs, false, false);
    kl4_assert($applyMsTitle['to_import'] === ['MiLoG'], 'MS5b apply only MiLoG');
    $checkMsTitle2 = KichelGiiUpdater::check($msLaws, $tocMsChanged, $workDirMs, false);
    kl4_assert($checkMsTitle2['to_import'] === [], 'MS5b stable after title apply');
    kl4_assert($checkMsTitle2['diff']['changed'] === [], 'MS5b no changed after apply');

    // MS5b — Diff: neues Gesetz (Teilmenge → volle MS_LAWS → SGB4/SGB5 added)
    $subset = ['MiLoG', 'MiLoV5'];
    $applySubset = KichelGiiUpdater::apply($subset, $tocA, $workDirMsNew, false, false);
    $subsetKeys = array_keys($applySubset['snapshot']['laws'] ?? []);
    sort($subsetKeys);
    kl4_assert($subsetKeys === ['MiLoG', 'MiLoV5'], 'MS5b subset snapshot', $subsetKeys);

    $checkExpand = KichelGiiUpdater::check($msLaws, $tocA, $workDirMsNew, false);
    kl4_assert($checkExpand['diff']['added'] === ['SGB4', 'SGB5'], 'MS5b new laws added', $checkExpand['diff']['added']);
    kl4_assert($checkExpand['diff']['changed'] === [], 'MS5b expand no changed');
    $toImportExpand = $checkExpand['to_import'];
    sort($toImportExpand);
    kl4_assert($toImportExpand === ['SGB4', 'SGB5'], 'MS5b to_import only new', $checkExpand['to_import']);
    kl4_assert(in_array('MiLoG', $checkExpand['diff']['unchanged'], true), 'MS5b MiLoG still unchanged');
    kl4_assert(in_array('MiLoV5', $checkExpand['diff']['unchanged'], true), 'MS5b MiLoV5 still unchanged');

    $applyExpand = KichelGiiUpdater::apply($msLaws, $tocA, $workDirMsNew, false, false);
    $expandImport = $applyExpand['to_import'];
    sort($expandImport);
    kl4_assert($expandImport === ['SGB4', 'SGB5'], 'MS5b apply imports new laws', $applyExpand['to_import']);
    $snapExpandKeys = array_keys($applyExpand['snapshot']['laws'] ?? []);
    sort($snapExpandKeys);
    kl4_assert($snapExpandKeys === $expectedAdded, 'MS5b snapshot after expand', $snapExpandKeys);

    $checkExpand2 = KichelGiiUpdater::check($msLaws, $tocA, $workDirMsNew, false);
    kl4_assert($checkExpand2['diff']['added'] === [], 'MS5b no added after expand apply');
    kl4_assert($checkExpand2['to_import'] === [], 'MS5b stable after expand');
} finally {
    foreach ([$workDir, $workDirMs, $workDirMsNew] as $dir) {
        foreach (glob($dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}

if ($failed > 0) {
    echo "FAILED: {$failed}\n";
    exit(1);
}
echo "OK KL4/MS5a–b selftest\n";
exit(0);
