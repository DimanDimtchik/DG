<?php

declare(strict_types=1);

/**
 * Stripe Checkout + Webhook (ohne Composer, per Stripe REST API).
 * Secrets: config/stripe.local.php (siehe stripe.example.php).
 */
final class ShopStripe
{
    /** @var string|null Override für Selftests (Temp-Pfad). */
    private static ?string $provisionLogPathForTests = null;

    /** @var string|null Override Fail-Queue für Selftests (Temp-Pfad). */
    private static ?string $failQueuePathForTests = null;

    /**
     * Nur Selftests: Mail-Versand ersetzen (kein echtes mail()).
     *
     * @var (callable(string, string, string, string): bool)|null
     */
    private static $mailSenderForTests = null;

    /**
     * Nur Selftests: KDV-Provision ersetzen (kein HTTP).
     *
     * @var (callable(array<string, mixed>): array{ok: bool, error?: string, response?: array<string, mixed>})|null
     */
    private static $kdvProvisionCallerForTests = null;

    /** Default Max-Versuche für Fail-Queue-Worker (überschreibbar per Config). */
    private const PROVISION_FAIL_MAX_ATTEMPTS_DEFAULT = 5;

    /** Basis-Backoff in Sekunden (exponentiell: base * 2^(attempts-1), Cap 24h). */
    private const PROVISION_FAIL_BACKOFF_BASE_SECONDS = 300;

    /** @return array<string, mixed> */
    public static function config(): array
    {
        static $cfg;
        if ($cfg !== null) {
            return $cfg;
        }
        $example = SHOP_ROOT . '/config/stripe.example.php';
        $local = SHOP_ROOT . '/config/stripe.local.php';
        $base = is_readable($example) ? (require $example) : [];
        $override = is_readable($local) ? (require $local) : [];
        $cfg = array_merge(is_array($base) ? $base : [], is_array($override) ? $override : []);

        return $cfg;
    }

    /** Nur Selftests: Provision-Log auf Temp-Pfad umbiegen bzw. zurücksetzen. */
    public static function useProvisionLogPathForTests(?string $path): void
    {
        self::$provisionLogPathForTests = $path;
    }

    /** Nur Selftests: Fail-Queue-Datei auf Temp-Pfad umbiegen bzw. zurücksetzen. */
    public static function useFailQueuePathForTests(?string $path): void
    {
        self::$failQueuePathForTests = $path;
    }

    /**
     * Nur Selftests: Mail-Sender setzen bzw. zurücksetzen.
     *
     * @param (callable(string, string, string, string): bool)|null $sender to, subject, body, headers → ok
     */
    public static function useMailSenderForTests(?callable $sender): void
    {
        self::$mailSenderForTests = $sender;
    }

    /**
     * Nur Selftests: KDV-Provision-Aufruf ersetzen bzw. zurücksetzen.
     *
     * @param (callable(array<string, mixed>): array{ok: bool, error?: string, response?: array<string, mixed>})|null $caller
     */
    public static function useKdvProvisionCallerForTests(?callable $caller): void
    {
        self::$kdvProvisionCallerForTests = $caller;
    }

    public static function isConfigured(): bool
    {
        $c = self::config();
        $secret = (string) ($c['secret_key'] ?? '');

        return $secret !== '' && !str_contains($secret, 'CHANGE_ME') && str_starts_with($secret, 'sk_');
    }

    /**
     * @param array<string, mixed> $draft  shop_checkout_draft
     * @return array{ok: bool, url?: string, error?: string, session_id?: string}
     */
    public static function createCheckoutSession(array $draft): array
    {
        if (!self::isConfigured()) {
            return ['ok' => false, 'error' => 'Stripe ist noch nicht konfiguriert (stripe.local.php).'];
        }

        $plan = $draft['plan'] ?? null;
        if (!is_array($plan) || empty($plan['id'])) {
            return ['ok' => false, 'error' => 'Kein Tarif in der Bestellung.'];
        }

        $c = self::config();
        $isYearly = ($draft['billing_cycle'] ?? '') === ShopCheckout::BILLING_YEARLY;
        $gross = $isYearly ? (float) ($draft['gross'] ?? 0) : (float) ($draft['gross'] ?? 0);
        if ($gross <= 0) {
            return ['ok' => false, 'error' => 'Ungültiger Betrag.'];
        }

        $baseUrl = rtrim((string) ($c['public_base_url'] ?? ''), '/');
        if ($baseUrl === '') {
            $baseUrl = self::detectBaseUrl();
        }

        $payload = $draft['kdv_payload'] ?? [];
        $interval = $isYearly ? 'year' : 'month';
        $unitAmount = (int) round($gross * 100); // Stripe expects cents, brutto

        $params = [
            'mode' => 'subscription',
            'success_url' => $baseUrl . '/checkout/success?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $baseUrl . '/checkout/cancel',
            'customer_email' => (string) ($payload['contact_email'] ?? ''),
            'client_reference_id' => substr(hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE) ?: ''), 0, 64),
            'line_items[0][quantity]' => 1,
            'line_items[0][price_data][currency]' => 'eur',
            'line_items[0][price_data][unit_amount]' => $unitAmount,
            'line_items[0][price_data][recurring][interval]' => $interval,
            'line_items[0][price_data][product_data][name]' => 'DG CRM ' . (string) ($plan['name'] ?? $plan['id']),
            'line_items[0][price_data][product_data][description]' => $isYearly
                ? 'Jahresabo (11 × Monatspreis, 1 Monat gratis), inkl. 19% MwSt.'
                : 'Monatsabo, inkl. 19% MwSt.',
            'metadata[plan]' => (string) $plan['id'],
            'metadata[billing_cycle]' => (string) ($draft['billing_cycle'] ?? ''),
            'metadata[company_name]' => (string) ($payload['company_name'] ?? ''),
            'metadata[domain]' => (string) ($payload['domain'] ?? ''),
            'metadata[contact_name]' => (string) ($payload['contact_name'] ?? ''),
            'metadata[contact_email]' => (string) ($payload['contact_email'] ?? ''),
            'metadata[contact_phone]' => (string) ($payload['contact_phone'] ?? ''),
            'metadata[tariff]' => (string) ($payload['tariff'] ?? ''),
            'metadata[monthly_price]' => (string) ($payload['monthly_price'] ?? ''),
            'metadata[business_profile]' => (string) ($payload['business_profile'] ?? ''),
            'metadata[website_intent]' => !empty($payload['website_intent']) ? '1' : '0',
            'subscription_data[metadata][plan]' => (string) $plan['id'],
            'subscription_data[metadata][tariff]' => (string) ($payload['tariff'] ?? ''),
            'locale' => 'de',
            'allow_promotion_codes' => 'false',
        ];

        $res = self::api('POST', 'checkout/sessions', $params);
        if (!$res['ok']) {
            return ['ok' => false, 'error' => $res['error'] ?? 'Stripe-Sitzung fehlgeschlagen.'];
        }

        $url = (string) ($res['data']['url'] ?? '');
        $id = (string) ($res['data']['id'] ?? '');
        if ($url === '') {
            return ['ok' => false, 'error' => 'Stripe lieferte keine Checkout-URL.'];
        }

        return ['ok' => true, 'url' => $url, 'session_id' => $id];
    }

    /**
     * @return array{ok: bool, data?: array<string, mixed>, error?: string}
     */
    public static function retrieveSession(string $sessionId): array
    {
        if ($sessionId === '' || !preg_match('/^cs_[A-Za-z0-9_]+$/', $sessionId)) {
            return ['ok' => false, 'error' => 'Ungültige Session-ID.'];
        }

        return self::api('GET', 'checkout/sessions/' . rawurlencode($sessionId));
    }

    /**
     * Stripe Webhook: checkout.session.completed → KDV-Provision.
     */
    public static function handleWebhook(): void
    {
        $payload = file_get_contents('php://input') ?: '';
        $sigHeader = (string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
        $c = self::config();
        $secret = (string) ($c['webhook_secret'] ?? '');

        if ($secret !== '' && !str_contains($secret, 'CHANGE_ME')) {
            if (!self::verifySignature($payload, $sigHeader, $secret)) {
                http_response_code(400);
                header('Content-Type: application/json');
                echo json_encode(['error' => 'invalid signature']);
                return;
            }
        }

        $event = json_decode($payload, true);
        if (!is_array($event)) {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'invalid json']);
            return;
        }

        $type = (string) ($event['type'] ?? '');
        if ($type === 'checkout.session.completed') {
            $session = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];
            $result = self::provisionFromSession($session);
            self::logEvent('checkout.session.completed', $session['id'] ?? '', $result);
            if (!$result['ok']) {
                http_response_code(500);
                header('Content-Type: application/json');
                echo json_encode(['error' => $result['error'] ?? 'provision failed']);
                return;
            }
        }

        http_response_code(200);
        header('Content-Type: application/json');
        echo json_encode(['received' => true]);
    }

    /**
     * Idempotenz-Schlüssel aus Stripe-Session (Session, PaymentIntent, Subscription).
     *
     * @param array<string, mixed> $session
     * @return list<string>
     */
    public static function idempotencyKeysFromSession(array $session): array
    {
        $keys = [];
        $sessionId = trim((string) ($session['id'] ?? ''));
        if ($sessionId !== '' && preg_match('/^cs_[A-Za-z0-9_]+$/', $sessionId)) {
            $keys[] = $sessionId;
        }
        $paymentIntent = trim((string) ($session['payment_intent'] ?? ''));
        if ($paymentIntent !== '' && preg_match('/^pi_[A-Za-z0-9_]+$/', $paymentIntent)) {
            $keys[] = $paymentIntent;
        }
        $subscription = trim((string) ($session['subscription'] ?? ''));
        if ($subscription !== '' && preg_match('/^sub_[A-Za-z0-9_]+$/', $subscription)) {
            $keys[] = $subscription;
        }

        return array_values(array_unique($keys));
    }

    /**
     * Install-URL aus KDV-Antwort (oder Domain-Fallback).
     *
     * @param array<string, mixed> $response
     */
    public static function extractInstallUrl(array $response): string
    {
        $install = trim((string) ($response['install_url'] ?? ''));
        if ($install !== '') {
            return $install;
        }
        $domain = trim((string) ($response['domain'] ?? ''));
        if ($domain === '') {
            return '';
        }
        $domain = preg_replace('#^https?://#i', '', $domain) ?? $domain;
        $domain = rtrim($domain, '/');
        if ($domain === '') {
            return '';
        }

        return 'https://' . $domain . '/install.php';
    }

    /**
     * KDV-Antwort für Shop-UI/Log normalisieren (Install-URL prominent).
     *
     * @param array<string, mixed> $response
     * @return array<string, mixed>
     */
    public static function normalizeProvisionResponse(array $response): array
    {
        $out = $response;
        $install = self::extractInstallUrl($out);
        if ($install !== '') {
            $out['install_url'] = $install;
        }
        $customerId = (int) ($out['customer_id'] ?? 0);
        if ($customerId > 0) {
            $out['customer_id'] = $customerId;
        }
        $login = trim((string) ($out['login_url'] ?? ''));
        if ($login !== '') {
            $out['login_url'] = $login;
        }
        $domain = trim((string) ($out['domain'] ?? ''));
        if ($domain !== '') {
            $out['domain'] = $domain;
        }

        $auto = !empty($out['auto_subdomain']);
        if (!array_key_exists('install_ready', $out)) {
            $out['install_ready'] = $auto || (!empty($out['dns_points_to_gex']));
        } else {
            $out['install_ready'] = !empty($out['install_ready']);
        }
        if (!isset($out['dns_status']) || $out['dns_status'] === '') {
            $out['dns_status'] = $auto ? 'managed' : (
                !empty($out['install_ready']) ? 'ready' : 'pending'
            );
        } else {
            $out['dns_status'] = (string) $out['dns_status'];
        }
        if (array_key_exists('dns_points_to_gex', $out)) {
            $out['dns_points_to_gex'] = !empty($out['dns_points_to_gex']);
        }
        if (isset($out['dns_instructions']) && !is_array($out['dns_instructions'])) {
            $out['dns_instructions'] = null;
        }

        return $out;
    }

    /**
     * Weg B: DNS beim Betreiber erneut prüfen (Poll) und gespeicherte Shop-Antwort aktualisieren.
     *
     * @param array<string, mixed> $session Stripe Checkout Session
     * @return array{ok: bool, error?: string, response?: array<string, mixed>}
     */
    public static function refreshDnsFromSession(array $session): array
    {
        $keys = self::idempotencyKeysFromSession($session);
        $existing = self::findProvisionedRecord($keys);
        if ($existing === null) {
            return ['ok' => false, 'error' => 'Noch keine Bereitstellung gespeichert.'];
        }
        $stored = is_array($existing['response'] ?? null) ? $existing['response'] : [];
        $customerId = (int) ($stored['customer_id'] ?? $existing['customer_id'] ?? 0);
        if ($customerId < 1) {
            return ['ok' => false, 'error' => 'Kundennummer fehlt für DNS-Prüfung.'];
        }

        $check = self::callKdvDnsCheck(['customer_id' => $customerId]);
        if (!$check['ok']) {
            return $check;
        }
        $merged = self::normalizeProvisionResponse(array_merge($stored, is_array($check['response'] ?? null) ? $check['response'] : []));
        if ($keys !== []) {
            self::markProvisioned($keys, $merged);
        }

        return ['ok' => true, 'response' => $merged];
    }

    /**
     * @param array<string, mixed> $body
     * @return array{ok: bool, error?: string, response?: array<string, mixed>}
     */
    public static function callKdvDnsCheck(array $body): array
    {
        $url = self::kdvDnsCheckUrl();
        $apiKey = (string) (self::config()['kdv_api_key'] ?? ShopApp::config('kdv_api_key') ?? '');
        if ($url === '') {
            return ['ok' => false, 'error' => 'KDV DNS-Check-URL fehlt.'];
        }
        if ($apiKey === '' || str_contains($apiKey, 'CHANGE_ME')) {
            return ['ok' => false, 'error' => 'KDV API-Key fehlt (stripe.local.php → kdv_api_key).'];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
                'Accept: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => 120,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'error' => 'KDV-API: ' . $err];
        }
        $json = json_decode((string) $raw, true);
        if ($code >= 200 && $code < 300) {
            return ['ok' => true, 'response' => is_array($json) ? $json : ['raw' => $raw]];
        }

        $msg = is_array($json) ? (string) ($json['message'] ?? $json['error'] ?? $raw) : (string) $raw;

        return ['ok' => false, 'error' => 'KDV-API HTTP ' . $code . ': ' . $msg];
    }

    public static function kdvDnsCheckUrl(): string
    {
        $explicit = trim((string) ShopApp::config('kdv_dns_check_url', ''));
        if ($explicit !== '') {
            return $explicit;
        }
        $provision = trim((string) ShopApp::config('kdv_provision_url', ''));
        if ($provision === '') {
            return '';
        }
        if (preg_match('#/api/kdv/provision/?$#i', $provision)) {
            return (string) preg_replace('#/provision/?$#i', '/dns-check', $provision);
        }
        if (str_ends_with($provision, '/provision')) {
            return substr($provision, 0, -strlen('/provision')) . '/dns-check';
        }

        return '';
    }

    /**
     * @param array<string, mixed> $session
     * @return array{ok: bool, error?: string, response?: array<string, mixed>}
     */
    public static function provisionFromSession(array $session): array
    {
        $meta = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
        $sessionId = (string) ($session['id'] ?? '');
        $keys = self::idempotencyKeysFromSession($session);

        $existing = self::findProvisionedRecord($keys);
        if ($existing !== null) {
            $stored = is_array($existing['response'] ?? null) ? $existing['response'] : [];
            $normalized = self::normalizeProvisionResponse($stored);
            $normalized['idempotent'] = true;

            return ['ok' => true, 'response' => $normalized];
        }

        $domain = (string) ($meta['domain'] ?? '');
        $websiteIntentMeta = $meta['website_intent'] ?? null;
        $websiteIntent = $domain !== '' && (
            $websiteIntentMeta === '1'
            || $websiteIntentMeta === 1
            || $websiteIntentMeta === true
            || $websiteIntentMeta === 'true'
        );

        $paymentIntent = trim((string) ($session['payment_intent'] ?? ''));
        $body = [
            'company_name' => (string) ($meta['company_name'] ?? ''),
            'domain' => $domain,
            'contact_name' => (string) ($meta['contact_name'] ?? ''),
            'contact_email' => (string) ($meta['contact_email'] ?? ($session['customer_details']['email'] ?? $session['customer_email'] ?? '')),
            'contact_phone' => (string) ($meta['contact_phone'] ?? ''),
            'tariff' => (string) ($meta['tariff'] ?? 'basic'),
            'billing_cycle' => (string) ($meta['billing_cycle'] ?? 'monatlich'),
            'monthly_price' => (float) ($meta['monthly_price'] ?? 0),
            'stripe_session_id' => $sessionId,
            'stripe_payment_intent' => $paymentIntent,
            'stripe_customer' => (string) ($session['customer'] ?? ''),
            'stripe_subscription' => (string) ($session['subscription'] ?? ''),
            'business_profile' => (string) ($meta['business_profile'] ?? ''),
            // Leere Domain → Auto-Host; website_intent immer false (DS3)
            'website_intent' => $websiteIntent,
        ];

        if ($body['company_name'] === '' || $body['contact_email'] === '') {
            $error = 'Unvollständige Metadaten für Provision.';
            self::enqueueProvisionFail($session, $error);

            return ['ok' => false, 'error' => $error];
        }

        $provision = self::callKdvProvision($body);
        if ($provision['ok']) {
            $normalized = self::normalizeProvisionResponse(
                is_array($provision['response'] ?? null) ? $provision['response'] : []
            );
            $provision['response'] = $normalized;
            if ($keys !== []) {
                self::markProvisioned($keys, $normalized);
            }
            self::logShopKdvLink($sessionId, $normalized);
        } else {
            self::enqueueProvisionFail($session, (string) ($provision['error'] ?? 'Provision fehlgeschlagen.'));
        }

        return $provision;
    }

    /**
     * Persistiert einen bezahlten Provision-Fail in der Retry-Queue (Webhook + Success-Seite).
     * Upsert je Idempotenz-Key: kein zweiter offener Eintrag. Schon provisionierte Keys: no-op.
     *
     * Datei: shop/storage/stripe-provision-fail-queue.json
     *
     * @param array<string, mixed> $session Stripe Checkout Session (oder kompatible Meta)
     * @return array{ok: bool, queued?: bool, record?: array<string, mixed>, skipped?: string}
     */
    public static function enqueueProvisionFail(array $session, string $error): array
    {
        $keys = self::idempotencyKeysFromSession($session);
        if ($keys === []) {
            return ['ok' => false, 'queued' => false, 'skipped' => 'no_keys'];
        }

        if (self::findProvisionedRecord($keys) !== null) {
            return ['ok' => true, 'queued' => false, 'skipped' => 'already_provisioned'];
        }

        $existing = self::findFailQueueRecord($keys);
        $now = date('c');
        $safeError = self::sanitizeFailQueueError($error);
        $payload = self::failQueuePayloadFromSession($session);

        if ($existing !== null) {
            $status = (string) ($existing['status'] ?? 'pending');
            if ($status === 'done') {
                return ['ok' => true, 'queued' => false, 'skipped' => 'already_done', 'record' => $existing];
            }
            $record = $existing;
            $record['error'] = $safeError;
            $record['at'] = $now;
            $record['payload'] = $payload;
            $record['keys'] = array_values(array_unique(array_merge(
                is_array($existing['keys'] ?? null) ? $existing['keys'] : [],
                $keys
            )));
            // attempts / status bleiben (Worker SP4); Alert nur wenn noch nicht alerted
            self::writeFailQueueRecord($record);
            $record = self::alertProvisionFailOnce($record);

            return ['ok' => true, 'queued' => true, 'record' => $record];
        }

        $record = [
            'keys' => $keys,
            'status' => 'pending',
            'attempts' => 0,
            'error' => $safeError,
            'at' => $now,
            'next_attempt' => $now,
            'alerted' => false,
            'payload' => $payload,
        ];
        self::writeFailQueueRecord($record);
        $record = self::alertProvisionFailOnce($record);

        return ['ok' => true, 'queued' => true, 'record' => $record];
    }

    /**
     * Einmaliger Admin-Alert je Fail-Keys: Log + Mail (kein Cloud-ESP).
     * Idempotent über record.alerted — Stripe-Retries erzeugen keinen Alert-Sturm.
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    public static function alertProvisionFailOnce(array $record): array
    {
        if (!empty($record['alerted'])) {
            return $record;
        }

        $keys = [];
        foreach (is_array($record['keys'] ?? null) ? $record['keys'] : [] as $key) {
            if (is_string($key) && $key !== '') {
                $keys[] = $key;
            }
        }
        $payload = is_array($record['payload'] ?? null) ? $record['payload'] : [];
        $sessionId = trim((string) ($payload['stripe_session_id'] ?? ''));
        if ($sessionId === '' && $keys !== []) {
            $sessionId = $keys[0];
        }
        $error = self::sanitizeFailQueueError((string) ($record['error'] ?? ''));
        $to = self::provisionFailAlertEmail();
        $mailSent = false;
        $mailSkipped = $to === '';

        if (!$mailSkipped) {
            $mailSent = self::sendProvisionFailAlertMail($to, $sessionId, $error, $keys);
        }

        self::logEvent('provision_fail_alert', $sessionId !== '' ? $sessionId : 'unknown', [
            'keys' => $keys,
            'error' => $error,
            'mail_to' => $mailSkipped ? null : $to,
            'mail_sent' => $mailSent,
            'mail_skipped' => $mailSkipped,
            'queue' => 'stripe-provision-fail-queue',
        ]);

        $record['alerted'] = true;
        $record['alerted_at'] = date('c');
        $record['alert_mail_sent'] = $mailSent;
        if ($mailSkipped) {
            $record['alert_mail_skipped'] = true;
        }
        self::writeFailQueueRecord($record);

        return $record;
    }

    /** Konfigurierbare Admin-Adresse (stripe.local → app provision_fail_alert_email → contact_email). */
    public static function provisionFailAlertEmail(): string
    {
        $fromStripe = trim((string) (self::config()['provision_fail_alert_email'] ?? ''));
        if ($fromStripe !== '' && filter_var($fromStripe, FILTER_VALIDATE_EMAIL)) {
            return $fromStripe;
        }
        $fromApp = trim((string) ShopApp::config('provision_fail_alert_email', ''));
        if ($fromApp !== '' && filter_var($fromApp, FILTER_VALIDATE_EMAIL)) {
            return $fromApp;
        }
        $contact = trim((string) ShopApp::config('contact_email', ''));
        if ($contact !== '' && filter_var($contact, FILTER_VALIDATE_EMAIL)) {
            return $contact;
        }

        return '';
    }

    /**
     * @param list<string> $keys
     */
    private static function sendProvisionFailAlertMail(string $to, string $sessionId, string $error, array $keys): bool
    {
        $subject = 'Shop: CRM-Einrichtung nach Zahlung fehlgeschlagen';
        $primary = $sessionId !== '' ? $sessionId : ($keys[0] ?? 'unbekannt');
        $body = "Zahlung war erfolgreich, die CRM-Einrichtung ist fehlgeschlagen.\n\n"
            . 'Session: ' . $primary . "\n"
            . 'Fehler: ' . $error . "\n\n"
            . "Der Fall liegt in der Wiederholungs-Warteschlange (shop/storage).\n";

        $from = trim((string) ShopApp::config('contact_email', ''));
        if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $host = parse_url((string) (self::config()['public_base_url'] ?? ''), PHP_URL_HOST);
            $from = 'noreply@' . (is_string($host) && $host !== '' ? $host : 'ganz-soft.de');
        }
        $headers = 'MIME-Version: 1.0' . "\r\n"
            . 'Content-Type: text/plain; charset=UTF-8' . "\r\n"
            . 'From: ' . $from . "\r\n"
            . 'X-Mailer: DG-Shop';

        if (self::$mailSenderForTests !== null) {
            return (bool) (self::$mailSenderForTests)($to, $subject, $body, $headers);
        }

        return @mail($to, $subject, $body, $headers);
    }

    /**
     * @param list<string> $keys
     * @return array<string, mixed>|null
     */
    public static function findFailQueueRecord(array $keys): ?array
    {
        if ($keys === []) {
            return null;
        }
        $data = self::readFailQueue();
        foreach ($keys as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                return $data[$key];
            }
        }

        return null;
    }

    /**
     * Retry-Worker: offene Fail-Queue-Einträge erneut provisionieren.
     * Begrenzte Versuche + Backoff; Erfolg → markProvisioned + status done;
     * Exhaustion → status failed + optional Zweit-Alert.
     *
     * @return array{
     *   ok: bool,
     *   dry_run: bool,
     *   scanned: int,
     *   due: int,
     *   processed: int,
     *   done: int,
     *   failed: int,
     *   deferred: int,
     *   results: list<array<string, mixed>>
     * }
     */
    public static function retryPendingProvisionFails(int $limit = 50, bool $dryRun = false): array
    {
        $limit = max(1, min(500, $limit));
        $now = time();
        $results = [];
        $done = 0;
        $failed = 0;
        $deferred = 0;
        $processed = 0;
        $due = 0;

        $records = self::uniqueFailQueueRecords();
        $scanned = count($records);

        foreach ($records as $record) {
            if ($processed >= $limit) {
                break;
            }
            $status = (string) ($record['status'] ?? 'pending');
            if ($status !== 'pending') {
                continue;
            }
            $nextRaw = (string) ($record['next_attempt'] ?? '');
            $nextTs = $nextRaw !== '' ? strtotime($nextRaw) : false;
            if ($nextTs !== false && $nextTs > $now) {
                $deferred++;
                continue;
            }
            $due++;

            if ($dryRun) {
                $keys = is_array($record['keys'] ?? null) ? $record['keys'] : [];
                $results[] = [
                    'action' => 'would_retry',
                    'keys' => $keys,
                    'attempts' => (int) ($record['attempts'] ?? 0),
                    'error' => (string) ($record['error'] ?? ''),
                ];
                $processed++;
                continue;
            }

            $outcome = self::retryOneFailQueueRecord($record);
            $results[] = $outcome;
            $processed++;
            $action = (string) ($outcome['action'] ?? '');
            if ($action === 'done' || $action === 'already_provisioned') {
                $done++;
            } elseif ($action === 'failed') {
                $failed++;
            } elseif ($action === 'retry_scheduled') {
                $deferred++;
            }
        }

        return [
            'ok' => true,
            'dry_run' => $dryRun,
            'scanned' => $scanned,
            'due' => $due,
            'processed' => $processed,
            'done' => $done,
            'failed' => $failed,
            'deferred' => $deferred,
            'results' => $results,
        ];
    }

    /**
     * Ein Queue-Eintrag: Idempotenz prüfen, KDV erneut aufrufen, Status setzen.
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    public static function retryOneFailQueueRecord(array $record): array
    {
        $keys = [];
        foreach (is_array($record['keys'] ?? null) ? $record['keys'] : [] as $key) {
            if (is_string($key) && $key !== '') {
                $keys[] = $key;
            }
        }
        if ($keys === []) {
            return ['action' => 'skipped', 'reason' => 'no_keys'];
        }

        $existing = self::findProvisionedRecord($keys);
        if ($existing !== null) {
            $record['status'] = 'done';
            $record['at'] = date('c');
            $record['error'] = '';
            $record['done_reason'] = 'already_provisioned';
            self::writeFailQueueRecord($record);
            self::logEvent('provision_fail_retry', $keys[0], [
                'action' => 'already_provisioned',
                'keys' => $keys,
            ]);

            return ['action' => 'already_provisioned', 'keys' => $keys, 'record' => $record];
        }

        $payload = is_array($record['payload'] ?? null) ? $record['payload'] : [];
        $body = self::kdvBodyFromFailQueuePayload($payload);
        if ($body['company_name'] === '' || $body['contact_email'] === '') {
            return self::applyFailQueueAttemptFailure(
                $record,
                $keys,
                'Unvollständige Metadaten für Provision.'
            );
        }

        $provision = self::callKdvProvision($body);
        if (!empty($provision['ok'])) {
            $normalized = self::normalizeProvisionResponse(
                is_array($provision['response'] ?? null) ? $provision['response'] : []
            );
            self::markProvisioned($keys, $normalized);
            $sessionId = (string) ($payload['stripe_session_id'] ?? $keys[0]);
            self::logShopKdvLink($sessionId, $normalized);

            $record['status'] = 'done';
            $record['at'] = date('c');
            $record['error'] = '';
            $record['done_reason'] = 'retry_ok';
            $record['attempts'] = (int) ($record['attempts'] ?? 0) + 1;
            self::writeFailQueueRecord($record);
            self::logEvent('provision_fail_retry', $sessionId !== '' ? $sessionId : $keys[0], [
                'action' => 'done',
                'keys' => $keys,
                'attempts' => (int) $record['attempts'],
                'customer_id' => (int) ($normalized['customer_id'] ?? 0),
            ]);

            return ['action' => 'done', 'keys' => $keys, 'record' => $record, 'response' => $normalized];
        }

        return self::applyFailQueueAttemptFailure(
            $record,
            $keys,
            (string) ($provision['error'] ?? 'Provision fehlgeschlagen.')
        );
    }

    /**
     * @param array<string, mixed> $record
     * @param list<string> $keys
     * @return array<string, mixed>
     */
    private static function applyFailQueueAttemptFailure(array $record, array $keys, string $error): array
    {
        $attempts = (int) ($record['attempts'] ?? 0) + 1;
        $max = self::provisionFailMaxAttempts();
        $safeError = self::sanitizeFailQueueError($error);
        $now = date('c');

        $record['attempts'] = $attempts;
        $record['error'] = $safeError;
        $record['at'] = $now;

        $primary = $keys[0] ?? 'unknown';
        if ($attempts >= $max) {
            $record['status'] = 'failed';
            $record['next_attempt'] = $now;
            self::writeFailQueueRecord($record);
            $record = self::alertProvisionFailExhaustedOnce($record);
            self::logEvent('provision_fail_retry', $primary, [
                'action' => 'failed',
                'keys' => $keys,
                'attempts' => $attempts,
                'max_attempts' => $max,
                'error' => $safeError,
            ]);

            return ['action' => 'failed', 'keys' => $keys, 'record' => $record];
        }

        $backoff = self::provisionFailBackoffSeconds($attempts);
        $record['status'] = 'pending';
        $record['next_attempt'] = date('c', time() + $backoff);
        self::writeFailQueueRecord($record);
        self::logEvent('provision_fail_retry', $primary, [
            'action' => 'retry_scheduled',
            'keys' => $keys,
            'attempts' => $attempts,
            'max_attempts' => $max,
            'next_attempt' => $record['next_attempt'],
            'error' => $safeError,
        ]);

        return ['action' => 'retry_scheduled', 'keys' => $keys, 'record' => $record];
    }

    /**
     * Optionaler Zweit-Alert nach Max-Versuchen (einmal je Keys).
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    public static function alertProvisionFailExhaustedOnce(array $record): array
    {
        if (!empty($record['exhausted_alerted'])) {
            return $record;
        }

        $keys = [];
        foreach (is_array($record['keys'] ?? null) ? $record['keys'] : [] as $key) {
            if (is_string($key) && $key !== '') {
                $keys[] = $key;
            }
        }
        $payload = is_array($record['payload'] ?? null) ? $record['payload'] : [];
        $sessionId = trim((string) ($payload['stripe_session_id'] ?? ''));
        if ($sessionId === '' && $keys !== []) {
            $sessionId = $keys[0];
        }
        $error = self::sanitizeFailQueueError((string) ($record['error'] ?? ''));
        $attempts = (int) ($record['attempts'] ?? 0);
        $to = self::provisionFailAlertEmail();
        $mailSent = false;
        $mailSkipped = $to === '';

        if (!$mailSkipped) {
            $mailSent = self::sendProvisionFailExhaustedMail($to, $sessionId, $error, $keys, $attempts);
        }

        self::logEvent('provision_fail_exhausted', $sessionId !== '' ? $sessionId : 'unknown', [
            'keys' => $keys,
            'error' => $error,
            'attempts' => $attempts,
            'mail_to' => $mailSkipped ? null : $to,
            'mail_sent' => $mailSent,
            'mail_skipped' => $mailSkipped,
            'queue' => 'stripe-provision-fail-queue',
        ]);

        $record['exhausted_alerted'] = true;
        $record['exhausted_alerted_at'] = date('c');
        $record['exhausted_alert_mail_sent'] = $mailSent;
        if ($mailSkipped) {
            $record['exhausted_alert_mail_skipped'] = true;
        }
        self::writeFailQueueRecord($record);

        return $record;
    }

    public static function provisionFailMaxAttempts(): int
    {
        $fromStripe = (int) (self::config()['provision_fail_max_attempts'] ?? 0);
        if ($fromStripe > 0) {
            return min(50, $fromStripe);
        }
        $fromApp = (int) ShopApp::config('provision_fail_max_attempts', 0);
        if ($fromApp > 0) {
            return min(50, $fromApp);
        }

        return self::PROVISION_FAIL_MAX_ATTEMPTS_DEFAULT;
    }

    /** Backoff nach dem n-ten fehlgeschlagenen Worker-Versuch (Sekunden). */
    public static function provisionFailBackoffSeconds(int $attemptsAfterFail): int
    {
        $n = max(1, $attemptsAfterFail);
        $base = self::PROVISION_FAIL_BACKOFF_BASE_SECONDS;
        $seconds = $base * (2 ** ($n - 1));

        return min(86400, $seconds);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function uniqueFailQueueRecords(): array
    {
        $data = self::readFailQueue();
        $seen = [];
        $out = [];
        foreach ($data as $record) {
            if (!is_array($record)) {
                continue;
            }
            $keys = [];
            foreach (is_array($record['keys'] ?? null) ? $record['keys'] : [] as $key) {
                if (is_string($key) && $key !== '') {
                    $keys[] = $key;
                }
            }
            if ($keys === []) {
                continue;
            }
            $sorted = $keys;
            sort($sorted);
            $sig = implode("\n", $sorted);
            if (isset($seen[$sig])) {
                continue;
            }
            $seen[$sig] = true;
            $out[] = $record;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private static function kdvBodyFromFailQueuePayload(array $payload): array
    {
        $domain = (string) ($payload['domain'] ?? '');
        $websiteIntent = !empty($payload['website_intent']) && $domain !== '';

        return [
            'company_name' => (string) ($payload['company_name'] ?? ''),
            'domain' => $domain,
            'contact_name' => (string) ($payload['contact_name'] ?? ''),
            'contact_email' => (string) ($payload['contact_email'] ?? ''),
            'contact_phone' => (string) ($payload['contact_phone'] ?? ''),
            'tariff' => (string) ($payload['tariff'] ?? 'basic'),
            'billing_cycle' => (string) ($payload['billing_cycle'] ?? 'monatlich'),
            'monthly_price' => (float) ($payload['monthly_price'] ?? 0),
            'stripe_session_id' => (string) ($payload['stripe_session_id'] ?? ''),
            'stripe_payment_intent' => (string) ($payload['stripe_payment_intent'] ?? ''),
            'stripe_customer' => (string) ($payload['stripe_customer'] ?? ''),
            'stripe_subscription' => (string) ($payload['stripe_subscription'] ?? ''),
            'business_profile' => (string) ($payload['business_profile'] ?? ''),
            'website_intent' => $websiteIntent,
        ];
    }

    /**
     * @param list<string> $keys
     */
    private static function sendProvisionFailExhaustedMail(
        string $to,
        string $sessionId,
        string $error,
        array $keys,
        int $attempts
    ): bool {
        $subject = 'Shop: CRM-Einrichtung nach Zahlung dauerhaft fehlgeschlagen';
        $primary = $sessionId !== '' ? $sessionId : ($keys[0] ?? 'unbekannt');
        $body = "Zahlung war erfolgreich, die CRM-Einrichtung ist nach mehreren Versuchen weiterhin fehlgeschlagen.\n\n"
            . 'Session: ' . $primary . "\n"
            . 'Versuche: ' . $attempts . "\n"
            . 'Fehler: ' . $error . "\n\n"
            . "Der Fall bleibt in der Warteschlange mit Status „fehlgeschlagen“ (shop/storage).\n";

        $from = trim((string) ShopApp::config('contact_email', ''));
        if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $host = parse_url((string) (self::config()['public_base_url'] ?? ''), PHP_URL_HOST);
            $from = 'noreply@' . (is_string($host) && $host !== '' ? $host : 'ganz-soft.de');
        }
        $headers = 'MIME-Version: 1.0' . "\r\n"
            . 'Content-Type: text/plain; charset=UTF-8' . "\r\n"
            . 'From: ' . $from . "\r\n"
            . 'X-Mailer: DG-Shop';

        if (self::$mailSenderForTests !== null) {
            return (bool) (self::$mailSenderForTests)($to, $subject, $body, $headers);
        }

        return @mail($to, $subject, $body, $headers);
    }

    /**
     * @param array<string, mixed> $body
     * @return array{ok: bool, error?: string, response?: array<string, mixed>}
     */
    private static function callKdvProvision(array $body): array
    {
        if (self::$kdvProvisionCallerForTests !== null) {
            /** @var array{ok: bool, error?: string, response?: array<string, mixed>} $testResult */
            $testResult = (self::$kdvProvisionCallerForTests)($body);

            return $testResult;
        }

        $url = (string) ShopApp::config('kdv_provision_url');
        $apiKey = (string) (self::config()['kdv_api_key'] ?? ShopApp::config('kdv_api_key') ?? '');
        if ($url === '') {
            return ['ok' => false, 'error' => 'kdv_provision_url fehlt.'];
        }
        if ($apiKey === '' || str_contains($apiKey, 'CHANGE_ME')) {
            return ['ok' => false, 'error' => 'KDV API-Key fehlt (stripe.local.php → kdv_api_key).'];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
                'Accept: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => 120,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'error' => 'KDV-API: ' . $err];
        }
        $json = json_decode((string) $raw, true);
        if ($code >= 200 && $code < 300) {
            return ['ok' => true, 'response' => is_array($json) ? $json : ['raw' => $raw]];
        }

        $msg = is_array($json) ? (string) ($json['message'] ?? $json['error'] ?? $raw) : (string) $raw;

        return ['ok' => false, 'error' => 'KDV-API HTTP ' . $code . ': ' . $msg];
    }

    /**
     * @param list<string> $keys
     * @return array{at?: string, response?: array<string, mixed>}|null
     */
    private static function findProvisionedRecord(array $keys): ?array
    {
        if ($keys === []) {
            return null;
        }
        $data = self::readProvisionLog();
        foreach ($keys as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                return $data[$key];
            }
        }

        return null;
    }

    /**
     * Speichert die KDV-Antwort unter Session-, PaymentIntent- und Subscription-Schlüssel.
     *
     * @param list<string> $keys
     * @param array<string, mixed> $response
     */
    private static function markProvisioned(array $keys, array $response): void
    {
        if ($keys === []) {
            return;
        }
        $path = self::provisionLogPath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $data = self::readProvisionLog();
        $record = [
            'at' => date('c'),
            'keys' => $keys,
            'customer_id' => (int) ($response['customer_id'] ?? 0),
            'install_url' => (string) ($response['install_url'] ?? ''),
            'domain' => (string) ($response['domain'] ?? ''),
            'response' => $response,
        ];
        foreach ($keys as $key) {
            $data[$key] = $record;
        }
        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /** @return array<string, mixed> */
    private static function readProvisionLog(): array
    {
        $path = self::provisionLogPath();
        if (!is_readable($path)) {
            return [];
        }
        $existing = json_decode((string) file_get_contents($path), true);

        return is_array($existing) ? $existing : [];
    }

    private static function provisionLogPath(): string
    {
        if (self::$provisionLogPathForTests !== null) {
            return self::$provisionLogPathForTests;
        }

        return SHOP_ROOT . '/storage/stripe-provisions.json';
    }

    /**
     * @param array<string, mixed> $record
     */
    private static function writeFailQueueRecord(array $record): void
    {
        $keys = is_array($record['keys'] ?? null) ? $record['keys'] : [];
        if ($keys === []) {
            return;
        }
        $path = self::failQueuePath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $data = self::readFailQueue();
        foreach ($keys as $key) {
            if (is_string($key) && $key !== '') {
                $data[$key] = $record;
            }
        }
        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /** @return array<string, mixed> */
    private static function readFailQueue(): array
    {
        $path = self::failQueuePath();
        if (!is_readable($path)) {
            return [];
        }
        $existing = json_decode((string) file_get_contents($path), true);

        return is_array($existing) ? $existing : [];
    }

    private static function failQueuePath(): string
    {
        if (self::$failQueuePathForTests !== null) {
            return self::$failQueuePathForTests;
        }

        return SHOP_ROOT . '/storage/stripe-provision-fail-queue.json';
    }

    /**
     * Payload-Meta für erneuten Provision-Versuch — ohne Secrets/API-Keys.
     *
     * @param array<string, mixed> $session
     * @return array<string, mixed>
     */
    private static function failQueuePayloadFromSession(array $session): array
    {
        $meta = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
        $domain = (string) ($meta['domain'] ?? '');
        $websiteIntentMeta = $meta['website_intent'] ?? null;
        $websiteIntent = $domain !== '' && (
            $websiteIntentMeta === '1'
            || $websiteIntentMeta === 1
            || $websiteIntentMeta === true
            || $websiteIntentMeta === 'true'
        );

        return [
            'stripe_session_id' => (string) ($session['id'] ?? ''),
            'stripe_payment_intent' => trim((string) ($session['payment_intent'] ?? '')),
            'stripe_subscription' => trim((string) ($session['subscription'] ?? '')),
            'stripe_customer' => (string) ($session['customer'] ?? ''),
            'company_name' => (string) ($meta['company_name'] ?? ''),
            'domain' => $domain,
            'contact_name' => (string) ($meta['contact_name'] ?? ''),
            'contact_email' => (string) ($meta['contact_email'] ?? ($session['customer_details']['email'] ?? $session['customer_email'] ?? '')),
            'contact_phone' => (string) ($meta['contact_phone'] ?? ''),
            'tariff' => (string) ($meta['tariff'] ?? 'basic'),
            'billing_cycle' => (string) ($meta['billing_cycle'] ?? 'monatlich'),
            'monthly_price' => (float) ($meta['monthly_price'] ?? 0),
            'business_profile' => (string) ($meta['business_profile'] ?? ''),
            'website_intent' => $websiteIntent,
        ];
    }

    private static function sanitizeFailQueueError(string $error): string
    {
        $clean = preg_replace('/Bearer\s+\S+/i', 'Bearer [redacted]', $error) ?? $error;
        $clean = preg_replace('/\b(sk_|whsec_|rk_)[A-Za-z0-9_]+/', '[redacted]', $clean) ?? $clean;
        $clean = trim($clean);
        if (strlen($clean) > 400) {
            $clean = substr($clean, 0, 397) . '...';
        }

        return $clean !== '' ? $clean : 'Provision fehlgeschlagen.';
    }

    /**
     * Shop-Bestellung ↔ KDV customer_id (eine Zeile im Webhook-Log).
     *
     * @param array<string, mixed> $response
     */
    private static function logShopKdvLink(string $sessionId, array $response): void
    {
        self::logEvent('shop_kdv_link', $sessionId, [
            'customer_id' => (int) ($response['customer_id'] ?? 0),
            'domain' => (string) ($response['domain'] ?? ''),
            'install_url' => (string) ($response['install_url'] ?? ''),
            'login_url' => (string) ($response['login_url'] ?? ''),
        ]);
    }

    /** @param array<string, mixed>|string $detail */
    private static function logEvent(string $type, string $id, array $detail): void
    {
        $dir = SHOP_ROOT . '/storage';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $line = json_encode([
            'at' => date('c'),
            'type' => $type,
            'id' => $id,
            'detail' => $detail,
        ], JSON_UNESCAPED_UNICODE) . "\n";
        @file_put_contents($dir . '/stripe-webhook.log', $line, FILE_APPEND);
    }

    private static function verifySignature(string $payload, string $header, string $secret): bool
    {
        if ($header === '') {
            return false;
        }
        $parts = [];
        foreach (explode(',', $header) as $item) {
            [$k, $v] = array_pad(explode('=', trim($item), 2), 2, '');
            $parts[$k] = $v;
        }
        $timestamp = (string) ($parts['t'] ?? '');
        $signature = (string) ($parts['v1'] ?? '');
        if ($timestamp === '' || $signature === '') {
            return false;
        }
        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }
        $signed = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

        return hash_equals($signed, $signature);
    }

    /**
     * @param array<string, scalar> $params
     * @return array{ok: bool, data?: array<string, mixed>, error?: string}
     */
    private static function api(string $method, string $path, array $params = []): array
    {
        $secret = (string) (self::config()['secret_key'] ?? '');
        $url = 'https://api.stripe.com/v1/' . ltrim($path, '/');
        $ch = curl_init($url);
        $headers = [
            'Authorization: Bearer ' . $secret,
            'Stripe-Version: 2024-11-20.acacia',
        ];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => $headers,
        ];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($params);
        } elseif ($method === 'GET' && $params !== []) {
            $url .= '?' . http_build_query($params);
            curl_setopt($ch, CURLOPT_URL, $url);
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'error' => $err];
        }
        $json = json_decode((string) $raw, true);
        if ($code >= 200 && $code < 300 && is_array($json)) {
            return ['ok' => true, 'data' => $json];
        }
        $msg = is_array($json) ? (string) (($json['error']['message'] ?? null) ?: $raw) : (string) $raw;

        return ['ok' => false, 'error' => 'Stripe HTTP ' . $code . ': ' . $msg];
    }

    private static function detectBaseUrl(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'shop.ganz-soft.de');

        return ($https ? 'https://' : 'http://') . $host;
    }
}
