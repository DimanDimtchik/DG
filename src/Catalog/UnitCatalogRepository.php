<?php
declare(strict_types=1);

/**
 * Stammdaten-Einheiten (System + eigene) für Artikel, Leistungen und Lager.
 * Aktivierung je Instanz; Deaktivieren entfernt keine bestehenden Bezeichungen.
 */
final class UnitCatalogRepository
{
    public const FALLBACK_LABELS = ['Stück', 'Stunde', 'Einheit'];

    /** @var list<string> */
    private const DEFAULT_ACTIVE_CODES = [
        'stk', 'paar', 'set', 'karton', 'palette', 'stunde', 'tag', 'manntag',
        'pauschale', 'kg', 'm', 'm2', 'l',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public static function all(): array
    {
        if (!self::tableReady()) {
            return self::fallbackRows();
        }
        self::ensureSeeded();

        $stmt = Database::pdo()->query(
            'SELECT * FROM dg_units ORDER BY sort_order ASC, id ASC'
        );
        $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

        return array_map([self::class, 'normalize'], $rows);
    }

    /**
     * Aktive Labels für Selects (Artikel/Leistungen).
     *
     * @return list<string>
     */
    public static function activeLabels(): array
    {
        if (!self::tableReady()) {
            return self::FALLBACK_LABELS;
        }
        self::ensureSeeded();

        $stmt = Database::pdo()->query(
            'SELECT label FROM dg_units WHERE is_active = 1 ORDER BY sort_order ASC, id ASC'
        );
        $labels = [];
        foreach ($stmt ? ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: []) : [] as $label) {
            $label = trim((string) $label);
            if ($label !== '') {
                $labels[] = $label;
            }
        }
        if ($labels === []) {
            return ['Stück'];
        }

        return $labels;
    }

    /**
     * Select-Optionen: aktive Labels, ggf. aktueller Wert (auch wenn deaktiviert).
     *
     * @return list<string>
     */
    public static function labelsForSelect(?string $includeLabel = null): array
    {
        $labels = self::activeLabels();
        $includeLabel = trim((string) $includeLabel);
        if ($includeLabel !== '' && !in_array($includeLabel, $labels, true)) {
            $labels[] = $includeLabel;
        }

        return $labels;
    }

    /** Ob Label im Katalog existiert (aktiv oder nicht). */
    public static function isKnownLabel(string $label): bool
    {
        $label = trim($label);
        if ($label === '') {
            return false;
        }
        if (!self::tableReady()) {
            return in_array($label, self::FALLBACK_LABELS, true);
        }
        self::ensureSeeded();

        $stmt = Database::pdo()->prepare('SELECT 1 FROM dg_units WHERE label = :label LIMIT 1');
        $stmt->execute(['label' => $label]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Speichert An-/Abhaken. Gesperrte (Stück) bleiben immer aktiv.
     *
     * @param array<int|string, mixed> $activeById id => truthy
     */
    public static function saveActiveFlags(array $activeById): void
    {
        if (!self::tableReady()) {
            throw new RuntimeException('Einheiten-Tabelle ist nicht bereit.');
        }
        self::ensureSeeded();

        $pdo = Database::pdo();
        $rows = self::all();
        $update = $pdo->prepare('UPDATE dg_units SET is_active = :active WHERE id = :id');
        $hasActive = false;
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $locked = !empty($row['is_locked']);
            $active = $locked || !empty($activeById[$id]) || !empty($activeById[(string) $id]);
            if ($active) {
                $hasActive = true;
            }
            $update->execute([
                'active' => $active ? 1 : 0,
                'id' => $id,
            ]);
        }
        if (!$hasActive) {
            $pdo->exec("UPDATE dg_units SET is_active = 1 WHERE code = 'stk' OR is_locked = 1");
        }
    }

    /**
     * Eigene Einheit anlegen.
     *
     * @return int neue ID
     */
    public static function createCustom(string $label, bool $active = true): int
    {
        if (!self::tableReady()) {
            throw new RuntimeException('Einheiten-Tabelle ist nicht bereit.');
        }
        self::ensureSeeded();

        $label = self::normalizeLabel($label);
        if ($label === '') {
            throw new InvalidArgumentException('Bezeichnung der Einheit ist erforderlich.');
        }
        if (self::findByLabel($label) !== null) {
            throw new InvalidArgumentException('Diese Einheit gibt es bereits.');
        }

        $code = self::uniqueCodeFromLabel($label);
        $sort = self::nextCustomSortOrder();
        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_units (code, label, is_system, is_active, is_locked, sort_order)
             VALUES (:code, :label, 0, :active, 0, :sort_order)'
        );
        $stmt->execute([
            'code' => $code,
            'label' => $label,
            'active' => $active ? 1 : 0,
            'sort_order' => $sort,
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /** Eigene Einheit löschen (nicht System; nicht in Verwendung). */
    public static function deleteCustom(int $id): void
    {
        if ($id < 1 || !self::tableReady()) {
            throw new InvalidArgumentException('Einheit nicht gefunden.');
        }
        $row = self::findById($id);
        if ($row === null) {
            throw new InvalidArgumentException('Einheit nicht gefunden.');
        }
        if (!empty($row['is_system'])) {
            throw new InvalidArgumentException('System-Einheiten können nicht gelöscht werden — nur abwählen.');
        }
        if (self::isLabelInUse((string) $row['label'])) {
            throw new InvalidArgumentException(
                'Einheit wird noch an Artikeln oder Leistungen verwendet — bitte nur abwählen.'
            );
        }
        Database::pdo()->prepare('DELETE FROM dg_units WHERE id = :id AND is_system = 0')
            ->execute(['id' => $id]);
    }

    public static function tableReady(): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        try {
            if (!Database::isConfigured()) {
                $ready = false;

                return false;
            }
            $ready = Database::pdo()->query("SHOW TABLES LIKE 'dg_units'")->fetchColumn() !== false;
        } catch (Throwable) {
            $ready = false;
        }

        return $ready;
    }

    /** Fehlende Seeds nachziehen (idempotent). */
    public static function ensureSeeded(): void
    {
        if (!self::tableReady()) {
            return;
        }
        static $done = false;
        if ($done) {
            return;
        }
        $count = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_units')->fetchColumn();
        if ($count > 0) {
            $done = true;

            return;
        }
        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_units (code, label, is_system, is_active, is_locked, sort_order)
             VALUES (:code, :label, 1, :active, :locked, :sort_order)
             ON DUPLICATE KEY UPDATE label = VALUES(label)'
        );
        foreach (self::systemSeedRows() as $row) {
            try {
                $stmt->execute([
                    'code' => $row['code'],
                    'label' => $row['label'],
                    'active' => $row['is_active'],
                    'locked' => $row['is_locked'],
                    'sort_order' => $row['sort_order'],
                ]);
            } catch (Throwable) {
                // Parallel-Seed — weiter
            }
        }
        $done = true;
    }

    /**
     * @return list<array{code: string, label: string, is_active: int, is_locked: int, sort_order: int}>
     */
    public static function systemSeedRows(): array
    {
        $active = array_fill_keys(self::DEFAULT_ACTIVE_CODES, true);

        return [
            ['code' => 'stk', 'label' => 'Stück', 'is_active' => 1, 'is_locked' => 1, 'sort_order' => 10],
            ['code' => 'paar', 'label' => 'Paar', 'is_active' => isset($active['paar']) ? 1 : 0, 'is_locked' => 0, 'sort_order' => 20],
            ['code' => 'set', 'label' => 'Set', 'is_active' => isset($active['set']) ? 1 : 0, 'is_locked' => 0, 'sort_order' => 30],
            ['code' => 'garnitur', 'label' => 'Garnitur', 'is_active' => 0, 'is_locked' => 0, 'sort_order' => 40],
            ['code' => 'karton', 'label' => 'Karton', 'is_active' => isset($active['karton']) ? 1 : 0, 'is_locked' => 0, 'sort_order' => 50],
            ['code' => 'palette', 'label' => 'Palette', 'is_active' => isset($active['palette']) ? 1 : 0, 'is_locked' => 0, 'sort_order' => 60],
            ['code' => 'rolle', 'label' => 'Rolle', 'is_active' => 0, 'is_locked' => 0, 'sort_order' => 70],
            ['code' => 'stunde', 'label' => 'Stunde', 'is_active' => isset($active['stunde']) ? 1 : 0, 'is_locked' => 0, 'sort_order' => 80],
            ['code' => 'minute', 'label' => 'Minute', 'is_active' => 0, 'is_locked' => 0, 'sort_order' => 90],
            ['code' => 'tag', 'label' => 'Tag', 'is_active' => isset($active['tag']) ? 1 : 0, 'is_locked' => 0, 'sort_order' => 100],
            ['code' => 'manntag', 'label' => 'Manntag', 'is_active' => isset($active['manntag']) ? 1 : 0, 'is_locked' => 0, 'sort_order' => 110],
            ['code' => 'monat', 'label' => 'Monat', 'is_active' => 0, 'is_locked' => 0, 'sort_order' => 120],
            ['code' => 'jahr', 'label' => 'Jahr', 'is_active' => 0, 'is_locked' => 0, 'sort_order' => 130],
            ['code' => 'pauschale', 'label' => 'Pauschale', 'is_active' => isset($active['pauschale']) ? 1 : 0, 'is_locked' => 0, 'sort_order' => 140],
            ['code' => 'kg', 'label' => 'Kilogramm', 'is_active' => isset($active['kg']) ? 1 : 0, 'is_locked' => 0, 'sort_order' => 150],
            ['code' => 'tonne', 'label' => 'Tonne', 'is_active' => 0, 'is_locked' => 0, 'sort_order' => 160],
            ['code' => 'm', 'label' => 'Meter', 'is_active' => isset($active['m']) ? 1 : 0, 'is_locked' => 0, 'sort_order' => 170],
            ['code' => 'm2', 'label' => 'Quadratmeter', 'is_active' => isset($active['m2']) ? 1 : 0, 'is_locked' => 0, 'sort_order' => 180],
            ['code' => 'm3', 'label' => 'Kubikmeter', 'is_active' => 0, 'is_locked' => 0, 'sort_order' => 190],
            ['code' => 'l', 'label' => 'Liter', 'is_active' => isset($active['l']) ? 1 : 0, 'is_locked' => 0, 'sort_order' => 200],
            ['code' => 'ml', 'label' => 'Milliliter', 'is_active' => 0, 'is_locked' => 0, 'sort_order' => 210],
            ['code' => 'einheit', 'label' => 'Einheit', 'is_active' => 0, 'is_locked' => 0, 'sort_order' => 900],
        ];
    }

    /** @return array<string, mixed>|null */
    public static function findById(int $id): ?array
    {
        if ($id < 1 || !self::tableReady()) {
            return null;
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM dg_units WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? self::normalize($row) : null;
    }

    /** @return array<string, mixed>|null */
    public static function findByLabel(string $label): ?array
    {
        $label = trim($label);
        if ($label === '' || !self::tableReady()) {
            return null;
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM dg_units WHERE label = :label LIMIT 1');
        $stmt->execute(['label' => $label]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? self::normalize($row) : null;
    }

    public static function isLabelInUse(string $label): bool
    {
        $label = trim($label);
        if ($label === '' || !Database::isConfigured()) {
            return false;
        }
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT 1 FROM dg_calendar_articles WHERE unit = :label LIMIT 1'
            );
            $stmt->execute(['label' => $label]);

            return (bool) $stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    public static function normalizeLabel(string $label): string
    {
        $label = trim(preg_replace('/\s+/u', ' ', $label) ?? '');
        if ($label === '') {
            return '';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($label, 0, 64);
        }

        return substr($label, 0, 64);
    }

    public static function codeFromLabel(string $label): string
    {
        $slug = strtolower(trim($label));
        $map = ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'];
        $slug = strtr($slug, $map);
        $slug = preg_replace('/[^a-z0-9]+/', '_', $slug) ?? '';
        $slug = trim($slug, '_');
        if ($slug === '') {
            $slug = 'unit';
        }

        return function_exists('mb_substr') ? mb_substr($slug, 0, 32) : substr($slug, 0, 32);
    }

    private static function uniqueCodeFromLabel(string $label): string
    {
        $base = self::codeFromLabel($label);
        $code = $base;
        $n = 2;
        while (self::codeExists($code)) {
            $suffix = '_' . $n;
            $trim = 32 - strlen($suffix);
            $code = ($trim > 0 ? substr($base, 0, $trim) : 'unit') . $suffix;
            $n++;
            if ($n > 99) {
                $code = 'unit_' . bin2hex(random_bytes(4));
                break;
            }
        }

        return $code;
    }

    private static function codeExists(string $code): bool
    {
        $stmt = Database::pdo()->prepare('SELECT 1 FROM dg_units WHERE code = :code LIMIT 1');
        $stmt->execute(['code' => $code]);

        return (bool) $stmt->fetchColumn();
    }

    private static function nextCustomSortOrder(): int
    {
        $max = (int) Database::pdo()->query(
            'SELECT COALESCE(MAX(sort_order), 0) FROM dg_units WHERE is_system = 0'
        )->fetchColumn();
        if ($max < 1000) {
            return 1000;
        }

        return $max + 10;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function normalize(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'code' => (string) ($row['code'] ?? ''),
            'label' => (string) ($row['label'] ?? ''),
            'is_system' => !empty($row['is_system']) ? 1 : 0,
            'is_active' => !empty($row['is_active']) ? 1 : 0,
            'is_locked' => !empty($row['is_locked']) ? 1 : 0,
            'sort_order' => (int) ($row['sort_order'] ?? 0),
            'in_use' => self::isLabelInUse((string) ($row['label'] ?? '')),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function fallbackRows(): array
    {
        $rows = [];
        $i = 0;
        foreach (self::FALLBACK_LABELS as $label) {
            $i++;
            $rows[] = [
                'id' => $i,
                'code' => self::codeFromLabel($label),
                'label' => $label,
                'is_system' => 1,
                'is_active' => 1,
                'is_locked' => $label === 'Stück' ? 1 : 0,
                'sort_order' => $i * 10,
                'in_use' => false,
            ];
        }

        return $rows;
    }
}
