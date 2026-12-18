<?php
declare(strict_types=1);

/**
 * Anlagenkarte anlegen / lesen / aktualisieren / listen — ohne Ledger und ohne AfA-Berechnung.
 * Validierung der Stammdaten (Datum, Kosten, ND, Methode, Konten-Strings).
 * Optional Artikel-Verknüpfung (article_id) mit Prefill aus Stamm-Hooks — ohne Abschreibungsbuchung.
 * Optional Vorschlag aus gebuchtem Eingangsbeleg — nur nach Bestätigung, ohne Journal.
 */
final class FixedAssetService
{
    /** Endnutzer-Hinweis: Verknüpfung allein bucht nichts. */
    public static function articleLinkNotice(): string
    {
        return 'Ein verknüpfter Artikel erzeugt allein keine Abschreibung. '
            . 'Speichern legt nur die Anlagenkarte an — Abschreibung buchen Sie danach im Anlagenbuch (Vorschau).';
    }

    /** Endnutzer-Hinweis: Beleg-Vorschlag allein legt nichts an und bucht nichts. */
    public static function voucherSuggestionNotice(): string
    {
        return 'Aus einem gebuchten Eingangsbeleg kann eine Anlagenkarte vorgeschlagen werden. '
            . 'Erst nach Ihrer Bestätigung wird die Karte angelegt — ohne automatische Buchung.';
    }

    /**
     * Leichtgewichtiger Artikelstamm für Anlagen-Verknüpfung (ohne Lager-Enrichment).
     *
     * @return array{
     *   id: int,
     *   title: string,
     *   article_number: string,
     *   catalog_kind: string,
     *   is_active: bool,
     *   is_fixed_asset: bool,
     *   fixed_asset_afa_preset: string,
     *   fixed_asset_useful_life_years: int|null,
     *   label: string
     * }|null
     */
    public static function findArticleForLink(int $articleId): ?array
    {
        if ($articleId < 1 || !Database::isConfigured()) {
            return null;
        }
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id, title, article_number, catalog_kind, is_active,
                        is_fixed_asset, fixed_asset_afa_preset, fixed_asset_useful_life_years
                 FROM dg_calendar_articles WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $articleId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return null;
        }

        return is_array($row) ? self::normalizeArticleLinkRow($row) : null;
    }

    /**
     * Suche aktiver Artikel (Produkt) für Zuordnung — Anlagevermögen zuerst.
     *
     * @return list<array{
     *   id: int,
     *   title: string,
     *   article_number: string,
     *   catalog_kind: string,
     *   is_active: bool,
     *   is_fixed_asset: bool,
     *   fixed_asset_afa_preset: string,
     *   fixed_asset_useful_life_years: int|null,
     *   label: string
     * }>
     */
    public static function searchArticlesForLink(string $query, int $limit = 30): array
    {
        if (!Database::isConfigured()) {
            return [];
        }
        $limit = max(1, min(50, $limit));
        $query = trim($query);
        $kind = CalendarArticleCatalog::KIND_PRODUCT;
        try {
            if ($query === '') {
                $stmt = Database::pdo()->prepare(
                    'SELECT id, title, article_number, catalog_kind, is_active,
                            is_fixed_asset, fixed_asset_afa_preset, fixed_asset_useful_life_years
                     FROM dg_calendar_articles
                     WHERE is_active = 1 AND catalog_kind = :kind
                     ORDER BY is_fixed_asset DESC, title ASC
                     LIMIT ' . $limit
                );
                $stmt->execute(['kind' => $kind]);
            } else {
                $like = '%' . $query . '%';
                $sql = 'SELECT id, title, article_number, catalog_kind, is_active,
                            is_fixed_asset, fixed_asset_afa_preset, fixed_asset_useful_life_years
                     FROM dg_calendar_articles
                     WHERE is_active = 1 AND catalog_kind = :kind
                       AND (title LIKE :q1 OR article_number LIKE :q2';
                $params = [
                    'kind' => $kind,
                    'q1' => $like,
                    'q2' => $like,
                ];
                if (ctype_digit($query)) {
                    $sql .= ' OR id = :qid';
                    $params['qid'] = (int) $query;
                }
                $sql .= ') ORDER BY is_fixed_asset DESC, title ASC LIMIT ' . $limit;
                $stmt = Database::pdo()->prepare($sql);
                $stmt->execute($params);
            }
        } catch (Throwable) {
            return [];
        }

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $items[] = self::normalizeArticleLinkRow($row);
        }

        return $items;
    }

    /**
     * Prefill aus Artikelstamm (AP6-Hooks) — ohne Buchung.
     *
     * @return array{
     *   article_id: int,
     *   name: string,
     *   afa_preset: string,
     *   useful_life_years: int|null,
     *   afa_method: string|null,
     *   article_label: string,
     *   is_fixed_asset: bool,
     *   posts_depreciation: false,
     *   hint: string
     * }
     */
    public static function prefillFromArticleId(int $articleId): array
    {
        $article = self::findArticleForLink($articleId);
        if ($article === null) {
            throw new InvalidArgumentException('Artikel nicht gefunden.');
        }

        return self::prefillFromArticleRow($article);
    }

    /**
     * @param array<string, mixed> $article
     * @return array{
     *   article_id: int,
     *   name: string,
     *   afa_preset: string,
     *   useful_life_years: int|null,
     *   afa_method: string|null,
     *   article_label: string,
     *   is_fixed_asset: bool,
     *   posts_depreciation: false,
     *   hint: string
     * }
     */
    public static function prefillFromArticleRow(array $article): array
    {
        $id = (int) ($article['id'] ?? 0);
        if ($id < 1) {
            throw new InvalidArgumentException('Artikel nicht gefunden.');
        }
        $title = trim((string) ($article['title'] ?? ''));
        $number = trim((string) ($article['article_number'] ?? ''));
        $label = $number !== '' ? ($number . ' — ' . $title) : $title;
        if ($label === '') {
            $label = 'Artikel #' . $id;
        }

        $hint = ArticleFixedAssetHooks::resolveAfaHint($article);
        $preset = '';
        $years = null;
        $method = null;
        if (is_array($hint)) {
            $preset = trim((string) ($hint['afa_preset'] ?? ''));
            $yearsRaw = $hint['useful_life_years'] ?? null;
            $years = ($yearsRaw !== null && $yearsRaw !== '') ? (int) $yearsRaw : null;
            $area = (string) ($hint['afa_area'] ?? '');
            if ($area === 'it') {
                $method = FixedAssetRepository::METHOD_IT_IMMEDIATE;
            } elseif ($area === 'gwg') {
                $method = FixedAssetRepository::METHOD_GWG;
            } elseif ($years !== null && $years > 0) {
                $method = FixedAssetRepository::METHOD_LINEAR;
            }
        }

        return [
            'article_id' => $id,
            'name' => $title,
            'afa_preset' => $preset,
            'useful_life_years' => $years,
            'afa_method' => $method,
            'article_label' => $label,
            'is_fixed_asset' => !empty($article['is_fixed_asset']) || (is_array($hint) && !empty($hint['is_fixed_asset'])),
            'posts_depreciation' => false,
            'hint' => self::articleLinkNotice(),
        ];
    }

    /**
     * Gebuchte Eingangsbelege ohne bestehende Anlagenkarte — nur Vorschlag, kein Anlegen.
     *
     * @return list<array{
     *   id: int,
     *   voucher_date: string,
     *   invoice_number: string,
     *   description: string,
     *   supplier_name: string,
     *   net_amount: float,
     *   gross_amount: float,
     *   account_number: string,
     *   label: string
     * }>
     */
    public static function listVoucherSuggestions(int $limit = 30): array
    {
        if (!Database::isConfigured() || !FixedAssetRepository::tablesReady()) {
            return [];
        }
        $limit = max(1, min(100, $limit));
        try {
            $sql = 'SELECT v.id, v.voucher_date, v.invoice_number, v.description, v.supplier_name,
                           v.net_amount, v.gross_amount, v.account_number
                    FROM dg_vouchers v
                    WHERE v.is_draft = 0
                      AND v.voucher_type = \'expense\'
                      AND NOT EXISTS (
                          SELECT 1 FROM dg_fixed_assets a WHERE a.source_voucher_id = v.id
                      )
                    ORDER BY v.voucher_date DESC, v.id DESC
                    LIMIT ' . $limit;
            $stmt = Database::pdo()->query($sql);
        } catch (Throwable) {
            return [];
        }
        if ($stmt === false) {
            return [];
        }

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $normalized = self::normalizeVoucherSuggestionRow($row);
            if ($normalized !== null) {
                $items[] = $normalized;
            }
        }

        return $items;
    }

    /**
     * Leichtgewichtiger Beleg für Vorschlag (ohne Zahlungen/Positionen).
     *
     * @return array{
     *   id: int,
     *   voucher_date: string,
     *   invoice_number: string,
     *   description: string,
     *   supplier_name: string,
     *   net_amount: float,
     *   gross_amount: float,
     *   account_number: string,
     *   voucher_type: string,
     *   is_draft: bool,
     *   label: string
     * }|null
     */
    public static function findVoucherForSuggestion(int $voucherId): ?array
    {
        if ($voucherId < 1 || !Database::isConfigured()) {
            return null;
        }
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id, voucher_date, invoice_number, description, supplier_name,
                        net_amount, gross_amount, account_number, voucher_type, is_draft
                 FROM dg_vouchers WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $voucherId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return null;
        }
        if (!is_array($row)) {
            return null;
        }
        $normalized = self::normalizeVoucherSuggestionRow($row);
        if ($normalized === null) {
            return null;
        }
        $normalized['voucher_type'] = strtolower(trim((string) ($row['voucher_type'] ?? 'expense')));
        $normalized['is_draft'] = !empty($row['is_draft']);

        return $normalized;
    }

    /**
     * Prefill aus gebuchtem Eingangsbeleg — ohne Anlegen und ohne Buchung.
     *
     * @return array{
     *   source_voucher_id: int,
     *   name: string,
     *   acquisition_date: string,
     *   acquisition_cost_net: float,
     *   useful_life_years: int,
     *   afa_method: string,
     *   afa_preset: string,
     *   asset_account: string,
     *   expense_account: string,
     *   voucher_label: string,
     *   hint: string
     * }
     */
    public static function prefillFromVoucherId(int $voucherId): array
    {
        $voucher = self::requireBookedExpenseVoucher($voucherId);
        $existing = FixedAssetRepository::findBySourceVoucherId($voucherId);
        if ($existing !== null) {
            throw new InvalidArgumentException('Zu diesem Beleg gibt es bereits eine Anlagenkarte.');
        }

        $net = round((float) ($voucher['net_amount'] ?? 0), 2);
        $name = trim((string) ($voucher['description'] ?? ''));
        if ($name === '') {
            $invoice = trim((string) ($voucher['invoice_number'] ?? ''));
            $supplier = trim((string) ($voucher['supplier_name'] ?? ''));
            if ($invoice !== '' && $supplier !== '') {
                $name = $supplier . ' — ' . $invoice;
            } elseif ($supplier !== '') {
                $name = $supplier;
            } elseif ($invoice !== '') {
                $name = 'Eingangsbeleg ' . $invoice;
            } else {
                $name = 'Anlage aus Beleg #' . $voucherId;
            }
        }
        if (mb_strlen($name) > 255) {
            $name = mb_substr($name, 0, 255);
        }

        $method = FixedAssetRepository::METHOD_LINEAR;
        $years = 3;
        $preset = '';
        if ($net > 0 && $net <= AfaCatalog::GWG_NETTO_LIMIT) {
            $method = FixedAssetRepository::METHOD_GWG;
            $years = 1;
            $preset = 'gwg_sonstig';
        }

        return [
            'source_voucher_id' => $voucherId,
            'name' => $name,
            'acquisition_date' => (string) ($voucher['voucher_date'] ?? ''),
            'acquisition_cost_net' => $net,
            'useful_life_years' => $years,
            'afa_method' => $method,
            'afa_preset' => $preset,
            'asset_account' => '',
            'expense_account' => '',
            'voucher_label' => (string) ($voucher['label'] ?? ('Beleg #' . $voucherId)),
            'hint' => self::voucherSuggestionNotice(),
        ];
    }

    /**
     * Bestätigung: legt Anlagenkarte aus Beleg-Vorschlag an (source_voucher_id + Prefill/Overrides).
     * Kein Journal. Ohne diesen Aufruf (bzw. create mit Beleg) entsteht keine Karte.
     *
     * @param array<string, mixed> $input Pflicht u. a. asset_number, asset_account, expense_account
     */
    public static function acceptVoucherSuggestion(int $voucherId, array $input, ?int $createdBy = null): int
    {
        $prefill = self::prefillFromVoucherId($voucherId);
        $merged = array_merge($prefill, $input);
        $merged['source_voucher_id'] = $voucherId;

        return self::create($merged, $createdBy);
    }

    /**
     * Ablehnen: legt bewusst nichts an und bucht nichts.
     */
    public static function rejectVoucherSuggestion(int $voucherId): void
    {
        if ($voucherId < 1) {
            throw new InvalidArgumentException('Beleg nicht gefunden.');
        }
        $voucher = self::findVoucherForSuggestion($voucherId);
        if ($voucher === null) {
            throw new InvalidArgumentException('Beleg nicht gefunden.');
        }
        // Absichtlich kein Insert, kein Update, kein Journal.
    }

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

        $voucherId = $row['source_voucher_id'] ?? null;
        if ($voucherId !== null) {
            self::requireBookedExpenseVoucher((int) $voucherId);
            $linked = FixedAssetRepository::findBySourceVoucherId((int) $voucherId);
            if ($linked !== null) {
                throw new InvalidArgumentException('Zu diesem Beleg gibt es bereits eine Anlagenkarte.');
            }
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
        if ((string) ($existing['status'] ?? '') === FixedAssetRepository::STATUS_DISPOSED) {
            throw new InvalidArgumentException('Abgegangene Anlagenkarte kann nicht mehr geändert werden.');
        }

        $merged = array_merge($existing, $input);
        // Status nur behalten wenn nicht explizit gesetzt — Abgang nur über Disposal-Posting.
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

        // Abgang-Status nur über Abgangs-Vorgang setzen — hier ablehnen, wenn neu disposed.
        if (
            (string) $existing['status'] !== FixedAssetRepository::STATUS_DISPOSED
            && (string) $row['status'] === FixedAssetRepository::STATUS_DISPOSED
        ) {
            throw new InvalidArgumentException('Abgang bitte über den Abgangs-Vorgang buchen, nicht über Stammdaten.');
        }

        $voucherId = $row['source_voucher_id'] ?? null;
        if ($voucherId !== null) {
            $linked = FixedAssetRepository::findBySourceVoucherId((int) $voucherId);
            if ($linked !== null && (int) $linked['id'] !== $id) {
                throw new InvalidArgumentException('Zu diesem Beleg gibt es bereits eine Anlagenkarte.');
            }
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
        if ($articleId !== null && self::findArticleForLink($articleId) === null) {
            throw new InvalidArgumentException('Verknüpfter Artikel existiert nicht.');
        }
        $voucherId = self::nullablePositiveInt($input['source_voucher_id'] ?? null);
        if ($voucherId !== null) {
            self::requireBookedExpenseVoucher($voucherId);
        }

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

    /**
     * @return array{
     *   id: int,
     *   voucher_date: string,
     *   invoice_number: string,
     *   description: string,
     *   supplier_name: string,
     *   net_amount: float,
     *   gross_amount: float,
     *   account_number: string,
     *   label: string
     * }
     */
    private static function requireBookedExpenseVoucher(int $voucherId): array
    {
        $voucher = self::findVoucherForSuggestion($voucherId);
        if ($voucher === null) {
            throw new InvalidArgumentException('Herkunftsbeleg nicht gefunden.');
        }
        if (!empty($voucher['is_draft'])) {
            throw new InvalidArgumentException('Nur gebuchte Eingangsbelege können als Anlage vorgeschlagen werden.');
        }
        $type = (string) ($voucher['voucher_type'] ?? '');
        if ($type !== 'expense') {
            throw new InvalidArgumentException('Nur Eingangsbelege (Ausgabe) können als Anlage vorgeschlagen werden.');
        }

        return $voucher;
    }

    /**
     * @param array<string, mixed> $row
     * @return array{
     *   id: int,
     *   voucher_date: string,
     *   invoice_number: string,
     *   description: string,
     *   supplier_name: string,
     *   net_amount: float,
     *   gross_amount: float,
     *   account_number: string,
     *   label: string
     * }|null
     */
    private static function normalizeVoucherSuggestionRow(array $row): ?array
    {
        $id = (int) ($row['id'] ?? 0);
        if ($id < 1) {
            return null;
        }
        $date = trim((string) ($row['voucher_date'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $date) === 1) {
            $date = substr($date, 0, 10);
        }
        $invoice = trim((string) ($row['invoice_number'] ?? ''));
        $desc = trim((string) ($row['description'] ?? ''));
        $supplier = trim((string) ($row['supplier_name'] ?? ''));
        $labelParts = [];
        if ($date !== '') {
            $labelParts[] = $date;
        }
        if ($invoice !== '') {
            $labelParts[] = $invoice;
        }
        if ($supplier !== '') {
            $labelParts[] = $supplier;
        } elseif ($desc !== '') {
            $labelParts[] = mb_strlen($desc) > 60 ? (mb_substr($desc, 0, 57) . '…') : $desc;
        }
        if ($labelParts === []) {
            $labelParts[] = 'Beleg #' . $id;
        }

        return [
            'id' => $id,
            'voucher_date' => $date,
            'invoice_number' => $invoice,
            'description' => $desc,
            'supplier_name' => $supplier,
            'net_amount' => round((float) ($row['net_amount'] ?? 0), 2),
            'gross_amount' => round((float) ($row['gross_amount'] ?? 0), 2),
            'account_number' => trim((string) ($row['account_number'] ?? '')),
            'label' => implode(' · ', $labelParts),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{
     *   id: int,
     *   title: string,
     *   article_number: string,
     *   catalog_kind: string,
     *   is_active: bool,
     *   is_fixed_asset: bool,
     *   fixed_asset_afa_preset: string,
     *   fixed_asset_useful_life_years: int|null,
     *   label: string
     * }
     */
    private static function normalizeArticleLinkRow(array $row): array
    {
        $id = (int) ($row['id'] ?? 0);
        $title = trim((string) ($row['title'] ?? ''));
        $number = trim((string) ($row['article_number'] ?? ''));
        $label = $number !== '' ? ($number . ' — ' . $title) : $title;
        if ($label === '') {
            $label = 'Artikel #' . $id;
        }
        $lifeRaw = $row['fixed_asset_useful_life_years'] ?? null;
        $life = ($lifeRaw === null || $lifeRaw === '') ? null : (int) $lifeRaw;

        return [
            'id' => $id,
            'title' => $title,
            'article_number' => $number,
            'catalog_kind' => (string) ($row['catalog_kind'] ?? ''),
            'is_active' => !empty($row['is_active']),
            'is_fixed_asset' => !empty($row['is_fixed_asset']),
            'fixed_asset_afa_preset' => trim((string) ($row['fixed_asset_afa_preset'] ?? '')),
            'fixed_asset_useful_life_years' => $life,
            'label' => $label,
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
