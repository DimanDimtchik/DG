<?php
declare(strict_types=1);

/**
 * Lesende Pflichtnachweis-Lücken einer CRM-Instanz (Firmen-Nachweise / Ist-Bescheid).
 *
 * Kein Upload, kein Speichern — nur Auswertung Katalog + vorhandener Nachweise.
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB5
 * @see docs/FIRMEN-NACHWEIS-MATRIX.md
 */
final class KdvInstanceProofGapService
{
    /**
     * Lücken aus Katalog + Menge vorhandener Nachweis-Keys (Selftest/Fixture/API).
     *
     * @param array<string, array{label?: string, level?: string}> $catalog wie CompanyProofStorage::catalog()
     * @param list<string>|array<string, mixed> $presentKeys Keys mit aktivem Nachweis (Liste oder Map)
     * @param array{method?: string, has_bescheid?: bool}|null $vatRegime optional Ist-Versteuerung
     * @return list<array{key: string, label: string, message: string}>
     */
    public static function gapsFromCatalog(array $catalog, array $presentKeys, ?array $vatRegime = null): array
    {
        $present = [];
        foreach ($presentKeys as $k => $v) {
            if (is_int($k) || ctype_digit((string) $k)) {
                $key = trim((string) $v);
            } else {
                $key = trim((string) $k);
            }
            if ($key !== '') {
                $present[$key] = true;
            }
        }

        $gaps = [];
        $seen = [];

        foreach ($catalog as $key => $meta) {
            $key = trim((string) $key);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            if (!is_array($meta)) {
                continue;
            }
            $level = strtolower(trim((string) ($meta['level'] ?? '')));
            // Optional laut Matrix nicht als Betreiber-Pflichtnachweis melden
            if ($level === 'optional') {
                continue;
            }
            if (isset($present[$key])) {
                continue;
            }
            $label = trim((string) ($meta['label'] ?? $key));
            if ($label === '') {
                $label = $key;
            }
            $gaps[] = self::row($key, $label);
            $seen[$key] = true;
        }

        if (is_array($vatRegime)) {
            $method = strtolower(trim((string) ($vatRegime['method'] ?? '')));
            $hasBescheid = !empty($vatRegime['has_bescheid']);
            if ($method === 'ist' && !$hasBescheid && !isset($seen['vat_ist_bescheid'])) {
                $gaps[] = self::row('vat_ist_bescheid', 'FA-Bescheid Ist-Versteuerung');
                $seen['vat_ist_bescheid'] = true;
            }
        }

        return $gaps;
    }

    /**
     * Lücken der aktuellen (lokalen) Instanz — nur lesen.
     *
     * @return list<array{key: string, label: string, message: string}>
     */
    public static function gapsFromLocalSettings(): array
    {
        $catalog = class_exists('CompanyProofStorage')
            ? CompanyProofStorage::catalog()
            : self::fallbackCatalog();

        $presentKeys = [];
        if (class_exists('CompanyProofStorage') && Database::isConfigured()) {
            foreach (array_keys(CompanyProofStorage::activeByKey()) as $key) {
                $presentKeys[] = (string) $key;
            }
        }

        $vatRegime = null;
        if (class_exists('VatTaxationSettings') && Database::isConfigured()) {
            $today = date('Y-m-d');
            if (VatTaxationSettings::isIstOn($today)) {
                $regime = VatTaxationSettings::regimeOn($today);
                $hasFile = trim((string) ($regime['file_stored_name'] ?? '')) !== '';
                $vatRegime = [
                    'method' => 'ist',
                    'has_bescheid' => $hasFile,
                ];
            }
        }

        return self::gapsFromCatalog($catalog, $presentKeys, $vatRegime);
    }

    /**
     * Minimal-Katalog für Selftests ohne CompanyProofStorage.
     *
     * @return array<string, array{label: string, level: string}>
     */
    public static function fallbackCatalog(): array
    {
        return [
            'trade_register' => [
                'label' => 'Handelsregisterauszug',
                'level' => 'recommended',
            ],
        ];
    }

    /**
     * @return array{key: string, label: string, message: string}
     */
    private static function row(string $key, string $label): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'message' => $label . ' fehlt',
        ];
    }
}
