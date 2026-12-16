<?php
declare(strict_types=1);

/**
 * Auto-Sperre bei ≥ N unbezahlten Hosting-/Lizenz-Rechnungen (KDV Betreiber).
 *
 * Nutzt KdvHostingInvoiceService (Heuristik KB8) und KdvLicenseService (Sperre/Lizenz).
 * Manuelle Sperre/Entsperre (KB7) bleibt; andere Sperrgründe werden nicht überschrieben.
 * Auto-Entsperrung nur, wenn der aktuelle Sperrgrund unpaid_invoice ist und der Zähler
 * wieder unter die Schwelle fällt. Kein User-Login-Lockout.
 *
 * Cron: cron.php?job=kdv-unpaid-invoice-block&token=…
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB9
 */
final class KdvUnpaidInvoiceBlockService
{
    public const THRESHOLD = 3;

    public const BLOCK_REASON = 'unpaid_invoice';

    /** @var (callable(): list<array<string, mixed>>)|null */
    private static $listCustomersForTests = null;

    /** @var (callable(array<string, mixed>): int)|null */
    private static $countUnpaidForTests = null;

    /** @var (callable(int, string, ?string, bool): array{ok: bool, error?: string})|null */
    private static $suspendForTests = null;

    /** @var (callable(int, bool): array{ok: bool, error?: string})|null */
    private static $unsuspendForTests = null;

    /** @var (callable(string, ?int, ?string): void)|null */
    private static $auditForTests = null;

    /**
     * Offline-Selftest-Hooks (ohne DB / License-Server).
     *
     * @param (callable(): list<array<string, mixed>>)|null $listCustomers
     * @param (callable(array<string, mixed>): int)|null $countUnpaid
     * @param (callable(int, string, ?string, bool): array{ok: bool, error?: string})|null $suspend
     * @param (callable(int, bool): array{ok: bool, error?: string})|null $unsuspend
     * @param (callable(string, ?int, ?string): void)|null $audit
     */
    public static function useHooksForTests(
        ?callable $listCustomers,
        ?callable $countUnpaid = null,
        ?callable $suspend = null,
        ?callable $unsuspend = null,
        ?callable $audit = null
    ): void {
        self::$listCustomersForTests = $listCustomers;
        self::$countUnpaidForTests = $countUnpaid;
        self::$suspendForTests = $suspend;
        self::$unsuspendForTests = $unsuspend;
        self::$auditForTests = $audit;
    }

    /**
     * Ein Kunde: Zähler → ggf. Auto-Sperre oder Auto-Entsperrung.
     *
     * @param array<string, mixed> $customer
     * @return array{
     *   action: 'blocked'|'unblocked'|'skipped'|'error',
     *   customer_id: int,
     *   unpaid: int,
     *   reason?: string,
     *   error?: string
     * }
     */
    public static function evaluateCustomer(array $customer): array
    {
        $customerId = (int) ($customer['id'] ?? 0);
        $unpaid = self::countUnpaid($customer);
        $base = [
            'customer_id' => $customerId,
            'unpaid' => $unpaid,
        ];

        if ($customerId < 1) {
            return $base + ['action' => 'skipped', 'reason' => 'invalid_id'];
        }

        $status = (string) ($customer['status'] ?? '');
        if ($status === 'gekuendigt') {
            return $base + ['action' => 'skipped', 'reason' => 'cancelled'];
        }

        $contactId = (int) ($customer['contact_id'] ?? 0);
        if ($contactId < 1) {
            return $base + ['action' => 'skipped', 'reason' => 'no_contact'];
        }

        $blocked = $status === 'gesperrt';
        $blockReason = $blocked ? trim((string) ($customer['block_reason'] ?? '')) : '';

        if ($unpaid >= self::THRESHOLD) {
            if ($blocked && $blockReason === self::BLOCK_REASON) {
                return $base + ['action' => 'skipped', 'reason' => 'already_blocked'];
            }
            if ($blocked && $blockReason !== self::BLOCK_REASON) {
                // Manuelle / andere Sperre nicht überschreiben
                return $base + ['action' => 'skipped', 'reason' => 'other_block'];
            }

            $note = 'Automatisch: ' . $unpaid . ' unbezahlte Hosting-/Lizenz-Rechnungen (Schwelle '
                . self::THRESHOLD . ').';
            $res = self::doSuspend($customerId, self::BLOCK_REASON, $note, true);
            if (!$res['ok']) {
                return $base + [
                    'action' => 'error',
                    'error' => (string) ($res['error'] ?? 'Sperre fehlgeschlagen.'),
                ];
            }
            self::audit('kdv_auto_block_unpaid_invoice', null, json_encode([
                'customer_id' => $customerId,
                'contact_id' => $contactId,
                'unpaid' => $unpaid,
                'threshold' => self::THRESHOLD,
                'block_reason' => self::BLOCK_REASON,
                'domain' => (string) ($customer['domain'] ?? ''),
            ], JSON_UNESCAPED_UNICODE));

            return $base + ['action' => 'blocked'];
        }

        // Unter Schwelle: nur Auto-Entsperrung bei unpaid_invoice
        if ($blocked && $blockReason === self::BLOCK_REASON) {
            $res = self::doUnsuspend($customerId, true);
            if (!$res['ok']) {
                return $base + [
                    'action' => 'error',
                    'error' => (string) ($res['error'] ?? 'Entsperrung fehlgeschlagen.'),
                ];
            }
            self::audit('kdv_auto_unblock_unpaid_invoice', null, json_encode([
                'customer_id' => $customerId,
                'contact_id' => $contactId,
                'unpaid' => $unpaid,
                'threshold' => self::THRESHOLD,
                'domain' => (string) ($customer['domain'] ?? ''),
            ], JSON_UNESCAPED_UNICODE));

            return $base + ['action' => 'unblocked'];
        }

        return $base + ['action' => 'skipped', 'reason' => 'below_threshold'];
    }

    /**
     * Alle KDV-Kunden prüfen (Cron).
     *
     * @return array{
     *   blocked: int,
     *   unblocked: int,
     *   skipped: int,
     *   errors: list<string>,
     *   details: list<array<string, mixed>>
     * }
     */
    public static function runAutomatic(): array
    {
        $result = [
            'blocked' => 0,
            'unblocked' => 0,
            'skipped' => 0,
            'errors' => [],
            'details' => [],
        ];

        foreach (self::listCustomers() as $customer) {
            if (!is_array($customer)) {
                continue;
            }
            try {
                $row = self::evaluateCustomer($customer);
            } catch (Throwable $e) {
                $id = (int) ($customer['id'] ?? 0);
                $result['errors'][] = 'Kunde #' . $id . ': ' . $e->getMessage();
                $result['details'][] = [
                    'customer_id' => $id,
                    'action' => 'error',
                    'unpaid' => 0,
                    'error' => $e->getMessage(),
                ];
                continue;
            }
            $result['details'][] = $row;
            $action = (string) ($row['action'] ?? 'skipped');
            if ($action === 'blocked') {
                $result['blocked']++;
            } elseif ($action === 'unblocked') {
                $result['unblocked']++;
            } elseif ($action === 'error') {
                $result['errors'][] = 'Kunde #' . (int) ($row['customer_id'] ?? 0) . ': '
                    . (string) ($row['error'] ?? 'Fehler');
            } else {
                $result['skipped']++;
            }
        }

        return $result;
    }

    /** @param array<string, mixed> $customer */
    private static function countUnpaid(array $customer): int
    {
        if (self::$countUnpaidForTests !== null) {
            return (int) (self::$countUnpaidForTests)($customer);
        }

        return KdvHostingInvoiceService::countUnpaidForCustomer($customer);
    }

    /** @return list<array<string, mixed>> */
    private static function listCustomers(): array
    {
        if (self::$listCustomersForTests !== null) {
            $rows = (self::$listCustomersForTests)();

            return is_array($rows) ? $rows : [];
        }
        if (!class_exists('Database', false) || !Database::isConfigured()) {
            return [];
        }

        return KdvCustomerRepository::list();
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    private static function doSuspend(int $customerId, string $reason, ?string $note, bool $suspendLicense): array
    {
        if (self::$suspendForTests !== null) {
            return (self::$suspendForTests)($customerId, $reason, $note, $suspendLicense);
        }

        return KdvLicenseService::suspend($customerId, $reason, $note, $suspendLicense);
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    private static function doUnsuspend(int $customerId, bool $activateLicense): array
    {
        if (self::$unsuspendForTests !== null) {
            return (self::$unsuspendForTests)($customerId, $activateLicense);
        }

        return KdvLicenseService::unsuspend($customerId, $activateLicense);
    }

    private static function audit(string $action, ?int $userId, ?string $details): void
    {
        if (self::$auditForTests !== null) {
            (self::$auditForTests)($action, $userId, $details);

            return;
        }
        if (class_exists('AuditLog', false)) {
            AuditLog::record($action, $userId, $details);
        }
    }
}
