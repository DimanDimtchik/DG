<?php
declare(strict_types=1);

/**
 * AP15b Guard: Verpackungskette am Artikel, Umrechnung ohne Buchung.
 *
 * Usage: php bin/article-properties-ap15b-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp15b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$view = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp15b(str_contains($view, 'Verpackungskette'), 'Maske nennt die Verpackungskette');
assertAp15b(str_contains($view, 'ArticleUnitConversion::hint()'), 'Hinweis kommt aus der Umrechnung');
assertAp15b(!preg_match('/\bAP15b?\b/', $view), 'Keine Plan-Codes in der View');
assertAp15b(!str_contains($view, 'Verpackungsvorschlag'), 'Noch kein Verpackungsvorschlag');

$js = (string) file_get_contents(DG_ROOT . '/assets/js/settings-calendar-articles.js');
assertAp15b(str_contains($js, 'parent_pack_unit_code'), 'Elternwahl an der Pack-Zeile');
assertAp15b(str_contains($js, 'Übergeordnete Einheit'), 'Elternwahl ist beschriftet');
assertAp15b(str_contains($js, 'Lagereinheit'), 'Leere Elternwahl bleibt die Lagereinheit');

$repo = (string) file_get_contents(DG_ROOT . '/src/Catalog/ArticlePackUnitRepository.php');
assertAp15b(str_contains($repo, 'parent_pack_unit_id'), 'Speichern schreibt die übergeordnete Einheit');
assertAp15b(str_contains($repo, 'function validateFromInput'), 'Kette wird vor dem Speichern geprüft');
assertAp15b(str_contains($repo, 'anderen Artikel'), 'Fremder Artikel wird abgelehnt');
assertAp15b(str_contains($repo, 'keinen Kreis'), 'Kreis wird abgelehnt');

$articleRepo = (string) file_get_contents(DG_ROOT . '/src/Calendar/CalendarArticleRepository.php');
assertAp15b(str_contains($articleRepo, 'ArticlePackUnitRepository::validateFromInput'), 'Artikel-Speichern prüft die Kette vorher');

$hist = (string) file_get_contents(DG_ROOT . '/src/Catalog/ArticlePropertyHistoryRepository.php');
assertAp15b(str_contains($hist, "'pack_chain'"), 'Historie kennt die Verpackungskette');

assertAp15b(ArticleUnitConversion::postsStockMovement() === false, 'postsStockMovement() bleibt false');
assertAp15b(str_contains(ArticleUnitConversion::hint(), 'Verpackungskette'), 'Hinweis nennt die Verpackungskette');
assertAp15b(str_contains(ArticleUnitConversion::hint(), 'bucht keinen Bestand'), 'Hinweis sagt, dass nichts gebucht wird');
assertAp15b(
    str_contains(ArticleUnitConversion::explain(0, [
        ['code' => 'carton', 'label' => 'Karton', 'factor_to_stock' => 12, 'parent_pack_unit_code' => ''],
        ['code' => 'pallet', 'label' => 'Palette', 'factor_to_stock' => 120, 'parent_pack_unit_code' => 'carton'],
    ], 'Stück'), 'hängt an Karton'),
    'Erklärung nennt die übergeordnete Einheit'
);

if (!Database::isConfigured()) {
    echo "SKIP: Live-Kette (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP15b Selftest OK (statisch)\n";
    exit(0);
}

MigrationRunner::runPending();
$pdo = Database::pdo();
assertAp15b(ArticlePackUnitRepository::tableReady(), 'Pack-Tabelle bereit');

$articleId = 0;
$otherId = 0;
$suffix = strtoupper(bin2hex(random_bytes(2)));

$movementCount = static function (PDO $pdo, int $articleId): int {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM dg_stock_movements WHERE article_id = :id');
    $stmt->execute(['id' => $articleId]);

    return (int) $stmt->fetchColumn();
};
$historyCount = static function (PDO $pdo, int $articleId): int {
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM dg_article_property_history WHERE article_id = :id AND field_key = 'pack_chain'"
    );
    $stmt->execute(['id' => $articleId]);

    return (int) $stmt->fetchColumn();
};
$baseSave = static function (int $id, string $number, array $extra) {
    $payload = array_merge([
        'article_id' => $id,
        'catalog_kind' => 'product',
        'article_number' => $number,
        'title' => 'Selftest Verpackungskette',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 2.5,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 1,
        'min_stock' => 0,
        'pack_units_present' => '1',
    ], $extra);
    if ($id < 1) {
        $payload['initial_stock'] = 4;
    }

    return CalendarArticleRepository::save($payload);
};

try {
    $articleId = $baseSave(0, 'AP15B-' . $suffix, [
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
    assertAp15b($articleId > 0, 'Artikel mit Kette Stück, Karton, Palette angelegt');

    $units = ArticlePackUnitRepository::forArticle($articleId);
    assertAp15b(count($units) === 2, 'Zwei Pack-Einheiten gespeichert');
    $byCode = [];
    foreach ($units as $unit) {
        $byCode[(string) ($unit['code'] ?? '')] = $unit;
    }
    assertAp15b(($byCode['carton']['parent_pack_unit_id'] ?? null) === null, 'Karton hängt an der Lagereinheit');
    assertAp15b((string) ($byCode['pallet']['parent_pack_unit_code'] ?? '') === 'carton', 'Palette hängt am Karton');
    assertAp15b(
        (int) ($byCode['pallet']['parent_pack_unit_id'] ?? 0) === (int) ($byCode['carton']['id'] ?? 0),
        'Palette speichert die Karton-ID'
    );

    assertAp15b(ArticleUnitConversion::toStockQty($articleId, 1, 'carton') === 12.0, '1 Karton → 12 Stück');
    assertAp15b(ArticleUnitConversion::toStockQty($articleId, 2, 'pallet') === 240.0, '2 Paletten → 240 Stück');
    assertAp15b(ArticleUnitConversion::fromStockQty($articleId, 120, 'pallet') === 1.0, '120 Stück → 1 Palette');
    assertAp15b(ArticleUnitConversion::toStockQty($articleId, 5, 'stock') === 5.0, 'Lagereinheit Faktor 1');
    assertAp15b(ArticleUnitConversion::postsStockMovement() === false, 'Umrechnung bucht weiterhin nicht');

    $row = CalendarArticleRepository::findById($articleId);
    assertAp15b(is_array($row) && (float) ($row['stock_qty'] ?? 0) === 4.0, 'Bestand nach der Kette unverändert');
    $movementsAfterChain = $movementCount($pdo, $articleId);
    assertAp15b($historyCount($pdo, $articleId) >= 1, 'Kettenänderung steht in der Historie');
    $histBeforeSame = $historyCount($pdo, $articleId);

    $baseSave($articleId, 'AP15B-' . $suffix, [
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
    assertAp15b($historyCount($pdo, $articleId) === $histBeforeSame, 'Gleiche Kette erzeugt keinen Historieneintrag');
    $row = CalendarArticleRepository::findById($articleId);
    assertAp15b(is_array($row) && (float) ($row['stock_qty'] ?? 0) === 4.0, 'Erneutes Speichern lässt den Bestand');
    assertAp15b($movementCount($pdo, $articleId) === $movementsAfterChain, 'Keine neue Bestandsbewegung');

    $titleBefore = (string) ($row['title'] ?? '');
    $cycleRejected = false;
    try {
        $baseSave($articleId, 'AP15B-' . $suffix, [
            'title' => 'Darf nicht gespeichert werden',
            'pack_units' => [
                [
                    'code' => 'carton',
                    'label' => 'Karton',
                    'factor_to_stock' => '12',
                    'parent_pack_unit_code' => 'pallet',
                    'is_sales_default' => 1,
                ],
                [
                    'code' => 'pallet',
                    'label' => 'Palette',
                    'factor_to_stock' => '120',
                    'parent_pack_unit_code' => 'carton',
                ],
            ],
        ]);
    } catch (InvalidArgumentException $e) {
        $cycleRejected = str_contains($e->getMessage(), 'Kreis');
    }
    assertAp15b($cycleRejected, 'Kreis in der Verpackungskette wird abgelehnt');
    $afterCycle = CalendarArticleRepository::findById($articleId);
    assertAp15b(is_array($afterCycle) && (string) ($afterCycle['title'] ?? '') === $titleBefore, 'Kreis speichert den Artikel nicht');
    $unitsAfterCycle = ArticlePackUnitRepository::forArticle($articleId);
    $palletAfter = null;
    foreach ($unitsAfterCycle as $unit) {
        if (($unit['code'] ?? '') === 'pallet') {
            $palletAfter = $unit;
        }
    }
    assertAp15b(is_array($palletAfter) && (string) ($palletAfter['parent_pack_unit_code'] ?? '') === 'carton', 'Kreis lässt die bisherige Kette');
    assertAp15b((float) ($afterCycle['stock_qty'] ?? 0) === 4.0, 'Kreis lässt den Bestand');

    $factorRejected = false;
    try {
        ArticlePackUnitRepository::replaceFromInput($articleId, [
            'pack_units_present' => '1',
            'pack_units' => [
                ['code' => 'carton', 'label' => 'Karton', 'factor_to_stock' => '0', 'is_sales_default' => 1],
            ],
        ]);
    } catch (InvalidArgumentException $e) {
        $factorRejected = str_contains($e->getMessage(), 'größer als 0');
    }
    assertAp15b($factorRejected, 'Faktor 0 wird abgelehnt');
    assertAp15b(count(ArticlePackUnitRepository::forArticle($articleId)) === 2, 'Faktor 0 lässt die Pack-Einheiten');

    $otherId = $baseSave(0, 'AP15B-O-' . $suffix, [
        'title' => 'Selftest fremder Artikel',
        'pack_units' => [
            ['code' => 'box', 'label' => 'Kiste', 'factor_to_stock' => '6', 'is_sales_default' => 1],
        ],
    ]);
    $otherUnits = ArticlePackUnitRepository::forArticle($otherId);
    $foreignId = (int) ($otherUnits[0]['id'] ?? 0);
    assertAp15b($foreignId > 0, 'Fremde Pack-Einheit angelegt');

    $foreignRejected = false;
    try {
        $baseSave($articleId, 'AP15B-' . $suffix, [
            'title' => $titleBefore,
            'pack_units' => [
                [
                    'code' => 'carton',
                    'label' => 'Karton',
                    'factor_to_stock' => '12',
                    'is_sales_default' => 1,
                    'parent_pack_unit_id' => $foreignId,
                ],
            ],
        ]);
    } catch (InvalidArgumentException $e) {
        $foreignRejected = str_contains($e->getMessage(), 'anderen Artikel');
    }
    assertAp15b($foreignRejected, 'Übergeordnete Einheit eines fremden Artikels wird abgelehnt');
    assertAp15b(count(ArticlePackUnitRepository::forArticle($articleId)) === 2, 'Fremder Artikel lässt die Kette');

    $foreignCodeRejected = false;
    try {
        ArticlePackUnitRepository::validateFromInput($articleId, [
            'pack_units_present' => '1',
            'pack_units' => [
                [
                    'code' => 'carton',
                    'label' => 'Karton',
                    'factor_to_stock' => '12',
                    'parent_pack_unit_code' => 'box',
                ],
            ],
        ]);
    } catch (InvalidArgumentException $e) {
        $foreignCodeRejected = str_contains($e->getMessage(), 'anderen Artikel');
    }
    assertAp15b($foreignCodeRejected, 'Code einer fremden Pack-Einheit wird abgelehnt');

    $row = CalendarArticleRepository::findById($articleId);
    assertAp15b(is_array($row) && (float) ($row['stock_qty'] ?? 0) === 4.0, 'Bestand unverändert');
    assertAp15b($movementCount($pdo, $articleId) === $movementsAfterChain, 'Ablehnung schreibt keine Bestandsbewegung');
} finally {
    foreach ([$articleId, $otherId] as $cleanupId) {
        if ($cleanupId < 1) {
            continue;
        }
        try {
            $pdo->prepare('DELETE FROM dg_stock_movements WHERE article_id = :id')->execute(['id' => $cleanupId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_article_property_history WHERE article_id = :id')->execute(['id' => $cleanupId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_article_property_values WHERE article_id = :id')->execute(['id' => $cleanupId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_article_pack_units WHERE article_id = :id')->execute(['id' => $cleanupId]);
        } catch (Throwable) {
        }
        $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $cleanupId]);
    }
}

echo "AP15b Selftest OK\n";
exit(0);
