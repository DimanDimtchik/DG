<?php
declare(strict_types=1);

/**
 * KDV-Akte Panel „Kommunikation“: Telefonate, Mails, Briefe/Dokumente am CRM-Kontakt.
 *
 * Quelle: Betreiber-CRM am verknüpften contact_id — kein Ticket-System.
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB10
 */
final class KdvContactCommunicationService
{
    public const LIMIT = 50;

    public const EMPTY_LABEL = 'Keine Einträge';

    /** @var (callable(int, int): list<array<string, mixed>>)|null */
    private static $callsLoaderForTests = null;

    /** @var (callable(int, int, ?User): list<array<string, mixed>>)|null */
    private static $mailsLoaderForTests = null;

    /** @var (callable(int, int): list<array<string, mixed>>)|null */
    private static $documentsLoaderForTests = null;

    /**
     * @param (callable(int, int): list<array<string, mixed>>)|null $loader
     */
    public static function useCallsLoaderForTests(?callable $loader): void
    {
        self::$callsLoaderForTests = $loader;
    }

    /**
     * @param (callable(int, int, ?User): list<array<string, mixed>>)|null $loader
     */
    public static function useMailsLoaderForTests(?callable $loader): void
    {
        self::$mailsLoaderForTests = $loader;
    }

    /**
     * @param (callable(int, int): list<array<string, mixed>>)|null $loader
     */
    public static function useDocumentsLoaderForTests(?callable $loader): void
    {
        self::$documentsLoaderForTests = $loader;
    }

    /**
     * @param array<string, mixed> $customer
     * @return array{
     *   contact_id: int,
     *   calls: list<array<string, mixed>>,
     *   mails: list<array<string, mixed>>,
     *   documents: list<array<string, mixed>>
     * }
     */
    public static function buildForCustomer(array $customer, ?User $viewer = null, int $limit = self::LIMIT): array
    {
        $contactId = (int) ($customer['contact_id'] ?? 0);

        return self::buildForContact($contactId, $viewer, $limit);
    }

    /**
     * @return array{
     *   contact_id: int,
     *   calls: list<array<string, mixed>>,
     *   mails: list<array<string, mixed>>,
     *   documents: list<array<string, mixed>>
     * }
     */
    public static function buildForContact(int $contactId, ?User $viewer = null, int $limit = self::LIMIT): array
    {
        $contactId = max(0, $contactId);
        $limit = max(1, min(100, $limit));
        if ($contactId < 1) {
            return [
                'contact_id' => 0,
                'calls' => [],
                'mails' => [],
                'documents' => [],
            ];
        }

        return [
            'contact_id' => $contactId,
            'calls' => self::mapCalls(self::loadCalls($contactId, $limit)),
            'mails' => self::mapMails(self::loadMails($contactId, $limit, $viewer)),
            'documents' => self::mapDocuments(self::loadDocuments($contactId, $limit)),
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function mapCalls(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            $phone = trim((string) ($row['phone_e164'] ?? $row['phone_raw'] ?? ''));
            $phoneDisplay = $phone;
            if ($phone !== '' && class_exists('PhoneNormalizer')) {
                $phoneDisplay = PhoneNormalizer::formatForDisplay($phone);
            }
            $dir = ((string) ($row['direction'] ?? '')) === 'out' ? 'Ausgehend' : 'Eingehend';
            $dur = (int) ($row['duration_sec'] ?? 0);
            $durationLabel = $dur > 0
                ? sprintf('%d:%02d', intdiv($dur, 60), $dur % 60)
                : '—';
            $openUrl = '/app?page=telefon';
            if ($phone !== '') {
                $openUrl .= '&dial=' . rawurlencode($phone);
            }
            $out[] = [
                'id' => $id,
                'started_at' => (string) ($row['started_at'] ?? ''),
                'direction_label' => $dir,
                'phone' => $phoneDisplay !== '' ? $phoneDisplay : '—',
                'status' => (string) ($row['status'] ?? ''),
                'duration_label' => $durationLabel,
                'open_url' => $openUrl,
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function mapMails(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $dir = (string) ($row['direction'] ?? '');
            $dirLabel = $dir === 'out' ? 'Ausgang' : 'Eingang';
            $when = (string) ($row['activity_at'] ?? $row['received_at'] ?? $row['sent_at'] ?? $row['created_at'] ?? '');
            $party = trim((string) ($row['party_display_name'] ?? $row['party_address'] ?? $row['from_address'] ?? ''));
            $out[] = [
                'id' => $id,
                'activity_at' => $when,
                'direction_label' => $dirLabel . (!empty($row['linked']) ? ' · verknüpft' : ''),
                'subject' => (string) ($row['subject'] ?? ''),
                'party' => $party !== '' ? $party : '—',
                'open_url' => '/app?page=post&id=' . $id,
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function mapDocuments(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                $title = trim((string) ($row['subject'] ?? ''));
            }
            if ($title === '') {
                $title = 'Dokument #' . $id;
            }
            $out[] = [
                'id' => $id,
                'date' => (string) ($row['updated_at'] ?? $row['created_at'] ?? ''),
                'title' => $title,
                'status' => (string) ($row['status'] ?? ''),
                'open_url' => '/app?page=dokumentenverfasser-form&action=edit&id=' . $id,
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function loadCalls(int $contactId, int $limit): array
    {
        if (self::$callsLoaderForTests !== null) {
            return (self::$callsLoaderForTests)($contactId, $limit);
        }
        if (!class_exists('CallLogRepository') || !Database::isConfigured()) {
            return [];
        }

        return CallLogRepository::listForContact($contactId, $limit);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function loadMails(int $contactId, int $limit, ?User $viewer): array
    {
        if (self::$mailsLoaderForTests !== null) {
            return (self::$mailsLoaderForTests)($contactId, $limit, $viewer);
        }
        if ($viewer === null || !class_exists('MailLogRepository') || !Database::isConfigured()) {
            return [];
        }
        if (!class_exists('MenuRegistry') || !MenuRegistry::canAccess($viewer, 'post')) {
            return [];
        }
        $boxes = class_exists('MailboxRepository')
            ? MailboxRepository::accessibleForUser($viewer)
            : [];
        $mailboxIds = array_values(array_filter(array_map(
            static fn (array $b): int => (int) ($b['id'] ?? 0),
            is_array($boxes) ? $boxes : []
        )));
        if ($mailboxIds === []) {
            return [];
        }

        return MailLogRepository::listForContact($contactId, $mailboxIds, $limit);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function loadDocuments(int $contactId, int $limit): array
    {
        if (self::$documentsLoaderForTests !== null) {
            return (self::$documentsLoaderForTests)($contactId, $limit);
        }
        if (!class_exists('WriterDocumentRepository') || !Database::isConfigured()) {
            return [];
        }

        return WriterDocumentRepository::listRecent($limit, 0, null, $contactId);
    }
}
