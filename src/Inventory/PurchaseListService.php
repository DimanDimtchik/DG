<?php
declare(strict_types=1);

/** Einkaufsliste: Rebuild aus Mindestbestand, Fehlmenge aus Beleg, Ignore/Status. */
final class PurchaseListService
{
    public const NOT_RECORDED = 'nicht erfasst';

    /** Der Vorschlag bucht keinen Bestand. */
    public static function postsStockMovement(): bool
    {
        return false;
    }

    /** Der Vorschlag legt keine Bestellung an. */
    public static function placesOrder(): bool
    {
        return false;
    }

    /**
     * Artikel mit track_stock und Nachbestellbedarf → open-Eintrag
     * (überspringt status=ignored und status=ordered).
     *
     * @return int Anzahl neu angelegter oder aktualisierter Einträge
     */
    public static function rebuildFromStock(): int
    {
        if (!Database::isConfigured() || !PurchaseListRepository::tableReady()) {
            return 0;
        }

        MigrationRunner::runPending();

        try {
            $stmt = Database::pdo()->query(
                "SELECT id, stock_qty, min_stock, unit
                 FROM dg_calendar_articles
                 WHERE track_stock = 1
                   AND catalog_kind = 'product'
                   AND is_active = 1"
            );
        } catch (Throwable) {
            return 0;
        }

        $count = 0;
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $ids = array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $rows);
        $reservedMap = StockReservationService::reservedQtyByArticleIds($ids);
        $onOrderMap = PurchaseListRepository::onOrderQtyByArticleIds($ids);
        $sourcesMap = ArticlePurchaseSourceRepository::forArticles($ids);
        $packMap = ArticlePackUnitRepository::forArticles($ids);

        foreach ($rows as $row) {
            $articleId = (int) ($row['id'] ?? 0);
            if ($articleId < 1) {
                continue;
            }
            $stockQty = round((float) ($row['stock_qty'] ?? 0), 3);
            $minStock = round((float) ($row['min_stock'] ?? 0), 3);
            $reserved = round((float) ($reservedMap[$articleId] ?? 0), 3);
            $onOrder = round((float) ($onOrderMap[$articleId] ?? 0), 3);
            $available = round($stockQty - $reserved, 3);

            if (!self::needsRestock($stockQty, $available, $minStock, $onOrder)) {
                continue;
            }

            $unit = trim((string) ($row['unit'] ?? ''));
            $proposal = self::reorderSuggestion(
                $stockQty,
                $available,
                $minStock,
                $onOrder,
                $unit !== '' ? $unit : 'Stück',
                self::preferredSource($sourcesMap[$articleId] ?? []),
                $packMap[$articleId] ?? []
            );
            $suggested = (float) ($proposal['suggested_qty'] ?? 0);
            if ($suggested < 0.0005) {
                continue;
            }

            if (PurchaseListRepository::upsertOpen(
                $articleId,
                PurchaseListRepository::REASON_BELOW_MIN,
                $suggested
            )) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Zielbestand: ohne Mindestmenge → 1 Stück im Lager;
     * mit Mindestmenge → Mindestmenge + 1.
     */
    public static function restockTarget(float $minStock): float
    {
        return $minStock > 0.0005 ? round($minStock + 1.0, 3) : 1.0;
    }

    /** Nachbestellbedarf unter Berücksichtigung bereits nachbestellter Mengen. */
    public static function needsRestock(
        float $stockQty,
        float $available,
        float $minStock,
        float $onOrder = 0.0
    ): bool {
        return self::suggestedRestockQty($stockQty, $available, $minStock, $onOrder) > 0.0005;
    }

    /**
     * Vorschlag: Differenz bis Zielbestand (Min+1 bzw. 1), abzüglich Nachbestellt.
     */
    public static function suggestedRestockQty(
        float $stockQty,
        float $available,
        float $minStock,
        float $onOrder = 0.0
    ): float {
        $target = self::restockTarget($minStock);
        $onOrder = max(0.0, round($onOrder, 3));
        $suggested = max(
            0.0,
            round($target - ($available + $onOrder), 3),
            round($target - ($stockQty + $onOrder), 3)
        );

        return $suggested;
    }

    /** Hinweistext ohne Shop-URL. */
    public static function manualOrderHint(string $supplierLabel, float $suggestedQty, string $unit): string
    {
        $supplier = trim($supplierLabel);
        if ($supplier === '') {
            $supplier = 'Ihrem Lieferanten (keine Einkaufsquelle hinterlegt)';
        }
        $qtyLabel = StockMovementService::formatQty($suggestedQty, $unit !== '' ? $unit : 'Stück');

        return 'Bitte bestellen Sie bei ' . $supplier . ' — ' . $qtyLabel . '.';
    }

    /** Fehlmenge aus Beleg → Einkaufsliste (wenn nicht ignored/ordered). */
    public static function ensureForShortage(int $articleId, float $qty, ?int $voucherId = null): bool
    {
        if ($articleId < 1 || $qty < 0.0005) {
            return false;
        }
        if (!StockPurchaseSettings::usesPurchaseList()) {
            return false;
        }

        MigrationRunner::runPending();
        if (!PurchaseListRepository::tableReady()) {
            return false;
        }

        $article = CalendarArticleRepository::findById($articleId);
        if ($article === null || empty($article['track_stock'])) {
            return false;
        }

        $stockQty = round((float) ($article['stock_qty'] ?? 0), 3);
        $minStock = round((float) ($article['min_stock'] ?? 0), 3);
        $reserved = StockReservationService::reservedQty($articleId);
        $available = round($stockQty - $reserved, 3);
        $onOrder = PurchaseListRepository::onOrderQty($articleId);
        $suggested = max(
            round($qty, 3),
            self::suggestedRestockQty($stockQty, $available, $minStock, $onOrder)
        );
        $unit = trim((string) ($article['unit'] ?? ''));
        $proposal = self::reorderSuggestion(
            $stockQty,
            $available,
            $minStock,
            $onOrder,
            $unit !== '' ? $unit : 'Stück',
            ArticlePurchaseSourceRepository::preferredForArticle($articleId),
            ArticlePackUnitRepository::forArticle($articleId)
        );
        $suggested = max($suggested, (float) ($proposal['suggested_qty'] ?? 0));

        return PurchaseListRepository::upsertOpen(
            $articleId,
            PurchaseListRepository::REASON_MISSING_FOR_VOUCHER,
            $suggested,
            $voucherId,
            $voucherId !== null && $voucherId > 0 ? ('Beleg #' . $voucherId) : ''
        );
    }

    public static function ignore(int $id, ?int $userId = null): void
    {
        PurchaseListRepository::setStatus($id, PurchaseListRepository::STATUS_IGNORED, $userId);
    }

    public static function restore(int $id): void
    {
        PurchaseListRepository::setStatus($id, PurchaseListRepository::STATUS_OPEN);
    }

    /**
     * Markiert als bestellt; optional tatsächliche Bestellmenge setzen.
     * Liefert bevorzugte Shop-URL (leer = manuell).
     */
    public static function markOrdered(int $id, ?float $orderedQty = null): string
    {
        $row = PurchaseListRepository::findById($id);
        if ($row === null) {
            return '';
        }
        if ($orderedQty !== null && $orderedQty > 0.0005) {
            PurchaseListRepository::updateSuggestedQty($id, $orderedQty);
        }
        PurchaseListRepository::setStatus($id, PurchaseListRepository::STATUS_ORDERED);
        $articleId = (int) ($row['article_id'] ?? 0);

        return $articleId > 0 ? ArticlePurchaseSourceRepository::preferredOrderUrl($articleId) : '';
    }

    /**
     * Amazon Business: Status ordered + externe Bestellreferenz (Migration 142).
     * Liefert die gespeicherte Order-ID bei Erfolg, sonst leer.
     */
    public static function markAmazonOrdered(
        int $id,
        string $externalOrderId,
        ?float $orderedQty = null,
        ?string $payload = null,
        string $channel = PurchaseListRepository::CHANNEL_AMAZON_BUSINESS
    ): string {
        $externalOrderId = trim($externalOrderId);
        if ($id < 1 || $externalOrderId === '') {
            return '';
        }
        $row = PurchaseListRepository::findById($id);
        if ($row === null) {
            return '';
        }
        self::markOrdered($id, $orderedQty);
        if (!PurchaseListRepository::setExternalOrder($id, $externalOrderId, $channel, $payload)) {
            return '';
        }
        $fresh = PurchaseListRepository::findById($id);

        return is_array($fresh) ? (string) ($fresh['external_order_id'] ?? '') : '';
    }

    /** Nachbestellte Menge korrigieren (status=ordered oder open). */
    public static function updateQty(int $id, float $qty): bool
    {
        if ($id < 1 || $qty < 0.0005) {
            return false;
        }
        $row = PurchaseListRepository::findById($id);
        if ($row === null) {
            return false;
        }
        $status = (string) ($row['status'] ?? '');
        if ($status !== PurchaseListRepository::STATUS_ORDERED
            && $status !== PurchaseListRepository::STATUS_OPEN) {
            return false;
        }

        return PurchaseListRepository::updateSuggestedQty($id, $qty);
    }

    /**
     * Manuell Nachbestellung erfassen (z. B. Jahresvorrat / Sonderangebot),
     * auch wenn der Artikel nicht auf der Einkaufsliste stand.
     */
    public static function registerManualOrder(int $articleId, float $qty, string $note = ''): bool
    {
        if ($articleId < 1 || $qty < 0.0005) {
            return false;
        }
        MigrationRunner::runPending();
        if (!PurchaseListRepository::tableReady()) {
            return false;
        }
        $article = CalendarArticleRepository::findById($articleId);
        if ($article === null || empty($article['track_stock'])) {
            return false;
        }
        if ((string) ($article['catalog_kind'] ?? '') !== CalendarArticleCatalog::KIND_PRODUCT) {
            return false;
        }

        return PurchaseListRepository::upsertOrdered($articleId, $qty, $note);
    }

    /** @param mixed $raw */
    public static function parseQtyInput(mixed $raw): ?float
    {
        $s = trim((string) $raw);
        if ($s === '') {
            return null;
        }
        $s = str_replace([' ', "\xc2\xa0"], '', $s);
        $s = str_replace(',', '.', $s);
        if (!is_numeric($s)) {
            return null;
        }
        $qty = round((float) $s, 3);

        return $qty > 0.0005 ? $qty : null;
    }

    public static function markDone(int $id): void
    {
        PurchaseListRepository::setStatus($id, PurchaseListRepository::STATUS_DONE);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listOpen(): array
    {
        return self::enrichRows(PurchaseListRepository::listByStatus(PurchaseListRepository::STATUS_OPEN));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listOrdered(): array
    {
        return self::enrichRows(PurchaseListRepository::listByStatus(PurchaseListRepository::STATUS_ORDERED));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listIgnored(): array
    {
        return self::enrichRows(PurchaseListRepository::listByStatus(PurchaseListRepository::STATUS_IGNORED));
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function enrichRows(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $ids = array_map(static fn (array $r): int => (int) ($r['article_id'] ?? 0), $rows);
        $sourcesMap = ArticlePurchaseSourceRepository::forArticles($ids);
        $out = [];
        foreach ($rows as $row) {
            $articleId = (int) ($row['article_id'] ?? 0);
            $snap = StockAvailabilityService::snapshot($articleId) ?? [];
            $article = CalendarArticleRepository::findById($articleId) ?? [];
            $sources = $sourcesMap[$articleId] ?? [];
            $preferred = null;
            foreach ($sources as $src) {
                if (!empty($src['is_preferred'])) {
                    $preferred = $src;
                    break;
                }
            }
            if ($preferred === null && $sources !== []) {
                $preferred = $sources[0];
            }
            $unit = $snap['unit'] ?? ((string) ($article['unit'] ?? 'Stück'));
            $suggestedQty = round((float) ($row['suggested_qty'] ?? 0), 3);
            $proposal = self::reorderSuggestion(
                (float) ($snap['stock_qty'] ?? ($article['stock_qty'] ?? 0)),
                (float) ($snap['available'] ?? 0),
                (float) ($snap['min_stock'] ?? ($article['min_stock'] ?? 0)),
                (float) ($snap['on_order'] ?? 0),
                (string) $unit,
                $preferred,
                ArticlePackUnitRepository::forArticle($articleId),
                $suggestedQty
            );
            $reorderLabel = (string) ($preferred['label'] ?? '');
            $reorderUrl = (string) ($preferred['order_url'] ?? '');
            $row['article_number'] = (string) ($article['article_number'] ?? '');
            $row['article_title'] = (string) ($snap['title'] ?? ($article['title'] ?? ''));
            $row['unit'] = $unit;
            $row['stock_qty'] = $snap['stock_qty'] ?? 0.0;
            $row['available_qty'] = $snap['available'] ?? 0.0;
            $row['min_stock'] = $snap['min_stock'] ?? 0.0;
            $row['reserved_qty'] = $snap['reserved'] ?? 0.0;
            $row['on_order_qty'] = $snap['on_order'] ?? 0.0;
            $row['stock_label'] = StockMovementService::formatQty((float) $row['stock_qty'], $unit);
            $row['available_label'] = StockMovementService::formatQty((float) $row['available_qty'], $unit);
            $row['min_label'] = StockMovementService::formatQty((float) $row['min_stock'], $unit);
            $row['on_order_label'] = StockMovementService::formatQty((float) $row['on_order_qty'], $unit);
            $row['suggested_label'] = (string) ($proposal['suggested_label'] ?? StockMovementService::formatQty($suggestedQty, $unit));
            $row['min_order_label'] = (string) ($proposal['min_order_label'] ?? self::NOT_RECORDED);
            $row['lead_time_label'] = (string) ($proposal['lead_time_label'] ?? self::NOT_RECORDED);
            $row['order_unit_label'] = (string) ($proposal['order_unit_label'] ?? self::NOT_RECORDED);
            $row['order_qty_label'] = (string) ($proposal['order_qty_label'] ?? '');
            $row['reason_label'] = PurchaseListRepository::reasonLabel((string) ($row['reason'] ?? ''));
            $row['reorder_url'] = $reorderUrl;
            $row['reorder_label'] = $reorderLabel;
            $row['has_purchase_source'] = $preferred !== null;
            $row['manual_order_hint'] = self::manualOrderHint($reorderLabel, $suggestedQty, $unit);
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Vorschläge für die Bestandsliste. Liest Quellen und Pack-Einheiten, bestellt nicht.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public static function suggestionsForStockRows(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $sourcesMap = $ids === [] ? [] : ArticlePurchaseSourceRepository::forArticles($ids);
        $packMap = $ids === [] ? [] : ArticlePackUnitRepository::forArticles($ids);
        $out = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $unit = trim((string) ($row['unit'] ?? ''));
            $out[$id] = self::reorderSuggestion(
                (float) ($row['stock_qty'] ?? 0),
                (float) ($row['available_qty'] ?? ($row['available'] ?? 0)),
                (float) ($row['min_stock'] ?? 0),
                (float) ($row['on_order_qty'] ?? ($row['on_order'] ?? 0)),
                $unit !== '' ? $unit : 'Stück',
                self::preferredSource($sourcesMap[$id] ?? []),
                $packMap[$id] ?? []
            );
        }

        return $out;
    }

    /**
     * Menge aus Mindestbestand, danach Mindestmenge der Quelle.
     * Ohne Quelle bleibt die Menge beim Mindestbestand.
     *
     * @param array<string, mixed>|null $source
     * @param list<array<string, mixed>> $packUnits
     * @return array{
     *   suggested_qty: float,
     *   suggested_label: string,
     *   min_order_label: string,
     *   lead_time_label: string,
     *   order_unit_label: string,
     *   order_qty_label: string,
     *   converted: bool,
     *   unknown_unit: bool
     * }
     */
    public static function reorderSuggestion(
        float $stockQty,
        float $available,
        float $minStock,
        float $onOrder,
        string $stockUnit,
        ?array $source,
        array $packUnits = [],
        ?float $storedQty = null
    ): array {
        $stockUnit = trim($stockUnit) !== '' ? trim($stockUnit) : 'Stück';
        $base = self::suggestedRestockQty($stockQty, $available, $minStock, $onOrder);
        $suggested = $storedQty !== null ? max(0.0, round($storedQty, 3)) : $base;

        if ($source === null) {
            return [
                'suggested_qty' => $suggested,
                'suggested_label' => StockMovementService::formatQty($suggested, $stockUnit),
                'min_order_label' => self::NOT_RECORDED,
                'lead_time_label' => self::NOT_RECORDED,
                'order_unit_label' => self::NOT_RECORDED,
                'order_qty_label' => '',
                'converted' => false,
                'unknown_unit' => false,
            ];
        }

        $unitInfo = self::orderUnitInfo($source, $packUnits, $stockUnit);
        $minLabel = self::NOT_RECORDED;
        $minRaw = $source['min_order_qty'] ?? null;
        if ($minRaw !== null && $minRaw !== '') {
            $minOrder = round((float) $minRaw, 6);
            $minUnit = $unitInfo['converted'] || $unitInfo['unknown']
                ? $unitInfo['label']
                : $stockUnit;
            $minLabel = StockMovementService::formatQty($minOrder, $minUnit);
            if ($storedQty === null && $minOrder > 0.0000005) {
                $minInStock = $unitInfo['converted']
                    ? round($minOrder * $unitInfo['factor'], 3)
                    : round($minOrder, 3);
                if ($minInStock > $suggested + 0.0005) {
                    $suggested = $minInStock;
                }
            }
        }

        $leadLabel = self::NOT_RECORDED;
        $leadRaw = $source['lead_time_days'] ?? null;
        if ($leadRaw !== null && $leadRaw !== '') {
            $days = (int) $leadRaw;
            $leadLabel = $days === 1 ? '1 Tag' : $days . ' Tage';
        }

        $suggested = round($suggested, 3);
        $orderQtyLabel = '';
        if ($unitInfo['converted'] && $unitInfo['factor'] > 0) {
            $orderQty = round($suggested / $unitInfo['factor'], 6);
            $orderQtyLabel = StockMovementService::formatQty($orderQty, $unitInfo['label']);
        } elseif ($unitInfo['unknown']) {
            $orderQtyLabel = $unitInfo['label'];
        }

        return [
            'suggested_qty' => $suggested,
            'suggested_label' => StockMovementService::formatQty($suggested, $stockUnit),
            'min_order_label' => $minLabel,
            'lead_time_label' => $leadLabel,
            'order_unit_label' => $unitInfo['label'],
            'order_qty_label' => $orderQtyLabel,
            'converted' => $unitInfo['converted'],
            'unknown_unit' => $unitInfo['unknown'],
        ];
    }

    /**
     * @param list<array<string, mixed>> $sources
     * @return array<string, mixed>|null
     */
    private static function preferredSource(array $sources): ?array
    {
        if ($sources === []) {
            return null;
        }
        foreach ($sources as $source) {
            if (!empty($source['is_preferred'])) {
                return $source;
            }
        }

        return $sources[0];
    }

    /**
     * @param array<string, mixed> $source
     * @param list<array<string, mixed>> $packUnits
     * @return array{label: string, factor: float, converted: bool, unknown: bool}
     */
    private static function orderUnitInfo(array $source, array $packUnits, string $stockUnit): array
    {
        $code = ArticlePackUnitRepository::normalizeCode((string) ($source['order_unit_code'] ?? ''));
        if ($code === '' || $code === ArticleUnitConversion::STOCK_CODE || $code === 'lager') {
            return [
                'label' => $stockUnit,
                'factor' => 1.0,
                'converted' => false,
                'unknown' => false,
            ];
        }
        foreach ($packUnits as $unit) {
            $unitCode = ArticlePackUnitRepository::normalizeCode((string) ($unit['code'] ?? ''));
            if ($unitCode !== $code) {
                continue;
            }
            $factor = (float) ($unit['factor_to_stock'] ?? 0);
            if ($factor <= 0) {
                break;
            }
            $label = trim((string) ($unit['label'] ?? ''));

            return [
                'label' => $label !== '' ? $label : $code,
                'factor' => $factor,
                'converted' => true,
                'unknown' => false,
            ];
        }

        return [
            'label' => $code,
            'factor' => 1.0,
            'converted' => false,
            'unknown' => true,
        ];
    }
}
