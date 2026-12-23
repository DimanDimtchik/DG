<?php
declare(strict_types=1);

/**
 * HV1 — Befund der Dev-Probe: Die Vorankündigung reicht die Meldungen an die Seite.
 * Usage: php bin/hilfe-hv1-selftest.php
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
$index = (string) file_get_contents($root . '/index.php');
$viewPath = $root . '/views/modules/vorankuendigung.php';
$layout = (string) file_get_contents($root . '/views/layout/app.php');
$contactForm = (string) file_get_contents($root . '/views/modules/kontakte-form.php');
$detailView = (string) file_get_contents($root . '/views/modules/hilfe-detail.php');

ok(is_file($viewPath), 'Seite der Vorankündigung liegt vor');
ok(str_contains($layout, 'View::render($contentTemplate, get_defined_vars())'), 'Rahmen reicht die Seitendaten an die Ansicht');

$compactStart = strpos($index, "View::render('layout/app', compact(\n            'title',");
ok($compactStart !== false, 'Hauptrahmen der Anwendung ist auffindbar');
$compactEnd = strpos($index, '));', (int) $compactStart);
ok($compactEnd !== false && $compactEnd > $compactStart, 'Übergabe an den Rahmen endet');
$compact = substr($index, (int) $compactStart, (int) $compactEnd - (int) $compactStart);
ok(str_contains($compact, "'noticeEntries'"), 'Rahmen erhält die ungelesenen Meldungen');
ok(str_contains($compact, "'noticeSavesAck'"), 'Rahmen erhält, ob die Bestätigung gespeichert wird');
ok(str_contains($index, '$noticeEntries = $noticeEntries ?? [];'), 'Fehlende Meldungsliste bleibt leer statt Warnung');
ok(str_contains($index, '$noticeSavesAck = $noticeSavesAck ?? true;'), 'Fehlende Speicherangabe bestätigt weiter');

ok(str_contains($contactForm, "\$helpFieldName = 'vat_id';"), 'Kontaktmaske setzt die Taste am Feld Umsatzsteuer');
ok(str_contains($contactForm, "partials/help-field.php"), 'Kontaktmaske ruft die Taste Hilfe auf');
ok(HelpCatalog::fieldId('kontakte', 'vat_id') === 'kontakte-vat-id', 'Umsatzsteuerfeld heißt kontakte-vat-id');
ok(HelpCatalog::fieldHelpHref('kontakte-vat-id') === '/app?page=hilfe&eintrag=kontakte-vat-id&von=maske', 'Taste öffnet den Eintrag von der Maske');
ok(str_contains($detailView, 'hilfeFromMask'), 'Detailansicht kennt den Aufruf von der Maske');
ok(str_contains($detailView, 'crm.help.back_form'), 'Detailansicht bietet den Rückweg zur Maske');

$adminRole = (string) App::config('roles.admin', 'administrator');
$employeeRole = (string) App::config('roles.employee', 'dg_eigenmitarbeiter');
$customerRole = (string) App::config('roles.customer', 'dg_kunde');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$staff = new User(2, 'mitarbeiter', 'Mitarbeiter', '', [$employeeRole], true);
$customer = new User(3, 'kunde', 'Kunde', '', [$customerRole], true);

ok(HelpCatalog::fieldHelpVisible('kontakte-vat-id', $admin), 'Administrator sieht die Taste am Feld');
ok(HelpCatalog::fieldHelpVisible('kontakte-vat-id', $staff), 'Mitarbeiter sieht die Taste am Feld');
ok(!HelpCatalog::fieldHelpVisible('kontakte-vat-id', $customer), 'Kundenkonto sieht die Taste nicht');
ok(!InstallAuthGate::noticeAudience($customer), 'Kundenkonto gehört nicht zur Vorankündigung');
ok(InstallAuthGate::noticeEntries($customer) === [], 'Kundenkonto erhält keine Meldung');
ok(RoleResolver::homePath($customer) === '/app?area=profile', 'Kundenkonto bleibt beim Profil');

$older = [
    'id' => 'hv1-probe-aelter',
    'datum' => '2026-12-21',
    'titel' => 'Erste Probemeldung',
    'text' => 'Diese ältere Probemeldung steht vor der späteren.',
    'ziel_text' => '',
    'ziel_href' => '',
    'ziel_sichtbar' => false,
];
$later = [
    'id' => 'hv1-probe-spaeter',
    'datum' => '2026-12-22',
    'titel' => 'Zweite Probemeldung',
    'text' => 'Diese spätere Probemeldung steht nach der älteren.',
    'ziel_text' => '',
    'ziel_href' => '',
    'ziel_sichtbar' => false,
];
$noticeEntries = [$older, $later];
$noticeSavesAck = true;
$user = $staff;
UiLocale::reset();
UiLocale::use('de');
ob_start();
require $viewPath;
$html = (string) ob_get_clean();
ok(str_contains($html, 'Erste Probemeldung'), 'Seite zeigt die ältere Meldung');
ok(str_contains($html, 'Zweite Probemeldung'), 'Seite zeigt die weitere Meldung');
ok(strpos($html, 'Erste Probemeldung') < strpos($html, 'Zweite Probemeldung'), 'Ältere Meldung steht zuerst');
ok(str_contains($html, DateDisplay::formatDate('2026-12-21')), 'Seite zeigt das ältere Datum in der Anzeigeform');
ok(str_contains($html, DateDisplay::formatDate('2026-12-22')), 'Seite zeigt das weitere Datum in der Anzeigeform');
ok(!str_contains($html, '2026-12-21') && !str_contains($html, '2026-12-22'), 'Seite zeigt das gespeicherte ISO-Datum nicht roh');
ok(str_contains($html, 'Gelesen und weiter'), 'Mitarbeiter bestätigt mit Gelesen und weiter');
ok(str_contains($html, 'dg-panel'), 'Jede Meldung steht in einem Panel');
ok(!preg_match('/\b(?:VA|FH|HV)[0-9]/', $html), 'Gerenderte Seite zeigt keinen Plan-Code');

$noticeSavesAck = false;
ob_start();
require $viewPath;
$supportHtml = (string) ob_get_clean();
ok(str_contains($supportHtml, '>Weiter<'), 'Support verlässt die Seite mit Weiter');
ok(!str_contains($supportHtml, 'Gelesen und weiter'), 'Support bestätigt die Meldung nicht');

$real = NoticeCatalog::find('vorankuendigung-feldhilfe', 'de');
ok(is_array($real), 'Erste echte Meldung bleibt im Katalog');

UiLocale::reset();

echo "OK HV1 Hilfe selftest\n";
