<?php
declare(strict_types=1);

/**
 * Spalten-Sortierung für Artikel- & Leistungskatalog (nach Anreicherung).
 * Gemeinsame Natural-/URL-Logik: {@see TableSort}.
 */
final class CalendarArticleCatalogSorter
{
    /** @var list<string> */
    public const COLUMNS = [
        'kind',
        'number',
        'title',
        'unit',
        'tax',
        'duration',
        'stock',
        'position',
        'area',
        'online',
    ];

    public static function normalizeColumn(?string $raw): string
    {
        return TableSort::normalizeColumn($raw, self::COLUMNS);
    }

    public static function normalizeDir(?string $raw): string
    {
        return TableSort::normalizeDir($raw);
    }

    /**
     * @param list<array<string, mixed>> $articles
     * @param array<int, string> $areaNames
     * @return list<array<string, mixed>>
     */
    public static function sort(array $articles, string $column, string $dir, array $areaNames = []): array
    {
        $column = self::normalizeColumn($column);
        if ($column === '' || $articles === []) {
            return $articles;
        }
        $dir = self::normalizeDir($dir);
        $sort = new TableSort(self::COLUMNS, '/app?page=artikel-leistungen', $column, $dir);

        return $sort->sortRows(
            $articles,
            [
                'kind' => static fn (array $a, array $b): int => self::compareKind($a, $b),
                'number' => static fn (array $a, array $b): int => self::compareArticleNumber($a, $b),
                'title' => 'string',
                'unit' => 'string',
                'tax' => static fn (array $a, array $b): int => self::compareTax($a, $b),
                'duration' => static fn (array $a, array $b): int => ((int) ($a['work_minutes'] ?? 0)) <=> ((int) ($b['work_minutes'] ?? 0)),
                'stock' => static fn (array $a, array $b): int => self::stockRank($a) <=> self::stockRank($b),
                'position' => static fn (array $a, array $b): int => self::comparePositionCode($a, $b),
                'area' => static fn (array $a, array $b): int => self::compareArea($a, $b, $areaNames),
                'online' => static fn (array $a, array $b): int => self::onlineRank($a) <=> self::onlineRank($b),
            ],
            'title'
        );
    }

    /**
     * TableSort-Instanz für Katalog-URLs (Filter kind beibehalten).
     *
     * @param array<string, scalar|null> $preservedQuery
     */
    public static function tableSort(string $baseUrl, string $column, string $dir, array $preservedQuery = []): TableSort
    {
        return new TableSort(self::COLUMNS, $baseUrl, $column, $dir, $preservedQuery);
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private static function compareArticleNumber(array $a, array $b): int
    {
        return TableSort::naturalCompare(
            trim((string) ($a['article_number'] ?? '')),
            trim((string) ($b['article_number'] ?? ''))
        );
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private static function compareKind(array $a, array $b): int
    {
        return strcasecmp(
            (string) ($a['kind_label'] ?? ''),
            (string) ($b['kind_label'] ?? '')
        );
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private static function compareTax(array $a, array $b): int
    {
        $rateCmp = self::taxRate((string) ($a['tax_type'] ?? ''))
            <=> self::taxRate((string) ($b['tax_type'] ?? ''));
        if ($rateCmp !== 0) {
            return $rateCmp;
        }

        return strcasecmp((string) ($a['tax_type'] ?? ''), (string) ($b['tax_type'] ?? ''));
    }

    private static function taxRate(string $taxType): int
    {
        return match ($taxType) {
            'ust19' => 19,
            'ust7' => 7,
            'ust0', 'ust0_13b', 'ust0_19', 'ust0_4' => 0,
            default => 100,
        };
    }

    /**
     * @param array<string, mixed> $article
     */
    private static function stockRank(array $article): int
    {
        if (empty($article['track_stock'])) {
            return 3;
        }
        $available = (float) ($article['available_qty'] ?? $article['stock_qty'] ?? 0);
        if ($available <= 0.0005) {
            return 2;
        }
        if (!empty($article['is_low_stock'])) {
            return 1;
        }

        return 0;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private static function comparePositionCode(array $a, array $b): int
    {
        $ca = trim((string) ($a['stock_position_code'] ?? ''));
        $cb = trim((string) ($b['stock_position_code'] ?? ''));
        $emptyA = $ca === '';
        $emptyB = $cb === '';
        if ($emptyA !== $emptyB) {
            return $emptyA ? 1 : -1;
        }
        if ($emptyA) {
            return 0;
        }

        return strnatcasecmp($ca, $cb);
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     * @param array<int, string> $areaNames
     */
    private static function compareArea(array $a, array $b, array $areaNames): int
    {
        $nameA = trim((string) ($areaNames[(int) ($a['area_id'] ?? 0)] ?? ''));
        $nameB = trim((string) ($areaNames[(int) ($b['area_id'] ?? 0)] ?? ''));
        $emptyA = $nameA === '';
        $emptyB = $nameB === '';
        if ($emptyA !== $emptyB) {
            return $emptyA ? 1 : -1;
        }

        return strcasecmp($nameA, $nameB);
    }

    /**
     * @param array<string, mixed> $article
     */
    private static function onlineRank(array $article): int
    {
        return CalendarArticleRepository::isPriceListOnline($article) ? 0 : 1;
    }
}
