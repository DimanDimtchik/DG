<?php

declare(strict_types=1);

/**
 * BM12: Optionale Anhänge per Belegnummer an Staging/Entwurf koppeln.
 *
 * Usage: php bin/beleg-massenimport-bm12-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertBm12(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertBm12(
    method_exists('VoucherTableImportService', 'stageAttachmentsFromFiles'),
    'stageAttachmentsFromFiles vorhanden'
);
assertBm12(
    method_exists('VoucherTableImportService', 'stageAttachmentsFromUpload'),
    'stageAttachmentsFromUpload vorhanden'
);
assertBm12(
    method_exists('VoucherTableImportService', 'filenameContainsInvoiceNumber'),
    'filenameContainsInvoiceNumber vorhanden'
);
assertBm12(
    method_exists('VoucherTableImportService', 'matchFilenameToStagingRow'),
    'matchFilenameToStagingRow vorhanden'
);
assertBm12(
    method_exists('VoucherTableImportService', 'attachmentSummary'),
    'attachmentSummary vorhanden'
);
assertBm12(
    method_exists('VoucherTableImportStagingStore', 'ensureAttachmentsDirectory'),
    'StagingStore Anhänge-Ordner'
);
assertBm12(
    method_exists('VoucherTableImportStagingStore', 'clearAttachments'),
    'StagingStore clearAttachments'
);

$partial = file_get_contents(DG_ROOT . '/views/partials/belege-table-import.php') ?: '';
assertBm12(str_contains($partial, 'crm_voucher_table_import_attachments'), 'UI-Formular Anhänge');
assertBm12(str_contains($partial, 'dg-belege-table-import-attachments'), 'UI-Anker Anhänge');
assertBm12(!str_contains($partial, 'BM12'), 'kein Plan-Code BM12 in UI');
assertBm12(str_contains($partial, 'dg-form-actions'), 'Submit in dg-form-actions');

$index = file_get_contents(DG_ROOT . '/index.php') ?: '';
assertBm12(
    str_contains($index, 'crm_voucher_table_import_attachments'),
    'index: POST Anhänge'
);
assertBm12(
    str_contains($index, 'stageAttachmentsFromUpload'),
    'index: stageAttachmentsFromUpload'
);

$key = VoucherTableImportStagingStore::SESSION_KEY . '_bm12';
VoucherTableImportStagingStore::clear($key);

$tmpCsv = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bm12-' . bin2hex(random_bytes(4)) . '.csv';
$csv = "Typ;Rechnungsnummer;Rechnungsdatum;Name;Brutto;Status;Währung\n"
    . "Ausgangsrechnung;AR-BM12-OK;10.03.2026;Demo Firma GmbH;119,00;offen;EUR\n"
    . "Ausgangsrechnung;AR-BM12-B;11.03.2026;Andere Firma;238,00;offen;EUR\n";
file_put_contents($tmpCsv, $csv);

$contacts = [
    [
        'id' => 701,
        'company_name' => 'Demo Firma GmbH',
        'display_name' => '',
        'first_name' => '',
        'last_name' => '',
        'vat_id' => '',
        'supplier_number' => '',
    ],
    [
        'id' => 702,
        'company_name' => 'Andere Firma',
        'display_name' => '',
        'first_name' => '',
        'last_name' => '',
        'vat_id' => '',
        'supplier_number' => '',
    ],
];

$stage = VoucherTableImportService::stageFromFile($tmpCsv, [
    'session_key' => $key,
    'contacts' => $contacts,
]);
@unlink($tmpCsv);
assertBm12($stage['ok'] === true, 'CSV → Staging ok');
$staging = VoucherTableImportStagingStore::load($key);
assertBm12(is_array($staging), 'Staging geladen');

// Name-Match allein öffnet Kontakt-Liste — bewusst „später“, Anhänge blockieren Persist nicht.
$contactActions = [];
foreach ($staging['rows'] as $row) {
    $line = (int) ($row['line'] ?? 0);
    if ($line > 0) {
        $contactActions[$line] = ['action' => 'later'];
    }
}
$later = VoucherTableImportService::applyContactActions($staging, $contactActions, $key, $contacts);
assertBm12($later['ok'] === true, 'Kontakt „später“ ok');
$staging = is_array($later['staging'] ?? null) ? $later['staging'] : VoucherTableImportStagingStore::load($key);
assertBm12(is_array($staging), 'Staging nach Kontakt');
assertBm12(VoucherTableImportService::isReadyToCommit($staging, $contacts), 'ready ohne Anhänge');

assertBm12(
    VoucherTableImportService::filenameContainsInvoiceNumber('Rechnung_AR-BM12-OK_scan.pdf', 'AR-BM12-OK'),
    'Match: Dateiname enthält Nummer'
);
assertBm12(
    !VoucherTableImportService::filenameContainsInvoiceNumber('fremd.pdf', 'AR-BM12-OK'),
    'Kein Match ohne Nummer'
);

$match = VoucherTableImportService::matchFilenameToStagingRow(
    'AR-BM12-OK-beleg.pdf',
    is_array($staging['rows'] ?? null) ? $staging['rows'] : []
);
assertBm12($match !== null, 'matchFilenameToStagingRow trifft');
assertBm12(($match['invoice_number'] ?? '') === 'AR-BM12-OK', 'Match = AR-BM12-OK');

$tmpDir = sys_get_temp_dir() . '/bm12-files-' . bin2hex(random_bytes(4));
mkdir($tmpDir, 0775, true);
$okPdf = $tmpDir . '/Rechnung_AR-BM12-OK.pdf';
$orphan = $tmpDir . '/ohne-nummer.pdf';
$second = $tmpDir . '/AR-BM12-B_foto.jpg';
file_put_contents($okPdf, "%PDF-1.4\n%bm12-ok\n");
file_put_contents($orphan, "%PDF-1.4\n%bm12-orphan\n");
file_put_contents($second, "fake-jpeg-bm12");

$attachResult = VoucherTableImportService::stageAttachmentsFromFiles(
    [
        ['path' => $okPdf, 'name' => 'Rechnung_AR-BM12-OK.pdf'],
        ['path' => $orphan, 'name' => 'ohne-nummer.pdf'],
        ['path' => $second, 'name' => 'AR-BM12-B_foto.jpg'],
    ],
    $key
);
assertBm12($attachResult['ok'] === true, 'stageAttachmentsFromFiles ok');
assertBm12((int) ($attachResult['matched'] ?? 0) === 2, '2 Anhänge zugeordnet');
assertBm12((int) ($attachResult['unmatched'] ?? 0) === 1, '1 Anhang ohne Match');

$staging = VoucherTableImportStagingStore::load($key);
assertBm12(is_array($staging), 'Staging nach Anhängen');
$summary = VoucherTableImportService::attachmentSummary($staging);
assertBm12((int) ($summary['matched'] ?? 0) === 2, 'attachmentSummary matched=2');
assertBm12((int) ($summary['unmatched'] ?? 0) === 1, 'attachmentSummary unmatched=1');
assertBm12(
    in_array('ohne-nummer.pdf', $summary['unmatched_names'] ?? [], true),
    'Unmatched-Name sichtbar'
);

$attachDir = VoucherTableImportStagingStore::attachmentsDirectoryForSession($key);
assertBm12(is_string($attachDir) && is_dir($attachDir), 'Anhang-Ordner existiert');

$rowFiles = [];
foreach ($staging['rows'] as $row) {
    $inv = trim((string) ($row['invoice_number'] ?? ''));
    $files = is_array($row['attachment_files'] ?? null) ? $row['attachment_files'] : [];
    $rowFiles[$inv] = $files;
}
assertBm12(count($rowFiles['AR-BM12-OK'] ?? []) === 1, 'Zeile AR-BM12-OK hat 1 Anhang');
assertBm12(count($rowFiles['AR-BM12-B'] ?? []) === 1, 'Zeile AR-BM12-B hat 1 Anhang');
assertBm12(
    is_file((string) (($rowFiles['AR-BM12-OK'][0]['path'] ?? ''))),
    'Gekoppelte Datei physisch vorhanden'
);

$created = [];
$attached = [];
$createDraft = static function (array $payload, ?int $userId) use (&$created): int {
    $id = count($created) + 5100;
    $created[] = ['id' => $id, 'payload' => $payload, 'user_id' => $userId];

    return $id;
};
$attachFile = static function (int $voucherId, string $path, string $originalName, ?int $uid) use (&$attached): int {
    $fileId = count($attached) + 9000;
    $attached[] = [
        'id' => $fileId,
        'voucher_id' => $voucherId,
        'path' => $path,
        'name' => $originalName,
        'user_id' => $uid,
    ];

    return $fileId;
};

$persisted = VoucherTableImportService::tryPersistIfReady(
    $staging,
    42,
    $key,
    $createDraft,
    $contacts,
    $attachFile
);
assertBm12($persisted !== null, 'Persist mit Anhängen');
assertBm12((int) ($persisted['imported'] ?? 0) === 2, '2 Entwürfe');
assertBm12((int) ($persisted['attachments_linked'] ?? 0) === 2, '2 Anhänge am Persist');
assertBm12(count($attached) === 2, 'attachFile 2× aufgerufen');
assertBm12(!VoucherTableImportStagingStore::hasFile($key), 'Staging nach Persist weg');
assertBm12(
    VoucherTableImportStagingStore::attachmentsDirectoryForSession($key) === null,
    'Anhang-Ordner nach Persist weg'
);
assertBm12(
    str_contains((string) ($persisted['message'] ?? ''), 'Anhang'),
    'Erfolgsmeldung nennt Anhänge'
);

// Ohne Staging → Fehler
$noStage = VoucherTableImportService::stageAttachmentsFromFiles(
    [['path' => $okPdf, 'name' => 'Rechnung_AR-BM12-OK.pdf']],
    $key
);
assertBm12($noStage['ok'] === false, 'Anhänge ohne Staging abgelehnt');

foreach ([$okPdf, $orphan, $second] as $f) {
    if (is_file($f)) {
        @unlink($f);
    }
}
@rmdir($tmpDir);

echo "BM12 Selftest OK\n";
exit(0);
