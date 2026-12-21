<?php
declare(strict_types=1);

/** DF5: übrige CRM-Anzeige deutsch, Speicherung bleibt ISO. */
require dirname(__DIR__) . '/bootstrap.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

ok(DateDisplay::formatDateDe('2026-04-03') === '03.04.2026', 'Kalendertag wird TT.MM.JJJJ');
ok(DateDisplay::formatDateTimeDe('2026-04-03 11:40:59') === '03.04.2026 11:40', 'Zeitstempel wird TT.MM.JJJJ HH:MM');
ok(DateDisplay::formatDateDeLabel('') === '—', 'leeres Datum bleibt Strich');
ok(EmploymentContractContext::formatDateDe('2026-04-03') === '03.04.2026', 'HR-Ereignis nutzt den zentralen Helfer');
ok(NumberRangeHistory::formatDateTime('2026-04-03 11:40:59') === '03.04.2026 11:40', 'Nummernkreis-Historie nutzt den zentralen Helfer');
ok(CalendarWorkingHoursRepository::formatDate('2026-04-03') === '03.04.2026', 'Arbeitszeitbeginn nutzt den zentralen Helfer');
ok(EmployeeData::retentionUntil(['retention_until' => '2036-04-03']) === '03.04.2036', 'Löschfrist bleibt TT.MM.JJJJ');

$detail = EmployeeData::detailFields(['birth_date' => '1990-01-02']);
$birth = '';
foreach ($detail as $field) {
    if (($field['label'] ?? '') === 'Geburtsdatum') {
        $birth = (string) ($field['value'] ?? '');
    }
}
ok($birth === '02.01.1990', 'Mitarbeiter-Detail zeigt das Geburtsdatum deutsch');

$views = [
    'views/modules/bilder.php' => ['formatDateTimeDeLabel', 'used_from'],
    'views/modules/bilder-edit.php' => ['formatDateTimeDeLabel', 'uploaded_at'],
    'views/modules/dokumentenverfasser.php' => ['formatDateTimeDeLabel', 'updated_at'],
    'views/modules/dokumentenverfasser-form.php' => ['formatDateTimeDeLabel', 'created_at'],
    'views/modules/hr-bewerber.php' => ['formatDateTimeDeLabel', 'updated_at'],
    'views/modules/hr-bewerber-form.php' => ['formatDateTimeDeLabel', 'created_at'],
    'views/modules/hr-stelle-form.php' => ['formatDateTimeDeLabel', 'created_at'],
    'views/modules/kontakte-form.php' => ['formatDateTimeDeLabel', 'email_existence_checked_at'],
    'views/partials/staff-access-invite.php' => ['formatDateTimeDeLabel', 'created_at'],
    'views/modules/lager.php' => ['formatDateDeLabel', 'movement_date', 'inventory_date', 'closed_at'],
    'views/modules/zeiterfassung-urlaub.php' => ['formatDateDeLabel', 'date_from', 'last_reminder_sent_at'],
    'views/modules/zeiterfassung-abwesenheit.php' => ['formatDateDeLabel', 'date_from'],
    'views/modules/zeiterfassung-konto.php' => ['formatDateDeLabel', 'accrued_date', 'work_date', 'created_at'],
    'views/modules/zeiterfassung-lohnexport.php' => ['formatDateTimeDeLabel', 'created_at'],
    'views/modules/zeiterfassung-kiosk.php' => ['formatDateTimeDeLabel', 'requested_at'],
    'views/modules/lohn-auswertungen.php' => ['formatDateTimeDeLabel', 'created_at'],
    'views/modules/lohn-monatslauf.php' => ['formatDateTimeDeLabel', 'created_at'],
    'views/modules/lohn-beitragstabellen.php' => ['formatDateDeLabel', 'valid_from'],
    'views/modules/kichel-protokoll.php' => ['formatDateTimeDeLabel', 'created_at'],
    'views/modules/sicherheitsprotokoll.php' => ['formatDateTimeDeLabel', 'created_at'],
    'views/modules/telefon.php' => ['formatDateTimeDeLabel', 'started_at'],
    'views/modules/reklamation-form.php' => ['formatDateTimeDeLabel', 'created_at'],
    'views/modules/videos.php' => ['formatDateTimeDeLabel', 'created_at'],
    'views/modules/rezeptur-maschinen.php' => ['formatDateTimeDeLabel', 'starts_at', 'performed_at'],
    'views/settings/tab-backup.php' => ['formatDateTimeDeLabel', 'formatDateDeLabel'],
    'views/settings/tab-calendar-team.php' => ['formatDateDeLabel', 'start_date'],
    'views/settings/tab-recruiting-privacy.php' => ['formatDateTimeDeLabel', 'dsb_signed_off_at'],
    'views/modules/auftrag.php' => ['formatDateDeLabel', 'formatDateTimeDeLabel'],
];
foreach ($views as $relative => $needles) {
    $source = (string) file_get_contents(DG_ROOT . '/' . $relative);
    foreach ($needles as $needle) {
        ok(str_contains($source, $needle), $relative . ' enthält ' . $needle);
    }
}

$rawDisplays = [
    'views/modules/bilder.php' => [
        "View::escape((string) \$usage['used_from'])",
    ],
    'views/modules/bilder-edit.php' => [
        "View::escape((string) (\$mediaItem['uploaded_at'] ?? ''))",
    ],
    'views/modules/dokumentenverfasser.php' => [
        "View::escape((string) (\$row['updated_at'] ?? ''))",
    ],
    'views/modules/hr-bewerber.php' => [
        "View::escape((string) (\$row['updated_at'] ?? ''))",
    ],
    'views/modules/lager.php' => [
        "View::escape((string) (\$mov['movement_date'] ?? ''))",
        "View::escape((string) (\$inv['inventory_date'] ?? ''))",
    ],
    'views/modules/zeiterfassung-urlaub.php' => [
        "View::escape((string) (\$row['date_from'] ?? ''))",
    ],
    'views/modules/kichel-protokoll.php' => [
        "View::escape((string) (\$row['created_at'] ?? ''))",
    ],
    'views/modules/sicherheitsprotokoll.php' => [
        "View::escape((string) (\$entry['created_at'] ?? ''))",
    ],
    'views/modules/telefon.php' => [
        "View::escape((string) (\$row['started_at'] ?? ''))",
    ],
    'views/settings/tab-backup.php' => [
        "<code><?= View::escape((string) (\$backup['date'] ?? '')) ?></code>",
    ],
    'views/settings/tab-calendar-team.php' => [
        "View::escape((string) \$absence['start_date'])",
    ],
];
foreach ($rawDisplays as $relative => $needles) {
    $source = (string) file_get_contents(DG_ROOT . '/' . $relative);
    foreach ($needles as $needle) {
        ok(!str_contains($source, $needle), $relative . ' zeigt den Rohwert nicht mehr');
    }
}

$material = (string) file_get_contents(DG_ROOT . '/src/Order/OrderJobMaterialService.php');
ok(str_contains($material, 'DateDisplay::formatDateDeLabel'), 'Materialzeile zeigt das Bewegungsdatum deutsch');

$month = (string) file_get_contents(DG_ROOT . '/src/TimeTracking/TimeMonthReportService.php');
ok(str_contains($month, 'DateDisplay::formatDateDeLabel($date)'), 'Monatsbericht zeigt den Tag deutsch');
ok(str_contains($month, "'date' => \$date"), 'Monatsbericht behält das ISO-Datum intern');

$rateHelp = (string) file_get_contents(DG_ROOT . '/views/modules/lohn-beitragstabellen.php');
ok(str_contains($rateHelp, 'valid_from,JJJJ-MM-TT'), 'CSV-Import der Beitragstabelle bleibt Maschinenformat');

echo "Fertig.\n";
