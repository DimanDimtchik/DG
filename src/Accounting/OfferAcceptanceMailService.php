<?php
declare(strict_types=1);

/**
 * Antwort auf Angebots-Mail → Auftragsbestätigung + Annahme-Vermerk.
 */
final class OfferAcceptanceMailService
{
    /**
     * Nach Inbound: wenn Antwort auf Angebots-Mail, AB anlegen (einmalig).
     *
     * @return array{ok: bool, created_voucher_id?: int, reason?: string}
     */
    public static function processInboundMailLog(int $inboundLogId): array
    {
        if (!Database::isConfigured() || $inboundLogId < 1) {
            return ['ok' => false, 'reason' => 'unavailable'];
        }

        $inbound = MailLogRepository::findById($inboundLogId);
        if ($inbound === null || ($inbound['direction'] ?? '') !== 'in') {
            return ['ok' => false, 'reason' => 'not_inbound'];
        }

        $inReplyTo = MailLogRepository::normalizeMessageId((string) ($inbound['in_reply_to'] ?? ''));
        if ($inReplyTo === '') {
            $inReplyTo = self::extractInReplyToFromArchive((string) ($inbound['storage_path'] ?? ''));
        }
        if ($inReplyTo === '') {
            return ['ok' => false, 'reason' => 'no_in_reply_to'];
        }

        $outbound = MailLogRepository::findOutboundByMessageId($inReplyTo);
        if ($outbound === null) {
            $refs = self::normalizeMessageIdList((string) ($inbound['references_header'] ?? ''));
            foreach ($refs as $ref) {
                $outbound = MailLogRepository::findOutboundByMessageId($ref);
                if ($outbound !== null) {
                    break;
                }
            }
        }
        if ($outbound === null) {
            return ['ok' => false, 'reason' => 'outbound_not_found'];
        }

        $offerId = (int) ($outbound['voucher_id'] ?? 0);
        if ($offerId < 1) {
            return ['ok' => false, 'reason' => 'no_voucher_on_mail'];
        }

        $offer = VoucherRepository::findById($offerId);
        if ($offer === null) {
            return ['ok' => false, 'reason' => 'offer_missing'];
        }
        if (VoucherDocumentKind::sanitize((string) ($offer['document_kind'] ?? '')) !== VoucherDocumentKind::OFFER) {
            return ['ok' => false, 'reason' => 'not_offer'];
        }
        $offerStatus = VoucherDocumentStatus::sanitize((string) ($offer['document_status'] ?? ''));
        if (VoucherDocumentStatus::isClosed($offerStatus)) {
            return ['ok' => false, 'reason' => 'offer_closed'];
        }

        if (self::looksLikeRejection((string) ($inbound['subject'] ?? ''), (string) ($inbound['body_preview'] ?? ''))) {
            return ['ok' => false, 'reason' => 'rejection'];
        }

        $existingId = self::existingOrderConfirmationId($offerId);
        if ($existingId > 0) {
            self::applyPlanning($existingId, null);

            return ['ok' => false, 'reason' => 'ab_exists'];
        }

        $acceptance = [
            'channel' => 'mail',
            'at' => date('c'),
            'by_email' => trim((string) ($inbound['from_address'] ?? '')),
            'by_name' => trim((string) ($inbound['from_name'] ?? '')),
            'mail_log_id' => $inboundLogId,
            'outbound_mail_log_id' => (int) ($outbound['id'] ?? 0),
        ];

        try {
            $abId = self::createOrderConfirmation($offerId, $acceptance, null, '[Auto] Auftragsbestätigung aus E-Mail-Antwort #' . $inboundLogId);

            // Angebot immer auf „angenommen“ (auch aus Entwurf — Mail-Antwort = Annahme)
            try {
                $current = VoucherDocumentStatus::sanitize((string) ($offer['document_status'] ?? ''));
                if ($current !== VoucherDocumentStatus::CANCELLED
                    && $current !== VoucherDocumentStatus::EXPIRED
                    && $current !== VoucherDocumentStatus::ACCEPTED
                ) {
                    VoucherRepository::updateDocumentStatus($offerId, VoucherDocumentStatus::ACCEPTED, null, 'mail_acceptance');
                }
            } catch (Throwable) {
            }

            MailLogRepository::setVoucherId($inboundLogId, $abId);
            self::applyPlanning($abId, null);

            return ['ok' => true, 'created_voucher_id' => $abId];
        } catch (Throwable $e) {
            return ['ok' => false, 'reason' => 'save_failed:' . $e->getMessage()];
        }
    }

    /**
     * Annahme im CRM: Auftragsbestätigung falls sie fehlt, Kopf und Planung.
     * Bucht nicht und ändert den Rechnungsstatus nicht.
     *
     * @return array{ok: bool, confirmation_id: int, created: bool, job_id: int, fulfillment_status: string}
     */
    public static function completeCrmAcceptance(int $offerId, ?int $userId = null): array
    {
        $empty = [
            'ok' => false,
            'confirmation_id' => 0,
            'created' => false,
            'job_id' => 0,
            'fulfillment_status' => '',
        ];
        if (!Database::isConfigured() || $offerId < 1) {
            return $empty;
        }

        try {
            $offer = VoucherRepository::findById($offerId);
            if ($offer === null) {
                return $empty;
            }
            if (VoucherDocumentKind::sanitize((string) ($offer['document_kind'] ?? '')) !== VoucherDocumentKind::OFFER) {
                return $empty;
            }
            $offerStatus = VoucherDocumentStatus::sanitize((string) ($offer['document_status'] ?? ''));
            if ($offerStatus !== VoucherDocumentStatus::ACCEPTED) {
                return $empty;
            }

            $existingId = self::existingOrderConfirmationId($offerId);
            $created = false;
            if ($existingId < 1) {
                $acceptance = [
                    'channel' => 'crm',
                    'at' => date('c'),
                    'by_email' => '',
                    'by_name' => '',
                    'mail_log_id' => 0,
                    'outbound_mail_log_id' => 0,
                ];
                $existingId = self::createOrderConfirmation(
                    $offerId,
                    $acceptance,
                    $userId,
                    '[Auto] Auftragsbestätigung aus der Annahme im CRM'
                );
                $created = true;
            }

            $job = self::applyPlanning($existingId > 0 ? $existingId : $offerId, $userId);

            return [
                'ok' => $existingId > 0,
                'confirmation_id' => $existingId,
                'created' => $created,
                'job_id' => (int) ($job['id'] ?? 0),
                'fulfillment_status' => (string) ($job['fulfillment_status'] ?? ''),
            ];
        } catch (Throwable) {
            return $empty;
        }
    }

    /**
     * @param array<string, mixed> $acceptance
     */
    private static function createOrderConfirmation(int $offerId, array $acceptance, ?int $userId, string $note): int
    {
        $form = VoucherDocumentChain::prefillFollowUp($offerId, VoucherDocumentKind::ORDER_CONFIRMATION);
        $form['document_status'] = VoucherDocumentStatus::defaultForKind(VoucherDocumentKind::ORDER_CONFIRMATION);
        $form['document_acceptance'] = $acceptance;
        $form['notes'] = trim((string) ($form['notes'] ?? ''));
        $form['notes'] = $form['notes'] !== '' ? $form['notes'] . "\n" . $note : $note;

        $abId = VoucherRepository::save($form, null, $userId);
        VoucherRepository::updateDocumentAcceptance($abId, $acceptance);

        return $abId;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function applyPlanning(int $voucherId, ?int $userId): ?array
    {
        if (!class_exists('OrderJobService') || $voucherId < 1) {
            return null;
        }

        try {
            return OrderJobService::applyAcceptedOfferPlanning($voucherId, $userId);
        } catch (Throwable) {
            return null;
        }
    }

    public static function existingOrderConfirmationId(int $offerId): int
    {
        foreach (VoucherDocumentChain::chainDocuments($offerId) as $doc) {
            if ((string) ($doc['document_kind'] ?? '') !== VoucherDocumentKind::ORDER_CONFIRMATION) {
                continue;
            }
            if (!empty($doc['is_draft'])) {
                continue;
            }

            return (int) ($doc['id'] ?? 0);
        }

        return 0;
    }

    public static function looksLikeRejection(string $subject, string $body): bool
    {
        $hay = mb_strtolower($subject . ' ' . $body);
        foreach (['ablehnung', 'lehne ab', 'nicht annehmen', 'stornieren', 'widerruf', 'kein interesse', 'absage'] as $needle) {
            if (str_contains($hay, $needle)) {
                return true;
            }
        }

        return false;
    }

    public static function normalizeMessageId(string $raw): string
    {
        return MailLogRepository::normalizeMessageId($raw);
    }

    /**
     * @return list<string>
     */
    public static function normalizeMessageIdList(string $raw): array
    {
        if ($raw === '') {
            return [];
        }
        preg_match_all('/<([^>]+)>/', $raw, $m);
        if (($m[1] ?? []) !== []) {
            return array_values(array_unique(array_map(
                static fn (string $id): string => MailLogRepository::normalizeMessageId($id),
                $m[1]
            )));
        }
        $parts = preg_split('/\s+/', $raw) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $n = MailLogRepository::normalizeMessageId($p);
            if ($n !== '') {
                $out[] = $n;
            }
        }

        return array_values(array_unique($out));
    }

    private static function extractInReplyToFromArchive(string $storagePath): string
    {
        if ($storagePath === '' || !is_readable($storagePath)) {
            try {
                $full = MailArchiveStorage::absolutePath($storagePath);
            } catch (InvalidArgumentException) {
                return '';
            }
            if (!is_readable($full)) {
                return '';
            }
            $storagePath = $full;
        }
        $raw = (string) file_get_contents($storagePath);
        if ($raw === '') {
            return '';
        }
        if (preg_match('/^In-Reply-To:\s*(.+)$/mi', $raw, $m)) {
            return MailLogRepository::normalizeMessageId(trim($m[1]));
        }

        return '';
    }
}
