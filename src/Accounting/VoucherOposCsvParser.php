<?php
declare(strict_types=1);

/**
 * BI8b — Struktur-CSV Lexoffice/sevDesk (OPOS): Alias-Map + Offen-Filter → Zeilenmodell.
 * Kein DB-Write, kein Entwurf, kein Kontakt-Anlegen (das ist BI8c).
 *
 * Spec: docs/BELEGE-IMPORT-REST-PLAN.md § BI8a.
 */
final class VoucherOposCsvParser
{
    public const SOURCE_LABEL = 'CSV Lexoffice/sevDesk';

    /** @var list<int> */
    private const ALLOWED_TAX_RATES = [0, 7, 19];

    /**
     * Kanonische Felder → normalisierte Header-Aliasse (InstallCsvHelper::normalizeHeader).
     *
     * @return array<string, list<string>>
     */
    public static function aliases(): array
    {
        return [
            'document_type' => [
                'typ', 'art', 'belegart', 'rechnungsart', 'type', 'invoice_type', 'document_type',
                'belegtyp', 'richtung', 'voucher_type',
            ],
            'invoice_number' => [
                'rechnungsnummer', 'nummer', 'belegnummer', 'invoice_number', 'number', 'beleg_nr',
                'rechnungsnr', 'belegnr', 'invoice_no', 'doc_number',
            ],
            'voucher_date' => [
                'rechnungsdatum', 'belegdatum', 'datum', 'invoice_date', 'date', 'voucher_date',
                'beleg_datum',
            ],
            'contact_name' => [
                'name', 'kunde', 'lieferant', 'firma', 'customer_name', 'contact_name', 'partner',
                'kundenname', 'lieferantenname', 'empfaenger', 'absender',
            ],
            'vat_id' => [
                'ust_idnr', 'ust_id', 'ustid', 'vat_id', 'vatid', 'umsatzsteuer_id', 'vat_number',
                'umsatzsteuer_identifikationsnummer',
            ],
            'partner_number' => [
                'kundennummer', 'debitor', 'kreditor', 'lieferantennummer', 'customer_number',
                'supplier_number', 'kunden_nr', 'lieferanten_nr', 'partner_number',
            ],
            'gross_amount' => [
                'brutto', 'bruttobetrag', 'amount_gross', 'total', 'summe_brutto', 'gross',
                'gesamtbetrag', 'rechnungsbetrag', 'amount',
            ],
            'net_amount' => [
                'netto', 'nettobetrag', 'amount_net', 'net', 'summe_netto',
            ],
            'tax_amount' => [
                'mwst', 'ust', 'steuer', 'vat_amount', 'tax', 'steuerbetrag', 'mwst_betrag', 'umsatzsteuer',
            ],
            'tax_rate' => [
                'steuersatz', 'mwst_%', 'mwst%', 'tax_rate', 'vat_rate', 'mwst_prozent',
                'ust_satz', 'mwstsatz', 'vat_%',
            ],
            'account_number' => [
                'konto', 'sachkonto', 'erloeskonto', 'erlöskonto', 'aufwandskonto', 'account',
                'kontonummer',
            ],
            'status' => [
                'status', 'zahlstatus', 'bezahlt', 'paid', 'open', 'payment_status', 'offen',
                'zahlungsstatus', 'payment_state',
            ],
            'open_amount' => [
                'offenbetrag', 'open_amount', 'restbetrag', 'outstanding', 'betrag_offen',
                'offener_betrag', 'remaining_amount', 'amount_open',
            ],
            'currency' => [
                'währung', 'waehrung', 'currency', 'curr',
            ],
            'due_date' => [
                'fälligkeit', 'faelligkeit', 'due_date', 'fälligkeitsdatum', 'faelligkeitsdatum',
                'zahlungsziel',
            ],
            'description' => [
                'beschreibung', 'betreff', 'description', 'title', 'verwendungszweck', 'notiz',
            ],
        ];
    }

    /**
     * Datei lesen und Zeilenmodell bauen — ohne Write.
     *
     * @param array{treat_all_as_open?: bool} $options
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   filename: string,
     *   has_status_column: bool,
     *   column_map: array<string, int|null>,
     *   rows: list<array<string, mixed>>,
     *   stats: array{total: int, candidates: int, skipped: int, gaps: int}
     * }
     */
    public static function parseFile(string $path, array $options = []): array
    {
        $filename = basename($path);
        $empty = [
            'ok' => false,
            'error' => null,
            'filename' => $filename,
            'has_status_column' => false,
            'column_map' => [],
            'rows' => [],
            'stats' => ['total' => 0, 'candidates' => 0, 'skipped' => 0, 'gaps' => 0],
        ];

        try {
            $table = InstallCsvHelper::readRows($path);
        } catch (Throwable $e) {
            $empty['error'] = $e->getMessage();

            return $empty;
        }

        return self::parseRows($table, $filename, $options);
    }

    /**
     * @param list<list<string>> $table
     * @param array{treat_all_as_open?: bool} $options
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   filename: string,
     *   has_status_column: bool,
     *   column_map: array<string, int|null>,
     *   rows: list<array<string, mixed>>,
     *   stats: array{total: int, candidates: int, skipped: int, gaps: int}
     * }
     */
    public static function parseRows(array $table, string $filename = '', array $options = []): array
    {
        $treatAllAsOpen = !empty($options['treat_all_as_open']);
        $result = [
            'ok' => false,
            'error' => null,
            'filename' => $filename,
            'has_status_column' => false,
            'column_map' => [],
            'rows' => [],
            'stats' => ['total' => 0, 'candidates' => 0, 'skipped' => 0, 'gaps' => 0],
        ];

        if (count($table) < 2) {
            $result['error'] = 'Die Datei enthält keine Datenzeilen.';

            return $result;
        }

        $map = InstallCsvHelper::mapColumns($table[0], self::aliases());
        $result['column_map'] = $map;
        $hasStatus = ($map['status'] ?? null) !== null || ($map['open_amount'] ?? null) !== null;
        $result['has_status_column'] = $hasStatus;

        if (!$hasStatus && !$treatAllAsOpen) {
            $result['error'] = 'Status-Spalte fehlt. Bitte eine Spalte mit Zahlungsstatus exportieren '
                . 'oder ausdrücklich bestätigen, dass alle Zeilen als offen gelten.';

            return $result;
        }

        $rows = [];
        $candidates = 0;
        $skipped = 0;
        $gaps = 0;
        $total = 0;

        for ($i = 1, $n = count($table); $i < $n; $i++) {
            $line = $table[$i];
            if (InstallCsvHelper::isEmptyRow($line)) {
                continue;
            }
            $total++;
            $raw = InstallCsvHelper::rowFromMap($map, $line);
            $model = self::buildRowModel($i + 1, $raw, $treatAllAsOpen && !$hasStatus);
            $rows[] = $model;

            if ($model['import_candidate']) {
                $candidates++;
                if ($model['gaps'] !== []) {
                    $gaps++;
                }
            } else {
                $skipped++;
            }
        }

        $result['ok'] = true;
        $result['rows'] = $rows;
        $result['stats'] = [
            'total' => $total,
            'candidates' => $candidates,
            'skipped' => $skipped,
            'gaps' => $gaps,
        ];

        return $result;
    }

    /**
     * @param array<string, string> $raw
     * @return array<string, mixed>
     */
    public static function buildRowModel(int $lineNumber, array $raw, bool $assumeOpen = false): array
    {
        $hints = [];
        $gaps = [];
        $skipReason = null;
        $importCandidate = false;

        $statusDecision = self::classifyOpenStatus(
            (string) ($raw['status'] ?? ''),
            (string) ($raw['open_amount'] ?? ''),
            (string) ($raw['gross_amount'] ?? ''),
            $assumeOpen
        );

        $voucherType = self::mapDirection((string) ($raw['document_type'] ?? ''));
        $invoiceNumber = trim((string) ($raw['invoice_number'] ?? ''));
        $voucherDate = self::parseDate((string) ($raw['voucher_date'] ?? ''));
        $contactName = trim((string) ($raw['contact_name'] ?? ''));
        $vatId = trim((string) ($raw['vat_id'] ?? ''));
        $partnerNumber = trim((string) ($raw['partner_number'] ?? ''));
        $currency = self::normalizeCurrency((string) ($raw['currency'] ?? ''));
        $dueDate = self::parseDate((string) ($raw['due_date'] ?? ''));
        $description = trim((string) ($raw['description'] ?? ''));
        $accountNumber = trim((string) ($raw['account_number'] ?? ''));

        $gross = self::parseAmount((string) ($raw['gross_amount'] ?? ''));
        $net = self::parseAmount((string) ($raw['net_amount'] ?? ''));
        $tax = self::parseAmount((string) ($raw['tax_amount'] ?? ''));
        $taxRate = self::parseTaxRate((string) ($raw['tax_rate'] ?? ''));
        $openAmount = self::parseAmount((string) ($raw['open_amount'] ?? ''));

        // MwSt vorschlagen, wenn Netto+Brutto da und Steuer leer
        if ($tax === null && $net !== null && $gross !== null) {
            $tax = round($gross - $net, 2);
            $hints[] = 'MwSt aus Brutto minus Netto vorgeschlagen.';
        }
        if ($gross === null && $net !== null && $tax !== null) {
            $gross = round($net + $tax, 2);
            $hints[] = 'Brutto aus Netto plus MwSt vorgeschlagen.';
        }
        if ($net === null && $gross !== null && $tax !== null) {
            $net = round($gross - $tax, 2);
            $hints[] = 'Netto aus Brutto minus MwSt vorgeschlagen.';
        }
        if ($taxRate === null && $net !== null && $net > 0.0 && $tax !== null) {
            $guess = (int) round(($tax / $net) * 100);
            if (in_array($guess, self::ALLOWED_TAX_RATES, true)) {
                $taxRate = $guess;
                $hints[] = 'Steuersatz aus Beträgen vorgeschlagen.';
            }
        }

        if ($statusDecision['kind'] === 'partial') {
            $skipReason = 'Teilzahlung — manuell';
            $hints[] = 'Teilweise bezahlt: Rest nicht automatisch übernehmen.';
        } elseif ($statusDecision['kind'] === 'excluded') {
            $skipReason = $statusDecision['reason'] ?? 'Nicht offen';
        } elseif ($statusDecision['kind'] === 'unknown') {
            $skipReason = 'Zahlungsstatus unklar';
        } elseif ($currency !== null && $currency !== 'EUR') {
            $skipReason = 'Nur Euro möglich';
            $hints[] = 'Währung ' . $currency . ' — Zeile übersprungen.';
        } elseif ($voucherType === null && trim((string) ($raw['document_type'] ?? '')) !== '') {
            $skipReason = 'Belegart prüfen';
            $hints[] = 'Richtung (Eingang/Ausgang) nicht erkannt.';
        } elseif ($voucherType === null) {
            $skipReason = 'Belegart prüfen';
            $gaps[] = 'document_type';
        } else {
            $importCandidate = true;
        }

        if ($importCandidate) {
            if ($invoiceNumber === '') {
                $gaps[] = 'invoice_number';
            }
            if ($voucherDate === null) {
                $gaps[] = 'voucher_date';
            }
            if ($contactName === '') {
                $gaps[] = 'contact_name';
            }
            if ($gross === null) {
                $gaps[] = 'gross_amount';
            }
        }

        if ($dueDate !== null) {
            $hints[] = 'Fälligkeit ' . $dueDate . ' (nur Hinweis).';
        }

        return [
            'line' => $lineNumber,
            'import_candidate' => $importCandidate,
            'skip_reason' => $skipReason,
            'open_status' => $statusDecision['kind'],
            'hints' => $hints,
            'gaps' => $gaps,
            'voucher_type' => $voucherType,
            'invoice_number' => $invoiceNumber !== '' ? $invoiceNumber : null,
            'voucher_date' => $voucherDate,
            'contact_name' => $contactName !== '' ? $contactName : null,
            'vat_id' => $vatId !== '' ? $vatId : null,
            'partner_number' => $partnerNumber !== '' ? $partnerNumber : null,
            'gross_amount' => $gross,
            'net_amount' => $net,
            'tax_amount' => $tax,
            'tax_rate' => $taxRate,
            'open_amount' => $openAmount,
            'account_number' => $accountNumber !== '' ? $accountNumber : null,
            'currency' => $currency,
            'due_date' => $dueDate,
            'description' => $description !== '' ? $description : null,
            'source_label' => self::SOURCE_LABEL,
            'raw' => $raw,
        ];
    }

    /**
     * DE `1.234,56` und EN `1,234.56` — leerer String → null.
     */
    public static function parseAmount(string $value): ?float
    {
        $str = trim(str_replace(["\xc2\xa0", ' ', '€', 'EUR', 'eur'], '', $value));
        if ($str === '' || !preg_match('/\d/', $str)) {
            return null;
        }

        $negative = false;
        if (str_starts_with($str, '-') || str_starts_with($str, '(')) {
            $negative = true;
            $str = trim($str, '-()');
        }

        $hasComma = str_contains($str, ',');
        $hasDot = str_contains($str, '.');

        if ($hasComma && $hasDot) {
            // Letztes Trennzeichen = Dezimal
            if (strrpos($str, ',') > strrpos($str, '.')) {
                $str = str_replace('.', '', $str);
                $str = str_replace(',', '.', $str);
            } else {
                $str = str_replace(',', '', $str);
            }
        } elseif ($hasComma) {
            // DE: Komma als Dezimal, oder Tausender wenn 1,234 ohne Nachkomma-Heuristik
            if (preg_match('/^\d{1,3}(,\d{3})+$/', $str) === 1) {
                $str = str_replace(',', '', $str);
            } else {
                $str = str_replace('.', '', $str);
                $str = str_replace(',', '.', $str);
            }
        } elseif ($hasDot) {
            if (preg_match('/^\d{1,3}(\.\d{3})+$/', $str) === 1) {
                $str = str_replace('.', '', $str);
            }
            // sonst EN/plain Dezimalpunkt belassen
        }

        if (!is_numeric($str)) {
            return null;
        }

        $amount = round((float) $str, 2);

        return $negative ? -abs($amount) : $amount;
    }

    public static function parseTaxRate(string $value): ?int
    {
        $str = trim(str_replace(['%', ' '], '', $value));
        if ($str === '') {
            return null;
        }
        $amount = self::parseAmount($str);
        if ($amount === null) {
            return null;
        }
        $rate = (int) round($amount);

        return in_array($rate, self::ALLOWED_TAX_RATES, true) ? $rate : null;
    }

    public static function parseDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $formats = ['Y-m-d', 'd.m.Y', 'd.m.y', 'd/m/Y', 'd/m/y', 'Y/m/d', 'd-m-Y', 'm/d/Y'];
        foreach ($formats as $format) {
            $dt = DateTime::createFromFormat('!' . $format, $value);
            if ($dt instanceof DateTime) {
                $errors = DateTime::getLastErrors();
                if (is_array($errors) && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0)) {
                    continue;
                }

                return $dt->format('Y-m-d');
            }
        }

        $ts = strtotime($value);
        if ($ts === false) {
            return null;
        }

        return date('Y-m-d', $ts);
    }

    /**
     * @return 'income'|'expense'|null
     */
    public static function mapDirection(string $value): ?string
    {
        $n = InstallCsvHelper::normalizeHeader($value);
        if ($n === '') {
            return null;
        }

        // Kurze Codes nur exakt — sonst matcht „ar“ in „unklar“ / „foobar“.
        $incomeExact = [
            'ausgang', 'ausgangsrechnung', 'rechnung', 'ar', 'sales', 'sale', 'outgoing',
            'verkauf', 'einnahme', 'income', 'customer', 'kunde_zahlt', 'debitorisch',
            'sales_invoice', 'invoice_out', 'ausgangsbeleg',
        ];
        $expenseExact = [
            'eingang', 'eingangsrechnung', 'einkauf', 'ap', 'expense', 'incoming',
            'ausgabe', 'purchase', 'lieferantenrechnung', 'kreditorisch', 'purchase_invoice',
            'invoice_in', 'eingangsbeleg', 'aufwand',
        ];

        if (in_array($n, $incomeExact, true)) {
            return 'income';
        }
        if (in_array($n, $expenseExact, true)) {
            return 'expense';
        }

        $incomeLoose = [
            'ausgangsrechnung', 'ausgangsbeleg', 'sales_invoice', 'invoice_out',
            'outgoing', 'verkauf', 'einnahme', 'debitorisch',
        ];
        $expenseLoose = [
            'eingangsrechnung', 'eingangsbeleg', 'purchase_invoice', 'invoice_in',
            'incoming', 'einkauf', 'lieferantenrechnung', 'kreditorisch', 'aufwand',
        ];

        foreach ($incomeLoose as $token) {
            if (str_contains($n, $token)) {
                return 'income';
            }
        }
        foreach ($expenseLoose as $token) {
            if (str_contains($n, $token)) {
                return 'expense';
            }
        }

        // „Ausgangs…“ / „Eingangs…“ Präfix
        if (str_starts_with($n, 'ausgang')) {
            return 'income';
        }
        if (str_starts_with($n, 'eingang')) {
            return 'expense';
        }

        return null;
    }

    /**
     * @return array{kind: 'open'|'partial'|'excluded'|'unknown', reason: string|null}
     */
    public static function classifyOpenStatus(
        string $statusRaw,
        string $openAmountRaw,
        string $grossRaw,
        bool $assumeOpen = false
    ): array {
        $status = InstallCsvHelper::normalizeHeader($statusRaw);
        $openAmount = self::parseAmount($openAmountRaw);
        $gross = self::parseAmount($grossRaw);

        if ($status !== '') {
            // Teilzahlung vor „bezahlt“-Substring (sonst matcht teilbezahlt → bezahlt).
            if (
                in_array($status, ['teil', 'teilbezahlt', 'teilweise', 'partial', 'partly', 'teilweise_bezahlt', 'partially_paid'], true)
                || str_starts_with($status, 'teil')
                || str_starts_with($status, 'partial')
                || str_contains($status, 'teilbezahlt')
                || str_contains($status, 'teilweise')
            ) {
                return ['kind' => 'partial', 'reason' => 'Teilzahlung — manuell'];
            }

            // bezahlt = nein / 0 / false → offen
            if (preg_match('/^(bezahlt|paid)_(nein|no|0|false|n)$/', $status) === 1) {
                return ['kind' => 'open', 'reason' => null];
            }

            $openExact = [
                'offen', 'open', 'unpaid', 'nicht_bezahlt', 'unbezahlt', 'faellig', 'fällig', 'due',
            ];
            if (in_array($status, $openExact, true) || str_starts_with($status, 'offen') || str_starts_with($status, 'unpaid')) {
                return ['kind' => 'open', 'reason' => null];
            }

            $excludedExact = [
                'bezahlt', 'paid', 'ausgezahlt', 'canceled', 'cancelled', 'storniert',
                'draft', 'entwurf', 'void', 'ungültig', 'ungultig', 'complete', 'erledigt', 'closed',
                'ja', 'yes', 'true', '1', 'y',
            ];
            if (in_array($status, $excludedExact, true)) {
                if (
                    in_array($status, ['bezahlt', 'paid', 'ausgezahlt', 'complete', 'erledigt', 'closed', 'ja', 'yes', 'true', '1', 'y'], true)
                    && $openAmount !== null
                    && $openAmount > 0.009
                    && ($gross === null || $openAmount + 0.009 < $gross)
                ) {
                    return ['kind' => 'partial', 'reason' => 'Teilzahlung — manuell'];
                }

                return ['kind' => 'excluded', 'reason' => 'Nicht offen (' . trim($statusRaw) . ')'];
            }

            foreach (['storniert', 'canceled', 'cancelled', 'draft', 'entwurf'] as $token) {
                if (str_contains($status, $token)) {
                    return ['kind' => 'excluded', 'reason' => 'Nicht offen (' . trim($statusRaw) . ')'];
                }
            }

            if (in_array($status, ['nein', 'no', 'false', '0', 'n'], true)) {
                return ['kind' => 'open', 'reason' => null];
            }
        }

        if ($openAmount !== null) {
            if ($openAmount <= 0.009) {
                return ['kind' => 'excluded', 'reason' => 'Offener Betrag 0'];
            }
            if ($gross !== null && $openAmount + 0.009 < $gross) {
                return ['kind' => 'partial', 'reason' => 'Teilzahlung — manuell'];
            }

            return ['kind' => 'open', 'reason' => null];
        }

        if ($assumeOpen && $status === '' && $openAmountRaw === '') {
            return ['kind' => 'open', 'reason' => null];
        }

        if ($status === '' && $openAmountRaw === '') {
            return ['kind' => 'unknown', 'reason' => 'Status fehlt'];
        }

        return ['kind' => 'unknown', 'reason' => 'Zahlungsstatus unklar'];
    }

    public static function normalizeCurrency(string $value): ?string
    {
        $v = strtoupper(trim(str_replace(['€'], 'EUR', $value)));
        if ($v === '') {
            return 'EUR'; // Spec: Spalte optional; Default Euro
        }
        $v = InstallCsvHelper::normalizeHeader($v);
        $v = strtoupper(str_replace('_', '', $v));
        if ($v === 'EUR' || $v === 'EURO') {
            return 'EUR';
        }

        return $v !== '' ? $v : 'EUR';
    }
}
