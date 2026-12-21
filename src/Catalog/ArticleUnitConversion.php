<?php
declare(strict_types=1);

/**
 * AP8: Mengen zwischen Pack-/Verkaufseinheit und Lagereinheit umrechnen.
 * Erzeugt keine Bestandsbewegung (postsStockMovement === false).
 */
final class ArticleUnitConversion
{
    public const STOCK_CODE = 'stock';

    /** Explizit: Umrechnung bucht keinen Bestand. */
    public static function postsStockMovement(): bool
    {
        return false;
    }

    public static function hint(): string
    {
        return 'Verpackungskette: eine Einheit darf an genau einer übergeordneten Einheit desselben Artikels hängen. '
            . 'Der Faktor bleibt die Menge in der Lagereinheit. '
            . 'Lagerbestand und Bewegungen bleiben in der Einheit am Artikel. '
            . 'Die Umrechnung bucht keinen Bestand.';
    }

    /**
     * Pack-Menge → Lagermenge.
     *
     * @throws InvalidArgumentException
     */
    public static function toStockQty(int $articleId, float $qty, string $unitCode): float
    {
        $factor = self::factorToStock($articleId, $unitCode);

        return round($qty * $factor, 6);
    }

    /**
     * Lagermenge → Pack-Menge.
     *
     * @throws InvalidArgumentException
     */
    public static function fromStockQty(int $articleId, float $stockQty, string $unitCode): float
    {
        $factor = self::factorToStock($articleId, $unitCode);
        if ($factor <= 0) {
            throw new InvalidArgumentException('Ungültiger Umrechnungsfaktor.');
        }

        return round($stockQty / $factor, 6);
    }

    /**
     * Faktor: 1 Pack-Einheit = x Lagereinheiten. stock/leer = 1.
     *
     * @throws InvalidArgumentException
     */
    public static function factorToStock(int $articleId, string $unitCode): float
    {
        $code = ArticlePackUnitRepository::normalizeCode($unitCode);
        if ($code === '' || $code === self::STOCK_CODE || $code === 'lager') {
            return 1.0;
        }
        $row = ArticlePackUnitRepository::findByCode($articleId, $code);
        if ($row === null) {
            throw new InvalidArgumentException('Unbekannte Verpackungseinheit: ' . $code);
        }
        $factor = (float) ($row['factor_to_stock'] ?? 0);
        if ($factor <= 0) {
            throw new InvalidArgumentException('Umrechnungsfaktor muss größer als 0 sein.');
        }

        return $factor;
    }

    /**
     * Kurzer Erklärtext für UI / Prüfer.
     *
     * @param list<array<string, mixed>>|null $units
     */
    public static function explain(int $articleId, ?array $units = null, string $stockUnitLabel = 'Stück'): string
    {
        $units ??= ArticlePackUnitRepository::forArticle($articleId);
        if ($units === []) {
            return 'Keine zusätzlichen Verpackungseinheiten — nur Lagereinheit „' . $stockUnitLabel . '“.';
        }
        $labelsByCode = [];
        foreach ($units as $unit) {
            $code = (string) ($unit['code'] ?? '');
            if ($code !== '') {
                $labelsByCode[$code] = (string) ($unit['label'] ?? $code);
            }
        }
        $parts = [];
        foreach ($units as $unit) {
            $label = (string) ($unit['label'] ?? $unit['code'] ?? '');
            $factor = rtrim(rtrim(number_format((float) ($unit['factor_to_stock'] ?? 0), 6, ',', ''), '0'), ',');
            $part = '1 ' . $label . ' = ' . $factor . ' ' . $stockUnitLabel;
            $parentCode = (string) ($unit['parent_pack_unit_code'] ?? '');
            if ($parentCode !== '') {
                $parentLabel = $labelsByCode[$parentCode] ?? $parentCode;
                $part .= ', hängt an ' . $parentLabel;
            }
            $parts[] = $part;
        }

        return implode('; ', $parts) . '.';
    }
}
