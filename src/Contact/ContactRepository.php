<?php
declare(strict_types=1);

/**
 * Contact Repository.
 */
final class ContactRepository
{
    private static bool $retentionPurgedOnLastFind = false;

    /**
     * consumeRetentionPurged
     * @return bool
     */
    public static function consumeRetentionPurged(): bool
    {
        $purged = self::$retentionPurgedOnLastFind;
        self::$retentionPurgedOnLastFind = false;

        return $purged;
    }

        /**
     * items: list<Contact>,
     * @param string $search
     * @param int $page
     * @param User|null $viewer
     * @return array{
     */
    /** @var array<string, string> UI-Sort-Key → SQL-Spalte */
    public const LIST_SORT_COLUMNS = [
        'login' => 'login',
        'name' => 'display_name',
        'company' => 'company_name',
        'customer_number' => 'customer_number',
        'email' => 'email',
        'role' => 'contact_role',
    ];

    public static function paginate(
        string $search = '',
        int $page = 1,
        ?User $viewer = null,
        string $roleFilter = '',
        string $perPageKey = ListPagination::DEFAULT,
        string $sort = '',
        string $dir = 'asc'
    ): array {
        $perPageKey = ListPagination::parsePerPageKey($perPageKey);
        [$where, $params] = self::buildSearchWhere($search, $viewer, $roleFilter);
        $pdo = Database::pdo();

        $countSql = 'SELECT COUNT(*) FROM dg_contacts ' . $where;
        $stmt = $pdo->prepare($countSql);
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();
        $meta = ListPagination::sliceMeta($total, $page, $perPageKey);

        $sortKey = TableSort::normalizeColumn($sort, array_keys(self::LIST_SORT_COLUMNS));
        $sortDir = TableSort::normalizeDir($dir);
        $orderSql = ' ORDER BY display_name ASC, company_name ASC';
        if ($sortKey !== '') {
            $sqlCol = self::LIST_SORT_COLUMNS[$sortKey];
            $dirSql = $sortDir === 'desc' ? 'DESC' : 'ASC';
            $orderSql = ' ORDER BY ' . $sqlCol . ' ' . $dirSql . ', display_name ASC, id ASC';
        }
        $sql = 'SELECT * FROM dg_contacts ' . $where . $orderSql;
        if ($meta['show_all'] || $total === 0) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
        } else {
            $stmt = $pdo->prepare($sql . ' LIMIT :limit OFFSET :offset');
            foreach ($params as $key => $value) {
                $stmt->bindValue(':' . $key, $value);
            }
            $stmt->bindValue(':limit', $meta['limit'], PDO::PARAM_INT);
            $stmt->bindValue(':offset', $meta['offset'], PDO::PARAM_INT);
            $stmt->execute();
        }

        $items = [];
        while ($row = $stmt->fetch()) {
            $contactId = (int) $row['id'];
            if (EmployeeRetentionService::applyIfExpired($contactId)) {
                $refetch = $pdo->prepare('SELECT * FROM dg_contacts WHERE id = :id LIMIT 1');
                $refetch->execute(['id' => $contactId]);
                $row = $refetch->fetch() ?: $row;
            }
            $items[] = self::map($row);
        }

        return ListPagination::result($items, $total, $meta);
    }

    /**
     * Kontakte für Org-Schwester-Export (MF6b), gleiche Sichtbarkeit wie Listenansicht.
     *
     * @return list<Contact>
     */
    public static function listForExport(string $search = '', ?User $viewer = null, int $max = 5000): array
    {
        $max = max(1, min(10000, $max));
        [$where, $params] = self::buildSearchWhere($search, $viewer);
        $pdo = Database::pdo();
        $sql = 'SELECT * FROM dg_contacts ' . $where . ' ORDER BY display_name ASC, company_name ASC LIMIT :limit';
        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', $max, PDO::PARAM_INT);
        $stmt->execute();

        $items = [];
        while ($row = $stmt->fetch()) {
            $items[] = self::map($row);
        }

        return $items;
    }

        /**
     * searchPicker
     * @param string $search
     * @param int $limit
     * @param User|null $viewer
     * @return list<Contact>
     */
    public static function searchPicker(string $search, int $limit = 15, ?User $viewer = null): array
    {
        $limit = max(1, min(50, $limit));
        [$where, $params] = self::buildSearchWhere($search, $viewer);
        if ($search === '') {
            return [];
        }

        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_contacts ' . $where . ' ORDER BY display_name ASC, company_name ASC LIMIT ' . $limit
        );
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch()) {
            $contactId = (int) $row['id'];
            if (EmployeeRetentionService::applyIfExpired($contactId)) {
                $refetch = Database::pdo()->prepare('SELECT * FROM dg_contacts WHERE id = :id LIMIT 1');
                $refetch->execute(['id' => $contactId]);
                $row = $refetch->fetch() ?: $row;
            }
            $items[] = self::map($row);
        }

        return $items;
    }

    /**
     * Letzte Kontakte für Picker ohne Suchbegriff (z. B. „Kontakt öffnen“ im Writer).
     *
     * @return list<Contact>
     */
    public static function recentPicker(int $limit = 25, ?User $viewer = null): array
    {
        $limit = max(1, min(50, $limit));
        [$where, $params] = self::buildSearchWhere('', $viewer);
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_contacts ' . $where . ' ORDER BY updated_at DESC, id DESC LIMIT ' . $limit
        );
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch()) {
            $contactId = (int) $row['id'];
            if (EmployeeRetentionService::applyIfExpired($contactId)) {
                $refetch = Database::pdo()->prepare('SELECT * FROM dg_contacts WHERE id = :id LIMIT 1');
                $refetch->execute(['id' => $contactId]);
                $row = $refetch->fetch() ?: $row;
            }
            $items[] = self::map($row);
        }

        return $items;
    }

    /**
     * @return list<array{id: int, label: string, meta: string, customer_name: string, email: string, phone: string}>
     */
    public static function pickerRecent(int $limit = 25, ?User $viewer = null): array
    {
        $items = [];
        foreach (self::recentPicker($limit, $viewer) as $contact) {
            $label = trim($contact->companyName);
            if ($label === '') {
                $label = trim($contact->displayName);
            }
            if ($label === '') {
                $label = trim($contact->firstName . ' ' . $contact->lastName);
            }
            if ($label === '') {
                $label = trim($contact->email);
            }
            if ($label === '') {
                $label = trim($contact->login);
            }

            $meta = [];
            if ($contact->email !== '') {
                $meta[] = $contact->email;
            }
            if ($contact->companyName !== '' && $label !== $contact->companyName) {
                $meta[] = $contact->companyName;
            }
            if ($contact->customerNumber !== '') {
                $meta[] = 'Kd.-Nr. ' . $contact->customerNumber;
            }

            $phone = trim($contact->phone1);
            if ($phone === '') {
                $phone = trim($contact->phone2);
            }

            $items[] = [
                'id' => $contact->id,
                'label' => $label,
                'meta' => implode(' · ', $meta),
                'customer_name' => $label,
                'email' => trim($contact->email),
                'phone' => $phone,
                'document_locale' => DocumentLocale::forContact($contact->documentLocale),
            ];
        }

        return $items;
    }

    /**
     * Kontakt-Suchergebnisse für Picker (Terminkalender, Belege, …).
     *
     * @return list<array{id: int, label: string, meta: string, customer_name: string, email: string, phone: string}>
     */
    public static function pickerItems(string $search, int $limit = 15, ?User $viewer = null): array
    {
        $items = [];
        foreach (self::searchPicker($search, $limit, $viewer) as $contact) {
            $label = trim($contact->companyName);
            if ($label === '') {
                $label = trim($contact->displayName);
            }
            if ($label === '') {
                $label = trim($contact->firstName . ' ' . $contact->lastName);
            }
            if ($label === '') {
                $label = trim($contact->email);
            }
            if ($label === '') {
                $label = trim($contact->login);
            }

            $meta = [];
            if ($contact->email !== '') {
                $meta[] = $contact->email;
            }
            if ($contact->companyName !== '' && $label !== $contact->companyName) {
                $meta[] = $contact->companyName;
            }
            if ($contact->customerNumber !== '') {
                $meta[] = 'Kd.-Nr. ' . $contact->customerNumber;
            }
            if ($contact->login !== '') {
                $meta[] = 'Login ' . $contact->login;
            }

            $phone = trim($contact->phone1);
            if ($phone === '') {
                $phone = trim($contact->phone2);
            }

            $items[] = [
                'id' => $contact->id,
                'label' => $label,
                'meta' => implode(' · ', $meta),
                'customer_name' => $label,
                'email' => trim($contact->email),
                'phone' => $phone,
                'document_locale' => DocumentLocale::forContact($contact->documentLocale),
            ];
        }

        return $items;
    }

    /**
     * Alle Kontakte für LDAP-Telefonbuch-Vollsync (LT6) — ohne Viewer-Filter.
     *
     * @return list<Contact>
     */
    public static function listAllForPhonebookSync(): array
    {
        $stmt = Database::pdo()->query('SELECT * FROM dg_contacts ORDER BY id ASC');
        if ($stmt === false) {
            return [];
        }

        $items = [];
        while ($row = $stmt->fetch()) {
            $items[] = self::map($row);
        }

        return $items;
    }

    /**
     * Findet einen Datensatz anhand der ID
     * @param int $id Datensatz-ID
     * @return ?Contact
     */
    public static function findById(int $id): ?Contact
    {
        self::$retentionPurgedOnLastFind = EmployeeRetentionService::applyIfExpired($id);

        $stmt = Database::pdo()->prepare('SELECT * FROM dg_contacts WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ? self::map($row) : null;
    }

    /**
     * Matching für Org-Schwester-Import (MF6c): E-Mail (auch email_2).
     */
    public static function findByEmailMatch(string $email): ?Contact
    {
        $email = strtolower(trim($email));
        if ($email === '' || !Database::isConfigured()) {
            return null;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_contacts
             WHERE LOWER(TRIM(email)) = :email OR LOWER(TRIM(email_2)) = :email2
             ORDER BY id ASC LIMIT 1'
        );
        $stmt->execute(['email' => $email, 'email2' => $email]);
        $row = $stmt->fetch();

        return $row ? self::map($row) : null;
    }

    public static function findByCustomerNumber(string $number): ?Contact
    {
        $number = trim($number);
        if ($number === '' || !Database::isConfigured()) {
            return null;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_contacts WHERE TRIM(customer_number) = :n ORDER BY id ASC LIMIT 1'
        );
        $stmt->execute(['n' => $number]);
        $row = $stmt->fetch();

        return $row ? self::map($row) : null;
    }

    public static function findByLogin(string $login): ?Contact
    {
        $login = trim($login);
        if ($login === '' || !Database::isConfigured()) {
            return null;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_contacts WHERE login = :login ORDER BY id ASC LIMIT 1'
        );
        $stmt->execute(['login' => $login]);
        $row = $stmt->fetch();

        return $row ? self::map($row) : null;
    }

    public static function findBySupplierNumber(string $number): ?Contact
    {
        $number = trim($number);
        if ($number === '' || !Database::isConfigured()) {
            return null;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_contacts WHERE TRIM(supplier_number) = :n ORDER BY id ASC LIMIT 1'
        );
        $stmt->execute(['n' => $number]);
        $row = $stmt->fetch();

        return $row ? self::map($row) : null;
    }

    /** CD2b: max. Kandidaten vor Soft-Score (kein Full-Scan). */
    public const SOFT_DUPLICATE_CANDIDATE_CAP = 25;

    /**
     * Schlanke Vorfilter für Soft-Duplikate (CD2b).
     * Mindestens ein Filter-Signal nötig — sonst leere Liste (kein Full-Table-Scan).
     *
     * Erwartete Filter-Keys (bereits normiert wo sinnvoll):
     * - vat_id (z. B. DE123456789)
     * - tax_number (nur Ziffern)
     * - postal_code (Ziffernkern)
     * - phone_suffix (letzte 8 Ziffern)
     * - company_prefix (Norm-Firmenpräfix, mind. 3 Zeichen)
     *
     * @param array<string, string> $filters
     * @return list<Contact>
     */
    public static function findSoftDuplicateCandidates(array $filters, ?int $limit = null): array
    {
        $limit = $limit === null ? self::SOFT_DUPLICATE_CANDIDATE_CAP : max(1, min(100, $limit));
        if (!Database::isConfigured()) {
            return [];
        }

        $vat = trim((string) ($filters['vat_id'] ?? ''));
        $tax = trim((string) ($filters['tax_number'] ?? ''));
        $postal = trim((string) ($filters['postal_code'] ?? ''));
        $phoneSuffix = trim((string) ($filters['phone_suffix'] ?? ''));
        $companyPrefix = trim((string) ($filters['company_prefix'] ?? ''));

        $hasSignal = $vat !== '' || $tax !== '' || $postal !== '' || $phoneSuffix !== '' || $companyPrefix !== '';
        if (!$hasSignal) {
            return [];
        }

        $byId = [];
        $pdo = Database::pdo();

        if ($vat !== '') {
            foreach (self::querySoftCandidatesByVat($pdo, $vat, $limit) as $contact) {
                $byId[$contact->id] = $contact;
                if (count($byId) >= $limit) {
                    return array_values($byId);
                }
            }
        }
        if ($tax !== '') {
            foreach (self::querySoftCandidatesByTax($pdo, $tax, $limit) as $contact) {
                $byId[$contact->id] = $contact;
                if (count($byId) >= $limit) {
                    return array_values($byId);
                }
            }
        }
        if ($postal !== '') {
            foreach (self::querySoftCandidatesByPostal($pdo, $postal, $limit) as $contact) {
                $byId[$contact->id] = $contact;
                if (count($byId) >= $limit) {
                    return array_values($byId);
                }
            }
        }
        if ($phoneSuffix !== '') {
            foreach (self::querySoftCandidatesByPhoneSuffix($pdo, $phoneSuffix, $limit) as $contact) {
                $byId[$contact->id] = $contact;
                if (count($byId) >= $limit) {
                    return array_values($byId);
                }
            }
        }
        if ($companyPrefix !== '' && mb_strlen($companyPrefix) >= 3) {
            foreach (self::querySoftCandidatesByCompanyPrefix($pdo, $companyPrefix, $limit) as $contact) {
                $byId[$contact->id] = $contact;
                if (count($byId) >= $limit) {
                    return array_values($byId);
                }
            }
        }

        return array_values($byId);
    }

    /**
     * @return list<Contact>
     */
    private static function querySoftCandidatesByVat(PDO $pdo, string $vatNorm, int $limit): array
    {
        // Rohwerte in DB; Vergleich über bereinigte Form (Spaces/Punkte weg).
        $sql = 'SELECT * FROM dg_contacts
            WHERE vat_id IS NOT NULL AND TRIM(vat_id) <> \'\'
              AND (
                REPLACE(REPLACE(UPPER(TRIM(vat_id)), \' \', \'\'), \'.\', \'\') = :vat
                OR REPLACE(REPLACE(UPPER(TRIM(vat_id)), \' \', \'\'), \'.\', \'\') = :vat_de
              )
            ORDER BY id ASC
            LIMIT ' . (int) $limit;
        $vatBare = str_starts_with($vatNorm, 'DE') ? substr($vatNorm, 2) : $vatNorm;
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'vat' => $vatNorm,
            'vat_de' => strlen($vatBare) === 9 ? 'DE' . $vatBare : $vatNorm,
        ]);

        return self::mapContactRows($stmt->fetchAll() ?: []);
    }

    /**
     * @return list<Contact>
     */
    private static function querySoftCandidatesByTax(PDO $pdo, string $taxDigits, int $limit): array
    {
        $sql = 'SELECT * FROM dg_contacts
            WHERE tax_number IS NOT NULL AND TRIM(tax_number) <> \'\'
              AND REPLACE(REPLACE(REPLACE(REPLACE(TRIM(tax_number), \'/\', \'\'), \' \', \'\'), \'.\', \'\'), \'-\', \'\') = :tax
            ORDER BY id ASC
            LIMIT ' . (int) $limit;
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['tax' => $taxDigits]);

        return self::mapContactRows($stmt->fetchAll() ?: []);
    }

    /**
     * @return list<Contact>
     */
    private static function querySoftCandidatesByPostal(PDO $pdo, string $postalDigits, int $limit): array
    {
        $sql = 'SELECT * FROM dg_contacts
            WHERE address1_postal IS NOT NULL AND TRIM(address1_postal) <> \'\'
              AND REPLACE(REPLACE(REPLACE(REPLACE(UPPER(TRIM(address1_postal)), \'DE-\', \'\'), \'D-\', \'\'), \' \', \'\'), \'-\', \'\') = :plz
            ORDER BY id ASC
            LIMIT ' . (int) $limit;
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['plz' => $postalDigits]);

        return self::mapContactRows($stmt->fetchAll() ?: []);
    }

    /**
     * @return list<Contact>
     */
    private static function querySoftCandidatesByPhoneSuffix(PDO $pdo, string $suffix, int $limit): array
    {
        // Grober SQL-Vorfilter (LIKE); Norm-Suffix prüft findSoftCandidates / Score.
        $like = '%' . $suffix;
        $sql = 'SELECT * FROM dg_contacts
            WHERE (
                (phone_1 IS NOT NULL AND TRIM(phone_1) <> \'\' AND REPLACE(REPLACE(REPLACE(phone_1, \' \', \'\'), \'-\', \'\'), \'/\', \'\') LIKE :s1)
                OR (phone_2 IS NOT NULL AND TRIM(phone_2) <> \'\' AND REPLACE(REPLACE(REPLACE(phone_2, \' \', \'\'), \'-\', \'\'), \'/\', \'\') LIKE :s2)
              )
            ORDER BY id ASC
            LIMIT ' . (int) $limit;
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['s1' => $like, 's2' => $like]);

        return self::mapContactRows($stmt->fetchAll() ?: []);
    }

    /**
     * @return list<Contact>
     */
    private static function querySoftCandidatesByCompanyPrefix(PDO $pdo, string $prefixNorm, int $limit): array
    {
        // LIKE auf Rohfirma; PHP-Norm filtert nach. Kein leeres Prefix (Caller).
        $like = $prefixNorm . '%';
        $sql = 'SELECT * FROM dg_contacts
            WHERE company_name IS NOT NULL AND TRIM(company_name) <> \'\'
              AND (
                LOWER(company_name) LIKE :p1
                OR LOWER(REPLACE(REPLACE(REPLACE(company_name, \'ä\', \'ae\'), \'ö\', \'oe\'), \'ü\', \'ue\')) LIKE :p2
              )
            ORDER BY id ASC
            LIMIT ' . (int) $limit;
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['p1' => $like, 'p2' => $like]);

        return self::mapContactRows($stmt->fetchAll() ?: []);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<Contact>
     */
    private static function mapContactRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = self::map($row);
        }

        return $out;
    }

    /**
     * loginExists
     * @param string $login
     * @param int|null $excludeId
     * @return bool
     */
    public static function loginExists(string $login, ?int $excludeId = null): bool
    {
        $sql = 'SELECT id FROM dg_contacts WHERE login = :login';
        $params = ['login' => $login];
        if ($excludeId) {
            $sql .= ' AND id != :id';
            $params['id'] = $excludeId;
        }
        $stmt = Database::pdo()->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);

        return (bool) $stmt->fetchColumn();
    }

        /**
     * buildSearchWhere
     * @param string $search
     * @param User|null $viewer
     * @param string $roleFilter mitarbeiter|kunde|lieferant|'' 
     * @return array{0: string, 1: array<string, string>}
     */
    private static function buildSearchWhere(string $search, ?User $viewer = null, string $roleFilter = ''): array
    {
        $whereParts = [];
        $params = [];

        if ($viewer !== null && !ContactAccessResolver::canViewAllContactTypes($viewer)) {
            $whereParts[] = "contact_role IN ('dg_kunde', 'kunde', 'lieferant')";
        }

        $roleFilter = strtolower(trim($roleFilter));
        if ($roleFilter === 'mitarbeiter') {
            $whereParts[] = "contact_role IN ('dg_eigenmitarbeiter', 'administrator', 'mitarbeiter')";
        } elseif ($roleFilter === 'kunde') {
            $whereParts[] = "contact_role IN ('dg_kunde', 'kunde')";
        } elseif ($roleFilter === 'lieferant') {
            $whereParts[] = "contact_role = 'lieferant'";
        }

        if ($search !== '') {
            $searchFields = [
                'login',
                'display_name',
                'company_name',
                'email',
                'customer_number',
                'first_name',
                'last_name',
                'contact_note',
            ];
            $searchLikes = [];
            foreach ($searchFields as $index => $field) {
                $param = 'q' . $index;
                $searchLikes[] = $field . ' LIKE :' . $param;
                $params[$param] = '%' . $search . '%';
            }
            $whereParts[] = '(
                ' . implode(' OR ', $searchLikes) . '
            )';
        }

        return [
            $whereParts !== [] ? 'WHERE ' . implode(' AND ', $whereParts) : '',
            $params,
        ];
    }

    /** @param array<string, mixed> $data */
        /**
     * save
     * @param array $data
     * @param int|null $id Datensatz-ID
     * @param array $uploads
     * @return int
     * @throws InvalidArgumentException
     */
    public static function save(array $data, ?int $id = null, array $uploads = []): int
    {
        $login = trim((string) ($data['login'] ?? ''));
        if ($login === '') {
            throw new InvalidArgumentException('Benutzername ist erforderlich.');
        }
        if (self::loginExists($login, $id)) {
            throw new InvalidArgumentException('Benutzername ist bereits vergeben.');
        }

        if ($id && EmployeeRetentionService::applyIfExpired($id)) {
            $data['contact_role'] = 'dg_kunde';
            unset($data['employee']);
            $uploads = [];
            Flash::set(
                'success',
                'Mitarbeiterdaten wurden nach Ablauf der 10-jährigen Aufbewahrungsfrist entfernt. Rolle ist jetzt Kunde.'
            );
        }

        $salutation = trim((string) ($data['salutation'] ?? ''));
        $firstName = trim((string) ($data['first_name'] ?? ''));
        $lastName = trim((string) ($data['last_name'] ?? ''));
        $companyName = trim((string) ($data['company_name'] ?? ''));
        $displayName = trim((string) ($data['display_name'] ?? ''));
        if ($displayName === '') {
            $displayName = $salutation === 'Firma' && $companyName !== ''
                ? $companyName
                : trim($firstName . ' ' . $lastName);
        }

        $fields = [
            'login' => $login,
            'salutation' => $salutation,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'display_name' => $displayName,
            'company_name' => $companyName,
            'email' => EmailNormalizer::normalize((string) ($data['email'] ?? '')),
            'email_2' => EmailNormalizer::normalize((string) ($data['email_2'] ?? '')),
            'phone_1' => PhoneNormalizer::normalize((string) ($data['phone_1'] ?? '')),
            'phone_2' => PhoneNormalizer::normalize((string) ($data['phone_2'] ?? '')),
            'customer_number' => trim((string) ($data['customer_number'] ?? '')),
            'supplier_number' => trim((string) ($data['supplier_number'] ?? '')),
            'tax_number' => trim((string) ($data['tax_number'] ?? '')),
            'vat_id' => trim((string) ($data['vat_id'] ?? '')),
            'contact_note' => trim((string) ($data['contact_note'] ?? '')),
            'address1_extra' => trim((string) ($data['address1_extra'] ?? '')),
            'address1_street' => trim((string) ($data['address1_street'] ?? '')),
            'address1_postal' => trim((string) ($data['address1_postal'] ?? '')),
            'address1_city' => trim((string) ($data['address1_city'] ?? '')),
            'address1_country' => trim((string) ($data['address1_country'] ?? 'DE')) ?: 'DE',
            'address2_extra' => trim((string) ($data['address2_extra'] ?? '')),
            'address2_street' => trim((string) ($data['address2_street'] ?? '')),
            'address2_postal' => trim((string) ($data['address2_postal'] ?? '')),
            'address2_city' => trim((string) ($data['address2_city'] ?? '')),
            'address2_country' => trim((string) ($data['address2_country'] ?? 'DE')) ?: 'DE',
            'website' => WebsiteUrlNormalizer::normalize((string) ($data['website'] ?? '')),
            'contact_role' => self::normalizeContactRole(trim((string) ($data['contact_role'] ?? 'kunde'))),
            'social_linkedin' => WebsiteUrlNormalizer::normalize((string) ($data['social_linkedin'] ?? '')),
            'social_xing' => WebsiteUrlNormalizer::normalize((string) ($data['social_xing'] ?? '')),
            'social_facebook' => WebsiteUrlNormalizer::normalize((string) ($data['social_facebook'] ?? '')),
            'social_instagram' => WebsiteUrlNormalizer::normalize((string) ($data['social_instagram'] ?? '')),
            'social_x' => WebsiteUrlNormalizer::normalize((string) ($data['social_x'] ?? '')),
            'social_youtube' => WebsiteUrlNormalizer::normalize((string) ($data['social_youtube'] ?? '')),
            'social_tiktok' => WebsiteUrlNormalizer::normalize((string) ($data['social_tiktok'] ?? '')),
            'social_github' => WebsiteUrlNormalizer::normalize((string) ($data['social_github'] ?? '')),
            'bank_accounts' => json_encode(self::parseBankAccountsFromPost($data), JSON_UNESCAPED_UNICODE),
            'document_locale' => DocumentLocale::normalize(isset($data['document_locale']) ? (string) $data['document_locale'] : null),
        ];

        $role = $fields['contact_role'];
        $hasEmployee = CrmRole::hasEmployeeProfile($role);
        $existingContact = $id ? self::findById($id) : null;
        $existingFiles = $existingContact ? $existingContact->employeeFiles : ContactFileStorage::emptyFiles();
        if (!array_key_exists('document_locale', $data)) {
            $fields['document_locale'] = $existingContact !== null && $existingContact->documentLocale !== ''
                ? $existingContact->documentLocale
                : null;
        }

        self::ensureContactNumbers($fields);

        // E-Mail-Existenz für Kunden (und allgemein, wenn E-Mail gesetzt) prüfen und speichern
        $emailCheck = self::resolveEmailExistenceFields(
            (string) $fields['email'],
            $existingContact,
            (string) $fields['contact_role']
        );
        $fields['email_existence_status'] = $emailCheck['status'];
        $fields['email_existence_detail'] = $emailCheck['detail'];
        $fields['email_existence_checked_at'] = $emailCheck['checked_at'];

        if ($hasEmployee) {
            $employeeData = EmployeeData::fromPost($data);
            if ($existingContact !== null) {
                $employeeData = EmployeeData::mergeSystemMeta($employeeData, $existingContact->employeeData);
            }
            $authUser = class_exists('AuthService') ? AuthService::user() : null;
            $mayEditPayroll = $authUser instanceof User && PayrollEmployeeAccess::canEdit($authUser);
            $previousPayroll = $existingContact !== null ? $existingContact->employeeData : EmployeeData::empty();
            $employeeData = EmployeeData::preservePayrollIfDenied($employeeData, $previousPayroll, $mayEditPayroll);
            $fields['employee_data'] = json_encode($employeeData, JSON_UNESCAPED_UNICODE);
            $fields['employee_files'] = ContactFileStorage::encodeFiles($existingFiles);
        } else {
            if ($existingContact !== null) {
                ContactFileStorage::deleteAll($existingContact->employeeFiles);
            }
            $fields['employee_data'] = null;
            $fields['employee_files'] = null;
        }

        $pdo = Database::pdo();

        if ($id) {
            $sql = 'UPDATE dg_contacts SET login=:login, salutation=:salutation, first_name=:first_name, last_name=:last_name,
                display_name=:display_name, company_name=:company_name, email=:email, email_2=:email_2,
                email_existence_status=:email_existence_status, email_existence_detail=:email_existence_detail,
                email_existence_checked_at=:email_existence_checked_at,
                phone_1=:phone_1, phone_2=:phone_2, customer_number=:customer_number, supplier_number=:supplier_number,
                tax_number=:tax_number, vat_id=:vat_id, contact_note=:contact_note,
                address1_extra=:address1_extra, address1_street=:address1_street, address1_postal=:address1_postal,
                address1_city=:address1_city, address1_country=:address1_country,
                address2_extra=:address2_extra, address2_street=:address2_street, address2_postal=:address2_postal,
                address2_city=:address2_city, address2_country=:address2_country,
                website=:website, contact_role=:contact_role,
                social_linkedin=:social_linkedin, social_xing=:social_xing, social_facebook=:social_facebook,
                social_instagram=:social_instagram, social_x=:social_x, social_youtube=:social_youtube,
                social_tiktok=:social_tiktok, social_github=:social_github, bank_accounts=:bank_accounts,
                document_locale=:document_locale,
                employee_data=:employee_data, employee_files=:employee_files
                WHERE id=:id';
            $fields['id'] = $id;
            $pdo->prepare($sql)->execute($fields);
            $contactId = $id;
        } else {
            $sql = 'INSERT INTO dg_contacts (login, salutation, first_name, last_name, display_name, company_name,
            email, email_2, email_existence_status, email_existence_detail, email_existence_checked_at,
            phone_1, phone_2, customer_number, supplier_number, tax_number, vat_id, contact_note,
            address1_extra, address1_street, address1_postal, address1_city, address1_country,
            address2_extra, address2_street, address2_postal, address2_city, address2_country,
            website, contact_role, social_linkedin, social_xing, social_facebook, social_instagram,
            social_x, social_youtube, social_tiktok, social_github, bank_accounts, document_locale, employee_data, employee_files) VALUES (
            :login, :salutation, :first_name, :last_name, :display_name, :company_name,
            :email, :email_2, :email_existence_status, :email_existence_detail, :email_existence_checked_at,
            :phone_1, :phone_2, :customer_number, :supplier_number, :tax_number, :vat_id, :contact_note,
            :address1_extra, :address1_street, :address1_postal, :address1_city, :address1_country,
            :address2_extra, :address2_street, :address2_postal, :address2_city, :address2_country,
            :website, :contact_role, :social_linkedin, :social_xing, :social_facebook, :social_instagram,
            :social_x, :social_youtube, :social_tiktok, :social_github, :bank_accounts, :document_locale, :employee_data, :employee_files)';
            $pdo->prepare($sql)->execute($fields);
            $contactId = (int) $pdo->lastInsertId();
        }

        self::writeOriginFirmNote($contactId, (string) ($data['origin_firm_note'] ?? ''));

        $uploads = ContactFileStorage::reshapePhpFilesField($uploads);
        if ($hasEmployee && self::hasEmployeeUploads($uploads)) {
            $merged = ContactFileStorage::processUploads($contactId, $uploads, $existingFiles);
            $stmt = $pdo->prepare('UPDATE dg_contacts SET employee_files = :employee_files WHERE id = :id');
            $stmt->execute([
                'employee_files' => ContactFileStorage::encodeFiles($merged),
                'id' => $contactId,
            ]);
        }

        // Lohn L3c: MA↔Lohnart nur bei Schreibrecht + explizitem Formular-Flag
        if ($hasEmployee) {
            $authUserAssign = class_exists('AuthService') ? AuthService::user() : null;
            $mayEditAssign = $authUserAssign instanceof User && PayrollEmployeeAccess::canEdit($authUserAssign);
            if ($mayEditAssign && !empty($data['payroll_wage_assignments_sync'])) {
                $assignRows = PayrollEmployeeWageAssignmentRepository::parseFromPost($data);
                PayrollEmployeeWageAssignmentRepository::syncForContact($contactId, $assignRows);
            }
        }

        $savedContact = self::findById($contactId);
        if ($savedContact !== null) {
            if ($savedContact->isCompany()) {
                $pdo->prepare('DELETE FROM dg_contact_company_links WHERE person_contact_id = :id')
                    ->execute(['id' => $contactId]);
                ContactCompanyLinkRepository::syncEmployeesForCompany($contactId, $data);
            } else {
                $pdo->prepare('DELETE FROM dg_contact_company_links WHERE company_contact_id = :id')
                    ->execute(['id' => $contactId]);
                ContactCompanyLinkRepository::syncEmployerForPerson($contactId, $data);
            }
            // LT5: LDAP Telefonbuch (No-Op wenn Config fehlt/disabled; nie Save abbrechen)
            LdapPhonebookContactHook::afterSave($savedContact);
        }

        return $contactId;
    }

    /**
     * @param array<string, array<string, string>|list<array<string, string>>> $employeeFiles
     */
    public static function updateEmployeeFiles(int $id, array $employeeFiles): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('Ungültige Kontakt-ID.');
        }
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('UPDATE dg_contacts SET employee_files = :employee_files WHERE id = :id');
        $stmt->execute([
            'employee_files' => ContactFileStorage::encodeFiles($employeeFiles),
            'id' => $id,
        ]);
    }

    /**
     * updateEmployeeData
     * @param int $id Datensatz-ID
     * @param array $employeeData
     * @return void
     */
    public static function updateEmployeeData(int $id, array $employeeData): void
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('UPDATE dg_contacts SET employee_data = :employee_data WHERE id = :id');
        $stmt->execute([
            'employee_data' => json_encode(EmployeeData::sanitize($employeeData), JSON_UNESCAPED_UNICODE),
            'id' => $id,
        ]);
    }

    /**
     * isEmailInUse
     * @param string $email
     * @param int|null $excludeContactId
     * @return bool
     */
    public static function isEmailInUse(string $email, ?int $excludeContactId = null): bool
    {
        $email = strtolower(trim($email));
        if ($email === '' || !Database::isConfigured()) {
            return false;
        }

        $sql = 'SELECT id FROM dg_contacts
                WHERE (LOWER(TRIM(email)) = :email OR LOWER(TRIM(email_2)) = :email2)';
        $params = ['email' => $email, 'email2' => $email];
        if ($excludeContactId !== null && $excludeContactId > 0) {
            $sql .= ' AND id <> :exclude_id';
            $params['exclude_id'] = $excludeContactId;
        }
        $sql .= ' LIMIT 1';

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * setPrimaryEmailIfEmpty
     * @param int $id Datensatz-ID
     * @param string $email
     * @return void
     */
    public static function setPrimaryEmailIfEmpty(int $id, string $email): void
    {
        $email = trim($email);
        if ($id <= 0 || $email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'UPDATE dg_contacts SET email = :email WHERE id = :id AND (email IS NULL OR TRIM(email) = \'\')'
        );
        $stmt->execute(['email' => $email, 'id' => $id]);
    }

        /**
     * stammForSocialDraft
     * @param Contact $contact
     * @return array<string, string>
     */
    public static function stammForSocialDraft(Contact $contact): array
    {
        return [
            'first_name' => $contact->firstName,
            'last_name' => $contact->lastName,
            'company_name' => $contact->companyName,
            'display_name' => $contact->displayName,
            'address1_street' => $contact->address1Street,
            'address1_postal' => $contact->address1Postal,
            'address1_city' => $contact->address1City,
            'address1_country' => $contact->address1Country,
            'tax_number' => $contact->taxNumber,
            'vat_id' => $contact->vatId,
        ];
    }

        /**
     * prepareSocialSecurityRegistrationDraft
     * @param array $post
     * @param int $contactId Kontakt-ID
     * @param array $uploads
     * @return array{ok: bool, missing: list<string>, warnings: list<string>, contact_id: int}
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function prepareSocialSecurityRegistrationDraft(array $post, int $contactId, array $uploads = []): array
    {
        if ($contactId <= 0) {
            throw new InvalidArgumentException('Kontakt muss zuerst gespeichert werden.');
        }

        $savedId = self::save($post, $contactId, $uploads);
        $contact = self::findById($savedId);
        if ($contact === null || !CrmRole::hasEmployeeProfile($contact->contactRole)) {
            throw new RuntimeException('Mitarbeiterprofil nicht gefunden.');
        }

        $result = SocialSecurityRegistrationDraft::build(
            $contact->employeeData,
            self::stammForSocialDraft($contact)
        );
        $employeeData = SocialSecurityRegistrationDraft::applyDraftResult($contact->employeeData, $result);
        self::updateEmployeeData($savedId, $employeeData);

        return [
            'ok' => $result['ok'],
            'missing' => $result['missing'],
            'warnings' => $result['warnings'],
            'contact_id' => $savedId,
        ];
    }

    /**
     * defaultBankAccounts.
     *
     * @return list<array<string, string>>
     */
        public static function defaultBankAccounts(): array
    {
        return [BankAccountTypes::emptyAccount('giro')];
    }

    /**
     * bankTypes.
     *
     * @return array<string, string>
     */
        public static function bankTypes(): array
    {
        return BankAccountTypes::labels();
    }

        /**
     * parseBankAccountsFromPost
     * @param array $data
     * @return array
     */
    public static function parseBankAccountsFromPost(array $data): array
    {
        $raw = $data['bank_accounts'] ?? [];
        if (!is_array($raw)) {
            return [];
        }

        $accounts = [];
        foreach ($raw as $account) {
            if (!is_array($account)) {
                continue;
            }
            $row = BankAccountTypes::sanitizeRow($account);
            if (BankAccountTypes::isEmpty($row)) {
                continue;
            }
            $accounts[] = $row;
        }

        return $accounts;
    }

        /**
     * hasEmployeeUploads
     * @param array $uploads
     * @return bool
     */
    private static function hasEmployeeUploads(array $uploads): bool
    {
        foreach (array_keys(EmployeeData::documentTypes() + EmployeeData::disabilityDocumentTypes()) as $type) {
            if (isset($uploads[$type]['error']) && (int) $uploads[$type]['error'] !== UPLOAD_ERR_NO_FILE) {
                return true;
            }
        }

        foreach (array_keys(EmployeeData::multiDocumentTypes()) as $type) {
            $errors = $uploads[$type]['error'] ?? null;
            if (!is_array($errors)) {
                continue;
            }
            foreach ($errors as $error) {
                if ((int) $error !== UPLOAD_ERR_NO_FILE) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * socialFormKeys.
     *
     * @return array<string, string>
     */
        public static function socialFormKeys(): array
    {
        return [
            'social_linkedin' => 'LinkedIn',
            'social_xing' => 'Xing',
            'social_facebook' => 'Facebook',
            'social_instagram' => 'Instagram',
            'social_x' => 'X (Twitter)',
            'social_youtube' => 'YouTube',
            'social_tiktok' => 'TikTok',
            'social_github' => 'GitHub',
        ];
    }

    /**
     * normalizeContactRole
     * @param string $role
     * @return string
     */
    private static function normalizeContactRole(string $role): string
    {
        return CrmRole::normalize($role);
    }

        /**
     * ensureContactNumbers
     * @param mixed $fields
     * @return void
     */
    private static function ensureContactNumbers(array &$fields): void
    {
        if (!Database::isConfigured()) {
            return;
        }

        $role = CrmRole::normalize((string) ($fields['contact_role'] ?? ''));
        $isCustomer = in_array($role, ['dg_kunde', 'kunde'], true);
        $isSupplier = $role === 'lieferant';
        $isStaff = in_array($role, ['dg_eigenmitarbeiter', 'administrator', 'mitarbeiter'], true);

        // Kundennummer-Feld: Kunden + Mitarbeiter (dort = Mitarbeiternummer)
        if (($isCustomer || $isStaff) && trim((string) ($fields['customer_number'] ?? '')) === '') {
            try {
                $fields['customer_number'] = NumberRangeSettings::allocateNext('customer', true)['number'];
            } catch (Throwable) {
                // Feld bleibt leer
            }
        }

        if ($isSupplier && trim((string) ($fields['supplier_number'] ?? '')) === '') {
            try {
                $fields['supplier_number'] = NumberRangeSettings::allocateNext('supplier', true)['number'];
            } catch (Throwable) {
                // Feld bleibt leer
            }
        }
    }

    /**
     * isStaffContactRole
     * @param string $role
     * @return bool
     */
    public static function isStaffContactRole(string $role): bool
    {
        $role = self::normalizeContactRole($role);

        return in_array($role, ['dg_eigenmitarbeiter', 'administrator', 'mitarbeiter'], true);
    }

        /**
     * Anzahl aktiver Mitarbeiter-Kontakte (Rolle MA/Admin, ohne Austrittsdatum).
     */
    public static function countActiveStaffContacts(): int
    {
        if (!Database::isConfigured()) {
            return 0;
        }

        $stmt = Database::pdo()->query(
            "SELECT employee_data
             FROM dg_contacts
             WHERE contact_role IN ('dg_eigenmitarbeiter', 'administrator', 'mitarbeiter')"
        );
        if ($stmt === false) {
            return 0;
        }

        $count = 0;
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $data = self::mapEmployeeData($row);
            if (trim((string) ($data['exit_date'] ?? '')) !== '') {
                continue;
            }
            $count++;
        }

        return $count;
    }

    /**
     * Mitarbeiter-Kontakte für Kalender-Zuordnung (noch nicht anderem Kalender-Mitarbeiter zugeordnet).
     * @param int $forEmployeeId
     * @return list<array{id: int, label: string}>
     */
    public static function calendarLinkableContacts(int $forEmployeeId = 0): array
    {
        if (!Database::isConfigured()) {
            return [];
        }

        $sql = "SELECT c.id, c.display_name, c.first_name, c.last_name, c.company_name, c.salutation, c.login
                FROM dg_contacts c
                WHERE c.contact_role IN ('dg_eigenmitarbeiter', 'administrator', 'mitarbeiter')
                AND c.id NOT IN (
                    SELECT contact_id FROM dg_calendar_employees
                    WHERE contact_id > 0" . ($forEmployeeId > 0 ? ' AND id <> :employee_id' : '') . "
                )
                ORDER BY c.display_name ASC, c.last_name ASC, c.first_name ASC";
        $stmt = Database::pdo()->prepare($sql);
        if ($forEmployeeId > 0) {
            $stmt->execute(['employee_id' => $forEmployeeId]);
        } else {
            $stmt->execute();
        }

        $options = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $contact = self::map($row);
            $options[] = [
                'id' => $contact->id,
                'label' => $contact->listLabel(),
            ];
        }

        return $options;
    }

    /**
     * Mitarbeiter-Kontakt zu CRM-Benutzer (E-Mail, sonst Login).
     * Match: Kontakt-E-Mail/E-Mail-2 = User-E-Mail, oder Kontakt-Login = User-Benutzername/E-Mail.
     *
     * @return ?int
     */
    public static function findStaffContactIdForUser(User $user): ?int
    {
        if (!Database::isConfigured()) {
            return null;
        }

        $roles = "'dg_eigenmitarbeiter', 'administrator', 'mitarbeiter'";
        $email = strtolower(trim($user->email));
        $login = strtolower(trim($user->username));

        if ($email !== '') {
            $stmt = Database::pdo()->prepare(
                "SELECT id FROM dg_contacts
                 WHERE contact_role IN ({$roles})
                 AND (
                     LOWER(TRIM(email)) = :email
                     OR LOWER(TRIM(email_2)) = :email2
                     OR LOWER(TRIM(login)) = :login_via_email
                 )
                 ORDER BY id ASC LIMIT 1"
            );
            $stmt->execute([
                'email' => $email,
                'email2' => $email,
                'login_via_email' => $email,
            ]);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                return (int) $id;
            }
        }

        if ($login !== '') {
            $stmt = Database::pdo()->prepare(
                "SELECT id FROM dg_contacts
                 WHERE contact_role IN ({$roles})
                 AND (
                     LOWER(TRIM(login)) = :login
                     OR LOWER(TRIM(email)) = :login_as_email
                     OR LOWER(TRIM(email_2)) = :login_as_email2
                 )
                 ORDER BY id ASC LIMIT 1"
            );
            $stmt->execute([
                'login' => $login,
                'login_as_email' => $login,
                'login_as_email2' => $login,
            ]);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                return (int) $id;
            }
        }

        return null;
    }

    /**
     * @return array{status: string, detail: string, checked_at: ?string}
     */
    private static function resolveEmailExistenceFields(string $email, ?Contact $existing, string $contactRole): array
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return [
                'status' => EmailExistenceChecker::STATUS_UNKNOWN,
                'detail' => '',
                'checked_at' => null,
            ];
        }

        $reuseDays = 90;
        if ($existing !== null) {
            $prevEmail = strtolower(trim($existing->email));
            $prevStatus = '';
            $prevDetail = '';
            $prevChecked = null;
            // Optional columns may not yet be on entity — read via SQL when needed
            try {
                $stmt = Database::pdo()->prepare(
                    'SELECT email_existence_status, email_existence_detail, email_existence_checked_at
                     FROM dg_contacts WHERE id = :id LIMIT 1'
                );
                $stmt->execute(['id' => $existing->id]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    $prevStatus = (string) ($row['email_existence_status'] ?? '');
                    $prevDetail = (string) ($row['email_existence_detail'] ?? '');
                    $prevChecked = $row['email_existence_checked_at'] ?? null;
                }
            } catch (Throwable) {
                // column may be missing until migration
            }

            if (
                $prevEmail === $email
                && $prevStatus === EmailExistenceChecker::STATUS_OK
                && is_string($prevChecked)
                && $prevChecked !== ''
                && strtotime($prevChecked) !== false
                && (time() - (int) strtotime($prevChecked)) < ($reuseDays * 86400)
            ) {
                return [
                    'status' => $prevStatus,
                    'detail' => $prevDetail,
                    'checked_at' => $prevChecked,
                ];
            }
        }

        $result = EmailExistenceChecker::check($email);
        $isCustomer = $contactRole === 'kunde'
            || $contactRole === (string) App::config('roles.customer', 'dg_kunde')
            || str_contains(strtolower($contactRole), 'kunde');

        if ($isCustomer && !$result['ok']) {
            throw new InvalidArgumentException(
                'Kunden-E-Mail scheint nicht erreichbar: ' . $result['detail']
            );
        }

        return [
            'status' => $result['status'],
            'detail' => $result['detail'],
            'checked_at' => $result['checked_at'],
        ];
    }

    /**
     * emptyForm.
     *
     * @return array<string, string>
     */
    public static function emptyForm(): array
    {
        return [
            'login' => '', 'salutation' => '', 'first_name' => '', 'last_name' => '', 'display_name' => '',
            'company_name' => '', 'email' => '', 'email_2' => '', 'phone_1' => '', 'phone_2' => '',
            'customer_number' => '', 'supplier_number' => '', 'tax_number' => '', 'vat_id' => '', 'contact_note' => '',
            'origin_firm_note' => '',
            'address1_extra' => '', 'address1_street' => '', 'address1_postal' => '', 'address1_city' => '', 'address1_country' => 'DE',
            'address2_extra' => '', 'address2_street' => '', 'address2_postal' => '', 'address2_city' => '', 'address2_country' => 'DE',
            'website' => '', 'contact_role' => 'dg_kunde', 'document_locale' => '',
            'social_linkedin' => '', 'social_xing' => '', 'social_facebook' => '', 'social_instagram' => '',
            'social_x' => '', 'social_youtube' => '', 'social_tiktok' => '', 'social_github' => '',
        ];
    }

        /**
     * toForm
     * @param Contact $c
     * @return array<string, string>
     */
    public static function toForm(Contact $c): array
    {
        $form = [
            'login' => $c->login, 'salutation' => $c->salutation, 'first_name' => $c->firstName,
            'last_name' => $c->lastName, 'display_name' => $c->displayName, 'company_name' => $c->companyName,
            'email' => $c->email, 'email_2' => $c->email2, 'phone_1' => $c->phone1, 'phone_2' => $c->phone2,
            'customer_number' => $c->customerNumber, 'supplier_number' => $c->supplierNumber,
            'tax_number' => $c->taxNumber, 'vat_id' => $c->vatId, 'contact_note' => $c->contactNote,
            'origin_firm_note' => self::readOriginFirmNote($c->id),
            'address1_extra' => $c->address1Extra, 'address1_street' => $c->address1Street,
            'address1_postal' => $c->address1Postal, 'address1_city' => $c->address1City, 'address1_country' => $c->address1Country,
            'address2_extra' => $c->address2Extra, 'address2_street' => $c->address2Street,
            'address2_postal' => $c->address2Postal, 'address2_city' => $c->address2City, 'address2_country' => $c->address2Country,
            'website' => $c->website, 'contact_role' => CrmRole::normalize($c->contactRole),
            'document_locale' => $c->documentLocale,
        ];
        foreach ($c->social as $key => $value) {
            $form['social_' . $key] = $value;
        }
        $form['email_existence_status'] = '';
        $form['email_existence_detail'] = '';
        $form['email_existence_checked_at'] = '';
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT email_existence_status, email_existence_detail, email_existence_checked_at
                 FROM dg_contacts WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $c->id]);
            $row = $stmt->fetch();
            if (is_array($row)) {
                $form['email_existence_status'] = (string) ($row['email_existence_status'] ?? '');
                $form['email_existence_detail'] = (string) ($row['email_existence_detail'] ?? '');
                $form['email_existence_checked_at'] = (string) ($row['email_existence_checked_at'] ?? '');
            }
        } catch (Throwable) {
        }

        return $form;
    }

        /**
     * mapBankAccounts
     * @param array $row Datenbankzeile
     * @return array
     */
    private static function mapBankAccounts(array $row): array
    {
        if (empty($row['bank_accounts'])) {
            return [];
        }
        $decoded = json_decode((string) $row['bank_accounts'], true);

        return is_array($decoded) ? $decoded : [];
    }

        /**
     * mapEmployeeData
     * @param array $row Datenbankzeile
     * @return array
     */
    private static function mapEmployeeData(array $row): array
    {
        if (empty($row['employee_data'])) {
            return EmployeeData::empty();
        }
        $decoded = json_decode((string) $row['employee_data'], true);

        return is_array($decoded) ? EmployeeData::sanitize($decoded) : EmployeeData::empty();
    }

        /**
     * mapEmployeeFiles
     * @param array $row Datenbankzeile
     * @return array
     */
    private static function mapEmployeeFiles(array $row): array
    {
        if (empty($row['employee_files'])) {
            return ContactFileStorage::emptyFiles();
        }
        $decoded = json_decode((string) $row['employee_files'], true);

        return ContactFileStorage::normalizeFiles($decoded);
    }

        /**
     * mapSocial
     * @param array $row Datenbankzeile
     * @return array
     */
    private static function mapSocial(array $row): array
    {
        return [
            'linkedin' => (string) ($row['social_linkedin'] ?? ''),
            'xing' => (string) ($row['social_xing'] ?? ''),
            'facebook' => (string) ($row['social_facebook'] ?? ''),
            'instagram' => (string) ($row['social_instagram'] ?? ''),
            'x' => (string) ($row['social_x'] ?? ''),
            'youtube' => (string) ($row['social_youtube'] ?? ''),
            'tiktok' => (string) ($row['social_tiktok'] ?? ''),
            'github' => (string) ($row['social_github'] ?? ''),
        ];
    }

        /**
     * map
     * @param array $row Datenbankzeile
     * @return Contact
     */
    private static function map(array $row): Contact
    {
        $persons = [];
        if (!empty($row['contact_persons'])) {
            $decoded = json_decode((string) $row['contact_persons'], true);
            if (is_array($decoded)) {
                $persons = $decoded;
            }
        }

        return new Contact(
            (int) $row['id'],
            (string) $row['login'],
            (string) $row['salutation'],
            (string) $row['first_name'],
            (string) $row['last_name'],
            (string) $row['display_name'],
            (string) $row['company_name'],
            (string) $row['email'],
            (string) ($row['email_2'] ?? ''),
            (string) ($row['phone_1'] ?? ''),
            (string) ($row['phone_2'] ?? ''),
            (string) ($row['customer_number'] ?? ''),
            (string) ($row['supplier_number'] ?? ''),
            (string) ($row['tax_number'] ?? ''),
            (string) ($row['vat_id'] ?? ''),
            (string) ($row['contact_note'] ?? ''),
            (string) ($row['address1_extra'] ?? ''),
            (string) ($row['address1_street'] ?? ''),
            (string) ($row['address1_postal'] ?? ''),
            (string) ($row['address1_city'] ?? ''),
            (string) ($row['address1_country'] ?? 'DE'),
            (string) ($row['address2_extra'] ?? ''),
            (string) ($row['address2_street'] ?? ''),
            (string) ($row['address2_postal'] ?? ''),
            (string) ($row['address2_city'] ?? ''),
            (string) ($row['address2_country'] ?? 'DE'),
            (string) ($row['website'] ?? ''),
            CrmRole::normalize((string) ($row['contact_role'] ?? 'dg_kunde')),
            self::mapSocial($row),
            self::mapBankAccounts($row),
            self::mapEmployeeData($row),
            self::mapEmployeeFiles($row),
            $persons,
            DocumentLocale::normalize(isset($row['document_locale']) ? (string) $row['document_locale'] : null) ?? '',
        );
    }

    public static function originFirmNoteColumnReady(): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            $ready = Database::pdo()->query(
                "SHOW COLUMNS FROM dg_contacts LIKE 'origin_firm_note'"
            )->fetchColumn() !== false;
        } catch (Throwable) {
            $ready = false;
        }

        return $ready;
    }

    private static function readOriginFirmNote(int $contactId): string
    {
        if ($contactId < 1 || !self::originFirmNoteColumnReady()) {
            return '';
        }
        $stmt = Database::pdo()->prepare('SELECT origin_firm_note FROM dg_contacts WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $contactId]);
        $v = $stmt->fetchColumn();

        return is_string($v) ? $v : '';
    }

    private static function writeOriginFirmNote(int $contactId, string $note): void
    {
        if ($contactId < 1 || !self::originFirmNoteColumnReady()) {
            return;
        }
        Database::pdo()->prepare(
            'UPDATE dg_contacts SET origin_firm_note = :n WHERE id = :id'
        )->execute([
            'id' => $contactId,
            'n' => mb_substr(trim($note), 0, 191),
        ]);
    }

    /**
     * Löscht einen Datensatz
     * @param int $id Datensatz-ID
     * @return void
     * @throws InvalidArgumentException
     */
    public static function delete(int $id): void
    {
        $contact = self::findById($id);
        if ($contact === null) {
            throw new InvalidArgumentException('Kontakt nicht gefunden.');
        }

        ContactFileStorage::deleteAll($contact->employeeFiles);
        ContactCompanyLinkRepository::deleteForContact($id);
        Database::pdo()->prepare('DELETE FROM dg_contacts WHERE id = :id')->execute(['id' => $id]);
        // LT5: LDAP-Eintrag entfernen (Snapshot vor Delete; No-Op ohne enabled Config)
        LdapPhonebookContactHook::afterDelete($contact);
    }
}
