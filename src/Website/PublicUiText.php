<?php
declare(strict_types=1);

/**
 * Sichtbare Texte der öffentlichen CRM-Seiten: Terminbuchung, Kiosk,
 * Recruiting `/rekrut`, Wartung und Installer.
 * Die Fachklassen bleiben deutsch. Die Oberfläche übersetzt bekannten Wortlaut
 * und fällt sonst auf Deutsch zurück. Instanztexte, Namen und Stelleninhalte bleiben.
 * Sprache: Cookie oder Instanzstandard (ohne CRM-Login).
 */
final class PublicUiText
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

    /**
     * Instanztext bleibt, wenn er vom Standard abweicht.
     */
    public static function defaultOrStored(string $stored, string $defaultGerman): string
    {
        $stored = trim($stored);
        if ($stored === '' || $stored === $defaultGerman) {
            return self::shown($defaultGerman);
        }

        return $stored;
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

    /**
     * @return array<string, string>
     */
    public static function bookingJsStrings(): array
    {
        return [
            'noSlots' => self::shown('An diesem Tag sind keine Termine frei.'),
            'slotsCount' => UiLocale::text('crm.public.slots_count', '{count} freie Zeiten — bitte eine auswählen:'),
            'loadingSlots' => self::shown('Freie Zeiten werden geladen …'),
            'slotsFailed' => self::shown('Zeiten konnten nicht geladen werden.'),
            'servicePrefix' => UiLocale::text('crm.public.service_selected', 'Leistung: {title}'),
            'sending' => self::shown('Wird gesendet …'),
            'bookFailed' => self::shown('Buchung fehlgeschlagen.'),
            'bookSubmit' => self::shown('Termin verbindlich buchen'),
            'uhr' => self::shown('Uhr'),
        ];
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
            if (basename($file) === 'public.json') {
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
        if (preg_match('/^Ihre Angaben speichern wir nur für dieses Bewerbungsverfahren\. Nach Absage oder Verfahrensende löschen wir sie in der Regel nach (\d+) Monaten \(laufende Verfahren ausgenommen\)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.public.retention_hint', ['months' => $m[1]], $german);
        }
        if (preg_match('/^(\d+) freie Zeiten — bitte eine auswählen:$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.public.slots_count', ['count' => $m[1]], $german);
        }
        if (preg_match('/^Leistung: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.public.service_selected', ['title' => $m[1]], $german);
        }
        if (preg_match('/^CRM Installation – Schritt (\d+) von 6$/u', $german, $m) === 1) {
            return self::shown('CRM Installation') . ' – ' . UiLocale::tf('crm.public.step_of', ['step' => $m[1]], 'Schritt ' . $m[1] . ' von 6');
        }
        if (preg_match('/^(Urlaub|Krankheit|Sonstiges|Überstundenabbau|Unbezahlter Urlaub|Sonderurlaub) beantragt(.*)— wartet auf HR-Bestätigung\.$/u', $german, $m) === 1) {
            $type = self::shown($m[1]);
            $mid = trim((string) ($m[2] ?? ''));
            $tail = self::shown('— wartet auf HR-Bestätigung.');
            $requested = UiLocale::current() === 'en' ? 'requested' : 'beantragt';

            return trim($type . ' ' . $requested . ($mid !== '' ? ' ' . $mid : '') . ' ' . $tail);
        }

        return null;
    }
}
