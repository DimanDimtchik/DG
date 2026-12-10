<?php
declare(strict_types=1);

/**
 * Selftest: Kalender CRM-Benutzer-Auswahl nur Staff + noch nicht verknüpft.
 *
 * Run: php bin/calendar-linkable-users-selftest.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/autoload.php';

function assertClu(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
    echo "OK: $msg\n";
}

$repo = file_get_contents($root . '/src/Calendar/CalendarStaffRepository.php');
assertClu(is_string($repo) && $repo !== '', 'CalendarStaffRepository lesbar');
assertClu(str_contains($repo, 'RoleResolver::isStaff'), 'linkableUsers filtert auf isStaff');
assertClu(
    (bool) preg_match('/function linkableUsers\(int \$forEmployeeId = 0\): array/', $repo),
    'linkableUsers akzeptiert forEmployeeId'
);
assertClu(str_contains($repo, 'Nur CRM-Benutzer mit Mitarbeiter-Markierung oder Admin-Rolle'), 'saveEmployee validiert Staff');

$js = file_get_contents($root . '/assets/js/settings-calendar-team.js');
assertClu(is_string($js) && str_contains($js, 'resetUserSelect'), 'JS setzt Benutzerliste beim Abbrechen zurück');
assertClu(str_contains($js, 'ensureUserOption(data.user_id'), 'JS stellt aktuellen Benutzer beim Bearbeiten sicher');

$view = file_get_contents($root . '/views/settings/tab-calendar-team.php');
assertClu(is_string($view) && str_contains($view, 'user_label'), 'Edit-Payload enthält user_label');
assertClu(
    str_contains($view, 'Noch keinem Kalender-Mitarbeiter zugeordnet')
        || str_contains($view, 'noch keinem Kalender-Mitarbeiter zugeordnet'),
    'Hinweistext an CRM-Benutzer-Feld'
);

echo "ALL_OK\n";
