<?php
declare(strict_types=1);

/**
 * Lesende Pflichtfeld-Lücken einer CRM-Instanz (Firmenstammdaten / Briefkopf).
 *
 * Kein Speichern in Settings/DB — nur Auswertung eines Snapshots oder der lokalen Settings.
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB4
 */
final class KdvInstanceFieldGapService
{
    /**
     * Zusätzliche Kernfelder, die Betreiber-Support immer sehen soll
     * (unabhängig von der Briefkopf-Rechtsform-Matrix).
     *
     * @var list<array{key: string, label: string}>
     */
    private const CORE_FIELDS = [
        ['key' => 'tax_number', 'label' => 'Steuernummer'],
    ];

    /**
     * Lücken aus einem Firmen-Snapshot (Selftest/Fixture/API).
     *
     * @param array<string, mixed> $party wie LetterheadSettings::resolvedCompany()
     * @return list<array{key: string, label: string, message: string}>
     */
    public static function gapsFromParty(array $party): array
    {
        $gaps = [];
        $seen = [];

        $companyType = strtolower(trim((string) ($party['company_type'] ?? '')));
        if (class_exists('LetterheadSettings')) {
            foreach (LetterheadSettings::mandatoryFieldsForType($companyType) as $field) {
                $key = (string) ($field['key'] ?? '');
                if ($key === '' || isset($seen[$key])) {
                    continue;
                }
                $value = trim((string) ($party[$key] ?? ''));
                if ($value !== '') {
                    continue;
                }
                $label = trim((string) ($field['label'] ?? $key));
                if ($label === '') {
                    $label = $key;
                }
                $gaps[] = self::row($key, $label);
                $seen[$key] = true;
            }
        }

        foreach (self::CORE_FIELDS as $field) {
            $key = $field['key'];
            if (isset($seen[$key])) {
                continue;
            }
            $value = trim((string) ($party[$key] ?? ''));
            if ($value !== '') {
                continue;
            }
            $gaps[] = self::row($key, $field['label']);
            $seen[$key] = true;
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
        if (!class_exists('LetterheadSettings')) {
            return self::gapsFromParty(['tax_number' => '']);
        }

        return self::gapsFromParty(LetterheadSettings::resolvedCompany());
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
