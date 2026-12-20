<?php
declare(strict_types=1);

/**
 * Einsatz am Bearbeitungskopf.
 * Termin und Person kommen aus dem Terminkalender. Der Kalender bleibt die Quelle.
 * Abwesenheit derselben Person am Einsatztag ist ein Hinweis.
 * Dieser Dienst legt keinen Termin an, ändert keine Buchung und schreibt keine Abwesenheit um.
 */
final class OrderJobDispatchService
{
    /** @var list<string> */
    private const CANCELLED = ['storniert', 'cancelled', 'canceled', 'cancel'];

    public static function moduleOn(): bool
    {
        try {
            return OrderFulfillmentSettings::moduleEnabled('dispatch');
        } catch (Throwable) {
            return false;
        }
    }

    public const ABSENCE_HINT = 'Person ist an diesem Tag abwesend. Der Termin bleibt.';

    /**
     * Termine des Kunden am Vorgang. Ohne Kundenkontakt keine Zeile.
     * Abwesenheit derselben Person am Tag bleibt ein Hinweis. Der Termin bleibt.
     *
     * @return list<array{
     *   id: int,
     *   slot: string,
     *   slot_label: string,
     *   employee_id: int,
     *   person: string,
     *   status: string,
     *   status_label: string,
     *   customer_name: string,
     *   absence_hint: string
     * }>
     */
    public static function listForJob(int $jobId): array
    {
        if ($jobId < 1 || !Database::isConfigured()) {
            return [];
        }

        $contact = self::contactForJob($jobId);
        if ($contact === null) {
            return [];
        }

        $emails = self::contactEmails($contact);
        $phones = self::contactPhones($contact);
        $names = self::contactNames($contact);
        $bookings = BookingRepository::listForCustomerLookup($emails);
        $out = [];
        foreach ($bookings as $booking) {
            if (self::isCancelled($booking->status)) {
                continue;
            }
            if (!self::bookingBelongsToContact($booking, $emails, $phones, $names)) {
                continue;
            }
            $person = self::employeeName($booking->employeeId);
            $out[] = [
                'id' => $booking->id,
                'slot' => $booking->slotDatetime,
                'slot_label' => $booking->slotFormatted(),
                'employee_id' => $booking->employeeId,
                'person' => $person !== '' ? $person : '—',
                'status' => $booking->status,
                'status_label' => $booking->statusLabel(),
                'customer_name' => $booking->customerName,
                'absence_hint' => self::absenceHint($booking->employeeId, $booking->slotDatetime),
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function contactForJob(int $jobId): ?array
    {
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT c.id, c.email, c.email_2, c.phone_1, c.phone_2,
                        c.display_name, c.company_name, c.first_name, c.last_name
                 FROM dg_order_jobs j
                 INNER JOIN dg_contacts c ON c.id = j.contact_id
                 WHERE j.id = :id
                 LIMIT 1'
            );
            $stmt->execute(['id' => $jobId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return null;
        }

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $contact
     * @return list<string>
     */
    private static function contactEmails(array $contact): array
    {
        $emails = [];
        foreach (['email', 'email_2'] as $key) {
            $email = strtolower(trim((string) ($contact[$key] ?? '')));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || in_array($email, $emails, true)) {
                continue;
            }
            $emails[] = $email;
        }

        return $emails;
    }

    /**
     * @param array<string, mixed> $contact
     * @return list<string>
     */
    private static function contactPhones(array $contact): array
    {
        $phones = [];
        foreach (['phone_1', 'phone_2'] as $key) {
            $digits = self::phoneDigits((string) ($contact[$key] ?? ''));
            if ($digits === '' || in_array($digits, $phones, true)) {
                continue;
            }
            $phones[] = $digits;
        }

        return $phones;
    }

    /**
     * @param array<string, mixed> $contact
     * @return list<string>
     */
    private static function contactNames(array $contact): array
    {
        $names = [];
        $candidates = [
            (string) ($contact['display_name'] ?? ''),
            (string) ($contact['company_name'] ?? ''),
            trim((string) ($contact['first_name'] ?? '') . ' ' . (string) ($contact['last_name'] ?? '')),
        ];
        foreach ($candidates as $name) {
            $normalized = self::normalizeName($name);
            if ($normalized === '' || in_array($normalized, $names, true)) {
                continue;
            }
            $names[] = $normalized;
        }

        return $names;
    }

    /**
     * @param list<string> $emails
     * @param list<string> $phones
     * @param list<string> $names
     */
    private static function bookingBelongsToContact(Booking $booking, array $emails, array $phones, array $names): bool
    {
        $bookingEmail = strtolower(trim($booking->customerEmail));
        if ($bookingEmail !== '') {
            return in_array($bookingEmail, $emails, true);
        }

        $bookingPhone = self::phoneDigits($booking->customerPhone);
        if ($bookingPhone === '' || !in_array($bookingPhone, $phones, true)) {
            return false;
        }
        if ($names === []) {
            return true;
        }

        return in_array(self::normalizeName($booking->customerName), $names, true);
    }

    private static function isCancelled(string $status): bool
    {
        return in_array(strtolower(trim($status)), self::CANCELLED, true);
    }

    /**
     * Hinweis, wenn dieselbe Person am Kalendertag des Termins abwesend ist.
     * Liest die bestehende Kalenderprüfung. Schreibt weder Termin noch Abwesenheit.
     */
    public static function absenceHint(int $employeeId, string $slotDatetime): string
    {
        if ($employeeId < 1 || !preg_match('/^(\d{4}-\d{2}-\d{2})/', $slotDatetime, $match)) {
            return '';
        }
        if (!class_exists('CalendarStaffRepository')) {
            return '';
        }

        try {
            $absent = CalendarStaffRepository::isEmployeeAbsentOnDate($employeeId, $match[1]);
        } catch (Throwable) {
            return '';
        }

        return $absent ? self::ABSENCE_HINT : '';
    }

    private static function employeeName(int $employeeId): string
    {
        if ($employeeId < 1 || !Database::isConfigured()) {
            return '';
        }
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT name FROM dg_calendar_employees WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $employeeId]);
            $name = $stmt->fetchColumn();
        } catch (Throwable) {
            return '';
        }

        return is_string($name) ? trim($name) : '';
    }

    private static function phoneDigits(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '49') && strlen($digits) > 10) {
            $digits = substr($digits, 2);
        }
        $digits = ltrim($digits, '0');

        return strlen($digits) >= 6 ? $digits : '';
    }

    private static function normalizeName(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = (string) preg_replace('/\s+/u', ' ', $name);

        return trim($name);
    }
}
