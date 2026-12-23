<?php
declare(strict_types=1);

/**
 * FH2 — Taste Hilfe an den Feldern mit Pflegeort Kontakte.
 * Usage: php bin/hilfe-fh2-selftest.php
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

$root = dirname(__DIR__);
$files = [
    'views/modules/kontakte-form.php',
    'views/modules/kontakte.php',
    'views/partials/employee-data-field-inputs.php',
    'views/partials/bank-account-card.php',
    'views/partials/hr-personnel-events.php',
    'views/partials/staff-access-invite.php',
    'views/partials/employee-data-wage-assignments.php',
    'views/partials/employment-contract-generate.php',
    'views/partials/contact-company-employee-card.php',
    'views/partials/employee-data-form.php',
    'views/partials/contact-import-sonstiges-conflict.php',
    'views/partials/contact-import-sonstiges-remap.php',
    'views/partials/contact-import-sonstiges-identity.php',
    'views/partials/contact-import-sonstiges-skipped.php',
    'views/partials/contact-import-sonstiges-staff.php',
    'views/partials/contact-import-soft-match.php',
    'views/partials/contact-signature-history.php',
];

$blob = '';
foreach ($files as $rel) {
    $path = $root . '/' . $rel;
    ok(is_file($path), 'Maske liegt vor: ' . $rel);
    $source = (string) file_get_contents($path);
    ok(str_contains($source, 'partials/help-field.php'), 'Maske ruft die Taste Hilfe auf: ' . $rel);
    ok(!preg_match('/\bFH[0-9]/', $source), 'Maske zeigt keinen Plan-Code: ' . $rel);
    $blob .= $source . "\n";

    $offset = 0;
    $length = strlen($source);
    while (($hit = strpos($source, 'partials/help-field.php', $offset)) !== false) {
        $before = substr($source, 0, $hit);
        $lastOpen = strripos($before, '<label');
        $lastClose = strripos($before, '</label>');
        $insideLabel = $lastOpen !== false && ($lastClose === false || $lastOpen > $lastClose);
        ok(!$insideLabel, 'Taste steht außerhalb von label: ' . $rel);
        $offset = $hit + 1;
    }
}

$contactFields = [];
foreach (HelpFieldScanner::scan() as $field) {
    if ((string) (($field['place']['href'] ?? '')) !== '/app?page=kontakte') {
        continue;
    }
    $contactFields[] = $field;
}
ok(count($contactFields) === 190, 'Pflegeort Kontakte hat 190 Felder');

foreach ($contactFields as $field) {
    $name = (string) $field['name'];
    $found = str_contains($blob, "\$helpFieldName = '" . $name . "'")
        || str_contains($blob, '$helpFieldName = "' . $name . '"');
    if (!$found && str_starts_with($name, 'employee[')) {
        $found = str_contains((string) file_get_contents($root . '/views/partials/employee-data-field-inputs.php'), '$helpFieldName = $name');
    }
    if (!$found && str_starts_with($name, 'social_')) {
        $found = str_contains((string) file_get_contents($root . '/views/modules/kontakte-form.php'), '$helpFieldName = $fieldKey');
    }
    ok($found, 'Taste kennt das Kontaktfeld ' . $field['id']);
    $entry = HelpCatalog::find((string) $field['id'], 'de');
    ok(is_array($entry), 'Katalog kennt ' . $field['id']);
    ok(HelpCatalog::fieldId('kontakte', $name) === (string) $field['id'], 'Kennung folgt Seite und Feldname: ' . $field['id']);
}

$contactForm = (string) file_get_contents($root . '/views/modules/kontakte-form.php');
ok(str_contains($contactForm, 'dg-field-hint'), 'Kurzer Hinweis an der Kontaktmaske bleibt');
ok(str_contains($contactForm, "\$helpFieldName = 'vat_id'"), 'Umsatzsteuerfeld der Kontaktmaske hat die Taste');
ok(str_contains($contactForm, 'name="vat_id"'), 'Umsatzsteuerfeld behält den Feldnamen');

$loginView = (string) file_get_contents($root . '/views/login.php');
ok(!str_contains($loginView, 'partials/help-field.php'), 'Anmeldung bleibt ohne Taste Hilfe');
$settingsHelp = false;
foreach (glob($root . '/views/settings/**/*.php') ?: [] as $settingsFile) {
    if (str_contains((string) file_get_contents($settingsFile), 'partials/help-field.php')) {
        $settingsHelp = true;
        break;
    }
}
foreach (glob($root . '/views/settings/*.php') ?: [] as $settingsFile) {
    if (str_contains((string) file_get_contents($settingsFile), 'partials/help-field.php')) {
        $settingsHelp = true;
        break;
    }
}
ok(!$settingsHelp, 'Einstellungen erhalten die Taste in diesem Schritt noch nicht');

HelpCatalog::setRoot(null);
UiLocale::reset();
UiLocale::use('de');

$adminRole = (string) App::config('roles.admin', 'administrator');
$customerRole = (string) App::config('roles.customer', 'dg_kunde');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$customer = new User(3, 'kunde', 'Kunde', '', [$customerRole], true);

$form = ContactRepository::emptyForm();
ob_start();
$user = $admin;
$contactId = null;
$formError = null;
$flash = null;
$canEdit = true;
$showEmployeeFields = false;
require $root . '/views/modules/kontakte-form.php';
$adminHtml = (string) ob_get_clean();
ok(str_contains($adminHtml, 'eintrag=kontakte-vat-id'), 'Administrator sieht Hilfe bei der Umsatzsteueridentifikationsnummer');
ok(str_contains($adminHtml, 'von=maske'), 'Hilfe von der Kontaktmaske merkt den Rückweg');
ok(str_contains($adminHtml, 'dg-button dg-button--small'), 'Kontaktmaske zeigt die kleine Taste');
ok(str_contains($adminHtml, '>Hilfe<'), 'Kontaktmaske beschriftet die Taste mit Hilfe');
ok(str_contains($adminHtml, 'name="vat_id"'), 'Gerenderte Kontaktmaske behält das Feld USt-IdNr.');
$vatPos = strpos($adminHtml, 'eintrag=kontakte-vat-id');
ok($vatPos !== false, 'Gerenderte Kontaktmaske enthält die Hilfe der Umsatzsteuer');
$vatBefore = substr($adminHtml, 0, (int) $vatPos);
$vatLabelOpen = strripos($vatBefore, '<label');
$vatLabelClose = strripos($vatBefore, '</label>');
ok($vatLabelClose !== false && ($vatLabelOpen === false || $vatLabelClose > $vatLabelOpen), 'Taste der Umsatzsteuer steht nicht im Label');

ob_start();
$user = $customer;
$contactId = null;
$formError = null;
$flash = null;
$canEdit = false;
$showEmployeeFields = false;
require $root . '/views/modules/kontakte-form.php';
$customerHtml = (string) ob_get_clean();
ok(!str_contains($customerHtml, 'eintrag=kontakte-'), 'Kundenkonto sieht keine Taste Hilfe an der Kontaktmaske');
ok(str_contains($customerHtml, 'name="vat_id"'), 'Kundenkonto sieht das Feld weiter');

UiLocale::use('en');
ob_start();
$user = $admin;
$contactId = null;
$formError = null;
$flash = null;
$canEdit = true;
$showEmployeeFields = false;
require $root . '/views/modules/kontakte-form.php';
$englishHtml = (string) ob_get_clean();
ok(str_contains($englishHtml, '>Help<'), 'Englische Kontaktmaske beschriftet die Taste mit Help');

HelpCatalog::setRoot(null);
UiLocale::reset();

echo "OK FH2 Hilfe selftest\n";
