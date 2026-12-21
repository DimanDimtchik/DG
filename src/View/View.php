<?php
declare(strict_types=1);

/**
 * Einfaches PHP-View-Rendering und HTML-Escaping.
 */
final class View
{
    /**
     * Rendert eine View-Datei unter views/ mit optionalen Template-Daten.
     *
     * @param array<string, mixed> $data Variablen, die im Template verfügbar sind.
     */
    public static function render(string $view, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        require DG_ROOT . '/views/' . $view . '.php';
    }

    /**
     * Alias für {@see render()} – Partial-Templates.
     *
     * @param array<string, mixed> $data
     */
    public static function partial(string $view, array $data = []): void
    {
        self::render($view, $data);
    }

    /**
     * Escaped einen String für sichere HTML-Ausgabe.
     */
    public static function escape(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Sichtbarer Wert, den die Browser-Übersetzung nicht anfassen soll.
     * Name, Betrag, Datum, IBAN, Belegnummer, Steuernummer.
     */
    public static function keep(?string $value): string
    {
        $text = (string) $value;
        if ($text === '') {
            return '';
        }

        return '<span translate="no">' . self::escape($text) . '</span>';
    }

    /**
     * Zeile mit festem Vorsatz. Der Wert hinter dem Vorsatz bleibt unübersetzt.
     *
     * @param list<string> $prefixes
     */
    public static function keepAfter(string $line, array $prefixes): string
    {
        foreach ($prefixes as $prefix) {
            if ($prefix !== '' && str_starts_with($line, $prefix)) {
                return self::escape($prefix) . self::keep(substr($line, strlen($prefix)));
            }
        }

        return self::escape($line);
    }

    /** Katalogtext der Oberflächensprache. Siehe {@see UiLocale::t()}. */
    public static function t(string $key): string
    {
        return UiLocale::t($key);
    }

    /** Katalogtext, sonst der deutsche Rückfall. Siehe {@see UiLocale::text()}. */
    public static function text(string $key, string $german = ''): string
    {
        return UiLocale::text($key, $german);
    }

    /**
     * Katalogtext mit Platzhaltern. Siehe {@see UiLocale::tf()}.
     *
     * @param array<string, scalar|null> $vars
     */
    public static function tf(string $key, array $vars, string $german = ''): string
    {
        return UiLocale::tf($key, $vars, $german);
    }

    /** Kalendertag als TT.MM.JJJJ. Siehe {@see DateDisplay::formatDateDe()}. */
    public static function formatDateDe(?string $value): string
    {
        return DateDisplay::formatDateDe($value);
    }

    /** Zeitstempel als TT.MM.JJJJ HH:MM. Siehe {@see DateDisplay::formatDateTimeDe()}. */
    public static function formatDateTimeDe(?string $value): string
    {
        return DateDisplay::formatDateTimeDe($value);
    }

    /** Eindeutige Datumseingabe nach ISO. Siehe {@see DateDisplay::parseDateDe()}. */
    public static function parseDateDe(?string $value): ?string
    {
        return DateDisplay::parseDateDe($value);
    }

    /** Kalendertag oder Strich. */
    public static function formatDateDeLabel(?string $value): string
    {
        return DateDisplay::formatDateDeLabel($value);
    }

    /** Zeitstempel oder Strich. FiBu: TT.MM.JJJJ HH:MM in Europe/Berlin. */
    public static function formatDateTimeDeLabel(?string $value): string
    {
        return DateDisplay::formatDateTimeDeLabel($value);
    }

    /** Kalendertag im eingestellten Oberflächenformat. */
    public static function formatDate(?string $value): string
    {
        return DateDisplay::formatDate($value);
    }

    /** Zeitstempel im eingestellten Oberflächenformat. */
    public static function formatDateTime(?string $value): string
    {
        return DateDisplay::formatDateTime($value);
    }

    /** Kalendertag im Oberflächenformat oder Strich. */
    public static function formatDateLabel(?string $value): string
    {
        return DateDisplay::formatDateLabel($value);
    }

    /** Zeitstempel im Oberflächenformat oder Strich. */
    public static function formatDateTimeLabel(?string $value): string
    {
        return DateDisplay::formatDateTimeLabel($value);
    }

    /**
     * Sichtbares Datumsfeld TT.MM.JJJJ. Der Browser-Kalender von type="date" entfällt,
     * weil dessen Reihenfolge der Browser-Sprache folgt.
     *
     * @param array{
     *   id?: string,
     *   required?: bool,
     *   readonly?: bool,
     *   disabled?: bool,
     *   class?: string,
     *   form?: string,
     *   title?: string
     * } $options
     */
    public static function dateInputDe(string $name, ?string $value, array $options = []): string
    {
        $attrs = [
            'type' => 'text',
            'class' => trim('dg-date-de ' . (string) ($options['class'] ?? '')),
            'value' => DateDisplay::inputValue($value),
            'placeholder' => 'TT.MM.JJJJ',
            'autocomplete' => 'off',
            'inputmode' => 'numeric',
            'maxlength' => '10',
            'translate' => 'no',
        ];
        if ($name !== '') {
            $attrs['name'] = $name;
        }
        foreach (['id', 'form', 'title'] as $key) {
            $extra = trim((string) ($options[$key] ?? ''));
            if ($extra !== '') {
                $attrs[$key] = $extra;
            }
        }

        $html = '<input';
        foreach ($attrs as $attr => $attrValue) {
            $html .= ' ' . $attr . '="' . self::escape((string) $attrValue) . '"';
        }
        foreach (['required', 'readonly', 'disabled'] as $flag) {
            if (!empty($options[$flag])) {
                $html .= ' ' . $flag;
            }
        }
        $html .= '>';

        return $html;
    }
}
