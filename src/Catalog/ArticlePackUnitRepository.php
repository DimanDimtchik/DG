<?php
declare(strict_types=1);

/**
 * AP8: Verpackungs-/Verkaufseinheiten je Artikel (Faktor zur Lagereinheit).
 * Bestand bleibt in dg_calendar_articles.unit / stock_qty — hier nur Stammdaten.
 */
final class ArticlePackUnitRepository
{
    /** @var list<string> */
    public const SUGGESTED_CODES = ['ve', 'carton', 'pallet'];

    /** @var array<string, string> */
    public const SUGGESTED_LABELS = [
        've' => 'Verkaufseinheit (VE)',
        'carton' => 'Karton',
        'pallet' => 'Palette',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public static function forArticle(int $articleId): array
    {
        if ($articleId < 1 || !Database::isConfigured() || !self::tableReady()) {
            return [];
        }

        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_article_pack_units
             WHERE article_id = :aid
             ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute(['aid' => $articleId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return array_map([self::class, 'normalize'], $rows);
    }

    /**
     * @param list<int> $articleIds
     * @return array<int, list<array<string, mixed>>>
     */
    public static function forArticles(array $articleIds): array
    {
        $articleIds = array_values(array_unique(array_filter(array_map('intval', $articleIds))));
        if ($articleIds === [] || !Database::isConfigured() || !self::tableReady()) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($articleIds), '?'));
        $stmt = Database::pdo()->prepare(
            "SELECT * FROM dg_article_pack_units
             WHERE article_id IN ({$placeholders})
             ORDER BY article_id ASC, sort_order ASC, id ASC"
        );
        $stmt->execute($articleIds);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $aid = (int) ($row['article_id'] ?? 0);
            $map[$aid][] = self::normalize($row);
        }

        return $map;
    }

    /** @return array<string, mixed>|null */
    public static function findByCode(int $articleId, string $code): ?array
    {
        $code = self::normalizeCode($code);
        if ($articleId < 1 || $code === '') {
            return null;
        }
        foreach (self::forArticle($articleId) as $row) {
            if (($row['code'] ?? '') === $code) {
                return $row;
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    public static function salesDefaultForArticle(int $articleId): ?array
    {
        $units = self::forArticle($articleId);
        foreach ($units as $unit) {
            if (!empty($unit['is_sales_default'])) {
                return $unit;
            }
        }

        return $units[0] ?? null;
    }

    /**
     * Ersetzt Pack-Einheiten aus POST. Ohne Feld `pack_units` → unverändert (Import).
     *
     * @param array<string, mixed> $input
     */
    public static function replaceFromInput(int $articleId, array $input): void
    {
        if ($articleId < 1 || !Database::isConfigured() || !self::tableReady()) {
            return;
        }
        // Ohne Marker bleiben bestehende Einheiten unverändert (Import).
        if (!isset($input['pack_units_present'])) {
            return;
        }
        $raw = $input['pack_units'] ?? [];
        if (!is_array($raw)) {
            $raw = [];
        }

        $rows = [];
        $seenCodes = [];
        foreach ($raw as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $normalized = self::normalizeInputRow($entry);
            if ($normalized === null) {
                continue;
            }
            $code = $normalized['code'];
            if (isset($seenCodes[$code])) {
                throw new InvalidArgumentException('Doppelte Verpackungseinheit: ' . $code);
            }
            $seenCodes[$code] = true;
            $rows[] = $normalized;
        }

        $preferredSeen = false;
        foreach ($rows as &$row) {
            if (!empty($row['is_sales_default']) && !$preferredSeen) {
                $preferredSeen = true;
                $row['is_sales_default'] = 1;
            } else {
                $row['is_sales_default'] = 0;
            }
        }
        unset($row);
        if (!$preferredSeen && $rows !== []) {
            $rows[0]['is_sales_default'] = 1;
        }

        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM dg_article_pack_units WHERE article_id = :aid')
            ->execute(['aid' => $articleId]);

        if ($rows === []) {
            return;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO dg_article_pack_units
             (article_id, code, label, factor_to_stock, barcode, is_sales_default, sort_order)
             VALUES
             (:article_id, :code, :label, :factor_to_stock, :barcode, :is_sales_default, :sort_order)'
        );
        foreach ($rows as $index => $row) {
            $stmt->execute([
                'article_id' => $articleId,
                'code' => $row['code'],
                'label' => $row['label'],
                'factor_to_stock' => $row['factor_to_stock'],
                'barcode' => $row['barcode'],
                'is_sales_default' => $row['is_sales_default'],
                'sort_order' => $index,
            ]);
        }
    }

    public static function deleteForArticle(int $articleId): void
    {
        if ($articleId < 1 || !Database::isConfigured() || !self::tableReady()) {
            return;
        }
        Database::pdo()->prepare('DELETE FROM dg_article_pack_units WHERE article_id = :aid')
            ->execute(['aid' => $articleId]);
    }

    public static function tableReady(): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            $ready = Database::pdo()->query("SHOW TABLES LIKE 'dg_article_pack_units'")->fetchColumn() !== false;
        } catch (Throwable) {
            $ready = false;
        }

        return $ready;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function normalize(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'article_id' => (int) ($row['article_id'] ?? 0),
            'code' => (string) ($row['code'] ?? ''),
            'label' => (string) ($row['label'] ?? ''),
            'factor_to_stock' => round((float) ($row['factor_to_stock'] ?? 0), 6),
            'barcode' => (string) ($row['barcode'] ?? ''),
            'is_sales_default' => !empty($row['is_sales_default']) ? 1 : 0,
            'sort_order' => (int) ($row['sort_order'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $entry
     * @return array{code: string, label: string, factor_to_stock: float, barcode: string, is_sales_default: int}|null
     */
    private static function normalizeInputRow(array $entry): ?array
    {
        $label = mb_substr(trim((string) ($entry['label'] ?? '')), 0, 64);
        $code = self::normalizeCode((string) ($entry['code'] ?? ''));
        if ($code === '' && $label !== '') {
            $code = self::codeFromLabel($label);
        }
        if ($code === '' && $label === '') {
            $factorProbe = trim((string) ($entry['factor_to_stock'] ?? ''));
            $barcodeProbe = trim((string) ($entry['barcode'] ?? ''));
            if ($factorProbe === '' && $barcodeProbe === '' && empty($entry['is_sales_default'])) {
                return null;
            }
            throw new InvalidArgumentException('Verpackungseinheit braucht Bezeichnung oder Code.');
        }
        if ($label === '') {
            $label = self::SUGGESTED_LABELS[$code] ?? $code;
        }
        if ($code === 'stock' || $code === 'lager') {
            throw new InvalidArgumentException('Die Lagereinheit steht bereits am Artikel — bitte nicht als Pack-Einheit anlegen.');
        }

        $factor = self::parseFactor($entry['factor_to_stock'] ?? null);
        if ($factor === null || $factor <= 0) {
            throw new InvalidArgumentException('Umrechnungsfaktor muss größer als 0 sein (1 Einheit = x Lagermengen).');
        }
        if ($factor > 1000000) {
            throw new InvalidArgumentException('Umrechnungsfaktor ist zu groß.');
        }

        $barcode = preg_replace('/\D/', '', (string) ($entry['barcode'] ?? '')) ?? '';
        $barcode = mb_substr($barcode, 0, 32);

        return [
            'code' => $code,
            'label' => $label,
            'factor_to_stock' => round($factor, 6),
            'barcode' => $barcode,
            'is_sales_default' => !empty($entry['is_sales_default']) ? 1 : 0,
        ];
    }

    public static function normalizeCode(string $code): string
    {
        $code = strtolower(trim($code));
        $code = preg_replace('/[^a-z0-9_\-]/', '', $code) ?? '';

        return mb_substr($code, 0, 32);
    }

    public static function codeFromLabel(string $label): string
    {
        $slug = strtolower(trim($label));
        $map = [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
        ];
        $slug = strtr($slug, $map);
        $slug = preg_replace('/[^a-z0-9]+/', '_', $slug) ?? '';
        $slug = trim($slug, '_');
        if ($slug === '') {
            $slug = 'unit';
        }

        return mb_substr($slug, 0, 32);
    }

    public static function parseFactor(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_int($raw) || is_float($raw)) {
            return (float) $raw;
        }
        $s = trim((string) $raw);
        $s = str_replace([' ', "\u{00A0}"], '', $s);
        $s = str_replace(',', '.', $s);
        if (!is_numeric($s)) {
            return null;
        }

        return (float) $s;
    }
}
