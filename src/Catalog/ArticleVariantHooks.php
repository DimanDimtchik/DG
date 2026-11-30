<?php
declare(strict_types=1);

/**
 * AP8: Leichte SKU-Varianten am Artikelstamm (Eltern-Artikel + Varianten-Label).
 * Jede Variante bleibt eigener Datensatz mit eigener Nummer/Bestand — kein PIM-Matrix-Generator.
 */
final class ArticleVariantHooks
{
    public static function columnsReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            $stmt = Database::pdo()->query("SHOW COLUMNS FROM dg_calendar_articles LIKE 'variant_parent_id'");

            return $stmt !== false && $stmt->fetch(PDO::FETCH_ASSOC) !== false;
        } catch (Throwable) {
            return false;
        }
    }

    public static function hint(): string
    {
        return 'Variante = eigener Artikel (eigene Nummer, eigener Bestand), optional einem Eltern-Artikel zugeordnet. '
            . 'Beispiel: T-Shirt Blau M als Variante von T-Shirt. Nur eine Ebene — Eltern selbst keine Variante.';
    }

    /**
     * @param array<string, mixed> $input
     * @return array{variant_parent_id: int|null, variant_label: string}
     */
    public static function normalizeFromInput(array $input, string $catalogKind, int $selfId = 0): array
    {
        $isProduct = CalendarArticleCatalog::normalizeKind($catalogKind) === CalendarArticleCatalog::KIND_PRODUCT;
        if (!$isProduct || !self::columnsReady()) {
            return ['variant_parent_id' => null, 'variant_label' => ''];
        }

        $parentId = (int) ($input['variant_parent_id'] ?? 0);
        if ($parentId < 1) {
            return ['variant_parent_id' => null, 'variant_label' => ''];
        }
        if ($selfId > 0 && $parentId === $selfId) {
            throw new InvalidArgumentException('Ein Artikel kann nicht Variante von sich selbst sein.');
        }

        $parent = CalendarArticleRepository::findById($parentId);
        if ($parent === null) {
            throw new InvalidArgumentException('Eltern-Artikel für Variante nicht gefunden.');
        }
        if (CalendarArticleCatalog::normalizeKind((string) ($parent['catalog_kind'] ?? '')) !== CalendarArticleCatalog::KIND_PRODUCT) {
            throw new InvalidArgumentException('Eltern-Artikel muss ein Artikel (Ware) sein.');
        }
        $grandParent = (int) ($parent['variant_parent_id'] ?? 0);
        if ($grandParent > 0) {
            throw new InvalidArgumentException('Nur eine Varianten-Ebene: der gewählte Eltern-Artikel ist selbst eine Variante.');
        }

        // Eltern darf nicht unter die aktuelle Variante gehängt werden (Zyklus bei Update)
        if ($selfId > 0 && self::isDescendantOf($parentId, $selfId)) {
            throw new InvalidArgumentException('Zyklus in der Varianten-Zuordnung nicht erlaubt.');
        }

        $label = mb_substr(trim((string) ($input['variant_label'] ?? '')), 0, 80);

        return [
            'variant_parent_id' => $parentId,
            'variant_label' => $label,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listChildren(int $parentId): array
    {
        if ($parentId < 1 || !Database::isConfigured() || !self::columnsReady()) {
            return [];
        }
        $stmt = Database::pdo()->prepare(
            'SELECT id, article_number, title, variant_label, is_active
             FROM dg_calendar_articles
             WHERE variant_parent_id = :pid
             ORDER BY sort_order ASC, title ASC, id ASC'
        );
        $stmt->execute(['pid' => $parentId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Optionen für Eltern-Auswahl (Produkte ohne eigenen Eltern; ohne self).
     *
     * @return list<array{id: int, label: string}>
     */
    public static function parentOptions(?int $excludeId = null): array
    {
        if (!Database::isConfigured() || !self::columnsReady()) {
            return [];
        }
        $sql = "SELECT id, article_number, title
                FROM dg_calendar_articles
                WHERE catalog_kind = :kind
                  AND (variant_parent_id IS NULL OR variant_parent_id = 0)";
        $params = ['kind' => CalendarArticleCatalog::KIND_PRODUCT];
        if ($excludeId !== null && $excludeId > 0) {
            $sql .= ' AND id <> :ex';
            $params['ex'] = $excludeId;
        }
        $sql .= ' ORDER BY title ASC, id ASC LIMIT 500';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        $options = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $num = trim((string) ($row['article_number'] ?? ''));
            $title = trim((string) ($row['title'] ?? ''));
            $label = $num !== '' ? ($num . ' — ' . $title) : $title;
            $options[] = ['id' => $id, 'label' => $label !== '' ? $label : ('Artikel #' . $id)];
        }

        return $options;
    }

    /** True wenn $candidateId unter $ancestorId hängt (aktuell nur 1 Ebene, Abwehr für spätere Erweiterung). */
    private static function isDescendantOf(int $candidateId, int $ancestorId): bool
    {
        if ($candidateId < 1 || $ancestorId < 1 || !self::columnsReady()) {
            return false;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT variant_parent_id FROM dg_calendar_articles WHERE id = :id LIMIT 1'
        );
        $guard = 0;
        $current = $candidateId;
        while ($current > 0 && $guard < 20) {
            $stmt->execute(['id' => $current]);
            $parent = $stmt->fetchColumn();
            if ($parent === false || $parent === null || (int) $parent < 1) {
                return false;
            }
            $parentId = (int) $parent;
            if ($parentId === $ancestorId) {
                return true;
            }
            $current = $parentId;
            $guard++;
        }

        return false;
    }
}
