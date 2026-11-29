<?php
declare(strict_types=1);

/**
 * AP2c Guard: Pflicht/Validierung, Endnutzer-Texte, UI-Hinweise.
 *
 * Usage: php bin/article-properties-ap2c-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertAp2c(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$view = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp2c(str_contains($view, 'Felder mit * müssen ausgefüllt werden.'), 'Pflicht-Hinweis im Formular');
assertAp2c(str_contains($view, 'data-property-required'), 'Required-Markierung im Markup');
assertAp2c(str_contains($view, 'data-article-id'), 'Edit-Button hat data-article-id für Fehler-Reopen');
assertAp2c(str_contains($view, 'Merkmal-Gruppen'), 'Endnutzer-Text Merkmal-Gruppen');
assertAp2c(!preg_match('/\bAP[0-9]+\b/', $view), 'Keine Plan-Codes AP* in der View');
assertAp2c(!str_contains($view, 'Basisgruppen und optionalen Branchenpaketen'), 'Kein interner Plan-Hinweis mehr');

$js = (string) file_get_contents(DG_ROOT . '/assets/js/settings-calendar-articles.js');
assertAp2c(str_contains($js, 'edit_article'), 'JS öffnet Artikel nach Validierungsfehler');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertAp2c(str_contains($index, 'edit_article='), 'Redirect nach Save-Fehler behält Artikel');

$repo = (string) file_get_contents(DG_ROOT . '/src/Catalog/ArticlePropertyRepository.php');
assertAp2c(str_contains($repo, 'function validateValuesFromInput'), 'validateValuesFromInput vorhanden');

$articleRepo = (string) file_get_contents(DG_ROOT . '/src/Calendar/CalendarArticleRepository.php');
assertAp2c(
    str_contains($articleRepo, 'ArticlePropertyRepository::validateValuesFromInput'),
    'Validierung vor Artikel-Speichern'
);

if (!Database::isConfigured()) {
    echo "SKIP: Live-Validierung (keine DB-Konfiguration in dieser Umgebung)\n";
    exit(0);
}

MigrationRunner::runPending();
$suffix = 'ap2c_' . bin2hex(random_bytes(3));
$previouslyActive = [];
$groupId = 0;
$articleId = 0;
$propReq = 0;
$propDec = 0;

try {
    foreach (ArticlePropertyRepository::listGroups() as $existingGroup) {
        $gid = (int) ($existingGroup['id'] ?? 0);
        if ($gid > 0 && !empty($existingGroup['instance_active'])) {
            $previouslyActive[] = $gid;
            ArticlePropertyRepository::setGroupActive($gid, false);
        }
    }

    $groupId = ArticlePropertyRepository::saveGroup([
        'code' => $suffix . '_grp',
        'label' => 'Selftest AP2c',
    ]);
    $propReq = ArticlePropertyRepository::saveProperty([
        'group_id' => $groupId,
        'code' => 'herkunft',
        'label' => 'Herkunft',
        'data_type' => 'text',
        'is_required' => 1,
    ]);
    $propDec = ArticlePropertyRepository::saveProperty([
        'group_id' => $groupId,
        'code' => 'gewicht',
        'label' => 'Gewicht',
        'data_type' => 'decimal',
        'unit' => 'g',
        'min_value' => 1,
        'max_value' => 1000,
    ]);
    ArticlePropertyRepository::setGroupActive($groupId, true);

    $caught = false;
    try {
        ArticlePropertyRepository::validateValuesFromInput([
            'property_values_present' => '1',
            'property_values' => [
                $propReq => '',
                $propDec => '10',
            ],
        ]);
    } catch (InvalidArgumentException $e) {
        $caught = true;
        assertAp2c(str_contains($e->getMessage(), 'Herkunft'), 'Pflichtfehler nennt Feldlabel');
    }
    assertAp2c($caught, 'Leeres Pflichtfeld blockiert');

    $caught = false;
    try {
        ArticlePropertyRepository::validateValuesFromInput([
            'property_values_present' => '1',
            'property_values' => [
                $propReq => 'Brasilien',
                $propDec => '0,5',
            ],
        ]);
    } catch (InvalidArgumentException $e) {
        $caught = true;
        assertAp2c(str_contains($e->getMessage(), 'mindestens'), 'Min-Grenze greift');
    }
    assertAp2c($caught, 'Wert unter Minimum blockiert');

    $caught = false;
    try {
        ArticlePropertyRepository::validateValuesFromInput([
            'property_values_present' => '1',
            'property_values' => [
                $propReq => 'Brasilien',
                $propDec => '1500',
            ],
        ]);
    } catch (InvalidArgumentException $e) {
        $caught = true;
        assertAp2c(str_contains($e->getMessage(), 'höchstens'), 'Max-Grenze greift');
    }
    assertAp2c($caught, 'Wert über Maximum blockiert');

    ArticlePropertyRepository::validateValuesFromInput([
        'property_values_present' => '1',
        'property_values' => [
            $propReq => 'Brasilien',
            $propDec => '250',
        ],
    ]);
    echo "OK: Gültige Werte passieren Validierung\n";

    $articleNumber = 'TST-AP2C-' . strtoupper(substr($suffix, -6));
    try {
        CalendarArticleRepository::save([
            'catalog_kind' => 'product',
            'article_number' => $articleNumber,
            'title' => 'Selftest AP2c Artikel',
            'unit' => 'Stück',
            'tax_type' => 'ust19',
            'price_gross' => 1.0,
            'work_minutes' => 0,
            'is_active' => 1,
            'track_stock' => 0,
            'property_values_present' => '1',
            'property_values' => [
                $propReq => '',
            ],
        ]);
        assertAp2c(false, 'Save ohne Pflichtfeld darf nicht gelingen');
    } catch (InvalidArgumentException $e) {
        assertAp2c(str_contains($e->getMessage(), 'Herkunft'), 'Save-Pfad blockiert Pflichtfeld');
    }

    $articleId = CalendarArticleRepository::save([
        'catalog_kind' => 'product',
        'article_number' => $articleNumber,
        'title' => 'Selftest AP2c Artikel',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 0,
        'property_values_present' => '1',
        'property_values' => [
            $propReq => 'Kolumbien',
            $propDec => '500',
        ],
    ]);
    assertAp2c($articleId > 0, 'Save mit gültigen Merkmalen OK');
} finally {
    $pdo = Database::pdo();
    if ($articleId > 0) {
        $pdo->prepare('DELETE FROM dg_article_property_values WHERE article_id = :id')->execute(['id' => $articleId]);
        $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $articleId]);
    }
    if ($groupId > 0) {
        $pdo->prepare('DELETE FROM dg_article_property_values WHERE property_id IN (SELECT id FROM dg_article_properties WHERE group_id = :gid)')
            ->execute(['gid' => $groupId]);
        $pdo->prepare('DELETE FROM dg_article_properties WHERE group_id = :id')->execute(['id' => $groupId]);
        ArticlePropertyRepository::setGroupActive($groupId, false);
        $del = ArticlePropertyRepository::deleteGroup($groupId);
        assertAp2c(!empty($del['ok']), 'Testgruppe gelöscht');
    }
    foreach ($previouslyActive as $gid) {
        ArticlePropertyRepository::setGroupActive($gid, true);
    }
}

echo "AP2c Selftest: Pflicht/Validierung + Texte OK\n";
