<?php
declare(strict_types=1);

/**
 * AP11c Guard: Lagerplatzvorschlag ohne Einlagerung und ohne Buchung.
 *
 * Usage: php bin/article-properties-ap11c-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function assertAp11c(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$servicePath = DG_ROOT . '/src/Inventory/StockPlaceSuggestion.php';
$service = (string) file_get_contents($servicePath);
assertAp11c(is_readable($servicePath), 'Klasse StockPlaceSuggestion vorhanden');
assertAp11c(str_contains($service, 'Maß fehlt'), 'Fehlendes Maß heißt Maß fehlt');
assertAp11c(str_contains($service, 'nicht erfasst'), 'Fehlendes Platzkriterium heißt nicht erfasst');
assertAp11c(str_contains($service, 'StockArticlePropertyHints::forArticle'), 'Vorschlag liest die Lagerhinweise');
assertAp11c(!preg_match('/\b(INSERT|UPDATE|DELETE)\b/i', $service), 'Vorschlag schreibt keine Platzdaten');
assertAp11c(!preg_match('/dg_stock_movements/i', $service), 'Vorschlag schreibt keine Bestandsbewegung');
assertAp11c(!preg_match('/assignFlexiblePlace|releasePlace/i', $service), 'Vorschlag ändert keine Belegung');

$hints = (string) file_get_contents(DG_ROOT . '/src/Inventory/StockArticlePropertyHints.php');
assertAp11c(str_contains($hints, 'gefahrstoff'), 'Lagerhinweise kennen den Gefahrstoff');

$autoload = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
assertAp11c(str_contains($autoload, 'StockPlaceSuggestion'), 'Autoload kennt den Vorschlag');

$view = (string) file_get_contents(DG_ROOT . '/views/modules/lager.php');
assertAp11c(str_contains($view, 'StockPlaceSuggestion::forArticle'), 'Platz-Check liest den Vorschlag');
assertAp11c(str_contains($view, 'Vorschlag Lagerplatz'), 'Anzeige nennt den Vorschlag');
assertAp11c(str_contains($view, 'dg-place-suggestion'), 'Vorschlag steht im Platz-Check');
assertAp11c(str_contains($view, 'Die Einlagerung bleibt der Wareneingang.'), 'Anzeige lässt die Einlagerung beim Wareneingang');
assertAp11c(str_contains($view, '<table class="dg-table dg-table--compact">'), 'Vorschlag steht in einer Tabelle');
assertAp11c(!preg_match('/\bAP11c?\b/', $view), 'Keine Plan-Codes in der View');

assertAp11c(StockPlaceSuggestion::postsStockMovement() === false, 'postsStockMovement() bleibt false');
assertAp11c(StockPlaceSuggestion::putsAway() === false, 'putsAway() bleibt false');

$places = [
    [
        'id' => 1,
        'is_active' => 1,
        'place_mode' => 'flexible',
        'place_kind' => 'carton',
        'fixed_article_id' => 0,
        'occupied' => false,
        'position_code' => 'A-1-R1-KRT01',
        'shelf_slot_count' => 4,
    ],
    [
        'id' => 2,
        'is_active' => 1,
        'place_mode' => 'flexible',
        'place_kind' => 'unit',
        'fixed_article_id' => 0,
        'occupied' => true,
        'position_code' => 'A-1-R1-EIN01',
        'shelf_slot_count' => 4,
    ],
    [
        'id' => 3,
        'is_active' => 1,
        'place_mode' => 'fixed',
        'place_kind' => 'pallet',
        'fixed_article_id' => 10,
        'occupied' => false,
        'position_code' => 'A-1-R1-PAL01',
        'shelf_slot_count' => 0,
    ],
    [
        'id' => 4,
        'is_active' => 1,
        'place_mode' => 'fixed',
        'place_kind' => 'pallet',
        'fixed_article_id' => 99,
        'occupied' => false,
        'position_code' => 'A-1-R1-PAL02',
        'shelf_slot_count' => 2,
    ],
    [
        'id' => 5,
        'is_active' => 0,
        'place_mode' => 'flexible',
        'place_kind' => 'unit',
        'fixed_article_id' => 0,
        'occupied' => false,
        'position_code' => 'A-1-R1-EIN02',
        'shelf_slot_count' => 2,
    ],
];

$full = StockPlaceSuggestion::fromFacts(10, $places, 100.0, 40.0, 20.0, 0.5, 2.0, 8.0, false, null, null, null);
assertAp11c(count($full['rows']) === 2, 'Frei und fest für diesen Artikel ergeben zwei Zeilen');
assertAp11c((string) ($full['rows'][0]['place_label'] ?? '') === 'A-1-R1-KRT01', 'Freier Platz steht im Vorschlag');
assertAp11c((string) ($full['rows'][1]['place_label'] ?? '') === 'A-1-R1-PAL01', 'Fester Platz dieses Artikels steht im Vorschlag');
assertAp11c((string) ($full['rows'][0]['occupancy_label'] ?? '') === 'frei', 'Freier Platz heißt frei');
assertAp11c((string) ($full['rows'][1]['occupancy_label'] ?? '') === 'fest für diesen Artikel', 'Fester Platz nennt die Zuordnung');
assertAp11c((string) ($full['rows'][0]['kind_label'] ?? '') === 'Karton', 'Art Karton steht in der Zeile');
assertAp11c((string) ($full['measures_label'] ?? '') !== 'Maß fehlt', 'Vollständige Artikelmaße stehen daneben');
assertAp11c((string) ($full['rows'][0]['measures_label'] ?? '') === 'nicht erfasst', 'Fehlende Platzmaße heißen nicht erfasst');
assertAp11c((string) ($full['rows'][0]['weight_label'] ?? '') === 'nicht erfasst', 'Fehlendes Höchstgewicht heißt nicht erfasst');
assertAp11c((string) ($full['rows'][0]['temp_label'] ?? '') === 'nicht erfasst', 'Fehlende Temperaturzone heißt nicht erfasst');
assertAp11c((string) ($full['rows'][0]['hazard_label'] ?? '') === 'nicht erfasst', 'Fehlende Gefahrstoffzone heißt nicht erfasst');
assertAp11c((string) ($full['rows'][0]['fit_label'] ?? '') === 'nicht geeignet', 'Artikelmaße allein machen den Platz nicht geeignet');
assertAp11c((string) ($full['rows'][1]['capacity_label'] ?? '') === 'nicht erfasst', 'Stellplatzzahl 0 heißt Kapazität nicht erfasst');
assertAp11c((string) ($full['hazard_label'] ?? '') === 'kein Gefahrstoff', 'Erfasster Nicht-Gefahrstoff bleibt unterscheidbar');
assertAp11c((string) ($full['hazard_hint'] ?? '') === '', 'Ohne Gefahrstoff kein Einlagerungshinweis');
assertAp11c((string) ($full['putaway_note'] ?? '') === 'Die Einlagerung bleibt der Wareneingang.', 'Hinweis lässt die Einlagerung beim Wareneingang');

$labels = array_map(static fn (array $row): string => (string) ($row['place_label'] ?? ''), $full['rows']);
assertAp11c(!in_array('A-1-R1-EIN01', $labels, true), 'Belegter flexibler Platz fehlt');
assertAp11c(!in_array('A-1-R1-PAL02', $labels, true), 'Fester Platz eines anderen Artikels fehlt');
assertAp11c(!in_array('A-1-R1-EIN02', $labels, true), 'Inaktiver Platz fehlt');

$missingMeasure = StockPlaceSuggestion::fromFacts(10, $places, 100.0, null, 20.0, null, null, null, null, null, null, null);
assertAp11c((string) ($missingMeasure['measures_label'] ?? '') === 'Maß fehlt', 'Ohne Maße bleibt der Hinweis Maß fehlt');
assertAp11c((string) ($missingMeasure['measures_note'] ?? '') === 'Maß fehlt', 'Fehlendes Maß erzeugt keinen erfundenen Platzmaßstab');
assertAp11c((string) ($missingMeasure['weight_label'] ?? '') === 'nicht erfasst', 'Fehlendes Gewicht heißt nicht erfasst');
assertAp11c((string) ($missingMeasure['temp_label'] ?? '') === 'nicht erfasst', 'Fehlende Temperatur heißt nicht erfasst');
assertAp11c((string) ($missingMeasure['hazard_label'] ?? '') === 'nicht erfasst', 'Fehlender Gefahrstoff heißt nicht erfasst');
assertAp11c((string) ($missingMeasure['hazard_label'] ?? '') !== 'kein Gefahrstoff', 'Fehlender Gefahrstoff heißt nicht kein Gefahrstoff');
assertAp11c((string) ($missingMeasure['rows'][0]['fit_label'] ?? '') === 'nicht geeignet', 'Fehlendes Platzkriterium macht den Platz nicht geeignet');

$hazard = StockPlaceSuggestion::fromFacts(10, $places, 100.0, 40.0, 20.0, 0.5, 2.0, 8.0, true, true, false, false);
assertAp11c((string) ($hazard['hazard_label'] ?? '') === 'Gefahrstoff', 'Erfasster Gefahrstoff steht daneben');
assertAp11c(str_contains((string) ($hazard['hazard_hint'] ?? ''), 'Gefahrstoff'), 'Gefahrstoff ohne passenden Platz zeigt den Hinweis');
assertAp11c(str_contains((string) ($hazard['hazard_hint'] ?? ''), 'Nicht einlagern'), 'Gefahrstoff lagert nicht still ein');
assertAp11c((string) ($hazard['cooling_label'] ?? '') === 'Kühltransport', 'Kühltransport steht daneben, wenn erfasst');
assertAp11c(StockPlaceSuggestion::putsAway() === false, 'Gefahrstoff-Hinweis lagert nicht ein');

$none = StockPlaceSuggestion::fromFacts(10, [$places[1], $places[3], $places[4]], 100.0, 40.0, 20.0, 0.5, null, null, false, null, null, null);
assertAp11c($none['rows'] === [], 'Ohne freien oder festen Platz entsteht keine Zeile');
assertAp11c((string) ($none['empty_note'] ?? '') === 'Kein freier Platz und kein fester Platz für diesen Artikel.', 'Ohne Kandidat sagt die Zeile den Grund');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Vorschlag (keine DB-Konfiguration in dieser Umgebung)\n";
    echo "AP11c Selftest OK (statisch)\n";
    exit(0);
}

MigrationRunner::runPending();
$pdo = Database::pdo();
assertAp11c(ArticlePropertyRepository::tablesReady(), 'Merkmal-Tabellen bereit');

$articleId = 0;
$otherId = 0;
$locationId = 0;
$hallId = 0;
$shelfId = 0;
$suffix = strtoupper(bin2hex(random_bytes(2)));
$masseWasActive = false;
$lagerungWasActive = false;
$masseGroupId = 0;
$lagerungGroupId = 0;

$movementCount = static function (PDO $pdo, int $articleId): int {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM dg_stock_movements WHERE article_id = :id');
    $stmt->execute(['id' => $articleId]);

    return (int) $stmt->fetchColumn();
};
$occupancyCount = static function (PDO $pdo): int {
    return (int) $pdo->query('SELECT COUNT(*) FROM dg_stock_place_occupancy')->fetchColumn();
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
    $lagerung = ArticlePropertyRepository::findGroupByCode('lagerung');
    assertAp11c($masse !== null && $lagerung !== null, 'Gruppen Maße und Lagerung vorhanden');
    $masseGroupId = (int) ($masse['id'] ?? 0);
    $lagerungGroupId = (int) ($lagerung['id'] ?? 0);
    $masseWasActive = !empty($masse['instance_active']);
    $lagerungWasActive = !empty($lagerung['instance_active']);
    ArticlePropertyRepository::setGroupActive($masseGroupId, true);
    ArticlePropertyRepository::setGroupActive($lagerungGroupId, true);

    $articleId = CalendarArticleRepository::save([
        'article_id' => 0,
        'catalog_kind' => 'product',
        'article_number' => 'AP11C-' . $suffix,
        'title' => 'Selftest Lagerplatzvorschlag',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 2.5,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 1,
        'min_stock' => 0,
        'initial_stock' => 4,
    ]);
    $otherId = CalendarArticleRepository::save([
        'article_id' => 0,
        'catalog_kind' => 'product',
        'article_number' => 'AP11C-X-' . $suffix,
        'title' => 'Selftest anderer Artikel',
        'unit' => 'Stück',
        'tax_type' => 'ust19',
        'price_gross' => 1.0,
        'work_minutes' => 0,
        'is_active' => 1,
        'track_stock' => 1,
        'min_stock' => 0,
        'initial_stock' => 1,
    ]);
    assertAp11c($articleId > 0 && $otherId > 0, 'Artikel für den Vorschlag angelegt');

    $widthId = $propertyId('masse_gewicht', 'breite_mm');
    $lengthId = $propertyId('masse_gewicht', 'laenge_mm');
    $heightId = $propertyId('masse_gewicht', 'hoehe_mm');
    $hazardId = $propertyId('lagerung', 'gefahrstoff');
    assertAp11c($widthId > 0 && $lengthId > 0 && $heightId > 0 && $hazardId > 0, 'Maß- und Gefahrstofffelder vorhanden');

    ArticlePropertyRepository::setValue($articleId, $lengthId, '100');
    ArticlePropertyRepository::setValue($articleId, $heightId, '20');
    ArticlePropertyRepository::setValue($articleId, $hazardId, '1');

    $locationId = StockStructureRepository::saveLocation([
        'code' => 'T' . $suffix,
        'name' => 'Selftest Ort',
        'is_active' => 1,
    ]);
    $hallId = StockStructureRepository::saveHall([
        'location_id' => $locationId,
        'code' => 'H1',
        'is_active' => 1,
    ]);
    $shelfId = StockStructureRepository::saveShelf([
        'location_id' => $locationId,
        'hall_id' => $hallId,
        'code' => 'R1',
        'slots_pallets' => 1,
        'slots_cartons' => 2,
        'slots_units' => 0,
        'is_active' => 1,
    ]);
    $shelfPlaces = StockStructureRepository::placesForShelf($shelfId);
    assertAp11c(count($shelfPlaces) === 3, 'Selftest-Regal hat drei Plätze');
    $palletId = 0;
    $cartonFreeId = 0;
    $cartonBusyId = 0;
    foreach ($shelfPlaces as $shelfPlace) {
        $kind = (string) ($shelfPlace['place_kind'] ?? '');
        $placeId = (int) ($shelfPlace['id'] ?? 0);
        if ($kind === 'pallet') {
            $palletId = $placeId;
        } elseif ($kind === 'carton' && $cartonFreeId < 1) {
            $cartonFreeId = $placeId;
        } elseif ($kind === 'carton') {
            $cartonBusyId = $placeId;
        }
    }
    assertAp11c($palletId > 0 && $cartonFreeId > 0 && $cartonBusyId > 0, 'Palette und zwei Kartonplätze vorhanden');
    StockStructureRepository::savePlace([
        'id' => $palletId,
        'place_mode' => 'fixed',
        'fixed_article_id' => $articleId,
        'is_active' => 1,
    ]);
    StockPlaceService::assignFlexiblePlace($otherId, $cartonBusyId, 1);

    $beforeMove = $movementCount($pdo, $articleId);
    $beforeOcc = $occupancyCount($pdo);
    $stockBefore = (float) ((CalendarArticleRepository::findById($articleId)['stock_qty'] ?? 0));

    $live = StockPlaceSuggestion::forArticle($articleId);
    assertAp11c((string) ($live['measures_label'] ?? '') === 'Maß fehlt', 'Live fehlendes Maß heißt Maß fehlt');
    assertAp11c(str_contains((string) ($live['hazard_hint'] ?? ''), 'Gefahrstoff'), 'Live Gefahrstoff zeigt den Hinweis');
    assertAp11c(count($live['rows']) === 2, 'Live freier Karton und fester Palettenplatz');
    $liveLabels = array_map(static fn (array $row): string => (string) ($row['occupancy_label'] ?? ''), $live['rows']);
    assertAp11c(in_array('frei', $liveLabels, true), 'Live freier Platz steht im Vorschlag');
    assertAp11c(in_array('fest für diesen Artikel', $liveLabels, true), 'Live fester Platz dieses Artikels steht im Vorschlag');
    foreach ($live['rows'] as $row) {
        assertAp11c((string) ($row['measures_label'] ?? '') === 'nicht erfasst', 'Live fehlende Platzmaße heißen nicht erfasst');
        assertAp11c((string) ($row['fit_label'] ?? '') === 'nicht geeignet', 'Live Platz ohne Gegenangabe ist nicht geeignet');
        assertAp11c((string) ($row['capacity_label'] ?? '') !== '', 'Live Kapazität ist benannt');
    }

    ArticlePropertyRepository::setValue($articleId, $widthId, '40');
    $complete = StockPlaceSuggestion::forArticle($articleId);
    assertAp11c(str_contains((string) ($complete['measures_label'] ?? ''), '100'), 'Live vollständige Maße stehen daneben');
    assertAp11c(($complete['rows'] ?? []) !== [], 'Live vollständige Maße lassen die Platzzeilen');
    assertAp11c((string) ($complete['rows'][0]['fit_label'] ?? '') === 'nicht geeignet', 'Live Artikelmaße machen den Platz nicht geeignet');

    $after = CalendarArticleRepository::findById($articleId);
    assertAp11c(is_array($after) && (float) ($after['stock_qty'] ?? 0) === $stockBefore, 'Bestand unverändert');
    assertAp11c($movementCount($pdo, $articleId) === $beforeMove, 'Vorschlag schreibt keine Bestandsbewegung');
    assertAp11c($occupancyCount($pdo) === $beforeOcc, 'Vorschlag ändert die Belegung nicht');
    assertAp11c(StockPlaceSuggestion::postsStockMovement() === false, 'postsStockMovement bleibt falsch');
    assertAp11c(StockPlaceSuggestion::putsAway() === false, 'putsAway bleibt falsch');
} finally {
    if ($masseGroupId > 0) {
        ArticlePropertyRepository::setGroupActive($masseGroupId, $masseWasActive);
    }
    if ($lagerungGroupId > 0) {
        ArticlePropertyRepository::setGroupActive($lagerungGroupId, $lagerungWasActive);
    }
    if ($shelfId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_stock_place_occupancy WHERE place_id IN (SELECT id FROM dg_stock_places WHERE shelf_id = :id)')->execute(['id' => $shelfId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_stock_places WHERE shelf_id = :id')->execute(['id' => $shelfId]);
        } catch (Throwable) {
        }
        try {
            $pdo->prepare('DELETE FROM dg_stock_shelves WHERE id = :id')->execute(['id' => $shelfId]);
        } catch (Throwable) {
        }
    }
    if ($hallId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_stock_halls WHERE id = :id')->execute(['id' => $hallId]);
        } catch (Throwable) {
        }
    }
    if ($locationId > 0) {
        try {
            $pdo->prepare('DELETE FROM dg_stock_locations WHERE id = :id')->execute(['id' => $locationId]);
        } catch (Throwable) {
        }
    }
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
        $pdo->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $cleanupId]);
    }
}

echo "AP11c Selftest OK\n";
exit(0);
