<?php
declare(strict_types=1);

/** Buchbare Leistungen (Katalog, Dauer, Bereich → Mitarbeiter-Zuordnung). */
final class CalendarArticleRepository
{
    /** @var list<int> */
    public const WORK_MINUTE_PRESETS = [15, 30, 45, 60];

    /**
     * Methode all.
     * @param bool $activeOnly
     * @param string|null $catalogKind
     * @return array<string, mixed>
     */
    public static function all(bool $activeOnly = false, ?string $catalogKind = null): array
    {
        if (!Database::isConfigured()) {
            return [];
        }

        $sql = 'SELECT * FROM dg_calendar_articles WHERE 1=1';
        $params = [];
        if ($activeOnly) {
            $sql .= ' AND is_active = 1';
        }
        if ($catalogKind !== null && $catalogKind !== '' && $catalogKind !== 'all') {
            $sql .= ' AND catalog_kind = :catalog_kind';
            $params['catalog_kind'] = CalendarArticleCatalog::normalizeKind($catalogKind);
        }
        $sql .= ' ORDER BY sort_order ASC, title ASC';

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            self::enrichRow($row);
        }
        unset($row);

        return $rows;
    }

    /**
     * Findet einen Datensatz anhand der ID.
     * @param int $id
     * @return array|null
     */
    public static function findById(int $id): ?array
    {
        if ($id < 1 || !Database::isConfigured()) {
            return null;
        }

        $stmt = Database::pdo()->prepare('SELECT * FROM dg_calendar_articles WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        self::enrichRow($row);

        return $row;
    }

    /**
     * Setzt genau ein Klassifikationsfeld. Preis, Steuer, Bestand und Beleg bleiben.
     * Gleicher Wert schreibt keine Historie.
     */
    public static function applyClassificationField(int $articleId, string $field, string $value, ?int $changedBy = null): void
    {
        if (!in_array($field, ['class_system', 'class_code', 'class_label'], true)) {
            throw new InvalidArgumentException('Dieses Feld gehört nicht zur Klassifikation.');
        }
        $article = self::findById($articleId);
        if ($article === null) {
            throw new InvalidArgumentException('Artikel nicht gefunden.');
        }

        $next = [
            'class_system' => trim((string) ($article['class_system'] ?? '')),
            'class_code' => trim((string) ($article['class_code'] ?? '')),
            'class_label' => trim((string) ($article['class_label'] ?? '')),
            'hs_code' => trim((string) ($article['hs_code'] ?? '')),
            'origin_country' => trim((string) ($article['origin_country'] ?? '')),
            'manufacturer_sku' => trim((string) ($article['manufacturer_sku'] ?? '')),
        ];
        $next[$field] = $field === 'class_system' ? strtolower(trim($value)) : trim($value);
        $kennung = self::normalizeKennungFromInput($next);
        if (($kennung['class_code'] !== '' || $kennung['class_label'] !== '') && $kennung['class_system'] === '') {
            throw new InvalidArgumentException('Klassifikation ohne System.');
        }

        $before = [
            'class_system' => trim((string) ($article['class_system'] ?? '')),
            'class_code' => trim((string) ($article['class_code'] ?? '')),
            'class_label' => trim((string) ($article['class_label'] ?? '')),
        ];
        $after = [
            'class_system' => $kennung['class_system'],
            'class_code' => $kennung['class_code'],
            'class_label' => $kennung['class_label'],
        ];
        if ($before[$field] === $after[$field]) {
            return;
        }

        Database::pdo()->prepare(
            'UPDATE dg_calendar_articles
             SET class_system = :class_system, class_code = :class_code, class_label = :class_label
             WHERE id = :id'
        )->execute([
            'class_system' => $after['class_system'],
            'class_code' => $after['class_code'],
            'class_label' => $after['class_label'],
            'id' => $articleId,
        ]);
        ArticlePropertyHistoryRepository::recordRoleChanges($articleId, $before, $after, $changedBy);
    }

    /**
     * Liefert work minutes.
     * @param int $articleId
     * @return int
     */
    public static function getWorkMinutes(int $articleId): int
    {
        $article = self::findById($articleId);

        return $article ? max(0, (int) ($article['work_minutes'] ?? 0)) : 0;
    }

    /**
     * Liefert area id.
     * @param int $articleId
     * @return int
     */
    public static function getAreaId(int $articleId): int
    {
        $article = self::findById($articleId);

        return $article ? max(0, (int) ($article['area_id'] ?? 0)) : 0;
    }

    /**
     * Methode title.
     * @param int $articleId
     * @return string
     */
    public static function title(int $articleId): string
    {
        $article = self::findById($articleId);

        return $article ? (string) ($article['title'] ?? '') : '';
    }

    /**
     * Methode price gross.
     * @param int $articleId
     * @return float
     */
    public static function priceGross(int $articleId): float
    {
        $article = self::findById($articleId);

        return $article ? (float) ($article['price_gross'] ?? 0) : 0.0;
    }

    /**
     * Methode save.
     * @param array $input
     * @return void
     * @throws RuntimeException
     * @throws InvalidArgumentException
     */
    public static function save(array $input): int
    {
        if (!Database::isConfigured()) {
            throw new RuntimeException('Datenbank nicht konfiguriert.');
        }

        $id = max(0, (int) ($input['article_id'] ?? 0));
        $catalogKind = CalendarArticleCatalog::normalizeKind((string) ($input['catalog_kind'] ?? CalendarArticleCatalog::KIND_SERVICE));
        $articleNumber = trim((string) ($input['article_number'] ?? ''));
        if ($articleNumber === '') {
            $articleNumber = self::suggestArticleNumber($catalogKind);
        }
        $articleNumber = CalendarArticleValidator::validateArticleNumber($articleNumber);
        $gtin = CalendarArticleValidator::validateGtin((string) ($input['gtin'] ?? ''));
        $title = trim((string) ($input['title'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $note = trim((string) ($input['note'] ?? ''));
        $warrantyKind = ArticleWarranty::sanitizeKind((string) ($input['warranty_kind'] ?? ArticleWarranty::KIND_NONE));
        $warrantyMonths = max(0, min(1200, (int) ($input['warranty_months'] ?? 0)));
        $warrantyText = trim((string) ($input['warranty_text'] ?? ''));
        if ($warrantyKind === ArticleWarranty::KIND_NONE) {
            $warrantyMonths = 0;
        }
        $currentUnit = null;
        if ($id > 0) {
            $existing = self::findById($id);
            $currentUnit = is_array($existing) ? (string) ($existing['unit'] ?? '') : null;
        }
        $unit = !empty($input['import'])
            ? CalendarArticleValidator::normalizeUnitForImport((string) ($input['unit'] ?? ''))
            : CalendarArticleValidator::validateUnit((string) ($input['unit'] ?? 'Stück'), $currentUnit);
        $taxType = !empty($input['import'])
            ? (string) ($input['tax_type'] ?? 'ust19')
            : CalendarArticleValidator::validateTaxType((string) ($input['tax_type'] ?? 'ust19'));
        $priceGross = !empty($input['import'])
            ? CalendarArticleValidator::validateImportPrice($input['price_gross'] ?? 0)
            : CalendarArticleValidator::validatePriceGross($input['price_gross'] ?? 0);
        $workMinutes = self::resolveWorkMinutesFromInput($input);
        $areaId = max(0, (int) ($input['area_id'] ?? 0));
        $sortOrder = max(0, (int) ($input['sort_order'] ?? 0));
        $isActive = !empty($input['is_active']) ? 1 : 0;
        // Formular: fehlende Checkbox = aus. Import ohne Flag: Standard an.
        $priceListOnline = !empty($input['import'])
            ? (array_key_exists('price_list_online', $input) ? (!empty($input['price_list_online']) ? 1 : 0) : 1)
            : (!empty($input['price_list_online']) ? 1 : 0);
        $trackStock = $catalogKind === CalendarArticleCatalog::KIND_PRODUCT && !empty($input['track_stock']) ? 1 : 0;
        $lotFlags = StockLotService::normalizeFlagsFromInput($input, $catalogKind, $trackStock);
        $fixedAsset = ArticleFixedAssetHooks::normalizeFromInput($input, $catalogKind);
        $variant = ArticleVariantHooks::normalizeFromInput($input, $catalogKind, $id);
        $minStock = 0.0;
        if ($trackStock === 1) {
            $minStock = round((float) str_replace(',', '.', (string) ($input['min_stock'] ?? 0)), 3);
            if ($minStock < 0) {
                throw new InvalidArgumentException('Mindestbestand darf nicht negativ sein.');
            }
        }
        $initialStock = 0.0;
        if ($trackStock === 1 && $id < 1) {
            $initialStock = round((float) str_replace(',', '.', (string) ($input['initial_stock'] ?? 0)), 3);
            if ($initialStock < 0) {
                throw new InvalidArgumentException('Anfangsbestand darf nicht negativ sein.');
            }
            if ($initialStock > 0 && ($lotFlags['track_lot'] === 1 || $lotFlags['track_serial'] === 1)) {
                throw new InvalidArgumentException(
                    'Anfangsbestand bei Charge/Serie bitte über Wareneingang mit Nummer buchen (nicht hier).'
                );
            }
        }
        $stockPosition = [
            'location_id' => null,
            'hall_id' => null,
            'shelf_id' => null,
            'place_id' => null,
            'place_mode' => 'flexible',
            'ort' => '',
            'halle' => '',
            'regal' => '',
            'platz' => '',
        ];
        if ($trackStock === 1) {
            $stockPosition = StockPlaceService::resolveArticlePositionFromInput($input, $id);
        }
        // Merkmale, Kennung, Verpackungskette und Einkaufsfelder vor dem Speichern prüfen, damit Kernfelder nicht halb gespeichert werden.
        ArticlePropertyRepository::validateValuesFromInput($input);
        ArticlePackUnitRepository::validateFromInput($id, $input);
        ArticlePurchaseSourceRepository::validateFromInput($input);
        $existingForKennung = $id > 0 ? self::findById($id) : null;
        $kennung = self::normalizeKennungFromInput($input, is_array($existingForKennung) ? $existingForKennung : null);

        // AP7: Rollen-Vorher-Stand für GoBD-Protokoll (nur Update).
        $roleBefore = null;
        if ($id > 0) {
            $existing = $existingForKennung ?? self::findById($id);
            if ($existing !== null) {
                $roleBefore = [
                    'track_stock' => !empty($existing['track_stock']) ? 1 : 0,
                    'is_fixed_asset' => !empty($existing['is_fixed_asset']) ? 1 : 0,
                    'fixed_asset_afa_preset' => (string) ($existing['fixed_asset_afa_preset'] ?? ''),
                    'fixed_asset_useful_life_years' => $existing['fixed_asset_useful_life_years'] ?? null,
                    'track_lot' => !empty($existing['track_lot']) ? 1 : 0,
                    'track_serial' => !empty($existing['track_serial']) ? 1 : 0,
                    'track_expiry' => !empty($existing['track_expiry']) ? 1 : 0,
                    'class_system' => (string) ($existing['class_system'] ?? ''),
                    'class_code' => (string) ($existing['class_code'] ?? ''),
                    'class_label' => (string) ($existing['class_label'] ?? ''),
                    'hs_code' => (string) ($existing['hs_code'] ?? ''),
                    'origin_country' => (string) ($existing['origin_country'] ?? ''),
                    'manufacturer_sku' => (string) ($existing['manufacturer_sku'] ?? ''),
                ];
            }
        }
        $roleAfter = [
            'track_stock' => $trackStock,
            'is_fixed_asset' => $fixedAsset['is_fixed_asset'],
            'fixed_asset_afa_preset' => $fixedAsset['fixed_asset_afa_preset'],
            'fixed_asset_useful_life_years' => $fixedAsset['fixed_asset_useful_life_years'],
            'track_lot' => $lotFlags['track_lot'],
            'track_serial' => $lotFlags['track_serial'],
            'track_expiry' => $lotFlags['track_expiry'],
            'class_system' => $kennung['class_system'],
            'class_code' => $kennung['class_code'],
            'class_label' => $kennung['class_label'],
            'hs_code' => $kennung['hs_code'],
            'origin_country' => $kennung['origin_country'],
            'manufacturer_sku' => $kennung['manufacturer_sku'],
        ];

        if ($title === '') {
            throw new InvalidArgumentException('Bezeichnung ist erforderlich.');
        }
        // Arbeitszeit / Bereich: Pflicht nur bei buchbaren Leistungen, nicht bei Artikeln.
        if ($catalogKind === CalendarArticleCatalog::KIND_SERVICE && $workMinutes < 1) {
            throw new InvalidArgumentException('Gültige Arbeitszeit erforderlich.');
        }
        if (
            $catalogKind === CalendarArticleCatalog::KIND_SERVICE
            && CalendarStaffRepository::hasActiveEmployees()
            && $areaId < 1
            && empty($input['import'])
        ) {
            throw new InvalidArgumentException('Bitte einen Bereich zuordnen (Mitarbeiter-Zuordnung über Bereich).');
        }

        self::assertUniqueArticleNumber($articleNumber, $id);

        $fields = [
            'article_number' => $articleNumber,
            'catalog_kind' => $catalogKind,
            'gtin' => $gtin,
            'title' => $title,
            'description' => $description,
            'note' => $note,
            'warranty_kind' => $warrantyKind,
            'warranty_months' => $warrantyMonths,
            'warranty_text' => $warrantyText,
            'unit' => $unit,
            'tax_type' => $taxType,
            'price_gross' => $priceGross,
            'work_minutes' => $workMinutes,
            'area_id' => $areaId,
            'sort_order' => $sortOrder,
            'is_active' => $isActive,
            'price_list_online' => $priceListOnline,
            'track_stock' => $trackStock,
            'min_stock' => $minStock,
            'stock_ort' => $stockPosition['ort'],
            'stock_halle' => $stockPosition['halle'],
            'stock_regal' => $stockPosition['regal'],
            'stock_platz' => $stockPosition['platz'],
            'stock_location_id' => $stockPosition['location_id'],
            'stock_hall_id' => $stockPosition['hall_id'],
            'stock_shelf_id' => $stockPosition['shelf_id'],
            'stock_place_id' => $stockPosition['place_id'],
            'stock_place_mode' => $stockPosition['place_mode'],
            'is_fixed_asset' => $fixedAsset['is_fixed_asset'],
            'fixed_asset_afa_preset' => $fixedAsset['fixed_asset_afa_preset'],
            'fixed_asset_useful_life_years' => $fixedAsset['fixed_asset_useful_life_years'],
            'variant_parent_id' => $variant['variant_parent_id'],
            'variant_label' => $variant['variant_label'],
            'track_lot' => $lotFlags['track_lot'],
            'track_serial' => $lotFlags['track_serial'],
            'track_expiry' => $lotFlags['track_expiry'],
            'class_system' => $kennung['class_system'],
            'class_code' => $kennung['class_code'],
            'class_label' => $kennung['class_label'],
            'hs_code' => $kennung['hs_code'],
            'origin_country' => $kennung['origin_country'],
            'manufacturer_sku' => $kennung['manufacturer_sku'],
        ];

        $pdo = Database::pdo();
        if ($id > 0) {
            $fields['id'] = $id;
            $stmt = $pdo->prepare(
                'UPDATE dg_calendar_articles
                 SET article_number = :article_number, catalog_kind = :catalog_kind, gtin = :gtin, title = :title, description = :description,
                     note = :note, warranty_kind = :warranty_kind, warranty_months = :warranty_months, warranty_text = :warranty_text,
                     unit = :unit, tax_type = :tax_type, price_gross = :price_gross,
                     work_minutes = :work_minutes, area_id = :area_id, sort_order = :sort_order, is_active = :is_active,
                     price_list_online = :price_list_online,
                     track_stock = :track_stock, min_stock = :min_stock,
                     stock_ort = :stock_ort, stock_halle = :stock_halle, stock_regal = :stock_regal, stock_platz = :stock_platz,
                     stock_location_id = :stock_location_id, stock_hall_id = :stock_hall_id,
                     stock_shelf_id = :stock_shelf_id, stock_place_id = :stock_place_id, stock_place_mode = :stock_place_mode,
                     is_fixed_asset = :is_fixed_asset, fixed_asset_afa_preset = :fixed_asset_afa_preset,
                     fixed_asset_useful_life_years = :fixed_asset_useful_life_years,
                     variant_parent_id = :variant_parent_id, variant_label = :variant_label,
                     track_lot = :track_lot, track_serial = :track_serial, track_expiry = :track_expiry,
                     class_system = :class_system, class_code = :class_code, class_label = :class_label,
                     hs_code = :hs_code, origin_country = :origin_country, manufacturer_sku = :manufacturer_sku
                 WHERE id = :id'
            );
            $stmt->execute($fields);
            if ($roleBefore !== null) {
                ArticlePropertyHistoryRepository::recordRoleChanges($id, $roleBefore, $roleAfter);
            }
            ArticlePurchaseSourceRepository::replaceFromInput($id, $input);
            ArticlePackUnitRepository::replaceFromInput($id, $input);
            ArticlePropertyRepository::replaceValuesFromInput($id, $input);

            return $id;
        }

        $fields['stock_qty'] = 0;
        $stmt = $pdo->prepare(
            'INSERT INTO dg_calendar_articles
             (article_number, catalog_kind, gtin, title, description, note, warranty_kind, warranty_months, warranty_text, unit, tax_type, price_gross, work_minutes, area_id, sort_order, is_active, price_list_online, track_stock, stock_qty, min_stock, stock_ort, stock_halle, stock_regal, stock_platz, stock_location_id, stock_hall_id, stock_shelf_id, stock_place_id, stock_place_mode, is_fixed_asset, fixed_asset_afa_preset, fixed_asset_useful_life_years, variant_parent_id, variant_label, track_lot, track_serial, track_expiry, class_system, class_code, class_label, hs_code, origin_country, manufacturer_sku)
             VALUES
             (:article_number, :catalog_kind, :gtin, :title, :description, :note, :warranty_kind, :warranty_months, :warranty_text, :unit, :tax_type, :price_gross, :work_minutes, :area_id, :sort_order, :is_active, :price_list_online, :track_stock, :stock_qty, :min_stock, :stock_ort, :stock_halle, :stock_regal, :stock_platz, :stock_location_id, :stock_hall_id, :stock_shelf_id, :stock_place_id, :stock_place_mode, :is_fixed_asset, :fixed_asset_afa_preset, :fixed_asset_useful_life_years, :variant_parent_id, :variant_label, :track_lot, :track_serial, :track_expiry, :class_system, :class_code, :class_label, :hs_code, :origin_country, :manufacturer_sku)'
        );
        $stmt->execute($fields);
        $newId = (int) $pdo->lastInsertId();
        if ($newId > 0 && $trackStock === 1 && $initialStock > 0) {
            StockMovementService::recordOpeningBalance($newId, $initialStock, null);
        }
        if ($newId > 0) {
            // Erstes Setzen der Rollen = alt leer → neu (Prüferpfad Anlage/Lager).
            ArticlePropertyHistoryRepository::recordRoleChanges($newId, [
                'track_stock' => 0,
                'is_fixed_asset' => 0,
                'fixed_asset_afa_preset' => '',
                'fixed_asset_useful_life_years' => null,
                'track_lot' => 0,
                'track_serial' => 0,
                'track_expiry' => 0,
                'class_system' => '',
                'class_code' => '',
                'class_label' => '',
                'hs_code' => '',
                'origin_country' => '',
                'manufacturer_sku' => '',
            ], $roleAfter);
            ArticlePurchaseSourceRepository::replaceFromInput($newId, $input);
            ArticlePackUnitRepository::replaceFromInput($newId, $input);
            ArticlePropertyRepository::replaceValuesFromInput($newId, $input);
        }

        return $newId;
    }

    /**
     * Liefert id by article number.
     * @param string $articleNumber
     * @return int|null
     */
    public static function findIdByArticleNumber(string $articleNumber): ?int
    {
        $articleNumber = trim($articleNumber);
        if ($articleNumber === '' || !Database::isConfigured()) {
            return null;
        }

        $stmt = Database::pdo()->prepare('SELECT id FROM dg_calendar_articles WHERE article_number = :article_number LIMIT 1');
        $stmt->execute(['article_number' => $articleNumber]);

        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    /**
     * Liefert id by title.
     * @param string $title
     * @return int|null
     */
    public static function findIdByTitle(string $title): ?int
    {
        $title = trim($title);
        if ($title === '' || !Database::isConfigured()) {
            return null;
        }

        $stmt = Database::pdo()->prepare('SELECT id FROM dg_calendar_articles WHERE title = :title LIMIT 1');
        $stmt->execute(['title' => $title]);

        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    /**
     * Liefert id by title for import.
     * @param string $title
     * @return int|null
     */
    public static function findIdByTitleForImport(string $title): ?int
    {
        if (!Database::isConfigured()) {
            return null;
        }

        $candidates = array_unique(array_filter([
            trim($title),
            CalendarArticleValidator::normalizeImportTitle($title),
        ]));
        if ($candidates === []) {
            return null;
        }

        foreach ($candidates as $candidate) {
            $stmt = Database::pdo()->prepare(
                'SELECT id FROM dg_calendar_articles WHERE title = :title ORDER BY id ASC LIMIT 1'
            );
            $stmt->execute(['title' => $candidate]);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                return (int) $id;
            }
        }

        $normalized = CalendarArticleValidator::normalizeImportTitle($title);
        $stmt = Database::pdo()->prepare(
            'SELECT id FROM dg_calendar_articles WHERE LEFT(TRIM(title), 255) = :title ORDER BY id ASC LIMIT 1'
        );
        $stmt->execute(['title' => $normalized]);
        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    /**
     * Methode max import article sequence.
     * @return int
     */
    public static function maxImportArticleSequence(): int
    {
        if (!Database::isConfigured()) {
            return 0;
        }

        $stmt = Database::pdo()->query(
            "SELECT article_number FROM dg_calendar_articles WHERE article_number LIKE 'IMP-%'"
        );
        $max = 0;
        while ($number = $stmt->fetchColumn()) {
            if (preg_match('/^IMP-(\d+)$/', (string) $number, $match)) {
                $max = max($max, (int) $match[1]);
            }
        }

        return $max;
    }

    /**
     * Methode article number by id.
     * @param int $id
     * @return string|null
     */
    public static function articleNumberById(int $id): ?string
    {
        if ($id < 1 || !Database::isConfigured()) {
            return null;
        }

        $stmt = Database::pdo()->prepare('SELECT article_number FROM dg_calendar_articles WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);

        $number = $stmt->fetchColumn();

        return $number !== false ? (string) $number : null;
    }

    /**
     * Führt aus: delete.
     * @param int $id
     * @return void
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function delete(int $id): void
    {
        if ($id < 1) {
            throw new InvalidArgumentException('ID erforderlich.');
        }
        if (!Database::isConfigured()) {
            throw new RuntimeException('Datenbank nicht konfiguriert.');
        }

        ArticlePurchaseSourceRepository::deleteForArticle($id);
        ArticlePackUnitRepository::deleteForArticle($id);
        if (ArticleVariantHooks::columnsReady()) {
            Database::pdo()->prepare(
                'UPDATE dg_calendar_articles SET variant_parent_id = NULL, variant_label = \'\' WHERE variant_parent_id = :id'
            )->execute(['id' => $id]);
        }
        Database::pdo()->prepare('DELETE FROM dg_calendar_articles WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * Methode format duration.
     * @param int $minutes
     * @return string
     */
    public static function formatDuration(int $minutes): string
    {
        if ($minutes < 1) {
            return '—';
        }
        if ($minutes % 60 === 0) {
            $hours = intdiv($minutes, 60);

            return $hours === 1 ? '1 Stunde' : $hours . ' Stunden';
        }
        if ($minutes > 60) {
            $hours = intdiv($minutes, 60);
            $rest = $minutes % 60;

            return $hours . ' Std. ' . $rest . ' Min.';
        }

        return $minutes . ' Min.';
    }

    /**
     * Methode suggest article number.
     * @param string $catalogKind
     * @return string
     */
    public static function suggestArticleNumber(string $catalogKind = CalendarArticleCatalog::KIND_SERVICE): string
    {
        return self::allocateArticleNumber($catalogKind, false);
    }

    /**
     * Methode allocate article number.
     * @param string $catalogKind
     * @param bool $persist
     * @return string
     */
    public static function allocateArticleNumber(string $catalogKind, bool $persist = true): string
    {
        $catalogKind = CalendarArticleCatalog::normalizeKind($catalogKind);
        if (!Database::isConfigured()) {
            return $catalogKind === CalendarArticleCatalog::KIND_PRODUCT ? 'A-0001' : 'L-0001';
        }

        try {
            $type = CalendarArticleCatalog::numberRangeType($catalogKind);

            return NumberRangeSettings::allocateNext($type, $persist)['number'];
        } catch (Throwable) {
            return $catalogKind === CalendarArticleCatalog::KIND_PRODUCT ? 'A-0001' : 'L-0001';
        }
    }

    /**
     * Methode booking options.
     * @return array<string, mixed>
     */
    public static function bookingOptions(): array
    {
        $options = [];
        foreach (self::all(true, CalendarArticleCatalog::KIND_SERVICE) as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            // Nicht auf der Online-Preisliste → auch nicht in der öffentlichen Buchungsauswahl.
            if (!self::isPriceListOnline($row)) {
                continue;
            }
            $options[] = [
                'id' => $id,
                'title' => (string) ($row['title'] ?? ''),
                'work_minutes' => (int) ($row['work_minutes'] ?? 0),
                'area_id' => (int) ($row['area_id'] ?? 0),
                'sort_order' => (int) ($row['sort_order'] ?? 0),
                'uses_employees' => CalendarStaffRepository::usesEmployeeSchedulingForArticle($id),
                'price_gross' => (float) ($row['price_gross'] ?? 0),
                'price_label' => (string) ($row['price_label'] ?? ''),
            ];
        }

        return $options;
    }

    /**
     * Online-Buchung: buchbare Leistungen nach Kalender-Bereich (wie Preisliste).
     *
     * @param list<array<string, mixed>>|null $bookingArticles null → {@see bookingOptions()}
     * @param list<array<string, mixed>>|null $areas null → aktive Bereiche aus DB
     * @return list<array{key: string, title: string, show_kind: bool, items: list<array<string, mixed>>}>
     */
    public static function bookingServiceSections(?array $bookingArticles = null, ?array $areas = null): array
    {
        $articles = $bookingArticles ?? self::bookingOptions();
        if ($articles === []) {
            return [];
        }

        if ($areas === null) {
            $areas = Database::isConfigured() ? CalendarStaffRepository::getAreas(true) : [];
        }

        $rows = [];
        foreach ($articles as $article) {
            if (!is_array($article)) {
                continue;
            }
            $rows[] = array_merge($article, [
                'catalog_kind' => CalendarArticleCatalog::KIND_SERVICE,
            ]);
        }

        return PriceListPageRenderer::buildSections($rows, $areas);
    }

    /**
     * Sichtbar in der öffentlichen Preisliste / Online-Buchung auf der Website.
     * Fehlt die Spalte (vor Migration), gilt der Eintrag als online.
     *
     * @param array<string, mixed> $row
     */
    public static function isPriceListOnline(array $row): bool
    {
        if (!array_key_exists('price_list_online', $row)) {
            return true;
        }

        return !empty($row['price_list_online']);
    }

    /**
     * Methode enrich row.
     * @param mixed $row
     * @return void
     */
    private static function enrichRow(array &$row): void
    {
        $row['duration_label'] = self::formatDuration((int) ($row['work_minutes'] ?? 0));
        $row['price_label'] = CalendarArticleValidator::formatPrice((float) ($row['price_gross'] ?? 0));
        $row['tax_label'] = CalendarArticleValidator::taxLabel((string) ($row['tax_type'] ?? ''));
        $row['kind_label'] = CalendarArticleCatalog::kindLabel((string) ($row['catalog_kind'] ?? CalendarArticleCatalog::KIND_SERVICE));
        $row['track_stock'] = !empty($row['track_stock']);
        $row['is_fixed_asset'] = !empty($row['is_fixed_asset']);
        $row['track_lot'] = !empty($row['track_lot']);
        $row['track_serial'] = !empty($row['track_serial']);
        $row['track_expiry'] = !empty($row['track_expiry']);
        $row['class_system'] = (string) ($row['class_system'] ?? '');
        $row['class_code'] = (string) ($row['class_code'] ?? '');
        $row['class_label'] = (string) ($row['class_label'] ?? '');
        $row['hs_code'] = (string) ($row['hs_code'] ?? '');
        $row['origin_country'] = (string) ($row['origin_country'] ?? '');
        $row['manufacturer_sku'] = (string) ($row['manufacturer_sku'] ?? '');
        $row['fixed_asset_afa_preset'] = (string) ($row['fixed_asset_afa_preset'] ?? '');
        $lifeRaw = $row['fixed_asset_useful_life_years'] ?? null;
        $row['fixed_asset_useful_life_years'] = ($lifeRaw === null || $lifeRaw === '') ? null : (int) $lifeRaw;
        $row['fixed_asset_hint'] = ArticleFixedAssetHooks::resolveAfaHint($row);
        $parentRaw = $row['variant_parent_id'] ?? null;
        $row['variant_parent_id'] = ($parentRaw === null || $parentRaw === '' || (int) $parentRaw < 1)
            ? null
            : (int) $parentRaw;
        $row['variant_label'] = (string) ($row['variant_label'] ?? '');
        $row['stock_qty'] = round((float) ($row['stock_qty'] ?? 0), 3);
        $row['min_stock'] = round((float) ($row['min_stock'] ?? 0), 3);
        if (!empty($row['stock_place_id'])) {
            $place = StockStructureRepository::findPlace((int) $row['stock_place_id']);
            $row['stock_position_code'] = $place['position_code'] ?? StockPositionCode::fromRow($row);
        } else {
            $row['stock_position_code'] = StockPositionCode::fromRow($row);
        }
        $row['stock_place_mode_label'] = ($row['stock_place_mode'] ?? 'flexible') === 'fixed' ? 'fest' : 'flexibel';
        if ($row['track_stock']) {
            $unit = (string) ($row['unit'] ?? 'Stück');
            $articleId = (int) ($row['id'] ?? 0);
            $reserved = StockReservationService::reservedQty($articleId);
            $inTransit = StockAvailabilityService::inTransitQty($articleId);
            $onOrder = PurchaseListRepository::onOrderQty($articleId);
            $available = round((float) $row['stock_qty'] - $reserved, 3);
            $row['reserved_qty'] = $reserved;
            $row['in_transit_qty'] = $inTransit;
            $row['on_order_qty'] = $onOrder;
            $row['available_qty'] = $available;
            $row['stock_label'] = StockMovementService::formatQty((float) $row['stock_qty'], $unit);
            $row['reserved_label'] = StockMovementService::formatQty($reserved, $unit);
            $row['in_transit_label'] = StockMovementService::formatQty($inTransit, $unit);
            $row['on_order_label'] = StockMovementService::formatQty($onOrder, $unit);
            $row['available_label'] = StockMovementService::formatQty($available, $unit);
            $row['is_low_stock'] = PurchaseListService::needsRestock(
                (float) $row['stock_qty'],
                $available,
                (float) $row['min_stock'],
                $onOrder
            );
        } else {
            $row['stock_label'] = '—';
            $row['reserved_qty'] = 0.0;
            $row['in_transit_qty'] = 0.0;
            $row['on_order_qty'] = 0.0;
            $row['available_qty'] = 0.0;
            $row['is_low_stock'] = false;
        }
    }

    /**
     * Methode assert unique article number.
     * @param string $articleNumber
     * @param int $excludeId
     * @return void
     * @throws InvalidArgumentException
     */
    private static function assertUniqueArticleNumber(string $articleNumber, int $excludeId): void
    {
        $sql = 'SELECT id FROM dg_calendar_articles WHERE article_number = :article_number';
        $params = ['article_number' => $articleNumber];
        if ($excludeId > 0) {
            $sql .= ' AND id <> :id';
            $params['id'] = $excludeId;
        }
        $sql .= ' LIMIT 1';

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        if ($stmt->fetchColumn()) {
            throw new InvalidArgumentException('Artikelnummer ist bereits vergeben.');
        }
    }

    /** @var list<string> */
    public const CLASS_SYSTEMS = ['gpc', 'unspsc', 'etim', 'eclass', 'schema', 'eigen'];

    /**
     * Optionale Kennung: leer bleibt erlaubt. Ungültig wirft, bevor gespeichert wird.
     * Fehlen die Schlüssel beim Aktualisieren (Import, Nebenanlage), bleibt der bisherige Wert.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $existing
     * @return array{class_system: string, class_code: string, class_label: string, hs_code: string, origin_country: string, manufacturer_sku: string}
     */
    public static function normalizeKennungFromInput(array $input, ?array $existing = null): array
    {
        $keys = ['class_system', 'class_code', 'class_label', 'hs_code', 'origin_country', 'manufacturer_sku'];
        $touched = false;
        foreach ($keys as $key) {
            if (array_key_exists($key, $input)) {
                $touched = true;
                break;
            }
        }
        if (!$touched && is_array($existing)) {
            return [
                'class_system' => trim((string) ($existing['class_system'] ?? '')),
                'class_code' => trim((string) ($existing['class_code'] ?? '')),
                'class_label' => trim((string) ($existing['class_label'] ?? '')),
                'hs_code' => trim((string) ($existing['hs_code'] ?? '')),
                'origin_country' => strtoupper(trim((string) ($existing['origin_country'] ?? ''))),
                'manufacturer_sku' => trim((string) ($existing['manufacturer_sku'] ?? '')),
            ];
        }

        $system = strtolower(trim((string) ($input['class_system'] ?? '')));
        if ($system !== '' && !in_array($system, self::CLASS_SYSTEMS, true)) {
            throw new InvalidArgumentException('Klassifikationssystem ist ungültig.');
        }
        if (mb_strlen($system) > 16) {
            throw new InvalidArgumentException('Klassifikationssystem ist ungültig.');
        }

        $code = trim((string) ($input['class_code'] ?? ''));
        if (mb_strlen($code) > 64) {
            throw new InvalidArgumentException('Klassifikationscode ist zu lang.');
        }
        $label = trim((string) ($input['class_label'] ?? ''));
        if (mb_strlen($label) > 191) {
            throw new InvalidArgumentException('Klassifikationsbezeichnung ist zu lang.');
        }
        $hs = trim((string) ($input['hs_code'] ?? ''));
        if (mb_strlen($hs) > 16) {
            throw new InvalidArgumentException('Zolltarifnummer ist zu lang.');
        }
        $origin = strtoupper(trim((string) ($input['origin_country'] ?? '')));
        if ($origin !== '' && preg_match('/^[A-Z]{2}$/', $origin) !== 1) {
            throw new InvalidArgumentException('Ursprungsland muss ein ISO-2-Code sein.');
        }
        $sku = trim((string) ($input['manufacturer_sku'] ?? ''));
        if (mb_strlen($sku) > 64) {
            throw new InvalidArgumentException('Herstellernummer ist zu lang.');
        }

        return [
            'class_system' => $system,
            'class_code' => $code,
            'class_label' => $label,
            'hs_code' => $hs,
            'origin_country' => $origin,
            'manufacturer_sku' => $sku,
        ];
    }

    /**
     * Resolve Work Minutes From Input.
     * @param array $input
     * @return int
     */
    private static function resolveWorkMinutesFromInput(array $input): int
    {
        $preset = (string) ($input['work_minutes'] ?? '');
        if ($preset === '__custom__') {
            return self::sanitizeWorkMinutes($input['custom_work_minutes'] ?? 0);
        }
        if ($preset === '' || $preset === '0') {
            $custom = $input['custom_work_minutes'] ?? null;
            if ($custom !== null && $custom !== '') {
                return self::sanitizeWorkMinutes($custom);
            }

            return 0;
        }

        return self::sanitizeWorkMinutes($preset);
    }

    /**
     * Führt aus: sanitize work minutes.
     * @param mixed $value
     * @return int
     */
    private static function sanitizeWorkMinutes(mixed $value): int
    {
        if (is_string($value) && $value === '__custom__') {
            return 0;
        }

        $minutes = (int) $value;
        if ($minutes > 0 && $minutes <= 1440) {
            return $minutes;
        }

        return 0;
    }
}
