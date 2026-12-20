<?php
declare(strict_types=1);

/**
 * Auftragsbearbeitung: Hauptswitch und Bausteine.
 * SettingsStore-Schlüssel `order_fulfillment`. Standard aus.
 */
final class OrderFulfillmentSettings
{
    public const STORE_KEY = 'order_fulfillment';

    /** @var list<string> */
    public const MODULE_KEYS = [
        'board',
        'stats',
        'pipeline',
        'dispatch',
        'time_material',
        'checklist',
        'milestones',
        'production',
        'customer_status',
    ];

    /**
     * Bearbeitungsstände in Board-Reihenfolge. Ausblenden löscht den Stand nicht.
     *
     * @var list<string>
     */
    public const BOARD_COLUMN_KEYS = [
        'new',
        'planned',
        'ready',
        'in_progress',
        'waiting',
        'done',
        'accepted',
        'closed',
        'cancelled',
    ];

    /**
     * @return array<string, string>
     */
    public static function moduleLabels(): array
    {
        return [
            'board' => 'Board',
            'stats' => 'Auswertung',
            'pipeline' => 'Vertrieb',
            'dispatch' => 'Einsatz',
            'time_material' => 'Zeit und Material',
            'checklist' => 'Checkliste',
            'milestones' => 'Meilensteine',
            'production' => 'Fertigung',
            'customer_status' => 'Kundenstand',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function moduleHints(): array
    {
        return [
            'board' => 'Board, wenn mehrere Aufträge parallel laufen.',
            'stats' => 'Ergebnis am Vorgang, Übersicht und späterer Export.',
            'pipeline' => 'Angebote vor dem Auftrag: offen, nachfassen, angenommen, abgelaufen.',
            'dispatch' => 'Termin und Person am Vorgang. Der Kalender bleibt die Quelle der Termine.',
            'time_material' => 'Stunden und Materialverbrauch am Vorgang.',
            'checklist' => 'Schritte und Haken am Vorgang.',
            'milestones' => 'Leistungsstand neben Abschlag und Schlussrechnung, ohne neue Belegart.',
            'production' => 'Arbeitsplatz, Rezeptur und Linienstand lesen. Keine Maschinensteuerung.',
            'customer_status' => 'Freigegebener Stand und Termin per Link, ohne Login.',
        ];
    }

    /**
     * @return array{enabled: bool, modules: array<string, bool>, board_columns: list<string>}
     */
    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'modules' => [
                'board' => false,
                'stats' => true,
                'pipeline' => false,
                'dispatch' => false,
                'time_material' => false,
                'checklist' => false,
                'milestones' => false,
                'production' => false,
                'customer_status' => false,
            ],
            'board_columns' => self::BOARD_COLUMN_KEYS,
        ];
    }

    /**
     * Fehlende Spaltenwahl zeigt alle Stände. Eine leere Wahl bleibt leer.
     * Unbekannte Schlüssel fallen weg. Die Reihenfolge bleibt die der Stände.
     *
     * @return list<string>
     */
    public static function normalizeBoardColumns(mixed $raw): array
    {
        if (!is_array($raw)) {
            return self::BOARD_COLUMN_KEYS;
        }

        $wanted = [];
        foreach ($raw as $key) {
            if (!is_string($key) && !is_int($key)) {
                continue;
            }
            $key = strtolower(trim((string) $key));
            if (in_array($key, self::BOARD_COLUMN_KEYS, true)) {
                $wanted[$key] = true;
            }
        }

        $columns = [];
        foreach (self::BOARD_COLUMN_KEYS as $key) {
            if (isset($wanted[$key])) {
                $columns[] = $key;
            }
        }

        return $columns;
    }

    /**
     * Fehlender oder leerer Speicherstand gilt als aus.
     *
     * @param array<string, mixed> $stored
     * @return array{enabled: bool, modules: array<string, bool>, board_columns: list<string>}
     */
    public static function normalize(array $stored): array
    {
        $defaults = self::defaults();
        $modulesIn = is_array($stored['modules'] ?? null) ? $stored['modules'] : [];
        $modules = [];
        foreach ($defaults['modules'] as $key => $defaultOn) {
            if (array_key_exists($key, $modulesIn)) {
                $modules[$key] = self::toBool($modulesIn[$key]);
            } else {
                $modules[$key] = $defaultOn;
            }
        }

        return [
            'enabled' => array_key_exists('enabled', $stored)
                ? self::toBool($stored['enabled'])
                : false,
            'modules' => $modules,
            'board_columns' => array_key_exists('board_columns', $stored)
                ? self::normalizeBoardColumns($stored['board_columns'])
                : self::BOARD_COLUMN_KEYS,
        ];
    }

    /**
     * Speichern aus dem Formular. Unbekannte spätere Schlüssel bleiben erhalten.
     * Der Kalkulationssatz wird hier weder angelegt noch überschrieben, außer er steht schon im Speicher.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $previous
     * @return array<string, mixed>
     */
    public static function storedFromPost(array $input, array $previous = []): array
    {
        $postedModules = is_array($input['modules'] ?? null) ? $input['modules'] : [];
        $modules = [];
        foreach (self::MODULE_KEYS as $key) {
            $modules[$key] = !empty($postedModules[$key]);
        }

        $out = $previous;
        unset($out['enabled'], $out['modules']);
        $out['enabled'] = !empty($input['enabled']);
        $out['modules'] = $modules;
        if (!empty($input['board_columns_set'])) {
            $postedColumns = $input['board_columns'] ?? [];
            $out['board_columns'] = self::normalizeBoardColumns(is_array($postedColumns) ? $postedColumns : []);
        } elseif (array_key_exists('board_columns', $previous)) {
            $out['board_columns'] = self::normalizeBoardColumns($previous['board_columns']);
        }

        return $out;
    }

    /**
     * @return array{enabled: bool, modules: array<string, bool>, board_columns: list<string>}
     */
    public static function forForm(): array
    {
        $stored = SettingsStore::get(self::STORE_KEY, self::defaults());

        return self::normalize(is_array($stored) ? $stored : []);
    }

    /**
     * @return array{enabled: bool, modules: array<string, bool>, board_columns: list<string>}
     */
    public static function config(): array
    {
        return self::forForm();
    }

    /**
     * Sichtbare Board-Spalten. Fehlender Schlüssel zeigt alle Stände.
     *
     * @return list<string>
     */
    public static function boardColumns(): array
    {
        return self::config()['board_columns'];
    }

    public static function isEnabled(): bool
    {
        return self::config()['enabled'];
    }

    /**
     * Kern folgt dem Hauptswitch. Weitere Bausteine nur bei eingeschaltetem Kern.
     */
    public static function moduleEnabled(string $module): bool
    {
        $config = self::config();
        if (!$config['enabled']) {
            return false;
        }
        if ($module === 'core') {
            return true;
        }

        return !empty($config['modules'][$module]);
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function saveFromPost(array $input): void
    {
        $previous = SettingsStore::get(self::STORE_KEY, []);
        if (!is_array($previous)) {
            $previous = [];
        }
        SettingsStore::set(self::STORE_KEY, self::storedFromPost($input, $previous));
    }

    private static function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }
        if (!is_string($value)) {
            return false;
        }
        $value = strtolower(trim($value));

        return in_array($value, ['1', 'true', 'ja', 'on', 'yes'], true);
    }
}
