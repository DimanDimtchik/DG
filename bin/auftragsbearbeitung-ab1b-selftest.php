<?php
declare(strict_types=1);

/**
 * AB1b — Recht auftragsbearbeitung. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab1b-selftest.php
 */
require_once dirname(__DIR__) . '/bootstrap.php';

function assertAb1b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertAb1b(
    (DepartmentAccess::MODULE_LABELS['auftragsbearbeitung'] ?? '') === 'Auftragsbearbeitung',
    'Modul Auftragsbearbeitung ist in den Abteilungsrechten benannt'
);
assertAb1b(
    (DepartmentAccess::defaultModules()['auftragsbearbeitung'] ?? '') === 'none',
    'Standard ist kein Zugriff'
);

$sanitized = DepartmentAccess::sanitizeModules([]);
assertAb1b(
    ($sanitized['auftragsbearbeitung'] ?? '') === 'none',
    'Fehlender Schlüssel bleibt kein Zugriff'
);

$unknownKeptOut = DepartmentAccess::sanitizeModules([
    'auftragsbearbeitung' => 'full',
    'unbekanntes_modul' => 'full',
]);
assertAb1b(
    ($unknownKeptOut['auftragsbearbeitung'] ?? '') === 'full',
    'Gespeichertes volles Recht bleibt erhalten'
);
assertAb1b(
    !array_key_exists('unbekanntes_modul', $unknownKeptOut),
    'Unbekannter Schlüssel wird nicht übernommen'
);

$adminRole = (string) App::config('roles.admin', 'administrator');
$employeeRole = (string) App::config('roles.employee', 'dg_eigenmitarbeiter');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$staff = new User(2, 'mitarbeiter', 'Mitarbeiter', '', [$employeeRole], true);

assertAb1b(RoleResolver::isAdmin($admin), 'Testnutzer ist Administrator');
assertAb1b(!RoleResolver::isAdmin($staff), 'Testnutzer ohne Adminrolle');
assertAb1b(
    DepartmentAccess::moduleLevel($admin, 'auftragsbearbeitung') === 'full',
    'Administrator hat volles Recht'
);
assertAb1b(
    DepartmentAccess::moduleLevel($staff, 'unbekanntes_modul') === 'none',
    'Unbekannter Schlüssel bleibt kein Zugriff'
);
assertAb1b(
    DepartmentAccess::moduleLevel($staff, 'auftragsbearbeitung') === 'none',
    'Mitarbeiter ohne eigenes Recht hat keinen Zugriff'
);
assertAb1b(
    !DepartmentAccess::canAccessModule($staff, 'auftragsbearbeitung'),
    'Ohne Recht bleibt das Modul zu'
);
assertAb1b(
    DepartmentAccess::canAccessModule($admin, 'auftragsbearbeitung'),
    'Administrator darf das Modul sehen'
);

$departmentsView = (string) file_get_contents(DG_ROOT . '/views/settings/tab-departments.php');
assertAb1b(
    str_contains($departmentsView, 'DepartmentAccess::MODULE_LABELS'),
    'Abteilungsseite liest die Modulnamen'
);
assertAb1b(
    !str_contains($departmentsView, 'auftragsbearbeitung'),
    'Abteilungsseite braucht keine eigene Maske'
);

$menu = (string) file_get_contents(DG_ROOT . '/src/Menu/MenuRegistry.php');
assertAb1b(!str_contains($menu, 'auftragsbearbeitung'), 'Menü bleibt in dieser ID unverändert');
assertAb1b(
    str_contains($menu, 'dienstleistungen-auftraege'),
    'Beleg-Einstieg Auftrag/Angebot bleibt'
);

echo "AB1b Selftest bestanden.\n";
