<?php
declare(strict_types=1);

/** ML6 KDV / Import: KDV-Seiten, Import-Freigabe und Support-Freigabe lesen den Katalog. */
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
function ml6_kdv_catalog(string $locale): array
{
    $path = DG_ROOT . '/locales/' . $locale . '/kdv.json';
    $data = json_decode((string) file_get_contents($path), true);
    ok(is_array($data), $locale . ' KDV-Katalog ist lesbar');

    return $data;
}

$de = ml6_kdv_catalog('de');
$en = ml6_kdv_catalog('en');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben KDV-Schlüssel');

foreach ($de as $key => $text) {
    ok(is_string($key) && str_starts_with($key, 'crm.kdv.'), 'Schlüssel ist sprachneutral: ' . $key);
    ok(is_string($text) && trim($text) !== '', 'Deutscher KDV-Text ist gesetzt: ' . $key);
    ok(isset($en[$key]) && is_string($en[$key]) && trim($en[$key]) !== '', 'Englischer KDV-Text ist gesetzt: ' . $key);
    ok($en[$key] !== $key && $text !== $key, 'Schlüssel erscheint nicht als Text: ' . $key);
}

UiLocale::reset();
UiLocale::use('de');
ok(KdvUiText::shown('SaaS-Kunden') === 'SaaS-Kunden', 'SaaS-Kunden bleibt deutsch');
ok(KdvUiText::shown('Import-Freigabe') === 'Import-Freigabe', 'Import-Freigabe bleibt deutsch');
ok(KdvUiText::shown('Support-Freigabe') === 'Support-Freigabe', 'Support-Freigabe bleibt deutsch');
ok(KdvUiText::shown('DNS ausstehend') === 'DNS ausstehend', 'Status bleibt deutsch');
ok(KdvUiText::shown('Speichern') === 'Speichern', 'Speichern bleibt der deutsche Rahmenbutton');
ok(KdvUiText::message('SaaS-Kunde angelegt.') === 'SaaS-Kunde angelegt.', 'Anlagemeldung bleibt deutsch');
ok(KdvUiText::message('3 CRM-Instanzen (Ihre Hosting-Kunden – nicht CRM-Kontakte)') === '3 CRM-Instanzen (Ihre Hosting-Kunden – nicht CRM-Kontakte)', 'Instanzenzahl bleibt deutsch');

UiLocale::use('en');
ok(KdvUiText::shown('SaaS-Kunden') === 'SaaS customers', 'SaaS-Kunden wird englisch');
ok(KdvUiText::shown('Import-Freigabe') === 'Import approval', 'Import-Freigabe wird englisch');
ok(KdvUiText::shown('Support-Freigabe') === 'Support grant', 'Support-Freigabe wird englisch');
ok(KdvUiText::shown('DNS ausstehend') === 'DNS pending', 'Status wird englisch');
ok(KdvUiText::shown('Neu') === 'New', 'Neu wird New');
ok(KdvUiText::shown('Speichern') === 'Save', 'Speichern folgt dem Katalog oder Rahmen');
ok(KdvUiText::message('SaaS-Kunde angelegt.') === $en['crm.kdv.saas_kunde_angelegt'], 'Anlagemeldung wird englisch');
ok(KdvUiText::message('3 CRM-Instanzen (Ihre Hosting-Kunden – nicht CRM-Kontakte)') === '3 CRM instances (your hosting customers — not CRM contacts)', 'Instanzenzahl wird englisch');
ok(KdvUiText::message('2 Vorschläge') === '2 suggestions', 'Vorschlagszahl wird englisch');
ok(KdvUiText::message('1 möglicher Treffer wartet auf Entscheidung.') === $en['crm.kdv.hub.soft_one'], 'Hub-Hinweis wird englisch');
ok(KdvUiText::message('Support-Freigabe gestartet (24 Std.).') === 'Support grant started (24 h).', 'Support-Startmeldung wird englisch');
ok(KdvUiText::message('Neuer Lizenzschlüssel: GS-TEST') === 'New licence key: GS-TEST', 'Lizenzschlüssel-Meldung wird englisch');
ok(
    KdvUiText::message('Als Archiv-Slot setzen (Umfirmierung Vorgänger): Slot „Archiv“, Preis 0 €, Gültig bis +12 Monate falls leer. Beziehung → Vorgänger.')
        === str_replace('{months}', '12', $en['crm.kdv.archive_slot_hint']),
    'Archiv-Hinweis wird englisch'
);
ok(KdvUiText::message('Unbekannte Fachmeldung bleibt.') === 'Unbekannte Fachmeldung bleibt.', 'unbekannte Meldung bleibt deutsch');
ok(KdvUiText::shown('Eigene Bezeichnung bleibt') === 'Eigene Bezeichnung bleibt', 'gespeicherter Name bleibt');
ok(UiLocale::text('crm.kdv.missing_key_xyz', 'Deutscher Rückfall') === 'Deutscher Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(!str_contains(UiLocale::text('crm.kdv.missing_key_xyz', ''), 'crm.kdv.missing_key_xyz'), 'fehlender Schlüssel erscheint nicht');

$views = [
    'views/modules/kdv-dashboard.php',
    'views/modules/kdv-kunden.php',
    'views/modules/kdv-kunde-form.php',
    'views/modules/kdv-provision.php',
    'views/modules/kdv-rumpf-wj.php',
    'views/modules/kdv-umfirmierung.php',
    'views/modules/kdv-support.php',
    'views/modules/import-freigabe.php',
    'views/modules/website-import-freigabe.php',
    'views/modules/support-freigabe.php',
    'views/modules/support-zuschauen.php',
];
foreach ($views as $view) {
    $html = (string) file_get_contents(DG_ROOT . '/' . $view);
    ok(str_contains($html, 'KdvUiText::'), $view . ' liest den Katalog');
}

$kunden = (string) file_get_contents(DG_ROOT . '/views/modules/kdv-kunden.php');
$dashboard = (string) file_get_contents(DG_ROOT . '/views/modules/kdv-dashboard.php');
$import = (string) file_get_contents(DG_ROOT . '/views/modules/import-freigabe.php');
$support = (string) file_get_contents(DG_ROOT . '/views/modules/support-freigabe.php');
$hub = (string) file_get_contents(DG_ROOT . '/views/dashboard.php');
$index = (string) file_get_contents(DG_ROOT . '/index.php');

ok(str_contains($kunden, "KdvUiText::e('SaaS-Kunden')"), 'Kundenliste behält den deutschen Rückfall');
ok(str_contains($dashboard, "KdvUiText::e('SaaS-Kunden (KDV)')"), 'KDV-Übersicht behält den deutschen Rückfall');
ok(str_contains($import, "KdvUiText::e('Import-Freigabe')"), 'Import-Freigabe behält den deutschen Rückfall');
ok(str_contains($support, "KdvUiText::e('Support-Freigabe')"), 'Support-Freigabe behält den deutschen Rückfall');
ok(str_contains($hub, 'KdvUiText::shown'), 'Dashboard-Importhinweis liest den Katalog');
ok(str_contains($index, "KdvUiText::shown('SaaS-Kunden')"), 'Seitentitel SaaS-Kunden liest den Katalog');
ok(str_contains($index, "KdvUiText::shown('Import-Freigabe')"), 'Seitentitel Import-Freigabe liest den Katalog');
ok(str_contains($index, "KdvUiText::message('SaaS-Kunde angelegt.')") || str_contains($index, "KdvUiText::message(\$editId ? 'SaaS-Kunde aktualisiert.' : 'SaaS-Kunde angelegt.')"), 'KDV-Meldung liest den Katalog');
ok(str_contains($index, 'KdvUiText::message'), 'KDV- und Importmeldungen laufen über den Katalogrückfall');

UiLocale::reset();
echo "ML6 KDV / Import Selftest bestanden.\n";
