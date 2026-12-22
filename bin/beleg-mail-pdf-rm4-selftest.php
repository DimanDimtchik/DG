<?php
declare(strict_types=1);

/**
 * RM4 — Zahlungsblock und GiroCode auf der Rechnung.
 *
 * Usage: php bin/beleg-mail-pdf-rm4-selftest.php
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
function rm4_voucher(array $extra = []): array
{
    return array_merge([
        'id' => 0,
        'document_kind' => VoucherDocumentKind::INVOICE,
        'document_locale' => 'de',
        'voucher_type' => 'income',
        'invoice_number' => 'RE-2026-0012',
        'voucher_date' => '2026-12-21',
        'delivery_date' => '',
        'supplier_name' => 'Beispielkunde',
        'description' => '',
        'document_intro_text' => '',
        'document_footer_text' => '',
        'gross_amount' => '178.50',
        'discount_amount' => '0',
        'gift_redeemed_amount' => '0',
        'notes' => '',
    ], $extra);
}

/**
 * @return array{holder: string, iban: string, bank: string, bic: string}
 */
function rm4_bank(): array
{
    return [
        'holder' => 'Beispiel GmbH',
        'iban' => 'DE89370400440532013000',
        'bank' => 'Beispielbank',
        'bic' => 'COBADEFFXXX',
    ];
}

/**
 * @return array{net: float, tax: float, gross: float, by_rate: list<array{rate: int, net: float, tax: float, gross: float}>}
 */
function rm4_totals(): array
{
    return [
        'net' => 150.0,
        'tax' => 28.5,
        'gross' => 178.5,
        'by_rate' => [['rate' => 19, 'net' => 150.0, 'tax' => 28.5, 'gross' => 178.5]],
    ];
}

/**
 * @param array<string, mixed> $extra
 * @return array<string, mixed>
 */
function rm4_context(string $kind, array $extra = []): array
{
    $isDelivery = $kind === VoucherDocumentKind::DELIVERY_NOTE;
    $voucher = rm4_voucher([
        'document_kind' => $kind,
        'invoice_number' => $isDelivery ? 'LS-2026-0002' : 'RE-2026-0012',
    ]);

    return array_merge([
        'voucher' => $voucher,
        'documentLocale' => 'de',
        'kind' => $kind,
        'kindLabel' => $isDelivery ? 'Lieferschein' : 'Rechnung',
        'items' => [
            [
                'title' => 'Beratung vor Ort',
                'quantity' => '2',
                'unit' => 'Std',
                'unit_price_gross' => '59.50',
                'tax_rate' => 19,
                'gross_amount' => '119.00',
            ],
            [
                'title' => 'Materialpauschale',
                'quantity' => '1',
                'unit' => 'Stück',
                'unit_price_gross' => '59.50',
                'tax_rate' => 19,
                'gross_amount' => '59.50',
            ],
        ],
        'chain' => ['documents' => []],
        'finalSummary' => null,
        'books' => !$isDelivery,
        'forEmail' => false,
        'forPdf' => false,
        'showChain' => false,
        'customerFacing' => true,
        'pageTitle' => ($isDelivery ? 'Lieferschein ' : 'Rechnung ') . $voucher['invoice_number'],
        'companyBlock' => [
            'name' => 'Beispiel GmbH',
            'lines' => ['Musterweg 1', '12345 Berlin', 'Tel. 030 123', 'info@example.test', 'USt-IdNr. DE123456789'],
            'owner' => '',
        ],
        'customerBlock' => ['name' => 'Beispielkunde', 'lines' => ['Kundenstraße 2', '10115 Berlin']],
        'legalNotice' => '',
        'footerNotice' => '',
        'primaryBank' => null,
        'paymentBlock' => null,
        'documentStatusLabel' => '',
        'legalClauseBlocks' => [],
        'paymentTermsText' => '',
        'logoUrl' => '',
        'logoAlt' => '',
        'logoShapeClass' => 'wide',
        'mandatoryLines' => [],
        'totalsBreakdown' => rm4_totals(),
        'giftRedemptions' => [],
        'introTextResolved' => 'Wir erlauben uns, folgende Leistungen in Rechnung zu stellen.',
        'footerTextResolved' => 'Vielen Dank für Ihren Auftrag.',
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

/**
 * @param array<string, mixed> $block
 * @return array<string, mixed>
 */
function rm4_paid_context(string $kind, array $block, array $extra = []): array
{
    return rm4_context($kind, array_merge([
        'primaryBank' => [
            'holder' => (string) $block['holder'],
            'iban' => (string) $block['iban'],
            'bank' => (string) $block['bank'],
            'bic' => (string) $block['bic'],
        ],
        'paymentBlock' => $block,
    ], $extra));
}

function rm4_pdf_text(string $pdf): string
{
    $text = '';
    if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams) < 1) {
        return '';
    }
    foreach ($streams[1] as $stream) {
        $raw = @gzuncompress($stream);
        if (!is_string($raw) || $raw === '') {
            $raw = $stream;
        }
        if (preg_match_all('/\[(.*?)\]\s*TJ/s', $raw, $chunks) < 1) {
            continue;
        }
        foreach ($chunks[1] as $chunk) {
            if (preg_match_all('/\((?:\\\\.|[^\\\\)])*\)/', $chunk, $parts) < 1) {
                continue;
            }
            foreach ($parts[0] as $part) {
                $decoded = stripcslashes(substr($part, 1, -1));
                if (str_contains($decoded, "\0")) {
                    $converted = mb_convert_encoding($decoded, 'UTF-8', 'UTF-16BE');
                    $decoded = is_string($converted) ? $converted : $decoded;
                }
                $text .= $decoded;
            }
            $text .= "\n";
        }
    }

    return $text;
}

$plan = (string) file_get_contents(DG_ROOT . '/docs/BELEG-MAIL-PDF-REST-PLAN.md');
$todos = (string) file_get_contents(DG_ROOT . '/docs/TODOS.md');
$viewSrc = (string) file_get_contents(DG_ROOT . '/views/print/voucher-document.php');
$printSrc = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherDocumentPrintService.php');
$mailSrc = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherDocumentMailService.php');

ok(preg_match('/\|\s*RM3\s*\|\s*PDF für Dompdf: Logo, Spalten, Beträge, ohne Leerseiten\s*\|\s*\[x\]/u', $plan) === 1, 'Plan lässt RM3 abgehakt');
ok(preg_match('/\|\s*RM4\s*\|\s*Zahlungsblock und GiroCode auf der Rechnung\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt RM4 ab');
ok(str_contains($todos, '**RM4 ✅**'), 'TODOS nennt RM4 als erledigt');
ok(str_contains($todos, 'RM5'), 'TODOS zeigt als Nächstes RM5');
ok(str_contains($printSrc, 'EpcQrCode::payload'), 'Druckdienst baut den GiroCode mit EpcQrCode');
ok(str_contains($printSrc, 'QrCodeSvg::render'), 'Druckdienst zeichnet den GiroCode mit QrCodeSvg');
ok(str_contains($mailSrc, 'emailGiroAttachments'), 'Belegmail hängt den GiroCode ein');
ok(str_contains($viewSrc, 'View::keep((string) ($primaryBank[\'iban\']'), 'IBAN im Beleg bleibt unübersetzt');

$bank = rm4_bank();
$totals = rm4_totals();
$invoice = rm4_voucher();

$mailBlock = VoucherDocumentPrintService::invoicePaymentBlock(
    $invoice,
    true,
    $totals,
    null,
    [],
    true,
    false,
    $bank
);
ok(is_array($mailBlock), 'gültige IBAN erzeugt den Zahlungsblock');
ok(($mailBlock['holder'] ?? '') === 'Beispiel GmbH', 'Zahlungsblock nennt den Kontoinhaber');
ok(($mailBlock['iban'] ?? '') === 'DE89370400440532013000', 'Zahlungsblock nennt die IBAN');
ok(($mailBlock['bank'] ?? '') === 'Beispielbank', 'Zahlungsblock nennt die Bank');
ok(($mailBlock['bic'] ?? '') === 'COBADEFFXXX', 'Zahlungsblock nennt die BIC');
ok(($mailBlock['amount_display'] ?? '') === '178,50 €', 'Zahlungsblock nennt den Betrag');
ok(($mailBlock['purpose'] ?? '') === 'RE-2026-0012', 'Verwendungszweck ist die Rechnungsnummer');
ok(str_contains((string) ($mailBlock['qr_payload'] ?? ''), "SCT\n"), 'GiroCode ist eine SEPA-Überweisung');
ok(str_contains((string) ($mailBlock['qr_payload'] ?? ''), 'DE89370400440532013000'), 'GiroCode enthält die IBAN');
ok(str_contains((string) ($mailBlock['qr_payload'] ?? ''), 'EUR178.50'), 'GiroCode enthält den Betrag');
ok(str_contains((string) ($mailBlock['qr_payload'] ?? ''), 'RE-2026-0012'), 'GiroCode enthält die Rechnungsnummer');
ok(str_contains((string) ($mailBlock['qr_svg'] ?? ''), '<svg'), 'QrCodeSvg liefert den GiroCode');
ok(str_starts_with((string) ($mailBlock['qr_png'] ?? ''), "\x89PNG"), 'Mail-GiroCode ist ein PNG');
ok(($mailBlock['qr_src'] ?? '') === 'cid:' . VoucherDocumentPrintService::GIRO_CID, 'Mail bindet den GiroCode als eingebettetes Bild');

$printBlock = VoucherDocumentPrintService::invoicePaymentBlock($invoice, true, $totals, null, [], false, false, $bank);
ok(is_array($printBlock) && ($printBlock['qr_src'] ?? '') === '', 'Druck nutzt das SVG direkt');
ok(str_contains((string) ($printBlock['qr_svg'] ?? ''), 'aria-label="GiroCode"'), 'Druck-SVG ist als GiroCode beschriftet');

$pdfBlock = VoucherDocumentPrintService::invoicePaymentBlock($invoice, true, $totals, null, [], false, true, $bank);
ok(is_array($pdfBlock) && str_starts_with((string) ($pdfBlock['qr_src'] ?? ''), 'data:image/svg+xml;base64,'), 'PDF bettet den GiroCode als Bild ein');

ok(
    VoucherDocumentPrintService::invoicePaymentBlock($invoice, true, $totals, null, [], true, false, [
        'holder' => 'Beispiel GmbH',
        'iban' => '',
        'bank' => 'Beispielbank',
        'bic' => '',
    ]) === null,
    'ohne IBAN entsteht kein Zahlungsblock'
);
ok(
    VoucherDocumentPrintService::invoicePaymentBlock($invoice, true, $totals, null, [], true, false, [
        'holder' => 'Beispiel GmbH',
        'iban' => 'DE001234',
        'bank' => 'Beispielbank',
        'bic' => 'COBADEFF',
    ]) === null,
    'ungültige IBAN erzeugt keinen Zahlungsblock'
);
ok(
    VoucherDocumentPrintService::invoicePaymentBlock(
        rm4_voucher(['document_kind' => VoucherDocumentKind::DELIVERY_NOTE, 'invoice_number' => 'LS-2026-0002']),
        false,
        $totals,
        null,
        [],
        true,
        false,
        $bank
    ) === null,
    'Lieferschein bekommt keinen Zahlungsblock'
);
ok(
    VoucherDocumentPrintService::invoicePaymentBlock(
        rm4_voucher(['voucher_type' => 'credit']),
        true,
        $totals,
        null,
        [],
        true,
        false,
        $bank
    ) === null,
    'Gutschrift bekommt keinen Zahlungsblock'
);

$discounted = VoucherDocumentPrintService::invoicePaymentBlock(
    rm4_voucher(['discount_amount' => '10.00']),
    true,
    $totals,
    null,
    [],
    false,
    false,
    $bank
);
ok(is_array($discounted) && ($discounted['amount_display'] ?? '') === '168,50 €', 'Rabatt mindert den Zahlungsbetrag');
ok(is_array($discounted) && str_contains((string) ($discounted['qr_payload'] ?? ''), 'EUR168.50'), 'GiroCode folgt dem Zahlbetrag nach Rabatt');

$final = VoucherDocumentPrintService::invoicePaymentBlock(
    rm4_voucher(['document_kind' => VoucherDocumentKind::FINAL_INVOICE, 'invoice_number' => 'SR-2026-0003']),
    true,
    $totals,
    [
        'remaining' => 59.5,
        'partials' => [['id' => 1, 'invoice_number' => 'AR-2026-0001', 'gross_display' => '119,00']],
    ],
    [],
    false,
    false,
    $bank
);
ok(is_array($final) && ($final['amount_display'] ?? '') === '59,50 €', 'Schlussrechnung nutzt den Restbetrag');
ok(is_array($final) && ($final['purpose'] ?? '') === 'SR-2026-0003', 'Schlussrechnung nutzt ihre Belegnummer');

$mailHtml = AccountingPrintService::renderBody(
    'voucher-document',
    rm4_paid_context(VoucherDocumentKind::INVOICE, $mailBlock, ['forEmail' => true])
);
ok(str_contains($mailHtml, 'Zahlungsinformationen'), 'Rechnungsmail zeigt die Zahlungsinformationen');
ok(str_contains($mailHtml, 'Beispiel GmbH'), 'Rechnungsmail zeigt den Kontoinhaber');
ok(str_contains($mailHtml, 'DE89370400440532013000'), 'Rechnungsmail zeigt die IBAN');
ok(str_contains($mailHtml, 'Beispielbank'), 'Rechnungsmail zeigt die Bank');
ok(str_contains($mailHtml, 'COBADEFFXXX'), 'Rechnungsmail zeigt die BIC');
ok(str_contains($mailHtml, '178,50 €'), 'Rechnungsmail zeigt den Betrag');
ok(str_contains($mailHtml, 'RE-2026-0012'), 'Rechnungsmail zeigt den Verwendungszweck');
ok(str_contains($mailHtml, 'cid:' . VoucherDocumentPrintService::GIRO_CID), 'Rechnungsmail enthält den GiroCode');
ok(str_contains($mailHtml, 'GiroCode'), 'Rechnungsmail nennt den GiroCode');
ok(str_contains($mailHtml, 'border:none'), 'Rechnungsmail setzt Inline-Stile am Zahlungsblock');

$printHtml = AccountingPrintService::renderBody(
    'voucher-document',
    rm4_paid_context(VoucherDocumentKind::INVOICE, $printBlock)
);
ok(str_contains($printHtml, '<svg'), 'Druck zeigt den GiroCode als SVG');
ok(str_contains($printHtml, 'DE89370400440532013000'), 'Druck zeigt die IBAN');
ok(str_contains($printHtml, 'Verwendungszweck'), 'Druck zeigt den Verwendungszweck');

$emptyMail = AccountingPrintService::renderBody(
    'voucher-document',
    rm4_context(VoucherDocumentKind::INVOICE, ['forEmail' => true])
);
ok(!str_contains($emptyMail, 'Zahlungsinformationen'), 'ohne IBAN bleibt die Rechnungsmail ohne Zahlungsblock');
ok(!str_contains($emptyMail, 'GiroCode'), 'ohne IBAN bleibt die Rechnungsmail ohne GiroCode');
ok(!str_contains($emptyMail, 'DE89370400440532013000'), 'ohne IBAN erscheint keine IBAN');

$deliveryHtml = AccountingPrintService::renderBody(
    'voucher-document',
    rm4_context(VoucherDocumentKind::DELIVERY_NOTE, [
        'forEmail' => true,
        'primaryBank' => $bank,
        'paymentBlock' => null,
    ])
);
ok(!str_contains($deliveryHtml, 'Zahlungsinformationen'), 'Lieferschein zeigt keinen Zahlungsblock');
ok(!str_contains($deliveryHtml, 'GiroCode'), 'Lieferschein zeigt keinen GiroCode');

ok(VoucherDocumentPdfService::isAvailable(), 'Dompdf ist geladen');
$pdfHtml = AccountingPrintService::render(
    'voucher-document',
    rm4_paid_context(VoucherDocumentKind::INVOICE, $pdfBlock, ['forPdf' => true]),
    'Rechnung RE-2026-0012',
    [
        'document_styles' => true,
        'hide_print_button' => true,
        'for_pdf' => true,
        'html_lang' => 'de',
    ]
);
ok(str_contains($pdfHtml, 'data:image/svg+xml;base64,'), 'PDF-HTML enthält den eingebetteten GiroCode');
$options = new Dompdf\Options();
$options->set('isRemoteEnabled', false);
$options->set('isHtml5ParserEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');
$options->set('defaultMediaType', 'print');
$dompdf = new Dompdf\Dompdf($options);
$dompdf->loadHtml($pdfHtml, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$pdf = $dompdf->output();
ok(is_string($pdf) && str_starts_with($pdf, '%PDF'), 'PDF mit Zahlungsblock entsteht');
$pdfText = rm4_pdf_text($pdf);
ok(str_contains($pdfText, 'DE89370400440532013000'), 'PDF zeigt die IBAN');
ok(str_contains($pdfText, '178,50'), 'PDF zeigt den Betrag');
ok(str_contains($pdfText, 'RE-2026-0012'), 'PDF zeigt die Rechnungsnummer');
ok(str_contains($pdfText, 'Beispielbank'), 'PDF zeigt die Bank');

$pngPath = sys_get_temp_dir() . '/dg-rm4-giro.png';
ok(file_put_contents($pngPath, (string) $mailBlock['qr_png']) !== false, 'GiroCode-PNG ist geschrieben');
$zbar = trim((string) shell_exec('command -v zbarimg'));
if ($zbar !== '') {
    $decoded = (string) shell_exec('zbarimg -q --raw ' . escapeshellarg($pngPath) . ' 2>/dev/null');
    ok(str_contains($decoded, 'DE89370400440532013000'), 'Mail-GiroCode ist scanbar und enthält die IBAN');
    ok(str_contains($decoded, 'EUR178.50'), 'Mail-GiroCode ist scanbar und enthält den Betrag');
    ok(str_contains($decoded, 'RE-2026-0012'), 'Mail-GiroCode ist scanbar und enthält den Verwendungszweck');

    $pdfPngBase = sys_get_temp_dir() . '/dg-rm4-pdf';
    $pdfPath = $pdfPngBase . '.pdf';
    ok(file_put_contents($pdfPath, $pdf) !== false, 'PDF für den Scancheck ist geschrieben');
    $ppm = trim((string) shell_exec('command -v pdftoppm'));
    if ($ppm !== '') {
        shell_exec('pdftoppm -png -r 140 -f 1 -l 1 ' . escapeshellarg($pdfPath) . ' ' . escapeshellarg($pdfPngBase));
        $pagePng = $pdfPngBase . '-1.png';
        ok(is_file($pagePng), 'PDF-Seite lässt sich als Bild lesen');
        $pdfDecoded = (string) shell_exec('zbarimg -q --raw ' . escapeshellarg($pagePng) . ' 2>/dev/null');
        ok(str_contains($pdfDecoded, 'DE89370400440532013000'), 'PDF-GiroCode ist scanbar und enthält die IBAN');
        ok(str_contains($pdfDecoded, 'EUR178.50'), 'PDF-GiroCode ist scanbar und enthält den Betrag');
        @unlink($pagePng);
    }
    @unlink($pdfPath);
}
@unlink($pngPath);

echo "beleg-mail-pdf-rm4-selftest: OK\n";
exit(0);
