<?php
declare(strict_types=1);

/** ML5: html lang folgt der Oberflächensprache. Geschützte Werte bleiben unübersetzt. */
require dirname(__DIR__) . '/bootstrap.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

UiLocale::reset();
UiLocale::use('de');
ok(UiLocale::htmlLang() === 'de', 'deutsche Oberfläche setzt lang de');
UiLocale::use('en');
ok(UiLocale::htmlLang() === 'en', 'englische Oberfläche setzt lang en');
UiLocale::use('fr');
ok(UiLocale::htmlLang() === 'de', 'unbekannte Sprache fällt auf Deutsch zurück');

ok(View::keep('03.04.2026') === '<span translate="no">03.04.2026</span>', 'Datum wird vor Übersetzung geschützt');
ok(View::keep('1.234,56 €') === '<span translate="no">1.234,56 €</span>', 'Betrag wird vor Übersetzung geschützt');
ok(View::keep('Müller & Co') === '<span translate="no">Müller &amp; Co</span>', 'Name wird escaped und geschützt');
ok(View::keep('') === '', 'leerer Wert bleibt leer');
ok(
    View::keepAfter('Steuernummer: 127/219/40770', ['Steuernummer: ']) === 'Steuernummer: <span translate="no">127/219/40770</span>',
    'Steuernummer bleibt hinter dem Vorsatz geschützt'
);
ok(View::keepAfter('Freitext', ['Steuernummer: ']) === 'Freitext', 'Zeile ohne Vorsatz bleibt normal escaped');

$dateField = View::dateInputDe('voucher_date', '2026-04-03');
ok(str_contains($dateField, 'translate="no"'), 'Datumsfeld trägt translate no');
ok(str_contains($dateField, 'value="03.04.2026"'), 'Datumsfeld zeigt weiter TT.MM.JJJJ');
ok(DateDisplay::formatDateDe('2026-04-03') === '03.04.2026', 'Datumshelfer bleibt reiner Text');
ok(VoucherRepository::formatMoney(1234.56) === '1.234,56', 'Betragshelfer bleibt reiner Text');

$shells = [
    'views/layout/app.php',
    'views/login.php',
    'views/forgot-password.php',
    'views/reset-password.php',
    'views/register.php',
    'views/activate-account.php',
    'views/mailbox-password-set.php',
    'views/app-connect.php',
    'views/support-zugang.php',
];
foreach ($shells as $shell) {
    $html = (string) file_get_contents(DG_ROOT . '/' . $shell);
    ok(str_contains($html, 'UiLocale::htmlLang()'), $shell . ' setzt die Seitensprache');
    ok(!str_contains($html, 'lang="de"'), $shell . ' hat kein festes lang de');
}

$head = (string) file_get_contents(DG_ROOT . '/views/partials/head.php');
$guard = (string) file_get_contents(DG_ROOT . '/assets/js/ui-translate-guard.js');
ok(str_contains($head, 'ui-translate-guard.js'), 'CRM-Kopf lädt den Übersetzungsschutz');
ok(str_contains($guard, 'setAttribute(\'translate\', \'no\')'), 'Schutzskript setzt translate no');
ok(str_contains($guard, '\\d{1,2}\\.\\d{1,2}\\.\\d{4}'), 'Schutzskript erkennt TT.MM.JJJJ');
ok(str_contains($guard, 'IBAN') || str_contains($guard, '[A-Z]{2}\\d{2}'), 'Schutzskript erkennt IBAN');

$layout = (string) file_get_contents(DG_ROOT . '/views/layout/app.php');
$contacts = (string) file_get_contents(DG_ROOT . '/views/modules/kontakte.php');
$detail = (string) file_get_contents(DG_ROOT . '/views/modules/kontakte-detail.php');
$vouchers = (string) file_get_contents(DG_ROOT . '/views/modules/buchhaltung-belege.php');
$print = (string) file_get_contents(DG_ROOT . '/views/print/voucher-document.php');
$bank = (string) file_get_contents(DG_ROOT . '/views/partials/bank-account-card.php');
$company = (string) file_get_contents(DG_ROOT . '/views/settings/tab-company.php');
$profile = (string) file_get_contents(DG_ROOT . '/views/modules/profile.php');
ok(str_contains($layout, 'View::keep($user->displayName)'), 'Anzeigename in der Leiste bleibt unübersetzt');
ok(str_contains($contacts, 'View::keep($contact->listLabel())'), 'Kontaktname in der Liste bleibt unübersetzt');
ok(str_contains($detail, 'View::keep($contact->taxNumber'), 'Steuernummer am Kontakt bleibt unübersetzt');
ok(str_contains($vouchers, 'invoice_number') && str_contains($vouchers, 'View::keep'), 'Belegnummer in der Liste bleibt unübersetzt');
ok(str_contains($print, 'View::keep($number)'), 'Belegnummer im Druck bleibt unübersetzt');
ok(str_contains($print, 'View::keep((string) ($primaryBank[\'iban\']'), 'IBAN im Beleg bleibt unübersetzt');
ok(str_contains($print, 'formatDateDeLabel($date)'), 'Belegdatum bleibt TT.MM.JJJJ');
ok(str_contains($bank, 'translate="no"'), 'IBAN-Feld bleibt unübersetzt');
ok(str_contains($company, 'tax_numbers[est]') && str_contains($company, 'translate="no"'), 'Firmensteuernummer bleibt unübersetzt');
ok(str_contains($profile, 'View::keep($user->displayName)'), 'Profilname bleibt unübersetzt');

$printShell = (string) file_get_contents(DG_ROOT . '/src/Accounting/AccountingPrintService.php');
ok(str_contains($printShell, 'lang="de"'), 'interne Drucke bleiben deutsch');
ok(str_contains($printShell, 'html_lang'), 'Kundenbeleg setzt die Seitensprache aus der Dokumentsprache');
ok(str_contains($printShell, 'ui-translate-guard.js'), 'Druckvorschau lädt den Übersetzungsschutz');

UiLocale::reset();
echo "ML5 Selftest bestanden.\n";
