<?php
declare(strict_types=1);

/**
 * BI6b — Konto-/Steuer-Hinweis für Beleg-Entwürfe.
 * Nur Vorschläge aus dem aktiven Instanz-SKR; kein stilles Write, keine Konto-Anlage, keine Buchung.
 */
final class VoucherAccountTaxSuggestService
{
    public const API_ACTION = 'account_tax_suggest';

    public const MATCH_REVENUE_DEFAULT = 'revenue_default';
    public const MATCH_TAX_FILTERED_UNIQUE = 'tax_filtered_unique';

    public const TAX_SOURCE_ANALYSIS = 'analysis';
    public const TAX_SOURCE_ACCOUNT = 'account';

    public const CANDIDATE_LIMIT = 20;

    public const HINT_TAX_CHECK = 'Steuersatz bitte prüfen.';
    public const HINT_ACCOUNT_CHOOSE = 'Konto aus dem Kontenrahmen wählen.';
    public const HINT_ACCOUNT_AMBIGUOUS = 'Mehrere passende Konten — bitte wählen.';

    /**
     * Analysierten Steuersatz nur akzeptieren, wenn er in {0,7,19} liegt.
     * Kein sanitizeTaxRate-Fallback auf 19 als Import-Erkenntnis.
     *
     * @param mixed $raw
     */
    public static function normalizeAnalyzedTaxRate(mixed $raw): ?int
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        if (is_string($raw)) {
            $raw = trim($raw);
            if ($raw === '') {
                return null;
            }
            if (preg_match('/(\d{1,2})/', $raw, $m) !== 1) {
                return null;
            }
            $raw = (int) $m[1];
        }

        if (!is_int($raw) && !is_float($raw)) {
            return null;
        }

        $rate = (int) $raw;

        return in_array($rate, VoucherTaxKeys::allowedTaxRates(), true) ? $rate : null;
    }

    /**
     * Kernlogik ohne DB — für Selftest und Suggest.
     *
     * @param list<array{account_number?: string, name?: string, section?: string, skr_type?: string}> $taxFilteredRows
     * @param array{account_number?: string, name?: string}|null $revenueRow
     * @return array{
     *   tax_rate: int|null,
     *   tax_source: string|null,
     *   account: array{number: string, name: string, match_key: string}|null,
     *   account_candidates: list<array{number: string, name: string}>,
     *   hints: array{tax: string, account: string}
     * }
     */
    public static function buildSuggestion(
        string $voucherType,
        ?int $analyzedTaxRate,
        string $skrType,
        ?array $revenueRow,
        array $taxFilteredRows
    ): array {
        $voucherType = VoucherRepository::normalizeVoucherType($voucherType !== '' ? $voucherType : 'expense');
        $skrType = ChartOfAccountsSettings::sanitizeSkrType($skrType);
        $taxRate = self::normalizeAnalyzedTaxRate($analyzedTaxRate);
        $taxSource = $taxRate !== null ? self::TAX_SOURCE_ANALYSIS : null;

        $account = null;
        $candidates = [];

        if (LedgerAccounts::isIncomeDirection($voucherType) && $taxRate !== null && $revenueRow !== null) {
            $number = trim((string) ($revenueRow['account_number'] ?? ''));
            $name = trim((string) ($revenueRow['name'] ?? ''));
            if ($number !== '') {
                $account = [
                    'number' => $number,
                    'name' => $name,
                    'match_key' => self::MATCH_REVENUE_DEFAULT,
                ];
            }
        }

        if ($account === null && $taxRate !== null) {
            $normalized = [];
            foreach ($taxFilteredRows as $row) {
                $number = trim((string) ($row['account_number'] ?? ''));
                if ($number === '') {
                    continue;
                }
                $normalized[] = [
                    'number' => $number,
                    'name' => trim((string) ($row['name'] ?? '')),
                ];
            }

            if (count($normalized) === 1) {
                $account = [
                    'number' => $normalized[0]['number'],
                    'name' => $normalized[0]['name'],
                    'match_key' => self::MATCH_TAX_FILTERED_UNIQUE,
                ];
            } else {
                $candidates = array_slice($normalized, 0, self::CANDIDATE_LIMIT);
            }
        }

        if ($taxRate === null && $account !== null) {
            $inferred = ChartAccountBookingEligibility::inferTaxRateFromAccountName((string) ($account['name'] ?? ''));
            $inferred = self::normalizeAnalyzedTaxRate($inferred);
            if ($inferred !== null) {
                $taxRate = $inferred;
                $taxSource = self::TAX_SOURCE_ACCOUNT;
            }
        }

        return [
            'tax_rate' => $taxRate,
            'tax_source' => $taxSource,
            'account' => $account,
            'account_candidates' => $candidates,
            'hints' => self::buildHints($taxRate, $account, $candidates),
        ];
    }

    /**
     * Live-Vorschlag aus Instanz-SKR. Schreibt nichts.
     *
     * @return array{
     *   tax_rate: int|null,
     *   tax_source: string|null,
     *   account: array{number: string, name: string, match_key: string}|null,
     *   account_candidates: list<array{number: string, name: string}>,
     *   hints: array{tax: string, account: string}
     * }
     */
    public static function suggest(string $voucherType = '', mixed $analyzedTaxRate = null, ?string $skrType = null): array
    {
        $skrType = ChartOfAccountsSettings::sanitizeSkrType($skrType ?? ChartOfAccountsSettings::activeSkrType());
        $voucherType = VoucherRepository::normalizeVoucherType($voucherType !== '' ? $voucherType : 'expense');
        $taxRate = self::normalizeAnalyzedTaxRate($analyzedTaxRate);

        if (!Database::isConfigured()) {
            return self::buildSuggestion($voucherType, $taxRate, $skrType, null, []);
        }

        ChartAccountRepository::ensureSeeded($skrType);

        $revenueRow = null;
        if (LedgerAccounts::isIncomeDirection($voucherType) && $taxRate !== null) {
            $number = LedgerAccounts::revenueAccount($skrType, $taxRate);
            $found = ChartAccountRepository::findByNumber($number, $skrType);
            if ($found !== null
                && ChartAccountBookingEligibility::isSearchableRowForVoucherType($found, $voucherType)) {
                $revenueRow = $found;
            }
        }

        $taxFiltered = [];
        if ($taxRate !== null && $revenueRow === null) {
            $taxFiltered = self::loadTaxFilteredSearchable($voucherType, $skrType, $taxRate);
        }

        return self::buildSuggestion($voucherType, $taxRate, $skrType, $revenueRow, $taxFiltered);
    }

    /**
     * Optional voucher_id: Belegart nachlesen (kein tax_rate vom Entwurf als Analyse).
     *
     * @return array{
     *   tax_rate: int|null,
     *   tax_source: string|null,
     *   account: array{number: string, name: string, match_key: string}|null,
     *   account_candidates: list<array{number: string, name: string}>,
     *   hints: array{tax: string, account: string}
     * }
     */
    public static function suggestForRequest(
        string $voucherType,
        mixed $analyzedTaxRate,
        int $voucherId = 0,
        ?string $skrType = null
    ): array {
        if ($voucherId > 0 && Database::isConfigured()) {
            $voucher = VoucherRepository::findById($voucherId);
            if ($voucher !== null && trim($voucherType) === '') {
                $voucherType = (string) ($voucher['voucher_type'] ?? 'expense');
            }
        }

        return self::suggest($voucherType, $analyzedTaxRate, $skrType);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function loadTaxFilteredSearchable(string $voucherType, string $skrType, int $taxRate): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, skr_type, account_number, name, account_class, section, is_active, hints_json
             FROM dg_chart_accounts
             WHERE skr_type = :skr_type AND is_active = 1
             ORDER BY account_number ASC'
        );
        $stmt->execute(['skr_type' => $skrType]);

        $matches = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            if (!ChartAccountBookingEligibility::isSearchableRowForVoucherType($row, $voucherType)) {
                continue;
            }
            if (!ChartAccountBookingEligibility::matchesVoucherTaxRate((string) ($row['name'] ?? ''), $taxRate)) {
                continue;
            }
            $matches[] = $row;
        }

        return $matches;
    }

    /**
     * @param array{number: string, name: string, match_key: string}|null $account
     * @param list<array{number: string, name: string}> $candidates
     * @return array{tax: string, account: string}
     */
    private static function buildHints(?int $taxRate, ?array $account, array $candidates): array
    {
        $taxHint = $taxRate === null
            ? self::HINT_TAX_CHECK
            : ('Vorschlag Steuersatz: ' . $taxRate . ' %.');

        if ($account !== null) {
            $label = $account['number'];
            if ($account['name'] !== '') {
                $label .= ' — ' . $account['name'];
            }
            $accountHint = 'Vorschlag Konto: ' . $label . '.';
        } elseif ($candidates !== []) {
            $accountHint = self::HINT_ACCOUNT_AMBIGUOUS;
        } else {
            $accountHint = self::HINT_ACCOUNT_CHOOSE;
        }

        return [
            'tax' => $taxHint,
            'account' => $accountHint,
        ];
    }
}
