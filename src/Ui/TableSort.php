<?php
declare(strict_types=1);

/**
 * Gemeinsame Spalten-Sortierung für CRM-Listen (GET sort/dir).
 */
final class TableSort
{
    public const PARAM_SORT = 'sort';

    public const PARAM_DIR = 'dir';

    /** @var list<string> */
    private array $columns;

    private string $column;

    private string $dir;

    private string $baseUrl;

    /** @var array<string, scalar|null> */
    private array $preservedQuery;

    /**
     * @param list<string> $allowedColumns
     * @param array<string, scalar|null> $preservedQuery Filter o. Ä. ohne sort/dir
     */
    public function __construct(
        array $allowedColumns,
        string $baseUrl,
        string $column = '',
        string $dir = 'asc',
        array $preservedQuery = []
    ) {
        $this->columns = array_values(array_filter(
            array_map(static fn ($c): string => strtolower(trim((string) $c)), $allowedColumns),
            static fn (string $c): bool => $c !== ''
        ));
        $this->baseUrl = $baseUrl;
        $this->preservedQuery = $preservedQuery;
        $this->column = self::normalizeColumn($column, $this->columns);
        $this->dir = self::normalizeDir($dir);
    }

    /**
     * @param list<string> $allowedColumns
     * @param array<string, scalar|null> $preservedQuery
     * @param array<string, mixed>|null $request
     */
    public static function fromRequest(
        array $allowedColumns,
        string $baseUrl,
        array $preservedQuery = [],
        ?array $request = null
    ): self {
        $req = $request ?? $_GET;

        return new self(
            $allowedColumns,
            $baseUrl,
            isset($req[self::PARAM_SORT]) ? (string) $req[self::PARAM_SORT] : '',
            isset($req[self::PARAM_DIR]) ? (string) $req[self::PARAM_DIR] : 'asc',
            $preservedQuery
        );
    }

    /**
     * @param list<string> $allowedColumns
     */
    public static function normalizeColumn(?string $raw, array $allowedColumns): string
    {
        $value = strtolower(trim((string) $raw));
        if ($value === '') {
            return '';
        }
        $allowed = array_map(
            static fn ($c): string => strtolower(trim((string) $c)),
            $allowedColumns
        );

        return in_array($value, $allowed, true) ? $value : '';
    }

    public static function normalizeDir(?string $raw): string
    {
        return strtolower(trim((string) $raw)) === 'desc' ? 'desc' : 'asc';
    }

    public function column(): string
    {
        return $this->column;
    }

    public function dir(): string
    {
        return $this->dir;
    }

    /** @return list<string> */
    public function allowedColumns(): array
    {
        return $this->columns;
    }

    /** @return array<string, scalar|null> */
    public function queryParams(): array
    {
        $q = $this->preservedQuery;
        if ($this->column !== '') {
            $q[self::PARAM_SORT] = $this->column;
            $q[self::PARAM_DIR] = $this->dir;
        }

        return $q;
    }

    /**
     * URL mit aktuellem Sort-Zustand (für Filter-Tabs / Pagination).
     *
     * @param array<string, scalar|null> $overrides
     */
    public function preserveUrl(array $overrides = []): string
    {
        $q = array_merge($this->preservedQuery, $overrides);
        if ($this->column !== '') {
            $q[self::PARAM_SORT] = $this->column;
            $q[self::PARAM_DIR] = $this->dir;
        } else {
            unset($q[self::PARAM_SORT], $q[self::PARAM_DIR]);
        }

        return self::buildUrl($this->baseUrl, $q);
    }

    /**
     * Klick auf Spaltenkopf: gleiche Spalte asc→desc, sonst asc.
     *
     * @param array<string, scalar|null> $overrides
     */
    public function columnUrl(string $column, array $overrides = []): string
    {
        $column = self::normalizeColumn($column, $this->columns);
        if ($column === '') {
            return self::buildUrl($this->baseUrl, array_merge($this->preservedQuery, $overrides));
        }
        $nextDir = ($this->column === $column && $this->dir === 'asc') ? 'desc' : 'asc';
        $q = array_merge($this->preservedQuery, $overrides);
        $q[self::PARAM_SORT] = $column;
        $q[self::PARAM_DIR] = $nextDir;

        return self::buildUrl($this->baseUrl, $q);
    }

    public function ariaSort(string $column): ?string
    {
        $column = self::normalizeColumn($column, $this->columns);
        if ($column === '' || $this->column !== $column) {
            return null;
        }

        return $this->dir === 'desc' ? 'descending' : 'ascending';
    }

    public function isActive(string $column): bool
    {
        return $this->ariaSort($column) !== null;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, string|callable> $columnTypes key => string|int|float|natural|callable(a,b):int
     * @return list<array<string, mixed>>
     */
    public function sortRows(array $rows, array $columnTypes, string $tieBreakKey = 'id'): array
    {
        if ($this->column === '' || $rows === []) {
            return $rows;
        }
        $type = $columnTypes[$this->column] ?? 'string';
        $mul = $this->dir === 'desc' ? -1 : 1;

        usort(
            $rows,
            function (array $a, array $b) use ($type, $mul, $tieBreakKey): int {
                $cmp = $this->compareValues($a, $b, $this->column, $type);
                if ($cmp !== 0) {
                    return $cmp * $mul;
                }
                if ($tieBreakKey !== '' && $tieBreakKey !== $this->column) {
                    $ta = $a[$tieBreakKey] ?? null;
                    $tb = $b[$tieBreakKey] ?? null;
                    if (is_int($ta) || is_float($ta) || is_int($tb) || is_float($tb)) {
                        $tie = ((float) $ta) <=> ((float) $tb);
                    } else {
                        $tie = strcasecmp((string) $ta, (string) $tb);
                    }
                    if ($tie !== 0) {
                        return $tie;
                    }
                }

                return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
            }
        );

        return $rows;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     * @param string|callable $type
     */
    private function compareValues(array $a, array $b, string $column, $type): int
    {
        if (is_callable($type)) {
            return (int) $type($a, $b);
        }

        $left = $a[$column] ?? null;
        $right = $b[$column] ?? null;

        return match ((string) $type) {
            'int' => ((int) $left) <=> ((int) $right),
            'float' => ((float) $left) <=> ((float) $right),
            'natural' => self::naturalCompare(trim((string) $left), trim((string) $right)),
            default => strcasecmp(trim((string) $left), trim((string) $right)),
        };
    }

    public static function naturalCompare(string $left, string $right): int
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
     * SQL ORDER BY aus Whitelist (nur erlaubte Spalten-/Ausdrucksnamen).
     *
     * @param array<string, string> $columnMap UI-Key → SQL-Ausdruck (ohne Richtung)
     */
    public static function sqlOrderClause(
        ?string $sort,
        ?string $dir,
        array $columnMap,
        string $defaultClause
    ): string {
        $key = self::normalizeColumn($sort, array_keys($columnMap));
        if ($key === '' || !isset($columnMap[$key])) {
            return trim($defaultClause);
        }
        $expr = trim($columnMap[$key]);
        // Erlaubt Spalten und qualifizierte Namen (a.updated_at), keine Leerzeichen/Kommas.
        if ($expr === '' || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(\.[a-zA-Z_][a-zA-Z0-9_]*)?$/', $expr)) {
            return trim($defaultClause);
        }
        $dirSql = self::normalizeDir($dir) === 'desc' ? 'DESC' : 'ASC';

        return 'ORDER BY ' . $expr . ' ' . $dirSql;
    }

    /**
     * @param array<string, scalar|null> $query
     */
    public static function buildUrl(string $baseUrl, array $query): string
    {
        $parts = [];
        foreach ($query as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $parts[] = rawurlencode((string) $key) . '=' . rawurlencode((string) $value);
        }
        if ($parts === []) {
            return $baseUrl;
        }
        $sep = str_contains($baseUrl, '?') ? '&' : '?';

        return $baseUrl . $sep . implode('&', $parts);
    }
}
