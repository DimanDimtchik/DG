<?php
declare(strict_types=1);

/**
 * AP16b Guard: Einkaufsfelder an der Quelle (Mindestmenge, Lieferzeit, Bestelleinheit).
 *
 * Usage: php bin/article-properties-ap16b-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp16b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$view = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp16b(str_contains($view, 'Mindestmenge'), 'Maske nennt die Mindestmenge');
assertAp16b(str_contains($view, 'Lieferzeit'), 'Maske nennt die Lieferzeit');
assertAp16b(str_contains($view, 'Bestelleinheit'), 'Maske nennt die Bestelleinheit');
assertAp16b(str_contains($view, 'Mindestbestand'), 'Hinweis sagt, dass die Einkaufsliste beim Mindestbestand bleibt');
assertAp16b(!preg_match('/\bAP16b?\b/', $view), 'Keine Plan-Codes in der View');

$js = (string) file_get_contents(DG_ROOT . '/assets/js/settings-calendar-articles.js');
assertAp16b(str_contains($js, 'min_order_qty'), 'Mindestmenge an der Einkaufsquelle');
assertAp16b(str_contains($js, 'lead_time_days'), 'Lieferzeit an der Einkaufsquelle');
assertAp16b(str_contains($js, 'order_unit_code'), 'Bestelleinheit an der Einkaufsquelle');
assertAp16b(str_contains($js, 'Leer = Lagereinheit'), 'Leere Bestelleinheit bleibt die Lagereinheit');

$repo = (string) file_get_contents(DG_ROOT . '/src/Inventory/ArticlePurchaseSourceRepository.php');
assertAp16b(str_contains($repo, 'min_order_qty'), 'Speichern schreibt die Mindestmenge');
assertAp16b(str_contains($repo, 'function validateFromInput'), 'Einkaufsfelder werden vor dem Speichern geprüft');
assertAp16b(str_contains($repo, 'Mindestmenge darf nicht negativ sein'), 'Negative Mindestmenge wird abgelehnt');
assertAp16b(str_contains($repo, 'Lieferzeit darf nicht negativ sein'), 'Negative Lieferzeit wird abgelehnt');
assertAp16b(str_contains($repo, "'purchase_order'"), 'Änderung der Einkaufsfelder schreibt die Historie');

$articleRepo = (string) file_get_contents(DG_ROOT . '/src/Calendar/CalendarArticleRepository.php');
assertAp16b(str_contains($articleRepo, 'ArticlePurchaseSourceRepository::validateFromInput'), 'Artikel-Speichern prüft die Einkaufsfelder vorher');

$hist = (string) file_get_contents(DG_ROOT . '/src/Catalog/ArticlePropertyHistoryRepository.php');
assertAp16b(str_contains($hist, "'purchase_order'"), 'Historie kennt die Einkaufsfelder');

$purchaseList = (string) file_get_contents(DG_ROOT . '/src/Inventory/PurchaseListService.php');
assertAp16b(str_contains($purchaseList, 'min_stock'), 'Einkaufsliste rechnet weiter mit dem Mindestbestand');
assertAp16b(!str_contains($purchaseList, 'min_order_qty'), 'Einkaufsliste liest die Mindestmenge noch nicht');
assertAp16b(!str_contains($purchaseList, 'lead_time_days'), 'Einkaufsliste liest die Lieferzeit noch nicht');
assertAp16b(!str_contains($purchaseList, 'order_unit_code'), 'Einkaufsliste liest die Bestelleinheit noch nicht');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Felder (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP16b Selftest OK (statisch)\n";
    exit(0);
}

MigrationRunner::runPending();
$pdo = Database::pdo();

$articleId = 0;
$suffix = strtoupper(bin2hex(random_bytes(2)));

$movementCount = static function (PDO $pdo, int $articleId): int {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM dg_stock_movements WHERE article_id = :id');
    $stmt->execute(['id' => $articleId]);

    return (int) $stmt->fetchColumn();
};
$historyCount = static function (PDO $pdo, int $articleId): int {
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM dg_article_property_history WHERE article_id = :id AND field_key = 'purchase_order'"
    );
    $stmt->execute(['id' => $articleId]);

    return (int) $stmt->fetchColumn();
};
$sourceRow = static function (int $articleId): ?array {
    $rows = ArticlePurchaseSourceRepository::forArticle($articleId);

    return $rows[0] ?? null;
};
$baseSave = static function (int $id, string $number, array $extra) {
    $payload = array_merge([
        'article_id' => $id,
        'catalog_kind' => 'product',
        'article_number' => $number,
        'title' => 'Selftest Einkaufsfelder',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 2.5,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 1,
        'min_stock' => 2,
    ], $extra);
    if ($id < 1) {
        $payload['initial_stock'] = 1;
    }

    return CalendarArticleRepository::save($payload);
};
$sourceInput = static function (array $extra = []): array {
    return [
        'purchase_sources' => [
            array_merge([
                'supplier_name' => 'Selftest Lieferant',
                'purchase_price' => '1,25',
                'currency' => 'EUR',
                'external_sku' => 'EK-1',
                'is_preferred' => 1,
                'min_order_qty' => '',
                'lead_time_days' => '',
                'order_unit_code' => '',
            ], $extra),
        ],
    ];
};

try {
    $articleId = $baseSave(0, 'AP16B-' . $suffix, $sourceInput());
    assertAp16b($articleId > 0, 'Artikel mit leeren Einkaufsfeldern angelegt');

    $empty = $sourceRow($articleId);
    assertAp16b(is_array($empty), 'Einkaufsquelle gespeichert');
    assertAp16b(array_key_exists('min_order_qty', $empty) && $empty['min_order_qty'] === null, 'Leere Mindestmenge bleibt leer');
    assertAp16b(array_key_exists('lead_time_days', $empty) && $empty['lead_time_days'] === null, 'Leere Lieferzeit bleibt leer');
    assertAp16b(trim((string) ($empty['order_unit_code'] ?? 'x')) === '', 'Leere Bestelleinheit bleibt die Lagereinheit');

    $row = CalendarArticleRepository::findById($articleId);
    assertAp16b(is_array($row) && (float) ($row['stock_qty'] ?? 0) === 1.0, 'Bestand nach leeren Feldern unverändert');
    $movements = $movementCount($pdo, $articleId);
    assertAp16b($historyCount($pdo, $articleId) === 0, 'Leere Einkaufsfelder erzeugen keinen Historieneintrag');

    $baseSave($articleId, 'AP16B-' . $suffix, $sourceInput([
        'min_order_qty' => '10,5',
        'lead_time_days' => '7',
        'order_unit_code' => 'carton',
    ]));
    $filled = $sourceRow($articleId);
    assertAp16b(is_array($filled) && (float) ($filled['min_order_qty'] ?? 0) === 10.5, 'Mindestmenge gespeichert');
    assertAp16b((int) ($filled['lead_time_days'] ?? 0) === 7, 'Lieferzeit gespeichert');
    assertAp16b((string) ($filled['order_unit_code'] ?? '') === 'carton', 'Bestelleinheit gespeichert');
    assertAp16b($historyCount($pdo, $articleId) === 1, 'Änderung der Einkaufsfelder steht in der Historie');
    $histBeforeSame = $historyCount($pdo, $articleId);

    $baseSave($articleId, 'AP16B-' . $suffix, $sourceInput([
        'min_order_qty' => '10.5',
        'lead_time_days' => '7',
        'order_unit_code' => 'carton',
    ]));
    assertAp16b($historyCount($pdo, $articleId) === $histBeforeSame, 'Gleiche Einkaufsfelder erzeugen keinen Historieneintrag');
    $row = CalendarArticleRepository::findById($articleId);
    assertAp16b(is_array($row) && (float) ($row['stock_qty'] ?? 0) === 1.0, 'Erneutes Speichern lässt den Bestand');
    assertAp16b($movementCount($pdo, $articleId) === $movements, 'Keine neue Bestandsbewegung');

    $titleBefore = (string) ($row['title'] ?? '');
    $qtyBefore = $filled['min_order_qty'];

    $negativeQty = false;
    try {
        $baseSave($articleId, 'AP16B-' . $suffix, array_merge(
            ['title' => 'Darf nicht gespeichert werden'],
            $sourceInput(['min_order_qty' => '-1', 'lead_time_days' => '7', 'order_unit_code' => 'carton'])
        ));
    } catch (InvalidArgumentException $e) {
        $negativeQty = str_contains($e->getMessage(), 'Mindestmenge');
    }
    assertAp16b($negativeQty, 'Negative Mindestmenge wird abgelehnt');
    $afterQty = CalendarArticleRepository::findById($articleId);
    assertAp16b(is_array($afterQty) && (string) ($afterQty['title'] ?? '') === $titleBefore, 'Negative Mindestmenge speichert den Artikel nicht');
    $kept = $sourceRow($articleId);
    assertAp16b(is_array($kept) && (float) ($kept['min_order_qty'] ?? 0) === (float) $qtyBefore, 'Negative Mindestmenge lässt die Quelle');
    assertAp16b((float) ($afterQty['stock_qty'] ?? 0) === 1.0, 'Negative Mindestmenge lässt den Bestand');

    $negativeDays = false;
    try {
        $baseSave($articleId, 'AP16B-' . $suffix, array_merge(
            ['title' => 'Darf nicht gespeichert werden'],
            $sourceInput(['min_order_qty' => '10.5', 'lead_time_days' => '-3', 'order_unit_code' => 'carton'])
        ));
    } catch (InvalidArgumentException $e) {
        $negativeDays = str_contains($e->getMessage(), 'Lieferzeit');
    }
    assertAp16b($negativeDays, 'Negative Lieferzeit wird abgelehnt');
    $afterDays = CalendarArticleRepository::findById($articleId);
    assertAp16b(is_array($afterDays) && (string) ($afterDays['title'] ?? '') === $titleBefore, 'Negative Lieferzeit speichert den Artikel nicht');
    $keptDays = $sourceRow($articleId);
    assertAp16b(is_array($keptDays) && (int) ($keptDays['lead_time_days'] ?? 0) === 7, 'Negative Lieferzeit lässt die Quelle');

    PurchaseListService::rebuildFromStock();
    $open = $pdo->prepare(
        "SELECT suggested_qty FROM dg_purchase_list_items
         WHERE article_id = :aid AND status = 'open' ORDER BY id DESC LIMIT 1"
    );
    $open->execute(['aid' => $articleId]);
    $suggested = $open->fetchColumn();
    assertAp16b($suggested !== false, 'Einkaufsliste nimmt den Artikel weiter über den Mindestbestand auf');
    assertAp16b((float) $suggested === 2.0, 'Einkaufsliste schlägt weiter die Fehlmenge zum Mindestbestand vor');
    $row = CalendarArticleRepository::findById($articleId);
    assertAp16b(is_array($row) && (float) ($row['stock_qty'] ?? 0) === 1.0, 'Einkaufsliste ändert den Bestand nicht');
    assertAp16b($movementCount($pdo, $articleId) === $movements, 'Ablehnung schreibt keine Bestandsbewegung');
} finally {
    if ($articleId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_purchase_list_items WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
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
            $pdo->prepare('DELETE FROM dg_article_purchase_sources WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_article_pack_units WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
        $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $articleId]);
    }
}

echo "AP16b Selftest OK\n";
exit(0);
