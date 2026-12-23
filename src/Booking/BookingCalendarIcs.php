<?php
declare(strict_types=1);

/**
 * Termindatei (.ics) für Buchungsmails.
 */
final class BookingCalendarIcs
{
    public const MIME_REQUEST = 'text/calendar; charset=UTF-8; method=REQUEST';
    public const MIME_CANCEL = 'text/calendar; charset=UTF-8; method=CANCEL';

    /**
     * @param array<string, mixed> $overrides title, location, duration_minutes, timezone
     * @return list<array{filename: string, content: string, mime: string}>
     */
    public static function attachmentFor(Booking $booking, bool $cancelled, array $overrides = []): array
    {
        $ics = self::render($booking, $cancelled, $overrides);
        if ($ics === '') {
            return [];
        }

        return [[
            'filename' => self::filename($booking),
            'content' => $ics,
            'mime' => $cancelled ? self::MIME_CANCEL : self::MIME_REQUEST,
        ]];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    public static function render(Booking $booking, bool $cancelled, array $overrides = []): string
    {
        $start = self::startAt($booking->slotDatetime, self::timezoneName($overrides));
        if ($start === null) {
            return '';
        }

        $duration = self::durationMinutes($booking, $overrides);
        $end = $start->modify('+' . $duration . ' minutes');
        $title = self::title($booking, $overrides);
        $location = self::location($overrides);
        $uid = self::uid($booking);
        $stamp = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Ymd\THis\Z');
        $method = $cancelled ? 'CANCEL' : 'REQUEST';
        $status = $cancelled ? 'CANCELLED' : 'CONFIRMED';
        $sequence = $cancelled ? '1' : '0';

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//DG CRM//Kalender//DE',
            'CALSCALE:GREGORIAN',
            'METHOD:' . $method,
            'BEGIN:VEVENT',
            'UID:' . $uid,
            'DTSTAMP:' . $stamp,
            'DTSTART:' . $start->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z'),
            'DTEND:' . $end->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z'),
            'SUMMARY:' . self::escape($title),
            'STATUS:' . $status,
            'SEQUENCE:' . $sequence,
            'TRANSP:OPAQUE',
        ];

        if ($location !== '') {
            $lines[] = 'LOCATION:' . self::escape($location);
        }

        $organizer = self::organizerLine();
        if ($organizer !== '') {
            $lines[] = $organizer;
        }

        $description = self::description($booking, $cancelled);
        if ($description !== '') {
            $lines[] = 'DESCRIPTION:' . self::escape($description);
        }

        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        $folded = [];
        foreach ($lines as $line) {
            $folded[] = self::fold($line);
        }

        return implode("\r\n", $folded) . "\r\n";
    }

    public static function filename(Booking $booking): string
    {
        $code = preg_replace('/[^A-Za-z0-9._-]+/', '-', $booking->publicCode()) ?? '';
        $code = trim($code, '-');
        if ($code === '') {
            $code = (string) max(0, $booking->id);
        }

        return 'termin-' . $code . '.ics';
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private static function timezoneName(array $overrides): string
    {
        $override = trim((string) ($overrides['timezone'] ?? ''));
        if ($override !== '' && in_array($override, timezone_identifiers_list(), true)) {
            return $override;
        }

        $display = DateDisplay::displayTimezone();
        if ($display !== '' && in_array($display, timezone_identifiers_list(), true)) {
            return $display;
        }

        return 'Europe/Berlin';
    }

    private static function startAt(string $slotDatetime, string $timezone): ?DateTimeImmutable
    {
        $slotDatetime = trim($slotDatetime);
        if ($slotDatetime === '') {
            return null;
        }

        try {
            $tz = new DateTimeZone($timezone);
            $parsed = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $slotDatetime, $tz);
            if ($parsed instanceof DateTimeImmutable) {
                return $parsed;
            }

            return new DateTimeImmutable($slotDatetime, $tz);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private static function durationMinutes(Booking $booking, array $overrides): int
    {
        if (isset($overrides['duration_minutes'])) {
            $minutes = (int) $overrides['duration_minutes'];
            if ($minutes > 0) {
                return $minutes;
            }
        }

        return BookingSlotService::resolveDurationMinutes($booking->articleId);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private static function title(Booking $booking, array $overrides): string
    {
        if (array_key_exists('title', $overrides)) {
            $title = trim((string) $overrides['title']);
            if ($title !== '') {
                return $title;
            }
        }

        $articleTitle = '';
        if ($booking->articleId > 0) {
            $articleTitle = trim(CalendarArticleRepository::title($booking->articleId));
        }
        if ($articleTitle !== '') {
            return $articleTitle;
        }

        return 'Termin';
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private static function location(array $overrides): string
    {
        if (array_key_exists('location', $overrides)) {
            return trim((string) $overrides['location']);
        }

        $company = CompanySettings::config();
        $parts = array_filter([
            trim((string) ($company['street'] ?? '')),
            trim(trim((string) ($company['postal'] ?? '')) . ' ' . trim((string) ($company['city'] ?? ''))),
        ], static fn (string $part): bool => $part !== '');

        return implode(', ', $parts);
    }

    private static function uid(Booking $booking): string
    {
        $host = 'dg-crm';
        $email = CompanySettings::mailEmail();
        if ($email !== '' && str_contains($email, '@')) {
            $domain = strtolower(trim(substr(strrchr($email, '@') ?: '', 1)));
            if ($domain !== '' && preg_match('/^[a-z0-9.-]+$/', $domain) === 1) {
                $host = $domain;
            }
        }

        $id = $booking->id > 0 ? (string) $booking->id : preg_replace('/[^A-Za-z0-9._-]+/', '', $booking->publicCode());
        if ($id === null || $id === '') {
            $id = '0';
        }

        return 'booking-' . $id . '@' . $host;
    }

    private static function organizerLine(): string
    {
        $email = CompanySettings::mailEmail();
        if ($email === '') {
            return '';
        }

        $name = CompanySettings::displayName();
        if ($name === '') {
            return 'ORGANIZER:mailto:' . $email;
        }

        return 'ORGANIZER;CN=' . self::escapeParam($name) . ':mailto:' . $email;
    }

    private static function description(Booking $booking, bool $cancelled): string
    {
        $code = $booking->publicCode();
        if ($cancelled) {
            return 'Termin abgesagt. Buchungsnummer: ' . $code;
        }

        return 'Buchungsnummer: ' . $code;
    }

    private static function escape(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return str_replace(
            ['\\', ';', ',', "\n"],
            ['\\\\', '\\;', '\\,', '\\n'],
            $value
        );
    }

    private static function escapeParam(string $value): string
    {
        $value = str_replace(['"', "\r", "\n"], '', $value);
        if (str_contains($value, ',') || str_contains($value, ';') || str_contains($value, ':')) {
            return '"' . $value . '"';
        }

        return $value;
    }

    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $out = '';
        $remaining = $line;
        $first = true;
        while ($remaining !== '') {
            $limit = $first ? 75 : 74;
            $chunk = substr($remaining, 0, $limit);
            while ($chunk !== '' && (ord($chunk[strlen($chunk) - 1]) & 0xC0) === 0x80) {
                $chunk = substr($chunk, 0, -1);
            }
            if ($chunk === '') {
                $chunk = substr($remaining, 0, 1);
            }
            $out .= ($first ? '' : "\r\n ") . $chunk;
            $remaining = substr($remaining, strlen($chunk));
            $first = false;
        }

        return $out;
    }
}
