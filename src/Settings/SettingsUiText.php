<?php
declare(strict_types=1);

/**
 * Sichtbare Texte der Einstellungen: alle Einstellungs-Reiter und ihre Hinweise.
 * Die Fachklassen bleiben deutsch. Die Oberfläche übersetzt bekannten Wortlaut
 * und fällt sonst auf Deutsch zurück. Firmendaten, Nummern, Instanztexte und
 * gespeicherte Vorlagen bleiben unverändert. TSE- und Registerkassen-FiBu-Reiter
 * nutzen weiter CashRegisterUiText; Artikelkatalog weiter WarehouseUiText.
 */
final class SettingsUiText
{
    /** @var array<string, string>|null */
    private static ?array $reverse = null;

    public static function shown(string $german): string
    {
        $german = trim($german);
        if ($german === '') {
            return '';
        }

        $exact = self::lookup($german);
        if ($exact !== null) {
            return $exact;
        }

        if (str_contains($german, ' · ')) {
            $parts = explode(' · ', $german);
            $shown = [];
            $changed = false;
            foreach ($parts as $part) {
                $part = trim($part);
                $translated = self::lookup($part);
                if ($translated !== null) {
                    $changed = true;
                    $shown[] = $translated;
                } else {
                    $shown[] = $part;
                }
            }
            if ($changed) {
                return implode(' · ', $shown);
            }
        }

        return $german;
    }

    public static function e(string $german): string
    {
        return View::escape(self::shown($german));
    }

    public static function message(string $german): string
    {
        $german = trim($german);
        if ($german === '') {
            return '';
        }

        $exact = self::lookup($german);
        if ($exact !== null) {
            return $exact;
        }

        $pattern = self::pattern($german);
        if ($pattern !== null) {
            return $pattern;
        }

        $bits = preg_split('/(?<=\.)\s+/u', $german) ?: [$german];
        if (count($bits) < 2) {
            return $german;
        }
        $out = [];
        $changed = false;
        foreach ($bits as $bit) {
            $shown = self::message($bit);
            if ($shown !== $bit) {
                $changed = true;
            }
            $out[] = $shown;
        }

        return $changed ? implode(' ', $out) : $german;
    }

    private static function lookup(string $german): ?string
    {
        $key = self::reverse()[$german] ?? '';
        if ($key === '') {
            return null;
        }

        return UiLocale::text($key, $german);
    }

    /**
     * @return array<string, string>
     */
    private static function reverse(): array
    {
        if (self::$reverse !== null) {
            return self::$reverse;
        }

        $map = [];
        $dir = UiLocale::catalogRoot() . '/de';
        $files = is_dir($dir) ? (glob($dir . '/*.json') ?: []) : [];
        sort($files, SORT_STRING);
        $ordered = [];
        foreach ($files as $file) {
            if (basename($file) === 'settings.json') {
                array_unshift($ordered, $file);
            } else {
                $ordered[] = $file;
            }
        }
        foreach ($ordered as $file) {
            $raw = is_readable($file) ? file_get_contents($file) : false;
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($data)) {
                continue;
            }
            foreach ($data as $key => $text) {
                if (!is_string($key) || !is_string($text)) {
                    continue;
                }
                $text = trim($text);
                if ($text === '' || isset($map[$text])) {
                    continue;
                }
                $map[$text] = $key;
            }
        }
        self::$reverse = $map;

        return $map;
    }

    private static function pattern(string $german): ?string
    {
        if (preg_match('/^Gespeichert\. (\d+) Migration\(en\) ausgeführt\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.settings.flash.migrations_done', ['count' => $m[1]], $german);
        }
        if (preg_match('/^Datensicherung erstellt: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.settings.flash.backup_created', ['file' => $m[1]], $german);
        }
        if (preg_match('/^(\d+) Eintrag\/Einträge ohne Kontakt \(inaktiv\)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.settings.flash.calendar_orphans', ['count' => $m[1]], $german);
        }

        return null;
    }
}
