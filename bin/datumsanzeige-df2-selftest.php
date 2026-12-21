<?php
declare(strict_types=1);

/** DF2: zentrale deutsche Datumsanzeige, Parse und Trennung Datum/Zeitstempel. */
require dirname(__DIR__) . '/bootstrap.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

ok(DateDisplay::formatDateDe('2026-04-03') === '03.04.2026', 'ISO-Datum wird TT.MM.JJJJ');
ok(DateDisplay::formatDateDe('2026-04-03 00:30:00') === '03.04.2026', 'Zeit am Datum verschiebt den Kalendertag nicht');
ok(DateDisplay::formatDateDe('2026-04-03T23:30:00Z') === '03.04.2026', 'Offset am Datum verschiebt den Kalendertag nicht');
ok(DateDisplay::formatDateDe('') === '', 'leeres Datum bleibt leer');
ok(DateDisplay::formatDateDe(null) === '', 'fehlendes Datum bleibt leer');
ok(DateDisplay::formatDateDe('0000-00-00') === '', 'Null-Datum bleibt leer');
ok(DateDisplay::formatDateDe('31.02.2026') === '', 'unmögliches Datum bleibt leer, kein heutiger Tag');
ok(DateDisplay::formatDateDe('nicht-ein-datum') === '', 'unlesbares Datum bleibt leer');
ok(View::formatDateDe('2026-04-03') === '03.04.2026', 'View reicht den Kalendertag durch');

ok(DateDisplay::formatDateTimeDe('2026-04-03 11:40:00') === '03.04.2026 11:40', 'Zeitstempel ohne Sekunden');
ok(DateDisplay::formatDateTimeDe('2026-04-03 11:40:59') === '03.04.2026 11:40', 'Sekunden fallen weg');
ok(DateDisplay::formatDateTimeDe('2026-04-03') === '03.04.2026', 'reines Datum bekommt keine erfundene Uhrzeit');
ok(DateDisplay::formatDateTimeDe('') === '', 'leerer Zeitstempel bleibt leer');
ok(DateDisplay::formatDateTimeDe('kaputt') === '', 'unlesbarer Zeitstempel bleibt leer');
ok(View::formatDateTimeDe('2026-04-03 11:40:00') === '03.04.2026 11:40', 'View reicht den Zeitstempel durch');

DateDisplay::setDisplayTimezone('America/New_York');
ok(DateDisplay::formatDateDe('2026-04-03') === '03.04.2026', 'andere Zeitzone lässt den Kalendertag stehen');
ok(
    DateDisplay::formatDateTimeDe('2026-04-03 00:30:00') === '02.04.2026 18:30',
    'Zeitstempel folgt der Anzeige-Zeitzone'
);
ok(
    DateDisplay::formatDateTimeDe('2026-04-03T00:30:00+02:00', 'UTC') === '02.04.2026 22:30',
    'Offset wird in die gewünschte Anzeige-Zeitzone gerechnet'
);
DateDisplay::setDisplayTimezone(null);
ok(DateDisplay::displayTimezone() === 'Europe/Berlin', 'Standard-Zeitzone wieder Europe/Berlin');

ok(DateDisplay::parseDateDe('03.04.2026') === '2026-04-03', 'TT.MM.JJJJ wird ISO');
ok(DateDisplay::parseDateDe('3.4.2026') === '2026-04-03', 'Datum ohne führende Null bleibt eindeutig');
ok(DateDisplay::parseDateDe('2026-04-03') === '2026-04-03', 'ISO-Eingabe bleibt ISO');
ok(DateDisplay::parseDateDe('03.04.2026 11:40') === '2026-04-03', 'Uhrzeit am Datum ändert den Kalendertag nicht');
ok(DateDisplay::parseDateDe('04/03/2026') === null, 'Schrägstrich wird abgelehnt');
ok(DateDisplay::parseDateDe('04-03-2026') === null, 'Bindestrich in US-Nähe wird abgelehnt');
ok(DateDisplay::parseDateDe('03.04.26') === null, 'zweistelliges Jahr wird abgelehnt');
ok(DateDisplay::parseDateDe('31.02.2026') === null, 'unmögliches Datum wird abgelehnt');
ok(DateDisplay::parseDateDe('') === null, 'leere Eingabe wird nicht geraten');
ok(View::parseDateDe('03.04.2026') === '2026-04-03', 'View reicht die Rückwandlung durch');

ok(DateDisplay::parseDateTimeDe('03.04.2026 11:40') === '2026-04-03 11:40:00', 'deutsche Uhrzeit wird ISO');
ok(DateDisplay::parseDateTimeDe('03.04.2026') === '2026-04-03 00:00:00', 'reines Datum wird Mitternacht');
ok(DateDisplay::parseDateTimeDe('04/03/2026 11:40') === null, 'Schrägstrich mit Uhrzeit wird abgelehnt');
ok(DateDisplay::parseDateTimeDe('2026-04-03 11:40:00') === '2026-04-03 11:40:00', 'ISO-Zeitstempel bleibt speicherbar');

$roundTrip = DateDisplay::parseDateDe(DateDisplay::formatDateDe('2026-12-01'));
ok($roundTrip === '2026-12-01', 'Anzeige und Parse bleiben umkehrbar');

echo "Fertig.\n";
