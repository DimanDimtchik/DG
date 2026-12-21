<?php
declare(strict_types=1);

/** ML2: Katalog laden, Sprache nach E2, Fallback Deutsch. */
require dirname(__DIR__) . '/bootstrap.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

function ml2_rm_tree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if ($items === false) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            ml2_rm_tree($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

ok(UiLocale::current() === 'de', 'ohne Anmeldung und ohne Cookie startet die Oberfläche auf Deutsch');

UiLocale::reset();

ok(UiLocale::resolve('en', 'de', 'de', true) === 'en', 'angemeldet gilt die Benutzersprache vor Cookie und Instanz');
ok(UiLocale::resolve(null, 'en', 'de', true) === 'de', 'angemeldet ohne eigene Wahl gilt der Instanzstandard, nicht das Cookie');
ok(UiLocale::resolve('fr', 'en', 'de', true) === 'de', 'unbekannte Benutzersprache fällt auf den Instanzstandard');
ok(UiLocale::resolve(null, 'en', 'de', false) === 'en', 'vor dem Login gilt das Cookie');
ok(UiLocale::resolve(null, 'fr', 'de', false) === 'de', 'unbekanntes Cookie fällt auf den Instanzstandard');
ok(UiLocale::resolve(null, null, 'en', false) === 'en', 'ohne Benutzer und Cookie gilt der Instanzstandard');
ok(UiLocale::resolve(null, null, 'fr', false) === 'de', 'unbekannter Instanzstandard wird Deutsch');
ok(UiLocale::resolve('EN', null, 'de', true) === 'en', 'Sprachcode ist unabhängig von Großschreibung');

$tmp = sys_get_temp_dir() . '/dg-ml2-' . bin2hex(random_bytes(4));
mkdir($tmp . '/de', 0700, true);
mkdir($tmp . '/en', 0700, true);
file_put_contents($tmp . '/de/crm.json', json_encode([
    'crm.catalog.ready' => 'Katalog geladen',
    'crm.catalog.fallback' => 'Deutsch',
    'crm' => ['nested' => 'Verschachtelt'],
], JSON_UNESCAPED_UNICODE));
file_put_contents($tmp . '/de/extra.json', json_encode([
    'crm.catalog.extra' => 'Zweite Datei',
], JSON_UNESCAPED_UNICODE));
file_put_contents($tmp . '/en/crm.json', json_encode([
    'crm.catalog.ready' => 'Catalog loaded',
    'crm.catalog.fallback' => '',
], JSON_UNESCAPED_UNICODE));
file_put_contents($tmp . '/en/broken.json', '{');

UiLocale::setCatalogRoot($tmp);
UiLocale::use('en');
ok(UiLocale::current() === 'en', 'gesetzte Sprache bleibt Englisch');
ok(UiLocale::t('crm.catalog.ready') === 'Catalog loaded', 'englischer Katalogtext wird gelesen');
ok(UiLocale::t('crm.catalog.fallback') === 'Deutsch', 'leere englische Übersetzung fällt auf Deutsch zurück');
ok(UiLocale::t('crm.catalog.extra') === 'Zweite Datei', 'fehlender englischer Schlüssel fällt auf Deutsch zurück');
ok(UiLocale::t('crm.nested') === 'Verschachtelt', 'verschachtelter Katalogschlüssel wird gelesen');
ok(UiLocale::t('crm.catalog.missing') === '', 'fehlender Schlüssel bleibt leer');
ok(UiLocale::t('crm.catalog.missing') !== 'crm.catalog.missing', 'fehlender Schlüssel erscheint nicht als Text');
ok(View::t('crm.catalog.ready') === 'Catalog loaded', 'View reicht den Katalogtext durch');

UiLocale::use('de');
ok(UiLocale::t('crm.catalog.ready') === 'Katalog geladen', 'deutscher Katalogtext wird gelesen');
ok(UiLocale::t('crm.catalog.fallback') === 'Deutsch', 'deutscher Fallback-Schlüssel bleibt deutsch');

UiLocale::use('fr');
ok(UiLocale::current() === 'de', 'unbekannte Sprache wird Deutsch');

UiLocale::reset();
ok(is_readable(DG_ROOT . '/locales/de/crm.json'), 'deutscher Katalog liegt unter locales/de');
ok(is_readable(DG_ROOT . '/locales/en/crm.json'), 'englischer Katalog liegt unter locales/en');
UiLocale::use('en');
ok(UiLocale::t('crm.catalog.ready') === 'Catalog loaded', 'ausgelieferter englischer Katalog wird geladen');
ok(UiLocale::t('crm.catalog.fallback') === 'Deutsch', 'ausgelieferter Katalog fällt bei Lücke auf Deutsch zurück');

$migration = DG_ROOT . '/database/migrations/192_user_ui_locale.sql';
ok(is_readable($migration), 'Migration für die Benutzersprache liegt bereit');
ok(str_contains((string) file_get_contents($migration), 'ui_locale'), 'Migration legt ui_locale an');

ml2_rm_tree($tmp);
UiLocale::reset();
echo "ML2 Selftest bestanden.\n";
