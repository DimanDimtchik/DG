<?php
declare(strict_types=1);

/**
 * AP7: Append-only GoBD-Protokoll für Merkmal- und Rollenänderungen am Artikelstamm.
 * Kein Update/Delete der Historie — nur Insert + Lesen.
 */
final class ArticlePropertyHistoryRepository
{
    public const KIND_PROPERTY = 'property';
    public const KIND_ROLE = 'role';

    /** @var list<string> */
    public const ROLE_FIELDS = [
        'track_stock',
        'is_fixed_asset',
        'fixed_asset_afa_preset',
        'fixed_asset_useful_life_years',
        'track_lot',
        'track_serial',
        'track_expiry',
        'class_system',
        'class_code',
        'class_label',
        'hs_code',
        'origin_country',
        'manufacturer_sku',
        'pack_chain',
        'purchase_order',
    ];

    public static function ensureReady(): void
    {
        if (!Database::isConfigured()) {
            return;
        }
        MigrationRunner::runPending();
    }

    public static function tableReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        self::ensureReady();
        try {
            $stmt = Database::pdo()->query("SHOW TABLES LIKE 'dg_article_property_history'");

            return $stmt !== false && $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Kurzer Prüfer-Hinweis (Docs / Fachtext).
     */
    public static function auditorHint(): string
    {
        return 'Änderungen an dynamischen Merkmalen, bewertungsrelevanten Rollen '
            . '(Lager führen, Anlagevermögen, AfA-Hinweis/Nutzungsdauer) und der Kennung '
            . '(Klassifikation, Zolltarifnummer, Ursprungsland, Herstellernummer), der Verpackungskette und der Einkaufsfelder '
            . '(Mindestmenge, Lieferzeit, Bestelleinheit) werden append-only '
            . 'in dg_article_property_history protokolliert (wer/wann/alt/neu). '
            . 'Die Historie ersetzt keine Belegkette und keine Bestandsbewegungen '
            . '(dg_stock_movements). Merkmale und Kennung bleiben Stammdaten ohne stille Buchung.';
    }

    /**
     * Protokolliert eine Merkmaländerung, wenn alt ≠ neu.
     *
     * @return int|null History-ID oder null wenn unverändert/übersprungen
     */
    public static function recordPropertyChange(
        int $articleId,
        int $propertyId,
        string $propertyCode,
        mixed $oldValue,
        mixed $newValue,
        ?int $changedBy = null
    ): ?int {
        if ($articleId < 1 || $propertyId < 1 || !self::tableReady()) {
            return null;
        }
        $oldText = self::canonicalize($oldValue);
        $newText = self::canonicalize($newValue);
        if ($oldText === $newText) {
            return null;
        }
        $code = ArticlePropertyRepository::normalizeCode($propertyCode);
        if ($code === '') {
            $code = 'property_' . $propertyId;
        }

        return self::insert(
            $articleId,
            self::KIND_PROPERTY,
            $code,
            $propertyId,
            $oldText,
            $newText,
            $changedBy
        );
    }

    /**
     * Protokolliert Rollenänderungen (track_stock / Anlage / AfA-Hooks).
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return list<int> neue History-IDs
     */
    public static function recordRoleChanges(int $articleId, array $before, array $after, ?int $changedBy = null): array
    {
        if ($articleId < 1 || !self::tableReady()) {
            return [];
        }
        $ids = [];
        foreach (self::ROLE_FIELDS as $field) {
            $oldText = self::canonicalizeRoleField($field, $before[$field] ?? null);
            $newText = self::canonicalizeRoleField($field, $after[$field] ?? null);
            if ($oldText === $newText) {
                continue;
            }
            $id = self::insert(
                $articleId,
                self::KIND_ROLE,
                $field,
                null,
                $oldText,
                $newText,
                $changedBy
            );
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listForArticle(int $articleId, int $limit = 50): array
    {
        if ($articleId < 1 || !self::tableReady()) {
            return [];
        }
        $limit = max(1, min(200, $limit));
        $stmt = Database::pdo()->prepare(
            'SELECT h.*, u.username AS changed_by_username
             FROM dg_article_property_history h
             LEFT JOIN dg_users u ON u.id = h.changed_by
             WHERE h.article_id = :aid
             ORDER BY h.id DESC
             LIMIT ' . $limit
        );
        $stmt->execute(['aid' => $articleId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return array_map([self::class, 'normalize'], $rows);
    }

    /**
     * Aktueller Benutzer aus Session (falls verfügbar).
     */
    public static function currentUserId(): ?int
    {
        if (!class_exists('AuthService')) {
            return null;
        }
        try {
            $user = AuthService::user();
            $id = $user !== null ? (int) ($user->id ?? 0) : 0;

            return $id > 0 ? $id : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Kanonische Textform für Vergleich und Speicherung.
     */
    public static function canonicalize(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            $trimmed = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');

            return $trimmed === '' ? '0' : $trimmed;
        }
        if (is_array($value)) {
            $clean = [];
            foreach ($value as $item) {
                $s = trim((string) $item);
                if ($s !== '') {
                    $clean[] = $s;
                }
            }
            $clean = array_values(array_unique($clean));
            sort($clean);

            return $clean === [] ? null : (json_encode($clean, JSON_UNESCAPED_UNICODE) ?: null);
        }
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }
        // Dezimal-Strings vereinheitlichen
        if (is_numeric(str_replace(',', '.', $text))) {
            $normalized = str_replace(',', '.', $text);
            $trimmed = rtrim(rtrim(number_format((float) $normalized, 6, '.', ''), '0'), '.');

            return $trimmed === '' ? '0' : $trimmed;
        }

        return $text;
    }

    private static function canonicalizeRoleField(string $field, mixed $value): ?string
    {
        if ($field === 'fixed_asset_useful_life_years') {
            if ($value === null || $value === '') {
                return null;
            }

            return (string) (int) $value;
        }
        if (
            $field === 'track_stock'
            || $field === 'is_fixed_asset'
            || $field === 'track_lot'
            || $field === 'track_serial'
            || $field === 'track_expiry'
        ) {
            return !empty($value) ? '1' : '0';
        }
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }

    private static function insert(
        int $articleId,
        string $changeKind,
        string $fieldKey,
        ?int $propertyId,
        ?string $oldValue,
        ?string $newValue,
        ?int $changedBy
    ): ?int {
        try {
            $userId = $changedBy;
            if ($userId === null) {
                $userId = self::currentUserId();
            }
            $stmt = Database::pdo()->prepare(
                'INSERT INTO dg_article_property_history
                 (article_id, change_kind, field_key, property_id, old_value, new_value, changed_by)
                 VALUES
                 (:article_id, :change_kind, :field_key, :property_id, :old_value, :new_value, :changed_by)'
            );
            $stmt->execute([
                'article_id' => $articleId,
                'change_kind' => $changeKind,
                'field_key' => mb_substr($fieldKey, 0, 64),
                'property_id' => $propertyId !== null && $propertyId > 0 ? $propertyId : null,
                'old_value' => $oldValue,
                'new_value' => $newValue,
                'changed_by' => $userId !== null && $userId > 0 ? $userId : null,
            ]);

            return (int) Database::pdo()->lastInsertId();
        } catch (Throwable) {
            return null;
        }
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
            'change_kind' => (string) ($row['change_kind'] ?? ''),
            'field_key' => (string) ($row['field_key'] ?? ''),
            'property_id' => isset($row['property_id']) && $row['property_id'] !== null
                ? (int) $row['property_id']
                : null,
            'old_value' => $row['old_value'] !== null ? (string) $row['old_value'] : null,
            'new_value' => $row['new_value'] !== null ? (string) $row['new_value'] : null,
            'changed_by' => isset($row['changed_by']) && $row['changed_by'] !== null
                ? (int) $row['changed_by']
                : null,
            'changed_by_username' => isset($row['changed_by_username']) && $row['changed_by_username'] !== null
                ? (string) $row['changed_by_username']
                : null,
            'created_at' => isset($row['created_at']) ? (string) $row['created_at'] : null,
        ];
    }
}
