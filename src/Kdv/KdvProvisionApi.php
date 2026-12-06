<?php
declare(strict_types=1);

/**
 * REST-API for automated CRM provisioning.
 *
 * Called by shop.ganz-soft.de after a purchase is completed.
 *
 * POST /api/kdv/provision
 * Authorization: Bearer <API_KEY>
 * Content-Type: application/json
 *
 * Request body:
 * {
 *   "company_name": "Firma GmbH",
 *   "domain": "firma.de",          // optional — leer → Auto-Host {id}.ganz-soft.de (DS3)
 *   "contact_name": "Max Mustermann",
 *   "contact_email": "max@firma.de",
 *   "contact_phone": "+49 123 456789",
 *   "tariff": "basic",           // basic|business|enterprise
 *   "billing_cycle": "monatlich", // monatlich|jaehrlich
 *   "monthly_price": 29.90,
 *   "website_intent": false
 * }
 *
 * Response: { "success": true, "customer_id": 1, "domain": "...", "login_url": "...", ... }
 */
final class KdvProvisionApi
{
    private const API_KEY_SETTING = 'api_key';

    /**
     * HTTP-Handler für POST /api/kdv/provision (JSON-Antwort, beendet mit exit).
     *
     * @return never
     */
    public static function handle(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            self::error(405, 'Nur POST erlaubt.');
        }

        // Authenticate
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        $token = '';
        if (preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
            $token = trim($m[1]);
        }

        $apiKey = self::getApiKey();
        if ($apiKey === '' || !hash_equals($apiKey, $token)) {
            self::error(401, 'Ungültiger API-Schlüssel.');
        }

        // Parse body
        $body = json_decode(file_get_contents('php://input') ?: '{}', true);
        if (!is_array($body)) {
            self::error(400, 'Ungültiger JSON-Body.');
        }

        try {
            $prepared = self::prepareRequest($body);
        } catch (InvalidArgumentException $e) {
            self::error(422, $e->getMessage());
        }

        $companyName = $prepared['company_name'];
        $domainInput = $prepared['domain_input'];
        $autoAssign = $prepared['auto_assign'];
        $websiteIntent = $prepared['website_intent'];
        $contactName = $prepared['contact_name'];
        $contactEmail = $prepared['contact_email'];
        $contactPhone = $prepared['contact_phone'];
        $tariff = $prepared['tariff'];
        $billingCycle = $prepared['billing_cycle'];
        $monthlyPrice = $prepared['monthly_price'];
        $orgId = $prepared['org_id'];
        $additionalFirm = $prepared['additional_firm'];
        $firmSlotStatus = $prepared['firm_slot_status'];
        $firmRelation = $prepared['firm_relation'];
        $businessProfile = $prepared['business_profile'];
        $businessKind = $prepared['business_kind'];

        // MF2: Org aus bestehendem Kontakt ableiten, Preisregeln anwenden
        if ($orgId < 1 && KdvCustomerRepository::multiFirmaColumnsReady()) {
            $existing = KdvCustomerRepository::findByContactEmail($contactEmail);
            if ($existing !== null) {
                $orgId = (int) ($existing['org_id'] ?? 0);
            }
        }
        if ($additionalFirm && $orgId < 1) {
            // Noch keine Org — Preis trotzdem −20 % (Shop-Angabe); Org manuell in KDV nachziehen
            $firmRelation = $firmRelation === 'standalone' ? 'schwester' : $firmRelation;
        }
        $priceQuote = MultiFirmaPricingService::quote([
            'tariff' => isset(KdvCustomerRepository::TARIFFS[$tariff]) ? $tariff : 'basic',
            'org_id' => $orgId,
            'customer_id' => 0,
            'firm_slot_status' => $firmSlotStatus,
            'firm_relation' => $firmRelation,
        ]);
        if ($additionalFirm && $priceQuote['code'] === 'primary') {
            $list = MultiFirmaPricingService::listPriceForTariff(
                isset(KdvCustomerRepository::TARIFFS[$tariff]) ? $tariff : 'basic'
            );
            $monthlyPrice = round($list * (1.0 - MultiFirmaPricingService::ADDITIONAL_FIRM_DISCOUNT), 2);
        } elseif ($monthlyPrice <= 0 || !empty($body['apply_mf_price'])) {
            $monthlyPrice = $priceQuote['monthly_net'];
        }

        $provisionNotes = self::encodeProvisionNotes(
            $businessProfile,
            $businessKind,
            $websiteIntent,
            $autoAssign
        );

        $insertDomain = $autoAssign ? self::pendingDomainPlaceholder() : $domainInput;
        $customerId = 0;
        $domain = $domainInput;
        $loginUrl = null;
        $autoSubdomain = false;

        // 1. Create customer in KDV (D3a: INSERT → ggf. domain UPDATE)
        try {
            $customerId = KdvCustomerRepository::save([
                'company_name'  => $companyName,
                'domain'        => $insertDomain,
                'contact_name'  => $contactName,
                'contact_email' => $contactEmail,
                'contact_phone' => $contactPhone,
                'tariff'        => $tariff,
                'billing_cycle' => $billingCycle,
                'monthly_price' => $monthlyPrice,
                'status'        => 'neu',
                'contract_start'=> date('Y-m-d'),
                'notes'         => $provisionNotes,
                'org_id'        => $orgId > 0 ? $orgId : 0,
                'firm_relation' => $firmRelation,
                'firm_slot_status' => $firmSlotStatus,
            ]);

            if ($autoAssign) {
                $assigned = self::applyAutoDomainAfterInsert($customerId);
                $domain = $assigned['domain'];
                $loginUrl = $assigned['login_url'];
                $autoSubdomain = true;
            } else {
                $loginUrl = self::loginUrlForDomain($domain);
            }
        } catch (Throwable $e) {
            if ($customerId > 0) {
                try {
                    KdvCustomerRepository::delete($customerId);
                } catch (Throwable) {
                    // ignore cleanup failure
                }
            }
            $code = str_contains($e->getMessage(), 'vergeben') || str_contains($e->getMessage(), 'reserviert')
                ? 409
                : 500;
            self::error($code, 'Kunde konnte nicht angelegt werden: ' . $e->getMessage());
        }

        // Auto-Subdomain: kein KAS/DNS in DS3 (Bereitstellung → DS6)
        if ($autoSubdomain) {
            echo json_encode([
                'success'         => true,
                'customer_id'     => $customerId,
                'domain'          => $domain,
                'login_url'       => $loginUrl,
                'auto_subdomain'  => true,
                'website_intent'  => false,
                'install_url'     => null,
                'message'         => 'CRM-Adresse wurde zugewiesen. Die technische Bereitstellung folgt.',
                'steps'           => [],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // 2. Read KAS credentials from settings
        $kasLogin = KdvConfig::get('kas_login', '');
        $kasPass  = KdvConfig::get('kas_pass', '');

        if ($kasLogin === '' || $kasPass === '') {
            echo json_encode([
                'success'         => true,
                'customer_id'     => $customerId,
                'domain'          => $domain,
                'login_url'       => $loginUrl,
                'auto_subdomain'  => false,
                'website_intent'  => $websiteIntent,
                'install_url'     => null,
                'message'         => 'Kunde angelegt, aber KAS-Zugangsdaten fehlen. Bereitstellung muss manuell über KDV erfolgen.',
                'steps'           => [],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // 3. Provision
        $result = KdvDeployService::provision([
            'customer_id'   => $customerId,
            'kas_login'     => (string) $kasLogin,
            'kas_pass'      => (string) $kasPass,
            'domain'        => $domain,
            'company_name'  => $companyName,
            'contact_email' => $contactEmail,
            'contact_name'  => $contactName,
            'contact_phone' => $contactPhone,
            'business_profile' => $businessProfile,
            'business_kind' => $businessKind,
        ]);

        echo json_encode([
            'success'           => $result['success'],
            'customer_id'       => $customerId,
            'domain'            => $domain,
            'login_url'         => $loginUrl,
            'auto_subdomain'    => false,
            'website_intent'    => $websiteIntent,
            'install_url'       => $result['install_url'] ?? null,
            'mailbox_email'     => $result['mailbox_email'] ?? null,
            'mailbox_password'  => $result['mailbox_password'] ?? null,
            'steps'             => $result['steps'],
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    /**
     * Request-Normalisierung (offline testbar, DS3).
     *
     * @param array<string, mixed> $body
     * @return array{
     *   company_name: string,
     *   domain_input: string,
     *   auto_assign: bool,
     *   website_intent: bool,
     *   contact_name: string,
     *   contact_email: string,
     *   contact_phone: string,
     *   tariff: string,
     *   billing_cycle: string,
     *   monthly_price: float,
     *   org_id: int,
     *   additional_firm: bool,
     *   firm_slot_status: string,
     *   firm_relation: string,
     *   business_profile: string,
     *   business_kind: list<string>
     * }
     */
    public static function prepareRequest(array $body): array
    {
        $companyName = trim((string) ($body['company_name'] ?? ''));
        $domainInput = strtolower(trim((string) ($body['domain'] ?? '')));
        $contactName = trim((string) ($body['contact_name'] ?? ''));
        $contactEmail = trim((string) ($body['contact_email'] ?? ''));
        $contactPhone = trim((string) ($body['contact_phone'] ?? ''));
        $tariff = (string) ($body['tariff'] ?? 'basic');
        $billingCycle = (string) ($body['billing_cycle'] ?? 'monatlich');
        $monthlyPrice = (float) ($body['monthly_price'] ?? 0);
        $orgId = (int) ($body['org_id'] ?? 0);
        $additionalFirm = !empty($body['additional_firm']);
        $firmSlotStatus = (string) ($body['firm_slot_status'] ?? 'active');
        $firmRelation = (string) ($body['firm_relation'] ?? 'standalone');
        $businessProfile = trim((string) ($body['business_profile'] ?? ''));
        $businessKind = $body['business_kind'] ?? [];
        if (!is_array($businessKind)) {
            $businessKind = [];
        }
        $businessKind = array_values(array_filter(array_map('strval', $businessKind)));
        if ($businessProfile !== '' && $businessKind === [] && class_exists('WebsiteHomepageTemplates')) {
            $businessKind = WebsiteHomepageTemplates::businessKindsFromProfile($businessProfile);
        }

        if ($companyName === '') {
            throw new InvalidArgumentException('company_name ist erforderlich.');
        }
        if ($contactEmail === '' || !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Gültige contact_email ist erforderlich.');
        }

        $autoAssign = self::shouldAutoAssignDomain($domainInput);
        $websiteIntent = self::resolveWebsiteIntent($domainInput, $body['website_intent'] ?? null);

        return [
            'company_name' => $companyName,
            'domain_input' => $domainInput,
            'auto_assign' => $autoAssign,
            'website_intent' => $websiteIntent,
            'contact_name' => $contactName,
            'contact_email' => $contactEmail,
            'contact_phone' => $contactPhone,
            'tariff' => $tariff,
            'billing_cycle' => $billingCycle,
            'monthly_price' => $monthlyPrice,
            'org_id' => $orgId,
            'additional_firm' => $additionalFirm,
            'firm_slot_status' => $firmSlotStatus,
            'firm_relation' => $firmRelation,
            'business_profile' => $businessProfile,
            'business_kind' => $businessKind,
        ];
    }

    public static function shouldAutoAssignDomain(string $domain): bool
    {
        return trim($domain) === '';
    }

    /**
     * Leere Domain → immer false (D5/DS3); sonst Body-Flag.
     */
    public static function resolveWebsiteIntent(string $domain, mixed $bodyIntent): bool
    {
        if (self::shouldAutoAssignDomain($domain)) {
            return false;
        }

        return !empty($bodyIntent);
    }

    /** Temporärer UNIQUE-Platzhalter bis ID bekannt (D3a). */
    public static function pendingDomainPlaceholder(): string
    {
        return 'pending-' . bin2hex(random_bytes(8)) . '.invalid';
    }

    /**
     * Offline: erwartete Auto-Domain-Payload nach bekannter KDV-ID.
     *
     * @return array{domain: string, login_url: string, auto_subdomain: true, website_intent: false}
     */
    public static function autoDomainPayload(int $customerId): array
    {
        return [
            'domain' => KdvKundeSubdomain::hostnameForId($customerId),
            'login_url' => KdvKundeSubdomain::loginUrlForId($customerId),
            'auto_subdomain' => true,
            'website_intent' => false,
        ];
    }

    public static function loginUrlForDomain(string $domain): ?string
    {
        $host = KdvKundeSubdomain::normalizeHostname($domain);
        if ($host === '') {
            return null;
        }

        return 'https://' . $host . '/login';
    }

    /**
     * D3a: reserved/unique prüfen → domain UPDATE.
     *
     * @return array{domain: string, login_url: string}
     */
    public static function applyAutoDomainAfterInsert(int $customerId): array
    {
        $eval = KdvKundeSubdomain::evaluateAssignment($customerId, []);
        if (empty($eval['ok'])) {
            throw new InvalidArgumentException((string) ($eval['error'] ?? 'Hostname nicht zuweisbar.'));
        }
        $hostname = (string) $eval['hostname'];
        $other = KdvCustomerRepository::findByDomain($hostname);
        if ($other !== null && (int) ($other['id'] ?? 0) !== $customerId) {
            throw new InvalidArgumentException('Hostname bereits vergeben.');
        }
        KdvCustomerRepository::updateDomain($customerId, $hostname);

        return [
            'domain' => $hostname,
            'login_url' => (string) $eval['login_url'],
        ];
    }

    /**
     * @param list<string> $businessKind
     */
    public static function encodeProvisionNotes(
        string $businessProfile,
        array $businessKind,
        bool $websiteIntent,
        bool $autoSubdomain
    ): ?string {
        if ($businessProfile === '' && $businessKind === [] && !$autoSubdomain && !$websiteIntent) {
            return null;
        }

        return json_encode([
            'business_profile' => $businessProfile,
            'business_kind' => $businessKind,
            'website_intent' => $websiteIntent,
            'auto_subdomain' => $autoSubdomain,
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Generate a new API key and store it.
     *
     * @return string 64-stelliger Hex-Schlüssel.
     */
    public static function generateApiKey(): string
    {
        $key = bin2hex(random_bytes(32));
        KdvConfig::set(self::API_KEY_SETTING, $key);
        return $key;
    }

    /** Gespeicherter Bearer-Token für Shop-Integration. */
    public static function getApiKey(): string
    {
        return KdvConfig::get(self::API_KEY_SETTING, '');
    }

    /** Ob ein API-Schlüssel konfiguriert ist. */
    public static function hasApiKey(): bool
    {
        return self::getApiKey() !== '';
    }

    /** @return never */
    private static function error(int $code, string $message): void
    {
        http_response_code($code);
        echo json_encode(['success' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
