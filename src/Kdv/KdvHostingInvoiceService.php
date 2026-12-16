<?php
declare(strict_types=1);

/**
 * Hosting-/Lizenz-Rechnungen eines KDV-Kunden aus der Betreiber-Buchhaltung.
 *
 * Quelle: CRM-Belege (dg_vouchers) am verknüpften contact_id — kein neues Rechnungsmodul.
 *
 * Kennzeichnung: Es gibt (noch) kein festes Beleg-Flag „Hosting/Lizenz“.
 * Heuristik (KB8): Treffer, wenn in Rechnungsnummer, Beschreibung oder Notiz eines der
 * Stichworte vorkommt (Groß/Klein egal): hosting, host, lizenz, liz, license, licence, saas,
 * abo, abonnement, subscription, nutzungsgebühr, mietgebühr.
 * Nur Ausgangsrechnungen (document_kind Rechnung/Abschlag/Schluss, income, kein Entwurf).
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB8
 */
final class KdvHostingInvoiceService
{
    public const LIMIT = 50;

    /** @var list<string> */
    public const HEURISTIC_NEEDLES = [
        'hosting',
        'host',
        'lizenz',
        'liz',
        'license',
        'licence',
        'saas',
        'abo',
        'abonnement',
        'subscription',
        'nutzungsgebühr',
        'mietgebühr',
    ];

    /** @var (callable(int, int): list<array<string, mixed>>)|null */
    private static $listLoaderForTests = null;

    /**
     * @param (callable(int, int): list<array<string, mixed>>)|null $loader
     */
    public static function useListLoaderForTests(?callable $loader): void
    {
        self::$listLoaderForTests = $loader;
    }

    /**
     * Ob Textfelder auf Hosting/Lizenz hindeuten.
     *
     * @param array<string, mixed> $voucher
     */
    public static function matchesHostingOrLicense(array $voucher): bool
    {
        $haystack = mb_strtolower(trim(implode(' ', [
            (string) ($voucher['invoice_number'] ?? ''),
            (string) ($voucher['description'] ?? ''),
            (string) ($voucher['notes'] ?? ''),
        ])));
        if ($haystack === '') {
            return false;
        }

        foreach (self::HEURISTIC_NEEDLES as $needle) {
            if ($needle !== '' && mb_strpos($haystack, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vereinfachter Zahlungsstatus für Anzeige / spätere Auto-Sperre.
     *
     * @return 'open'|'partial'|'paid'
     */
    public static function paymentBucket(string $paymentStatus): string
    {
        $status = VoucherPaymentStatus::sanitize($paymentStatus);
        if ($status === VoucherPaymentStatus::PARTIAL) {
            return 'partial';
        }
        if (VoucherPaymentStatus::isSettled($status)) {
            return 'paid';
        }
        // open + direct_debit (Lastschrift ausstehend) = noch nicht bezahlt
        return 'open';
    }

    public static function paymentBucketLabel(string $paymentStatus): string
    {
        return match (self::paymentBucket($paymentStatus)) {
            'partial' => 'Teilweise bezahlt',
            'paid' => 'Bezahlt',
            default => 'Offen',
        };
    }

    public static function paymentBucketBadgeClass(string $paymentStatus): string
    {
        return match (self::paymentBucket($paymentStatus)) {
            'paid' => 'dg-badge--ok',
            'partial' => 'dg-badge--pending',
            default => 'dg-badge--muted',
        };
    }

    /**
     * Filtert und mappt Roh-Belege auf Panel-Zeilen.
     *
     * @param list<array<string, mixed>> $vouchers
     * @return list<array{
     *   id: int,
     *   voucher_date: string,
     *   invoice_number: string,
     *   reference: string,
     *   gross_amount: float,
     *   amount_label: string,
     *   payment_status: string,
     *   payment_bucket: string,
     *   payment_label: string,
     *   payment_badge_class: string,
     *   open_url: string
     * }>
     */
    public static function mapHostingRows(array $vouchers): array
    {
        $rows = [];
        foreach ($vouchers as $voucher) {
            if (!is_array($voucher) || !self::matchesHostingOrLicense($voucher)) {
                continue;
            }
            $id = (int) ($voucher['id'] ?? 0);
            $number = trim((string) ($voucher['invoice_number'] ?? ''));
            $desc = trim((string) ($voucher['description'] ?? ''));
            $reference = $number !== '' ? $number : ($desc !== '' ? $desc : ($id > 0 ? '#' . $id : '—'));
            $gross = round((float) ($voucher['gross_amount'] ?? 0), 2);
            $status = (string) ($voucher['payment_status'] ?? VoucherPaymentStatus::OPEN);
            $rows[] = [
                'id' => $id,
                'voucher_date' => (string) ($voucher['voucher_date'] ?? ''),
                'invoice_number' => $number !== '' ? $number : '—',
                'reference' => $reference,
                'gross_amount' => $gross,
                'amount_label' => number_format($gross, 2, ',', '.') . ' €',
                'payment_status' => $status,
                'payment_bucket' => self::paymentBucket($status),
                'payment_label' => self::paymentBucketLabel($status),
                'payment_badge_class' => self::paymentBucketBadgeClass($status),
                'open_url' => $id > 0
                    ? '/app?page=buchhaltung-beleg-form&action=edit&id=' . $id
                    : '',
            ];
        }

        return $rows;
    }

    /**
     * Hosting-/Lizenz-Rechnungen am CRM-Kontakt (Betreiber-DB).
     *
     * @return list<array<string, mixed>>
     */
    public static function listForContact(int $contactId, int $limit = self::LIMIT): array
    {
        $contactId = max(0, $contactId);
        $limit = max(1, min(200, $limit));
        if ($contactId <= 0) {
            return [];
        }

        if (self::$listLoaderForTests !== null) {
            $raw = (self::$listLoaderForTests)($contactId, $limit);
            return self::mapHostingRows(is_array($raw) ? $raw : []);
        }

        if (!class_exists('Database', false) || !Database::isConfigured()) {
            return [];
        }

        $list = VoucherRepository::list([
            'contact_id' => $contactId,
            'voucher_types' => ['income'],
            'document_kinds' => [
                VoucherDocumentKind::PARTIAL_INVOICE,
                VoucherDocumentKind::INVOICE,
                VoucherDocumentKind::FINAL_INVOICE,
            ],
            'draft' => '0',
            'page' => 1,
            'per_page' => (string) max($limit * 2, 50),
        ]);
        $items = is_array($list['items'] ?? null) ? $list['items'] : [];
        $mapped = self::mapHostingRows($items);

        return array_slice($mapped, 0, $limit);
    }

    /**
     * @param array<string, mixed> $customer KDV-Kundenzeile mit contact_id
     * @return list<array<string, mixed>>
     */
    public static function listForCustomer(array $customer, int $limit = self::LIMIT): array
    {
        $contactId = (int) ($customer['contact_id'] ?? 0);

        return self::listForContact($contactId, $limit);
    }

    /** Noch nicht vollständig bezahlt (für KB9-Zähler). */
    public static function isUnpaidRow(array $row): bool
    {
        $bucket = (string) ($row['payment_bucket'] ?? self::paymentBucket((string) ($row['payment_status'] ?? '')));

        return $bucket === 'open' || $bucket === 'partial';
    }

    /**
     * Anzahl noch nicht vollständig bezahlter Hosting-/Lizenz-Rechnungen.
     *
     * @param list<array<string, mixed>>|null $rows optional bereits geladene Panel-Zeilen
     */
    public static function countUnpaidForContact(int $contactId, ?array $rows = null): int
    {
        $list = $rows ?? self::listForContact($contactId);
        $n = 0;
        foreach ($list as $row) {
            if (is_array($row) && self::isUnpaidRow($row)) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * @param array<string, mixed> $customer
     * @param list<array<string, mixed>>|null $rows
     */
    public static function countUnpaidForCustomer(array $customer, ?array $rows = null): int
    {
        $contactId = (int) ($customer['contact_id'] ?? 0);
        if ($contactId <= 0) {
            return 0;
        }

        return self::countUnpaidForContact($contactId, $rows);
    }
}
