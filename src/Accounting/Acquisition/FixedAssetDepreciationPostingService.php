<?php
declare(strict_types=1);

/**
 * AfA-Vorschau und Freigabe ins Ledger (source=depreciation).
 * Nur nach expliziter Bestätigung; gesperrtes Geschäftsjahr blockiert; eine AfA je Anlage+Jahr.
 */
final class FixedAssetDepreciationPostingService
{
    public const SOURCE = 'depreciation';

    /** Endnutzer-Hinweis: Vorschau allein bucht nichts. */
    public static function previewNotice(): string
    {
        return 'Die Vorschau zeigt Beträge und Konten für das gewählte Geschäftsjahr. '
            . 'Erst nach „Abschreibung buchen“ entsteht eine Journalbuchung — '
            . 'höchstens eine freigegebene Jahresabschreibung je Anlage.';
    }

    /**
     * Vorschau für alle Anlagenkarten eines Geschäftsjahres.
     *
     * @return list<array<string, mixed>>
     */
    public static function previewYear(int $fiscalYear): array
    {
        self::assertFiscalYear($fiscalYear);
        FixedAssetRepository::ensureReady();
        if (!Database::isConfigured() || !FixedAssetRepository::tablesReady()) {
            return [];
        }

        $yearClosed = FiscalYearService::isClosed($fiscalYear);
        $assets = FixedAssetRepository::list(['limit' => 2000]);
        $rows = [];
        foreach ($assets as $asset) {
            $acqYear = (int) substr((string) ($asset['acquisition_date'] ?? ''), 0, 4);
            if ($acqYear >= 1900 && $fiscalYear < $acqYear) {
                continue;
            }
            $preview = self::buildPreviewRow($asset, $fiscalYear, $yearClosed);
            if ($preview === null) {
                continue;
            }
            if (
                !$preview['already_posted']
                && !$preview['can_post']
                && !$preview['eligible']
                && (float) $preview['amount'] <= 0.0
                && empty($preview['year_closed'])
            ) {
                continue;
            }
            $rows[] = $preview;
        }

        usort(
            $rows,
            static function (array $a, array $b): int {
                $cmp = strcmp((string) ($a['asset_number'] ?? ''), (string) ($b['asset_number'] ?? ''));
                if ($cmp !== 0) {
                    return $cmp;
                }

                return ((int) ($a['asset_id'] ?? 0)) <=> ((int) ($b['asset_id'] ?? 0));
            }
        );

        return $rows;
    }

    /**
     * Vorschau einer Anlage (inkl. Buchungszeilen).
     *
     * @return array<string, mixed>
     */
    public static function previewAsset(int $assetId, int $fiscalYear): array
    {
        self::assertFiscalYear($fiscalYear);
        $asset = FixedAssetRepository::findById($assetId);
        if ($asset === null) {
            throw new InvalidArgumentException('Anlage nicht gefunden.');
        }
        $yearClosed = FiscalYearService::isClosed($fiscalYear);
        $preview = self::buildPreviewRow($asset, $fiscalYear, $yearClosed);
        if ($preview === null) {
            throw new InvalidArgumentException('Keine AfA-Vorschau für diese Anlage.');
        }

        return $preview;
    }

    /**
     * Freigabe: Journal source=depreciation + Event + Cache kumulierte AfA.
     *
     * @return array{event_id: int, manual_batch_id: int, amount: float, posting_date: string}
     */
    public static function postAsset(int $assetId, int $fiscalYear, ?int $userId = null): array
    {
        self::assertFiscalYear($fiscalYear);
        FixedAssetRepository::ensureReady();
        if (!Database::isConfigured()) {
            throw new RuntimeException('Datenbank nicht verbunden.');
        }

        if (FiscalYearService::isClosed($fiscalYear)) {
            throw new InvalidArgumentException(
                'Geschäftsjahr ' . $fiscalYear . ' ist abgeschlossen — Abschreibung kann nicht gebucht werden.'
            );
        }

        $existing = FixedAssetRepository::findEvent(
            $assetId,
            FixedAssetRepository::EVENT_DEPRECIATION,
            $fiscalYear
        );
        if ($existing !== null) {
            throw new InvalidArgumentException(
                'Für diese Anlage ist die Abschreibung ' . $fiscalYear . ' bereits freigegeben.'
            );
        }

        $preview = self::previewAsset($assetId, $fiscalYear);
        if (empty($preview['can_post'])) {
            $reason = trim((string) ($preview['reason'] ?? ''));
            throw new InvalidArgumentException(
                $reason !== ''
                    ? $reason
                    : 'Abschreibung kann für diese Anlage in diesem Jahr nicht gebucht werden.'
            );
        }

        $amount = round((float) $preview['amount'], 2);
        $postingDate = (string) $preview['posting_date'];
        $lines = is_array($preview['lines'] ?? null) ? $preview['lines'] : [];
        if ($amount <= 0.0 || count($lines) < 2) {
            throw new InvalidArgumentException('Kein buchbarer Abschreibungsbetrag.');
        }

        $assetNumber = (string) ($preview['asset_number'] ?? '');
        $name = (string) ($preview['name'] ?? '');
        $description = sprintf(
            'AfA %d · %s%s',
            $fiscalYear,
            $assetNumber,
            $name !== '' ? (' — ' . $name) : ''
        );
        if (mb_strlen($description) > 500) {
            $description = mb_substr($description, 0, 500);
        }

        $batchId = ManualLedgerService::createBatch(
            $postingDate,
            $description,
            $lines,
            $userId,
            self::SOURCE
        );

        try {
            $eventId = FixedAssetRepository::insertEvent([
                'asset_id' => $assetId,
                'kind' => FixedAssetRepository::EVENT_DEPRECIATION,
                'fiscal_year' => $fiscalYear,
                'event_date' => $postingDate,
                'amount' => $amount,
                'manual_batch_id' => $batchId,
                'note' => $description,
                'created_by' => $userId !== null && $userId > 0 ? $userId : null,
            ]);
            FixedAssetRepository::addAccumulatedDepreciation($assetId, $amount);
        } catch (Throwable $e) {
            // Journal existiert bereits (GoBD) — Fehler weiterreichen; Unique verhindert Doppel-Event.
            throw new RuntimeException(
                'Abschreibung wurde im Journal gebucht (Stapel #' . $batchId
                . '), Ereignis konnte nicht gespeichert werden: ' . $e->getMessage(),
                0,
                $e
            );
        }

        return [
            'event_id' => $eventId,
            'manual_batch_id' => $batchId,
            'amount' => $amount,
            'posting_date' => $postingDate,
        ];
    }

    /**
     * @param array<string, mixed> $asset
     * @return array<string, mixed>|null
     */
    private static function buildPreviewRow(array $asset, int $fiscalYear, bool $yearClosed): ?array
    {
        $assetId = (int) ($asset['id'] ?? 0);
        if ($assetId < 1) {
            return null;
        }

        $event = FixedAssetRepository::findEvent(
            $assetId,
            FixedAssetRepository::EVENT_DEPRECIATION,
            $fiscalYear
        );
        $alreadyPosted = $event !== null;

        try {
            $calc = FixedAssetDepreciationCalculator::forFiscalYear($asset, $fiscalYear);
        } catch (InvalidArgumentException $e) {
            return [
                'asset_id' => $assetId,
                'asset_number' => (string) ($asset['asset_number'] ?? ''),
                'name' => (string) ($asset['name'] ?? ''),
                'asset_account' => (string) ($asset['asset_account'] ?? ''),
                'expense_account' => (string) ($asset['expense_account'] ?? ''),
                'method' => (string) ($asset['afa_method'] ?? ''),
                'fiscal_year' => $fiscalYear,
                'posting_date' => sprintf('%04d-12-31', $fiscalYear),
                'amount' => 0.0,
                'book_value_before' => round((float) ($asset['book_value_net'] ?? 0), 2),
                'book_value_after' => round((float) ($asset['book_value_net'] ?? 0), 2),
                'months_in_year' => null,
                'annual_full' => null,
                'eligible' => false,
                'reason' => $e->getMessage(),
                'warning' => null,
                'already_posted' => $alreadyPosted,
                'year_closed' => $yearClosed,
                'can_post' => false,
                'event_id' => $alreadyPosted ? (int) ($event['id'] ?? 0) : null,
                'manual_batch_id' => $alreadyPosted ? ($event['manual_batch_id'] ?? null) : null,
                'lines' => [],
            ];
        }

        $amount = round((float) ($calc['amount'] ?? 0), 2);
        if ($alreadyPosted && $event !== null) {
            $amount = round((float) ($event['amount'] ?? $amount), 2);
        }

        $assetAccount = trim((string) ($asset['asset_account'] ?? ''));
        $expenseAccount = trim((string) ($asset['expense_account'] ?? ''));
        $postingDate = sprintf('%04d-12-31', $fiscalYear);
        $marker = self::documentMarker($assetId, $fiscalYear);
        $lines = [];
        if ($amount > 0.0 && $assetAccount !== '' && $expenseAccount !== '') {
            $desc = sprintf(
                'AfA %d · %s',
                $fiscalYear,
                (string) ($asset['asset_number'] ?? ('#' . $assetId))
            );
            $lines = [
                [
                    'account_number' => $expenseAccount,
                    'contra_account' => $assetAccount,
                    'side' => 'debit',
                    'amount' => $amount,
                    'description' => $desc,
                    'document_field1' => $marker,
                    'document_field2' => (string) ($asset['asset_number'] ?? ''),
                    'posting_date' => $postingDate,
                ],
                [
                    'account_number' => $assetAccount,
                    'contra_account' => $expenseAccount,
                    'side' => 'credit',
                    'amount' => $amount,
                    'description' => $desc,
                    'document_field1' => $marker,
                    'document_field2' => (string) ($asset['asset_number'] ?? ''),
                    'posting_date' => $postingDate,
                ],
            ];
        }

        $status = strtolower(trim((string) ($asset['status'] ?? FixedAssetRepository::STATUS_ACTIVE)));
        $disposed = $status === FixedAssetRepository::STATUS_DISPOSED
            || FixedAssetRepository::hasDisposalEvent($assetId);

        $eligible = !empty($calc['eligible']) && $amount > 0.0 && $lines !== [] && !$disposed;
        $reason = (string) ($calc['reason'] ?? '');
        if ($disposed) {
            $eligible = false;
            $reason = 'Anlage ist abgegangen — keine Abschreibung mehr.';
            $lines = [];
        } elseif ($alreadyPosted) {
            $reason = 'Abschreibung für dieses Jahr ist bereits freigegeben.';
        } elseif ($yearClosed && $eligible) {
            $reason = 'Geschäftsjahr ist abgeschlossen — keine neue Abschreibung möglich.';
        } elseif ($eligible && ($assetAccount === '' || $expenseAccount === '')) {
            $eligible = false;
            $reason = 'Bestands- und Aufwandskonto müssen auf der Anlagenkarte gesetzt sein.';
        }

        return [
            'asset_id' => $assetId,
            'asset_number' => (string) ($asset['asset_number'] ?? ''),
            'name' => (string) ($asset['name'] ?? ''),
            'asset_account' => $assetAccount,
            'expense_account' => $expenseAccount,
            'method' => (string) ($calc['method'] ?? $asset['afa_method'] ?? ''),
            'fiscal_year' => $fiscalYear,
            'posting_date' => $postingDate,
            'amount' => $amount,
            'book_value_before' => round((float) ($calc['book_value_before'] ?? 0), 2),
            'book_value_after' => round((float) ($calc['book_value_after'] ?? 0), 2),
            'months_in_year' => $calc['months_in_year'] ?? null,
            'annual_full' => $calc['annual_full'] ?? null,
            'eligible' => $eligible,
            'reason' => $reason,
            'warning' => $calc['warning'] ?? null,
            'already_posted' => $alreadyPosted,
            'year_closed' => $yearClosed,
            'can_post' => $eligible && !$alreadyPosted && !$yearClosed,
            'event_id' => $alreadyPosted ? (int) ($event['id'] ?? 0) : null,
            'manual_batch_id' => $alreadyPosted ? ($event['manual_batch_id'] ?? null) : null,
            'lines' => $lines,
        ];
    }

    public static function documentMarker(int $assetId, int $fiscalYear): string
    {
        return mb_substr('afa:' . $assetId . ':' . $fiscalYear, 0, 36);
    }

    private static function assertFiscalYear(int $fiscalYear): void
    {
        if ($fiscalYear < 1900 || $fiscalYear > 2100) {
            throw new InvalidArgumentException('Geschäftsjahr ist ungültig.');
        }
    }
}
