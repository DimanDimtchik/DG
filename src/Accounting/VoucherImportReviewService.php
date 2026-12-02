<?php
declare(strict_types=1);

/**
 * BI3a — Review-Liste Import-Entwürfe: Query + Lücken (Kontakt / Betrag / Datum / Datei).
 * Keine Buchung, kein OCR, keine „geprüft“-Aktion (→ BI3b).
 */
final class VoucherImportReviewService
{
    public const GAP_ANY = 'any';
    public const GAP_CONTACT = 'contact';
    public const GAP_AMOUNT = 'amount';
    public const GAP_DATE = 'date';
    public const GAP_FILE = 'file';

    public const FILTER_PARAM = 'import_gap';

    private const AMOUNT_EPS = 0.005;

    /**
     * @return list<string>
     */
    public static function importSources(): array
    {
        return [
            VoucherDraftImportService::SOURCE_CRM,
            VoucherDraftImportService::SOURCE_INSTALL,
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
            default => $source !== '' ? 'Import' : 'Unbekannt',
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
     * Import-Entwürfe inkl. Lücken; optional nach Lückenart gefiltert.
     *
     * @param array{gap?: string, limit?: int} $filters
     * @return array{
     *   items: list<array<string, mixed>>,
     *   total: int,
     *   gap_filter: string,
     *   gap_counts: array{any: int, contact: int, amount: int, date: int, file: int}
     * }
     */
    public static function listImportDrafts(array $filters = []): array
    {
        $gapFilter = self::sanitizeGapFilter((string) ($filters['gap'] ?? self::GAP_ANY));
        $limit = max(1, min(200, (int) ($filters['limit'] ?? 100)));

        $empty = [
            'items' => [],
            'total' => 0,
            'gap_filter' => $gapFilter,
            'gap_counts' => [
                'any' => 0,
                'contact' => 0,
                'amount' => 0,
                'date' => 0,
                'file' => 0,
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
    OR v.description LIKE ?
    OR v.description LIKE ?
  )
ORDER BY v.id DESC
LIMIT {$limit}
SQL;

        $params = array_merge($sources, [
            '%CRM-Import%',
            '%Installationsimport%',
            'Import aus CRM:%',
            'Import aus Installation:%',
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

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $gaps = self::gapsForRow($row);
            $source = (string) ($row['import_source'] ?? '');
            if ($source === '' || !in_array($source, $sources, true)) {
                if (str_contains((string) ($row['notes'] ?? ''), 'Installationsimport')
                    || str_starts_with((string) ($row['description'] ?? ''), 'Import aus Installation:')) {
                    $source = VoucherDraftImportService::SOURCE_INSTALL;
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
                'gaps' => $gaps,
                'gap_labels' => $gaps['labels'],
                'edit_url' => '/app?page=buchhaltung-beleg-form&action=edit&id=' . (int) ($row['id'] ?? 0),
            ];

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

            $allItems[] = $item;
        }

        $items = array_values(array_filter(
            $allItems,
            static function (array $item) use ($gapFilter): bool {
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
            'gap_counts' => $gapCounts,
        ];
    }
}
