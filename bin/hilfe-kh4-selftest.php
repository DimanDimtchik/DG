<?php
declare(strict_types=1);

/**
 * KH4 — Zwei Einträge Umsatzsteueridentifikationsnummer, Kontakt und Firma.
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

/**
 * @return array<string, mixed>
 */
function hilfeKh4Read(string $path): array
{
    ok(is_file($path), 'Datei liegt vor: ' . basename(dirname($path)) . '/' . basename($path));
    $raw = file_get_contents($path);
    ok(is_string($raw) && trim($raw) !== '', 'Datei ist lesbar: ' . basename($path));
    $data = json_decode((string) $raw, true);
    ok(is_array($data), 'Datei ist gültiges JSON: ' . basename($path));

    return $data;
}

function hilfeKh4Method(string $source, string $signature): string
{
    $start = strpos($source, $signature);
    ok($start !== false, 'Quelltext enthält ' . $signature);
    $next = strpos($source, "\n    public static function ", $start + strlen($signature));
    if ($next === false) {
        $next = strpos($source, "\n    private static function ", $start + strlen($signature));
    }
    if ($next === false) {
        return substr($source, $start);
    }

    return substr($source, $start, $next - $start);
}

$required = [
    'id',
    'label',
    'bereich',
    'feld',
    'typ',
    'muster',
    'validierung',
    'zweck',
    'abhaengigkeiten',
    'pflegeort_text',
    'pflegeort_href',
    'videos',
];

$files = [
    'de/kontakte-ust-id' => DG_ROOT . '/locales/de/help/kontakte-ust-id.json',
    'de/firma-ust-id' => DG_ROOT . '/locales/de/help/firma-ust-id.json',
    'en/kontakte-ust-id' => DG_ROOT . '/locales/en/help/kontakte-ust-id.json',
    'en/firma-ust-id' => DG_ROOT . '/locales/en/help/firma-ust-id.json',
];

$entries = [];
foreach ($files as $key => $path) {
    $entries[$key] = hilfeKh4Read($path);
    foreach ($required as $field) {
        ok(array_key_exists($field, $entries[$key]), $key . ' hat das Feld ' . $field);
    }
    ok(($entries[$key]['videos'] ?? null) === [], $key . ' hat in diesem Schritt noch kein Video');
    ok(trim((string) ($entries[$key]['muster'] ?? 'x')) === '', $key . ' nennt kein geprüftes Muster');
    ok(strlen(trim((string) ($entries[$key]['zweck'] ?? ''))) >= 180, $key . ' beschreibt den Zweck ausführlich');
    ok(is_array($entries[$key]['abhaengigkeiten'] ?? null) && $entries[$key]['abhaengigkeiten'] !== [], $key . ' nennt Abhängigkeiten');
    $blob = json_encode($entries[$key], JSON_UNESCAPED_UNICODE);
    ok(is_string($blob) && !preg_match('/\bKH[0-9]/', $blob), $key . ' zeigt keinen Plan-Code');
    ok(is_string($blob) && !preg_match('/ganz-om|kontur-cosmetics|iqstrom|ganz-soft/i', $blob), $key . ' nennt keine Instanzfirma');
}

ok(($entries['de/kontakte-ust-id']['id'] ?? '') === 'kontakte-ust-id', 'Deutscher Kontakteintrag hat die Kennung kontakte-ust-id');
ok(($entries['en/kontakte-ust-id']['id'] ?? '') === 'kontakte-ust-id', 'Englischer Kontakteintrag hat dieselbe Kennung');
ok(($entries['de/firma-ust-id']['id'] ?? '') === 'firma-ust-id', 'Deutscher Firmeneintrag hat die Kennung firma-ust-id');
ok(($entries['en/firma-ust-id']['id'] ?? '') === 'firma-ust-id', 'Englischer Firmeneintrag hat dieselbe Kennung');

ok(($entries['de/kontakte-ust-id']['label'] ?? '') === 'USt-IdNr.', 'Deutscher Kontakteintrag trägt das Label der Kontaktmaske');
ok(($entries['en/kontakte-ust-id']['label'] ?? '') === 'VAT ID', 'Englischer Kontakteintrag trägt das Label der Kontaktmaske');
ok(($entries['de/firma-ust-id']['label'] ?? '') === 'USt-IdNr.', 'Deutscher Firmeneintrag trägt das Label der Firmenmaske');
ok(($entries['en/firma-ust-id']['label'] ?? '') === 'USt-IdNr.', 'Englischer Firmeneintrag trägt das Label der Firmenmaske');

ok(str_contains((string) $entries['de/kontakte-ust-id']['zweck'], 'Kontaktmaske'), 'Kontaktzweck nennt die Kontaktmaske');
ok(str_contains((string) $entries['en/kontakte-ust-id']['zweck'], 'contact form'), 'Englischer Kontaktzweck nennt die Kontaktmaske');
ok(str_contains((string) $entries['de/firma-ust-id']['zweck'], 'Einstellungen, Firmendaten'), 'Firmenzweck nennt Einstellungen, Firmendaten');
ok(str_contains((string) $entries['en/firma-ust-id']['zweck'], 'Settings, company data'), 'Englischer Firmenzweck nennt die Firmendaten');

ok(($entries['de/kontakte-ust-id']['pflegeort_text'] ?? '') === 'Kontaktmaske', 'Kontakt-Pflegeort heißt Kontaktmaske');
ok(($entries['de/kontakte-ust-id']['pflegeort_href'] ?? '') === '/app?page=kontakte', 'Kontakt-Pflegeort zeigt auf die Kontakte');
ok(($entries['de/firma-ust-id']['pflegeort_text'] ?? '') === 'Einstellungen, Firmendaten', 'Firmen-Pflegeort heißt Einstellungen, Firmendaten');
ok(($entries['de/firma-ust-id']['pflegeort_href'] ?? '') === '/app?page=einstellungen&tab=firmendaten', 'Firmen-Pflegeort zeigt auf die Firmendaten');
ok(($entries['en/kontakte-ust-id']['pflegeort_href'] ?? '') === ($entries['de/kontakte-ust-id']['pflegeort_href'] ?? ''), 'Englischer Kontakt-Pflegeort bleibt dieselbe Adresse');
ok(($entries['en/firma-ust-id']['pflegeort_href'] ?? '') === ($entries['de/firma-ust-id']['pflegeort_href'] ?? ''), 'Englischer Firmen-Pflegeort bleibt dieselbe Adresse');

$contactForm = (string) file_get_contents(DG_ROOT . '/views/modules/kontakte-form.php');
$companyForm = (string) file_get_contents(DG_ROOT . '/views/settings/tab-company.php');
ok(str_contains($contactForm, 'name="vat_id"'), 'Kontaktmaske hat das Feld vat_id');
ok(str_contains($contactForm, "crm.contacts.field.vat_id"), 'Kontaktmaske beschriftet das Feld über den Sprachkatalog');
ok(str_contains($companyForm, 'name="tax_numbers[ust]"'), 'Firmenmaske speichert die Nummer als Steuernummer ust');
ok(str_contains($companyForm, '<span>USt-IdNr.</span>'), 'Firmenmaske zeigt das Label USt-IdNr.');

$deContacts = json_decode((string) file_get_contents(DG_ROOT . '/locales/de/contacts.json'), true);
$enContacts = json_decode((string) file_get_contents(DG_ROOT . '/locales/en/contacts.json'), true);
ok(is_array($deContacts) && ($deContacts['crm.contacts.field.vat_id'] ?? '') === 'USt-IdNr.', 'Deutsches Kontaktlabel ist USt-IdNr.');
ok(is_array($enContacts) && ($enContacts['crm.contacts.field.vat_id'] ?? '') === 'VAT ID', 'Englisches Kontaktlabel ist VAT ID');

$contactRepo = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactRepository.php');
$contactSave = hilfeKh4Method($contactRepo, 'public static function save(');
ok(str_contains($contactSave, "'vat_id' => trim((string) (\$data['vat_id'] ?? '')),"), 'Kontakt speichert die Nummer nach dem Kürzen der Randleerzeichen');
ok(!preg_match('/vat_id.{0,80}preg_match|preg_match.{0,80}vat_id/s', $contactSave), 'Kontakt-Speichern prüft kein Muster der Nummer');
ok(!str_contains($contactSave, 'normalizeVatId'), 'Kontakt-Speichern normiert die Nummer nicht für den Vergleich');

$companySettings = (string) file_get_contents(DG_ROOT . '/src/Settings/CompanySettings.php');
$companySave = hilfeKh4Method($companySettings, 'public static function save(');
ok(str_contains($companySave, "'vat_id' => trim((string) (\$input['vat_id'] ?? '')),"), 'Firmenstamm speichert die Nummer nach dem Kürzen der Randleerzeichen');
ok(!preg_match('/vat_id.{0,80}preg_match|preg_match.{0,80}vat_id/s', $companySave), 'Firmenstamm prüft kein Muster der Nummer');

$companyExtended = (string) file_get_contents(DG_ROOT . '/src/Settings/CompanyExtendedSettings.php');
$companySanitize = hilfeKh4Method($companyExtended, 'private static function sanitize(');
ok(str_contains($companySanitize, "\$cfg['tax_numbers'][\$key] = self::str(\$input['tax_numbers'][\$key] ?? '');"), 'Firmendaten kürzen jede Steuernummer');
ok(!str_contains($companySanitize, "tax_numbers']['ust']") || !preg_match("/ust.{0,120}preg_match|preg_match.{0,120}ust/", $companySanitize), 'Firmendaten prüfen kein Muster der Umsatzsteuernummer');
ok(str_contains($companyExtended, "\$basic['vat_id'] = (string) (\$clean['tax_numbers']['ust'] ?? \$basic['vat_id']);"), 'Speichern der Firmendaten übernimmt die Umsatzsteuernummer in den Firmenstamm');
ok(str_contains($companyExtended, 'private static function str(mixed $value): string'), 'Firmendaten kürzen Text über str');
ok(str_contains($companyExtended, 'return trim((string) $value);'), 'str entfernt nur Randleerzeichen');

ok(trim('  DE 123 456 789  ') === 'DE 123 456 789', 'Die echte Speicherregel lässt innere Leerzeichen stehen');
ok(trim('  DE 123 456 789  ') !== 'DE123456789', 'Die echte Speicherregel macht aus der Eingabe keine normierte Nummer');

$contactReads = [
    'Kontaktakte' => [DG_ROOT . '/views/modules/kontakte-detail.php', 'vatId'],
    'Belegdruck' => [DG_ROOT . '/src/Accounting/VoucherDocumentPrintService.php', '$contact->vatId'],
    'E-Rechnung Empfänger' => [DG_ROOT . '/src/Accounting/VoucherEInvoiceXmlService.php', '$buyer->vatId'],
    'Kontaktvorschlag' => [DG_ROOT . '/src/Accounting/VoucherContactMatchService.php', "\$row['vat_id']"],
    'Duplikatprüfung' => [DG_ROOT . '/src/Contact/ContactDuplicateMatcher.php', '$contact->vatId'],
    'Kontaktexport' => [DG_ROOT . '/src/MultiFirma/ContactExportService.php', "'vat_id'"],
    'Steuerkanzlei' => [DG_ROOT . '/views/settings/tab-steuerkanzlei.php', '$selectedContact->vatId'],
    'Sozialversicherung' => [DG_ROOT . '/src/Contact/SocialSecurityRegistrationDraft.php', "contactStamm['vat_id']"],
];
foreach ($contactReads as $place => [$path, $needle]) {
    $source = (string) file_get_contents($path);
    ok(str_contains($source, $needle), 'Kontaktnummer wird gelesen: ' . $place);
}

$companyReads = [
    'Belegkopf' => [DG_ROOT . '/src/Accounting/VoucherDocumentPrintService.php', "tax_numbers']['ust']"],
    'E-Rechnung Absender' => [DG_ROOT . '/src/Accounting/VoucherEInvoiceXmlService.php', "\$company['vat_id']"],
    'Briefpapier' => [DG_ROOT . '/src/Documents/LetterheadSettings.php', "\$basic['vat_id']"],
    'Rechtstexte' => [DG_ROOT . '/src/Legal/LegalPageGenerator.php', "tax_numbers']['ust']"],
    'Website' => [DG_ROOT . '/src/Seo/SeoMeta.php', "\$c['vat_id']"],
    'Kassenbon' => [DG_ROOT . '/src/CashRegister/CashReceiptPrintService.php', "\$company['vat_id']"],
    'Firmenhistorie' => [DG_ROOT . '/src/MultiFirma/CompanyMasterHistoryRepository.php', "\$basic['vat_id']"],
    'Kichel' => [DG_ROOT . '/src/Kichel/KichelSchemaCatalog.php', "\$cfg['vat_id']"],
];
foreach ($companyReads as $place => [$path, $needle]) {
    $source = (string) file_get_contents($path);
    ok(str_contains($source, $needle), 'Firmennummer wird gelesen: ' . $place);
}

$deContactDeps = $entries['de/kontakte-ust-id']['abhaengigkeiten'];
$deCompanyDeps = $entries['de/firma-ust-id']['abhaengigkeiten'];
ok(in_array('Kontaktakte', $deContactDeps, true), 'Kontakteintrag nennt die Kontaktakte');
ok(in_array('Belegdruck, Empfänger', $deContactDeps, true), 'Kontakteintrag nennt den Belegdruck');
ok(in_array('E-Rechnung, Empfänger', $deContactDeps, true), 'Kontakteintrag nennt die E-Rechnung');
ok(in_array('Kontaktvorschlag am Beleg', $deContactDeps, true), 'Kontakteintrag nennt den Kontaktvorschlag');
ok(in_array('Kontaktimport und Duplikatprüfung', $deContactDeps, true), 'Kontakteintrag nennt Import und Duplikatprüfung');
ok(in_array('Kontaktexport', $deContactDeps, true), 'Kontakteintrag nennt den Kontaktexport');
ok(in_array('Steuerkanzlei', $deContactDeps, true), 'Kontakteintrag nennt die Steuerkanzlei');
ok(in_array('Entwurf der Sozialversicherungsanmeldung', $deContactDeps, true), 'Kontakteintrag nennt den Entwurf der Sozialversicherung');
ok(in_array('Belegkopf und Rechnungsfuß', $deCompanyDeps, true), 'Firmeneintrag nennt Belegkopf und Rechnungsfuß');
ok(in_array('E-Rechnung, Absender', $deCompanyDeps, true), 'Firmeneintrag nennt die E-Rechnung');
ok(in_array('Briefpapier', $deCompanyDeps, true), 'Firmeneintrag nennt das Briefpapier');
ok(in_array('Rechtstexte der Website', $deCompanyDeps, true), 'Firmeneintrag nennt die Rechtstexte');
ok(in_array('Angaben der Website', $deCompanyDeps, true), 'Firmeneintrag nennt die Angaben der Website');
ok(in_array('Kassenbon', $deCompanyDeps, true), 'Firmeneintrag nennt den Kassenbon');
ok(in_array('Historie der Firmendaten', $deCompanyDeps, true), 'Firmeneintrag nennt die Historie');
ok(in_array('Kichel', $deCompanyDeps, true), 'Firmeneintrag nennt Kichel');

ok(str_contains((string) $entries['de/kontakte-ust-id']['validierung'], 'Leerzeichen am Anfang und am Ende'), 'Kontaktvalidierung nennt das Kürzen der Randleerzeichen');
ok(str_contains((string) $entries['de/firma-ust-id']['validierung'], 'Leerzeichen am Anfang und am Ende'), 'Firmenvalidierung nennt das Kürzen der Randleerzeichen');
ok(str_contains((string) $entries['de/kontakte-ust-id']['validierung'], 'prüft weder den Aufbau noch die Prüfziffer'), 'Kontaktvalidierung sagt, dass Aufbau und Prüfziffer ungeprüft bleiben');
ok(str_contains((string) $entries['de/firma-ust-id']['validierung'], 'prüft weder den Aufbau noch die Prüfziffer'), 'Firmenvalidierung sagt, dass Aufbau und Prüfziffer ungeprüft bleiben');

HelpCatalog::setRoot(null);
UiLocale::reset();
UiLocale::use('de');

$contact = HelpCatalog::find('kontakte-ust-id', 'de');
$company = HelpCatalog::find('firma-ust-id', 'de');
ok(is_array($contact) && ($contact['label'] ?? '') === 'USt-IdNr.', 'Katalog findet den Kontakteintrag');
ok(is_array($company) && ($company['bereich'] ?? '') === 'Firma', 'Katalog findet den Firmeneintrag');
ok(count(HelpCatalog::search('Kontaktmaske', 'de')) >= 1, 'Suche findet den Kontaktzweck');
ok(count(HelpCatalog::search('Firmendaten', 'de')) >= 1, 'Suche findet den Firmenzweck');

$ids = [];
foreach (HelpCatalog::all('de') as $entry) {
    $ids[] = (string) ($entry['id'] ?? '');
}
ok(in_array('kontakte-ust-id', $ids, true) && in_array('firma-ust-id', $ids, true), 'Deutsche Liste enthält beide Einträge');

UiLocale::use('en');
$englishContact = HelpCatalog::find('kontakte-ust-id', 'en');
$englishCompany = HelpCatalog::find('firma-ust-id', 'en');
ok(is_array($englishContact) && ($englishContact['label'] ?? '') === 'VAT ID', 'Englische Oberfläche liest den englischen Kontakteintrag');
ok(is_array($englishCompany) && ($englishCompany['bereich'] ?? '') === 'Company', 'Englische Oberfläche liest den englischen Firmeneintrag');

UiLocale::use('de');
ob_start();
$hilfeEntry = $contact;
$hilfeEntryId = 'kontakte-ust-id';
$hilfeSearch = '';
$hilfeCareAllowed = true;
require DG_ROOT . '/views/modules/hilfe-detail.php';
$contactHtml = (string) ob_get_clean();
ok(str_contains($contactHtml, 'USt-IdNr.'), 'Detail zeigt das Kontaktlabel');
ok(str_contains($contactHtml, 'Keines geprüft.'), 'Detail sagt, dass kein Muster geprüft wird');
ok(str_contains($contactHtml, 'Leerzeichen am Anfang und am Ende'), 'Detail zeigt die echte Kontaktprüfung');
ok(str_contains($contactHtml, 'Kontaktmaske'), 'Detail nennt die Kontaktmaske');
ok(str_contains($contactHtml, 'href="/app?page=kontakte"'), 'Mit Zugriff ist die Kontaktmaske ein Link');
ok(str_contains($contactHtml, 'Kein Video hinterlegt.'), 'Detail zeigt in diesem Schritt noch kein Video');

ob_start();
$hilfeEntry = $company;
$hilfeEntryId = 'firma-ust-id';
$hilfeSearch = '';
$hilfeCareAllowed = false;
require DG_ROOT . '/views/modules/hilfe-detail.php';
$companyHtml = (string) ob_get_clean();
ok(str_contains($companyHtml, 'Einstellungen, Firmendaten'), 'Ohne Zugriff bleibt der Firmen-Pflegeort als Text');
ok(!str_contains($companyHtml, 'href="/app?page=einstellungen&amp;tab=firmendaten"'), 'Ohne Zugriff fehlt der Link zu den Firmendaten');
ok(str_contains($companyHtml, 'Belegkopf und Rechnungsfuß'), 'Detail zeigt eine Firmenabhängigkeit');

UiLocale::reset();
HelpCatalog::setRoot(null);

echo "OK KH4 Hilfe selftest\n";
