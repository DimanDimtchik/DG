<?php
declare(strict_types=1);

/**
 * M1d — Push bei Kalender-Buchungsänderungen (Kunden-App).
 * Endnutzer-Texte ohne Plan-Codes.
 */
final class MobilePushNotifier
{
    /** @var list<string> */
    private const CANCELLED_STATUSES = ['storniert', 'cancelled', 'canceled', 'cancel'];

    public static function afterSave(?Booking $before, Booking $after): void
    {
        if (!Database::isConfigured()) {
            return;
        }
        try {
            $email = strtolower(trim($after->customerEmail));
            if ($email === '') {
                return;
            }
            $contactId = self::contactIdForEmail($email);
            if ($contactId < 1) {
                return;
            }
            $devices = MobilePushDeviceRepository::enabledForContact($contactId, 'kalender');
            if ($devices === []) {
                return;
            }
            $tokens = [];
            foreach ($devices as $row) {
                $tok = trim((string) ($row['device_token'] ?? ''));
                if ($tok !== '') {
                    $tokens[] = $tok;
                }
            }
            if ($tokens === []) {
                return;
            }

            $msg = self::messageFor($before, $after);
            if ($msg === null) {
                return;
            }
            MobilePushService::sendToTokens(
                $tokens,
                $msg['title'],
                $msg['body'],
                [
                    'booking_id' => (string) $after->id,
                    'event' => $msg['event'],
                ]
            );
        } catch (Throwable $e) {
            error_log('DG CRM MobilePushNotifier: ' . $e->getMessage());
        }
    }

    /**
     * @return array{title: string, body: string, event: string}|null
     */
    private static function messageFor(?Booking $before, Booking $after): ?array
    {
        $slot = self::formatSlot($after->slotDatetime);
        if ($before === null) {
            if (self::isCancelled($after->status)) {
                return null;
            }

            return [
                'title' => 'Termin bestätigt',
                'body' => $slot !== '' ? ('Ihr Termin am ' . $slot . ' ist gebucht.') : 'Ihr Termin ist gebucht.',
                'event' => 'booking_confirmed',
            ];
        }
        if (!self::isCancelled($before->status) && self::isCancelled($after->status)) {
            return [
                'title' => 'Termin storniert',
                'body' => $slot !== '' ? ('Der Termin am ' . $slot . ' wurde storniert.') : 'Ihr Termin wurde storniert.',
                'event' => 'booking_cancelled',
            ];
        }
        if (
            !self::isCancelled($after->status)
            && trim($before->slotDatetime) !== trim($after->slotDatetime)
        ) {
            return [
                'title' => 'Termin umgebucht',
                'body' => $slot !== '' ? ('Neuer Termin: ' . $slot . '.') : 'Ihr Termin wurde verschoben.',
                'event' => 'booking_rescheduled',
            ];
        }

        return null;
    }

    private static function isCancelled(string $status): bool
    {
        $s = strtolower(trim($status));

        return in_array($s, self::CANCELLED_STATUSES, true);
    }

    private static function formatSlot(string $slot): string
    {
        $slot = trim($slot);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})\s+(\d{2}):(\d{2})/', $slot, $m)) {
            return $m[3] . '.' . $m[2] . '.' . $m[1] . ' um ' . $m[4] . ':' . $m[5] . ' Uhr';
        }

        return $slot;
    }

    private static function contactIdForEmail(string $email): int
    {
        $acc = MobileCustomerAccountRepository::findByEmail($email);
        if ($acc !== null) {
            return (int) ($acc['contact_id'] ?? 0);
        }
        // Fallback: Kontakt mit gleicher E-Mail (CRM-Buchung ohne App-Konto → kein Push)
        return 0;
    }
}
