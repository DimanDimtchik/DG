<?php
declare(strict_types=1);

/**
 * BI5c — Dev-Smoke Kontakt-Match:
 *   bekannter Lieferant → Vorschlag
 *   unbekannter → Hinweis, kein Auto-Create
 *
 * Usage (Instanz mit DB, z. B. ganz-om.de):
 *   php bin/voucher-contact-match-bi5c-smoke.php
 *   php bin/voucher-contact-match-bi5c-smoke.php --cleanup
 */

require dirname(__DIR__) . '/bootstrap.php';

$cleanupOnly = in_array('--cleanup', $argv ?? [], true);
$cleanupAfter = !$cleanupOnly; // normaler Lauf räumt danach auf

function bi5c_ok(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

bi5c_ok(Database::isConfigured(), 'Datenbank konfiguriert');
bi5c_ok(class_exists('VoucherContactMatchService'), 'VoucherContactMatchService geladen');
bi5c_ok(class_exists('ContactRepository'), 'ContactRepository geladen');

$marker = 'BI5c-Smoke';
$pdo = Database::pdo();

$cleanupSmokeContacts = static function () use ($pdo, $marker): int {
    $stmt = $pdo->prepare(
        'SELECT id FROM dg_contacts WHERE contact_note LIKE :m OR login LIKE :login ORDER BY id'
    );
    $stmt->execute([
        'm' => '%' . $marker . '%',
        'login' => 'bi5c_smoke_%',
    ]);
    $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    foreach ($ids as $id) {
        ContactRepository::delete($id);
    }

    return count($ids);
};

if ($cleanupOnly) {
    $n = $cleanupSmokeContacts();
    echo "CLEANUP: {$n} Smoke-Kontakte entfernt.\n";
    exit(0);
}

// Alte Reste weg
$cleanupSmokeContacts();

$suffix = bin2hex(random_bytes(3));
$login = 'bi5c_smoke_' . $suffix;
$company = 'BI5c Smoke Lieferant ' . strtoupper($suffix);
$vatId = 'DE' . substr((string) (100000000 + (hexdec($suffix) % 899999999)), 0, 9);
$supplierNumber = 'BI5C-' . strtoupper($suffix);

$knownId = ContactRepository::save([
    'login' => $login,
    'salutation' => 'Firma',
    'company_name' => $company,
    'display_name' => $company,
    'contact_role' => 'lieferant',
    'vat_id' => $vatId,
    'supplier_number' => $supplierNumber,
    'contact_note' => $marker . ' bekannter Lieferant',
    'address1_country' => 'DE',
]);
bi5c_ok($knownId > 0, 'Smoke-Lieferant angelegt id=' . $knownId);

$countBefore = (int) $pdo->query('SELECT COUNT(*) FROM dg_contacts')->fetchColumn();

// --- Bekannt: USt-IdNr. ---
$byVat = VoucherContactMatchService::suggestFromDatabase([
    'vat_id' => strtolower(substr($vatId, 0, 2)) . ' ' . substr($vatId, 2),
    'name' => 'Ganz anderer Name',
    'supplier_number' => 'NOPE-999',
]);
bi5c_ok($byVat['match_key'] === VoucherContactMatchService::KEY_VAT_ID, 'bekannt: Match über USt-IdNr.');
bi5c_ok(count($byVat['items']) >= 1, 'bekannt: mindestens 1 Vorschlag (USt)');
$vatIds = array_map(static fn (array $i): int => (int) $i['id'], $byVat['items']);
bi5c_ok(in_array($knownId, $vatIds, true), 'bekannt: Smoke-Lieferant in USt-Vorschlag');
bi5c_ok($byVat['ambiguous'] === (count($byVat['items']) > 1), 'bekannt: ambiguous-Flag konsistent');

// --- Bekannt: exakter Name (ohne USt) ---
$byName = VoucherContactMatchService::suggestFromDatabase([
    'vat_id' => '',
    'name' => $company,
    'supplier_number' => '',
]);
bi5c_ok($byName['match_key'] === VoucherContactMatchService::KEY_NAME, 'bekannt: Match über Name');
$nameIds = array_map(static fn (array $i): int => (int) $i['id'], $byName['items']);
bi5c_ok(in_array($knownId, $nameIds, true), 'bekannt: Smoke-Lieferant in Name-Vorschlag');

// --- Bekannt: Lieferantennummer ---
$bySup = VoucherContactMatchService::suggestFromDatabase([
    'vat_id' => '',
    'name' => '',
    'supplier_number' => $supplierNumber,
]);
bi5c_ok($bySup['match_key'] === VoucherContactMatchService::KEY_SUPPLIER_NUMBER, 'bekannt: Match über Lieferantennummer');
$supIds = array_map(static fn (array $i): int => (int) $i['id'], $bySup['items']);
bi5c_ok(in_array($knownId, $supIds, true), 'bekannt: Smoke-Lieferant in LiefNr-Vorschlag');

// --- Unbekannt ---
$unknownName = 'BI5c Unbekannt Firma ' . strtoupper($suffix);
$unknownVat = 'DE888' . substr((string) hexdec($suffix), 0, 6);
$unknownSup = 'BI5C-UNKNOWN-' . strtoupper($suffix);

$unknown = VoucherContactMatchService::suggestFromDatabase([
    'vat_id' => $unknownVat,
    'name' => $unknownName,
    'supplier_number' => $unknownSup,
]);
bi5c_ok($unknown['items'] === [], 'unbekannt: leere Vorschlagsliste');
bi5c_ok(
    ($unknown['hint'] ?? '') === VoucherContactMatchService::HINT_EMPTY,
    'unbekannt: Hinweis „Kein passender Kontakt …“'
);
bi5c_ok(($unknown['match_key'] ?? null) === null, 'unbekannt: kein match_key');

$countAfterMatch = (int) $pdo->query('SELECT COUNT(*) FROM dg_contacts')->fetchColumn();
bi5c_ok($countAfterMatch === $countBefore, 'kein Auto-Create (Kontaktzahl unverändert)');

$ghost = $pdo->prepare(
    'SELECT id FROM dg_contacts WHERE company_name = :n OR vat_id = :v OR supplier_number = :s LIMIT 1'
);
$ghost->execute(['n' => $unknownName, 'v' => $unknownVat, 's' => $unknownSup]);
bi5c_ok($ghost->fetch() === false, 'unbekannter Lieferant nicht in DB angelegt');

// Entwurf: Match ändert contact_id nicht
$draftId = 0;
if (class_exists('VoucherRepository') && method_exists('VoucherRepository', 'createDraft')) {
    $draftId = (int) VoucherRepository::createDraft([
        'supplier_name' => $company,
        'notes' => $marker . ' draft',
    ]);
    bi5c_ok($draftId > 0, 'Smoke-Entwurf angelegt id=' . $draftId);
    $draft = VoucherRepository::findById($draftId);
    bi5c_ok(is_array($draft) && (int) ($draft['contact_id'] ?? 0) === 0, 'Entwurf ohne contact_id vor Match');

    VoucherContactMatchService::suggestFromDatabase([
        'vat_id' => $vatId,
        'name' => $company,
        'supplier_number' => $supplierNumber,
    ]);
    $draft2 = VoucherRepository::findById($draftId);
    bi5c_ok(
        is_array($draft2) && (int) ($draft2['contact_id'] ?? 0) === 0,
        'Match setzt contact_id am Entwurf nicht still'
    );
}

echo "SUMMARY: known_id={$knownId} vat={$vatId} supplier_number={$supplierNumber}";
if ($draftId > 0) {
    echo " draft_id={$draftId}";
}
echo "\n";

if ($cleanupAfter) {
    if ($draftId > 0) {
        if (class_exists('VoucherFileStorage')) {
            VoucherFileStorage::deleteAllForVoucher($draftId);
        }
        $pdo->prepare('DELETE FROM dg_vouchers WHERE id = :id')->execute(['id' => $draftId]);
        echo "CLEANUP-AFTER: Entwurf {$draftId} entfernt.\n";
    }
    $n = $cleanupSmokeContacts();
    echo "CLEANUP-AFTER: {$n} Smoke-Kontakte entfernt.\n";
}

echo "voucher-contact-match-bi5c-smoke OK (BI5c)\n";
exit(0);
