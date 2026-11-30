<?php
declare(strict_types=1);

/** Inventur — gezählter Bestand vs. Buchbestand (optional je Charge). */
final class StockInventoryService
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function openInventories(): array
    {
        if (!Database::isConfigured()) {
            return [];
        }

        MigrationRunner::runPending();

        $stmt = Database::pdo()->query(
            "SELECT * FROM dg_stock_inventories WHERE status = 'open' ORDER BY inventory_date DESC, id DESC"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(int $inventoryId): ?array
    {
        if ($inventoryId < 1 || !Database::isConfigured()) {
            return null;
        }

        $stmt = Database::pdo()->prepare('SELECT * FROM dg_stock_inventories WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $inventoryId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function linesForInventory(int $inventoryId): array
    {
        if ($inventoryId < 1 || !Database::isConfigured()) {
            return [];
        }

        $hasLot = self::hasLotColumn();
        $sql = $hasLot
            ? 'SELECT l.*, a.article_number, a.title, a.unit,
                    a.stock_ort, a.stock_halle, a.stock_regal, a.stock_platz,
                    a.track_lot, a.track_serial, a.track_expiry,
                    lot.lot_code, lot.lot_kind, lot.expiry_date AS lot_expiry_date
             FROM dg_stock_inventory_lines l
             INNER JOIN dg_calendar_articles a ON a.id = l.article_id
             LEFT JOIN dg_stock_lots lot ON lot.id = l.lot_id AND l.lot_id > 0
             WHERE l.inventory_id = :id
             ORDER BY a.stock_ort ASC, a.stock_halle ASC, a.stock_regal ASC, a.stock_platz ASC,
                      a.title ASC, lot.expiry_date ASC, lot.lot_code ASC, l.id ASC'
            : 'SELECT l.*, a.article_number, a.title, a.unit,
                    a.stock_ort, a.stock_halle, a.stock_regal, a.stock_platz
             FROM dg_stock_inventory_lines l
             INNER JOIN dg_calendar_articles a ON a.id = l.article_id
             WHERE l.inventory_id = :id
             ORDER BY a.stock_ort ASC, a.stock_halle ASC, a.stock_regal ASC, a.stock_platz ASC, a.title ASC';

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute(['id' => $inventoryId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function start(string $inventoryDate, string $note, ?int $userId = null): int
    {
        if (!Database::isConfigured()) {
            throw new RuntimeException('Datenbank nicht verbunden.');
        }

        MigrationRunner::runPending();

        if (strtotime($inventoryDate) === false) {
            throw new InvalidArgumentException('Ungültiges Inventurdatum.');
        }
        $inventoryDate = date('Y-m-d', strtotime($inventoryDate));

        $open = self::openInventories();
        if ($open !== []) {
            throw new InvalidArgumentException('Es gibt bereits eine offene Inventur. Bitte zuerst abschließen.');
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO dg_stock_inventories (inventory_date, note, status, created_by)
             VALUES (:inventory_date, :note, \'open\', :created_by)'
        );
        $stmt->execute([
            'inventory_date' => $inventoryDate,
            'note' => mb_substr(trim($note), 0, 500),
            'created_by' => $userId !== null && $userId > 0 ? $userId : null,
        ]);
        $inventoryId = (int) $pdo->lastInsertId();

        $hasLot = self::hasLotColumn();
        $lineStmt = $pdo->prepare(
            $hasLot
                ? 'INSERT INTO dg_stock_inventory_lines
                   (inventory_id, article_id, lot_id, book_quantity, counted_quantity, diff_quantity)
                   VALUES (:inventory_id, :article_id, :lot_id, :book_quantity, 0, 0)'
                : 'INSERT INTO dg_stock_inventory_lines
                   (inventory_id, article_id, book_quantity, counted_quantity, diff_quantity)
                   VALUES (:inventory_id, :article_id, :book_quantity, 0, 0)'
        );

        $articles = StockMovementService::stockOverview(false);
        foreach ($articles as $article) {
            $articleId = (int) ($article['id'] ?? 0);
            if ($articleId < 1) {
                continue;
            }
            if ($hasLot && StockLotService::articleRequiresLot($article)) {
                $lots = StockLotRepository::forArticle($articleId, true);
                $inserted = false;
                foreach ($lots as $lot) {
                    $lotId = (int) ($lot['id'] ?? 0);
                    if ($lotId < 1) {
                        continue;
                    }
                    $qty = round((float) ($lot['qty'] ?? 0), 3);
                    // Auch leere Chargen listen, damit Nachzählung möglich ist.
                    $lineStmt->execute([
                        'inventory_id' => $inventoryId,
                        'article_id' => $articleId,
                        'lot_id' => $lotId,
                        'book_quantity' => $qty,
                    ]);
                    $inserted = true;
                }
                if (!$inserted) {
                    $lineStmt->execute([
                        'inventory_id' => $inventoryId,
                        'article_id' => $articleId,
                        'lot_id' => 0,
                        'book_quantity' => (float) ($article['stock_qty'] ?? 0),
                    ]);
                }
            } elseif ($hasLot) {
                $lineStmt->execute([
                    'inventory_id' => $inventoryId,
                    'article_id' => $articleId,
                    'lot_id' => 0,
                    'book_quantity' => (float) ($article['stock_qty'] ?? 0),
                ]);
            } else {
                $lineStmt->execute([
                    'inventory_id' => $inventoryId,
                    'article_id' => $articleId,
                    'book_quantity' => (float) ($article['stock_qty'] ?? 0),
                ]);
            }
        }

        return $inventoryId;
    }

    /**
     * @param array<int|string, float|string|array<int|string, float|string>> $countedByLineId
     *        bevorzugt: counted[line_id] = qty
     *        Fallback Alt: counted[article_id] = qty
     */
    public static function saveCounts(int $inventoryId, array $countedByLineId): void
    {
        $inventory = self::find($inventoryId);
        if ($inventory === null || ($inventory['status'] ?? '') !== 'open') {
            throw new InvalidArgumentException('Inventur nicht gefunden oder bereits abgeschlossen.');
        }

        $pdo = Database::pdo();
        $hasLot = self::hasLotColumn();

        $fetchById = $pdo->prepare(
            'SELECT id, book_quantity FROM dg_stock_inventory_lines
             WHERE inventory_id = :inv AND id = :lid LIMIT 1'
        );
        $updById = $pdo->prepare(
            'UPDATE dg_stock_inventory_lines
             SET counted_quantity = :counted, diff_quantity = :diff
             WHERE inventory_id = :inv AND id = :lid'
        );

        $fetchByArticle = $pdo->prepare(
            'SELECT id, book_quantity FROM dg_stock_inventory_lines
             WHERE inventory_id = :inv AND article_id = :article
               AND ' . ($hasLot ? 'lot_id = 0' : '1=1') . '
             LIMIT 1'
        );
        $updByArticle = $pdo->prepare(
            'UPDATE dg_stock_inventory_lines
             SET counted_quantity = :counted, diff_quantity = :diff
             WHERE inventory_id = :inv AND article_id = :article'
             . ($hasLot ? ' AND lot_id = 0' : '')
        );

        foreach ($countedByLineId as $key => $counted) {
            if (is_array($counted)) {
                continue;
            }
            $keyInt = (int) $key;
            if ($keyInt < 1) {
                continue;
            }
            $countedQty = round((float) str_replace(',', '.', (string) $counted), 3);

            // Primär: Zeilen-ID (AP9f)
            $fetchById->execute(['inv' => $inventoryId, 'lid' => $keyInt]);
            $row = $fetchById->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $bookQty = round((float) ($row['book_quantity'] ?? 0), 3);
                $updById->execute([
                    'counted' => $countedQty,
                    'diff' => round($countedQty - $bookQty, 3),
                    'inv' => $inventoryId,
                    'lid' => $keyInt,
                ]);
                continue;
            }

            // Fallback: Artikel-ID (Altliste ohne Charge)
            $fetchByArticle->execute(['inv' => $inventoryId, 'article' => $keyInt]);
            $row = $fetchByArticle->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                continue;
            }
            $bookQty = round((float) ($row['book_quantity'] ?? 0), 3);
            $updByArticle->execute([
                'counted' => $countedQty,
                'diff' => round($countedQty - $bookQty, 3),
                'inv' => $inventoryId,
                'article' => $keyInt,
            ]);
        }
    }

    public static function close(int $inventoryId, ?int $userId = null): int
    {
        $inventory = self::find($inventoryId);
        if ($inventory === null || ($inventory['status'] ?? '') !== 'open') {
            throw new InvalidArgumentException('Inventur nicht gefunden oder bereits abgeschlossen.');
        }

        $movementDate = (string) ($inventory['inventory_date'] ?? date('Y-m-d'));
        $lines = self::linesForInventory($inventoryId);
        $applied = 0;

        foreach ($lines as $line) {
            $diff = round((float) ($line['diff_quantity'] ?? 0), 3);
            if (abs($diff) < 0.0005) {
                continue;
            }
            $articleId = (int) ($line['article_id'] ?? 0);
            if ($articleId < 1) {
                continue;
            }
            $lotId = (int) ($line['lot_id'] ?? 0);
            $article = CalendarArticleRepository::findById($articleId);
            if ($article !== null && StockLotService::articleRequiresLot($article) && $lotId < 1) {
                throw new InvalidArgumentException(
                    'Inventurdifferenz für „' . (string) ($article['title'] ?? ('#' . $articleId))
                    . '“ braucht eine Charge/Serie.'
                );
            }

            StockMovementRepository::insert(
                $articleId,
                $movementDate,
                $diff,
                'inventory',
                null,
                $inventoryId,
                'Inventur #' . $inventoryId,
                $userId,
                null,
                null,
                $lotId > 0 ? $lotId : null,
            );
            $applied++;
        }

        $stmt = Database::pdo()->prepare(
            "UPDATE dg_stock_inventories SET status = 'closed', closed_at = NOW() WHERE id = :id"
        );
        $stmt->execute(['id' => $inventoryId]);

        return $applied;
    }

    /**
     * @return list<array<string, string>>
     */
    public static function exportInventoryCsv(int $inventoryId): array
    {
        $rows = [];
        foreach (self::linesForInventory($inventoryId) as $line) {
            $rows[] = [
                'article_number' => (string) ($line['article_number'] ?? ''),
                'title' => (string) ($line['title'] ?? ''),
                'lot_code' => (string) ($line['lot_code'] ?? ''),
                'expiry_date' => (string) ($line['lot_expiry_date'] ?? ''),
                'position_code' => StockPositionCode::fromRow($line),
                'unit' => (string) ($line['unit'] ?? ''),
                'book_quantity' => (string) ($line['book_quantity'] ?? '0'),
                'counted_quantity' => (string) ($line['counted_quantity'] ?? '0'),
                'diff_quantity' => (string) ($line['diff_quantity'] ?? '0'),
            ];
        }

        return $rows;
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
            $stmt = Database::pdo()->query("SHOW COLUMNS FROM dg_stock_inventory_lines LIKE 'lot_id'");
            $ready = $stmt !== false && $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            $ready = false;
        }

        return $ready;
    }
}
