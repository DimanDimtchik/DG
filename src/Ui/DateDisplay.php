<?php

declare(strict_types=1);

/**
 * Zentrale Datumsanzeige und Rückwandlung.
 *
 * Speicherung bleibt ISO. Sichtbar: TT.MM.JJJJ und TT.MM.JJJJ HH:MM.
 * Reines Datum ist ein Kalendertag und wird von der Zeitzone nicht verschoben.
 * Zeitstempel nutzen die Anzeige-Zeitzone (Standard Europe/Berlin).
 * Sprache und optionales Datumsformat können später andocken; FiBu bleibt TT.MM.JJJJ.
 */
final class DateDisplay
{
    public const DEFAULT_TIMEZONE = 'Europe/Berlin';

    public const DATE_PATTERN = 'd.m.Y';

    public const DATETIME_PATTERN = 'd.m.Y H:i';

    private static ?string $displayTimezone = null;

    /**
     * Spätere Einstellung der Anzeige-Zeitzone. Null setzt den Standard zurück.
     * Gilt nur für Zeitstempel, nicht für den Kalendertag.
     */
    public static function setDisplayTimezone(?string $timezone): void
    {
        if ($timezone === null || trim($timezone) === '') {
            self::$displayTimezone = null;

            return;
        }

        $timezone = trim($timezone);
        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            throw new InvalidArgumentException('Unbekannte Zeitzone.');
        }

        self::$displayTimezone = $timezone;
    }

    public static function displayTimezone(): string
    {
        if (self::$displayTimezone !== null) {
            return self::$displayTimezone;
        }

        $fallback = date_default_timezone_get();

        return $fallback !== '' ? $fallback : self::DEFAULT_TIMEZONE;
    }

    /**
     * Kalendertag als TT.MM.JJJJ. Leer oder unlesbar bleibt leer.
     */
    public static function formatDateDe(?string $value): string
    {
        $iso = self::calendarDate($value);
        if ($iso === null) {
            return '';
        }

        [$year, $month, $day] = array_map('intval', explode('-', $iso));

        return sprintf('%02d.%02d.%04d', $day, $month, $year);
    }

    /**
     * Zeitstempel als TT.MM.JJJJ HH:MM in der Anzeige-Zeitzone.
     * Ein reines Datum bleibt der Kalendertag, ohne Uhrzeit und ohne Verschiebung.
     */
    public static function formatDateTimeDe(?string $value, ?string $displayTimezone = null): string
    {
        $raw = trim((string) $value);
        if ($raw === '' || self::isZeroDate($raw)) {
            return '';
        }

        if (self::isDateOnly($raw)) {
            return self::formatDateDe($raw);
        }

        $instant = self::parseStoredTimestamp($raw);
        if ($instant === null) {
            return '';
        }

        $zone = self::resolveTimezone($displayTimezone);

        return $instant->setTimezone($zone)->format(self::DATETIME_PATTERN);
    }

    /**
     * Eindeutige Eingabe nach ISO-Datum Y-m-d. Unklar bleibt null.
     * Erlaubt: TT.MM.JJJJ (auch ohne führende Null) und ISO. Schrägstrich und US-Reihenfolge werden abgelehnt.
     */
    public static function parseDateDe(?string $value): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '' || self::isZeroDate($raw)) {
            return null;
        }

        $datePart = self::splitDateAndTime($raw)['date'];

        return self::parseDatePart($datePart);
    }

    /**
     * Eindeutige Eingabe nach ISO-Zeitstempel Y-m-d H:i:s.
     * Reines Datum wird Mitternacht in der Speicher-Zeitzone.
     * Rückgabe ohne Offset, passend zur bisherigen Speicherung.
     */
    public static function parseDateTimeDe(?string $value): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '' || self::isZeroDate($raw)) {
            return null;
        }

        if (self::isDateOnly($raw)) {
            $date = self::parseDateDe($raw);

            return $date === null ? null : $date . ' 00:00:00';
        }

        $instant = self::parseUserTimestamp($raw);
        if ($instant === null) {
            return null;
        }

        return $instant->setTimezone(self::storageTimezone())->format('Y-m-d H:i:s');
    }

    private static function calendarDate(?string $value): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '' || self::isZeroDate($raw)) {
            return null;
        }

        $parts = self::splitDateAndTime($raw);
        $date = self::parseDatePart($parts['date']);
        if ($date === null) {
            return null;
        }

        // Kalendertag aus dem geschriebenen Datum, ohne Zeitzonenwechsel.
        return $date;
    }

    /**
     * @return array{date: string, time: string}
     */
    private static function splitDateAndTime(string $raw): array
    {
        if (preg_match('/^(.+?)[ T](\d{1,2}:\d{2}(?::\d{2})?(?:\.\d+)?)(.*)$/', $raw, $match) === 1) {
            return ['date' => trim($match[1]), 'time' => $match[2] . $match[3]];
        }

        return ['date' => $raw, 'time' => ''];
    }

    private static function isDateOnly(string $raw): bool
    {
        return self::splitDateAndTime($raw)['time'] === '' && self::parseDatePart($raw) !== null;
    }

    private static function parseDatePart(string $datePart): ?string
    {
        $datePart = trim($datePart);
        if ($datePart === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $datePart, $match) === 1) {
            return self::ymd((int) $match[3], (int) $match[2], (int) $match[1]);
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $datePart, $match) === 1) {
            return self::ymd((int) $match[1], (int) $match[2], (int) $match[3]);
        }

        return null;
    }

    private static function ymd(int $year, int $month, int $day): ?string
    {
        if (!checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    private static function parseStoredTimestamp(string $raw): ?DateTimeImmutable
    {
        $withOffset = self::parseOffsetTimestamp($raw);
        if ($withOffset !== null) {
            return $withOffset;
        }

        return self::parseNaiveTimestamp($raw, self::storageTimezone());
    }

    private static function parseUserTimestamp(string $raw): ?DateTimeImmutable
    {
        $withOffset = self::parseOffsetTimestamp($raw);
        if ($withOffset !== null) {
            return $withOffset;
        }

        $parts = self::splitDateAndTime($raw);
        if ($parts['time'] === '') {
            return null;
        }

        $date = self::parseDatePart($parts['date']);
        $time = self::normalizeTime($parts['time']);
        if ($date === null || $time === null) {
            return null;
        }

        $dt = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $date . ' ' . $time,
            self::storageTimezone()
        );

        return $dt instanceof DateTimeImmutable ? $dt : null;
    }

    private static function parseOffsetTimestamp(string $raw): ?DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(Z|[+-]\d{2}:?\d{2})$/', $raw) !== 1) {
            return null;
        }

        try {
            return new DateTimeImmutable(str_replace(' ', 'T', $raw));
        } catch (Exception) {
            return null;
        }
    }

    private static function parseNaiveTimestamp(string $raw, DateTimeZone $zone): ?DateTimeImmutable
    {
        $parts = self::splitDateAndTime($raw);
        if ($parts['time'] === '') {
            return null;
        }

        $date = self::parseDatePart($parts['date']);
        $time = self::normalizeTime($parts['time']);
        if ($date === null || $time === null) {
            return null;
        }

        $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date . ' ' . $time, $zone);

        return $dt instanceof DateTimeImmutable ? $dt : null;
    }

    private static function normalizeTime(string $time): ?string
    {
        $time = trim($time);
        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?(?:\.\d+)?$/', $time, $match) !== 1) {
            return null;
        }

        $hour = (int) $match[1];
        $minute = (int) $match[2];
        $second = isset($match[3]) ? (int) $match[3] : 0;
        if ($hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }

        return sprintf('%02d:%02d:%02d', $hour, $minute, $second);
    }

    private static function resolveTimezone(?string $displayTimezone): DateTimeZone
    {
        $name = $displayTimezone !== null && trim($displayTimezone) !== ''
            ? trim($displayTimezone)
            : self::displayTimezone();

        try {
            return new DateTimeZone($name);
        } catch (Exception) {
            return new DateTimeZone(self::DEFAULT_TIMEZONE);
        }
    }

    private static function storageTimezone(): DateTimeZone
    {
        $name = date_default_timezone_get();
        if ($name === '') {
            $name = self::DEFAULT_TIMEZONE;
        }

        return new DateTimeZone($name);
    }

    private static function isZeroDate(string $raw): bool
    {
        return str_starts_with($raw, '0000-00-00');
    }
}
