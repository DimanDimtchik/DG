<?php
declare(strict_types=1);

/**
 * FH5 — Taste Hilfe an den übrigen CRM-Masken mit Katalogfeldern.
 * Usage: php bin/hilfe-fh5-selftest.php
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
$skipPages = [
    'login', 'register', 'forgot-password', 'reset-password', 'activate-account',
    'mailbox-password-set', 'website-kiosk', 'website-kiosk-hr', 'website-kiosk-pin-set',
];

$remainFields = [];
foreach (HelpFieldScanner::scan() as $field) {
    $page = (string) (($field['place']['page'] ?? ''));
    $href = (string) (($field['place']['href'] ?? ''));
    if ($page === 'kontakte' || $page === 'einstellungen' || str_starts_with($page, 'buchhaltung')) {
        continue;
    }
    if (in_array($page, $skipPages, true) || !str_starts_with($href, '/app')) {
        continue;
    }
    $remainFields[] = $field;
}
ok(count($remainFields) === 686, 'Übrige CRM-Masken haben 686 Katalogfelder');

$blobByFile = [];
foreach ($remainFields as $field) {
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
    if (!$found && ($name === 'items[][icon]' || $name === 'items[][children][][icon]')) {
        $found = str_contains($source, "'items[][icon]'") && str_contains($source, "'items[][children][][icon]'")
            && str_contains($source, '$helpFieldName = $helpIconName');
    }
    if (!$found && ($name === 'property_values[]' || $name === 'property_values[][]')) {
        $found = str_contains($source, "'property_values[]'") && str_contains($source, "'property_values[][]'")
            && str_contains($source, "\$helpFieldName = \$propType === 'multi_select' ? 'property_values[][]' : 'property_values[]'");
    }
    ok($found, 'Taste kennt das Feld ' . $field['id']);

    $page = (string) (($field['place']['page'] ?? ''));
    $computed = HelpCatalog::fieldId($page, $name);
    if ((string) $field['id'] === $computed) {
        ok(true, 'Kennung folgt Seite und Feldname: ' . $field['id']);
    } else {
        ok(str_starts_with((string) $field['id'], $computed), 'Kennung bleibt am Katalogeintrag: ' . $field['id']);
    }
    ok(is_array(HelpCatalog::find((string) $field['id'], 'de')), 'Katalog kennt ' . $field['id']);
}

$lager = (string) file_get_contents($root . '/views/modules/lager.php');
ok(str_contains($lager, 'dg-field-hint'), 'Kurzer Hinweis in der Lagermaske bleibt');
ok(str_contains($lager, "\$helpFieldName = 'quantity_delta'"), 'Mengenfeld der Lagerkorrektur hat die Taste');
ok(str_contains($lager, 'name="quantity_delta"'), 'Mengenfeld behält den Feldnamen');

$gutschein = (string) file_get_contents($root . '/views/modules/gutscheine-form.php');
ok(str_contains($gutschein, 'dg-field-hint'), 'Kurzer Hinweis an der Gutscheinmaske bleibt');
ok(str_contains($gutschein, "\$helpFieldName = 'amount'"), 'Betrag der Gutscheinmaske hat die Taste');
ok(str_contains($gutschein, 'name="amount"'), 'Betrag behält den Feldnamen');

$articles = (string) file_get_contents($root . '/views/settings/tab-calendar-articles.php');
ok(str_contains($articles, 'dg-field-hint'), 'Kurzer Hinweis an der Artikelmaske bleibt');
ok(str_contains($articles, "\$helpFieldName = 'q'"), 'Katalogsuche hat die Taste');

$loginView = (string) file_get_contents($root . '/views/login.php');
ok(!str_contains($loginView, 'partials/help-field.php'), 'Anmeldung bleibt ohne Taste Hilfe');
$kioskView = (string) file_get_contents($root . '/views/website-kiosk.php');
ok(!str_contains($kioskView, 'partials/help-field.php'), 'Stempeluhr bleibt ohne Taste Hilfe');
$localeForm = (string) file_get_contents($root . '/views/partials/ui-locale-form.php');
$loginBranch = strstr($localeForm, '<?php else : ?>');
ok(is_string($loginBranch) && !str_contains($loginBranch, 'partials/help-field.php'), 'Sprachwahl der Anmeldung bleibt ohne Taste Hilfe');

HelpCatalog::setRoot(null);
UiLocale::reset();
UiLocale::use('de');

$adminRole = (string) App::config('roles.admin', 'administrator');
$customerRole = (string) App::config('roles.customer', 'dg_kunde');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$customer = new User(3, 'kunde', 'Kunde', '', [$customerRole], true);

$giftVoucherForm = [];
$giftVoucherId = null;
$giftFormMode = 'new';
$giftFlyerTemplates = [];
$giftFlyerTemplate = null;
$canEdit = true;
$dbConnected = false;
$flash = null;

ob_start();
$user = $admin;
require $root . '/views/modules/gutscheine-form.php';
$adminHtml = (string) ob_get_clean();
ok(str_contains($adminHtml, 'eintrag=gutscheine-form-amount'), 'Administrator sieht Hilfe beim Gutscheinbetrag');
ok(str_contains($adminHtml, 'von=maske'), 'Hilfe von der Gutscheinmaske merkt den Rückweg');
ok(str_contains($adminHtml, 'dg-button dg-button--small'), 'Gutscheinmaske zeigt die kleine Taste');
ok(str_contains($adminHtml, '>Hilfe<'), 'Gutscheinmaske beschriftet die Taste mit Hilfe');
ok(str_contains($adminHtml, 'name="amount"'), 'Gerenderte Gutscheinmaske behält das Feld Betrag');
$amountPos = strpos($adminHtml, 'eintrag=gutscheine-form-amount');
ok($amountPos !== false, 'Gerenderte Gutscheinmaske enthält die Hilfe des Betrags');
$amountBefore = substr($adminHtml, 0, (int) $amountPos);
$amountLabelOpen = strripos($amountBefore, '<label');
$amountLabelClose = strripos($amountBefore, '</label>');
ok($amountLabelClose !== false && ($amountLabelOpen === false || $amountLabelClose > $amountLabelOpen), 'Taste des Betrags steht nicht im Label');

ob_start();
$user = $customer;
require $root . '/views/modules/gutscheine-form.php';
$customerHtml = (string) ob_get_clean();
ok(!str_contains($customerHtml, 'eintrag=gutscheine-form-'), 'Kundenkonto sieht keine Taste Hilfe auf der Gutscheinmaske');
ok(str_contains($customerHtml, 'name="amount"'), 'Kundenkonto sieht das Feld weiter');

UiLocale::use('en');
ob_start();
$user = $admin;
require $root . '/views/modules/gutscheine-form.php';
$englishHtml = (string) ob_get_clean();
ok(str_contains($englishHtml, '>Help<'), 'Englische Gutscheinmaske beschriftet die Taste mit Help');

HelpCatalog::setRoot(null);
UiLocale::reset();

echo "OK FH5 Hilfe selftest\n";
