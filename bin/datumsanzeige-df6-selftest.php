<?php
declare(strict_types=1);

/** DF6: eindeutige Datums- und Uhrzeitwahl mit Vorschau. FiBu bleibt TT.MM.JJJJ. */
require dirname(__DIR__) . '/bootstrap.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

DateDisplay::setDateFormat(null);
DateDisplay::setTimeFormat(null);
DateDisplay::setDisplayTimezone(null);

ok(DateDisplay::formatDate('2026-04-03') === '03.04.2026', 'Standard bleibt TT.MM.JJJJ');
ok(DateDisplay::formatDateTime('2026-04-03 11:40:05') === '03.04.2026 11:40', 'Standard-Uhrzeit ohne Sekunden');
ok(DateDisplay::formatDateDe('2026-04-03') === '03.04.2026', 'FiBu-Helfer bleibt TT.MM.JJJJ');

DateDisplay::setDateFormat('j. F Y');
DateDisplay::setTimeFormat('H:i:s');
ok(DateDisplay::formatDate('2026-04-03') === '3. April 2026', 'Monatsname ist eindeutig');
ok(DateDisplay::formatDateTime('2026-04-03 11:40:05') === '3. April 2026 11:40:05', 'Uhrzeit mit Sekunden folgt der Wahl');
ok(DateDisplay::formatDateDe('2026-04-03') === '03.04.2026', 'FiBu ignoriert das Oberflächenformat');
ok(DateDisplay::formatDateTimeDe('2026-04-03 11:40:05', DateDisplay::DEFAULT_TIMEZONE) === '03.04.2026 11:40', 'FiBu-Zeitstempel bleibt TT.MM.JJJJ HH:MM');
ok(View::formatDateDeLabel('2026-04-03') === '03.04.2026', 'FiBu-Liste bleibt TT.MM.JJJJ');
ok(View::formatDateLabel('2026-04-03') === '3. April 2026', 'Oberfläche folgt der Wahl');

$rejected = false;
try {
    DateDisplay::setDateFormat('m/d/Y');
} catch (InvalidArgumentException) {
    $rejected = true;
}
ok($rejected, 'US-Format m/d/Y wird abgelehnt');
ok(DateDisplay::dateFormat() === 'j. F Y', 'abgelehntes Format ändert die Wahl nicht');

$rejectedSlash = false;
try {
    DateDisplaySettings::normalize(['date_format' => 'd/m/Y', 'time_format' => 'H:i', 'timezone' => 'Europe/Berlin'], true);
} catch (InvalidArgumentException) {
    $rejectedSlash = true;
}
ok($rejectedSlash, 'TT/MM wird beim Speichern abgelehnt');

$rejectedFree = false;
try {
    DateDisplaySettings::normalize(['date_format' => 'Y-m-d', 'time_format' => 'H:i', 'timezone' => 'Europe/Berlin'], true);
} catch (InvalidArgumentException) {
    $rejectedFree = true;
}
ok($rejectedFree, 'freies oder ISO-Format wird nicht als Oberflächenwahl angenommen');

$rejectedZone = false;
try {
    DateDisplaySettings::normalize(['date_format' => 'd.m.Y', 'time_format' => 'H:i', 'timezone' => 'Mars/Base'], true);
} catch (InvalidArgumentException) {
    $rejectedZone = true;
}
ok($rejectedZone, 'unbekannte Zeitzone wird abgelehnt');

DateDisplay::setDateFormat('d.m.Y');
DateDisplay::setTimeFormat('H:i');
DateDisplay::setDisplayTimezone('America/New_York');
ok(DateDisplay::formatDate('2026-04-03') === '03.04.2026', 'Zeitzone verschiebt den Kalendertag nicht');
ok(DateDisplay::formatDateTime('2026-04-03 00:30:00') === '02.04.2026 18:30', 'Oberflächen-Uhrzeit folgt der Anzeige-Zeitzone');
ok(DateDisplay::formatDateTimeDeLabel('2026-04-03 00:30:00') === '03.04.2026 00:30', 'FiBu-Zeitstempel bleibt Europe/Berlin');

$preview = DateDisplaySettings::preview('d. F Y', 'H:i', 'Europe/Berlin');
ok($preview['date'] === '03. April 2026', 'Vorschau zeigt die gewählte Datumsschreibweise');
ok($preview['datetime'] === '03. April 2026 11:40', 'Vorschau zeigt Datum und Uhrzeit');
ok(DateDisplay::dateFormat() === 'd.m.Y', 'Vorschau stellt das laufende Format wieder her');
ok(DateDisplay::displayTimezone() === 'America/New_York', 'Vorschau stellt die laufende Zeitzone wieder her');

DateDisplay::setDateFormat(null);
DateDisplay::setTimeFormat(null);
DateDisplay::setDisplayTimezone(null);

$tab = (string) file_get_contents(DG_ROOT . '/views/settings/tab-date-display.php');
ok(str_contains($tab, 'name="date_format"'), 'Einstellung bietet das Datumsformat');
ok(str_contains($tab, 'name="time_format"'), 'Einstellung bietet das Uhrzeitformat');
ok(str_contains($tab, 'name="timezone"'), 'Einstellung bietet die Zeitzone');
ok(str_contains($tab, 'dg-date-display-preview-date'), 'Einstellung zeigt die Vorschau');
ok(str_contains($tab, 'dg-form-actions'), 'Speichern steht in der Aktionszeile');
ok(!str_contains($tab, 'm/d/Y'), 'Einstellung bietet kein US-Format');
ok(!str_contains($tab, 'type="text"'), 'Einstellung hat kein freies Formatfeld');
ok(!str_contains($tab, 'Sprache'), 'Sprache gehört nicht in diese Einstellung');
ok(!str_contains($tab, 'DF6'), 'Endnutzer sieht keinen Plan-Code');

$registry = (string) file_get_contents(DG_ROOT . '/src/Settings/SettingsRegistry.php');
ok(str_contains($registry, "'datum-uhrzeit'"), 'Einstellungen haben den Reiter Datum und Uhrzeit');

$fibu = (string) file_get_contents(DG_ROOT . '/views/modules/buchhaltung-belege.php');
ok(str_contains($fibu, 'formatDateDeLabel'), 'Belegliste bleibt beim festen FiBu-Format');
ok(!str_contains($fibu, 'formatDateLabel('), 'Belegliste folgt nicht der Oberflächenwahl');

$post = (string) file_get_contents(DG_ROOT . '/views/modules/post.php');
ok(str_contains($post, 'formatDateTimeLabel'), 'Mail-Liste folgt der Oberflächenwahl');

$nav = SettingsRegistry::navigation();
ok(isset($nav['grundlagen']['tabs']['datum-uhrzeit']), 'Reiter liegt bei den Grundlagen');

echo "Fertig.\n";
