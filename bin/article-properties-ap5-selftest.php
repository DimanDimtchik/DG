<?php
declare(strict_types=1);

/**
 * AP5 Guard: Lager liest Merkmale (Maße/Gewicht/Gefahr) nur anzeigend.
 * track_stock ohne aktive Lagerungs-Gruppe bleibt erlaubt.
 *
 * Usage: php bin/article-properties-ap5-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertAp5(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$hintsFile = DG_ROOT . '/src/Inventory/StockArticlePropertyHints.php';
assertAp5(is_readable($hintsFile), 'StockArticlePropertyHints vorhanden');
$hintsBody = (string) file_get_contents($hintsFile);
foreach ([
    'function forArticle',
    'function forArticles',
    'masse_gewicht',
    'lagerung',
    'gewicht_netto_kg',
    'gefahrstoff',
    'label_hint',
    'track_stock',
] as $needle) {
    assertAp5(str_contains($hintsBody, $needle), "Hints-Service: {$needle}");
}

$autoload = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
assertAp5(str_contains($autoload, 'StockArticlePropertyHints.php'), 'Autoload StockArticlePropertyHints');

$auditBody = (string) file_get_contents(DG_ROOT . '/src/Inventory/StockPlaceAuditService.php');
assertAp5(str_contains($auditBody, 'StockArticlePropertyHints'), 'Platz-Check nutzt Property-Hints');
assertAp5(str_contains($auditBody, 'property_hints'), 'Audit liefert property_hints');

$scanBody = (string) file_get_contents(DG_ROOT . '/src/Inventory/StockScanApi.php');
assertAp5(str_contains($scanBody, 'StockArticlePropertyHints'), 'Scan-API nutzt Property-Hints');
assertAp5(str_contains($scanBody, 'property_hint'), 'Scan-API liefert property_hint');

$inventurBody = (string) file_get_contents(DG_ROOT . '/src/Inventory/StockInventoryService.php');
assertAp5(str_contains($inventurBody, 'article_id'), 'Inventur-Zeilen weiter über article_id');
assertAp5(
    !str_contains($inventurBody, 'StockArticlePropertyHints'),
    'Inventur-Buchung unabhängig von Merkmalen'
);

$lagerView = (string) file_get_contents(DG_ROOT . '/views/modules/lager.php');
assertAp5(str_contains($lagerView, 'StockArticlePropertyHints::forArticles'), 'Inventur-UI zeigt Merkmal-Hinweise');
assertAp5(str_contains($lagerView, 'counted['), 'Inventur-Zählfelder weiter keyed by article_id');

$auditJs = (string) file_get_contents(DG_ROOT . '/assets/js/lager-audit.js');
assertAp5(str_contains($auditJs, 'property_hints'), 'lager-audit.js rendert Merkmal-Hinweise');
assertAp5(str_contains($auditJs, 'label_hint') || str_contains($auditJs, 'Etikett-Hinweis'), 'lager-audit.js Etikett-Hinweis');

$scanJs = (string) file_get_contents(DG_ROOT . '/assets/js/lager-scan.js');
assertAp5(str_contains($scanJs, 'property_hint'), 'lager-scan.js zeigt Merkmal-Hinweis');

$plan = (string) file_get_contents(DG_ROOT . '/docs/ARTIKEL-EIGENSCHAFTEN-PLAN.md');
assertAp5(str_contains($plan, '**AP5**'), 'Plan erwähnt AP5');

$empty = StockArticlePropertyHints::empty();
assertAp5($empty['has_data'] === false, 'empty() ohne Daten');
assertAp5($empty['summary_label'] === '', 'empty() summary leer');
assertAp5($empty['is_hazardous'] === false, 'empty() kein Gefahrstoff');

// Ohne DB: forArticle liefert empty, wirft nicht
$noDb = StockArticlePropertyHints::forArticle(0);
assertAp5($noDb['has_data'] === false, 'forArticle(0) ohne Daten');

if (!Database::isConfigured()) {
    echo "SKIP: Live-AP5-Check (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP5 Selftest OK (statisch)\n";
    exit(0);
}

MigrationRunner::runPending();
assertAp5(ArticlePropertyRepository::tablesReady(), 'Eigenschafts-Tabellen bereit');

$lagerung = ArticlePropertyRepository::findGroupByCode('lagerung');
$masse = ArticlePropertyRepository::findGroupByCode('masse_gewicht');
assertAp5($lagerung !== null && $masse !== null, 'Basisgruppen lagerung/masse_gewicht vorhanden');

$lagerungWasActive = !empty($lagerung['instance_active']);
$masseWasActive = !empty($masse['instance_active']);

$pdo = Database::pdo();
$articleId = 0;
try {
    // Eigener Testartikel — kein Anfassen bestehender Kundendaten
    $ins = $pdo->prepare(
        "INSERT INTO dg_calendar_articles
         (article_number, catalog_kind, title, unit, tax_type, price_gross, is_active, track_stock, stock_qty, min_stock)
         VALUES (:num, 'product', 'AP5 Guard Artikel', 'Stk', 'normal', 1.00, 1, 1, 0, 0)"
    );
    $ins->execute(['num' => 'AP5-GUARD-' . substr(bin2hex(random_bytes(3)), 0, 6)]);
    $articleId = (int) $pdo->lastInsertId();
    assertAp5($articleId > 0, 'lagergeführter Testartikel angelegt');

    $article = CalendarArticleRepository::findById($articleId);
    assertAp5($article !== null && !empty($article['track_stock']), 'track_stock ohne aktive Lager-Gruppe erlaubt');

    // Guard: Gruppen temporär inaktiv → Hinweise leer, track_stock bleibt möglich
    ArticlePropertyRepository::setGroupActive((int) $lagerung['id'], false);
    ArticlePropertyRepository::setGroupActive((int) $masse['id'], false);

    $hintsInactive = StockArticlePropertyHints::forArticle($articleId);
    assertAp5(
        $hintsInactive['has_data'] === false,
        'ohne aktive Gruppen: keine Merkmal-Hinweise (Fallback leer)'
    );

    // Aktivieren + Werte setzen → Hinweise erscheinen
    ArticlePropertyRepository::setGroupActive((int) $lagerung['id'], true);
    ArticlePropertyRepository::setGroupActive((int) $masse['id'], true);

    $defs = [];
    foreach (ArticlePropertyRepository::listProperties(null, false) as $def) {
        $key = (string) ($def['group_code'] ?? '') . '.' . (string) ($def['code'] ?? '');
        $defs[$key] = $def;
    }
    assertAp5(isset($defs['masse_gewicht.gewicht_netto_kg']), 'Definition gewicht_netto_kg');
    assertAp5(isset($defs['lagerung.gefahrstoff']), 'Definition gefahrstoff');

    ArticlePropertyRepository::setValue(
        $articleId,
        (int) $defs['masse_gewicht.gewicht_netto_kg']['id'],
        '2,5'
    );
    ArticlePropertyRepository::setValue(
        $articleId,
        (int) $defs['masse_gewicht.laenge_mm']['id'],
        '100'
    );
    ArticlePropertyRepository::setValue(
        $articleId,
        (int) $defs['masse_gewicht.breite_mm']['id'],
        '50'
    );
    ArticlePropertyRepository::setValue(
        $articleId,
        (int) $defs['lagerung.gefahrstoff']['id'],
        1
    );

    $hintsActive = StockArticlePropertyHints::forArticle($articleId);
    assertAp5($hintsActive['has_data'] === true, 'mit aktiven Gruppen + Werten: has_data');
    assertAp5($hintsActive['weight_kg'] !== null && abs((float) $hintsActive['weight_kg'] - 2.5) < 0.001, 'Gewicht 2,5 kg');
    assertAp5($hintsActive['is_hazardous'] === true, 'Gefahrstoff-Flag');
    assertAp5($hintsActive['label_hint'] !== '', 'Etikett-Hinweis befüllt');
    assertAp5(str_contains($hintsActive['summary_label'], 'Gefahrstoff'), 'summary enthält Gefahrstoff');

    $batch = StockArticlePropertyHints::forArticles([$articleId, 0]);
    assertAp5(isset($batch[$articleId]) && $batch[$articleId]['has_data'] === true, 'Batch forArticles');
    assertAp5(isset($batch[0]) && $batch[0]['has_data'] === false, 'Batch ignoriert id 0');
} finally {
    // Aufräumen: nur Testartikel + seine Werte; Gruppen wieder inaktiv (Seed-Default)
    if ($articleId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_article_property_values WHERE article_id = :aid')
                ->execute(['aid' => $articleId]);
        } catch (Throwable) {
            // ignore cleanup
        }
        try {
            $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
            // ignore cleanup
        }
    }
    if ($lagerung !== null) {
        ArticlePropertyRepository::setGroupActive((int) $lagerung['id'], $lagerungWasActive);
    }
    if ($masse !== null) {
        ArticlePropertyRepository::setGroupActive((int) $masse['id'], $masseWasActive);
    }
}

echo "AP5 Selftest OK\n";
exit(0);
