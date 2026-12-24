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
        'equipment',
        'checklist',
        'milestones',
        'production',
        'customer_status',
        'gantt',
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
            'equipment' => 'Einsatzmittel',
            'checklist' => 'Checkliste',
            'milestones' => 'Meilensteine',
            'production' => 'Fertigung',
            'customer_status' => 'Kundenstand',
            'gantt' => 'Zeitplan',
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
            'equipment' => 'Fahrzeug, Gerät und Sonstiges aus dem Team-Inventar am Vorgang.',
            'checklist' => 'Abnahme je Bearbeitungsstand. Pflichtkriterien stehen in den Einstellungen, Zusatz am Vorgang. Foto am Auftrag, Foto am Kriterium oder Datei je nach Einstellung.',
            'milestones' => 'Leistungsstand neben Abschlag und Schlussrechnung, ohne neue Belegart.',
            'production' => 'Arbeitsplatz, Rezeptur und Linienstand lesen. Keine Maschinensteuerung.',
            'customer_status' => 'Freigegebener Stand und Termin per Link, ohne Login.',
            'gantt' => 'Aufträge als Balken auf einer Zeitachse. Der Zeitplan bucht nicht und ändert keinen Beleg.',
        ];
    }

    public const ROLE_START = 'start';
    public const ROLE_OPEN = 'open';
    public const ROLE_CLOSABLE = 'closable';
    public const ROLE_CLOSE = 'close';
    public const ROLE_CANCEL = 'cancel';

    public const STATUS_KEY_START = 'new';
    public const STATUS_KEY_CLOSE = 'closed';
    public const STATUS_KEY_CANCEL = 'cancelled';

    private const STATUS_LABEL_MAX = 80;
    private const STATUS_CATALOG_MAX = 40;
    private const ACCEPTANCE_LABEL_MAX = 120;
    private const ACCEPTANCE_PER_STATUS_MAX = 50;

    /**
     * @return array{enabled: bool, modules: array<string, bool>, board_columns: list<string>, labor_rate: string, status_catalog: list<array<string, mixed>>, acceptance_templates: list<array<string, mixed>>}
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
                'equipment' => false,
                'checklist' => false,
                'milestones' => false,
                'production' => false,
                'customer_status' => false,
                'gantt' => false,
            ],
            'board_columns' => self::BOARD_COLUMN_KEYS,
            'labor_rate' => '',
            'status_catalog' => [],
            'acceptance_templates' => [],
        ];
    }

    /**
     * Startkatalog. Die neun Schlüssel bleiben, bis die Instanz den Katalog speichert.
     *
     * @return list<array{key: string, label: string, sort: int, role: string, board_visible: bool, hidden: bool}>
     */
    public static function startCatalog(): array
    {
        $rows = [
            ['new', 'Neu', self::ROLE_START],
            ['planned', 'Geplant', self::ROLE_OPEN],
            ['ready', 'Bereit', self::ROLE_OPEN],
            ['in_progress', 'In Arbeit', self::ROLE_OPEN],
            ['waiting', 'Wartet', self::ROLE_OPEN],
            ['done', 'Fertig', self::ROLE_CLOSABLE],
            ['accepted', 'Abgenommen', self::ROLE_CLOSABLE],
            ['closed', 'Abgeschlossen', self::ROLE_CLOSE],
            ['cancelled', 'Abgebrochen', self::ROLE_CANCEL],
        ];
        $catalog = [];
        $sort = 1;
        foreach ($rows as $row) {
            $catalog[] = [
                'key' => $row[0],
                'label' => $row[1],
                'sort' => $sort,
                'role' => $row[2],
                'board_visible' => true,
                'hidden' => false,
            ];
            $sort++;
        }

        return $catalog;
    }

    /**
     * @return array<string, string>
     */
    public static function roleLabels(): array
    {
        return [
            self::ROLE_START => 'Start',
            self::ROLE_OPEN => 'Offen',
            self::ROLE_CLOSABLE => 'Abschlussfähig',
            self::ROLE_CLOSE => 'Abschluss',
            self::ROLE_CANCEL => 'Abbruch',
        ];
    }

    public static function isLockedStatusKey(string $key): bool
    {
        return in_array($key, [self::STATUS_KEY_START, self::STATUS_KEY_CLOSE, self::STATUS_KEY_CANCEL], true);
    }

    public static function isStartStatusKey(string $key): bool
    {
        return in_array($key, self::BOARD_COLUMN_KEYS, true);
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
     * Fehlender Katalog gilt als Startkatalog. Eine vorhandene Spaltenwahl wird zur Sichtbarkeit.
     *
     * @param array<string, mixed> $stored
     * @return array{enabled: bool, modules: array<string, bool>, board_columns: list<string>, status_catalog: list<array{key: string, label: string, sort: int, role: string, board_visible: bool, hidden: bool}>, labor_rate: string, acceptance_templates: list<array{status_key: string, label: string, sort: int, proof_kind: string, requires_photo: bool, requires_file: bool}>}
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

        $boardColumns = array_key_exists('board_columns', $stored)
            ? self::normalizeBoardColumns($stored['board_columns'])
            : self::BOARD_COLUMN_KEYS;
        $hasCatalog = array_key_exists('status_catalog', $stored)
            && is_array($stored['status_catalog'])
            && $stored['status_catalog'] !== [];
        $catalog = $hasCatalog
            ? self::normalizeStatusCatalog($stored['status_catalog'], null)
            : self::normalizeStatusCatalog(self::startCatalog(), $boardColumns);
        if ($hasCatalog) {
            $boardColumns = self::boardColumnsFromCatalog($catalog);
        }

        return [
            'enabled' => array_key_exists('enabled', $stored)
                ? self::toBool($stored['enabled'])
                : false,
            'modules' => $modules,
            'board_columns' => $boardColumns,
            'status_catalog' => $catalog,
            'labor_rate' => self::laborRateFromStored($stored['labor_rate'] ?? ''),
            'acceptance_templates' => self::normalizeAcceptanceTemplates(
                $stored['acceptance_templates'] ?? [],
                $catalog
            ),
        ];
    }

    /**
     * Gespeicherter Satz für die Maske. Unlesbarer Altstand gilt als leer.
     */
    public static function laborRateFromStored(mixed $raw): string
    {
        try {
            return self::normalizeLaborRate($raw);
        } catch (InvalidArgumentException) {
            return '';
        }
    }

    /**
     * Leerer Satz bleibt leer. 0 ist erlaubt und später „nicht erfasst“.
     * Komma und Punkt sind beide Dezimalzeichen, zwei Nachkommastellen.
     */
    public static function normalizeLaborRate(mixed $raw): string
    {
        if (is_int($raw) || is_float($raw)) {
            if (!is_finite((float) $raw) || (float) $raw < 0) {
                throw new InvalidArgumentException('Der Kalkulationssatz ist ungültig. Bitte einen Betrag ab 0 eintragen oder das Feld leer lassen.');
            }

            return number_format(round((float) $raw, 2), 2, '.', '');
        }
        if ($raw !== null && !is_string($raw)) {
            throw new InvalidArgumentException('Der Kalkulationssatz ist ungültig. Bitte einen Betrag ab 0 eintragen oder das Feld leer lassen.');
        }

        $str = trim((string) $raw);
        $str = str_replace(["\xc2\xa0", ' ', '€'], '', $str);
        if ($str === '') {
            return '';
        }
        if (str_starts_with($str, '-')) {
            throw new InvalidArgumentException('Der Kalkulationssatz ist ungültig. Bitte einen Betrag ab 0 eintragen oder das Feld leer lassen.');
        }

        if (str_contains($str, ',')) {
            if (preg_match('/^\d{1,3}(\.\d{3})*(,\d{1,2})?$/', $str) !== 1 && preg_match('/^\d+(,\d{1,2})?$/', $str) !== 1) {
                throw new InvalidArgumentException('Der Kalkulationssatz ist ungültig. Bitte einen Betrag ab 0 eintragen oder das Feld leer lassen.');
            }
            $str = str_replace('.', '', $str);
            $str = str_replace(',', '.', $str);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $str) === 1) {
            $str = str_replace('.', '', $str);
        } elseif (preg_match('/^\d+(\.\d{1,2})?$/', $str) !== 1) {
            throw new InvalidArgumentException('Der Kalkulationssatz ist ungültig. Bitte einen Betrag ab 0 eintragen oder das Feld leer lassen.');
        }

        if (!is_numeric($str)) {
            throw new InvalidArgumentException('Der Kalkulationssatz ist ungültig. Bitte einen Betrag ab 0 eintragen oder das Feld leer lassen.');
        }

        return number_format(round((float) $str, 2), 2, '.', '');
    }

    /**
     * Anzeige in der Maske. Leer bleibt leer.
     */
    public static function laborRateDisplay(string $rate): string
    {
        if ($rate === '') {
            return '';
        }

        return number_format((float) $rate, 2, ',', '');
    }

    /**
     * Instanzsatz. Leer, wenn keiner gesetzt ist.
     */
    public static function laborRate(): string
    {
        return self::config()['labor_rate'];
    }

    /**
     * @param list<string>|null $boardColumns
     * @return list<array{key: string, label: string, sort: int, role: string, board_visible: bool, hidden: bool}>
     */
    public static function normalizeStatusCatalog(mixed $raw, ?array $boardColumns = null): array
    {
        $startByKey = [];
        foreach (self::startCatalog() as $row) {
            $startByKey[$row['key']] = $row;
        }

        $incoming = is_array($raw) ? $raw : [];
        $seen = [];
        $catalog = [];
        foreach ($incoming as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $key = self::normalizeStatusKey((string) ($entry['key'] ?? ''));
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $start = $startByKey[$key] ?? null;
            $label = self::normalizeStatusLabel((string) ($entry['label'] ?? ''), $start['label'] ?? $key);
            $role = $start !== null
                ? $start['role']
                : self::normalizeOwnRole((string) ($entry['role'] ?? self::ROLE_OPEN));
            $hidden = $start !== null && self::isLockedStatusKey($key)
                ? false
                : self::toBool($entry['hidden'] ?? false);
            $visible = $hidden ? false : self::toBool($entry['board_visible'] ?? true);
            if ($boardColumns !== null && $start !== null) {
                $visible = in_array($key, $boardColumns, true);
                $hidden = false;
            }
            $sort = (int) ($entry['sort'] ?? 0);
            $catalog[] = [
                'key' => $key,
                'label' => $label,
                'sort' => $sort > 0 ? $sort : (count($catalog) + 1),
                'role' => $role,
                'board_visible' => $visible,
                'hidden' => $hidden,
            ];
        }

        foreach ($startByKey as $key => $start) {
            if (isset($seen[$key])) {
                continue;
            }
            $visible = $boardColumns === null || in_array($key, $boardColumns, true);
            $start['board_visible'] = $visible;
            $start['sort'] = count($catalog) + 1;
            $catalog[] = $start;
        }

        return self::reindexCatalog($catalog);
    }

    /**
     * @param list<array{key: string, label: string, sort: int, role: string, board_visible: bool, hidden: bool}> $catalog
     * @return list<string>
     */
    public static function boardColumnsFromCatalog(array $catalog): array
    {
        $visible = [];
        foreach ($catalog as $row) {
            if (!empty($row['hidden']) || empty($row['board_visible'])) {
                continue;
            }
            $key = (string) ($row['key'] ?? '');
            if (in_array($key, self::BOARD_COLUMN_KEYS, true)) {
                $visible[$key] = true;
            }
        }
        $columns = [];
        foreach (self::BOARD_COLUMN_KEYS as $key) {
            if (isset($visible[$key])) {
                $columns[] = $key;
            }
        }

        return $columns;
    }

    /**
     * Speichern aus dem Formular. Unbekannte spätere Schlüssel bleiben erhalten.
     * Fehlt das Satzfeld im Aufruf, bleibt ein vorhandener Kalkulationssatz stehen.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $previous
     * @return array<string, mixed>
     */
    public static function storedFromPost(array $input, array $previous = [], ?array $usedStatusKeys = null): array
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

        $previousCatalog = self::catalogFromStored($previous);
        if (!empty($input['status_catalog_set'])) {
            $used = $usedStatusKeys ?? self::usedStatusKeys();
            $catalog = self::catalogFromPost($input, $previousCatalog, $used);
            $out['status_catalog'] = $catalog;
            $out['board_columns'] = self::boardColumnsFromCatalog($catalog);
        } elseif (!empty($input['board_columns_set'])) {
            $postedColumns = $input['board_columns'] ?? [];
            $out['board_columns'] = self::normalizeBoardColumns(is_array($postedColumns) ? $postedColumns : []);
            if (array_key_exists('status_catalog', $previous)) {
                $out['status_catalog'] = self::normalizeStatusCatalog($previousCatalog, $out['board_columns']);
            }
        } elseif (array_key_exists('board_columns', $previous)) {
            $out['board_columns'] = self::normalizeBoardColumns($previous['board_columns']);
        }

        if (array_key_exists('labor_rate', $input)) {
            $out['labor_rate'] = self::normalizeLaborRate($input['labor_rate']);
        } elseif (array_key_exists('labor_rate', $previous)) {
            $out['labor_rate'] = $previous['labor_rate'];
        }

        $catalogForTemplates = self::catalogFromStored($out);
        if (!empty($input['acceptance_templates_set'])) {
            $out['acceptance_templates'] = self::acceptanceFromPost($input, $catalogForTemplates);
        } elseif (array_key_exists('acceptance_templates', $previous)) {
            $out['acceptance_templates'] = self::normalizeAcceptanceTemplates(
                $previous['acceptance_templates'],
                $catalogForTemplates
            );
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $stored
     * @return list<array{key: string, label: string, sort: int, role: string, board_visible: bool, hidden: bool}>
     */
    public static function catalogFromStored(array $stored): array
    {
        $boardColumns = array_key_exists('board_columns', $stored)
            ? self::normalizeBoardColumns($stored['board_columns'])
            : self::BOARD_COLUMN_KEYS;
        if (array_key_exists('status_catalog', $stored) && is_array($stored['status_catalog']) && $stored['status_catalog'] !== []) {
            return self::normalizeStatusCatalog($stored['status_catalog'], null);
        }

        return self::normalizeStatusCatalog(self::startCatalog(), $boardColumns);
    }

    /**
     * @param array<string, mixed> $input
     * @param list<array{key: string, label: string, sort: int, role: string, board_visible: bool, hidden: bool}> $previous
     * @param list<string> $usedStatusKeys
     * @return list<array{key: string, label: string, sort: int, role: string, board_visible: bool, hidden: bool}>
     */
    public static function catalogFromPost(array $input, array $previous, array $usedStatusKeys): array
    {
        $used = [];
        foreach ($usedStatusKeys as $usedKey) {
            $normalized = self::normalizeStatusKey((string) $usedKey);
            if ($normalized !== '') {
                $used[$normalized] = true;
            }
        }

        $labels = is_array($input['status_label'] ?? null) ? $input['status_label'] : [];
        $sorts = is_array($input['status_sort'] ?? null) ? $input['status_sort'] : [];
        $roles = is_array($input['status_role'] ?? null) ? $input['status_role'] : [];
        $hiddenIn = is_array($input['status_hidden'] ?? null) ? $input['status_hidden'] : [];
        $removeIn = is_array($input['status_remove'] ?? null) ? $input['status_remove'] : [];
        $boardIn = is_array($input['board_columns'] ?? null) ? $input['board_columns'] : [];
        $boardWanted = [];
        foreach ($boardIn as $boardKey) {
            $normalized = self::normalizeStatusKey((string) $boardKey);
            if ($normalized !== '') {
                $boardWanted[$normalized] = true;
            }
        }
        $ownBoard = is_array($input['status_board'] ?? null) ? $input['status_board'] : [];

        $catalog = [];
        $taken = [];
        foreach ($previous as $row) {
            $key = $row['key'];
            $taken[$key] = true;
            $remove = !empty($removeIn[$key]);
            $inUse = isset($used[$key]);
            if ($remove && !self::isStartStatusKey($key) && !$inUse) {
                continue;
            }

            $label = self::normalizeStatusLabel((string) ($labels[$key] ?? $row['label']), $row['label']);
            $role = self::isStartStatusKey($key)
                ? $row['role']
                : self::normalizeOwnRole((string) ($roles[$key] ?? $row['role']));
            $hidden = !empty($hiddenIn[$key]) || ($remove && $inUse);
            if (self::isLockedStatusKey($key)) {
                $hidden = false;
            }
            if (self::isStartStatusKey($key)) {
                $visible = isset($boardWanted[$key]);
            } else {
                $visible = !empty($ownBoard[$key]);
            }
            if ($hidden) {
                $visible = false;
            }
            $sort = (int) ($sorts[$key] ?? $row['sort']);
            $catalog[] = [
                'key' => $key,
                'label' => $label,
                'sort' => $sort > 0 ? $sort : $row['sort'],
                'role' => $role,
                'board_visible' => $visible,
                'hidden' => $hidden,
            ];
        }

        $newLabel = self::normalizeStatusLabel((string) ($input['status_new_label'] ?? ''), '');
        if ($newLabel !== '' && count($catalog) < self::STATUS_CATALOG_MAX) {
            $newKey = self::uniqueStatusKey($newLabel, $taken);
            $newRole = self::normalizeOwnRole((string) ($input['status_new_role'] ?? self::ROLE_OPEN));
            $newSort = (int) ($input['status_new_sort'] ?? 0);
            $catalog[] = [
                'key' => $newKey,
                'label' => $newLabel,
                'sort' => $newSort > 0 ? $newSort : (count($catalog) + 1),
                'role' => $newRole,
                'board_visible' => !empty($input['status_new_board']),
                'hidden' => false,
            ];
        }

        return self::normalizeStatusCatalog($catalog, null);
    }

    /**
     * Schlüssel, die an einem Kopf oder in der Stand-Historie vorkommen.
     *
     * @return list<string>
     */
    public static function usedStatusKeys(): array
    {
        if (!class_exists('Database') || !Database::isConfigured()) {
            return [];
        }

        $keys = [];
        try {
            $pdo = Database::pdo();
        } catch (Throwable) {
            return [];
        }

        try {
            $stmt = $pdo->query('SELECT DISTINCT fulfillment_status FROM dg_order_jobs');
            if ($stmt !== false) {
                foreach ($stmt->fetchAll() as $row) {
                    $key = self::normalizeStatusKey((string) ($row['fulfillment_status'] ?? ''));
                    if ($key !== '') {
                        $keys[$key] = true;
                    }
                }
            }
        } catch (Throwable) {
            // Tabelle fehlt, bis die Migration gelaufen ist.
        }

        try {
            $stmt = $pdo->query("SELECT from_value, to_value FROM dg_order_job_events WHERE kind = 'status'");
            if ($stmt !== false) {
                foreach ($stmt->fetchAll() as $row) {
                    foreach (['from_value', 'to_value'] as $field) {
                        $key = self::normalizeStatusKey((string) ($row[$field] ?? ''));
                        if ($key !== '') {
                            $keys[$key] = true;
                        }
                    }
                }
            }
        } catch (Throwable) {
            // Historie fehlt, bis die Migration gelaufen ist.
        }

        return array_keys($keys);
    }

    /**
     * @return array{enabled: bool, modules: array<string, bool>, board_columns: list<string>, status_catalog: list<array{key: string, label: string, sort: int, role: string, board_visible: bool, hidden: bool}>, labor_rate: string, acceptance_templates: list<array{status_key: string, label: string, sort: int, proof_kind: string, requires_photo: bool, requires_file: bool}>, used_status_keys: list<string>}
     */
    public static function forForm(): array
    {
        $stored = SettingsStore::get(self::STORE_KEY, self::defaults());
        $form = self::normalize(is_array($stored) ? $stored : []);
        $form['used_status_keys'] = self::usedStatusKeys();

        return $form;
    }

    /**
     * @return array{enabled: bool, modules: array<string, bool>, board_columns: list<string>, status_catalog: list<array{key: string, label: string, sort: int, role: string, board_visible: bool, hidden: bool}>, labor_rate: string, acceptance_templates: list<array{status_key: string, label: string, sort: int, proof_kind: string, requires_photo: bool, requires_file: bool}>}
     */
    public static function config(): array
    {
        $stored = SettingsStore::get(self::STORE_KEY, self::defaults());

        return self::normalize(is_array($stored) ? $stored : []);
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
        SettingsStore::set(self::STORE_KEY, self::storedFromPost($input, $previous, self::usedStatusKeys()));
    }

    /**
     * Pflichtvorlagen je Bearbeitungsstand. Fehlender Schlüssel ist eine leere Liste.
     * Unbekannter Stand fällt weg. Ausgeblendeter Stand behält seine Vorlage.
     *
     * @param list<array{key: string, label: string, sort: int, role: string, board_visible: bool, hidden: bool}> $catalog
     * @return list<array{status_key: string, label: string, sort: int, proof_kind: string, requires_photo: bool, requires_file: bool, requires_signature: bool}>
     */
    public static function normalizeAcceptanceTemplates(mixed $raw, array $catalog): array
    {
        $order = [];
        foreach ($catalog as $index => $row) {
            $key = self::normalizeStatusKey((string) ($row['key'] ?? ''));
            if ($key !== '' && !isset($order[$key])) {
                $order[$key] = $index;
            }
        }

        $items = [];
        $incoming = is_array($raw) ? $raw : [];
        foreach ($incoming as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $statusKey = self::normalizeStatusKey((string) ($entry['status_key'] ?? $entry['status'] ?? ''));
            if ($statusKey === '' || !isset($order[$statusKey])) {
                continue;
            }
            $label = self::normalizeAcceptanceLabel((string) ($entry['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $sort = (int) ($entry['sort'] ?? 0);
            $proof = self::normalizeAcceptanceProof($entry);
            $items[] = [
                'status_key' => $statusKey,
                'label' => $label,
                'sort' => $sort > 0 ? $sort : (count($items) + 1),
                'proof_kind' => $proof['proof_kind'],
                'requires_photo' => $proof['requires_photo'],
                'requires_file' => $proof['requires_file'],
                'requires_signature' => $proof['requires_signature'],
            ];
        }

        usort(
            $items,
            static function (array $left, array $right) use ($order): int {
                $statusCmp = ($order[$left['status_key']] ?? 0) <=> ($order[$right['status_key']] ?? 0);
                if ($statusCmp !== 0) {
                    return $statusCmp;
                }
                $sortCmp = $left['sort'] <=> $right['sort'];
                if ($sortCmp !== 0) {
                    return $sortCmp;
                }

                return strcmp($left['label'], $right['label']);
            }
        );

        $counts = [];
        $normalized = [];
        foreach ($items as $item) {
            $statusKey = $item['status_key'];
            $counts[$statusKey] = ($counts[$statusKey] ?? 0) + 1;
            if ($counts[$statusKey] > self::ACCEPTANCE_PER_STATUS_MAX) {
                continue;
            }
            $normalized[] = [
                'status_key' => $statusKey,
                'label' => $item['label'],
                'sort' => $counts[$statusKey],
                'proof_kind' => $item['proof_kind'],
                'requires_photo' => $item['requires_photo'],
                'requires_file' => $item['requires_file'],
                'requires_signature' => $item['requires_signature'],
            ];
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $input
     * @param list<array{key: string, label: string, sort: int, role: string, board_visible: bool, hidden: bool}> $catalog
     * @return list<array{status_key: string, label: string, sort: int, proof_kind: string, requires_photo: bool, requires_file: bool, requires_signature: bool}>
     */
    public static function acceptanceFromPost(array $input, array $catalog): array
    {
        $statuses = is_array($input['acceptance_status'] ?? null) ? $input['acceptance_status'] : [];
        $labels = is_array($input['acceptance_label'] ?? null) ? $input['acceptance_label'] : [];
        $sorts = is_array($input['acceptance_sort'] ?? null) ? $input['acceptance_sort'] : [];
        $kinds = is_array($input['acceptance_proof_kind'] ?? null) ? $input['acceptance_proof_kind'] : [];
        $photos = is_array($input['acceptance_requires_photo'] ?? null) ? $input['acceptance_requires_photo'] : [];
        $signatures = is_array($input['acceptance_requires_signature'] ?? null) ? $input['acceptance_requires_signature'] : [];
        $removeIn = is_array($input['acceptance_remove'] ?? null) ? $input['acceptance_remove'] : [];

        $rows = [];
        foreach ($labels as $index => $label) {
            if (!empty($removeIn[$index])) {
                continue;
            }
            $rows[] = [
                'status_key' => (string) ($statuses[$index] ?? ''),
                'label' => (string) $label,
                'sort' => (int) ($sorts[$index] ?? 0),
                'proof_kind' => (string) ($kinds[$index] ?? 'confirm'),
                'requires_photo' => !empty($photos[$index]),
                'requires_signature' => !empty($signatures[$index]),
            ];
        }

        $newLabel = self::normalizeAcceptanceLabel((string) ($input['acceptance_new_label'] ?? ''));
        if ($newLabel !== '') {
            $rows[] = [
                'status_key' => (string) ($input['acceptance_new_status'] ?? ''),
                'label' => $newLabel,
                'sort' => (int) ($input['acceptance_new_sort'] ?? 0),
                'proof_kind' => (string) ($input['acceptance_new_proof_kind'] ?? 'confirm'),
                'requires_photo' => !empty($input['acceptance_new_requires_photo']),
                'requires_signature' => !empty($input['acceptance_new_requires_signature']),
            ];
        }

        return self::normalizeAcceptanceTemplates($rows, $catalog);
    }

    /**
     * @param array<string, mixed> $entry
     * @return array{proof_kind: string, requires_photo: bool, requires_file: bool, requires_signature: bool}
     */
    public static function normalizeAcceptanceProof(array $entry): array
    {
        $kind = strtolower(trim((string) ($entry['proof_kind'] ?? 'confirm')));
        if (!in_array($kind, ['confirm', 'photo', 'file'], true)) {
            $kind = 'confirm';
        }
        $requiresPhoto = !empty($entry['requires_photo']);
        $requiresSignature = !empty($entry['requires_signature']);
        if ($kind === 'photo') {
            $requiresPhoto = true;
        }
        if ($kind === 'file') {
            return [
                'proof_kind' => 'file',
                'requires_photo' => $requiresPhoto,
                'requires_file' => true,
                'requires_signature' => $requiresSignature,
            ];
        }

        return [
            'proof_kind' => $kind,
            'requires_photo' => $requiresPhoto,
            'requires_file' => false,
            'requires_signature' => $requiresSignature,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function acceptanceProofKindLabels(): array
    {
        return [
            'confirm' => 'Bestätigung',
            'photo' => 'Foto hochladen',
            'file' => 'Datei',
        ];
    }

    private static function normalizeAcceptanceLabel(string $label): string
    {
        $label = trim(preg_replace('/\s+/u', ' ', $label) ?? '');
        if ($label === '') {
            return '';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($label, 0, self::ACCEPTANCE_LABEL_MAX);
        }

        return substr($label, 0, self::ACCEPTANCE_LABEL_MAX);
    }

    /**
     * @param list<array{key: string, label: string, sort: int, role: string, board_visible: bool, hidden: bool}> $catalog
     * @return list<array{key: string, label: string, sort: int, role: string, board_visible: bool, hidden: bool}>
     */
    private static function reindexCatalog(array $catalog): array
    {
        usort(
            $catalog,
            static function (array $left, array $right): int {
                $cmp = $left['sort'] <=> $right['sort'];
                if ($cmp !== 0) {
                    return $cmp;
                }

                return strcmp($left['key'], $right['key']);
            }
        );
        $sort = 1;
        foreach ($catalog as $index => $row) {
            $catalog[$index]['sort'] = $sort;
            $sort++;
        }

        return array_values($catalog);
    }

    private static function normalizeStatusKey(string $key): string
    {
        $key = strtolower(trim($key));
        if ($key === '' || !preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key)) {
            return '';
        }

        return $key;
    }

    private static function normalizeStatusLabel(string $label, string $fallback): string
    {
        $label = trim(preg_replace('/\s+/u', ' ', $label) ?? '');
        if ($label === '') {
            return $fallback;
        }
        if (function_exists('mb_substr')) {
            return mb_substr($label, 0, self::STATUS_LABEL_MAX);
        }

        return substr($label, 0, self::STATUS_LABEL_MAX);
    }

    private static function normalizeOwnRole(string $role): string
    {
        $role = strtolower(trim($role));

        return $role === self::ROLE_CLOSABLE ? self::ROLE_CLOSABLE : self::ROLE_OPEN;
    }

    /**
     * @param array<string, true> $taken
     */
    private static function uniqueStatusKey(string $label, array $taken): string
    {
        $base = self::slugFromLabel($label);
        $key = $base;
        $n = 2;
        while (isset($taken[$key]) || self::isStartStatusKey($key)) {
            $suffix = '_' . $n;
            $key = substr($base, 0, 40 - strlen($suffix)) . $suffix;
            $n++;
        }

        return $key;
    }

    private static function slugFromLabel(string $label): string
    {
        $map = [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
            'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue',
        ];
        $slug = strtr($label, $map);
        $slug = strtolower($slug);
        $slug = preg_replace('/[^a-z0-9]+/', '_', $slug) ?? '';
        $slug = trim($slug, '_');
        if ($slug === '' || !preg_match('/^[a-z]/', $slug)) {
            $slug = 'stand' . ($slug !== '' ? '_' . $slug : '');
        }

        return substr($slug, 0, 40);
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
