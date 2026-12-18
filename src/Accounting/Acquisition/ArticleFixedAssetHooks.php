<?php
declare(strict_types=1);

/**
 * AP6: Hook-Punkte Anlagevermögen am Artikelstamm.
 * Speichert Rolle + AfA-Stammdaten-Hinweise — erzeugt keine Abschreibungsbuchung.
 * Ledger-AfA nur über Anlagenbuch (Vorschau → Freigabe, source=depreciation).
 */
final class ArticleFixedAssetHooks
{
    /**
     * Explizit: Artikel-Flag allein bucht keine AfA (auch nach Ledger-Pfad).
     * Freigabe nur im Anlagenbuch nach Vorschau.
     */
    public static function postsDepreciation(): bool
    {
        return false;
    }

    public static function columnsReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            $pdo = Database::pdo();
            $stmt = $pdo->query("SHOW COLUMNS FROM dg_calendar_articles LIKE 'is_fixed_asset'");

            return $stmt !== false && $stmt->fetch(PDO::FETCH_ASSOC) !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Endnutzer-Hinweis Lager vs. Anlage (Formular).
     */
    public static function roleHint(): string
    {
        return 'Lager führen und Anlagevermögen dürfen gleichzeitig gesetzt sein. '
            . 'Beispiel: Firmenwagen = Anlagevermögen; Ersatzrad = eigener lagergeführter Artikel. '
            . 'Abschreibung buchen Sie im Anlagenbuch nach Vorschau — hier nur Stammdaten.';
    }

    /**
     * Normalisiert Formular-/Import-Eingabe. Nur bei Artikeln (product) erlaubt.
     *
     * @param array<string, mixed> $input
     * @return array{
     *   is_fixed_asset: int,
     *   fixed_asset_afa_preset: string,
     *   fixed_asset_useful_life_years: int|null
     * }
     */
    public static function normalizeFromInput(array $input, string $catalogKind): array
    {
        $isProduct = CalendarArticleCatalog::normalizeKind($catalogKind) === CalendarArticleCatalog::KIND_PRODUCT;
        $flag = $isProduct && !empty($input['is_fixed_asset']) ? 1 : 0;
        if ($flag !== 1) {
            return [
                'is_fixed_asset' => 0,
                'fixed_asset_afa_preset' => '',
                'fixed_asset_useful_life_years' => null,
            ];
        }

        $preset = trim((string) ($input['fixed_asset_afa_preset'] ?? ''));
        if ($preset !== '' && AfaCatalog::presetById($preset) === null) {
            throw new InvalidArgumentException('Unbekannter AfA-Typ.');
        }

        $years = null;
        $yearsRaw = $input['fixed_asset_useful_life_years'] ?? null;
        if ($yearsRaw !== null && $yearsRaw !== '') {
            $years = (int) $yearsRaw;
            if ($years < 1 || $years > 100) {
                throw new InvalidArgumentException('Nutzungsdauer muss zwischen 1 und 100 Jahren liegen.');
            }
        }

        return [
            'is_fixed_asset' => 1,
            'fixed_asset_afa_preset' => $preset,
            'fixed_asset_useful_life_years' => $years,
        ];
    }

    /**
     * AfA-Hinweis für UI / späteres Anlagenbuch — ohne Buchung.
     *
     * @param array<string, mixed> $article
     * @return array{
     *   is_fixed_asset: bool,
     *   posts_depreciation: false,
     *   afa_preset: string,
     *   afa_preset_label: string,
     *   afa_area: string,
     *   useful_life_years: int|null,
     *   useful_life_source: string,
     *   hint: string
     * }|null
     */
    public static function resolveAfaHint(array $article): ?array
    {
        if (empty($article['is_fixed_asset'])) {
            return null;
        }

        $presetId = trim((string) ($article['fixed_asset_afa_preset'] ?? ''));
        $preset = $presetId !== '' ? AfaCatalog::presetById($presetId) : null;
        $override = $article['fixed_asset_useful_life_years'] ?? null;
        $years = null;
        $source = 'none';
        if ($override !== null && $override !== '') {
            $years = (int) $override;
            $source = 'override';
        } elseif ($preset !== null) {
            $years = (int) ($preset['useful_life_years'] ?? 0);
            $source = 'preset';
            if ($years < 1) {
                $years = null;
                $source = 'none';
            }
        }

        return [
            'is_fixed_asset' => true,
            'posts_depreciation' => false,
            'afa_preset' => $presetId,
            'afa_preset_label' => $preset !== null ? (string) ($preset['label'] ?? $presetId) : '',
            'afa_area' => $preset !== null ? (string) ($preset['area'] ?? '') : '',
            'useful_life_years' => $years,
            'useful_life_source' => $source,
            'hint' => 'Nur Stammdaten — AfA-Buchung nur im Anlagenbuch nach Freigabe.',
        ];
    }

    /**
     * IDs aller aktiven Anlage-Artikel (Hook für späteres Anlagenbuch).
     *
     * @return list<int>
     */
    public static function listEligibleArticleIds(bool $activeOnly = true): array
    {
        if (!self::columnsReady()) {
            return [];
        }
        $sql = 'SELECT id FROM dg_calendar_articles WHERE is_fixed_asset = 1 AND catalog_kind = :kind';
        if ($activeOnly) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY id ASC';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute(['kind' => CalendarArticleCatalog::KIND_PRODUCT]);
        $ids = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $ids[] = (int) ($row['id'] ?? 0);
        }

        return array_values(array_filter($ids, static fn (int $id): bool => $id > 0));
    }
}
