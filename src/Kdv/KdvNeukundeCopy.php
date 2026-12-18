<?php
declare(strict_types=1);

/**
 * Endnutzer-Texte für Sofort-Provision (Shop-Bestätigung, KDV-Akte, Mail).
 *
 * Kurze Sprache · Install-Link prominent · DNS-Hilfe Weg B · keine Plan-Codes.
 *
 * @see docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md NP8
 */
final class KdvNeukundeCopy
{
    /** @var list<string> */
    private const PLAN_CODE_NEEDLES = [
        'np0', 'np1', 'np2', 'np3', 'np4', 'np5', 'np6', 'np7', 'np8', 'np9', 'np10', 'np11',
        'ds0', 'ds1', 'ds2', 'ds3', 'ds4', 'ds5', 'ds6', 'ds7', 'ds8',
        'kb0', 'kb1', 'si0', 'gate g', 'stufe c', 'shared-core', 'gex-hülle',
    ];

    public static function containsPlanCode(string $text): bool
    {
        $hay = mb_strtolower($text);
        foreach (self::PLAN_CODE_NEEDLES as $needle) {
            if ($needle !== '' && str_contains($hay, $needle)) {
                return true;
            }
        }

        return (bool) preg_match('/\b(?:np|ds|kb|si|im|ic)\d+[a-z]?\b/i', $text);
    }

    public static function labelInstallCta(): string
    {
        return 'Zur Installation';
    }

    public static function labelActivateCta(): string
    {
        return 'Passwort festlegen';
    }

    public static function labelInstallPage(): string
    {
        return 'Installationsseite';
    }

    public static function labelDnsCheck(): string
    {
        return 'DNS prüfen';
    }

    public static function labelDnsPendingTitle(): string
    {
        return 'Domain noch nicht verbunden';
    }

    public static function shopPaidStarting(): string
    {
        return 'Zahlung bestätigt. Die Einrichtung Ihres CRM startet automatisch.';
    }

    public static function shopPaidInstallReady(): string
    {
        return 'Zahlung bestätigt. Öffnen Sie die Installationsseite, um Ihr CRM einzurichten.';
    }

    public static function shopPaidDnsPending(): string
    {
        return 'Zahlung bestätigt. Bitte setzen Sie den DNS-Eintrag Ihrer Domain — danach ist die Installationsseite erreichbar.';
    }

    public static function shopPaidLoginOnly(): string
    {
        return 'Zahlung bestätigt. Ihr CRM ist unter der zugewiesenen Adresse erreichbar.';
    }

    public static function shopProvisionDelayed(string $supportEmail): string
    {
        $supportEmail = trim($supportEmail);
        $base = self::shopPaidStarting() . ' Die Installationsseite folgt in Kürze.';
        if ($supportEmail !== '') {
            $base .= ' Support: ' . $supportEmail . '.';
        }

        return $base;
    }

    public static function dnsWaitFallback(): string
    {
        return 'Bitte setzen Sie den A-Record Ihrer Domain auf unseren Server. '
            . 'Solange das noch nicht wirkt, ist die Installation nicht kaputt — nur noch nicht erreichbar.';
    }

    public static function customerMessageReady(string $domain = ''): string
    {
        $domain = trim($domain);
        if ($domain !== '') {
            return 'Ihre CRM-Adresse ' . $domain . ' ist bereit. Öffnen Sie die Installationsseite.';
        }

        return 'Ihre CRM-Adresse ist bereit. Öffnen Sie die Installationsseite.';
    }

    public static function customerMessageDnsPending(string $domain = ''): string
    {
        $domain = trim($domain);
        if ($domain !== '') {
            return 'Für ' . $domain . ' fehlt noch der DNS-Eintrag. '
                . 'Setzen Sie den A-Record und prüfen Sie danach — die Installation ist nicht kaputt.';
        }

        return 'Der DNS-Eintrag fehlt noch. Setzen Sie den A-Record und prüfen Sie danach — die Installation ist nicht kaputt.';
    }

    /**
     * Kurzer Kundenhinweis für API/Akte (ohne interne Ops-Jargon).
     */
    public static function customerMessageFromProvision(array $provResult): string
    {
        $domain = trim((string) ($provResult['domain'] ?? ''));
        $ready = array_key_exists('install_ready', $provResult)
            ? !empty($provResult['install_ready'])
            : true;
        $dnsStatus = trim((string) ($provResult['dns_status'] ?? ''));
        if ($ready || $dnsStatus === 'managed') {
            return self::customerMessageReady($domain);
        }

        return self::customerMessageDnsPending($domain);
    }

    public static function mailSubject(string $company): string
    {
        $company = trim($company);
        if ($company === '') {
            return 'Ihr CRM — nächste Schritte';
        }

        return 'Ihr CRM für ' . $company . ' — nächste Schritte';
    }

    /**
     * @param array{
     *   company?: string,
     *   name?: string,
     *   domain?: string,
     *   install_url: string,
     *   activate_url?: string,
     *   login_url?: string,
     *   install_ready?: bool,
     *   dns_instructions?: array<string, mixed>|null,
     *   wait_message?: string|null,
     *   mailbox_email?: string,
     *   mailbox_password?: string,
     *   mailbox_webmail?: string,
     *   mailbox_imap_hint?: string,
     *   include_guide_note?: bool
     * } $ctx
     */
    public static function mailHtml(array $ctx): string
    {
        $company = trim((string) ($ctx['company'] ?? ''));
        $name = trim((string) ($ctx['name'] ?? ''));
        $domain = trim((string) ($ctx['domain'] ?? ''));
        $installUrl = trim((string) ($ctx['install_url'] ?? ''));
        $activateUrl = trim((string) ($ctx['activate_url'] ?? ''));
        $loginUrl = trim((string) ($ctx['login_url'] ?? ''));
        $installReady = array_key_exists('install_ready', $ctx) ? !empty($ctx['install_ready']) : true;
        $instructions = isset($ctx['dns_instructions']) && is_array($ctx['dns_instructions'])
            ? $ctx['dns_instructions']
            : null;
        $waitMessage = isset($ctx['wait_message']) ? trim((string) $ctx['wait_message']) : '';
        $mailboxEmail = trim((string) ($ctx['mailbox_email'] ?? ''));
        $mailboxPassword = trim((string) ($ctx['mailbox_password'] ?? ''));
        $webmail = trim((string) ($ctx['mailbox_webmail'] ?? ''));
        $imapHint = trim((string) ($ctx['mailbox_imap_hint'] ?? ''));
        $guideNote = !empty($ctx['include_guide_note']);

        $hello = $name !== '' ? $name : 'Kunde';
        $companyHtml = $company !== '' ? htmlspecialchars($company, ENT_QUOTES, 'UTF-8') : 'Ihr Unternehmen';
        $primaryUrl = $activateUrl !== '' ? $activateUrl : $installUrl;
        $cta = $activateUrl !== '' ? self::labelActivateCta() : self::labelInstallCta();

        $html = '<div style="font-family:system-ui,sans-serif;max-width:560px;margin:0 auto;padding:2rem">'
            . '<h2 style="color:#1e293b;margin-top:0">Vielen Dank für Ihre Bestellung</h2>'
            . '<p>Hallo ' . htmlspecialchars($hello, ENT_QUOTES, 'UTF-8') . ',</p>'
            . '<p>für <strong>' . $companyHtml . '</strong> richten wir Ihr CRM ein.</p>';

        if ($domain !== '') {
            $html .= '<p>CRM-Adresse: <code>' . htmlspecialchars($domain, ENT_QUOTES, 'UTF-8') . '</code></p>';
        }

        if ($installReady) {
            if ($activateUrl !== '') {
                $html .= '<p>Legen Sie zuerst Ihr Passwort fest. Danach führen wir Sie durch die Einrichtung '
                    . '(Sie können jederzeit abbrechen und später weitermachen):</p>';
            } else {
                $html .= '<p>Öffnen Sie die Installationsseite und folgen Sie dem Assistenten:</p>';
            }
            if ($primaryUrl !== '') {
                $html .= self::mailCtaButton($primaryUrl, $cta)
                    . '<p style="font-size:13px;color:#64748b">Direktlink: '
                    . '<a href="' . htmlspecialchars($primaryUrl, ENT_QUOTES, 'UTF-8') . '">'
                    . htmlspecialchars($primaryUrl, ENT_QUOTES, 'UTF-8') . '</a></p>';
            }
        } else {
            $html .= '<p><strong>' . htmlspecialchars(self::labelDnsPendingTitle(), ENT_QUOTES, 'UTF-8') . '</strong></p>';
            $wait = $waitMessage !== '' ? $waitMessage : self::dnsWaitFallback();
            $html .= '<p>' . htmlspecialchars($wait, ENT_QUOTES, 'UTF-8') . '</p>';
            if ($instructions !== null) {
                $summary = trim((string) ($instructions['summary'] ?? ''));
                if ($summary !== '') {
                    $html .= '<p>' . htmlspecialchars($summary, ENT_QUOTES, 'UTF-8') . '</p>';
                }
                $steps = $instructions['steps'] ?? null;
                if (is_array($steps) && $steps !== []) {
                    $html .= '<ol style="padding-left:1.25rem;color:#334155">';
                    foreach ($steps as $step) {
                        $html .= '<li style="margin:0.35rem 0">' . htmlspecialchars((string) $step, ENT_QUOTES, 'UTF-8') . '</li>';
                    }
                    $html .= '</ol>';
                }
                $ipv4 = trim((string) ($instructions['ipv4'] ?? ''));
                $ipv6 = trim((string) ($instructions['ipv6'] ?? ''));
                if ($ipv4 !== '') {
                    $html .= '<p>IPv4: <code>' . htmlspecialchars($ipv4, ENT_QUOTES, 'UTF-8') . '</code>';
                    if ($ipv6 !== '') {
                        $html .= ' · IPv6: <code>' . htmlspecialchars($ipv6, ENT_QUOTES, 'UTF-8') . '</code>';
                    }
                    $html .= '</p>';
                }
            }
            if ($primaryUrl !== '') {
                $afterDns = $activateUrl !== ''
                    ? 'Sobald der DNS-Eintrag wirkt, legen Sie Ihr Passwort fest und setzen die Einrichtung fort:'
                    : 'Sobald der DNS-Eintrag wirkt, öffnen Sie diese Installationsseite:';
                $html .= '<p>' . $afterDns . '</p>'
                    . self::mailCtaButton($primaryUrl, $cta)
                    . '<p style="font-size:13px;color:#64748b">Direktlink: '
                    . '<a href="' . htmlspecialchars($primaryUrl, ENT_QUOTES, 'UTF-8') . '">'
                    . htmlspecialchars($primaryUrl, ENT_QUOTES, 'UTF-8') . '</a></p>';
            }
        }

        if ($activateUrl !== '') {
            $html .= '<p style="font-size:13px;color:#64748b">Nach dem Passwort gelangen Sie zur Einrichtung. '
                . 'Die Installationsseite ist ohne Anmeldung gesperrt.</p>';
        } else {
            $html .= '<p style="font-size:13px;color:#64748b">Im Assistenten richten Sie Firma und Zugang ein. '
                . 'Ein Passwort für Ihr Benutzerkonto wählen Sie dort selbst.</p>';
        }

        $html .= '<p style="font-size:13px;color:#64748b;margin-top:16px"><strong>Öffentliche Website:</strong> '
            . 'Nach der Installation gibt es Impressum, Datenschutz, Startseite und Kontaktformular. '
            . 'Die Website startet im <strong>Wartungsmodus</strong>. '
            . 'Freischalten später im CRM unter <em>Website → Seiten</em>.</p>';

        if ($loginUrl !== '') {
            $html .= '<p style="font-size:13px;color:#64748b">Anmeldung: '
                . '<a href="' . htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8') . '">'
                . htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8') . '</a>'
                . ($activateUrl !== '' ? ' — unfertige Einrichtung wird fortgesetzt.' : ' (nach Installation).')
                . '</p>';
        }

        if ($mailboxEmail !== '' && $mailboxPassword !== '') {
            $html .= '<hr style="border:none;border-top:1px solid #e2e8f0;margin:28px 0">'
                . '<h3 style="color:#1e293b;font-size:1.05rem">Ihr E-Mail-Postfach</h3>'
                . '<p>Wir haben ein Postfach für Sie angelegt. Bitte bewahren Sie diese Daten sicher auf '
                . 'und ändern Sie das Passwort bei Gelegenheit im Webmail.</p>'
                . '<table style="border-collapse:collapse;width:100%;font-size:14px">'
                . '<tr><td style="padding:6px 8px;border:1px solid #e2e8f0;background:#f8fafc">E-Mail</td>'
                . '<td style="padding:6px 8px;border:1px solid #e2e8f0"><strong>'
                . htmlspecialchars($mailboxEmail, ENT_QUOTES, 'UTF-8') . '</strong></td></tr>'
                . '<tr><td style="padding:6px 8px;border:1px solid #e2e8f0;background:#f8fafc">Passwort</td>'
                . '<td style="padding:6px 8px;border:1px solid #e2e8f0"><code style="font-size:13px">'
                . htmlspecialchars($mailboxPassword, ENT_QUOTES, 'UTF-8') . '</code></td></tr>';
            if ($webmail !== '') {
                $html .= '<tr><td style="padding:6px 8px;border:1px solid #e2e8f0;background:#f8fafc">Webmail</td>'
                    . '<td style="padding:6px 8px;border:1px solid #e2e8f0"><a href="'
                    . htmlspecialchars($webmail, ENT_QUOTES, 'UTF-8') . '">'
                    . htmlspecialchars($webmail, ENT_QUOTES, 'UTF-8') . '</a></td></tr>';
            }
            if ($imapHint !== '') {
                $html .= '<tr><td style="padding:6px 8px;border:1px solid #e2e8f0;background:#f8fafc">IMAP / SMTP</td>'
                    . '<td style="padding:6px 8px;border:1px solid #e2e8f0">'
                    . htmlspecialchars($imapHint, ENT_QUOTES, 'UTF-8') . '</td></tr>';
            }
            $html .= '</table>'
                . '<p style="font-size:12px;color:#64748b;margin-top:12px">Benutzername ist immer die vollständige E-Mail-Adresse.</p>';
        }

        if ($guideNote) {
            $html .= '<p style="font-size:13px;color:#64748b;margin-top:24px">Als Anhang finden Sie die '
                . '<strong>Installationsanleitung</strong> (PDF) – Schritt für Schritt, auch zum Ausdrucken.</p>';
        }

        $html .= '</div>';

        return $html;
    }

    /**
     * @return list<string> alle festen Endnutzer-Strings (für Selftest)
     */
    public static function allStaticTexts(): array
    {
        return [
            self::labelInstallCta(),
            self::labelInstallPage(),
            self::labelDnsCheck(),
            self::labelDnsPendingTitle(),
            self::shopPaidStarting(),
            self::shopPaidInstallReady(),
            self::shopPaidDnsPending(),
            self::shopPaidLoginOnly(),
            self::shopProvisionDelayed('support@example.test'),
            self::dnsWaitFallback(),
            self::customerMessageReady('demo.example.test'),
            self::customerMessageDnsPending('crm.example.test'),
            self::mailSubject('Beispiel GmbH'),
        ];
    }

    private static function mailCtaButton(string $url, string $label): string
    {
        return '<p style="margin:24px 0"><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" '
            . 'style="display:inline-block;padding:12px 24px;background:#6e6258;color:#fff;text-decoration:none;'
            . 'border-radius:6px;font-weight:600">'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a></p>';
    }
}
