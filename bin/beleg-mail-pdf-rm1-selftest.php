<?php
declare(strict_types=1);

/**
 * RM1 — Beleglogo in Mail und PDF.
 *
 * Usage: php bin/beleg-mail-pdf-rm1-selftest.php
 */

require dirname(__DIR__) . '/bootstrap.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

/**
 * @param array<string, mixed> $extra
 * @return array<string, mixed>
 */
function rm1_context(array $extra = []): array
{
    $voucher = [
        'id' => 0,
        'document_kind' => 'invoice',
        'document_locale' => 'de',
        'voucher_type' => 'income',
        'invoice_number' => 'RE-2026-0012',
        'voucher_date' => '2026-12-21',
        'delivery_date' => '',
        'supplier_name' => 'Beispielkunde',
        'description' => '',
        'document_intro_text' => '',
        'document_footer_text' => '',
        'gross_amount' => '119.00',
        'discount_amount' => '0',
        'gift_redeemed_amount' => '0',
        'notes' => '',
    ];

    return array_merge([
        'voucher' => $voucher,
        'documentLocale' => 'de',
        'kind' => 'invoice',
        'kindLabel' => 'Rechnung',
        'items' => [[
            'title' => 'Beratung vor Ort',
            'quantity' => '1',
            'unit' => 'Stück',
            'unit_price_gross' => '119.00',
            'tax_rate' => 19,
            'gross_amount' => '119.00',
        ]],
        'chain' => ['documents' => []],
        'finalSummary' => null,
        'books' => true,
        'forEmail' => false,
        'showChain' => false,
        'customerFacing' => true,
        'pageTitle' => 'Rechnung RE-2026-0012',
        'companyBlock' => ['name' => 'Beispiel GmbH', 'lines' => ['USt-IdNr. DE123'], 'owner' => ''],
        'customerBlock' => ['name' => 'Beispielkunde', 'lines' => []],
        'legalNotice' => '',
        'footerNotice' => '',
        'primaryBank' => null,
        'documentStatusLabel' => '',
        'legalClauseBlocks' => [],
        'paymentTermsText' => '',
        'logoUrl' => '',
        'logoAlt' => '',
        'logoShapeClass' => 'wide',
        'mandatoryLines' => [],
        'totalsBreakdown' => [
            'net' => 100.0,
            'tax' => 19.0,
            'gross' => 119.0,
            'by_rate' => [['rate' => 19, 'net' => 100.0, 'tax' => 19.0, 'gross' => 119.0]],
        ],
        'giftRedemptions' => [],
        'introTextResolved' => '',
        'footerTextResolved' => '',
        'validUntil' => '',
        'internalNotes' => '',
        'kleinunternehmerHint' => '',
        'photovoltaikHint' => '',
        'depositBlock' => null,
        'provenanceBlock' => null,
        'signatureBlock' => null,
        'tseBlock' => null,
    ], $extra);
}

$plan = (string) file_get_contents(DG_ROOT . '/docs/BELEG-MAIL-PDF-REST-PLAN.md');
$todos = (string) file_get_contents(DG_ROOT . '/docs/TODOS.md');
ok(preg_match('/\|\s*RM1\s*\|\s*Beleglogo in Mail und PDF\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt RM1 ab');
ok(str_contains($todos, '**RM1 ✅**'), 'TODOS nennt RM1 als erledigt');
ok(str_contains($todos, 'RM2'), 'TODOS zeigt als Nächstes RM2');

$printSrc = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherDocumentPrintService.php');
$pdfSrc = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherDocumentPdfService.php');
$viewSrc = (string) file_get_contents(DG_ROOT . '/views/print/voucher-document.php');
$appearanceSrc = (string) file_get_contents(DG_ROOT . '/src/Settings/AppearanceSettings.php');

ok(str_contains($printSrc, 'documentLogoSrc'), 'Druckdienst wählt die Logo-Adresse je Ausgabe');
ok(str_contains($printSrc, 'EmailLayoutSettings::absoluteUrl'), 'Mail nutzt dieselbe absolute Adresse wie der Kopf');
ok(str_contains($printSrc, "'for_pdf' => true"), 'PDF-HTML fordert die lokale Logodatei');
ok(!str_contains($printSrc, "'logoUrl' => AppearanceSettings::logoUrl()"), 'Beleg nimmt nicht mehr die relative Fallback-Adresse');
ok(str_contains($appearanceSrc, 'function instanceLogoUrl'), 'Instanzlogo hat eine eigene Adresse ohne Produkt-Fallback');
ok(str_contains($appearanceSrc, 'function logoAbsolutePath'), 'Instanzlogo liefert den lokalen Dateipfad');
ok(str_contains($pdfSrc, "isRemoteEnabled', false") || str_contains($pdfSrc, 'isRemoteEnabled\', false') || str_contains($pdfSrc, "set('isRemoteEnabled', false)"), 'PDF lädt keine entfernten Bilder');
ok(str_contains($pdfSrc, 'setChroot'), 'PDF erlaubt lokale Dateien aus Code und Instanzspeicher');
ok(str_contains($viewSrc, 'if ($logoUrl !== \'\')'), 'ohne Logo erscheint kein Bild');

ok(AppearanceSettings::logoAbsolutePath() === null, 'ohne Datenbank gibt es kein Instanzlogo');
ok(AppearanceSettings::instanceLogoUrl() === '', 'ohne Instanzlogo bleibt die Belegadresse leer');
ok(VoucherDocumentPrintService::documentLogoSrc(false, false) === '', 'Bildschirm zeigt ohne Instanzlogo kein Produktlogo');
ok(VoucherDocumentPrintService::documentLogoSrc(true, false) === '', 'Mail zeigt ohne Instanzlogo kein Produktlogo');
ok(VoucherDocumentPrintService::documentLogoSrc(false, true) === '', 'PDF zeigt ohne Instanzlogo kein Produktlogo');
ok(VoucherDocumentPrintService::documentLogoAlt() === '', 'ohne Instanzlogo gibt es keinen Alternativtext');

$relative = '/app/media?id=20261221120000_abc123';
$absolute = EmailLayoutSettings::absoluteUrl($relative);
ok(str_starts_with($absolute, 'https://'), 'absolute Mailadresse beginnt mit https');
ok(str_contains($absolute, $relative), 'absolute Mailadresse enthält den Medienpfad');
ok(!str_starts_with($absolute, '/app/media'), 'Mailadresse ist nicht relativ');

$htmlNoLogo = AccountingPrintService::renderBody('voucher-document', rm1_context([
    'companyBlock' => ['name' => 'Beispiel GmbH', 'lines' => [], 'owner' => ''],
    'logoUrl' => '',
    'logoAlt' => 'Sichtbarer Alternativtext',
]));
ok(str_contains($htmlNoLogo, 'Beispiel GmbH'), 'ohne Logo bleibt der Firmenname');
ok(!str_contains($htmlNoLogo, '<img '), 'ohne Logo kein Bild und kein Alternativtext');
ok(!str_contains($htmlNoLogo, 'Sichtbarer Alternativtext'), 'ohne Logo erscheint kein Alternativtext');

$mailLogo = 'https://ganz-om.de/app/media?id=20261221120000_abc123';
$htmlMail = AccountingPrintService::renderBody('voucher-document', rm1_context([
    'forEmail' => true,
    'logoUrl' => $mailLogo,
    'logoAlt' => 'Firmenlogo',
]));
ok(str_contains($htmlMail, 'src="' . $mailLogo . '"'), 'Mail-HTML trägt die absolute Logo-Adresse');
ok(str_contains($htmlMail, 'Beispiel GmbH'), 'Mail-HTML behält den Firmennamen');

$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
ok(is_string($png) && $png !== '', 'Test-PNG ist lesbar');

$mediaId = '20261222120000_a1b2c3';
ok(MediaId::isValid($mediaId), 'Test-Medienkennung ist gültig');
$mediaDir = DG_STORAGE . '/media/' . $mediaId;
if (!is_dir($mediaDir) && !mkdir($mediaDir, 0755, true) && !is_dir($mediaDir)) {
    ok(false, 'Testverzeichnis für das Logo ließ sich anlegen');
}
$logoFile = $mediaDir . '/logo.png';
ok(file_put_contents($logoFile, $png) !== false, 'lokale Logodatei ist geschrieben');
$logoReal = realpath($logoFile);
ok(is_string($logoReal) && is_file($logoReal), 'lokale Logodatei ist auffindbar');

$htmlPdf = AccountingPrintService::render(
    'voucher-document',
    rm1_context([
        'logoUrl' => $logoReal,
        'logoAlt' => 'Firmenlogo',
    ]),
    'Rechnung RE-2026-0012',
    ['document_styles' => true, 'hide_print_button' => true, 'html_lang' => 'de']
);
ok(str_contains($htmlPdf, 'src="' . htmlspecialchars($logoReal, ENT_QUOTES, 'UTF-8') . '"')
    || str_contains($htmlPdf, 'src="' . $logoReal . '"'), 'PDF-HTML zeigt die lokale Datei');
ok(!str_contains($htmlPdf, '/app/media?'), 'PDF-HTML enthält keinen Medien-Login-Link');
ok(!preg_match('#src="https?://#', $htmlPdf), 'PDF-HTML lädt das Logo nicht remote');

ok(VoucherDocumentPdfService::isAvailable(), 'Dompdf ist geladen');
$options = new Dompdf\Options();
$options->set('isRemoteEnabled', false);
$options->set('isHtml5ParserEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');
$chroot = [];
foreach ([DG_ROOT, DG_STORAGE] as $dir) {
    $real = realpath($dir);
    if (is_string($real) && $real !== '') {
        $chroot[] = $real;
    }
}
$options->setChroot($chroot);
$dompdf = new Dompdf\Dompdf($options);
$dompdf->loadHtml($htmlPdf, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$pdf = $dompdf->output();
ok(is_string($pdf) && str_starts_with($pdf, '%PDF'), 'PDF entsteht aus dem HTML mit lokaler Datei');
ok(str_contains($pdf, '/Subtype /Image') || str_contains($pdf, '/Subtype/Image'), 'PDF bettet ein Bild ein');
ok(!str_contains($pdf, 'Firmenlogo'), 'PDF zeigt den Alternativtext nicht als sichtbaren Ersatz');

@unlink($logoFile);
@rmdir($mediaDir);

echo "beleg-mail-pdf-rm1-selftest: OK\n";
exit(0);
