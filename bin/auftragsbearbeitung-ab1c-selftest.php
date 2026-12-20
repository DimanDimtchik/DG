<?php
declare(strict_types=1);

/**
 * AB1c — Menü und Zugang. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab1c-selftest.php
 */
require_once dirname(__DIR__) . '/bootstrap.php';

function assertAb1c(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

/**
 * @param list<array{slug?: string}>|null $section
 */
function ab1cHasSlug(?array $section, string $slug): bool
{
    if ($section === null) {
        return false;
    }
    foreach ($section['items'] as $item) {
        if (($item['slug'] ?? '') === $slug) {
            return true;
        }
    }

    return false;
}

$adminRole = (string) App::config('roles.admin', 'administrator');
$employeeRole = (string) App::config('roles.employee', 'dg_eigenmitarbeiter');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$staff = new User(2, 'mitarbeiter', 'Mitarbeiter', '', [$employeeRole], true);

assertAb1c(RoleResolver::isAdmin($admin), 'Testnutzer ist Administrator');
assertAb1c(!DepartmentAccess::canAccessModule($staff, 'auftragsbearbeitung'), 'Mitarbeiter ohne Recht');

assertAb1c(
    !MenuRegistry::auftraegeAccessAllowed(false, $admin),
    'Schalter aus: auch Administrator hat keinen Zugang'
);
if (!OrderFulfillmentSettings::isEnabled()) {
    assertAb1c(
        !MenuRegistry::canAccess($admin, 'auftraege'),
        'Schalter aus: Seite Aufträge ist zu'
    );
    assertAb1c(
        !ab1cHasSlug(MenuRegistry::dienstleistungenSection($admin), 'auftraege'),
        'Schalter aus: Menü Aufträge fehlt'
    );
} else {
    assertAb1c(
        MenuRegistry::canAccess($admin, 'auftraege'),
        'Schalter an: Administrator erreicht die Seite'
    );
    assertAb1c(
        ab1cHasSlug(MenuRegistry::dienstleistungenSection($admin), 'auftraege'),
        'Schalter an: Menü Aufträge ist sichtbar'
    );
    assertAb1c(
        !MenuRegistry::canAccess($staff, 'auftraege'),
        'Schalter an ohne Recht: Seite bleibt zu'
    );
}

assertAb1c(
    !MenuRegistry::auftraegeAccessAllowed(true, $staff),
    'Schalter an ohne Recht: kein Zugriff'
);
assertAb1c(
    MenuRegistry::auftraegeAccessAllowed(true, $admin),
    'Schalter an mit Recht: Zugang offen'
);

$adminSection = MenuRegistry::dienstleistungenSection($admin);
assertAb1c(
    ab1cHasSlug($adminSection, 'dienstleistungen-auftraege'),
    'Beleg-Einstieg Auftrag/Angebot bleibt'
);
$voucherHref = '';
$voucherLabel = '';
foreach (($adminSection['items'] ?? []) as $item) {
    if (($item['slug'] ?? '') === 'dienstleistungen-auftraege') {
        $voucherHref = (string) ($item['href'] ?? '');
        $voucherLabel = (string) ($item['label'] ?? '');
    }
}
assertAb1c($voucherLabel === 'Auftrag/Angebot', 'Beleg-Einstieg behält die Bezeichnung Auftrag/Angebot');
assertAb1c(
    $voucherHref === '/app?page=buchhaltung-belege&focus=dienstleistungen',
    'Beleg-Einstieg bleibt die Belegliste'
);
assertAb1c(
    MenuRegistry::canAccess($admin, 'buchhaltung-belege'),
    'Belegliste bleibt für die Buchhaltung erreichbar'
);

$descriptions = MenuRegistry::moduleDescriptions();
assertAb1c(
    str_contains((string) ($descriptions['auftraege'] ?? ''), 'Aufträge'),
    'Kurztext für Aufträge ist gesetzt'
);
assertAb1c(
    ($descriptions['dienstleistungen-auftraege'] ?? '') === 'Angebote und Aufträge für Dienstleistungen erfassen und verfolgen.',
    'Kurztext Auftrag/Angebot bleibt'
);

$view = (string) file_get_contents(DG_ROOT . '/views/modules/auftraege.php');
assertAb1c(str_contains($view, 'class="dg-wrap"'), 'Zugangseite nutzt dg-wrap');
assertAb1c(str_contains($view, 'dg-page-title'), 'Zugangseite nutzt dg-page-title');
assertAb1c(str_contains($view, 'Die Liste folgt.'), 'Zugangseite sagt, dass die Liste folgt');
assertAb1c(!str_contains($view, 'dg-table'), 'Zugangseite zeigt keine Vorgangsliste');
assertAb1c(!preg_match('/\bAB1[a-c]?\b/', $view), 'Zugangseite ohne Plan-Codes');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertAb1c(
    str_contains($index, "\$page === 'auftraege' && MenuRegistry::canAccess(\$user, 'auftraege')"),
    'Routing öffnet Aufträge nur mit Zugang'
);
assertAb1c(
    str_contains($index, "modules/auftraege"),
    'Routing bindet die Zugangseite ein'
);
assertAb1c(
    preg_match("/\\\$page === 'auftraege'\\) \\{\\s*header\\('Location: \\/app'/s", $index) === 1,
    'Ohne Zugang geht es zurück, ohne Teilmaske'
);

$layout = (string) file_get_contents(DG_ROOT . '/views/layout/app.php');
assertAb1c(
    str_contains($layout, "\$item['slug'] === 'auftraege' && \$page === 'auftraege'"),
    'Menüpunkt Aufträge wird aktiv markiert'
);
assertAb1c(
    str_contains($layout, "dienstleistungen-auftraege"),
    'Aktiver Beleg-Einstieg bleibt'
);

echo "AB1c Selftest bestanden.\n";
