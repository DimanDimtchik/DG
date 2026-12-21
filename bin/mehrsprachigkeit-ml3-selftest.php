<?php
declare(strict_types=1);

/** ML3: Sprachwahl speichern, Rücksprung, Widget in Leiste, Login und Profil. */
require dirname(__DIR__) . '/bootstrap.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

ok(UiLocale::saveChoice('fr') === false, 'unbekannte Sprache wird nicht gespeichert');
ok(UiLocale::saveChoice('en') === true, 'Englisch wird als Wahl angenommen');
ok(UiLocale::current() === 'en', 'nach dem Speichern gilt Englisch');
ok(($_COOKIE[UiLocale::COOKIE] ?? '') === 'en', 'Cookie merkt die Wahl vor dem Login');
ok(UiLocale::t('crm.locale.label') === 'Language', 'Sprachwahl liest den englischen Katalog');
ok(UiLocale::t('crm.locale.saved') === 'Language saved.', 'Speicherhinweis folgt der gewählten Sprache');

ok(UiLocale::saveChoice('de') === true, 'Deutsch wird wieder angenommen');
ok(UiLocale::current() === 'de', 'nach dem Speichern gilt Deutsch');
ok(UiLocale::t('crm.locale.label') === 'Sprache', 'Sprachwahl liest den deutschen Katalog');

ok(UiLocale::safeReturnPath('/app?area=profile', true) === '/app?area=profile', 'eigener Profilpfad bleibt erhalten');
ok(UiLocale::safeReturnPath('/login?continue=/app', false) === '/login?continue=/app', 'Login mit Fortsetzung bleibt erhalten');
ok(UiLocale::safeReturnPath('https://example.test/', false) === '/login', 'fremde Adresse fällt auf Login zurück');
ok(UiLocale::safeReturnPath('//example.test/login', true) === '/app', 'protokollrelative Adresse fällt auf die App zurück');
ok(UiLocale::safeReturnPath('/\\example', true) === '/app', 'Pfad mit Rückstrich wird abgelehnt');
ok(UiLocale::safeReturnPath('', false) === '/login', 'leerer Rücksprung wird Login');

$layout = (string) file_get_contents(DG_ROOT . '/views/layout/app.php');
$login = (string) file_get_contents(DG_ROOT . '/views/login.php');
$profile = (string) file_get_contents(DG_ROOT . '/views/modules/profile.php');
$partial = (string) file_get_contents(DG_ROOT . '/views/partials/ui-locale-form.php');
$index = (string) file_get_contents(DG_ROOT . '/index.php');

ok(str_contains($layout, "localeFormVariant' => 'bar'"), 'Leiste bindet die Sprachwahl ein');
ok(str_contains($layout, 'dg-adminbar__right'), 'Sprachwahl sitzt im rechten Leistenbereich');
ok(str_contains($login, "localeFormVariant' => 'login'"), 'Login-Seite bietet dieselbe Wahl');
ok(str_contains($profile, "localeFormVariant' => 'profile'"), 'Profil bietet dieselbe Wahl');
ok(str_contains($partial, 'name="_csrf"'), 'Sprachwahl sendet CSRF');
ok(str_contains($partial, 'action="/ui-locale"'), 'Sprachwahl postet an den Speicherpfad');
ok(str_contains($partial, 'dg-form-actions'), 'Profil-Speichern steht in der Aktionszeile');
ok(str_contains($index, "case '/ui-locale':"), 'Speicherpfad ist verdrahtet');
ok(str_contains($index, 'Csrf::token();'), 'Login-GET legt das CSRF-Token vor dem Freigeben der Session an');
ok(str_contains($index, 'Csrf::verify'), 'Speicherpfad prüft CSRF');
ok(str_contains($index, 'UiLocale::saveChoice'), 'Speicherpfad speichert die Wahl');

UiLocale::reset();
UiLocale::use('en');
ok(UiLocale::t('crm.catalog.fallback') === 'Deutsch', 'fehlende englische Maske bleibt deutsch');
ok(!str_contains(UiLocale::t('crm.locale.missing'), 'crm.locale.missing'), 'fehlender Schlüssel erscheint nicht');

echo "ML3 Selftest bestanden.\n";
