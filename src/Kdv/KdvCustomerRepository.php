<?php
declare(strict_types=1);

/**
 * CRUD und Statistik für KDV-SaaS-Kunden.
 * Stammdaten der Akte bleiben in `dg_kdv_customers`; optionaler CRM-Kontakt
 * über `contact_id` → `dg_contacts` (kein zweites Adressbuch).
 */
final class KdvCustomerRepository
{
    public const STATUSES = [
        'neu'          => 'Neu',
        'dns_pending'  => 'DNS ausstehend',
        'installiert'  => 'CRM installiert',
        'aktiv'        => 'Aktiv',
        'gesperrt'     => 'Gesperrt',
        'gekuendigt'   => 'Gekündigt',
    ];

    /** Sichtbarer Ablauf bis „CRM installiert“ (KDV-Akte). */
    public const STATUS_FLOW_UNTIL_INSTALLED = ['neu', 'dns_pending', 'installiert'];

    public const TARIFFS = [
        'basic'      => 'Basic',
        'business'   => 'Business',
        'enterprise' => 'Enterprise',
    ];

    public const FIRM_RELATIONS = [
        'standalone' => 'Eigenständig',
        'tochter' => 'Tochter',
        'schwester' => 'Schwester',
        'nachfolger' => 'Nachfolger (Umfirmierung)',
        'vorgaenger' => 'Vorgänger (Umfirmierung)',
    ];

    public const FIRM_SLOT_STATUSES = [
        'active' => 'Aktiv',
        'archive_readonly' => 'Archiv (nur lesen)',
        'closed' => 'Geschlossen',
    ];

    /** @return list<array<string, mixed>> */
    public static function list(): array
    {
        return self::paginate(1, 'all')['items'];
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int, per_page_key: string}
     */
    /** @var array<string, string> */
    public const LIST_SORT_COLUMNS = [
        'company' => 'company_name',
        'domain' => 'domain',
        'contact' => 'contact_name',
        'tariff' => 'tariff',
        'price' => 'monthly_price',
        'status' => 'status',
        'version' => 'crm_version',
    ];

    public static function paginate(
        int $page = 1,
        string $perPageKey = ListPagination::DEFAULT,
        int $hardCap = 10000,
        string $sort = '',
        string $dir = 'asc'
    ): array {
        $perPageKey = ListPagination::parsePerPageKey($perPageKey);
        if (!Database::isConfigured()) {
            return ListPagination::emptyResult($perPageKey);
        }
        MigrationRunner::runPending();
        $total = min((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_kdv_customers')->fetchColumn(), max(1, $hardCap));
        $meta = ListPagination::sliceMeta($total, $page, $perPageKey);
        $order = TableSort::sqlOrderClause(
            $sort,
            $dir,
            self::LIST_SORT_COLUMNS,
            'ORDER BY company_name ASC'
        );
        $sql = 'SELECT * FROM dg_kdv_customers ' . $order;
        if ($meta['show_all'] || $total === 0) {
            $stmt = Database::pdo()->query($sql . ' LIMIT ' . max(1, $hardCap));
            $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        } else {
            $stmt = Database::pdo()->prepare($sql . ' LIMIT :limit OFFSET :offset');
            $stmt->bindValue(':limit', $meta['limit'], PDO::PARAM_INT);
            $stmt->bindValue(':offset', $meta['offset'], PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        return ListPagination::result($rows, $total, $meta);
    }

    /** @return array<string, mixed>|null */
    public static function findById(int $id): ?array
    {
        if ($id < 1 || !Database::isConfigured()) return null;
        MigrationRunner::runPending();

        $stmt = Database::pdo()->prepare('SELECT * FROM dg_kdv_customers WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** @return array<string, mixed>|null */
    public static function findByContactEmail(string $email): ?array
    {
        $email = strtolower(trim($email));
        if ($email === '' || !Database::isConfigured()) return null;
        MigrationRunner::runPending();

        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_kdv_customers WHERE LOWER(contact_email) = :email ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** @return array<string, mixed>|null */
    public static function findByShopSession(string $token): ?array
    {
        $token = trim($token);
        if ($token === '' || !Database::isConfigured()) return null;
        MigrationRunner::runPending();

        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_kdv_customers
             WHERE shop_session_token = :t
               AND shop_session_expires IS NOT NULL
               AND shop_session_expires > NOW()
             LIMIT 1'
        );
        $stmt->execute(['t' => $token]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** @return array{total: int, active: int, revenue: float} */
    public static function stats(): array
    {
        if (!Database::isConfigured()) return ['total' => 0, 'active' => 0, 'revenue' => 0.0];
        MigrationRunner::runPending();

        $pdo = Database::pdo();
        $total = (int) $pdo->query('SELECT COUNT(*) FROM dg_kdv_customers')->fetchColumn();
        $active = (int) $pdo->query("SELECT COUNT(*) FROM dg_kdv_customers WHERE status = 'aktiv'")->fetchColumn();
        if (self::multiFirmaColumnsReady()) {
            $revenue = (float) $pdo->query(
                "SELECT COALESCE(SUM(monthly_price), 0) FROM dg_kdv_customers
                 WHERE status = 'aktiv' AND firm_slot_status = 'active'"
            )->fetchColumn();
        } else {
            $revenue = (float) $pdo->query("SELECT COALESCE(SUM(monthly_price), 0) FROM dg_kdv_customers WHERE status = 'aktiv'")->fetchColumn();
        }

        return ['total' => $total, 'active' => $active, 'revenue' => $revenue];
    }

    /**
     * @param array<string, mixed> $data
     * @throws RuntimeException
     * @throws InvalidArgumentException
     */
    public static function save(array $data, ?int $id = null): int
    {
        if (!Database::isConfigured()) throw new RuntimeException('Datenbank nicht verbunden.');
        MigrationRunner::runPending();

        $fields = [
            'company_name'  => trim((string) ($data['company_name'] ?? '')),
            'domain'        => trim((string) ($data['domain'] ?? '')),
            'db_name'       => trim((string) ($data['db_name'] ?? '')) ?: null,
            'contact_name'  => trim((string) ($data['contact_name'] ?? '')) ?: null,
            'contact_email' => trim((string) ($data['contact_email'] ?? '')) ?: null,
            'contact_phone' => trim((string) ($data['contact_phone'] ?? '')) ?: null,
            'kas_login'     => trim((string) ($data['kas_login'] ?? '')) ?: null,
            'crm_version'   => trim((string) ($data['crm_version'] ?? '')) ?: null,
            'status'        => isset(self::STATUSES[$data['status'] ?? '']) ? $data['status'] : 'neu',
            'contract_start'=> !empty($data['contract_start']) ? $data['contract_start'] : null,
            'contract_end'  => !empty($data['contract_end']) ? $data['contract_end'] : null,
            'tariff'        => isset(self::TARIFFS[$data['tariff'] ?? '']) ? $data['tariff'] : 'basic',
            'monthly_price' => max(0, (float) ($data['monthly_price'] ?? 0)),
            'billing_cycle' => in_array($data['billing_cycle'] ?? '', ['monatlich', 'jaehrlich'], true) ? $data['billing_cycle'] : 'monatlich',
            'notes'         => trim((string) ($data['notes'] ?? '')) ?: null,
        ];

        if (self::contactIdColumnReady()) {
            $crmContactId = (int) ($data['contact_id'] ?? 0);
            if ($crmContactId > 0 && !self::crmContactExists($crmContactId)) {
                throw new InvalidArgumentException('Gewählter CRM-Kontakt wurde nicht gefunden.');
            }
            $fields['contact_id'] = $crmContactId > 0 ? $crmContactId : null;
        }

        if (self::multiFirmaColumnsReady()) {
            $orgId = (int) ($data['org_id'] ?? 0);
            $newOrgName = trim((string) ($data['org_name_new'] ?? ''));
            if ($orgId < 1 && $newOrgName !== '') {
                $orgId = KdvOrgRepository::ensureByName(
                    $newOrgName,
                    trim((string) ($data['contact_email'] ?? '')) ?: null
                );
            }
            $relation = (string) ($data['firm_relation'] ?? 'standalone');
            if (!isset(self::FIRM_RELATIONS[$relation])) {
                $relation = 'standalone';
            }
            $slot = (string) ($data['firm_slot_status'] ?? 'active');
            if (!isset(self::FIRM_SLOT_STATUSES[$slot])) {
                $slot = 'active';
            }

            // MF2: Archiv-Slot-Aktion (Vorgänger)
            if (!empty($data['mf_make_archive_slot'])) {
                $arch = MultiFirmaPricingService::archiveSlotDefaults(
                    !empty($data['effective_from']) ? (string) $data['effective_from'] : null
                );
                $slot = $arch['firm_slot_status'];
                $fields['monthly_price'] = $arch['monthly_price'];
                if (empty($data['effective_to'])) {
                    $data['effective_to'] = $arch['effective_to'];
                }
                if ($relation === 'standalone') {
                    $relation = 'vorgaenger';
                }
            }

            $relatedId = (int) ($data['related_customer_id'] ?? 0);
            $fields['org_id'] = $orgId > 0 ? $orgId : null;
            $fields['firm_relation'] = $relation;
            $fields['related_customer_id'] = $relatedId > 0 ? $relatedId : null;
            $fields['firm_slot_status'] = $slot;
            $fields['effective_from'] = !empty($data['effective_from']) ? $data['effective_from'] : null;
            $fields['effective_to'] = !empty($data['effective_to']) ? $data['effective_to'] : null;

            // MF2: Listen-/Org-Preis übernehmen (nicht wenn gerade Archiv gesetzt)
            if (!empty($data['mf_apply_price']) && empty($data['mf_make_archive_slot'])) {
                $quote = MultiFirmaPricingService::quote([
                    'tariff' => $fields['tariff'],
                    'org_id' => $orgId,
                    'customer_id' => $id ?? 0,
                    'firm_slot_status' => $slot,
                    'firm_relation' => $relation,
                ]);
                $fields['monthly_price'] = $quote['monthly_net'];
            }
        }

        if (self::gewinnermittlungColumnsReady()) {
            $gewinn = UmfirmierungService::normalizeGewinn((string) ($data['gewinnermittlung'] ?? ''));
            $fields['gewinnermittlung'] = $gewinn;
            $fields['company_type'] = mb_substr(trim((string) ($data['company_type'] ?? '')), 0, 80);
            $fields['tax_number_note'] = mb_substr(trim((string) ($data['tax_number_note'] ?? '')), 0, 191);
        }

        if ($fields['company_name'] === '') throw new InvalidArgumentException('Firmenname ist erforderlich.');

        // DS4: leere Domain / Pending → Auto-Host {id}.{base} (D3a: Pending → UPDATE)
        $domainNorm = KdvKundeSubdomain::normalizeHostname($fields['domain']);
        $needsAutoAssign = ($domainNorm === '' || KdvKundeSubdomain::isPendingPlaceholder($domainNorm));
        $isExistingAutoHost = !$needsAutoAssign
            && KdvKundeSubdomain::isManagedAutoHost($domainNorm, $id);
        if ($needsAutoAssign) {
            $fields['domain'] = KdvProvisionApi::pendingDomainPlaceholder();
        } elseif ($domainNorm === '') {
            throw new InvalidArgumentException('Domain ist erforderlich.');
        } else {
            $fields['domain'] = $domainNorm;
        }

        $pdo = Database::pdo();

        if ($id !== null && $id > 0) {
            $sets = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($fields)));
            $stmt = $pdo->prepare("UPDATE dg_kdv_customers SET $sets WHERE id = :id");
            $fields['id'] = $id;
            $stmt->execute($fields);
            self::maybeSetShopPassword($id, $data);
            if ($needsAutoAssign) {
                KdvProvisionApi::applyAutoDomainAfterInsert($id);
                self::mergeAutoSubdomainNotes($id, true, $data);
            } elseif ($isExistingAutoHost) {
                self::mergeAutoSubdomainNotes($id, true, $data);
            }
            return $id;
        }

        $cols = implode(', ', array_keys($fields));
        $placeholders = implode(', ', array_map(fn($k) => ":$k", array_keys($fields)));
        $stmt = $pdo->prepare("INSERT INTO dg_kdv_customers ($cols) VALUES ($placeholders)");
        $stmt->execute($fields);
        $newId = (int) $pdo->lastInsertId();
        self::maybeSetShopPassword($newId, $data);
        if ($needsAutoAssign) {
            try {
                KdvProvisionApi::applyAutoDomainAfterInsert($newId);
            } catch (Throwable $e) {
                try {
                    self::delete($newId);
                } catch (Throwable) {
                    // ignore cleanup
                }
                throw $e;
            }
            self::mergeAutoSubdomainNotes($newId, true, $data);
        }
        return $newId;
    }

    /**
     * notes.auto_subdomain setzen (DS4), ohne andere Notes zu löschen.
     *
     * @param array<string, mixed> $data
     */
    private static function mergeAutoSubdomainNotes(int $id, bool $autoSubdomain, array $data): void
    {
        if (!$autoSubdomain || $id < 1 || !Database::isConfigured()) {
            return;
        }
        $existing = self::findById($id);
        if ($existing === null) {
            return;
        }
        $notesRaw = (string) ($existing['notes'] ?? '');
        $notes = [];
        if ($notesRaw !== '') {
            $decoded = json_decode($notesRaw, true);
            if (is_array($decoded)) {
                $notes = $decoded;
            }
        }
        if (!empty($notes['auto_subdomain'])) {
            return;
        }
        $notes['auto_subdomain'] = true;
        $notes['website_intent'] = false;
        try {
            Database::pdo()->prepare(
                'UPDATE dg_kdv_customers SET notes = :n WHERE id = :id'
            )->execute([
                'n' => json_encode($notes, JSON_UNESCAPED_UNICODE),
                'id' => $id,
            ]);
        } catch (Throwable) {
            // best effort
        }
    }

    public static function multiFirmaColumnsReady(): bool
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
                "SHOW COLUMNS FROM dg_kdv_customers LIKE 'org_id'"
            )->fetchColumn() !== false;
        } catch (Throwable) {
            $ready = false;
        }

        return $ready;
    }

    public static function gewinnermittlungColumnsReady(): bool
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
                "SHOW COLUMNS FROM dg_kdv_customers LIKE 'gewinnermittlung'"
            )->fetchColumn() !== false;
        } catch (Throwable) {
            $ready = false;
        }

        return $ready;
    }

    /**
     * Spalte contact_id (KB2) vorhanden — SHOW COLUMNS oder SELECT-Probe (SQLite-Selftest).
     */
    public static function contactIdColumnReady(): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            $col = Database::pdo()->query(
                "SHOW COLUMNS FROM dg_kdv_customers LIKE 'contact_id'"
            )->fetchColumn();
            $ready = $col !== false;
        } catch (Throwable) {
            try {
                Database::pdo()->query('SELECT contact_id FROM dg_kdv_customers LIMIT 0');
                $ready = true;
            } catch (Throwable) {
                $ready = false;
            }
        }

        return $ready;
    }

    private static function crmContactExists(int $contactId): bool
    {
        if ($contactId < 1 || !Database::isConfigured()) {
            return false;
        }
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT 1 FROM dg_contacts WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $contactId]);

            return (bool) $stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Firma anhand der CRM-Domain (ohne Schema/Port/www).
     *
     * @return array<string, mixed>|null
     */
    public static function findByDomain(string $domain): ?array
    {
        $domain = strtolower(trim($domain));
        $domain = preg_replace('/:\d+$/', '', $domain) ?? $domain;
        if (str_starts_with($domain, 'www.')) {
            $domain = substr($domain, 4);
        }
        if ($domain === '' || !Database::isConfigured()) {
            return null;
        }
        MigrationRunner::runPending();

        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_kdv_customers
             WHERE LOWER(TRIM(domain)) = :d
                OR LOWER(TRIM(domain)) = :dwww
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute([
            'd' => $domain,
            'dwww' => 'www.' . $domain,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Firmen derselben Organisation.
     *
     * @return list<array<string, mixed>>
     */
    public static function listByOrgId(int $orgId): array
    {
        if ($orgId < 1 || !self::multiFirmaColumnsReady()) {
            return [];
        }
        MigrationRunner::runPending();
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_kdv_customers WHERE org_id = :oid ORDER BY company_name ASC'
        );
        $stmt->execute(['oid' => $orgId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @param array<string, mixed> $data */
    private static function maybeSetShopPassword(int $id, array $data): void
    {
        $pw = (string) ($data['shop_password'] ?? '');
        if ($pw === '') {
            return;
        }
        PasswordPolicy::assertValid($pw, (string) ($data['shop_password_confirm'] ?? $pw));
        self::setShopPassword($id, $pw);
    }

    public static function setShopPassword(int $id, string $plainPassword): void
    {
        if ($id < 1 || !Database::isConfigured()) return;
        MigrationRunner::runPending();
        $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
        Database::pdo()->prepare(
            'UPDATE dg_kdv_customers SET shop_password_hash = :h WHERE id = :id'
        )->execute(['h' => $hash, 'id' => $id]);
    }

    public static function setLicense(int $id, string $licenseKey, ?int $remoteId = null): void
    {
        if ($id < 1 || !Database::isConfigured()) return;
        MigrationRunner::runPending();
        Database::pdo()->prepare(
            'UPDATE dg_kdv_customers SET license_key = :k, license_remote_id = :r WHERE id = :id'
        )->execute([
            'k' => $licenseKey,
            'r' => $remoteId !== null && $remoteId > 0 ? $remoteId : null,
            'id' => $id,
        ]);
    }

    public static function setBlocked(int $id, string $reason, ?string $note = null): void
    {
        if ($id < 1 || !Database::isConfigured()) return;
        MigrationRunner::runPending();
        Database::pdo()->prepare(
            'UPDATE dg_kdv_customers
             SET status = \'gesperrt\', block_reason = :r, block_note = :n
             WHERE id = :id'
        )->execute([
            'r' => $reason,
            'n' => $note !== null && trim($note) !== '' ? trim($note) : null,
            'id' => $id,
        ]);
    }

    public static function clearBlocked(int $id): void
    {
        if ($id < 1 || !Database::isConfigured()) return;
        MigrationRunner::runPending();
        Database::pdo()->prepare(
            'UPDATE dg_kdv_customers
             SET status = \'aktiv\', block_reason = NULL, block_note = NULL
             WHERE id = :id'
        )->execute(['id' => $id]);
    }

    /** @return array{token: string, expires: string}|null */
    public static function createShopSession(int $id, int $ttlDays = 14): ?array
    {
        if ($id < 1 || !Database::isConfigured()) return null;
        MigrationRunner::runPending();
        $token = bin2hex(random_bytes(32));
        $expires = (new DateTimeImmutable('now'))->modify('+' . max(1, $ttlDays) . ' days')->format('Y-m-d H:i:s');
        Database::pdo()->prepare(
            'UPDATE dg_kdv_customers
             SET shop_session_token = :t, shop_session_expires = :e
             WHERE id = :id'
        )->execute(['t' => $token, 'e' => $expires, 'id' => $id]);
        return ['token' => $token, 'expires' => $expires];
    }

    public static function clearShopSession(int $id): void
    {
        if ($id < 1 || !Database::isConfigured()) return;
        Database::pdo()->prepare(
            'UPDATE dg_kdv_customers SET shop_session_token = NULL, shop_session_expires = NULL WHERE id = :id'
        )->execute(['id' => $id]);
    }

    /**
     * Öffentliche Sicht für Shop-Konto (ohne Secrets).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function publicAccountView(array $row): array
    {
        $status = (string) ($row['status'] ?? '');
        $blocked = $status === 'gesperrt';
        $reason = $blocked ? (string) ($row['block_reason'] ?? '') : '';
        return [
            'id' => (int) ($row['id'] ?? 0),
            'company_name' => (string) ($row['company_name'] ?? ''),
            'domain' => (string) ($row['domain'] ?? ''),
            'contact_name' => (string) ($row['contact_name'] ?? ''),
            'contact_email' => (string) ($row['contact_email'] ?? ''),
            'tariff' => (string) ($row['tariff'] ?? ''),
            'tariff_label' => self::TARIFFS[$row['tariff'] ?? ''] ?? (string) ($row['tariff'] ?? ''),
            'billing_cycle' => (string) ($row['billing_cycle'] ?? ''),
            'status' => $status,
            'status_label' => self::STATUSES[$status] ?? $status,
            'blocked' => $blocked,
            'block_reason' => $reason !== '' ? $reason : null,
            'block_reason_label' => $reason !== '' ? KdvBlockReasons::label($reason) : null,
            'block_message' => $blocked ? KdvBlockReasons::customerMessage($reason, (string) ($row['block_note'] ?? '')) : null,
            'unlock_auto_rejected' => $blocked && KdvBlockReasons::autoReject($reason),
            'has_license' => trim((string) ($row['license_key'] ?? '')) !== '',
            'license_masked' => self::maskLicense((string) ($row['license_key'] ?? '')),
            'contract_start' => $row['contract_start'] ?? null,
            'contract_end' => $row['contract_end'] ?? null,
        ];
    }

    public static function maskLicense(string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            return '';
        }
        if (strlen($key) < 10) {
            return '••••';
        }
        return substr($key, 0, 7) . '••••••••' . substr($key, -4);
    }

    public static function setMailboxCredentials(int $id, string $email, string $password): void
    {
        if ($id < 1 || !Database::isConfigured()) {
            return;
        }
        MigrationRunner::runPending();
        Database::pdo()->prepare(
            'UPDATE dg_kdv_customers
             SET mailbox_email = :e, mailbox_password = :p, mailbox_created_at = NOW()
             WHERE id = :id'
        )->execute([
            'e' => trim($email),
            'p' => $password,
            'id' => $id,
        ]);
    }

    /**
     * Nur Domain setzen (DS3 Auto-Subdomain nach INSERT).
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function updateDomain(int $id, string $domain): void
    {
        if ($id < 1) {
            throw new InvalidArgumentException('Ungültige Kunden-ID.');
        }
        $domain = strtolower(trim($domain));
        $domain = preg_replace('/:\d+$/', '', $domain) ?? $domain;
        if (str_starts_with($domain, 'www.')) {
            $domain = substr($domain, 4);
        }
        if ($domain === '') {
            throw new InvalidArgumentException('Domain ist erforderlich.');
        }
        if (!Database::isConfigured()) {
            throw new RuntimeException('Datenbank nicht verbunden.');
        }
        MigrationRunner::runPending();
        Database::pdo()->prepare(
            'UPDATE dg_kdv_customers SET domain = :d WHERE id = :id'
        )->execute(['d' => $domain, 'id' => $id]);
    }

    public static function delete(int $id): void
    {
        if ($id < 1 || !Database::isConfigured()) return;
        MigrationRunner::runPending();
        Database::pdo()->prepare('DELETE FROM dg_kdv_customers WHERE id = :id')->execute(['id' => $id]);
    }

    public static function updateHeartbeat(int $id): void
    {
        if ($id < 1 || !Database::isConfigured()) return;
        Database::pdo()->prepare('UPDATE dg_kdv_customers SET last_heartbeat = NOW() WHERE id = :id')->execute(['id' => $id]);
    }

    public static function updateVersion(int $id, string $version): void
    {
        if ($id < 1 || !Database::isConfigured()) return;
        Database::pdo()->prepare('UPDATE dg_kdv_customers SET crm_version = :v WHERE id = :id')->execute(['v' => $version, 'id' => $id]);
    }
}
