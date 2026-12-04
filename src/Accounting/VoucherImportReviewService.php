<?php
declare(strict_types=1);

/**
 * Review-Liste Import-Entwürfe: Query, Lücken, Aktionen geprüft/ausblenden (ohne Buchung).
 */
final class VoucherImportReviewService
{
    public const GAP_ANY = 'any';
    public const GAP_CONTACT = 'contact';
    public const GAP_AMOUNT = 'amount';
    public const GAP_DATE = 'date';
    public const GAP_FILE = 'file';

    public const FILTER_PARAM = 'import_gap';
    public const STATUS_PARAM = 'import_review';

    public const STATUS_OPEN = 'open';
    public const STATUS_REVIEWED = 'reviewed';
    public const STATUS_HIDDEN = 'hidden';

    public const ACTION_MARK = 'import_review_mark';
    public const ACTION_HIDE = 'import_review_hide';
    public const ACTION_REOPEN = 'import_review_reopen';

    private const AMOUNT_EPS = 0.005;

    /**
     * @return list<string>
     */
    public static function importSources(): array
    {
        return [
            VoucherDraftImportService::SOURCE_CRM,
            VoucherDraftImportService::SOURCE_INSTALL,
            VoucherOposCsvImportService::SOURCE,
        ];
    }

    public static function sanitizeGapFilter(string $raw): string
    {
        $raw = strtolower(trim($raw));
        $allowed = [
            self::GAP_ANY,
            self::GAP_CONTACT,
            self::GAP_AMOUNT,
            self::GAP_DATE,
            self::GAP_FILE,
            '',
        ];
        if (!in_array($raw, $allowed, true)) {
            return self::GAP_ANY;
        }

        return $raw === '' ? self::GAP_ANY : $raw;
    }

    public static function sanitizeStatusFilter(string $raw): string
    {
        $raw = strtolower(trim($raw));
        $allowed = [
            self::STATUS_OPEN,
            self::STATUS_REVIEWED,
            self::STATUS_HIDDEN,
            '',
        ];
        if (!in_array($raw, $allowed, true)) {
            return self::STATUS_OPEN;
        }

        return $raw === '' ? self::STATUS_OPEN : $raw;
    }

    /**
     * Lücken aus einer Belegzeile (ohne DB). Für Selftest + Listenaufbau.
     *
     * @param array<string, mixed> $row Keys: contact_id, gross_amount, net_amount, voucher_date, created_at, file_count
     * @return array{
     *   contact: bool,
     *   amount: bool,
     *   date: bool,
     *   file: bool,
     *   labels: list<string>,
     *   has_any: bool
     * }
     */
    public static function gapsForRow(array $row): array
    {
        $contactId = (int) ($row['contact_id'] ?? 0);
        $gross = (float) ($row['gross_amount'] ?? 0);
        $net = (float) ($row['net_amount'] ?? 0);
        $fileCount = (int) ($row['file_count'] ?? 0);

        $gapContact = $contactId <= 0;
        $gapAmount = abs($gross) < self::AMOUNT_EPS && abs($net) < self::AMOUNT_EPS;
        $gapFile = $fileCount <= 0;
        $gapDate = self::isDateGap(
            (string) ($row['voucher_date'] ?? ''),
            (string) ($row['created_at'] ?? '')
        );

        $labels = [];
        if ($gapContact) {
            $labels[] = 'Kontakt fehlt';
        }
        if ($gapAmount) {
            $labels[] = 'Betrag fehlt';
        }
        if ($gapDate) {
            $labels[] = 'Datum prüfen';
        }
        if ($gapFile) {
            $labels[] = 'Datei fehlt';
        }

        return [
            'contact' => $gapContact,
            'amount' => $gapAmount,
            'date' => $gapDate,
            'file' => $gapFile,
            'labels' => $labels,
            'has_any' => $labels !== [],
        ];
    }

    /**
     * Datum-Lücke: leer oder noch der Import-Platzhalter (Belegdatum = Anlagetag).
     */
    public static function isDateGap(string $voucherDate, string $createdAt): bool
    {
        $voucherDate = trim($voucherDate);
        if ($voucherDate === '' || strtotime($voucherDate) === false) {
            return true;
        }
        $createdAt = trim($createdAt);
        if ($createdAt === '' || strtotime($createdAt) === false) {
            return false;
        }

        $vDay = date('Y-m-d', strtotime($voucherDate));
        $cDay = date('Y-m-d', strtotime($createdAt));

        return $vDay === $cDay;
    }

    public static function sourceLabel(string $source): string
    {
        return match ($source) {
            VoucherDraftImportService::SOURCE_CRM => 'CRM-Import',
            VoucherDraftImportService::SOURCE_INSTALL => 'Installation',
            VoucherOposCsvImportService::SOURCE => 'CSV-Import',
            default => $source !== '' ? 'Import' : 'Unbekannt',
        };
    }

    public static function statusLabel(string $status): string
    {
        return match (self::sanitizeStatusFilter($status)) {
            self::STATUS_REVIEWED => 'Geprüft',
            self::STATUS_HIDDEN => 'Ausgeblendet',
            default => 'Offen',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function gapFilterOptions(): array
    {
        return [
            ['value' => self::GAP_ANY, 'label' => 'Alle mit Lücken'],
            ['value' => self::GAP_CONTACT, 'label' => 'Ohne Kontakt'],
            ['value' => self::GAP_AMOUNT, 'label' => 'Ohne Betrag'],
            ['value' => self::GAP_DATE, 'label' => 'Datum prüfen'],
            ['value' => self::GAP_FILE, 'label' => 'Ohne Datei'],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function statusFilterOptions(): array
    {
        return [
            ['value' => self::STATUS_OPEN, 'label' => 'Offen'],
            ['value' => self::STATUS_REVIEWED, 'label' => 'Geprüft'],
            ['value' => self::STATUS_HIDDEN, 'label' => 'Ausgeblendet'],
        ];
    }

    /**
     * Entwurfsstatus aus Review-Spalten.
     *
     * @param array<string, mixed> $row
     */
    public static function reviewStatusForRow(array $row): string
    {
        if (trim((string) ($row['import_hidden_at'] ?? '')) !== '') {
            return self::STATUS_HIDDEN;
        }
        if (trim((string) ($row['import_reviewed_at'] ?? '')) !== '') {
            return self::STATUS_REVIEWED;
        }

        return self::STATUS_OPEN;
    }

    /**
     * Markiert Import-Entwurf als geprüft — keine Buchung, kein Statuswechsel is_draft.
     */
    public static function markReviewed(int $voucherId, ?int $userId = null): void
    {
        self::applyReviewAction($voucherId, self::STATUS_REVIEWED, $userId);
    }

    /**
     * Blendet Import-Entwurf aus der offenen Review-Liste aus — keine Buchung.
     */
    public static function hideFromReview(int $voucherId, ?int $userId = null): void
    {
        self::applyReviewAction($voucherId, self::STATUS_HIDDEN, $userId);
    }

    /**
     * Setzt geprüft/ausgeblendet zurück → wieder in der offenen Liste.
     */
    public static function reopen(int $voucherId, ?int $userId = null): void
    {
        self::applyReviewAction($voucherId, self::STATUS_OPEN, $userId);
    }

    /**
     * Import-Entwürfe inkl. Lücken; optional nach Lückenart und Review-Status gefiltert.
     *
     * @param array{gap?: string, status?: string, limit?: int} $filters
     * @return array{
     *   items: list<array<string, mixed>>,
     *   total: int,
     *   gap_filter: string,
     *   status_filter: string,
     *   gap_counts: array{any: int, contact: int, amount: int, date: int, file: int},
     *   status_counts: array{open: int, reviewed: int, hidden: int}
     * }
     */
    public static function listImportDrafts(array $filters = []): array
    {
        $gapFilter = self::sanitizeGapFilter((string) ($filters['gap'] ?? self::GAP_ANY));
        $statusFilter = self::sanitizeStatusFilter((string) ($filters['status'] ?? self::STATUS_OPEN));
        $limit = max(1, min(200, (int) ($filters['limit'] ?? 100)));

        $empty = [
            'items' => [],
            'total' => 0,
            'gap_filter' => $gapFilter,
            'status_filter' => $statusFilter,
            'gap_counts' => [
                'any' => 0,
                'contact' => 0,
                'amount' => 0,
                'date' => 0,
                'file' => 0,
            ],
            'status_counts' => [
                'open' => 0,
                'reviewed' => 0,
                'hidden' => 0,
            ],
        ];

        if (!Database::isConfigured()) {
            return $empty;
        }

        MigrationRunner::runPending();

        $sources = self::importSources();
        $placeholders = implode(',', array_fill(0, count($sources), '?'));

        $sql = <<<SQL
SELECT
    v.id,
    v.voucher_date,
    v.created_at,
    v.contact_id,
    v.supplier_name,
    v.description,
    v.notes,
    v.gross_amount,
    v.net_amount,
    v.invoice_number,
    v.import_reviewed_at,
    v.import_hidden_at,
    COALESCE(fc.file_count, 0) AS file_count,
    fs.source AS import_source,
    fs.original_name AS file_name
FROM dg_vouchers v
LEFT JOIN (
    SELECT voucher_id, COUNT(*) AS file_count
    FROM dg_voucher_files
    GROUP BY voucher_id
) fc ON fc.voucher_id = v.id
LEFT JOIN (
    SELECT f1.voucher_id, f1.source, f1.original_name
    FROM dg_voucher_files f1
    INNER JOIN (
        SELECT voucher_id, MIN(id) AS min_id
        FROM dg_voucher_files
        GROUP BY voucher_id
    ) first_f ON first_f.min_id = f1.id
) fs ON fs.voucher_id = v.id
WHERE v.is_draft = 1
  AND (
    EXISTS (
        SELECT 1
        FROM dg_voucher_files xf
        WHERE xf.voucher_id = v.id
          AND xf.source IN ({$placeholders})
    )
    OR v.notes LIKE ?
    OR v.notes LIKE ?
    OR v.notes LIKE ?
    OR v.description LIKE ?
    OR v.description LIKE ?
    OR v.description LIKE ?
  )
ORDER BY v.id DESC
LIMIT {$limit}
SQL;

        $params = array_merge($sources, [
            '%CRM-Import%',
            '%Installationsimport%',
            '%CSV Lexoffice/sevDesk%',
            'Import aus CRM:%',
            'Import aus Installation:%',
            'Import aus CSV:%',
        ]);

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        $allItems = [];
        $gapCounts = [
            'any' => 0,
            'contact' => 0,
            'amount' => 0,
            'date' => 0,
            'file' => 0,
        ];
        $statusCounts = [
            'open' => 0,
            'reviewed' => 0,
            'hidden' => 0,
        ];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $gaps = self::gapsForRow($row);
            $reviewStatus = self::reviewStatusForRow($row);
            $source = (string) ($row['import_source'] ?? '');
            if ($source === '' || !in_array($source, $sources, true)) {
                $notes = (string) ($row['notes'] ?? '');
                $description = (string) ($row['description'] ?? '');
                if (str_contains($notes, 'Installationsimport')
                    || str_starts_with($description, 'Import aus Installation:')) {
                    $source = VoucherDraftImportService::SOURCE_INSTALL;
                } elseif (str_contains($notes, 'CSV Lexoffice/sevDesk')
                    || str_starts_with($description, 'Import aus CSV:')) {
                    $source = VoucherOposCsvImportService::SOURCE;
                } else {
                    $source = VoucherDraftImportService::SOURCE_CRM;
                }
            }

            $item = [
                'id' => (int) ($row['id'] ?? 0),
                'voucher_date' => (string) ($row['voucher_date'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'contact_id' => (int) ($row['contact_id'] ?? 0),
                'supplier_name' => (string) ($row['supplier_name'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'invoice_number' => (string) ($row['invoice_number'] ?? ''),
                'gross_amount' => (float) ($row['gross_amount'] ?? 0),
                'net_amount' => (float) ($row['net_amount'] ?? 0),
                'file_count' => (int) ($row['file_count'] ?? 0),
                'file_name' => (string) ($row['file_name'] ?? ''),
                'import_source' => $source,
                'source_label' => self::sourceLabel($source),
                'import_reviewed_at' => (string) ($row['import_reviewed_at'] ?? ''),
                'import_hidden_at' => (string) ($row['import_hidden_at'] ?? ''),
                'review_status' => $reviewStatus,
                'review_status_label' => self::statusLabel($reviewStatus),
                'gaps' => $gaps,
                'gap_labels' => $gaps['labels'],
                'edit_url' => '/app?page=buchhaltung-beleg-form&action=edit&id=' . (int) ($row['id'] ?? 0),
            ];

            $statusCounts[$reviewStatus]++;

            // Gap-Zähler nur für offene Review-Queue (handlungsbedürftig)
            if ($reviewStatus === self::STATUS_OPEN) {
                if ($gaps['has_any']) {
                    $gapCounts['any']++;
                }
                if ($gaps['contact']) {
                    $gapCounts['contact']++;
                }
                if ($gaps['amount']) {
                    $gapCounts['amount']++;
                }
                if ($gaps['date']) {
                    $gapCounts['date']++;
                }
                if ($gaps['file']) {
                    $gapCounts['file']++;
                }
            }

            $allItems[] = $item;
        }

        $items = array_values(array_filter(
            $allItems,
            static function (array $item) use ($gapFilter, $statusFilter): bool {
                if (($item['review_status'] ?? self::STATUS_OPEN) !== $statusFilter) {
                    return false;
                }
                // Geprüft/Ausgeblendet: ohne Lücken-Zwang anzeigen (Wiederherstellen)
                if ($statusFilter !== self::STATUS_OPEN) {
                    return true;
                }
                $gaps = $item['gaps'];
                return match ($gapFilter) {
                    self::GAP_CONTACT => !empty($gaps['contact']),
                    self::GAP_AMOUNT => !empty($gaps['amount']),
                    self::GAP_DATE => !empty($gaps['date']),
                    self::GAP_FILE => !empty($gaps['file']),
                    default => !empty($gaps['has_any']),
                };
            }
        ));

        return [
            'items' => $items,
            'total' => count($items),
            'gap_filter' => $gapFilter,
            'status_filter' => $statusFilter,
            'gap_counts' => $gapCounts,
            'status_counts' => $statusCounts,
        ];
    }

    private static function applyReviewAction(int $voucherId, string $targetStatus, ?int $userId): void
    {
        if ($voucherId < 1) {
            throw new InvalidArgumentException('Ungültiger Beleg.');
        }
        if (!Database::isConfigured()) {
            throw new RuntimeException('Datenbank nicht verbunden.');
        }

        MigrationRunner::runPending();

        $stmt = Database::pdo()->prepare(
            'SELECT id, is_draft, import_reviewed_at, import_hidden_at
             FROM dg_vouchers WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $voucherId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new RuntimeException('Beleg nicht gefunden.');
        }
        if ((int) ($row['is_draft'] ?? 0) !== 1) {
            throw new RuntimeException('Nur Entwürfe können in der Import-Prüfung markiert werden.');
        }
        if (!self::isImportDraft($voucherId)) {
            throw new RuntimeException('Dieser Entwurf stammt nicht aus dem Beleg-Import.');
        }

        $uid = $userId !== null && $userId > 0 ? $userId : null;
        $targetStatus = self::sanitizeStatusFilter($targetStatus);

        if ($targetStatus === self::STATUS_REVIEWED) {
            $sql = 'UPDATE dg_vouchers
                    SET import_reviewed_at = NOW(),
                        import_reviewed_by = :uid,
                        import_hidden_at = NULL,
                        import_hidden_by = NULL
                    WHERE id = :id AND is_draft = 1';
            $params = ['uid' => $uid, 'id' => $voucherId];
            $action = 'voucher_import_reviewed';
        } elseif ($targetStatus === self::STATUS_HIDDEN) {
            $sql = 'UPDATE dg_vouchers
                    SET import_hidden_at = NOW(),
                        import_hidden_by = :uid,
                        import_reviewed_at = NULL,
                        import_reviewed_by = NULL
                    WHERE id = :id AND is_draft = 1';
            $params = ['uid' => $uid, 'id' => $voucherId];
            $action = 'voucher_import_hidden';
        } else {
            $sql = 'UPDATE dg_vouchers
                    SET import_reviewed_at = NULL,
                        import_reviewed_by = NULL,
                        import_hidden_at = NULL,
                        import_hidden_by = NULL
                    WHERE id = :id AND is_draft = 1';
            $params = ['id' => $voucherId];
            $action = 'voucher_import_reopened';
        }

        Database::pdo()->prepare($sql)->execute($params);

        $details = json_encode([
            'voucher_id' => $voucherId,
            'review_status' => $targetStatus,
            'booked' => false,
        ], JSON_UNESCAPED_UNICODE);
        AuditLog::record($action, $uid, is_string($details) ? $details : null);
    }

    private static function isImportDraft(int $voucherId): bool
    {
        $sources = self::importSources();
        $placeholders = implode(',', array_fill(0, count($sources), '?'));
        $params = array_merge([$voucherId], $sources);

        $fileStmt = Database::pdo()->prepare(
            "SELECT 1 FROM dg_voucher_files
             WHERE voucher_id = ? AND source IN ({$placeholders})
             LIMIT 1"
        );
        $fileStmt->execute($params);
        if ($fileStmt->fetchColumn() !== false) {
            return true;
        }

        $noteStmt = Database::pdo()->prepare(
            'SELECT 1 FROM dg_vouchers
             WHERE id = :id
               AND (
                 notes LIKE :n1 OR notes LIKE :n2 OR notes LIKE :n3
                 OR description LIKE :d1 OR description LIKE :d2 OR description LIKE :d3
               )
             LIMIT 1'
        );
        $noteStmt->execute([
            'id' => $voucherId,
            'n1' => '%CRM-Import%',
            'n2' => '%Installationsimport%',
            'n3' => '%CSV Lexoffice/sevDesk%',
            'd1' => 'Import aus CRM:%',
            'd2' => 'Import aus Installation:%',
            'd3' => 'Import aus CSV:%',
        ]);

        return $noteStmt->fetchColumn() !== false;
    }
}
