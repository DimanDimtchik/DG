<?php

declare(strict_types=1);

/**
 * Soft-Match Staging (CD3b), Prüfliste (CD4a), Speichern (CD5a).
 * Weiche Treffer werden nie still zusammengeführt — nur Review, dann explizit speichern.
 * Persistenz: JSON unter storage/contact-import/ (Session nur Datei-Zeiger).
 */
final class ContactImportSoftMatch
{
    /** Session-Zeiger auf Staging-JSON-Datei (kein Payload in der Session). */
    public const SESSION_KEY = 'dg_contact_import_soft_match';

    public const STAGING_KIND = 'soft-match';

    /**
     * @param array{
     *   proposals: list<array<string, mixed>>,
     *   created_at: string,
     *   source?: string
     * } $staging
     */
    public static function storeStaging(array $staging): void
    {
        ContactImportStagingStore::store(self::SESSION_KEY, self::STAGING_KIND, $staging);
    }

    public static function clearStaging(): void
    {
        ContactImportStagingStore::clear(self::SESSION_KEY);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function getStaging(): ?array
    {
        return ContactImportStagingStore::load(self::SESSION_KEY);
    }

    /**
     * Offene Soft-Match-Zeilen für CD4-Review-UI.
     *
     * @param array<string, mixed>|null $staging
     * @return list<array<string, mixed>>
     */
    public static function reviewRows(?array $staging = null): array
    {
        $staging ??= self::getStaging();
        if ($staging === null) {
            return [];
        }

        $out = [];
        foreach ($staging['proposals'] ?? [] as $proposal) {
            if (!is_array($proposal) || !empty($proposal['skipped'])) {
                continue;
            }
            if (!empty($proposal['soft_decision'])) {
                continue;
            }
            $soft = self::normalizeSoftMatch($proposal['soft_match'] ?? null);
            if ($soft === null) {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            if ($row < 1) {
                continue;
            }
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $displayName = trim((string) ($proposal['display_name'] ?? $payload['display_name'] ?? ''));
            $existingId = $soft['existing_id'];
            $tier = (string) $soft['tier'];
            $out[] = [
                'row' => $row,
                'display_name' => $displayName,
                'import_company' => trim((string) ($payload['company_name'] ?? '')),
                'import_email' => trim((string) ($payload['email'] ?? '')),
                'import_city' => trim((string) ($payload['address1_city'] ?? '')),
                'existing_id' => $existingId,
                'existing_label' => self::existingContactLabel($existingId),
                'tier' => $tier,
                'tier_label' => self::tierLabel($tier),
                'default_decision' => $tier === 'strong' ? 'assign' : 'create',
                'score' => $soft['score'],
                'reasons' => $soft['reasons'],
                'reason_labels' => self::reasonLabels($soft['reasons']),
                'match_kind' => 'soft',
            ];
        }

        return $out;
    }

    /**
     * Entscheidungen Zuordnen / Neu / Überspringen in Staging speichern (noch kein Kontakt speichern).
     *
     * @param array<string, mixed> $staging
     * @param array<string|int, mixed> $posted soft_row[Zeile][decision]
     * @return array{
     *   staging: array<string, mixed>,
     *   decided: int,
     *   pending: int,
     *   assigned: int,
     *   created: int,
     *   skipped: int
     * }
     */
    public static function applySoftDecisions(array $staging, array $posted): array
    {
        $proposals = is_array($staging['proposals'] ?? null) ? $staging['proposals'] : [];
        /** @var array<int, string> $decisions */
        $decisions = [];
        foreach ($posted as $rowKey => $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $row = max(0, (int) $rowKey);
            if ($row < 1) {
                continue;
            }
            $decision = strtolower(trim((string) ($raw['decision'] ?? '')));
            if (!in_array($decision, ['assign', 'create', 'skip'], true)) {
                continue;
            }
            $decisions[$row] = $decision;
        }

        $decided = 0;
        $assigned = 0;
        $created = 0;
        $skipped = 0;
        foreach ($proposals as $idx => $proposal) {
            if (!is_array($proposal) || !empty($proposal['skipped']) || !empty($proposal['soft_decision'])) {
                continue;
            }
            $soft = self::normalizeSoftMatch($proposal['soft_match'] ?? null);
            if ($soft === null) {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            if ($row < 1 || !isset($decisions[$row])) {
                continue;
            }
            $decision = $decisions[$row];
            $proposal['soft_decision'] = $decision;
            if ($decision === 'skip') {
                $proposal['skipped'] = true;
                $skipped++;
            } elseif ($decision === 'assign') {
                $proposal['existing_id'] = $soft['existing_id'];
                $assigned++;
            } else {
                // create: als neu vormerken, existing_id bleibt null
                $proposal['existing_id'] = null;
                $created++;
            }
            $proposals[$idx] = $proposal;
            $decided++;
        }

        $staging['proposals'] = $proposals;
        $pending = count(self::reviewRows($staging));

        return [
            'staging' => $staging,
            'decided' => $decided,
            'pending' => $pending,
            'assigned' => $assigned,
            'created' => $created,
            'skipped' => $skipped,
        ];
    }

    /**
     * @param array<string|int, mixed> $posted
     * @return array{decided: int, pending: int, assigned: int, created: int, skipped: int}|null
     */
    public static function resolveSoftFromPost(array $posted): ?array
    {
        $staging = self::getStaging();
        if ($staging === null) {
            return null;
        }
        $result = self::applySoftDecisions($staging, $posted);
        self::storeStaging($result['staging']);

        return [
            'decided' => $result['decided'],
            'pending' => $result['pending'],
            'assigned' => $result['assigned'],
            'created' => $result['created'],
            'skipped' => $result['skipped'],
        ];
    }

    /**
     * Offene Soft-Zeilen? Dann noch kein Speichern (CD5a).
     */
    public static function hasPendingReview(?array $staging = null): bool
    {
        return self::reviewRows($staging) !== [];
    }

    /**
     * Entschiedene Soft-Vorschläge, die noch nicht angewandt wurden.
     *
     * @param array<string, mixed>|null $staging
     * @return list<array<string, mixed>>
     */
    public static function decidedProposals(?array $staging = null): array
    {
        $staging ??= self::getStaging();
        if ($staging === null) {
            return [];
        }
        $out = [];
        foreach ($staging['proposals'] ?? [] as $proposal) {
            if (!is_array($proposal)) {
                continue;
            }
            if (!empty($proposal['soft_applied'])) {
                continue;
            }
            $decision = strtolower(trim((string) ($proposal['soft_decision'] ?? '')));
            if (!in_array($decision, ['assign', 'create', 'skip'], true)) {
                continue;
            }
            $out[] = $proposal;
        }

        return $out;
    }

    /**
     * CD5a: Entschiedene Soft-Treffer speichern (Zuordnen / Neu / Skip).
     * Voraussetzung: keine offenen Review-Zeilen.
     *
     * @return array{
     *   ok: bool,
     *   message: string,
     *   assigned: int,
     *   created: int,
     *   skipped: int,
     *   errors: list<string>
     * }|null null = kein Staging
     */
    public static function commitStaging(): ?array
    {
        $staging = self::getStaging();
        if ($staging === null) {
            return null;
        }
        if (self::hasPendingReview($staging)) {
            return [
                'ok' => false,
                'message' => 'Bitte zuerst alle ähnlichen Kontakte entscheiden.',
                'assigned' => 0,
                'created' => 0,
                'skipped' => 0,
                'errors' => [],
            ];
        }

        $onDuplicate = (string) ($staging['on_duplicate'] ?? 'update_empty');
        if (!in_array($onDuplicate, ['skip', 'update_empty', 'update_all'], true)) {
            $onDuplicate = 'update_empty';
        }
        // Soft-Zuordnen: skip am Import bedeutet trotzdem Merge der gewählten ID (update_empty).
        $overwrite = $onDuplicate === 'update_all';

        $assigned = 0;
        $created = 0;
        $skipped = 0;
        $errors = [];
        $proposals = is_array($staging['proposals'] ?? null) ? $staging['proposals'] : [];

        foreach ($proposals as $idx => $proposal) {
            if (!is_array($proposal) || !empty($proposal['soft_applied'])) {
                continue;
            }
            $decision = strtolower(trim((string) ($proposal['soft_decision'] ?? '')));
            if ($decision === '') {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];

            try {
                if ($decision === 'skip') {
                    $proposal['skipped'] = true;
                    $proposal['soft_applied'] = true;
                    $proposals[$idx] = $proposal;
                    $skipped++;
                    continue;
                }

                if ($decision === 'assign') {
                    $existingId = (int) ($proposal['existing_id'] ?? 0);
                    if ($existingId < 1) {
                        $soft = self::normalizeSoftMatch($proposal['soft_match'] ?? null);
                        $existingId = $soft['existing_id'] ?? 0;
                    }
                    if ($existingId < 1) {
                        throw new RuntimeException('Kein Treffer-Kontakt für Zuordnung.');
                    }
                    $existing = ContactRepository::findById($existingId);
                    if ($existing === null) {
                        throw new RuntimeException('Treffer-Kontakt #' . $existingId . ' nicht gefunden.');
                    }
                    $form = ContactRepository::toForm($existing);
                    $merged = InstallContactImporter::mergeIncoming($form, $payload, $overwrite);
                    $merged['login'] = $existing->login;
                    $contactId = ContactRepository::save($merged, $existing->id);
                    if (!empty($proposal['create_calendar']) && ContactRepository::isStaffContactRole((string) ($merged['contact_role'] ?? ''))) {
                        InstallContactImporter::ensureCalendarStaff(
                            $contactId,
                            (string) ($proposal['display_name'] ?? $merged['display_name'] ?? ''),
                            (int) ($proposal['calendar_area_id'] ?? 0)
                        );
                    }
                    $proposal['existing_id'] = $existingId;
                    $proposal['soft_applied'] = true;
                    $proposals[$idx] = $proposal;
                    $assigned++;
                    continue;
                }

                if ($decision === 'create') {
                    $login = trim((string) ($payload['login'] ?? ''));
                    if ($login === '' || ContactRepository::loginExists($login)) {
                        $loginBase = $login !== '' ? $login
                            : (trim((string) ($payload['email'] ?? '')) !== ''
                                ? (string) $payload['email']
                                : (string) ($proposal['display_name'] ?? 'kontakt'));
                        $login = InstallCsvHelper::uniqueLogin(
                            $loginBase,
                            static fn (string $candidate): bool => ContactRepository::loginExists($candidate)
                        );
                    }
                    $payload['login'] = $login;
                    $contactId = ContactRepository::save($payload);
                    if (!empty($proposal['create_calendar']) && ContactRepository::isStaffContactRole((string) ($payload['contact_role'] ?? ''))) {
                        InstallContactImporter::ensureCalendarStaff(
                            $contactId,
                            (string) ($proposal['display_name'] ?? $payload['display_name'] ?? ''),
                            (int) ($proposal['calendar_area_id'] ?? 0)
                        );
                    }
                    $proposal['existing_id'] = null;
                    $proposal['soft_applied'] = true;
                    $proposal['created_id'] = $contactId;
                    $proposals[$idx] = $proposal;
                    $created++;
                }
            } catch (Throwable $e) {
                $errors[] = 'Zeile ' . ($row > 0 ? (string) $row : '?') . ': ' . $e->getMessage();
            }
        }

        $staging['proposals'] = $proposals;
        self::syncDecisionsIntoSonstiges($staging);

        $unapplied = self::decidedProposals($staging);
        if ($unapplied === [] && $errors === []) {
            self::clearStaging();
        } else {
            self::storeStaging($staging);
        }

        $ok = $errors === [];
        $parts = [];
        if ($assigned > 0) {
            $parts[] = $assigned . ' zugeordnet';
        }
        if ($created > 0) {
            $parts[] = $created . ' neu angelegt';
        }
        if ($skipped > 0) {
            $parts[] = $skipped . ' übersprungen';
        }
        $message = $ok
            ? ('Ähnliche Kontakte gespeichert'
                . ($parts !== [] ? (': ' . implode(', ', $parts)) : '')
                . '.')
            : ('Speichern teilweise fehlgeschlagen'
                . ($parts !== [] ? (' (' . implode(', ', $parts) . ')') : '')
                . '.');

        return [
            'ok' => $ok,
            'message' => $message,
            'assigned' => $assigned,
            'created' => $created,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * Soft-Entscheidungen in Sonstiges-Staging spiegeln (falls vorhanden).
     *
     * @param array<string, mixed> $softStaging
     */
    private static function syncDecisionsIntoSonstiges(array $softStaging): void
    {
        if (!class_exists('ContactImportSonstigesNumbers')) {
            return;
        }
        $sonstiges = ContactImportSonstigesNumbers::getStaging();
        if ($sonstiges === null) {
            return;
        }
        $byRow = [];
        foreach ($softStaging['proposals'] ?? [] as $proposal) {
            if (!is_array($proposal) || empty($proposal['from_sonstiges'])) {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            if ($row > 0) {
                $byRow[$row] = $proposal;
            }
        }
        if ($byRow === []) {
            return;
        }
        $proposals = is_array($sonstiges['proposals'] ?? null) ? $sonstiges['proposals'] : [];
        foreach ($proposals as $idx => $proposal) {
            if (!is_array($proposal)) {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            if ($row < 1 || !isset($byRow[$row])) {
                continue;
            }
            $soft = $byRow[$row];
            $proposal['soft_decision'] = $soft['soft_decision'] ?? null;
            $proposal['soft_match'] = $soft['soft_match'] ?? ($proposal['soft_match'] ?? null);
            if (!empty($soft['skipped'])) {
                $proposal['skipped'] = true;
            }
            if (array_key_exists('existing_id', $soft)) {
                $proposal['existing_id'] = $soft['existing_id'];
            }
            if (!empty($soft['soft_applied'])) {
                $proposal['soft_applied'] = true;
            }
            if (isset($soft['created_id'])) {
                $proposal['created_id'] = $soft['created_id'];
            }
            $proposals[$idx] = $proposal;
        }
        $sonstiges['proposals'] = $proposals;
        ContactImportSonstigesNumbers::storeStaging($sonstiges);
    }

    public static function tierLabel(string $tier): string
    {
        return match ($tier) {
            'strong' => 'sehr ähnlich',
            'medium' => 'möglich',
            default => 'ungeklärt',
        };
    }

    /**
     * @param list<array{code: string, points?: int}> $reasons
     * @return list<string>
     */
    public static function reasonLabels(array $reasons): array
    {
        $labels = [];
        foreach ($reasons as $reason) {
            if (!is_array($reason)) {
                continue;
            }
            $label = self::reasonLabel((string) ($reason['code'] ?? ''));
            if ($label !== '' && !in_array($label, $labels, true)) {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    public static function reasonLabel(string $code): string
    {
        return match ($code) {
            'vat_exact' => 'USt-IdNr. gleich',
            'tax_exact' => 'Steuernummer gleich',
            'company_exact', 'company_fuzzy' => 'Firma ähnlich',
            'person_exact', 'person_fuzzy' => 'Name ähnlich',
            'phone_exact', 'phone_suffix' => 'Telefon ähnlich',
            'plz_city_exact', 'plz_city_fuzzy' => 'PLZ/Ort ähnlich',
            'street_exact', 'street_fuzzy' => 'Straße ähnlich',
            default => '',
        };
    }

    private static function existingContactLabel(int $id): string
    {
        if ($id <= 0 || !class_exists('Database') || !Database::isConfigured()) {
            return '#' . $id;
        }
        try {
            $contact = ContactRepository::findById($id);
        } catch (Throwable) {
            return '#' . $id;
        }
        if ($contact === null) {
            return '#' . $id;
        }
        $label = trim($contact->listLabel());

        return $label !== '' ? ($label . ' (#' . $id . ')') : ('#' . $id);
    }

    /**
     * Soft-Match-Block für Proposal/Staging (CD3b).
     *
     * @param array{
     *   existing_id: int,
     *   score: int|null,
     *   reasons: list<array{code: string, points?: int}>,
     *   match_kind: string
     * } $match
     * @return array{
     *   existing_id: int,
     *   score: int|null,
     *   reasons: list<array{code: string, points?: int}>,
     *   match_kind: 'soft',
     *   tier: string
     * }|null
     */
    public static function proposalFlagFromMatch(array $match): ?array
    {
        if (($match['match_kind'] ?? '') !== 'soft') {
            return null;
        }
        $id = (int) ($match['existing_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        $score = $match['score'] ?? null;
        $scoreInt = is_int($score) ? $score : (is_numeric($score) ? (int) $score : null);
        $tier = is_int($scoreInt)
            ? ContactDuplicateMatcher::tierForScore($scoreInt)
            : 'medium';
        if ($tier === 'none') {
            return null;
        }
        $reasons = [];
        foreach ($match['reasons'] ?? [] as $reason) {
            if (!is_array($reason)) {
                continue;
            }
            $code = trim((string) ($reason['code'] ?? ''));
            if ($code === '') {
                continue;
            }
            $entry = ['code' => $code];
            if (isset($reason['points'])) {
                $entry['points'] = (int) $reason['points'];
            }
            $reasons[] = $entry;
        }

        return [
            'existing_id' => $id,
            'score' => $scoreInt,
            'reasons' => $reasons,
            'match_kind' => 'soft',
            'tier' => $tier,
        ];
    }

    /**
     * @param mixed $raw
     * @return array{
     *   existing_id: int,
     *   score: int|null,
     *   reasons: list<array{code: string, points?: int}>,
     *   match_kind: 'soft',
     *   tier: string
     * }|null
     */
    public static function normalizeSoftMatch(mixed $raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }

        return self::proposalFlagFromMatch(array_merge($raw, [
            'match_kind' => (string) ($raw['match_kind'] ?? 'soft'),
        ]));
    }

    /**
     * Nur harte Treffer dürfen on_duplicate auto-anwenden.
     *
     * @param array<string, mixed>|null $matchResult
     */
    public static function allowsAutoApply(?array $matchResult): bool
    {
        return $matchResult !== null && ($matchResult['match_kind'] ?? '') === 'hard';
    }
}
