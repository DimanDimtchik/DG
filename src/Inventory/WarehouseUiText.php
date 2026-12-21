<?php
declare(strict_types=1);

/**
 * Sichtbare Texte der Warenwirtschaft: Artikel, Lager, Rezeptur, Maschinen, Fließlinie, Reklamation.
 * Die Fachklassen bleiben deutsch. Die Oberfläche übersetzt bekannten Wortlaut
 * und fällt sonst auf Deutsch zurück. Namen, Nummern und Instanztexte bleiben unverändert.
 */
final class WarehouseUiText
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
            if (basename($file) === 'warehouse.json') {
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
        if (preg_match('/^Inventur #(\d+) gestartet\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.flash.inventory_started', ['id' => $m[1]], $german);
        }
        if (preg_match('/^Inventur abgeschlossen — (\d+) Differenz\(en\) gebucht\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.flash.inventory_closed', ['count' => $m[1]], $german);
        }
        if (preg_match('/^(\d+) Position\(en\) als Wareneingang gebucht\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.flash.receipt_posted', ['count' => $m[1]], $german);
        }
        if (preg_match('/^(\d+) Position\(en\) als Warenausgang gebucht\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.flash.issue_posted', ['count' => $m[1]], $german);
        }
        if (preg_match('/^Einkaufsliste aktualisiert \((\d+) Einträge\)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.flash.purchase_updated', ['count' => $m[1]], $german);
        }
        if (preg_match('/^Reklamation gespeichert \((\d+) Datei(en)?\)\.$/u', $german, $m) === 1) {
            $key = ($m[2] ?? '') === 'en' ? 'crm.warehouse.flash.complaint_saved_many' : 'crm.warehouse.flash.complaint_saved_one';

            return UiLocale::tf($key, ['count' => $m[1]], $german);
        }
        if (preg_match('/^(.+) Bestellnr\.: (.+)$/u', $german, $m) === 1) {
            $head = self::message($m[1]);

            return $head . ' ' . UiLocale::tf('crm.warehouse.flash.order_ref', ['ref' => $m[2]], 'Bestellnr.: ' . $m[2]);
        }
        if (preg_match('/^Strichcode nicht gefunden: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.msg.barcode_missing', ['code' => $m[1]], $german);
        }
        if (preg_match('/^Unbekannte Steuerart: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.msg.unknown_tax', ['tax' => $m[1]], $german);
        }
        if (preg_match('/^Upload von „(.+)“ fehlgeschlagen\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.msg.upload_named', ['name' => $m[1]], $german);
        }
        if (preg_match('/^Doppelte Verpackungseinheit: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.msg.duplicate_pack', ['name' => $m[1]], $german);
        }
        if (preg_match('/^Unbekannte Verpackungseinheit: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.msg.unknown_pack', ['name' => $m[1]], $german);
        }
        if (preg_match('/^Ungültige Zahl: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.msg.invalid_number', ['value' => $m[1]], $german);
        }
        if (preg_match('/^Es sind (\d+) Einträge\. Bitte einen Suchtext eingeben\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.msg.search_need_query', ['count' => $m[1]], $german);
        }
        if (preg_match('/^Es sind (\d+) Treffer\. Bitte den Suchtext eingrenzen\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.msg.search_too_many', ['count' => $m[1]], $german);
        }
        if (preg_match('/^Belegungsfenster aktualisiert, aber es gibt (\d+) Überschneidung\(en\) für diese Maschine\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.flash.booking_updated_overlap', ['count' => $m[1]], $german);
        }
        if (preg_match('/^Belegungsfenster gespeichert, aber es gibt (\d+) Überschneidung\(en\) für diese Maschine\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.flash.booking_saved_overlap', ['count' => $m[1]], $german);
        }
        if ($german === '1 Stunde') {
            return UiLocale::text('crm.warehouse.duration.hour_one', $german);
        }
        if (preg_match('/^(\d+) Stunden$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.duration.hours', ['count' => $m[1]], $german);
        }
        if (preg_match('/^(\d+) Std\. (\d+) Min\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.duration.hours_minutes', ['hours' => $m[1], 'minutes' => $m[2]], $german);
        }
        if (preg_match('/^(\d+) Min\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.warehouse.duration.minutes', ['count' => $m[1]], $german);
        }

        return null;
    }
}
