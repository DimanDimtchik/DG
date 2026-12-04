<?php

declare(strict_types=1);

/**
 * Vergleichsschicht für Kontakt-Import-Doppelgänger (CD1).
 * Pure Functions — keine DB, speichert nichts; Rohwerte bleiben in der Anzeige.
 */
final class ContactMatchNormalizer
{
    /**
     * Ort-Abkürzungen (nach Lower + Umlaut-Fold, vor Satzzeichen-Entfernung).
     * Längere Muster zuerst.
     *
     * @var array<string, string>
     */
    private const CITY_ABBREVIATIONS = [
        'a.d.s.' => 'an der saale',
        'a. d. s.' => 'an der saale',
        'a.d.' => 'an der',
        'a. d.' => 'an der',
        'i.d.' => 'in der',
        'i. d.' => 'in der',
        'b.' => 'bei',
    ];

    /**
     * Rechtsform-Suffixe (bereits lower + Umlaut-fold), längere zuerst.
     *
     * @var list<string>
     */
    private const COMPANY_SUFFIXES = [
        'gmbh und co. kg',
        'gmbh und co kg',
        'gmbh & co. kg',
        'gmbh & co kg',
        'gmbh co. kg',
        'gmbh co kg',
        'ug (haftungsbeschraenkt)',
        'ug haftungsbeschraenkt',
        'e. k.',
        'e.k.',
        'e. v.',
        'e.v.',
        'gmbh',
        'mbh',
        'ohg',
        'gbr',
        'ug',
        'ag',
        'se',
        'kg',
        'ek',
        'ev',
    ];

    /**
     * USt-IdNr. für Vergleich: upper, Leerzeichen/Punkte weg, Ländercode + Kern.
     * DE + 9 Ziffern → DE#########.
     */
    public static function normalizeVatId(string $raw): string
    {
        $value = trim($raw);
        if ($value === '') {
            return '';
        }

        $value = strtoupper($value);
        $value = preg_replace('/[\s.]+/u', '', $value) ?? $value;
        $value = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $value) ?? $value;
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        // Nur 9 Ziffern → DE-Kern (übliche DE-Eingabe ohne Präfix).
        if (preg_match('/^\d{9}$/', $value) === 1) {
            return 'DE' . $value;
        }

        // Ländercode (2 Buchstaben) + Kern: Punkte/Leerzeichen schon weg.
        if (preg_match('/^([A-Z]{2})(.+)$/', $value, $m) === 1) {
            $cc = $m[1];
            $core = preg_replace('/[^0-9A-Z]/u', '', $m[2]) ?? $m[2];
            if ($cc === 'DE') {
                $digits = preg_replace('/\D+/', '', $core) ?? '';
                if (strlen($digits) === 9) {
                    return 'DE' . $digits;
                }
            }

            return $cc . $core;
        }

        return preg_replace('/[^0-9A-Z]/u', '', $value) ?? $value;
    }

    /**
     * Steuernummer für Vergleich: nur Ziffern (Trennzeichen / . Leerzeichen weg).
     * Kein Fuzzy, keine ELSTER-Umwandlung — gleiche Schreibweisen landen auf demselben Schlüssel.
     */
    public static function normalizeTaxNumber(string $raw): string
    {
        $value = trim($raw);
        if ($value === '') {
            return '';
        }

        $value = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $value) ?? $value;
        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return $digits;
    }

    /**
     * Telefon für Vergleich: nur Ziffern, DE-national mit führender 0.
     * `+49` / `0049` / führendes `49` → nationale Form; fehlende 0 wird ergänzt.
     */
    public static function normalizePhone(string $raw): string
    {
        $value = trim($raw);
        if ($value === '') {
            return '';
        }

        $value = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $value) ?? $value;
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        // 00… wie internationales +
        if (str_starts_with($value, '00')) {
            $value = '+' . substr($value, 2);
        }

        if (str_starts_with($value, '+')) {
            $digits = preg_replace('/\D+/', '', substr($value, 1)) ?? '';
        } else {
            $digits = preg_replace('/\D+/', '', $value) ?? '';
        }

        if ($digits === '') {
            return '';
        }

        // DE-Ländervorwahl 49 → nationale Form mit führender 0
        if (str_starts_with($digits, '49') && strlen($digits) >= 11) {
            $national = substr($digits, 2);
            if ($national !== '' && !str_starts_with($national, '0')) {
                $national = '0' . $national;
            }

            return $national;
        }

        if (!str_starts_with($digits, '0')) {
            return '0' . $digits;
        }

        return $digits;
    }

    /**
     * PLZ für Vergleich: upper; Präfix DE-/D- weg; Leerzeichen/Bindestriche weg;
     * bei reinem Ziffernkern (DE) nur Ziffern.
     */
    public static function normalizePostalCode(string $raw): string
    {
        $value = trim($raw);
        if ($value === '') {
            return '';
        }

        $value = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $value) ?? $value;
        $value = strtoupper(trim($value));
        if ($value === '') {
            return '';
        }

        if (preg_match('/^(?:DE|D)[-\s]*/', $value) === 1) {
            $value = preg_replace('/^(?:DE|D)[-\s]*/', '', $value) ?? $value;
        }

        $value = preg_replace('/[\s\-]+/u', '', $value) ?? $value;
        if ($value === '') {
            return '';
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if ($digits !== '' && $digits === $value) {
            return $digits;
        }

        // gemischt (z. B. ausländisch): alphanumerisch upper ohne Trennzeichen
        return preg_replace('/[^0-9A-Z]/u', '', $value) ?? $value;
    }

    /**
     * Ort für Vergleich: lower; Umlaute folden; Whitelist-Abkürzungen expandieren;
     * Satzzeichen weg; Whitespace kollabieren.
     */
    public static function normalizeCity(string $raw): string
    {
        $value = trim($raw);
        if ($value === '') {
            return '';
        }

        $value = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $value) ?? $value;
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        // Umlaute vor ASCII-strtolower folden (kein mbstring nötig).
        $value = self::foldUmlauts($value);
        $value = strtolower($value);

        foreach (self::CITY_ABBREVIATIONS as $abbr => $expansion) {
            $value = str_replace($abbr, ' ' . $expansion . ' ', $value);
        }

        // Satzzeichen / Punkte nach Expansion entfernen
        $value = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    /**
     * Straße für Vergleich: lower; Umlaute; str./strasse/straße → strasse.
     * Hausnr. als Ziffernblock abgetrennt — Rückgabe `strasse|hnr` bzw. nur Straße.
     */
    public static function normalizeStreet(string $raw): string
    {
        $value = self::prepareText($raw);
        if ($value === '') {
            return '';
        }

        $house = '';
        // Trailing Hausnummer: 12, 12a, 12 a, 12-14 → Ziffernblock (erste Zahl)
        if (preg_match('/^(.*?)[\s,]+(\d+[a-z]?(?:\s*[\-\x{2013}\/]\s*\d+[a-z]?)?)\s*$/u', $value, $m) === 1) {
            $streetPart = trim($m[1]);
            $houseRaw = $m[2];
            if ($streetPart !== '' && preg_match('/\p{L}/u', $streetPart) === 1) {
                $value = $streetPart;
                if (preg_match('/\d+/', $houseRaw, $hm) === 1) {
                    $house = $hm[0];
                }
            }
        }

        // str. / straße / strasse → strasse (ß bereits zu ss gefaltet; str. auch in „Musterstr.“)
        $value = preg_replace('/str\./u', 'strasse', $value) ?? $value;
        $value = preg_replace('/\bstrasse\b/u', 'strasse', $value) ?? $value;

        $value = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $value = trim($value);

        if ($value === '') {
            return $house !== '' ? '|' . $house : '';
        }

        return $house !== '' ? $value . '|' . $house : $value;
    }

    /**
     * Personenname für Vergleich: lower; Umlaute; Satzzeichen weg; Spaces kollabieren.
     */
    public static function normalizePersonName(string $raw): string
    {
        $value = self::prepareText($raw);
        if ($value === '') {
            return '';
        }

        $value = preg_replace('/[^\p{L}\p{N}\s\-]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    /**
     * Firma für Vergleich: wie Name, plus Rechtsform-Suffixe am Ende abstreifen.
     */
    public static function normalizeCompanyName(string $raw): string
    {
        $value = self::prepareText($raw);
        if ($value === '') {
            return '';
        }

        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $value = trim($value);

        $guard = 0;
        while ($guard < 4) {
            $guard++;
            $stripped = false;
            foreach (self::COMPANY_SUFFIXES as $suffix) {
                $pattern = '/(?:^|\s)' . preg_quote($suffix, '/') . '\s*$/u';
                $next = preg_replace($pattern, '', $value);
                if ($next !== null && $next !== $value) {
                    $value = trim($next, " \t,;");
                    $stripped = true;
                    break;
                }
            }
            if (!$stripped) {
                break;
            }
        }

        $value = preg_replace('/[^\p{L}\p{N}\s\-]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    private static function prepareText(string $raw): string
    {
        $value = trim($raw);
        if ($value === '') {
            return '';
        }

        $value = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $value) ?? $value;
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        $value = self::foldUmlauts($value);

        return strtolower($value);
    }

    private static function foldUmlauts(string $value): string
    {
        return strtr($value, [
            'ä' => 'ae',
            'ö' => 'oe',
            'ü' => 'ue',
            'ß' => 'ss',
            'Ä' => 'ae',
            'Ö' => 'oe',
            'Ü' => 'ue',
        ]);
    }
}
