<?php
declare(strict_types=1);

/**
 * AP11c: Lagerplatzvorschlag aus vorhandener Belegung, Modus, Art und Artikelhinweisen.
 * Liest nur. Lagert nicht ein und bucht keinen Bestand.
 */
final class StockPlaceSuggestion
{
    public const TEXT_MISSING_MEASURE = 'Maß fehlt';
    public const TEXT_NOT_RECORDED = 'nicht erfasst';
    public const TEXT_NOT_SUITABLE = 'nicht geeignet';
    public const TEXT_HAZARD = 'Gefahrstoff — am Platz ist keine Gefahrstoffzone erfasst. Nicht einlagern, bevor ein passender Platz geprüft ist.';
    public const TEXT_NO_CANDIDATE = 'Kein freier Platz und kein fester Platz für diesen Artikel.';
    public const TEXT_PUTAWAY = 'Die Einlagerung bleibt der Wareneingang.';
    public const GROUP_LOGISTIK = 'logistik';
    public const CODE_COOLING = 'kuehltransport';
    public const CODE_BULKY = 'sperrgut';
    public const CODE_FRAGILE = 'zerbrechlich';

    /** Explizit: der Vorschlag bucht keinen Bestand. */
    public static function postsStockMovement(): bool
    {
        return false;
    }

    /** Explizit: der Vorschlag lagert nicht ein. */
    public static function putsAway(): bool
    {
        return false;
    }

    /**
     * @return array{
     *   article_id: int,
     *   measures_label: string,
     *   weight_label: string,
     *   temp_label: string,
     *   hazard_label: string,
     *   cooling_label: string,
     *   bulky_label: string,
     *   fragile_label: string,
     *   hazard_hint: string,
     *   measures_note: string,
     *   empty_note: string,
     *   putaway_note: string,
     *   rows: list<array<string, string>>
     * }
     */
    public static function empty(): array
    {
        return [
            'article_id' => 0,
            'measures_label' => self::TEXT_MISSING_MEASURE,
            'weight_label' => self::TEXT_NOT_RECORDED,
            'temp_label' => self::TEXT_NOT_RECORDED,
            'hazard_label' => self::TEXT_NOT_RECORDED,
            'cooling_label' => '',
            'bulky_label' => '',
            'fragile_label' => '',
            'hazard_hint' => '',
            'measures_note' => '',
            'empty_note' => self::TEXT_NO_CANDIDATE,
            'putaway_note' => self::TEXT_PUTAWAY,
            'rows' => [],
        ];
    }

    /**
     * @return array{
     *   article_id: int,
     *   measures_label: string,
     *   weight_label: string,
     *   temp_label: string,
     *   hazard_label: string,
     *   cooling_label: string,
     *   bulky_label: string,
     *   fragile_label: string,
     *   hazard_hint: string,
     *   measures_note: string,
     *   empty_note: string,
     *   putaway_note: string,
     *   rows: list<array<string, string>>
     * }
     */
    public static function forArticle(int $articleId): array
    {
        if ($articleId < 1) {
            return self::empty();
        }
        $article = CalendarArticleRepository::findById($articleId);
        if ($article === null) {
            $out = self::empty();
            $out['empty_note'] = 'Artikel nicht gefunden.';

            return $out;
        }

        $hints = StockArticlePropertyHints::forArticle($articleId);
        $facts = self::articleFacts($articleId, $hints);

        return self::fromFacts(
            $articleId,
            self::loadPlaces(),
            $facts['length_mm'],
            $facts['width_mm'],
            $facts['height_mm'],
            $facts['weight_kg'],
            $facts['temp_min_c'],
            $facts['temp_max_c'],
            $facts['hazardous'],
            $facts['cooling'],
            $facts['bulky'],
            $facts['fragile']
        );
    }

    /**
     * Reiner Vorschlag aus schon gelesenen Werten. Schreibt nichts.
     *
     * $hazardous, $cooling, $bulky und $fragile: null heißt nicht erfasst.
     *
     * @param list<array<string, mixed>> $places
     * @return array{
     *   article_id: int,
     *   measures_label: string,
     *   weight_label: string,
     *   temp_label: string,
     *   hazard_label: string,
     *   cooling_label: string,
     *   bulky_label: string,
     *   fragile_label: string,
     *   hazard_hint: string,
     *   measures_note: string,
     *   empty_note: string,
     *   putaway_note: string,
     *   rows: list<array<string, string>>
     * }
     */
    public static function fromFacts(
        int $articleId,
        array $places,
        ?float $lengthMm,
        ?float $widthMm,
        ?float $heightMm,
        ?float $weightKg,
        ?float $tempMinC,
        ?float $tempMaxC,
        ?bool $hazardous,
        ?bool $cooling,
        ?bool $bulky,
        ?bool $fragile
    ): array {
        $out = self::empty();
        $out['article_id'] = $articleId > 0 ? $articleId : 0;

        $measuresComplete = $lengthMm !== null && $widthMm !== null && $heightMm !== null;
        $out['measures_label'] = $measuresComplete
            ? self::fmt($lengthMm) . ' × ' . self::fmt($widthMm) . ' × ' . self::fmt($heightMm) . ' mm'
            : self::TEXT_MISSING_MEASURE;
        if (!$measuresComplete) {
            $out['measures_note'] = self::TEXT_MISSING_MEASURE;
        }

        $out['weight_label'] = $weightKg !== null ? self::fmt($weightKg) . ' kg' : self::TEXT_NOT_RECORDED;
        $out['temp_label'] = self::tempLabel($tempMinC, $tempMaxC);
        $out['hazard_label'] = self::boolLabel($hazardous, 'Gefahrstoff', 'kein Gefahrstoff');
        $out['cooling_label'] = self::optionalBoolLabel($cooling, 'Kühltransport', 'kein Kühltransport');
        $out['bulky_label'] = self::optionalBoolLabel($bulky, 'Sperrgut', 'kein Sperrgut');
        $out['fragile_label'] = self::optionalBoolLabel($fragile, 'zerbrechlich', 'nicht zerbrechlich');

        if ($hazardous === true) {
            $out['hazard_hint'] = self::TEXT_HAZARD;
        }

        $rows = [];
        foreach ($places as $place) {
            if (!is_array($place) || !self::isCandidate($place, $articleId)) {
                continue;
            }
            $rows[] = self::rowForPlace($place, $articleId);
        }

        $out['rows'] = $rows;
        $out['empty_note'] = $rows === [] ? self::TEXT_NO_CANDIDATE : '';

        return $out;
    }

    /**
     * @param array<string, mixed> $place
     */
    private static function isCandidate(array $place, int $articleId): bool
    {
        if (empty($place['is_active'])) {
            return false;
        }
        $mode = (string) ($place['place_mode'] ?? '');
        $fixedId = (int) ($place['fixed_article_id'] ?? 0);
        if ($mode === 'fixed') {
            return $articleId > 0 && $fixedId === $articleId;
        }
        if ($mode !== 'flexible') {
            return false;
        }

        return empty($place['occupied']);
    }

    /**
     * @param array<string, mixed> $place
     * @return array<string, string>
     */
    private static function rowForPlace(array $place, int $articleId): array
    {
        $mode = (string) ($place['place_mode'] ?? '');
        $kind = trim((string) ($place['place_kind'] ?? ''));
        $kindLabel = self::kindLabel($kind);
        $slotCount = array_key_exists('shelf_slot_count', $place) ? (int) $place['shelf_slot_count'] : null;
        $capacityLabel = ($slotCount !== null && $slotCount > 0)
            ? (string) $slotCount
            : self::TEXT_NOT_RECORDED;

        $occupancyLabel = $mode === 'fixed' && (int) ($place['fixed_article_id'] ?? 0) === $articleId
            ? 'fest für diesen Artikel'
            : 'frei';

        $placeMeasures = self::placeCriterion($place, 'place_length_mm', 'place_width_mm', 'place_height_mm');
        $placeWeight = self::placeScalar($place, 'place_max_weight_kg');
        $placeTemp = self::placeScalar($place, 'place_temp_zone');
        $placeHazard = self::placeScalar($place, 'place_hazard_zone');

        $missing = [];
        if ($kind === '') {
            $missing[] = 'Art';
        }
        if ($placeMeasures === self::TEXT_NOT_RECORDED) {
            $missing[] = 'Maße';
        }
        if ($placeWeight === self::TEXT_NOT_RECORDED) {
            $missing[] = 'Höchstgewicht';
        }
        if ($placeTemp === self::TEXT_NOT_RECORDED) {
            $missing[] = 'Temperaturzone';
        }
        if ($placeHazard === self::TEXT_NOT_RECORDED) {
            $missing[] = 'Gefahrstoffzone';
        }
        if ($capacityLabel === self::TEXT_NOT_RECORDED) {
            $missing[] = 'Kapazität';
        }

        $suitable = $missing === [];
        $position = trim((string) ($place['position_code'] ?? ''));
        if ($position === '') {
            $position = trim((string) ($place['code'] ?? ''));
        }
        if ($position === '') {
            $position = self::TEXT_NOT_RECORDED;
        }

        return [
            'place_label' => $position,
            'kind_label' => $kindLabel,
            'mode_label' => $mode === 'fixed' ? 'fest' : 'flexibel',
            'occupancy_label' => $occupancyLabel,
            'capacity_label' => $capacityLabel,
            'measures_label' => $placeMeasures,
            'weight_label' => $placeWeight,
            'temp_label' => $placeTemp,
            'hazard_label' => $placeHazard,
            'fit_label' => $suitable ? 'geeignet' : self::TEXT_NOT_SUITABLE,
            'reason_label' => $suitable
                ? $occupancyLabel
                : ('Platzangabe ' . implode(', ', $missing) . ' ' . self::TEXT_NOT_RECORDED),
        ];
    }

    /**
     * @param array<string, mixed> $place
     */
    private static function placeCriterion(array $place, string $lengthKey, string $widthKey, string $heightKey): string
    {
        $length = self::nullableFloat($place[$lengthKey] ?? null);
        $width = self::nullableFloat($place[$widthKey] ?? null);
        $height = self::nullableFloat($place[$heightKey] ?? null);
        if ($length === null || $width === null || $height === null) {
            return self::TEXT_NOT_RECORDED;
        }

        return self::fmt($length) . ' × ' . self::fmt($width) . ' × ' . self::fmt($height) . ' mm';
    }

    /**
     * @param array<string, mixed> $place
     */
    private static function placeScalar(array $place, string $key): string
    {
        if (!array_key_exists($key, $place) || $place[$key] === null || $place[$key] === '') {
            return self::TEXT_NOT_RECORDED;
        }
        if (is_numeric($place[$key])) {
            return self::fmt((float) $place[$key]);
        }
        $text = trim((string) $place[$key]);

        return $text !== '' ? $text : self::TEXT_NOT_RECORDED;
    }

    private static function kindLabel(string $kind): string
    {
        return match ($kind) {
            'pallet' => 'Palette',
            'carton' => 'Karton',
            'unit' => 'Einheit',
            '' => self::TEXT_NOT_RECORDED,
            default => $kind,
        };
    }

    private static function tempLabel(?float $min, ?float $max): string
    {
        if ($min === null && $max === null) {
            return self::TEXT_NOT_RECORDED;
        }
        $parts = [];
        if ($min !== null) {
            $parts[] = 'min. ' . self::fmt($min) . ' °C';
        }
        if ($max !== null) {
            $parts[] = 'max. ' . self::fmt($max) . ' °C';
        }

        return implode(', ', $parts);
    }

    private static function boolLabel(?bool $value, string $yes, string $no): string
    {
        if ($value === null) {
            return self::TEXT_NOT_RECORDED;
        }

        return $value ? $yes : $no;
    }

    private static function optionalBoolLabel(?bool $value, string $yes, string $no): string
    {
        if ($value === null) {
            return '';
        }

        return $value ? $yes : $no;
    }

    /**
     * @param array<string, mixed> $hints
     * @return array{
     *   length_mm: ?float,
     *   width_mm: ?float,
     *   height_mm: ?float,
     *   weight_kg: ?float,
     *   temp_min_c: ?float,
     *   temp_max_c: ?float,
     *   hazardous: ?bool,
     *   cooling: ?bool,
     *   bulky: ?bool,
     *   fragile: ?bool
     * }
     */
    private static function articleFacts(int $articleId, array $hints): array
    {
        $facts = [
            'length_mm' => self::nullableFloat($hints['length_mm'] ?? null),
            'width_mm' => self::nullableFloat($hints['width_mm'] ?? null),
            'height_mm' => self::nullableFloat($hints['height_mm'] ?? null),
            'weight_kg' => self::nullableFloat($hints['weight_kg'] ?? null),
            'temp_min_c' => self::nullableFloat($hints['temp_min_c'] ?? null),
            'temp_max_c' => self::nullableFloat($hints['temp_max_c'] ?? null),
            'hazardous' => null,
            'cooling' => null,
            'bulky' => null,
            'fragile' => null,
        ];

        if ($articleId < 1 || !ArticlePropertyRepository::tablesReady()) {
            return $facts;
        }

        foreach (ArticlePropertyRepository::valuesForArticle($articleId, true) as $row) {
            $group = (string) ($row['group_code'] ?? '');
            $code = (string) ($row['property_code'] ?? '');
            if ($group === StockArticlePropertyHints::GROUP_LAGERUNG && $code === StockArticlePropertyHints::CODE_HAZARD) {
                $facts['hazardous'] = self::recordedBool($row);
                continue;
            }
            if ($group !== self::GROUP_LOGISTIK) {
                continue;
            }
            if ($code === self::CODE_COOLING) {
                $facts['cooling'] = self::recordedBool($row);
            } elseif ($code === self::CODE_BULKY) {
                $facts['bulky'] = self::recordedBool($row);
            } elseif ($code === self::CODE_FRAGILE) {
                $facts['fragile'] = self::recordedBool($row);
            }
        }

        return $facts;
    }

    /** @param array<string, mixed> $row */
    private static function recordedBool(array $row): ?bool
    {
        if (!array_key_exists('value', $row) || $row['value'] === null || $row['value'] === '') {
            return null;
        }
        $val = $row['value'];
        if (is_bool($val)) {
            return $val;
        }
        if (is_int($val) || is_float($val)) {
            return ((int) $val) === 1;
        }
        if (is_string($val)) {
            $normalized = strtolower(trim($val));
            if (in_array($normalized, ['1', 'true', 'ja', 'yes'], true)) {
                return true;
            }
            if (in_array($normalized, ['0', 'false', 'nein', 'no'], true)) {
                return false;
            }
        }

        return !empty($val);
    }

    /** @return list<array<string, mixed>> */
    private static function loadPlaces(): array
    {
        if (!Database::isConfigured()) {
            return [];
        }

        $sql = 'SELECT p.id, p.is_active, p.place_mode, p.place_kind, p.fixed_article_id, p.code,
                       l.code AS location_code, h.code AS hall_code, s.code AS shelf_code,
                       s.slot_count AS shelf_slot_count
                FROM dg_stock_places p
                INNER JOIN dg_stock_locations l ON l.id = p.location_id
                INNER JOIN dg_stock_halls h ON h.id = p.hall_id
                INNER JOIN dg_stock_shelves s ON s.id = p.shelf_id
                WHERE p.is_active = 1
                ORDER BY l.code ASC, h.code ASC, s.code ASC, p.sort_order ASC, p.code ASC';
        $rows = Database::pdo()->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $occupied = [];
        $occStmt = Database::pdo()->query('SELECT DISTINCT place_id FROM dg_stock_place_occupancy');
        foreach ($occStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $occ) {
            $placeId = (int) ($occ['place_id'] ?? 0);
            if ($placeId > 0) {
                $occupied[$placeId] = true;
            }
        }

        $out = [];
        foreach ($rows as $row) {
            $placeId = (int) ($row['id'] ?? 0);
            $row['is_active'] = !empty($row['is_active']);
            $row['occupied'] = isset($occupied[$placeId]);
            $row['position_code'] = StockPositionCode::compose(
                (string) ($row['location_code'] ?? ''),
                (string) ($row['hall_code'] ?? ''),
                (string) ($row['shelf_code'] ?? ''),
                (string) ($row['code'] ?? ''),
            );
            $out[] = $row;
        }

        return $out;
    }

    private static function nullableFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value)) {
            $value = str_replace(',', '.', $value);
        }
        if (!is_numeric($value)) {
            return null;
        }

        return round((float) $value, 6);
    }

    private static function fmt(float $n): string
    {
        $s = rtrim(rtrim(number_format($n, 3, ',', ''), '0'), ',');

        return $s === '' ? '0' : $s;
    }
}
