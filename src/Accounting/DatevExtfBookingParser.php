<?php
declare(strict_types=1);

/**
 * BI9b — DATEV EXTF Buchungsstapel: Header + Zeilen → internes Buchungsmodell.
 * Nur lesen/Preview — kein Journal-Write, kein Konten-/Kontakt-Anlegen (BI9c/d).
 *
 * Format-Spiegel: {@see DatevExtfExporter} (700/21 Buchungsstapel).
 * Spec: docs/BELEGE-IMPORT-REST-PLAN.md § BI9a.
 */
final class DatevExtfBookingParser
{
    public const SOURCE_LABEL = 'DATEV-Buchungsstapel';

    /**
     * Spaltenköpfe → kanonische Felder (normalizeHeader-Aliasse).
     *
     * @return array<string, list<string>>
     */
    public static function columnAliases(): array
    {
        return [
            'amount' => [
                'umsatz_ohne_soll_haben_kz', 'umsatz', 'betrag', 'amount', 'umsatz_ohne_sollhaben_kz',
            ],
            'side' => [
                'soll_haben_kennzeichen', 'soll_haben', 'sh', 'side', 'sollhaben',
            ],
            'currency' => [
                'wkz_umsatz', 'wkz', 'waehrung', 'währung', 'currency',
            ],
            'account' => [
                'konto', 'account', 'kontonummer', 'sachkonto',
            ],
            'contra' => [
                'gegenkonto_ohne_bu_schlussel', 'gegenkonto_ohne_bu_schlüssel', 'gegenkonto',
                'contra', 'gegenkonto_ohne_bu_schluessel',
            ],
            'tax_key' => [
                'bu_schlussel', 'bu_schlüssel', 'bu_schluessel', 'steuerschlussel', 'steuerschlüssel',
                'tax_key', 'bu',
            ],
            'posting_date' => [
                'belegdatum', 'datum', 'posting_date', 'buchungsdatum',
            ],
            'document_field1' => [
                'belegfeld_1', 'belegfeld1', 'beleg_1', 'document_field1', 'rechnungsnummer',
            ],
            'document_field2' => [
                'belegfeld_2', 'belegfeld2', 'beleg_2', 'document_field2',
            ],
            'description' => [
                'buchungstext', 'text', 'description', 'buchungstext_1',
            ],
        ];
    }

    /**
     * @param array{
     *   consultant_number?: string,
     *   client_number?: string,
     *   account_exists?: callable(string): bool,
     *   known_tax_keys?: list<string>|null
     * } $options
     * @return array<string, mixed>
     */
    public static function parseFile(string $path, array $options = []): array
    {
        $filename = basename($path);
        if (!is_readable($path)) {
            return self::emptyResult($filename, 'Die Datei konnte nicht gelesen werden.');
        }
        $raw = file_get_contents($path);
        if ($raw === false || $raw === '') {
            return self::emptyResult($filename, 'Die Datei ist leer.');
        }

        return self::parseContent($raw, $filename, $options);
    }

    /**
     * @param array{
     *   consultant_number?: string,
     *   client_number?: string,
     *   account_exists?: callable(string): bool,
     *   known_tax_keys?: list<string>|null
     * } $options
     * @return array<string, mixed>
     */
    public static function parseContent(string $content, string $filename = '', array $options = []): array
    {
        $normalized = self::normalizeNewlines($content);
        $hash = hash('sha256', $normalized);
        $table = CalendarArticleImportReader::parseDelimitedWithEncodingDetection($content);
        if ($table === [] || !isset($table[0]) || !is_array($table[0])) {
            return self::emptyResult($filename, 'Kein DATEV-Buchungsstapel', $hash);
        }

        $metaRow = array_map(static fn ($c): string => trim((string) $c), $table[0]);
        $metaCheck = self::parseMetaRow($metaRow);
        if ($metaCheck['ok'] !== true) {
            return self::emptyResult($filename, (string) $metaCheck['error'], $hash);
        }
        /** @var array<string, mixed> $meta */
        $meta = $metaCheck['meta'];

        if (count($table) < 2) {
            return self::emptyResult($filename, 'Spaltenköpfe fehlen.', $hash, $meta);
        }

        $headerRow = array_map(static fn ($c): string => trim((string) $c), $table[1]);
        $map = InstallCsvHelper::mapColumns($headerRow, self::columnAliases());
        if (($map['amount'] ?? null) === null || ($map['account'] ?? null) === null) {
            return self::emptyResult(
                $filename,
                'Spalten Umsatz/Konto nicht erkannt — bitte DATEV-Buchungsstapel (EXTF) verwenden.',
                $hash,
                $meta
            );
        }

        $warnings = [];
        $expectedConsultant = DatevExportSettings::sanitizeNumber((string) ($options['consultant_number'] ?? ''));
        $expectedClient = DatevExportSettings::sanitizeNumber((string) ($options['client_number'] ?? ''));
        $fileConsultant = DatevExportSettings::sanitizeNumber((string) ($meta['consultant_number'] ?? ''));
        $fileClient = DatevExportSettings::sanitizeNumber((string) ($meta['client_number'] ?? ''));

        $consultantMatch = null;
        $clientMatch = null;
        if ($expectedConsultant !== '') {
            $consultantMatch = $fileConsultant !== '' && $fileConsultant === $expectedConsultant;
            if ($consultantMatch === false) {
                $warnings[] = 'Beraternummer weicht von den Einstellungen ab — Übernahme nur nach Bestätigung.';
            }
        }
        if ($expectedClient !== '') {
            $clientMatch = $fileClient !== '' && $fileClient === $expectedClient;
            if ($clientMatch === false) {
                $warnings[] = 'Mandantennummer weicht von den Einstellungen ab — Übernahme nur nach Bestätigung.';
            }
        }

        $currency = strtoupper((string) ($meta['currency'] ?? 'EUR'));
        if ($currency !== '' && $currency !== 'EUR') {
            return self::emptyResult(
                $filename,
                'Nur Euro-Buchungsstapel möglich (Datei: ' . $currency . ').',
                $hash,
                $meta,
                $warnings
            );
        }

        $accountExists = $options['account_exists'] ?? null;
        $knownTaxKeys = $options['known_tax_keys'] ?? array_keys(VoucherTaxKeys::options());
        if (!is_array($knownTaxKeys)) {
            $knownTaxKeys = array_keys(VoucherTaxKeys::options());
        }
        $knownTaxLookup = array_fill_keys(array_map('strval', $knownTaxKeys), true);

        $rows = [];
        $total = 0;
        $candidates = 0;
        $skipped = 0;
        $sumSoll = 0.0;
        $sumHaben = 0.0;

        for ($i = 2, $n = count($table); $i < $n; $i++) {
            $line = $table[$i];
            if (!is_array($line) || InstallCsvHelper::isEmptyRow($line)) {
                continue;
            }
            $total++;
            $raw = InstallCsvHelper::rowFromMap($map, $line);
            $model = self::buildRowModel(
                $i + 1,
                $raw,
                $meta,
                is_callable($accountExists) ? $accountExists : null,
                $knownTaxLookup
            );
            $rows[] = $model;
            if ($model['import_candidate']) {
                $candidates++;
                $amount = (float) ($model['amount'] ?? 0);
                if (($model['side'] ?? '') === 'debit') {
                    $sumSoll = round($sumSoll + $amount, 2);
                } else {
                    $sumHaben = round($sumHaben + $amount, 2);
                }
            } else {
                $skipped++;
            }
        }

        return [
            'ok' => true,
            'error' => null,
            'filename' => $filename,
            'content_hash' => $hash,
            'meta' => $meta,
            'warnings' => $warnings,
            'consultant_match' => $consultantMatch,
            'client_match' => $clientMatch,
            'column_map' => $map,
            'rows' => $rows,
            'stats' => [
                'total' => $total,
                'candidates' => $candidates,
                'skipped' => $skipped,
                'sum_soll' => $sumSoll,
                'sum_haben' => $sumHaben,
            ],
            'source_label' => self::SOURCE_LABEL,
        ];
    }

    /**
     * @param list<string> $metaRow
     * @return array{ok: bool, error?: string, meta?: array<string, mixed>}
     */
    public static function parseMetaRow(array $metaRow): array
    {
        $first = InstallCsvHelper::normalizeHeader((string) ($metaRow[0] ?? ''));
        if ($first !== 'extf') {
            return ['ok' => false, 'error' => 'Kein DATEV-Buchungsstapel (Kennung EXTF fehlt).'];
        }

        $format = trim((string) ($metaRow[1] ?? ''));
        $version = trim((string) ($metaRow[2] ?? ''));
        $category = trim((string) ($metaRow[3] ?? ''));
        $categoryNorm = InstallCsvHelper::normalizeHeader($category);

        if ($categoryNorm !== '' && !str_contains($categoryNorm, 'buchungsstapel')) {
            return [
                'ok' => false,
                'error' => 'Kein DATEV-Buchungsstapel (Datei: ' . ($category !== '' ? $category : 'unbekannte Kategorie') . ').',
            ];
        }
        if ($categoryNorm === '' && $format !== '700') {
            return ['ok' => false, 'error' => 'Kein DATEV-Buchungsstapel (Format/Kategorie unklar).'];
        }

        // Positionen wie DatevExtfExporter (vereinfachter Kopf); längere DATEV-Köpfe: dieselben Indizes wenn belegt.
        $created = trim((string) ($metaRow[5] ?? ''));
        $periodFrom = self::parseDatevLongDate(trim((string) ($metaRow[6] ?? '')));
        $periodTo = self::parseDatevLongDate(trim((string) ($metaRow[7] ?? '')));
        $consultant = DatevExportSettings::sanitizeNumber((string) ($metaRow[8] ?? ''));
        $client = DatevExportSettings::sanitizeNumber((string) ($metaRow[9] ?? ''));
        $company = trim((string) ($metaRow[11] ?? ''));
        $currency = strtoupper(trim((string) ($metaRow[13] ?? 'EUR')));
        if ($currency === '' || $currency === 'EURO') {
            $currency = 'EUR';
        }

        return [
            'ok' => true,
            'meta' => [
                'format' => $format !== '' ? $format : '700',
                'version' => $version !== '' ? $version : '21',
                'category' => $category !== '' ? $category : 'Buchungsstapel',
                'created' => $created,
                'period_from' => $periodFrom,
                'period_to' => $periodTo,
                'consultant_number' => $consultant,
                'client_number' => $client,
                'company' => $company,
                'currency' => $currency,
            ],
        ];
    }

    /**
     * @param array<string, string> $raw
     * @param array<string, mixed> $meta
     * @param callable(string): bool|null $accountExists
     * @param array<string, true> $knownTaxLookup
     * @return array<string, mixed>
     */
    public static function buildRowModel(
        int $lineNumber,
        array $raw,
        array $meta,
        ?callable $accountExists,
        array $knownTaxLookup
    ): array {
        $hints = [];
        $gaps = [];
        $skipReason = null;
        $importCandidate = true;

        $amount = self::parseAmount((string) ($raw['amount'] ?? ''));
        $sideCode = strtoupper(trim((string) ($raw['side'] ?? '')));
        $currency = strtoupper(trim((string) ($raw['currency'] ?? '')));
        if ($currency === '' || $currency === 'EURO') {
            $currency = 'EUR';
        }
        $account = trim((string) ($raw['account'] ?? ''));
        $contra = trim((string) ($raw['contra'] ?? ''));
        $taxKey = trim((string) ($raw['tax_key'] ?? ''));
        $doc1 = trim((string) ($raw['document_field1'] ?? ''));
        $doc2 = trim((string) ($raw['document_field2'] ?? ''));
        $description = trim((string) ($raw['description'] ?? ''));
        $postingDate = self::resolvePostingDate(
            (string) ($raw['posting_date'] ?? ''),
            isset($meta['period_from']) && is_string($meta['period_from']) ? $meta['period_from'] : null,
            isset($meta['period_to']) && is_string($meta['period_to']) ? $meta['period_to'] : null
        );

        if ($amount === null || abs($amount) < 0.005) {
            $importCandidate = false;
            $skipReason = 'Leerer oder 0-Betrag';
        } elseif ($currency !== 'EUR') {
            $importCandidate = false;
            $skipReason = 'Nur Euro möglich';
            $hints[] = 'Währung ' . $currency . ' — Zeile übersprungen.';
        } elseif ($sideCode !== 'S' && $sideCode !== 'H') {
            $importCandidate = false;
            $skipReason = 'Soll/Haben prüfen';
            $gaps[] = 'side';
        } elseif ($account === '') {
            $importCandidate = false;
            $skipReason = 'Konto fehlt';
            $gaps[] = 'account';
        }

        $side = $sideCode === 'H' ? 'credit' : 'debit';

        $accountOk = null;
        $contraOk = null;
        if (is_callable($accountExists)) {
            if ($account !== '') {
                $accountOk = (bool) $accountExists($account);
                if ($importCandidate && $accountOk === false) {
                    $hints[] = 'Konto ' . $account . ' fehlt im Kontenrahmen.';
                    $gaps[] = 'account';
                }
            }
            if ($contra !== '') {
                $contraOk = (bool) $accountExists($contra);
                if ($importCandidate && $contraOk === false) {
                    $hints[] = 'Gegenkonto ' . $contra . ' fehlt im Kontenrahmen.';
                    $gaps[] = 'contra';
                }
            }
        }

        $taxKeyKnown = null;
        if ($taxKey !== '') {
            $taxKeyKnown = isset($knownTaxLookup[$taxKey]);
            if ($taxKeyKnown === false) {
                $hints[] = 'BU-/Steuerschlüssel ' . $taxKey . ' ist hier nicht hinterlegt — bitte prüfen.';
            }
        }

        if ($importCandidate && $postingDate === null) {
            $gaps[] = 'posting_date';
            $hints[] = 'Belegdatum unklar.';
        }
        if ($importCandidate && $contra === '') {
            $gaps[] = 'contra';
            $hints[] = 'Gegenkonto fehlt.';
        }

        return [
            'line' => $lineNumber,
            'import_candidate' => $importCandidate,
            'skip_reason' => $skipReason,
            'hints' => $hints,
            'gaps' => array_values(array_unique($gaps)),
            'amount' => $amount !== null ? abs($amount) : null,
            'side' => $sideCode === 'S' || $sideCode === 'H' ? $side : null,
            'side_code' => $sideCode === 'S' || $sideCode === 'H' ? $sideCode : null,
            'currency' => $currency !== '' ? $currency : null,
            'account_number' => $account !== '' ? $account : null,
            'contra_account' => $contra !== '' ? $contra : null,
            'tax_key' => $taxKey !== '' ? $taxKey : null,
            'tax_key_known' => $taxKeyKnown,
            'posting_date' => $postingDate,
            'document_field1' => $doc1 !== '' ? $doc1 : null,
            'document_field2' => $doc2 !== '' ? $doc2 : null,
            'description' => $description !== '' ? $description : null,
            'account_exists' => $accountOk,
            'contra_exists' => $contraOk,
            'source_label' => self::SOURCE_LABEL,
            'raw' => $raw,
        ];
    }

    public static function parseAmount(string $value): ?float
    {
        // EXTF vom Exporter: DE ohne Tausenderpunkt; fremde Dateien können beides haben.
        return VoucherOposCsvParser::parseAmount($value);
    }

    public static function parseDatevLongDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{8}$/', $value) === 1) {
            $dt = DateTime::createFromFormat('!Ymd', $value);
            if ($dt instanceof DateTime) {
                return $dt->format('Y-m-d');
            }
        }

        return VoucherOposCsvParser::parseDate($value);
    }

    public static function resolvePostingDate(string $raw, ?string $periodFrom, ?string $periodTo): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        // ISO / deutsches Datum
        $iso = VoucherOposCsvParser::parseDate($raw);
        if ($iso !== null && !preg_match('/^\d{3,4}$/', $raw)) {
            return $iso;
        }

        // DATEV Kurzdatum TTMM oder TMM
        $digits = preg_replace('/\D/', '', $raw) ?? '';
        if (strlen($digits) === 3) {
            $digits = '0' . $digits;
        }
        if (strlen($digits) === 4) {
            $day = (int) substr($digits, 0, 2);
            $month = (int) substr($digits, 2, 2);
            if ($day < 1 || $day > 31 || $month < 1 || $month > 12) {
                return null;
            }
            $year = null;
            if ($periodFrom !== null && preg_match('/^(\d{4})-/', $periodFrom, $m) === 1) {
                $year = (int) $m[1];
            } elseif ($periodTo !== null && preg_match('/^(\d{4})-/', $periodTo, $m) === 1) {
                $year = (int) $m[1];
            } else {
                $year = (int) date('Y');
            }
            $candidate = sprintf('%04d-%02d-%02d', $year, $month, $day);
            if ($periodFrom !== null && $candidate < $periodFrom && $periodTo !== null) {
                $alt = sprintf('%04d-%02d-%02d', $year + 1, $month, $day);
                if ($alt <= $periodTo) {
                    $candidate = $alt;
                }
            }
            if ($periodTo !== null && $candidate > $periodTo && $periodFrom !== null) {
                $alt = sprintf('%04d-%02d-%02d', $year - 1, $month, $day);
                if ($alt >= $periodFrom) {
                    $candidate = $alt;
                }
            }
            $dt = DateTime::createFromFormat('!Y-m-d', $candidate);
            if ($dt instanceof DateTime) {
                return $dt->format('Y-m-d');
            }
        }

        if (strlen($digits) === 6) {
            // TTMMJJ
            $day = (int) substr($digits, 0, 2);
            $month = (int) substr($digits, 2, 2);
            $yy = (int) substr($digits, 4, 2);
            $year = $yy >= 70 ? 1900 + $yy : 2000 + $yy;
            $dt = DateTime::createFromFormat('!Y-m-d', sprintf('%04d-%02d-%02d', $year, $month, $day));

            return $dt instanceof DateTime ? $dt->format('Y-m-d') : null;
        }

        return $iso;
    }

    /**
     * @param list<string> $warnings
     * @param array<string, mixed>|null $meta
     * @return array<string, mixed>
     */
    private static function emptyResult(
        string $filename,
        string $error,
        string $hash = '',
        ?array $meta = null,
        array $warnings = []
    ): array {
        return [
            'ok' => false,
            'error' => $error,
            'filename' => $filename,
            'content_hash' => $hash,
            'meta' => $meta,
            'warnings' => $warnings,
            'consultant_match' => null,
            'client_match' => null,
            'column_map' => [],
            'rows' => [],
            'stats' => [
                'total' => 0,
                'candidates' => 0,
                'skipped' => 0,
                'sum_soll' => 0.0,
                'sum_haben' => 0.0,
            ],
            'source_label' => self::SOURCE_LABEL,
        ];
    }

    private static function normalizeNewlines(string $content): string
    {
        $content = str_replace("\r\n", "\n", $content);
        $content = str_replace("\r", "\n", $content);

        return trim($content) . "\n";
    }
}
