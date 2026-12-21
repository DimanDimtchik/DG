<?php
declare(strict_types=1);

/**
 * AP14b Guard: optionale Kennung am Artikel, Prüfung, Historie.
 *
 * Usage: php bin/article-properties-ap14b-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp14b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$view = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
foreach ([
    'Klassifikation',
    'name="class_system"',
    'name="class_code"',
    'name="class_label"',
    'name="hs_code"',
    'name="origin_country"',
    'name="manufacturer_sku"',
    'Zolltarifnummer',
    'Ursprungsland',
    'Herstellernummer',
] as $needle) {
    assertAp14b(str_contains($view, $needle), "Maske: {$needle}");
}
assertAp14b(!preg_match('/\bAP14b?\b/', $view), 'Keine Plan-Codes in der View');
assertAp14b(str_contains($view, "'class_system'"), 'Bearbeiten liefert das Klassifikationssystem');
assertAp14b(str_contains($view, "'manufacturer_sku'"), 'Bearbeiten liefert die Herstellernummer');

$js = (string) file_get_contents(DG_ROOT . '/assets/js/settings-calendar-articles.js');
assertAp14b(str_contains($js, 'dg_article_class_system'), 'Bearbeiten füllt das Klassifikationssystem');
assertAp14b(str_contains($js, 'dg_article_manufacturer_sku'), 'Bearbeiten füllt die Herstellernummer');

$repo = (string) file_get_contents(DG_ROOT . '/src/Calendar/CalendarArticleRepository.php');
assertAp14b(str_contains($repo, 'function normalizeKennungFromInput'), 'Kennung wird vor dem Speichern geprüft');
assertAp14b(str_contains($repo, 'class_system = :class_system'), 'Speichern schreibt die Kennung');

$hist = (string) file_get_contents(DG_ROOT . '/src/Catalog/ArticlePropertyHistoryRepository.php');
foreach (['class_system', 'class_code', 'hs_code', 'origin_country', 'manufacturer_sku'] as $field) {
    assertAp14b(str_contains($hist, "'" . $field . "'"), "Historie kennt {$field}");
}

$empty = CalendarArticleRepository::normalizeKennungFromInput([]);
assertAp14b($empty['class_system'] === '' && $empty['origin_country'] === '' && $empty['hs_code'] === '', 'Leere Felder bleiben erlaubt');

$ok = CalendarArticleRepository::normalizeKennungFromInput([
    'class_system' => 'GPC',
    'class_code' => '10001234',
    'class_label' => 'Getränk',
    'hs_code' => '22021000',
    'origin_country' => 'de',
    'manufacturer_sku' => 'HER-1',
]);
assertAp14b($ok['class_system'] === 'gpc', 'System wird kleingeschrieben');
assertAp14b($ok['origin_country'] === 'DE', 'Land wird ISO-2 in Großbuchstaben');
assertAp14b($ok['hs_code'] === '22021000', 'Zolltarifnummer bleibt Text');

$kept = CalendarArticleRepository::normalizeKennungFromInput(
    ['title' => 'Ohne Kennungsschlüssel'],
    [
        'class_system' => 'eigen',
        'class_code' => 'ALT',
        'class_label' => 'Alt',
        'hs_code' => '0101',
        'origin_country' => 'AT',
        'manufacturer_sku' => 'M-1',
    ]
);
assertAp14b($kept['class_code'] === 'ALT' && $kept['hs_code'] === '0101', 'Fehlende Schlüssel lassen die bisherige Kennung');

$reject = static function (array $input, string $needle) use ($ok): void {
    try {
        CalendarArticleRepository::normalizeKennungFromInput($input);
        assertAp14b(false, 'Ablehnung erwartet: ' . $needle);
    } catch (InvalidArgumentException $e) {
        assertAp14b(str_contains($e->getMessage(), $needle), 'Ablehnung: ' . $needle);
    }
};
$reject(['class_system' => 'sap'], 'ungültig');
$reject(['origin_country' => 'DEU'], 'ISO-2');
$reject(['origin_country' => 'D1'], 'ISO-2');
$reject(['class_code' => str_repeat('A', 65)], 'zu lang');
$reject(['hs_code' => str_repeat('9', 17)], 'zu lang');
$reject(['manufacturer_sku' => str_repeat('M', 65)], 'zu lang');
$reject(['class_label' => str_repeat('B', 192)], 'zu lang');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Kennung (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP14b Selftest OK (statisch)\n";
    exit(0);
}

MigrationRunner::runPending();
$pdo = Database::pdo();
$articleId = 0;

$historyCount = static function (PDO $pdo, int $articleId): int {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM dg_article_property_history WHERE article_id = :id');
    $stmt->execute(['id' => $articleId]);

    return (int) $stmt->fetchColumn();
};
$kennungHistory = static function (PDO $pdo, int $articleId, string $field): array {
    $stmt = $pdo->prepare(
        'SELECT old_value, new_value FROM dg_article_property_history
         WHERE article_id = :id AND field_key = :field
         ORDER BY id ASC'
    );
    $stmt->execute(['id' => $articleId, 'field' => $field]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
};
$baseSave = static function (array $extra) use (&$articleId): array {
    $payload = array_merge([
        'article_id' => $articleId,
        'catalog_kind' => 'product',
        'article_number' => 'AP14B-' . ($articleId > 0 ? (string) $articleId : strtoupper(bin2hex(random_bytes(2)))),
        'title' => 'Selftest Kennung',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 2.5,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 1,
        'min_stock' => 0,
    ], $extra);
    if ($articleId < 1) {
        $payload['initial_stock'] = 4;
    }
    $articleId = CalendarArticleRepository::save($payload);

    return CalendarArticleRepository::findById($articleId) ?? [];
};

try {
    $row = $baseSave([
        'class_system' => '',
        'class_code' => '',
        'class_label' => '',
        'hs_code' => '',
        'origin_country' => '',
        'manufacturer_sku' => '',
    ]);
    assertAp14b($articleId > 0, 'Artikel mit leerer Kennung angelegt');
    assertAp14b(trim((string) ($row['class_system'] ?? 'x')) === '', 'Leeres System bleibt leer');
    assertAp14b(trim((string) ($row['class_code'] ?? 'x')) === '', 'Leerer Code bleibt leer');
    assertAp14b(trim((string) ($row['origin_country'] ?? 'x')) === '', 'Leeres Land bleibt leer');
    $stockAfterCreate = (string) ($row['stock_qty'] ?? '');
    assertAp14b((float) $stockAfterCreate === 4.0, 'Anfangsbestand steht');
    $movements = $pdo->prepare('SELECT COUNT(*) FROM dg_stock_movements WHERE article_id = :id');
    $movements->execute(['id' => $articleId]);
    $movementCount = (int) $movements->fetchColumn();

    $number = (string) ($row['article_number'] ?? '');
    $row = $baseSave([
        'article_number' => $number,
        'class_system' => 'unspsc',
        'class_code' => '50202306',
        'class_label' => 'Kaffee',
        'hs_code' => '09012100',
        'origin_country' => 'CO',
        'manufacturer_sku' => 'ROEST-7',
    ]);
    assertAp14b((string) ($row['class_system'] ?? '') === 'unspsc', 'Klassifikation gespeichert');
    assertAp14b((string) ($row['class_code'] ?? '') === '50202306', 'Klassifikationscode gespeichert');
    assertAp14b((string) ($row['hs_code'] ?? '') === '09012100', 'Zolltarifnummer gespeichert');
    assertAp14b((string) ($row['origin_country'] ?? '') === 'CO', 'Ursprungsland gespeichert');
    assertAp14b((string) ($row['manufacturer_sku'] ?? '') === 'ROEST-7', 'Herstellernummer gespeichert');
    assertAp14b((string) ($row['stock_qty'] ?? '') === $stockAfterCreate, 'Kennung ändert den Bestand nicht');

    $codeHist = $kennungHistory($pdo, $articleId, 'class_code');
    assertAp14b($codeHist !== [], 'Änderung steht in der Historie');
    $lastCode = $codeHist[count($codeHist) - 1];
    assertAp14b(($lastCode['old_value'] ?? null) === null, 'Historie alt leer');
    assertAp14b((string) ($lastCode['new_value'] ?? '') === '50202306', 'Historie neu Klassifikationscode');
    $hsHist = $kennungHistory($pdo, $articleId, 'hs_code');
    assertAp14b($hsHist !== [] && (string) ($hsHist[count($hsHist) - 1]['new_value'] ?? '') === '09012100', 'Historie Zolltarifnummer');
    $originHist = $kennungHistory($pdo, $articleId, 'origin_country');
    assertAp14b($originHist !== [] && (string) ($originHist[count($originHist) - 1]['new_value'] ?? '') === 'CO', 'Historie Ursprungsland');

    $beforeSame = $historyCount($pdo, $articleId);
    $row = $baseSave([
        'article_number' => $number,
        'class_system' => 'unspsc',
        'class_code' => '50202306',
        'class_label' => 'Kaffee',
        'hs_code' => '09012100',
        'origin_country' => 'CO',
        'manufacturer_sku' => 'ROEST-7',
    ]);
    assertAp14b($historyCount($pdo, $articleId) === $beforeSame, 'Gleicher Wert erzeugt keinen Historieneintrag');
    assertAp14b((string) ($row['stock_qty'] ?? '') === $stockAfterCreate, 'Erneutes Speichern lässt den Bestand');

    $titleBefore = (string) ($row['title'] ?? '');
    $rejected = false;
    try {
        CalendarArticleRepository::save([
            'article_id' => $articleId,
            'catalog_kind' => 'product',
            'article_number' => $number,
            'title' => 'Darf nicht gespeichert werden',
            'unit' => 'Stück',
            'tax_type' => 'ust19',
            'price_gross' => 2.5,
            'work_minutes' => 0,
            'is_active' => 1,
            'track_stock' => 1,
            'class_system' => 'nicht-gueltig',
            'class_code' => 'X',
            'origin_country' => 'CO',
        ]);
    } catch (InvalidArgumentException $e) {
        $rejected = str_contains($e->getMessage(), 'ungültig');
    }
    assertAp14b($rejected, 'Ungültiges System wird abgelehnt');
    $afterReject = CalendarArticleRepository::findById($articleId);
    assertAp14b(is_array($afterReject) && (string) ($afterReject['title'] ?? '') === $titleBefore, 'Ablehnung speichert nichts');
    assertAp14b((string) ($afterReject['class_system'] ?? '') === 'unspsc', 'Ablehnung lässt die Kennung');
    assertAp14b($historyCount($pdo, $articleId) === $beforeSame, 'Ablehnung schreibt keine Historie');

    $rejectedLand = false;
    try {
        CalendarArticleRepository::save([
            'article_id' => $articleId,
            'catalog_kind' => 'product',
            'article_number' => $number,
            'title' => $titleBefore,
            'unit' => 'Stück',
            'tax_type' => 'ust19',
            'price_gross' => 2.5,
            'work_minutes' => 0,
            'is_active' => 1,
            'track_stock' => 1,
            'class_system' => 'unspsc',
            'origin_country' => 'COL',
        ]);
    } catch (InvalidArgumentException $e) {
        $rejectedLand = str_contains($e->getMessage(), 'ISO-2');
    }
    assertAp14b($rejectedLand, 'Land ohne ISO-2 wird abgelehnt');
    $afterLand = CalendarArticleRepository::findById($articleId);
    assertAp14b((string) ($afterLand['origin_country'] ?? '') === 'CO', 'Ungültiges Land speichert nichts');

    $rejectedLong = false;
    try {
        CalendarArticleRepository::save([
            'article_id' => $articleId,
            'catalog_kind' => 'product',
            'article_number' => $number,
            'title' => $titleBefore,
            'unit' => 'Stück',
            'tax_type' => 'ust19',
            'price_gross' => 2.5,
            'work_minutes' => 0,
            'is_active' => 1,
            'track_stock' => 1,
            'class_system' => 'unspsc',
            'class_code' => str_repeat('Z', 65),
            'origin_country' => 'CO',
        ]);
    } catch (InvalidArgumentException $e) {
        $rejectedLong = str_contains($e->getMessage(), 'zu lang');
    }
    assertAp14b($rejectedLong, 'Zu langer Code wird abgelehnt');
    $afterLong = CalendarArticleRepository::findById($articleId);
    assertAp14b((string) ($afterLong['class_code'] ?? '') === '50202306', 'Zu langer Code speichert nichts');

    $row = $baseSave([
        'article_number' => $number,
        'title' => $titleBefore,
    ]);
    assertAp14b((string) ($row['class_code'] ?? '') === '50202306', 'Speichern ohne Kennungsschlüssel behält den Code');
    assertAp14b((string) ($row['stock_qty'] ?? '') === $stockAfterCreate, 'Bestand unverändert');
    $movements->execute(['id' => $articleId]);
    assertAp14b((int) $movements->fetchColumn() === $movementCount, 'Keine neue Bestandsbewegung');
} finally {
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
        $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $articleId]);
    }
}

echo "AP14b Selftest OK\n";
exit(0);
