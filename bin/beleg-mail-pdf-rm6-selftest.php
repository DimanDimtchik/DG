<?php
declare(strict_types=1);

/**
 * RM6 — Abnahme: kurze Rechnung mit Zahlungsblock bleibt eine Seite.
 *
 * Usage: php bin/beleg-mail-pdf-rm6-selftest.php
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

function rm6_page_count(string $pdf): int
{
    preg_match_all('/\/Type\s*\/Page(?!s)/', $pdf, $matches);

    return count($matches[0]);
}

function rm6_pdf_text(string $pdf): string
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

/**
 * @param list<array<string, mixed>> $items
 * @param array<string, mixed> $extra
 * @return array<string, mixed>
 */
function rm6_context(array $items, array $extra = []): array
{
    $voucher = [
        'id' => 0,
        'document_kind' => VoucherDocumentKind::INVOICE,
        'document_locale' => 'de',
        'voucher_type' => 'income',
        'invoice_number' => '12',
        'voucher_date' => '2026-11-08',
        'delivery_date' => '',
        'supplier_name' => 'Beispielkunde',
        'description' => 'Kurze Rechnung',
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
        'kind' => VoucherDocumentKind::INVOICE,
        'kindLabel' => 'Rechnung',
        'items' => $items,
        'chain' => ['documents' => []],
        'finalSummary' => null,
        'books' => true,
        'forEmail' => false,
        'forPdf' => true,
        'showChain' => false,
        'customerFacing' => true,
        'pageTitle' => 'Rechnung 12',
        'companyBlock' => [
            'name' => 'Beispiel GmbH',
            'lines' => ['Musterweg 1', '12345 Berlin', 'Tel. 030 123', 'info@example.test', 'USt-IdNr. DE123456789', 'Steuernummer 12/345/67890'],
            'owner' => '',
        ],
        'customerBlock' => ['name' => 'Beispielkunde', 'lines' => ['Kundenstraße 2', '10115 Berlin']],
        'legalNotice' => '',
        'footerNotice' => '',
        'primaryBank' => null,
        'paymentBlock' => null,
        'documentStatusLabel' => '',
        'legalClauseBlocks' => [],
        'paymentTermsText' => "Zahlungsbedingungen:\nBei Zahlung innerhalb von 7 Tagen gewähren wir 3,00 % Skonto.\nBei Zahlung innerhalb von 30 Tagen ohne Abzug.\nFälligkeitsdatum: 22.11.2026",
        'logoUrl' => '',
        'logoAlt' => '',
        'logoShapeClass' => 'wide',
        'mandatoryLines' => [
            'Geschäftsführung / Inhaber: Beispiel',
            'Steuernummer: 12/345/67890',
            'USt-IdNr.: DE123456789',
        ],
        'totalsBreakdown' => [
            'net' => 100.0,
            'tax' => 19.0,
            'gross' => 119.0,
            'by_rate' => [['rate' => 19, 'net' => 100.0, 'tax' => 19.0, 'gross' => 119.0]],
        ],
        'giftRedemptions' => [],
        'introTextResolved' => 'Wir berechnen Ihnen folgende Artikel bzw. Dienstleistungen:',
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

/**
 * @param array<string, mixed> $context
 */
function rm6_pdf(array $context): string
{
    $html = AccountingPrintService::render(
        'voucher-document',
        $context,
        (string) $context['pageTitle'],
        [
            'document_styles' => true,
            'hide_print_button' => true,
            'for_pdf' => true,
            'html_lang' => 'de',
        ]
    );
    $options = new Dompdf\Options();
    $options->set('isRemoteEnabled', false);
    $options->set('isHtml5ParserEnabled', true);
    $options->set('defaultFont', 'DejaVu Sans');
    $options->set('defaultMediaType', 'print');
    $dompdf = new Dompdf\Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    $pdf = $dompdf->output();
    ok(is_string($pdf) && str_starts_with($pdf, '%PDF'), 'PDF entsteht');

    return $pdf;
}

$plan = (string) file_get_contents(DG_ROOT . '/docs/BELEG-MAIL-PDF-REST-PLAN.md');
$todos = (string) file_get_contents(DG_ROOT . '/docs/TODOS.md');
$viewSrc = (string) file_get_contents(DG_ROOT . '/views/print/voucher-document.php');
$wrapSrc = (string) file_get_contents(DG_ROOT . '/src/Accounting/AccountingPrintService.php');

ok(preg_match('/\|\s*RM5\s*\|\s*`\.ics` an Terminbestätigung, Absage und interne Buchungsmail\s*\|\s*\[x\]/u', $plan) === 1, 'Plan lässt RM5 abgehakt');
ok(preg_match('/\|\s*RM6\s*\|\s*Selftests und erneuter Versand auf Dev\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt RM6 ab');
ok(str_contains($todos, '**RM6 ✅**'), 'TODOS nennt RM6 als erledigt');
ok(str_contains($viewSrc, '$qrPx = !empty($forPdf) ? 90 : 120'), 'PDF setzt den GiroCode kleiner als die Mail');
ok(str_contains($wrapSrc, '.vd-bank__qr img, .vd-bank__qr svg { width: 24mm; height: 24mm; }'), 'PDF-Hülle begrenzt den GiroCode');

$item = [[
    'title' => 'Beratung vor Ort',
    'quantity' => '1',
    'unit' => 'Stück',
    'unit_price_gross' => '119.00',
    'tax_rate' => 19,
    'gross_amount' => '119.00',
]];
$bank = [
    'holder' => 'Beispiel GmbH',
    'iban' => 'DE89370400440532013000',
    'bank' => 'Beispielbank',
    'bic' => 'COBADEFFXXX',
];
$invoice = [
    'id' => 0,
    'document_kind' => VoucherDocumentKind::INVOICE,
    'voucher_type' => 'income',
    'invoice_number' => '12',
    'gross_amount' => '119.00',
];
$totals = [
    'net' => 100.0,
    'tax' => 19.0,
    'gross' => 119.0,
    'by_rate' => [['rate' => 19, 'net' => 100.0, 'tax' => 19.0, 'gross' => 119.0]],
];

ok(VoucherDocumentPdfService::isAvailable(), 'Dompdf ist geladen');
ok(extension_loaded('gd'), 'GD ist geladen');

$emptyPdf = rm6_pdf(rm6_context($item));
ok(rm6_page_count($emptyPdf) === 1, 'kurze Rechnung ohne IBAN bleibt eine Seite');
$emptyText = rm6_pdf_text($emptyPdf);
ok(!str_contains($emptyText, 'DE89370400440532013000'), 'ohne IBAN zeigt das PDF keine IBAN');
ok(!str_contains($emptyText, 'Zahlungsinformationen'), 'ohne IBAN zeigt das PDF keinen Zahlungsblock');

$paidBlock = VoucherDocumentPrintService::invoicePaymentBlock($invoice, true, $totals, null, [], false, true, $bank);
ok(is_array($paidBlock), 'gültige IBAN erzeugt den PDF-Zahlungsblock');
$paidPdf = rm6_pdf(rm6_context($item, [
    'primaryBank' => $bank,
    'paymentBlock' => $paidBlock,
]));
ok(rm6_page_count($paidPdf) === 1, 'kurze Rechnung mit Zahlungsblock bleibt eine Seite ohne Leerseite');
$paidText = rm6_pdf_text($paidPdf);
ok(str_contains($paidText, 'DE89370400440532013000'), 'PDF zeigt die IBAN');
ok(str_contains($paidText, '119,00'), 'PDF zeigt den Betrag');
ok(str_contains($paidText, 'Zahlungsinformationen'), 'PDF zeigt den Zahlungsblock');
ok(str_contains($paidText, 'USt-IdNr.'), 'PDF zeigt den Pflichtfuß auf derselben Seite');
ok(str_contains($paidText, 'BRUTTO') || str_contains($paidText, 'Brutto'), 'PDF zeigt die Spalte Brutto');

$many = [];
for ($i = 1; $i <= 36; $i++) {
    $many[] = [
        'title' => 'Position ' . $i . ' Montage und Material',
        'quantity' => '1',
        'unit' => 'Stück',
        'unit_price_gross' => '11.90',
        'tax_rate' => 19,
        'gross_amount' => '11.90',
    ];
}
$manyTotals = [
    'net' => 360.0,
    'tax' => 68.4,
    'gross' => 428.4,
    'by_rate' => [['rate' => 19, 'net' => 360.0, 'tax' => 68.4, 'gross' => 428.4]],
];
$manyBlock = VoucherDocumentPrintService::invoicePaymentBlock(
    array_merge($invoice, ['gross_amount' => '428.40']),
    true,
    $manyTotals,
    null,
    [],
    false,
    true,
    $bank
);
$manyPdf = rm6_pdf(rm6_context($many, [
    'primaryBank' => $bank,
    'paymentBlock' => $manyBlock,
    'totalsBreakdown' => $manyTotals,
    'voucher' => array_merge(rm6_context($many)['voucher'], ['gross_amount' => '428.40']),
]));
$manyPages = rm6_page_count($manyPdf);
ok($manyPages >= 2, 'viele Positionen dürfen mehrere Seiten füllen');
ok($manyPages <= 4, 'viele Positionen erzeugen keine Leerseite');
$manyText = rm6_pdf_text($manyPdf);
ok(str_contains($manyText, 'Position 1 '), 'viele Positionen zeigen die erste Position');
ok(str_contains($manyText, 'Position 36 '), 'viele Positionen zeigen die letzte Position');
ok(str_contains($manyText, 'DE89370400440532013000'), 'viele Positionen behalten die IBAN');
ok(str_contains($manyText, 'USt-IdNr.'), 'viele Positionen behalten den Pflichtfuß');

echo "beleg-mail-pdf-rm6-selftest: OK\n";
