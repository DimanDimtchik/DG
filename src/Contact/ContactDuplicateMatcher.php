<?php

declare(strict_types=1);

/**
 * Weiches Doppelgänger-Score + Kandidatensuche für Kontakt-Import (CD2a/CD2b).
 * Score: Pure Functions. Kandidaten: Vorfilter + Cap (DB über ContactRepository oder In-Memory-Pool).
 * Kein Auto-Merge.
 *
 * CD2a-Entscheidungen:
 * - Steuernummer: nur Norm-Gleichheit, kein Fuzzy.
 * - USt-IdNr.: nur Norm-Gleichheit, kein Fuzzy.
 * - Schwellen: stark ≥ 35, mittel ≥ 20 (darunter keine Prüfliste).
 */
final class ContactDuplicateMatcher
{
    public const SCORE_VAT_EXACT = 40;
    public const SCORE_TAX_EXACT = 35;
    public const SCORE_COMPANY_EXACT = 25;
    public const SCORE_COMPANY_FUZZY = 12;
    public const SCORE_PERSON_EXACT = 20;
    public const SCORE_PERSON_FUZZY = 10;
    public const SCORE_PHONE_EXACT = 18;
    public const SCORE_PHONE_SUFFIX = 10;
    public const SCORE_PLZ_CITY_EXACT = 15;
    public const SCORE_PLZ_CITY_FUZZY = 10;
    public const SCORE_STREET_EXACT = 8;
    public const SCORE_STREET_FUZZY = 4;

    /** Ab diesem Score: sehr wahrscheinlich derselbe Partner. */
    public const THRESHOLD_STRONG = 35;

    /** Ab diesem Score: möglicher Treffer → Prüfliste. */
    public const THRESHOLD_MEDIUM = 20;

    /** Fuzzy: relative Ähnlichkeit (1 − Distanz / maxLen). */
    private const FUZZY_MIN_RATIO = 0.82;

    /** Fuzzy: maximale Levenshtein-Distanz (zusätzlich zur Ratio). */
    private const FUZZY_MAX_DISTANCE = 2;

    /** Telefon-Suffix: letzte N Ziffern. */
    private const PHONE_SUFFIX_LEN = 8;

    /** CD2b: max. Soft-Kandidaten vor Score. */
    public const CANDIDATE_CAP = 25;

    /** CD2b: Firmen-Norm-Präfixlänge für Vorfilter-Bucket. */
    public const COMPANY_PREFIX_LEN = 5;

    /**
     * Snapshot-Keys (alle optional, fehlend = '').
     *
     * @var list<string>
     */
    public const SNAPSHOT_KEYS = [
        'vat_id',
        'tax_number',
        'company',
        'person',
        'phone',
        'postal_code',
        'city',
        'street',
        'house_number',
    ];

    /**
     * Baut einen Norm-Snapshot aus Rohfeldern (Hilfsfunktion für Tests/CD2b).
     *
     * Erwartete Rohkeys (optional): vat_id, tax_number, company, first_name,
     * last_name, person (sonst first+last), phone, postal_code, city, street.
     * Straße roh → ContactMatchNormalizer::normalizeStreet → street|house_number.
     *
     * @param array<string, mixed> $raw
     * @return array{
     *   vat_id: string,
     *   tax_number: string,
     *   company: string,
     *   person: string,
     *   phone: string,
     *   postal_code: string,
     *   city: string,
     *   street: string,
     *   house_number: string
     * }
     */
    public static function buildSnapshot(array $raw): array
    {
        $person = trim((string) ($raw['person'] ?? ''));
        if ($person === '') {
            $first = trim((string) ($raw['first_name'] ?? ''));
            $last = trim((string) ($raw['last_name'] ?? ''));
            $person = trim($first . ' ' . $last);
        }

        $streetRaw = trim((string) ($raw['street'] ?? ''));
        $streetNorm = $streetRaw !== '' ? ContactMatchNormalizer::normalizeStreet($streetRaw) : '';
        $street = '';
        $house = '';
        if ($streetNorm !== '') {
            $parts = explode('|', $streetNorm, 2);
            $street = $parts[0] ?? '';
            $house = $parts[1] ?? '';
        }
        if ($house === '' && isset($raw['house_number'])) {
            $houseDigits = preg_replace('/\D+/', '', (string) $raw['house_number']) ?? '';
            $house = $houseDigits;
        }

        return [
            'vat_id' => ContactMatchNormalizer::normalizeVatId((string) ($raw['vat_id'] ?? '')),
            'tax_number' => ContactMatchNormalizer::normalizeTaxNumber((string) ($raw['tax_number'] ?? '')),
            'company' => ContactMatchNormalizer::normalizeCompanyName((string) ($raw['company'] ?? '')),
            'person' => ContactMatchNormalizer::normalizePersonName($person),
            'phone' => ContactMatchNormalizer::normalizePhone((string) ($raw['phone'] ?? '')),
            'postal_code' => ContactMatchNormalizer::normalizePostalCode((string) ($raw['postal_code'] ?? '')),
            'city' => ContactMatchNormalizer::normalizeCity((string) ($raw['city'] ?? '')),
            'street' => $street,
            'house_number' => $house,
        ];
    }

    /**
     * Score zweier Norm-Snapshots.
     *
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     * @return array{
     *   score: int,
     *   reasons: list<array{code: string, points: int}>,
     *   tier: 'strong'|'medium'|'none'
     * }
     */
    public static function score(array $a, array $b): array
    {
        $a = self::normalizeSnapshotShape($a);
        $b = self::normalizeSnapshotShape($b);

        $reasons = [];
        $score = 0;

        // USt / Steuer: nur Norm-Gleichheit (kein Fuzzy).
        if ($a['vat_id'] !== '' && $a['vat_id'] === $b['vat_id']) {
            $score += self::SCORE_VAT_EXACT;
            $reasons[] = ['code' => 'vat_exact', 'points' => self::SCORE_VAT_EXACT];
        }

        if ($a['tax_number'] !== '' && $a['tax_number'] === $b['tax_number']) {
            $score += self::SCORE_TAX_EXACT;
            $reasons[] = ['code' => 'tax_exact', 'points' => self::SCORE_TAX_EXACT];
        }

        $companyHit = self::textSignal($a['company'], $b['company'], self::SCORE_COMPANY_EXACT, self::SCORE_COMPANY_FUZZY, 'company');
        if ($companyHit !== null) {
            $score += $companyHit['points'];
            $reasons[] = $companyHit;
        }

        $personHit = self::textSignal($a['person'], $b['person'], self::SCORE_PERSON_EXACT, self::SCORE_PERSON_FUZZY, 'person');
        if ($personHit !== null) {
            $score += $personHit['points'];
            $reasons[] = $personHit;
        }

        $phoneHit = self::phoneSignal($a['phone'], $b['phone']);
        if ($phoneHit !== null) {
            $score += $phoneHit['points'];
            $reasons[] = $phoneHit;
        }

        $placeHit = self::placeSignal($a, $b);
        if ($placeHit !== null) {
            $score += $placeHit['points'];
            $reasons[] = $placeHit;
        }

        $streetHit = self::streetSignal($a, $b);
        if ($streetHit !== null) {
            $score += $streetHit['points'];
            $reasons[] = $streetHit;
        }

        return [
            'score' => $score,
            'reasons' => $reasons,
            'tier' => self::tierForScore($score),
        ];
    }

    public static function tierForScore(int $score): string
    {
        if ($score >= self::THRESHOLD_STRONG) {
            return 'strong';
        }
        if ($score >= self::THRESHOLD_MEDIUM) {
            return 'medium';
        }

        return 'none';
    }

    /**
     * Bester weicher Treffer ab Mittel-Schwelle (CD3a). Keine DB — Kandidaten kommen von außen (CD2b).
     *
     * @param array<string, mixed> $incomingSnapshot
     * @param list<array{id: int, snapshot: array<string, mixed>}> $candidates
     * @return array{
     *   existing_id: int,
     *   score: int,
     *   reasons: list<array{code: string, points: int}>,
     *   tier: 'strong'|'medium'
     * }|null
     */
    public static function pickBestSoftMatch(array $incomingSnapshot, array $candidates): ?array
    {
        $best = null;
        foreach ($candidates as $cand) {
            $id = (int) ($cand['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $snap = is_array($cand['snapshot'] ?? null) ? $cand['snapshot'] : [];
            $scored = self::score($incomingSnapshot, $snap);
            if ($scored['tier'] === 'none') {
                continue;
            }
            if ($best === null || $scored['score'] > $best['score']) {
                $best = [
                    'existing_id' => $id,
                    'score' => $scored['score'],
                    'reasons' => $scored['reasons'],
                    'tier' => $scored['tier'],
                ];
            }
        }

        return $best;
    }

    /**
     * CD2b: Soft-Kandidaten per Vorfilter + Cap.
     * Ohne Filter-Signal → leere Liste (kein Full-Scan).
     * `$pool === null` → DB über ContactRepository; sonst In-Memory/Fake (Selftest).
     *
     * @param array<string, mixed> $row Rohfelder der Importzeile
     * @param list<Contact|array<string, mixed>>|null $pool
     * @return list<array{id: int, snapshot: array<string, mixed>}>
     */
    public static function findSoftCandidates(array $row, ?array $pool = null, ?int $cap = null): array
    {
        $cap = $cap === null ? self::CANDIDATE_CAP : max(1, min(100, $cap));
        $filters = self::softFiltersFromRow($row);
        if ($filters === []) {
            return [];
        }

        if ($pool === null) {
            $contacts = ContactRepository::findSoftDuplicateCandidates($filters, $cap);
            $out = [];
            foreach ($contacts as $contact) {
                if (!$contact instanceof Contact) {
                    continue;
                }
                $prepared = self::candidateEntryFromContact($contact);
                if ($prepared === null) {
                    continue;
                }
                if (!self::candidateMatchesFilters($prepared['snapshot'], $filters)) {
                    continue;
                }
                $out[$prepared['id']] = $prepared;
                if (count($out) >= $cap) {
                    break;
                }
            }

            return array_values($out);
        }

        $out = [];
        foreach ($pool as $item) {
            $prepared = self::candidateEntryFromPoolItem($item);
            if ($prepared === null) {
                continue;
            }
            if (!self::candidateMatchesFilters($prepared['snapshot'], $filters)) {
                continue;
            }
            $out[$prepared['id']] = $prepared;
            if (count($out) >= $cap) {
                break;
            }
        }

        return array_values($out);
    }

    /**
     * Filter-Signale aus Importzeile (normiert). Leer = kein Soft-Vorfilter.
     *
     * @param array<string, mixed> $row
     * @return array<string, string>
     */
    public static function softFiltersFromRow(array $row): array
    {
        $raw = [
            'vat_id' => $row['vat_id'] ?? '',
            'tax_number' => $row['tax_number'] ?? '',
            'company' => $row['company'] ?? $row['company_name'] ?? '',
            'first_name' => $row['first_name'] ?? '',
            'last_name' => $row['last_name'] ?? '',
            'person' => $row['person'] ?? '',
            'phone' => $row['phone'] ?? $row['phone_1'] ?? '',
            'postal_code' => $row['postal_code'] ?? $row['postal'] ?? $row['address1_postal'] ?? '',
            'city' => $row['city'] ?? $row['address1_city'] ?? '',
            'street' => $row['street'] ?? $row['address1_street'] ?? '',
            'house_number' => $row['house_number'] ?? '',
        ];
        $snap = self::buildSnapshot($raw);
        $filters = [];
        if ($snap['vat_id'] !== '') {
            $filters['vat_id'] = $snap['vat_id'];
        }
        if ($snap['tax_number'] !== '') {
            $filters['tax_number'] = $snap['tax_number'];
        }
        if ($snap['postal_code'] !== '') {
            $filters['postal_code'] = $snap['postal_code'];
        }
        $phoneSuffix = self::phoneSuffix($snap['phone']);
        if ($phoneSuffix !== '') {
            $filters['phone_suffix'] = $phoneSuffix;
        }
        if ($snap['company'] !== '') {
            $prefix = mb_substr($snap['company'], 0, self::COMPANY_PREFIX_LEN);
            if (mb_strlen($prefix) >= 3) {
                $filters['company_prefix'] = $prefix;
            }
        }

        return $filters;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param array<string, string> $filters
     */
    public static function candidateMatchesFilters(array $snapshot, array $filters): bool
    {
        $snapshot = self::normalizeSnapshotShape($snapshot);
        if (isset($filters['vat_id']) && $filters['vat_id'] !== '' && $snapshot['vat_id'] === $filters['vat_id']) {
            return true;
        }
        if (isset($filters['tax_number']) && $filters['tax_number'] !== '' && $snapshot['tax_number'] === $filters['tax_number']) {
            return true;
        }
        if (isset($filters['postal_code']) && $filters['postal_code'] !== '' && $snapshot['postal_code'] === $filters['postal_code']) {
            return true;
        }
        if (isset($filters['phone_suffix']) && $filters['phone_suffix'] !== '') {
            $suffix = self::phoneSuffix($snapshot['phone']);
            if ($suffix !== '' && $suffix === $filters['phone_suffix']) {
                return true;
            }
        }
        if (isset($filters['company_prefix']) && $filters['company_prefix'] !== '' && $snapshot['company'] !== '') {
            if (str_starts_with($snapshot['company'], $filters['company_prefix'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{id: int, snapshot: array<string, mixed>}|null
     */
    private static function candidateEntryFromContact(Contact $contact): ?array
    {
        if ($contact->id <= 0) {
            return null;
        }

        return [
            'id' => $contact->id,
            'snapshot' => self::buildSnapshot([
                'vat_id' => $contact->vatId,
                'tax_number' => $contact->taxNumber,
                'company' => $contact->companyName,
                'first_name' => $contact->firstName,
                'last_name' => $contact->lastName,
                'phone' => $contact->phone1 !== '' ? $contact->phone1 : $contact->phone2,
                'postal_code' => $contact->address1Postal,
                'city' => $contact->address1City,
                'street' => $contact->address1Street,
            ]),
        ];
    }

    /**
     * @param Contact|array<string, mixed> $item
     * @return array{id: int, snapshot: array<string, mixed>}|null
     */
    private static function candidateEntryFromPoolItem(Contact|array $item): ?array
    {
        if ($item instanceof Contact) {
            return self::candidateEntryFromContact($item);
        }
        $id = (int) ($item['id'] ?? $item['existing_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        if (isset($item['snapshot']) && is_array($item['snapshot'])) {
            return [
                'id' => $id,
                'snapshot' => self::normalizeSnapshotShape(
                    self::buildSnapshot($item['snapshot'])
                ),
            ];
        }

        return [
            'id' => $id,
            'snapshot' => self::buildSnapshot([
                'vat_id' => $item['vat_id'] ?? '',
                'tax_number' => $item['tax_number'] ?? '',
                'company' => $item['company'] ?? $item['company_name'] ?? '',
                'first_name' => $item['first_name'] ?? '',
                'last_name' => $item['last_name'] ?? '',
                'person' => $item['person'] ?? '',
                'phone' => $item['phone'] ?? $item['phone_1'] ?? '',
                'postal_code' => $item['postal_code'] ?? $item['postal'] ?? $item['address1_postal'] ?? '',
                'city' => $item['city'] ?? $item['address1_city'] ?? '',
                'street' => $item['street'] ?? $item['address1_street'] ?? '',
                'house_number' => $item['house_number'] ?? '',
            ]),
        ];
    }

    /**
     * @param array<string, mixed> $snap
     * @return array{
     *   vat_id: string,
     *   tax_number: string,
     *   company: string,
     *   person: string,
     *   phone: string,
     *   postal_code: string,
     *   city: string,
     *   street: string,
     *   house_number: string
     * }
     */
    private static function normalizeSnapshotShape(array $snap): array
    {
        $out = [];
        foreach (self::SNAPSHOT_KEYS as $key) {
            $out[$key] = trim((string) ($snap[$key] ?? ''));
        }

        // street darf noch als "strasse|hnr" ankommen
        if ($out['house_number'] === '' && str_contains($out['street'], '|')) {
            $parts = explode('|', $out['street'], 2);
            $out['street'] = $parts[0] ?? '';
            $out['house_number'] = $parts[1] ?? '';
        }

        return $out;
    }

    /**
     * @return array{code: string, points: int}|null
     */
    private static function textSignal(string $a, string $b, int $exactPoints, int $fuzzyPoints, string $prefix): ?array
    {
        if ($a === '' || $b === '') {
            return null;
        }
        if ($a === $b) {
            return ['code' => $prefix . '_exact', 'points' => $exactPoints];
        }
        if (self::isFuzzyMatch($a, $b)) {
            return ['code' => $prefix . '_fuzzy', 'points' => $fuzzyPoints];
        }

        return null;
    }

    /**
     * @return array{code: string, points: int}|null
     */
    private static function phoneSignal(string $a, string $b): ?array
    {
        if ($a === '' || $b === '') {
            return null;
        }
        if ($a === $b) {
            return ['code' => 'phone_exact', 'points' => self::SCORE_PHONE_EXACT];
        }

        $suffixA = self::phoneSuffix($a);
        $suffixB = self::phoneSuffix($b);
        if ($suffixA !== '' && $suffixA === $suffixB) {
            return ['code' => 'phone_suffix', 'points' => self::SCORE_PHONE_SUFFIX];
        }

        return null;
    }

    private static function phoneSuffix(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) < self::PHONE_SUFFIX_LEN) {
            return '';
        }

        return substr($digits, -self::PHONE_SUFFIX_LEN);
    }

    /**
     * @param array{postal_code: string, city: string} $a
     * @param array{postal_code: string, city: string} $b
     * @return array{code: string, points: int}|null
     */
    private static function placeSignal(array $a, array $b): ?array
    {
        if ($a['postal_code'] === '' || $b['postal_code'] === '' || $a['postal_code'] !== $b['postal_code']) {
            return null;
        }
        if ($a['city'] === '' || $b['city'] === '') {
            return null;
        }
        if ($a['city'] === $b['city']) {
            return ['code' => 'plz_city_exact', 'points' => self::SCORE_PLZ_CITY_EXACT];
        }
        if (self::isFuzzyMatch($a['city'], $b['city'])) {
            return ['code' => 'plz_city_fuzzy', 'points' => self::SCORE_PLZ_CITY_FUZZY];
        }

        return null;
    }

    /**
     * Straße fuzzy nur wenn Hausnummer exakt (oder beide ohne Hnr).
     *
     * @param array{street: string, house_number: string} $a
     * @param array{street: string, house_number: string} $b
     * @return array{code: string, points: int}|null
     */
    private static function streetSignal(array $a, array $b): ?array
    {
        if ($a['street'] === '' || $b['street'] === '') {
            return null;
        }

        $houseOk = ($a['house_number'] === $b['house_number']);
        if (!$houseOk) {
            return null;
        }

        if ($a['street'] === $b['street']) {
            return ['code' => 'street_exact', 'points' => self::SCORE_STREET_EXACT];
        }
        if (self::isFuzzyMatch($a['street'], $b['street'])) {
            return ['code' => 'street_fuzzy', 'points' => self::SCORE_STREET_FUZZY];
        }

        return null;
    }

    private static function isFuzzyMatch(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }

        $lenA = strlen($a);
        $lenB = strlen($b);
        $maxLen = max($lenA, $lenB);
        if ($maxLen === 0 || $maxLen > 255) {
            return false;
        }

        // Länge stark abweichend → kein Fuzzy
        if (abs($lenA - $lenB) > self::FUZZY_MAX_DISTANCE) {
            return false;
        }

        $distance = levenshtein($a, $b);
        if ($distance < 0 || $distance > self::FUZZY_MAX_DISTANCE) {
            return false;
        }

        $ratio = 1.0 - ($distance / $maxLen);

        return $ratio >= self::FUZZY_MIN_RATIO;
    }
}
