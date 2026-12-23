<?php
declare(strict_types=1);

/**
 * KH1 — Menü Hilfe und leere Seite mit Überschrift.
 * Usage: php bin/hilfe-kh1-selftest.php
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

$adminRole = (string) App::config('roles.admin', 'administrator');
$employeeRole = (string) App::config('roles.employee', 'dg_eigenmitarbeiter');
$customerRole = (string) App::config('roles.customer', 'dg_kunde');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$staff = new User(2, 'mitarbeiter', 'Mitarbeiter', '', [$employeeRole], true);
$customer = new User(3, 'kunde', 'Kunde', '', [$customerRole], true);

$adminHelp = MenuRegistry::hilfeItem($admin);
$staffHelp = MenuRegistry::hilfeItem($staff);
ok(is_array($adminHelp) && ($adminHelp['slug'] ?? '') === 'hilfe', 'Administrator sieht den Menüpunkt Hilfe');
ok(is_array($staffHelp) && ($staffHelp['label'] ?? '') === 'Hilfe', 'Mitarbeiter sieht den Menüpunkt Hilfe');
ok(MenuRegistry::hilfeItem($customer) === null, 'Kundenkonto sieht den Menüpunkt Hilfe nicht');
ok(MenuRegistry::canAccess($admin, 'hilfe'), 'Administrator darf die Hilfeseite öffnen');
ok(MenuRegistry::canAccess($staff, 'hilfe'), 'Mitarbeiter darf die Hilfeseite öffnen');
ok(!MenuRegistry::canAccess($customer, 'hilfe'), 'Kundenkonto darf die Hilfeseite nicht öffnen');
ok(MenuRegistry::settingsItem($staff) === null, 'Mitarbeiter ohne Einstellungsrecht bleibt ohne Einstellungen');
ok(!MenuRegistry::canAccess($staff, 'einstellungen'), 'Mitarbeiter ohne Einstellungsrecht öffnet Einstellungen nicht');
ok(RoleResolver::canAccessArea($staff, 'hilfe'), 'Mitarbeiter erreicht die Hilfe über den Seitenzugriff');
ok(!RoleResolver::canAccessArea($customer, 'hilfe'), 'Kundenkonto erreicht die Hilfe nicht über den Seitenzugriff');

$layout = (string) file_get_contents(DG_ROOT . '/views/layout/app.php');
$index = (string) file_get_contents(DG_ROOT . '/index.php');
$view = (string) file_get_contents(DG_ROOT . '/views/modules/hilfe.php');
$registry = (string) file_get_contents(DG_ROOT . '/src/Menu/MenuRegistry.php');

ok(str_contains($layout, "MenuRegistry::hilfeItem(\$user)"), 'Seitenleiste liest den Hilfe-Menüpunkt');
ok(str_contains($layout, "'href' => '/app?page=hilfe'"), 'Menü Hilfe zeigt auf die Hilfeseite');
$hilfePos = strpos($layout, "'slug' => 'hilfe'");
$settingsPos = strpos($layout, "'slug' => 'einstellungen'");
ok($hilfePos !== false && $settingsPos !== false && $hilfePos < $settingsPos, 'Hilfe steht im Abschnitt System vor Einstellungen');
ok(str_contains($layout, 'if ($systemItems !== [])'), 'Abschnitt System erscheint auch ohne Einstellungen');
ok(str_contains($index, "\$page === 'hilfe'"), 'Anwendung öffnet die Seite Hilfe');
ok(str_contains($index, "\$contentTemplate = 'modules/hilfe'"), 'Hilfeseite nutzt die eigene Ansicht');
ok(str_contains($index, "\$title = 'Hilfe'"), 'Seitentitel der Hilfe bleibt Hilfe');
ok(str_contains($registry, "\$slug === 'hilfe'"), 'Seitenzugriff kennt den Slug Hilfe');
ok(str_contains($view, 'dg-wrap'), 'Hilfeseite nutzt den Seitenrahmen');
ok(str_contains($view, 'dg-page-header'), 'Hilfeseite hat die Titelzeile');
ok(str_contains($view, 'dg-page-title'), 'Hilfeseite hat die Überschrift');
ok(str_contains($view, "UiLocale::text('crm.help.title', 'Hilfe')"), 'Überschrift kommt aus dem Sprachkatalog');
ok(!str_contains($view, 'dg-form'), 'Hilfeseite hat in diesem Schritt noch kein Suchfeld');
ok(!str_contains($view, 'dg-table'), 'Hilfeseite hat in diesem Schritt noch keine Liste');
ok(!preg_match('/\bKH[0-9]/', $view), 'Hilfeseite zeigt keinen Plan-Code');

$de = json_decode((string) file_get_contents(DG_ROOT . '/locales/de/frame.json'), true);
$en = json_decode((string) file_get_contents(DG_ROOT . '/locales/en/frame.json'), true);
ok(is_array($de) && ($de['crm.menu.hilfe'] ?? '') === 'Hilfe', 'Deutscher Menütext Hilfe steht im Katalog');
ok(is_array($en) && ($en['crm.menu.hilfe'] ?? '') === 'Help', 'Englischer Menütext Help steht im Katalog');
ok(($de['crm.help.title'] ?? '') === 'Hilfe', 'Deutsche Überschrift Hilfe steht im Katalog');
ok(($en['crm.help.title'] ?? '') === 'Help', 'Englische Überschrift Help steht im Katalog');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Rahmenschlüssel');

UiLocale::reset();
UiLocale::use('de');
ok(UiLocale::menuLabel('hilfe', 'Hilfe') === 'Hilfe', 'Menü bleibt auf Deutsch Hilfe');
ok(UiLocale::frameTitle('Hilfe', 'hilfe') === 'Hilfe', 'Seitentitel bleibt auf Deutsch Hilfe');
ok(UiLocale::text('crm.help.title', 'Hilfe') === 'Hilfe', 'Überschrift bleibt auf Deutsch Hilfe');
UiLocale::use('en');
ok(UiLocale::menuLabel('hilfe', 'Hilfe') === 'Help', 'Menü Hilfe wird Help');
ok(UiLocale::frameTitle('Hilfe', 'hilfe') === 'Help', 'Seitentitel Hilfe wird Help');
ok(UiLocale::text('crm.help.title', 'Hilfe') === 'Help', 'Überschrift Hilfe wird Help');
UiLocale::reset();

echo "OK KH1 Hilfe selftest\n";
