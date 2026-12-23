<?php
declare(strict_types=1);

/**
 * RM5 — .ics an Terminbestätigung, Absage und interne Buchungsmail.
 *
 * Usage: php bin/beleg-mail-pdf-rm5-selftest.php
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

function rm5_booking(array $extra = []): Booking
{
    return new Booking(
        id: (int) ($extra['id'] ?? 42),
        articleId: (int) ($extra['articleId'] ?? 0),
        employeeId: (int) ($extra['employeeId'] ?? 0),
        slotDatetime: (string) ($extra['slotDatetime'] ?? '2026-12-21 10:30:00'),
        customerName: (string) ($extra['customerName'] ?? 'Beispielkunde'),
        customerEmail: (string) ($extra['customerEmail'] ?? 'kunde@example.test'),
        customerPhone: (string) ($extra['customerPhone'] ?? ''),
        status: (string) ($extra['status'] ?? 'gebucht'),
        adminNotes: (string) ($extra['adminNotes'] ?? ''),
        createdAt: (string) ($extra['createdAt'] ?? '2026-12-20 09:00:00'),
        bookingCode: (string) ($extra['bookingCode'] ?? 'DG-7K2M9P4Q'),
    );
}

function rm5_unfold(string $ics): string
{
    return str_replace(["\r\n ", "\n "], '', $ics);
}

/**
 * @return array<string, string>
 */
function rm5_event_fields(string $ics): array
{
    $plain = rm5_unfold($ics);
    $fields = [];
    foreach (preg_split("/\r\n|\n|\r/", $plain) ?: [] as $line) {
        if (!str_contains($line, ':')) {
            continue;
        }
        [$name, $value] = explode(':', $line, 2);
        $key = strtoupper((string) preg_replace('/;.*$/', '', $name));
        $fields[$key] = $value;
    }

    return $fields;
}

function rm5_mime_calendar(string $mime): string
{
    $parts = preg_split('/\r\n--dg_mix_/', $mime) ?: [];
    foreach ($parts as $part) {
        if (!str_contains($part, 'text/calendar') || !str_contains($part, '.ics')) {
            continue;
        }
        $split = preg_split("/\r\n\r\n/", $part, 2);
        if (!is_array($split) || count($split) < 2) {
            continue;
        }
        $body = preg_replace('/\r\n--.*$/s', '', $split[1]) ?? $split[1];
        $decoded = base64_decode(preg_replace('/\s+/', '', $body) ?? '', true);
        if (is_string($decoded) && str_contains($decoded, 'BEGIN:VCALENDAR')) {
            return $decoded;
        }
    }

    return '';
}

$plan = (string) file_get_contents(DG_ROOT . '/docs/BELEG-MAIL-PDF-REST-PLAN.md');
$todos = (string) file_get_contents(DG_ROOT . '/docs/TODOS.md');
$mailSrc = (string) file_get_contents(DG_ROOT . '/src/Booking/BookingEmailNotifier.php');
$icsSrc = (string) file_get_contents(DG_ROOT . '/src/Booking/BookingCalendarIcs.php');

ok(preg_match('/\|\s*RM4\s*\|\s*Zahlungsblock und GiroCode auf der Rechnung\s*\|\s*\[x\]/u', $plan) === 1, 'Plan lässt RM4 abgehakt');
ok(preg_match('/\|\s*RM5\s*\|\s*`\.ics` an Terminbestätigung, Absage und interne Buchungsmail\s*\|\s*\[x\]/u', $plan) === 1, 'Plan hakt RM5 ab');
ok(str_contains($todos, '**RM5 ✅**'), 'TODOS nennt RM5 als erledigt');
ok(str_contains($todos, 'RM6'), 'TODOS zeigt als Nächstes RM6');
ok(str_contains($mailSrc, 'BookingCalendarIcs::attachmentFor'), 'Buchungsmail hängt die Termindatei an');
ok(str_contains($mailSrc, 'attachments: $attachments'), 'MailMessage bekommt die Termindatei');
ok(str_contains($icsSrc, 'STATUS:CANCELLED') || str_contains($icsSrc, "'CANCELLED'"), 'Absage setzt den Kalenderstatus');

$booking = rm5_booking();
$overrides = [
    'title' => 'Beratung vor Ort',
    'location' => 'Musterweg 1, 12345 Berlin',
    'duration_minutes' => 45,
    'timezone' => 'Europe/Berlin',
];

$confirmAttach = BookingCalendarIcs::attachmentFor($booking, false, $overrides);
ok(count($confirmAttach) === 1, 'Bestätigung erzeugt genau eine Termindatei');
ok(($confirmAttach[0]['filename'] ?? '') === 'termin-DG-7K2M9P4Q.ics', 'Dateiname nutzt die Buchungsnummer');
ok(str_starts_with((string) ($confirmAttach[0]['mime'] ?? ''), 'text/calendar'), 'Bestätigung nutzt den Kalender-MIME-Typ');
ok(str_contains((string) ($confirmAttach[0]['mime'] ?? ''), 'method=REQUEST'), 'Bestätigung nutzt METHOD REQUEST');

$confirmIcs = (string) ($confirmAttach[0]['content'] ?? '');
ok(str_contains($confirmIcs, 'BEGIN:VCALENDAR'), 'Bestätigung enthält VCALENDAR');
ok(str_contains($confirmIcs, 'BEGIN:VEVENT'), 'Bestätigung enthält VEVENT');
$confirmFields = rm5_event_fields($confirmIcs);
ok(($confirmFields['SUMMARY'] ?? '') === 'Beratung vor Ort', 'Bestätigung trägt den Titel');
ok(($confirmFields['LOCATION'] ?? '') === 'Musterweg 1\\, 12345 Berlin', 'Bestätigung trägt den Ort');
ok(($confirmFields['STATUS'] ?? '') === 'CONFIRMED', 'Bestätigung bleibt bestätigt');
ok(($confirmFields['DTSTART'] ?? '') === '20261221T093000Z', 'Bestätigung trägt Datum und Uhrzeit in UTC');
ok(($confirmFields['DTEND'] ?? '') === '20261221T101500Z', 'Bestätigung trägt das Ende nach der Dauer');
ok(str_contains($confirmIcs, 'METHOD:REQUEST'), 'Bestätigung setzt METHOD REQUEST');

$cancelAttach = BookingCalendarIcs::attachmentFor($booking, true, $overrides);
ok(count($cancelAttach) === 1, 'Absage erzeugt genau eine Termindatei');
ok(str_contains((string) ($cancelAttach[0]['mime'] ?? ''), 'method=CANCEL'), 'Absage nutzt METHOD CANCEL');
$cancelIcs = (string) ($cancelAttach[0]['content'] ?? '');
$cancelFields = rm5_event_fields($cancelIcs);
ok(($cancelFields['STATUS'] ?? '') === 'CANCELLED', 'Absage setzt Status abgesagt');
ok(($cancelFields['SUMMARY'] ?? '') === 'Beratung vor Ort', 'Absage behält den Titel');
ok(($cancelFields['DTSTART'] ?? '') === '20261221T093000Z', 'Absage behält Datum und Uhrzeit');
ok(str_contains($cancelIcs, 'METHOD:CANCEL'), 'Absage setzt METHOD CANCEL');
ok(($confirmFields['UID'] ?? '') !== '' && ($confirmFields['UID'] ?? '') === ($cancelFields['UID'] ?? ''), 'Absage nutzt dieselbe Termin-UID');

$withoutPlace = BookingCalendarIcs::render($booking, false, [
    'title' => 'Beratung vor Ort',
    'location' => '',
    'duration_minutes' => 30,
    'timezone' => 'Europe/Berlin',
]);
ok(!array_key_exists('LOCATION', rm5_event_fields($withoutPlace)), 'ohne Ort bleibt die Termindatei ohne LOCATION');

$fallbackTitle = BookingCalendarIcs::render($booking, false, [
    'title' => '',
    'location' => '',
    'duration_minutes' => 15,
    'timezone' => 'Europe/Berlin',
]);
ok((rm5_event_fields($fallbackTitle)['SUMMARY'] ?? '') === 'Termin', 'ohne Leistung heißt der Termin Termin');

ok(BookingCalendarIcs::render(rm5_booking(['slotDatetime' => '']), false) === '', 'ohne Datum entsteht keine Termindatei');

$adminAttach = BookingCalendarIcs::attachmentFor($booking, false, $overrides);
ok(($adminAttach[0]['filename'] ?? '') === ($confirmAttach[0]['filename'] ?? ''), 'interne Buchungsmail nutzt dieselbe Termindatei');

$mime = (new MailMessage(
    subject: 'Terminbestätigung',
    htmlBody: '<p>Ihr Termin ist gebucht.</p>',
    to: ['kunde@example.test'],
    attachments: $confirmAttach,
))->toMime('noreply@example.test', 'Beispiel', null, 'rm5@example.test');
ok(str_contains($mime, 'Content-Type: multipart/mixed'), 'Mail mit Termindatei ist multipart/mixed');
ok(str_contains($mime, 'filename="termin-DG-7K2M9P4Q.ics"'), 'Mail nennt den Dateinamen der Termindatei');
ok(str_contains($mime, 'text/calendar'), 'Mail setzt den Kalender-MIME-Typ');
$decoded = rm5_mime_calendar($mime);
ok(str_contains($decoded, 'BEGIN:VEVENT'), 'Mail-Anhang lässt sich als Termindatei lesen');
ok((rm5_event_fields($decoded)['SUMMARY'] ?? '') === 'Beratung vor Ort', 'gelesene Termindatei öffnet denselben Titel');
ok((rm5_event_fields($decoded)['DTSTART'] ?? '') === '20261221T093000Z', 'gelesene Termindatei öffnet denselben Beginn');

$cancelMime = (new MailMessage(
    subject: 'Termin storniert',
    htmlBody: '<p>Ihr Termin wurde storniert.</p>',
    to: ['kunde@example.test'],
    attachments: $cancelAttach,
))->toMime('noreply@example.test', 'Beispiel', null, 'rm5-cancel@example.test');
$decodedCancel = rm5_mime_calendar($cancelMime);
ok((rm5_event_fields($decodedCancel)['STATUS'] ?? '') === 'CANCELLED', 'Absage-Mail trägt den Status abgesagt');

echo "beleg-mail-pdf-rm5-selftest: OK\n";
exit(0);
