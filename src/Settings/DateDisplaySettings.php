<?php
declare(strict_types=1);

/**
 * Oberflächenformat für Datum und Uhrzeit.
 * FiBu bleibt TT.MM.JJJJ. Sprache gehört nicht hierher.
 */
final class DateDisplaySettings
{
    public const STORE_KEY = 'date_display';

    public const SAMPLE_STORED = '2026-04-03 11:40:05';

    /**
     * @return array{date_format: string, time_format: string, timezone: string}
     */
    public static function defaults(): array
    {
        return [
            'date_format' => DateDisplay::DATE_PATTERN,
            'time_format' => 'H:i',
            'timezone' => DateDisplay::DEFAULT_TIMEZONE,
        ];
    }

    /**
     * @return array{date_format: string, time_format: string, timezone: string}
     */
    public static function current(): array
    {
        if (!Database::isConfigured()) {
            return self::defaults();
        }

        try {
            $stored = SettingsStore::get(self::STORE_KEY, self::defaults());
        } catch (Throwable) {
            return self::defaults();
        }

        return self::normalize($stored, false);
    }

    /**
     * @return array{date_format: string, time_format: string, timezone: string}
     */
    public static function forForm(): array
    {
        return self::current();
    }

    /**
     * Liest die gespeicherte Wahl und setzt die Anzeige. Speicherung bleibt ISO.
     */
    public static function apply(): void
    {
        $current = self::current();
        DateDisplay::setDateFormat($current['date_format']);
        DateDisplay::setTimeFormat($current['time_format']);
        DateDisplay::setDisplayTimezone($current['timezone']);
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function save(array $input): void
    {
        $normalized = self::normalize($input, true);
        SettingsStore::set(self::STORE_KEY, $normalized);
        self::apply();
    }

    /**
     * @param array<string, mixed> $input
     * @return array{date_format: string, time_format: string, timezone: string}
     */
    public static function normalize(array $input, bool $strict): array
    {
        $defaults = self::defaults();
        $dateFormat = trim((string) ($input['date_format'] ?? $defaults['date_format']));
        $timeFormat = trim((string) ($input['time_format'] ?? $defaults['time_format']));
        $timezone = trim((string) ($input['timezone'] ?? $defaults['timezone']));

        if (!in_array($dateFormat, DateDisplay::DATE_FORMATS, true)) {
            if ($strict) {
                throw new InvalidArgumentException('Bitte ein eindeutiges Datumsformat wählen.');
            }
            $dateFormat = $defaults['date_format'];
        }
        if (!in_array($timeFormat, DateDisplay::TIME_FORMATS, true)) {
            if ($strict) {
                throw new InvalidArgumentException('Bitte ein Uhrzeitformat wählen.');
            }
            $timeFormat = $defaults['time_format'];
        }
        if ($timezone === '' || !in_array($timezone, timezone_identifiers_list(), true)) {
            if ($strict) {
                throw new InvalidArgumentException('Bitte eine bekannte Zeitzone wählen.');
            }
            $timezone = $defaults['timezone'];
        }

        return [
            'date_format' => $dateFormat,
            'time_format' => $timeFormat,
            'timezone' => $timezone,
        ];
    }

    /**
     * @return list<string>
     */
    public static function timezoneChoices(): array
    {
        $zones = timezone_identifiers_list();
        $preferred = DateDisplay::DEFAULT_TIMEZONE;
        $rest = array_values(array_filter($zones, static fn (string $zone): bool => $zone !== $preferred));
        sort($rest, SORT_STRING);

        return array_merge([$preferred], $rest);
    }

    /**
     * Vorschau eines gespeicherten Zeitpunkts im gewünschten Format.
     *
     * @return array{date: string, datetime: string}
     */
    public static function preview(string $dateFormat, string $timeFormat, string $timezone, string $stored = self::SAMPLE_STORED): array
    {
        $previousDate = DateDisplay::dateFormat();
        $previousTime = DateDisplay::timeFormat();
        $previousZone = DateDisplay::displayTimezone();

        DateDisplay::setDateFormat($dateFormat);
        DateDisplay::setTimeFormat($timeFormat);
        DateDisplay::setDisplayTimezone($timezone);

        $preview = [
            'date' => DateDisplay::formatDate($stored),
            'datetime' => DateDisplay::formatDateTime($stored),
        ];

        DateDisplay::setDateFormat($previousDate);
        DateDisplay::setTimeFormat($previousTime);
        DateDisplay::setDisplayTimezone($previousZone);

        return $preview;
    }
}
