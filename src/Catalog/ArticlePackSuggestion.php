<?php
declare(strict_types=1);

/**
 * AP11b: Verpackungsvorschlag aus der vorhandenen Pack-Kette.
 * Liest Faktor, Maße und Gewicht. Legt keinen Karton an und bucht keinen Bestand.
 */
final class ArticlePackSuggestion
{
    public const TEXT_MISSING_MEASURE = 'Maß fehlt';
    public const TEXT_NOT_RECORDED = 'nicht erfasst';
    public const TEXT_STOCK_ONLY = 'Nur die Lagereinheit ist da.';
    public const GROUP_LOGISTIK = 'logistik';
    public const CODE_SHIPPING_WEIGHT = 'versandgewicht_kg';

    /** Explizit: der Vorschlag bucht keinen Bestand. */
    public static function postsStockMovement(): bool
    {
        return false;
    }

    /**
     * @return array{
     *   stock_unit: string,
     *   shipping_weight_label: string,
     *   empty_note: string,
     *   rows: list<array{
     *     pack_label: string,
     *     count_label: string,
     *     chain_label: string,
     *     weight_label: string,
     *     measures_label: string
     *   }>
     * }
     */
    public static function empty(string $stockUnitLabel = 'Stück'): array
    {
        $unit = trim($stockUnitLabel);

        return [
            'stock_unit' => $unit !== '' ? $unit : 'Stück',
            'shipping_weight_label' => '',
            'empty_note' => self::TEXT_STOCK_ONLY,
            'rows' => [],
        ];
    }

    /**
     * @return array{
     *   stock_unit: string,
     *   shipping_weight_label: string,
     *   empty_note: string,
     *   rows: list<array{
     *     pack_label: string,
     *     count_label: string,
     *     chain_label: string,
     *     weight_label: string,
     *     measures_label: string
     *   }>
     * }
     */
    public static function forArticle(int $articleId): array
    {
        if ($articleId < 1) {
            return self::empty();
        }
        $article = CalendarArticleRepository::findById($articleId);
        if ($article === null) {
            return self::empty();
        }
        $map = self::forArticleRows([$article]);

        return $map[$articleId] ?? self::empty((string) ($article['unit'] ?? 'Stück'));
    }

    /**
     * @param list<array<string, mixed>> $articles
     * @return array<int, array{
     *   stock_unit: string,
     *   shipping_weight_label: string,
     *   empty_note: string,
     *   rows: list<array{
     *     pack_label: string,
     *     count_label: string,
     *     chain_label: string,
     *     weight_label: string,
     *     measures_label: string
     *   }>
     * }>
     */
    public static function forArticleRows(array $articles): array
    {
        $ids = [];
        foreach ($articles as $article) {
            $id = (int) ($article['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));
        $out = [];
        if ($ids === []) {
            return $out;
        }

        $unitsByArticle = ArticlePackUnitRepository::forArticles($ids);
        $hintsByArticle = StockArticlePropertyHints::forArticles($ids);
        $shippingByArticle = self::shippingWeights($ids);

        foreach ($articles as $article) {
            $id = (int) ($article['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $hints = $hintsByArticle[$id] ?? StockArticlePropertyHints::empty();
            $stockQty = !empty($article['track_stock']) ? (float) ($article['stock_qty'] ?? 0) : null;
            $out[$id] = self::fromFacts(
                $unitsByArticle[$id] ?? [],
                (string) ($article['unit'] ?? 'Stück'),
                $stockQty,
                $hints['weight_kg'] ?? null,
                $hints['length_mm'] ?? null,
                $hints['width_mm'] ?? null,
                $hints['height_mm'] ?? null,
                $shippingByArticle[$id] ?? null
            );
        }

        return $out;
    }

    /**
     * Reiner Vorschlag aus schon gelesenen Werten. Schreibt nichts.
     *
     * @param list<array<string, mixed>> $units
     * @return array{
     *   stock_unit: string,
     *   shipping_weight_label: string,
     *   empty_note: string,
     *   rows: list<array{
     *     pack_label: string,
     *     count_label: string,
     *     chain_label: string,
     *     weight_label: string,
     *     measures_label: string
     *   }>
     * }
     */
    public static function fromFacts(
        array $units,
        string $stockUnitLabel,
        ?float $stockQty,
        ?float $netWeightKg,
        ?float $lengthMm,
        ?float $widthMm,
        ?float $heightMm,
        ?float $shippingWeightKg
    ): array {
        $out = self::empty($stockUnitLabel);
        if ($shippingWeightKg !== null) {
            $out['shipping_weight_label'] = 'Versandgewicht: ' . self::fmt($shippingWeightKg) . ' kg';
        }
        if ($units === []) {
            return $out;
        }

        $labelsByCode = [];
        foreach ($units as $unit) {
            $code = (string) ($unit['code'] ?? '');
            if ($code !== '') {
                $label = trim((string) ($unit['label'] ?? ''));
                $labelsByCode[$code] = $label !== '' ? $label : $code;
            }
        }

        $measuresComplete = $lengthMm !== null && $widthMm !== null && $heightMm !== null;
        $measuresLabel = $measuresComplete
            ? self::fmt($lengthMm) . ' × ' . self::fmt($widthMm) . ' × ' . self::fmt($heightMm) . ' mm'
            : self::TEXT_MISSING_MEASURE;

        $rows = [];
        foreach ($units as $unit) {
            $code = trim((string) ($unit['code'] ?? ''));
            $label = trim((string) ($unit['label'] ?? ''));
            $packLabel = $label !== '' ? $label : $code;
            if ($code !== '' && $label !== '' && $label !== $code) {
                $packLabel = $label . ' (' . $code . ')';
            }
            if ($packLabel === '') {
                $packLabel = self::TEXT_NOT_RECORDED;
            }

            $factor = isset($unit['factor_to_stock']) ? (float) $unit['factor_to_stock'] : 0.0;
            $hasFactor = $factor > 0;
            $countLabel = self::TEXT_NOT_RECORDED;
            if ($hasFactor) {
                $countLabel = '1 = ' . self::fmt($factor) . ' ' . $out['stock_unit'];
                if ($stockQty !== null) {
                    $needed = self::neededCount($stockQty, $factor);
                    $countLabel .= ', benötigt ' . (string) $needed;
                }
            }

            $parentCode = trim((string) ($unit['parent_pack_unit_code'] ?? ''));
            $chainLabel = $parentCode !== ''
                ? ($labelsByCode[$parentCode] ?? $parentCode)
                : $out['stock_unit'];

            $weightLabel = self::TEXT_NOT_RECORDED;
            if ($netWeightKg !== null && $hasFactor) {
                $weightLabel = self::fmt($netWeightKg * $factor) . ' kg';
            }

            $rows[] = [
                'pack_label' => $packLabel,
                'count_label' => $countLabel,
                'chain_label' => $chainLabel,
                'weight_label' => $weightLabel,
                'measures_label' => $measuresLabel,
            ];
        }

        $out['empty_note'] = '';
        $out['rows'] = $rows;

        return $out;
    }

    private static function neededCount(float $stockQty, float $factor): int
    {
        if ($factor <= 0) {
            return 0;
        }
        if ($stockQty <= 0) {
            return 0;
        }
        $raw = $stockQty / $factor;
        $rounded = round($raw, 6);

        return (int) ceil($rounded - 1e-9);
    }

    /**
     * Versandgewicht nur aus aktiver Gruppe Logistik. Ersetzt das Nettogewicht nicht.
     *
     * @param list<int> $articleIds
     * @return array<int, float>
     */
    private static function shippingWeights(array $articleIds): array
    {
        $out = [];
        if ($articleIds === [] || !ArticlePropertyRepository::tablesReady() || !Database::isConfigured()) {
            return $out;
        }

        $placeholders = implode(',', array_fill(0, count($articleIds), '?'));
        $sql = "SELECT v.article_id, v.value_decimal, v.value_text, v.value_integer, p.data_type
                FROM dg_article_property_values v
                INNER JOIN dg_article_properties p ON p.id = v.property_id
                INNER JOIN dg_article_property_groups g ON g.id = p.group_id
                LEFT JOIN dg_instance_property_groups i ON i.group_id = g.id
                WHERE v.article_id IN ({$placeholders})
                  AND COALESCE(i.is_active, 0) = 1
                  AND g.code = ?
                  AND p.code = ?";
        $params = array_merge($articleIds, [self::GROUP_LOGISTIK, self::CODE_SHIPPING_WEIGHT]);
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $aid = (int) ($row['article_id'] ?? 0);
            $value = self::decimalFromValueRow($row);
            if ($aid > 0 && $value !== null) {
                $out[$aid] = $value;
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $row */
    private static function decimalFromValueRow(array $row): ?float
    {
        $type = (string) ($row['data_type'] ?? '');
        $raw = null;
        if ($type === 'decimal' || $type === 'number') {
            $raw = $row['value_decimal'] ?? null;
        } elseif ($type === 'integer') {
            $raw = $row['value_integer'] ?? null;
        } else {
            $raw = $row['value_decimal'] ?? $row['value_text'] ?? $row['value_integer'] ?? null;
        }
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_string($raw)) {
            $raw = str_replace(',', '.', $raw);
        }
        if (!is_numeric($raw)) {
            return null;
        }

        return round((float) $raw, 6);
    }

    private static function fmt(float $n): string
    {
        $s = rtrim(rtrim(number_format($n, 6, ',', ''), '0'), ',');

        return $s === '' ? '0' : $s;
    }
}
