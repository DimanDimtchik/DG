<?php
declare(strict_types=1);

/**
 * Sichtbare Texte der Auftragsmasken und der Belegliste.
 * Die Fachklassen bleiben deutsch. Die Oberfläche übersetzt bekannten Wortlaut
 * und fällt sonst auf Deutsch zurück. Instanztexte und Namen bleiben unverändert.
 */
final class OrderUiText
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
     * Katalogstand. Eine eigene Bezeichnung der Instanz bleibt, wie sie gespeichert ist.
     */
    public static function statusLabel(string $key, string $stored): string
    {
        $stored = trim($stored);
        if ($stored === '') {
            return '';
        }

        $defaults = OrderJobService::statusLabels();
        $key = strtolower(trim($key));
        if (isset($defaults[$key]) && $stored === $defaults[$key]) {
            return self::shown($stored);
        }
        if ($stored === 'Unbekannter Stand') {
            return self::shown($stored);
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
            if (basename($file) === 'orders.json') {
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
        if (preg_match('/^(\d+) Auftrag ist überfällig\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.overdue_one', ['count' => $m[1]], $german);
        }
        if (preg_match('/^(\d+) Aufträge sind überfällig\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.overdue_many', ['count' => $m[1]], $german);
        }
        if (preg_match('/^Upload von „(.+)“ fehlgeschlagen\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.upload_named', ['name' => $m[1]], $german);
        }
        if (preg_match('/^Ungültiger Dateityp \(„(.+)“\)\. Erlaubt: JPEG, PNG, WebP\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.upload_type', ['name' => $m[1]], $german);
        }
        if (preg_match('/^Beginn und (.+) müssen gesetzt sein\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.need_range', ['end' => self::shown($m[1])], $german);
        }
        if (preg_match('/^Es sind (\d+) Aufträge\. Bitte den Filter enger setzen, höchstens (\d+)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.schedule_limit', ['count' => $m[1], 'limit' => $m[2]], $german);
        }
        if (preg_match('/^(\d+) Datei\(en\) angehängt$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.files_attached', ['count' => $m[1]], $german);
        }
        if (preg_match('/^(\d+,\d{2}) Stunden$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.hours', ['hours' => $m[1]], $german);
        }
        if (preg_match('/^Datei „(.+)“: Größe 1 Byte bis 25 MB\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.upload_size', ['name' => $m[1]], $german);
        }
        if (preg_match('/^Die Marke hat keinen Beginn\. Bitte Beginn und (.+) setzen\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.marker_range', ['end' => self::shown($m[1])], $german);
        }
        if (preg_match('/^Die Marke hat keinen Beginn\. Die Bestätigung setzt Beginn und (.+)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.marker_confirm', ['end' => self::shown($m[1])], $german);
        }
        if (preg_match('/^(.+) ist kein gültiger Tag\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.bad_day', ['label' => self::shown($m[1])], $german);
        }
        if (preg_match('/^Der Beginn (.+) liegt nach der Frist (.+)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.start_after_due', ['start' => $m[1], 'due' => $m[2]], $german);
        }
        if (preg_match('/^Das Ende (.+) liegt vor dem Beginn (.+)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.end_before_start', ['end' => $m[1], 'start' => $m[2]], $german);
        }
        if (preg_match('/^Der (Vorgänger|Nachfolger) (.+) hat weder Beginn noch Ende\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.step_no_dates', ['role' => self::shown($m[1]), 'name' => $m[2]], $german);
        }
        if (preg_match('/^Der (Vorgänger|Nachfolger) (.+) hat keinen Beginn\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.step_no_start', ['role' => self::shown($m[1]), 'name' => $m[2]], $german);
        }
        if (preg_match('/^Der (Vorgänger|Nachfolger) (.+) hat kein Ende\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.step_no_end', ['role' => self::shown($m[1]), 'name' => $m[2]], $german);
        }
        if (preg_match('/^Der Nachfolger (.+) beginnt am (.+), der Vorgänger (.+) endet am (.+)\. Der Nachfolger darf erst am Folgetag beginnen\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.step_order', [
                'successor' => $m[1],
                'start' => $m[2],
                'predecessor' => $m[3],
                'end' => $m[4],
            ], $german);
        }
        if (preg_match('/^(.+) ist nur aus einem abschlussfähigen Stand möglich\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.orders.flash.close_from', ['label' => self::shown($m[1])], $german);
        }
        if (str_starts_with($german, 'Einsatzmittel gespeichert. ') && $german !== 'Einsatzmittel gespeichert.') {
            $hint = substr($german, strlen('Einsatzmittel gespeichert. '));
            $shownHint = self::message($hint);
            if ($shownHint === $hint) {
                $shownHint = self::shown($hint);
            }

            return self::shown('Einsatzmittel gespeichert.') . ' ' . $shownHint;
        }

        return null;
    }
}
