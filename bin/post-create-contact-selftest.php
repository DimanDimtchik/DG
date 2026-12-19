<?php
declare(strict_types=1);

/**
 * E-Mail-Ansicht: Kontakt aus der Nachricht anlegen und verknüpfen.
 *
 * Usage: php bin/post-create-contact-selftest.php
 */

$root = dirname(__DIR__);
require $root . '/bootstrap.php';

$fail = 0;
$ok = static function (bool $cond, string $msg) use (&$fail): void {
    if ($cond) {
        echo "OK  {$msg}\n";
        return;
    }
    $fail++;
    echo "FAIL {$msg}\n";
};

$split = PostMailLinkService::splitPersonName('Erika Musterfrau');
$ok($split['first_name'] === 'Erika' && $split['last_name'] === 'Musterfrau', 'Name Vor-/Nachname');
$single = PostMailLinkService::splitPersonName('Poststelle');
$ok($single['display_name'] === 'Poststelle' && $single['first_name'] === '', 'Einzelname bleibt Anzeigename');

$in = PostMailLinkService::partyPrefill([
    'direction' => 'in',
    'from_address' => 'Erika@Example.TEST',
    'from_name' => 'Erika Musterfrau',
]);
$ok($in['email'] === 'Erika@example.test' && $in['name'] === 'Erika Musterfrau', 'Eingang: Name und E-Mail');

$out = PostMailLinkService::partyPrefill([
    'direction' => 'out',
    'from_address' => 'buero@example.test',
    'from_name' => 'Buero',
    'to_addresses' => json_encode(['kunde@example.test']),
]);
$ok($out['email'] === 'kunde@example.test' && $out['name'] === '', 'Ausgang: Empfänger-E-Mail ohne Absendername');

$view = (string) file_get_contents($root . '/views/modules/post.php');
$ok(str_contains($view, 'post_create_contact'), 'View: Submit Kontakt anlegen');
$ok(str_contains($view, 'new_contact_name') && str_contains($view, 'new_contact_email'), 'View: Name und E-Mail');
$ok(str_contains($view, 'dg-form-actions'), 'View: Submit in dg-form-actions');
$ok(str_contains($view, "partials/flash"), 'View: Flash für Anlegen/Verknüpfen');
$ok(str_contains($view, 'Neuen Kontakt anlegen'), 'View: Überschrift neuer Kontakt');

$index = (string) file_get_contents($root . '/index.php');
$ok(str_contains($index, "isset(\$_POST['post_create_contact'])"), 'Handler: post_create_contact');

if (!Database::isConfigured()) {
    echo "SKIP DB: keine lokale Datenbank — Offline-Prüfungen fertig.\n";
    exit($fail > 0 ? 1 : 0);
}

MigrationRunner::runPending();

$admin = UserRepository::findByUsername('admin');
$ok($admin instanceof User, 'Admin-Benutzer vorhanden');
if (!$admin instanceof User) {
    exit(1);
}

$pdo = Database::pdo();
$token = bin2hex(random_bytes(8));
$pdo->prepare(
    'INSERT INTO dg_mailboxes
     (type, name, email_address, inbound_webhook_token, is_active)
     VALUES (\'shared\', \'Selftest Post\', :email, :token, 1)'
)->execute([
    'email' => 'selftest-post-' . $token . '@example.test',
    'token' => $token,
]);
$mailboxId = (int) $pdo->lastInsertId();

$partyEmail = 'neu-' . $token . '@example.test';
$pdo->prepare(
    'INSERT INTO dg_mail_log
     (direction, mailbox_id, status, from_address, from_name, to_addresses, subject, body_preview, is_read)
     VALUES (\'in\', :mailbox_id, \'received\', :from_address, :from_name, \'[]\', \'Selftest Kontakt\', \'\', 1)'
)->execute([
    'mailbox_id' => $mailboxId,
    'from_address' => $partyEmail,
    'from_name' => 'Erika Musterfrau',
]);
$mailId = (int) $pdo->lastInsertId();

$created = PostMailLinkService::createAndLinkContact($admin, $mailId, [
    'name' => 'Erika Musterfrau',
    'email' => $partyEmail,
]);
$ok(!empty($created['created']) && (int) $created['contact_id'] > 0, 'Kontakt angelegt');

$mail = MailLogRepository::findById($mailId);
$ok((int) ($mail['contact_id'] ?? 0) === (int) $created['contact_id'], 'Mail mit neuem Kontakt verknüpft');

$contact = ContactRepository::findById((int) $created['contact_id']);
$ok($contact !== null && $contact->email === $partyEmail, 'Kontakt-E-Mail gespeichert');
$ok($contact !== null && $contact->displayName === 'Erika Musterfrau', 'Kontakt-Anzeigename gespeichert');
$ok($contact !== null && CrmRole::normalize($contact->contactRole) === 'dg_kunde', 'Rolle Kunde');

$again = false;
try {
    PostMailLinkService::createAndLinkContact($admin, $mailId, [
        'name' => 'Zweiter',
        'email' => 'zweiter-' . $token . '@example.test',
    ]);
} catch (InvalidArgumentException $e) {
    $again = str_contains($e->getMessage(), 'bereits');
}
$ok($again, 'Zweites Anlegen an verknüpfter Mail abgelehnt');

$pdo->prepare(
    'INSERT INTO dg_mail_log
     (direction, mailbox_id, status, from_address, from_name, to_addresses, subject, body_preview, is_read)
     VALUES (\'in\', :mailbox_id, \'received\', :from_address, :from_name, \'[]\', \'Selftest Treffer\', \'\', 1)'
)->execute([
    'mailbox_id' => $mailboxId,
    'from_address' => $partyEmail,
    'from_name' => 'Erika Musterfrau',
]);
$mailId2 = (int) $pdo->lastInsertId();
$linked = PostMailLinkService::createAndLinkContact($admin, $mailId2, [
    'name' => 'Erika Musterfrau',
    'email' => $partyEmail,
]);
$ok(empty($linked['created']) && (int) $linked['contact_id'] === (int) $created['contact_id'], 'Bestehende E-Mail wird verknüpft, nicht doppelt angelegt');

$pdo->prepare('DELETE FROM dg_mail_log WHERE mailbox_id = :id')->execute(['id' => $mailboxId]);
$pdo->prepare('DELETE FROM dg_mailboxes WHERE id = :id')->execute(['id' => $mailboxId]);
if ($contact !== null) {
    $pdo->prepare('DELETE FROM dg_contacts WHERE id = :id')->execute(['id' => $contact->id]);
}

exit($fail > 0 ? 1 : 0);
