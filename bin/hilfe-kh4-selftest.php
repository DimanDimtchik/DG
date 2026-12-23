<?php
declare(strict_types=1);

/**
 * KH4 — Hilfe-Einträge für alle Felder der CRM-Masken.
 * Usage: php bin/hilfe-kh4-selftest.php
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

$fields = HelpFieldScanner::scan();
ok(count($fields) > 1000, 'Der Scanner findet die Felder der CRM-Masken');

$required = [
    'id', 'label', 'bereich', 'feld', 'typ', 'muster', 'validierung',
    'zweck', 'abhaengigkeiten', 'pflegeort_text', 'pflegeort_href', 'videos',
];

$ids = [];
foreach ($fields as $field) {
    $id = (string) ($field['id'] ?? '');
    ok($id !== '' && !isset($ids[$id]), 'Feldkennung ist eindeutig: ' . $id);
    $ids[$id] = true;
    foreach (['de', 'en'] as $locale) {
        $path = DG_ROOT . '/locales/' . $locale . '/help/' . $id . '.json';
        ok(is_file($path), $locale . ' hat den Eintrag ' . $id);
        $data = json_decode((string) file_get_contents($path), true);
        ok(is_array($data), $locale . ' Eintrag ist JSON: ' . $id);
        foreach ($required as $key) {
            ok(array_key_exists($key, $data), $id . ' hat ' . $key);
        }
        ok(($data['id'] ?? '') === $id, $id . ' trägt dieselbe Kennung');
        ok(trim((string) ($data['label'] ?? '')) !== '', $id . ' hat ein Label');
        ok(trim((string) ($data['validierung'] ?? '')) !== '', $id . ' nennt die Prüfung der Maske');
        ok(trim((string) ($data['zweck'] ?? '')) !== '', $id . ' nennt den Zweck');
        ok(($data['videos'] ?? null) === [], $id . ' hat in diesem Schritt noch kein Video');
        $blob = json_encode($data, JSON_UNESCAPED_UNICODE);
        ok(is_string($blob) && !preg_match('/ganz-om|kontur-cosmetics|iqstrom|ganz-soft/i', $blob), $id . ' nennt keine Instanzfirma');
        ok(is_string($blob) && !preg_match('/\bKH[0-9]/', $blob), $id . ' zeigt keinen Plan-Code');
    }
}

$deFiles = glob(DG_ROOT . '/locales/de/help/*.json') ?: [];
$enFiles = glob(DG_ROOT . '/locales/en/help/*.json') ?: [];
ok(count($deFiles) === count($fields), 'Deutsch hat genau einen Eintrag je Feld');
ok(count($enFiles) === count($fields), 'Englisch hat genau einen Eintrag je Feld');

HelpCatalog::setRoot(null);
UiLocale::reset();
UiLocale::use('de');
$contact = HelpCatalog::find('kontakte-vat-id', 'de');
$company = HelpCatalog::find('einstellungen-firmendaten-tax-numbers-ust', 'de');
ok(is_array($contact) && ($contact['label'] ?? '') === 'USt-IdNr.', 'Kontaktfeld USt-IdNr. steht im Katalog');
ok(is_array($company) && ($company['label'] ?? '') === 'USt-IdNr.', 'Firmenfeld USt-IdNr. steht im Katalog');
ok(is_array($contact) && ($contact['pflegeort_href'] ?? '') === '/app?page=kontakte', 'Kontaktfeld zeigt auf die Kontakte');
ok(is_array($company) && ($company['pflegeort_href'] ?? '') === '/app?page=einstellungen&tab=firmendaten', 'Firmenfeld zeigt auf die Firmendaten');
ok(count(HelpCatalog::all('de')) === count($fields), 'Die Hilfsliste zeigt jedes gefundene Feld');
ok(count(HelpCatalog::search('USt-IdNr.', 'de')) >= 2, 'Die Suche findet die Umsatzsteuerfelder unter den übrigen Feldern');

UiLocale::use('en');
$english = HelpCatalog::find('kontakte-vat-id', 'en');
ok(is_array($english) && ($english['label'] ?? '') === 'VAT ID', 'Englische Oberfläche zeigt das Kontaktfeld als VAT ID');

$repo = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactRepository.php');
ok(str_contains($repo, "'vat_id' => trim((string) (\$data['vat_id'] ?? '')),"), 'Kontakt speichert die USt-IdNr. nach dem Kürzen der Randleerzeichen');
$companySave = (string) file_get_contents(DG_ROOT . '/src/Settings/CompanyExtendedSettings.php');
ok(str_contains($companySave, "\$cfg['tax_numbers'][\$key] = self::str(\$input['tax_numbers'][\$key] ?? '');"), 'Firmendaten kürzen die Steuernummern');

UiLocale::reset();
echo "OK KH4 Hilfe selftest\n";
