<?php
declare(strict_types=1);

/**
 * AP9b: Chargen/Serien-Logik — Pflicht bei Flags, Mengen aus Bewegungen, FEFO-Hilfe.
 */
final class StockLotService
{
    public static function articleRequiresLot(array $article): bool
    {
        if (empty($article['track_stock'])) {
            return false;
        }

        return !empty($article['track_lot']) || !empty($article['track_serial']);
    }

    public static function articleRequiresExpiry(array $article): bool
    {
        return !empty($article['track_stock']) && !empty($article['track_expiry']);
    }

    /**
     * Flags aus Formular/Import normalisieren (nur Ware + track_stock).
     *
     * @param array<string, mixed> $input
     * @return array{track_lot:int,track_serial:int,track_expiry:int}
     */
    public static function normalizeFlagsFromInput(array $input, string $catalogKind, int $trackStock): array
    {
        if ($catalogKind !== CalendarArticleCatalog::KIND_PRODUCT || $trackStock !== 1) {
            return ['track_lot' => 0, 'track_serial' => 0, 'track_expiry' => 0];
        }
        $trackLot = !empty($input['track_lot']) ? 1 : 0;
        $trackSerial = !empty($input['track_serial']) ? 1 : 0;
        $trackExpiry = !empty($input['track_expiry']) ? 1 : 0;
        // Serial impliziert Lot-Tracking (eine Tabelle).
        if ($trackSerial === 1) {
            $trackLot = 1;
        }

        return [
            'track_lot' => $trackLot,
            'track_serial' => $trackSerial,
            'track_expiry' => $trackExpiry,
        ];
    }

    public static function flagsHint(): string
    {
        return 'Nur bei Lagerbestand: Charge und/oder Seriennummer führen. '
            . 'MHD-Pflicht speichert ein Mindesthaltbarkeitsdatum je Charge. '
            . 'Seriennummern sind Chargen mit Menge 1.';
    }

    public static function qtyForLot(int $lotId): float
    {
        if ($lotId < 1 || !Database::isConfigured() || !StockLotRepository::tableReady()) {
            return 0.0;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT COALESCE(SUM(quantity), 0) FROM dg_stock_movements WHERE lot_id = :lid'
        );
        $stmt->execute(['lid' => $lotId]);

        return round((float) ($stmt->fetchColumn() ?: 0), 3);
    }

    /**
     * Prüft: Summe Lot-Mengen ≈ Artikel-Bestand, wenn Charge/Serie geführt wird.
     * Altbewegungen ohne lot_id werden als Differenz toleriert (Warnung, kein Throw).
     *
     * @return array{ok:bool,article_qty:float,lots_qty:float,unassigned_qty:float,message:string}
     */
    public static function assertConsistent(int $articleId, bool $throw = false): array
    {
        $empty = [
            'ok' => true,
            'article_qty' => 0.0,
            'lots_qty' => 0.0,
            'unassigned_qty' => 0.0,
            'message' => '',
        ];
        if ($articleId < 1 || !Database::isConfigured()) {
            return $empty;
        }
        $article = CalendarArticleRepository::findById($articleId);
        if ($article === null || !self::articleRequiresLot($article)) {
            return $empty;
        }

        $articleQty = round((float) ($article['stock_qty'] ?? 0), 3);
        $pdo = Database::pdo();
        $assigned = $pdo->prepare(
            'SELECT COALESCE(SUM(quantity), 0) FROM dg_stock_movements
             WHERE article_id = :aid AND lot_id IS NOT NULL'
        );
        $assigned->execute(['aid' => $articleId]);
        $lotsQty = round((float) ($assigned->fetchColumn() ?: 0), 3);

        $unassigned = $pdo->prepare(
            'SELECT COALESCE(SUM(quantity), 0) FROM dg_stock_movements
             WHERE article_id = :aid AND lot_id IS NULL'
        );
        $unassigned->execute(['aid' => $articleId]);
        $unassignedQty = round((float) ($unassigned->fetchColumn() ?: 0), 3);

        $ok = abs(($lotsQty + $unassignedQty) - $articleQty) < 0.001;
        $message = $ok
            ? ''
            : 'Bestand und Chargen-Summen weichen ab (Artikel '
                . StockMovementService::formatQty($articleQty, (string) ($article['unit'] ?? ''))
                . ', Chargen ' . StockMovementService::formatQty($lotsQty, '')
                . ', ohne Charge ' . StockMovementService::formatQty($unassignedQty, '') . ').';

        if (!$ok && $throw) {
            throw new RuntimeException($message !== '' ? $message : 'Chargen-Bestand inkonsistent.');
        }

        return [
            'ok' => $ok,
            'article_qty' => $articleQty,
            'lots_qty' => $lotsQty,
            'unassigned_qty' => $unassignedQty,
            'message' => $message,
        ];
    }

    /**
     * Lot für Buchung auflösen/anlegen und gegen Artikel-Flags prüfen.
     *
     * @param array<string, mixed> $article
     * @param array<string, mixed> $line lot_id | lot_code | lot_kind | expiry_date
     */
    public static function resolveLotIdForMovement(array $article, array $line, float $quantitySigned): int
    {
        $articleId = (int) ($article['id'] ?? 0);
        if ($articleId < 1) {
            throw new InvalidArgumentException('Artikel fehlt.');
        }
        if (!self::articleRequiresLot($article)) {
            $existingId = (int) ($line['lot_id'] ?? 0);

            return $existingId > 0 ? $existingId : 0;
        }

        $lotId = (int) ($line['lot_id'] ?? 0);
        if ($lotId > 0) {
            $lot = StockLotRepository::findById($lotId);
            if ($lot === null || (int) ($lot['article_id'] ?? 0) !== $articleId) {
                throw new InvalidArgumentException('Charge/Serie gehört nicht zu diesem Artikel.');
            }
        } else {
            $code = StockLotRepository::normalizeCode((string) ($line['lot_code'] ?? ''));
            if ($code === '') {
                throw new InvalidArgumentException(
                    !empty($article['track_serial'])
                        ? 'Seriennummer ist erforderlich.'
                        : 'Chargennummer ist erforderlich.'
                );
            }
            $kind = self::resolveKindForArticle($article, (string) ($line['lot_kind'] ?? ''));

            $found = StockLotRepository::findByCode($articleId, $code, $kind);
            if ($found !== null) {
                $lotId = (int) $found['id'];
                $lot = $found;
            } else {
                if ($quantitySigned < -0.0005) {
                    throw new InvalidArgumentException('Unbekannte Charge/Serie — zuerst Wareneingang buchen.');
                }
                $expiry = $line['expiry_date'] ?? null;
                if (self::articleRequiresExpiry($article) && StockLotRepository::normalizeExpiry($expiry) === null) {
                    throw new InvalidArgumentException('Mindesthaltbarkeitsdatum (MHD) ist erforderlich.');
                }
                $lotId = StockLotRepository::create([
                    'article_id' => $articleId,
                    'lot_kind' => $kind,
                    'lot_code' => $code,
                    'expiry_date' => $expiry,
                    'note' => (string) ($line['lot_note'] ?? ''),
                ]);
                $lot = StockLotRepository::findById($lotId);
            }
        }

        if ($lot === null) {
            throw new InvalidArgumentException('Charge/Serie nicht gefunden.');
        }

        if (self::articleRequiresExpiry($article) && empty($lot['expiry_date'])) {
            $expiry = $line['expiry_date'] ?? null;
            if (StockLotRepository::normalizeExpiry($expiry) !== null) {
                StockLotRepository::updateExpiry($lotId, (string) $expiry);
                $lot['expiry_date'] = StockLotRepository::normalizeExpiry($expiry);
            } else {
                throw new InvalidArgumentException('Mindesthaltbarkeitsdatum (MHD) ist erforderlich.');
            }
        }

        if (($lot['lot_kind'] ?? '') === StockLotRepository::KIND_SERIAL) {
            $absQty = abs($quantitySigned);
            if ($absQty > 0.0005 && abs($absQty - 1.0) > 0.0005) {
                throw new InvalidArgumentException('Seriennummer erlaubt nur Menge 1.');
            }
            $current = self::qtyForLot($lotId);
            $next = round($current + $quantitySigned, 3);
            if ($next < -0.0005 || $next > 1.0005) {
                throw new InvalidArgumentException('Seriennummer-Bestand darf nur 0 oder 1 sein.');
            }
        }

        return $lotId;
    }

    /**
     * @param array<string, mixed> $article
     */
    public static function resolveKindForArticle(array $article, string $requestedKind): string
    {
        $req = trim($requestedKind);
        if ($req !== '') {
            return StockLotRepository::sanitizeKind($req);
        }
        if (!empty($article['track_serial']) && empty($article['track_lot'])) {
            return StockLotRepository::KIND_SERIAL;
        }
        if (!empty($article['track_serial']) && empty($article['track_lot']) === false) {
            // beide Flags: Default Charge, außer Aufrufer setzt serial
            return StockLotRepository::KIND_BATCH;
        }
        if (!empty($article['track_serial'])) {
            return StockLotRepository::KIND_SERIAL;
        }

        return StockLotRepository::KIND_BATCH;
    }

    /**
     * Bewegung: bei Flag ohne lot_id → Exception.
     *
     * @param array<string, mixed>|null $article
     */
    public static function assertLotAllowedForInsert(?array $article, ?int $lotId): void
    {
        if ($article === null || !self::articleRequiresLot($article)) {
            return;
        }
        if ($lotId === null || $lotId < 1) {
            throw new InvalidArgumentException(
                !empty($article['track_serial'])
                    ? 'Seriennummer / Charge ist für diesen Artikel Pflicht.'
                    : 'Charge ist für diesen Artikel Pflicht.'
            );
        }
        $lot = StockLotRepository::findById($lotId);
        if ($lot === null || (int) ($lot['article_id'] ?? 0) !== (int) ($article['id'] ?? 0)) {
            throw new InvalidArgumentException('Ungültige Charge/Serie für diesen Artikel.');
        }
    }

    /**
     * FEFO: erste offene Charge (ältestes MHD), sonst null.
     *
     * @return array<string, mixed>|null
     */
    public static function suggestFefoLot(int $articleId): ?array
    {
        $open = StockLotRepository::openWithStock($articleId);

        return $open[0] ?? null;
    }

    public static function fefoDeviationNoteRequired(int $articleId, int $chosenLotId): bool
    {
        $suggested = self::suggestFefoLot($articleId);
        if ($suggested === null) {
            return false;
        }
        $suggestedId = (int) ($suggested['id'] ?? 0);
        if ($suggestedId < 1 || $suggestedId === $chosenLotId) {
            return false;
        }
        // Nur wenn vorgeschlagene Charge ein MHD hat (sonst kein FEFO-Sinn).
        return !empty($suggested['expiry_date']);
    }
}
