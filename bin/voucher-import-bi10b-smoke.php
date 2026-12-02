<?php
declare(strict_types=1);

/**
 * BI10b — Dev-Smoke End-to-End Belege-Import Welle 1:
 *   Upload (XML) → Review-Lücken → XML-Vorschlag → Kontakt-Match → Speichern Entwurf
 *   (keine Buchung, kein Auto-Create Kontakt)
 *
 * Usage (Instanz mit DB, z. B. ganz-om.de):
 *   php bin/voucher-import-bi10b-smoke.php
 *   php bin/voucher-import-bi10b-smoke.php --cleanup
 */

require dirname(__DIR__) . '/bootstrap.php';

$cleanupOnly = in_array('--cleanup', $argv ?? [], true);
$doCleanup = true;

function bi10b_ok(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

function bi10b_ids_in_list(array $list, int $id): bool
{
    foreach ($list['items'] ?? [] as $row) {
        if ((int) ($row['id'] ?? 0) === $id) {
            return true;
        }
    }

    return false;
}

/**
 * Minimale CII/XRechnung-Feld-Extraktion für Smoke (ohne Node/JS auf dem Server).
 * Erwartungswerte = docs/testdata/import-fixtures/belege/README.md Fixture A.
 *
 * @return array{
 *   supplier: string,
 *   invoiceNumber: string,
 *   invoiceDate: string,
 *   netAmount: string,
 *   vatAmount: string,
 *   grossAmount: string,
 *   taxPercent: string,
 *   vatId: string
 * }
 */
function bi10b_parse_cii_xml(string $xml): array
{
    $first = static function (string $xml, string $local) : string {
        if (!preg_match(
            '#<(?:[A-Za-z0-9_-]+:)?' . preg_quote($local, '#') . '\b[^>]*>([\s\S]*?)</(?:[A-Za-z0-9_-]+:)?' . preg_quote($local, '#') . '>#i',
            $xml,
            $m
        )) {
            return '';
        }
        $inner = html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $inner) ?? '');
    };

    $section = static function (string $xml, string $local): string {
        if (!preg_match(
            '#<(?:[A-Za-z0-9_-]+:)?' . preg_quote($local, '#') . '\b[^>]*>([\s\S]*?)</(?:[A-Za-z0-9_-]+:)?' . preg_quote($local, '#') . '>#i',
            $xml,
            $m
        )) {
            return '';
        }

        return $m[1];
    };

    $docXml = $section($xml, 'ExchangedDocument');
    $sellerXml = $section($xml, 'SellerTradeParty');
    $headerTaxXml = $section($xml, 'ApplicableHeaderTradeSettlement');
    // Header-Steuerblock (nicht Positionszeile)
    $headerTaxInner = '';
    if (preg_match(
        '#<(?:[A-Za-z0-9_-]+:)?ApplicableTradeTax\b[^>]*>([\s\S]*?)</(?:[A-Za-z0-9_-]+:)?ApplicableTradeTax>#i',
        $headerTaxXml,
        $htm
    )) {
        $headerTaxInner = $htm[1];
    }

    $vatId = '';
    if (preg_match(
        '#<(?:[A-Za-z0-9_-]+:)?ID\b[^>]*schemeID="VA"[^>]*>([\s\S]*?)</(?:[A-Za-z0-9_-]+:)?ID>#i',
        $sellerXml,
        $vm
    )) {
        $rawVat = html_entity_decode(strip_tags($vm[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
        $vatId = strtoupper(preg_replace('/[\s.\-]/u', '', $rawVat) ?? '');
    }

    $issueRaw = $first($docXml !== '' ? $docXml : $xml, 'DateTimeString');
    $invoiceDate = '';
    if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $issueRaw, $dm)) {
        $invoiceDate = $dm[1] . '-' . $dm[2] . '-' . $dm[3];
    }

    $taxPercentRaw = $first($headerTaxInner !== '' ? $headerTaxInner : $xml, 'RateApplicablePercent');
    $taxPercent = $taxPercentRaw !== '' ? (string) (int) round((float) str_replace(',', '.', $taxPercentRaw)) : '';

    return [
        'supplier' => $first($sellerXml !== '' ? $sellerXml : $xml, 'Name'),
        'invoiceNumber' => $first($docXml !== '' ? $docXml : $xml, 'ID'),
        'invoiceDate' => $invoiceDate,
        'netAmount' => number_format((float) str_replace(',', '.', $first($xml, 'TaxBasisTotalAmount') ?: '0'), 2, '.', ''),
        'vatAmount' => number_format((float) str_replace(',', '.', $first($xml, 'TaxTotalAmount') ?: '0'), 2, '.', ''),
        'grossAmount' => number_format((float) str_replace(',', '.', $first($xml, 'GrandTotalAmount') ?: '0'), 2, '.', ''),
        'taxPercent' => $taxPercent,
        'vatId' => $vatId,
    ];
}

bi10b_ok(Database::isConfigured(), 'Datenbank konfiguriert');
bi10b_ok(class_exists('VoucherDraftImportService'), 'VoucherDraftImportService geladen');
bi10b_ok(class_exists('VoucherImportReviewService'), 'VoucherImportReviewService geladen');
bi10b_ok(class_exists('VoucherContactMatchService'), 'VoucherContactMatchService geladen');
bi10b_ok(class_exists('ContactRepository'), 'ContactRepository geladen');
bi10b_ok(method_exists('VoucherImportReviewService', 'listImportDrafts'), 'listImportDrafts');
bi10b_ok(method_exists('VoucherContactMatchService', 'suggestFromDatabase'), 'suggestFromDatabase');

$marker = 'BI10b-Smoke';
$pdo = Database::pdo();
$root = dirname(__DIR__);
$fixturePath = $root . '/docs/testdata/import-fixtures/belege/xrechnung-demo.xml';

$cleanup = static function () use ($pdo, $marker): array {
    $voucherStmt = $pdo->prepare(
        'SELECT id FROM dg_vouchers WHERE is_draft = 1 AND notes LIKE :m ORDER BY id'
    );
    $voucherStmt->execute(['m' => '%' . $marker . '%']);
    $voucherIds = array_map('intval', $voucherStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    foreach ($voucherIds as $id) {
        VoucherFileStorage::deleteAllForVoucher($id);
        $pdo->prepare('DELETE FROM dg_vouchers WHERE id = :id')->execute(['id' => $id]);
    }

    if (method_exists('VoucherImportReviewService', 'loadFlags')
        && method_exists('VoucherImportReviewService', 'saveFlags')) {
        $flags = VoucherImportReviewService::loadFlags();
        $keepReviewed = array_values(array_filter(
            $flags['reviewed_ids'] ?? [],
            static fn (int $id): bool => !in_array($id, $voucherIds, true)
        ));
        $keepHidden = array_values(array_filter(
            $flags['hidden_ids'] ?? [],
            static fn (int $id): bool => !in_array($id, $voucherIds, true)
        ));
        VoucherImportReviewService::saveFlags([
            'reviewed_ids' => $keepReviewed,
            'hidden_ids' => $keepHidden,
        ]);
    }

    $contactStmt = $pdo->prepare(
        'SELECT id FROM dg_contacts WHERE contact_note LIKE :m OR login LIKE :login ORDER BY id'
    );
    $contactStmt->execute([
        'm' => '%' . $marker . '%',
        'login' => 'bi10b_smoke_%',
    ]);
    $contactIds = array_map('intval', $contactStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    foreach ($contactIds as $id) {
        ContactRepository::delete($id);
    }

    return ['vouchers' => count($voucherIds), 'contacts' => count($contactIds)];
};

if ($cleanupOnly) {
    $n = $cleanup();
    echo "CLEANUP: {$n['vouchers']} Entwürfe, {$n['contacts']} Kontakte entfernt.\n";
    exit(0);
}

$cleanup();

bi10b_ok(is_file($fixturePath), 'Fixture xrechnung-demo.xml vorhanden');
$xml = file_get_contents($fixturePath);
bi10b_ok(is_string($xml) && $xml !== '', 'Fixture lesbar');

// --- OCR/XML-Vorschlag (Fixture A) ---
$suggestion = bi10b_parse_cii_xml($xml);
bi10b_ok($suggestion['invoiceNumber'] === 'RE-2026-1001', 'XML-Vorschlag Rechnungsnr. RE-2026-1001');
bi10b_ok($suggestion['invoiceDate'] === '2026-03-15', 'XML-Vorschlag Datum 2026-03-15');
bi10b_ok($suggestion['grossAmount'] === '119.00', 'XML-Vorschlag Brutto 119.00');
bi10b_ok($suggestion['netAmount'] === '100.00', 'XML-Vorschlag Netto 100.00');
bi10b_ok($suggestion['vatAmount'] === '19.00', 'XML-Vorschlag USt 19.00');
bi10b_ok($suggestion['taxPercent'] === '19', 'XML-Vorschlag Steuersatz 19');
bi10b_ok($suggestion['vatId'] === 'DE998877665', 'XML-Vorschlag USt-IdNr. DE998877665');
bi10b_ok($suggestion['supplier'] === 'Demo Buerobedarf GmbH', 'XML-Vorschlag Lieferant');

// --- Kontakt anlegen (bekannter Lieferant = Fixture-USt) ---
$suffix = bin2hex(random_bytes(3));
$login = 'bi10b_smoke_' . $suffix;
$company = $suggestion['supplier'];
$vatId = $suggestion['vatId'];
$supplierNumber = 'BI10B-' . strtoupper($suffix);

$knownId = ContactRepository::save([
    'login' => $login,
    'salutation' => 'Firma',
    'company_name' => $company,
    'display_name' => $company,
    'contact_role' => 'lieferant',
    'vat_id' => $vatId,
    'supplier_number' => $supplierNumber,
    'contact_note' => $marker . ' bekannter Lieferant aus Fixture',
    'address1_country' => 'DE',
]);
bi10b_ok($knownId > 0, 'Smoke-Lieferant angelegt id=' . $knownId);
$contactsBefore = (int) $pdo->query('SELECT COUNT(*) FROM dg_contacts')->fetchColumn();

// --- Upload: XML → Entwurf ---
$tmp = sys_get_temp_dir() . '/dg-bi10b-' . bin2hex(random_bytes(4));
bi10b_ok(@mkdir($tmp, 0755, true) || is_dir($tmp), 'Temp-Verzeichnis');
$uploadName = 'bi10b-xrechnung-demo.xml';
$uploadPath = $tmp . '/' . $uploadName;
bi10b_ok(copy($fixturePath, $uploadPath), 'Fixture nach Temp kopiert');

VoucherDraftImportService::ensureStagingDirs();
VoucherDraftImportService::stageLocalCopy($uploadPath, $uploadName);

$result = VoucherDraftImportService::processCrmBatch(null, true);
for ($i = 0; $i < 4 && empty($result['done']); $i++) {
    $more = VoucherDraftImportService::processCrmBatch(null, false);
    $result['imported'] += $more['imported'];
    $result['skipped'] += $more['skipped'];
    $result['voucher_ids'] = array_values(array_unique(array_merge(
        $result['voucher_ids'],
        $more['voucher_ids']
    )));
    $result['errors'] = array_merge($result['errors'] ?? [], $more['errors'] ?? []);
    $result['done'] = $more['done'];
}

bi10b_ok($result['imported'] === 1, 'imported === 1 (ist ' . $result['imported'] . ')');
bi10b_ok($result['skipped'] === 0, 'skipped === 0');
bi10b_ok(count($result['voucher_ids']) === 1, '1 voucher_id');
$voucherId = (int) $result['voucher_ids'][0];

$pdo->prepare('UPDATE dg_vouchers SET notes = CONCAT(IFNULL(notes, \'\'), :m) WHERE id = :id')
    ->execute(['m' => "\n{$marker}", 'id' => $voucherId]);

$row = VoucherRepository::findById($voucherId);
bi10b_ok(is_array($row) && !empty($row['is_draft']), "Voucher {$voucherId} ist Entwurf");
$files = VoucherFileStorage::listForVoucher($voucherId);
bi10b_ok(count($files) >= 1, "Voucher {$voucherId} hat Anhang");
$srcStmt = $pdo->prepare('SELECT source FROM dg_voucher_files WHERE voucher_id = :vid ORDER BY id ASC LIMIT 1');
$srcStmt->execute(['vid' => $voucherId]);
$src = (string) ($srcStmt->fetchColumn() ?: '');
bi10b_ok($src === VoucherDraftImportService::SOURCE_CRM, "source=crm_import (ist {$src})");

// --- Review: Lücken nach Upload ---
$listFilters = ['gap' => VoucherImportReviewService::GAP_ANY];
if (defined('VoucherImportReviewService::VIEW_OPEN')) {
    $listFilters['view'] = VoucherImportReviewService::VIEW_OPEN;
}
$openBefore = VoucherImportReviewService::listImportDrafts($listFilters);
bi10b_ok(bi10b_ids_in_list($openBefore, $voucherId), "Entwurf {$voucherId} in offener Prüfliste");

$gapRow = null;
foreach ($openBefore['items'] as $item) {
    if ((int) ($item['id'] ?? 0) === $voucherId) {
        $gapRow = $item;
        break;
    }
}
bi10b_ok(is_array($gapRow), 'Review-Zeile gefunden');
bi10b_ok(!empty($gapRow['gaps']['contact']), 'Lücke Kontakt');
bi10b_ok(!empty($gapRow['gaps']['amount']), 'Lücke Betrag');
bi10b_ok(!empty($gapRow['gaps']['date']), 'Lücke Datum');
bi10b_ok(empty($gapRow['gaps']['file']), 'Datei vorhanden (keine Datei-Lücke)');

// --- Kontakt-Match aus XML-Vorschlag (ohne stilles Write) ---
$match = VoucherContactMatchService::suggestFromDatabase([
    'vat_id' => $suggestion['vatId'],
    'name' => $suggestion['supplier'],
    'supplier_number' => '',
]);
bi10b_ok(($match['match_key'] ?? '') === VoucherContactMatchService::KEY_VAT_ID, 'Match über USt-IdNr.');
$matchIds = array_map(static fn (array $i): int => (int) $i['id'], $match['items'] ?? []);
bi10b_ok(in_array($knownId, $matchIds, true), 'Smoke-Lieferant in Match-Vorschlag');

$beforeContact = (int) ($pdo->query('SELECT contact_id FROM dg_vouchers WHERE id = ' . $voucherId)->fetchColumn() ?: 0);
bi10b_ok($beforeContact === 0, 'Match setzt contact_id nicht still');

$contactsAfterMatch = (int) $pdo->query('SELECT COUNT(*) FROM dg_contacts')->fetchColumn();
bi10b_ok($contactsAfterMatch === $contactsBefore, 'kein Auto-Create durch Match');

// --- Speichern Entwurf: Nutzer übernimmt Vorschlag + Kontakt (keine Buchung) ---
$upd = $pdo->prepare(
    'UPDATE dg_vouchers
     SET contact_id = :cid,
         supplier_name = :supplier,
         invoice_number = :inv,
         voucher_date = :vd,
         gross_amount = :gross,
         net_amount = :net,
         tax_amount = :tax,
         tax_rate = :rate
     WHERE id = :id AND is_draft = 1'
);
$upd->execute([
    'cid' => $knownId,
    'supplier' => $suggestion['supplier'],
    'inv' => $suggestion['invoiceNumber'],
    'vd' => $suggestion['invoiceDate'],
    'gross' => $suggestion['grossAmount'],
    'net' => $suggestion['netAmount'],
    'tax' => $suggestion['vatAmount'],
    'rate' => $suggestion['taxPercent'],
    'id' => $voucherId,
]);
bi10b_ok($upd->rowCount() === 1, "Entwurf {$voucherId} gespeichert (Felder + Kontakt)");

$after = VoucherRepository::findById($voucherId);
bi10b_ok(is_array($after) && !empty($after['is_draft']), 'nach Speichern weiterhin Entwurf (keine Buchung)');
bi10b_ok((int) ($after['contact_id'] ?? 0) === $knownId, 'contact_id übernommen');
bi10b_ok((string) ($after['invoice_number'] ?? '') === 'RE-2026-1001', 'Rechnungsnr. übernommen');
bi10b_ok(abs((float) ($after['gross_amount'] ?? 0) - 119.0) < 0.005, 'Brutto übernommen');

$openAfter = VoucherImportReviewService::listImportDrafts($listFilters);
bi10b_ok(!bi10b_ids_in_list($openAfter, $voucherId), "nach Pflege: {$voucherId} nicht mehr in offenen Lücken");

echo "IDS: voucher={$voucherId} contact={$knownId}\n";
echo "XML: {$suggestion['invoiceNumber']} / {$suggestion['grossAmount']} / {$suggestion['vatId']}\n";
echo "MATCH_KEY: " . ($match['match_key'] ?? '') . "\n";

@unlink($uploadPath);
@rmdir($tmp);

if ($doCleanup) {
    $n = $cleanup();
    echo "CLEANUP-AFTER: {$n['vouchers']} Entwürfe, {$n['contacts']} Kontakte entfernt.\n";
}

echo "voucher-import-bi10b-smoke OK (BI10b)\n";
exit(0);
