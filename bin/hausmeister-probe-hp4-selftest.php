<?php
declare(strict_types=1);

/**
 * HP4 — Dieselbe Übernahme am Formular-Eingang.
 *
 * Usage: php bin/hausmeister-probe-hp4-selftest.php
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

function hp4_png(): string
{
    $raw = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        true
    );

    return is_string($raw) ? $raw : '';
}

$root = dirname(__DIR__);
$plan = (string) file_get_contents($root . '/docs/HAUSMEISTER-PROBE-REST-PLAN.md');
$todos = (string) file_get_contents($root . '/docs/TODOS.md');
$view = (string) file_get_contents($root . '/views/modules/website-formular-inbox.php');
$index = (string) file_get_contents($root . '/index.php');
$service = (string) file_get_contents($root . '/src/Mail/PostMailLinkService.php');

ok(preg_match('/\|\s*HP3\s*\|\s*\[x\]/u', $plan) === 1, 'Plan lässt HP3 abgehakt');
ok(preg_match('/\|\s*HP4\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt HP4 ab');
ok(str_contains($todos, '**HP4 ✅**'), 'TODOS nennt HP4 als erledigt');
ok(str_contains($todos, 'HP5'), 'TODOS zeigt als Nächstes HP5');
ok(str_contains($view, 'Kunde anlegen'), 'Einsendung zeigt die Taste Kunde anlegen');
ok(str_contains($view, 'dg-form-actions'), 'Taste steht in dg-form-actions');
ok(str_contains($view, 'Verknüpfter Kunde:'), 'Verknüpfte Einsendung zeigt den Kunden');
ok(str_contains($index, "isset(\$_POST['website_form_submission_create_contact'])"), 'POST Kunde anlegen am Formular-Eingang');
ok(str_contains($service, 'createAndLinkFromSubmission'), 'Dienst übernimmt die Einsendung');
ok(is_file($root . '/database/migrations/199_website_form_submission_customer.sql'), 'Migration 199 liegt bereit');

$draft = PostMailLinkService::customerDraftFromSubmission([
    'payload' => [
        'name' => ['label' => 'Name', 'type' => 'text', 'value' => 'Alex Beispiel'],
        'email' => ['label' => 'E-Mail', 'type' => 'email', 'value' => 'alex@example.test'],
        'phone' => ['label' => 'Telefon', 'type' => 'text', 'value' => '030 1234567'],
        'address' => ['label' => 'Anschrift', 'type' => 'text', 'value' => 'Gartenweg 4, 12345 Musterstadt'],
        'message' => ['label' => 'Nachricht', 'type' => 'textarea', 'value' => 'Bitte den Baum prüfen.'],
        'photo' => ['label' => 'Foto', 'type' => 'file', 'value' => 'baum.png'],
    ],
]);
ok($draft['name'] === 'Alex Beispiel', 'Einsendung liefert den Namen');
ok($draft['email'] === 'alex@example.test', 'Einsendung liefert die E-Mail');
ok($draft['phone'] === '030 1234567', 'Einsendung liefert das Telefon');
ok($draft['street'] === 'Gartenweg 4' && $draft['postal'] === '12345' && $draft['city'] === 'Musterstadt', 'Einsendung liefert die Anschrift');
ok($draft['message'] === 'Bitte den Baum prüfen.', 'Einsendung liefert die Nachricht');

$denied = new User(0, 'kunde', 'Kunde', 'kunde@example.test', ['dg_kunde'], false);
$deniedThrown = false;
try {
    PostMailLinkService::createAndLinkFromSubmission($denied, 1);
} catch (RuntimeException $e) {
    $deniedThrown = str_contains($e->getMessage(), 'Berechtigung');
}
ok($deniedThrown, 'Ohne Recht keine Anlage');

if (!Database::isConfigured()) {
    fwrite(STDERR, "FEHLER: Datenbank fehlt, Übernahme lässt sich nicht prüfen\n");
    exit(1);
}

MigrationRunner::runPending();
WebsiteFormRepository::ensureTables();
ok(ContactMailFileStorage::tableReady(), 'Ablage der Kundenkopie ist angelegt');

$admin = new User(1, 'admin', 'Admin', 'admin@example.test', ['administrator'], true);
$pdo = Database::pdo();
$token = bin2hex(random_bytes(8));
$partyEmail = 'hp4-' . $token . '@example.test';
$png = hp4_png();
ok($png !== '' && str_starts_with($png, "\x89PNG"), 'Testbild ist ein PNG');

$pdo->prepare(
    'INSERT INTO dg_website_forms (title, status, definition_json)
     VALUES (:title, \'published\', :definition)'
)->execute([
    'title' => 'Selftest HP4 ' . $token,
    'definition' => '{}',
]);
$formId = (int) $pdo->lastInsertId();

$payload = [
    'name' => ['label' => 'Name', 'type' => 'text', 'value' => 'Alex Beispiel'],
    'email' => ['label' => 'E-Mail', 'type' => 'email', 'value' => $partyEmail],
    'phone' => ['label' => 'Telefon', 'type' => 'text', 'value' => '030 1234567'],
    'address' => ['label' => 'Anschrift', 'type' => 'text', 'value' => 'Gartenweg 4, 12345 Musterstadt'],
    'message' => ['label' => 'Nachricht', 'type' => 'textarea', 'value' => 'Bitte den Baum prüfen.'],
    'photo' => ['label' => 'Foto', 'type' => 'file', 'value' => 'baum.png'],
];
$submissionId = WebsiteFormSubmissionRepository::create($formId, $payload, [], '127.0.0.1', 'hp4-selftest');
$dir = WebsiteFormFileStorage::submissionDir($formId, $submissionId);
ok(is_dir($dir) || mkdir($dir, 0750, true) || is_dir($dir), 'Ablage der Einsendung ist da');
$stored = 'baum-' . $token . '.png';
$absolute = $dir . '/' . $stored;
ok(file_put_contents($absolute, $png) !== false, 'Datei der Einsendung ist gespeichert');
$files = [[
    'field' => 'photo',
    'original_name' => 'baum.png',
    'stored_name' => $stored,
    'mime' => 'image/png',
    'size' => strlen($png),
    'path' => $formId . '/' . $submissionId . '/' . $stored,
]];
$pdo->prepare(
    'UPDATE dg_website_form_submissions SET files_json = :files WHERE id = :id'
)->execute([
    'files' => json_encode($files, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
    'id' => $submissionId,
]);

$created = PostMailLinkService::createAndLinkFromSubmission($admin, $submissionId);
$contactId = (int) $created['contact_id'];
ok(!empty($created['created']) && $contactId > 0, 'Einsendung mit Datei legt den Kunden an');

$contact = ContactRepository::findById($contactId);
ok($contact instanceof Contact, 'Kunde ist lesbar');
ok($contact !== null && $contact->displayName === 'Alex Beispiel', 'Name aus der Einsendung');
ok($contact !== null && $contact->email === $partyEmail, 'E-Mail aus der Einsendung');
ok($contact !== null && $contact->phone1 !== '', 'Telefon aus der Einsendung');
ok($contact !== null && $contact->address1Street === 'Gartenweg 4', 'Straße aus der Anschrift');
ok($contact !== null && $contact->address1Postal === '12345' && $contact->address1City === 'Musterstadt', 'PLZ und Ort aus der Anschrift');
ok($contact !== null && $contact->contactNote === 'Bitte den Baum prüfen.', 'Nachricht aus der Einsendung');

$linked = WebsiteFormSubmissionRepository::find($submissionId);
ok((int) ($linked['contact_id'] ?? 0) === $contactId, 'Einsendung ist mit dem Kunden verknüpft');

$copies = ContactMailFileStorage::listForContact($contactId);
ok(count($copies) === 1, 'Einsendung mit Datei legt die Kopie an');
ok(($copies[0]['original_name'] ?? '') === 'baum.png', 'Kopie trägt den Dateinamen');
$copyPath = ContactMailFileStorage::absolutePath($copies[0]);
ok(is_string($copyPath) && hash_file('sha256', $copyPath) === hash('sha256', $png), 'Kopie trägt denselben Bildinhalt');
ok(is_file($absolute) && hash_file('sha256', $absolute) === hash('sha256', $png), 'Original bleibt an der Einsendung');

$againCopies = ContactMailFileStorage::copyFromSubmission($admin, $contactId, $submissionId);
ok($againCopies === 0 && count(ContactMailFileStorage::listForContact($contactId)) === 1, 'Zweiter Aufruf verdoppelt die Datei nicht');

$secondClick = false;
try {
    PostMailLinkService::createAndLinkFromSubmission($admin, $submissionId);
} catch (InvalidArgumentException $e) {
    $secondClick = str_contains($e->getMessage(), 'bereits');
}
ok($secondClick && count(ContactMailFileStorage::listForContact($contactId)) === 1, 'Erneutes Anlegen verdoppelt die Datei nicht');

$countStmt = $pdo->prepare('SELECT COUNT(*) FROM dg_contacts WHERE LOWER(TRIM(email)) = :email');
$countStmt->execute(['email' => $partyEmail]);
ok((int) $countStmt->fetchColumn() === 1, 'Erste Anlage erzeugt genau einen Kunden');

$submissionId2 = WebsiteFormSubmissionRepository::create($formId, $payload, [], '127.0.0.1', 'hp4-selftest');
$linkedAgain = PostMailLinkService::createAndLinkFromSubmission($admin, $submissionId2);
ok(empty($linkedAgain['created']) && (int) $linkedAgain['contact_id'] === $contactId, 'Zweite Einsendung derselben Adresse legt keinen zweiten Kunden an');
$countStmt->execute(['email' => $partyEmail]);
ok((int) $countStmt->fetchColumn() === 1, 'Bekannte E-Mail bleibt bei einem Kunden');

$akte = $contact instanceof Contact ? ContactAkteService::build($admin, $contact) : ['documents' => []];
$titles = array_map(static fn (array $doc): string => (string) ($doc['title'] ?? ''), $akte['documents']);
ok(in_array('baum.png', $titles, true), 'Kontakt-Akte zeigt die Kopie');

$pdo->prepare('DELETE FROM dg_contact_mail_files WHERE contact_id = :id')->execute(['id' => $contactId]);
$copyDir = ContactMailFileStorage::baseDir() . '/' . $contactId;
if (is_dir($copyDir)) {
    foreach (scandir($copyDir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        @unlink($copyDir . '/' . $item);
    }
    @rmdir($copyDir);
}
WebsiteFormSubmissionRepository::delete($submissionId);
WebsiteFormSubmissionRepository::delete($submissionId2);
$pdo->prepare('DELETE FROM dg_website_forms WHERE id = :id')->execute(['id' => $formId]);
$pdo->prepare('DELETE FROM dg_contacts WHERE id = :id')->execute(['id' => $contactId]);

echo "hausmeister-probe-hp4-selftest: OK\n";
exit(0);
