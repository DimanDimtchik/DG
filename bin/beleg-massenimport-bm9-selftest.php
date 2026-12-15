<?php

declare(strict_types=1);

/**
 * BM9: tryPersistIfReady — Entwürfe wenn Prüflisten leer; Staging weg; kein Journal.
 *
 * Usage: php bin/beleg-massenimport-bm9-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertBm9(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertBm9(
    method_exists('VoucherTableImportService', 'tryPersistIfReady'),
    'tryPersistIfReady vorhanden'
);
assertBm9(
    method_exists('VoucherTableImportService', 'persistStaging'),
    'persistStaging vorhanden'
);
assertBm9(
    method_exists('VoucherTableImportService', 'hasOpenReviews'),
    'hasOpenReviews vorhanden'
);
assertBm9(
    method_exists('VoucherTableImportService', 'isReadyToCommit'),
    'isReadyToCommit vorhanden'
);
assertBm9(
    method_exists('VoucherTableImportService', 'committableRows'),
    'committableRows vorhanden'
);

$svc = file_get_contents(DG_ROOT . '/src/Accounting/VoucherTableImportService.php') ?: '';
assertBm9(str_contains($svc, 'tryPersistIfReady'), 'Service enthält tryPersistIfReady');
assertBm9(str_contains($svc, 'VoucherRepository::createDraft'), 'Persist nutzt createDraft');
assertBm9(!str_contains($svc, 'bookJournal') && !str_contains($svc, 'LedgerService'), 'kein Journal im Persist');

$index = file_get_contents(DG_ROOT . '/index.php') ?: '';
assertBm9(substr_count($index, 'VoucherTableImportService::tryPersistIfReady') >= 5, 'index: tryPersistIfReady an Upload+Reviews');

$parent = file_get_contents(DG_ROOT . '/views/partials/belege-table-import.php') ?: '';
assertBm9(!str_contains($parent, 'BM9'), 'kein Plan-Code BM9 in UI');
assertBm9(str_contains($parent, 'als Entwürfe gespeichert'), 'UI-Hinweis Persist ohne Plan-Code');

$key = VoucherTableImportStagingStore::SESSION_KEY . '_bm9';
VoucherTableImportStagingStore::clear($key);

$created = [];
$createDraft = static function (array $payload, ?int $userId) use (&$created): int {
    $id = count($created) + 1001;
    $created[] = [
        'id' => $id,
        'payload' => $payload,
        'user_id' => $userId,
        'is_draft' => 1,
    ];

    return $id;
};

// 1) Offene Kontakt-Prüfung → kein Persist, Staging bleibt
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm9-open-' . bin2hex(random_bytes(4)) . '.csv';
$csv = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Ausgangsrechnung;AR-BM9-1;15.03.2026;Unbekannte Firma;119,00;offen;EUR\n";
file_put_contents($tmp, $csv);
$stage = VoucherTableImportService::stageFromFile($tmp, ['session_key' => $key, 'contacts' => []]);
@unlink($tmp);
assertBm9($stage['ok'] === true, 'Staging mit Kontakt-Lücke ok');
$st = VoucherTableImportStagingStore::load($key);
assertBm9(is_array($st), 'Staging geladen');
assertBm9(VoucherTableImportService::hasOpenReviews($st, []) === true, 'offene Reviews (Kontakt)');
assertBm9(VoucherTableImportService::isReadyToCommit($st, []) === false, 'nicht ready');
$blocked = VoucherTableImportService::tryPersistIfReady($st, 7, $key, $createDraft, []);
assertBm9($blocked === null, 'Persist blockiert bei offenen Reviews');
assertBm9(VoucherTableImportStagingStore::hasFile($key), 'Staging bleibt bei Block');
assertBm9($created === [], 'keine Entwürfe bei Block');

// Kontakt „später“ → ready → Persist
$later = VoucherTableImportService::applyContactActions(
    $st,
    [
        (int) ($st['rows'][0]['line'] ?? 2) => ['action' => 'later'],
    ],
    $key,
    []
);
assertBm9($later['ok'] === true, 'Kontakt später ok');
$st2 = VoucherTableImportStagingStore::load($key);
assertBm9(is_array($st2), 'Staging nach later');
assertBm9(VoucherTableImportService::hasOpenReviews($st2, []) === false, 'keine offenen Reviews');
assertBm9(VoucherTableImportService::isReadyToCommit($st2, []) === true, 'ready nach later');

$persisted = VoucherTableImportService::tryPersistIfReady($st2, 7, $key, $createDraft, []);
assertBm9(is_array($persisted), 'Persist Happy-Path nach later');
assertBm9((int) ($persisted['imported'] ?? 0) === 1, 'ein Entwurf');
assertBm9(($persisted['voucher_ids'][0] ?? 0) === 1001, 'voucher_id gesetzt');
assertBm9(str_contains((string) ($persisted['message'] ?? ''), 'Beleg-Entwürfe'), 'Flash-Message mit Anzahl');
assertBm9(!VoucherTableImportStagingStore::hasFile($key), 'Staging nach Persist gelöscht');
assertBm9(count($created) === 1, 'ein createDraft-Aufruf');
assertBm9((int) ($created[0]['is_draft'] ?? 0) === 1, 'Entwurf is_draft');
assertBm9(($created[0]['payload']['invoice_number'] ?? '') === 'AR-BM9-1', 'Belegnummer im Payload');
assertBm9(!isset($created[0]['payload']['contact_id']), 'contact_later ohne contact_id');
assertBm9(!array_key_exists('journal', $created[0]['payload']), 'kein Journal-Feld');

// 2) Happy-Path Upload: starke USt-IdNr.-Zuordnung → sofort Persist
$created = [];
$key2 = VoucherTableImportStagingStore::SESSION_KEY . '_bm9b';
VoucherTableImportStagingStore::clear($key2);
$contacts = [
    [
        'id' => 55,
        'company_name' => 'Demo Buerobedarf GmbH',
        'display_name' => '',
        'first_name' => '',
        'last_name' => '',
        'vat_id' => 'DE998877665',
        'supplier_number' => 'K-10042',
    ],
];
$tmp2 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm9-happy-' . bin2hex(random_bytes(4)) . '.csv';
$csv2 = "Typ;Rechnungsnummer;Rechnungsdatum;Name;USt-IdNr.;Brutto;Status;Währung\n"
    . "Ausgangsrechnung;AR-BM9-H1;15.03.2026;Demo Buerobedarf GmbH;DE998877665;119,00;offen;EUR\n"
    . "Ausgangsrechnung;AR-BM9-H2;16.03.2026;Demo Buerobedarf GmbH;DE998877665;50,00;bezahlt;EUR\n";
file_put_contents($tmp2, $csv2);
$stage2 = VoucherTableImportService::stageFromFile($tmp2, [
    'session_key' => $key2,
    'contacts' => $contacts,
]);
@unlink($tmp2);
assertBm9($stage2['ok'] === true, 'Happy-Path staging ok');
$stHappy = VoucherTableImportStagingStore::load($key2);
assertBm9(is_array($stHappy), 'Happy Staging geladen');
assertBm9(VoucherTableImportService::hasOpenReviews($stHappy, $contacts) === false, 'Happy: keine offenen Reviews');
$happy = VoucherTableImportService::tryPersistIfReady($stHappy, 9, $key2, $createDraft, $contacts);
assertBm9(is_array($happy), 'Happy Persist');
assertBm9((int) ($happy['imported'] ?? 0) === 1, 'Happy: nur offene Zeile als Entwurf');
assertBm9((int) ($happy['skipped'] ?? 0) >= 1, 'Happy: bezahlt übersprungen');
assertBm9(!VoucherTableImportStagingStore::hasFile($key2), 'Happy: Staging weg');
assertBm9((int) ($created[0]['payload']['contact_id'] ?? 0) === 55, 'starker Match → contact_id bei Persist');
assertBm9(($created[0]['payload']['invoice_number'] ?? '') === 'AR-BM9-H1', 'Happy Belegnummer');

// 3) Force-Duplikat: neuer Entwurf, bestehende ID nicht anfassen
$created = [];
$key3 = VoucherTableImportStagingStore::SESSION_KEY . '_bm9c';
VoucherTableImportStagingStore::clear($key3);
$tmp3 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm9-force-' . bin2hex(random_bytes(4)) . '.csv';
file_put_contents(
    $tmp3,
    "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Ausgangsrechnung;AR-FORCE-1;15.03.2026;Firma Force;10,00;offen;EUR\n"
);
$stage3 = VoucherTableImportService::stageFromFile($tmp3, ['session_key' => $key3, 'contacts' => []]);
@unlink($tmp3);
assertBm9($stage3['ok'] === true, 'Force-Staging ok');
$st3 = VoucherTableImportStagingStore::load($key3);
assertBm9(is_array($st3), 'Force Staging');
// Simuliere DB-Duplikat + Force (ohne echte DB)
foreach ($st3['rows'] as $i => $row) {
    if (!is_array($row) || empty($row['import_candidate'])) {
        continue;
    }
    $st3['rows'][$i]['duplicate_voucher_id'] = 999;
    $st3['rows'][$i]['duplicate_force_create'] = true;
    $st3['rows'][$i]['can_create'] = true;
    $st3['rows'][$i]['contact_later'] = true;
    $st3['rows'][$i]['contact_id'] = null;
}
VoucherTableImportStagingStore::store($key3, $st3);
assertBm9(VoucherTableImportService::numberConflictReviewRows($st3) === [], 'Force: kein offener Konflikt');
$forcePersisted = VoucherTableImportService::tryPersistIfReady($st3, null, $key3, $createDraft, []);
assertBm9(is_array($forcePersisted), 'Force Persist');
assertBm9((int) ($forcePersisted['imported'] ?? 0) === 1, 'Force: neuer Entwurf');
assertBm9(($created[0]['id'] ?? 0) === 1001, 'Force: createDraft neu, nicht Update #999');
assertBm9(!isset($created[0]['updated_existing']), 'Force: kein Überschreiben');

VoucherTableImportStagingStore::clear($key);
VoucherTableImportStagingStore::clear($key2);
VoucherTableImportStagingStore::clear($key3);

echo "BM9 Selftest OK\n";
