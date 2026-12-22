<?php
declare(strict_types=1);

/**
 * ML9: Guard gegen sichtbare Katalogschlüssel und gegen eine Datumsform
 * abweichend von TT.MM.JJJJ. Akademie-Hinweis und Closeout stehen im Plan.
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

function must(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
}

/**
 * @return array<string, string>
 */
function ml9_catalog(string $locale): array
{
    $merged = [];
    $files = glob(DG_ROOT . '/locales/' . $locale . '/*.json') ?: [];
    sort($files, SORT_STRING);
    ok($files !== [], $locale . ' Katalogdateien sind vorhanden');
    foreach ($files as $file) {
        $data = json_decode((string) file_get_contents($file), true);
        must(is_array($data), basename($file) . ' ist lesbar');
        foreach ($data as $key => $text) {
            must(is_string($key) && is_string($text), basename($file) . ' enthält nur Textschlüssel');
            $merged[$key] = $text;
        }
    }

    return $merged;
}

/**
 * @return array<string, mixed>
 */
function ml9_voucher_context(string $locale): array
{
    return [
        'voucher' => [
            'id' => 0,
            'document_kind' => 'invoice',
            'document_locale' => $locale,
            'voucher_type' => 'income',
            'invoice_number' => 'RE-2026-0042',
            'voucher_date' => '2026-04-03',
            'delivery_date' => '2026-04-04',
            'supplier_name' => 'Beispielkunde',
            'description' => 'Freier Betreff bleibt',
            'document_intro_text' => 'Eigene Einleitung bleibt.',
            'document_footer_text' => '',
            'gross_amount' => '119.00',
            'discount_amount' => '0',
            'gift_redeemed_amount' => '0',
            'notes' => '',
        ],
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
        'introTextResolved' => 'Eigene Einleitung bleibt.',
        'footerTextResolved' => '',
        'validUntil' => '2026-04-17',
        'internalNotes' => '',
        'kleinunternehmerHint' => '',
        'photovoltaikHint' => '',
        'depositBlock' => null,
        'provenanceBlock' => null,
        'signatureBlock' => null,
        'tseBlock' => null,
    ];
}

function ml9_has_catalog_key(string $text): bool
{
    return preg_match('/\bcrm\.[a-z][a-z0-9_.]*\b/', $text) === 1;
}

$de = ml9_catalog('de');
$en = ml9_catalog('en');
ok($de !== [], 'deutscher Katalog ist gefüllt');

foreach ($de as $key => $text) {
    must(str_starts_with($key, 'crm.'), 'Schlüssel ist sprachneutral: ' . $key);
    must(trim($text) !== '', 'deutscher Katalogtext ist gesetzt: ' . $key);
    must($text !== $key, 'deutscher Text ist nicht der Schlüssel: ' . $key);
    must(!ml9_has_catalog_key($text), 'deutscher Text zeigt keinen Katalogschlüssel: ' . $key);
    if (!array_key_exists($key, $en)) {
        continue;
    }
    $english = $en[$key];
    must($english !== $key, 'englischer Text ist nicht der Schlüssel: ' . $key);
    if (trim($english) !== '') {
        must(!ml9_has_catalog_key($english), 'englischer Text zeigt keinen Katalogschlüssel: ' . $key);
    }
}
foreach ($en as $key => $text) {
    must(isset($de[$key]), 'englischer Schlüssel hat einen deutschen Text: ' . $key);
}
ok(true, 'Kataloge zeigen keinen Schlüssel als sichtbaren Text');

UiLocale::reset();
UiLocale::use('en');
ok(UiLocale::t('crm.catalog.missing.ml9') === '', 'fehlender Schlüssel bleibt leer');
ok(UiLocale::t('crm.catalog.missing.ml9') !== 'crm.catalog.missing.ml9', 'fehlender Schlüssel erscheint nicht');
ok(UiLocale::text('crm.catalog.missing.ml9', 'Deutscher Rückfall') === 'Deutscher Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(UiLocale::text('crm.catalog.fallback', 'Deutsch') === 'Deutsch', 'leeres Englisch fällt auf Deutsch zurück');
ok(DocumentLocale::text('en', 'crm.documents.missing.ml9', 'Rückfall') === 'Rückfall', 'fehlender Belegschlüssel zeigt den Rückfall');
ok(!ml9_has_catalog_key(UiLocale::t('crm.menu.kontakte')), 'Menütext ist kein Schlüssel');
ok(UiLocale::t('crm.menu.kontakte') !== '', 'englisches Menü hat einen Text');

DateDisplay::setDateFormat(null);
DateDisplay::setTimeFormat(null);
foreach (['de', 'en'] as $uiLocale) {
    UiLocale::use($uiLocale);
    ok(DateDisplay::formatDateDe('2026-04-03') === '03.04.2026', 'Kalendertag bleibt TT.MM.JJJJ bei Oberfläche ' . $uiLocale);
    ok(DateDisplay::formatDateTimeDe('2026-04-03 11:40:59') === '03.04.2026 11:40', 'Zeitstempel bleibt TT.MM.JJJJ bei Oberfläche ' . $uiLocale);
    ok(View::formatDateDeLabel('2026-04-03') === '03.04.2026', 'Listenanzeige bleibt TT.MM.JJJJ bei Oberfläche ' . $uiLocale);
}
ok(DateDisplay::parseDateDe('04/03/2026') === null, 'US-Schrägstrich bleibt abgelehnt');
ok(DateDisplay::parseDateDe('03/04/2026') === null, 'TT/MM-Schrägstrich bleibt abgelehnt');

$forbiddenDate = '/\b(?:MM\/DD(?:\/YYYY)?|DD\/MM(?:\/YYYY)?|TT\/MM|MM\/TT|m\/d\/Y|n\/j\/Y|YYYY-MM-DD|JJJJ-MM-TT)\b|\b\d{2}\/\d{2}\/\d{4}\b/';
foreach (['de' => $de, 'en' => $en] as $locale => $catalog) {
    foreach ($catalog as $key => $text) {
        if (!str_starts_with($key, 'crm.documents.')) {
            continue;
        }
        must(preg_match($forbiddenDate, $text) !== 1, $locale . ' Belegtext nennt kein vertauschtes oder ISO-Datum: ' . $key);
    }
}
ok(true, 'Belegkataloge nennen kein vertauschtes und kein ISO-Datum');

foreach (['de', 'en'] as $documentLocale) {
    UiLocale::use($documentLocale === 'en' ? 'de' : 'en');
    $html = AccountingPrintService::renderBody('voucher-document', ml9_voucher_context($documentLocale));
    ok(str_contains($html, '03.04.2026'), 'Belegdatum bleibt 03.04.2026 bei Dokumentsprache ' . $documentLocale);
    ok(str_contains($html, '04.04.2026'), 'Lieferdatum bleibt TT.MM.JJJJ bei Dokumentsprache ' . $documentLocale);
    ok(!str_contains($html, '2026-04-03'), 'Beleg zeigt kein ISO-Datum bei Dokumentsprache ' . $documentLocale);
    ok(!str_contains($html, '04/03/2026') && !str_contains($html, '03/04/2026'), 'Beleg zeigt kein Schrägstrich-Datum bei Dokumentsprache ' . $documentLocale);
    ok(!ml9_has_catalog_key($html), 'Beleg zeigt keinen Katalogschlüssel bei Dokumentsprache ' . $documentLocale);
    ok(str_contains($html, 'translate="no"'), 'geschützte Werte bleiben markiert bei Dokumentsprache ' . $documentLocale);
}

$termsEn = PaymentTermsService::composeText(
    [['days' => 14, 'adjustment_percent' => 0.0, 'label' => 'Netto']],
    '2026-04-03',
    '2026-04-17',
    'en'
);
ok(str_contains($termsEn, '17.04.2026'), 'englische Zahlungsbedingung behält TT.MM.JJJJ');
ok(!str_contains($termsEn, '04/17/2026') && !str_contains($termsEn, '2026-04-17'), 'englische Zahlungsbedingung ohne US- oder ISO-Datum');

$print = (string) file_get_contents(DG_ROOT . '/views/print/voucher-document.php');
ok(str_contains($print, 'formatDateDeLabel'), 'Belegdruck formatiert das Datum fest deutsch');
ok(!str_contains($print, 'type="date"'), 'Belegdruck hat kein Browser-Datumsfeld');

$views = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DG_ROOT . '/views'));
foreach ($iterator as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $views[] = $file->getPathname();
    }
}
ok($views !== [], 'Views für den Schlüssel-Guard sind auffindbar');
$translator = '/UiLocale::|DocumentLocale::|View::t\(|View::text\(|UiText::|\$docText\(|\$docFill\(|dgScriptText|ScriptUiText::/';
foreach ($views as $path) {
    $relative = substr($path, strlen(DG_ROOT) + 1);
    foreach (explode("\n", (string) file_get_contents($path)) as $index => $line) {
        if (!preg_match('/(?:echo|<\?=)/', $line)) {
            continue;
        }
        if (!preg_match('/[\'"]crm\.[a-z0-9_.]+[\'"]/', $line)) {
            continue;
        }
        must(
            preg_match($translator, $line) === 1,
            $relative . ':' . ($index + 1) . ' gibt einen Katalogschlüssel nur über die Übersetzung aus'
        );
    }
}
ok(true, 'Views geben Katalogschlüssel nur über die Übersetzung aus');

$videoRules = (string) file_get_contents(DG_ROOT . '/docs/akademie/VIDEO-REGELN.md');
$academyLocales = (string) file_get_contents(DG_ROOT . '/docs/akademie/locales/README.md');
ok(str_contains($videoRules, 'Screenshot je Oberflächensprache'), 'Akademie-Regeln verlangen den Screenshot je Oberflächensprache');
ok(str_contains($videoRules, 'TT.MM.JJJJ'), 'Akademie-Regeln halten das Datum TT.MM.JJJJ fest');
ok(str_contains($academyLocales, 'Screenshot je Oberflächensprache'), 'Akademie-Texte verlangen den Screenshot je Oberflächensprache');
ok(!str_contains($videoRules, 'Noch keine Pflicht'), 'Akademie-Mehrsprachigkeit ist keine bloße Vorbereitung mehr');

UiLocale::reset();
echo "ML9 Selftest bestanden.\n";
