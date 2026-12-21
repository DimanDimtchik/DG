<?php
declare(strict_types=1);

/**
 * AP11d Guard: Nachbestellvorschlag ohne Bestellung und ohne Bewegung.
 *
 * Usage: php bin/article-properties-ap11d-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp11d(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$servicePath = DG_ROOT . '/src/Inventory/PurchaseListService.php';
$service = (string) file_get_contents($servicePath);
assertAp11d(is_readable($servicePath), 'PurchaseListService vorhanden');
assertAp11d(str_contains($service, 'min_order_qty'), 'Vorschlag liest die Mindestmenge');
assertAp11d(str_contains($service, 'lead_time_days'), 'Vorschlag liest die Lieferzeit');
assertAp11d(str_contains($service, 'order_unit_code'), 'Vorschlag liest die Bestelleinheit');
assertAp11d(str_contains($service, 'nicht erfasst'), 'Fehlende Quelle heißt nicht erfasst');
assertAp11d(str_contains($service, 'function reorderSuggestion'), 'Vorschlagsmenge ist eine eigene Lesefunktion');
assertAp11d(!preg_match('/dg_stock_movements/i', $service), 'Vorschlag schreibt keine Bestandsbewegung');
assertAp11d(PurchaseListService::postsStockMovement() === false, 'postsStockMovement() bleibt false');
assertAp11d(PurchaseListService::placesOrder() === false, 'placesOrder() bleibt false');

$purchaseView = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
assertAp11d(str_contains($purchaseView, 'Mindestmenge'), 'Einkaufsliste nennt die Mindestmenge');
assertAp11d(str_contains($purchaseView, 'Lieferzeit'), 'Einkaufsliste nennt die Lieferzeit');
assertAp11d(str_contains($purchaseView, 'Bestelleinheit'), 'Einkaufsliste nennt die Bestelleinheit');
assertAp11d(str_contains($purchaseView, 'nicht erfasst'), 'Einkaufsliste zeigt nicht erfasst');
assertAp11d(str_contains($purchaseView, '>Bestellen</button>'), 'Bestellen bleibt der Bestellweg');
assertAp11d(str_contains($purchaseView, 'Der Vorschlag bestellt nicht.'), 'Anzeige sagt, dass der Vorschlag nicht bestellt');
assertAp11d(!preg_match('/name="(order_date|bestelldatum|liefertermin)"/i', $purchaseView), 'Kein Bestelldatum und kein Liefertermin');
assertAp11d(!preg_match('/\bAP11d?\b/', $purchaseView), 'Keine Plan-Codes in der Einkaufsliste');

$lagerView = (string) file_get_contents(DG_ROOT . '/views/modules/lager.php');
assertAp11d(str_contains($lagerView, 'PurchaseListService::suggestionsForStockRows'), 'Bestandsliste liest den Vorschlag');
assertAp11d(str_contains($lagerView, '>Nachbestellen</a>'), 'Link Nachbestellen bleibt');
assertAp11d(str_contains($lagerView, 'Bestellt wird weiter über Nachbestellen.'), 'Lager lässt den Bestellweg bei Nachbestellen');
assertAp11d(str_contains($lagerView, 'nicht erfasst'), 'Lager zeigt fehlende Angaben als nicht erfasst');
assertAp11d(!preg_match('/\bAP11d?\b/', $lagerView), 'Keine Plan-Codes in der Bestandsliste');

$missing = PurchaseListService::reorderSuggestion(1.0, 1.0, 2.0, 0.0, 'Stück', null, []);
assertAp11d((float) $missing['suggested_qty'] === 2.0, 'Ohne Quelle bleibt die Menge beim Mindestbestand');
assertAp11d(($missing['min_order_label'] ?? '') === 'nicht erfasst', 'Ohne Quelle heißt die Mindestmenge nicht erfasst');
assertAp11d(($missing['lead_time_label'] ?? '') === 'nicht erfasst', 'Ohne Quelle heißt die Lieferzeit nicht erfasst');
assertAp11d(($missing['order_unit_label'] ?? '') === 'nicht erfasst', 'Ohne Quelle heißt die Bestelleinheit nicht erfasst');
assertAp11d(($missing['suggested_qty'] ?? 0) !== 0.0, 'Fehlende Quelle wird nicht als Menge 0 gelesen');

$emptySource = [
    'min_order_qty' => null,
    'lead_time_days' => null,
    'order_unit_code' => '',
];
$empty = PurchaseListService::reorderSuggestion(1.0, 1.0, 2.0, 0.0, 'Stück', $emptySource, []);
assertAp11d((float) $empty['suggested_qty'] === 2.0, 'Leere Mindestmenge hebt den Vorschlag nicht an');
assertAp11d(($empty['min_order_label'] ?? '') === 'nicht erfasst', 'Leere Mindestmenge heißt nicht erfasst');
assertAp11d(($empty['order_unit_label'] ?? '') === 'Stück', 'Leere Bestelleinheit bleibt die Lagereinheit');

$zeroSource = [
    'min_order_qty' => 0,
    'lead_time_days' => 0,
    'order_unit_code' => '',
];
$zero = PurchaseListService::reorderSuggestion(1.0, 1.0, 2.0, 0.0, 'Stück', $zeroSource, []);
assertAp11d((float) $zero['suggested_qty'] === 2.0, 'Gespeicherte 0 hebt den Vorschlag nicht an');
assertAp11d(($zero['min_order_label'] ?? '') !== 'nicht erfasst', 'Gespeicherte 0 ist nicht nicht erfasst');
assertAp11d(str_contains((string) ($zero['lead_time_label'] ?? ''), '0'), 'Lieferzeit 0 wird angezeigt');

$raised = PurchaseListService::reorderSuggestion(
    1.0,
    1.0,
    2.0,
    0.0,
    'Stück',
    ['min_order_qty' => 10.5, 'lead_time_days' => 7, 'order_unit_code' => ''],
    []
);
assertAp11d((float) $raised['suggested_qty'] === 10.5, 'Mindestmenge größer als die Fehlmenge hebt den Vorschlag an');
assertAp11d(($raised['lead_time_label'] ?? '') === '7 Tage', 'Lieferzeit wird nur angezeigt');

$kept = PurchaseListService::reorderSuggestion(
    1.0,
    1.0,
    2.0,
    0.0,
    'Stück',
    ['min_order_qty' => 1, 'lead_time_days' => 1, 'order_unit_code' => ''],
    []
);
assertAp11d((float) $kept['suggested_qty'] === 2.0, 'Kleinere Mindestmenge lässt die Fehlmenge');
assertAp11d(($kept['lead_time_label'] ?? '') === '1 Tag', 'Ein Tag Lieferzeit');

$packs = [
    ['code' => 'carton', 'label' => 'Karton', 'factor_to_stock' => 6],
];
$converted = PurchaseListService::reorderSuggestion(
    1.0,
    1.0,
    2.0,
    0.0,
    'Stück',
    ['min_order_qty' => 2, 'lead_time_days' => 3, 'order_unit_code' => 'carton'],
    $packs
);
assertAp11d((float) $converted['suggested_qty'] === 12.0, 'Mindestmenge in der Pack-Einheit wird über den Faktor angehoben');
assertAp11d(!empty($converted['converted']), 'Bekannte Bestelleinheit wird umgerechnet');
assertAp11d(str_contains((string) ($converted['order_qty_label'] ?? ''), 'Karton'), 'Umrechnung nennt die Pack-Einheit');

$unknown = PurchaseListService::reorderSuggestion(
    1.0,
    1.0,
    2.0,
    0.0,
    'Stück',
    ['min_order_qty' => 4, 'lead_time_days' => null, 'order_unit_code' => 'kiste'],
    $packs
);
assertAp11d(!empty($unknown['unknown_unit']), 'Unbekannter Code bleibt unbekannt');
assertAp11d(empty($unknown['converted']), 'Unbekannter Code erfindet keine Umrechnung');
assertAp11d((string) ($unknown['order_unit_label'] ?? '') === 'kiste', 'Unbekannter Code steht als Bestelleinheit');
assertAp11d((float) $unknown['suggested_qty'] === 4.0, 'Ohne Faktor gilt die Mindestmenge in der Lagermenge');

$reserved = PurchaseListService::reorderSuggestion(5.0, 1.0, 4.0, 1.0, 'Stück', null, []);
assertAp11d((float) $reserved['suggested_qty'] === 3.0, 'Reservierung und Nachbestellt mindern den Vorschlag');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Vorschlag (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP11d Selftest OK (statisch)\n";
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
$orderedCount = static function (PDO $pdo, int $articleId): int {
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM dg_purchase_list_items WHERE article_id = :id AND status = 'ordered'"
    );
    $stmt->execute(['id' => $articleId]);

    return (int) $stmt->fetchColumn();
};

try {
    $articleId = CalendarArticleRepository::save([
        'catalog_kind' => 'product',
        'article_number' => 'AP11D-' . $suffix,
        'title' => 'Selftest Nachbestellung',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 2.5,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 1,
        'min_stock' => 2,
        'initial_stock' => 1,
    ]);
    assertAp11d($articleId > 0, 'Artikel ohne Einkaufsquelle angelegt');
    $beforeMove = $movementCount($pdo, $articleId);
    $beforeOrdered = $orderedCount($pdo, $articleId);
    $stockBefore = (float) (CalendarArticleRepository::findById($articleId)['stock_qty'] ?? 0);

    PurchaseListService::rebuildFromStock();
    $open = $pdo->prepare(
        "SELECT suggested_qty, status FROM dg_purchase_list_items
         WHERE article_id = :aid AND status = 'open' ORDER BY id DESC LIMIT 1"
    );
    $open->execute(['aid' => $articleId]);
    $openRow = $open->fetch(PDO::FETCH_ASSOC);
    assertAp11d(is_array($openRow), 'Vorschlag legt einen offenen Listeneintrag an');
    assertAp11d((float) ($openRow['suggested_qty'] ?? 0) === 2.0, 'Ohne Quelle bleibt die Listenmenge beim Mindestbestand');
    assertAp11d((string) ($openRow['status'] ?? '') === 'open', 'Vorschlag markiert den Eintrag nicht als bestellt');

    $listed = null;
    foreach (PurchaseListService::listOpen() as $row) {
        if ((int) ($row['article_id'] ?? 0) === $articleId) {
            $listed = $row;
            break;
        }
    }
    assertAp11d(is_array($listed), 'Offene Liste enthält den Artikel');
    assertAp11d(($listed['min_order_label'] ?? '') === 'nicht erfasst', 'Liste zeigt fehlende Mindestmenge als nicht erfasst');
    assertAp11d(($listed['lead_time_label'] ?? '') === 'nicht erfasst', 'Liste zeigt fehlende Lieferzeit als nicht erfasst');
    assertAp11d(($listed['order_unit_label'] ?? '') === 'nicht erfasst', 'Liste zeigt fehlende Bestelleinheit als nicht erfasst');

    CalendarArticleRepository::save([
        'article_id' => $articleId,
        'catalog_kind' => 'product',
        'article_number' => 'AP11D-' . $suffix,
        'title' => 'Selftest Nachbestellung',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 2.5,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 1,
        'min_stock' => 2,
        'purchase_sources' => [[
            'supplier_name' => 'Selftest Lieferant',
            'purchase_price' => '1,25',
            'currency' => 'EUR',
            'is_preferred' => 1,
            'min_order_qty' => '10,5',
            'lead_time_days' => '7',
            'order_unit_code' => '',
        ]],
    ]);
    PurchaseListService::rebuildFromStock();
    $open->execute(['aid' => $articleId]);
    $raisedRow = $open->fetch(PDO::FETCH_ASSOC);
    assertAp11d(is_array($raisedRow) && (float) ($raisedRow['suggested_qty'] ?? 0) === 10.5, 'Live Mindestmenge hebt die Listenmenge an');

    $after = CalendarArticleRepository::findById($articleId);
    assertAp11d(is_array($after) && (float) ($after['stock_qty'] ?? 0) === $stockBefore, 'Vorschlag lässt den Bestand');
    assertAp11d($movementCount($pdo, $articleId) === $beforeMove, 'Vorschlag legt keine Bewegung an');
    assertAp11d($orderedCount($pdo, $articleId) === $beforeOrdered, 'Vorschlag legt keine Bestellung an');
    assertAp11d(PurchaseListService::postsStockMovement() === false, 'postsStockMovement bleibt falsch');
    assertAp11d(PurchaseListService::placesOrder() === false, 'placesOrder bleibt falsch');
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
            $pdo->prepare('DELETE FROM dg_article_purchase_sources WHERE article_id = :id')->execute(['id' => $articleId]);
        } catch (Throwable) {
        }
        $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $articleId]);
    }
}

echo "AP11d Selftest OK\n";
exit(0);
