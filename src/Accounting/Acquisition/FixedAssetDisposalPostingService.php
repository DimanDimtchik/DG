<?php
declare(strict_types=1);

/**
 * Abgang/Verkauf: Vorschau Restbuchwert/Buchungssätze → Freigabe Ledger source=asset_disposal.
 * Nur nach Bestätigung; gesperrtes Geschäftsjahr blockiert; danach keine weitere AfA.
 */
final class FixedAssetDisposalPostingService
{
    public const SOURCE = 'asset_disposal';

    /** Endnutzer-Hinweis: Vorschau allein bucht nichts. */
    public static function previewNotice(): string
    {
        return 'Die Vorschau zeigt Restbuchwert und Buchungssätze für den Abgang. '
            . 'Erst nach „Abgang buchen“ entsteht eine Journalbuchung und die Anlagenkarte '
            . 'wird auf „Abgegangen“ gesetzt — danach ist keine Abschreibung mehr möglich.';
    }

    /**
     * Vorschau Abgang (inkl. Buchungszeilen).
     *
     * @param array{
     *   disposal_date?: string,
     *   sale_proceeds?: float|int|string,
     *   proceeds_account?: string,
     *   pnl_account?: string,
     *   disposal_note?: string
     * } $input
     * @return array<string, mixed>
     */
    public static function preview(int $assetId, array $input = []): array
    {
        FixedAssetRepository::ensureReady();
        $asset = FixedAssetRepository::findById($assetId);
        if ($asset === null) {
            throw new InvalidArgumentException('Anlage nicht gefunden.');
        }

        return self::buildPreview($asset, $input);
    }

    /**
     * Freigabe: Journal source=asset_disposal + Event + Status disposed.
     *
     * @param array{
     *   disposal_date?: string,
     *   sale_proceeds?: float|int|string,
     *   proceeds_account?: string,
     *   pnl_account?: string,
     *   disposal_note?: string
     * } $input
     * @return array{
     *   event_id: int,
     *   manual_batch_id: int|null,
     *   amount: float,
     *   book_value: float,
     *   sale_proceeds: float,
     *   posting_date: string,
     *   status: string
     * }
     */
    public static function post(int $assetId, array $input = [], ?int $userId = null): array
    {
        FixedAssetRepository::ensureReady();
        if (!Database::isConfigured()) {
            throw new RuntimeException('Datenbank nicht verbunden.');
        }

        $preview = self::preview($assetId, $input);
        if (empty($preview['can_post'])) {
            $reason = trim((string) ($preview['reason'] ?? ''));
            throw new InvalidArgumentException(
                $reason !== ''
                    ? $reason
                    : 'Abgang kann für diese Anlage nicht gebucht werden.'
            );
        }

        $fiscalYear = (int) ($preview['fiscal_year'] ?? 0);
        if (FiscalYearService::isClosed($fiscalYear)) {
            throw new InvalidArgumentException(
                'Geschäftsjahr ' . $fiscalYear . ' ist abgeschlossen — Abgang kann nicht gebucht werden.'
            );
        }

        $existing = FixedAssetRepository::findEvent(
            $assetId,
            FixedAssetRepository::EVENT_DISPOSAL,
            $fiscalYear
        );
        if ($existing !== null) {
            throw new InvalidArgumentException('Für diese Anlage ist der Abgang in diesem Jahr bereits freigegeben.');
        }
        if (FixedAssetRepository::hasDisposalEvent($assetId)) {
            throw new InvalidArgumentException('Für diese Anlage ist bereits ein Abgang freigegeben.');
        }

        $postingDate = (string) $preview['posting_date'];
        $bookValue = round((float) ($preview['book_value'] ?? 0), 2);
        $saleProceeds = round((float) ($preview['sale_proceeds'] ?? 0), 2);
        $lines = is_array($preview['lines'] ?? null) ? $preview['lines'] : [];
        $amount = round((float) ($preview['amount'] ?? 0), 2);

        $assetNumber = (string) ($preview['asset_number'] ?? '');
        $name = (string) ($preview['name'] ?? '');
        $description = sprintf(
            'Abgang %s%s',
            $assetNumber,
            $name !== '' ? (' — ' . $name) : ''
        );
        if (mb_strlen($description) > 500) {
            $description = mb_substr($description, 0, 500);
        }

        $batchId = null;
        if ($lines !== []) {
            $batchId = ManualLedgerService::createBatch(
                $postingDate,
                $description,
                $lines,
                $userId,
                self::SOURCE
            );
        }

        $note = trim((string) ($preview['disposal_note'] ?? ''));
        if ($note === '') {
            $note = $description;
        }

        try {
            $eventId = FixedAssetRepository::insertEvent([
                'asset_id' => $assetId,
                'kind' => FixedAssetRepository::EVENT_DISPOSAL,
                'fiscal_year' => $fiscalYear,
                'event_date' => $postingDate,
                'amount' => $amount,
                'manual_batch_id' => $batchId,
                'note' => $note,
                'created_by' => $userId !== null && $userId > 0 ? $userId : null,
            ]);
            FixedAssetRepository::markDisposed(
                $assetId,
                $postingDate,
                $note,
                $bookValue
            );
        } catch (Throwable $e) {
            if ($batchId !== null) {
                throw new RuntimeException(
                    'Abgang wurde im Journal gebucht (Stapel #' . $batchId
                    . '), Ereignis konnte nicht gespeichert werden: ' . $e->getMessage(),
                    0,
                    $e
                );
            }
            throw $e;
        }

        return [
            'event_id' => $eventId,
            'manual_batch_id' => $batchId,
            'amount' => $amount,
            'book_value' => $bookValue,
            'sale_proceeds' => $saleProceeds,
            'posting_date' => $postingDate,
            'status' => FixedAssetRepository::STATUS_DISPOSED,
        ];
    }

    /**
     * @param array<string, mixed> $asset
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function buildPreview(array $asset, array $input): array
    {
        $assetId = (int) ($asset['id'] ?? 0);
        $assetNumber = (string) ($asset['asset_number'] ?? '');
        $name = (string) ($asset['name'] ?? '');
        $assetAccount = trim((string) ($asset['asset_account'] ?? ''));
        $expenseAccount = trim((string) ($asset['expense_account'] ?? ''));
        $bookValue = round((float) ($asset['book_value_net'] ?? 0), 2);
        if ($bookValue < 0) {
            $bookValue = 0.0;
        }

        $disposalDate = self::normalizeDate(
            (string) ($input['disposal_date'] ?? $asset['disposed_at'] ?? date('Y-m-d'))
        );
        $fiscalYear = (int) substr($disposalDate, 0, 4);
        $yearClosed = FiscalYearService::isClosed($fiscalYear);

        $saleProceeds = self::normalizeMoney($input['sale_proceeds'] ?? 0);
        $proceedsAccount = self::normalizeAccount(
            (string) ($input['proceeds_account'] ?? '')
        );
        $pnlAccount = self::normalizeAccount(
            (string) ($input['pnl_account'] ?? $expenseAccount)
        );
        if ($pnlAccount === '') {
            $pnlAccount = $expenseAccount;
        }
        $disposalNote = mb_substr(trim((string) ($input['disposal_note'] ?? $asset['disposal_note'] ?? '')), 0, 500);

        $alreadyDisposed = strtolower(trim((string) ($asset['status'] ?? '')))
            === FixedAssetRepository::STATUS_DISPOSED;
        $existingEvent = $assetId > 0
            ? FixedAssetRepository::findEvent($assetId, FixedAssetRepository::EVENT_DISPOSAL, $fiscalYear)
            : null;
        $anyDisposal = $assetId > 0 && FixedAssetRepository::hasDisposalEvent($assetId);
        $alreadyPosted = $existingEvent !== null || $anyDisposal || $alreadyDisposed;

        $marker = self::documentMarker($assetId, $fiscalYear);
        $lines = [];
        $reason = '';
        $eligible = true;

        if ($alreadyPosted) {
            $eligible = false;
            $reason = 'Abgang ist bereits freigegeben.';
            if ($existingEvent !== null) {
                $saleProceeds = round((float) ($existingEvent['amount'] ?? $saleProceeds), 2);
            }
        } elseif ($yearClosed) {
            $eligible = false;
            $reason = 'Geschäftsjahr ist abgeschlossen — kein neuer Abgang möglich.';
        } elseif ($assetAccount === '') {
            $eligible = false;
            $reason = 'Bestandskonto muss auf der Anlagenkarte gesetzt sein.';
        } elseif ($saleProceeds > 0.0 && $proceedsAccount === '') {
            $eligible = false;
            $reason = 'Bei Verkaufserlös bitte das Gegenkonto (Bank/Kasse/Forderung) angeben.';
        } elseif (self::needsPnlAccount($bookValue, $saleProceeds) && $pnlAccount === '') {
            $eligible = false;
            $reason = 'GuV-Konto für Restbuchwert bzw. Differenz fehlt (AfA-Aufwandskonto der Karte prüfen).';
        }

        if ($eligible) {
            $lines = self::buildLines(
                $assetAccount,
                $pnlAccount,
                $proceedsAccount,
                $bookValue,
                $saleProceeds,
                $disposalDate,
                $marker,
                $assetNumber
            );
            if (($bookValue > 0.0 || $saleProceeds > 0.0) && $lines === []) {
                $eligible = false;
                $reason = 'Keine gültigen Buchungszeilen für den Abgang.';
            }
        }

        // Betrag für Event: max(Restbuchwert, Verkaufserlös) — prüfbarer Hauptbetrag
        $amount = round(max($bookValue, $saleProceeds), 2);
        if ($alreadyPosted && $existingEvent !== null) {
            $amount = round((float) ($existingEvent['amount'] ?? $amount), 2);
        }

        $pnlDiff = round($saleProceeds - $bookValue, 2);

        return [
            'asset_id' => $assetId,
            'asset_number' => $assetNumber,
            'name' => $name,
            'asset_account' => $assetAccount,
            'expense_account' => $expenseAccount,
            'pnl_account' => $pnlAccount,
            'proceeds_account' => $proceedsAccount,
            'fiscal_year' => $fiscalYear,
            'posting_date' => $disposalDate,
            'disposal_date' => $disposalDate,
            'disposal_note' => $disposalNote,
            'book_value' => $bookValue,
            'sale_proceeds' => $saleProceeds,
            'pnl_difference' => $pnlDiff,
            'amount' => $amount,
            'eligible' => $eligible,
            'reason' => $reason,
            'already_posted' => $alreadyPosted,
            'year_closed' => $yearClosed,
            'can_post' => $eligible && !$alreadyPosted && !$yearClosed,
            'event_id' => $existingEvent !== null ? (int) ($existingEvent['id'] ?? 0) : null,
            'manual_batch_id' => $existingEvent !== null ? ($existingEvent['manual_batch_id'] ?? null) : null,
            'lines' => $lines,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function buildLines(
        string $assetAccount,
        string $pnlAccount,
        string $proceedsAccount,
        float $bookValue,
        float $saleProceeds,
        string $postingDate,
        string $marker,
        string $assetNumber
    ): array {
        $desc = 'Abgang' . ($assetNumber !== '' ? (' · ' . $assetNumber) : '');
        $lines = [];

        // Fall A: Ausbuchung ohne Erlös
        if ($saleProceeds <= 0.0 && $bookValue > 0.0) {
            if ($pnlAccount === '' || $assetAccount === '') {
                return [];
            }
            $lines[] = self::line($pnlAccount, $assetAccount, 'debit', $bookValue, $desc . ' Restbuchwert', $marker, $assetNumber, $postingDate);
            $lines[] = self::line($assetAccount, $pnlAccount, 'credit', $bookValue, $desc . ' Restbuchwert', $marker, $assetNumber, $postingDate);

            return $lines;
        }

        // Fall B/C: mit Verkaufserlös
        if ($saleProceeds > 0.0) {
            if ($proceedsAccount === '') {
                return [];
            }
            $diff = round($saleProceeds - $bookValue, 2);

            if ($bookValue <= 0.0) {
                // Voll abgeschrieben: Erlös = Ertrag
                if ($pnlAccount === '') {
                    return [];
                }
                $lines[] = self::line($proceedsAccount, $pnlAccount, 'debit', $saleProceeds, $desc . ' Verkaufserlös', $marker, $assetNumber, $postingDate);
                $lines[] = self::line($pnlAccount, $proceedsAccount, 'credit', $saleProceeds, $desc . ' Verkaufserlös', $marker, $assetNumber, $postingDate);

                return $lines;
            }

            // Restbuchwert ausbuchen + Erlös; Differenz über GuV
            if (abs($diff) < 0.001) {
                // Erlös = Restbuchwert: Bank an Bestand
                $lines[] = self::line($proceedsAccount, $assetAccount, 'debit', $saleProceeds, $desc . ' Verkauf', $marker, $assetNumber, $postingDate);
                $lines[] = self::line($assetAccount, $proceedsAccount, 'credit', $bookValue, $desc . ' Verkauf', $marker, $assetNumber, $postingDate);

                return $lines;
            }

            if ($pnlAccount === '') {
                return [];
            }

            if ($diff > 0.0) {
                // Buchgewinn: Bank an Bestand + Ertrag
                $lines[] = self::line($proceedsAccount, $assetAccount, 'debit', $saleProceeds, $desc . ' Verkauf', $marker, $assetNumber, $postingDate);
                $lines[] = self::line($assetAccount, $proceedsAccount, 'credit', $bookValue, $desc . ' Restbuchwert', $marker, $assetNumber, $postingDate);
                $lines[] = self::line($pnlAccount, $proceedsAccount, 'credit', $diff, $desc . ' Buchgewinn', $marker, $assetNumber, $postingDate);
            } else {
                // Buchverlust: Bank + Aufwand an Bestand
                $loss = abs($diff);
                $lines[] = self::line($proceedsAccount, $assetAccount, 'debit', $saleProceeds, $desc . ' Verkauf', $marker, $assetNumber, $postingDate);
                $lines[] = self::line($pnlAccount, $assetAccount, 'debit', $loss, $desc . ' Buchverlust', $marker, $assetNumber, $postingDate);
                $lines[] = self::line($assetAccount, $proceedsAccount, 'credit', $bookValue, $desc . ' Restbuchwert', $marker, $assetNumber, $postingDate);
            }

            return $lines;
        }

        // Fall D: Restbuchwert 0, kein Erlös — keine Journalzeilen
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private static function line(
        string $account,
        string $contra,
        string $side,
        float $amount,
        string $description,
        string $marker,
        string $assetNumber,
        string $postingDate
    ): array {
        return [
            'account_number' => $account,
            'contra_account' => $contra,
            'side' => $side,
            'amount' => round($amount, 2),
            'description' => $description,
            'document_field1' => $marker,
            'document_field2' => $assetNumber,
            'posting_date' => $postingDate,
        ];
    }

    public static function documentMarker(int $assetId, int $fiscalYear): string
    {
        return mb_substr('abg:' . $assetId . ':' . $fiscalYear, 0, 36);
    }

    /** GuV-Konto nötig bei Ausbuchung Restbuchwert oder Erlös≠Restbuchwert. */
    private static function needsPnlAccount(float $bookValue, float $saleProceeds): bool
    {
        if ($bookValue > 0.0 && $saleProceeds <= 0.0) {
            return true;
        }
        if ($saleProceeds > 0.0 && $bookValue <= 0.0) {
            return true;
        }
        if ($saleProceeds > 0.0 && $bookValue > 0.0 && abs($saleProceeds - $bookValue) >= 0.001) {
            return true;
        }

        return false;
    }

    private static function normalizeDate(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $value, $m) !== 1) {
            throw new InvalidArgumentException('Abgangsdatum ist ungültig.');
        }
        $date = $m[1];
        $y = (int) substr($date, 0, 4);
        if ($y < 1900 || $y > 2100) {
            throw new InvalidArgumentException('Abgangsdatum liegt außerhalb des zulässigen Bereichs.');
        }
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if ($dt === false || $dt->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('Abgangsdatum ist ungültig.');
        }

        return $date;
    }

    private static function normalizeMoney(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            $n = (float) $value;
        } else {
            $s = trim((string) $value);
            if ($s === '') {
                return 0.0;
            }
            $s = str_replace([' ', "\xc2\xa0"], '', $s);
            if (str_contains($s, ',') && str_contains($s, '.')) {
                $s = str_replace('.', '', $s);
                $s = str_replace(',', '.', $s);
            } elseif (str_contains($s, ',')) {
                $s = str_replace(',', '.', $s);
            }
            if (!is_numeric($s)) {
                throw new InvalidArgumentException('Verkaufserlös ist ungültig.');
            }
            $n = (float) $s;
        }
        $n = round($n, 2);
        if ($n < 0.0) {
            throw new InvalidArgumentException('Verkaufserlös darf nicht negativ sein.');
        }

        return $n;
    }

    private static function normalizeAccount(string $account): string
    {
        $digits = preg_replace('/\D/', '', $account) ?? '';

        return mb_substr($digits, 0, 16);
    }
}
