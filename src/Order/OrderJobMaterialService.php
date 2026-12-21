<?php
declare(strict_types=1);

/**
 * Material am Bearbeitungskopf.
 * Eigene Zeile. Der Einkaufspreis wird beim Speichern festgehalten.
 * Kein Lagerabgang und kein zweiter Bestand.
 */
final class OrderJobMaterialService
{
    public const NOT_RECORDED = 'nicht erfasst';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_STOCK = 'stock';

    /**
     * @return list<string>
     */
    public static function sources(): array
    {
        return [self::SOURCE_MANUAL, self::SOURCE_STOCK];
    }

    public static function moduleOn(): bool
    {
        try {
            return OrderFulfillmentSettings::moduleEnabled('time_material');
        } catch (Throwable) {
            return false;
        }
    }

    public static function tableReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT 1 FROM dg_order_job_material LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listForJob(int $jobId): array
    {
        if ($jobId < 1 || !self::tableReady()) {
            return [];
        }

        $stmt = Database::pdo()->prepare(
            'SELECT m.id, m.job_id, m.article_id, m.quantity, m.unit_cost, m.source,
                    m.stock_movement_id, m.created_at, m.created_by,
                    a.title, a.article_number
             FROM dg_order_job_material m
             LEFT JOIN dg_calendar_articles a ON a.id = m.article_id
             WHERE m.job_id = :job
             ORDER BY m.id ASC'
        );
        $stmt->execute(['job' => $jobId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $quantity = (float) ($row['quantity'] ?? 0);
            $unitCost = self::storedUnitCost($row['unit_cost'] ?? null);
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'job_id' => (int) ($row['job_id'] ?? 0),
                'article_id' => (int) ($row['article_id'] ?? 0),
                'article' => self::articleLabel($row),
                'quantity' => $quantity,
                'quantity_label' => self::quantityLabel($quantity),
                'unit_cost' => $unitCost,
                'valuation_label' => self::lineLabel($quantity, $unitCost),
                'source' => (string) ($row['source'] ?? self::SOURCE_MANUAL),
                'source_label' => self::sourceLabel((string) ($row['source'] ?? '')),
                'stock_movement_id' => (int) ($row['stock_movement_id'] ?? 0),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }

        return $out;
    }

    public static function totalLabel(int $jobId): string
    {
        $rows = self::listForJob($jobId);
        if ($rows === []) {
            return self::NOT_RECORDED;
        }
        $sum = 0.0;
        foreach ($rows as $row) {
            $unitCost = $row['unit_cost'] ?? null;
            if ($unitCost === null) {
                return self::NOT_RECORDED;
            }
            $sum += round(((float) ($row['quantity'] ?? 0)) * (float) $unitCost, 2);
        }

        return self::moneyLabel($sum);
    }

    public static function sourceLabel(string $source): string
    {
        return $source === self::SOURCE_STOCK ? 'Lager' : 'Manuell';
    }

    public static function quantityLabel(float $quantity): string
    {
        $text = number_format($quantity, 3, ',', '');
        $text = rtrim(rtrim($text, '0'), ',');

        return $text !== '' ? $text : '0';
    }

    public static function lineLabel(float $quantity, ?float $unitCost): string
    {
        if ($unitCost === null || $quantity <= 0) {
            return self::NOT_RECORDED;
        }

        return self::moneyLabel(round($quantity * $unitCost, 2));
    }

    /**
     * Artikel zur Auswahl. Liest nur.
     *
     * @return list<array{id: int, label: string}>
     */
    public static function articleOptions(): array
    {
        if (!Database::isConfigured()) {
            return [];
        }
        try {
            $stmt = Database::pdo()->query(
                'SELECT id, title, article_number
                 FROM dg_calendar_articles
                 WHERE is_active = 1
                 ORDER BY title ASC, id ASC'
            );
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'label' => self::articleLabel($row),
            ];
        }

        return $out;
    }

    /**
     * Letzte Lagerbewegungen zum optionalen Bezug. Liest nur, schreibt nichts.
     *
     * @return list<array{id: int, article_id: int, label: string}>
     */
    public static function recentMovementOptions(): array
    {
        if (!Database::isConfigured()) {
            return [];
        }
        try {
            $stmt = Database::pdo()->query(
                'SELECT m.id, m.article_id, m.movement_date, m.quantity, m.reason,
                        a.title, a.article_number
                 FROM dg_stock_movements m
                 LEFT JOIN dg_calendar_articles a ON a.id = m.article_id
                 ORDER BY m.movement_date DESC, m.id DESC
                 LIMIT 80'
            );
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $qty = self::quantityLabel((float) ($row['quantity'] ?? 0));
            $reason = trim((string) ($row['reason'] ?? ''));
            $out[] = [
                'id' => $id,
                'article_id' => (int) ($row['article_id'] ?? 0),
                'label' => self::articleLabel($row)
                    . ' · ' . DateDisplay::formatDateDeLabel((string) ($row['movement_date'] ?? ''))
                    . ' · ' . $qty
                    . ($reason !== '' ? ' · ' . $reason : ''),
            ];
        }

        return $out;
    }

    /**
     * Legt eine Materialzeile an. Hält den Preferred-EK fest. Bucht kein Lager.
     *
     * @param array<string, mixed> $input
     */
    public static function add(int $jobId, array $input, int $userId): int
    {
        if (!self::moduleOn()) {
            throw new InvalidArgumentException('Zeit und Material ist ausgeschaltet.');
        }
        OrderJobRepository::ensureReady();
        if (!self::tableReady()) {
            throw new RuntimeException('Das Material am Auftrag ist noch nicht eingerichtet.');
        }
        $job = OrderJobRepository::findById($jobId);
        if ($job === null) {
            throw new InvalidArgumentException('Auftrag nicht gefunden.');
        }

        $articleId = (int) ($input['article_id'] ?? 0);
        $article = self::findArticle($articleId);
        if ($article === null) {
            throw new InvalidArgumentException('Bitte einen Artikel wählen.');
        }

        $quantity = self::normalizeQuantity($input['quantity'] ?? '');
        $source = trim((string) ($input['source'] ?? self::SOURCE_MANUAL));
        if (!in_array($source, self::sources(), true)) {
            throw new InvalidArgumentException('Bitte Manuell oder Lager als Quelle wählen.');
        }

        $movementId = (int) ($input['stock_movement_id'] ?? 0);
        if ($movementId > 0) {
            if ($source !== self::SOURCE_STOCK) {
                throw new InvalidArgumentException('Eine Lagerbewegung gehört zur Quelle Lager.');
            }
            self::assertMovementBelongsToArticle($movementId, $articleId);
        } else {
            $movementId = 0;
        }

        $unitCost = self::preferredUnitCost($articleId, (string) ($article['title'] ?? ''));

        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_order_job_material
                (job_id, article_id, quantity, unit_cost, source, stock_movement_id, created_by)
             VALUES
                (:job, :article, :quantity, :unit_cost, :source, :movement, :created_by)'
        );
        $stmt->execute([
            'job' => $jobId,
            'article' => $articleId,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'source' => $source,
            'movement' => $movementId > 0 ? $movementId : null,
            'created_by' => $userId > 0 ? $userId : null,
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    public static function normalizeQuantity(mixed $raw): string
    {
        if (is_int($raw) || is_float($raw)) {
            $quantity = (float) $raw;
        } else {
            $text = trim((string) $raw);
            $text = str_replace(["\xc2\xa0", ' '], '', $text);
            if ($text === '') {
                throw new InvalidArgumentException('Bitte eine Menge eintragen.');
            }
            if (str_contains($text, ',')) {
                $text = str_replace('.', '', $text);
                $text = str_replace(',', '.', $text);
            }
            if (!is_numeric($text)) {
                throw new InvalidArgumentException('Bitte eine gültige Menge eintragen.');
            }
            $quantity = (float) $text;
        }
        if ($quantity <= 0 || $quantity > 999999.999) {
            throw new InvalidArgumentException('Die Menge muss größer als null sein.');
        }

        return number_format(round($quantity, 3), 3, '.', '');
    }

    /**
     * Preferred-EK über den bestehenden Materialdienst. Fehlt der Preis, bleibt die Bewertung leer.
     */
    public static function preferredUnitCost(int $articleId, string $title): ?float
    {
        if ($articleId < 1) {
            return null;
        }
        $title = trim($title);
        if ($title === '') {
            $title = 'Artikel';
        }
        try {
            $cost = DepositMaterialCostService::fromVoucherItems([
                [
                    'article_id' => $articleId,
                    'title' => $title,
                    'quantity' => 1,
                ],
            ]);
        } catch (Throwable) {
            return null;
        }
        if ((int) ($cost['lines_priced'] ?? 0) !== 1) {
            return null;
        }
        $detail = $cost['details'][0] ?? null;
        if (!is_array($detail)) {
            return null;
        }
        $unit = round((float) ($detail['unit_cost'] ?? 0), 4);
        if ($unit <= 0) {
            return null;
        }

        return $unit;
    }

    private static function moneyLabel(float $amount): string
    {
        return number_format($amount, 2, ',', '.') . ' €';
    }

    private static function storedUnitCost(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (!is_numeric($raw)) {
            return null;
        }
        $unit = round((float) $raw, 4);
        if ($unit <= 0) {
            return null;
        }

        return $unit;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function articleLabel(array $row): string
    {
        $title = trim((string) ($row['title'] ?? ''));
        $number = trim((string) ($row['article_number'] ?? ''));
        if ($title === '') {
            $id = (int) ($row['article_id'] ?? $row['id'] ?? 0);
            $title = $id > 0 ? 'Artikel #' . $id : 'Artikel';
        }
        if ($number !== '') {
            return $number . ' · ' . $title;
        }

        return $title;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function findArticle(int $articleId): ?array
    {
        if ($articleId < 1) {
            return null;
        }
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id, title, article_number, is_active
                 FROM dg_calendar_articles
                 WHERE id = :id
                 LIMIT 1'
            );
            $stmt->execute(['id' => $articleId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return null;
        }

        return is_array($row) ? $row : null;
    }

    private static function assertMovementBelongsToArticle(int $movementId, int $articleId): void
    {
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT article_id FROM dg_stock_movements WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $movementId]);
            $found = $stmt->fetchColumn();
        } catch (Throwable) {
            throw new InvalidArgumentException('Die Lagerbewegung ist nicht lesbar.');
        }
        if ($found === false || (int) $found !== $articleId) {
            throw new InvalidArgumentException('Die Lagerbewegung gehört nicht zu diesem Artikel.');
        }
    }
}
