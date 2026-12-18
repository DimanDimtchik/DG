<?php
declare(strict_types=1);

/**
 * Multi-Firma MF7b: Provision-Gates (Spec MF7a) vor KdvDeployService::provision.
 * Default-Engine: GEX Shared-Core-Hülle (DS6 / KB13) — All-Inkl-Full-Tree nur Legacy.
 * NP5: nach Kauf/Gate Live-Apply Default; Dry-Run nur explizit; TLS wenn DNS→GEX.
 */
final class KdvProvisionGateService
{
    private const LOCK_KEY = 'kdv_provision_lock';
    private const RESULT_KEY = 'kdv_provision_result';
    private const LOCK_TTL = 1800; // 30 Min.
    private const RESULT_MAX = 80;

    public const ENGINE_GEX = 'gex';
    public const ENGINE_KAS = 'kas';

    /**
     * @param array<string, mixed> $customer KDV-Zeile
     * @param array{
     *   mode?: 'auto'|'manual',
     *   engine?: 'gex'|'kas',
     *   kas_login?: string,
     *   kas_pass?: string,
     *   confirm_dns?: bool
     * } $opts
     * @return array{
     *   ok: bool,
     *   auto_subdomain: bool,
     *   engine: 'gex'|'kas',
     *   effective_domain: string,
     *   failures: list<array{code: string, message: string}>,
     *   warnings: list<array{code: string, message: string}>
     * }
     */
    public static function evaluate(array $customer, array $opts = []): array
    {
        $mode = (($opts['mode'] ?? 'manual') === 'auto') ? 'auto' : 'manual';
        $failures = [];
        $warnings = [];

        $id = (int) ($customer['id'] ?? 0);
        $relation = (string) ($customer['firm_relation'] ?? 'standalone');
        $status = (string) ($customer['status'] ?? 'neu');
        $slot = (string) ($customer['firm_slot_status'] ?? 'active');
        $domain = FirmSwitcherService::normalizeHost((string) ($customer['domain'] ?? ''));
        $relatedId = (int) ($customer['related_customer_id'] ?? 0);

        // DS4: leere Domain / Pending / {id}.{base} → Auto-Host ohne Kunden-FQDN
        $autoSubdomain = false;
        $resolved = self::resolveAutoDomain($id, $domain);
        if ($resolved['wants_auto']) {
            $autoSubdomain = true;
            if ($resolved['error'] !== null) {
                $failures[] = [
                    'code' => 'G4',
                    'message' => $resolved['error'],
                ];
            } else {
                $domain = $resolved['domain'];
            }
        }

        // KB13: Default GEX; Auto-Host immer GEX; KAS nur explizit (Legacy Full-Tree)
        $engine = self::resolveEngine($opts, $autoSubdomain);

        // G1 — nur Auto-Modus (Nachfolger-Hook)
        if ($mode === 'auto') {
            if ($relation !== 'nachfolger' || $relatedId < 1) {
                $failures[] = [
                    'code' => 'G1',
                    'message' => 'Auto-Provision nur für Umfirmierungs-Nachfolger (firm_relation=nachfolger).',
                ];
            }
        }

        // G2
        if (!in_array($status, ['neu', 'dns_pending'], true)) {
            $failures[] = [
                'code' => 'G2',
                'message' => 'Status muss neu oder dns_pending sein (aktuell: ' . $status . ').',
            ];
        }

        // G3
        if ($slot !== 'active') {
            $failures[] = [
                'code' => 'G3',
                'message' => 'firm_slot_status muss active sein (aktuell: ' . $slot . ').',
            ];
        }

        // G4 — Kunden-FQDN oder aufgelöster Auto-Host
        if (!$autoSubdomain && ($domain === '' || !self::isValidFqdn($domain))) {
            $failures[] = [
                'code' => 'G4',
                'message' => 'Domain fehlt oder ist kein gültiger FQDN.',
            ];
        } elseif ($autoSubdomain && $domain !== '' && !self::isValidFqdn($domain)) {
            $failures[] = [
                'code' => 'G4',
                'message' => 'Auto-Host ist kein gültiger FQDN.',
            ];
        }

        $predecessor = null;
        if ($relatedId > 0) {
            $predecessor = KdvCustomerRepository::findById($relatedId);
        }

        if ($mode === 'auto' || $relation === 'nachfolger') {
            if ($predecessor !== null) {
                $predDomain = FirmSwitcherService::normalizeHost((string) ($predecessor['domain'] ?? ''));
                if ($domain !== '' && $predDomain !== '' && $domain === $predDomain) {
                    $failures[] = [
                        'code' => 'G4',
                        'message' => 'Nachfolger-Domain darf nicht der Vorgänger-Domain entsprechen.',
                    ];
                }
            }
        }

        // G5
        if ($domain !== '') {
            try {
                $other = KdvCustomerRepository::findByDomain($domain);
                if ($other !== null && (int) ($other['id'] ?? 0) !== $id) {
                    $failures[] = [
                        'code' => 'G5',
                        'message' => 'Domain bereits bei anderem KDV-Kunden #' . (int) ($other['id'] ?? 0) . ' vergeben.',
                    ];
                }
            } catch (Throwable) {
                // Offline/ohne DB-Config: Unique-Check überspringen
            }
        }

        // G6 — Auto immer; Manual nur wenn Nachfolger
        if ($mode === 'auto' || $relation === 'nachfolger') {
            if ($relatedId < 1 || $predecessor === null) {
                $failures[] = [
                    'code' => 'G6',
                    'message' => 'Vorgänger (related_customer_id) fehlt oder nicht gefunden.',
                ];
            } else {
                $predRel = (string) ($predecessor['firm_relation'] ?? '');
                $predSlot = (string) ($predecessor['firm_slot_status'] ?? 'active');
                if ($predRel !== 'vorgaenger') {
                    $failures[] = [
                        'code' => 'G6',
                        'message' => 'Vorgänger muss firm_relation=vorgaenger haben (aktuell: ' . $predRel . ').',
                    ];
                }
                if (!in_array($predSlot, ['archive_readonly', 'closed'], true)) {
                    $failures[] = [
                        'code' => 'G6',
                        'message' => 'Vorgänger-Slot ist nicht archiviert/geschlossen (aktuell: ' . $predSlot . ').',
                    ];
                }
            }
        }

        // G7 — nur Legacy-KAS (Full-Tree); GEX braucht keine KAS-Zugangsdaten
        if ($engine === self::ENGINE_KAS) {
            $kasLogin = trim((string) ($opts['kas_login'] ?? ''));
            $kasPass = (string) ($opts['kas_pass'] ?? '');
            if ($kasLogin === '') {
                $kasLogin = trim((string) ($customer['kas_login'] ?? ''));
            }
            if ($kasLogin === '' || $kasPass === '') {
                $failures[] = [
                    'code' => 'G7',
                    'message' => 'KAS-Zugangsdaten erforderlich (Login + Passwort) für Legacy-All-Inkl.',
                ];
            }
        }

        // G9 — Lock nur bei Live-KAS (GEX-Plan/Dry-Run braucht keinen Lock)
        if ($engine === self::ENGINE_KAS && $id > 0 && self::isLocked($id)) {
            $failures[] = [
                'code' => 'G9',
                'message' => 'Provision läuft bereits oder Lock aktiv (max. 30 Min.).',
            ];
        }

        // D1 Soft — Auto-Subdomain: kein DNS-live in DS4; GEX-Plan ohne Apply ebenfalls weich
        if (!$autoSubdomain && $domain !== '' && self::domainHasDns($domain)) {
            $warnings[] = [
                'code' => 'D1',
                'message' => 'Domain hat bereits DNS-Records (fremde Nutzung möglich).',
            ];
            if ($engine === self::ENGINE_KAS && empty($opts['confirm_dns'])) {
                $failures[] = [
                    'code' => 'D1',
                    'message' => 'DNS-Warnung bestätigen (confirm_dns), bevor provisioniert wird.',
                ];
            }
        }

        return [
            'ok' => $failures === [],
            'auto_subdomain' => $autoSubdomain,
            'engine' => $engine,
            'effective_domain' => $domain,
            'failures' => $failures,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param array{engine?: string, ...} $opts
     * @return 'gex'|'kas'
     */
    public static function resolveEngine(array $opts, bool $autoSubdomain): string
    {
        if ($autoSubdomain) {
            return self::ENGINE_GEX;
        }
        $raw = strtolower(trim((string) ($opts['engine'] ?? self::ENGINE_GEX)));

        return $raw === self::ENGINE_KAS ? self::ENGINE_KAS : self::ENGINE_GEX;
    }

    /**
     * @return array{wants_auto: bool, domain: string, error: string|null}
     */
    public static function resolveAutoDomain(int $customerId, string $domain): array
    {
        $domain = KdvKundeSubdomain::normalizeHostname($domain);
        if (!KdvKundeSubdomain::wantsAutoSubdomain($domain, $customerId > 0 ? $customerId : null)) {
            return ['wants_auto' => false, 'domain' => $domain, 'error' => null];
        }
        if ($customerId < 1) {
            return [
                'wants_auto' => true,
                'domain' => '',
                'error' => 'Auto-Host braucht eine gespeicherte Kundennummer.',
            ];
        }
        if (KdvKundeSubdomain::isManagedAutoHost($domain, $customerId)) {
            return ['wants_auto' => true, 'domain' => $domain, 'error' => null];
        }
        $eval = KdvKundeSubdomain::evaluateAssignment($customerId, []);
        if (empty($eval['ok'])) {
            return [
                'wants_auto' => true,
                'domain' => (string) ($eval['hostname'] ?? ''),
                'error' => (string) ($eval['error'] ?? 'Hostname nicht zuweisbar.'),
            ];
        }

        return [
            'wants_auto' => true,
            'domain' => (string) $eval['hostname'],
            'error' => null,
        ];
    }

    /**
     * NP5: Live-Apply nach Kauf/Gate ist Default.
     * Dry-Run nur mit gex_dry_run=true oder explizit gex_apply=false.
     *
     * @param array<string, mixed> $opts
     */
    public static function resolveGexApply(array $opts): bool
    {
        if (array_key_exists('gex_apply', $opts)) {
            return !empty($opts['gex_apply']);
        }
        if (!empty($opts['gex_dry_run'])) {
            return false;
        }

        return true;
    }

    /**
     * TLS: explizit gex_tls, sonst bei Apply wenn DNS auf GEX zeigt.
     * $resolvedIps = Injektion für Offline-Tests.
     *
     * @param array<string, mixed> $opts
     * @param list<string>|null $resolvedIps
     */
    public static function resolveGexTls(
        array $opts,
        string $domain,
        bool $apply,
        ?array $resolvedIps = null
    ): bool {
        if (!$apply) {
            return false;
        }
        if (array_key_exists('gex_tls', $opts)) {
            return !empty($opts['gex_tls']);
        }

        return KdvGexProvisionService::dnsPointsToGex($domain, $resolvedIps);
    }

    /**
     * Führt Gates + Provision aus. Default: GEX Shared-Core mit Live-Apply (NP5).
     * Dry-Run nur explizit (gex_dry_run / gex_apply=false). Legacy All-Inkl nur engine=kas.
     *
     * @param array{
     *   mode?: 'auto'|'manual',
     *   engine?: 'gex'|'kas',
     *   kas_login?: string,
     *   kas_pass?: string,
     *   confirm_dns?: bool,
     *   gex_apply?: bool,
     *   gex_dry_run?: bool,
     *   gex_tls?: bool,
     *   gex_resolved_ips?: list<string>
     * } $opts
     * @return array{
     *   ok: bool,
     *   gate: array{ok: bool, failures: list<array{code: string, message: string}>, warnings: list<array{code: string, message: string}>},
     *   result: array<string, mixed>|null,
     *   message: string
     * }
     */
    public static function run(int $customerId, array $opts = []): array
    {
        $customer = KdvCustomerRepository::findById($customerId);
        if ($customer === null) {
            return [
                'ok' => false,
                'gate' => [
                    'ok' => false,
                    'engine' => self::ENGINE_GEX,
                    'auto_subdomain' => false,
                    'effective_domain' => '',
                    'failures' => [['code' => 'G0', 'message' => 'KDV-Kunde nicht gefunden.']],
                    'warnings' => [],
                ],
                'result' => null,
                'message' => 'KDV-Kunde nicht gefunden.',
            ];
        }

        $gate = self::evaluate($customer, $opts);
        if (!$gate['ok']) {
            $codes = array_map(static fn (array $f): string => $f['code'] . ': ' . $f['message'], $gate['failures']);
            $message = 'Provision abgelehnt — ' . implode(' · ', $codes);
            self::remember($customerId, [
                'ok' => false,
                'message' => $message,
                'install_url' => null,
                'steps' => [],
                'gate_failures' => $gate['failures'],
            ]);

            return [
                'ok' => false,
                'gate' => $gate,
                'result' => null,
                'message' => $message,
            ];
        }

        $engine = (string) ($gate['engine'] ?? self::ENGINE_GEX);
        if ($engine === self::ENGINE_GEX) {
            return self::runGex($customerId, $customer, $gate, $opts);
        }

        return self::runKasLegacy($customerId, $customer, $gate, $opts);
    }

    /**
     * GEX Shared-Core-Hülle (DS6): Domain zuweisen falls Auto-Host, Plan/Apply, Install-URL, Status dns_pending.
     *
     * @param array<string, mixed> $customer
     * @param array<string, mixed> $gate
     * @param array<string, mixed> $opts
     * @return array{ok: bool, gate: array<string, mixed>, result: array<string, mixed>|null, message: string}
     */
    private static function runGex(int $customerId, array $customer, array $gate, array $opts): array
    {
        $autoSubdomain = !empty($gate['auto_subdomain']);
        try {
            if ($autoSubdomain) {
                $currentDomain = FirmSwitcherService::normalizeHost((string) ($customer['domain'] ?? ''));
                if (
                    $currentDomain === ''
                    || KdvKundeSubdomain::isPendingPlaceholder($currentDomain)
                    || !KdvKundeSubdomain::isManagedAutoHost($currentDomain, $customerId)
                ) {
                    $assigned = KdvProvisionApi::applyAutoDomainAfterInsert($customerId);
                } else {
                    $assigned = [
                        'domain' => $currentDomain,
                        'login_url' => 'https://' . $currentDomain . '/login',
                    ];
                }
                $domain = (string) $assigned['domain'];
                $loginUrl = (string) ($assigned['login_url'] ?? ('https://' . $domain . '/login'));
            } else {
                $domain = (string) ($gate['effective_domain'] ?? '');
                $domain = FirmSwitcherService::normalizeHost($domain);
                if ($domain === '') {
                    throw new RuntimeException('Domain fehlt für GEX-Provision.');
                }
                $loginUrl = 'https://' . $domain . '/login';
            }

            $gexApply = self::resolveGexApply($opts);
            $resolvedIps = null;
            if (isset($opts['gex_resolved_ips']) && is_array($opts['gex_resolved_ips'])) {
                $resolvedIps = array_values(array_map('strval', $opts['gex_resolved_ips']));
            }
            $gexTls = self::resolveGexTls($opts, $domain, $gexApply, $resolvedIps);
            $gexPlan = KdvGexProvisionService::buildPlan($domain, [
                'customer_id' => $customerId,
                'allow_custom_fqdn' => !$autoSubdomain,
                'apply' => $gexApply,
                'tls' => $gexTls,
                'contact_email' => (string) ($customer['contact_email'] ?? ''),
                'contact_name' => (string) ($customer['contact_name'] ?? ''),
                'company_name' => (string) ($customer['company_name'] ?? ''),
            ]);
            if (empty($gexPlan['ok'])) {
                throw new RuntimeException((string) ($gexPlan['error'] ?? 'GEX-Plan fehlgeschlagen.'));
            }

            $installUrl = (string) ($gexPlan['install_url'] ?? ('https://' . $domain . '/install.php'));
            $activateUrl = trim((string) ($gexPlan['activate_url'] ?? ''));
            $steps = [];
            if ($autoSubdomain) {
                $steps[] = [
                    'step' => 'CRM-Adresse zuweisen',
                    'ok' => true,
                    'detail' => $domain . ' · ' . $loginUrl,
                ];
            }
            $steps[] = [
                'step' => 'Bereitstellungsweg',
                'ok' => true,
                'detail' => 'GEX Shared-Core-Hülle (kein All-Inkl-Full-Tree)',
            ];
            foreach ($gexPlan['steps'] ?? [] as $step) {
                if (!is_array($step)) {
                    continue;
                }
                $steps[] = [
                    'step' => (string) ($step['step'] ?? 'GEX'),
                    'ok' => !empty($step['ok']),
                    'detail' => (string) ($step['detail'] ?? ''),
                ];
            }
            if (empty($gexPlan['applied'])) {
                $steps[] = [
                    'step' => 'GEX Apply',
                    'ok' => true,
                    'detail' => 'Dry-Run / Plan — Live-Apply beim nächsten Lauf ohne „Nur planen“.',
                ];
            }
            $steps[] = [
                'step' => 'Install-URL',
                'ok' => true,
                'detail' => $installUrl,
            ];

            self::advanceStatusAfterGex($customerId, $gexPlan);
            $steps[] = [
                'step' => 'Status aktualisieren',
                'ok' => true,
                'detail' => 'Status → DNS ausstehend (nächster Schritt: Wizard → CRM installiert)',
            ];

            $dnsEval = KdvWegBDnsService::evaluate($domain, $autoSubdomain, $resolvedIps);
            $dnsFields = KdvWegBDnsService::responseFields($dnsEval);
            if ($autoSubdomain) {
                $message = !empty($gexPlan['applied'])
                    ? (
                        $gexTls
                            ? 'GEX-Hülle angelegt (TLS versucht). Install-URL bereit — nach Wizard Status „CRM installiert“ setzen.'
                            : 'GEX-Hülle angelegt. Install-URL bereit — TLS sobald DNS auf den Server zeigt; nach Wizard Status „CRM installiert“ setzen.'
                    )
                    : 'GEX-Hülle/vHost geplant (Dry-Run). Für Live-Bereitstellung ohne „Nur planen“ erneut ausführen.';
            } elseif (!empty($dnsEval['install_ready'])) {
                $message = !empty($gexPlan['applied'])
                    ? 'Domain zeigt auf den Server. Installationsseite freigegeben — nach Wizard Status „CRM installiert“ setzen.'
                    : 'Domain zeigt auf den Server (Plan/Dry-Run). Für Live-Bereitstellung ohne „Nur planen“ erneut ausführen.';
            } else {
                $message = !empty($gexPlan['applied'])
                    ? 'Hülle angelegt. DNS noch ausstehend — bitte A-Record setzen und prüfen (kein Installationsfehler).'
                    : 'Hülle geplant (Dry-Run). DNS-Anleitung bereithalten; Live-Apply ohne „Nur planen“.';
            }
            $result = [
                'success' => true,
                'auto_subdomain' => $autoSubdomain,
                'engine' => self::ENGINE_GEX,
                'gex_plan' => true,
                'gex_applied' => !empty($gexPlan['applied']),
                'gex_tls' => $gexTls,
                'domain' => $domain,
                'login_url' => $loginUrl,
                'install_url' => $installUrl,
                'activate_url' => $activateUrl,
                'steps' => $steps,
                'message' => $message,
            ] + $dnsFields;
            $result['customer_message'] = KdvNeukundeCopy::customerMessageFromProvision($result);

            $mailStep = KdvNeukundeMail::sendAfterProvisionIfNeeded(
                $customerId,
                $customer,
                $result,
                [
                    'skip_mail' => !empty($opts['skip_mail']),
                ]
            );
            $steps[] = [
                'step' => (string) $mailStep['step'],
                'ok' => !empty($mailStep['ok']),
                'detail' => (string) $mailStep['detail'],
            ];
            $result['steps'] = $steps;
            $result['install_mail_sent'] = !empty($mailStep['sent']);

            self::remember($customerId, [
                'ok' => true,
                'message' => $message,
                'install_url' => $installUrl,
                'steps' => $result['steps'],
                'gate_failures' => [],
                'dns_status' => (string) ($dnsFields['dns_status'] ?? ''),
                'install_ready' => !empty($dnsFields['install_ready']),
                'dns_points_to_gex' => !empty($dnsFields['dns_points_to_gex']),
            ]);

            return [
                'ok' => true,
                'gate' => $gate,
                'result' => $result,
                'message' => $message,
            ];
        } catch (Throwable $e) {
            $message = ($autoSubdomain ? 'GEX-Auto-Host fehlgeschlagen: ' : 'GEX-Provision fehlgeschlagen: ')
                . $e->getMessage();
            self::remember($customerId, [
                'ok' => false,
                'message' => $message,
                'install_url' => null,
                'steps' => [],
                'gate_failures' => [['code' => 'G4', 'message' => $e->getMessage()]],
            ]);

            return [
                'ok' => false,
                'gate' => $gate,
                'result' => null,
                'message' => $message,
            ];
        }
    }

    /**
     * Legacy All-Inkl Full-Tree (nur explizit engine=kas).
     *
     * @param array<string, mixed> $customer
     * @param array<string, mixed> $gate
     * @param array<string, mixed> $opts
     * @return array{ok: bool, gate: array<string, mixed>, result: array<string, mixed>|null, message: string}
     */
    private static function runKasLegacy(int $customerId, array $customer, array $gate, array $opts): array
    {
        $kasLogin = trim((string) ($opts['kas_login'] ?? ''));
        if ($kasLogin === '') {
            $kasLogin = trim((string) ($customer['kas_login'] ?? ''));
        }
        $kasPass = (string) ($opts['kas_pass'] ?? '');

        if (!self::acquireLock($customerId)) {
            $message = 'Provision-Lock aktiv — bitte warten.';
            self::remember($customerId, [
                'ok' => false,
                'message' => $message,
                'install_url' => null,
                'steps' => [],
                'gate_failures' => [['code' => 'G9', 'message' => $message]],
            ]);

            return [
                'ok' => false,
                'gate' => [
                    'ok' => false,
                    'auto_subdomain' => false,
                    'engine' => self::ENGINE_KAS,
                    'effective_domain' => (string) ($gate['effective_domain'] ?? ''),
                    'failures' => [['code' => 'G9', 'message' => 'Lock konnte nicht gesetzt werden.']],
                    'warnings' => $gate['warnings'],
                ],
                'result' => null,
                'message' => $message,
            ];
        }

        try {
            $result = KdvDeployService::provision([
                'customer_id' => $customerId,
                'kas_login' => $kasLogin,
                'kas_pass' => $kasPass,
                'domain' => FirmSwitcherService::normalizeHost((string) ($customer['domain'] ?? '')),
                'company_name' => (string) ($customer['company_name'] ?? ''),
                'contact_email' => (string) ($customer['contact_email'] ?? ''),
                'contact_name' => (string) ($customer['contact_name'] ?? ''),
            ]);
            $ok = !empty($result['success']);
            if (!$ok) {
                self::markDnsPendingIfDomainStepOk($customerId, $result['steps'] ?? []);
            }
            $message = $ok
                ? 'Legacy-All-Inkl-Provision erfolgreich.'
                : 'Legacy-Provision mit Fehlern — siehe Schritte (kein stilles Löschen).';
            $installUrl = isset($result['install_url']) ? (string) $result['install_url'] : null;
            if ($installUrl === null || $installUrl === '') {
                $installUrl = self::suggestInstallUrl($customer);
            }
            $result['engine'] = self::ENGINE_KAS;
            self::remember($customerId, [
                'ok' => $ok,
                'message' => $message,
                'install_url' => $installUrl,
                'steps' => is_array($result['steps'] ?? null) ? $result['steps'] : [],
                'gate_failures' => [],
            ]);

            return [
                'ok' => $ok,
                'gate' => $gate,
                'result' => $result,
                'message' => $message,
            ];
        } finally {
            self::releaseLock($customerId);
        }
    }

    /**
     * Nach Wizard / Ops: Status auf „CRM installiert“ setzen (nachvollziehbarer Ablauf).
     *
     * @return array{ok: bool, message: string, status?: string}
     */
    public static function markCrmInstalled(int $customerId): array
    {
        if ($customerId < 1) {
            return ['ok' => false, 'message' => 'Ungültige Kundennummer.'];
        }
        $customer = KdvCustomerRepository::findById($customerId);
        if ($customer === null) {
            return ['ok' => false, 'message' => 'KDV-Kunde nicht gefunden.'];
        }
        $status = (string) ($customer['status'] ?? '');
        if ($status === 'installiert' || $status === 'aktiv') {
            return [
                'ok' => true,
                'message' => 'Status ist bereits „CRM installiert“ bzw. aktiv.',
                'status' => $status,
            ];
        }
        if (!in_array($status, ['neu', 'dns_pending'], true)) {
            return [
                'ok' => false,
                'message' => 'Status kann so nicht auf CRM installiert gesetzt werden (aktuell: ' . $status . ').',
            ];
        }
        try {
            KdvCustomerRepository::save(array_merge($customer, ['status' => 'installiert']), $customerId);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        $installUrl = self::suggestInstallUrl($customer);
        $last = self::lastResult($customerId);
        self::remember($customerId, [
            'ok' => true,
            'message' => 'Status → CRM installiert.',
            'install_url' => $last['install_url'] ?? $installUrl,
            'steps' => array_merge(
                is_array($last['steps'] ?? null) ? $last['steps'] : [],
                [['step' => 'Status aktualisieren', 'ok' => true, 'detail' => 'Status → CRM installiert']]
            ),
            'gate_failures' => [],
        ]);

        return [
            'ok' => true,
            'message' => 'Status → CRM installiert.',
            'status' => 'installiert',
        ];
    }

    /**
     * Nach GEX-Plan/Apply: Status dns_pending + optional DB-Hinweis.
     *
     * @param array<string, mixed> $gexPlan
     */
    private static function advanceStatusAfterGex(int $customerId, array $gexPlan): void
    {
        $existing = KdvCustomerRepository::findById($customerId);
        if ($existing === null) {
            return;
        }
        $status = (string) ($existing['status'] ?? 'neu');
        if (!in_array($status, ['neu', 'dns_pending'], true)) {
            return;
        }
        $patch = ['status' => 'dns_pending'];
        $dbHint = trim((string) ($gexPlan['db_name_hint'] ?? ''));
        if ($dbHint !== '' && trim((string) ($existing['db_name'] ?? '')) === '') {
            $patch['db_name'] = $dbHint;
        }
        try {
            KdvCustomerRepository::save(array_merge($existing, $patch), $customerId);
        } catch (Throwable) {
            // best effort
        }
    }

    /**
     * Letzter Provision-Lauf für die Kundenakte (MF7c).
     *
     * @return array{
     *   at: string,
     *   ok: bool,
     *   message: string,
     *   install_url: string|null,
     *   steps: list<array{step: string, ok: bool, detail: string}>,
     *   gate_failures: list<array{code: string, message: string}>,
     *   dns_status: string|null,
     *   install_ready: bool|null,
     *   dns_points_to_gex: bool|null
     * }|null
     */
    public static function lastResult(int $customerId): ?array
    {
        if ($customerId < 1 || !class_exists('SettingsStore') || !Database::isConfigured()) {
            return null;
        }
        $store = SettingsStore::get(self::RESULT_KEY, ['by_id' => []]);
        $row = $store['by_id'][(string) $customerId] ?? null;
        if (!is_array($row)) {
            return null;
        }

        return [
            'at' => (string) ($row['at'] ?? ''),
            'ok' => !empty($row['ok']),
            'message' => (string) ($row['message'] ?? ''),
            'install_url' => isset($row['install_url']) && $row['install_url'] !== ''
                ? (string) $row['install_url']
                : null,
            'steps' => is_array($row['steps'] ?? null) ? $row['steps'] : [],
            'gate_failures' => is_array($row['gate_failures'] ?? null) ? $row['gate_failures'] : [],
            'dns_status' => isset($row['dns_status']) && $row['dns_status'] !== ''
                ? (string) $row['dns_status']
                : null,
            'install_ready' => array_key_exists('install_ready', $row) ? !empty($row['install_ready']) : null,
            'dns_points_to_gex' => array_key_exists('dns_points_to_gex', $row)
                ? !empty($row['dns_points_to_gex'])
                : null,
        ];
    }

    /**
     * @param array{
     *   ok: bool,
     *   message: string,
     *   install_url?: string|null,
     *   steps?: list<array{step: string, ok: bool, detail: string}>,
     *   gate_failures?: list<array{code: string, message: string}>,
     *   dns_status?: string|null,
     *   install_ready?: bool|null,
     *   dns_points_to_gex?: bool|null
     * } $payload
     */
    public static function remember(int $customerId, array $payload): void
    {
        if ($customerId < 1 || !class_exists('SettingsStore') || !Database::isConfigured()) {
            return;
        }
        $store = SettingsStore::get(self::RESULT_KEY, ['by_id' => []]);
        $byId = is_array($store['by_id'] ?? null) ? $store['by_id'] : [];
        $row = [
            'at' => date('c'),
            'ok' => !empty($payload['ok']),
            'message' => (string) ($payload['message'] ?? ''),
            'install_url' => isset($payload['install_url']) && $payload['install_url'] !== null && $payload['install_url'] !== ''
                ? (string) $payload['install_url']
                : null,
            'steps' => is_array($payload['steps'] ?? null) ? array_values($payload['steps']) : [],
            'gate_failures' => is_array($payload['gate_failures'] ?? null) ? array_values($payload['gate_failures']) : [],
        ];
        if (array_key_exists('dns_status', $payload)) {
            $row['dns_status'] = $payload['dns_status'] !== null && $payload['dns_status'] !== ''
                ? (string) $payload['dns_status']
                : null;
        }
        if (array_key_exists('install_ready', $payload)) {
            $row['install_ready'] = !empty($payload['install_ready']);
        }
        if (array_key_exists('dns_points_to_gex', $payload)) {
            $row['dns_points_to_gex'] = !empty($payload['dns_points_to_gex']);
        }
        $byId[(string) $customerId] = $row;
        if (count($byId) > self::RESULT_MAX) {
            $byId = array_slice($byId, -self::RESULT_MAX, null, true);
        }
        SettingsStore::set(self::RESULT_KEY, ['by_id' => $byId]);
    }

    /** @param array<string, mixed> $customer */
    public static function suggestInstallUrl(array $customer): ?string
    {
        $domain = FirmSwitcherService::normalizeHost((string) ($customer['domain'] ?? ''));
        if ($domain === '' || !self::isValidFqdn($domain)) {
            return null;
        }

        return 'https://' . $domain . '/install.php';
    }

    public static function formatFailures(array $gate): string
    {
        $parts = [];
        foreach ($gate['failures'] ?? [] as $f) {
            if (!is_array($f)) {
                continue;
            }
            $parts[] = ($f['code'] ?? '?') . ': ' . ($f['message'] ?? '');
        }

        return implode(' · ', $parts);
    }

    private static function isValidFqdn(string $domain): bool
    {
        if ($domain === '' || !str_contains($domain, '.')) {
            return false;
        }
        if (strlen($domain) > 253) {
            return false;
        }

        return (bool) preg_match(
            '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/i',
            $domain
        );
    }

    private static function domainHasDns(string $domain): bool
    {
        if (!function_exists('dns_get_record')) {
            return false;
        }
        try {
            $records = @dns_get_record($domain, DNS_A + DNS_AAAA + DNS_NS);
            return is_array($records) && $records !== [];
        } catch (Throwable) {
            return false;
        }
    }

    private static function isLocked(int $customerId): bool
    {
        if ($customerId < 1 || !class_exists('SettingsStore') || !Database::isConfigured()) {
            return false;
        }
        $store = SettingsStore::get(self::LOCK_KEY, []);
        $until = (int) ($store['locks'][(string) $customerId] ?? 0);

        return $until > time();
    }

    private static function acquireLock(int $customerId): bool
    {
        if ($customerId < 1 || !class_exists('SettingsStore') || !Database::isConfigured()) {
            return true;
        }
        if (self::isLocked($customerId)) {
            return false;
        }
        $store = SettingsStore::get(self::LOCK_KEY, ['locks' => []]);
        $locks = is_array($store['locks'] ?? null) ? $store['locks'] : [];
        $now = time();
        foreach ($locks as $cid => $until) {
            if ((int) $until < $now) {
                unset($locks[$cid]);
            }
        }
        $locks[(string) $customerId] = $now + self::LOCK_TTL;
        SettingsStore::set(self::LOCK_KEY, ['locks' => $locks]);

        return true;
    }

    private static function releaseLock(int $customerId): void
    {
        if ($customerId < 1 || !class_exists('SettingsStore') || !Database::isConfigured()) {
            return;
        }
        $store = SettingsStore::get(self::LOCK_KEY, ['locks' => []]);
        $locks = is_array($store['locks'] ?? null) ? $store['locks'] : [];
        unset($locks[(string) $customerId]);
        SettingsStore::set(self::LOCK_KEY, ['locks' => $locks]);
    }

    /**
     * @param list<array{step: string, ok: bool, detail: string}> $steps
     */
    private static function markDnsPendingIfDomainStepOk(int $customerId, array $steps): void
    {
        $domainOk = false;
        foreach ($steps as $s) {
            if (($s['step'] ?? '') === 'Domain anlegen' && !empty($s['ok'])) {
                $domainOk = true;
                break;
            }
        }
        if (!$domainOk) {
            return;
        }
        $existing = KdvCustomerRepository::findById($customerId);
        if ($existing === null) {
            return;
        }
        $status = (string) ($existing['status'] ?? 'neu');
        if (!in_array($status, ['neu', 'dns_pending'], true)) {
            return;
        }
        try {
            KdvCustomerRepository::save(array_merge($existing, ['status' => 'dns_pending']), $customerId);
        } catch (Throwable) {
            // best effort
        }
    }
}
