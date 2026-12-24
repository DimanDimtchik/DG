<?php
declare(strict_types=1);

/**
 * HP2 — Taste Kunde anlegen, Daten aus der Mail. Noch keine Anhänge.
 *
 * Usage: php bin/hausmeister-probe-hp2-selftest.php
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

function hp2_form_html(string $email): string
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

$root = dirname(__DIR__);
$plan = (string) file_get_contents($root . '/docs/HAUSMEISTER-PROBE-REST-PLAN.md');
$todos = (string) file_get_contents($root . '/docs/TODOS.md');
$view = (string) file_get_contents($root . '/views/modules/post.php');
$index = (string) file_get_contents($root . '/index.php');
$service = (string) file_get_contents($root . '/src/Mail/PostMailLinkService.php');

ok(preg_match('/\|\s*HP1\s*\|\s*\[x\]/u', $plan) === 1, 'Plan lässt HP1 abgehakt');
ok(preg_match('/\|\s*HP2\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt HP2 ab');
ok(str_contains($todos, '**HP2 ✅**'), 'TODOS nennt HP2 als erledigt');
ok(str_contains($todos, 'HP3'), 'TODOS zeigt als Nächstes HP3');
ok(str_contains($view, 'Kunde anlegen'), 'Ansicht zeigt die Taste Kunde anlegen');
ok(str_contains($view, 'name="new_contact_name"') && str_contains($view, 'name="new_contact_email"'), 'Name und E-Mail bleiben als Vorschau');
ok(str_contains($view, 'dg-form-actions'), 'Taste steht in dg-form-actions');
ok(str_contains($view, 'postCanCreateContact'), 'Taste hängt am Kontaktrecht');
ok(!str_contains($view, 'postCanCreateContact && !($suggestedContact instanceof Contact)'), 'Taste bleibt sichtbar, solange kein Kunde verknüpft ist');
ok(str_contains($index, "isset(\$_POST['post_create_contact'])"), 'POST Kunde anlegen bleibt');
ok(!str_contains($service, 'Anhänge an den Kunden'), 'HP2 kopiert noch keine Anhänge');

$draft = PostMailLinkService::customerDraftFromMessage([
    'direction' => 'in',
    'from_address' => 'buero@example.test',
    'from_name' => 'Büro',
    'body_html' => hp2_form_html('alex@example.test'),
    'body_text' => '',
]);
ok($draft['name'] === 'Alex Beispiel', 'Mail liefert den Namen');
ok($draft['email'] === 'alex@example.test', 'Mail liefert die Kunden-E-Mail');
ok($draft['phone'] === '030 1234567', 'Mail liefert das Telefon');
ok($draft['street'] === 'Gartenweg 4' && $draft['postal'] === '12345' && $draft['city'] === 'Musterstadt', 'Mail liefert die Anschrift');
ok($draft['message'] === 'Bitte den Baum prüfen.', 'Mail liefert die Nachricht');

$plain = PostMailLinkService::customerDraftFromMessage([
    'direction' => 'in',
    'from_address' => 'leer@example.test',
    'from_name' => 'Ohne Felder',
    'body_html' => '',
    'body_text' => 'Guten Tag, der Zaun ist locker.',
]);
ok($plain['phone'] === '' && $plain['address'] === '', 'Fehlendes Telefon und fehlende Anschrift bleiben leer');
ok($plain['message'] === 'Guten Tag, der Zaun ist locker.', 'Freier Mailtext wird zur Nachricht');

$denied = new User(0, 'kunde', 'Kunde', 'kunde@example.test', ['dg_kunde'], false);
$deniedThrown = false;
try {
    PostMailLinkService::createAndLinkContact($denied, 1, [
        'name' => 'Alex Beispiel',
        'email' => 'alex@example.test',
    ]);
} catch (RuntimeException $e) {
    $deniedThrown = str_contains($e->getMessage(), 'Berechtigung');
}
ok($deniedThrown, 'Ohne Recht keine Anlage');

if (!Database::isConfigured()) {
    fwrite(STDERR, "FEHLER: Datenbank fehlt, Anlage lässt sich nicht prüfen\n");
    exit(1);
}

MigrationRunner::runPending();

$admin = new User(1, 'admin', 'Admin', 'admin@example.test', ['administrator'], true);
$pdo = Database::pdo();
$token = bin2hex(random_bytes(8));
$partyEmail = 'hp2-' . $token . '@example.test';

$pdo->prepare(
    'INSERT INTO dg_mailboxes
     (type, name, email_address, inbound_webhook_token, is_active)
     VALUES (\'shared\', \'Selftest HP2\', :email, :token, 1)'
)->execute([
    'email' => 'selftest-hp2-' . $token . '@example.test',
    'token' => $token,
]);
$mailboxId = (int) $pdo->lastInsertId();

$insertMail = static function (string $subject) use ($pdo, $mailboxId): int {
    $pdo->prepare(
        'INSERT INTO dg_mail_log
         (direction, mailbox_id, status, from_address, from_name, to_addresses, subject, body_preview, is_read)
         VALUES (\'in\', :mailbox_id, \'received\', \'buero@example.test\', \'Büro\', \'[]\', :subject, \'\', 1)'
    )->execute([
        'mailbox_id' => $mailboxId,
        'subject' => $subject,
    ]);

    return (int) $pdo->lastInsertId();
};

$archiveMail = static function (int $mailId, string $email): void {
    $mime = "From: Buero <buero@example.test>\r\n"
        . "Reply-To: " . $email . "\r\n"
        . "To: postfach@example.test\r\n"
        . "Subject: Formular\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "\r\n"
        . hp2_form_html($email);
    $saved = MailArchiveStorage::saveInbound($mailId, $mime);
    MailLogRepository::markArchived($mailId, (string) $saved['path'], (int) $saved['size'], 'hp2-' . $mailId . '@example.test');
};

$mailId = $insertMail('HP2 erste Mail');
$archiveMail($mailId, $partyEmail);

$created = PostMailLinkService::createAndLinkContact($admin, $mailId, [
    'name' => '',
    'email' => '',
]);
ok(!empty($created['created']) && (int) $created['contact_id'] > 0, 'Neue Mail legt den Kunden an');

$contact = ContactRepository::findById((int) $created['contact_id']);
ok($contact instanceof Contact, 'Kunde ist lesbar');
ok($contact !== null && $contact->displayName === 'Alex Beispiel', 'Name aus der Mail');
ok($contact !== null && $contact->email === $partyEmail, 'E-Mail aus der Mail');
ok($contact !== null && $contact->phone1 !== '', 'Telefon aus der Mail');
ok($contact !== null && $contact->address1Street === 'Gartenweg 4', 'Straße aus der Anschrift');
ok($contact !== null && $contact->address1Postal === '12345' && $contact->address1City === 'Musterstadt', 'PLZ und Ort aus der Anschrift');
ok($contact !== null && $contact->contactNote === 'Bitte den Baum prüfen.', 'Nachricht aus der Mail');

$mail = MailLogRepository::findById($mailId);
ok((int) ($mail['contact_id'] ?? 0) === (int) $created['contact_id'], 'Mail ist mit dem Kunden verknüpft');

$countStmt = $pdo->prepare('SELECT COUNT(*) FROM dg_contacts WHERE LOWER(TRIM(email)) = :email');
$countStmt->execute(['email' => $partyEmail]);
ok((int) $countStmt->fetchColumn() === 1, 'Erste Anlage erzeugt genau einen Kunden');

$mailId2 = $insertMail('HP2 zweite Mail');
$archiveMail($mailId2, $partyEmail);
$pdo->prepare('UPDATE dg_contacts SET phone_1 = :phone WHERE id = :id')->execute([
    'phone' => '+49309999999',
    'id' => (int) $created['contact_id'],
]);
$linked = PostMailLinkService::createAndLinkContact($admin, $mailId2, [
    'name' => 'Anderer Name',
    'email' => $partyEmail,
]);
ok(empty($linked['created']) && (int) $linked['contact_id'] === (int) $created['contact_id'], 'Zweite Mail derselben Adresse legt keinen zweiten Kunden an');
$countStmt->execute(['email' => $partyEmail]);
ok((int) $countStmt->fetchColumn() === 1, 'Bekannte E-Mail bleibt bei einem Kunden');
$again = ContactRepository::findById((int) $created['contact_id']);
ok($again instanceof Contact && $again->displayName === 'Alex Beispiel', 'Gefüllter Name bleibt');
ok($again instanceof Contact && $again->phone1 === '+49309999999', 'Gefülltes Telefon bleibt');

$mailId3 = $insertMail('HP2 ohne Recht');
$before = (int) $pdo->query('SELECT COUNT(*) FROM dg_contacts')->fetchColumn();
$blocked = false;
try {
    PostMailLinkService::createAndLinkContact($denied, $mailId3, [
        'name' => 'Ohne Recht',
        'email' => 'ohne-recht-' . $token . '@example.test',
    ]);
} catch (RuntimeException $e) {
    $blocked = str_contains($e->getMessage(), 'Berechtigung');
}
$after = (int) $pdo->query('SELECT COUNT(*) FROM dg_contacts')->fetchColumn();
$mail3 = MailLogRepository::findById($mailId3);
ok($blocked && $after === $before && (int) ($mail3['contact_id'] ?? 0) === 0, 'Ohne Recht entsteht kein Kunde');

$pdo->prepare('DELETE FROM dg_mail_log WHERE mailbox_id = :id')->execute(['id' => $mailboxId]);
$pdo->prepare('DELETE FROM dg_mailboxes WHERE id = :id')->execute(['id' => $mailboxId]);
if ($contact instanceof Contact) {
    $pdo->prepare('DELETE FROM dg_contacts WHERE id = :id')->execute(['id' => $contact->id]);
}

echo "hausmeister-probe-hp2-selftest: OK\n";
exit(0);
