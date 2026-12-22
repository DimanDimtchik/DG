<?php
declare(strict_types=1);

/** ML7: Dokumentsprache an Instanz, Kontakt und Beleg. Ausgabe sperrt die Sprache. */
require dirname(__DIR__) . '/bootstrap.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

DocumentLocale::reset();
DocumentLocale::setInstanceLocale('de');

ok(DocumentLocale::normalize('EN') === 'en', 'Sprachcode ist unabhängig von Großschreibung');
ok(DocumentLocale::normalize('fr') === null, 'unbekannte Dokumentsprache fällt durch');
ok(DocumentLocale::normalize('') === null, 'leere Vorgabe bleibt leer');
ok(DocumentLocale::instance() === 'de', 'Instanzstandard ist Deutsch');
ok(DocumentLocale::forContact(null) === 'de', 'ohne Kontaktvorgabe gilt der Instanzstandard');
ok(DocumentLocale::forContact('en') === 'en', 'Kontaktvorgabe Englisch gilt vor dem Instanzstandard');

DocumentLocale::setInstanceLocale('en');
ok(DocumentLocale::forContact('') === 'en', 'leere Kontaktvorgabe folgt dem Instanzstandard Englisch');
ok(DocumentLocale::resolveChoice('de', 'en', 'en') === 'de', 'Wahl am Beleg steht vor Vorgänger und Kontakt');
ok(DocumentLocale::resolveChoice(null, 'de', 'en') === 'de', 'Folgebeleg übernimmt die Sprache des Vorgängers');
ok(DocumentLocale::resolveChoice(null, null, 'en') === 'en', 'neuer Beleg übernimmt die Kontaktvorgabe');
ok(DocumentLocale::resolveChoice('fr', null, null) === 'en', 'ungültige Belegwahl fällt auf den Instanzstandard');

ok(!DocumentLocale::isLocked([
    'voucher_type' => 'income',
    'document_status' => 'draft',
    'document_locale_locked' => 0,
]), 'Entwurf bleibt änderbar');
ok(DocumentLocale::isLocked([
    'voucher_type' => 'income',
    'document_status' => 'sent',
    'document_locale_locked' => 0,
]), 'versendeter Beleg ist gesperrt');
ok(DocumentLocale::isLocked([
    'voucher_type' => 'income',
    'document_status' => 'draft',
    'document_locale_locked' => 1,
]), 'gespeicherte Ausgabesperre gilt');
ok(DocumentLocale::forSave(
    ['document_locale' => 'en'],
    ['voucher_type' => 'income', 'document_status' => 'sent', 'document_locale' => 'de', 'document_locale_locked' => 1],
    null,
    0
) === 'de', 'nach der Ausgabe bleibt die gespeicherte Sprache');
ok(DocumentLocale::forSave(
    ['document_locale' => 'en'],
    ['voucher_type' => 'income', 'document_status' => 'draft', 'document_locale' => 'de', 'document_locale_locked' => 0],
    null,
    0
) === 'en', 'vor der Ausgabe bleibt die Wahl am Beleg änderbar');

UiLocale::reset();
UiLocale::use('de');
ok(DocumentLocale::label('de') === 'Deutsch', 'Deutsch bleibt deutsch');
ok(DocumentLocale::label('en') === 'Englisch', 'Englisch heißt auf Deutsch Englisch');
UiLocale::use('en');
ok(DocumentLocale::label('de') === 'German', 'Deutsch wird auf Englisch German');
ok(DocumentLocale::label('en') === 'English', 'Englisch wird English');
ok(AccountingUiText::shown('Dokumentsprache') === 'Document language', 'Belegmaske zeigt Document language');
ok(SettingsUiText::shown('Dokumentsprache speichern') === 'Save document language', 'Einstellung speichert die Dokumentsprache englisch');
ok(UiLocale::text('crm.contacts.field.document_locale', 'Dokumentsprache') === 'Document language', 'Kontaktmaske zeigt Document language');

$migration = (string) file_get_contents(DG_ROOT . '/database/migrations/193_document_locale.sql');
ok(str_contains($migration, 'dg_contacts') && str_contains($migration, 'document_locale'), 'Migration legt die Kontaktvorgabe an');
ok(str_contains($migration, 'document_locale_locked'), 'Migration sperrt die Belegsprache nach der Ausgabe');

$contactForm = (string) file_get_contents(DG_ROOT . '/views/modules/kontakte-form.php');
$contactDetail = (string) file_get_contents(DG_ROOT . '/views/modules/kontakte-detail.php');
$voucherForm = (string) file_get_contents(DG_ROOT . '/views/modules/buchhaltung-beleg-form.php');
$settings = (string) file_get_contents(DG_ROOT . '/views/settings/tab-belegdarstellung.php');
$index = (string) file_get_contents(DG_ROOT . '/index.php');
$print = (string) file_get_contents(DG_ROOT . '/views/print/voucher-document.php');
$js = (string) file_get_contents(DG_ROOT . '/assets/js/buchhaltung-belege.js');

ok(str_contains($contactForm, 'name="document_locale"'), 'Kontaktformular speichert die Dokumentsprache');
ok(str_contains($contactForm, 'Instanzstandard'), 'Kontakt ohne Vorgabe zeigt den Instanzstandard');
ok(str_contains($contactDetail, 'documentLocale'), 'Kontaktakte zeigt die Dokumentsprache');
ok(str_contains($voucherForm, 'id="dg-voucher-document-locale"'), 'Belegformular hat die Dokumentsprache');
ok(str_contains($voucherForm, 'Ausgegeben — die Dokumentsprache bleibt.'), 'gesperrter Beleg erklärt die feste Sprache');
ok(str_contains($settings, 'document_locale_save'), 'Belegdarstellung speichert den Instanzstandard');
ok(str_contains($settings, 'dg-form-actions'), 'Speichern der Dokumentsprache sitzt in den Formularaktionen');
ok(str_contains($index, 'DocumentLocale::freezeOnIssue'), 'Druck schreibt die Dokumentsprache fest');
ok(str_contains($index, "DocumentLocale::saveInstance"), 'Instanzstandard wird gespeichert');
ok(str_contains($print, 'formatDateDeLabel($date)'), 'Belegdatum bleibt TT.MM.JJJJ');
ok(str_contains($js, 'data-document-locale'), 'Kontaktwahl übernimmt die Dokumentsprache');
ok(str_contains($js, "data-manual"), 'eigene Wahl am Beleg bleibt beim Kontaktwechsel');
ok(str_contains($js, 'syncDocumentLocaleField'), 'Wechsel der Belegart zeigt die Dokumentsprache');
$chain = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherDocumentChain.php');
ok(substr_count($chain, "document_locale_locked'] = '0'") >= 2, 'Folgebeleg startet mit änderbarer Dokumentsprache');
$mail = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherDocumentMailService.php');
ok(strpos($mail, 'canSend') < strpos($mail, 'freezeOnIssue'), 'Mail sperrt die Sprache erst nach der Versandprüfung');

$repo = (string) file_get_contents(DG_ROOT . '/src/Accounting/VoucherRepository.php');
ok(str_contains($repo, 'document_locale = :document_locale'), 'Belegspeichern schreibt die Dokumentsprache');
ok(str_contains($repo, 'DocumentLocale::freezeOnIssue'), 'Statuswechsel nach der Ausgabe sperrt die Sprache');

DocumentLocale::reset();
UiLocale::reset();
echo "ML7 Selftest bestanden.\n";
