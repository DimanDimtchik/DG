<?php
declare(strict_types=1);

/**
 * BI5b — Kontakt-Match-Vorschlag für Beleg-Entwürfe (ohne Auto-Anlage / ohne stilles Write).
 *
 * Reihenfolge laut BI5a: USt-IdNr. → exakter Name → Lieferantennummer.
 */
final class VoucherContactMatchService
{
    public const API_ACTION = 'contact_match';

    public const KEY_VAT_ID = 'vat_id';
    public const KEY_NAME = 'name';
    public const KEY_SUPPLIER_NUMBER = 'supplier_number';

    public const HINT_EMPTY = 'Kein passender Kontakt — bitte wählen oder später anlegen.';
    public const HINT_SINGLE = 'Ein Kontakt gefunden — bitte zur Übernahme anklicken.';
    public const HINT_AMBIGUOUS = 'Mehrere Kontakte passen — bitte einen auswählen.';

    /**
     * USt-IdNr.: Leerzeichen/Punkte/Bindestriche weg, Großbuchstaben.
     */
    public static function normalizeVatId(string $raw): string
    {
        $raw = strtoupper(trim($raw));
        $normalized = preg_replace('/[\s.\-]/u', '', $raw);

        return is_string($normalized) ? $normalized : '';
    }

    /**
     * Name: trim, Mehrfach-Leerzeichen → eins, kleingeschrieben (Vergleich case-insensitive).
     */
    public static function normalizeName(string $raw): string
    {
        $raw = trim($raw);
        $collapsed = preg_replace('/\s+/u', ' ', $raw);
        if (!is_string($collapsed) || $collapsed === '') {
            return '';
        }

        return mb_strtolower($collapsed, 'UTF-8');
    }

    public static function normalizeSupplierNumber(string $raw): string
    {
        return trim($raw);
    }

    public static function matchKeyLabel(string $key): string
    {
        return match ($key) {
            self::KEY_VAT_ID => 'USt-IdNr.',
            self::KEY_NAME => 'Name',
            self::KEY_SUPPLIER_NUMBER => 'Lieferantennummer',
            default => 'Treffer',
        };
    }

    /**
     * Picker-Reihenfolge: Firma → Anzeigename → Vor+Nachname.
     *
     * @param array<string, mixed> $row
     */
    public static function contactLabel(array $row): string
    {
        $company = trim((string) ($row['company_name'] ?? ''));
        if ($company !== '') {
            return $company;
        }
        $display = trim((string) ($row['display_name'] ?? ''));
        if ($display !== '') {
            return $display;
        }
        $person = trim(
            trim((string) ($row['first_name'] ?? '')) . ' ' . trim((string) ($row['last_name'] ?? ''))
        );

        return $person;
    }

    /**
     * Reiner Match gegen Kontaktliste (Selftest + DB-Pfad).
     *
     * @param array{vat_id?: string, name?: string, supplier_number?: string} $inputs
     * @param list<array<string, mixed>> $contacts
     * @return array{
     *   items: list<array{id:int,label:string,match_key:string,match_value_preview:string,meta:string}>,
     *   match_key: ?string,
     *   ambiguous: bool,
     *   hint: ?string
     * }
     */
    public static function suggest(array $inputs, array $contacts): array
    {
        $vat = self::normalizeVatId((string) ($inputs['vat_id'] ?? ''));
        $name = self::normalizeName((string) ($inputs['name'] ?? ''));
        $supplierNumber = self::normalizeSupplierNumber((string) ($inputs['supplier_number'] ?? ''));

        if ($vat !== '') {
            $hits = self::filterByVatId($contacts, $vat);
            if ($hits !== []) {
                return self::packResult($hits, self::KEY_VAT_ID);
            }
        }

        if ($name !== '') {
            $hits = self::filterByExactName($contacts, $name);
            if ($hits !== []) {
                return self::packResult($hits, self::KEY_NAME);
            }
        }

        if ($supplierNumber !== '') {
            $hits = self::filterBySupplierNumber($contacts, $supplierNumber);
            if ($hits !== []) {
                return self::packResult($hits, self::KEY_SUPPLIER_NUMBER);
            }
        }

        return [
            'items' => [],
            'match_key' => null,
            'ambiguous' => false,
            'hint' => self::HINT_EMPTY,
        ];
    }

    /**
     * @param array{vat_id?: string, name?: string, supplier_number?: string} $inputs
     * @return array{
     *   items: list<array{id:int,label:string,match_key:string,match_value_preview:string,meta:string}>,
     *   match_key: ?string,
     *   ambiguous: bool,
     *   hint: ?string
     * }
     */
    public static function suggestFromDatabase(array $inputs): array
    {
        if (!Database::isConfigured()) {
            return [
                'items' => [],
                'match_key' => null,
                'ambiguous' => false,
                'hint' => self::HINT_EMPTY,
            ];
        }

        try {
            $stmt = Database::pdo()->query(
                'SELECT id, company_name, display_name, first_name, last_name, vat_id, supplier_number, document_locale
                 FROM dg_contacts
                 ORDER BY id ASC'
            );
        } catch (Throwable) {
            $stmt = Database::pdo()->query(
                'SELECT id, company_name, display_name, first_name, last_name, vat_id, supplier_number
                 FROM dg_contacts
                 ORDER BY id ASC'
            );
        }
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        return self::suggest($inputs, $rows);
    }

    /**
     * @param list<array<string, mixed>> $contacts
     * @return list<array<string, mixed>>
     */
    private static function filterByVatId(array $contacts, string $normalizedVat): array
    {
        $hits = [];
        foreach ($contacts as $row) {
            $candidate = self::normalizeVatId((string) ($row['vat_id'] ?? ''));
            if ($candidate !== '' && $candidate === $normalizedVat) {
                $hits[] = $row;
            }
        }

        return $hits;
    }

    /**
     * @param list<array<string, mixed>> $contacts
     * @return list<array<string, mixed>>
     */
    private static function filterByExactName(array $contacts, string $normalizedName): array
    {
        $hits = [];
        foreach ($contacts as $row) {
            $candidates = [
                self::normalizeName((string) ($row['company_name'] ?? '')),
                self::normalizeName((string) ($row['display_name'] ?? '')),
            ];
            $first = trim((string) ($row['first_name'] ?? ''));
            $last = trim((string) ($row['last_name'] ?? ''));
            if ($first !== '' && $last !== '') {
                $candidates[] = self::normalizeName($first . ' ' . $last);
            }
            foreach ($candidates as $candidate) {
                if ($candidate !== '' && $candidate === $normalizedName) {
                    $hits[] = $row;
                    break;
                }
            }
        }

        return $hits;
    }

    /**
     * @param list<array<string, mixed>> $contacts
     * @return list<array<string, mixed>>
     */
    private static function filterBySupplierNumber(array $contacts, string $number): array
    {
        $hits = [];
        foreach ($contacts as $row) {
            $candidate = self::normalizeSupplierNumber((string) ($row['supplier_number'] ?? ''));
            if ($candidate !== '' && $candidate === $number) {
                $hits[] = $row;
            }
        }

        return $hits;
    }

    /**
     * @param list<array<string, mixed>> $contacts
     * @return array{
     *   items: list<array{id:int,label:string,match_key:string,match_value_preview:string,meta:string}>,
     *   match_key: string,
     *   ambiguous: bool,
     *   hint: string
     * }
     */
    private static function packResult(array $contacts, string $matchKey): array
    {
        $items = [];
        foreach ($contacts as $row) {
            $preview = self::matchValuePreview($row, $matchKey);
            $label = self::contactLabel($row);
            $metaParts = [self::matchKeyLabel($matchKey)];
            if ($preview !== '') {
                $metaParts[] = $preview;
            }
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'label' => $label !== '' ? $label : ('Kontakt #' . (int) ($row['id'] ?? 0)),
                'match_key' => $matchKey,
                'match_value_preview' => $preview,
                'meta' => implode(': ', $metaParts),
            ];
            if (array_key_exists('document_locale', $row)) {
                $items[count($items) - 1]['document_locale'] = DocumentLocale::forContact((string) $row['document_locale']);
            }
        }

        $count = count($items);

        return [
            'items' => $items,
            'match_key' => $matchKey,
            'ambiguous' => $count > 1,
            'hint' => $count > 1 ? self::HINT_AMBIGUOUS : self::HINT_SINGLE,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function matchValuePreview(array $row, string $matchKey): string
    {
        return match ($matchKey) {
            self::KEY_VAT_ID => self::normalizeVatId((string) ($row['vat_id'] ?? '')),
            self::KEY_NAME => self::contactLabel($row),
            self::KEY_SUPPLIER_NUMBER => self::normalizeSupplierNumber((string) ($row['supplier_number'] ?? '')),
            default => '',
        };
    }
}
