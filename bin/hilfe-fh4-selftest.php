<?php
declare(strict_types=1);

/**
 * FH4 — Taste Hilfe an Buchhaltung und Belegen.
 * Usage: php bin/hilfe-fh4-selftest.php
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
$buchhaltungFields = [];
foreach (HelpFieldScanner::scan() as $field) {
    $page = (string) (($field['place']['page'] ?? ''));
    if (!str_starts_with($page, 'buchhaltung')) {
        continue;
    }
    $buchhaltungFields[] = $field;
}
ok(count($buchhaltungFields) === 144, 'Buchhaltung und Belege haben 144 Katalogfelder');

$blobByFile = [];
foreach ($buchhaltungFields as $field) {
    $file = (string) $field['file'];
    if (!isset($blobByFile[$file])) {
        ok(is_file($file), 'Maske liegt vor: ' . str_replace($root . '/', '', $file));
        $source = (string) file_get_contents($file);
        ok(str_contains($source, 'partials/help-field.php'), 'Maske ruft die Taste Hilfe auf: ' . str_replace($root . '/', '', $file));
        ok(!preg_match('/\bFH[0-9]/', $source), 'Maske zeigt keinen Plan-Code: ' . str_replace($root . '/', '', $file));
        $offset = 0;
        while (($hit = strpos($source, 'partials/help-field.php', $offset)) !== false) {
            $before = substr($source, 0, $hit);
            $lastOpen = strripos($before, '<label');
            $lastClose = strripos($before, '</label>');
            $insideLabel = $lastOpen !== false && ($lastClose === false || $lastOpen > $lastClose);
            ok(!$insideLabel, 'Taste steht außerhalb von label: ' . str_replace($root . '/', '', $file));
            $offset = $hit + 1;
        }
        $blobByFile[$file] = $source;
    }

    $source = $blobByFile[$file];
    $name = (string) $field['name'];
    $found = str_contains($source, "\$helpFieldName = '" . $name . "'");
    ok($found, 'Taste kennt das Buchhaltungsfeld ' . $field['id']);

    $page = (string) (($field['place']['page'] ?? ''));
    if (str_ends_with($file, 'accounting-period-filter.php')) {
        ok(str_contains($source, '$helpFieldPage = ((trim((string) ($pageSlug ?? \'\')) !== \'\') ? trim((string) $pageSlug) : \'buchhaltung-auswertungen\')'), 'Zeitraumfilter nimmt die Seite der Maske');
        ok(HelpCatalog::fieldId('buchhaltung-auswertungen', $name) === (string) $field['id'], 'Kennung folgt Seite und Feldname: ' . $field['id']);
    } else {
        ok(str_contains($source, "\$helpFieldPage = '" . $page . "'"), 'Taste nennt die Seite ' . $page . ' für ' . $field['id']);
        ok(HelpCatalog::fieldId($page, $name) === (string) $field['id'], 'Kennung folgt Seite und Feldname: ' . $field['id']);
    }
    ok(is_array(HelpCatalog::find((string) $field['id'], 'de')), 'Katalog kennt ' . $field['id']);
}

$rechner = (string) file_get_contents($root . '/views/modules/buchhaltung-anschaffungsrechner.php');
ok(str_contains($rechner, 'dg-field-hint'), 'Kurzer Hinweis im Anschaffungsrechner bleibt');
ok(str_contains($rechner, "\$helpFieldName = 'net'"), 'Nettofeld des Anschaffungsrechners hat die Taste');
ok(str_contains($rechner, 'name="net"'), 'Nettofeld behält den Feldnamen');

$beleg = (string) file_get_contents($root . '/views/modules/buchhaltung-beleg-form.php');
ok(str_contains($beleg, 'dg-field-hint'), 'Kurzer Hinweis an der Belegmaske bleibt');
ok(str_contains($beleg, "\$helpFieldName = 'invoice_number'"), 'Rechnungsnummer hat die Taste');
ok(str_contains($beleg, 'name="invoice_number"') || str_contains($beleg, "'name=\"invoice_number\"'"), 'Rechnungsnummer behält den Feldnamen');
ok(str_contains($beleg, "\$helpFieldName = 'document_legal_clauses[]'"), 'Gesetzliche Hinweise haben die Taste');
$legalPos = strpos($beleg, "\$helpFieldName = 'document_legal_clauses[]'");
$legendPos = strpos($beleg, 'Gesetzliche Hinweise (Vorlagen)');
ok($legalPos !== false && $legendPos !== false && $legalPos > $legendPos, 'Taste der gesetzlichen Hinweise steht bei den Vorlagen');

$kasse = (string) file_get_contents($root . '/views/modules/buchhaltung-kassenbuch.php');
ok(str_contains($kasse, "\$helpFieldName = 'Berechnet aus Kassenbuch — nicht änderbar'"), 'Soll-Bestand im Kassenbuch hat die Taste');
ok(str_contains($kasse, 'Berechnet aus Kassenbuch'), 'Soll-Bestand behält den Hinweis');

$loginView = (string) file_get_contents($root . '/views/login.php');
ok(!str_contains($loginView, 'partials/help-field.php'), 'Anmeldung bleibt ohne Taste Hilfe');
$lager = (string) file_get_contents($root . '/views/modules/lager.php');
ok(!str_contains($lager, 'partials/help-field.php'), 'Lagermaske erhält die Taste in diesem Schritt noch nicht');

HelpCatalog::setRoot(null);
UiLocale::reset();
UiLocale::use('de');

$adminRole = (string) App::config('roles.admin', 'administrator');
$customerRole = (string) App::config('roles.customer', 'dg_kunde');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$customer = new User(3, 'kunde', 'Kunde', '', [$customerRole], true);

ob_start();
$user = $admin;
$flash = null;
require $root . '/views/modules/buchhaltung-anschaffungsrechner.php';
$adminHtml = (string) ob_get_clean();
ok(str_contains($adminHtml, 'eintrag=buchhaltung-anschaffungsrechner-net'), 'Administrator sieht Hilfe beim Nettobetrag');
ok(str_contains($adminHtml, 'von=maske'), 'Hilfe vom Anschaffungsrechner merkt den Rückweg');
ok(str_contains($adminHtml, 'dg-button dg-button--small'), 'Anschaffungsrechner zeigt die kleine Taste');
ok(str_contains($adminHtml, '>Hilfe<'), 'Anschaffungsrechner beschriftet die Taste mit Hilfe');
ok(str_contains($adminHtml, 'name="net"'), 'Gerenderter Anschaffungsrechner behält das Feld Netto');
$netPos = strpos($adminHtml, 'eintrag=buchhaltung-anschaffungsrechner-net');
ok($netPos !== false, 'Gerenderter Anschaffungsrechner enthält die Hilfe des Nettobetrags');
$netBefore = substr($adminHtml, 0, (int) $netPos);
$netLabelOpen = strripos($netBefore, '<label');
$netLabelClose = strripos($netBefore, '</label>');
ok($netLabelClose !== false && ($netLabelOpen === false || $netLabelClose > $netLabelOpen), 'Taste des Nettobetrags steht nicht im Label');

ob_start();
$user = $customer;
$flash = null;
require $root . '/views/modules/buchhaltung-anschaffungsrechner.php';
$customerHtml = (string) ob_get_clean();
ok(!str_contains($customerHtml, 'eintrag=buchhaltung-'), 'Kundenkonto sieht keine Taste Hilfe im Anschaffungsrechner');
ok(str_contains($customerHtml, 'name="net"'), 'Kundenkonto sieht das Feld weiter');

UiLocale::use('en');
ob_start();
$user = $admin;
$flash = null;
require $root . '/views/modules/buchhaltung-anschaffungsrechner.php';
$englishHtml = (string) ob_get_clean();
ok(str_contains($englishHtml, '>Help<'), 'Englischer Anschaffungsrechner beschriftet die Taste mit Help');

UiLocale::use('de');
$gutscheine = (string) file_get_contents($root . '/views/modules/buchhaltung-gutscheine.php');
ok(str_contains($gutscheine, "\$helpFieldName = 'code'"), 'Gutscheincode hat die Taste');
ok(str_contains($gutscheine, 'name="code"'), 'Gutscheincode behält den Feldnamen');

ob_start();
$user = $admin;
$pageSlug = 'buchhaltung-auswertungen';
$period = AccountingPeriodFilter::fromRequest(['year' => 2026]);
$years = [2026];
$extraHidden = [];
require $root . '/views/partials/accounting-period-filter.php';
$periodHtml = (string) ob_get_clean();
ok(str_contains($periodHtml, 'eintrag=buchhaltung-auswertungen-year'), 'Jahr im Zeitraumfilter der Auswertungen zeigt die Hilfe');
ok(str_contains($periodHtml, 'eintrag=buchhaltung-auswertungen-month'), 'Monat im Zeitraumfilter der Auswertungen zeigt die Hilfe');
ok(str_contains($periodHtml, 'name="year"'), 'Zeitraumfilter behält das Feld Jahr');

HelpCatalog::setRoot(null);
UiLocale::reset();

echo "OK FH4 Hilfe selftest\n";
