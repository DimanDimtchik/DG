<?php
declare(strict_types=1);

/**
 * Jahres-AfA-Berechnung für Anlagenkarten (Welle 1): linear / GWG / IT-Sofort.
 * Nur Beträge und Restbuchwert — kein Ledger, kein Event-Insert.
 */
final class FixedAssetDepreciationCalculator
{
    /**
     * AfA-Betrag für ein Geschäftsjahr (Kalenderjahr = Geschäftsjahr).
     *
     * @param array<string, mixed> $asset Felder wie Anlagenkarte (acquisition_*, useful_life_years, afa_method, …)
     * @return array{
     *   fiscal_year: int,
     *   method: string,
     *   amount: float,
     *   book_value_before: float,
     *   book_value_after: float,
     *   months_in_year: int|null,
     *   annual_full: float|null,
     *   eligible: bool,
     *   reason: string,
     *   warning: string|null
     * }
     */
    public static function forFiscalYear(array $asset, int $fiscalYear): array
    {
        if ($fiscalYear < 1900 || $fiscalYear > 2100) {
            throw new InvalidArgumentException('Geschäftsjahr ist ungültig.');
        }

        $cost = self::money((float) ($asset['acquisition_cost_net'] ?? 0));
        if ($cost < 0) {
            throw new InvalidArgumentException('Anschaffungskosten netto müssen ≥ 0 sein.');
        }

        $accumulated = self::money((float) ($asset['accumulated_depreciation'] ?? 0));
        if ($accumulated < 0) {
            throw new InvalidArgumentException('Kumulierte Abschreibung darf nicht negativ sein.');
        }

        $acquisitionDate = self::requireDate((string) ($asset['acquisition_date'] ?? ''));
        $acqYear = (int) substr($acquisitionDate, 0, 4);
        $acqMonth = (int) substr($acquisitionDate, 5, 2);

        $method = strtolower(trim((string) ($asset['afa_method'] ?? FixedAssetRepository::METHOD_LINEAR)));
        if ($method === '') {
            $method = FixedAssetRepository::METHOD_LINEAR;
        }
        if (!isset(FixedAssetRepository::methodOptions()[$method])) {
            throw new InvalidArgumentException('Ungültige Abschreibungsmethode.');
        }

        $bookBefore = self::bookValue($cost, $accumulated);
        $base = self::emptyResult($fiscalYear, $method, $bookBefore);

        if ($cost <= 0.0) {
            return self::withReason($base, false, 'Keine Anschaffungskosten — keine Abschreibung.');
        }

        if (self::isDisposedOnOrBeforeYear($asset, $fiscalYear)) {
            return self::withReason($base, false, 'Anlage ist abgegangen — keine Abschreibung mehr.');
        }

        if ($fiscalYear < $acqYear) {
            return self::withReason($base, false, 'Anschaffung liegt nach diesem Geschäftsjahr.');
        }

        if ($bookBefore <= 0.0) {
            return self::withReason($base, false, 'Restbuchwert ist bereits 0.');
        }

        return match ($method) {
            FixedAssetRepository::METHOD_GWG => self::computeImmediate(
                $base,
                $cost,
                $bookBefore,
                $fiscalYear,
                $acqYear,
                true
            ),
            FixedAssetRepository::METHOD_IT_IMMEDIATE => self::computeImmediate(
                $base,
                $cost,
                $bookBefore,
                $fiscalYear,
                $acqYear,
                false
            ),
            default => self::computeLinear(
                $base,
                $cost,
                $bookBefore,
                $fiscalYear,
                $acqYear,
                $acqMonth,
                (int) ($asset['useful_life_years'] ?? 0)
            ),
        };
    }

    /**
     * Restbuchwert (nie negativ).
     */
    public static function bookValue(float $acquisitionCostNet, float $accumulatedDepreciation): float
    {
        return max(0.0, self::money($acquisitionCostNet) - self::money($accumulatedDepreciation));
    }

    /**
     * @param array{
     *   fiscal_year: int,
     *   method: string,
     *   amount: float,
     *   book_value_before: float,
     *   book_value_after: float,
     *   months_in_year: int|null,
     *   annual_full: float|null,
     *   eligible: bool,
     *   reason: string,
     *   warning: string|null
     * } $base
     * @return array{
     *   fiscal_year: int,
     *   method: string,
     *   amount: float,
     *   book_value_before: float,
     *   book_value_after: float,
     *   months_in_year: int|null,
     *   annual_full: float|null,
     *   eligible: bool,
     *   reason: string,
     *   warning: string|null
     * }
     */
    private static function computeLinear(
        array $base,
        float $cost,
        float $bookBefore,
        int $fiscalYear,
        int $acqYear,
        int $acqMonth,
        int $usefulLifeYears,
    ): array {
        if ($usefulLifeYears < 1 || $usefulLifeYears > 100) {
            throw new InvalidArgumentException('Nutzungsdauer muss zwischen 1 und 100 Jahren liegen.');
        }

        $annualFull = self::money($cost / $usefulLifeYears);
        $months = 12;
        if ($fiscalYear === $acqYear) {
            // Anschaffungsmonat zählt voll (pro rata temporis, kaufmännisch).
            $months = 13 - $acqMonth;
        }

        $raw = self::money($annualFull * ($months / 12.0));
        $amount = min($raw, $bookBefore);
        $amount = self::money($amount);
        $bookAfter = self::money($bookBefore - $amount);

        $base['amount'] = $amount;
        $base['book_value_after'] = $bookAfter;
        $base['months_in_year'] = $months;
        $base['annual_full'] = $annualFull;
        $base['eligible'] = $amount > 0.0;
        $base['reason'] = $amount > 0.0
            ? ($fiscalYear === $acqYear
                ? 'Lineare AfA anteilig ab Anschaffungsmonat (' . $months . '/12).'
                : 'Lineare Jahres-AfA.')
            : 'Kein Abschreibungsbetrag in diesem Jahr.';
        $base['warning'] = null;

        return $base;
    }

    /**
     * @param array{
     *   fiscal_year: int,
     *   method: string,
     *   amount: float,
     *   book_value_before: float,
     *   book_value_after: float,
     *   months_in_year: int|null,
     *   annual_full: float|null,
     *   eligible: bool,
     *   reason: string,
     *   warning: string|null
     * } $base
     * @return array{
     *   fiscal_year: int,
     *   method: string,
     *   amount: float,
     *   book_value_before: float,
     *   book_value_after: float,
     *   months_in_year: int|null,
     *   annual_full: float|null,
     *   eligible: bool,
     *   reason: string,
     *   warning: string|null
     * }
     */
    private static function computeImmediate(
        array $base,
        float $cost,
        float $bookBefore,
        int $fiscalYear,
        int $acqYear,
        bool $enforceGwgLimit,
    ): array {
        if ($enforceGwgLimit && $cost > AfaCatalog::GWG_NETTO_LIMIT) {
            throw new InvalidArgumentException(
                'GWG-Methode nur bis ' . number_format(AfaCatalog::GWG_NETTO_LIMIT, 2, ',', '.')
                . ' € netto — bitte auf lineare Abschreibung umstellen.'
            );
        }

        if ($fiscalYear !== $acqYear) {
            return self::withReason(
                $base,
                false,
                $enforceGwgLimit
                    ? 'GWG-Sofortabschreibung nur im Anschaffungsjahr.'
                    : 'IT-Sofortabschreibung nur im Anschaffungsjahr.'
            );
        }

        $amount = min($cost, $bookBefore);
        $amount = self::money($amount);
        $base['amount'] = $amount;
        $base['book_value_after'] = self::money($bookBefore - $amount);
        $base['months_in_year'] = 12;
        $base['annual_full'] = $amount;
        $base['eligible'] = $amount > 0.0;
        $base['reason'] = $enforceGwgLimit
            ? 'GWG-Sofortabschreibung im Anschaffungsjahr.'
            : 'IT-Sofortabschreibung im Anschaffungsjahr.';
        $base['warning'] = null;

        return $base;
    }

    /**
     * Abgang im gleichen oder früheren Geschäftsjahr → keine AfA mehr (nach Freigabe Abgang).
     *
     * @param array<string, mixed> $asset
     */
    private static function isDisposedOnOrBeforeYear(array $asset, int $fiscalYear): bool
    {
        $disposedAt = trim((string) ($asset['disposed_at'] ?? ''));
        if ($disposedAt !== '' && preg_match('/^(\d{4})-\d{2}-\d{2}$/', $disposedAt, $m) === 1) {
            return (int) $m[1] <= $fiscalYear;
        }
        $status = strtolower(trim((string) ($asset['status'] ?? FixedAssetRepository::STATUS_ACTIVE)));
        if ($status === FixedAssetRepository::STATUS_DISPOSED) {
            // Abgang ohne Datum: keine AfA mehr berechnen.
            return true;
        }

        return false;
    }

    /**
     * @return array{
     *   fiscal_year: int,
     *   method: string,
     *   amount: float,
     *   book_value_before: float,
     *   book_value_after: float,
     *   months_in_year: int|null,
     *   annual_full: float|null,
     *   eligible: bool,
     *   reason: string,
     *   warning: string|null
     * }
     */
    private static function emptyResult(int $fiscalYear, string $method, float $bookBefore): array
    {
        return [
            'fiscal_year' => $fiscalYear,
            'method' => $method,
            'amount' => 0.0,
            'book_value_before' => $bookBefore,
            'book_value_after' => $bookBefore,
            'months_in_year' => null,
            'annual_full' => null,
            'eligible' => false,
            'reason' => '',
            'warning' => null,
        ];
    }

    /**
     * @param array{
     *   fiscal_year: int,
     *   method: string,
     *   amount: float,
     *   book_value_before: float,
     *   book_value_after: float,
     *   months_in_year: int|null,
     *   annual_full: float|null,
     *   eligible: bool,
     *   reason: string,
     *   warning: string|null
     * } $base
     * @return array{
     *   fiscal_year: int,
     *   method: string,
     *   amount: float,
     *   book_value_before: float,
     *   book_value_after: float,
     *   months_in_year: int|null,
     *   annual_full: float|null,
     *   eligible: bool,
     *   reason: string,
     *   warning: string|null
     * }
     */
    private static function withReason(array $base, bool $eligible, string $reason): array
    {
        $base['eligible'] = $eligible;
        $base['reason'] = $reason;

        return $base;
    }

    private static function requireDate(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '' || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
            throw new InvalidArgumentException('Anschaffungsdatum muss als JJJJ-MM-TT angegeben werden.');
        }
        $y = (int) $m[1];
        $mo = (int) $m[2];
        $d = (int) $m[3];
        if (!checkdate($mo, $d, $y) || $y < 1900 || $y > 2100) {
            throw new InvalidArgumentException('Anschaffungsdatum ist ungültig.');
        }

        return $raw;
    }

    private static function money(float $value): float
    {
        return round($value, 2);
    }
}
