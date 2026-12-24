<?php
declare(strict_types=1);

/**
 * HP3 — Anhänge der Mail als Kopie an den Kunden. Original bleibt an der Mail.
 *
 * Usage: php bin/hausmeister-probe-hp3-selftest.php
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

function hp3_form_html(string $email): string
{
    $rows = [
        'Name' => 'Alex Beispiel',
        'E-Mail' => $email,
        'Telefon' => '030 1234567',
        'Anschrift' => 'Gartenweg 4, 12345 Musterstadt',
        'Nachricht' => 'Bitte den Baum prüfen.',
    ];
    $html = '<p>Neue Einsendung für <strong>Kontakt</strong>.</p><table>';
    foreach ($rows as $label => $value) {
        $html .= '<tr><th>' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</th><td>' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</td></tr>';
    }
    $html .= '</table>';

    return $html;
}

function hp3_png(): string
{
    $raw = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        true
    );

    return is_string($raw) ? $raw : '';
}

function hp3_mime(string $email, string $png, string $pdf): string
{
    $boundary = 'hp3_' . bin2hex(random_bytes(4));
    $html = hp3_form_html($email);

    return "From: Buero <buero@example.test>\r\n"
        . "Reply-To: " . $email . "\r\n"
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
        . chunk_split(base64_encode($png))
        . "--{$boundary}\r\n"
        . "Content-Type: application/pdf; name=\"rechnung.pdf\"\r\n"
        . "Content-Disposition: attachment; filename=\"rechnung.pdf\"\r\n"
        . "Content-Transfer-Encoding: base64\r\n"
        . "\r\n"
        . chunk_split(base64_encode($pdf))
        . "--{$boundary}--\r\n";
}

$root = dirname(__DIR__);
$plan = (string) file_get_contents($root . '/docs/HAUSMEISTER-PROBE-REST-PLAN.md');
$todos = (string) file_get_contents($root . '/docs/TODOS.md');
$akteService = (string) file_get_contents($root . '/src/Contact/ContactAkteService.php');
$index = (string) file_get_contents($root . '/index.php');
$storage = (string) file_get_contents($root . '/src/Contact/ContactMailFileStorage.php');

ok(preg_match('/\|\s*HP2\s*\|\s*\[x\]/u', $plan) === 1, 'Plan lässt HP2 abgehakt');
ok(preg_match('/\|\s*HP3\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt HP3 ab');
ok(str_contains($todos, '**HP3 ✅**'), 'TODOS nennt HP3 als erledigt');
ok(str_contains($todos, 'HP4'), 'TODOS zeigt als Nächstes HP4');
ok(is_file($root . '/database/migrations/198_contact_mail_files.sql'), 'Migration 198 liegt bereit');
ok(str_contains($akteService, 'ContactMailFileStorage::listForContact'), 'Kontakt-Akte liest die Kopie');
ok(str_contains($index, 'mail_file'), 'Download der Kundenkopie ist angebunden');
ok(str_contains($storage, 'canViewContact'), 'Download prüft das Kontaktrecht');

if (!Database::isConfigured()) {
    fwrite(STDERR, "FEHLER: Datenbank fehlt, Kopie lässt sich nicht prüfen\n");
    exit(1);
}

MigrationRunner::runPending();
ok(ContactMailFileStorage::tableReady(), 'Ablage der Kundenkopie ist angelegt');

$admin = new User(1, 'admin', 'Admin', 'admin@example.test', ['administrator'], true);
$denied = new User(0, 'kunde', 'Kunde', 'kunde@example.test', ['dg_kunde'], false);
$pdo = Database::pdo();
$token = bin2hex(random_bytes(8));
$partyEmail = 'hp3-' . $token . '@example.test';
$png = hp3_png();
$pdf = "%PDF-1.1\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
ok($png !== '' && str_starts_with($png, "\x89PNG"), 'Testbild ist ein PNG');

$pdo->prepare(
    'INSERT INTO dg_mailboxes
     (type, name, email_address, inbound_webhook_token, is_active)
     VALUES (\'shared\', \'Selftest HP3\', :email, :token, 1)'
)->execute([
    'email' => 'selftest-hp3-' . $token . '@example.test',
    'token' => $token,
]);
$mailboxId = (int) $pdo->lastInsertId();

$pdo->prepare(
    'INSERT INTO dg_mail_log
     (direction, mailbox_id, status, from_address, from_name, to_addresses, subject, body_preview, is_read)
     VALUES (\'in\', :mailbox_id, \'received\', \'buero@example.test\', \'Büro\', \'[]\', :subject, \'\', 1)'
)->execute([
    'mailbox_id' => $mailboxId,
    'subject' => 'HP3 Mail mit Anhang',
]);
$mailId = (int) $pdo->lastInsertId();
$mime = hp3_mime($partyEmail, $png, $pdf);
$saved = MailArchiveStorage::saveInbound($mailId, $mime);
MailLogRepository::markArchived($mailId, (string) $saved['path'], (int) $saved['size'], 'hp3-' . $mailId . '@example.test');

$archiveBefore = MailMimeReader::parseFile(MailArchiveStorage::absolutePath((string) $saved['path']));
ok(count($archiveBefore['attachments'] ?? []) === 2, 'Mail trägt Bild und PDF');

$created = PostMailLinkService::createAndLinkContact($admin, $mailId, [
    'name' => '',
    'email' => '',
]);
$contactId = (int) $created['contact_id'];
ok($contactId > 0, 'Kunde ist angelegt');

$files = ContactMailFileStorage::listForContact($contactId);
ok(count($files) === 2, 'Anhang liegt am Kunden');
$names = array_map(static fn (array $row): string => (string) ($row['original_name'] ?? ''), $files);
ok(in_array('baum.png', $names, true) && in_array('rechnung.pdf', $names, true), 'Bild und PDF liegen als Kopie am Kunden');

$pngRow = null;
foreach ($files as $row) {
    if (($row['original_name'] ?? '') === 'baum.png') {
        $pngRow = $row;
    }
}
ok(is_array($pngRow), 'Bildkopie ist lesbar');
$pngPath = is_array($pngRow) ? ContactMailFileStorage::absolutePath($pngRow) : null;
ok(is_string($pngPath) && hash_file('sha256', $pngPath) === hash('sha256', $png), 'Kopie trägt denselben Bildinhalt');

$archiveAfter = MailMimeReader::parseFile(MailArchiveStorage::absolutePath((string) $saved['path']));
ok(count($archiveAfter['attachments'] ?? []) === 2, 'Original bleibt an der Mail');
ok(($archiveAfter['attachments'][0]['content'] ?? '') === $png, 'Originalbild an der Mail bleibt unverändert');

$again = ContactMailFileStorage::copyFromMail($admin, $contactId, $mailId);
$filesAgain = ContactMailFileStorage::listForContact($contactId);
ok($again === 0 && count($filesAgain) === 2, 'Zweiter Klick verdoppelt die Datei nicht');

$secondClick = false;
try {
    PostMailLinkService::createAndLinkContact($admin, $mailId, [
        'name' => 'Alex Beispiel',
        'email' => $partyEmail,
    ]);
} catch (InvalidArgumentException $e) {
    $secondClick = str_contains($e->getMessage(), 'bereits');
}
ok($secondClick && count(ContactMailFileStorage::listForContact($contactId)) === 2, 'Erneutes Anlegen verdoppelt die Datei nicht');

$contact = ContactRepository::findById($contactId);
ok($contact instanceof Contact, 'Kunde bleibt lesbar');
$akteData = $contact instanceof Contact ? ContactAkteService::build($admin, $contact) : ['documents' => []];
$akteTitles = array_map(static fn (array $doc): string => (string) ($doc['title'] ?? ''), $akteData['documents']);
ok(in_array('baum.png', $akteTitles, true) && in_array('rechnung.pdf', $akteTitles, true), 'Kontakt-Akte zeigt die Kopie');

$foreignId = ContactRepository::save([
    'login' => 'hp3-fremd-' . $token,
    'display_name' => 'Fremder Kontakt',
    'email' => 'fremd-' . $token . '@example.test',
    'contact_role' => 'dg_kunde',
    'address1_country' => 'DE',
]);
$fileId = (int) ($pngRow['id'] ?? 0);
ok(ContactMailFileStorage::canDownload($admin, $contactId, $fileId), 'Download am eigenen Kunden ist erlaubt');
ok(!ContactMailFileStorage::canDownload($admin, $foreignId, $fileId), 'Fremder Kontakt sieht die Datei nicht');
ok(ContactMailFileStorage::listForContact($foreignId) === [], 'Fremder Kontakt hat die Kopie nicht');

$employeeId = ContactRepository::save([
    'login' => 'hp3-intern-' . $token,
    'display_name' => 'Interner Kontakt',
    'email' => 'intern-' . $token . '@example.test',
    'contact_role' => 'dg_eigenmitarbeiter',
    'address1_country' => 'DE',
]);
ContactMailFileStorage::copyFromMail($admin, $employeeId, $mailId);
$employeeFiles = ContactMailFileStorage::listForContact($employeeId);
$employeeFileId = (int) ($employeeFiles[0]['id'] ?? 0);
$employee = ContactRepository::findById($employeeId);
ok($employee instanceof Contact && !ContactAccessResolver::canViewContact($denied, $employee), 'Ohne Kontaktrecht bleibt der interne Kontakt verborgen');
ok($employeeFileId > 0 && !ContactMailFileStorage::canDownload($denied, $employeeId, $employeeFileId), 'Ohne Kontaktrecht kein Download');

$pdo->prepare('DELETE FROM dg_contact_mail_files WHERE contact_id IN (:a, :b, :c)')->execute([
    'a' => $contactId,
    'b' => $foreignId,
    'c' => $employeeId,
]);
foreach ([$contactId, $foreignId, $employeeId] as $cleanupId) {
    $dir = ContactMailFileStorage::baseDir() . '/' . $cleanupId;
    if (is_dir($dir)) {
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            @unlink($dir . '/' . $item);
        }
        @rmdir($dir);
    }
}
$pdo->prepare('DELETE FROM dg_mail_log WHERE mailbox_id = :id')->execute(['id' => $mailboxId]);
$pdo->prepare('DELETE FROM dg_mailboxes WHERE id = :id')->execute(['id' => $mailboxId]);
$pdo->prepare('DELETE FROM dg_contacts WHERE id IN (:a, :b, :c)')->execute([
    'a' => $contactId,
    'b' => $foreignId,
    'c' => $employeeId,
]);

echo "hausmeister-probe-hp3-selftest: OK\n";
exit(0);
