<?php
declare(strict_types=1);

/** ML6 Öffentlich: Termin, Kiosk, Rekrut, Wartung und Installer lesen den Katalog. */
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
function ml6_public_catalog(string $locale): array
{
    $path = DG_ROOT . '/locales/' . $locale . '/public.json';
    $data = json_decode((string) file_get_contents($path), true);
    ok(is_array($data), $locale . ' Öffentlich-Katalog ist lesbar');

    return $data;
}

$de = ml6_public_catalog('de');
$en = ml6_public_catalog('en');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Öffentlich-Schlüssel');

foreach ($de as $key => $text) {
    ok(is_string($key) && str_starts_with($key, 'crm.public.'), 'Schlüssel ist sprachneutral: ' . $key);
    ok(is_string($text) && trim($text) !== '', 'Deutscher Öffentlich-Text ist gesetzt: ' . $key);
    ok(isset($en[$key]) && is_string($en[$key]) && trim($en[$key]) !== '', 'Englischer Öffentlich-Text ist gesetzt: ' . $key);
    ok($en[$key] !== $key && $text !== $key, 'Schlüssel erscheint nicht als Text: ' . $key);
}

UiLocale::reset();
UiLocale::use('de');
ok(PublicUiText::shown('Stempeluhr') === 'Stempeluhr', 'Stempeluhr bleibt deutsch');
ok(PublicUiText::shown('Offene Stellen') === 'Offene Stellen', 'Offene Stellen bleibt deutsch');
ok(PublicUiText::shown('Termin verbindlich buchen') === 'Termin verbindlich buchen', 'Buchungsknopf bleibt deutsch');
ok(PublicUiText::shown('Fragen? Schreiben Sie uns:') === 'Fragen? Schreiben Sie uns:', 'Wartungskontakt bleibt deutsch');
ok(PublicUiText::message('Angemeldet.') === 'Angemeldet.', 'Kiosk-Meldung bleibt deutsch');
ok(PublicUiText::message('Nur POST erlaubt.') === 'Nur POST erlaubt.', 'API-Meldung bleibt deutsch');

UiLocale::use('en');
ok(PublicUiText::shown('Stempeluhr') === 'Time clock', 'Stempeluhr wird Time clock');
ok(PublicUiText::shown('Offene Stellen') === 'Open positions', 'Offene Stellen wird englisch');
ok(PublicUiText::shown('Termin verbindlich buchen') === 'Book appointment bindingly', 'Buchungsknopf wird englisch');
ok(PublicUiText::shown('Fragen? Schreiben Sie uns:') === 'Questions? Write to us:', 'Wartungskontakt wird englisch');
ok(PublicUiText::shown('Öffentliche Kontaktdaten noch nicht gesetzt.') === 'Public contact details have not been set yet.', 'Wartungshinweis wird englisch');
ok(PublicUiText::shown('Einstempeln') === 'Clock in', 'Einstempeln wird englisch');
ok(PublicUiText::shown('Vollzeit') === 'Full time', 'Beschäftigungsart wird englisch');
ok(PublicUiText::message('Angemeldet.') === 'Signed in.', 'Kiosk-Meldung wird englisch');
ok(PublicUiText::message('Nur POST erlaubt.') === 'Only POST allowed.', 'API-Meldung wird englisch');
ok(PublicUiText::message('Unbekannte Fachmeldung bleibt.') === 'Unbekannte Fachmeldung bleibt.', 'unbekannte Meldung bleibt deutsch');
ok(PublicUiText::shown('Eigene Bezeichnung bleibt') === 'Eigene Bezeichnung bleibt', 'gespeicherter Name bleibt');
ok(PublicUiText::defaultOrStored('Custom headline', 'Die Seite befindet sich im Aufbau') === 'Custom headline', 'Instanz-Überschrift bleibt');
ok(PublicUiText::defaultOrStored('Die Seite befindet sich im Aufbau', 'Die Seite befindet sich im Aufbau') === 'The site is under construction', 'Standard-Überschrift wird englisch');
ok(PublicUiText::message('Ihre Angaben speichern wir nur für dieses Bewerbungsverfahren. Nach Absage oder Verfahrensende löschen wir sie in der Regel nach 6 Monaten (laufende Verfahren ausgenommen).') === 'We store your details only for this application process. After rejection or process end we usually delete them after 6 months (ongoing processes excepted).', 'Aufbewahrungshinweis mit Monaten wird englisch');
ok(UiLocale::text('crm.public.missing_key_xyz', 'Deutscher Rückfall') === 'Deutscher Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(!str_contains(UiLocale::text('crm.public.missing_key_xyz', ''), 'crm.public.missing_key_xyz'), 'fehlender Schlüssel erscheint nicht');

$i18n = PublicUiText::bookingJsStrings();
ok(($i18n['bookSubmit'] ?? '') === 'Book appointment bindingly', 'Buchungs-JS liest den Katalog');
ok(($i18n['noSlots'] ?? '') === 'No appointments are free on this day.', 'Slot-Hinweis im JS-Katalog');

$views = [
    'views/website-maintenance.php',
    'views/website-kiosk.php',
    'views/website-kiosk-hr.php',
    'views/website-kiosk-pin-set.php',
    'views/public/rekrut-list.php',
    'views/public/rekrut-detail.php',
    'views/public/termin.php',
    'views/public/termin-disabled.php',
    'views/public/termin-widget.php',
    'views/public/partials/termin-booking-panels.php',
    'views/website-public.php',
];
foreach ($views as $view) {
    $html = (string) file_get_contents(DG_ROOT . '/' . $view);
    ok(str_contains($html, 'PublicUiText::') || str_contains($html, 'UiLocale::htmlLang()'), $view . ' liest den Katalog oder die Seitensprache');
}

$kiosk = (string) file_get_contents(DG_ROOT . '/views/website-kiosk.php');
$rekrut = (string) file_get_contents(DG_ROOT . '/views/public/rekrut-list.php');
$termin = (string) file_get_contents(DG_ROOT . '/views/public/partials/termin-booking-panels.php');
$maintenance = (string) file_get_contents(DG_ROOT . '/views/website-maintenance.php');
$install = (string) file_get_contents(DG_ROOT . '/bin/install.php');
$gate = (string) file_get_contents(DG_ROOT . '/src/Install/InstallAuthGate.php');
$bookingJs = (string) file_get_contents(DG_ROOT . '/assets/js/public-booking.js');
$index = (string) file_get_contents(DG_ROOT . '/index.php');
$api = (string) file_get_contents(DG_ROOT . '/src/Booking/PublicBookingApi.php');

ok(str_contains($kiosk, "PublicUiText::e('Stempeluhr')"), 'Kiosk behält den deutschen Rückfall');
ok(str_contains($rekrut, "PublicUiText::e('Offene Stellen')"), 'Rekrut behält den deutschen Rückfall');
ok(str_contains($termin, "PublicUiText::e('Leistung wählen')"), 'Terminbuchung behält den deutschen Rückfall');
ok(str_contains($maintenance, 'PublicUiText::'), 'Wartung liest den Katalog');
ok(str_contains($install, 'PublicUiText::'), 'Installer liest den Katalog');
ok(str_contains($gate, 'PublicUiText::'), 'Install-Gate liest den Katalog');
ok(str_contains($bookingJs, 'config.i18n'), 'Buchungs-JS nimmt Katalogtexte entgegen');
ok(str_contains($index, "PublicUiText::shown('Stempeluhr nicht verfügbar (keine Datenbank).')"), 'Kiosk-Fehlerseite liest den Katalog');
ok(str_contains($api, 'PublicUiText::message'), 'Buchungs-API übersetzt Meldungen');
ok(str_contains($kiosk, 'UiLocale::htmlLang()'), 'Kiosk setzt html lang');
ok(str_contains($maintenance, 'UiLocale::htmlLang()'), 'Wartung setzt html lang');

UiLocale::reset();
echo "ML6 Öffentlich Selftest bestanden.\n";
