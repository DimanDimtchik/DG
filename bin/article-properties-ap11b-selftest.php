<?php
declare(strict_types=1);

/**
 * AP11b Guard: Verpackungsvorschlag ohne Karton und ohne Buchung.
 *
 * Usage: php bin/article-properties-ap11b-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp11b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$servicePath = DG_ROOT . '/src/Catalog/ArticlePackSuggestion.php';
$service = (string) file_get_contents($servicePath);
assertAp11b(is_readable($servicePath), 'Klasse ArticlePackSuggestion vorhanden');
assertAp11b(str_contains($service, 'Maß fehlt'), 'Fehlendes Maß heißt Maß fehlt');
assertAp11b(str_contains($service, 'nicht erfasst'), 'Fehlendes Gewicht heißt nicht erfasst');
assertAp11b(str_contains($service, 'Nur die Lagereinheit ist da.'), 'Ohne Pack-Einheit bleibt nur die Lagereinheit');
assertAp11b(!preg_match('/\bINSERT\b/i', $service), 'Vorschlag legt keine Pack-Einheit an');
assertAp11b(!preg_match('/dg_stock_movements/i', $service), 'Vorschlag schreibt keine Bestandsbewegung');
assertAp11b(!preg_match('/dg_vouchers/i', $service), 'Vorschlag ändert keinen Beleg');

$autoload = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
assertAp11b(str_contains($autoload, 'ArticlePackSuggestion'), 'Autoload kennt den Vorschlag');

$view = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp11b(str_contains($view, 'ArticlePackSuggestion::forArticleRows'), 'Artikelmaske liest den Vorschlag');
assertAp11b(str_contains($view, 'dg-pack-suggestion-body'), 'Vorschlag steht in einer Tabelle');
assertAp11b(str_contains($view, 'Vorschlag aus der gespeicherten Verpackungskette'), 'Anzeige nennt den Vorschlag');
assertAp11b(str_contains($view, 'legt keine Einheit an und bucht keinen Bestand'), 'Anzeige sagt, dass nichts angelegt und nichts gebucht wird');
assertAp11b(!preg_match('/\bAP11b?\b/', $view), 'Keine Plan-Codes in der View');

$js = (string) file_get_contents(DG_ROOT . '/assets/js/settings-calendar-articles.js');
assertAp11b(str_contains($js, 'renderPackSuggestion'), 'Bearbeiten zeigt den gespeicherten Vorschlag');
assertAp11b(str_contains($js, 'pack_suggestion'), 'Vorschlag kommt aus den Artikeldaten');

assertAp11b(ArticlePackSuggestion::postsStockMovement() === false, 'postsStockMovement() bleibt false');
assertAp11b(ArticleUnitConversion::postsStockMovement() === false, 'Umrechnung bucht weiterhin nicht');

$chain = [
    ['code' => 'carton', 'label' => 'Karton', 'factor_to_stock' => 12, 'parent_pack_unit_code' => ''],
    ['code' => 'pallet', 'label' => 'Palette', 'factor_to_stock' => 120, 'parent_pack_unit_code' => 'carton'],
];
$known = ArticlePackSuggestion::fromFacts($chain, 'Stück', 25.0, 0.5, 100.0, 40.0, 20.0, null);
assertAp11b(count($known['rows']) === 2, 'Bekannte Kette ergibt zwei Zeilen');
assertAp11b(str_contains((string) ($known['rows'][0]['count_label'] ?? ''), '12'), 'Karton nennt die Anzahl aus dem Faktor');
assertAp11b(str_contains((string) ($known['rows'][0]['count_label'] ?? ''), 'benötigt 3'), 'Lagermenge 25 braucht 3 Kartons');
assertAp11b(str_contains((string) ($known['rows'][1]['count_label'] ?? ''), '120'), 'Palette nennt die Anzahl aus dem Faktor');
assertAp11b(str_contains((string) ($known['rows'][1]['count_label'] ?? ''), 'benötigt 1'), 'Lagermenge 25 braucht 1 Palette');
assertAp11b((string) ($known['rows'][0]['chain_label'] ?? '') === 'Stück', 'Karton hängt an der Lagereinheit');
assertAp11b((string) ($known['rows'][1]['chain_label'] ?? '') === 'Karton', 'Palette nennt die übergeordnete Einheit');
assertAp11b((string) ($known['rows'][0]['weight_label'] ?? '') === '6 kg', 'Gewicht ist Nettogewicht mal Faktor');
assertAp11b(str_contains((string) ($known['rows'][0]['measures_label'] ?? ''), '100'), 'Vollständige Maße stehen in der Zeile');
assertAp11b(($known['shipping_weight_label'] ?? '') === '', 'Ohne Versandgewicht bleibt die Nebenangabe leer');

$missingMeasure = ArticlePackSuggestion::fromFacts($chain, 'Stück', 25.0, 0.5, 100.0, null, 20.0, 1.2);
assertAp11b((string) ($missingMeasure['rows'][0]['measures_label'] ?? '') === 'Maß fehlt', 'Fehlendes Maß heißt Maß fehlt');
assertAp11b(!str_contains((string) ($missingMeasure['rows'][0]['measures_label'] ?? ''), '×'), 'Unvollständige Maße ergeben kein Volumen');
assertAp11b(count($missingMeasure['rows']) === 2, 'Fehlendes Maß erfindet keine weitere Pack-Einheit');
assertAp11b(str_contains((string) ($missingMeasure['shipping_weight_label'] ?? ''), '1,2'), 'Versandgewicht steht daneben');
assertAp11b((string) ($missingMeasure['rows'][0]['weight_label'] ?? '') === '6 kg', 'Versandgewicht ersetzt das Nettogewicht nicht');

$missingWeight = ArticlePackSuggestion::fromFacts($chain, 'Stück', null, null, 100.0, 40.0, 20.0, null);
assertAp11b((string) ($missingWeight['rows'][0]['weight_label'] ?? '') === 'nicht erfasst', 'Fehlendes Gewicht heißt nicht erfasst');
assertAp11b(!str_contains((string) ($missingWeight['rows'][0]['count_label'] ?? ''), 'benötigt'), 'Ohne Lagermenge bleibt die Anzahl beim Faktor');

$noFactor = ArticlePackSuggestion::fromFacts(
    [['code' => 'carton', 'label' => 'Karton', 'factor_to_stock' => 0, 'parent_pack_unit_code' => '']],
    'Stück',
    10.0,
    0.5,
    100.0,
    40.0,
    20.0,
    null
);
assertAp11b((string) ($noFactor['rows'][0]['count_label'] ?? '') === 'nicht erfasst', 'Ohne Faktor keine Anzahl');

$stockOnly = ArticlePackSuggestion::fromFacts([], 'Stück', 4.0, 0.5, 100.0, 40.0, 20.0, null);
assertAp11b($stockOnly['rows'] === [], 'Ohne Pack-Einheit entsteht kein Vorschlag');
assertAp11b((string) ($stockOnly['empty_note'] ?? '') === 'Nur die Lagereinheit ist da.', 'Ohne Pack-Einheit sagt die Zeile nur die Lagereinheit');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Vorschlag (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP11b Selftest OK (statisch)\n";
    exit(0);
}

MigrationRunner::runPending();
$pdo = Database::pdo();
assertAp11b(ArticlePackUnitRepository::tableReady(), 'Pack-Tabelle bereit');
assertAp11b(ArticlePropertyRepository::tablesReady(), 'Merkmal-Tabellen bereit');

$articleId = 0;
$suffix = strtoupper(bin2hex(random_bytes(2)));
$masseWasActive = false;
$logistikWasActive = false;
$masseGroupId = 0;
$logistikGroupId = 0;

$movementCount = static function (PDO $pdo, int $articleId): int {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM dg_stock_movements WHERE article_id = :id');
    $stmt->execute(['id' => $articleId]);

    return (int) $stmt->fetchColumn();
};
$packCount = static function (PDO $pdo, int $articleId): int {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM dg_article_pack_units WHERE article_id = :id');
    $stmt->execute(['id' => $articleId]);

    return (int) $stmt->fetchColumn();
};
$propertyId = static function (string $groupCode, string $propertyCode): int {
    $group = ArticlePropertyRepository::findGroupByCode($groupCode);
    if ($group === null) {
        return 0;
    }
    foreach (ArticlePropertyRepository::listProperties((int) ($group['id'] ?? 0), false) as $def) {
        if ((string) ($def['code'] ?? '') === $propertyCode) {
            return (int) ($def['id'] ?? 0);
        }
    }

    return 0;
};

try {
    $masse = ArticlePropertyRepository::findGroupByCode('masse_gewicht');
    $logistik = ArticlePropertyRepository::findGroupByCode('logistik');
    assertAp11b($masse !== null && $logistik !== null, 'Gruppen Maße und Logistik vorhanden');
    $masseGroupId = (int) ($masse['id'] ?? 0);
    $logistikGroupId = (int) ($logistik['id'] ?? 0);
    $masseWasActive = !empty($masse['instance_active']);
    $logistikWasActive = !empty($logistik['instance_active']);
    ArticlePropertyRepository::setGroupActive($masseGroupId, true);
    ArticlePropertyRepository::setGroupActive($logistikGroupId, true);

    $articleId = CalendarArticleRepository::save([
        'article_id' => 0,
        'catalog_kind' => 'product',
        'article_number' => 'AP11B-' . $suffix,
        'title' => 'Selftest Verpackungsvorschlag',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 2.5,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 1,
        'min_stock' => 0,
        'initial_stock' => 25,
        'pack_units_present' => '1',
        'pack_units' => [
            ['code' => 'carton', 'label' => 'Karton', 'factor_to_stock' => '12', 'is_sales_default' => 1],
            [
                'code' => 'pallet',
                'label' => 'Palette',
                'factor_to_stock' => '120',
                'parent_pack_unit_code' => 'carton',
            ],
        ],
    ]);
    assertAp11b($articleId > 0, 'Artikel mit Kette angelegt');

    $weightId = $propertyId('masse_gewicht', 'gewicht_netto_kg');
    $lengthId = $propertyId('masse_gewicht', 'laenge_mm');
    $widthId = $propertyId('masse_gewicht', 'breite_mm');
    $heightId = $propertyId('masse_gewicht', 'hoehe_mm');
    $shipId = $propertyId('logistik', 'versandgewicht_kg');
    assertAp11b($weightId > 0 && $lengthId > 0 && $widthId > 0 && $heightId > 0 && $shipId > 0, 'Maß-, Gewichts- und Versandfelder vorhanden');

    ArticlePropertyRepository::setValue($articleId, $weightId, '0,5');
    ArticlePropertyRepository::setValue($articleId, $lengthId, '100');
    ArticlePropertyRepository::setValue($articleId, $widthId, '40');
    ArticlePropertyRepository::setValue($articleId, $heightId, '20');
    ArticlePropertyRepository::setValue($articleId, $shipId, '1,2');

    $beforePack = $packCount($pdo, $articleId);
    $beforeMove = $movementCount($pdo, $articleId);
    $row = CalendarArticleRepository::findById($articleId);
    $stockBefore = (float) ($row['stock_qty'] ?? 0);

    $live = ArticlePackSuggestion::forArticle($articleId);
    assertAp11b(count($live['rows']) === 2, 'Live-Kette ergibt zwei Vorschlagszeilen');
    assertAp11b(str_contains((string) ($live['rows'][0]['count_label'] ?? ''), 'benötigt 3'), 'Live-Anzahl für den Karton');
    assertAp11b((string) ($live['rows'][1]['chain_label'] ?? '') === 'Karton', 'Live-Kette nennt den Karton');
    assertAp11b((string) ($live['rows'][0]['weight_label'] ?? '') === '6 kg', 'Live-Gewicht aus Nettogewicht und Faktor');
    assertAp11b(str_contains((string) ($live['rows'][0]['measures_label'] ?? ''), '100'), 'Live-Maße vollständig');
    assertAp11b(str_contains((string) ($live['shipping_weight_label'] ?? ''), '1,2'), 'Live-Versandgewicht steht daneben');

    ArticlePropertyRepository::setValue($articleId, $widthId, '');
    $partial = ArticlePackSuggestion::forArticle($articleId);
    assertAp11b((string) ($partial['rows'][0]['measures_label'] ?? '') === 'Maß fehlt', 'Live fehlendes Maß heißt Maß fehlt');
    assertAp11b($packCount($pdo, $articleId) === $beforePack, 'Fehlendes Maß legt keinen Karton an');
    assertAp11b(count(ArticlePackUnitRepository::forArticle($articleId)) === 2, 'Pack-Kette bleibt bei zwei Einheiten');

    ArticlePropertyRepository::setGroupActive($logistikGroupId, false);
    $inactive = ArticlePackSuggestion::forArticle($articleId);
    assertAp11b(($inactive['shipping_weight_label'] ?? '') === '', 'Inaktive Gruppe Logistik liefert kein Versandgewicht');

    $after = CalendarArticleRepository::findById($articleId);
    assertAp11b(is_array($after) && (float) ($after['stock_qty'] ?? 0) === $stockBefore, 'Bestand unverändert');
    assertAp11b($movementCount($pdo, $articleId) === $beforeMove, 'Vorschlag schreibt keine Bestandsbewegung');
    assertAp11b(ArticlePackSuggestion::postsStockMovement() === false, 'postsStockMovement bleibt falsch');
    assertAp11b(ArticleUnitConversion::postsStockMovement() === false, 'Umrechnung bucht weiterhin nicht');
} finally {
    if ($masseGroupId > 0) {
        ArticlePropertyRepository::setGroupActive($masseGroupId, $masseWasActive);
    }
    if ($logistikGroupId > 0) {
        ArticlePropertyRepository::setGroupActive($logistikGroupId, $logistikWasActive);
    }
    if ($articleId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_stock_movements WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_article_property_history WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_article_property_values WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_article_pack_units WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
        $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $articleId]);
    }
}

echo "AP11b Selftest OK\n";
exit(0);
