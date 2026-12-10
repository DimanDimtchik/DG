<?php
declare(strict_types=1);

/**
 * Spalten-Sortierung für Artikel- & Leistungskatalog (nach Anreicherung).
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
        $value = strtolower(trim((string) $raw));

        return in_array($value, self::COLUMNS, true) ? $value : '';
    }

    public static function normalizeDir(?string $raw): string
    {
        return strtolower(trim((string) $raw)) === 'desc' ? 'desc' : 'asc';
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

        usort(
            $articles,
            static function (array $a, array $b) use ($column, $dir, $areaNames): int {
                $cmp = self::compare($a, $b, $column, $dir, $areaNames);
                if ($cmp !== 0) {
                    return $cmp;
                }
                $titleCmp = strcasecmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
                if ($titleCmp !== 0) {
                    return $titleCmp;
                }

                return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
            }
        );

        return $articles;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     * @param array<int, string> $areaNames
     */
    private static function compare(array $a, array $b, string $column, string $dir, array $areaNames): int
    {
        $mul = $dir === 'desc' ? -1 : 1;
        $raw = match ($column) {
            'kind' => self::compareKind($a, $b),
            'number' => self::compareArticleNumber($a, $b),
            'title' => strcasecmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? '')),
            'unit' => strcasecmp((string) ($a['unit'] ?? ''), (string) ($b['unit'] ?? '')),
            'tax' => self::compareTax($a, $b),
            'duration' => ((int) ($a['work_minutes'] ?? 0)) <=> ((int) ($b['work_minutes'] ?? 0)),
            'stock' => self::stockRank($a) <=> self::stockRank($b),
            'position' => self::comparePositionCode($a, $b),
            'area' => self::compareArea($a, $b, $areaNames),
            'online' => self::onlineRank($a) <=> self::onlineRank($b),
            default => 0,
        };

        return $raw * $mul;
    }

    /**
     * Allgemeine natürliche Nummern-Sortierung ohne festes Zahlen-/Buchstaben-Blockschema.
     * Abschnitte nacheinander: Buchstaben A–Z, Ziffern als Zahl, Sonderzeichen zeichenweise.
     * Beispiel: KTR9 vor KTR10; 2 vor 10; #1 vor #2.
     *
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private static function compareArticleNumber(array $a, array $b): int
    {
        return self::naturalCompare(
            trim((string) ($a['article_number'] ?? '')),
            trim((string) ($b['article_number'] ?? ''))
        );
    }

    private static function naturalCompare(string $left, string $right): int
    {
        if ($left === $right) {
            return 0;
        }
        if ($left === '') {
            return 1;
        }
        if ($right === '') {
            return -1;
        }

        $leftTokens = self::naturalTokens($left);
        $rightTokens = self::naturalTokens($right);
        $count = max(count($leftTokens), count($rightTokens));
        for ($i = 0; $i < $count; $i++) {
            if (!isset($leftTokens[$i])) {
                return -1;
            }
            if (!isset($rightTokens[$i])) {
                return 1;
            }
            $lt = $leftTokens[$i];
            $rt = $rightTokens[$i];
            if ($lt['type'] === 'digit' && $rt['type'] === 'digit') {
                $cmp = ((int) $lt['value']) <=> ((int) $rt['value']);
                if ($cmp !== 0) {
                    return $cmp;
                }
                $cmp = strlen($lt['value']) <=> strlen($rt['value']);
                if ($cmp !== 0) {
                    return $cmp;
                }
                continue;
            }
            $cmp = strcasecmp($lt['value'], $rt['value']);
            if ($cmp !== 0) {
                return $cmp;
            }
            if ($lt['type'] !== $rt['type']) {
                return $lt['type'] <=> $rt['type'];
            }
        }

        return 0;
    }

    /**
     * @return list<array{type:string, value:string}>
     */
    private static function naturalTokens(string $value): array
    {
        if ($value === '') {
            return [];
        }
        if (preg_match_all('/\d+|\p{L}+|[^\d\p{L}]+/u', $value, $matches) < 1) {
            return [['type' => 'other', 'value' => $value]];
        }

        $tokens = [];
        foreach ($matches[0] as $part) {
            if ($part === '') {
                continue;
            }
            if (preg_match('/^\d+$/', $part) === 1) {
                $tokens[] = ['type' => 'digit', 'value' => $part];
            } elseif (preg_match('/^\p{L}+$/u', $part) === 1) {
                $tokens[] = ['type' => 'letter', 'value' => $part];
            } else {
                $tokens[] = ['type' => 'other', 'value' => $part];
            }
        }

        return $tokens;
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
     * Steuer nach Satz (0 → 7 → 19), bei gleichem Satz nach Typ-Schlüssel.
     *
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
     * Asc: ausreichend → knapp → leer → ohne Lagerführung.
     *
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
     * Positionscode: natürliche Segment-Sortierung (Lagerort), leere Codes ans Ende (bei Asc).
     *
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
     * Asc: Ja vor Nein.
     *
     * @param array<string, mixed> $article
     */
    private static function onlineRank(array $article): int
    {
        return CalendarArticleRepository::isPriceListOnline($article) ? 0 : 1;
    }
}
