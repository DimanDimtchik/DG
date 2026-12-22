<?php
declare(strict_types=1);

/**
 * RM3 — PDF für Dompdf: Logo, Spalten, Beträge, ohne Leerseiten.
 *
 * Usage: php bin/beleg-mail-pdf-rm3-selftest.php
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
function rm3_context(string $kind, array $extra = []): array
{
    $isDelivery = $kind === VoucherDocumentKind::DELIVERY_NOTE;
    $voucher = [
        'id' => 0,
        'document_kind' => $kind,
        'document_locale' => 'de',
        'voucher_type' => 'income',
        'invoice_number' => $isDelivery ? 'LS-2026-0002' : 'RE-2026-0012',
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
    ];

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
        'forPdf' => true,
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
        'documentStatusLabel' => '',
        'legalClauseBlocks' => [],
        'paymentTermsText' => '',
        'logoUrl' => '',
        'logoAlt' => '',
        'logoShapeClass' => 'wide',
        'mandatoryLines' => ['USt-IdNr.: DE123456789'],
        'totalsBreakdown' => [
            'net' => 150.0,
            'tax' => 28.5,
            'gross' => 178.5,
            'by_rate' => [['rate' => 19, 'net' => 150.0, 'tax' => 28.5, 'gross' => 178.5]],
        ],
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
 * @param array<string, mixed> $context
 */
function rm3_pdf_html(array $context, string $title): string
{
    return AccountingPrintService::render(
        'voucher-document',
        $context,
        $title,
        [
            'document_styles' => true,
            'hide_print_button' => true,
            'for_pdf' => true,
            'html_lang' => 'de',
        ]
    );
}

/**
 * @param array<string, mixed> $context
 * @return array{pdf: string, margin_pt: float}
 */
function rm3_render_pdf(string $html, array $context): array
{
    $rendered = VoucherDocumentPdfService::renderHtml($html, VoucherDocumentPdfService::stampFromContext($context));
    $pdf = $rendered['pdf'];
    ok(is_string($pdf) && str_starts_with($pdf, '%PDF'), 'PDF entsteht');

    return $rendered;
}

function rm3_page_count(string $pdf): int
{
    preg_match_all('/\/Type\s*\/Page(?!s)/', $pdf, $matches);

    return count($matches[0]);
}


function rm3_pdf_text(string $pdf): string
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
                } else {
                    $decoded = strtr($decoded, [
                        "\x80" => '€',
                        "\xfc" => 'ü',
                        "\xdc" => 'Ü',
                        "\xe4" => 'ä',
                        "\xc4" => 'Ä',
                        "\xf6" => 'ö',
                        "\xd6" => 'Ö',
                        "\xdf" => 'ß',
                        "\xb7" => '·',
                    ]);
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
$printSrc = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherDocumentPrintService.php');
$pdfSrc = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherDocumentPdfService.php');
$wrapSrc = (string) file_get_contents(DG_ROOT . '/src/Accounting/AccountingPrintService.php');
$viewSrc = (string) file_get_contents(DG_ROOT . '/views/print/voucher-document.php');

ok(preg_match('/\|\s*RM1\s*\|\s*Beleglogo in Mail und PDF\s*\|\s*\[x\]/u', $plan) === 1, 'Plan lässt RM1 abgehakt');
ok(preg_match('/\|\s*RM2\s*\|\s*Positionen und Summen in der Belegmail als Tabelle\s*\|\s*\[x\]/u', $plan) === 1, 'Plan lässt RM2 abgehakt');
ok(preg_match('/\|\s*RM3\s*\|\s*PDF für Dompdf: Logo, Spalten, Beträge, ohne Leerseiten\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt RM3 ab');
ok(str_contains($plan, 'Viele Positionen dürfen mehrere Seiten füllen'), 'Plan erlaubt mehrere Seiten bei vielen Positionen');
ok(str_contains($plan, 'Jede PDF-Seite trägt Belegnummer'), 'Plan verlangt eindeutige Angaben auf jeder PDF-Seite');
ok(str_contains($todos, '**RM3 ✅**'), 'TODOS nennt RM3 als erledigt');
ok(str_contains($todos, 'RM4'), 'TODOS zeigt als Nächstes RM4');
ok(str_contains($printSrc, "'for_pdf' => true"), 'Anhang-HTML fordert die PDF-Hülle');
ok(str_contains($printSrc, "'forPdf' => \$forPdf"), 'Druckkontext kennt die PDF-Ausgabe');
ok(str_contains($wrapSrc, 'wrapPdfDocument'), 'Druckdienst hat eine eigene PDF-Hülle');
ok(!preg_match('/html\s*,\s*body\s*\{[^}]*margin:\s*0/', $wrapSrc), 'PDF-Hülle setzt html-margin nicht auf 0');
ok(str_contains($pdfSrc, "defaultMediaType', 'print'") || str_contains($pdfSrc, "set('defaultMediaType', 'print')"), 'Dompdf nutzt das Druckmedium');
ok(str_contains($viewSrc, 'empty($forEmail) && empty($forPdf)'), 'PDF lässt die Faltmarken weg');

ok(extension_loaded('gd'), 'GD ist geladen, damit Dompdf das Logo einbetten kann');
ok(VoucherDocumentPdfService::isAvailable(), 'Dompdf ist geladen');

$mediaId = '20261222193000_c3d4e5';
ok(MediaId::isValid($mediaId), 'Test-Medienkennung ist gültig');
$mediaDir = DG_STORAGE . '/media/' . $mediaId;
if (!is_dir($mediaDir) && !mkdir($mediaDir, 0755, true) && !is_dir($mediaDir)) {
    ok(false, 'Testverzeichnis für das Logo ließ sich anlegen');
}
$pngPath = $mediaDir . '/logo.png';
$image = imagecreatetruecolor(160, 48);
ok($image !== false, 'Testlogo lässt sich erzeugen');
$bg = imagecolorallocate($image, 28, 35, 48);
$fg = imagecolorallocate($image, 184, 148, 47);
imagefilledrectangle($image, 0, 0, 159, 47, $bg);
imagefilledrectangle($image, 10, 10, 149, 37, $fg);
ok(imagepng($image, $pngPath), 'Testlogo ist geschrieben');
imagedestroy($image);
$logoReal = realpath($pngPath);
ok(is_string($logoReal) && is_file($logoReal), 'Testlogo ist auffindbar');

$screenHtml = AccountingPrintService::render(
    'voucher-document',
    rm3_context(VoucherDocumentKind::INVOICE, ['forPdf' => false, 'logoUrl' => $logoReal, 'logoAlt' => 'Firmenlogo']),
    'Rechnung RE-2026-0012',
    ['document_styles' => true, 'html_lang' => 'de']
);
ok(str_contains($screenHtml, 'class="vd-a4"'), 'Bildschirmdruck behält das A4-Blatt');
ok(str_contains($screenHtml, '<div class="vd-fold-marks"'), 'Bildschirmdruck behält die Faltmarken');

foreach (
    [
        'Rechnung' => rm3_context(VoucherDocumentKind::INVOICE, [
            'logoUrl' => $logoReal,
            'logoAlt' => 'Firmenlogo',
        ]),
        'Lieferschein' => rm3_context(VoucherDocumentKind::DELIVERY_NOTE, [
            'logoUrl' => $logoReal,
            'logoAlt' => 'Firmenlogo',
        ]),
    ] as $label => $context
) {
    $title = (string) $context['pageTitle'];
    $html = rm3_pdf_html($context, $title);
    ok(!str_contains($html, 'class="vd-a4"'), $label . '-PDF-HTML hat kein Bildschirm-A4');
    ok(!str_contains($html, 'min-height: 297mm'), $label . '-PDF-HTML hat keine Bildschirm-Mindesthöhe');
    ok(!str_contains($html, '<div class="vd-fold-marks"'), $label . '-PDF-HTML hat keine Faltmarken');
    ok(!str_contains($html, '<div class="vd-page-footer"'), $label . '-PDF-HTML hat keinen Bildschirmfuß');
    ok(!str_contains($html, 'markPages'), $label . '-PDF-HTML hat keine Seitenmarken-Skriptzeile');
    ok(str_contains($html, 'src="' . htmlspecialchars($logoReal, ENT_QUOTES, 'UTF-8') . '"')
        || str_contains($html, 'src="' . $logoReal . '"'), $label . '-PDF-HTML zeigt die lokale Logodatei');
    ok(!str_contains($html, '/app/media?'), $label . '-PDF-HTML enthält keinen Medien-Login-Link');
    ok(str_contains($html, 'BRUTTO') || str_contains($html, 'Brutto'), $label . '-PDF-HTML enthält die Spalte Brutto');
    ok(str_contains($html, '119,00 €'), $label . '-PDF-HTML enthält den Positionsbetrag');
    ok(str_contains($html, '178,50 €'), $label . '-PDF-HTML enthält den Gesamtbetrag');
    ok(str_contains($html, 'Tel. 030 123'), $label . '-PDF-HTML enthält die rechte Firmenspalte');
    ok(str_contains($html, 'USt-IdNr.') && str_contains($html, 'DE123456789'), $label . '-PDF-HTML enthält die USt-IdNr. rechts');

    $rendered = rm3_render_pdf($html, $context);
    $pdf = $rendered['pdf'];
    ok(rm3_page_count($pdf) === 1, $label . '-PDF mit wenigen Positionen bleibt eine Seite ohne Leerseite');
    ok($rendered['margin_pt'] >= 36.0, $label . '-PDF hält den Seitenrand von 14 mm ein');
    ok(str_contains($pdf, '/Subtype /Image') || str_contains($pdf, '/Subtype/Image'), $label . '-PDF bettet das Logo ein');
    ok(!str_contains($pdf, 'Firmenlogo'), $label . '-PDF zeigt den Alternativtext nicht als Ersatz');

    $text = rm3_pdf_text($pdf);
    ok($text !== '', $label . '-PDF-Text ist lesbar');
    ok(str_contains($text, 'Beispiel GmbH'), $label . '-PDF zeigt den Firmennamen');
    ok(str_contains($text, 'Tel. 030 123'), $label . '-PDF zeigt die Telefonnummer der Firmenspalte');
    ok(str_contains($text, 'info@example.test'), $label . '-PDF zeigt die E-Mail der Firmenspalte');
    ok(str_contains($text, 'DE123456789'), $label . '-PDF zeigt die USt-IdNr.');
    ok(str_contains($text, 'BRUTTO') || str_contains($text, 'Brutto'), $label . '-PDF zeigt die Spalte Brutto');
    ok(str_contains($text, '119,00'), $label . '-PDF zeigt den Positionsbetrag');
    ok(str_contains($text, '59,50'), $label . '-PDF zeigt den zweiten Positionsbetrag');
    ok(str_contains($text, '150,00'), $label . '-PDF zeigt die Nettosumme');
    ok(str_contains($text, '28,50'), $label . '-PDF zeigt die Umsatzsteuer');
    ok(str_contains($text, '178,50'), $label . '-PDF zeigt den Gesamtbetrag');
    ok(str_contains($text, 'Beratung vor Ort'), $label . '-PDF zeigt die Positionsbezeichnung');
    ok(!str_contains($text, 'DG CRM'), $label . '-PDF trägt keinen abgerutschten Bildschirmfuß');
    ok(str_contains($text, 'Seite 1 von 1'), $label . '-PDF trägt den Seitenzähler');
    ok(str_contains($text, $label === 'Rechnung' ? 'Rechnungsdatum' : 'Datum'), $label . '-PDF trägt das Belegdatum auf der Seite');
    ok(!str_contains($text, 'Übertrag'), $label . '-PDF mit einer Seite braucht keinen Übertrag');
    ok(str_contains($html, 'data-vd-gross='), $label . '-PDF-HTML kennzeichnet die Positionsbeträge für den Übertrag');
}

$manyItems = [];
for ($i = 1; $i <= 36; $i++) {
    $manyItems[] = [
        'title' => 'Position ' . $i . ' Montage und Material',
        'quantity' => '1',
        'unit' => 'Stück',
        'unit_price_gross' => '11.90',
        'tax_rate' => 19,
        'gross_amount' => '11.90',
    ];
}
foreach (
    [
        'Rechnung' => VoucherDocumentKind::INVOICE,
        'Lieferschein' => VoucherDocumentKind::DELIVERY_NOTE,
    ] as $label => $kind
) {
    $many = rm3_context($kind, [
        'logoUrl' => $logoReal,
        'logoAlt' => 'Firmenlogo',
        'items' => $manyItems,
        'voucher' => array_merge(rm3_context($kind)['voucher'], [
            'gross_amount' => '428.40',
            'delivery_date' => '2026-12-20',
        ]),
        'totalsBreakdown' => [
            'net' => 360.0,
            'tax' => 68.4,
            'gross' => 428.4,
            'by_rate' => [['rate' => 19, 'net' => 360.0, 'tax' => 68.4, 'gross' => 428.4]],
        ],
    ]);
    $manyHtml = rm3_pdf_html($many, (string) $many['pageTitle']);
    $manyRendered = rm3_render_pdf($manyHtml, $many);
    $manyPdf = $manyRendered['pdf'];
    $manyPages = rm3_page_count($manyPdf);
    ok($manyPages >= 2, $label . '-PDF mit vielen Positionen darf mehrere Seiten haben');
    ok($manyPages <= 3, $label . '-PDF mit vielen Positionen erzeugt keine Leerseite');
    $manyText = rm3_pdf_text($manyPdf);
    ok(str_contains($manyText, 'Position 1 '), $label . '-PDF mit vielen Positionen zeigt die erste Position');
    ok(str_contains($manyText, 'Position 36 '), $label . '-PDF mit vielen Positionen zeigt die letzte Position');
    ok(str_contains($manyText, '428,40'), $label . '-PDF mit vielen Positionen zeigt den Gesamtbetrag');
    ok(str_contains($manyText, 'BRUTTO') || str_contains($manyText, 'Brutto'), $label . '-PDF mit vielen Positionen behält die Spalte Brutto');
    ok(str_contains($manyText, 'Seite 1 von ' . $manyPages), $label . '-PDF mit vielen Positionen zählt die erste Seite');
    ok(str_contains($manyText, 'Seite ' . $manyPages . ' von ' . $manyPages), $label . '-PDF mit vielen Positionen zählt die letzte Seite');
    ok(str_contains($manyText, 'Lieferdatum 20.12.2026'), $label . '-PDF mit vielen Positionen nennt das Lieferdatum');
    ok(str_contains($manyText, 'Übertrag'), $label . '-PDF mit vielen Positionen trägt den Übertrag');
}

$fiveItems = [];
for ($i = 1; $i <= 90; $i++) {
    $fiveItems[] = [
        'title' => 'Position ' . $i . ' Montage und Material',
        'quantity' => '1',
        'unit' => 'Stück',
        'unit_price_gross' => '11.90',
        'tax_rate' => 19,
        'gross_amount' => '11.90',
    ];
}
$five = rm3_context(VoucherDocumentKind::INVOICE, [
    'logoUrl' => $logoReal,
    'logoAlt' => 'Firmenlogo',
    'items' => $fiveItems,
    'voucher' => array_merge(rm3_context(VoucherDocumentKind::INVOICE)['voucher'], [
        'gross_amount' => '1071.00',
        'delivery_date' => '2026-12-20',
    ]),
    'totalsBreakdown' => [
        'net' => 900.0,
        'tax' => 171.0,
        'gross' => 1071.0,
        'by_rate' => [['rate' => 19, 'net' => 900.0, 'tax' => 171.0, 'gross' => 1071.0]],
    ],
]);
$fiveHtml = rm3_pdf_html($five, (string) $five['pageTitle']);
$fiveRendered = rm3_render_pdf($fiveHtml, $five);
$fivePdf = $fiveRendered['pdf'];
$fivePages = rm3_page_count($fivePdf);
ok($fivePages >= 5, 'Rechnung-PDF mit sehr vielen Positionen füllt mindestens fünf Seiten');
$fiveText = rm3_pdf_text($fivePdf);
ok(str_contains($fiveText, 'RE-2026-0012'), 'Fünfseitige Rechnung nennt die Rechnungsnummer');
ok(str_contains($fiveText, 'Rechnungsdatum 21.12.2026'), 'Fünfseitige Rechnung nennt das Rechnungsdatum');
ok(str_contains($fiveText, 'Lieferdatum 20.12.2026'), 'Fünfseitige Rechnung nennt das Lieferdatum');
for ($page = 1; $page <= $fivePages; $page++) {
    ok(str_contains($fiveText, 'Seite ' . $page . ' von ' . $fivePages), 'Fünfseitige Rechnung trägt Seite ' . $page . ' von ' . $fivePages);
}
ok(str_contains($fiveText, 'Übertrag'), 'Fünfseitige Rechnung trägt den Übertrag');
ok(str_contains($fiveText, 'Position 90 '), 'Fünfseitige Rechnung zeigt die letzte Position');
ok(str_contains($fiveText, '1.071,00'), 'Fünfseitige Rechnung zeigt den Gesamtbetrag');

@unlink($pngPath);
@rmdir($mediaDir);

echo "beleg-mail-pdf-rm3-selftest: OK\n";
exit(0);
