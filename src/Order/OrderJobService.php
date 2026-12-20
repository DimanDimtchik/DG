<?php
declare(strict_types=1);

/**
 * Bearbeitungskopf zur bestehenden Belegkette.
 * Wurzel nur Auftrag oder Auftragsbestätigung. Ein Kopf je Kette.
 * Legt keinen Beleg an und ändert keinen Belegstatus.
 */
final class OrderJobService
{
    public const STATUS_NEW = 'new';

    /**
     * Vorhandenen Kopf der Kette lesen. Legt nichts an.
     *
     * @return array<string, mixed>|null
     */
    public static function findForVoucher(int $voucherId): ?array
    {
        $chain = self::chainVouchers($voucherId);
        if ($chain === []) {
            return null;
        }

        return OrderJobRepository::findByRootVoucherIds(self::chainIds($chain));
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $jobId): ?array
    {
        return OrderJobRepository::findById($jobId);
    }

    /**
     * Kopf der Kette anlegen oder den vorhandenen lesen.
     * Ohne Auftrag und ohne Auftragsbestätigung entsteht kein Kopf.
     *
     * @return array<string, mixed>|null
     */
    public static function ensureForVoucher(int $voucherId, ?int $userId = null): ?array
    {
        $chain = self::chainVouchers($voucherId);
        if ($chain === []) {
            return null;
        }

        $existing = OrderJobRepository::findByRootVoucherIds(self::chainIds($chain));
        if ($existing !== null) {
            return $existing;
        }

        $root = self::resolveRootVoucher($chain);
        if ($root === null) {
            return null;
        }

        try {
            $jobId = OrderJobRepository::insert([
                'root_voucher_id' => (int) $root['id'],
                'contact_id' => (int) ($root['contact_id'] ?? 0),
                'fulfillment_status' => self::STATUS_NEW,
                'title' => '',
                'created_by' => $userId !== null ? $userId : 0,
            ]);
        } catch (Throwable $e) {
            $raced = OrderJobRepository::findByRootVoucherId((int) $root['id']);
            if ($raced !== null) {
                return $raced;
            }
            $again = OrderJobRepository::findByRootVoucherIds(self::chainIds($chain));
            if ($again !== null) {
                return $again;
            }
            throw $e;
        }

        return OrderJobRepository::findById($jobId);
    }

    /**
     * Wurzel der Bearbeitung: Auftrag vor Auftragsbestätigung.
     *
     * @param list<array<string, mixed>> $chain
     * @return array<string, mixed>|null
     */
    public static function resolveRootVoucher(array $chain): ?array
    {
        $workOrder = self::firstOfKind($chain, 'work_order');
        if ($workOrder !== null) {
            return $workOrder;
        }

        return self::firstOfKind($chain, 'order_confirmation');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function chainVouchers(int $voucherId): array
    {
        $start = OrderJobRepository::findVoucher($voucherId);
        if ($start === null) {
            return [];
        }

        $rootId = (int) $start['id'];
        $guard = 0;
        $seenUp = [];
        while ($guard < 50) {
            $guard++;
            if (isset($seenUp[$rootId])) {
                break;
            }
            $seenUp[$rootId] = true;
            $row = OrderJobRepository::findVoucher($rootId);
            if ($row === null) {
                break;
            }
            $parentId = (int) ($row['parent_voucher_id'] ?? 0);
            if ($parentId < 1 || $parentId === $rootId) {
                break;
            }
            $rootId = $parentId;
        }

        $pending = [$rootId];
        $seen = [];
        $chain = [];
        while ($pending !== []) {
            $id = array_shift($pending);
            if ($id < 1 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $row = OrderJobRepository::findVoucher($id);
            if ($row === null) {
                continue;
            }
            $chain[] = $row;
            foreach (OrderJobRepository::childVoucherIds($id) as $childId) {
                $pending[] = $childId;
            }
        }

        return $chain;
    }

    /**
     * @param list<array<string, mixed>> $chain
     * @return list<int>
     */
    private static function chainIds(array $chain): array
    {
        $ids = [];
        foreach ($chain as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param list<array<string, mixed>> $chain
     * @return array<string, mixed>|null
     */
    private static function firstOfKind(array $chain, string $kind): ?array
    {
        $match = null;
        foreach ($chain as $row) {
            if ((string) ($row['document_kind'] ?? '') !== $kind) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            if ($match === null || $id < (int) $match['id']) {
                $match = $row;
            }
        }

        return $match;
    }
}
