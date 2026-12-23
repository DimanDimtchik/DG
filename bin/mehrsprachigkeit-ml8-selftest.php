<?php
declare(strict_types=1);

/** ML8: Kundenbeleg, PDF-HTML und Begleitmail folgen der Dokumentsprache. */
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
 * @return array<string, string>
 */
function ml8_catalog(string $locale): array
{
    $path = DG_ROOT . '/locales/' . $locale . '/documents.json';
    $data = json_decode((string) file_get_contents($path), true);
    ok(is_array($data), $locale . ' Belegkatalog ist lesbar');

    return $data;
}

/**
 * @param array<string, mixed> $extra
 * @return array<string, mixed>
 */
function ml8_context(string $locale, array $extra = []): array
{
    $voucher = [
        'id' => 0,
        'document_kind' => 'invoice',
        'document_locale' => $locale,
        'voucher_type' => 'income',
        'invoice_number' => 'RE-2026-0042',
        'voucher_date' => '2026-04-03',
        'delivery_date' => '',
        'supplier_name' => 'Beispielkunde',
        'description' => 'Freier Betreff bleibt',
        'document_intro_text' => 'Eigene Einleitung bleibt deutsch.',
        'document_footer_text' => '',
        'gross_amount' => '119.00',
        'discount_amount' => '0',
        'gift_redeemed_amount' => '0',
        'notes' => '',
    ];

    return array_merge([
        'voucher' => $voucher,
        'documentLocale' => $locale,
        'kind' => 'invoice',
        'kindLabel' => DocumentLocale::kindLabel($locale, 'invoice', 'income'),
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
        'pageTitle' => 'Invoice',
        'companyBlock' => ['name' => 'Beispiel GmbH', 'lines' => ['USt-IdNr. DE123'], 'owner' => ''],
        'customerBlock' => ['name' => 'Beispielkunde', 'lines' => []],
        'legalNotice' => '',
        'footerNotice' => '',
        'primaryBank' => ['holder' => 'Beispiel GmbH', 'iban' => 'DE001234', 'bank' => 'Bank', 'bic' => 'COBADEFF'],
        'documentStatusLabel' => '',
        'legalClauseBlocks' => [],
        'paymentTermsText' => PaymentTermsService::composeText(
            [['days' => 14, 'adjustment_percent' => 0.0, 'label' => 'Netto']],
            '2026-04-03',
            '2026-04-17',
            $locale
        ),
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
        'introTextResolved' => 'Eigene Einleitung bleibt deutsch.',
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

$de = ml8_catalog('de');
$en = ml8_catalog('en');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Belegschlüssel');
foreach ($de as $key => $text) {
    ok(is_string($key) && str_starts_with($key, 'crm.documents.'), 'Schlüssel ist sprachneutral: ' . $key);
    ok(is_string($text) && trim($text) !== '', 'Deutscher Belegtext ist gesetzt: ' . $key);
    ok(isset($en[$key]) && is_string($en[$key]) && trim($en[$key]) !== '', 'Englischer Belegtext ist gesetzt: ' . $key);
    ok($en[$key] !== $key && $text !== $key, 'Schlüssel erscheint nicht als Text: ' . $key);
}

UiLocale::reset();
UiLocale::use('en');
ok(DocumentLocale::text('de', 'crm.documents.kind.invoice', 'Rechnung') === 'Rechnung', 'deutsche Dokumentsprache bleibt deutsch, auch wenn die Oberfläche englisch ist');
ok(DocumentLocale::text('en', 'crm.documents.kind.invoice', 'Rechnung') === 'Invoice', 'englische Dokumentsprache zeigt Invoice');
ok(DocumentLocale::text('en', 'crm.documents.missing', 'Rückfall') === 'Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(DocumentLocale::kindLabel('en', 'invoice') === 'Invoice', 'Rechnung heißt auf dem englischen Beleg Invoice');
ok(DocumentLocale::kindLabel('en', '', 'credit') === 'Credit note', 'Kundengutschrift heißt Credit note');
ok(DocumentLocale::factoryText('en', 'Eigene Einleitung bleibt deutsch.', VoucherDocumentKind::defaultPositionIntroText('invoice'), 'crm.documents.intro.invoice') === 'Eigene Einleitung bleibt deutsch.', 'eigener Einleitungstext bleibt');
ok(
    DocumentLocale::factoryText('en', VoucherDocumentKind::defaultPositionIntroText('invoice'), VoucherDocumentKind::defaultPositionIntroText('invoice'), 'crm.documents.intro.invoice')
        === 'We invoice the following articles or services:',
    'unveränderter Standardvortext folgt der Dokumentsprache'
);

$termsEn = PaymentTermsService::composeText(
    [['days' => 14, 'adjustment_percent' => 0.0, 'label' => 'Netto']],
    '2026-04-03',
    '2026-04-17',
    'en'
);
ok(str_contains($termsEn, 'Payment terms:'), 'Zahlungsbedingungen folgen der Dokumentsprache');
ok(str_contains($termsEn, '17.04.2026'), 'Fälligkeitsdatum bleibt TT.MM.JJJJ');
ok(!str_contains($termsEn, '04/17/2026') && !str_contains($termsEn, '17/04/2026'), 'kein vertauschtes Datum');
$termsDe = PaymentTermsService::composeText(
    [['days' => 14, 'adjustment_percent' => 0.0, 'label' => 'Netto']],
    '2026-04-03',
    '2026-04-17'
);
ok(str_contains($termsDe, 'Zahlungsbedingungen:'), 'Formularvorschau der Zahlungsbedingungen bleibt deutsch');

$introEn = VoucherDocumentPrintService::defaultEmailIntro([
    'document_kind' => 'invoice',
    'document_locale' => 'en',
    'invoice_number' => 'RE-2026-0042',
    'voucher_type' => 'income',
]);
ok(str_contains($introEn, 'Hello,'), 'Begleitmail beginnt englisch');
ok(str_contains($introEn, 'Invoice'), 'Begleitmail nennt Invoice');
ok(str_contains($introEn, 'RE-2026-0042'), 'Belegnummer bleibt in der Begleitmail');
ok(str_contains($introEn, 'Kind regards'), 'Grußformel folgt der Dokumentsprache');
$introDe = VoucherDocumentPrintService::defaultEmailIntro([
    'document_kind' => 'invoice',
    'document_locale' => 'de',
    'invoice_number' => 'RE-2026-0042',
    'voucher_type' => 'income',
]);
ok(str_contains($introDe, 'Guten Tag,'), 'deutsche Begleitmail bleibt deutsch');

$htmlEn = AccountingPrintService::renderBody('voucher-document', ml8_context('en'));
ok(str_contains($htmlEn, 'Invoice'), 'englischer Druck zeigt Invoice');
ok(str_contains($htmlEn, 'Invoice date'), 'englischer Druck zeigt Invoice date');
ok(str_contains($htmlEn, '03.04.2026'), 'Belegdatum bleibt 03.04.2026');
ok(str_contains($htmlEn, 'Line items'), 'Positionen heißen Line items');
ok(str_contains($htmlEn, 'Total'), 'Gesamtbetrag heißt Total');
ok(str_contains($htmlEn, 'Payment details'), 'Zahlungsblock ist englisch');
ok(str_contains($htmlEn, 'RE-2026-0042'), 'Belegnummer bleibt');
ok(str_contains($htmlEn, '119,00'), 'Betrag bleibt deutsch geschrieben');
ok(str_contains($htmlEn, 'Eigene Einleitung bleibt deutsch.'), 'Freitext der Einleitung bleibt');
ok(str_contains($htmlEn, 'Beratung vor Ort'), 'Positionsbezeichnung bleibt');
ok(str_contains($htmlEn, 'translate="no"'), 'geschützte Werte bleiben markiert');
ok(!str_contains($htmlEn, '>Rechnung<'), 'englischer Druck zeigt nicht die deutsche Art');
ok(!str_contains($htmlEn, 'crm.documents.'), 'kein Katalogschlüssel im Druck');

$htmlDe = AccountingPrintService::renderBody('voucher-document', ml8_context('de'));
ok(str_contains($htmlDe, 'Rechnung'), 'deutscher Druck zeigt Rechnung');
ok(str_contains($htmlDe, 'Rechnungsdatum'), 'deutscher Druck zeigt Rechnungsdatum');
ok(str_contains($htmlDe, '03.04.2026'), 'deutscher Druck behält das Datum');

$shell = AccountingPrintService::render(
    'voucher-document',
    ml8_context('en'),
    'Invoice RE-2026-0042',
    ['document_styles' => true, 'hide_print_button' => true, 'html_lang' => 'en']
);
ok(str_contains($shell, '<html lang="en">'), 'PDF-Hülle setzt die Dokumentsprache');
$internal = (string) file_get_contents(DG_ROOT . '/src/Accounting/AccountingPrintService.php');
ok(str_contains($internal, '<html lang="de">'), 'interne Druckhülle bleibt deutsch');

$print = (string) file_get_contents(DG_ROOT . '/views/print/voucher-document.php');
ok(str_contains($print, 'DocumentLocale::text'), 'Belegdruck liest die Dokumentsprache');
ok(str_contains($print, 'Belegkette (intern)'), 'interne Belegkette bleibt deutsch');
$ustva = (string) file_get_contents(DG_ROOT . '/views/print/ustva.php');
ok(!str_contains($ustva, 'DocumentLocale::'), 'UStVA bleibt außerhalb der Dokumentsprache');

$mail = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherDocumentMailService.php');
ok(str_contains($mail, 'defaultEmailSubject'), 'Begleitmail nutzt den Standardbetreff');
$dunning = (string) file_get_contents(DG_ROOT . '/src/Accounting/DunningService.php');
ok(str_contains($dunning, 'localizeLevel'), 'Mahnung übersetzt nur den Standardwortlaut');
ok(DocumentLocale::text('en', 'crm.documents.dunning.reminder.subject', '') === 'Payment reminder — Invoice {RECHNUNGSNR}', 'Mahnbetreff ist englisch vorbereitet');
ok(str_contains(DocumentLocale::text('en', 'crm.documents.dunning.reminder.intro', ''), '{BELEGDATUM}'), 'Mahnung behält die Datumsmarke');

$gift = GiftVoucherLegal::invoiceLineDescription('Mehrzweck-Gutschein', 'GS-1', '2029-12-31', 'en');
ok(str_contains($gift, 'Multi-purpose voucher'), 'Gutscheinzeile folgt der Dokumentsprache');
ok(str_contains($gift, '31.12.2029'), 'Gutscheindatum bleibt TT.MM.JJJJ');

UiLocale::reset();
echo "ML8 Selftest bestanden.\n";
