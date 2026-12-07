<?php
declare(strict_types=1);

/**
 * Install-Wizard: Abfrage/Bestätigung + Info-Texte zur Auto-Subdomain (DS7).
 *
 * Hostname kommt aus Provision (HTTP_HOST / Prefill) — Wizard bestätigt nur.
 * Endnutzer-Texte ohne Plan-Codes.
 *
 * @see docs/KUNDE-SUBDOMAIN-REST-PLAN.md
 */
final class InstallKundeSubdomainWizard
{
    /**
     * CRM-Host für den Wizard: Prefill-Domain, sonst aktueller Request-Host.
     *
     * @param array<string, mixed> $prefill
     * @param array<string, mixed> $server
     */
    public static function resolveCrmHost(array $prefill = [], array $server = []): string
    {
        $fromPrefill = KdvKundeSubdomain::normalizeHostname((string) ($prefill['domain'] ?? ''));
        if ($fromPrefill !== '' && !KdvKundeSubdomain::isPendingPlaceholder($fromPrefill)) {
            return $fromPrefill;
        }

        $fromServer = KdvKundeSubdomain::normalizeHostname((string) ($server['HTTP_HOST'] ?? ''));
        if ($fromServer !== '') {
            return $fromServer;
        }

        return '';
    }

    public static function loginUrlForHost(string $host): string
    {
        $host = KdvKundeSubdomain::normalizeHostname($host);
        if ($host === '') {
            return '';
        }

        return 'https://' . $host . '/login';
    }

    public static function isAutoCrmHost(string $host): bool
    {
        return KdvKundeSubdomain::isManagedAutoHost($host);
    }

    /**
     * @return array{
     *   auto_host: bool,
     *   host: string,
     *   login_url: string,
     *   base_domain: string,
     *   example_host: string,
     *   radio_label: string,
     *   info_title: string,
     *   info_body: string,
     *   confirm_label: string,
     *   success_title: string,
     *   success_body: string
     * }
     */
    public static function textsForHost(string $host): array
    {
        $host = KdvKundeSubdomain::normalizeHostname($host);
        $base = KdvKundeSubdomain::baseDomain();
        $example = 'Nummer.' . $base;
        $auto = self::isAutoCrmHost($host);
        $loginUrl = $auto ? self::loginUrlForHost($host) : '';

        if ($auto) {
            $infoBody = 'Sie haben keine eigene Domain angegeben. Ihr CRM läuft unter der Adresse '
                . $host . '. Merken Sie sich diese Adresse — darüber melden Sie sich an und erreichen Ihr CRM.';
            $confirmLabel = 'Ich bestätige: Mein CRM läuft unter ' . $host
                . ' (Anmeldung: ' . $loginUrl . ').';
            $successBody = 'Ihre CRM-Adresse lautet ' . $host . '. Anmeldung: ' . $loginUrl
                . '. Bitte speichern Sie diese Adresse.';
        } else {
            $infoBody = 'Ohne eigene Domain richten wir Ihr CRM unter einer Adresse auf unserem Server ein '
                . '(Form ' . $example . '). Die genaue Adresse sehen Sie nach der Einrichtung bzw. in der Bestätigung.';
            $confirmLabel = 'Ich bestätige: Ich nutze keine eigene Domain — mein CRM läuft unter einer Adresse bei uns '
                . '(Form ' . $example . ').';
            $successBody = 'Ohne eigene Domain läuft Ihr CRM unter einer Adresse bei uns (Form ' . $example . '). '
                . 'Nutzen Sie die Anmelde-Adresse aus der Bestätigung bzw. die Adresse in der Browserzeile.';
        }

        return [
            'auto_host' => $auto,
            'host' => $host,
            'login_url' => $loginUrl,
            'base_domain' => $base,
            'example_host' => $example,
            'radio_label' => 'Keine eigene Domain — CRM unter unserer Adresse',
            'info_title' => 'CRM-Adresse ohne eigene Domain',
            'info_body' => $infoBody,
            'confirm_label' => $confirmLabel,
            'success_title' => 'Ihre CRM-Adresse',
            'success_body' => $successBody,
        ];
    }

    /**
     * Pflicht-Bestätigung, wenn „keine eigene Domain“ gewählt wurde.
     *
     * @param array<string, mixed> $post
     * @return list<string>
     */
    public static function validateStep(array $post): array
    {
        $hasDomain = ((string) ($post['has_domain'] ?? '')) === '1';
        if ($hasDomain) {
            return [];
        }

        if (((string) ($post['auto_crm_confirm'] ?? '')) !== '1') {
            return ['Bitte bestätigen Sie die CRM-Adresse ohne eigene Domain.'];
        }

        return [];
    }

    /**
     * @param array<string, mixed> $migration
     */
    public static function wantsAutoCrm(array $migration): bool
    {
        return empty($migration['has_domain']);
    }
}
