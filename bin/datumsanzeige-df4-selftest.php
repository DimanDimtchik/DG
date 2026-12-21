<?php
declare(strict_types=1);

/** DF4: Mail-Anzeige deutsch, Speicherung und Sync-API bleiben ISO. */
require dirname(__DIR__) . '/bootstrap.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

ok(DateDisplay::formatDateTimeDe('2026-04-03 11:40:59') === '03.04.2026 11:40', 'Mailzeit wird TT.MM.JJJJ HH:MM');
ok(DateDisplay::formatDateDe('2026-04-03') === '03.04.2026', 'Belegdatum in der Suche wird TT.MM.JJJJ');
ok(DateDisplay::formatDateTimeDeLabel('') === '—', 'leere Mailzeit bleibt Strich');

$reply = PostMailComposer::quotedBody([
    'from_name' => 'Alex Beispiel',
    'from_address' => 'alex@example.test',
    'received_at' => '2026-04-03 11:40:59',
    'subject' => 'Rückfrage',
    'body_text' => 'Guten Tag',
], 'reply');
ok(str_contains($reply, 'Am 03.04.2026 11:40 schrieb'), 'Antwortzitat zeigt die Mailzeit deutsch');
ok(!str_contains($reply, '2026-04-03'), 'Antwortzitat zeigt kein ISO-Datum');

$forward = PostMailComposer::quotedBody([
    'from_name' => 'Alex Beispiel',
    'from_address' => 'alex@example.test',
    'received_at' => '2026-04-03 11:40:59',
    'subject' => 'Rückfrage',
    'body_text' => 'Guten Tag',
], 'forward');
ok(str_contains($forward, "Datum: 03.04.2026 11:40"), 'Weiterleitungszitat zeigt die Mailzeit deutsch');
ok(!str_contains($forward, '2026-04-03'), 'Weiterleitungszitat zeigt kein ISO-Datum');

$mailViews = [
    'views/modules/post.php' => ['formatDateTimeLabel', 'last_activity', 'received_at'],
    'views/partials/contact-akte.php' => ['formatDateTimeLabel', 'formatDateTimeDeLabel'],
    'views/modules/buchhaltung-beleg-form.php' => ['formatDateTimeDeLabel'],
    'views/modules/kdv-kunde-form.php' => ['formatDateTimeLabel', 'formatDateDeLabel', 'activity_at', 'started_at', 'last_at', 'mailbox_created_at'],
    'views/settings/tab-email.php' => ['formatDateTimeLabel', 'sent_at'],
];
foreach ($mailViews as $relative => $needles) {
    $source = (string) file_get_contents(DG_ROOT . '/' . $relative);
    foreach ($needles as $needle) {
        ok(str_contains($source, $needle), $relative . ' enthält ' . $needle);
    }
}

$rawDisplays = [
    'views/modules/post.php' => [
        "View::escape((string) (\$row['received_at'] ?? \$row['created_at'] ?? ''))",
        "View::escape((string) (\$postMessage['received_at'] ?? \$postMessage['created_at'] ?? ''))",
        "View::escape((string) \$card['last_activity'])",
    ],
    'views/partials/contact-akte.php' => [
        "View::escape(\$when !== '' ? \$when : '—')",
        "(\$doc['date'] ?? '') !== '' ? \$doc['date'] : '—'",
    ],
    'views/modules/kdv-kunde-form.php' => [
        "(\$mailRow['activity_at'] ?? '') !== '' ? \$mailRow['activity_at'] : '—'",
        "(\$callRow['started_at'] ?? '') !== '' ? \$callRow['started_at'] : '—'",
        "View::escape((string) (\$attRow['last_at'] ?? ''))",
        "View::escape((string) \$c['mailbox_created_at'])",
    ],
    'views/settings/tab-email.php' => [
        'View::escape((string) $when)',
    ],
];
foreach ($rawDisplays as $relative => $needles) {
    $source = (string) file_get_contents(DG_ROOT . '/' . $relative);
    foreach ($needles as $needle) {
        ok(!str_contains($source, $needle), $relative . ' zeigt den Rohwert nicht mehr');
    }
}

$composeApi = (string) file_get_contents(DG_ROOT . '/src/Mail/PostComposeApi.php');
ok(str_contains($composeApi, "DateDisplay::formatDateDe((string) (\$row['voucher_date'] ?? ''))"), 'Post-Belegsuche zeigt das Datum deutsch');
ok(str_contains($composeApi, 'v.voucher_date >= ?'), 'Post-Belegsuche filtert weiter über ISO');

$complaintApi = (string) file_get_contents(DG_ROOT . '/src/Complaint/ComplaintApi.php');
ok(str_contains($complaintApi, "DateDisplay::formatDateDe((string) (\$row['voucher_date'] ?? ''))"), 'Reklamations-Belegsuche zeigt das Datum deutsch');

$syncApi = (string) file_get_contents(DG_ROOT . '/src/Mail/PostSyncApi.php');
ok(str_contains($syncApi, "'date' => (string) (\$row['received_at'] ?? \$row['created_at'] ?? '')"), 'Sync-API liefert das Datum weiter roh');

$syncJs = (string) file_get_contents(DG_ROOT . '/assets/js/post-sync.js');
ok(str_contains($syncJs, 'window.location.replace'), 'Nach dem Abruf lädt die Seite die Liste neu');
ok(!str_contains($syncJs, 'data.rows'), 'Sync baut die sichtbare Liste nicht selbst');

$mailLog = (string) file_get_contents(DG_ROOT . '/src/Mail/MailLogRepository.php');
ok(str_contains($mailLog, 'parseMailDate'), 'Mailzeit wird weiter über den bestehenden Parser gespeichert');

echo "Fertig.\n";
