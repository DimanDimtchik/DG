<?php
declare(strict_types=1);

/**
 * GT1 — Schalter, Menü und Zugang zum Zeitplan. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/zeitplan-gt1-selftest.php
 */
require_once dirname(__DIR__) . '/bootstrap.php';

function assertGt1(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

/**
 * @param list<array{slug?: string, label?: string}>|null $section
 */
function gt1Item(?array $section, string $slug): ?array
{
    if ($section === null) {
        return null;
    }
    foreach ($section['items'] as $item) {
        if (($item['slug'] ?? '') === $slug) {
            return $item;
        }
    }

    return null;
}

$defaults = OrderFulfillmentSettings::defaults();
assertGt1(($defaults['modules']['gantt'] ?? true) === false, 'Zeitplan Standard aus');
assertGt1(in_array('gantt', OrderFulfillmentSettings::MODULE_KEYS, true), 'Baustein Zeitplan ist bekannt');
assertGt1((OrderFulfillmentSettings::moduleLabels()['gantt'] ?? '') === 'Zeitplan', 'Sichtbarer Name Zeitplan');

$missing = OrderFulfillmentSettings::normalize([]);
assertGt1(($missing['modules']['gantt'] ?? true) === false, 'Fehlender Baustein bleibt aus');
assertGt1($missing['enabled'] === false, 'Fehlender Hauptswitch bleibt aus');

$saved = OrderFulfillmentSettings::storedFromPost([
    'enabled' => '1',
    'modules' => [
        'gantt' => '1',
        'stats' => '1',
    ],
]);
assertGt1(($saved['modules']['gantt'] ?? false) === true, 'Speichern hält den Zeitplan');
assertGt1(($saved['modules']['board'] ?? true) === false, 'Nicht gesetzter Baustein bleibt aus');
assertGt1(($saved['modules']['stats'] ?? false) === true, 'Speichern hält die Auswertung');

$roundtrip = OrderFulfillmentSettings::normalize($saved);
assertGt1(($roundtrip['modules']['gantt'] ?? false) === true, 'Gespeicherter Zeitplan bleibt an');

$kept = OrderFulfillmentSettings::storedFromPost(
    ['enabled' => '1', 'modules' => ['stats' => '1']],
    ['modules' => ['gantt' => true, 'board' => true]]
);
assertGt1(($kept['modules']['gantt'] ?? true) === false, 'Abgewählter Zeitplan wird aus');
assertGt1(($kept['modules']['board'] ?? true) === false, 'Abgewähltes Board bleibt aus');

$off = OrderFulfillmentSettings::storedFromPost(['modules' => ['gantt' => '1']]);
assertGt1($off['enabled'] === false, 'Ohne Hauptswitch bleibt der Schalter aus');
assertGt1(($off['modules']['gantt'] ?? false) === true, 'Bausteinwahl bleibt gespeichert, auch wenn der Schalter aus ist');

$adminRole = (string) App::config('roles.admin', 'administrator');
$employeeRole = (string) App::config('roles.employee', 'dg_eigenmitarbeiter');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$staff = new User(2, 'mitarbeiter', 'Mitarbeiter', '', [$employeeRole], true);

assertGt1(RoleResolver::isAdmin($admin), 'Testnutzer ist Administrator');
assertGt1(!DepartmentAccess::canAccessModule($staff, 'auftragsbearbeitung'), 'Mitarbeiter ohne Recht');

assertGt1(
    !MenuRegistry::auftraegeZeitplanAccessAllowed(false, true, $admin),
    'Hauptswitch aus: auch Administrator hat keinen Zugang'
);
assertGt1(
    !MenuRegistry::auftraegeZeitplanAccessAllowed(true, false, $admin),
    'Baustein aus: auch Administrator hat keinen Zugang'
);
assertGt1(
    !MenuRegistry::auftraegeZeitplanAccessAllowed(true, true, $staff),
    'Baustein an ohne Recht: kein Zugriff'
);
assertGt1(
    MenuRegistry::auftraegeZeitplanAccessAllowed(true, true, $admin),
    'Hauptswitch, Baustein und Recht: Zugang offen'
);

$ganttOn = OrderFulfillmentSettings::moduleEnabled('gantt');
$coreOn = OrderFulfillmentSettings::isEnabled();
if (!$ganttOn) {
    assertGt1(
        !MenuRegistry::canAccess($admin, 'auftraege-zeitplan'),
        'Baustein aus: Seite Zeitplan ist zu'
    );
    assertGt1(
        gt1Item(MenuRegistry::dienstleistungenSection($admin), 'auftraege-zeitplan') === null,
        'Baustein aus: Menü Zeitplan fehlt'
    );
} else {
    assertGt1($coreOn, 'Baustein an setzt den Hauptswitch voraus');
    assertGt1(
        MenuRegistry::canAccess($admin, 'auftraege-zeitplan'),
        'Baustein an: Administrator erreicht die Seite'
    );
    $menuItem = gt1Item(MenuRegistry::dienstleistungenSection($admin), 'auftraege-zeitplan');
    assertGt1($menuItem !== null, 'Baustein an: Menü Zeitplan ist sichtbar');
    assertGt1(($menuItem['label'] ?? '') === 'Zeitplan', 'Menü zeigt den Namen Zeitplan');
    assertGt1(
        !MenuRegistry::canAccess($staff, 'auftraege-zeitplan'),
        'Baustein an ohne Recht: Seite bleibt zu'
    );
}

assertGt1(
    gt1Item(MenuRegistry::dienstleistungenSection($admin), 'dienstleistungen-auftraege') !== null,
    'Beleg-Einstieg Auftrag/Angebot bleibt'
);

$descriptions = MenuRegistry::moduleDescriptions();
assertGt1(
    str_contains((string) ($descriptions['auftraege-zeitplan'] ?? ''), 'Zeitplan')
        || str_contains((string) ($descriptions['auftraege-zeitplan'] ?? ''), 'Zeitachse'),
    'Kurztext für den Zeitplan ist gesetzt'
);

$view = (string) file_get_contents(DG_ROOT . '/views/modules/auftraege-zeitplan.php');
assertGt1(str_contains($view, 'CrmAppScreen::make'), 'Seite nutzt die Seiten-Schale');
assertGt1(str_contains($view, ')->render();'), 'Seite zeichnet die Schale');
assertGt1(str_contains($view, 'Zeitplan'), 'Seite trägt den Namen Zeitplan');
assertGt1(!str_contains($view, 'dg-gantt'), 'Noch kein Diagramm');
assertGt1(!preg_match('/\bGT\d/', $view), 'Seite ohne Plan-Codes');
assertGt1(!str_contains($view, 'ensureForVoucher') && !str_contains($view, 'listJobs'), 'Seite liest und schreibt keine Vorgänge');

$settingsView = (string) file_get_contents(DG_ROOT . '/views/settings/tab-order-fulfillment.php');
assertGt1(str_contains($settingsView, 'moduleLabels()'), 'Einstellungen lesen die Bausteinnamen');
assertGt1(!preg_match('/\bGT\d/', $settingsView), 'Einstellungen ohne Plan-Codes');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertGt1(
    str_contains($index, "\$page === 'auftraege-zeitplan' && MenuRegistry::canAccess(\$user, 'auftraege-zeitplan')"),
    'Routing öffnet den Zeitplan nur mit Zugang'
);
assertGt1(str_contains($index, 'modules/auftraege-zeitplan'), 'Routing bindet die Zeitplan-Seite ein');
assertGt1(
    preg_match("/\\\$page === 'auftraege-zeitplan'\\) \\{\\s*header\\('Location: \\/app'/s", $index) === 1,
    'Ohne Zugang geht es zurück, ohne Teilmaske'
);
assertGt1(
    !preg_match("/auftraege-zeitplan[\\s\\S]{0,500}(ensureMissingHeads|listJobs|ensureForVoucher)/", $index),
    'Routing lädt für den Zeitplan noch keine Vorgänge'
);

$menu = (string) file_get_contents(DG_ROOT . '/src/Menu/MenuRegistry.php');
assertGt1(str_contains($menu, "canAccess(\$user, 'auftraege-zeitplan')"), 'Menü Zeitplan nur mit Zugang');
assertGt1(str_contains($menu, "moduleEnabled('gantt')"), 'Zugang prüft den Baustein Zeitplan');

$layout = (string) file_get_contents(DG_ROOT . '/views/layout/app.php');
assertGt1(
    str_contains($layout, "\$item['slug'] === 'auftraege-zeitplan' && \$page === 'auftraege-zeitplan'"),
    'Menüpunkt Zeitplan wird aktiv markiert'
);

$registry = (string) file_get_contents(DG_ROOT . '/src/Ui/crm-page-registry-pages.php');
assertGt1(str_contains($registry, "register('auftraege-zeitplan'"), 'Zeitplan ist als Seite registriert');

echo "GT1 Selftest bestanden.\n";
