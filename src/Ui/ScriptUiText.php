<?php
declare(strict_types=1);

/**
 * Sichtbare Texte der CRM-Skripte.
 * Die Skripte behalten den deutschen Rückfall. Die Seite liefert die
 * Oberflächensprache. Fehlt Englisch, bleibt Deutsch. Der Schlüssel erscheint nicht.
 * Gespeicherte Website- und Formularinhalte sowie Zahlungsbedingungen am Beleg bleiben deutsch.
 */
final class ScriptUiText
{
    /**
     * Deutscher Wortlaut → Text der Oberflächensprache.
     * Nur Abweichungen, damit die deutsche Oberfläche ohne Karte auskommt.
     *
     * @return array<string, string>
     */
    public static function jsMap(): array
    {
        $path = UiLocale::catalogRoot() . '/de/scripts.json';
        $raw = is_readable($path) ? file_get_contents($path) : false;
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return [];
        }

        $map = [];
        foreach ($data as $key => $german) {
            if (!is_string($key) || !is_string($german)) {
                continue;
            }
            if (trim($german) === '') {
                continue;
            }
            $shown = UiLocale::text($key, $german);
            if ($shown !== '' && $shown !== $german) {
                $map[$german] = $shown;
            }
        }

        return $map;
    }

    public static function shown(string $german): string
    {
        if (trim($german) === '') {
            return '';
        }
        $map = self::jsMap();

        return $map[$german] ?? $german;
    }
}
