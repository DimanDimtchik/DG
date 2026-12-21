<?php
declare(strict_types=1);

/** ML4: Rahmen auf Kataloge, Deutsch vollständig, Englisch für denselben Rahmen. */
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
 * @return array<string, string>
 */
function ml4_catalog(string $locale): array
{
    UiLocale::reset();
    UiLocale::use($locale);
    $path = DG_ROOT . '/locales/' . $locale . '/frame.json';
    $data = json_decode((string) file_get_contents($path), true);
    ok(is_array($data), $locale . ' Rahmenkatalog ist lesbar');

    return $data;
}

$de = ml4_catalog('de');
$en = ml4_catalog('en');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Rahmenschlüssel');

foreach ($de as $key => $text) {
    ok(is_string($key) && str_starts_with($key, 'crm.'), 'Schlüssel ist sprachneutral: ' . $key);
    ok(is_string($text) && trim($text) !== '', 'Deutscher Rahmentext ist gesetzt: ' . $key);
    ok(isset($en[$key]) && is_string($en[$key]) && trim($en[$key]) !== '', 'Englischer Rahmentext ist gesetzt: ' . $key);
    ok($en[$key] !== $key && $text !== $key, 'Schlüssel erscheint nicht als Text: ' . $key);
}

foreach (MenuRegistry::moduleDescriptions() as $slug => $description) {
    ok(($de['crm.tile.' . $slug] ?? '') === $description, 'Kacheltext bleibt deutsch: ' . $slug);
}
ok(($de['crm.tile.fallback'] ?? '') === 'Öffnet diesen Bereich im CRM.', 'Kachel-Rückfall bleibt deutsch');

$nav = SettingsRegistry::navigation();
foreach ($nav as $sectionId => $section) {
    ok(($de['crm.settings.section.' . $sectionId] ?? '') === $section['label'], 'Einstellungsbereich bleibt deutsch: ' . $sectionId);
    foreach ($section['tabs'] as $tabId => $tab) {
        ok(($de['crm.settings.tab.' . $tabId] ?? '') === $tab['label'], 'Einstellungsreiter bleibt deutsch: ' . $tabId);
        ok(($de['crm.settings.lead.' . $tabId] ?? '') === $tab['lead'], 'Einstellungshinweis bleibt deutsch: ' . $tabId);
    }
}

UiLocale::reset();
UiLocale::use('de');
ok(UiLocale::menuLabel('kontakte', 'Kontakte') === 'Kontakte', 'Menü bleibt auf Deutsch Kontakte');
ok(UiLocale::menuLabel('artikel-leistungen', 'Artikel') === 'Artikel', 'Warenwirtschaft behält das Wort Artikel');
ok(UiLocale::menuLabel('artikel-leistungen', 'Leistungen') === 'Leistungen', 'Dienstleistungen behalten das Wort Leistungen');
ok(UiLocale::frameTitle('Dashboard', 'dashboard') === 'Dashboard', 'Seitentitel bleibt auf Deutsch');
ok(PasswordPolicy::hint() === UiLocale::tf('crm.password.hint', [
    'min' => (string) PasswordPolicy::MIN_LENGTH,
    'short' => PasswordPolicy::hintShort(),
], ''), 'Passworthinweis folgt dem deutschen Katalog');

UiLocale::use('en');
ok(UiLocale::menuLabel('kontakte', 'Kontakte') === 'Contacts', 'Menü Kontakte wird Contacts');
ok(UiLocale::menuLabel('artikel-leistungen', 'Artikel') === 'Items', 'Warenwirtschaft zeigt Items');
ok(UiLocale::menuLabel('buchhaltung-belege', 'Belege') === 'Documents', 'Menü Belege wird Documents');
ok(UiLocale::text('crm.action.save', 'Speichern') === 'Save', 'Rahmenbutton Speichern wird Save');
ok(UiLocale::text('crm.login.submit', 'Anmelden') === 'Sign in', 'Login-Button wird englisch');
ok(UiLocale::text('crm.profile.title', 'Mein Profil') === 'My profile', 'Profilüberschrift wird englisch');
ok(UiLocale::frameTitle('Kontakte', 'kontakte') === 'Contacts', 'Seitentitel folgt dem englischen Menü');
ok(UiLocale::frameTitle('Kontakt bearbeiten', 'kontakte') === 'Kontakt bearbeiten', 'Maskentitel ohne Katalog bleibt deutsch');
ok(UiLocale::text('crm.menu.fehlt', 'Deutscher Rückfall') === 'Deutscher Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(!str_contains(UiLocale::text('crm.menu.fehlt', ''), 'crm.menu.fehlt'), 'fehlender Schlüssel erscheint nicht');

$missingEn = $en;
unset($missingEn['crm.menu.kontakte']);
$tmp = sys_get_temp_dir() . '/dg-ml4-' . bin2hex(random_bytes(4));
mkdir($tmp . '/de', 0700, true);
mkdir($tmp . '/en', 0700, true);
file_put_contents($tmp . '/de/frame.json', json_encode($de, JSON_UNESCAPED_UNICODE));
file_put_contents($tmp . '/en/frame.json', json_encode($missingEn, JSON_UNESCAPED_UNICODE));
UiLocale::setCatalogRoot($tmp);
UiLocale::use('en');
ok(UiLocale::menuLabel('kontakte', 'Kontakte') === 'Kontakte', 'fehlende englische Menüzeile bleibt deutsch');
UiLocale::reset();

$layout = (string) file_get_contents(DG_ROOT . '/views/layout/app.php');
$login = (string) file_get_contents(DG_ROOT . '/views/login.php');
$profile = (string) file_get_contents(DG_ROOT . '/views/modules/profile.php');
$dashboard = (string) file_get_contents(DG_ROOT . '/views/dashboard.php');
$sidebar = (string) file_get_contents(DG_ROOT . '/views/partials/sidebar-section.php');
$settings = (string) file_get_contents(DG_ROOT . '/views/modules/einstellungen.php');
ok(str_contains($layout, 'crm.shell.logout'), 'Benutzermenü liest den Katalog');
ok(str_contains($layout, 'UiLocale::frameTitle'), 'Seitentitel folgt dem Rahmenkatalog');
ok(str_contains($layout, 'lang="de"'), 'Seitensprache bleibt bis zur nächsten Mini-ID deutsch');
ok(str_contains($login, 'crm.login.submit'), 'Login liest den Katalog');
ok(str_contains($profile, 'crm.profile.title'), 'Profil liest den Katalog');
ok(str_contains($dashboard, 'UiLocale::menuLabel'), 'Dashboard-Kacheln lesen den Katalog');
ok(str_contains($sidebar, 'UiLocale::menuLabel'), 'Seitenleiste liest den Katalog');
ok(str_contains($settings, 'crm.settings.tab.'), 'Einstellungsnavigation liest den Katalog');
ok(is_readable(DG_ROOT . '/bin/crm-locale-po.php'), 'Poedit-Austausch liegt bereit');
ok(is_readable(DG_ROOT . '/locales/README.md'), 'Katalogpflege ist beschrieben');

$menuSource = (string) file_get_contents(DG_ROOT . '/src/Menu/MenuRegistry.php');
ok(str_contains($menuSource, "'label' => 'Kontakte'"), 'Menüquelle bleibt deutsch für Suche und Prüfungen');

UiLocale::reset();
echo "ML4 Selftest bestanden.\n";
