<?php
declare(strict_types=1);

/** ML6 Kommunikation: Masken lesen den Katalog. Deutsch bleibt der Rückfall. */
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
function ml6_communication_catalog(string $locale): array
{
    $path = DG_ROOT . '/locales/' . $locale . '/communication.json';
    $data = json_decode((string) file_get_contents($path), true);
    ok(is_array($data), $locale . ' Kommunikationskatalog ist lesbar');

    return $data;
}

$de = ml6_communication_catalog('de');
$en = ml6_communication_catalog('en');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Kommunikationsschlüssel');

foreach ($de as $key => $text) {
    ok(is_string($key) && str_starts_with($key, 'crm.communication.'), 'Schlüssel ist sprachneutral: ' . $key);
    ok(is_string($text) && trim($text) !== '', 'Deutscher Kommunikationstext ist gesetzt: ' . $key);
    ok(isset($en[$key]) && is_string($en[$key]) && trim($en[$key]) !== '', 'Englischer Kommunikationstext ist gesetzt: ' . $key);
    ok($en[$key] !== $key && $text !== $key, 'Schlüssel erscheint nicht als Text: ' . $key);
}

UiLocale::reset();
UiLocale::use('de');
ok(CommunicationUiText::shown('Telefon') === 'Telefon', 'Telefon bleibt deutsch');
ok(CommunicationUiText::shown('Dokumentenverfasser') === 'Dokumentenverfasser', 'Dokumentenverfasser bleibt deutsch');
ok(CommunicationUiText::shown('E-Mail-Postfächer') === 'E-Mail-Postfächer', 'Postfächer bleiben deutsch');
ok(CommunicationUiText::shown('Social-Video') === 'Social-Video', 'Social-Video bleibt deutsch');
ok(CommunicationUiText::shown('Posteingang') === 'Posteingang', 'Posteingang bleibt deutsch');
ok(CommunicationUiText::shown('Speichern') === 'Speichern', 'Speichern bleibt der deutsche Rahmenbutton');
ok(CommunicationUiText::message('CTI-Einstellungen gespeichert.') === 'CTI-Einstellungen gespeichert.', 'CTI-Meldung bleibt deutsch');
ok(CommunicationUiText::message('Video hochgeladen.') === 'Video hochgeladen.', 'Video-Meldung bleibt deutsch');

UiLocale::use('en');
ok(CommunicationUiText::shown('Telefon') === 'Phone', 'Telefon wird Phone');
ok(CommunicationUiText::shown('Dokumentenverfasser') === 'Document writer', 'Dokumentenverfasser wird englisch');
ok(CommunicationUiText::shown('E-Mail-Postfächer') === 'Email mailboxes', 'Postfächer werden englisch');
ok(CommunicationUiText::shown('Social-Video') === 'Social video', 'Social-Video wird englisch');
ok(CommunicationUiText::shown('Posteingang') === 'Inbox', 'Posteingang wird Inbox');
ok(CommunicationUiText::shown('Gesendet') === 'Sent', 'Gesendet wird Sent');
ok(CommunicationUiText::shown('Papierkorb') === 'Trash', 'Papierkorb wird Trash');
ok(CommunicationUiText::shown('Speichern') === 'Save', 'Speichern folgt dem Katalog oder Rahmen');
ok(CommunicationUiText::shown('Anrufen') === 'Call', 'Anrufen wird Call');
ok(CommunicationUiText::message('CTI-Einstellungen gespeichert.') === 'CTI settings saved.', 'CTI-Meldung wird englisch');
ok(CommunicationUiText::message('Video hochgeladen.') === 'Video uploaded.', 'Video-Meldung wird englisch');
ok(CommunicationUiText::message('Dokument finalisiert (Version gesichert).') === 'Document finalized (version saved).', 'Dokumentmeldung wird englisch');
ok(CommunicationUiText::message('Postfach gelöscht: test@example.com.') === 'Mailbox deleted: test@example.com.', 'Postfach-Löschung mit Adresse wird englisch');
ok(CommunicationUiText::message('Unbekannte Fachmeldung bleibt.') === 'Unbekannte Fachmeldung bleibt.', 'unbekannte Meldung bleibt deutsch');
ok(CommunicationUiText::shown('Eigene Bezeichnung bleibt') === 'Eigene Bezeichnung bleibt', 'gespeicherter Name bleibt');
ok(UiLocale::text('crm.communication.missing_key_xyz', 'Deutscher Rückfall') === 'Deutscher Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(!str_contains(UiLocale::text('crm.communication.missing_key_xyz', ''), 'crm.communication.missing_key_xyz'), 'fehlender Schlüssel erscheint nicht');

$views = [
    'views/modules/post.php',
    'views/modules/telefon.php',
    'views/modules/dokumentenverfasser.php',
    'views/modules/dokumentenverfasser-form.php',
    'views/modules/videos.php',
    'views/modules/videos-form.php',
];
foreach ($views as $view) {
    $html = (string) file_get_contents(DG_ROOT . '/' . $view);
    ok(str_contains($html, 'CommunicationUiText::'), $view . ' liest den Katalog');
}

$post = (string) file_get_contents(DG_ROOT . '/views/modules/post.php');
$telefon = (string) file_get_contents(DG_ROOT . '/views/modules/telefon.php');
$writer = (string) file_get_contents(DG_ROOT . '/views/modules/dokumentenverfasser.php');
$videos = (string) file_get_contents(DG_ROOT . '/views/modules/videos.php');
$index = (string) file_get_contents(DG_ROOT . '/index.php');
$labels = (string) file_get_contents(DG_ROOT . '/src/Mail/MailFolderLabels.php');

ok(str_contains($telefon, "'Telefon'"), 'Telefon behält den deutschen Rückfall');
ok(str_contains($writer, "'Dokumentenverfasser'"), 'Dokumentenverfasser behält den deutschen Rückfall');
ok(str_contains($videos, 'Social-Video') || str_contains($videos, "'Social-Video'"), 'Videos behält den deutschen Rückfall');
ok(str_contains($post, 'CommunicationUiText::'), 'Post liest den Katalog');
ok(str_contains($index, 'CommunicationUiText::message'), 'Kommunikationsmeldungen laufen über den Katalogrückfall');
ok(str_contains($index, "CommunicationUiText::shown('Telefon')"), 'Telefon-Titel liest den Katalog');
ok(str_contains($index, "CommunicationUiText::shown('Dokumentenverfasser')"), 'Dokumentenverfasser-Titel liest den Katalog');
ok(str_contains($index, "CommunicationUiText::shown('E-Mail-Postfächer')"), 'Post-Titel liest den Katalog');
ok(str_contains($index, "CommunicationUiText::shown('Social-Video')"), 'Social-Video-Titel liest den Katalog');
ok(str_contains($labels, 'CommunicationUiText::shown'), 'IMAP-Ordnerlabels lesen den Katalog');

UiLocale::reset();
echo "ML6 Kommunikation Selftest bestanden.\n";
