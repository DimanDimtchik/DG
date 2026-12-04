<?php
declare(strict_types=1);

/**
 * CSV/Excel-Import für Kontakte (Installation + laufendes CRM).
 * Abgleich bestehender Kontakte: E-Mail, Login, Kunden-/Lieferantennummer.
 */
final class InstallContactImporter
{
    private const BATCH_SIZE = 40;

    /**
     * @param array{
     *   default_role?: string,
     *   force_role?: string|null,
     *   create_calendar?: bool,
     *   calendar_area_id?: int,
     *   on_duplicate?: 'skip'|'update_empty'|'update_all',
     *   seen?: array{email: array<string, true>, login: array<string, true>},
     *   stage_reviews?: bool,
     *   sonstiges_proposals?: list<array<string, mixed>>,
     *   soft_match_proposals?: list<array<string, mixed>>,
     *   soft_candidates?: list<Contact|array<string, mixed>>,
     *   sonstiges_next_customer?: callable(): string,
     *   sonstiges_next_supplier?: callable(): string,
     *   sonstiges_customer_document?: array<string, mixed>,
     *   sonstiges_supplier_document?: array<string, mixed>
     * } $options
     * @return array{
     *   done: bool,
     *   progress: int,
     *   imported: int,
     *   updated: int,
     *   skipped: int,
     *   duplicates: int,
     *   errors: list<string>,
     *   message: string,
     *   next_offset?: int,
     *   seen?: array{email: array<string, true>, login: array<string, true>},
     *   staged?: bool,
     *   sonstiges_proposals?: list<array<string, mixed>>,
     *   soft_match_proposals?: list<array<string, mixed>>
     * }
     */
    public static function importBatch(
        string $path,
        int $offset,
        string $source = 'other',
        array $options = []
    ): array {
        $rows = InstallCsvHelper::readRows($path);
        if (count($rows) < 2) {
            return [
                'done' => true,
                'progress' => 100,
                'imported' => 0,
                'updated' => 0,
                'skipped' => 0,
                'duplicates' => 0,
                'errors' => ['Die Datei enthält keine Datenzeilen.'],
                'message' => 'Keine Datenzeilen gefunden.',
                'seen' => $options['seen'] ?? ['email' => [], 'login' => []],
                'staged' => ContactImportSonstigesNumbers::isMode((string) ($options['default_role'] ?? '')),
                'sonstiges_proposals' => $options['sonstiges_proposals'] ?? [],
                'soft_match_proposals' => $options['soft_match_proposals'] ?? [],
            ];
        }

        $defaultRole = trim((string) ($options['default_role'] ?? 'kunde'));
        if ($defaultRole === '') {
            $defaultRole = 'kunde';
        }
        $forceRole = isset($options['force_role']) && is_string($options['force_role'])
            ? trim($options['force_role'])
            : null;
        if ($forceRole === '') {
            $forceRole = null;
        }
        $isSonstiges = ContactImportSonstigesNumbers::isMode($defaultRole)
            || ($forceRole !== null && ContactImportSonstigesNumbers::isMode($forceRole));
        $stageReviews = !empty($options['stage_reviews']) || $isSonstiges;
        // Nummern je Modus: ContactImportSonstigesNumbers::resolveForMode / resolveOne
        $importMode = ContactImportSonstigesNumbers::normalizeImportMode(
            $forceRole !== null && !ContactImportSonstigesNumbers::isMode($forceRole)
                ? $forceRole
                : $defaultRole
        );
        $createCalendar = !empty($options['create_calendar']);
        $calendarAreaId = max(0, (int) ($options['calendar_area_id'] ?? 0));
        $onDuplicate = (string) ($options['on_duplicate'] ?? 'skip');
        if (!in_array($onDuplicate, ['skip', 'update_empty', 'update_all'], true)) {
            $onDuplicate = 'skip';
        }
        $seen = is_array($options['seen'] ?? null) ? $options['seen'] : ['email' => [], 'login' => []];
        if (!isset($seen['email']) || !is_array($seen['email'])) {
            $seen['email'] = [];
        }
        if (!isset($seen['login']) || !is_array($seen['login'])) {
            $seen['login'] = [];
        }
        /** @var list<array<string, mixed>> $sonstigesProposals */
        $sonstigesProposals = is_array($options['sonstiges_proposals'] ?? null)
            ? $options['sonstiges_proposals']
            : [];
        /** @var list<array<string, mixed>> $softMatchProposals */
        $softMatchProposals = is_array($options['soft_match_proposals'] ?? null)
            ? $options['soft_match_proposals']
            : [];
        /** @var list<Contact|array<string, mixed>> $softCandidates */
        $softCandidates = is_array($options['soft_candidates'] ?? null)
            ? $options['soft_candidates']
            : [];
        $sonstigesNextCustomer = is_callable($options['sonstiges_next_customer'] ?? null)
            ? $options['sonstiges_next_customer']
            : null;
        $sonstigesNextSupplier = is_callable($options['sonstiges_next_supplier'] ?? null)
            ? $options['sonstiges_next_supplier']
            : null;
        $sonstigesCustomerDoc = is_array($options['sonstiges_customer_document'] ?? null)
            ? $options['sonstiges_customer_document']
            : NumberRangeSettings::documentDefaults();
        $sonstigesSupplierDoc = is_array($options['sonstiges_supplier_document'] ?? null)
            ? $options['sonstiges_supplier_document']
            : NumberRangeSettings::documentDefaults();
        if ($isSonstiges && ($sonstigesNextCustomer === null || $sonstigesNextSupplier === null)) {
            $custAlloc = ContactImportSonstigesNumbers::makeAllocator(
                is_array($options['sonstiges_customer_document'] ?? null)
                    ? $options['sonstiges_customer_document']
                    : (Database::isConfigured() ? NumberRangeSettings::document('customer') : NumberRangeSettings::documentDefaults())
            );
            $suppAlloc = ContactImportSonstigesNumbers::makeAllocator(
                is_array($options['sonstiges_supplier_document'] ?? null)
                    ? $options['sonstiges_supplier_document']
                    : (Database::isConfigured() ? NumberRangeSettings::document('supplier') : NumberRangeSettings::documentDefaults())
            );
            $sonstigesNextCustomer = $custAlloc['next'];
            $sonstigesNextSupplier = $suppAlloc['next'];
            $sonstigesCustomerDoc = $custAlloc['document'];
            $sonstigesSupplierDoc = $suppAlloc['document'];
        }

        $map = InstallCsvHelper::mapColumns($rows[0], InstallCsvHelper::mergeAliases([
            'salutation' => ['anrede', 'salutation'],
            'first_name' => ['vorname', 'first_name'],
            'last_name' => ['nachname', 'last_name'],
            'company_name' => ['firma', 'firmenname', 'company', 'company_name'],
            'display_name' => ['anzeigename', 'display_name', 'name', 'mitarbeiter', 'employee', 'full_name'],
            'email' => ['email', 'e_mail', 'mail'],
            'phone_1' => ['telefon', 'phone', 'phone_1', 'tel'],
            'customer_number' => [
                'kundennummer', 'customer_number', 'kdnr',
                'mitarbeiternummer', 'mitarbeiter_nr', 'employee_number', 'personal_nr',
            ],
            'supplier_number' => ['lieferantennummer', 'supplier_number', 'liefnr'],
            'tax_number' => ['steuernummer', 'tax_number'],
            'vat_id' => ['ust_idnr', 'ust_id', 'vat_id', 'ustid'],
            'street' => ['strasse', 'straße', 'street', 'address1_street'],
            'postal' => ['plz', 'postal', 'postleitzahl'],
            'city' => ['ort', 'stadt', 'city'],
            'country' => ['land', 'country'],
            'contact_role' => ['rolle', 'contact_role', 'typ'],
            'login' => ['login', 'benutzername', 'username', 'personalnummer'],
        ], InstallImportSourcePresets::contactAliases($source)));

        $dataRows = count($rows) - 1;
        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $duplicates = 0;
        $errors = [];
        $processed = 0;
        $start = max(1, $offset + 1);

        for ($i = $start, $count = count($rows); $i < $count && $processed < self::BATCH_SIZE; $i++) {
            $line = $rows[$i];
            if (InstallCsvHelper::isEmptyRow($line)) {
                continue;
            }

            $raw = InstallCsvHelper::rowFromMap($map, $line);
            try {
                $salutation = $raw['salutation'] ?? '';
                $companyName = $raw['company_name'] ?? '';
                if ($salutation === '' && $companyName !== '') {
                    $salutation = 'Firma';
                }

                $displayName = $raw['display_name'] ?? '';
                $firstName = $raw['first_name'] ?? '';
                $lastName = $raw['last_name'] ?? '';
                if ($displayName === '') {
                    $displayName = $salutation === 'Firma' && $companyName !== ''
                        ? $companyName
                        : trim($firstName . ' ' . $lastName);
                }
                if ($displayName === '') {
                    throw new InvalidArgumentException('Name fehlt.');
                }
                if ($firstName === '' && $lastName === '' && $salutation !== 'Firma') {
                    $parts = preg_split('/\s+/', $displayName, 2) ?: [];
                    $firstName = trim((string) ($parts[0] ?? $displayName));
                    $lastName = trim((string) ($parts[1] ?? ''));
                }

                $email = trim((string) ($raw['email'] ?? ''));
                $loginFromFile = trim((string) ($raw['login'] ?? ''));
                $customerNumber = trim((string) ($raw['customer_number'] ?? ''));
                $supplierNumber = trim((string) ($raw['supplier_number'] ?? ''));

                $emailKey = $email !== '' ? strtolower($email) : '';
                if ($emailKey !== '' && isset($seen['email'][$emailKey])) {
                    $duplicates++;
                    $skipped++;
                    $errors[] = 'Zeile ' . ($i + 1) . ': Doppelte E-Mail in der Datei — übersprungen.';
                    $processed++;
                    $offset = $i;
                    continue;
                }

                $existing = self::findExistingContact($email, $loginFromFile, $customerNumber, $supplierNumber);
                $matchHint = $existing !== null ? self::matchHint($existing, $email, $loginFromFile, $customerNumber, $supplierNumber) : '';
                // CD3b: Soft nur wenn hart leer — nie on_duplicate auto-anwenden.
                $softMatchFlag = null;
                if ($existing === null) {
                    $softHint = self::findSoftMatchHint(
                        [
                            'vat_id' => $raw['vat_id'] ?? '',
                            'tax_number' => $raw['tax_number'] ?? '',
                            'company' => $companyName,
                            'first_name' => $firstName,
                            'last_name' => $lastName,
                            'phone' => $raw['phone_1'] ?? '',
                            'postal' => $raw['postal'] ?? '',
                            'postal_code' => $raw['postal'] ?? '',
                            'city' => $raw['city'] ?? '',
                            'street' => $raw['street'] ?? '',
                        ],
                        $softCandidates
                    );
                    $softMatchFlag = $softHint !== null
                        ? ContactImportSoftMatch::proposalFlagFromMatch($softHint)
                        : null;
                }

                $roleRaw = $forceRole ?? ($raw['contact_role'] ?? '');
                if ($roleRaw === '') {
                    $roleRaw = $defaultRole;
                }
                if ($isSonstiges && ContactImportSonstigesNumbers::isMode($roleRaw)) {
                    $roleRaw = 'kunde';
                }
                $role = self::normalizeRoleInput($roleRaw);
                $staffSuspect = false;
                if ($isSonstiges) {
                    $rowRoleRaw = trim((string) ($raw['contact_role'] ?? ''));
                    $rowRole = $rowRoleRaw !== '' ? self::normalizeRoleInput($rowRoleRaw) : '';
                    $forcedStaff = $forceRole !== null
                        && !ContactImportSonstigesNumbers::isMode($forceRole)
                        && ContactRepository::isStaffContactRole(self::normalizeRoleInput($forceRole));
                    if ($forceRole !== null && ContactImportSonstigesNumbers::isMode($forceRole)) {
                        $role = 'dg_kunde';
                        $staffSuspect = false;
                    } elseif ($forcedStaff) {
                        // Erzwungener Default Mitarbeiter → Review (CI5), nicht still übernehmen
                        $role = self::normalizeRoleInput($forceRole);
                        $staffSuspect = true;
                    } elseif ($rowRole !== '' && ContactRepository::isStaffContactRole($rowRole)) {
                        $role = $rowRole;
                        $staffSuspect = true;
                    } elseif (ContactImportSonstigesNumbers::isMode($defaultRole) && $rowRoleRaw === '') {
                        $role = 'dg_kunde';
                    }
                }

                // Eigenmitarbeiter / Mitarbeiter: leere Firma → eigener Firmenname aus Einstellungen
                if ($companyName === '' && ContactRepository::isStaffContactRole($role)) {
                    $companyName = CompanySettings::displayName();
                }

                $payload = [
                    'salutation' => $salutation,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'display_name' => $displayName,
                    'company_name' => $companyName,
                    'email' => $email,
                    'phone_1' => $raw['phone_1'] ?? '',
                    'customer_number' => $customerNumber,
                    'supplier_number' => $supplierNumber,
                    'tax_number' => $raw['tax_number'] ?? '',
                    'vat_id' => $raw['vat_id'] ?? '',
                    'address1_street' => $raw['street'] ?? '',
                    'address1_postal' => $raw['postal'] ?? '',
                    'address1_city' => $raw['city'] ?? '',
                    'address1_country' => ($raw['country'] ?? '') !== '' ? $raw['country'] : 'DE',
                    'contact_role' => $role,
                ];

                if ($isSonstiges) {
                    if ($sonstigesNextCustomer === null || $sonstigesNextSupplier === null) {
                        throw new RuntimeException('Sonstiges-Nummernkreis nicht initialisiert.');
                    }
                    $resolved = ContactImportSonstigesNumbers::resolveBoth(
                        $customerNumber,
                        $supplierNumber,
                        $sonstigesCustomerDoc,
                        $sonstigesSupplierDoc,
                        $sonstigesNextCustomer,
                        $sonstigesNextSupplier
                    );
                    $payload['customer_number'] = $resolved['customer_number'];
                    $payload['supplier_number'] = $resolved['supplier_number'];
                    if ($resolved['note_append'] !== '') {
                        $payload['contact_note'] = $resolved['note_append'];
                    }

                    if ($existing !== null && $onDuplicate === 'skip') {
                        $duplicates++;
                        $skipped++;
                        $errors[] = 'Zeile ' . ($i + 1) . ': bereits vorhanden (' . $matchHint . ') — übersprungen.';
                        self::markSeen($seen, $emailKey, $existing->login);
                        $processed++;
                        $offset = $i;
                        continue;
                    }

                    $login = '';
                    if ($existing !== null) {
                        $login = $existing->login;
                        $form = ContactRepository::toForm($existing);
                        $merged = self::mergeIncoming($form, $payload, $onDuplicate === 'update_all');
                        $merged['login'] = $login;
                        $merged['customer_number'] = $payload['customer_number'];
                        $merged['supplier_number'] = $payload['supplier_number'];
                        if (!empty($payload['contact_note'])) {
                            $oldNote = trim((string) ($form['contact_note'] ?? ''));
                            $merged['contact_note'] = $oldNote === ''
                                ? $payload['contact_note']
                                : ($oldNote . "\n" . $payload['contact_note']);
                        }
                        $merged['contact_role'] = $role;
                        $payload = $merged;
                    } else {
                        $loginBase = $loginFromFile !== '' ? $loginFromFile : ($email !== '' ? $email : $displayName);
                        $login = InstallCsvHelper::uniqueLogin(
                            $loginBase,
                            static fn (string $candidate): bool => ContactRepository::loginExists($candidate)
                                || isset($seen['login'][strtolower($candidate)])
                        );
                        $payload['login'] = $login;
                    }

                    $identitySuspect = false;
                    $identityReasons = [];
                    $identityExisting = [];
                    $identityIncoming = [];
                    if ($existing !== null) {
                        $formIdent = ContactRepository::toForm($existing);
                        $identityExisting = [
                            'display_name' => trim((string) ($formIdent['display_name'] ?? '')),
                            'first_name' => trim((string) ($formIdent['first_name'] ?? '')),
                            'last_name' => trim((string) ($formIdent['last_name'] ?? '')),
                            'company_name' => trim((string) ($formIdent['company_name'] ?? '')),
                            'tax_number' => trim((string) ($formIdent['tax_number'] ?? '')),
                        ];
                        $identityIncoming = [
                            'display_name' => $displayName,
                            'first_name' => $firstName,
                            'last_name' => $lastName,
                            'company_name' => $companyName,
                            'tax_number' => trim((string) ($payload['tax_number'] ?? '')),
                        ];
                        $identityMismatch = ContactImportSonstigesNumbers::detectIdentityMismatch(
                            $identityExisting,
                            $identityIncoming
                        );
                        if ($identityMismatch !== null) {
                            $identitySuspect = true;
                            $identityReasons = $identityMismatch['reasons'] ?? [];
                        }
                    }

                    // Soft: existing_id bleibt null (kein stilles Merge); soft_match für CD4.
                    $sonstigesProposals[] = [
                        'row' => $i + 1,
                        'display_name' => $displayName,
                        'payload' => $payload,
                        'remaps' => $resolved['remaps'],
                        'existing_id' => $existing !== null ? $existing->id : null,
                        'staff_suspect' => $staffSuspect,
                        'soft_match' => $softMatchFlag,
                        'identity_suspect' => $identitySuspect,
                        'identity_reasons' => $identityReasons,
                        'identity_existing' => $identityExisting,
                        'identity_incoming' => $identityIncoming,
                        'match_hint' => $matchHint,
                        'create_calendar' => $createCalendar && ContactRepository::isStaffContactRole($role),
                        'calendar_area_id' => $calendarAreaId,
                        'allocated_customer' => !empty($resolved['allocated_customer']),
                        'allocated_supplier' => !empty($resolved['allocated_supplier']),
                    ];
                    self::markSeen($seen, $emailKey, $login);
                    $processed++;
                    $offset = $i;
                    continue;
                }

                if ($existing !== null) {
                    if ($onDuplicate === 'skip') {
                        $duplicates++;
                        $skipped++;
                        $errors[] = 'Zeile ' . ($i + 1) . ': bereits vorhanden (' . $matchHint . ') — übersprungen.';
                        self::markSeen($seen, $emailKey, $existing->login);
                        $processed++;
                        $offset = $i;
                        continue;
                    }

                    $form = ContactRepository::toForm($existing);
                    $merged = self::mergeIncoming($form, $payload, $onDuplicate === 'update_all');
                    $merged['login'] = $existing->login;
                    if ($forceRole !== null) {
                        $merged['contact_role'] = $role;
                    } elseif ($onDuplicate === 'update_all' || trim((string) ($form['contact_role'] ?? '')) === '') {
                        $merged['contact_role'] = $role;
                    }
                    $contactId = ContactRepository::save($merged, $existing->id);
                    $updated++;
                    self::markSeen($seen, $emailKey, $existing->login);
                } elseif ($softMatchFlag !== null) {
                    // CD3b: weicher Treffer → Prüfliste, kein auto create/update.
                    $loginBase = $loginFromFile !== '' ? $loginFromFile : ($email !== '' ? $email : $displayName);
                    $login = InstallCsvHelper::uniqueLogin(
                        $loginBase,
                        static fn (string $candidate): bool => ContactRepository::loginExists($candidate)
                            || isset($seen['login'][strtolower($candidate)])
                    );
                    $payload['login'] = $login;
                    $softMatchProposals[] = [
                        'row' => $i + 1,
                        'display_name' => $displayName,
                        'payload' => $payload,
                        'existing_id' => null,
                        'soft_match' => $softMatchFlag,
                        'match_hint' => '',
                        'create_calendar' => $createCalendar && ContactRepository::isStaffContactRole($role),
                        'calendar_area_id' => $calendarAreaId,
                    ];
                    self::markSeen($seen, $emailKey, $login);
                    $processed++;
                    $offset = $i;
                    continue;
                } else {
                    $loginBase = $loginFromFile !== '' ? $loginFromFile : ($email !== '' ? $email : $displayName);
                    $login = InstallCsvHelper::uniqueLogin(
                        $loginBase,
                        static fn (string $candidate): bool => ContactRepository::loginExists($candidate)
                            || isset($seen['login'][strtolower($candidate)])
                    );
                    $payload['login'] = $login;
                    $contactId = ContactRepository::save($payload);
                    $imported++;
                    self::markSeen($seen, $emailKey, $login);
                }

                if ($createCalendar && ContactRepository::isStaffContactRole($role)) {
                    self::ensureCalendarStaff($contactId, $displayName, $calendarAreaId);
                }
            } catch (Throwable $e) {
                $errors[] = 'Zeile ' . ($i + 1) . ': ' . $e->getMessage();
                $skipped++;
            }

            $processed++;
            $offset = $i;
        }

        $done = $offset >= $count - 1;
        $progress = $dataRows > 0 ? (int) min(100, round(($offset / $dataRows) * 100)) : 100;

        $parts = [];
        if ($imported > 0) {
            $parts[] = $imported . ' neu';
        }
        if ($updated > 0) {
            $parts[] = $updated . ' aktualisiert';
        }
        if ($duplicates > 0) {
            $parts[] = $duplicates . ' Duplikate';
        }
        $softCount = count($softMatchProposals);
        if (!$isSonstiges && $softCount > 0) {
            $parts[] = $softCount . ' ähnliche Kontakte zur Prüfung';
        }

        $message = $done
            ? ('Kontakte: ' . ($parts !== [] ? implode(', ', $parts) : 'keine Änderungen') . '.')
            : sprintf('Kontakte werden importiert … (%d%%)', $progress);
        if ($isSonstiges && $done) {
            $remapCount = 0;
            $softInSonstiges = 0;
            foreach ($sonstigesProposals as $proposal) {
                $remapCount += count($proposal['remaps'] ?? []);
                if (!empty($proposal['soft_match'])) {
                    $softInSonstiges++;
                }
            }
            $message = sprintf(
                '%s: %d Kontakt-Vorschläge vorbereitet (noch nicht gespeichert)%s%s.',
                ContactImportSonstigesNumbers::modeLabel($importMode),
                count($sonstigesProposals),
                $remapCount > 0 ? (', ' . $remapCount . ' Nummern-Anpassungen') : '',
                $softInSonstiges > 0 ? (', ' . $softInSonstiges . ' ähnliche Kontakte zur Prüfung') : ''
            );
        }

        return [
            'done' => $done,
            'progress' => $progress,
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
            'duplicates' => $duplicates,
            'errors' => $errors,
            'message' => $message,
            'next_offset' => $offset,
            'seen' => $seen,
            'staged' => $stageReviews || $softMatchProposals !== [],
            'sonstiges_proposals' => $sonstigesProposals,
            'soft_match_proposals' => $softMatchProposals,
        ];
    }

    public static function templateCsv(): string
    {
        return InstallCsvHelper::templateCsv(
            ['Anrede', 'Vorname', 'Nachname', 'Firma', 'E-Mail', 'Telefon', 'Kundennummer', 'Straße', 'PLZ', 'Ort', 'Rolle'],
            [
                'Anrede' => 'Frau',
                'Vorname' => 'Anna',
                'Nachname' => 'Beispiel',
                'Firma' => '',
                'E-Mail' => 'anna@beispiel.de',
                'Telefon' => '+49 221 123456',
                'Kundennummer' => 'K-10001',
                'Straße' => 'Musterweg 1',
                'PLZ' => '50667',
                'Ort' => 'Köln',
                'Rolle' => 'mitarbeiter',
            ]
        );
    }

    public static function normalizeRoleInput(string $raw): string
    {
        $v = mb_strtolower(trim($raw), 'UTF-8');
        $v = str_replace([' ', '-'], ['_', '_'], $v);

        return match ($v) {
            'mitarbeiter', 'eigenmitarbeiter', 'dg_eigenmitarbeiter', 'employee', 'staff' => 'dg_eigenmitarbeiter',
            'administrator', 'admin' => 'administrator',
            'lieferant', 'supplier' => 'lieferant',
            'kunde', 'dg_kunde', 'customer', 'client' => 'dg_kunde',
            'sonstiges', 'sonstige', 'other_partner', 'kunde_lieferant' => 'sonstiges',
            default => $raw !== '' ? $raw : 'dg_kunde',
        };
    }

    /**
     * Hartes Matching unverändert (E-Mail / Login / KdNr / LiefNr). CD3a: Soft nur separat.
     */
    private static function findExistingContact(
        string $email,
        string $login,
        string $customerNumber,
        string $supplierNumber
    ): ?Contact {
        if ($email !== '') {
            $byEmail = ContactRepository::findByEmailMatch($email);
            if ($byEmail !== null) {
                return $byEmail;
            }
        }
        if ($login !== '') {
            $byLogin = ContactRepository::findByLogin($login);
            if ($byLogin !== null) {
                return $byLogin;
            }
        }
        if ($customerNumber !== '') {
            $byCust = ContactRepository::findByCustomerNumber($customerNumber);
            if ($byCust !== null) {
                return $byCust;
            }
        }
        if ($supplierNumber !== '') {
            return ContactRepository::findBySupplierNumber($supplierNumber);
        }

        return null;
    }

    /**
     * CD3a: Hart zuerst; Soft-Hint nur wenn hart leer.
     * Soft-Kandidaten (CD2b) als Liste — kein Auto-Merge (CD3b/CD4).
     *
     * @param array<string, mixed> $rowRaw Import-Rohfelder (vat_id, tax_number, company, …)
     * @param list<Contact|array<string, mixed>> $softCandidates
     * @return array{
     *   existing_id: int,
     *   score: int|null,
     *   reasons: list<array{code: string, points?: int}>,
     *   match_kind: 'hard'|'soft'
     * }|null
     */
    public static function resolveContactMatch(
        string $email,
        string $login,
        string $customerNumber,
        string $supplierNumber,
        array $rowRaw = [],
        array $softCandidates = []
    ): ?array {
        $hard = self::findExistingContact($email, $login, $customerNumber, $supplierNumber);

        return self::resolveMatchResult(
            $hard,
            $email,
            $login,
            $customerNumber,
            $supplierNumber,
            $rowRaw,
            $softCandidates
        );
    }

    /**
     * CD3a: Ergebnisstruktur aus bereits ermitteltem Hart-Treffer (oder null) + Soft-Kandidaten.
     * Ohne DB testbar — Hart wird injiziert.
     *
     * @param array<string, mixed> $rowRaw
     * @param list<Contact|array<string, mixed>> $softCandidates
     * @return array{
     *   existing_id: int,
     *   score: int|null,
     *   reasons: list<array{code: string, points?: int}>,
     *   match_kind: 'hard'|'soft'
     * }|null
     */
    public static function resolveMatchResult(
        ?Contact $hardExisting,
        string $email,
        string $login,
        string $customerNumber,
        string $supplierNumber,
        array $rowRaw = [],
        array $softCandidates = []
    ): ?array {
        if ($hardExisting !== null) {
            return [
                'existing_id' => $hardExisting->id,
                'score' => null,
                'reasons' => self::hardMatchReasons(
                    $hardExisting,
                    $email,
                    $login,
                    $customerNumber,
                    $supplierNumber
                ),
                'match_kind' => 'hard',
            ];
        }

        return self::findSoftMatchHint($rowRaw, $softCandidates);
    }

    /**
     * CD3a: Weicher Treffer nur wenn hart leer (Aufrufer-Pflicht). Score ≥ Mittel-Schwelle.
     *
     * @param array<string, mixed> $rowRaw
     * @param list<Contact|array<string, mixed>> $candidates
     * @return array{
     *   existing_id: int,
     *   score: int,
     *   reasons: list<array{code: string, points: int}>,
     *   match_kind: 'soft'
     * }|null
     */
    public static function findSoftMatchHint(array $rowRaw, array $candidates = []): ?array
    {
        // CD2b: ohne injizierte Liste → Vorfilter + Cap (DB oder leer ohne Signal).
        if ($candidates === []) {
            $candidates = ContactDuplicateMatcher::findSoftCandidates($rowRaw);
        }
        if ($candidates === []) {
            return null;
        }

        $incoming = ContactDuplicateMatcher::buildSnapshot(self::rowRawForSnapshot($rowRaw));
        $scoredCandidates = [];
        foreach ($candidates as $cand) {
            $prepared = self::candidateForSoftMatch($cand);
            if ($prepared === null) {
                continue;
            }
            $scoredCandidates[] = $prepared;
        }

        $best = ContactDuplicateMatcher::pickBestSoftMatch($incoming, $scoredCandidates);
        if ($best === null) {
            return null;
        }

        return [
            'existing_id' => $best['existing_id'],
            'score' => $best['score'],
            'reasons' => $best['reasons'],
            'match_kind' => 'soft',
        ];
    }

    /**
     * @return list<array{code: string}>
     */
    private static function hardMatchReasons(
        Contact $existing,
        string $email,
        string $login,
        string $customerNumber,
        string $supplierNumber
    ): array {
        $reasons = [];
        if ($email !== '' && (
            strtolower(trim($existing->email)) === strtolower($email)
            || strtolower(trim($existing->email2)) === strtolower($email)
        )) {
            $reasons[] = ['code' => 'hard_email'];
        }
        if ($login !== '' && $existing->login === $login) {
            $reasons[] = ['code' => 'hard_login'];
        }
        if ($customerNumber !== '' && trim($existing->customerNumber) === $customerNumber) {
            $reasons[] = ['code' => 'hard_customer_number'];
        }
        if ($supplierNumber !== '' && trim($existing->supplierNumber) === $supplierNumber) {
            $reasons[] = ['code' => 'hard_supplier_number'];
        }
        if ($reasons === []) {
            $reasons[] = ['code' => 'hard_match'];
        }

        return $reasons;
    }

    /**
     * @param array<string, mixed> $rowRaw
     * @return array<string, mixed>
     */
    public static function rowRawForSnapshot(array $rowRaw): array
    {
        $company = trim((string) ($rowRaw['company'] ?? $rowRaw['company_name'] ?? ''));
        $phone = trim((string) ($rowRaw['phone'] ?? $rowRaw['phone_1'] ?? ''));
        $postal = trim((string) ($rowRaw['postal_code'] ?? $rowRaw['postal'] ?? $rowRaw['address1_postal'] ?? ''));
        $city = trim((string) ($rowRaw['city'] ?? $rowRaw['address1_city'] ?? ''));
        $street = trim((string) ($rowRaw['street'] ?? $rowRaw['address1_street'] ?? ''));

        return [
            'vat_id' => $rowRaw['vat_id'] ?? '',
            'tax_number' => $rowRaw['tax_number'] ?? '',
            'company' => $company,
            'first_name' => $rowRaw['first_name'] ?? '',
            'last_name' => $rowRaw['last_name'] ?? '',
            'person' => $rowRaw['person'] ?? '',
            'phone' => $phone,
            'postal_code' => $postal,
            'city' => $city,
            'street' => $street,
            'house_number' => $rowRaw['house_number'] ?? '',
        ];
    }

    /**
     * @param Contact|array<string, mixed> $cand
     * @return array{id: int, snapshot: array<string, mixed>}|null
     */
    private static function candidateForSoftMatch(Contact|array $cand): ?array
    {
        if ($cand instanceof Contact) {
            $id = $cand->id;
            if ($id <= 0) {
                return null;
            }

            return [
                'id' => $id,
                'snapshot' => ContactDuplicateMatcher::buildSnapshot(self::rowRawForSnapshot([
                    'vat_id' => $cand->vatId,
                    'tax_number' => $cand->taxNumber,
                    'company' => $cand->companyName,
                    'first_name' => $cand->firstName,
                    'last_name' => $cand->lastName,
                    'phone' => $cand->phone1 !== '' ? $cand->phone1 : $cand->phone2,
                    'postal_code' => $cand->address1Postal,
                    'city' => $cand->address1City,
                    'street' => $cand->address1Street,
                ])),
            ];
        }

        $id = (int) ($cand['id'] ?? $cand['existing_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        if (isset($cand['snapshot']) && is_array($cand['snapshot'])) {
            return [
                'id' => $id,
                'snapshot' => ContactDuplicateMatcher::buildSnapshot($cand['snapshot']),
            ];
        }

        return [
            'id' => $id,
            'snapshot' => ContactDuplicateMatcher::buildSnapshot(self::rowRawForSnapshot($cand)),
        ];
    }

    private static function matchHint(
        Contact $existing,
        string $email,
        string $login,
        string $customerNumber,
        string $supplierNumber
    ): string {
        $bits = ['#' . $existing->id];
        if ($email !== '' && (
            strtolower(trim($existing->email)) === strtolower($email)
            || strtolower(trim($existing->email2)) === strtolower($email)
        )) {
            $bits[] = 'E-Mail';
        }
        if ($login !== '' && $existing->login === $login) {
            $bits[] = 'Login';
        }
        if ($customerNumber !== '' && trim($existing->customerNumber) === $customerNumber) {
            $bits[] = 'KdNr';
        }
        if ($supplierNumber !== '' && trim($existing->supplierNumber) === $supplierNumber) {
            $bits[] = 'LiefNr';
        }

        return implode(', ', $bits);
    }

    /**
     * Merge-Logik für Duplikat-Update (hart + Soft-Zuordnung CD5a).
     *
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $incoming
     * @return array<string, mixed>
     */
    public static function mergeIncoming(array $existing, array $incoming, bool $overwrite): array
    {
        foreach ($incoming as $key => $value) {
            if ($key === 'login') {
                continue;
            }
            $new = trim((string) $value);
            if ($new === '') {
                continue;
            }
            $old = trim((string) ($existing[$key] ?? ''));
            if ($overwrite || $old === '') {
                $existing[$key] = $new;
            }
        }

        return $existing;
    }

    /**
     * @param array{email: array<string, true>, login: array<string, true>} $seen
     */
    private static function markSeen(array &$seen, string $emailKey, string $login): void
    {
        if ($emailKey !== '') {
            $seen['email'][$emailKey] = true;
        }
        $loginKey = strtolower(trim($login));
        if ($loginKey !== '') {
            $seen['login'][$loginKey] = true;
        }
    }

    /**
     * Kalender-Ressource für importierten Mitarbeiter (CRM-Staging Persist + Direkt-Import).
     */
    public static function linkCalendarStaff(int $contactId, string $name, int $areaId): void
    {
        self::ensureCalendarStaff($contactId, $name, $areaId);
    }

    /** CI8 / Normal-Import: Kalender-Mitarbeiter nach Speichern anlegen. */
    public static function ensureCalendarStaff(int $contactId, string $name, int $areaId): void
    {
        if ($contactId < 1 || !class_exists('CalendarStaffRepository')) {
            return;
        }
        foreach (CalendarStaffRepository::getEmployees(false) as $emp) {
            if ((int) ($emp['contact_id'] ?? 0) === $contactId) {
                return;
            }
        }
        if ($areaId < 1) {
            $areas = CalendarStaffRepository::getAreas(true);
            $areaId = $areas !== [] ? (int) $areas[0]['id'] : 0;
            if ($areaId < 1) {
                CalendarStaffRepository::saveArea(['name' => 'Standard', 'sort_order' => 0, 'is_active' => 1]);
                $areas = CalendarStaffRepository::getAreas(true);
                $areaId = $areas !== [] ? (int) $areas[0]['id'] : 0;
            }
        }
        if ($areaId < 1) {
            return;
        }
        CalendarStaffRepository::saveEmployee([
            'name' => $name,
            'contact_id' => $contactId,
            'user_id' => 0,
            'supervisor_id' => 0,
            'sort_order' => 0,
            'is_active' => 1,
            'area_ids' => [$areaId],
        ]);
    }
}
