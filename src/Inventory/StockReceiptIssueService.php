<?php
declare(strict_types=1);

/** Wareneingang und Warenausgang mit Strichcode und Belegbezug */
final class StockReceiptIssueService
{
    /**
     * @param list<array<string, mixed>> $lines
     * @return list<int> movement ids
     */
    public static function processReceipt(array $lines, ?int $voucherId, ?int $userId, string $note = ''): array
    {
        $ids = [];
        foreach ($lines as $line) {
            if (!is_array($line)) {
                continue;
            }
            $ids[] = self::receiptLine($line, $voucherId, $userId, $note);
        }

        return array_values(array_filter($ids));
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @return list<int>
     */
    public static function processIssue(array $lines, ?int $voucherId, ?int $userId, string $note = ''): array
    {
        $ids = [];
        foreach ($lines as $line) {
            if (!is_array($line)) {
                continue;
            }
            $ids[] = self::issueLine($line, $voucherId, $userId, $note);
        }

        return array_values(array_filter($ids));
    }

    /** @param array<string, mixed> $line */
    public static function receiptLine(array $line, ?int $voucherId, ?int $userId, string $note = ''): int
    {
        $articleId = (int) ($line['article_id'] ?? 0);
        $qty = round((float) str_replace(',', '.', (string) ($line['quantity'] ?? 0)), 3);
        $placeId = (int) ($line['place_id'] ?? 0);
        $packageBarcode = StockBarcodeService::normalize((string) ($line['package_barcode'] ?? ''));
        $createPackage = !empty($line['create_package']);

        if ($articleId < 1 && $packageBarcode !== '') {
            $package = StockPackageRepository::findByBarcode($packageBarcode);
            if ($package !== null) {
                throw new InvalidArgumentException('Karton-Strichcode existiert bereits.');
            }
        }

        if ($articleId < 1) {
            throw new InvalidArgumentException('Artikel fehlt.');
        }
        if ($qty <= 0) {
            throw new InvalidArgumentException('Menge muss größer als 0 sein.');
        }

        self::assertTrackableArticle($articleId);
        $article = CalendarArticleRepository::findById($articleId);
        if ($article === null) {
            throw new InvalidArgumentException('Artikel nicht gefunden.');
        }

        if ($placeId < 1) {
            $suggested = StockPlaceService::suggestFreePlaces(null, null, 1);
            if ($suggested !== []) {
                $placeId = (int) ($suggested[0]['id'] ?? 0);
            }
        }

        $lotId = StockLotService::resolveLotIdForMovement($article, $line, $qty);
        $lotId = $lotId > 0 ? $lotId : null;

        $packageId = null;
        if ($createPackage || $packageBarcode !== '') {
            $packageId = StockPackageRepository::create(
                $articleId,
                $qty,
                $placeId > 0 ? $placeId : null,
                $packageBarcode !== '' ? $packageBarcode : null,
            );
            if ($placeId > 0) {
                StockPlaceService::assignFlexiblePlace($articleId, $placeId, $qty);
            }
        } elseif ($placeId > 0) {
            StockPlaceService::assignFlexiblePlace($articleId, $placeId, $qty);
        }

        return StockMovementRepository::insert(
            $articleId,
            date('Y-m-d'),
            $qty,
            'receipt',
            $voucherId !== null && $voucherId > 0 ? $voucherId : null,
            null,
            $note !== '' ? $note : 'Wareneingang',
            $userId,
            $placeId > 0 ? $placeId : null,
            $packageId,
            $lotId,
        );
    }

    /** @param array<string, mixed> $line */
    public static function issueLine(array $line, ?int $voucherId, ?int $userId, string $note = ''): int
    {
        $articleId = (int) ($line['article_id'] ?? 0);
        $qty = round((float) str_replace(',', '.', (string) ($line['quantity'] ?? 0)), 3);
        $placeId = (int) ($line['place_id'] ?? 0);
        $packageBarcode = StockBarcodeService::normalize((string) ($line['package_barcode'] ?? ''));
        $lineNote = trim((string) ($line['lot_note'] ?? $line['note'] ?? ''));

        $packageId = null;
        if ($packageBarcode !== '') {
            $package = StockPackageRepository::findByBarcode($packageBarcode);
            if ($package === null) {
                throw new InvalidArgumentException('Karton-Strichcode nicht gefunden.');
            }
            if (($package['status'] ?? '') !== 'in_stock') {
                throw new InvalidArgumentException('Karton ist nicht mehr im Bestand.');
            }
            $packageId = (int) $package['id'];
            $articleId = (int) ($package['article_id'] ?? 0);
            $qty = round((float) ($package['quantity'] ?? $qty), 3);
            $placeId = (int) ($package['place_id'] ?? $placeId);
            StockPackageRepository::markIssued($packageId);
            if ($placeId > 0) {
                StockPlaceService::releasePlace($placeId, $articleId);
            }
        }

        if ($articleId < 1) {
            throw new InvalidArgumentException('Artikel fehlt.');
        }
        if ($qty <= 0) {
            throw new InvalidArgumentException('Menge muss größer als 0 sein.');
        }

        self::assertTrackableArticle($articleId);
        $article = CalendarArticleRepository::findById($articleId);
        if ($article === null) {
            throw new InvalidArgumentException('Artikel nicht gefunden.');
        }

        $signedQty = -abs($qty);
        $lotId = StockLotService::resolveLotIdForMovement($article, $line, $signedQty);
        $lotId = $lotId > 0 ? $lotId : null;

        $movementNote = $note !== '' ? $note : 'Warenausgang';
        if ($lotId !== null && StockLotService::fefoDeviationNoteRequired($articleId, $lotId)) {
            if ($lineNote === '') {
                throw new InvalidArgumentException(
                    'Abweichung vom FEFO-Vorschlag (ältestes MHD): bitte Begründung in der Positionsnotiz angeben.'
                );
            }
            $movementNote = trim($movementNote . ' · FEFO-Abweichung: ' . $lineNote);
        } elseif ($lineNote !== '') {
            $movementNote = trim($movementNote . ' · ' . $lineNote);
        }

        return StockMovementRepository::insert(
            $articleId,
            date('Y-m-d'),
            $signedQty,
            'issue',
            $voucherId !== null && $voucherId > 0 ? $voucherId : null,
            null,
            $movementNote,
            $userId,
            $placeId > 0 ? $placeId : null,
            $packageId,
            $lotId,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function outboundVoucherOptions(): array
    {
        if (!Database::isConfigured()) {
            return [];
        }

        $stmt = Database::pdo()->query(
            "SELECT v.id, v.voucher_date, v.document_kind, v.invoice_number, v.description,
                    c.display_name AS contact_name
             FROM dg_vouchers v
             LEFT JOIN dg_contacts c ON c.id = v.contact_id
             WHERE v.is_draft = 0 AND v.voucher_type = 'income'
               AND v.document_kind IN ('delivery_note', 'order_confirmation')
             ORDER BY v.voucher_date DESC, v.id DESC
             LIMIT 100"
        );
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $kind = (string) ($row['document_kind'] ?? '');
            $row['label'] = VoucherDocumentKind::label($kind)
                . ' #' . (int) ($row['id'])
                . ' · ' . (string) ($row['voucher_date'] ?? '')
                . (($row['contact_name'] ?? '') !== '' ? ' · ' . (string) $row['contact_name'] : '');
        }
        unset($row);

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function linesFromVoucher(int $voucherId): array
    {
        if ($voucherId < 1) {
            return [];
        }

        $items = VoucherRepository::itemsForVoucher($voucherId);
        $lines = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $articleId = (int) ($item['article_id'] ?? 0);
            if ($articleId < 1) {
                continue;
            }
            $article = CalendarArticleRepository::findById($articleId);
            if ($article === null || empty($article['track_stock'])) {
                continue;
            }
            $fefo = StockLotService::suggestFefoLot($articleId);
            $lines[] = [
                'article_id' => $articleId,
                'article_number' => (string) ($article['article_number'] ?? ''),
                'title' => (string) ($article['title'] ?? ''),
                'gtin' => (string) ($article['gtin'] ?? ''),
                'quantity' => round((float) ($item['quantity'] ?? 0), 3),
                'unit' => (string) ($article['unit'] ?? ''),
                'track_lot' => !empty($article['track_lot']),
                'track_serial' => !empty($article['track_serial']),
                'track_expiry' => !empty($article['track_expiry']),
                'lot_id' => (int) ($item['lot_id'] ?? 0),
                'lot_code' => '',
                'expiry_date' => '',
                'fefo_lot_id' => $fefo !== null ? (int) ($fefo['id'] ?? 0) : 0,
                'fefo_lot_code' => $fefo !== null ? (string) ($fefo['lot_code'] ?? '') : '',
                'open_lots' => StockLotRepository::openWithStock($articleId),
            ];
        }

        return $lines;
    }

    /** @param array<string, mixed> $post */
    public static function receiptFromPost(array $post, ?int $userId): int
    {
        $lines = is_array($post['lines'] ?? null) ? $post['lines'] : [];
        if ($lines === [] && isset($post['scan_article_id'])) {
            $lines[] = [
                'article_id' => (int) $post['scan_article_id'],
                'quantity' => (float) str_replace(',', '.', (string) ($post['scan_quantity'] ?? '1')),
                'place_id' => (int) ($post['scan_place_id'] ?? 0),
                'package_barcode' => (string) ($post['scan_package_barcode'] ?? ''),
                'create_package' => !empty($post['scan_create_package']),
            ];
        }
        if ($lines === []) {
            throw new InvalidArgumentException('Keine Positionen für Wareneingang.');
        }

        $voucherId = (int) ($post['voucher_id'] ?? 0);
        $note = trim((string) ($post['note'] ?? ''));
        $processed = self::processReceipt($lines, $voucherId > 0 ? $voucherId : null, $userId, $note);

        return count($processed);
    }

    /** @param array<string, mixed> $post */
    public static function issueFromPost(array $post, ?int $userId): int
    {
        $voucherId = (int) ($post['voucher_id'] ?? 0);
        $lines = is_array($post['lines'] ?? null) ? $post['lines'] : [];

        if ($lines === [] && $voucherId > 0) {
            foreach (self::linesFromVoucher($voucherId) as $vLine) {
                $lines[] = [
                    'article_id' => (int) $vLine['article_id'],
                    'quantity' => (float) $vLine['quantity'],
                ];
            }
        }

        if ($lines === [] && isset($post['scan_article_id'])) {
            $lines[] = [
                'article_id' => (int) $post['scan_article_id'],
                'quantity' => (float) str_replace(',', '.', (string) ($post['scan_quantity'] ?? '1')),
                'package_barcode' => (string) ($post['scan_package_barcode'] ?? ''),
                'place_id' => (int) ($post['scan_place_id'] ?? 0),
            ];
        }

        if ($lines === []) {
            throw new InvalidArgumentException('Keine Positionen für Warenausgang.');
        }

        $note = trim((string) ($post['note'] ?? ''));
        if ($voucherId > 0 && $note === '') {
            $voucher = VoucherRepository::findById($voucherId);
            if ($voucher !== null) {
                $note = 'Warenausgang Beleg #' . $voucherId . ' (' . VoucherDocumentKind::label((string) ($voucher['document_kind'] ?? '')) . ')';
            }
        }

        $processed = self::processIssue($lines, $voucherId > 0 ? $voucherId : null, $userId, $note);

        return count($processed);
    }

    /**
     * BO5e — WE-Vorschlag aus Extrakt (nur lesen). Kein Buchen.
     *
     * @param list<array<string, mixed>> $extractLines
     * @return array{bookable: list<array<string, mixed>>, skipped: list<array<string, mixed>>, already_booked: bool, voucher_id: int}
     */
    public static function proposalFromExtractLines(array $extractLines, int $voucherId = 0): array
    {
        $bookable = [];
        $skipped = [];
        $seenArticles = [];

        foreach ($extractLines as $index => $line) {
            if (!is_array($line)) {
                continue;
            }
            $lineNo = (int) ($line['line_no'] ?? ($index + 1));
            $title = trim((string) ($line['title'] ?? $line['description'] ?? ''));
            $articleId = (int) ($line['match_article_id'] ?? $line['article_id'] ?? 0);
            $qty = round((float) str_replace(',', '.', (string) ($line['quantity'] ?? '0')), 3);
            if ($qty <= 0) {
                $qty = 1.0;
            }

            if ($articleId < 1) {
                if ($title !== '') {
                    $skipped[] = [
                        'line_no' => $lineNo,
                        'title' => $title,
                        'reason' => 'Kein Katalogartikel zugeordnet.',
                    ];
                }
                continue;
            }

            $article = Database::isConfigured()
                ? CalendarArticleRepository::findById($articleId)
                : null;
            if ($article === null) {
                $skipped[] = [
                    'line_no' => $lineNo,
                    'title' => $title !== '' ? $title : ('Artikel #' . $articleId),
                    'article_id' => $articleId,
                    'reason' => 'Artikel nicht gefunden.',
                ];
                continue;
            }

            $kind = CalendarArticleCatalog::normalizeKind((string) ($article['catalog_kind'] ?? ''));
            $label = trim((string) ($article['article_number'] ?? ''));
            $articleTitle = trim((string) ($article['title'] ?? $title));
            $display = $label !== '' ? ($label . ' — ' . $articleTitle) : $articleTitle;

            if ($kind !== CalendarArticleCatalog::KIND_PRODUCT) {
                $skipped[] = [
                    'line_no' => $lineNo,
                    'title' => $display,
                    'article_id' => $articleId,
                    'reason' => 'Leistung — kein Wareneingang.',
                ];
                continue;
            }
            if (empty($article['track_stock'])) {
                $skipped[] = [
                    'line_no' => $lineNo,
                    'title' => $display,
                    'article_id' => $articleId,
                    'reason' => 'Lagerführung am Artikel ist aus — im Stamm aktivieren.',
                ];
                continue;
            }

            if (isset($seenArticles[$articleId])) {
                $bookable[$seenArticles[$articleId]]['quantity'] = round(
                    (float) $bookable[$seenArticles[$articleId]]['quantity'] + $qty,
                    3
                );
                continue;
            }
            $seenArticles[$articleId] = count($bookable);
            $bookable[] = [
                'line_no' => $lineNo,
                'article_id' => $articleId,
                'article_number' => (string) ($article['article_number'] ?? ''),
                'title' => $articleTitle,
                'quantity' => $qty,
                'unit' => (string) ($article['unit'] ?? ($line['unit'] ?? 'Stück')),
            ];
        }

        return [
            'bookable' => $bookable,
            'skipped' => $skipped,
            'already_booked' => $voucherId > 0 && self::hasReceiptMovementsForVoucher($voucherId),
            'voucher_id' => $voucherId,
        ];
    }

    public static function hasReceiptMovementsForVoucher(int $voucherId): bool
    {
        if ($voucherId < 1 || !Database::isConfigured()) {
            return false;
        }

        $stmt = Database::pdo()->prepare(
            "SELECT 1 FROM dg_stock_movements
             WHERE voucher_id = :vid AND reason IN ('receipt', 'purchase')
             LIMIT 1"
        );
        $stmt->execute(['vid' => $voucherId]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * BO5e — Wareneingang buchen nach User-Klick (Path B).
     *
     * @param list<array<string, mixed>> $extractLines
     * @return array{count: int, movement_ids: list<int>, proposal: array<string, mixed>}
     */
    public static function bookExtractProposal(
        array $extractLines,
        int $voucherId,
        ?int $userId,
        string $note = ''
    ): array {
        if ($voucherId < 1) {
            throw new InvalidArgumentException('Beleg zuerst speichern — dann Wareneingang buchen.');
        }
        if (self::hasReceiptMovementsForVoucher($voucherId)) {
            throw new InvalidArgumentException('Für diesen Beleg ist bereits ein Wareneingang gebucht.');
        }

        $proposal = self::proposalFromExtractLines($extractLines, $voucherId);
        $bookable = $proposal['bookable'];
        if ($bookable === []) {
            throw new InvalidArgumentException('Keine lagergeführten Artikel zum Buchen.');
        }

        $note = trim($note);
        if ($note === '') {
            $note = 'Wareneingang aus Beleg-Vorschlag #' . $voucherId;
        }

        $ids = self::processReceipt($bookable, $voucherId, $userId, $note);

        return [
            'count' => count($ids),
            'movement_ids' => $ids,
            'proposal' => self::proposalFromExtractLines($extractLines, $voucherId),
        ];
    }

    private static function assertTrackableArticle(int $articleId): void
    {
        $article = CalendarArticleRepository::findById($articleId);
        if ($article === null || empty($article['track_stock'])) {
            throw new InvalidArgumentException('Artikel nicht gefunden oder ohne Lagerführung.');
        }
    }
}
