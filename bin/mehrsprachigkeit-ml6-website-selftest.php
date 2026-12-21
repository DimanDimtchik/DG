<?php
declare(strict_types=1);

/** ML6 Website-Verwaltung: Masken lesen den Katalog. Deutsch bleibt der Rückfall. */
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
function ml6_website_catalog(string $locale): array
{
    $path = DG_ROOT . '/locales/' . $locale . '/website.json';
    $data = json_decode((string) file_get_contents($path), true);
    ok(is_array($data), $locale . ' Websitekatalog ist lesbar');

    return $data;
}

$de = ml6_website_catalog('de');
$en = ml6_website_catalog('en');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Websiteschlüssel');

foreach ($de as $key => $text) {
    ok(is_string($key) && str_starts_with($key, 'crm.website.'), 'Schlüssel ist sprachneutral: ' . $key);
    ok(is_string($text) && trim($text) !== '', 'Deutscher Websitetext ist gesetzt: ' . $key);
    ok(isset($en[$key]) && is_string($en[$key]) && trim($en[$key]) !== '', 'Englischer Websitetext ist gesetzt: ' . $key);
    ok($en[$key] !== $key && $text !== $key, 'Schlüssel erscheint nicht als Text: ' . $key);
}

UiLocale::reset();
UiLocale::use('de');
ok(WebsiteUiText::shown('Seiten') === 'Seiten', 'Seiten bleibt deutsch');
ok(WebsiteUiText::shown('Formulare') === 'Formulare', 'Formulare bleibt deutsch');
ok(WebsiteUiText::shown('Menü') === 'Menü', 'Menü bleibt deutsch');
ok(WebsiteUiText::shown('Design') === 'Design', 'Design bleibt deutsch');
ok(WebsiteUiText::shown('Statistik') === 'Statistik', 'Statistik bleibt deutsch');
ok(WebsiteUiText::shown('Gutschein-Flyer') === 'Gutschein-Flyer', 'Gutschein-Flyer bleibt deutsch');
ok(WebsiteUiText::shown('Speichern') === 'Speichern', 'Speichern bleibt der deutsche Rahmenbutton');
ok(WebsiteUiText::message('Seite gespeichert.') === 'Seite gespeichert.', 'Seitenmeldung bleibt deutsch');
ok(WebsiteUiText::message('Menü gespeichert.') === 'Menü gespeichert.', 'Menümeldung bleibt deutsch');
ok(WebsiteUiText::shown('Entwurf') === 'Entwurf', 'Status Entwurf bleibt deutsch');

UiLocale::use('en');
ok(WebsiteUiText::shown('Seiten') === 'Pages', 'Seiten wird Pages');
ok(WebsiteUiText::shown('Formulare') === 'Forms', 'Formulare wird Forms');
ok(WebsiteUiText::shown('Menü') === 'Menu', 'Menü wird Menu');
ok(WebsiteUiText::shown('Kopf & Fuß') === 'Header & footer', 'Kopf & Fuß wird englisch');
ok(WebsiteUiText::shown('Statistik') === 'Statistics', 'Statistik wird Statistics');
ok(WebsiteUiText::shown('Gutschein-Flyer') === 'Voucher flyer', 'Gutschein-Flyer wird englisch');
ok(WebsiteUiText::shown('Wartungsmodus') === 'Maintenance mode', 'Wartungsmodus wird englisch');
ok(WebsiteUiText::shown('Speichern') === 'Save', 'Speichern folgt dem Katalog oder Rahmen');
ok(WebsiteUiText::shown('Entwurf') === 'Draft', 'Entwurf wird Draft');
ok(WebsiteUiText::shown('Veröffentlicht') === 'Published', 'Veröffentlicht wird Published');
ok(WebsiteUiText::message('Seite gespeichert.') === 'Page saved.', 'Seitenmeldung wird englisch');
ok(WebsiteUiText::message('Menü gespeichert.') === 'Menu saved.', 'Menümeldung wird englisch');
ok(WebsiteUiText::message('Website-Design gespeichert.') === 'Website design saved.', 'Designmeldung wird englisch');
ok(WebsiteUiText::message('Öffentliche Website-Seiten — 12 Einträge') === 'Public website pages — 12 entries', 'Seitenzahl wird englisch');
ok(WebsiteUiText::message('Unbekannte Fachmeldung bleibt.') === 'Unbekannte Fachmeldung bleibt.', 'unbekannte Meldung bleibt deutsch');
ok(WebsiteUiText::shown('Eigene Bezeichnung bleibt') === 'Eigene Bezeichnung bleibt', 'gespeicherter Name bleibt');
ok(UiLocale::text('crm.website.missing_key_xyz', 'Deutscher Rückfall') === 'Deutscher Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(!str_contains(UiLocale::text('crm.website.missing_key_xyz', ''), 'crm.website.missing_key_xyz'), 'fehlender Schlüssel erscheint nicht');

$views = [
    'views/modules/website-seiten.php',
    'views/modules/website-seite-form.php',
    'views/modules/website-recht-variant.php',
    'views/modules/website-formulare.php',
    'views/modules/website-formular-form.php',
    'views/modules/website-formular-inbox.php',
    'views/modules/website-menu.php',
    'views/modules/website-chrome.php',
    'views/modules/website-design.php',
    'views/modules/website-statistik.php',
    'views/modules/website-gutschein-flyer.php',
    'views/partials/website-menu-icon-field.php',
    'views/partials/website-menu-submenu-icon-style.php',
];
foreach ($views as $view) {
    $html = (string) file_get_contents(DG_ROOT . '/' . $view);
    ok(str_contains($html, 'WebsiteUiText::'), $view . ' liest den Katalog');
}

$seiten = (string) file_get_contents(DG_ROOT . '/views/modules/website-seiten.php');
$formulare = (string) file_get_contents(DG_ROOT . '/views/modules/website-formulare.php');
$menu = (string) file_get_contents(DG_ROOT . '/views/modules/website-menu.php');
$index = (string) file_get_contents(DG_ROOT . '/index.php');

ok(str_contains($seiten, "'Seiten'"), 'Seiten behält den deutschen Rückfall');
ok(str_contains($formulare, "'Formulare'") || str_contains($formulare, 'Formulare'), 'Formulare behält den deutschen Rückfall');
ok(str_contains($menu, "'Menü'") || str_contains($menu, 'Menü'), 'Menü behält den deutschen Rückfall');
ok(str_contains($index, 'WebsiteUiText::message'), 'Websitemeldungen laufen über den Katalogrückfall');
ok(str_contains($index, "WebsiteUiText::shown('Seiten')"), 'Seiten-Titel liest den Katalog');
ok(str_contains($index, "WebsiteUiText::shown('Formulare')"), 'Formulare-Titel liest den Katalog');
ok(str_contains($index, "WebsiteUiText::shown('Menü')"), 'Menü-Titel liest den Katalog');
ok(str_contains($index, "WebsiteUiText::shown('Design')"), 'Design-Titel liest den Katalog');
ok(str_contains($index, "WebsiteUiText::shown('Gutschein-Flyer')"), 'Gutschein-Flyer-Titel liest den Katalog');

$public = DG_ROOT . '/views/website-public.php';
ok(is_readable($public), 'öffentliche Website-View liegt vor');
$publicSrc = (string) file_get_contents($public);
ok(!str_contains($publicSrc, 'WebsiteUiText::'), 'öffentliche Website bleibt deutsch');

$maint = DG_ROOT . '/views/website-maintenance.php';
ok(is_readable($maint), 'Wartungsseite liegt vor');
$maintSrc = (string) file_get_contents($maint);
ok(!str_contains($maintSrc, 'WebsiteUiText::'), 'Wartungsseite bleibt deutsch');

UiLocale::reset();
echo "ML6 Website Selftest bestanden.\n";
