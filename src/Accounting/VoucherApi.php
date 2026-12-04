<?php
declare(strict_types=1);

/**
 * Voucher Api.
 */
final class VoucherApi
{
    /**
     * HTTP-API-Einstieg
     * @return void
     */
    public static function handle(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $user = AuthService::user();
        if (!$user || !MenuRegistry::canAccess($user, 'buchhaltung-belege')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Keine Berechtigung.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $action = trim((string) ($_GET['action'] ?? ''));
            if ($action === 'reverse_charge_preview') {
                self::handleReverseChargePreview();
                return;
            }
            if ($action === 'file_upload') {
                self::handleFileUpload();
                return;
            }
            if ($action === 'voucher_extract') {
                self::handleVoucherExtract();
                return;
            }
            if ($action === 'article_create') {
                self::handleArticleCreate();
                return;
            }
            if ($action === 'article_purchase_source') {
                self::handleArticlePurchaseSource();
                return;
            }
            if ($action === 'stock_receipt') {
                self::handleStockReceipt();
                return;
            }
            if ($action === VoucherDraftImportService::API_ACTION) {
                self::handleCrmDraftImport();
                return;
            }

            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Unbekannte POST-Aktion.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Nur GET oder POST erlaubt.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $action = trim((string) ($_GET['action'] ?? ''));

        try {
            if ($action === 'contacts') {
                self::handleContactSearch();
                return;
            }

            if ($action === VoucherContactMatchService::API_ACTION) {
                self::handleContactMatch();
                return;
            }

            if ($action === 'account') {
                self::handleAccountLookup();
                return;
            }

            if ($action === 'account_search') {
                self::handleAccountSearch();
                return;
            }

            if ($action === 'invoice_number_preview') {
                self::handleInvoiceNumberPreview();
                return;
            }

            if ($action === 'article_search') {
                self::handleArticleSearch();
                return;
            }

            if ($action === 'article_match') {
                self::handleArticleMatch();
                return;
            }

            if ($action === 'stock_receipt_preview') {
                self::handleStockReceiptPreview();
                return;
            }

            if ($action === 'gift_voucher_search') {
                self::handleGiftVoucherSearch();
                return;
            }

            if ($action === 'ledger_preview') {
                self::handleLedgerPreview();
                return;
            }

            if ($action === VoucherAccountTaxSuggestService::API_ACTION) {
                self::handleAccountTaxSuggest();
                return;
            }

            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Parameter action erforderlich (contacts, contact_match, account, account_search, invoice_number_preview, article_search, article_match, gift_voucher_search, ledger_preview, account_tax_suggest).',

            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => $e->getMessage(),
            ], JSON_UNESCAPED_UNICODE);
        }
    }

    /**
     * BI5b — Kontakt-Match-Vorschläge (nur lesen, kein contact_id-Write).
     * @return void
     */
    private static function handleContactMatch(): void
    {
        if (!Database::isConfigured()) {
            echo json_encode([
                'success' => true,
                'data' => [
                    'items' => [],
                    'match_key' => null,
                    'ambiguous' => false,
                    'hint' => VoucherContactMatchService::HINT_EMPTY,
                ],
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        $vatId = trim((string) ($_GET['vat_id'] ?? ''));
        $name = trim((string) ($_GET['name'] ?? ''));
        $supplierNumber = trim((string) ($_GET['supplier_number'] ?? ''));
        $voucherId = (int) ($_GET['voucher_id'] ?? 0);

        if ($voucherId > 0 && $name === '') {
            $voucher = VoucherRepository::findById($voucherId);
            if (is_array($voucher)) {
                $name = trim((string) ($voucher['supplier_name'] ?? ''));
            }
        }

        $result = VoucherContactMatchService::suggestFromDatabase([
            'vat_id' => $vatId,
            'name' => $name,
            'supplier_number' => $supplierNumber,
        ]);

        echo json_encode([
            'success' => true,
            'data' => $result,
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * handleContactSearch
     * @return void
     */
    private static function handleContactSearch(): void
    {
        $user = AuthService::user();
        $query = trim((string) ($_GET['q'] ?? ''));
        if (mb_strlen($query) < 1) {
            echo json_encode([
                'success' => true,
                'data' => ['items' => []],
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (!Database::isConfigured()) {
            echo json_encode([
                'success' => true,
                'data' => ['items' => []],
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        $items = ContactRepository::pickerItems($query, 15, $user);
        foreach ($items as &$item) {
            unset($item['customer_name'], $item['email'], $item['phone']);
        }
        unset($item);

        echo json_encode([
            'success' => true,
            'data' => ['items' => $items],
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * voucherTypeFromRequest
     * @param string $raw Rohdaten
     * @return string
     */
    private static function voucherTypeFromRequest(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }

        return VoucherRepository::normalizeVoucherType($raw);
    }

    /**
     * handleAccountLookup
     * @return void
     */
    private static function handleAccountLookup(): void
    {
        $number = preg_replace('/\D/', '', (string) ($_GET['number'] ?? '')) ?? '';
        if ($number === '') {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Parameter number erforderlich.',
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        $voucherType = self::voucherTypeFromRequest((string) ($_GET['voucher_type'] ?? ''));
        $skrType = ChartOfAccountsSettings::activeSkrType();
        ChartAccountRepository::ensureSeeded($skrType);
        $account = ChartAccountRepository::findByNumber($number, $skrType);
        if ($account === null
            || ($voucherType !== '' && !ChartAccountBookingEligibility::isSearchableRowForVoucherType($account, $voucherType))) {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'message' => 'Konto nicht gefunden oder für diese Belegart nicht buchbar.',
                'valid' => false,
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        $suggestedTaxRate = ChartAccountBookingEligibility::inferTaxRateFromAccountName((string) ($account['name'] ?? ''));

        echo json_encode([
            'success' => true,
            'valid' => true,
            'data' => [
                'account_number' => (string) ($account['account_number'] ?? ''),
                'name' => (string) ($account['name'] ?? ''),
                'section_label' => (string) ($account['section_label'] ?? ''),
                'suggested_tax_rate' => $suggestedTaxRate,
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * handleAccountSearch
     * @return void
     */
    private static function handleAccountSearch(): void
    {
        $query = trim((string) ($_GET['q'] ?? ''));
        if (mb_strlen($query) < 2) {
            echo json_encode([
                'success' => true,
                'data' => ['items' => []],
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        $skrType = ChartOfAccountsSettings::activeSkrType();
        ChartAccountRepository::ensureSeeded($skrType);
        $voucherType = self::voucherTypeFromRequest((string) ($_GET['voucher_type'] ?? ''));
        $taxRate = isset($_GET['tax_rate']) && $_GET['tax_rate'] !== '' ? (int) $_GET['tax_rate'] : null;
        $results = ChartAccountRepository::search($query, $skrType, 20, $voucherType, $taxRate);
        $items = [];
        foreach ($results as $account) {
            $suggestedTaxRate = ChartAccountBookingEligibility::inferTaxRateFromAccountName((string) ($account['name'] ?? ''));
            $items[] = [
                'account_number' => (string) ($account['account_number'] ?? ''),
                'name' => (string) ($account['name'] ?? ''),
                'section_label' => (string) ($account['section_label'] ?? ''),
                'suggested_tax_rate' => $suggestedTaxRate,
            ];
        }

        echo json_encode([
            'success' => true,
            'data' => ['items' => $items],
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * BI6b — Konto-/Steuer-Hinweis (nur lesen, kein Write).
     */
    private static function handleAccountTaxSuggest(): void
    {
        $voucherType = self::voucherTypeFromRequest((string) ($_GET['voucher_type'] ?? ''));
        $voucherId = (int) ($_GET['voucher_id'] ?? 0);
        $taxRaw = $_GET['tax_rate'] ?? null;
        if (is_string($taxRaw) && trim($taxRaw) === '') {
            $taxRaw = null;
        }

        $data = VoucherAccountTaxSuggestService::suggestForRequest($voucherType, $taxRaw, $voucherId);

        echo json_encode([
            'success' => true,
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * handleInvoiceNumberPreview
     * @return void
     */
    private static function handleInvoiceNumberPreview(): void
    {
        $voucherType = VoucherRepository::normalizeVoucherType((string) ($_GET['voucher_type'] ?? ''));
        $documentKind = VoucherDocumentKind::sanitize((string) ($_GET['document_kind'] ?? ''));
        if (!VoucherRepository::usesAutoDocumentNumber($voucherType, $documentKind)) {
            echo json_encode([
                'success' => true,
                'data' => ['number' => '', 'auto' => false],
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        $rangeType = VoucherRepository::numberRangeTypeForDocument($documentKind, $voucherType);
        echo json_encode([
            'success' => true,
            'data' => [
                'number' => VoucherRepository::peekDocumentNumber($voucherType, $documentKind),
                'auto' => true,
                'range_type' => $rangeType,
                'range_label' => NumberRangeSettings::documentTypes()[$rangeType ?? ''] ?? '',
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * handleArticleSearch
     * @return void
     */
    private static function handleArticleSearch(): void
    {
        $query = trim((string) ($_GET['q'] ?? ''));

        echo json_encode([
            'success' => true,
            'data' => ['items' => VoucherIncomePositions::searchArticles($query, 15)],
        ], JSON_UNESCAPED_UNICODE);
    }

    private static function handleArticleMatch(): void
    {
        $linesRaw = $_GET['lines'] ?? '';
        if (is_string($linesRaw) && trim($linesRaw) !== '') {
            $decoded = json_decode($linesRaw, true);
            if (is_array($decoded)) {
                echo json_encode([
                    'success' => true,
                    'data' => [
                        'matches' => VoucherArticleMatchService::candidatesForLines($decoded, 5),
                    ],
                ], JSON_UNESCAPED_UNICODE);

                return;
            }
        }

        $title = trim((string) ($_GET['title'] ?? $_GET['q'] ?? ''));
        $sku = trim((string) ($_GET['sku'] ?? ''));
        $kind = trim((string) ($_GET['catalog_kind'] ?? ''));
        echo json_encode([
            'success' => true,
            'data' => [
                'candidates' => VoucherArticleMatchService::candidatesForLine([
                    'title' => $title,
                    'sku' => $sku,
                    'catalog_kind' => $kind,
                ], 5),
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * BO5e — WE-Vorschlag aus Extrakt (nur lesen). Kein Buchen.
     */
    private static function handleStockReceiptPreview(): void
    {
        try {
            $linesRaw = $_GET['lines'] ?? '[]';
            if (is_string($linesRaw)) {
                $decoded = json_decode($linesRaw, true);
                $lines = is_array($decoded) ? $decoded : [];
            } else {
                $lines = is_array($linesRaw) ? $linesRaw : [];
            }
            $voucherId = (int) ($_GET['voucher_id'] ?? 0);
            $proposal = StockReceiptIssueService::proposalFromExtractLines($lines, $voucherId);
            echo json_encode([
                'success' => true,
                'data' => $proposal,
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    /**
     * BO5e — Wareneingang nach User-Klick (Path B / processReceipt). Kein syncForVoucher.
     */
    private static function handleStockReceipt(): void
    {
        $user = AuthService::user();
        if ($user === null || !RoleResolver::canEdit($user)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Keine Berechtigung.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (!Csrf::verify($_POST['_csrf'] ?? null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF ungültig.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        try {
            $linesRaw = $_POST['lines'] ?? '[]';
            if (is_string($linesRaw)) {
                $decoded = json_decode($linesRaw, true);
                $lines = is_array($decoded) ? $decoded : [];
            } else {
                $lines = is_array($linesRaw) ? $linesRaw : [];
            }
            $voucherId = (int) ($_POST['voucher_id'] ?? 0);
            $note = trim((string) ($_POST['note'] ?? ''));
            $result = StockReceiptIssueService::bookExtractProposal(
                $lines,
                $voucherId,
                (int) ($user->id ?? 0) ?: null,
                $note
            );
            echo json_encode([
                'success' => true,
                'data' => $result,
            ], JSON_UNESCAPED_UNICODE);
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    /**
     * BO5d — EK-Quelle aus Beleg an Katalogartikel (nur nach User-Klick). Kein Wareneingang.
     */
    private static function handleArticlePurchaseSource(): void
    {
        $user = AuthService::user();
        if ($user === null || !RoleResolver::canEdit($user)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Keine Berechtigung.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (!Csrf::verify($_POST['_csrf'] ?? null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF ungültig.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        try {
            $articleId = (int) ($_POST['article_id'] ?? 0);
            $source = ArticlePurchaseSourceRepository::upsertFromBeleg($articleId, [
                'supplier_contact_id' => (int) ($_POST['supplier_contact_id'] ?? 0),
                'supplier_name' => (string) ($_POST['supplier_name'] ?? ''),
                'purchase_price' => (string) ($_POST['purchase_price'] ?? '0'),
                'currency' => (string) ($_POST['currency'] ?? 'EUR'),
                'external_sku' => (string) ($_POST['external_sku'] ?? ''),
                'is_preferred' => !empty($_POST['is_preferred']),
                'note' => (string) ($_POST['note'] ?? ''),
            ]);
            echo json_encode([
                'success' => true,
                'data' => ['purchase_source' => $source],
            ], JSON_UNESCAPED_UNICODE);
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    /**
     * BO5c — Katalog-Neuanlage aus Extrakt-Zeile (nur nach User-Klick). Kein Wareneingang.
     */
    private static function handleArticleCreate(): void
    {
        $user = AuthService::user();
        if ($user === null || !RoleResolver::canEdit($user)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Keine Berechtigung.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (!Csrf::verify($_POST['_csrf'] ?? null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF ungültig.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        try {
            $line = [
                'title' => (string) ($_POST['title'] ?? ''),
                'sku' => (string) ($_POST['sku'] ?? ''),
                'catalog_kind' => (string) ($_POST['catalog_kind'] ?? 'service'),
                'unit' => (string) ($_POST['unit'] ?? 'Stück'),
                'tax_percent' => (int) ($_POST['tax_percent'] ?? $_POST['tax_rate'] ?? 19),
            ];
            $forceKind = trim((string) ($_POST['force_kind'] ?? ''));
            $article = VoucherArticleMatchService::createFromExtractLine(
                $line,
                $forceKind !== '' ? $forceKind : null
            );
            echo json_encode([
                'success' => true,
                'data' => ['article' => $article],
            ], JSON_UNESCAPED_UNICODE);
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    private static function handleGiftVoucherSearch(): void
    {
        $query = trim((string) ($_GET['q'] ?? ''));
        $contactId = (int) ($_GET['contact_id'] ?? 0);
        $items = GiftVoucherRepository::listActive($contactId > 0 ? $contactId : null, $query, 20);
        $out = [];
        foreach ($items as $item) {
            $out[] = [
                'id' => (int) $item['id'],
                'code' => (string) $item['code'],
                'title' => (string) $item['title'],
                'label' => (string) $item['label'],
                'remaining_gross' => (float) $item['remaining_gross'],
                'face_value_gross' => (float) $item['face_value_gross'],
                'remaining_label' => number_format((float) $item['remaining_gross'], 2, ',', '.') . ' €',
            ];
        }

        echo json_encode([
            'success' => true,
            'data' => ['items' => $out],
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * CRM-Massenupload: Dateien/ZIP → Beleg-Entwürfe mit Anhang (keine Buchung).
     */
    private static function handleCrmDraftImport(): void
    {
        $user = AuthService::user();
        if ($user === null || !RoleResolver::canEdit($user)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Keine Berechtigung.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (!Csrf::verify($_POST['_csrf'] ?? null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF ungültig.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (!Database::isConfigured()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'message' => 'Datenbank nicht verbunden.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $files = $_FILES['beleg_files'] ?? null;
        if (!is_array($files)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Keine Datei hochgeladen.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        try {
            $result = VoucherDraftImportService::importCrmUploads($files, $user->id);
            $ok = $result['imported'] > 0;
            if (!$ok) {
                http_response_code(400);
            }
            echo json_encode([
                'success' => $ok,
                'message' => $result['message'],
                'data' => [
                    'imported' => $result['imported'],
                    'skipped' => $result['skipped'],
                    'staged' => $result['staged'],
                    'voucher_ids' => $result['voucher_ids'],
                    'errors' => $result['errors'],
                    'done' => $result['done'],
                ],
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    /**
     * Sofortiger Datei-Upload: legt bei Bedarf einen Entwurf an und hängt die Datei an.
     */
    /**
     * BO3c — Rohtext → Extrakt (optional Ollama). Kein Speichern/Buchen.
     */
    private static function handleVoucherExtract(): void
    {
        $user = AuthService::user();
        if ($user === null || !RoleResolver::canEdit($user)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Keine Berechtigung.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (!Csrf::verify($_POST['_csrf'] ?? null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF ungültig.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        try {
            $result = VoucherExtractService::extract([
                'raw_text' => (string) ($_POST['raw_text'] ?? ''),
                'source' => (string) ($_POST['source'] ?? 'pdf_text'),
                'voucher_id' => (int) ($_POST['voucher_id'] ?? 0),
                'hint_extract' => $_POST['hint_extract'] ?? null,
                'file_name' => (string) ($_POST['file_name'] ?? ''),
            ]);
            echo json_encode([
                'success' => true,
                'data' => $result,
            ], JSON_UNESCAPED_UNICODE);
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    private static function handleFileUpload(): void
    {
        $user = AuthService::user();
        if ($user === null || !RoleResolver::canEdit($user)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Keine Berechtigung.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (!Csrf::verify($_POST['_csrf'] ?? null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF ungültig.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (!Database::isConfigured()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'message' => 'Datenbank nicht verbunden.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $file = $_FILES['file'] ?? null;
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Keine Datei hochgeladen.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        try {
            $voucherId = max(0, (int) ($_POST['voucher_id'] ?? 0));
            if ($voucherId > 0) {
                if (VoucherRepository::findById($voucherId) === null) {
                    throw new InvalidArgumentException('Beleg nicht gefunden.');
                }
            } else {
                $original = (string) ($file['name'] ?? 'beleg');
                $voucherType = VoucherRepository::normalizeVoucherType((string) ($_POST['voucher_type'] ?? 'expense'));
                $documentKind = VoucherDocumentKind::sanitize((string) ($_POST['document_kind'] ?? ''));
                if ($documentKind !== '' && !VoucherDocumentKind::voucherTypeSupportsDocumentKind($voucherType)) {
                    $voucherType = 'income';
                }
                $draftNotes = VoucherDocumentKind::isDienstleistungenKind($documentKind)
                    || in_array($documentKind, [VoucherDocumentKind::OFFER, VoucherDocumentKind::WORK_ORDER], true)
                    ? 'Datei/Zeichnung hochgeladen — bitte Kontakt und Positionen ergänzen.'
                    : 'Datei hochgeladen — bitte Kontakt und Beträge ergänzen.';
                $voucherId = VoucherRepository::createDraft([
                    'voucher_type' => $voucherType,
                    'document_kind' => $documentKind,
                    'supplier_name' => pathinfo($original, PATHINFO_FILENAME) ?: 'Neuer Beleg',
                    'description' => 'Entwurf aus Datei-Upload: ' . $original,
                    'notes' => $draftNotes,
                ], $user->id);
            }

            VoucherFileStorage::processUploads($voucherId, [
                'name' => $file['name'] ?? 'beleg',
                'type' => $file['type'] ?? '',
                'tmp_name' => $file['tmp_name'] ?? '',
                'error' => $file['error'] ?? UPLOAD_ERR_NO_FILE,
                'size' => $file['size'] ?? 0,
            ], $user->id);

            $files = VoucherFileStorage::listForVoucher($voucherId);
            echo json_encode([
                'success' => true,
                'data' => [
                    'voucher_id' => $voucherId,
                    'files' => $files,
                    'file' => $files !== [] ? $files[array_key_last($files)] : null,
                ],
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    /**
     * handleReverseChargePreview
     * @return void
     */
    private static function handleReverseChargePreview(): void
    {
        $raw = file_get_contents('php://input');
        $body = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($body)) {
            $body = [];
        }

        $type = VoucherReverseCharge::sanitizeType((string) ($body['type'] ?? ''));
        $lines = is_array($body['lines'] ?? null) ? $body['lines'] : [];
        $built = VoucherRepository::previewReverseChargePostings($lines, $type);
        $skrType = ChartOfAccountsSettings::activeSkrType();

        foreach ($built['lines'] as &$line) {
            $accountNumber = (string) ($line['account_number'] ?? '');
            $line['account_name'] = '';
            if ($accountNumber !== '') {
                $account = ChartAccountRepository::findByNumber($accountNumber, $skrType);
                if ($account !== null) {
                    $line['account_name'] = (string) ($account['name'] ?? '');
                }
            }
            $line['gross_amount'] = VoucherRepository::formatMoney((float) ($line['gross_amount'] ?? 0));
        }
        unset($line);

        foreach ($built['ustva_positions'] as &$pos) {
            $pos['net'] = round((float) ($pos['net'] ?? 0), 2);
            $pos['tax'] = round((float) ($pos['tax'] ?? 0), 2);
        }
        unset($pos);

        echo json_encode([
            'success' => true,
            'data' => $built,
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Vorschau der Buchungssätze aus Formulardaten (ohne Speichern).
     */
    private static function handleLedgerPreview(): void
    {
        $voucherId = max(0, (int) ($_GET['voucher_id'] ?? 0));
        $voucher = [
            'id' => $voucherId,
            'voucher_type' => VoucherRepository::normalizeVoucherType((string) ($_GET['voucher_type'] ?? 'expense')),
            'voucher_date' => trim((string) ($_GET['voucher_date'] ?? date('Y-m-d'))),
            'payment_status' => VoucherPaymentStatus::sanitize((string) ($_GET['payment_status'] ?? 'open')),
            'contact_id' => max(0, (int) ($_GET['contact_id'] ?? 0)),
            'supplier_name' => trim((string) ($_GET['supplier_name'] ?? '')),
            'invoice_number' => trim((string) ($_GET['invoice_number'] ?? '')),
            'description' => trim((string) ($_GET['description'] ?? '')),
            'tax_key' => VoucherTaxKeys::sanitizeTaxKey((string) ($_GET['tax_key'] ?? '')),
            'reverse_charge_type' => VoucherReverseCharge::sanitizeType((string) ($_GET['reverse_charge_type'] ?? '')),
            'gross_amount' => (float) str_replace(',', '.', (string) ($_GET['gross_amount'] ?? '0')),
            'net_amount' => (float) str_replace(',', '.', (string) ($_GET['net_amount'] ?? '0')),
            'tax_amount' => (float) str_replace(',', '.', (string) ($_GET['tax_amount'] ?? '0')),
            'tax_rate' => VoucherTaxKeys::sanitizeTaxRate((int) ($_GET['tax_rate'] ?? 19)),
            'account_number' => preg_replace('/\D/', '', (string) ($_GET['account_number'] ?? '')) ?? '',
            'discount_amount' => (float) str_replace(',', '.', (string) ($_GET['discount_amount'] ?? '0')),
            'paid_amount' => (float) str_replace(',', '.', (string) ($_GET['paid_amount'] ?? '0')),
        ];

        $linesJson = trim((string) ($_GET['lines_json'] ?? ''));
        if ($linesJson !== '') {
            $decoded = json_decode($linesJson, true);
            if (is_array($decoded)) {
                $voucher['lines'] = $decoded;
            }
        }

        $raw = LedgerPostingService::previewPostings($voucher);
        $meta = LedgerRepository::accountMeta();
        $items = [];
        foreach ($raw as $row) {
            $acc = (string) ($row['account_number'] ?? '');
            $contra = (string) ($row['contra_account'] ?? '');
            $items[] = [
                'side' => (string) ($row['side'] ?? 'debit'),
                'side_label' => (string) ($row['side'] ?? 'debit') === 'credit' ? 'H' : 'S',
                'account_number' => $acc,
                'account_name' => (string) ($meta[$acc]['name'] ?? ''),
                'contra_account' => $contra,
                'contra_name' => (string) ($meta[$contra]['name'] ?? ''),
                'amount' => VoucherRepository::formatMoney((float) ($row['amount'] ?? 0)),
                'tax_key' => (string) ($row['tax_key'] ?? ''),
                'tax_key_label' => VoucherTaxKeys::label((string) ($row['tax_key'] ?? '')),
                'document_field1' => (string) ($row['document_field1'] ?? ''),
                'document_field2' => (string) ($row['document_field2'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
            ];
        }

        echo json_encode([
            'success' => true,
            'data' => ['items' => $items],
        ], JSON_UNESCAPED_UNICODE);
    }
}
