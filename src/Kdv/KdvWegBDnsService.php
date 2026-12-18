<?php
declare(strict_types=1);

/**
 * Weg B (eigene Domain): DNS-Anleitung, Wartezustand, Poll/Check, LE wenn A→GEX.
 *
 * Kein SSH. Endnutzer-Texte ohne Plan-Codes.
 *
 * @see docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md NP7
 */
final class KdvWegBDnsService
{
    public const STATUS_MANAGED = 'managed';
    public const STATUS_PENDING = 'pending';
    public const STATUS_READY = 'ready';

    /**
     * DNS-/Install-Status für eine Domain (Weg A = managed, Weg B = pending|ready).
     *
     * @param list<string>|null $resolvedIps Injektion für Offline-Tests
     * @return array{
     *   path: 'a'|'b',
     *   dns_status: 'managed'|'pending'|'ready',
     *   dns_points_to_gex: bool,
     *   install_ready: bool,
     *   fqdn: string,
     *   resolved_ips: list<string>,
     *   expected_ips: list<string>,
     *   instructions: array<string, mixed>|null,
     *   wait_message: string|null,
     *   ready_message: string|null
     * }
     */
    public static function evaluate(string $fqdn, bool $autoSubdomain, ?array $resolvedIps = null): array
    {
        $fqdn = FirmSwitcherService::normalizeHost($fqdn);
        $expected = KdvGexProvisionService::expectedHostIps();

        if ($autoSubdomain || ($fqdn !== '' && KdvKundeSubdomain::isManagedAutoHost($fqdn))) {
            return [
                'path' => 'a',
                'dns_status' => self::STATUS_MANAGED,
                'dns_points_to_gex' => true,
                'install_ready' => true,
                'fqdn' => $fqdn,
                'resolved_ips' => $resolvedIps ?? ($fqdn !== '' ? KdvGexProvisionService::resolveHostIps($fqdn) : []),
                'expected_ips' => $expected,
                'instructions' => null,
                'wait_message' => null,
                'ready_message' => 'Ihre CRM-Adresse ist bereit. Öffnen Sie die Installationsseite.',
            ];
        }

        $ips = $resolvedIps ?? ($fqdn !== '' ? KdvGexProvisionService::resolveHostIps($fqdn) : []);
        $points = $fqdn !== '' && KdvGexProvisionService::dnsPointsToGex($fqdn, $ips);
        $instructions = $fqdn !== '' ? self::buildInstructions($fqdn) : null;

        if ($points) {
            return [
                'path' => 'b',
                'dns_status' => self::STATUS_READY,
                'dns_points_to_gex' => true,
                'install_ready' => true,
                'fqdn' => $fqdn,
                'resolved_ips' => $ips,
                'expected_ips' => $expected,
                'instructions' => $instructions,
                'wait_message' => null,
                'ready_message' => 'Die Domain zeigt auf unseren Server. Sie können die Installation starten.',
            ];
        }

        return [
            'path' => 'b',
            'dns_status' => self::STATUS_PENDING,
            'dns_points_to_gex' => false,
            'install_ready' => false,
            'fqdn' => $fqdn,
            'resolved_ips' => $ips,
            'expected_ips' => $expected,
            'instructions' => $instructions,
            'wait_message' => 'DNS noch nicht gesetzt oder noch nicht wirksam. Das ist normal — die Installation ist nicht kaputt. '
                . 'Bitte A-Record (und bei Bedarf AAAA) auf unsere Server-IP setzen und später erneut prüfen.',
            'ready_message' => null,
        ];
    }

    /**
     * Klare DNS-Anleitung für den Kunden (ohne interne Codes).
     *
     * @return array{
     *   fqdn: string,
     *   ipv4: string,
     *   ipv6: string,
     *   records: list<array{type: string, name: string, value: string}>,
     *   optional_www: bool,
     *   leave_mx_txt: bool,
     *   summary: string,
     *   steps: list<string>
     * }
     */
    public static function buildInstructions(string $fqdn): array
    {
        $fqdn = FirmSwitcherService::normalizeHost($fqdn);
        $ipv4 = '';
        $ipv6 = '';
        foreach (KdvGexProvisionService::expectedHostIps() as $ip) {
            if ($ipv4 === '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $ipv4 = $ip;
            }
            if ($ipv6 === '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                $ipv6 = $ip;
            }
        }
        if ($ipv4 === '') {
            $ipv4 = KdvGexProvisionService::DEFAULT_IPV4;
        }
        if ($ipv6 === '') {
            $ipv6 = KdvGexProvisionService::DEFAULT_IPV6;
        }

        $records = [
            ['type' => 'A', 'name' => $fqdn, 'value' => $ipv4],
        ];
        if ($ipv6 !== '') {
            $records[] = ['type' => 'AAAA', 'name' => $fqdn, 'value' => $ipv6];
        }

        $wwwHost = self::wwwHostFor($fqdn);
        $steps = [
            'Öffnen Sie die DNS-Verwaltung bei Ihrem Domain-Anbieter.',
            'Legen Sie für „' . $fqdn . '“ einen A-Eintrag mit der IPv4-Adresse ' . $ipv4 . ' an (bestehenden A-Eintrag auf diese IP ändern).',
        ];
        if ($ipv6 !== '') {
            $steps[] = 'Optional: AAAA-Eintrag mit ' . $ipv6 . ' setzen.';
        }
        if ($wwwHost !== null) {
            $steps[] = 'Wenn Sie auch „' . $wwwHost . '“ nutzen wollen: denselben A-/AAAA-Eintrag für www setzen.';
        }
        $steps[] = 'MX- und TXT-Einträge der Hauptdomain (E-Mail) in der Regel unverändert lassen.';
        $steps[] = 'Änderungen können einige Minuten bis wenige Stunden brauchen. Danach „DNS prüfen“ klicken.';

        return [
            'fqdn' => $fqdn,
            'ipv4' => $ipv4,
            'ipv6' => $ipv6,
            'records' => $records,
            'optional_www' => $wwwHost !== null,
            'leave_mx_txt' => true,
            'summary' => 'Setzen Sie den A-Record für ' . $fqdn . ' auf ' . $ipv4
                . ($ipv6 !== '' ? ' (AAAA: ' . $ipv6 . ')' : '')
                . '. E-Mail-Einträge (MX/TXT) der Hauptdomain meist lassen.',
            'steps' => $steps,
        ];
    }

    /**
     * Poll/Check für KDV-Kunde: DNS prüfen, bei Grün TLS (LE) nachziehen.
     *
     * @param array{
     *   gex_resolved_ips?: list<string>,
     *   apply_tls?: bool,
     *   skip_nginx_reload?: bool,
     *   mariadb_skip_server?: bool
     * } $opts
     * @return array{
     *   ok: bool,
     *   customer_id: int,
     *   path: 'a'|'b',
     *   dns_status: string,
     *   dns_points_to_gex: bool,
     *   install_ready: bool,
     *   tls_attempted: bool,
     *   tls_ok: bool|null,
     *   domain: string,
     *   install_url: string,
     *   login_url: string,
     *   instructions: array<string, mixed>|null,
     *   wait_message: string|null,
     *   ready_message: string|null,
     *   message: string,
     *   steps: list<array{step: string, ok: bool, detail: string}>
     * }
     */
    public static function checkAndAdvance(int $customerId, array $opts = []): array
    {
        if ($customerId < 1) {
            return self::emptyCheck(0, '', 'Kundennummer fehlt.');
        }
        $customer = KdvCustomerRepository::findById($customerId);
        if ($customer === null) {
            return self::emptyCheck($customerId, '', 'Kunde nicht gefunden.');
        }

        $domain = FirmSwitcherService::normalizeHost((string) ($customer['domain'] ?? ''));
        if ($domain === '' || KdvKundeSubdomain::isPendingPlaceholder($domain)) {
            return self::emptyCheck($customerId, $domain, 'Noch keine Domain zugewiesen.');
        }

        $autoSubdomain = KdvKundeSubdomain::isManagedAutoHost($domain, $customerId)
            || self::notesFlagAutoSubdomain((string) ($customer['notes'] ?? ''));

        $resolvedIps = null;
        if (isset($opts['gex_resolved_ips']) && is_array($opts['gex_resolved_ips'])) {
            $resolvedIps = array_values(array_map('strval', $opts['gex_resolved_ips']));
        }

        $eval = self::evaluate($domain, $autoSubdomain, $resolvedIps);
        $installUrl = 'https://' . $domain . '/install.php';
        $loginUrl = 'https://' . $domain . '/login';
        $steps = [
            [
                'step' => 'DNS prüfen',
                'ok' => !empty($eval['dns_points_to_gex']),
                'detail' => $eval['dns_points_to_gex']
                    ? ('zeigt auf Server (' . implode(', ', $eval['resolved_ips']) . ')')
                    : (
                        $eval['resolved_ips'] !== []
                            ? ('aktuell: ' . implode(', ', $eval['resolved_ips']))
                            : 'keine A/AAAA-Antwort'
                    ),
            ],
        ];

        $tlsAttempted = false;
        $tlsOk = null;
        $applyTls = array_key_exists('apply_tls', $opts) ? !empty($opts['apply_tls']) : true;

        if ($eval['path'] === 'b' && !empty($eval['dns_points_to_gex']) && $applyTls) {
            $tlsAttempted = true;
            $planOpts = [
                'customer_id' => $customerId,
                'allow_custom_fqdn' => true,
                'apply' => true,
                'tls' => true,
            ];
            if (!empty($opts['skip_nginx_reload'])) {
                $planOpts['skip_nginx_reload'] = true;
            }
            if (!empty($opts['mariadb_skip_server'])) {
                $planOpts['mariadb_skip_server'] = true;
            }
            $plan = KdvGexProvisionService::buildPlan($domain, $planOpts);
            $tlsOk = !empty($plan['ok']);
            foreach ($plan['steps'] ?? [] as $step) {
                if (!is_array($step)) {
                    continue;
                }
                $steps[] = [
                    'step' => (string) ($step['step'] ?? 'Bereitstellung'),
                    'ok' => !empty($step['ok']),
                    'detail' => (string) ($step['detail'] ?? ''),
                ];
            }
            if (!$tlsOk) {
                $eval['install_ready'] = false;
                $eval['wait_message'] = 'Die Domain zeigt auf unseren Server. Die sichere Verbindung wird noch eingerichtet — '
                    . 'bitte in wenigen Minuten erneut prüfen. Das ist kein Installationsfehler.';
                $eval['ready_message'] = null;
            }
        } elseif ($eval['path'] === 'b' && !empty($eval['dns_points_to_gex']) && !$applyTls) {
            $steps[] = [
                'step' => 'TLS (certbot)',
                'ok' => true,
                'detail' => 'übersprungen (Test/Ops)',
            ];
            $tlsOk = true;
        }

        $message = !empty($eval['install_ready'])
            ? (string) ($eval['ready_message'] ?? 'Installationsseite freigegeben.')
            : (string) ($eval['wait_message'] ?? 'DNS ausstehend.');

        $snapshot = [
            'ok' => true,
            'customer_id' => $customerId,
            'path' => $eval['path'],
            'dns_status' => $eval['dns_status'],
            'dns_points_to_gex' => !empty($eval['dns_points_to_gex']),
            'install_ready' => !empty($eval['install_ready']),
            'tls_attempted' => $tlsAttempted,
            'tls_ok' => $tlsOk,
            'domain' => $domain,
            'install_url' => $installUrl,
            'login_url' => $loginUrl,
            'instructions' => $eval['instructions'],
            'wait_message' => $eval['wait_message'],
            'ready_message' => $eval['ready_message'],
            'message' => $message,
            'steps' => $steps,
        ];

        self::rememberDnsCheck($customerId, $snapshot);

        return $snapshot;
    }

    /**
     * Felder für API-/Shop-Antwort aus Evaluate/Check.
     *
     * @param array<string, mixed> $eval
     * @return array<string, mixed>
     */
    public static function responseFields(array $eval): array
    {
        return [
            'dns_status' => (string) ($eval['dns_status'] ?? self::STATUS_PENDING),
            'dns_points_to_gex' => !empty($eval['dns_points_to_gex']),
            'install_ready' => !empty($eval['install_ready']),
            'dns_path' => (string) ($eval['path'] ?? 'b'),
            'dns_instructions' => is_array($eval['instructions'] ?? null) ? $eval['instructions'] : null,
            'dns_wait_message' => isset($eval['wait_message']) ? $eval['wait_message'] : null,
            'dns_ready_message' => isset($eval['ready_message']) ? $eval['ready_message'] : null,
        ];
    }

    private static function notesFlagAutoSubdomain(string $notesRaw): bool
    {
        if ($notesRaw === '') {
            return false;
        }
        $decoded = json_decode($notesRaw, true);
        if (!is_array($decoded)) {
            return false;
        }

        return !empty($decoded['auto_subdomain']);
    }

    private static function wwwHostFor(string $fqdn): ?string
    {
        $fqdn = strtolower($fqdn);
        if ($fqdn === '' || str_starts_with($fqdn, 'www.')) {
            return null;
        }
        $parts = explode('.', $fqdn);
        if (count($parts) < 2) {
            return null;
        }

        return 'www.' . $fqdn;
    }

    /**
     * @return array{
     *   ok: bool,
     *   customer_id: int,
     *   path: 'a'|'b',
     *   dns_status: string,
     *   dns_points_to_gex: bool,
     *   install_ready: bool,
     *   tls_attempted: bool,
     *   tls_ok: bool|null,
     *   domain: string,
     *   install_url: string,
     *   login_url: string,
     *   instructions: null,
     *   wait_message: string|null,
     *   ready_message: null,
     *   message: string,
     *   steps: list<array{step: string, ok: bool, detail: string}>
     * }
     */
    private static function emptyCheck(int $customerId, string $domain, string $message): array
    {
        return [
            'ok' => false,
            'customer_id' => $customerId,
            'path' => 'b',
            'dns_status' => self::STATUS_PENDING,
            'dns_points_to_gex' => false,
            'install_ready' => false,
            'tls_attempted' => false,
            'tls_ok' => null,
            'domain' => $domain,
            'install_url' => $domain !== '' ? 'https://' . $domain . '/install.php' : '',
            'login_url' => $domain !== '' ? 'https://' . $domain . '/login' : '',
            'instructions' => null,
            'wait_message' => $message,
            'ready_message' => null,
            'message' => $message,
            'steps' => [],
        ];
    }

    /**
     * @param array<string, mixed> $snapshot
     */
    private static function rememberDnsCheck(int $customerId, array $snapshot): void
    {
        $prev = KdvProvisionGateService::lastResult($customerId);
        KdvProvisionGateService::remember($customerId, [
            'ok' => !empty($snapshot['ok']),
            'message' => (string) ($snapshot['message'] ?? ''),
            'install_url' => (string) ($snapshot['install_url'] ?? ($prev['install_url'] ?? '')),
            'steps' => is_array($snapshot['steps'] ?? null) ? $snapshot['steps'] : [],
            'gate_failures' => [],
            'dns_status' => (string) ($snapshot['dns_status'] ?? ''),
            'install_ready' => !empty($snapshot['install_ready']),
            'dns_points_to_gex' => !empty($snapshot['dns_points_to_gex']),
        ]);
    }
}
