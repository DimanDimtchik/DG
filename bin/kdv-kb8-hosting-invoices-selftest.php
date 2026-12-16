<?php
declare(strict_types=1);

/**
 * KB8 — Panel Rechnungen: Hosting-/Lizenz-Belege am CRM-Kontakt (Heuristik + Mapping).
 *
 *   php bin/kdv-kb8-hosting-invoices-selftest.php
 *
 * Offline: kein Live-HTTP, keine DB nötig (Mock-Loader).
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB8
 */

$root = dirname(__DIR__);
$fail = 0;

function kb8_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

// Minimal-Stub: PaymentStatus ohne volles Bootstrap
if (!class_exists('VoucherPaymentStatus', false)) {
    require $root . '/src/Accounting/VoucherPaymentStatus.php';
}

require $root . '/src/Kdv/KdvHostingInvoiceService.php';

// ── Quelltext-Guards ────────────────────────────────────────────

$formSrc = (string) file_get_contents($root . '/views/modules/kdv-kunde-form.php');
kb8_ok(str_contains($formSrc, 'id="kdv-akte-rechnungen"'), 'Panel Rechnungen vorhanden');
kb8_ok(str_contains($formSrc, 'kdvHostingInvoices'), 'View nutzt kdvHostingInvoices');
kb8_ok(str_contains($formSrc, 'Nummer / Bezug'), 'Spalte Nummer/Bezug');
kb8_ok(str_contains($formSrc, 'dg-table'), 'Katalog-Tabelle');
kb8_ok(str_contains($formSrc, 'dg-badge'), 'Status-Badge');
kb8_ok(str_contains($formSrc, '>Öffnen<'), 'Aktionsbutton Öffnen');
kb8_ok(str_contains($formSrc, 'Kein CRM-Kontakt verknüpft'), 'Leerzustand ohne Kontakt');
kb8_ok(str_contains($formSrc, 'Keine Hosting-/Lizenz-Rechnungen gefunden'), 'Leerzustand ohne Treffer');
kb8_ok(!str_contains($formSrc, 'folgt') || !preg_match('/kdv-akte-rechnungen[\s\S]{0,400}folgt/', $formSrc), 'Panel Rechnungen nicht mehr „folgt“');
kb8_ok(!str_contains($formSrc, 'KB8'), 'Formular ohne Plan-Code KB8');

$indexSrc = (string) file_get_contents($root . '/index.php');
kb8_ok(str_contains($indexSrc, 'KdvHostingInvoiceService::listForCustomer'), 'index.php lädt Hosting-Rechnungen');

$svcSrc = (string) file_get_contents($root . '/src/Kdv/KdvHostingInvoiceService.php');
kb8_ok(str_contains($svcSrc, 'HEURISTIC_NEEDLES'), 'Heuristik-Stichworte dokumentiert');
kb8_ok(str_contains($svcSrc, 'hosting') && str_contains($svcSrc, 'lizenz'), 'Stichworte hosting/lizenz');
kb8_ok(!str_contains($svcSrc, 'INSERT INTO') && !str_contains($svcSrc, '->prepare('), 'Service ohne Buchen/SQL-Write');

$autoSrc = (string) file_get_contents($root . '/src/autoload.php');
kb8_ok(str_contains($autoSrc, 'KdvHostingInvoiceService'), 'Autoload-Eintrag');

// ── Heuristik ───────────────────────────────────────────────────

kb8_ok(
    KdvHostingInvoiceService::matchesHostingOrLicense(['description' => 'CRM Hosting Monat 12']),
    'Treffer: Hosting in Beschreibung'
);
kb8_ok(
    KdvHostingInvoiceService::matchesHostingOrLicense(['invoice_number' => 'LIZ-2026-01', 'description' => '']),
    'Treffer: Lizenz in Nummer'
);
kb8_ok(
    KdvHostingInvoiceService::matchesHostingOrLicense(['notes' => 'SaaS-Abo Q1']),
    'Treffer: SaaS/Abo in Notiz'
);
kb8_ok(
    !KdvHostingInvoiceService::matchesHostingOrLicense(['description' => 'Bürobedarf Papier']),
    'Kein Treffer: Bürobedarf'
);

kb8_ok(KdvHostingInvoiceService::paymentBucket('open') === 'open', 'Bucket open');
kb8_ok(KdvHostingInvoiceService::paymentBucket('partial') === 'partial', 'Bucket partial');
kb8_ok(KdvHostingInvoiceService::paymentBucket('bank') === 'paid', 'Bucket bank → paid');
kb8_ok(KdvHostingInvoiceService::paymentBucketLabel('open') === 'Offen', 'Label Offen');
kb8_ok(KdvHostingInvoiceService::paymentBucketLabel('partial') === 'Teilweise bezahlt', 'Label Teilweise');
kb8_ok(KdvHostingInvoiceService::paymentBucketLabel('cash') === 'Bezahlt', 'Label Bezahlt');

$mapped = KdvHostingInvoiceService::mapHostingRows([
    [
        'id' => 11,
        'voucher_date' => '2026-11-01',
        'invoice_number' => 'RE-HOST-1',
        'description' => 'Hosting November',
        'notes' => '',
        'gross_amount' => 119.0,
        'payment_status' => 'open',
    ],
    [
        'id' => 12,
        'voucher_date' => '2026-10-01',
        'invoice_number' => 'RE-PAPER',
        'description' => 'Büromaterial',
        'notes' => '',
        'gross_amount' => 20.0,
        'payment_status' => 'open',
    ],
    [
        'id' => 13,
        'voucher_date' => '2026-09-01',
        'invoice_number' => 'RE-LIZ-2',
        'description' => 'Lizenzgebühr',
        'notes' => '',
        'gross_amount' => 238.0,
        'payment_status' => 'bank',
    ],
]);
kb8_ok(count($mapped) === 2, 'mapHostingRows filtert auf 2 Hosting/Lizenz-Zeilen');
kb8_ok(($mapped[0]['payment_label'] ?? '') === 'Offen', 'Erste Zeile Status Offen');
kb8_ok(($mapped[1]['payment_label'] ?? '') === 'Bezahlt', 'Zweite Zeile Status Bezahlt');
kb8_ok(str_contains((string) ($mapped[0]['open_url'] ?? ''), 'id=11'), 'Open-URL enthält Beleg-ID');
kb8_ok(KdvHostingInvoiceService::isUnpaidRow($mapped[0]) === true, 'Offene Zeile = unpaid');
kb8_ok(KdvHostingInvoiceService::isUnpaidRow($mapped[1]) === false, 'Bezahlte Zeile ≠ unpaid');

// ── Loader-Mock ─────────────────────────────────────────────────

KdvHostingInvoiceService::useListLoaderForTests(static function (int $contactId, int $limit): array {
    kb8_ok($contactId === 42, 'Loader erhält contact_id');
    kb8_ok($limit >= 1, 'Loader erhält Limit');
    return [
        [
            'id' => 99,
            'voucher_date' => '2026-12-01',
            'invoice_number' => 'HOST-99',
            'description' => 'Hosting Dezember',
            'notes' => '',
            'gross_amount' => 99.0,
            'payment_status' => 'partial',
        ],
    ];
});

$fromCustomer = KdvHostingInvoiceService::listForCustomer(['contact_id' => 42]);
kb8_ok(count($fromCustomer) === 1, 'listForCustomer liefert 1 Zeile');
kb8_ok(($fromCustomer[0]['payment_label'] ?? '') === 'Teilweise bezahlt', 'Mock Status teilweise');

$noContact = KdvHostingInvoiceService::listForCustomer(['contact_id' => 0]);
kb8_ok($noContact === [], 'Ohne contact_id: leere Liste');

KdvHostingInvoiceService::useListLoaderForTests(null);

if ($fail > 0) {
    fwrite(STDERR, "KB8 Selftest: {$fail} Fehler\n");
    exit(1);
}

echo "KB8 Selftest: OK\n";
exit(0);
