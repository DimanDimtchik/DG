<?php
declare(strict_types=1);

/**
 * MF4c — Push an Mitarbeiter-App bei HR-Entscheidung zu Abwesenheit.
 * Nur eigener Kontakt · app_id=mitarbeiter · Endnutzer-Texte ohne Plan-Codes.
 */
final class MobileStaffPushNotifier
{
    /**
     * Nach HR-Freigabe/Ablehnung (Statuswechsel beantragt → genehmigt/abgelehnt).
     *
     * @param array<string, mixed> $absenceRow Zeile vor/nach Entscheidung (contact_id, type, date_from, date_to, …)
     */
    public static function afterHrDecision(array $absenceRow, string $fromStatus, string $toStatus): void
    {
        if (!Database::isConfigured()) {
            return;
        }
        try {
            $from = strtolower(trim($fromStatus));
            $to = strtolower(trim($toStatus));
            if ($from !== 'requested' || !in_array($to, ['approved', 'rejected'], true)) {
                return;
            }
            $contactId = (int) ($absenceRow['contact_id'] ?? 0);
            if ($contactId < 1) {
                return;
            }
            $devices = MobilePushDeviceRepository::enabledForContact($contactId, 'mitarbeiter');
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
            $msg = self::messageFor($absenceRow, $to);
            if ($msg === null) {
                return;
            }
            MobilePushService::sendToTokens(
                $tokens,
                $msg['title'],
                $msg['body'],
                [
                    'absence_id' => (string) (int) ($absenceRow['id'] ?? 0),
                    'event' => $msg['event'],
                ]
            );
        } catch (Throwable $e) {
            error_log('DG CRM MobileStaffPushNotifier: ' . $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $absenceRow
     * @return array{title: string, body: string, event: string}|null
     */
    public static function messageFor(array $absenceRow, string $status): ?array
    {
        $status = strtolower(trim($status));
        $type = (string) ($absenceRow['type'] ?? '');
        $typeLabel = class_exists('TimeAbsenceService')
            ? TimeAbsenceService::typeLabel($type)
            : $type;
        if ($typeLabel === '') {
            $typeLabel = 'Abwesenheit';
        }
        $range = self::formatDateRange(
            (string) ($absenceRow['date_from'] ?? ''),
            (string) ($absenceRow['date_to'] ?? '')
        );
        $span = $range !== '' ? ($typeLabel . ', ' . $range) : $typeLabel;

        if ($status === 'approved') {
            return [
                'title' => 'Abwesenheit genehmigt',
                'body' => 'Ihr Antrag (' . $span . ') wurde genehmigt.',
                'event' => 'absence_approved',
            ];
        }
        if ($status === 'rejected') {
            return [
                'title' => 'Abwesenheit abgelehnt',
                'body' => 'Ihr Antrag (' . $span . ') wurde abgelehnt.',
                'event' => 'absence_rejected',
            ];
        }

        return null;
    }

    private static function formatDateRange(string $from, string $to): string
    {
        $from = trim($from);
        $to = trim($to);
        $a = self::formatDeDate($from);
        $b = self::formatDeDate($to);
        if ($a === '' && $b === '') {
            return '';
        }
        if ($a !== '' && ($b === '' || $a === $b)) {
            return $a;
        }
        if ($a === '') {
            return $b;
        }

        return $a . '–' . $b;
    }

    private static function formatDeDate(string $ymd): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $ymd, $m)) {
            return '';
        }

        return $m[3] . '.' . $m[2] . '.' . $m[1];
    }
}
