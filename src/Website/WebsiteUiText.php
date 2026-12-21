<?php
declare(strict_types=1);

/**
 * Sichtbare Texte der Website-Verwaltung: Seiten, Formulare, Menü, Kopf & Fuß,
 * Design, Statistik und Gutschein-Flyer.
 * Die Fachklassen bleiben deutsch. Die Oberfläche übersetzt bekannten Wortlaut
 * und fällt sonst auf Deutsch zurück. Seiteninhalt, Formularfelder-Inhalt und
 * Instanztexte bleiben unverändert. Öffentliche Website und Kiosk: Block Öffentlich (`PublicUiText`).
 */
final class WebsiteUiText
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
            if (basename($file) === 'website.json') {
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
        if (preg_match('/^Öffentliche Website-Seiten — (\d+) Einträge$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.website.flash.pages_count', ['count' => $m[1]], $german);
        }
        if (preg_match('/^Support-Freigabe gestartet \((\d+) Std\.\)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.website.flash.support_started', ['hours' => $m[1]], $german);
        }
        if (preg_match('/^(\d+) Seite\(n\): klassische Kontaktblöcke → Formulare umgestellt\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.website.flash.forms_migrated', ['count' => $m[1]], $german);
        }
        if (preg_match('/^Pflichtseiten eingerichtet\. (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf(
                'crm.website.flash.bootstrap_done',
                ['summary' => self::shown($m[1])],
                $german
            );
        }
        if (preg_match('/^Einsendung #(\d+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.website.flash.submission_num', ['id' => $m[1]], $german);
        }
        if (preg_match('/^Eingänge: (\d+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.website.flash.inbox_count', ['count' => $m[1]], $german);
        }
        if (preg_match('/^Eintrag (\d+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.website.flash.menu_entry_num', ['n' => $m[1]], $german);
        }
        if (preg_match('/^Zurück zu (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.website.zurueck_zu_x', ['name' => self::shown($m[1])], $german);
        }

        return null;
    }
}
