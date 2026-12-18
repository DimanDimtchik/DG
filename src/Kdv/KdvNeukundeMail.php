<?php
declare(strict_types=1);

/**
 * Installations-/Bestätigungs-Mail an Neukunden nach Provision (idempotent).
 *
 * @see docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md NP8
 */
final class KdvNeukundeMail
{
    private const SENT_KEY = 'kdv_neukunde_install_mail';
    private const SENT_MAX = 500;

    /** @var (callable(string,string,string,list<array{filename:string,content:string,mime?:string}>):void)|null */
    private static $senderForTests = null;

    /** @var (callable(int):bool)|null */
    private static $alreadySentForTests = null;

    /** @var (callable(int):void)|null */
    private static $markSentForTests = null;

    /**
     * @param (callable(string,string,string,list<array{filename:string,content:string,mime?:string}>):void)|null $sender
     */
    public static function useSenderForTests(?callable $sender): void
    {
        self::$senderForTests = $sender;
    }

    public static function useAlreadySentForTests(?callable $fn): void
    {
        self::$alreadySentForTests = $fn;
    }

    public static function useMarkSentForTests(?callable $fn): void
    {
        self::$markSentForTests = $fn;
    }

    public static function resetTestHooks(): void
    {
        self::$senderForTests = null;
        self::$alreadySentForTests = null;
        self::$markSentForTests = null;
    }

    public static function wasSent(int $customerId): bool
    {
        if ($customerId < 1) {
            return false;
        }
        if (self::$alreadySentForTests !== null) {
            return (bool) (self::$alreadySentForTests)($customerId);
        }
        if (!class_exists('SettingsStore') || !Database::isConfigured()) {
            return false;
        }
        $store = SettingsStore::get(self::SENT_KEY, ['by_id' => []]);
        $row = $store['by_id'][(string) $customerId] ?? null;

        return is_array($row) && !empty($row['at']);
    }

    public static function markSent(int $customerId, string $to = ''): void
    {
        if ($customerId < 1) {
            return;
        }
        if (self::$markSentForTests !== null) {
            (self::$markSentForTests)($customerId);

            return;
        }
        if (!class_exists('SettingsStore') || !Database::isConfigured()) {
            return;
        }
        $store = SettingsStore::get(self::SENT_KEY, ['by_id' => []]);
        $byId = is_array($store['by_id'] ?? null) ? $store['by_id'] : [];
        $byId[(string) $customerId] = [
            'at' => date('c'),
            'to' => $to,
        ];
        if (count($byId) > self::SENT_MAX) {
            $byId = array_slice($byId, -self::SENT_MAX, null, true);
        }
        SettingsStore::set(self::SENT_KEY, ['by_id' => $byId]);
    }

    /**
     * Nach erfolgreicher Live-Provision einmal Mail an contact_email.
     *
     * @param array<string, mixed> $customer
     * @param array<string, mixed> $provResult
     * @param array{skip_mail?: bool, force?: bool} $opts
     * @return array{step: string, ok: bool, detail: string, sent: bool, skipped: bool}
     */
    public static function sendAfterProvisionIfNeeded(int $customerId, array $customer, array $provResult, array $opts = []): array
    {
        $step = 'Installations-E-Mail';
        if (!empty($opts['skip_mail'])) {
            return ['step' => $step, 'ok' => true, 'detail' => 'Übersprungen (skip_mail).', 'sent' => false, 'skipped' => true];
        }
        // GEX Dry-Run: Key gesetzt und false → keine Mail (außer force)
        if (
            empty($opts['force'])
            && array_key_exists('gex_applied', $provResult)
            && empty($provResult['gex_applied'])
        ) {
            return ['step' => $step, 'ok' => true, 'detail' => 'Übersprungen (noch kein Live-Apply).', 'sent' => false, 'skipped' => true];
        }

        $to = trim((string) ($customer['contact_email'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['step' => $step, 'ok' => false, 'detail' => 'Keine gültige Kontakt-E-Mail.', 'sent' => false, 'skipped' => true];
        }

        if (empty($opts['force']) && self::wasSent($customerId)) {
            return ['step' => $step, 'ok' => true, 'detail' => 'Bereits gesendet (idempotent).', 'sent' => false, 'skipped' => true];
        }

        $installUrl = trim((string) ($provResult['install_url'] ?? ''));
        $domain = trim((string) ($provResult['domain'] ?? ($customer['domain'] ?? '')));
        if ($installUrl === '' && $domain !== '') {
            $installUrl = 'https://' . $domain . '/install.php';
        }
        if ($installUrl === '') {
            return ['step' => $step, 'ok' => false, 'detail' => 'Installationsseite fehlt.', 'sent' => false, 'skipped' => true];
        }

        $installReady = array_key_exists('install_ready', $provResult)
            ? !empty($provResult['install_ready'])
            : true;
        $instructions = is_array($provResult['dns_instructions'] ?? null)
            ? $provResult['dns_instructions']
            : null;
        $waitMessage = isset($provResult['dns_wait_message'])
            ? (string) $provResult['dns_wait_message']
            : null;

        $activateUrl = trim((string) ($provResult['activate_url'] ?? ''));
        $subject = KdvNeukundeCopy::mailSubject((string) ($customer['company_name'] ?? ''));
        $html = KdvNeukundeCopy::mailHtml([
            'company' => (string) ($customer['company_name'] ?? ''),
            'name' => (string) ($customer['contact_name'] ?? ''),
            'domain' => $domain,
            'install_url' => $installUrl,
            'activate_url' => $activateUrl,
            'login_url' => (string) ($provResult['login_url'] ?? ''),
            'install_ready' => $installReady,
            'dns_instructions' => $instructions,
            'wait_message' => $waitMessage,
            'include_guide_note' => self::installGuideAttachments() !== [],
        ]);

        try {
            self::dispatch($to, $subject, $html, self::installGuideAttachments());
            self::markSent($customerId, $to);

            return [
                'step' => $step,
                'ok' => true,
                'detail' => 'Gesendet an ' . $to,
                'sent' => true,
                'skipped' => false,
            ];
        } catch (Throwable $e) {
            return [
                'step' => $step,
                'ok' => false,
                'detail' => $e->getMessage(),
                'sent' => false,
                'skipped' => false,
            ];
        }
    }

    /**
     * @param list<array{filename: string, content: string, mime?: string}> $attachments
     */
    public static function dispatch(string $to, string $subject, string $html, array $attachments = []): void
    {
        if (self::$senderForTests !== null) {
            (self::$senderForTests)($to, $subject, $html, $attachments);

            return;
        }
        if (class_exists('MailService') && class_exists('MailSettings') && MailSettings::isConfigured()) {
            MailService::send(new MailMessage(
                subject: $subject,
                htmlBody: $html,
                to: [$to],
                attachments: $attachments,
            ));

            return;
        }
        $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n"
            . 'From: noreply@' . ($_SERVER['HTTP_HOST'] ?? 'ganz-soft.de') . "\r\n";
        if (!@mail($to, $subject, $html, $headers)) {
            throw new RuntimeException('E-Mail-Versand fehlgeschlagen.');
        }
    }

    /**
     * @return list<array{filename: string, content: string, mime?: string}>
     */
    public static function installGuideAttachments(): array
    {
        if (!defined('DG_ROOT') || !class_exists('MailMessage')) {
            return [];
        }
        $candidates = [
            DG_ROOT . '/assets/docs/CRM-Installationsanleitung-einfach.pdf',
            DG_ROOT . '/docs/CRM-Installationsanleitung-einfach.pdf',
        ];
        foreach ($candidates as $path) {
            $list = MailMessage::attachmentFromFile(
                $path,
                'CRM-Installationsanleitung.pdf',
                'application/pdf'
            );
            if ($list !== []) {
                return $list;
            }
        }

        return [];
    }
}
