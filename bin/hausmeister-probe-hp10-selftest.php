<?php
declare(strict_types=1);

/**
 * HP10 — IMAP-Mail ohne Archiv wird nachgezogen, damit Anhang und Kundendaten lesbar sind.
 *
 * Usage: php bin/hausmeister-probe-hp10-selftest.php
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

$root = dirname(__DIR__);
$index = (string) file_get_contents($root . '/index.php');
$link = (string) file_get_contents($root . '/src/Mail/PostMailLinkService.php');
$storage = (string) file_get_contents($root . '/src/Contact/ContactMailFileStorage.php');
$archive = (string) file_get_contents($root . '/src/Mail/MailInboundArchive.php');

ok(str_contains($archive, 'fetchRawMessage'), 'Archivdienst holt die Rohmail aus dem Postfach');
ok(str_contains($archive, 'saveInbound'), 'Archivdienst legt die Rohkopie ab');
ok(str_contains($archive, 'markArchived'), 'Archivdienst merkt den Pfad an der Nachricht');
ok(substr_count($index, 'MailInboundArchive::ensure') >= 3, 'Ansicht, Anhang und .eml ziehen das Archiv nach');
ok(str_contains($link, 'MailInboundArchive::ensure'), 'Kundenanlage liest die nachgezogene Mail');
ok(str_contains($storage, 'MailInboundArchive::ensure'), 'Anhangskopie liest die nachgezogene Mail');

$plain = MailInboundArchive::ensure([
    'id' => 0,
    'storage_path' => '',
    'message_id' => '',
]);
ok(($plain['storage_path'] ?? '') === '', 'Nachricht ohne Kennung bleibt ohne Archiv');

if (!Database::isConfigured()) {
    fwrite(STDERR, "FEHLER: Datenbank fehlt, Nachziehen lässt sich nicht prüfen\n");
    exit(1);
}

MigrationRunner::runPending();

$admin = new User(1, 'admin', 'Admin', 'admin@example.test', ['administrator'], true);
$pdo = Database::pdo();
$token = bin2hex(random_bytes(8));
$partyEmail = 'hp10-' . $token . '@example.test';

$pdo->prepare(
    'INSERT INTO dg_mailboxes
     (type, name, email_address, inbound_webhook_token, is_active)
     VALUES (\'shared\', \'Selftest HP10\', :email, :token, 1)'
)->execute([
    'email' => 'selftest-hp10-' . $token . '@example.test',
    'token' => $token,
]);
$mailboxId = (int) $pdo->lastInsertId();

$pdo->prepare(
    'INSERT INTO dg_mail_log
     (direction, mailbox_id, imap_folder, status, from_address, from_name, to_addresses, subject, body_preview, message_id, is_read)
     VALUES (\'in\', :mailbox_id, \'INBOX\', \'received\', \'buero@example.test\', \'Büro\', \'[]\', :subject, \'\', :message_id, 1)'
)->execute([
    'mailbox_id' => $mailboxId,
    'subject' => 'HP10 ohne Postfachzugang',
    'message_id' => 'imap:' . $mailboxId . ':INBOX:1',
]);
$openId = (int) $pdo->lastInsertId();
$open = MailLogRepository::findById($openId);
ok(is_array($open), 'IMAP-Zeile ohne Archiv ist angelegt');
$stillOpen = is_array($open) ? MailInboundArchive::ensure($open) : [];
ok(trim((string) ($stillOpen['storage_path'] ?? '')) === '', 'Ohne Postfachzugang bleibt das Archiv leer');

$html = '<table>'
    . '<tr><th>Name</th><td>Alex Beispiel</td></tr>'
    . '<tr><th>E-Mail</th><td>' . htmlspecialchars($partyEmail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</td></tr>'
    . '<tr><th>Telefon</th><td>030 1234567</td></tr>'
    . '<tr><th>Anschrift</th><td>Gartenweg 4, 12345 Musterstadt</td></tr>'
    . '<tr><th>Nachricht</th><td>Bitte den Baum prüfen.</td></tr>'
    . '</table>';
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
ok(is_string($png) && str_starts_with($png, "\x89PNG"), 'Testbild ist ein PNG');
$boundary = 'hp10_' . $token;
$mime = "From: Buero <buero@example.test>\r\n"
    . "Reply-To: " . $partyEmail . "\r\n"
    . "To: postfach@example.test\r\n"
    . "Subject: Formular\r\n"
    . "MIME-Version: 1.0\r\n"
    . "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n"
    . "\r\n"
    . "--{$boundary}\r\n"
    . "Content-Type: text/html; charset=UTF-8\r\n"
    . "\r\n"
    . $html . "\r\n"
    . "--{$boundary}\r\n"
    . "Content-Type: image/png; name=\"baum.png\"\r\n"
    . "Content-Disposition: attachment; filename=\"baum.png\"\r\n"
    . "Content-Transfer-Encoding: base64\r\n"
    . "\r\n"
    . chunk_split(base64_encode((string) $png))
    . "--{$boundary}--\r\n";

$pdo->prepare(
    'INSERT INTO dg_mail_log
     (direction, mailbox_id, status, from_address, from_name, to_addresses, subject, body_preview, is_read)
     VALUES (\'in\', :mailbox_id, \'received\', \'buero@example.test\', \'Büro\', \'[]\', :subject, \'\', 1)'
)->execute([
    'mailbox_id' => $mailboxId,
    'subject' => 'HP10 mit Archiv',
]);
$mailId = (int) $pdo->lastInsertId();
$saved = MailArchiveStorage::saveInbound($mailId, $mime);
MailLogRepository::markArchived($mailId, (string) $saved['path'], (int) $saved['size'], 'hp10-' . $mailId . '@example.test');

$created = PostMailLinkService::createAndLinkContact($admin, $mailId, [
    'name' => '',
    'email' => '',
]);
$contactId = (int) $created['contact_id'];
$contact = ContactRepository::findById($contactId);
ok($contact instanceof Contact, 'Kunde aus der archivierten Mail ist angelegt');
ok($contact !== null && $contact->phone1 !== '', 'Telefon kommt aus der Mail');
ok($contact !== null && $contact->address1Street === 'Gartenweg 4', 'Anschrift kommt aus der Mail');
ok($contact !== null && $contact->contactNote === 'Bitte den Baum prüfen.', 'Nachricht kommt aus der Mail');
$files = ContactMailFileStorage::listForContact($contactId);
ok(count($files) === 1 && ($files[0]['original_name'] ?? '') === 'baum.png', 'Bild liegt am Kunden');

$archivePath = MailArchiveStorage::absolutePath((string) $saved['path']);
$parsed = MailMimeReader::parseFile($archivePath);
ok(($parsed['attachments'][0]['content'] ?? '') === $png, 'Originalbild bleibt an der Mail');

$pdo->prepare('DELETE FROM dg_contact_mail_files WHERE contact_id = :id')->execute(['id' => $contactId]);
$dir = ContactMailFileStorage::baseDir() . '/' . $contactId;
if (is_dir($dir)) {
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        @unlink($dir . '/' . $item);
    }
    @rmdir($dir);
}
@unlink($archivePath);
$pdo->prepare('DELETE FROM dg_mail_log WHERE mailbox_id = :id')->execute(['id' => $mailboxId]);
$pdo->prepare('DELETE FROM dg_mailboxes WHERE id = :id')->execute(['id' => $mailboxId]);
$pdo->prepare('DELETE FROM dg_contacts WHERE id = :id')->execute(['id' => $contactId]);

echo "hausmeister-probe-hp10-selftest: OK\n";
exit(0);
