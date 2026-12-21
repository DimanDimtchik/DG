<?php
declare(strict_types=1);

/** ML6 Kontakte: Masken lesen den Katalog. Deutsch bleibt der Rückfall. */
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
function ml6_catalog(string $locale): array
{
    $path = DG_ROOT . '/locales/' . $locale . '/contacts.json';
    $data = json_decode((string) file_get_contents($path), true);
    ok(is_array($data), $locale . ' Kontaktkatalog ist lesbar');

    return $data;
}

$de = ml6_catalog('de');
$en = ml6_catalog('en');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Kontaktschlüssel');

foreach ($de as $key => $text) {
    ok(is_string($key) && str_starts_with($key, 'crm.contacts.'), 'Schlüssel ist sprachneutral: ' . $key);
    ok(is_string($text) && trim($text) !== '', 'Deutscher Kontakttext ist gesetzt: ' . $key);
    ok(isset($en[$key]) && is_string($en[$key]) && trim($en[$key]) !== '', 'Englischer Kontakttext ist gesetzt: ' . $key);
    ok($en[$key] !== $key && $text !== $key, 'Schlüssel erscheint nicht als Text: ' . $key);
}

UiLocale::reset();
UiLocale::use('de');
ok(UiLocale::text('crm.contacts.new', 'Neuer Kontakt') === 'Neuer Kontakt', 'Neuer Kontakt bleibt deutsch');
ok(UiLocale::text('crm.contacts.edit', 'Kontakt bearbeiten') === 'Kontakt bearbeiten', 'Kontakt bearbeiten bleibt deutsch');
ok(ContactUiText::message('Kontakt nicht gefunden.') === 'Kontakt nicht gefunden.', 'Kontaktmeldung bleibt deutsch');
ok(EmployeeData::fields()['birth_date']['label'] === 'Geburtsdatum', 'Mitarbeiterfeld bleibt intern deutsch');

UiLocale::use('en');
ok(UiLocale::text('crm.contacts.new', 'Neuer Kontakt') === 'New contact', 'Neuer Kontakt wird englisch');
ok(UiLocale::text('crm.contacts.edit', 'Kontakt bearbeiten') === 'Edit contact', 'Kontakt bearbeiten wird englisch');
ok(UiLocale::text('crm.action.save', 'Speichern') === 'Save', 'Speichern bleibt der Rahmenbutton');
ok(ContactUiText::message('Kontakt nicht gefunden.') === 'Contact not found.', 'Kontaktmeldung wird englisch');
ok(ContactUiText::message('Import: 2 neu, 1 aktualisiert.') === 'Import: 2 new, 1 updated.', 'Importzusammenfassung wird englisch');
ok(ContactUiText::message('Unbekannte Fachmeldung bleibt.') === 'Unbekannte Fachmeldung bleibt.', 'unbekannte Meldung bleibt deutsch');
ok(UiLocale::text('crm.contacts.fehlt', 'Deutscher Rückfall') === 'Deutscher Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(!str_contains(UiLocale::text('crm.contacts.fehlt', ''), 'crm.contacts.fehlt'), 'fehlender Schlüssel erscheint nicht');
ok(UiLocale::frameTitle('Kontakt bearbeiten', 'kontakte') === 'Kontakt bearbeiten', 'Rahmentitel ohne Katalog bleibt deutsch');
ok(UiLocale::frameTitle('Kontakte', 'kontakte') === 'Contacts', 'Listenitel folgt dem englischen Menü');

$views = [
    'views/modules/kontakte.php',
    'views/modules/kontakte-form.php',
    'views/modules/kontakte-detail.php',
    'views/partials/contact-akte.php',
    'views/partials/contact-signature-history.php',
    'views/partials/bank-account-card.php',
    'views/partials/employee-data-form.php',
    'views/partials/staff-access-invite.php',
];
foreach ($views as $view) {
    $html = (string) file_get_contents(DG_ROOT . '/' . $view);
    ok(str_contains($html, 'UiLocale::'), $view . ' liest den Katalog');
}

$form = (string) file_get_contents(DG_ROOT . '/views/modules/kontakte-form.php');
$detail = (string) file_get_contents(DG_ROOT . '/views/modules/kontakte-detail.php');
$bank = (string) file_get_contents(DG_ROOT . '/views/partials/bank-account-card.php');
$signature = (string) file_get_contents(DG_ROOT . '/views/partials/contact-signature-history.php');
$index = (string) file_get_contents(DG_ROOT . '/index.php');
ok(str_contains($form, "'Herr', 'Frau'"), 'Anredewerte bleiben Herr und Frau');
ok(str_contains($detail, 'View::keep($contact->taxNumber'), 'Steuernummer am Kontakt bleibt unübersetzt');
ok(str_contains($bank, 'translate="no"'), 'IBAN-Feld bleibt unübersetzt');
ok(str_contains($signature, 'Zweck:') && str_contains($signature, 'Briefe und E-Mails'), 'Unterschrift behält den deutschen Rückfall');
ok(str_contains($signature, 'Schriftform') && (str_contains($signature, 'QES') || str_contains($signature, 'qualifizierte')), 'Unterschrift behält den QES-Hinweis');
ok(str_contains($index, "UiLocale::text('crm.contacts.edit'"), 'Maskentitel Kontakt bearbeiten liest den Katalog');
ok(str_contains($index, 'ContactUiText::message'), 'Kontaktmeldungen laufen über den Katalogrückfall');

UiLocale::reset();
echo "ML6 Selftest bestanden.\n";
