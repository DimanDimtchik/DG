<?php
declare(strict_types=1);

/** AP9: Chargen / Serien (Stammdaten). Menge kommt aus dg_stock_movements. */
final class StockLotRepository
{
    public const KIND_BATCH = 'batch';
    public const KIND_SERIAL = 'serial';

    public static function ensureReady(): void
    {
        if (!Database::isConfigured()) {
            return;
        }
        MigrationRunner::runPending();
    }

    public static function tableReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        self::ensureReady();
        try {
            $stmt = Database::pdo()->query("SHOW TABLES LIKE 'dg_stock_lots'");

            return $stmt !== false && $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            return false;
        }
    }

    public static function normalizeCode(string $code): string
    {
        $code = trim($code);
        $code = preg_replace('/\s+/u', ' ', $code) ?? $code;

        return mb_substr($code, 0, 64);
    }

    public static function sanitizeKind(string $kind): string
    {
        $kind = strtolower(trim($kind));

        return $kind === self::KIND_SERIAL ? self::KIND_SERIAL : self::KIND_BATCH;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $id): ?array
    {
        if ($id < 1 || !self::tableReady()) {
            return null;
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM dg_stock_lots WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::normalize($row) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByCode(int $articleId, string $lotCode, ?string $lotKind = null): ?array
    {
        if ($articleId < 1 || !self::tableReady()) {
            return null;
        }
        $code = self::normalizeCode($lotCode);
        if ($code === '') {
            return null;
        }
        if ($lotKind !== null) {
            $stmt = Database::pdo()->prepare(
                'SELECT * FROM dg_stock_lots
                 WHERE article_id = :aid AND lot_kind = :kind AND lot_code = :code
                 LIMIT 1'
            );
            $stmt->execute([
                'aid' => $articleId,
                'kind' => self::sanitizeKind($lotKind),
                'code' => $code,
            ]);
        } else {
            $stmt = Database::pdo()->prepare(
                'SELECT * FROM dg_stock_lots
                 WHERE article_id = :aid AND lot_code = :code
                 ORDER BY id ASC
                 LIMIT 1'
            );
            $stmt->execute(['aid' => $articleId, 'code' => $code]);
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::normalize($row) : null;
    }

    /**
     * Globale Auflösung nach lot_code — nur wenn genau ein Treffer.
     *
     * @return array<string, mixed>|null
     */
    public static function findUniqueByCode(string $lotCode): ?array
    {
        if (!self::tableReady()) {
            return null;
        }
        $code = self::normalizeCode($lotCode);
        if ($code === '') {
            return null;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_stock_lots WHERE lot_code = :code ORDER BY id ASC LIMIT 2'
        );
        $stmt->execute(['code' => $code]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (count($rows) !== 1 || !is_array($rows[0])) {
            return null;
        }

        return self::normalize($rows[0]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function forArticle(int $articleId, bool $withQty = true): array
    {
        if ($articleId < 1 || !self::tableReady()) {
            return [];
        }
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_stock_lots
             WHERE article_id = :aid
             ORDER BY (expiry_date IS NULL) ASC, expiry_date ASC, lot_code ASC, id ASC'
        );
        $stmt->execute(['aid' => $articleId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $norm = self::normalize($row);
            if ($withQty) {
                $norm['qty'] = StockLotService::qtyForLot((int) $norm['id']);
            }
            $out[] = $norm;
        }

        return $out;
    }

    /**
     * Offene Chargen/Serien mit positivem Bestand (FEFO: ältestes MHD zuerst).
     *
     * @return list<array<string, mixed>>
     */
    public static function openWithStock(int $articleId): array
    {
        $lots = self::forArticle($articleId, true);
        $open = [];
        foreach ($lots as $lot) {
            if ((float) ($lot['qty'] ?? 0) > 0.0005) {
                $open[] = $lot;
            }
        }

        return $open;
    }

    /**
     * @param array{article_id:int,lot_kind?:string,lot_code:string,expiry_date?:?string,note?:string} $data
     */
    public static function create(array $data): int
    {
        if (!self::tableReady()) {
            throw new RuntimeException('Chargen-Tabelle nicht bereit.');
        }
        $articleId = (int) ($data['article_id'] ?? 0);
        if ($articleId < 1) {
            throw new InvalidArgumentException('Artikel fehlt.');
        }
        $code = self::normalizeCode((string) ($data['lot_code'] ?? ''));
        if ($code === '') {
            throw new InvalidArgumentException('Chargen-/Seriennummer fehlt.');
        }
        $kind = self::sanitizeKind((string) ($data['lot_kind'] ?? self::KIND_BATCH));
        $expiry = self::normalizeExpiry($data['expiry_date'] ?? null);
        $note = mb_substr(trim((string) ($data['note'] ?? '')), 0, 500);

        $existing = self::findByCode($articleId, $code, $kind);
        if ($existing !== null) {
            return (int) $existing['id'];
        }

        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_stock_lots (article_id, lot_kind, lot_code, expiry_date, note)
             VALUES (:article_id, :lot_kind, :lot_code, :expiry_date, :note)'
        );
        $stmt->execute([
            'article_id' => $articleId,
            'lot_kind' => $kind,
            'lot_code' => $code,
            'expiry_date' => $expiry,
            'note' => $note,
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    public static function updateExpiry(int $lotId, ?string $expiryDate): void
    {
        if ($lotId < 1 || !self::tableReady()) {
            return;
        }
        $stmt = Database::pdo()->prepare(
            'UPDATE dg_stock_lots SET expiry_date = :expiry WHERE id = :id'
        );
        $stmt->execute([
            'expiry' => self::normalizeExpiry($expiryDate),
            'id' => $lotId,
        ]);
    }

    public static function normalizeExpiry(mixed $raw): ?string
    {
        $raw = trim((string) ($raw ?? ''));
        if ($raw === '') {
            return null;
        }
        $parsed = DateDisplay::parseDateDe($raw);
        if ($parsed === null) {
            throw new InvalidArgumentException('MHD bitte als TT.MM.JJJJ eingeben.');
        }

        return $parsed;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function normalize(array $row): array
    {
        $row['id'] = (int) ($row['id'] ?? 0);
        $row['article_id'] = (int) ($row['article_id'] ?? 0);
        $row['lot_kind'] = self::sanitizeKind((string) ($row['lot_kind'] ?? self::KIND_BATCH));
        $row['lot_code'] = (string) ($row['lot_code'] ?? '');
        $exp = $row['expiry_date'] ?? null;
        $row['expiry_date'] = ($exp !== null && (string) $exp !== '' && (string) $exp !== '0000-00-00')
            ? (string) $exp
            : null;
        $row['note'] = (string) ($row['note'] ?? '');

        return $row;
    }
}
