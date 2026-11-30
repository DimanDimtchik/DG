<?php
declare(strict_types=1);

/**
 * AP5: Lager liest Maße/Gewicht/Lagerungs-Hinweise aus aktiven Artikel-Merkmalen.
 * Nur Anzeige/Hilfen — keine Pflicht, keine Bestandsbuchung, track_stock bleibt führend.
 */
final class StockArticlePropertyHints
{
    public const GROUP_MASSE = 'masse_gewicht';
    public const GROUP_LAGERUNG = 'lagerung';

    public const CODE_WEIGHT = 'gewicht_netto_kg';
    public const CODE_LENGTH = 'laenge_mm';
    public const CODE_WIDTH = 'breite_mm';
    public const CODE_HEIGHT = 'hoehe_mm';
    public const CODE_STORAGE_NOTE = 'lagerhinweis';
    public const CODE_TEMP_MIN = 'temp_min_c';
    public const CODE_TEMP_MAX = 'temp_max_c';
    public const CODE_HAZARD = 'gefahrstoff';

    /**
     * @return array{
     *   has_data: bool,
     *   weight_kg: ?float,
     *   length_mm: ?float,
     *   width_mm: ?float,
     *   height_mm: ?float,
     *   dimensions_label: string,
     *   storage_note: string,
     *   temp_min_c: ?float,
     *   temp_max_c: ?float,
     *   temp_label: string,
     *   is_hazardous: bool,
     *   warnings: list<string>,
     *   summary_label: string,
     *   lines: list<string>,
     *   label_hint: string
     * }
     */
    public static function empty(): array
    {
        return [
            'has_data' => false,
            'weight_kg' => null,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
            'dimensions_label' => '',
            'storage_note' => '',
            'temp_min_c' => null,
            'temp_max_c' => null,
            'temp_label' => '',
            'is_hazardous' => false,
            'warnings' => [],
            'summary_label' => '',
            'lines' => [],
            'label_hint' => '',
        ];
    }

    /**
     * @return array{
     *   has_data: bool,
     *   weight_kg: ?float,
     *   length_mm: ?float,
     *   width_mm: ?float,
     *   height_mm: ?float,
     *   dimensions_label: string,
     *   storage_note: string,
     *   temp_min_c: ?float,
     *   temp_max_c: ?float,
     *   temp_label: string,
     *   is_hazardous: bool,
     *   warnings: list<string>,
     *   summary_label: string,
     *   lines: list<string>,
     *   label_hint: string
     * }
     */
    public static function forArticle(int $articleId): array
    {
        if ($articleId < 1 || !ArticlePropertyRepository::tablesReady()) {
            return self::empty();
        }

        $byCode = [];
        foreach (ArticlePropertyRepository::valuesForArticle($articleId, true) as $row) {
            $group = (string) ($row['group_code'] ?? '');
            if ($group !== self::GROUP_MASSE && $group !== self::GROUP_LAGERUNG) {
                continue;
            }
            $code = (string) ($row['property_code'] ?? '');
            if ($code === '') {
                continue;
            }
            $byCode[$code] = $row;
        }

        return self::buildFromCodeMap($byCode);
    }

    /**
     * @param list<int> $articleIds
     * @return array<int, array{
     *   has_data: bool,
     *   weight_kg: ?float,
     *   length_mm: ?float,
     *   width_mm: ?float,
     *   height_mm: ?float,
     *   dimensions_label: string,
     *   storage_note: string,
     *   temp_min_c: ?float,
     *   temp_max_c: ?float,
     *   temp_label: string,
     *   is_hazardous: bool,
     *   warnings: list<string>,
     *   summary_label: string,
     *   lines: list<string>,
     *   label_hint: string
     * }>
     */
    public static function forArticles(array $articleIds): array
    {
        $articleIds = array_values(array_unique(array_filter(array_map('intval', $articleIds))));
        $out = [];
        foreach ($articleIds as $aid) {
            $out[$aid] = self::empty();
        }
        if ($articleIds === [] || !ArticlePropertyRepository::tablesReady()) {
            return $out;
        }

        $placeholders = implode(',', array_fill(0, count($articleIds), '?'));
        $sql = "SELECT v.*, p.code AS property_code, p.label AS property_label,
                       p.data_type, p.unit, p.group_id, g.code AS group_code,
                       COALESCE(i.is_active, 0) AS group_instance_active
                FROM dg_article_property_values v
                INNER JOIN dg_article_properties p ON p.id = v.property_id
                INNER JOIN dg_article_property_groups g ON g.id = p.group_id
                LEFT JOIN dg_instance_property_groups i ON i.group_id = g.id
                WHERE v.article_id IN ({$placeholders})
                  AND COALESCE(i.is_active, 0) = 1
                  AND g.code IN (?, ?)";
        $params = array_merge($articleIds, [self::GROUP_MASSE, self::GROUP_LAGERUNG]);
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        /** @var array<int, array<string, array<string, mixed>>> $maps */
        $maps = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $normalized = ArticlePropertyRepository::normalizeValue($row);
            $aid = (int) ($normalized['article_id'] ?? 0);
            $code = (string) ($normalized['property_code'] ?? '');
            if ($aid < 1 || $code === '') {
                continue;
            }
            $maps[$aid][$code] = $normalized;
        }

        foreach ($articleIds as $aid) {
            $out[$aid] = self::buildFromCodeMap($maps[$aid] ?? []);
        }

        return $out;
    }

    /**
     * @param array<string, array<string, mixed>> $byCode
     * @return array{
     *   has_data: bool,
     *   weight_kg: ?float,
     *   length_mm: ?float,
     *   width_mm: ?float,
     *   height_mm: ?float,
     *   dimensions_label: string,
     *   storage_note: string,
     *   temp_min_c: ?float,
     *   temp_max_c: ?float,
     *   temp_label: string,
     *   is_hazardous: bool,
     *   warnings: list<string>,
     *   summary_label: string,
     *   lines: list<string>,
     *   label_hint: string
     * }
     */
    private static function buildFromCodeMap(array $byCode): array
    {
        $out = self::empty();
        if ($byCode === []) {
            return $out;
        }

        $out['weight_kg'] = self::decimalFromRow($byCode[self::CODE_WEIGHT] ?? null);
        $out['length_mm'] = self::decimalFromRow($byCode[self::CODE_LENGTH] ?? null);
        $out['width_mm'] = self::decimalFromRow($byCode[self::CODE_WIDTH] ?? null);
        $out['height_mm'] = self::decimalFromRow($byCode[self::CODE_HEIGHT] ?? null);
        $out['temp_min_c'] = self::decimalFromRow($byCode[self::CODE_TEMP_MIN] ?? null);
        $out['temp_max_c'] = self::decimalFromRow($byCode[self::CODE_TEMP_MAX] ?? null);
        $out['is_hazardous'] = self::boolFromRow($byCode[self::CODE_HAZARD] ?? null);

        $note = '';
        if (isset($byCode[self::CODE_STORAGE_NOTE])) {
            $raw = $byCode[self::CODE_STORAGE_NOTE]['value'] ?? null;
            $note = is_string($raw) ? trim($raw) : '';
        }
        $out['storage_note'] = $note;

        $dimParts = [];
        if ($out['length_mm'] !== null) {
            $dimParts[] = self::fmtNum($out['length_mm']);
        }
        if ($out['width_mm'] !== null) {
            $dimParts[] = self::fmtNum($out['width_mm']);
        }
        if ($out['height_mm'] !== null) {
            $dimParts[] = self::fmtNum($out['height_mm']);
        }
        $out['dimensions_label'] = $dimParts !== [] ? implode(' × ', $dimParts) . ' mm' : '';

        $tempParts = [];
        if ($out['temp_min_c'] !== null) {
            $tempParts[] = 'min. ' . self::fmtNum($out['temp_min_c']) . ' °C';
        }
        if ($out['temp_max_c'] !== null) {
            $tempParts[] = 'max. ' . self::fmtNum($out['temp_max_c']) . ' °C';
        }
        $out['temp_label'] = $tempParts !== [] ? implode(', ', $tempParts) : '';

        $warnings = [];
        if ($out['is_hazardous']) {
            $warnings[] = 'Gefahrstoff — besondere Lagerung beachten';
        }
        $out['warnings'] = $warnings;

        $lines = [];
        if ($out['dimensions_label'] !== '') {
            $lines[] = 'Maße: ' . $out['dimensions_label'];
        }
        if ($out['weight_kg'] !== null) {
            $lines[] = 'Gewicht: ' . self::fmtNum($out['weight_kg']) . ' kg';
        }
        if ($out['temp_label'] !== '') {
            $lines[] = 'Temperatur: ' . $out['temp_label'];
        }
        if ($out['storage_note'] !== '') {
            $lines[] = 'Hinweis: ' . $out['storage_note'];
        }
        if ($out['is_hazardous']) {
            $lines[] = 'Gefahrstoff';
        }
        $out['lines'] = $lines;

        $summaryParts = [];
        if ($out['dimensions_label'] !== '') {
            $summaryParts[] = $out['dimensions_label'];
        }
        if ($out['weight_kg'] !== null) {
            $summaryParts[] = self::fmtNum($out['weight_kg']) . ' kg';
        }
        if ($out['is_hazardous']) {
            $summaryParts[] = 'Gefahrstoff';
        } elseif ($out['storage_note'] !== '') {
            $summaryParts[] = self::truncate($out['storage_note'], 40);
        } elseif ($out['temp_label'] !== '') {
            $summaryParts[] = $out['temp_label'];
        }
        $out['summary_label'] = implode(' · ', $summaryParts);

        // Kurzzeile für Etiketten/Scan-Hinweise (ohne Pflicht, nur wenn Daten da)
        $labelParts = [];
        if ($out['dimensions_label'] !== '') {
            $labelParts[] = $out['dimensions_label'];
        }
        if ($out['weight_kg'] !== null) {
            $labelParts[] = self::fmtNum($out['weight_kg']) . ' kg';
        }
        if ($out['is_hazardous']) {
            $labelParts[] = 'Gefahrstoff';
        }
        $out['label_hint'] = implode(' · ', $labelParts);

        $out['has_data'] = $lines !== [];

        return $out;
    }

    /** @param array<string, mixed>|null $row */
    private static function decimalFromRow(?array $row): ?float
    {
        if ($row === null) {
            return null;
        }
        $val = $row['value'] ?? null;
        if ($val === null || $val === '') {
            return null;
        }
        if (is_string($val)) {
            $val = str_replace(',', '.', $val);
        }
        if (!is_numeric($val)) {
            return null;
        }

        return round((float) $val, 6);
    }

    /** @param array<string, mixed>|null $row */
    private static function boolFromRow(?array $row): bool
    {
        if ($row === null) {
            return false;
        }
        $val = $row['value'] ?? null;
        if (is_bool($val)) {
            return $val;
        }
        if (is_int($val)) {
            return $val === 1;
        }
        if (is_string($val)) {
            return in_array(strtolower(trim($val)), ['1', 'true', 'ja', 'yes'], true);
        }

        return !empty($val);
    }

    private static function fmtNum(float $n): string
    {
        $s = rtrim(rtrim(number_format($n, 3, ',', ''), '0'), ',');

        return $s === '' ? '0' : $s;
    }

    private static function truncate(string $text, int $max): string
    {
        $text = trim($text);
        if (mb_strlen($text, 'UTF-8') <= $max) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, max(1, $max - 1), 'UTF-8')) . '…';
    }
}
