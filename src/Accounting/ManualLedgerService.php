<?php
declare(strict_types=1);

/** Manuelle Journalbuchungen (freie Buchungssätze ohne Beleg). */
final class ManualLedgerService
{
    /**
     * @param list<array{
     *   account_number: string,
     *   side: string,
     *   amount: float,
     *   tax_key?: string,
     *   description?: string,
     *   contra_account?: string,
     *   document_field1?: string,
     *   document_field2?: string,
     *   posting_date?: string
     * }> $lines
     */
    public static function createBatch(
        string $batchDate,
        string $description,
        array $lines,
        ?int $userId,
        string $source = 'manual',
    ): int {
        if (!Database::isConfigured()) {
            throw new RuntimeException('Datenbank nicht verbunden.');
        }
        MigrationRunner::runPending();

        $source = self::sanitizeSource($source);
        $batchDate = self::sanitizeDate($batchDate);
        $year = (int) substr($batchDate, 0, 4);
        if (FiscalYearService::isClosed($year)) {
            throw new InvalidArgumentException('Geschäftsjahr ' . $year . ' ist abgeschlossen.');
        }

        $normalized = self::normalizeLines($lines, $batchDate);
        self::assertBalanced($normalized);
        self::assertLinesInFiscalYear($normalized, $year);

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO dg_manual_journal_batches (batch_date, description, fiscal_year, created_by)
                 VALUES (:batch_date, :description, :fiscal_year, :created_by)'
            );
            $stmt->execute([
                'batch_date' => $batchDate,
                'description' => mb_substr(trim($description), 0, 500),
                'fiscal_year' => $year,
                'created_by' => $userId !== null && $userId > 0 ? $userId : null,
            ]);
            $batchId = (int) $pdo->lastInsertId();

            $insert = $pdo->prepare(
                'INSERT INTO dg_ledger_postings
                    (fiscal_year, posting_date, voucher_id, manual_batch_id, account_number, contra_account,
                     side, amount, tax_rate, tax_key, description, document_field1, document_field2, source)
                 VALUES
                    (:fiscal_year, :posting_date, NULL, :manual_batch_id, :account_number, :contra_account,
                     :side, :amount, 0, :tax_key, :description, :document_field1, :document_field2, :source)'
            );

            foreach ($normalized as $line) {
                $insert->execute([
                    'fiscal_year' => $year,
                    'posting_date' => $line['posting_date'],
                    'manual_batch_id' => $batchId,
                    'account_number' => $line['account_number'],
                    'contra_account' => $line['contra_account'],
                    'side' => $line['side'],
                    'amount' => $line['amount'],
                    'tax_key' => $line['tax_key'],
                    'description' => $line['description'],
                    'document_field1' => $line['document_field1'],
                    'document_field2' => $line['document_field2'],
                    'source' => $source,
                ]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return $batchId;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listBatches(int $year): array
    {
        if (!Database::isConfigured()) {
            return [];
        }
        MigrationRunner::runPending();

        $stmt = Database::pdo()->prepare(
            'SELECT b.*,
                    (SELECT COUNT(*) FROM dg_ledger_postings p WHERE p.manual_batch_id = b.id) AS line_count,
                    (SELECT ROUND(SUM(CASE WHEN side=\'debit\' THEN amount ELSE 0 END), 2)
                     FROM dg_ledger_postings p WHERE p.manual_batch_id = b.id) AS total_debit
             FROM dg_manual_journal_batches b
             WHERE b.fiscal_year = :y
             ORDER BY b.batch_date DESC, b.id DESC'
        );
        $stmt->execute(['y' => $year]);
        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @deprecated GoBD: bitte voidBatch nutzen — stilles Löschen ist nicht mehr erlaubt.
     */
    public static function deleteBatch(int $batchId): void
    {
        self::voidBatch($batchId, null, 'Storno (ehem. Löschen)');
    }

    /**
     * Storno einer manuellen Buchung: Gegenbuchung + Markierung, kein stilles DELETE.
     */
    public static function voidBatch(int $batchId, ?int $userId, string $reason = ''): int
    {
        if (!Database::isConfigured() || $batchId < 1) {
            throw new InvalidArgumentException('Buchungsstapel fehlt.');
        }
        MigrationRunner::runPending();

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT * FROM dg_manual_journal_batches WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $batchId]);
        $batch = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($batch)) {
            throw new InvalidArgumentException('Manuelle Buchung nicht gefunden.');
        }
        if (!empty($batch['voided_at'])) {
            throw new RuntimeException('Diese Buchung ist bereits storniert.');
        }
        $year = (int) ($batch['fiscal_year'] ?? 0);
        if ($year > 0 && FiscalYearService::isClosed($year)) {
            throw new RuntimeException('Abgeschlossenes Geschäftsjahr — manuelle Buchung kann nicht storniert werden.');
        }

        $linesStmt = $pdo->prepare(
            'SELECT account_number, contra_account, side, amount, tax_key, description, document_field1, source
             FROM dg_ledger_postings WHERE manual_batch_id = :id ORDER BY id ASC'
        );
        $linesStmt->execute(['id' => $batchId]);
        $reverseLines = [];
        $source = 'manual';
        while ($row = $linesStmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $side = (string) ($row['side'] ?? 'debit') === 'credit' ? 'debit' : 'credit';
            $reverseLines[] = [
                'account_number' => (string) ($row['account_number'] ?? ''),
                'contra_account' => (string) ($row['contra_account'] ?? ''),
                'side' => $side,
                'amount' => (float) ($row['amount'] ?? 0),
                'tax_key' => (string) ($row['tax_key'] ?? ''),
                'description' => 'Storno: ' . trim((string) ($row['description'] ?? '')),
                'document_field1' => (string) ($row['document_field1'] ?? ''),
            ];
            $src = trim((string) ($row['source'] ?? ''));
            if ($src !== '') {
                $source = $src;
            }
        }
        if ($reverseLines === []) {
            throw new RuntimeException('Keine Buchungszeilen zum Stornieren.');
        }

        $reason = mb_substr(trim($reason) !== '' ? trim($reason) : 'Storno manueller Buchung', 0, 500);
        $origDesc = trim((string) ($batch['description'] ?? ''));
        $voidDesc = 'Storno zu manueller Buchung #' . $batchId
            . ($origDesc !== '' ? ' · ' . $origDesc : '');

        $voidBatchId = self::createBatch(
            (string) ($batch['batch_date'] ?? date('Y-m-d')),
            $voidDesc,
            $reverseLines,
            $userId,
            $source ?? 'manual'
        );

        $pdo->prepare(
            'UPDATE dg_manual_journal_batches
             SET voided_at = NOW(), voided_by = :uid, void_reason = :reason, void_batch_id = :vid
             WHERE id = :id'
        )->execute([
            'uid' => $userId !== null && $userId > 0 ? $userId : null,
            'reason' => $reason,
            'vid' => $voidBatchId,
            'id' => $batchId,
        ]);

        $json = json_encode([
            'batch_id' => $batchId,
            'void_batch_id' => $voidBatchId,
            'reason' => $reason,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        AuditLog::record('manual_journal_voided', $userId, is_string($json) ? $json : null);

        return $voidBatchId;
    }

    /**
     * Batch-ID für Quelle + Kennzeichen in document_field1 (z. B. time_provision:2026).
     */
    public static function findBatchIdBySourceMarker(string $source, string $documentField1): ?int
    {
        if (!Database::isConfigured()) {
            return null;
        }
        MigrationRunner::runPending();
        $source = self::sanitizeSource($source);
        $marker = mb_substr(trim($documentField1), 0, 36);
        if ($marker === '') {
            return null;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT manual_batch_id FROM dg_ledger_postings
             WHERE source = :src AND document_field1 = :df1 AND manual_batch_id IS NOT NULL
             ORDER BY manual_batch_id DESC
             LIMIT 1'
        );
        $stmt->execute(['src' => $source, 'df1' => $marker]);
        $id = (int) $stmt->fetchColumn();

        return $id > 0 ? $id : null;
    }

    private static function sanitizeSource(string $source): string
    {
        $source = trim($source);
        if ($source === '' || !preg_match('/^[a-z0-9_]{1,32}$/', $source)) {
            return 'manual';
        }

        return $source;
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @return list<array<string, mixed>>
     */
    private static function normalizeLines(array $lines, string $fallbackDate = ''): array
    {
        $skr = ChartOfAccountsSettings::activeSkrType();
        $fallbackDate = $fallbackDate !== '' ? self::sanitizeDate($fallbackDate) : date('Y-m-d');
        $out = [];
        foreach ($lines as $line) {
            if (!is_array($line)) {
                continue;
            }
            $account = preg_replace('/\D/', '', (string) ($line['account_number'] ?? '')) ?? '';
            $amount = round(abs((float) str_replace(',', '.', (string) ($line['amount'] ?? '0'))), 2);
            $side = (string) ($line['side'] ?? 'debit') === 'credit' ? 'credit' : 'debit';
            if ($account === '' || $amount <= 0.0) {
                continue;
            }
            if (ChartAccountRepository::findByNumber($account, $skr) === null) {
                throw new InvalidArgumentException('Konto ' . $account . ' nicht im Kontenrahmen gefunden.');
            }
            $contra = preg_replace('/\D/', '', (string) ($line['contra_account'] ?? '')) ?? '';
            if ($contra === '') {
                $contra = LedgerAccounts::carryForwardAccount($skr);
            }
            $desc = trim((string) ($line['description'] ?? ''));
            $postingRaw = trim((string) ($line['posting_date'] ?? ''));
            $postingDate = $postingRaw !== '' ? self::sanitizeDate($postingRaw) : $fallbackDate;
            $out[] = [
                'account_number' => $account,
                'contra_account' => mb_substr($contra, 0, 16),
                'side' => $side,
                'amount' => $amount,
                'tax_key' => VoucherTaxKeys::sanitizeTaxKey((string) ($line['tax_key'] ?? '')),
                'description' => $desc,
                'document_field1' => mb_substr(trim((string) ($line['document_field1'] ?? '')), 0, 36),
                'document_field2' => mb_substr(trim((string) ($line['document_field2'] ?? '')), 0, 36),
                'posting_date' => $postingDate,
            ];
        }
        if (count($out) < 2) {
            throw new InvalidArgumentException('Mindestens zwei Buchungszeilen (Soll und Haben) erforderlich.');
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $lines
     */
    private static function assertLinesInFiscalYear(array $lines, int $year): void
    {
        foreach ($lines as $line) {
            $postingYear = (int) substr((string) ($line['posting_date'] ?? ''), 0, 4);
            if ($postingYear !== $year) {
                throw new InvalidArgumentException(
                    'Buchungsdatum ' . (string) ($line['posting_date'] ?? '')
                    . ' gehört nicht zum Geschäftsjahr ' . $year . '.'
                );
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $lines
     */
    private static function assertBalanced(array $lines): void
    {
        $debit = 0.0;
        $credit = 0.0;
        foreach ($lines as $line) {
            if ($line['side'] === 'debit') {
                $debit = round($debit + (float) $line['amount'], 2);
            } else {
                $credit = round($credit + (float) $line['amount'], 2);
            }
        }
        if (abs($debit - $credit) > 0.005) {
            throw new InvalidArgumentException(
                'Buchungssatz unbalanciert: Soll ' . number_format($debit, 2, ',', '.')
                . ' €, Haben ' . number_format($credit, 2, ',', '.') . ' €'
            );
        }
    }

    private static function sanitizeDate(string $date): string
    {
        $parsed = DateDisplay::parseDateDe(trim($date));
        if ($parsed === null) {
            throw new InvalidArgumentException('Buchungsdatum bitte als TT.MM.JJJJ eingeben.');
        }

        return $parsed;
    }
}
