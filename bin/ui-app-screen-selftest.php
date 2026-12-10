<?php
declare(strict_types=1);

/**
 * Guard: CRM App-Page-Foundation (Screen / Akkordeon / TableSort).
 *
 * Usage: php bin/ui-app-screen-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';
require_once DG_ROOT . '/src/Ui/crm-page-registry-pages.php';

function assertAppScreen(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$autoload = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
foreach ([
    'TableSort',
    'CrmAppSection',
    'CrmAppScreen',
    'CrmAppPageLayout',
    'CrmDataTable',
    'CrmPageRegistry',
] as $class) {
    assertAppScreen(str_contains($autoload, $class . '.php'), "Autoload {$class}");
    assertAppScreen(class_exists($class), "{$class} ladbar");
}

assertAppScreen(CrmAppPageLayout::ACCORDION_MIN_SECTIONS === 2, 'Akkordeon-Schwelle = 2');
assertAppScreen(!CrmAppPageLayout::shouldUseAccordion(0), '0 Abschnitte: kein Akkordeon');
assertAppScreen(!CrmAppPageLayout::shouldUseAccordion(1), '1 Abschnitt: kein Akkordeon');
assertAppScreen(CrmAppPageLayout::shouldUseAccordion(2), '2 Abschnitte: Akkordeon');
assertAppScreen(CrmAppPageLayout::shouldUseAccordion(3), '3 Abschnitte: Akkordeon');

$sort = TableSort::fromRequest(
    ['name', 'code'],
    '/app?page=demo',
    ['role' => 'kunde'],
    ['sort' => 'name', 'dir' => 'asc']
);
assertAppScreen($sort->column() === 'name', 'fromRequest sort=name');
assertAppScreen($sort->dir() === 'asc', 'fromRequest dir=asc');
assertAppScreen($sort->ariaSort('name') === 'ascending', 'aria ascending');
assertAppScreen($sort->ariaSort('code') === null, 'aria andere Spalte null');

$toggle = $sort->columnUrl('name');
assertAppScreen(str_contains($toggle, 'sort=name'), 'Toggle behält Spalte');
assertAppScreen(str_contains($toggle, 'dir=desc'), 'Toggle asc→desc');
assertAppScreen(str_contains($toggle, 'role=kunde'), 'Toggle behält Filter');

$other = $sort->columnUrl('code');
assertAppScreen(str_contains($other, 'sort=code') && str_contains($other, 'dir=asc'), 'Neue Spalte startet asc');

$preserve = $sort->preserveUrl(['s' => 'test']);
assertAppScreen(str_contains($preserve, 'sort=name') && str_contains($preserve, 's=test'), 'preserveUrl');

assertAppScreen(TableSort::normalizeColumn('evil', ['name']) === '', 'Whitelist blockiert');
assertAppScreen(TableSort::normalizeDir('DESC') === 'desc', 'normalizeDir DESC');
assertAppScreen(TableSort::normalizeDir('x') === 'asc', 'normalizeDir Fallback asc');

assertAppScreen(TableSort::naturalCompare('KTR9', 'KTR10') < 0, 'natural KTR9 < KTR10');
assertAppScreen(TableSort::naturalCompare('2', '10') < 0, 'natural 2 < 10');

$orderDefault = TableSort::sqlOrderClause('', 'asc', ['name' => 'display_name'], 'ORDER BY id DESC');
assertAppScreen($orderDefault === 'ORDER BY id DESC', 'sqlOrderClause Default');
$orderName = TableSort::sqlOrderClause('name', 'desc', ['name' => 'display_name'], 'ORDER BY id DESC');
assertAppScreen($orderName === 'ORDER BY display_name DESC', 'sqlOrderClause Whitelist');
$orderEvil = TableSort::sqlOrderClause('name', 'asc', ['name' => 'id; DROP'], 'ORDER BY id DESC');
assertAppScreen($orderEvil === 'ORDER BY id DESC', 'sqlOrderClause blockiert Injection');
$orderQual = TableSort::sqlOrderClause('updated', 'asc', ['updated' => 'a.updated_at'], 'ORDER BY id DESC');
assertAppScreen($orderQual === 'ORDER BY a.updated_at ASC', 'sqlOrderClause qualifizierter Name');

assertAppScreen(is_readable(DG_ROOT . '/src/Ui/crm-page-registry-pages.php'), 'Registry-Pages-Datei');
assertAppScreen(CrmPageRegistry::has('kontakte'), 'Registry kontakte registriert');
assertAppScreen(CrmPageRegistry::has('artikel-leistungen'), 'Registry artikel-leistungen');

$rows = [
    ['id' => 2, 'name' => 'B', 'code' => '10'],
    ['id' => 1, 'name' => 'A', 'code' => '2'],
];
$sorted = (new TableSort(['name', 'code'], '/app?page=x', 'name', 'asc'))->sortRows(
    $rows,
    ['name' => 'string', 'code' => 'natural']
);
assertAppScreen(($sorted[0]['name'] ?? '') === 'A', 'sortRows string asc');

$sortedNat = (new TableSort(['name', 'code'], '/app?page=x', 'code', 'asc'))->sortRows(
    $rows,
    ['name' => 'string', 'code' => 'natural']
);
assertAppScreen(($sortedNat[0]['code'] ?? '') === '2', 'sortRows natural asc');

$screenOne = CrmAppScreen::make('demo', 'Demo', '', [
    CrmAppSection::make('list', 'Liste', static function (): void {
    }),
]);
assertAppScreen(!$screenOne->useAccordion(), 'Screen 1 Section: kein Akkordeon');

$screenTwo = $screenOne->withSection(CrmAppSection::make('import', 'Import'));
assertAppScreen($screenTwo->useAccordion(), 'Screen 2 Sections: Akkordeon');
assertAppScreen($screenTwo->sectionCount() === 2, 'sectionCount = 2');

CrmPageRegistry::reset();
CrmPageRegistry::register('demo', [
    'title' => 'Demo-Seite',
    'module' => 'demo',
    'screen' => static function (array $ctx): CrmAppScreen {
        unset($ctx);

        return CrmAppScreen::make('demo', 'Demo-Seite');
    },
]);
assertAppScreen(CrmPageRegistry::has('demo'), 'Registry has demo');
assertAppScreen(CrmPageRegistry::title('demo') === 'Demo-Seite', 'Registry title');
$built = CrmPageRegistry::buildScreen('demo');
assertAppScreen($built instanceof CrmAppScreen && $built->title() === 'Demo-Seite', 'Registry buildScreen');
CrmPageRegistry::reset();

$katalog = (string) file_get_contents(DG_ROOT . '/docs/UI-KLASSENKATALOG.md');
assertAppScreen(str_contains($katalog, 'CrmAppScreen') || str_contains($katalog, 'dg-collapsible-form'), 'UI-Katalog erwähnt Foundation/Collapsible');

echo "\nui-app-screen-selftest: alle Checks OK\n";
