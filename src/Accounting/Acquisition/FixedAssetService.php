<?php
declare(strict_types=1);

/**
 * Anlagenkarte anlegen / lesen / aktualisieren / listen — ohne Ledger und ohne AfA-Berechnung.
 * Validierung der Stammdaten (Datum, Kosten, ND, Methode, Konten-Strings).
 */
final class FixedAssetService
{
    /**
     * @param array<string, mixed> $input
     */
    public static function create(array $input, ?int $createdBy = null): int
    {
        $row = self::normalizeAndValidate($input);
        if ($createdBy !== null && $createdBy > 0) {
            $row['created_by'] = $createdBy;
        } else {
            $row['created_by'] = null;
        }
        $row['accumulated_depreciation'] = 0.0;
        $row['disposed_at'] = null;
        $row['disposal_note'] = '';
        if (($row['status'] ?? '') === FixedAssetRepository::STATUS_DISPOSED) {
            throw new InvalidArgumentException('Neue Anlagenkarte darf nicht bereits als abgegangen angelegt werden.');
        }
        $row['status'] = FixedAssetRepository::STATUS_ACTIVE;

        $dup = FixedAssetRepository::findByNumber((string) $row['asset_number']);
        if ($dup !== null) {
            throw new InvalidArgumentException('Anlagennummer ist bereits vergeben.');
        }

        return FixedAssetRepository::insert($row);
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function update(int $id, array $input): void
    {
        $existing = FixedAssetRepository::findById($id);
        if ($existing === null) {
            throw new InvalidArgumentException('Anlage nicht gefunden.');
        }

        $merged = array_merge($existing, $input);
        // Status nur behalten wenn nicht explizit gesetzt — Abgang-Pfad bleibt AF8.
        if (!array_key_exists('status', $input)) {
            $merged['status'] = $existing['status'];
        }
        $row = self::normalizeAndValidate($merged);

        if ((string) $row['asset_number'] !== (string) $existing['asset_number']) {
            $dup = FixedAssetRepository::findByNumber((string) $row['asset_number']);
            if ($dup !== null && (int) $dup['id'] !== $id) {
                throw new InvalidArgumentException('Anlagennummer ist bereits vergeben.');
            }
        }

        // Abgang-Status nur über späteren Abgangs-Pfad setzen — hier ablehnen, wenn neu disposed.
        if (
            (string) $existing['status'] !== FixedAssetRepository::STATUS_DISPOSED
            && (string) $row['status'] === FixedAssetRepository::STATUS_DISPOSED
        ) {
            throw new InvalidArgumentException('Abgang bitte über den Abgangs-Vorgang buchen, nicht über Stammdaten.');
        }

        FixedAssetRepository::update($id, [
            'asset_number' => $row['asset_number'],
            'name' => $row['name'],
            'status' => $row['status'],
            'acquisition_date' => $row['acquisition_date'],
            'acquisition_cost_net' => $row['acquisition_cost_net'],
            'useful_life_years' => $row['useful_life_years'],
            'afa_method' => $row['afa_method'],
            'afa_preset' => $row['afa_preset'],
            'asset_account' => $row['asset_account'],
            'expense_account' => $row['expense_account'],
            'article_id' => $row['article_id'],
            'source_voucher_id' => $row['source_voucher_id'],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(int $id): ?array
    {
        return FixedAssetRepository::findById($id);
    }

    /**
     * @param array{status?: string, year?: int, limit?: int} $filters
     * @return list<array<string, mixed>>
     */
    public static function list(array $filters = []): array
    {
        return FixedAssetRepository::list($filters);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalizeAndValidate(array $input): array
    {
        $assetNumber = trim((string) ($input['asset_number'] ?? ''));
        if ($assetNumber === '' || mb_strlen($assetNumber) > 32) {
            throw new InvalidArgumentException('Anlagennummer ist Pflicht (max. 32 Zeichen).');
        }
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._\-\/]*$/', $assetNumber)) {
            throw new InvalidArgumentException('Anlagennummer enthält ungültige Zeichen.');
        }

        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 255) {
            throw new InvalidArgumentException('Bezeichnung ist Pflicht (max. 255 Zeichen).');
        }

        $status = trim((string) ($input['status'] ?? FixedAssetRepository::STATUS_ACTIVE));
        if ($status === '') {
            $status = FixedAssetRepository::STATUS_ACTIVE;
        }
        if (!isset(FixedAssetRepository::statusOptions()[$status])) {
            throw new InvalidArgumentException('Ungültiger Anlagenstatus.');
        }

        $acquisitionDate = self::requireDate($input['acquisition_date'] ?? null, 'Anschaffungsdatum');

        $cost = self::parseMoney($input['acquisition_cost_net'] ?? null);
        if ($cost === null || $cost < 0) {
            throw new InvalidArgumentException('Anschaffungskosten netto müssen ≥ 0 sein.');
        }
        $cost = round($cost, 2);
        if ($cost > 9999999999.99) {
            throw new InvalidArgumentException('Anschaffungskosten sind zu hoch.');
        }

        $yearsRaw = $input['useful_life_years'] ?? null;
        if ($yearsRaw === null || $yearsRaw === '') {
            throw new InvalidArgumentException('Nutzungsdauer in Jahren ist Pflicht.');
        }
        $years = (int) $yearsRaw;
        if ($years < 1 || $years > 100) {
            throw new InvalidArgumentException('Nutzungsdauer muss zwischen 1 und 100 Jahren liegen.');
        }

        $method = strtolower(trim((string) ($input['afa_method'] ?? FixedAssetRepository::METHOD_LINEAR)));
        if ($method === '') {
            $method = FixedAssetRepository::METHOD_LINEAR;
        }
        if (!isset(FixedAssetRepository::methodOptions()[$method])) {
            throw new InvalidArgumentException('Ungültige Abschreibungsmethode.');
        }
        if ($method === FixedAssetRepository::METHOD_GWG && $cost > AfaCatalog::GWG_NETTO_LIMIT) {
            throw new InvalidArgumentException(
                'GWG-Methode nur bis ' . number_format(AfaCatalog::GWG_NETTO_LIMIT, 2, ',', '.') . ' € netto.'
            );
        }

        $preset = trim((string) ($input['afa_preset'] ?? ''));
        if (mb_strlen($preset) > 64) {
            throw new InvalidArgumentException('AfA-Preset ist zu lang.');
        }
        if ($preset !== '' && AfaCatalog::presetById($preset) === null) {
            throw new InvalidArgumentException('Unbekannter AfA-Typ.');
        }

        $assetAccount = self::requireAccountString($input['asset_account'] ?? '', 'Bestandskonto');
        $expenseAccount = self::requireAccountString($input['expense_account'] ?? '', 'AfA-Aufwandskonto');

        $articleId = self::nullablePositiveInt($input['article_id'] ?? null);
        $voucherId = self::nullablePositiveInt($input['source_voucher_id'] ?? null);

        return [
            'asset_number' => $assetNumber,
            'name' => $name,
            'status' => $status,
            'acquisition_date' => $acquisitionDate,
            'acquisition_cost_net' => $cost,
            'useful_life_years' => $years,
            'afa_method' => $method,
            'afa_preset' => $preset,
            'asset_account' => $assetAccount,
            'expense_account' => $expenseAccount,
            'article_id' => $articleId,
            'source_voucher_id' => $voucherId,
        ];
    }

    private static function requireDate(mixed $value, string $label): string
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '' || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
            throw new InvalidArgumentException($label . ' muss als JJJJ-MM-TT angegeben werden.');
        }
        $y = (int) $m[1];
        $mo = (int) $m[2];
        $d = (int) $m[3];
        if (!checkdate($mo, $d, $y) || $y < 1900 || $y > 2100) {
            throw new InvalidArgumentException($label . ' ist ungültig.');
        }

        return $raw;
    }

    private static function requireAccountString(mixed $value, string $label): string
    {
        $account = trim((string) ($value ?? ''));
        if ($account === '') {
            throw new InvalidArgumentException($label . ' ist Pflicht.');
        }
        if (mb_strlen($account) > 16) {
            throw new InvalidArgumentException($label . ' ist zu lang (max. 16 Zeichen).');
        }
        if (!preg_match('/^[0-9A-Za-z][0-9A-Za-z.\-\/]*$/', $account)) {
            throw new InvalidArgumentException($label . ' hat ein ungültiges Format.');
        }

        return $account;
    }

    private static function nullablePositiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $n = (int) $value;
        if ($n < 1) {
            return null;
        }

        return $n;
    }

    private static function parseMoney(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $str = trim((string) $value);
        $str = str_replace(["\xc2\xa0", ' ', '€'], '', $str);
        if ($str === '') {
            return null;
        }
        if (str_contains($str, ',') && str_contains($str, '.')) {
            $str = str_replace('.', '', $str);
            $str = str_replace(',', '.', $str);
        } elseif (str_contains($str, ',')) {
            $str = str_replace(',', '.', $str);
        }
        if (!is_numeric($str)) {
            return null;
        }

        return (float) $str;
    }
}
