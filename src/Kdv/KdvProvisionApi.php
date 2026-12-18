<?php
declare(strict_types=1);

/**
 * REST-API for automated CRM provisioning.
 *
 * Called by shop.ganz-soft.de after a purchase is completed.
 *
 * POST /api/kdv/provision
 * POST /api/kdv/dns-check   — Weg B: DNS prüfen + LE wenn A→GEX (NP7)
 * Authorization: Bearer <API_KEY>
 * Content-Type: application/json
 *
 * Request body (provision):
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
 * Response: { "success": true, "customer_id": 1, "domain": "...", "login_url": "...",
 *   "install_ready": true|false, "dns_status": "managed|pending|ready", ... }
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

        self::requireBearer();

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

        // NP5: GEX Shared-Core Live-Apply Default (TLS wenn DNS→GEX) — kein All-Inkl-Full-Tree
        $prov = KdvProvisionGateService::run($customerId, [
            'mode' => 'manual',
            'engine' => KdvProvisionGateService::ENGINE_GEX,
        ]);
        $provResult = is_array($prov['result'] ?? null) ? $prov['result'] : [];
        $installUrl = isset($provResult['install_url']) ? (string) $provResult['install_url'] : null;
        if ($installUrl === null || $installUrl === '') {
            $installUrl = 'https://' . $domain . '/install.php';
        }
        if (!empty($provResult['domain'])) {
            $domain = (string) $provResult['domain'];
        }
        if (!empty($provResult['login_url'])) {
            $loginUrl = (string) $provResult['login_url'];
        }

        $dnsFields = [
            'dns_status' => (string) ($provResult['dns_status'] ?? (
                ($autoSubdomain || !empty($provResult['auto_subdomain']))
                    ? KdvWegBDnsService::STATUS_MANAGED
                    : KdvWegBDnsService::STATUS_PENDING
            )),
            'dns_points_to_gex' => array_key_exists('dns_points_to_gex', $provResult)
                ? !empty($provResult['dns_points_to_gex'])
                : ($autoSubdomain || !empty($provResult['auto_subdomain'])),
            'install_ready' => array_key_exists('install_ready', $provResult)
                ? !empty($provResult['install_ready'])
                : ($autoSubdomain || !empty($provResult['auto_subdomain'])),
            'dns_path' => (string) ($provResult['dns_path'] ?? (
                ($autoSubdomain || !empty($provResult['auto_subdomain'])) ? 'a' : 'b'
            )),
            'dns_instructions' => is_array($provResult['dns_instructions'] ?? null)
                ? $provResult['dns_instructions']
                : null,
            'dns_wait_message' => $provResult['dns_wait_message'] ?? null,
            'dns_ready_message' => $provResult['dns_ready_message'] ?? null,
        ];

        $customerMessage = isset($provResult['customer_message'])
            ? (string) $provResult['customer_message']
            : KdvNeukundeCopy::customerMessageFromProvision([
                'domain' => $domain,
                'install_ready' => $dnsFields['install_ready'],
                'dns_status' => $dnsFields['dns_status'],
            ]);

        echo json_encode([
            'success'         => !empty($prov['ok']),
            'customer_id'     => $customerId,
            'domain'          => $domain,
            'login_url'       => $loginUrl,
            'auto_subdomain'  => $autoSubdomain || !empty($provResult['auto_subdomain']),
            'engine'          => KdvProvisionGateService::ENGINE_GEX,
            'gex_applied'     => !empty($provResult['gex_applied']),
            'website_intent'  => $autoSubdomain ? false : $websiteIntent,
            'install_url'     => $installUrl,
            'message'         => (string) ($prov['message'] ?? 'GEX-Bereitstellung ausgeführt.'),
            'customer_message'=> $customerMessage,
            'install_mail_sent' => !empty($provResult['install_mail_sent']),
            'steps'           => is_array($provResult['steps'] ?? null) ? $provResult['steps'] : [],
        ] + $dnsFields, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    /**
     * HTTP-Handler für POST /api/kdv/dns-check (Weg B Poll/Check + LE).
     *
     * Body: { "customer_id": 123 }
     *
     * @return never
     */
    public static function handleDnsCheck(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            self::error(405, 'Nur POST erlaubt.');
        }

        self::requireBearer();

        $body = json_decode(file_get_contents('php://input') ?: '{}', true);
        if (!is_array($body)) {
            self::error(400, 'Ungültiger JSON-Body.');
        }

        $customerId = (int) ($body['customer_id'] ?? 0);
        if ($customerId < 1) {
            self::error(422, 'customer_id fehlt oder ungültig.');
        }

        $opts = [];
        if (isset($body['gex_resolved_ips']) && is_array($body['gex_resolved_ips'])) {
            $opts['gex_resolved_ips'] = array_values(array_map('strval', $body['gex_resolved_ips']));
        }
        if (array_key_exists('apply_tls', $body)) {
            $opts['apply_tls'] = !empty($body['apply_tls']);
        }

        $check = KdvWegBDnsService::checkAndAdvance($customerId, $opts);
        $code = !empty($check['ok']) ? 200 : 422;
        http_response_code($code);
        echo json_encode([
            'success' => !empty($check['ok']),
            'customer_id' => $customerId,
            'domain' => (string) ($check['domain'] ?? ''),
            'login_url' => (string) ($check['login_url'] ?? ''),
            'install_url' => (string) ($check['install_url'] ?? ''),
            'dns_status' => (string) ($check['dns_status'] ?? KdvWegBDnsService::STATUS_PENDING),
            'dns_points_to_gex' => !empty($check['dns_points_to_gex']),
            'install_ready' => !empty($check['install_ready']),
            'dns_path' => (string) ($check['path'] ?? 'b'),
            'dns_instructions' => is_array($check['instructions'] ?? null) ? $check['instructions'] : null,
            'dns_wait_message' => $check['wait_message'] ?? null,
            'dns_ready_message' => $check['ready_message'] ?? null,
            'tls_attempted' => !empty($check['tls_attempted']),
            'tls_ok' => $check['tls_ok'],
            'message' => (string) ($check['message'] ?? ''),
            'steps' => is_array($check['steps'] ?? null) ? $check['steps'] : [],
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    /** @return never */
    private static function requireBearer(): void
    {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        $token = '';
        if (preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
            $token = trim($m[1]);
        }

        $apiKey = self::getApiKey();
        if ($apiKey === '' || !hash_equals($apiKey, $token)) {
            self::error(401, 'Ungültiger API-Schlüssel.');
        }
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
