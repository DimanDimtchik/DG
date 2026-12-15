<?php

declare(strict_types=1);

/**
 * BM11: Offline-Suite — Mix-Fixture → Staging → Prüflisten (Gap/Duplikat/Skip/Kontakt).
 *
 * Usage: php bin/beleg-massenimport-bm11-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertBm11(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$fixture = DG_ROOT . '/docs/testdata/import-fixtures/belege/massenimport-mix.csv';
$readme = DG_ROOT . '/docs/testdata/import-fixtures/belege/README.md';

assertBm11(is_file($fixture), 'Fixture massenimport-mix.csv vorhanden');
assertBm11(is_file($readme), 'README unter import-fixtures/belege/');
$readmeText = file_get_contents($readme) ?: '';
assertBm11(
    str_contains($readmeText, 'massenimport-mix.csv'),
    'README nennt massenimport-mix.csv'
);
assertBm11(
    str_contains($readmeText, 'beleg-massenimport-bm11-selftest.php')
        || str_contains($readmeText, 'BM11'),
    'README verweist auf BM11-Selftest'
);

$key = VoucherTableImportStagingStore::SESSION_KEY . '_bm11';
VoucherTableImportStagingStore::clear($key);

$contacts = [
    [
        'id' => 501,
        'company_name' => 'Demo Mix Ok GmbH',
        'display_name' => '',
        'first_name' => '',
        'last_name' => '',
        'vat_id' => 'DE998877001',
        'supplier_number' => 'L-MIX-1',
    ],
];

// 1) Parser → Staging an fester Fixture
$result = VoucherTableImportService::stageFromFile($fixture, [
    'session_key' => $key,
    'contacts' => $contacts,
]);
assertBm11($result['ok'] === true, 'stageFromFile Mix-Fixture ok');
assertBm11($result['error'] === null, 'kein Parser-Fehler');
assertBm11(VoucherTableImportStagingStore::hasFile($key), 'Staging-Datei entstanden');

$staging = VoucherTableImportStagingStore::load($key);
assertBm11(is_array($staging), 'Staging geladen');
assertBm11(($staging['filename'] ?? '') === 'massenimport-mix.csv', 'filename = Fixture');
assertBm11(count($staging['rows'] ?? []) === 6, '6 Datenzeilen');

$summary = $staging['summary'] ?? [];
assertBm11((int) ($summary['total'] ?? 0) === 6, 'summary.total = 6');
assertBm11((int) ($summary['candidates'] ?? 0) === 5, 'summary.candidates = 5');
assertBm11((int) ($summary['skipped'] ?? 0) === 1, 'summary.skipped = 1');
assertBm11((int) ($summary['gaps'] ?? 0) === 1, 'summary.gaps = 1');
assertBm11((int) ($summary['duplicates'] ?? 0) === 2, 'summary.duplicates = 2');
assertBm11((int) ($summary['contact_hints'] ?? 0) === 1, 'summary.contact_hints = 1');

$byInvoice = [];
foreach ($staging['rows'] as $row) {
    $inv = trim((string) ($row['invoice_number'] ?? ''));
    if ($inv === '') {
        $byInvoice['__gap__'] = $row;
        continue;
    }
    if (!isset($byInvoice[$inv])) {
        $byInvoice[$inv] = [];
    }
    if ($inv === 'AR-MIX-DUP') {
        $byInvoice[$inv][] = $row;
    } else {
        $byInvoice[$inv] = $row;
    }
}

assertBm11(isset($byInvoice['AR-MIX-OK']), 'ok-Zeile AR-MIX-OK');
assertBm11(!empty($byInvoice['AR-MIX-OK']['import_candidate']), 'ok ist Kandidat');
assertBm11(
    VoucherTableImportService::rowNeedsContactReview($byInvoice['AR-MIX-OK']) === false,
    'ok braucht keine Kontakt-Prüfung (USt-Treffer)'
);

assertBm11(isset($byInvoice['__gap__']), 'Lücken-Zeile ohne Belegnummer');
assertBm11(
    in_array('invoice_number', $byInvoice['__gap__']['gaps'] ?? [], true),
    'Lücke = Belegnummer'
);

assertBm11(isset($byInvoice['AR-MIX-DUP']) && count($byInvoice['AR-MIX-DUP']) === 2, 'zwei Duplikat-Zeilen');
foreach ($byInvoice['AR-MIX-DUP'] as $dupRow) {
    assertBm11(!empty($dupRow['duplicate_in_file']), 'Duplikat-Flag gesetzt');
}

assertBm11(isset($byInvoice['ER-MIX-PART']), 'Skip-Zeile ER-MIX-PART');
assertBm11(empty($byInvoice['ER-MIX-PART']['import_candidate']), 'Skip kein Kandidat');
assertBm11(
    trim((string) ($byInvoice['ER-MIX-PART']['skip_reason'] ?? '')) !== '',
    'Skip hat Grund'
);

assertBm11(isset($byInvoice['AR-MIX-HINT']), 'Kontakt-Hint-Zeile AR-MIX-HINT');
assertBm11(
    ($byInvoice['AR-MIX-HINT']['contact_match_hint'] ?? null) === VoucherContactMatchService::HINT_EMPTY,
    'Kontakt-Hint = HINT_EMPTY'
);
assertBm11(
    VoucherTableImportService::rowNeedsContactReview($byInvoice['AR-MIX-HINT']) === true,
    'Kontakt-Hint braucht Prüfung'
);

// 2) Listen-Logik
$gaps = VoucherTableImportService::gapReviewRows($staging);
assertBm11(count($gaps) === 1, 'Pflichtlücken-Liste: 1');
assertBm11(in_array('invoice_number', $gaps[0]['gaps'] ?? [], true), 'Gap-Liste: Belegnummer');

$conflicts = VoucherTableImportService::numberConflictReviewRows($staging);
assertBm11(count($conflicts) === 2, 'Konflikt-Liste: 2');
assertBm11(($conflicts[0]['kind'] ?? '') === 'file', 'Konflikt-Art = file');
assertBm11(($conflicts[0]['invoice_number'] ?? '') === 'AR-MIX-DUP', 'Konflikt-Nr. AR-MIX-DUP');

$contactRows = VoucherTableImportService::contactReviewRows($staging, $contacts);
assertBm11(count($contactRows) === 1, 'Kontakt-Liste: 1');
assertBm11(($contactRows[0]['invoice_number'] ?? '') === 'AR-MIX-HINT', 'Kontakt-Liste = AR-MIX-HINT');
assertBm11(($contactRows[0]['reason'] ?? '') === 'none', 'Kontakt-Grund = none');

$skipped = VoucherTableImportService::skippedReviewRows($staging);
assertBm11(count($skipped) === 1, 'Übersprungen-Liste: 1');
assertBm11(($skipped[0]['invoice_number'] ?? '') === 'ER-MIX-PART', 'Skip = ER-MIX-PART');
assertBm11(($skipped[0]['category'] ?? '') === 'partial', 'Skip-Kategorie = partial');
assertBm11(empty($skipped[0]['can_force']), 'Teilzahlung: kein Force');

assertBm11(
    VoucherTableImportService::hasOpenReviews($staging, $contacts) === true,
    'offene Reviews (Gap+Konflikt+Kontakt)'
);
assertBm11(
    VoucherTableImportService::isReadyToCommit($staging, $contacts) === false,
    'nicht ready bei offenen Listen'
);
assertBm11(
    VoucherTableImportService::hasOpenImportAttention($key) === true,
    'Attention bei Staging-Datei'
);

$blocked = VoucherTableImportService::tryPersistIfReady(
    $staging,
    11,
    $key,
    static function (): int {
        return 1;
    },
    $contacts
);
assertBm11($blocked === null, 'Persist blockiert bei offenen Listen');
assertBm11(VoucherTableImportStagingStore::hasFile($key), 'Staging bleibt bei Block');

// 3) Listen abarbeiten → Persist der freigegebenen Entwürfe
$gapLine = (int) ($gaps[0]['line'] ?? 0);
$fixGap = VoucherTableImportService::applyGapActions(
    $staging,
    [
        $gapLine => [
            'action' => 'save',
            'invoice_number' => 'ER-MIX-GAP-FIXED',
        ],
    ],
    $key
);
assertBm11($fixGap['ok'] === true, 'Gap-Korrektur ok');
$afterGap = VoucherTableImportStagingStore::load($key);
assertBm11(is_array($afterGap), 'Staging nach Gap');
assertBm11(VoucherTableImportService::gapReviewRows($afterGap) === [], 'Gap-Liste leer');

$conflictsOpen = VoucherTableImportService::numberConflictReviewRows($afterGap);
assertBm11(count($conflictsOpen) === 2, 'Konflikte noch offen');
$remapLine = (int) ($conflictsOpen[0]['line'] ?? 0);
$remap = VoucherTableImportService::applyNumberConflictActions(
    $afterGap,
    [
        $remapLine => [
            'action' => 'remap',
            'invoice_number' => 'AR-MIX-DUP-B',
        ],
    ],
    $key
);
assertBm11($remap['ok'] === true, 'Duplikat-Remap ok');
$afterDup = VoucherTableImportStagingStore::load($key);
assertBm11(is_array($afterDup), 'Staging nach Remap');
assertBm11(
    VoucherTableImportService::numberConflictReviewRows($afterDup) === [],
    'Konflikt-Liste leer'
);

$contactsOpen = VoucherTableImportService::contactReviewRows($afterDup, $contacts);
assertBm11(count($contactsOpen) === 1, 'Kontakt noch offen');
$hintLine = (int) ($contactsOpen[0]['line'] ?? 0);
$later = VoucherTableImportService::applyContactActions(
    $afterDup,
    [$hintLine => ['action' => 'later']],
    $key,
    $contacts
);
assertBm11($later['ok'] === true, 'Kontakt later ok');
$ready = VoucherTableImportStagingStore::load($key);
assertBm11(is_array($ready), 'Staging ready');
assertBm11(
    VoucherTableImportService::hasOpenReviews($ready, $contacts) === false,
    'keine offenen Reviews mehr'
);
assertBm11(
    VoucherTableImportService::isReadyToCommit($ready, $contacts) === true,
    'ready nach Listen-Abschluss'
);

// Skip bleibt sichtbar, blockiert Persist nicht
$skippedReady = VoucherTableImportService::skippedReviewRows($ready);
assertBm11(count($skippedReady) === 1, 'Skip-Liste bleibt Info (1)');
assertBm11(($skippedReady[0]['category'] ?? '') === 'partial', 'Skip weiter partial');

$created = [];
$createDraft = static function (array $payload, ?int $userId) use (&$created): int {
    $id = count($created) + 1101;
    $created[] = [
        'id' => $id,
        'payload' => $payload,
        'user_id' => $userId,
        'is_draft' => 1,
    ];

    return $id;
};

$persist = VoucherTableImportService::tryPersistIfReady(
    $ready,
    11,
    $key,
    $createDraft,
    $contacts
);
assertBm11(is_array($persist), 'Persist nach leeren Listen');
assertBm11((int) ($persist['imported'] ?? 0) === 5, 'fünf Entwürfe (Skip ausgenommen)');
assertBm11(count($created) === 5, 'fünf createDraft-Aufrufe');
assertBm11(!VoucherTableImportStagingStore::hasFile($key), 'Staging nach Persist weg');
assertBm11(
    VoucherTableImportService::hasOpenImportAttention($key) === false,
    'Attention nach Persist aus'
);

foreach ($created as $draft) {
    assertBm11(($draft['is_draft'] ?? 0) === 1, 'nur Entwürfe');
    $payload = $draft['payload'];
    assertBm11(is_array($payload), 'Draft-Payload Array');
}

VoucherTableImportStagingStore::clear($key);
assertBm11(!VoucherTableImportStagingStore::hasFile($key), 'Staging aufgeräumt');

echo "BM11 Selftest OK\n";
exit(0);
