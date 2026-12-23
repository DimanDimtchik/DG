<?php
declare(strict_types=1);

/**
 * Liest die sichtbaren Felder der CRM-Masken und baut daraus Hilfe-Einträge.
 * Ein Feld ist eine Eingabe, eine Auswahl oder ein Textfeld mit Namen.
 * Versteckte Felder und Schaltflächen gehören nicht dazu.
 */
final class HelpFieldScanner
{
    /** @var list<string> */
    private const SKIP_TYPES = ['hidden', 'submit', 'button', 'image', 'reset'];

    /** @var list<string> */
    private const GENERIC_NAMES = ['id', 'q', 'page', 'tab', 'action', 'year', 'search', 'paged', 'sort', 'dir'];

    /**
     * @return list<array<string, mixed>>
     */
    public static function scan(): array
    {
        $places = self::places();
        $fields = [];
        $seen = [];
        foreach (self::viewFiles() as $file) {
            $source = (string) file_get_contents($file);
            $place = self::placeForFile($file, $places);
            foreach (self::fieldsInSource($source, $file, $place) as $field) {
                $key = (string) $field['id'];
                if (isset($seen[$key])) {
                    $previous = $seen[$key];
                    if (($previous['file'] ?? '') === $file && ($previous['name'] ?? '') === $field['name']) {
                        continue;
                    }
                    $field['id'] = self::uniqueId($key, $file, $seen);
                    $key = (string) $field['id'];
                }
                $seen[$key] = $field;
                $fields[] = $field;
            }
        }

        usort($fields, static function (array $left, array $right): int {
            return strcasecmp((string) $left['id'], (string) $right['id']);
        });

        return $fields;
    }

    /**
     * @param list<array<string, mixed>> $fields
     */
    public static function writeCatalog(array $fields, string $root): void
    {
        foreach (['de', 'en'] as $locale) {
            $dir = rtrim($root, '/') . '/' . $locale . '/help';
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new RuntimeException('Hilfeordner fehlt: ' . $dir);
            }
            foreach (glob($dir . '/*.json') ?: [] as $old) {
                unlink($old);
            }
        }

        $readers = self::readerIndex();
        foreach ($fields as $field) {
            foreach (['de', 'en'] as $locale) {
                $entry = self::entry($field, $locale, $readers);
                $path = rtrim($root, '/') . '/' . $locale . '/help/' . $entry['id'] . '.json';
                $json = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                if (!is_string($json) || file_put_contents($path, $json . "\n") === false) {
                    throw new RuntimeException('Eintrag nicht geschrieben: ' . $path);
                }
            }
        }
    }

    /**
     * @return list<string>
     */
    private static function viewFiles(): array
    {
        $files = [];
        foreach ([
            'views/login.php',
            'views/register.php',
            'views/forgot-password.php',
            'views/reset-password.php',
            'views/activate-account.php',
            'views/mailbox-password-set.php',
            'views/website-kiosk.php',
            'views/website-kiosk-hr.php',
            'views/website-kiosk-pin-set.php',
        ] as $rel) {
            $path = DG_ROOT . '/' . $rel;
            if (is_file($path)) {
                $files[] = $path;
            }
        }
        foreach (['views/modules', 'views/settings', 'views/partials'] as $rel) {
            $dir = DG_ROOT . '/' . $rel;
            if (!is_dir($dir)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $item) {
                if (!$item instanceof SplFileInfo || !$item->isFile()) {
                    continue;
                }
                $path = $item->getPathname();
                if (!str_ends_with($path, '.php')) {
                    continue;
                }
                $base = basename($path);
                if ($base === 'hilfe.php' || $base === 'hilfe-detail.php') {
                    continue;
                }
                $files[] = $path;
            }
        }
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * @return array<string, array{page: string, label: string, href: string, bereich: string}>
     */
    private static function places(): array
    {
        $map = [];
        $index = (string) file_get_contents(DG_ROOT . '/index.php');
        if (preg_match_all("/contentTemplate = 'modules\\/([a-z0-9][a-z0-9_-]*)'/", $index, $tplMatches, PREG_OFFSET_CAPTURE)) {
            foreach ($tplMatches[1] as $i => $tplHit) {
                $template = $tplHit[0];
                $at = (int) $tplMatches[0][$i][1];
                $before = substr($index, 0, $at);
                if (!preg_match_all("/(?:elseif|if)\\s*\\([\\s\\S]{0,220}?\\\$page === '([a-z0-9][a-z0-9_-]*)'/", $before, $pageHits)) {
                    continue;
                }
                $page = (string) $pageHits[1][count($pageHits[1]) - 1];
                if (str_contains($index, "\$page === '" . $template . "'")) {
                    $page = $template;
                }
                if ($page === '') {
                    continue;
                }
                $file = DG_ROOT . '/views/modules/' . $template . '.php';
                $map[$file] = [
                    'page' => $page,
                    'label' => self::pageLabel($page),
                    'href' => '/app?page=' . $page,
                    'bereich' => self::pageLabel($page),
                ];
            }
        }

        if (class_exists('SettingsRegistry')) {
            foreach (SettingsRegistry::allTabs() as $tabId => $tab) {
                if (!is_array($tab)) {
                    continue;
                }
                $template = trim((string) ($tab['template'] ?? ''));
                if ($template === '') {
                    continue;
                }
                $file = DG_ROOT . '/views/settings/tab-' . $template . '.php';
                $label = trim((string) ($tab['label'] ?? $tabId));
                $map[$file] = [
                    'page' => 'einstellungen',
                    'label' => 'Einstellungen, ' . $label,
                    'href' => '/app?page=einstellungen&tab=' . rawurlencode((string) $tabId),
                    'bereich' => $label,
                ];
            }
        }

        $articleFile = DG_ROOT . '/views/settings/tab-calendar-articles.php';
        $map[$articleFile] = [
            'page' => 'artikel-leistungen',
            'label' => self::pageLabel('artikel-leistungen'),
            'href' => '/app?page=artikel-leistungen',
            'bereich' => self::pageLabel('artikel-leistungen'),
        ];

        foreach (glob(DG_ROOT . '/views/settings/tab-*.php') ?: [] as $file) {
            if (isset($map[$file])) {
                continue;
            }
            $template = substr(basename($file, '.php'), 4);
            $map[$file] = [
                'page' => 'einstellungen',
                'label' => 'Einstellungen, ' . $template,
                'href' => '/app?page=einstellungen',
                'bereich' => 'Einstellungen',
            ];
        }

        return $map;
    }

    /**
     * @param array<string, array{page: string, label: string, href: string, bereich: string}> $places
     * @return array{page: string, label: string, href: string, bereich: string}
     */
    private static function placeForFile(string $file, array $places): array
    {
        if (isset($places[$file])) {
            return $places[$file];
        }

        $base = basename($file, '.php');
        $standalone = [
            'login' => ['/login', 'Anmeldung'],
            'register' => ['/register', 'Registrierung'],
            'forgot-password' => ['/forgot-password', 'Passwort vergessen'],
            'reset-password' => ['/reset-password', 'Passwort zurücksetzen'],
            'activate-account' => ['/activate-account', 'Konto aktivieren'],
            'mailbox-password-set' => ['/mailbox-password-set', 'Postfach-Passwort'],
            'website-kiosk' => ['/stempeluhr', 'Stempeluhr'],
            'website-kiosk-hr' => ['/stempeluhr', 'Stempeluhr'],
            'website-kiosk-pin-set' => ['/stempeluhr/pin-setzen', 'Stempeluhr'],
        ];
        if (isset($standalone[$base]) && str_starts_with($file, DG_ROOT . '/views/') && !str_contains(substr($file, strlen(DG_ROOT . '/views/')), '/')) {
            return [
                'page' => $base,
                'label' => $standalone[$base][1],
                'href' => $standalone[$base][0],
                'bereich' => $standalone[$base][1],
            ];
        }
        if (str_starts_with($file, DG_ROOT . '/views/partials/') || str_starts_with($file, DG_ROOT . '/views/settings/partials/')) {
            $host = self::partialHost($base, $places);
            if ($host !== null) {
                return $host;
            }
        }
        if ($base === 'kichel-widget') {
            return [
                'page' => 'kichel',
                'label' => 'Kichel',
                'href' => '/app',
                'bereich' => 'Kichel',
            ];
        }

        $page = $base;
        if (str_ends_with($page, '-form')) {
            $page = substr($page, 0, -5);
        }

        return [
            'page' => $page,
            'label' => self::pageLabel($page),
            'href' => '/app?page=' . rawurlencode($page),
            'bereich' => self::pageLabel($page),
        ];
    }

    /**
     * @param array<string, array{page: string, label: string, href: string, bereich: string}> $places
     * @return array{page: string, label: string, href: string, bereich: string}|null
     */
    private static function partialHost(string $partial, array $places): ?array
    {
        $seen = [];
        $queue = [$partial];
        while ($queue !== []) {
            $current = array_shift($queue);
            if (!is_string($current) || isset($seen[$current])) {
                continue;
            }
            $seen[$current] = true;
            $needle = 'partials/' . $current;
            foreach (self::viewFiles() as $file) {
                $source = (string) file_get_contents($file);
                if (!str_contains($source, $needle)) {
                    continue;
                }
                if (isset($places[$file])) {
                    return $places[$file];
                }
                if (str_starts_with($file, DG_ROOT . '/views/partials/')) {
                    $queue[] = basename($file, '.php');
                }
            }
        }

        return null;
    }

    private static function pageLabel(string $page): string
    {
        static $labels = null;
        if ($labels === null) {
            $labels = [];
            $registry = (string) file_get_contents(DG_ROOT . '/src/Menu/MenuRegistry.php');
            if (preg_match_all("/'slug'\\s*=>\\s*'([^']+)'[\\s\\S]{0,160}?'label'\\s*=>\\s*'([^']+)'/", $registry, $hits, PREG_SET_ORDER)) {
                foreach ($hits as $hit) {
                    $labels[$hit[1]] = $hit[2];
                }
            }
        }
        $german = $labels[$page] ?? '';
        if ($german === '') {
            $german = trim(str_replace('-', ' ', $page));
            $german = $german !== '' ? mb_strtoupper(mb_substr($german, 0, 1)) . mb_substr($german, 1) : $page;
        }
        if (class_exists('UiLocale')) {
            return UiLocale::menuLabel($page, $german);
        }

        return $german;
    }

    /**
     * @param array{page: string, label: string, href: string, bereich: string} $place
     * @return list<array<string, mixed>>
     */
    private static function fieldsInSource(string $source, string $file, array $place): array
    {
        $fields = [];
        $offset = 0;
        $length = strlen($source);
        while ($offset < $length && preg_match('/<(input|select|textarea)\b/i', $source, $open, PREG_OFFSET_CAPTURE, $offset)) {
            $start = (int) $open[0][1];
            $tag = strtolower($open[1][0]);
            $end = self::tagEnd($source, $start);
            if ($end === null) {
                break;
            }
            $raw = substr($source, $start, $end - $start);
            $offset = $end;
            if (self::insideTemplate($source, $start)) {
                continue;
            }
            $attrs = self::attributes($raw);
            $type = strtolower((string) ($attrs['type'] ?? ($tag === 'input' ? 'text' : $tag)));
            if ($tag === 'input' && in_array($type, self::SKIP_TYPES, true) && !str_contains($raw, 'data-menu-icon-input')) {
                continue;
            }
            if (self::hasHiddenAttribute($raw)) {
                continue;
            }
            $name = trim((string) ($attrs['name'] ?? ''));
            if ($name === '' && $tag === 'input' && in_array($type, self::SKIP_TYPES, true)) {
                continue;
            }
            if ($name === '') {
                $name = trim((string) ($attrs['id'] ?? ''));
            }
            if ($name === '') {
                $class = trim((string) ($attrs['class'] ?? ''));
                $name = $class !== '' ? explode(' ', $class)[0] : self::visibleFallbackName($attrs, $source, $start, $type);
            }
            foreach (self::expandName($name, $source, $file) as $expanded) {
                $labelInfo = self::labelBefore($source, $start, $expanded['name']);
                $aria = self::plainAttr($attrs, 'aria-label');
                if ($aria !== '' && self::usableLabel($aria)) {
                    $labelInfo = ['de' => $aria, 'key' => ''];
                }
                $fieldAttrs = $attrs;
                if (str_starts_with($expanded['name'], 'property_values[') || $expanded['name'] === 'pf[]') {
                    unset($fieldAttrs['required']);
                }
                $fieldType = trim((string) ($expanded['type'] ?? ''));
                $fieldTag = $tag;
                if ($fieldType === 'select') {
                    $fieldTag = 'select';
                } elseif ($fieldType === 'textarea') {
                    $fieldTag = 'textarea';
                } elseif ($fieldType !== '') {
                    $fieldTag = 'input';
                }
                $fields[] = [
                    'id' => self::entryId($place['page'], $place['href'], $expanded['name']),
                    'name' => $expanded['name'],
                    'tag' => $fieldTag,
                    'type' => $fieldType !== '' ? $fieldType : $type,
                    'attrs' => $fieldAttrs,
                    'label_de' => $expanded['label'] !== '' ? $expanded['label'] : $labelInfo['de'],
                    'label_key' => $expanded['label'] !== '' ? '' : $labelInfo['key'],
                    'place' => $place,
                    'file' => $file,
                ];
            }
        }

        return $fields;
    }

    private static function tagEnd(string $source, int $start): ?int
    {
        $length = strlen($source);
        $quote = '';
        for ($i = $start; $i < $length; $i++) {
            if ($source[$i] === '<' && ($source[$i + 1] ?? '') === '?') {
                $close = strpos($source, '?>', $i + 2);
                if ($close === false) {
                    return null;
                }
                $i = $close + 1;
                continue;
            }
            $ch = $source[$i];
            if ($quote !== '') {
                if ($ch === $quote) {
                    $quote = '';
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                continue;
            }
            if ($ch === '>') {
                return $i + 1;
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private static function attributes(string $raw): array
    {
        $attrs = [];
        if (!preg_match_all('/\b([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/', $raw, $matches, PREG_SET_ORDER)) {
            if (preg_match('/\brequired\b/i', $raw)) {
                $attrs['required'] = 'required';
            }

            return $attrs;
        }
        foreach ($matches as $match) {
            $value = (string) (($match[3] ?? '') !== '' ? $match[3] : ((($match[4] ?? '') !== '') ? $match[4] : ($match[5] ?? '')));
            $attrs[strtolower($match[1])] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        if (preg_match('/\brequired\b/i', $raw)) {
            $attrs['required'] = 'required';
        }

        return $attrs;
    }

    /**
     * @return list<array{name: string, label: string, type?: string}>
     */
    private static function expandName(string $name, string $source, string $file): array
    {
        if (!str_contains($name, '<?')) {
            return [['name' => self::normalizeName($name), 'label' => '']];
        }

        $resolved = self::resolveDynamicName($name, $source, $file);
        if ($resolved !== []) {
            return $resolved;
        }

        $plain = preg_replace('/\[\s*<\?(?:php|=)?[\s\S]*?\?>\s*\]/', '[]', $name) ?? $name;
        $plain = preg_replace('/<\?(?:php|=)?[\s\S]*?\?>/', '', $plain) ?? $plain;
        $plain = self::normalizeName($plain);
        $plain = preg_replace("/\\[' \\+ [A-Za-z_][A-Za-z0-9_]* \\+ '\\]/", '[]', $plain) ?? $plain;
        if ($plain === '' || $plain === '[]' || preg_match('/^\[[a-z0-9_]+\]$/i', $plain) === 1) {
            return [];
        }

        return [['name' => $plain, 'label' => '']];
    }

    /**
     * @return list<array{name: string, label: string, type?: string}>
     */
    private static function resolveDynamicName(string $name, string $source, string $file): array
    {
        $base = basename($file);
        if (str_contains($name, '$fieldKey') && str_contains($source, 'socialFormKeys') && class_exists('ContactRepository')) {
            return self::labeledRows(ContactRepository::socialFormKeys());
        }
        if ($base === 'employee-data-field-inputs.php' && str_contains($name, '$name') && class_exists('EmployeeData')) {
            $rows = [];
            foreach (EmployeeData::fields() as $key => $meta) {
                $rows[] = [
                    'name' => 'employee[' . $key . ']',
                    'label' => (string) ($meta['label'] ?? $key),
                    'type' => $key === 'payroll_payout_bank_index' ? 'select' : (string) ($meta['type'] ?? 'text'),
                ];
            }

            return $rows;
        }
        if ($base === 'tab-crm-appearance.php' && str_contains($name, '$key') && class_exists('CrmThemeSettings')) {
            return self::definitionRows(CrmThemeSettings::fieldDefinitions(), 'color');
        }
        if ($base === 'tab-calendar-appearance.php' && str_contains($name, '$key') && class_exists('CalendarAppearanceSettings')) {
            return self::definitionRows(CalendarAppearanceSettings::fieldDefinitions(), 'color');
        }
        if (str_contains($name, 'footer_social_') && class_exists('EmailLayoutSettings')) {
            $rows = [];
            foreach (EmailLayoutSettings::socialNetworkLabels() as $key => $label) {
                $rows[] = ['name' => 'footer_social_' . $key, 'label' => (string) $label];
            }

            return $rows;
        }
        if ($base === 'tab-calendar-articles.php' && str_contains($name, '$filterName')) {
            return [['name' => 'pf[]', 'label' => 'Merkmalsfilter']];
        }
        if ($base === 'tab-calendar-articles.php' && str_contains($name, '$fieldName')) {
            $suffix = str_ends_with(trim($name), '[]') || str_contains($name, '$fieldName) ?>[]') ? '[]' : '';

            return [[
                'name' => 'property_values[]' . $suffix,
                'label' => $suffix === '[]' ? 'Merkmalswert, Mehrfachauswahl' : 'Merkmalswert',
                'type' => 'text',
            ]];
        }
        if (str_contains($name, '$prefix') && preg_match('/\[([a-z0-9_]+)\]\s*$/i', $name, $hit)) {
            return [['name' => 'notification_templates[][' . $hit[1] . ']', 'label' => '']];
        }
        if (str_contains($name, '$namePrefix') && preg_match('/\[([a-z0-9_]+)\]\s*$/i', $name, $hit)) {
            return [['name' => 'items[][children][][icon_style][' . $hit[1] . ']', 'label' => '']];
        }
        if ($base === 'website-menu-icon-field.php' && str_contains($name, '$name')) {
            return [
                ['name' => 'items[][icon]', 'label' => 'Icon'],
                ['name' => 'items[][children][][icon]', 'label' => 'Icon im Untermenü'],
            ];
        }
        if (preg_match('/([A-Za-z_][A-Za-z0-9_]*)::([A-Z][A-Z0-9_]*)/', $name, $hit) && class_exists($hit[1])) {
            $constant = $hit[1] . '::' . $hit[2];
            if (defined($constant) && is_string(constant($constant)) && constant($constant) !== '') {
                return [['name' => (string) constant($constant), 'label' => '']];
            }
        }
        if (preg_match('/^<\?=\s*(?:View::escape\()?\$([A-Za-z_][A-Za-z0-9_]*)\)?\s*\?>$/', trim($name), $hit)) {
            $literals = self::literalsForVariable($source, $hit[1]);
            if ($literals !== []) {
                $rows = [];
                foreach ($literals as $literal) {
                    $rows[] = ['name' => $literal, 'label' => ''];
                }

                return $rows;
            }
        }

        return [];
    }

    /**
     * @param array<string, string> $labels
     * @return list<array{name: string, label: string}>
     */
    private static function labeledRows(array $labels): array
    {
        $rows = [];
        foreach ($labels as $key => $label) {
            $rows[] = ['name' => (string) $key, 'label' => (string) $label];
        }

        return $rows;
    }

    /**
     * @param array<string, array<string, mixed>> $definitions
     * @return list<array{name: string, label: string, type: string}>
     */
    private static function definitionRows(array $definitions, string $type): array
    {
        $rows = [];
        foreach ($definitions as $key => $meta) {
            $rows[] = [
                'name' => (string) $key,
                'label' => (string) ($meta['label'] ?? $key),
                'type' => $type,
            ];
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private static function literalsForVariable(string $source, string $variable): array
    {
        $found = [];
        $pattern = '/\$' . preg_quote($variable, '/') . '\s*=\s*([^;]+);/';
        if (!preg_match_all($pattern, $source, $hits)) {
            return [];
        }
        foreach ($hits[1] as $expression) {
            if (preg_match_all("/'([a-zA-Z0-9_]+)'/", (string) $expression, $literals)) {
                foreach ($literals[1] as $literal) {
                    $found[$literal] = true;
                }
            }
        }

        return array_keys($found);
    }

    /**
     * @param array<string, string> $attrs
     */
    private static function visibleFallbackName(array $attrs, string $source, int $start, string $type): string
    {
        foreach (['aria-label', 'placeholder', 'title'] as $key) {
            $value = self::plainAttr($attrs, $key);
            if ($value !== '') {
                return $value;
            }
        }
        $label = self::labelBefore($source, $start, '');
        if ($label['de'] !== '' && $label['de'] !== $type && !str_contains($label['de'], '<?')) {
            return $label['de'];
        }

        return $type;
    }

    /**
     * @param array<string, string> $attrs
     */
    private static function plainAttr(array $attrs, string $key): string
    {
        $raw = trim((string) ($attrs[$key] ?? ''));
        if (preg_match("/UiLocale::text\\(\\s*'[^']+'\\s*,\\s*'((?:\\\\'|[^'])*)'/", $raw, $hit)) {
            return stripcslashes($hit[1]);
        }
        if (preg_match("/[A-Za-z]+UiText::(?:e|shown)\\(\\s*'((?:\\\\'|[^'])*)'/", $raw, $hit)) {
            return stripcslashes($hit[1]);
        }
        $value = preg_replace('/<\?(?:php|=)?[\s\S]*?\?>/', '', $raw) ?? $raw;
        $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($value === '' || str_contains($value, '$')) {
            return '';
        }

        return $value;
    }

    private static function insideTemplate(string $source, int $start): bool
    {
        $before = substr($source, 0, $start);
        $open = strripos($before, '<template');
        $close = strripos($before, '</template>');

        return $open !== false && ($close === false || $open > $close);
    }

    private static function hasHiddenAttribute(string $raw): bool
    {
        $plain = preg_replace('/<\?(?:php|=)?[\s\S]*?\?>/', '', $raw) ?? $raw;
        $plain = preg_replace('/"[^"]*"|\'[^\']*\'/', '', $plain) ?? $plain;

        return preg_match('/\shidden(?:\s|=|\/|>|$)/i', $plain) === 1;
    }

    /**
     * @param array<string, array<string, mixed>> $seen
     */
    private static function uniqueId(string $base, string $file, array $seen): string
    {
        $suffix = strtolower(basename($file, '.php'));
        $suffix = preg_replace('/[^a-z0-9]+/', '-', $suffix) ?? $suffix;
        $candidate = trim($base . '-' . $suffix, '-');
        $n = 2;
        while (isset($seen[$candidate])) {
            $candidate = trim($base . '-' . $suffix . '-' . $n, '-');
            $n++;
        }

        return $candidate;
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);
        $name = preg_replace('/\[\d+\]/', '[]', $name) ?? $name;
        $name = preg_replace("/\\[' \\+ [A-Za-z_][A-Za-z0-9_]* \\+ '\\]/", '[]', $name) ?? $name;
        $name = preg_replace('/\[\]+/', '[]', $name) ?? $name;

        return trim($name);
    }

    /**
     * @return array{de: string, key: string}
     */
    private static function labelBefore(string $source, int $start, string $name): array
    {
        $from = max(0, $start - 900);
        $before = substr($source, $from, $start - $from);
        $bestAt = -1;
        $key = '';
        $label = '';
        if (preg_match_all("/UiLocale::text\\(\\s*'([^']+)'\\s*,\\s*'((?:\\\\'|[^'])*)'/", $before, $hits, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            $last = $hits[count($hits) - 1];
            $bestAt = (int) $last[0][1];
            $key = $last[1][0];
            $label = stripcslashes($last[2][0]);
        }
        if (preg_match_all("/[A-Za-z]+UiText::(?:e|shown)\\(\\s*'((?:\\\\'|[^'])*)'/", $before, $hits, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            for ($i = count($hits) - 1; $i >= 0; $i--) {
                $last = $hits[$i];
                $at = (int) $last[0][1];
                $around = substr($before, max(0, $at - 40), 80);
                if (str_contains($around, 'field-hint') || str_contains($around, '<small')) {
                    continue;
                }
                if ($at > $bestAt) {
                    $bestAt = $at;
                    $key = '';
                    $label = stripcslashes($last[1][0]);
                }
                break;
            }
        }
        if (preg_match_all('/<(?:span|label|th|legend)[^>]*>([^<]{1,120})<\\/(?:span|label|th|legend)>/', $before, $hits, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            $last = $hits[count($hits) - 1];
            $plain = trim(html_entity_decode($last[1][0], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($plain !== '' && !str_contains($plain, '<?') && (int) $last[0][1] > $bestAt) {
                $key = '';
                $label = $plain;
            }
        }
        $tagEnd = self::tagEnd($source, $start) ?? $start;
        $after = substr($source, $tagEnd, 280);
        $checkbox = (bool) preg_match('/\btype\s*=\s*["\']checkbox["\']/', substr($source, $start, max(0, $tagEnd - $start)));
        if ($checkbox || $label === '' || str_contains($label, '<?') || str_contains($label, "\n") || strlen($label) > 80) {
            if (preg_match("/UiLocale::text\\(\\s*'([^']+)'\\s*,\\s*'((?:\\\\'|[^'])*)'/", $after, $hit)) {
                $key = $hit[1];
                $label = stripcslashes($hit[2]);
            } elseif (preg_match("/[A-Za-z]+UiText::(?:e|shown)\\(\\s*'((?:\\\\'|[^'])*)'/", $after, $hit)) {
                $label = stripcslashes($hit[1]);
                $key = '';
            } elseif (preg_match('/<span[^>]*>([^<]{1,80})<\\/span>/', $after, $hit)) {
                $label = trim(html_entity_decode($hit[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $key = '';
            }
        }
        if ($label === '' || str_contains($label, '<?') || str_contains($label, "\n") || strlen($label) > 80 || str_contains($label, '[') || !self::usableLabel($label)) {
            $label = self::readableName($name);
        }
        if (str_contains($label, '[') && preg_match_all('/\[([a-zA-Z0-9_]+)\]/', $name, $parts) && $parts[1] !== []) {
            $label = str_replace('_', ' ', (string) $parts[1][count($parts[1]) - 1]);
        } elseif (str_contains($label, '[')) {
            $label = str_replace(['[', ']'], '', $label);
        }

        if (!self::usableLabel($label)) {
            $label = self::readableName($name);
            $key = '';
        }

        return ['de' => $label, 'key' => $key];
    }

    private static function usableLabel(string $label): bool
    {
        $label = trim($label);
        if ($label === '' || preg_match('/\p{L}/u', $label) !== 1) {
            return false;
        }
        if (preg_match('/^\([^)]+\)$/u', $label) === 1) {
            return false;
        }

        return true;
    }

    private static function readableName(string $name): string
    {
        $known = [
            'dg-media-svg-color' => 'Farbe',
            'dg-media-svg-color-text' => 'Farbwert',
        ];
        if (isset($known[$name])) {
            return $known[$name];
        }
        $leaf = $name;
        if (preg_match_all('/\[([a-zA-Z0-9_]+)\]/', $name, $parts) && $parts[1] !== []) {
            $leaf = (string) $parts[1][count($parts[1]) - 1];
        }
        $leaf = trim(str_replace(['-', '_'], ' ', $leaf));

        return $leaf !== '' ? $leaf : $name;
    }

    private static function entryId(string $page, string $href, string $name): string
    {
        $tab = '';
        $query = parse_url($href, PHP_URL_QUERY);
        if (is_string($query)) {
            $params = [];
            parse_str($query, $params);
            $tab = trim((string) ($params['tab'] ?? ''));
        }
        $raw = $page . ($tab !== '' ? '-' . $tab : '') . '-' . $name;
        $id = strtolower($raw);
        $id = str_replace(['[', ']'], ['-', ''], $id);
        $id = preg_replace('/[^a-z0-9]+/', '-', $id) ?? $id;
        $id = trim($id, '-');
        if ($id === '') {
            $id = 'feld';
        }

        return $id;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function readerIndex(): array
    {
        $index = [];
        $roots = [DG_ROOT . '/src', DG_ROOT . '/views'];
        foreach ($roots as $root) {
            if (!is_dir($root)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $item) {
                if (!$item instanceof SplFileInfo || !$item->isFile() || !str_ends_with($item->getPathname(), '.php')) {
                    continue;
                }
                $path = $item->getPathname();
                if (str_contains($path, '/views/modules/hilfe')) {
                    continue;
                }
                $source = (string) file_get_contents($path);
                if (!preg_match_all('/[\'"]([a-zA-Z_][a-zA-Z0-9_]{3,})[\'"]/', $source, $matches)) {
                    continue;
                }
                $place = self::readerLabel($path);
                foreach (array_unique($matches[1]) as $token) {
                    $index[$token][] = $place;
                }
            }
        }
        foreach ($index as $token => $places) {
            $index[$token] = array_values(array_unique($places));
        }

        return $index;
    }

    private static function readerLabel(string $path): string
    {
        $rel = str_replace(DG_ROOT . '/', '', $path);
        if (str_starts_with($rel, 'views/settings/tab-')) {
            return 'Einstellungen';
        }
        if (str_starts_with($rel, 'views/modules/')) {
            return self::pageLabel(basename($rel, '.php'));
        }
        if (str_starts_with($rel, 'src/Accounting/')) {
            return 'Buchhaltung';
        }
        if (str_starts_with($rel, 'src/Contact/')) {
            return 'Kontakte';
        }
        if (str_starts_with($rel, 'src/Documents/')) {
            return 'Dokumente';
        }
        if (str_starts_with($rel, 'src/Legal/')) {
            return 'Rechtstexte';
        }
        if (str_starts_with($rel, 'src/CashRegister/')) {
            return 'Kasse';
        }
        if (str_starts_with($rel, 'src/Settings/')) {
            return 'Einstellungen';
        }

        return 'Programm';
    }

    /**
     * @param array<string, mixed> $field
     * @param array<string, list<string>> $readers
     * @return array<string, mixed>
     */
    private static function entry(array $field, string $locale, array $readers): array
    {
        $place = $field['place'];
        $label = self::label($field, $locale);
        $bereich = self::bereich((string) $place['bereich'], $locale);
        $care = self::careText((string) $place['label'], $locale);
        $leaf = self::leafName((string) $field['name']);
        $deps = [$care];
        if ($leaf !== '' && !in_array($leaf, self::GENERIC_NAMES, true) && isset($readers[$leaf])) {
            foreach ($readers[$leaf] as $reader) {
                if ($reader !== '' && !in_array($reader, $deps, true)) {
                    $deps[] = $reader;
                }
                if (count($deps) >= 6) {
                    break;
                }
            }
        }

        return [
            'id' => (string) $field['id'],
            'label' => $label,
            'bereich' => $bereich,
            'feld' => self::fieldKind((string) $field['tag'], $locale),
            'typ' => self::typeLabel((string) $field['type'], (string) $field['tag'], $locale),
            'muster' => self::patternText($field, $locale),
            'validierung' => self::validationText($field, $locale),
            'zweck' => self::purposeText($label, $bereich, $care, $locale),
            'abhaengigkeiten' => $deps,
            'pflegeort_text' => $care,
            'pflegeort_href' => (string) $place['href'],
            'videos' => [],
        ];
    }

    /**
     * @param array<string, mixed> $field
     */
    private static function label(array $field, string $locale): string
    {
        $german = trim((string) ($field['label_de'] ?? ''));
        $key = trim((string) ($field['label_key'] ?? ''));
        if ($locale === 'en' && $key !== '' && class_exists('UiLocale')) {
            $previous = UiLocale::current();
            UiLocale::use('en');
            $translated = UiLocale::text($key, $german);
            UiLocale::use($previous);
            if (trim($translated) !== '') {
                return trim($translated);
            }
        }
        if ($locale === 'en' && $german !== '') {
            foreach (['SettingsUiText', 'AccountingUiText', 'HrUiText', 'WarehouseUiText', 'WebsiteUiText'] as $class) {
                if (!class_exists($class) || !method_exists($class, 'shown')) {
                    continue;
                }
                $previous = class_exists('UiLocale') ? UiLocale::current() : 'de';
                if (class_exists('UiLocale')) {
                    UiLocale::use('en');
                }
                $translated = $class::shown($german);
                if (class_exists('UiLocale')) {
                    UiLocale::use($previous);
                }
                if (is_string($translated) && trim($translated) !== '' && trim($translated) !== $german) {
                    return trim($translated);
                }
            }
        }

        return $german !== '' ? $german : (string) $field['name'];
    }

    private static function bereich(string $german, string $locale): string
    {
        if ($locale !== 'en' || !class_exists('UiLocale')) {
            return $german;
        }
        $previous = UiLocale::current();
        UiLocale::use('en');
        $slugGuess = '';
        $translated = $german;
        UiLocale::use($previous);

        return $translated !== '' ? $translated : $slugGuess;
    }

    private static function careText(string $german, string $locale): string
    {
        if ($locale !== 'en') {
            return $german;
        }
        if (str_starts_with($german, 'Einstellungen, ')) {
            $tab = substr($german, strlen('Einstellungen, '));

            return 'Settings, ' . $tab;
        }

        return $german;
    }

    private static function fieldKind(string $tag, string $locale): string
    {
        if ($tag === 'select') {
            return $locale === 'en' ? 'Selection' : 'Auswahl';
        }
        if ($tag === 'textarea') {
            return $locale === 'en' ? 'Text area' : 'Textfeld';
        }

        return $locale === 'en' ? 'Input' : 'Eingabe';
    }

    private static function typeLabel(string $type, string $tag, string $locale): string
    {
        if ($tag === 'select') {
            return $locale === 'en' ? 'Selection' : 'Auswahl';
        }
        if ($tag === 'textarea') {
            return $locale === 'en' ? 'Long text' : 'Langtext';
        }
        $mapDe = [
            'text' => 'Text',
            'email' => 'E-Mail',
            'tel' => 'Telefon',
            'number' => 'Zahl',
            'date' => 'Datum',
            'datetime-local' => 'Datum und Uhrzeit',
            'time' => 'Uhrzeit',
            'checkbox' => 'Ja/Nein',
            'radio' => 'Auswahl',
            'file' => 'Datei',
            'password' => 'Passwort',
            'url' => 'Adresse',
            'search' => 'Suche',
            'color' => 'Farbe',
            'month' => 'Monat',
        ];
        $mapEn = [
            'text' => 'Text',
            'email' => 'Email',
            'tel' => 'Phone',
            'number' => 'Number',
            'date' => 'Date',
            'datetime-local' => 'Date and time',
            'time' => 'Time',
            'checkbox' => 'Yes/No',
            'radio' => 'Choice',
            'file' => 'File',
            'password' => 'Password',
            'url' => 'Address',
            'search' => 'Search',
            'color' => 'Color',
            'month' => 'Month',
        ];
        $map = $locale === 'en' ? $mapEn : $mapDe;

        return $map[$type] ?? ($locale === 'en' ? 'Text' : 'Text');
    }

    /**
     * @param array<string, mixed> $field
     */
    private static function patternText(array $field, string $locale): string
    {
        $pattern = trim((string) (($field['attrs']['pattern'] ?? '')));
        if ($pattern === '') {
            return '';
        }

        return $locale === 'en'
            ? 'The form checks this pattern: ' . $pattern
            : 'Die Maske prüft dieses Muster: ' . $pattern;
    }

    /**
     * @param array<string, mixed> $field
     */
    private static function validationText(array $field, string $locale): string
    {
        $attrs = is_array($field['attrs'] ?? null) ? $field['attrs'] : [];
        $parts = [];
        $en = $locale === 'en';
        if (isset($attrs['required'])) {
            $parts[] = $en ? 'The form marks the field as required.' : 'Die Maske kennzeichnet das Feld als Pflicht.';
        }
        $type = (string) ($field['type'] ?? '');
        if (in_array($type, ['email', 'number', 'date', 'url', 'tel'], true)) {
            $parts[] = $en
                ? 'The form uses the field type ' . $type . '.'
                : 'Die Maske verwendet den Feldtyp ' . $type . '.';
        }
        foreach (['min' => 'Kleinstwert', 'max' => 'Größtwert', 'step' => 'Schritt', 'maxlength' => 'Höchstlänge', 'minlength' => 'Mindestlänge'] as $attr => $de) {
            if (!isset($attrs[$attr]) || trim((string) $attrs[$attr]) === '') {
                continue;
            }
            $parts[] = $en
                ? $attr . ': ' . $attrs[$attr] . '.'
                : $de . ': ' . $attrs[$attr] . '.';
        }
        if (!empty($attrs['readonly'])) {
            $parts[] = $en ? 'The form shows the field as read-only.' : 'Die Maske zeigt das Feld nur zum Lesen.';
        }
        if ($parts === []) {
            return $en
                ? 'The form stores no separate check for this field. A missing check is stated here and not replaced by an invented rule.'
                : 'Die Maske hinterlegt für dieses Feld keine eigene Prüfung. Fehlt eine Prüfung, steht das hier und wird nicht durch eine erfundene Regel ersetzt.';
        }

        return implode(' ', $parts);
    }

    private static function purposeText(string $label, string $bereich, string $care, string $locale): string
    {
        if ($locale === 'en') {
            return $label . ' belongs to ' . $bereich . '. You enter or change the value at ' . $care . '. The help entry describes the field as the form shows it.';
        }

        return $label . ' gehört zum Bereich ' . $bereich . '. Der Wert wird unter ' . $care . ' eingetragen oder geändert. Der Hilfe-Eintrag beschreibt das Feld so, wie die Maske es zeigt.';
    }

    private static function leafName(string $name): string
    {
        if (preg_match_all('/\[([a-zA-Z_][a-zA-Z0-9_]*)\]/', $name, $hits) && $hits[1] !== []) {
            return (string) $hits[1][count($hits[1]) - 1];
        }
        $name = preg_replace('/\[\]/', '', $name) ?? $name;

        return $name;
    }
}
