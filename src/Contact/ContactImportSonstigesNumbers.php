<?php
declare(strict_types=1);

/**
 * CI2–CI5 / CI7: Nummern-Logik, Remap-, Konflikt- und Mitarbeiter-Review für Kontakt-Import „Sonstiges“.
 * Beide Nummern (Kunde + Lieferant); fehlend → Kreis; Format-fremd → eigene Nr. + Alt merken.
 * Staging: dauerhaft in Instanz-`storage/` (überlebt Session/PC).
 * CI3: Remap Alt→Neu · CI4: Nummernkonflikt · CI5: Mitarbeiter-Verdacht (MA vs. Geschäftspartner).
 * CI7: Datei-Persistenz + Menü-Hinweis (gelbes Quadrat), solange Staging offen.
 * CI8: Finales ContactRepository::save nach abgeschlossenen Reviews (+ Nummernkreis/Kalender).
 *
 * Alt-Werte: an contact_note anhängen (nicht supplier_customer_number —
 * das Feld bedeutet „unsere Kontonummer beim Lieferanten“).
 */
final class ContactImportSonstigesNumbers
{

    /**
     * Import-Modus für Nummern-/Verdachtslogik (kein CRM-Rollen-Slug).
     */
    public static function normalizeImportMode(string $roleOrMode): string
    {
        if (self::isMode($roleOrMode)) {
            return self::MODE;
        }
        $v = mb_strtolower(trim($roleOrMode), 'UTF-8');
        $v = str_replace([' ', '-'], ['_', '_'], $v);

        return match ($v) {
            'mitarbeiter', 'eigenmitarbeiter', 'dg_eigenmitarbeiter', 'employee', 'staff',
            'administrator', 'admin' => 'mitarbeiter',
            'lieferant', 'supplier' => 'lieferant',
            default => 'kunde',
        };
    }


    /**
     * Eine Nummer: leer → Kreis; Format-fremd → neue Nr. + Remap/Notiz.
     *
     * @param 'customer'|'supplier' $kind
     * @param array<string, mixed> $document
     * @param callable(): string $next
     * @return array{
     *   number: string,
     *   remaps: list<array{kind: 'customer'|'supplier', alt: string, neu: string}>,
     *   note_append: string,
     *   allocated: bool
     * }
     */
    public static function resolveOne(string $kind, string $fromFile, array $document, callable $next): array
    {
        $kind = $kind === 'supplier' ? 'supplier' : 'customer';
        $fromFile = trim($fromFile);
        $notePrefix = $kind === 'supplier' ? 'Import Alt-LiefNr: ' : 'Import Alt-KdNr: ';

        if ($fromFile === '') {
            return [
                'number' => trim($next()),
                'remaps' => [],
                'note_append' => '',
                'allocated' => true,
            ];
        }
        if (!self::matchesFormat($fromFile, $document)) {
            $neu = trim($next());

            return [
                'number' => $neu,
                'remaps' => [['kind' => $kind, 'alt' => $fromFile, 'neu' => $neu]],
                'note_append' => $notePrefix . $fromFile,
                'allocated' => true,
            ];
        }

        return [
            'number' => $fromFile,
            'remaps' => [],
            'note_append' => '',
            'allocated' => false,
        ];
    }


    /**
     * Nummern je Import-Modus (CV1).
     * Sonstiges + Lieferant: beide Nummern. Kunde/Mitarbeiter: Kunden-/MA-Nr.; LiefNr nur wenn in Datei.
     *
     * @param callable(): string $nextCustomer
     * @param callable(): string $nextSupplier
     * @return array{
     *   customer_number: string,
     *   supplier_number: string,
     *   remaps: list<array{kind: 'customer'|'supplier', alt: string, neu: string}>,
     *   note_append: string,
     *   allocated_customer: bool,
     *   allocated_supplier: bool
     * }
     */
    public static function resolveForMode(
        string $mode,
        string $customerFromFile,
        string $supplierFromFile,
        array $customerDocument,
        array $supplierDocument,
        callable $nextCustomer,
        callable $nextSupplier
    ): array {
        $mode = self::normalizeImportMode($mode);
        if ($mode === self::MODE || $mode === 'lieferant') {
            return self::resolveBoth(
                $customerFromFile,
                $supplierFromFile,
                $customerDocument,
                $supplierDocument,
                $nextCustomer,
                $nextSupplier
            );
        }

        $customer = self::resolveOne('customer', $customerFromFile, $customerDocument, $nextCustomer);
        $remaps = $customer['remaps'];
        $notes = [];
        if ($customer['note_append'] !== '') {
            $notes[] = $customer['note_append'];
        }
        $supplierNumber = trim($supplierFromFile);
        $allocatedSupplier = false;
        if ($supplierNumber !== '') {
            $supplier = self::resolveOne('supplier', $supplierFromFile, $supplierDocument, $nextSupplier);
            $supplierNumber = $supplier['number'];
            $allocatedSupplier = $supplier['allocated'];
            foreach ($supplier['remaps'] as $remap) {
                $remaps[] = $remap;
            }
            if ($supplier['note_append'] !== '') {
                $notes[] = $supplier['note_append'];
            }
        }

        return [
            'customer_number' => $customer['number'],
            'supplier_number' => $supplierNumber,
            'remaps' => $remaps,
            'note_append' => implode("\n", $notes),
            'allocated_customer' => $customer['allocated'],
            'allocated_supplier' => $allocatedSupplier,
        ];
    }


    /**
     * Offene Review-Schritte (Remap / Konflikt / MA-Verdacht / Identität).
     */
    public static function hasOpenReviews(?array $staging = null): bool
    {
        return self::remapReviewRows($staging) !== []
            || self::conflictReviewRows($staging) !== []
            || self::staffSuspectReviewRows($staging) !== []
            || self::identityReviewRows($staging) !== [];
    }


    /**
     * CV5: Steuernummer für Vergleich (nur Ziffern).
     */
    public static function normalizeTaxNumberForCompare(string $tax): string
    {
        return preg_replace('/\D+/', '', trim($tax)) ?? '';
    }


    /**
     * CV5: Name für Vergleich (Kleinbuchstaben, Umlaute, ohne Sonderzeichen).
     */
    public static function normalizeNameForCompare(string $name): string
    {
        $name = trim(mb_strtolower($name, 'UTF-8'));
        if ($name === '') {
            return '';
        }
        $map = [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a',
            'è' => 'e', 'é' => 'e', 'ê' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u',
        ];
        $name = strtr($name, $map);
        $name = preg_replace('/[^a-z0-9]+/u', ' ', $name) ?? $name;
        $name = preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name);

        return $name;
    }


    /**
     * CV5: Anzeigename aus Identitätsfeldern.
     *
     * @param array<string, mixed> $identity
     */
    public static function identityDisplayLabel(array $identity): string
    {
        $display = trim((string) ($identity['display_name'] ?? ''));
        if ($display !== '') {
            return $display;
        }
        $company = trim((string) ($identity['company_name'] ?? ''));
        if ($company !== '') {
            return $company;
        }

        return trim(
            trim((string) ($identity['first_name'] ?? ''))
            . ' '
            . trim((string) ($identity['last_name'] ?? ''))
        );
    }


    /**
     * CV5: stark abweichender Name (Ähnlichkeit unter Schwelle).
     */
    public static function isStrongNameDeviation(string $existingName, string $incomingName): bool
    {
        $a = self::normalizeNameForCompare($existingName);
        $b = self::normalizeNameForCompare($incomingName);
        if ($a === '' || $b === '') {
            return false;
        }
        if ($a === $b) {
            return false;
        }
        $aCore = self::stripLegalNameSuffix($a);
        $bCore = self::stripLegalNameSuffix($b);
        if ($aCore !== '' && $aCore === $bCore) {
            return false;
        }
        // Teilstring: „Muster GmbH“ vs „Muster“ zählt nicht als stark abweichend.
        foreach ([[$a, $b], [$aCore, $bCore]] as [$left, $right]) {
            if ($left === '' || $right === '') {
                continue;
            }
            $shorter = mb_strlen($left, 'UTF-8') <= mb_strlen($right, 'UTF-8') ? $left : $right;
            $longer = $shorter === $left ? $right : $left;
            if ($shorter !== '' && str_contains($longer, $shorter)) {
                $ratio = mb_strlen($shorter, 'UTF-8') / max(1, mb_strlen($longer, 'UTF-8'));
                if ($ratio >= 0.45) {
                    return false;
                }
            }
        }
        similar_text($a, $b, $percent);
        if ($percent < 55.0) {
            return true;
        }
        $maxLen = max(mb_strlen($a, 'UTF-8'), mb_strlen($b, 'UTF-8'));
        if ($maxLen < 1) {
            return false;
        }
        $dist = levenshtein(
            substr($a, 0, 255),
            substr($b, 0, 255)
        );

        return ($dist / $maxLen) > 0.45;
    }


    /**
     * Entfernt häufige Rechtsform-Zusätze für den Namensvergleich.
     */
    private static function stripLegalNameSuffix(string $normalizedName): string
    {
        $name = trim($normalizedName);
        if ($name === '') {
            return '';
        }
        $name = preg_replace(
            '/\b(gmbh|ug|ag|kg|ohg|gbr|eg|ev|se|inc|ltd|llc|co|company|haftungsbeschraenkt)\b/u',
            ' ',
            $name
        ) ?? $name;

        return trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
    }


    /**
     * CV5: Abweichung Name und/oder Steuernummer bei Update.
     *
     * @param array<string, mixed> $existingIdentity
     * @param array<string, mixed> $incomingIdentity
     * @return array{
     *   reasons: list<'name'|'tax_number'>,
     *   existing: array{display_name: string, first_name: string, last_name: string, company_name: string, tax_number: string},
     *   incoming: array{display_name: string, first_name: string, last_name: string, company_name: string, tax_number: string}
     * }|null
     */
    public static function detectIdentityMismatch(array $existingIdentity, array $incomingIdentity): ?array
    {
        $existing = [
            'display_name' => trim((string) ($existingIdentity['display_name'] ?? '')),
            'first_name' => trim((string) ($existingIdentity['first_name'] ?? '')),
            'last_name' => trim((string) ($existingIdentity['last_name'] ?? '')),
            'company_name' => trim((string) ($existingIdentity['company_name'] ?? '')),
            'tax_number' => trim((string) ($existingIdentity['tax_number'] ?? '')),
        ];
        $incoming = [
            'display_name' => trim((string) ($incomingIdentity['display_name'] ?? '')),
            'first_name' => trim((string) ($incomingIdentity['first_name'] ?? '')),
            'last_name' => trim((string) ($incomingIdentity['last_name'] ?? '')),
            'company_name' => trim((string) ($incomingIdentity['company_name'] ?? '')),
            'tax_number' => trim((string) ($incomingIdentity['tax_number'] ?? '')),
        ];

        $reasons = [];
        $existingTax = self::normalizeTaxNumberForCompare($existing['tax_number']);
        $incomingTax = self::normalizeTaxNumberForCompare($incoming['tax_number']);
        if ($existingTax !== '' && $incomingTax !== '' && $existingTax !== $incomingTax) {
            $reasons[] = 'tax_number';
        }

        $existingLabel = self::identityDisplayLabel($existing);
        $incomingLabel = self::identityDisplayLabel($incoming);
        if (self::isStrongNameDeviation($existingLabel, $incomingLabel)) {
            $reasons[] = 'name';
        }

        if ($reasons === []) {
            return null;
        }

        return [
            'reasons' => $reasons,
            'existing' => $existing,
            'incoming' => $incoming,
        ];
    }


    /**
     * Speichert Staging-Vorschläge, wenn keine Prüflisten mehr offen sind.
     *
     * @return array{
     *   imported: int,
     *   updated: int,
     *   skipped: int,
     *   errors: list<string>,
     *   calendar: int
     * }|null null = nichts zu tun / noch offene Reviews / kein Staging
     */
    public static function persistStaging(?array $staging = null): ?array
    {
        $staging ??= self::getStaging();
        if ($staging === null) {
            return null;
        }
        if (self::hasOpenReviews($staging)) {
            return null;
        }
        if (!Database::isConfigured()) {
            return null;
        }

        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $calendar = 0;
        $errors = [];
        $proposals = is_array($staging['proposals'] ?? null) ? $staging['proposals'] : [];

        foreach ($proposals as $proposal) {
            if (!is_array($proposal) || !empty($proposal['skipped'])) {
                $skipped++;
                continue;
            }
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            if ($payload === []) {
                $skipped++;
                continue;
            }
            $existingId = isset($proposal['existing_id']) && $proposal['existing_id'] !== null
                ? (int) $proposal['existing_id']
                : 0;
            $row = max(0, (int) ($proposal['row'] ?? 0));
            try {
                if ($existingId > 0) {
                    $contactId = ContactRepository::save($payload, $existingId);
                    $updated++;
                } else {
                    $contactId = ContactRepository::save($payload);
                    $imported++;
                }
                $role = (string) ($payload['contact_role'] ?? '');
                $wantCalendar = !empty($proposal['create_calendar'])
                    && ContactRepository::isStaffContactRole($role);
                if ($wantCalendar && $contactId > 0) {
                    $name = trim((string) ($proposal['display_name'] ?? $payload['display_name'] ?? ''));
                    $areaId = max(0, (int) ($proposal['calendar_area_id'] ?? 0));
                    InstallContactImporter::linkCalendarStaff($contactId, $name !== '' ? $name : 'Mitarbeiter', $areaId);
                    $calendar++;
                }
            } catch (Throwable $e) {
                $skipped++;
                if (count($errors) < 40) {
                    $errors[] = 'Zeile ' . ($row > 0 ? (string) $row : '?') . ': ' . $e->getMessage();
                }
            }
        }

        self::clearStaging();

        return [
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => $errors,
            'calendar' => $calendar,
        ];
    }


    /**
     * Nach Import/Review: speichern sobald keine offenen Listen.
     *
     * @return array{
     *   imported: int,
     *   updated: int,
     *   skipped: int,
     *   errors: list<string>,
     *   calendar: int,
     *   message: string
     * }|null
     */
    public static function tryPersistIfReady(): ?array
    {
        $result = self::persistStaging();
        if ($result === null) {
            return null;
        }
        $parts = [];
        if ($result['imported'] > 0) {
            $parts[] = $result['imported'] . ' neu';
        }
        if ($result['updated'] > 0) {
            $parts[] = $result['updated'] . ' aktualisiert';
        }
        if ($result['calendar'] > 0) {
            $parts[] = $result['calendar'] . ' Kalender';
        }
        if ($result['skipped'] > 0) {
            $parts[] = $result['skipped'] . ' übersprungen';
        }
        $result['message'] = 'Import gespeichert: '
            . ($parts !== [] ? implode(', ', $parts) : 'keine Änderungen')
            . '.';

        return $result;
    }


    public static function modeLabel(string $mode): string
    {
        return match (self::normalizeImportMode($mode)) {
            'mitarbeiter' => 'Mitarbeiter',
            'lieferant' => 'Lieferant',
            self::MODE => 'Sonstiges',
            default => 'Kunde',
        };
    }


    /**
     * CV5: offene Identitäts-Abweichungen (Update Name / Steuernummer).
     *
     * @param array<string, mixed>|null $staging
     * @return list<array{
     *   row: int,
     *   display_name: string,
     *   match_hint: string,
     *   reasons: list<string>,
     *   existing_name: string,
     *   incoming_name: string,
     *   existing_tax: string,
     *   incoming_tax: string
     * }>
     */
    public static function identityReviewRows(?array $staging = null): array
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
            if (empty($proposal['identity_suspect'])) {
                continue;
            }
            if (!empty($proposal['identity_decision'])) {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            if ($row < 1) {
                continue;
            }
            $existing = is_array($proposal['identity_existing'] ?? null) ? $proposal['identity_existing'] : [];
            $incoming = is_array($proposal['identity_incoming'] ?? null) ? $proposal['identity_incoming'] : [];
            $reasons = [];
            foreach ($proposal['identity_reasons'] ?? [] as $reason) {
                $reason = (string) $reason;
                if ($reason === 'name' || $reason === 'tax_number') {
                    $reasons[] = $reason;
                }
            }
            $out[] = [
                'row' => $row,
                'display_name' => trim((string) ($proposal['display_name'] ?? '')),
                'match_hint' => trim((string) ($proposal['match_hint'] ?? '')),
                'reasons' => $reasons,
                'existing_name' => self::identityDisplayLabel($existing),
                'incoming_name' => self::identityDisplayLabel($incoming),
                'existing_tax' => trim((string) ($existing['tax_number'] ?? '')),
                'incoming_tax' => trim((string) ($incoming['tax_number'] ?? '')),
            ];
        }

        return $out;
    }


    /**
     * CV5: Entscheidung Identität übernehmen / behalten / überspringen (kein ContactRepository::save).
     *
     * @param array<string, mixed> $staging
     * @param array<string|int, mixed> $posted identity_row[Zeile][decision]
     * @return array{staging: array<string, mixed>, decided: int, pending: int, accepted: int, kept: int, skipped_rows: int}
     */
    public static function applyIdentityDecisions(array $staging, array $posted): array
    {
        $proposals = is_array($staging['proposals'] ?? null) ? $staging['proposals'] : [];
        $decided = 0;
        $accepted = 0;
        $kept = 0;
        $skippedRows = 0;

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
            if (!in_array($decision, ['accept', 'keep', 'skip'], true)) {
                continue;
            }
            $decisions[$row] = $decision;
        }

        foreach ($proposals as $pIdx => $proposal) {
            if (!is_array($proposal) || !empty($proposal['skipped']) || empty($proposal['identity_suspect'])) {
                continue;
            }
            if (!empty($proposal['identity_decision'])) {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            if ($row < 1 || !isset($decisions[$row])) {
                continue;
            }
            $decision = $decisions[$row];
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $existing = is_array($proposal['identity_existing'] ?? null) ? $proposal['identity_existing'] : [];
            $incoming = is_array($proposal['identity_incoming'] ?? null) ? $proposal['identity_incoming'] : [];

            if ($decision === 'skip') {
                $proposal['skipped'] = true;
                $proposal['identity_decision'] = 'skip';
                $skippedRows++;
            } elseif ($decision === 'keep') {
                foreach (['display_name', 'first_name', 'last_name', 'company_name', 'tax_number'] as $field) {
                    if (array_key_exists($field, $existing)) {
                        $payload[$field] = (string) ($existing[$field] ?? '');
                    }
                }
                $proposal['payload'] = $payload;
                $proposal['identity_decision'] = 'keep';
                $kept++;
            } else {
                foreach (['display_name', 'first_name', 'last_name', 'company_name', 'tax_number'] as $field) {
                    $value = trim((string) ($incoming[$field] ?? ''));
                    if ($value !== '') {
                        $payload[$field] = $value;
                    }
                }
                $proposal['payload'] = $payload;
                $proposal['identity_decision'] = 'accept';
                $accepted++;
            }

            $proposals[$pIdx] = $proposal;
            $decided++;
        }

        $staging['proposals'] = $proposals;
        if ($skippedRows > 0) {
            $staging = self::attachConflicts($staging);
        }
        $pending = count(self::identityReviewRows($staging));

        return [
            'staging' => $staging,
            'decided' => $decided,
            'pending' => $pending,
            'accepted' => $accepted,
            'kept' => $kept,
            'skipped_rows' => $skippedRows,
        ];
    }


    /**
     * Session-Wrapper CV5.
     *
     * @param array<string|int, mixed> $posted
     * @return array{decided: int, pending: int, accepted: int, kept: int, skipped_rows: int}|null
     */
    public static function resolveIdentityFromPost(array $posted): ?array
    {
        $staging = self::getStaging();
        if ($staging === null) {
            return null;
        }
        $result = self::applyIdentityDecisions($staging, $posted);
        self::storeStaging($result['staging']);

        return [
            'decided' => $result['decided'],
            'pending' => $result['pending'],
            'accepted' => $result['accepted'],
            'kept' => $result['kept'],
            'skipped_rows' => $result['skipped_rows'],
        ];
    }


    public const MODE = 'sonstiges';

    /** Legacy: Migration Session → Datei (CI7). */
    public const SESSION_KEY = 'dg_contact_import_sonstiges';

    /** Relativer Pfad unter DG_ROOT — Instanz-lokal, nicht Code-Sync. */
    public const STAGING_RELATIVE = '/storage/contact-import/sonstiges-staging.json';

    /** Feld für Alt-Nummern-Vermerk (Entscheidung CI2). */
    public const ALT_NOTE_FIELD = 'contact_note';

    /** Nur Selftests: alternativer Staging-Pfad. */
    private static ?string $stagingPathOverride = null;

    public static function isMode(string $roleOrMode): bool
    {
        $v = mb_strtolower(trim($roleOrMode), 'UTF-8');
        $v = str_replace([' ', '-'], ['_', '_'], $v);

        return in_array($v, ['sonstiges', 'sonstige', 'other_partner', 'kunde_lieferant'], true);
    }

    /**
     * Regex-Heuristik aus Instanz-Nummernkreis (prefix/pattern/suffix + Platzhalter).
     *
     * @param array<string, mixed> $document NumberRangeSettings::document()
     */
    public static function formatRegex(array $document): string
    {
        $formula = NumberRangeFormula::pattern($document);
        $pad = max(0, (int) ($document['number_pad'] ?? 0));
        $base = strtolower(trim((string) ($document['number_display'] ?? 'decimal')));

        $regex = '';
        $offset = 0;
        $len = strlen($formula);
        while ($offset < $len) {
            if (preg_match('/\{([^{}]+)\}/u', $formula, $m, PREG_OFFSET_CAPTURE, $offset) !== 1) {
                $regex .= preg_quote(substr($formula, $offset), '/');
                break;
            }
            $start = (int) $m[0][1];
            if ($start > $offset) {
                $regex .= preg_quote(substr($formula, $offset, $start - $offset), '/');
            }
            $key = strtoupper(trim((string) $m[1][0]));
            $key = str_replace(['Ä', 'Ö', 'Ü', 'ß'], ['AE', 'OE', 'UE', 'SS'], $key);
            $regex .= self::placeholderRegex($key, $pad, $base);
            $offset = $start + strlen($m[0][0]);
        }

        return '/^' . $regex . '$/u';
    }

    /**
     * @param array<string, mixed> $document
     */
    public static function matchesFormat(string $number, array $document): bool
    {
        $number = trim($number);
        if ($number === '') {
            return false;
        }

        return preg_match(self::formatRegex($document), $number) === 1;
    }

    /**
     * @param callable(): string $nextCustomer
     * @param callable(): string $nextSupplier
     * @return array{
     *   customer_number: string,
     *   supplier_number: string,
     *   remaps: list<array{kind: 'customer'|'supplier', alt: string, neu: string}>,
     *   note_append: string,
     *   allocated_customer: bool,
     *   allocated_supplier: bool
     * }
     */
    public static function resolveBoth(
        string $customerFromFile,
        string $supplierFromFile,
        array $customerDocument,
        array $supplierDocument,
        callable $nextCustomer,
        callable $nextSupplier
    ): array {
        $remaps = [];
        $notes = [];
        $allocatedCustomer = false;
        $allocatedSupplier = false;

        $customerFromFile = trim($customerFromFile);
        $supplierFromFile = trim($supplierFromFile);

        if ($customerFromFile === '') {
            $customerNumber = trim($nextCustomer());
            $allocatedCustomer = true;
        } elseif (!self::matchesFormat($customerFromFile, $customerDocument)) {
            $customerNumber = trim($nextCustomer());
            $allocatedCustomer = true;
            $remaps[] = ['kind' => 'customer', 'alt' => $customerFromFile, 'neu' => $customerNumber];
            $notes[] = 'Import Alt-KdNr: ' . $customerFromFile;
        } else {
            $customerNumber = $customerFromFile;
        }

        if ($supplierFromFile === '') {
            $supplierNumber = trim($nextSupplier());
            $allocatedSupplier = true;
        } elseif (!self::matchesFormat($supplierFromFile, $supplierDocument)) {
            $supplierNumber = trim($nextSupplier());
            $allocatedSupplier = true;
            $remaps[] = ['kind' => 'supplier', 'alt' => $supplierFromFile, 'neu' => $supplierNumber];
            $notes[] = 'Import Alt-LiefNr: ' . $supplierFromFile;
        } else {
            $supplierNumber = $supplierFromFile;
        }

        return [
            'customer_number' => $customerNumber,
            'supplier_number' => $supplierNumber,
            'remaps' => $remaps,
            'note_append' => implode("\n", $notes),
            'allocated_customer' => $allocatedCustomer,
            'allocated_supplier' => $allocatedSupplier,
        ];
    }

    /**
     * Lokaler Zähler für Staging (persist=false; Counter erst bei finalem Speichern).
     *
     * @param array<string, mixed> $document
     * @return array{next: callable(): string, document: array<string, mixed>}
     */
    public static function makeAllocator(array $document): array
    {
        $seq = InvoiceNumberBuilder::sequenceCounter($document);

        $next = static function () use (&$seq, $document): string {
            $doc = $document;
            $doc['counter'] = (string) $seq;
            $peek = InvoiceNumberBuilder::peekNext($doc, true);
            $seq = (int) $peek['next_sequence'];

            return (string) $peek['number'];
        };

        return ['next' => $next, 'document' => $document];
    }

    /**
     * Selftest-Hook: Staging-Datei umleiten (null = Standardpfad).
     */
    /**
     * Allocator, der bereits belegte Nummern (Datei/DB/Staging) überspringt.
     *
     * @param array<string, mixed> $document
     * @param array<string, true> $used
     * @return array{next: callable(): string, document: array<string, mixed>}
     */
    public static function makeAvoidingAllocator(array $document, array &$used): array
    {
        $inner = self::makeAllocator($document);
        $next = static function () use ($inner, &$used): string {
            for ($i = 0; $i < 2000; $i++) {
                $n = trim($inner['next']());
                if ($n === '') {
                    continue;
                }
                if (!isset($used[$n])) {
                    $used[$n] = true;

                    return $n;
                }
            }
            $fallback = trim($inner['next']());
            if ($fallback !== '') {
                $used[$fallback] = true;
            }

            return $fallback;
        };

        return ['next' => $next, 'document' => $inner['document']];
    }

    /**
     * Belegte Nummern aus der CRM-DB (für Allocator-Aussparung).
     *
     * @return array{customer: array<string, true>, supplier: array<string, true>}
     */
    public static function loadUsedNumbersFromDatabase(): array
    {
        $customer = [];
        $supplier = [];
        if (!Database::isConfigured()) {
            return ['customer' => $customer, 'supplier' => $supplier];
        }
        $pdo = Database::pdo();
        foreach ($pdo->query(
            "SELECT TRIM(customer_number) AS n FROM dg_contacts
             WHERE customer_number IS NOT NULL AND TRIM(customer_number) <> ''"
        ) as $row) {
            $n = trim((string) ($row['n'] ?? ''));
            if ($n !== '') {
                $customer[$n] = true;
            }
        }
        foreach ($pdo->query(
            "SELECT TRIM(supplier_number) AS n FROM dg_contacts
             WHERE supplier_number IS NOT NULL AND TRIM(supplier_number) <> ''"
        ) as $row) {
            $n = trim((string) ($row['n'] ?? ''));
            if ($n !== '') {
                $supplier[$n] = true;
            }
        }

        return ['customer' => $customer, 'supplier' => $supplier];
    }

    /**
     * Format-passende Nummern aus der Importdatei vorab reservieren
     * (verhindert Kreis-Allokation in schon belegte Datei-Nummern).
     *
     * @param array<string, mixed> $customerDocument
     * @param array<string, mixed> $supplierDocument
     * @return array{customer: array<string, true>, supplier: array<string, true>}
     */
    public static function prescanFileClaimedNumbers(
        string $path,
        string $source,
        array $customerDocument,
        array $supplierDocument
    ): array {
        $customer = [];
        $supplier = [];
        $rows = InstallCsvHelper::readRows($path);
        if (count($rows) < 2) {
            return ['customer' => $customer, 'supplier' => $supplier];
        }
        $map = InstallCsvHelper::mapColumns($rows[0], InstallCsvHelper::mergeAliases([
            'customer_number' => [
                'kundennummer', 'customer_number', 'kdnr',
                'mitarbeiternummer', 'mitarbeiter_nr', 'employee_number', 'personal_nr',
            ],
            'supplier_number' => ['lieferantennummer', 'supplier_number', 'liefnr'],
        ], InstallImportSourcePresets::contactAliases($source)));

        for ($i = 1, $count = count($rows); $i < $count; $i++) {
            $line = $rows[$i];
            if (InstallCsvHelper::isEmptyRow($line)) {
                continue;
            }
            $raw = InstallCsvHelper::rowFromMap($map, $line);
            $c = trim((string) ($raw['customer_number'] ?? ''));
            $s = trim((string) ($raw['supplier_number'] ?? ''));
            if ($c !== '' && self::matchesFormat($c, $customerDocument)) {
                $customer[$c] = true;
            }
            if ($s !== '' && self::matchesFormat($s, $supplierDocument)) {
                $supplier[$s] = true;
            }
        }

        return ['customer' => $customer, 'supplier' => $supplier];
    }

    /**
     * @param list<array<string, mixed>> $proposals
     * @return array{customer: array<string, true>, supplier: array<string, true>}
     */
    public static function usedNumbersFromProposals(array $proposals): array
    {
        $customer = [];
        $supplier = [];
        foreach ($proposals as $proposal) {
            if (!is_array($proposal) || !empty($proposal['skipped'])) {
                continue;
            }
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $c = trim((string) ($payload['customer_number'] ?? ''));
            $s = trim((string) ($payload['supplier_number'] ?? ''));
            if ($c !== '') {
                $customer[$c] = true;
            }
            if ($s !== '') {
                $supplier[$s] = true;
            }
        }

        return ['customer' => $customer, 'supplier' => $supplier];
    }

    public static function setStagingPathOverride(?string $absolutePath): void
    {
        self::$stagingPathOverride = $absolutePath !== null && $absolutePath !== ''
            ? $absolutePath
            : null;
    }

    public static function stagingFilePath(): string
    {
        if (self::$stagingPathOverride !== null) {
            return self::$stagingPathOverride;
        }

        return DG_ROOT . self::STAGING_RELATIVE;
    }

    /**
     * Offener Sonstiges-Import (Listen oder noch nicht gespeicherte Vorschläge).
     * Für Menü-Hinweis — ohne Anzahl.
     */
    public static function hasOpenImportAttention(): bool
    {
        $staging = self::getStaging();
        if ($staging === null) {
            return false;
        }
        if (self::remapReviewRows($staging) !== []) {
            return true;
        }
        if (self::conflictReviewRows($staging) !== []) {
            return true;
        }
        if (self::staffSuspectReviewRows($staging) !== []) {
            return true;
        }
        if (self::identityReviewRows($staging) !== []) {
            return true;
        }
        foreach ($staging['proposals'] ?? [] as $proposal) {
            if (is_array($proposal) && empty($proposal['skipped'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{
     *   proposals: list<array<string, mixed>>,
     *   remaps: list<array<string, mixed>>,
     *   created_at: string,
     *   source?: string
     * } $staging
     */
    public static function storeStaging(array $staging): void
    {
        $path = self::stagingFilePath();
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Import-Staging-Verzeichnis nicht anlegbar.');
        }
        $json = json_encode($staging, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Import-Staging konnte nicht kodiert werden.');
        }
        if (@file_put_contents($path, $json, LOCK_EX) === false) {
            throw new RuntimeException('Import-Staging konnte nicht gespeichert werden.');
        }
        // Session-Spiegel optional (Schnellzugriff); Quelle der Wahrheit = Datei.
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[self::SESSION_KEY] = $staging;
        }
    }

    public static function clearStaging(): void
    {
        $path = self::stagingFilePath();
        if (is_file($path)) {
            @unlink($path);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION[self::SESSION_KEY]);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function getStaging(): ?array
    {
        $path = self::stagingFilePath();
        if (is_file($path) && is_readable($path)) {
            $raw = @file_get_contents($path);
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        // CI7: einmalig Session → Datei (älterer Lauf vor Persistenz-Fix).
        if (session_status() === PHP_SESSION_ACTIVE) {
            $legacy = $_SESSION[self::SESSION_KEY] ?? null;
            if (is_array($legacy)) {
                try {
                    self::storeStaging($legacy);
                } catch (Throwable) {
                    return $legacy;
                }
                if (is_file($path) && is_readable($path)) {
                    $raw = @file_get_contents($path);
                    if (is_string($raw) && $raw !== '') {
                        $decoded = json_decode($raw, true);
                        if (is_array($decoded)) {
                            return $decoded;
                        }
                    }
                }

                return $legacy;
            }
        }

        return null;
    }

    /**
     * CI3: offene Format-Remaps gruppiert nach Dateizeile (für Review-UI).
     *
     * @param array<string, mixed>|null $staging
     * @return list<array{
     *   row: int,
     *   display_name: string,
     *   customer: array{alt: string, neu: string}|null,
     *   supplier: array{alt: string, neu: string}|null
     * }>
     */
    public static function remapReviewRows(?array $staging = null): array
    {
        $staging ??= self::getStaging();
        if ($staging === null) {
            return [];
        }

        /** @var array<int, array{row: int, display_name: string, customer: ?array{alt: string, neu: string}, supplier: ?array{alt: string, neu: string}}> $byRow */
        $byRow = [];
        foreach ($staging['remaps'] ?? [] as $remap) {
            if (!is_array($remap) || !empty($remap['accepted'])) {
                continue;
            }
            $kind = (string) ($remap['kind'] ?? '');
            if ($kind !== 'customer' && $kind !== 'supplier') {
                continue;
            }
            $row = max(0, (int) ($remap['row'] ?? 0));
            if ($row < 1) {
                continue;
            }
            if (!isset($byRow[$row])) {
                $byRow[$row] = [
                    'row' => $row,
                    'display_name' => trim((string) ($remap['display_name'] ?? '')),
                    'customer' => null,
                    'supplier' => null,
                ];
            }
            $name = trim((string) ($remap['display_name'] ?? ''));
            if ($name !== '' && $byRow[$row]['display_name'] === '') {
                $byRow[$row]['display_name'] = $name;
            }
            $byRow[$row][$kind] = [
                'alt' => trim((string) ($remap['alt'] ?? '')),
                'neu' => trim((string) ($remap['neu'] ?? '')),
            ];
        }
        ksort($byRow);

        return array_values($byRow);
    }

    /**
     * CI3: markiert Remaps als übernommen und schreibt Neu-Nummern in die Proposal-Payloads.
     * Kein ContactRepository::save.
     *
     * @param array<string, mixed> $staging
     * @param array<string|int, mixed> $postedRows remap_row[Zeile][accept|customer_neu|supplier_neu]
     * @return array{staging: array<string, mixed>, accepted: int, pending: int}
     */
    /**
     * @param array<string, mixed>|null $customerDocument null = Instanz-Nummernkreis
     * @param array<string, mixed>|null $supplierDocument null = Instanz-Nummernkreis
     * @param callable(string): (?array{id: int, label: string})|null $findCustomerOwner
     * @param callable(string): (?array{id: int, label: string})|null $findSupplierOwner
     * @return array{staging: array<string, mixed>, accepted: int, pending: int, errors: list<string>}
     */
    public static function applyRemapAccept(
        array $staging,
        array $postedRows,
        ?array $customerDocument = null,
        ?array $supplierDocument = null,
        ?callable $findCustomerOwner = null,
        ?callable $findSupplierOwner = null
    ): array {
        $customerDocument ??= NumberRangeSettings::document('customer');
        $supplierDocument ??= NumberRangeSettings::document('supplier');
        $findCustomerOwner ??= [self::class, 'findCustomerOwner'];
        $findSupplierOwner ??= [self::class, 'findSupplierOwner'];

        $acceptedKeys = [];
        foreach ($postedRows as $rowKey => $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $row = max(0, (int) $rowKey);
            if ($row < 1 || empty($raw['accept'])) {
                continue;
            }
            $acceptedKeys[$row] = [
                'customer_neu' => trim((string) ($raw['customer_neu'] ?? '')),
                'supplier_neu' => trim((string) ($raw['supplier_neu'] ?? '')),
            ];
        }

        $remaps = is_array($staging['remaps'] ?? null) ? $staging['remaps'] : [];
        $proposals = is_array($staging['proposals'] ?? null) ? $staging['proposals'] : [];
        $accepted = 0;
        $errors = [];

        /** @var array<string, int> $usedCustomer */
        $usedCustomer = [];
        /** @var array<string, int> $usedSupplier */
        $usedSupplier = [];
        foreach ($proposals as $proposal) {
            if (!is_array($proposal) || !empty($proposal['skipped'])) {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $c = trim((string) ($payload['customer_number'] ?? ''));
            $s = trim((string) ($payload['supplier_number'] ?? ''));
            if ($c !== '' && $row > 0) {
                $usedCustomer[$c] = $row;
            }
            if ($s !== '' && $row > 0) {
                $usedSupplier[$s] = $row;
            }
        }

        foreach ($remaps as $idx => $remap) {
            if (!is_array($remap) || !empty($remap['accepted'])) {
                continue;
            }
            $row = max(0, (int) ($remap['row'] ?? 0));
            $kind = (string) ($remap['kind'] ?? '');
            if ($row < 1 || !isset($acceptedKeys[$row]) || ($kind !== 'customer' && $kind !== 'supplier')) {
                continue;
            }
            $neuOverride = $kind === 'customer'
                ? $acceptedKeys[$row]['customer_neu']
                : $acceptedKeys[$row]['supplier_neu'];
            if ($neuOverride !== '') {
                $remap['neu'] = $neuOverride;
            }
            $field = $kind === 'customer' ? 'customer_number' : 'supplier_number';
            $neu = trim((string) ($remap['neu'] ?? ''));
            $alt = trim((string) ($remap['alt'] ?? ''));
            $existingId = null;
            foreach ($proposals as $proposal) {
                if (!is_array($proposal) || (int) ($proposal['row'] ?? 0) !== $row) {
                    continue;
                }
                $existingId = isset($proposal['existing_id']) && $proposal['existing_id'] !== null
                    ? (int) $proposal['existing_id']
                    : null;
                break;
            }
            $used = $kind === 'customer' ? $usedCustomer : $usedSupplier;
            // Alte Platzhalter-/Altnummer der Zeile nicht als „fremd belegt“ werten.
            if ($alt !== '' && ($used[$alt] ?? null) === $row) {
                unset($used[$alt]);
            }
            foreach ($proposals as $proposal) {
                if (!is_array($proposal) || (int) ($proposal['row'] ?? 0) !== $row || !empty($proposal['skipped'])) {
                    continue;
                }
                $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
                $current = trim((string) ($payload[$field] ?? ''));
                if ($current !== '' && ($used[$current] ?? null) === $row) {
                    unset($used[$current]);
                }
                break;
            }
            $error = self::numberValidationError(
                $neu,
                $kind,
                $kind === 'customer' ? $customerDocument : $supplierDocument,
                $alt !== '' ? $alt : null,
                $kind === 'customer' ? $findCustomerOwner : $findSupplierOwner,
                $used,
                $row,
                $existingId !== null && $existingId > 0 ? $existingId : null
            );
            if ($error !== null) {
                $errors[] = 'Zeile ' . $row . ': ' . $error;
                continue;
            }

            $remap['accepted'] = true;
            $remaps[$idx] = $remap;
            $accepted++;

            if ($neu === '') {
                continue;
            }
            foreach ($proposals as $pIdx => $proposal) {
                if (!is_array($proposal) || (int) ($proposal['row'] ?? 0) !== $row) {
                    continue;
                }
                $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
                $payload[$field] = $neu;
                $proposal['payload'] = $payload;
                if (isset($proposal['remaps']) && is_array($proposal['remaps'])) {
                    foreach ($proposal['remaps'] as $rIdx => $pRemap) {
                        if (!is_array($pRemap) || (string) ($pRemap['kind'] ?? '') !== $kind) {
                            continue;
                        }
                        $pRemap['neu'] = $neu;
                        $pRemap['accepted'] = true;
                        $proposal['remaps'][$rIdx] = $pRemap;
                    }
                }
                $proposals[$pIdx] = $proposal;
            }
            if ($kind === 'customer') {
                $usedCustomer[$neu] = $row;
            } else {
                $usedSupplier[$neu] = $row;
            }
        }

        $staging['remaps'] = $remaps;
        $staging['proposals'] = $proposals;
        $pending = 0;
        foreach ($remaps as $remap) {
            if (is_array($remap) && empty($remap['accepted'])) {
                $pending++;
            }
        }

        return [
            'staging' => $staging,
            'accepted' => $accepted,
            'pending' => $pending,
            'errors' => $errors,
        ];
    }

    /**
     * Session-Wrapper für CI3 Übernehmen.
     *
     * @param array<string|int, mixed> $postedRows
     * @return array{accepted: int, pending: int}|null
     */
    public static function acceptRemapsFromPost(array $postedRows): ?array
    {
        $staging = self::getStaging();
        if ($staging === null) {
            return null;
        }
        $result = self::applyRemapAccept($staging, $postedRows);
        $staging = self::attachConflicts($result['staging']);
        self::storeStaging($staging);

        return [
            'accepted' => $result['accepted'],
            'pending' => $result['pending'],
            'errors' => $result['errors'] ?? [],
        ];
    }

    /**
     * Standard-Finder: Kontakt mit Kundennummer (für Konflikterkennung).
     *
     * @return array{id: int, label: string}|null
     */
    public static function findCustomerOwner(string $number): ?array
    {
        $contact = ContactRepository::findByCustomerNumber($number);
        if ($contact === null) {
            return null;
        }

        return ['id' => $contact->id, 'label' => self::ownerLabelFromContact($contact)];
    }

    /**
     * @return array{id: int, label: string}|null
     */
    public static function findSupplierOwner(string $number): ?array
    {
        $contact = ContactRepository::findBySupplierNumber($number);
        if ($contact === null) {
            return null;
        }

        return ['id' => $contact->id, 'label' => self::ownerLabelFromContact($contact)];
    }

    /**
     * CI4: Konflikte aus Vorschlägen (DB + doppelte Nummern in der Datei).
     *
     * @param list<array<string, mixed>> $proposals
     * @param callable(string): (?array{id: int, label: string}) $findCustomerOwner
     * @param callable(string): (?array{id: int, label: string}) $findSupplierOwner
     * @return list<array{
     *   key: string,
     *   row: int,
     *   display_name: string,
     *   kind: 'customer'|'supplier',
     *   number: string,
     *   owner_id: int,
     *   owner_label: string,
     *   owner_import_row: int|null
     * }>
     */
    public static function buildConflicts(
        array $proposals,
        callable $findCustomerOwner,
        callable $findSupplierOwner
    ): array {
        /** @var array<string, array{id: int, label: string, import_row: int|null, row: int}> $claimedCustomer */
        $claimedCustomer = [];
        /** @var array<string, array{id: int, label: string, import_row: int|null, row: int}> $claimedSupplier */
        $claimedSupplier = [];
        $conflicts = [];

        foreach ($proposals as $proposal) {
            if (!is_array($proposal) || !empty($proposal['skipped'])) {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            if ($row < 1) {
                continue;
            }
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $name = trim((string) ($proposal['display_name'] ?? $payload['display_name'] ?? ''));
            $existingId = isset($proposal['existing_id']) && $proposal['existing_id'] !== null
                ? (int) $proposal['existing_id']
                : null;
            $claimLabel = 'Import-Zeile ' . $row . ($name !== '' ? (' (' . $name . ')') : '');

            foreach (['customer' => 'customer_number', 'supplier' => 'supplier_number'] as $kind => $field) {
                $number = trim((string) ($payload[$field] ?? ''));
                if ($number === '') {
                    continue;
                }
                $claimed = $kind === 'customer' ? $claimedCustomer : $claimedSupplier;
                $finder = $kind === 'customer' ? $findCustomerOwner : $findSupplierOwner;
                $owner = null;
                $dbOwner = $finder($number);
                $dbOwnerId = is_array($dbOwner) ? (int) ($dbOwner['id'] ?? 0) : 0;
                $isRightfulDbOwner = $existingId !== null && $dbOwnerId > 0 && $dbOwnerId === $existingId;

                if (isset($claimed[$number]) && (int) $claimed[$number]['row'] !== $row) {
                    // Anderer Import-Vorschlag hat die Nummer schon — außer wir sind der DB-Inhaber.
                    if (!$isRightfulDbOwner) {
                        $owner = [
                            'id' => (int) $claimed[$number]['id'],
                            'label' => (string) $claimed[$number]['label'],
                            'import_row' => $claimed[$number]['import_row'],
                        ];
                    }
                } elseif ($dbOwnerId > 0 && !$isRightfulDbOwner) {
                    $owner = [
                        'id' => $dbOwnerId,
                        'label' => (string) ($dbOwner['label'] ?? ('#' . $dbOwnerId)),
                        'import_row' => null,
                    ];
                }

                // Rechtmäßiger DB-Inhaber überschreibt den Claim (Update-Zeile hat Vorrang).
                if ($isRightfulDbOwner || !isset($claimed[$number])) {
                    $claim = [
                        'id' => $existingId ?? 0,
                        'label' => $claimLabel,
                        'import_row' => $row,
                        'row' => $row,
                    ];
                    if ($kind === 'customer') {
                        $claimedCustomer[$number] = $claim;
                    } else {
                        $claimedSupplier[$number] = $claim;
                    }
                }

                if ($owner === null) {
                    continue;
                }
                $conflicts[] = [
                    'key' => $row . ':' . $kind,
                    'row' => $row,
                    'display_name' => $name,
                    'kind' => $kind,
                    'number' => $number,
                    'owner_id' => (int) $owner['id'],
                    'owner_label' => (string) $owner['label'],
                    'owner_import_row' => $owner['import_row'],
                ];
            }
        }

        return $conflicts;
    }

    /**
     * @param array<string, mixed> $staging
     * @return array<string, mixed>
     */
    public static function attachConflicts(
        array $staging,
        ?callable $findCustomerOwner = null,
        ?callable $findSupplierOwner = null
    ): array {
        $proposals = is_array($staging['proposals'] ?? null) ? $staging['proposals'] : [];
        $staging['conflicts'] = self::buildConflicts(
            $proposals,
            $findCustomerOwner ?? [self::class, 'findCustomerOwner'],
            $findSupplierOwner ?? [self::class, 'findSupplierOwner']
        );

        return $staging;
    }

    /**
     * Offene Konflikte für die Review-UI (inkl. freiem Nummernkreis-Vorschlag).
     *
     * @param array<string, mixed>|null $staging
     * @param callable(string): (?array{id: int, label: string})|null $findCustomerOwner
     * @param callable(string): (?array{id: int, label: string})|null $findSupplierOwner
     * @return list<array<string, mixed>>
     */
    public static function conflictReviewRows(
        ?array $staging = null,
        ?callable $findCustomerOwner = null,
        ?callable $findSupplierOwner = null
    ): array {
        $staging ??= self::getStaging();
        if ($staging === null) {
            return [];
        }
        $out = [];
        foreach ($staging['conflicts'] ?? [] as $conflict) {
            if (!is_array($conflict) || !empty($conflict['resolved'])) {
                continue;
            }
            $out[] = $conflict;
        }

        return self::withSuggestedFreeNumbers(
            $out,
            $staging,
            $findCustomerOwner,
            $findSupplierOwner
        );
    }

    /**
     * Pro Konflikt eine freie Nummer aus dem Instanz-Nummernkreis vorschlagen
     * (nicht die Konfliktnummer wiederholen; Vorschläge untereinander eindeutig).
     *
     * @param list<array<string, mixed>> $conflicts
     * @param array<string, mixed> $staging
     * @param callable(string): (?array{id: int, label: string})|null $findCustomerOwner
     * @param callable(string): (?array{id: int, label: string})|null $findSupplierOwner
     * @return list<array<string, mixed>>
     */
    public static function withSuggestedFreeNumbers(
        array $conflicts,
        array $staging,
        ?callable $findCustomerOwner = null,
        ?callable $findSupplierOwner = null
    ): array {
        if ($conflicts === []) {
            return [];
        }

        $findCustomerOwner ??= [self::class, 'findCustomerOwner'];
        $findSupplierOwner ??= [self::class, 'findSupplierOwner'];

        // document() inkl. DATEV-Startwerte auch ohne DB — nicht nacktes documentDefaults().
        $customerDoc = NumberRangeSettings::document('customer');
        $supplierDoc = NumberRangeSettings::document('supplier');

        /** @var array<string, true> $usedCustomer */
        $usedCustomer = [];
        /** @var array<string, true> $usedSupplier */
        $usedSupplier = [];
        foreach ($staging['proposals'] ?? [] as $proposal) {
            if (!is_array($proposal) || !empty($proposal['skipped'])) {
                continue;
            }
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $c = trim((string) ($payload['customer_number'] ?? ''));
            $s = trim((string) ($payload['supplier_number'] ?? ''));
            if ($c !== '') {
                $usedCustomer[$c] = true;
            }
            if ($s !== '') {
                $usedSupplier[$s] = true;
            }
        }
        // Allocator hinter bereits belegte Staging-Nummern schieben (Callcenter-Batches).
        $custAlloc = self::makeAllocator(self::documentPastUsedNumbers($customerDoc, $usedCustomer));
        $suppAlloc = self::makeAllocator(self::documentPastUsedNumbers($supplierDoc, $usedSupplier));

        $nextFree = static function (
            string $kind,
            callable $allocatorNext,
            callable $finder,
            array &$used
        ): string {
            for ($i = 0; $i < 500; $i++) {
                $candidate = trim((string) $allocatorNext());
                if ($candidate === '') {
                    continue;
                }
                if (isset($used[$candidate])) {
                    continue;
                }
                $owner = $finder($candidate);
                if (is_array($owner) && (int) ($owner['id'] ?? 0) > 0) {
                    $used[$candidate] = true;
                    continue;
                }
                $used[$candidate] = true;

                return $candidate;
            }

            return '';
        };

        foreach ($conflicts as $idx => $conflict) {
            if (!is_array($conflict)) {
                continue;
            }
            $kind = (string) ($conflict['kind'] ?? '');
            $conflictNumber = trim((string) ($conflict['number'] ?? ''));
            if ($kind === 'supplier') {
                $suggested = $nextFree('supplier', $suppAlloc['next'], $findSupplierOwner, $usedSupplier);
            } else {
                $suggested = $nextFree('customer', $custAlloc['next'], $findCustomerOwner, $usedCustomer);
            }
            // Nie die Konfliktnummer als „Vorschlag“ stehen lassen.
            if ($suggested === '' || $suggested === $conflictNumber) {
                $suggested = $kind === 'supplier'
                    ? $nextFree('supplier', $suppAlloc['next'], $findSupplierOwner, $usedSupplier)
                    : $nextFree('customer', $custAlloc['next'], $findCustomerOwner, $usedCustomer);
            }
            if ($suggested === $conflictNumber) {
                $suggested = '';
            }
            $conflict['suggested_number'] = $suggested;
            $conflicts[$idx] = $conflict;
        }

        return $conflicts;
    }

    /**
     * Nummer prüfen: nicht leer, passt zum Nummernkreis, nicht die Altnummer,
     * nicht schon in DB/Batch belegt (außer eigener Update-Kontakt).
     *
     * @param array<string, mixed> $document NumberRangeSettings::document()
     * @param callable(string): (?array{id: int, label: string})|null $findOwner
     * @param array<string, int> $usedInBatch Nummer → Import-Zeile
     */
    public static function numberValidationError(
        string $number,
        string $kind,
        array $document,
        ?string $mustNotEqual = null,
        ?callable $findOwner = null,
        array $usedInBatch = [],
        int $currentRow = 0,
        ?int $existingId = null
    ): ?string {
        $number = trim($number);
        $label = $kind === 'supplier' ? 'Lieferantennummer' : 'Kundennummer';
        if ($number === '') {
            return $label . ' fehlt.';
        }
        // VARCHAR(50) in contacts — unabhängig vom Kreis, schützt vor Abschneiden.
        if (function_exists('mb_strlen') ? mb_strlen($number) > 50 : strlen($number) > 50) {
            return $label . ' ist zu lang (höchstens 50 Zeichen).';
        }
        if ($mustNotEqual !== null && $number === trim($mustNotEqual)) {
            return $label . ' darf nicht die alte Nummer bleiben.';
        }
        if (!self::matchesFormat($number, $document)) {
            return $label . ' passt nicht zum Nummernkreis dieser Instanz.';
        }
        $batchRow = $usedInBatch[$number] ?? null;
        if ($batchRow !== null && (int) $batchRow !== $currentRow) {
            return $label . ' ist in diesem Import bereits in Zeile ' . (int) $batchRow . ' belegt.';
        }
        if ($findOwner !== null) {
            $owner = $findOwner($number);
            $ownerId = is_array($owner) ? (int) ($owner['id'] ?? 0) : 0;
            if ($ownerId > 0 && ($existingId === null || $ownerId !== $existingId)) {
                $ownerLabel = trim((string) ($owner['label'] ?? ('#' . $ownerId)));

                return $label . ' ist bereits vergeben'
                    . ($ownerLabel !== '' ? (' (' . $ownerLabel . ')') : '')
                    . '.';
            }
        }

        return null;
    }

    /**
     * CI4: Konflikt-Aktionen anwenden (kein ContactRepository::save).
     * Nur Korrigieren (Feld „Neue Nummer“) oder Zeile nicht importieren.
     *
     * @param array<string, mixed> $staging
     * @param array<string, mixed> $posted conflict[row][kind][action|number]
     * @param callable(): string $nextCustomer ungenutzt (Signatur stabil)
     * @param callable(): string $nextSupplier ungenutzt (Signatur stabil)
     * @param callable(string): (?array{id: int, label: string})|null $findCustomerOwner
     * @param callable(string): (?array{id: int, label: string})|null $findSupplierOwner
     * @return array{staging: array<string, mixed>, resolved: int, pending: int, skipped_rows: int, errors: list<string>}
     */
    public static function applyConflictActions(
        array $staging,
        array $posted,
        callable $nextCustomer,
        callable $nextSupplier,
        ?callable $findCustomerOwner = null,
        ?callable $findSupplierOwner = null
    ): array {
        $findCustomerOwner ??= [self::class, 'findCustomerOwner'];
        $findSupplierOwner ??= [self::class, 'findSupplierOwner'];
        $proposals = is_array($staging['proposals'] ?? null) ? $staging['proposals'] : [];
        $openBefore = count(self::conflictReviewRows($staging, $findCustomerOwner, $findSupplierOwner));
        $skippedRows = 0;
        $skipRows = [];
        $errors = [];
        $customerDoc = NumberRangeSettings::document('customer');
        $supplierDoc = NumberRangeSettings::document('supplier');

        foreach ($posted as $rowKey => $kinds) {
            if (!is_array($kinds)) {
                continue;
            }
            $row = max(0, (int) $rowKey);
            if ($row < 1) {
                continue;
            }
            foreach ($kinds as $kind => $raw) {
                if (!is_array($raw) || ($kind !== 'customer' && $kind !== 'supplier')) {
                    continue;
                }
                $action = strtolower(trim((string) ($raw['action'] ?? '')));
                if ($action === 'skip') {
                    $skipRows[$row] = true;
                }
            }
        }

        foreach ($skipRows as $row => $_true) {
            foreach ($proposals as $pIdx => $proposal) {
                if (!is_array($proposal) || (int) ($proposal['row'] ?? 0) !== $row) {
                    continue;
                }
                if (empty($proposal['skipped'])) {
                    $proposal['skipped'] = true;
                    $proposals[$pIdx] = $proposal;
                    $skippedRows++;
                }
            }
        }

        /** @var array<string, int> $usedCustomer */
        $usedCustomer = [];
        /** @var array<string, int> $usedSupplier */
        $usedSupplier = [];
        foreach ($proposals as $proposal) {
            if (!is_array($proposal) || !empty($proposal['skipped'])) {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $c = trim((string) ($payload['customer_number'] ?? ''));
            $s = trim((string) ($payload['supplier_number'] ?? ''));
            if ($c !== '' && $row > 0) {
                $usedCustomer[$c] = $row;
            }
            if ($s !== '' && $row > 0) {
                $usedSupplier[$s] = $row;
            }
        }

        foreach ($posted as $rowKey => $kinds) {
            if (!is_array($kinds)) {
                continue;
            }
            $row = max(0, (int) $rowKey);
            if ($row < 1 || isset($skipRows[$row])) {
                continue;
            }
            foreach ($kinds as $kind => $raw) {
                if (!is_array($raw) || ($kind !== 'customer' && $kind !== 'supplier')) {
                    continue;
                }
                $action = strtolower(trim((string) ($raw['action'] ?? '')));
                if ($action !== 'correct') {
                    continue;
                }
                $field = $kind === 'customer' ? 'customer_number' : 'supplier_number';
                $newNumber = trim((string) ($raw['number'] ?? ''));
                $oldNumber = '';
                $existingId = null;
                $proposalIdx = null;
                foreach ($proposals as $pIdx => $proposal) {
                    if (!is_array($proposal) || (int) ($proposal['row'] ?? 0) !== $row || !empty($proposal['skipped'])) {
                        continue;
                    }
                    $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
                    $oldNumber = trim((string) ($payload[$field] ?? ''));
                    $existingId = isset($proposal['existing_id']) && $proposal['existing_id'] !== null
                        ? (int) $proposal['existing_id']
                        : null;
                    $proposalIdx = $pIdx;
                    break;
                }
                if ($proposalIdx === null) {
                    continue;
                }
                $used = $kind === 'customer' ? $usedCustomer : $usedSupplier;
                // Eigene bisherige Nummer im Batch nicht als „fremd belegt“ werten.
                if ($oldNumber !== '' && ($used[$oldNumber] ?? null) === $row) {
                    unset($used[$oldNumber]);
                }
                $error = self::numberValidationError(
                    $newNumber,
                    $kind,
                    $kind === 'customer' ? $customerDoc : $supplierDoc,
                    $oldNumber !== '' ? $oldNumber : null,
                    $kind === 'customer' ? $findCustomerOwner : $findSupplierOwner,
                    $used,
                    $row,
                    $existingId !== null && $existingId > 0 ? $existingId : null
                );
                if ($error !== null) {
                    $errors[] = 'Zeile ' . $row . ': ' . $error;
                    continue;
                }
                $payload = is_array($proposals[$proposalIdx]['payload'] ?? null)
                    ? $proposals[$proposalIdx]['payload']
                    : [];
                $payload[$field] = $newNumber;
                $proposals[$proposalIdx]['payload'] = $payload;
                if ($kind === 'customer') {
                    $usedCustomer[$newNumber] = $row;
                } else {
                    $usedSupplier[$newNumber] = $row;
                }
            }
        }

        $staging['proposals'] = $proposals;
        $staging = self::attachConflicts(
            $staging,
            $findCustomerOwner,
            $findSupplierOwner
        );
        $pending = count(self::conflictReviewRows($staging, $findCustomerOwner, $findSupplierOwner));
        $resolved = max(0, $openBefore - $pending);

        return [
            'staging' => $staging,
            'resolved' => $resolved,
            'pending' => $pending,
            'skipped_rows' => $skippedRows,
            'errors' => $errors,
        ];
    }

    /**
     * Massenbearbeitung à la WP: eine Aktion auf markierte Konfliktzeilen.
     * Nicht markierte Zeilen bleiben unverändert in der Liste.
     *
     * @param array<string, mixed> $conflictFields conflict[row][kind][number]
     * @param array<string, mixed> $selected conflict_sel[row][kind] = 1
     * @return array<string, mixed> conflict[row][kind][action|number] für applyConflictActions
     */
    public static function expandConflictBulkPost(
        array $conflictFields,
        string $bulkAction,
        array $selected
    ): array {
        $action = strtolower(trim($bulkAction));
        if ($action !== 'correct' && $action !== 'skip') {
            return [];
        }
        $out = [];
        foreach ($selected as $rowKey => $kinds) {
            if (!is_array($kinds)) {
                continue;
            }
            $row = max(0, (int) $rowKey);
            if ($row < 1) {
                continue;
            }
            foreach ($kinds as $kind => $raw) {
                if ($kind !== 'customer' && $kind !== 'supplier') {
                    continue;
                }
                if ($raw === '' || $raw === null || $raw === false || $raw === '0') {
                    continue;
                }
                $number = '';
                if (isset($conflictFields[$rowKey]) && is_array($conflictFields[$rowKey])) {
                    $kindFields = $conflictFields[$rowKey][$kind] ?? null;
                    if (is_array($kindFields)) {
                        $number = trim((string) ($kindFields['number'] ?? ''));
                    }
                } elseif (isset($conflictFields[(string) $row]) && is_array($conflictFields[(string) $row])) {
                    $kindFields = $conflictFields[(string) $row][$kind] ?? null;
                    if (is_array($kindFields)) {
                        $number = trim((string) ($kindFields['number'] ?? ''));
                    }
                }
                $out[(string) $row][$kind] = [
                    'action' => $action,
                    'number' => $number,
                ];
            }
        }

        return $out;
    }

    /**
     * Session-Wrapper CI4.
     *
     * @param array<string, mixed> $posted conflict[row][kind][…] oder Rohfelder vor Bulk-Expand
     * @param string|null $bulkAction correct|skip
     * @param array<string, mixed> $selected conflict_sel[row][kind]
     * @return array{resolved: int, pending: int, skipped_rows: int, errors: list<string>}|null
     */
    public static function resolveConflictsFromPost(
        array $posted,
        ?string $bulkAction = null,
        array $selected = []
    ): ?array {
        $staging = self::getStaging();
        if ($staging === null) {
            return null;
        }
        if ($bulkAction !== null && trim($bulkAction) !== '') {
            $posted = self::expandConflictBulkPost($posted, $bulkAction, $selected);
        }
        $customerDoc = Database::isConfigured()
            ? NumberRangeSettings::document('customer')
            : NumberRangeSettings::documentDefaults();
        $supplierDoc = Database::isConfigured()
            ? NumberRangeSettings::document('supplier')
            : NumberRangeSettings::documentDefaults();
        $custAlloc = self::makeAllocator($customerDoc);
        $suppAlloc = self::makeAllocator($supplierDoc);
        // Zähler an bereits in Vorschlägen genutzte Nummern anpassen (lokal weiterzählen)
        $usedCustomer = [];
        $usedSupplier = [];
        foreach ($staging['proposals'] ?? [] as $proposal) {
            if (!is_array($proposal) || !empty($proposal['skipped'])) {
                continue;
            }
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $c = trim((string) ($payload['customer_number'] ?? ''));
            $s = trim((string) ($payload['supplier_number'] ?? ''));
            if ($c !== '') {
                $usedCustomer[$c] = true;
            }
            if ($s !== '') {
                $usedSupplier[$s] = true;
            }
        }
        $nextCustomer = static function () use ($custAlloc, &$usedCustomer): string {
            for ($i = 0; $i < 50; $i++) {
                $n = $custAlloc['next']();
                if (!isset($usedCustomer[$n])) {
                    $usedCustomer[$n] = true;

                    return $n;
                }
            }

            return $custAlloc['next']();
        };
        $nextSupplier = static function () use ($suppAlloc, &$usedSupplier): string {
            for ($i = 0; $i < 50; $i++) {
                $n = $suppAlloc['next']();
                if (!isset($usedSupplier[$n])) {
                    $usedSupplier[$n] = true;

                    return $n;
                }
            }

            return $suppAlloc['next']();
        };

        $result = self::applyConflictActions(
            $staging,
            $posted,
            $nextCustomer,
            $nextSupplier
        );
        self::storeStaging($result['staging']);

        return [
            'resolved' => $result['resolved'],
            'pending' => $result['pending'],
            'skipped_rows' => $result['skipped_rows'],
            'errors' => $result['errors'] ?? [],
        ];
    }

    /**
     * Aus dem Import ausgelassene Zeilen (Aktion „Nicht importieren“).
     *
     * @param array<string, mixed>|null $staging
     * @return list<array{
     *   row: int,
     *   display_name: string,
     *   customer_number: string,
     *   supplier_number: string
     * }>
     */
    public static function skippedReviewRows(?array $staging = null): array
    {
        $staging ??= self::getStaging();
        if ($staging === null) {
            return [];
        }
        $rows = [];
        foreach ($staging['proposals'] ?? [] as $proposal) {
            if (!is_array($proposal) || empty($proposal['skipped'])) {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            if ($row < 1) {
                continue;
            }
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $rows[] = [
                'row' => $row,
                'display_name' => trim((string) ($proposal['display_name'] ?? $payload['display_name'] ?? '')),
                'customer_number' => trim((string) ($payload['customer_number'] ?? '')),
                'supplier_number' => trim((string) ($payload['supplier_number'] ?? '')),
            ];
        }
        usort($rows, static fn (array $a, array $b): int => $a['row'] <=> $b['row']);

        return $rows;
    }

    /**
     * @param array<string, mixed> $staging
     * @param list<int>|array<int|string, mixed> $rows
     * @return array{staging: array<string, mixed>, restored: int}
     */
    public static function restoreSkippedRows(array $staging, array $rows): array
    {
        $want = [];
        foreach ($rows as $raw) {
            $row = max(0, (int) $raw);
            if ($row > 0) {
                $want[$row] = true;
            }
        }
        if ($want === []) {
            return ['staging' => $staging, 'restored' => 0];
        }
        $proposals = is_array($staging['proposals'] ?? null) ? $staging['proposals'] : [];
        $restored = 0;
        foreach ($proposals as $idx => $proposal) {
            if (!is_array($proposal) || empty($proposal['skipped'])) {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            if ($row < 1 || !isset($want[$row])) {
                continue;
            }
            unset($proposal['skipped']);
            $proposals[$idx] = $proposal;
            $restored++;
        }
        $staging['proposals'] = $proposals;
        $staging = self::attachConflicts($staging);

        return ['staging' => $staging, 'restored' => $restored];
    }

    /**
     * @param array<string|int, mixed> $posted skipped_row[row] = 1
     * @return array{restored: int}|null
     */
    public static function restoreSkippedFromPost(array $posted): ?array
    {
        $staging = self::getStaging();
        if ($staging === null) {
            return null;
        }
        $rows = [];
        foreach ($posted as $rowKey => $raw) {
            if ($raw === '' || $raw === null || $raw === false || $raw === '0') {
                continue;
            }
            $rows[] = (int) $rowKey;
        }
        $result = self::restoreSkippedRows($staging, $rows);
        self::storeStaging($result['staging']);

        return ['restored' => $result['restored']];
    }

    /**
     * Nummern außerhalb des Kreises nachträglich als Remap-Zeilen öffnen
     * (gilt auch für konfliktfreie Vorschläge).
     *
     * @param array<string, mixed> $staging
     * @return array{staging: array<string, mixed>, added: int}
     */
    public static function ensureFormatRemaps(array $staging): array
    {
        $customerDoc = NumberRangeSettings::document('customer');
        $supplierDoc = NumberRangeSettings::document('supplier');
        $proposals = is_array($staging['proposals'] ?? null) ? $staging['proposals'] : [];
        $remaps = is_array($staging['remaps'] ?? null) ? $staging['remaps'] : [];

        /** @var array<string, true> $openKeys row:kind */
        $openKeys = [];
        foreach ($remaps as $remap) {
            if (!is_array($remap) || !empty($remap['accepted'])) {
                continue;
            }
            $row = max(0, (int) ($remap['row'] ?? 0));
            $kind = (string) ($remap['kind'] ?? '');
            if ($row > 0 && ($kind === 'customer' || $kind === 'supplier')) {
                $openKeys[$row . ':' . $kind] = true;
            }
        }

        /** @var array<string, true> $usedCustomer */
        $usedCustomer = [];
        /** @var array<string, true> $usedSupplier */
        $usedSupplier = [];
        foreach ($proposals as $proposal) {
            if (!is_array($proposal) || !empty($proposal['skipped'])) {
                continue;
            }
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $c = trim((string) ($payload['customer_number'] ?? ''));
            $s = trim((string) ($payload['supplier_number'] ?? ''));
            if ($c !== '') {
                $usedCustomer[$c] = true;
            }
            if ($s !== '') {
                $usedSupplier[$s] = true;
            }
        }
        $custAlloc = self::makeAllocator(self::documentPastUsedNumbers($customerDoc, $usedCustomer));
        $suppAlloc = self::makeAllocator(self::documentPastUsedNumbers($supplierDoc, $usedSupplier));
        $added = 0;

        foreach ($proposals as $pIdx => $proposal) {
            if (!is_array($proposal) || !empty($proposal['skipped'])) {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            if ($row < 1) {
                continue;
            }
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $name = trim((string) ($proposal['display_name'] ?? $payload['display_name'] ?? ''));
            foreach (
                [
                    'customer' => ['field' => 'customer_number', 'doc' => $customerDoc, 'alloc' => $custAlloc, 'used' => &$usedCustomer],
                    'supplier' => ['field' => 'supplier_number', 'doc' => $supplierDoc, 'alloc' => $suppAlloc, 'used' => &$usedSupplier],
                ] as $kind => $meta
            ) {
                $field = (string) $meta['field'];
                $number = trim((string) ($payload[$field] ?? ''));
                if ($number === '' || self::matchesFormat($number, $meta['doc'])) {
                    continue;
                }
                $key = $row . ':' . $kind;
                if (isset($openKeys[$key])) {
                    continue;
                }
                $neu = '';
                for ($i = 0; $i < 200; $i++) {
                    $candidate = trim((string) $meta['alloc']['next']());
                    if ($candidate === '' || isset($meta['used'][$candidate]) || $candidate === $number) {
                        continue;
                    }
                    $neu = $candidate;
                    $meta['used'][$candidate] = true;
                    break;
                }
                if ($neu === '') {
                    continue;
                }
                $remaps[] = [
                    'row' => $row,
                    'display_name' => $name,
                    'kind' => $kind,
                    'alt' => $number,
                    'neu' => $neu,
                ];
                $openKeys[$key] = true;
                $proposalRemaps = is_array($proposal['remaps'] ?? null) ? $proposal['remaps'] : [];
                $proposalRemaps[] = ['kind' => $kind, 'alt' => $number, 'neu' => $neu];
                $proposal['remaps'] = $proposalRemaps;
                $proposals[$pIdx] = $proposal;
                $added++;
            }
        }

        $staging['proposals'] = $proposals;
        $staging['remaps'] = $remaps;

        return ['staging' => $staging, 'added' => $added];
    }

    /**
     * CI5: offene Mitarbeiter-Verdachtszeilen für Review-UI.
     *
     * @param array<string, mixed>|null $staging
     * @return list<array{
     *   row: int,
     *   display_name: string,
     *   role_hint: string,
     *   create_calendar_requested: bool,
     *   customer_number: string,
     *   supplier_number: string
     * }>
     */
    public static function staffSuspectReviewRows(?array $staging = null): array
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
            if (empty($proposal['staff_suspect'])) {
                continue;
            }
            if (!empty($proposal['staff_decision'])) {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            if ($row < 1) {
                continue;
            }
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $role = trim((string) ($payload['contact_role'] ?? ''));
            $out[] = [
                'row' => $row,
                'display_name' => trim((string) ($proposal['display_name'] ?? $payload['display_name'] ?? '')),
                'role_hint' => self::staffRoleHint($role),
                'create_calendar_requested' => !empty($proposal['create_calendar'])
                    || !empty($staging['create_calendar_requested']),
                'customer_number' => trim((string) ($payload['customer_number'] ?? '')),
                'supplier_number' => trim((string) ($payload['supplier_number'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * CI5: Entscheidung Mitarbeiter / Geschäftspartner (kein ContactRepository::save).
     * Kalender nur bei endgültigem Mitarbeiter und gesetztem Import-Haken (CI5b).
     *
     * @param array<string, mixed> $staging
     * @param array<string|int, mixed> $posted staff_row[Zeile][decision]
     * @param callable(): string $nextCustomer
     * @param callable(): string $nextSupplier
     * @param array<string, mixed> $customerDocument
     * @param array<string, mixed> $supplierDocument
     * @return array{staging: array<string, mixed>, decided: int, pending: int, as_employee: int, as_partner: int}
     */
    public static function applyStaffDecisions(
        array $staging,
        array $posted,
        callable $nextCustomer,
        callable $nextSupplier,
        array $customerDocument,
        array $supplierDocument
    ): array {
        $proposals = is_array($staging['proposals'] ?? null) ? $staging['proposals'] : [];
        $decided = 0;
        $asEmployee = 0;
        $asPartner = 0;
        $calendarRequested = !empty($staging['create_calendar_requested']);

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
            if ($decision !== 'employee' && $decision !== 'partner') {
                continue;
            }
            $decisions[$row] = $decision;
        }

        foreach ($proposals as $pIdx => $proposal) {
            if (!is_array($proposal) || !empty($proposal['skipped']) || empty($proposal['staff_suspect'])) {
                continue;
            }
            if (!empty($proposal['staff_decision'])) {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            if ($row < 1 || !isset($decisions[$row])) {
                continue;
            }
            $decision = $decisions[$row];
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $rowCalendarWanted = !empty($proposal['create_calendar']) || $calendarRequested;

            if ($decision === 'employee') {
                $payload['contact_role'] = 'dg_eigenmitarbeiter';
                $proposal['create_calendar'] = $rowCalendarWanted;
                $proposal['staff_decision'] = 'employee';
                $asEmployee++;
            } else {
                // Geschäftspartner: Nummern-Logik wie Sonstiges (beide Nummern sicherstellen)
                $resolved = self::resolveBoth(
                    trim((string) ($payload['customer_number'] ?? '')),
                    trim((string) ($payload['supplier_number'] ?? '')),
                    $customerDocument,
                    $supplierDocument,
                    $nextCustomer,
                    $nextSupplier
                );
                $payload['customer_number'] = $resolved['customer_number'];
                $payload['supplier_number'] = $resolved['supplier_number'];
                $payload['contact_role'] = 'dg_kunde';
                if ($resolved['note_append'] !== '') {
                    $oldNote = trim((string) ($payload['contact_note'] ?? ''));
                    $payload['contact_note'] = $oldNote === ''
                        ? $resolved['note_append']
                        : ($oldNote . "\n" . $resolved['note_append']);
                }
                if (!empty($resolved['allocated_customer'])) {
                    $proposal['allocated_customer'] = true;
                }
                if (!empty($resolved['allocated_supplier'])) {
                    $proposal['allocated_supplier'] = true;
                }
                if ($resolved['remaps'] !== []) {
                    $existingRemaps = is_array($proposal['remaps'] ?? null) ? $proposal['remaps'] : [];
                    foreach ($resolved['remaps'] as $remap) {
                        if (!is_array($remap)) {
                            continue;
                        }
                        $existingRemaps[] = $remap;
                        $stagingRemap = array_merge($remap, [
                            'row' => $row,
                            'display_name' => trim((string) ($proposal['display_name'] ?? '')),
                            'accepted' => true,
                        ]);
                        $staging['remaps'] = is_array($staging['remaps'] ?? null) ? $staging['remaps'] : [];
                        $staging['remaps'][] = $stagingRemap;
                    }
                    $proposal['remaps'] = $existingRemaps;
                }
                $proposal['create_calendar'] = false;
                $proposal['staff_decision'] = 'partner';
                $asPartner++;
            }

            $proposal['payload'] = $payload;
            $proposal['staff_suspect'] = true;
            $proposals[$pIdx] = $proposal;
            $decided++;
        }

        $staging['proposals'] = $proposals;
        $staging = self::attachConflicts($staging);
        $pending = count(self::staffSuspectReviewRows($staging));

        return [
            'staging' => $staging,
            'decided' => $decided,
            'pending' => $pending,
            'as_employee' => $asEmployee,
            'as_partner' => $asPartner,
        ];
    }

    /**
     * Session-Wrapper CI5.
     *
     * @param array<string|int, mixed> $posted
     * @return array{decided: int, pending: int, as_employee: int, as_partner: int}|null
     */
    public static function resolveStaffFromPost(array $posted): ?array
    {
        $staging = self::getStaging();
        if ($staging === null) {
            return null;
        }
        $customerDoc = Database::isConfigured()
            ? NumberRangeSettings::document('customer')
            : NumberRangeSettings::documentDefaults();
        $supplierDoc = Database::isConfigured()
            ? NumberRangeSettings::document('supplier')
            : NumberRangeSettings::documentDefaults();
        $custAlloc = self::makeAllocator($customerDoc);
        $suppAlloc = self::makeAllocator($supplierDoc);
        $usedCustomer = [];
        $usedSupplier = [];
        foreach ($staging['proposals'] ?? [] as $proposal) {
            if (!is_array($proposal) || !empty($proposal['skipped'])) {
                continue;
            }
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $c = trim((string) ($payload['customer_number'] ?? ''));
            $s = trim((string) ($payload['supplier_number'] ?? ''));
            if ($c !== '') {
                $usedCustomer[$c] = true;
            }
            if ($s !== '') {
                $usedSupplier[$s] = true;
            }
        }
        $nextCustomer = static function () use ($custAlloc, &$usedCustomer): string {
            for ($i = 0; $i < 50; $i++) {
                $n = $custAlloc['next']();
                if (!isset($usedCustomer[$n])) {
                    $usedCustomer[$n] = true;

                    return $n;
                }
            }

            return $custAlloc['next']();
        };
        $nextSupplier = static function () use ($suppAlloc, &$usedSupplier): string {
            for ($i = 0; $i < 50; $i++) {
                $n = $suppAlloc['next']();
                if (!isset($usedSupplier[$n])) {
                    $usedSupplier[$n] = true;

                    return $n;
                }
            }

            return $suppAlloc['next']();
        };

        $result = self::applyStaffDecisions(
            $staging,
            $posted,
            $nextCustomer,
            $nextSupplier,
            $customerDoc,
            $supplierDoc
        );
        self::storeStaging($result['staging']);

        return [
            'decided' => $result['decided'],
            'pending' => $result['pending'],
            'as_employee' => $result['as_employee'],
            'as_partner' => $result['as_partner'],
        ];
    }

    /**
     * POST: Alle offenen Konflikte mit dem freien Nummernvorschlag korrigieren.
     *
     * @return array{resolved: int, pending: int, skipped_rows: int, errors: list<string>}|null
     */
    public static function reallocateAllOpenConflictsFromPost(): ?array
    {
        $staging = self::getStaging();
        if ($staging === null) {
            return null;
        }
        $posted = [];
        foreach (self::conflictReviewRows($staging) as $conflict) {
            if (!is_array($conflict)) {
                continue;
            }
            $row = (int) ($conflict['row'] ?? 0);
            $kind = (string) ($conflict['kind'] ?? '');
            if ($row < 1 || ($kind !== 'customer' && $kind !== 'supplier')) {
                continue;
            }
            $suggested = trim((string) ($conflict['suggested_number'] ?? ''));
            $current = trim((string) ($conflict['number'] ?? ''));
            if ($suggested === '' || $suggested === $current) {
                continue;
            }
            $posted[(string) $row][$kind] = [
                'action' => 'correct',
                'number' => $suggested,
            ];
        }
        if ($posted === []) {
            return ['resolved' => 0, 'pending' => 0, 'skipped_rows' => 0, 'errors' => []];
        }

        return self::resolveConflictsFromPost($posted);
    }

    /**
     * CI8: Prüflisten leer und mindestens ein speicherbarer Vorschlag.
     */
    public static function isReadyToCommit(?array $staging = null): bool
    {
        $staging ??= self::getStaging();
        if ($staging === null) {
            return false;
        }
        if (self::remapReviewRows($staging) !== []) {
            return false;
        }
        if (self::conflictReviewRows($staging) !== []) {
            return false;
        }
        if (self::staffSuspectReviewRows($staging) !== []) {
            return false;
        }
        if (self::identityReviewRows($staging) !== []) {
            return false;
        }

        return self::committableProposals($staging) !== [];
    }

    /**
     * @param array<string, mixed>|null $staging
     * @return list<array<string, mixed>>
     */
    public static function committableProposals(?array $staging = null): array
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
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            if (trim((string) ($payload['login'] ?? '')) === '') {
                continue;
            }
            $out[] = $proposal;
        }

        return $out;
    }

    /**
     * CI8: Vorschläge speichern (kein DB-Hardcode — Save/Kalender/Nummernkreis injizierbar).
     *
     * @param array<string, mixed> $staging
     * @param callable(array<string, mixed>, ?int): int $saveContact payload + existingId → contactId
     * @param callable(int, array<string, mixed>): void|null $afterSave contactId + proposal
     * @param callable(int, int): void|null $advanceRanges customerCount, supplierCount
     * @param callable(string): (?array{id: int, label: string})|null $findCustomerOwner
     * @param callable(string): (?array{id: int, label: string})|null $findSupplierOwner
     * @return array{
     *   ok: bool,
     *   imported: int,
     *   updated: int,
     *   skipped: int,
     *   errors: list<string>,
     *   staging: array<string, mixed>|null,
     *   blocked_by_reviews: bool
     * }
     */
    public static function commitProposals(
        array $staging,
        callable $saveContact,
        ?callable $afterSave = null,
        ?callable $advanceRanges = null,
        ?callable $findCustomerOwner = null,
        ?callable $findSupplierOwner = null
    ): array {
        $formatGate = self::ensureFormatRemaps($staging);
        $staging = $formatGate['staging'];
        $staging = self::attachConflicts(
            $staging,
            $findCustomerOwner ?? [self::class, 'findCustomerOwner'],
            $findSupplierOwner ?? [self::class, 'findSupplierOwner']
        );
        if (!self::isReadyToCommit($staging)) {
            return [
                'ok' => false,
                'imported' => 0,
                'updated' => 0,
                'skipped' => 0,
                'errors' => ['Import ist noch nicht speicherbereit — offene Prüflisten zuerst erledigen.'],
                'staging' => $staging,
                'blocked_by_reviews' => true,
            ];
        }

        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];
        $customerAlloc = 0;
        $supplierAlloc = 0;
        $remaining = [];
        $customerDoc = NumberRangeSettings::document('customer');
        $supplierDoc = NumberRangeSettings::document('supplier');
        $findCustomerOwner ??= [self::class, 'findCustomerOwner'];
        $findSupplierOwner ??= [self::class, 'findSupplierOwner'];

        /** @var array<string, int> $usedCustomer */
        $usedCustomer = [];
        /** @var array<string, int> $usedSupplier */
        $usedSupplier = [];
        foreach ($staging['proposals'] ?? [] as $proposal) {
            if (!is_array($proposal) || !empty($proposal['skipped'])) {
                continue;
            }
            $row = max(0, (int) ($proposal['row'] ?? 0));
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $c = trim((string) ($payload['customer_number'] ?? ''));
            $s = trim((string) ($payload['supplier_number'] ?? ''));
            if ($c !== '' && $row > 0) {
                $usedCustomer[$c] = $row;
            }
            if ($s !== '' && $row > 0) {
                $usedSupplier[$s] = $row;
            }
        }

        foreach ($staging['proposals'] ?? [] as $proposal) {
            if (!is_array($proposal)) {
                continue;
            }
            if (!empty($proposal['skipped'])) {
                $skipped++;
                continue;
            }
            $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
            $login = trim((string) ($payload['login'] ?? ''));
            $row = max(0, (int) ($proposal['row'] ?? 0));
            if ($login === '') {
                $errors[] = 'Zeile ' . $row . ': Benutzername fehlt — nicht gespeichert.';
                $remaining[] = $proposal;
                continue;
            }
            $existingId = isset($proposal['existing_id']) && $proposal['existing_id'] !== null
                ? (int) $proposal['existing_id']
                : null;
            if ($existingId !== null && $existingId < 1) {
                $existingId = null;
            }
            $numberErrors = [];
            foreach (
                [
                    'customer' => [
                        'field' => 'customer_number',
                        'doc' => $customerDoc,
                        'find' => $findCustomerOwner,
                        'used' => $usedCustomer,
                    ],
                    'supplier' => [
                        'field' => 'supplier_number',
                        'doc' => $supplierDoc,
                        'find' => $findSupplierOwner,
                        'used' => $usedSupplier,
                    ],
                ] as $kind => $meta
            ) {
                $num = trim((string) ($payload[$meta['field']] ?? ''));
                if ($num === '') {
                    continue;
                }
                $used = $meta['used'];
                if (($used[$num] ?? null) === $row) {
                    unset($used[$num]);
                }
                $err = self::numberValidationError(
                    $num,
                    $kind,
                    $meta['doc'],
                    null,
                    $meta['find'],
                    $used,
                    $row,
                    $existingId
                );
                if ($err !== null) {
                    $numberErrors[] = $err;
                }
            }
            if ($numberErrors !== []) {
                foreach ($numberErrors as $err) {
                    $errors[] = 'Zeile ' . $row . ': ' . $err;
                }
                $remaining[] = $proposal;
                continue;
            }
            try {
                $contactId = (int) $saveContact($payload, $existingId);
                if ($existingId !== null) {
                    $updated++;
                } else {
                    $imported++;
                }
                if (!empty($proposal['allocated_customer'])) {
                    $customerAlloc++;
                }
                if (!empty($proposal['allocated_supplier'])) {
                    $supplierAlloc++;
                }
                if ($afterSave !== null) {
                    $afterSave($contactId, $proposal);
                }
            } catch (Throwable $e) {
                $errors[] = 'Zeile ' . (int) ($proposal['row'] ?? 0) . ': ' . $e->getMessage();
                $remaining[] = $proposal;
            }
        }

        if ($advanceRanges !== null && ($customerAlloc > 0 || $supplierAlloc > 0)) {
            $advanceRanges($customerAlloc, $supplierAlloc);
        }

        if ($remaining === [] && $errors === []) {
            return [
                'ok' => true,
                'imported' => $imported,
                'updated' => $updated,
                'skipped' => $skipped,
                'errors' => [],
                'staging' => null,
                'blocked_by_reviews' => false,
            ];
        }

        // Teil-Erfolg: nur Rest behalten
        $staging['proposals'] = $remaining;
        $staging['remaps'] = [];
        $staging = self::attachConflicts(
            $staging,
            $findCustomerOwner ?? [self::class, 'findCustomerOwner'],
            $findSupplierOwner ?? [self::class, 'findSupplierOwner']
        );

        return [
            'ok' => $imported + $updated > 0 && $remaining === [],
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => $errors,
            'staging' => $staging,
            'blocked_by_reviews' => false,
        ];
    }

    /**
     * Zähler so setzen, dass die nächste Allokation hinter rein numerischen
     * bereits belegten Werten liegt (bei Muster {NR} ohne Präfix typisch).
     *
     * @param array<string, mixed> $document
     * @param array<string, true> $used
     * @return array<string, mixed>
     */
    private static function documentPastUsedNumbers(array $document, array $used): array
    {
        $seq = InvoiceNumberBuilder::sequenceCounter($document);
        $maxSeq = $seq;
        foreach (array_keys($used) as $number) {
            $number = trim((string) $number);
            if ($number !== '' && preg_match('/^\d+$/', $number) === 1) {
                $maxSeq = max($maxSeq, ((int) $number) + 1);
            }
        }
        $document['counter'] = (string) $maxSeq;

        return $document;
    }

    private static function staffRoleHint(string $role): string
    {
        if (ContactRepository::isStaffContactRole($role)) {
            return 'Mitarbeiter';
        }
        if ($role === 'dg_kunde' || $role === 'kunde') {
            return 'Kunde';
        }

        return $role !== '' ? $role : 'unbekannt';
    }

    private static function ownerLabelFromContact(Contact $contact): string
    {
        $label = trim($contact->listLabel());
        if ($label === '') {
            $label = trim($contact->login);
        }

        return ($label !== '' ? $label : 'Kontakt') . ' (#' . $contact->id . ')';
    }

    private static function placeholderRegex(string $key, int $pad, string $base): string
    {
        return match ($key) {
            'NR', 'NUMMER', 'NUM' => self::nrRegex($pad, $base),
            'JJJJ', 'YYYY' => '\d{4}',
            'JJ', 'YY' => '\d{2}',
            'MM' => '\d{2}',
            'MMK', 'MRZ' => '[A-Za-zÄÖÜäöüß]{3}',
            'MMV', 'MAERZ' => '[A-Za-zÄÖÜäöüß]+',
            'JJJJMMTT', 'YYYYMMDD' => '\d{8}',
            'JJMMTT', 'YYMMDD' => '\d{6}',
            'TTMMJJ', 'DDMMYY' => '\d{6}',
            'TTMMJJJJ', 'DDMMYYYY' => '\d{8}',
            'TS', 'TIMESTAMP' => '\d+',
            'LAND', 'COUNTRY' => '[A-Za-z]{2}',
            'KW' => '\d{2}',
            'KWKW' => 'KW\d{2}',
            'Q' => '[1-4]',
            'QQ' => 'Q[1-4]',
            'KUNDE', 'KUNDENNUMMER', 'FIRMA', 'FIRMENID' => '.+?',
            default => '.+?',
        };
    }

    private static function nrRegex(int $pad, string $base): string
    {
        if ($base === 'hex') {
            return $pad > 0 ? '[0-9A-Fa-f]{' . $pad . ',}' : '[0-9A-Fa-f]+';
        }
        if ($base === 'octal') {
            return $pad > 0 ? '[0-7]{' . $pad . ',}' : '[0-7]+';
        }

        return $pad > 0 ? '\d{' . $pad . ',}' : '\d+';
    }
}
