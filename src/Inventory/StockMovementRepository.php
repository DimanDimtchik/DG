<?php
declare(strict_types=1);

/** Lagerbewegungen — Audit-Log und Bestandsbasis. */
final class StockMovementRepository
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function forArticle(int $articleId, int $limit = 50): array
    {
        if ($articleId < 1 || !Database::isConfigured()) {
            return [];
        }

        $stmt = Database::pdo()->prepare(
            'SELECT m.*, u.display_name AS created_by_name
             FROM dg_stock_movements m
             LEFT JOIN dg_users u ON u.id = m.created_by
             WHERE m.article_id = :article_id
             ORDER BY m.movement_date DESC, m.id DESC
             LIMIT ' . max(1, min(200, $limit))
        );
        $stmt->execute(['article_id' => $articleId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function recent(int $limit = 30): array
    {
        return self::paginate(1, 'all', max(1, min(200, $limit)))['items'];
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int, per_page_key: string}
     */
    public static function paginate(int $page = 1, string $perPageKey = ListPagination::DEFAULT, int $hardCap = 5000): array
    {
        $perPageKey = ListPagination::parsePerPageKey($perPageKey);
        if (!Database::isConfigured()) {
            return ListPagination::emptyResult($perPageKey);
        }
        $total = min((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_stock_movements')->fetchColumn(), max(1, $hardCap));
        $meta = ListPagination::sliceMeta($total, $page, $perPageKey);
        $sql = 'SELECT m.*, a.article_number, a.title, a.unit
             FROM dg_stock_movements m
             INNER JOIN dg_calendar_articles a ON a.id = m.article_id
             ORDER BY m.movement_date DESC, m.id DESC';
        if ($meta['show_all'] || $total === 0) {
            $stmt = Database::pdo()->query($sql . ' LIMIT ' . max(1, $hardCap));
            $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        } else {
            $stmt = Database::pdo()->prepare($sql . ' LIMIT :limit OFFSET :offset');
            $stmt->bindValue(':limit', $meta['limit'], PDO::PARAM_INT);
            $stmt->bindValue(':offset', $meta['offset'], PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        return ListPagination::result($rows, $total, $meta);
    }

    /** @return list<array<string, mixed>> */
    public static function forPlace(int $placeId, int $limit = 20): array
    {
        if ($placeId < 1 || !Database::isConfigured()) {
            return [];
        }

        $stmt = Database::pdo()->prepare(
            'SELECT m.*, a.article_number, a.title, a.unit
             FROM dg_stock_movements m
             INNER JOIN dg_calendar_articles a ON a.id = m.article_id
             WHERE m.place_id = :place_id
             ORDER BY m.movement_date DESC, m.id DESC
             LIMIT ' . max(1, min(100, $limit))
        );
        $stmt->execute(['place_id' => $placeId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return list<array<string, mixed>> */
    public static function forPackage(int $packageId, int $limit = 20): array
    {
        if ($packageId < 1 || !Database::isConfigured()) {
            return [];
        }

        $stmt = Database::pdo()->prepare(
            'SELECT m.*, a.article_number, a.title, a.unit
             FROM dg_stock_movements m
             INNER JOIN dg_calendar_articles a ON a.id = m.article_id
             WHERE m.package_id = :package_id
             ORDER BY m.movement_date DESC, m.id DESC
             LIMIT ' . max(1, min(100, $limit))
        );
        $stmt->execute(['package_id' => $packageId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return list<array<string, mixed>> */
    public static function forShelf(int $shelfId, int $limit = 20): array
    {
        if ($shelfId < 1 || !Database::isConfigured()) {
            return [];
        }

        $stmt = Database::pdo()->prepare(
            'SELECT m.*, a.article_number, a.title, a.unit
             FROM dg_stock_movements m
             INNER JOIN dg_calendar_articles a ON a.id = m.article_id
             INNER JOIN dg_stock_places p ON p.id = m.place_id
             WHERE p.shelf_id = :shelf_id
             ORDER BY m.movement_date DESC, m.id DESC
             LIMIT ' . max(1, min(100, $limit))
        );
        $stmt->execute(['shelf_id' => $shelfId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return list<array<string, mixed>> */
    public static function forHall(int $hallId, int $limit = 20): array
    {
        if ($hallId < 1 || !Database::isConfigured()) {
            return [];
        }

        $stmt = Database::pdo()->prepare(
            'SELECT m.*, a.article_number, a.title, a.unit
             FROM dg_stock_movements m
             INNER JOIN dg_calendar_articles a ON a.id = m.article_id
             INNER JOIN dg_stock_places p ON p.id = m.place_id
             WHERE p.hall_id = :hall_id
             ORDER BY m.movement_date DESC, m.id DESC
             LIMIT ' . max(1, min(100, $limit))
        );
        $stmt->execute(['hall_id' => $hallId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return list<array<string, mixed>> */
    public static function forLocation(int $locationId, int $limit = 20): array
    {
        if ($locationId < 1 || !Database::isConfigured()) {
            return [];
        }

        $stmt = Database::pdo()->prepare(
            'SELECT m.*, a.article_number, a.title, a.unit
             FROM dg_stock_movements m
             INNER JOIN dg_calendar_articles a ON a.id = m.article_id
             INNER JOIN dg_stock_places p ON p.id = m.place_id
             WHERE p.location_id = :location_id
             ORDER BY m.movement_date DESC, m.id DESC
             LIMIT ' . max(1, min(100, $limit))
        );
        $stmt->execute(['location_id' => $locationId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function deleteForVoucher(int $voucherId): void
    {
        if ($voucherId < 1 || !Database::isConfigured()) {
            return;
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT DISTINCT article_id FROM dg_stock_movements WHERE voucher_id = :vid');
        $stmt->execute(['vid' => $voucherId]);
        $articleIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);

        $del = $pdo->prepare('DELETE FROM dg_stock_movements WHERE voucher_id = :vid');
        $del->execute(['vid' => $voucherId]);

        foreach ($articleIds as $articleId) {
            StockMovementRepository::recalculateArticleStock($articleId);
        }
    }

    public static function insert(
        int $articleId,
        string $movementDate,
        float $quantity,
        string $reason,
        ?int $voucherId = null,
        ?int $inventoryId = null,
        string $note = '',
        ?int $userId = null,
        ?int $placeId = null,
        ?int $packageId = null,
        ?int $lotId = null,
    ): int {
        if ($articleId < 1 || !Database::isConfigured()) {
            return 0;
        }

        $lotId = $lotId !== null && $lotId > 0 ? $lotId : null;
        $article = CalendarArticleRepository::findById($articleId);
        if ($article !== null && StockLotRepository::tableReady()) {
            StockLotService::assertLotAllowedForInsert($article, $lotId);
        }

        $pdo = Database::pdo();
        $hasLotCol = self::hasLotColumn();
        if ($hasLotCol) {
            $stmt = $pdo->prepare(
                'INSERT INTO dg_stock_movements
                 (article_id, place_id, package_id, lot_id, movement_date, quantity, reason, voucher_id, inventory_id, note, created_by)
                 VALUES
                 (:article_id, :place_id, :package_id, :lot_id, :movement_date, :quantity, :reason, :voucher_id, :inventory_id, :note, :created_by)'
            );
            $stmt->execute([
                'article_id' => $articleId,
                'place_id' => $placeId !== null && $placeId > 0 ? $placeId : null,
                'package_id' => $packageId !== null && $packageId > 0 ? $packageId : null,
                'lot_id' => $lotId,
                'movement_date' => $movementDate,
                'quantity' => round($quantity, 3),
                'reason' => self::sanitizeReason($reason),
                'voucher_id' => $voucherId !== null && $voucherId > 0 ? $voucherId : null,
                'inventory_id' => $inventoryId !== null && $inventoryId > 0 ? $inventoryId : null,
                'note' => mb_substr(trim($note), 0, 500),
                'created_by' => $userId !== null && $userId > 0 ? $userId : null,
            ]);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO dg_stock_movements
                 (article_id, place_id, package_id, movement_date, quantity, reason, voucher_id, inventory_id, note, created_by)
                 VALUES
                 (:article_id, :place_id, :package_id, :movement_date, :quantity, :reason, :voucher_id, :inventory_id, :note, :created_by)'
            );
            $stmt->execute([
                'article_id' => $articleId,
                'place_id' => $placeId !== null && $placeId > 0 ? $placeId : null,
                'package_id' => $packageId !== null && $packageId > 0 ? $packageId : null,
                'movement_date' => $movementDate,
                'quantity' => round($quantity, 3),
                'reason' => self::sanitizeReason($reason),
                'voucher_id' => $voucherId !== null && $voucherId > 0 ? $voucherId : null,
                'inventory_id' => $inventoryId !== null && $inventoryId > 0 ? $inventoryId : null,
                'note' => mb_substr(trim($note), 0, 500),
                'created_by' => $userId !== null && $userId > 0 ? $userId : null,
            ]);
        }

        self::recalculateArticleStock($articleId);

        return (int) $pdo->lastInsertId();
    }

    private static function hasLotColumn(): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        if (!Database::isConfigured()) {
            return $ready = false;
        }
        try {
            MigrationRunner::runPending();
            $stmt = Database::pdo()->query("SHOW COLUMNS FROM dg_stock_movements LIKE 'lot_id'");
            $ready = $stmt !== false && $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            $ready = false;
        }

        return $ready;
    }

    public static function recalculateArticleStock(int $articleId): void
    {
        if ($articleId < 1 || !Database::isConfigured()) {
            return;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT COALESCE(SUM(quantity), 0) FROM dg_stock_movements WHERE article_id = :id'
        );
        $stmt->execute(['id' => $articleId]);
        $sum = round((float) ($stmt->fetchColumn() ?: 0), 3);

        $upd = Database::pdo()->prepare(
            'UPDATE dg_calendar_articles SET stock_qty = :qty WHERE id = :id AND track_stock = 1'
        );
        $upd->execute(['qty' => $sum, 'id' => $articleId]);
    }

    public static function sanitizeReason(string $reason): string
    {
        $reason = strtolower(trim($reason));
        $allowed = ['purchase', 'sale', 'adjustment', 'inventory', 'opening', 'reversal', 'receipt', 'issue'];

        return in_array($reason, $allowed, true) ? $reason : 'adjustment';
    }

    public static function reasonLabel(string $reason): string
    {
        return match (self::sanitizeReason($reason)) {
            'purchase' => 'Wareneingang (Einkauf)',
            'receipt' => 'Wareneingang',
            'sale' => 'Warenausgang (Verkauf)',
            'issue' => 'Warenausgang',
            'adjustment' => 'Manuelle Korrektur',
            'inventory' => 'Inventur',
            'opening' => 'Anfangsbestand',
            'reversal' => 'Storno / Beleg gelöscht',
            default => 'Bewegung',
        };
    }
}
