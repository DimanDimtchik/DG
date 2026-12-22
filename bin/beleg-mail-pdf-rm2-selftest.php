<?php
declare(strict_types=1);

/**
 * RM2 — Positionen und Summen in der Belegmail als Tabelle.
 *
 * Usage: php bin/beleg-mail-pdf-rm2-selftest.php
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
function rm2_context(string $kind, array $extra = []): array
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
        'forEmail' => true,
        'showChain' => false,
        'customerFacing' => true,
        'pageTitle' => ($isDelivery ? 'Lieferschein ' : 'Rechnung ') . $voucher['invoice_number'],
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
            'net' => 150.0,
            'tax' => 28.5,
            'gross' => 178.5,
            'by_rate' => [['rate' => 19, 'net' => 150.0, 'tax' => 28.5, 'gross' => 178.5]],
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

/**
 * @return array{positions: DOMElement, totals: DOMElement}
 */
function rm2_tables(string $html, string $label): array
{
    $dom = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    ok($loaded, $label . ': HTML ist lesbar');

    $xpath = new DOMXPath($dom);
    $positions = $xpath->query('//table[contains(concat(" ", normalize-space(@class), " "), " vd-positions ")]')->item(0);
    $totals = $xpath->query('//table[contains(concat(" ", normalize-space(@class), " "), " vd-totals ")]')->item(0);
    ok($positions instanceof DOMElement, $label . ': Positionstabelle ist vorhanden');
    ok($totals instanceof DOMElement, $label . ': Summentabelle ist vorhanden');

    return ['positions' => $positions, 'totals' => $totals];
}

function rm2_assert_mail_table(DOMElement $table, string $label, int $minCols, int $minBodyRows, bool $expectHeader): void
{
    $style = (string) $table->getAttribute('style');
    ok(str_contains($style, 'border-collapse:collapse'), $label . ': Tabelle hat Inline-Rahmen');
    ok(str_contains($style, 'width:100%'), $label . ': Tabelle ist so breit wie die Mail');
    ok($table->getAttribute('width') === '100%', $label . ': Tabelle setzt width für Mailprogramme');

    if ($expectHeader) {
        $headers = $table->getElementsByTagName('th');
        ok($headers->length >= $minCols, $label . ': Kopfzeile hat die Spalten');
        foreach ($headers as $th) {
            if (!$th instanceof DOMElement) {
                continue;
            }
            $thStyle = (string) $th->getAttribute('style');
            ok(str_contains($thStyle, 'padding:'), $label . ': Kopfzelle hat Innenabstand');
            ok(str_contains($thStyle, 'border-bottom:'), $label . ': Kopfzelle hat Trennlinie');
            ok(str_contains($thStyle, 'background-color:'), $label . ': Kopfzelle hat Hintergrund');
        }
    }

    $rows = $table->getElementsByTagName('tr');
    $bodyRows = 0;
    foreach ($rows as $row) {
        if (!$row instanceof DOMElement) {
            continue;
        }
        $cells = [];
        foreach ($row->childNodes as $child) {
            if ($child instanceof DOMElement && in_array(strtolower($child->tagName), ['td', 'th'], true)) {
                $cells[] = $child;
            }
        }
        if ($cells === [] || strtolower($cells[0]->tagName) === 'th') {
            continue;
        }
        $bodyRows++;
        ok(count($cells) >= $minCols, $label . ': Datenzeile behält die Spalten');
        foreach ($cells as $cell) {
            $cellStyle = (string) $cell->getAttribute('style');
            ok(str_contains($cellStyle, 'padding:'), $label . ': Datenzelle hat Innenabstand');
            ok(
                str_contains($cellStyle, 'border-bottom:') || str_contains($cellStyle, 'border-top:'),
                $label . ': Datenzelle hat Trennlinie'
            );
        }
        $amount = trim((string) $cells[count($cells) - 1]->textContent);
        ok($amount !== '', $label . ': Betragsspalte ist gefüllt');
    }
    ok($bodyRows >= $minBodyRows, $label . ': Tabelle hat die erwarteten Datenzeilen');
}

$plan = (string) file_get_contents(DG_ROOT . '/docs/BELEG-MAIL-PDF-REST-PLAN.md');
$todos = (string) file_get_contents(DG_ROOT . '/docs/TODOS.md');
$viewSrc = (string) file_get_contents(DG_ROOT . '/views/print/voucher-document.php');
ok(preg_match('/\|\s*RM1\s*\|\s*Beleglogo in Mail und PDF\s*\|\s*\[x\]/u', $plan) === 1, 'Plan lässt RM1 abgehakt');
ok(preg_match('/\|\s*RM2\s*\|\s*Positionen und Summen in der Belegmail als Tabelle\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt RM2 ab');
ok(str_contains($todos, '**RM2 ✅**'), 'TODOS nennt RM2 als erledigt');
ok(str_contains($todos, 'RM3'), 'TODOS zeigt als Nächstes RM3');
ok(str_contains($viewSrc, 'border-collapse:collapse'), 'Belegansicht setzt Inline-Rahmen für die Mailtabelle');
ok(str_contains($viewSrc, '$mailPosTableAttr'), 'Belegansicht unterscheidet Mail und Druck bei der Positionstabelle');

$headers = ['Bezeichnung', 'Menge', 'Einzelpreis', 'USt %', 'Brutto'];

foreach (
    [
        'Rechnung' => rm2_context(VoucherDocumentKind::INVOICE),
        'Lieferschein' => rm2_context(VoucherDocumentKind::DELIVERY_NOTE),
    ] as $label => $context
) {
    $html = AccountingPrintService::renderBody('voucher-document', $context);
    foreach ($headers as $header) {
        ok(str_contains($html, $header), $label . '-Mail enthält Spalte ' . $header);
    }
    ok(str_contains($html, 'Beratung vor Ort'), $label . '-Mail enthält die erste Bezeichnung');
    ok(str_contains($html, 'Materialpauschale'), $label . '-Mail enthält die zweite Bezeichnung');
    ok(str_contains($html, '59,50 €'), $label . '-Mail zeigt den Einzelpreis');
    ok(str_contains($html, '119,00 €'), $label . '-Mail zeigt den Positionsbetrag');
    ok(str_contains($html, '150,00 €'), $label . '-Mail zeigt die Nettosumme');
    ok(str_contains($html, '28,50 €'), $label . '-Mail zeigt die Umsatzsteuer');
    ok(str_contains($html, '178,50 €'), $label . '-Mail zeigt den Gesamtbetrag');

    $tables = rm2_tables($html, $label);
    rm2_assert_mail_table($tables['positions'], $label . '-Positionen', 5, 2, true);
    rm2_assert_mail_table($tables['totals'], $label . '-Summen', 2, 3, false);

    $stripped = preg_replace('/\sclass="[^"]*"/', '', $html) ?? $html;
    ok(!str_contains($stripped, 'class="vd-positions"'), $label . ': Klassen sind für den Mailcheck entfernt');
    $plain = new DOMDocument();
    $plain->loadHTML('<?xml encoding="UTF-8">' . $stripped);
    $plainXpath = new DOMXPath($plain);
    $plainPos = $plainXpath->query('//table[@width="100%"]')->item(0);
    ok($plainPos instanceof DOMElement, $label . ': Tabelle bleibt ohne CSS-Klasse eine Tabelle');
    ok($plainPos->getElementsByTagName('th')->length === 5, $label . ': fünf Spalten bleiben ohne CSS-Klasse');
    ok(str_contains((string) $plainPos->getAttribute('style'), 'border-collapse:collapse'), $label . ': Inline-Stil bleibt ohne CSS-Klasse');
}

$htmlDiscount = AccountingPrintService::renderBody('voucher-document', rm2_context(VoucherDocumentKind::INVOICE, [
    'voucher' => array_merge(rm2_context(VoucherDocumentKind::INVOICE)['voucher'], [
        'discount_amount' => '10.00',
    ]),
]));
ok(str_contains($htmlDiscount, 'Abzgl. Rabatt / Skonto'), 'Rechnungsmail zeigt den Rabatt');
ok(str_contains($htmlDiscount, '10,00 €'), 'Rechnungsmail zeigt den Rabattbetrag');
ok(str_contains($htmlDiscount, 'Zahlbetrag'), 'Rechnungsmail zeigt den Zahlbetrag');
ok(str_contains($htmlDiscount, '168,50 €'), 'Rechnungsmail zeigt den Zahlbetrag nach Rabatt');
$discountTables = rm2_tables($htmlDiscount, 'Rechnung mit Rabatt');
rm2_assert_mail_table($discountTables['totals'], 'Rechnung mit Rabatt Summen', 2, 5, false);

$htmlPrint = AccountingPrintService::renderBody('voucher-document', rm2_context(VoucherDocumentKind::INVOICE, [
    'forEmail' => false,
]));
ok(str_contains($htmlPrint, '<table class="vd-positions">'), 'Druck behält die Positionstabelle ohne Mail-Attribute');
ok(!str_contains($htmlPrint, 'border-collapse:collapse'), 'Druck setzt keine Mail-Inline-Stile an der Tabelle');
ok(str_contains($htmlPrint, 'Bezeichnung'), 'Druck behält die Spalte Bezeichnung');
ok(str_contains($htmlPrint, '178,50 €'), 'Druck behält den Gesamtbetrag');

echo "beleg-mail-pdf-rm2-selftest: OK\n";
exit(0);
