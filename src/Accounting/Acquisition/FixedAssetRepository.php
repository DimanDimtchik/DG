<?php
declare(strict_types=1);

/**
 * Persistenz Anlagenkarten (dg_fixed_assets) und AfA-/Abgangs-Events (dg_fixed_asset_events).
 * Ledger-Buchungen: FixedAssetDepreciationPostingService (source=depreciation),
 * FixedAssetDisposalPostingService (source=asset_disposal).
 */
final class FixedAssetRepository
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_DISPOSED = 'disposed';

    public const METHOD_LINEAR = 'linear';
    public const METHOD_GWG = 'gwg';
    public const METHOD_IT_IMMEDIATE = 'it_immediate';

    public const EVENT_DEPRECIATION = 'depreciation';
    public const EVENT_DISPOSAL = 'disposal';

    /** @return array<string, string> */
    public static function statusOptions(): array
    {
        return [
            self::STATUS_ACTIVE => 'Aktiv',
            self::STATUS_DISPOSED => 'Abgegangen',
        ];
    }

    /** @return array<string, string> */
    public static function methodOptions(): array
    {
        return [
            self::METHOD_LINEAR => 'Linear',
            self::METHOD_GWG => 'GWG Sofort',
            self::METHOD_IT_IMMEDIATE => 'IT Sofort',
        ];
    }

    public static function ensureReady(): void
    {
        if (!Database::isConfigured()) {
            return;
        }
        MigrationRunner::runPending();
    }

    public static function tablesReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            $stmt = Database::pdo()->query("SHOW TABLES LIKE 'dg_fixed_assets'");
            if ($stmt === false || $stmt->fetch(PDO::FETCH_NUM) === false) {
                // SQLite / Selftest: SELECT 1 FROM …
                try {
                    Database::pdo()->query('SELECT 1 FROM dg_fixed_assets LIMIT 1');

                    return true;
                } catch (Throwable) {
                    return false;
                }
            }

            return true;
        } catch (Throwable) {
            try {
                Database::pdo()->query('SELECT 1 FROM dg_fixed_assets LIMIT 1');

                return true;
            } catch (Throwable) {
                return false;
            }
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $id): ?array
    {
        self::ensureReady();
        if (!Database::isConfigured() || $id < 1) {
            return null;
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM dg_fixed_assets WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::normalizeRow($row) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByNumber(string $assetNumber): ?array
    {
        self::ensureReady();
        $assetNumber = trim($assetNumber);
        if (!Database::isConfigured() || $assetNumber === '') {
            return null;
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM dg_fixed_assets WHERE asset_number = :n LIMIT 1');
        $stmt->execute(['n' => $assetNumber]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::normalizeRow($row) : null;
    }

    /**
     * Anlagenkarte zu Herkunftsbeleg (höchstens eine sinnvoll; erste Treffer).
     *
     * @return array<string, mixed>|null
     */
    public static function findBySourceVoucherId(int $voucherId): ?array
    {
        self::ensureReady();
        if (!Database::isConfigured() || $voucherId < 1) {
            return null;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_fixed_assets WHERE source_voucher_id = :vid ORDER BY id ASC LIMIT 1'
        );
        $stmt->execute(['vid' => $voucherId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::normalizeRow($row) : null;
    }

    /**
     * @param array<string, mixed> $row bereits normalisierte Spalten
     */
    public static function insert(array $row): int
    {
        self::ensureReady();
        self::requireDatabase();
        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_fixed_assets (
                asset_number, name, status, acquisition_date, acquisition_cost_net,
                useful_life_years, afa_method, afa_preset, asset_account, expense_account,
                article_id, source_voucher_id, accumulated_depreciation,
                disposed_at, disposal_note, created_by
            ) VALUES (
                :asset_number, :name, :status, :acquisition_date, :acquisition_cost_net,
                :useful_life_years, :afa_method, :afa_preset, :asset_account, :expense_account,
                :article_id, :source_voucher_id, :accumulated_depreciation,
                :disposed_at, :disposal_note, :created_by
            )'
        );
        $stmt->execute([
            'asset_number' => (string) $row['asset_number'],
            'name' => (string) $row['name'],
            'status' => (string) $row['status'],
            'acquisition_date' => (string) $row['acquisition_date'],
            'acquisition_cost_net' => (float) $row['acquisition_cost_net'],
            'useful_life_years' => (int) $row['useful_life_years'],
            'afa_method' => (string) $row['afa_method'],
            'afa_preset' => (string) ($row['afa_preset'] ?? ''),
            'asset_account' => (string) $row['asset_account'],
            'expense_account' => (string) $row['expense_account'],
            'article_id' => $row['article_id'] ?? null,
            'source_voucher_id' => $row['source_voucher_id'] ?? null,
            'accumulated_depreciation' => (float) ($row['accumulated_depreciation'] ?? 0),
            'disposed_at' => $row['disposed_at'] ?? null,
            'disposal_note' => (string) ($row['disposal_note'] ?? ''),
            'created_by' => $row['created_by'] ?? null,
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * Stammdaten-Update (ohne Ledger-/Event-Felder außer explizit übergeben).
     *
     * @param array<string, mixed> $fields normalisierte Spalten
     */
    public static function update(int $id, array $fields): void
    {
        self::ensureReady();
        self::requireDatabase();
        if ($id < 1) {
            throw new InvalidArgumentException('Ungültige Anlagen-ID.');
        }
        $allowed = [
            'asset_number', 'name', 'status', 'acquisition_date', 'acquisition_cost_net',
            'useful_life_years', 'afa_method', 'afa_preset', 'asset_account', 'expense_account',
            'article_id', 'source_voucher_id',
        ];
        $sets = [];
        $params = ['id' => $id];
        foreach ($allowed as $col) {
            if (!array_key_exists($col, $fields)) {
                continue;
            }
            $sets[] = $col . ' = :' . $col;
            $params[$col] = $fields[$col];
        }
        if ($sets === []) {
            return;
        }
        $sql = 'UPDATE dg_fixed_assets SET ' . implode(', ', $sets) . ' WHERE id = :id';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        if ($stmt->rowCount() < 1) {
            $existing = self::findById($id);
            if ($existing === null) {
                throw new InvalidArgumentException('Anlage nicht gefunden.');
            }
        }
    }

    /**
     * @param array{status?: string, year?: int, limit?: int} $filters
     * @return list<array<string, mixed>>
     */
    public static function list(array $filters = []): array
    {
        self::ensureReady();
        if (!Database::isConfigured()) {
            return [];
        }
        $where = [];
        $params = [];
        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            if (!isset(self::statusOptions()[$status])) {
                return [];
            }
            $where[] = 'status = :status';
            $params['status'] = $status;
        }
        $year = (int) ($filters['year'] ?? 0);
        if ($year >= 1900 && $year <= 2100) {
            // Anschaffungsjahr (Kalenderjahr der acquisition_date) — AfA-Jahrfilter folgt mit Events.
            $where[] = 'acquisition_date >= :year_from AND acquisition_date <= :year_to';
            $params['year_from'] = sprintf('%04d-01-01', $year);
            $params['year_to'] = sprintf('%04d-12-31', $year);
        }
        $limit = (int) ($filters['limit'] ?? 500);
        $limit = max(1, min(2000, $limit));

        $sql = 'SELECT * FROM dg_fixed_assets';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY acquisition_date DESC, asset_number ASC, id DESC LIMIT ' . $limit;
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        $out = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (is_array($row)) {
                $out[] = self::normalizeRow($row);
            }
        }

        return $out;
    }

    /**
     * Event je Anlage + Art + Geschäftsjahr (Idempotenz-Schlüssel).
     *
     * @return array<string, mixed>|null
     */
    public static function findEvent(int $assetId, string $kind, int $fiscalYear): ?array
    {
        self::ensureReady();
        if (!Database::isConfigured() || $assetId < 1 || $fiscalYear < 1900 || $fiscalYear > 2100) {
            return null;
        }
        $kind = trim($kind);
        if ($kind === '') {
            return null;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_fixed_asset_events
             WHERE asset_id = :aid AND kind = :kind AND fiscal_year = :y
             LIMIT 1'
        );
        $stmt->execute([
            'aid' => $assetId,
            'kind' => $kind,
            'y' => $fiscalYear,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::normalizeEventRow($row) : null;
    }

    /**
     * @param array{
     *   asset_id: int,
     *   kind: string,
     *   fiscal_year: int,
     *   event_date: string,
     *   amount: float,
     *   manual_batch_id?: int|null,
     *   note?: string,
     *   created_by?: int|null
     * } $row
     */
    public static function insertEvent(array $row): int
    {
        self::ensureReady();
        self::requireDatabase();
        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_fixed_asset_events (
                asset_id, kind, fiscal_year, event_date, amount, manual_batch_id, note, created_by
            ) VALUES (
                :asset_id, :kind, :fiscal_year, :event_date, :amount, :manual_batch_id, :note, :created_by
            )'
        );
        $stmt->execute([
            'asset_id' => (int) $row['asset_id'],
            'kind' => (string) $row['kind'],
            'fiscal_year' => (int) $row['fiscal_year'],
            'event_date' => (string) $row['event_date'],
            'amount' => round((float) $row['amount'], 2),
            'manual_batch_id' => isset($row['manual_batch_id']) && $row['manual_batch_id'] !== null && (int) $row['manual_batch_id'] > 0
                ? (int) $row['manual_batch_id'] : null,
            'note' => mb_substr(trim((string) ($row['note'] ?? '')), 0, 500),
            'created_by' => isset($row['created_by']) && $row['created_by'] !== null && (int) $row['created_by'] > 0
                ? (int) $row['created_by'] : null,
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * Cache kumulierte AfA erhöhen (nach freigegebener Jahres-AfA).
     */
    public static function addAccumulatedDepreciation(int $assetId, float $amount): void
    {
        self::ensureReady();
        self::requireDatabase();
        if ($assetId < 1) {
            throw new InvalidArgumentException('Ungültige Anlagen-ID.');
        }
        $amount = round($amount, 2);
        if ($amount <= 0.0) {
            return;
        }
        $stmt = Database::pdo()->prepare(
            'UPDATE dg_fixed_assets
             SET accumulated_depreciation = ROUND(accumulated_depreciation + :amt, 2)
             WHERE id = :id'
        );
        $stmt->execute(['amt' => $amount, 'id' => $assetId]);
        if ($stmt->rowCount() < 1 && self::findById($assetId) === null) {
            throw new InvalidArgumentException('Anlage nicht gefunden.');
        }
    }

    /**
     * Ob bereits ein Abgangs-Event (beliebiges Jahr) existiert.
     */
    public static function hasDisposalEvent(int $assetId): bool
    {
        self::ensureReady();
        if (!Database::isConfigured() || $assetId < 1) {
            return false;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT id FROM dg_fixed_asset_events
             WHERE asset_id = :aid AND kind = :kind
             LIMIT 1'
        );
        $stmt->execute([
            'aid' => $assetId,
            'kind' => self::EVENT_DISPOSAL,
        ]);

        return $stmt->fetch(PDO::FETCH_ASSOC) !== false;
    }

    /**
     * Abgang freigeben: Status disposed, Datum/Notiz, Restbuchwert in kumulierte AfA einrechnen.
     * Restbuchwert wird dem AfA-Cache zugeschlagen, damit book_value_net = 0 ist.
     */
    public static function markDisposed(
        int $assetId,
        string $disposedAt,
        string $disposalNote,
        float $bookValueAtDisposal
    ): void {
        self::ensureReady();
        self::requireDatabase();
        if ($assetId < 1) {
            throw new InvalidArgumentException('Ungültige Anlagen-ID.');
        }
        $disposedAt = trim($disposedAt);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $disposedAt) !== 1) {
            throw new InvalidArgumentException('Abgangsdatum ist ungültig.');
        }
        $bookValueAtDisposal = round(max(0.0, $bookValueAtDisposal), 2);
        $stmt = Database::pdo()->prepare(
            'UPDATE dg_fixed_assets
             SET status = :status,
                 disposed_at = :disposed_at,
                 disposal_note = :disposal_note,
                 accumulated_depreciation = ROUND(accumulated_depreciation + :bv, 2)
             WHERE id = :id AND status = :active'
        );
        $stmt->execute([
            'status' => self::STATUS_DISPOSED,
            'disposed_at' => $disposedAt,
            'disposal_note' => mb_substr(trim($disposalNote), 0, 500),
            'bv' => $bookValueAtDisposal,
            'id' => $assetId,
            'active' => self::STATUS_ACTIVE,
        ]);
        if ($stmt->rowCount() < 1) {
            $existing = self::findById($assetId);
            if ($existing === null) {
                throw new InvalidArgumentException('Anlage nicht gefunden.');
            }
            if ((string) ($existing['status'] ?? '') === self::STATUS_DISPOSED) {
                throw new InvalidArgumentException('Anlage ist bereits abgegangen.');
            }
            throw new RuntimeException('Abgang konnte nicht gespeichert werden.');
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function normalizeEventRow(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'asset_id' => (int) ($row['asset_id'] ?? 0),
            'kind' => (string) ($row['kind'] ?? ''),
            'fiscal_year' => (int) ($row['fiscal_year'] ?? 0),
            'event_date' => self::nullableDateString($row['event_date'] ?? null) ?? '',
            'amount' => round((float) ($row['amount'] ?? 0), 2),
            'manual_batch_id' => isset($row['manual_batch_id']) && $row['manual_batch_id'] !== null && $row['manual_batch_id'] !== ''
                ? (int) $row['manual_batch_id'] : null,
            'note' => (string) ($row['note'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'created_by' => isset($row['created_by']) && $row['created_by'] !== null && $row['created_by'] !== ''
                ? (int) $row['created_by'] : null,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function normalizeRow(array $row): array
    {
        $cost = round((float) ($row['acquisition_cost_net'] ?? 0), 2);
        $acc = round((float) ($row['accumulated_depreciation'] ?? 0), 2);
        $book = round(max(0.0, $cost - $acc), 2);

        return [
            'id' => (int) ($row['id'] ?? 0),
            'asset_number' => (string) ($row['asset_number'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'status' => (string) ($row['status'] ?? self::STATUS_ACTIVE),
            'acquisition_date' => (string) ($row['acquisition_date'] ?? ''),
            'acquisition_cost_net' => $cost,
            'useful_life_years' => (int) ($row['useful_life_years'] ?? 1),
            'afa_method' => (string) ($row['afa_method'] ?? self::METHOD_LINEAR),
            'afa_preset' => (string) ($row['afa_preset'] ?? ''),
            'asset_account' => (string) ($row['asset_account'] ?? ''),
            'expense_account' => (string) ($row['expense_account'] ?? ''),
            'article_id' => isset($row['article_id']) && $row['article_id'] !== null && $row['article_id'] !== ''
                ? (int) $row['article_id'] : null,
            'source_voucher_id' => isset($row['source_voucher_id']) && $row['source_voucher_id'] !== null && $row['source_voucher_id'] !== ''
                ? (int) $row['source_voucher_id'] : null,
            'accumulated_depreciation' => $acc,
            'book_value_net' => $book,
            'disposed_at' => self::nullableDateString($row['disposed_at'] ?? null),
            'disposal_note' => (string) ($row['disposal_note'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'created_by' => isset($row['created_by']) && $row['created_by'] !== null && $row['created_by'] !== ''
                ? (int) $row['created_by'] : null,
        ];
    }

    private static function nullableDateString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $s = (string) $value;
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $s, $m) === 1) {
            return substr($s, 0, 10);
        }

        return null;
    }

    private static function requireDatabase(): void
    {
        if (!Database::isConfigured()) {
            throw new RuntimeException('Datenbank nicht konfiguriert.');
        }
    }
}
