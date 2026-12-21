<?php
declare(strict_types=1);

/** ML6 Einstellungen: Reiter lesen den Katalog. Deutsch bleibt der Rückfall. */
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
function ml6_settings_catalog(string $locale): array
{
    $path = DG_ROOT . '/locales/' . $locale . '/settings.json';
    $data = json_decode((string) file_get_contents($path), true);
    ok(is_array($data), $locale . ' Einstellungskatalog ist lesbar');

    return $data;
}

$de = ml6_settings_catalog('de');
$en = ml6_settings_catalog('en');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Einstellungsschlüssel');

foreach ($de as $key => $text) {
    ok(is_string($key) && str_starts_with($key, 'crm.settings.'), 'Schlüssel ist sprachneutral: ' . $key);
    ok(is_string($text) && trim($text) !== '', 'Deutscher Einstellungstext ist gesetzt: ' . $key);
    ok(isset($en[$key]) && is_string($en[$key]) && trim($en[$key]) !== '', 'Englischer Einstellungstext ist gesetzt: ' . $key);
    ok($en[$key] !== $key && $text !== $key, 'Schlüssel erscheint nicht als Text: ' . $key);
}

UiLocale::reset();
UiLocale::use('de');
ok(SettingsUiText::shown('Firmendaten') === 'Firmendaten', 'Firmendaten bleibt deutsch');
ok(SettingsUiText::shown('Datenbank') === 'Datenbank', 'Datenbank bleibt deutsch');
ok(SettingsUiText::shown('Datumsformat') === 'Datumsformat', 'Datumsformat bleibt deutsch');
ok(SettingsUiText::shown('Nummernkreise') === 'Nummernkreise', 'Nummernkreise bleibt deutsch');
ok(SettingsUiText::shown('Speichern') === 'Speichern', 'Speichern bleibt der deutsche Rahmenbutton');
ok(SettingsUiText::message('Firmendaten gespeichert.') === 'Firmendaten gespeichert.', 'Firmenmeldung bleibt deutsch');
ok(SettingsUiText::message('Datenbankverbindung gespeichert.') === 'Datenbankverbindung gespeichert.', 'Datenbankmeldung bleibt deutsch');

UiLocale::use('en');
ok(SettingsUiText::shown('Firmendaten') === 'Company details', 'Firmendaten wird englisch');
ok(SettingsUiText::shown('Datenbank') === 'Database', 'Datenbank wird Database');
ok(SettingsUiText::shown('Datumsformat') === 'Date format', 'Datumsformat wird englisch');
ok(SettingsUiText::shown('Vorschau') === 'Preview', 'Vorschau wird Preview');
ok(SettingsUiText::shown('Nummernkreise') === 'Number ranges', 'Nummernkreise wird englisch');
ok(SettingsUiText::shown('Speichern') === 'Save', 'Speichern folgt dem Katalog oder Rahmen');
ok(SettingsUiText::shown('Host') === 'Host', 'Host bleibt Host');
ok(SettingsUiText::shown('Port') === 'Port', 'Port bleibt Port');
ok(SettingsUiText::message('Firmendaten gespeichert.') === 'Company details saved.', 'Firmenmeldung wird englisch');
ok(SettingsUiText::message('Datenbankverbindung gespeichert.') === 'Database connection saved.', 'Datenbankmeldung wird englisch');
ok(SettingsUiText::message('Gespeichert. 3 Migration(en) ausgeführt.') === 'Saved. 3 migration(s) applied.', 'Migrationsmeldung wird englisch');
ok(SettingsUiText::message('Datensicherung erstellt: backup.sql') === 'Backup created: backup.sql', 'Backupmeldung wird englisch');
ok(SettingsUiText::message('Unbekannte Fachmeldung bleibt.') === 'Unbekannte Fachmeldung bleibt.', 'unbekannte Meldung bleibt deutsch');
ok(SettingsUiText::shown('Eigene Bezeichnung bleibt') === 'Eigene Bezeichnung bleibt', 'gespeicherter Name bleibt');
ok(UiLocale::text('crm.settings.missing_key_xyz', 'Deutscher Rückfall') === 'Deutscher Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(!str_contains(UiLocale::text('crm.settings.missing_key_xyz', ''), 'crm.settings.missing_key_xyz'), 'fehlender Schlüssel erscheint nicht');

$views = [
    'views/settings/tab-system.php',
    'views/settings/tab-company.php',
    'views/settings/tab-date-display.php',
    'views/settings/tab-backup.php',
    'views/settings/tab-number-ranges.php',
    'views/settings/tab-einheiten.php',
    'views/settings/tab-lager-struktur.php',
    'views/settings/tab-departments.php',
    'views/settings/tab-letterhead.php',
    'views/settings/tab-fonts.php',
    'views/settings/tab-notifications.php',
    'views/settings/tab-postboxes.php',
    'views/settings/tab-email.php',
    'views/settings/tab-payment-terms.php',
    'views/settings/tab-belegdarstellung.php',
    'views/settings/tab-chart-of-accounts.php',
    'views/settings/tab-steuerkanzlei.php',
    'views/settings/tab-placeholder.php',
    'views/settings/tab-working-hours.php',
    'views/settings/tab-time-tracking.php',
    'views/settings/tab-lohn.php',
    'views/settings/tab-order-fulfillment.php',
    'views/settings/tab-crm-appearance.php',
    'views/settings/tab-calendar-appearance.php',
    'views/settings/tab-calendar-team.php',
    'views/settings/tab-calendar-embed.php',
    'views/settings/partials/email-template-card.php',
    'views/settings/partials/number-range-history-table.php',
];
foreach ($views as $view) {
    $html = (string) file_get_contents(DG_ROOT . '/' . $view);
    ok(str_contains($html, 'SettingsUiText::'), $view . ' liest den Katalog');
}

$alreadyOther = [
    'views/settings/tab-tse.php' => 'CashRegisterUiText::',
    'views/settings/tab-registerkasse-fibu.php' => 'CashRegisterUiText::',
    'views/settings/tab-calendar-articles.php' => 'WarehouseUiText::',
];
foreach ($alreadyOther as $view => $needle) {
    $html = (string) file_get_contents(DG_ROOT . '/' . $view);
    ok(str_contains($html, $needle), $view . ' bleibt beim Modulkatalog');
}

$system = (string) file_get_contents(DG_ROOT . '/views/settings/tab-system.php');
$date = (string) file_get_contents(DG_ROOT . '/views/settings/tab-date-display.php');
$index = (string) file_get_contents(DG_ROOT . '/index.php');

ok(str_contains($system, "'Speichern'"), 'Datenbank behält den deutschen Rückfall Speichern');
ok(str_contains($date, "'Datumsformat'"), 'Datumsmaske behält den deutschen Rückfall');
ok(str_contains($index, 'SettingsUiText::message'), 'Einstellungsmeldungen laufen über den Katalogrückfall');
ok(str_contains($index, "SettingsUiText::message('Firmendaten gespeichert.')"), 'Firmendaten-Meldung liest den Katalog');
ok(str_contains($index, 'SettingsUiText::message("Gespeichert. {$count} Migration(en) ausgeführt.")'), 'Migrationsmeldung behält Interpolation');

UiLocale::reset();
echo "ML6 Einstellungen Selftest bestanden.\n";
