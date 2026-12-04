<?php
declare(strict_types=1);

/**
 * CSV/Excel-Kontaktimport im laufenden CRM — nutzt InstallContactImporter.
 */
final class ContactFileImportService
{
    private const MAX_BYTES = 5_242_880; // 5 MB
    private const MAX_BATCHES = 80; // ~3200 Zeilen bei BATCH_SIZE 40

    public static function isAllowed(?User $user): bool
    {
        if ($user === null || !MenuRegistry::canAccess($user, 'kontakte')) {
            return false;
        }
        if (!Database::isConfigured()) {
            return false;
        }

        return ContactAccessResolver::canEditContact($user);
    }

    /**
     * @param array<string, mixed> $file $_FILES[…]
     * @return array{
     *   imported: int,
     *   updated: int,
     *   duplicates: int,
     *   skipped: int,
     *   errors: list<string>,
     *   message: string,
     *   staged?: bool,
     *   proposal_count?: int,
     *   soft_match_count?: int,
     *   remap_count?: int
     * }
     */
    public static function importUpload(array $file, User $user, array $post): array
    {
        if (!self::isAllowed($user)) {
            throw new RuntimeException('Kein Recht zum Kontakt-Import.');
        }

        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Bitte eine Excel- (.xlsx) oder CSV-Datei hochladen.');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        $orig = (string) ($file['name'] ?? 'import.csv');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new InvalidArgumentException('Upload ungültig.');
        }
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Datei zu groß (max. 5 MB).');
        }

        $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        if (!in_array($ext, InstallImportSourcePresets::tabularExtensions(), true)) {
            throw new InvalidArgumentException('Nur Excel (.xlsx), CSV, XML oder JSON.');
        }

        $source = InstallImportSourcePresets::normalize((string) ($post['import_source'] ?? 'other'));
        $defaultRole = trim((string) ($post['default_role'] ?? ''));
        if ($defaultRole === '') {
            throw new InvalidArgumentException('Bitte Standard-Rolle / Modus wählen (für Kunden+Lieferanten: Sonstiges).');
        }
        $allowedRoles = ['mitarbeiter', 'kunde', 'lieferant', 'sonstiges'];
        if (!in_array($defaultRole, $allowedRoles, true) && !ContactImportSonstigesNumbers::isMode($defaultRole)) {
            throw new InvalidArgumentException('Unbekannte Standard-Rolle / Modus.');
        }
        $forceRole = !empty($post['force_role']) ? $defaultRole : null;
        $createCalendar = !empty($post['create_calendar']);
        $areaId = max(0, (int) ($post['calendar_area_id'] ?? 0));
        $onDuplicate = (string) ($post['on_duplicate'] ?? 'update_empty');
        if (!in_array($onDuplicate, ['skip', 'update_empty', 'update_all'], true)) {
            $onDuplicate = 'update_empty';
        }
        $isSonstiges = ContactImportSonstigesNumbers::isMode($defaultRole);

        $dir = DG_ROOT . '/storage/contact-import';
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Import-Verzeichnis nicht anlegbar.');
        }
        $stored = $dir . '/' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!move_uploaded_file($tmp, $stored)) {
            throw new RuntimeException('Datei konnte nicht gespeichert werden.');
        }

        ContactImportSonstigesNumbers::clearStaging();
        ContactImportSoftMatch::clearStaging();

        $seen = ['email' => [], 'login' => []];
        $options = [
            'default_role' => $defaultRole,
            'force_role' => $forceRole,
            'create_calendar' => $createCalendar,
            'calendar_area_id' => $areaId,
            'on_duplicate' => $onDuplicate,
            'seen' => $seen,
            'stage_reviews' => true,
        ];

        if ($isSonstiges) {
            $customerDoc = NumberRangeSettings::document('customer');
            $supplierDoc = NumberRangeSettings::document('supplier');
            $dbUsed = ContactImportSonstigesNumbers::loadUsedNumbersFromDatabase();
            $fileUsed = ContactImportSonstigesNumbers::prescanFileClaimedNumbers(
                $stored,
                $source,
                $customerDoc,
                $supplierDoc
            );
            $usedCustomer = $dbUsed['customer'] + $fileUsed['customer'];
            $usedSupplier = $dbUsed['supplier'] + $fileUsed['supplier'];
            $custAlloc = ContactImportSonstigesNumbers::makeAvoidingAllocator($customerDoc, $usedCustomer);
            $suppAlloc = ContactImportSonstigesNumbers::makeAvoidingAllocator($supplierDoc, $usedSupplier);
            $options['sonstiges_next_customer'] = $custAlloc['next'];
            $options['sonstiges_next_supplier'] = $suppAlloc['next'];
            $options['sonstiges_customer_document'] = $customerDoc;
            $options['sonstiges_supplier_document'] = $supplierDoc;
            $options['sonstiges_proposals'] = [];
        }
        $options['soft_match_proposals'] = [];

        $imported = 0;
        $updated = 0;
        $duplicates = 0;
        $skipped = 0;
        $errors = [];
        $offset = 0;
        $batches = 0;
        $done = false;
        /** @var list<array<string, mixed>> $sonstigesProposals */
        $sonstigesProposals = [];
        /** @var list<array<string, mixed>> $softMatchProposals */
        $softMatchProposals = [];
        $lastMessage = '';

        try {
            do {
                $options['seen'] = $seen;
                if ($isSonstiges) {
                    $options['sonstiges_proposals'] = $sonstigesProposals;
                }
                $options['soft_match_proposals'] = $softMatchProposals;
                $batch = InstallContactImporter::importBatch($stored, $offset, $source, $options);
                $imported += (int) ($batch['imported'] ?? 0);
                $updated += (int) ($batch['updated'] ?? 0);
                $duplicates += (int) ($batch['duplicates'] ?? 0);
                $skipped += (int) ($batch['skipped'] ?? 0);
                $lastMessage = (string) ($batch['message'] ?? $lastMessage);
                if (isset($batch['seen']) && is_array($batch['seen'])) {
                    $seen = $batch['seen'];
                }
                if ($isSonstiges && isset($batch['sonstiges_proposals']) && is_array($batch['sonstiges_proposals'])) {
                    $sonstigesProposals = $batch['sonstiges_proposals'];
                }
                if (isset($batch['soft_match_proposals']) && is_array($batch['soft_match_proposals'])) {
                    $softMatchProposals = $batch['soft_match_proposals'];
                }
                foreach ($batch['errors'] ?? [] as $err) {
                    if (count($errors) < 40) {
                        $errors[] = (string) $err;
                    }
                }
                $offset = (int) ($batch['next_offset'] ?? $offset);
                $batches++;
                $done = !empty($batch['done']);
            } while (!$done && $batches < self::MAX_BATCHES);

            if (!$done) {
                $errors[] = 'Import abgebrochen: Datei zu groß (Limit erreicht). Bitte in Teile splitten.';
            }
        } finally {
            @unlink($stored);
        }

        // CD3b: Soft-Treffer aus normalem Import + Sonstiges-Proposals → Session für CD4.
        $softForSession = $softMatchProposals;
        if ($isSonstiges) {
            foreach ($sonstigesProposals as $proposal) {
                if (!is_array($proposal) || empty($proposal['soft_match'])) {
                    continue;
                }
                $softForSession[] = $proposal;
            }
        }
        $softMatchCount = 0;
        if ($softForSession !== []) {
            if ($isSonstiges) {
                foreach ($softForSession as $idx => $proposal) {
                    if (!is_array($proposal)) {
                        continue;
                    }
                    $softForSession[$idx]['from_sonstiges'] = true;
                }
            }
            ContactImportSoftMatch::storeStaging([
                'created_at' => date('c'),
                'source' => $source,
                'on_duplicate' => $onDuplicate,
                'proposals' => $softForSession,
            ]);
            $softMatchCount = count(ContactImportSoftMatch::reviewRows([
                'proposals' => $softForSession,
            ]));
        } else {
            ContactImportSoftMatch::clearStaging();
        }

        if ($isSonstiges) {
            $remaps = [];
            foreach ($sonstigesProposals as $proposal) {
                foreach ($proposal['remaps'] ?? [] as $remap) {
                    if (is_array($remap)) {
                        $remaps[] = array_merge($remap, [
                            'row' => (int) ($proposal['row'] ?? 0),
                            'display_name' => (string) ($proposal['display_name'] ?? ''),
                        ]);
                    }
                }
            }
            $staging = ContactImportSonstigesNumbers::attachConflicts([
                'created_at' => date('c'),
                'source' => $source,
                'proposals' => $sonstigesProposals,
                'remaps' => $remaps,
                'create_calendar_requested' => $createCalendar,
            ]);
            ContactImportSonstigesNumbers::storeStaging($staging);
            $conflictCount = count($staging['conflicts'] ?? []);
            $staffSuspectCount = count(ContactImportSonstigesNumbers::staffSuspectReviewRows($staging));
            $identityCount = count(ContactImportSonstigesNumbers::identityReviewRows($staging));
            $remapOpen = count(ContactImportSonstigesNumbers::remapReviewRows($staging));

            $msg = $lastMessage !== ''
                ? $lastMessage
                : sprintf(
                    'Sonstiges: %d Kontakt-Vorschläge vorbereitet.',
                    count($sonstigesProposals)
                );
            if ($remapOpen > 0) {
                $msg .= ' ' . $remapOpen . ' Nummern-Anpassung(en) zur Prüfung.';
            }
            if ($conflictCount > 0) {
                $msg .= ' ' . $conflictCount . ' Nummernkonflikt(e) zur Prüfung.';
            }
            if ($staffSuspectCount > 0) {
                $msg .= ' ' . $staffSuspectCount . ' Mitarbeiter-Verdacht zur Prüfung.';
            }
            if ($identityCount > 0) {
                $msg .= ' ' . $identityCount . ' Namens-/Steuernummer-Abweichung(en) zur Prüfung.';
            }
            if ($softMatchCount > 0 && !str_contains($msg, 'ähnliche Kontakte')) {
                $msg .= ' ' . $softMatchCount . ' ähnliche Kontakte zur Prüfung.';
            }

            $persisted = ContactImportSonstigesNumbers::tryPersistIfReady();
            if ($persisted !== null) {
                foreach ($persisted['errors'] as $err) {
                    if (count($errors) < 40) {
                        $errors[] = (string) $err;
                    }
                }
                $persistMsg = (string) ($persisted['message'] ?? 'Import gespeichert.');
                if ($duplicates > 0) {
                    $persistMsg .= ' ' . $duplicates . ' Duplikate übersprungen.';
                }

                return [
                    'imported' => (int) ($persisted['imported'] ?? 0),
                    'updated' => (int) ($persisted['updated'] ?? 0),
                    'duplicates' => $duplicates,
                    'skipped' => $skipped + (int) ($persisted['skipped'] ?? 0),
                    'errors' => $errors,
                    'message' => $persistMsg,
                    'staged' => false,
                    'proposal_count' => count($sonstigesProposals),
                    'remap_count' => 0,
                    'conflict_count' => 0,
                    'staff_suspect_count' => 0,
                    'identity_count' => 0,
                    'soft_match_count' => $softMatchCount,
                ];
            }

            if (ContactImportSonstigesNumbers::isReadyToCommit($staging)) {
                $msg .= ' Import kann gespeichert werden.';
            }

            return [
                'imported' => 0,
                'updated' => 0,
                'duplicates' => $duplicates,
                'skipped' => $skipped,
                'errors' => $errors,
                'message' => $msg,
                'staged' => true,
                'proposal_count' => count($sonstigesProposals),
                'remap_count' => count($remaps),
                'conflict_count' => $conflictCount,
                'staff_suspect_count' => $staffSuspectCount,
                'identity_count' => $identityCount,
                'soft_match_count' => $softMatchCount,
            ];
        }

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
        if ($softMatchCount > 0) {
            $parts[] = $softMatchCount . ' ähnliche Kontakte zur Prüfung';
        }
        $msg = 'Import: ' . ($parts !== [] ? implode(', ', $parts) : 'keine Änderungen') . '.';

        return [
            'imported' => $imported,
            'updated' => $updated,
            'duplicates' => $duplicates,
            'skipped' => $skipped,
            'errors' => $errors,
            'message' => $msg,
            'staged' => $softMatchCount > 0,
            'soft_match_count' => $softMatchCount,
        ];
    }

    /**
     * CI8: Sonstiges-Staging endgültig speichern (nach leeren Prüflisten).
     *
     * @return array{
     *   ok: bool,
     *   imported: int,
     *   updated: int,
     *   skipped: int,
     *   errors: list<string>,
     *   message: string,
     *   blocked_by_reviews?: bool
     * }
     */
    public static function commitSonstigesStaging(User $user): array
    {
        if (!self::isAllowed($user)) {
            throw new RuntimeException('Kein Recht zum Kontakt-Import.');
        }
        if (!Database::isConfigured()) {
            throw new RuntimeException('Datenbank nicht verbunden.');
        }

        $staging = ContactImportSonstigesNumbers::getStaging();
        if ($staging === null) {
            return [
                'ok' => false,
                'imported' => 0,
                'updated' => 0,
                'skipped' => 0,
                'errors' => ['Keine offenen Import-Vorschläge vorhanden.'],
                'message' => 'Keine offenen Import-Vorschläge vorhanden.',
            ];
        }

        $result = ContactImportSonstigesNumbers::commitProposals(
            $staging,
            static function (array $payload, ?int $existingId): int {
                return ContactRepository::save($payload, $existingId);
            },
            static function (int $contactId, array $proposal): void {
                $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
                $role = (string) ($payload['contact_role'] ?? '');
                if (
                    empty($proposal['create_calendar'])
                    || !ContactRepository::isStaffContactRole($role)
                ) {
                    return;
                }
                $name = trim((string) ($proposal['display_name'] ?? $payload['display_name'] ?? ''));
                if ($name === '') {
                    $name = trim((string) ($payload['login'] ?? 'Mitarbeiter'));
                }
                InstallContactImporter::ensureCalendarStaff(
                    $contactId,
                    $name,
                    max(0, (int) ($proposal['calendar_area_id'] ?? 0))
                );
            },
            static function (int $customerAlloc, int $supplierAlloc): void {
                for ($i = 0; $i < $customerAlloc; $i++) {
                    NumberRangeSettings::allocateNext('customer', true);
                }
                for ($i = 0; $i < $supplierAlloc; $i++) {
                    NumberRangeSettings::allocateNext('supplier', true);
                }
            }
        );

        if ($result['staging'] === null) {
            ContactImportSonstigesNumbers::clearStaging();
        } else {
            ContactImportSonstigesNumbers::storeStaging($result['staging']);
        }

        $parts = [];
        if ($result['imported'] > 0) {
            $parts[] = $result['imported'] . ' neu';
        }
        if ($result['updated'] > 0) {
            $parts[] = $result['updated'] . ' aktualisiert';
        }
        if ($result['skipped'] > 0) {
            $parts[] = $result['skipped'] . ' übersprungen';
        }
        $msg = $result['ok']
            ? ('Import gespeichert: ' . ($parts !== [] ? implode(', ', $parts) : 'keine Änderungen') . '.')
            : (
                !empty($result['blocked_by_reviews'])
                    ? 'Noch nicht speicherbereit — offene Prüflisten zuerst erledigen.'
                    : (
                        $parts !== []
                            ? ('Teilweise gespeichert (' . implode(', ', $parts) . '). Rest prüfen.')
                            : 'Speichern fehlgeschlagen.'
                    )
            );

        return [
            'ok' => (bool) $result['ok'],
            'imported' => (int) $result['imported'],
            'updated' => (int) $result['updated'],
            'skipped' => (int) $result['skipped'],
            'errors' => $result['errors'],
            'message' => $msg,
            'blocked_by_reviews' => !empty($result['blocked_by_reviews']),
        ];
    }

    public static function sendTemplateDownload(): never
    {
        $csv = InstallContactImporter::templateCsv();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="kontakte-import-vorlage.csv"');
        echo $csv;
        exit;
    }

    /**
     * CSV-Export (Import-kompatibel) für die aktuelle Suche / alle sichtbaren Kontakte.
     */
    public static function sendCsvExport(?User $viewer, string $search = ''): never
    {
        if ($viewer === null || !MenuRegistry::canAccess($viewer, 'kontakte')) {
            throw new RuntimeException('Kein Recht zum Kontakt-Export.');
        }
        if (!Database::isConfigured()) {
            throw new RuntimeException('Datenbank nicht verbunden.');
        }

        $headers = [
            'Anrede', 'Vorname', 'Nachname', 'Firma', 'E-Mail', 'Telefon',
            'Login', 'Kundennummer', 'Lieferantennummer', 'Straße', 'PLZ', 'Ort', 'Rolle',
        ];
        $contacts = ContactRepository::listForExport($search, $viewer, 5000);
        $lines = [];
        $lines[] = self::csvLine($headers);
        foreach ($contacts as $contact) {
            $form = ContactRepository::toForm($contact);
            $lines[] = self::csvLine([
                (string) ($form['salutation'] ?? ''),
                (string) ($form['first_name'] ?? ''),
                (string) ($form['last_name'] ?? ''),
                (string) ($form['company_name'] ?? ''),
                (string) ($form['email'] ?? ''),
                (string) ($form['phone_1'] ?? ''),
                (string) ($form['login'] ?? ''),
                (string) ($form['customer_number'] ?? ''),
                (string) ($form['supplier_number'] ?? ''),
                (string) ($form['address1_street'] ?? ''),
                (string) ($form['address1_postal'] ?? ''),
                (string) ($form['address1_city'] ?? ''),
                self::exportRoleLabel((string) ($form['contact_role'] ?? '')),
            ]);
        }

        $bom = chr(0xEF) . chr(0xBB) . chr(0xBF);
        $filename = 'kontakte-export-' . date('Ymd-His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $bom . implode("\r\n", $lines) . "\r\n";
        exit;
    }

    /** @param list<string> $cells */
    private static function csvLine(array $cells): string
    {
        $parts = [];
        foreach ($cells as $cell) {
            $parts[] = '"' . str_replace('"', '""', $cell) . '"';
        }

        return implode(';', $parts);
    }

    private static function exportRoleLabel(string $role): string
    {
        $slug = CrmRole::normalize($role);

        return match ($slug) {
            'dg_eigenmitarbeiter' => 'mitarbeiter',
            'administrator' => 'administrator',
            'lieferant' => 'lieferant',
            default => 'kunde',
        };
    }
}
