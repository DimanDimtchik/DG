<?php
declare(strict_types=1);

/**
 * CI2–CI5: Nummern-Logik, Remap-, Konflikt- und Mitarbeiter-Review für Kontakt-Import „Sonstiges“.
 * Beide Nummern (Kunde + Lieferant); fehlend → Kreis; Format-fremd → eigene Nr. + Alt merken.
 * Persistenz: Staging-Datei unter storage/ + Session-Token (nicht die ganze Liste in der Session —
 * große Importe sprengen sonst die Session; Flash käme an, Listen nicht).
 * Kein ContactRepository::save bis Review erledigt (CI2c).
 * CI3: Remap Alt→Neu · CI4: Nummernkonflikt · CI5: Mitarbeiter-Verdacht (MA vs. Geschäftspartner).
 *
 * Alt-Werte: an contact_note anhängen (nicht supplier_customer_number —
 * das Feld bedeutet „unsere Kontonummer beim Lieferanten“).
 */
final class ContactImportSonstigesNumbers
{
    public const MODE = 'sonstiges';

    /** @deprecated Legacy: früher komplette Staging-Daten in der Session */
    public const SESSION_KEY = 'dg_contact_import_sonstiges';

    /** Session hält nur den Datei-Token. */
    public const SESSION_FILE_KEY = 'dg_contact_import_sonstiges_file';

    /** Feld für Alt-Nummern-Vermerk (Entscheidung CI2). */
    public const ALT_NOTE_FIELD = 'contact_note';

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
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Sitzung nicht aktiv — Import-Vorschläge können nicht gehalten werden.');
        }

        $dir = self::stagingDirectory();
        self::deleteStagingFileFromSession();

        $token = bin2hex(random_bytes(16));
        $path = $dir . DIRECTORY_SEPARATOR . $token . '.json';
        $json = json_encode($staging, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new RuntimeException('Import-Vorschläge konnten nicht kodiert werden.');
        }
        if (file_put_contents($path, $json, LOCK_EX) === false) {
            throw new RuntimeException('Import-Vorschläge konnten nicht zwischengespeichert werden.');
        }

        $_SESSION[self::SESSION_FILE_KEY] = $token;
        unset($_SESSION[self::SESSION_KEY]);
    }

    public static function clearStaging(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            self::deleteStagingFileFromSession();
            unset($_SESSION[self::SESSION_KEY], $_SESSION[self::SESSION_FILE_KEY]);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function getStaging(): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }

        // Legacy: komplette Daten noch in der Session
        $legacy = $_SESSION[self::SESSION_KEY] ?? null;
        if (is_array($legacy)) {
            return $legacy;
        }

        $token = preg_replace('/[^a-f0-9]/', '', (string) ($_SESSION[self::SESSION_FILE_KEY] ?? '')) ?? '';
        if ($token === '' || strlen($token) < 16) {
            return null;
        }
        $path = self::stagingDirectory() . DIRECTORY_SEPARATOR . $token . '.json';
        if (!is_file($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    public static function stagingDirectory(): string
    {
        $dir = DG_ROOT . '/storage/contact-import/sonstiges-staging';
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Staging-Verzeichnis nicht anlegbar.');
        }
        $htaccess = $dir . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\nDeny from all\n");
        }

        return $dir;
    }

    private static function deleteStagingFileFromSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $token = preg_replace('/[^a-f0-9]/', '', (string) ($_SESSION[self::SESSION_FILE_KEY] ?? '')) ?? '';
        if ($token === '') {
            return;
        }
        $path = self::stagingDirectory() . DIRECTORY_SEPARATOR . $token . '.json';
        if (is_file($path)) {
            @unlink($path);
        }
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
    public static function applyRemapAccept(array $staging, array $postedRows): array
    {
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
            $remap['accepted'] = true;
            $remaps[$idx] = $remap;
            $accepted++;

            $field = $kind === 'customer' ? 'customer_number' : 'supplier_number';
            $neu = trim((string) ($remap['neu'] ?? ''));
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
     * Offene Konflikte für die Review-UI.
     *
     * @param array<string, mixed>|null $staging
     * @return list<array<string, mixed>>
     */
    public static function conflictReviewRows(?array $staging = null): array
    {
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

        return $out;
    }

    /**
     * CI4: Konflikt-Aktionen anwenden (kein ContactRepository::save).
     *
     * @param array<string, mixed> $staging
     * @param array<string, mixed> $posted conflict[row][kind][action|number]
     * @param callable(): string $nextCustomer
     * @param callable(): string $nextSupplier
     * @param callable(string): (?array{id: int, label: string})|null $findCustomerOwner
     * @param callable(string): (?array{id: int, label: string})|null $findSupplierOwner
     * @return array{staging: array<string, mixed>, resolved: int, pending: int, skipped_rows: int}
     */
    public static function applyConflictActions(
        array $staging,
        array $posted,
        callable $nextCustomer,
        callable $nextSupplier,
        ?callable $findCustomerOwner = null,
        ?callable $findSupplierOwner = null
    ): array {
        $proposals = is_array($staging['proposals'] ?? null) ? $staging['proposals'] : [];
        $openBefore = count(self::conflictReviewRows($staging));
        $skippedRows = 0;
        $skipRows = [];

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
                if ($action !== 'correct' && $action !== 'reallocate') {
                    continue;
                }
                $field = $kind === 'customer' ? 'customer_number' : 'supplier_number';
                $newNumber = '';
                if ($action === 'correct') {
                    $newNumber = trim((string) ($raw['number'] ?? ''));
                    if ($newNumber === '') {
                        continue;
                    }
                } else {
                    $newNumber = $kind === 'customer' ? trim($nextCustomer()) : trim($nextSupplier());
                    if ($newNumber === '') {
                        continue;
                    }
                }
                foreach ($proposals as $pIdx => $proposal) {
                    if (!is_array($proposal) || (int) ($proposal['row'] ?? 0) !== $row || !empty($proposal['skipped'])) {
                        continue;
                    }
                    $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
                    $payload[$field] = $newNumber;
                    $proposal['payload'] = $payload;
                    $proposals[$pIdx] = $proposal;
                }
            }
        }

        $staging['proposals'] = $proposals;
        $staging = self::attachConflicts(
            $staging,
            $findCustomerOwner ?? [self::class, 'findCustomerOwner'],
            $findSupplierOwner ?? [self::class, 'findSupplierOwner']
        );
        $pending = count(self::conflictReviewRows($staging));
        $resolved = max(0, $openBefore - $pending);

        return [
            'staging' => $staging,
            'resolved' => $resolved,
            'pending' => $pending,
            'skipped_rows' => $skippedRows,
        ];
    }

    /**
     * Session-Wrapper CI4.
     *
     * @param array<string, mixed> $posted
     * @return array{resolved: int, pending: int, skipped_rows: int}|null
     */
    public static function resolveConflictsFromPost(array $posted): ?array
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
        $dbUsed = self::loadUsedNumbersFromDatabase();
        $propUsed = self::usedNumbersFromProposals(
            is_array($staging['proposals'] ?? null) ? $staging['proposals'] : []
        );
        $usedCustomer = $dbUsed['customer'] + $propUsed['customer'];
        $usedSupplier = $dbUsed['supplier'] + $propUsed['supplier'];
        // Bei Neuvergabe: die aktuell konfliktbehaftete Nummer der Zeile freigeben,
        // sonst bleibt sie „belegt“ und der Allocator läuft ins Leere.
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
                if (strtolower(trim((string) ($raw['action'] ?? ''))) !== 'reallocate') {
                    continue;
                }
                foreach ($staging['proposals'] ?? [] as $proposal) {
                    if (!is_array($proposal) || (int) ($proposal['row'] ?? 0) !== $row || !empty($proposal['skipped'])) {
                        continue;
                    }
                    $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];
                    $field = $kind === 'customer' ? 'customer_number' : 'supplier_number';
                    $old = trim((string) ($payload[$field] ?? ''));
                    if ($old === '') {
                        continue;
                    }
                    if ($kind === 'customer') {
                        unset($usedCustomer[$old]);
                    } else {
                        unset($usedSupplier[$old]);
                    }
                }
            }
        }
        $custAlloc = self::makeAvoidingAllocator($customerDoc, $usedCustomer);
        $suppAlloc = self::makeAvoidingAllocator($supplierDoc, $usedSupplier);

        $result = self::applyConflictActions(
            $staging,
            $posted,
            $custAlloc['next'],
            $suppAlloc['next']
        );
        self::storeStaging($result['staging']);

        return [
            'resolved' => $result['resolved'],
            'pending' => $result['pending'],
            'skipped_rows' => $result['skipped_rows'],
        ];
    }

    /**
     * Alle offenen Konflikte auf einmal neu vergeben (kein stilles Überschreiben der Treffer).
     *
     * @return array{resolved: int, pending: int, skipped_rows: int}|null
     */
    public static function reallocateAllOpenConflictsFromPost(): ?array
    {
        $staging = self::getStaging();
        if ($staging === null) {
            return null;
        }
        $posted = [];
        foreach (self::conflictReviewRows($staging) as $conflict) {
            $row = (int) ($conflict['row'] ?? 0);
            $kind = (string) ($conflict['kind'] ?? '');
            if ($row < 1 || ($kind !== 'customer' && $kind !== 'supplier')) {
                continue;
            }
            $posted[$row][$kind] = ['action' => 'reallocate'];
        }
        if ($posted === []) {
            return ['resolved' => 0, 'pending' => 0, 'skipped_rows' => 0];
        }

        return self::resolveConflictsFromPost($posted);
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
        $dbUsed = self::loadUsedNumbersFromDatabase();
        $propUsed = self::usedNumbersFromProposals(
            is_array($staging['proposals'] ?? null) ? $staging['proposals'] : []
        );
        $usedCustomer = $dbUsed['customer'] + $propUsed['customer'];
        $usedSupplier = $dbUsed['supplier'] + $propUsed['supplier'];
        $custAlloc = self::makeAvoidingAllocator($customerDoc, $usedCustomer);
        $suppAlloc = self::makeAvoidingAllocator($supplierDoc, $usedSupplier);

        $result = self::applyStaffDecisions(
            $staging,
            $posted,
            $custAlloc['next'],
            $suppAlloc['next'],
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
