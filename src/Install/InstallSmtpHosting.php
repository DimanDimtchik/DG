<?php
declare(strict_types=1);

/**
 * SMTP-Defaults für den Installer (hosting-neutral).
 *
 * Shared Core (GEX): kein All-Inkl-SMTP-Zwang; Host frei / später möglich.
 * Full-Tree: optionaler Vorschlag {kasLogin}.kasserver.com — nie hart erzwungen.
 */
final class InstallSmtpHosting
{
    /**
     * @return array{
     *   smtp_host: string,
     *   smtp_port: int,
     *   smtp_encryption: string,
     *   default_later: bool,
     *   host_placeholder: string
     * }
     */
    public static function defaults(
        ?string $kasLogin = null,
        ?bool $sharedCore = null,
        ?string $instanceRoot = null,
        ?string $codeRoot = null
    ): array {
        $shared = $sharedCore ?? InstallDbHosting::isSharedCore($instanceRoot, $codeRoot);
        $login = trim((string) $kasLogin);

        if ($shared) {
            return [
                'smtp_host' => '',
                'smtp_port' => 587,
                'smtp_encryption' => 'tls',
                'default_later' => true,
                'host_placeholder' => 'z. B. mail.ihre-domain.de',
            ];
        }

        $suggested = $login !== '' ? ($login . '.kasserver.com') : '';

        return [
            'smtp_host' => $suggested,
            'smtp_port' => 465,
            'smtp_encryption' => 'ssl',
            'default_later' => false,
            'host_placeholder' => $suggested !== ''
                ? $suggested
                : 'z. B. mail.ihre-domain.de',
        ];
    }

    /**
     * Normalisiert Wizard-/POST-SMTP für Speichern.
     *
     * @param array<string, mixed> $input
     * @return array{
     *   later: bool,
     *   host: string,
     *   port: int,
     *   encryption: string,
     *   email: string,
     *   password: string
     * }
     */
    public static function normalizeWizardInput(array $input, array $defaults): array
    {
        $later = !empty($input['later']) || !empty($input['smtp_later']);
        $host = trim((string) ($input['host'] ?? $input['smtp_host'] ?? ''));
        $email = trim((string) ($input['email'] ?? $input['smtp_email'] ?? ''));
        $password = (string) ($input['password'] ?? $input['smtp_password'] ?? '');
        $port = (int) ($input['port'] ?? $input['smtp_port'] ?? ($defaults['smtp_port'] ?? 587));
        $encryption = trim((string) ($input['encryption'] ?? $input['smtp_encryption'] ?? ($defaults['smtp_encryption'] ?? 'tls')));
        if (!in_array($encryption, ['', 'tls', 'ssl'], true)) {
            $encryption = (string) ($defaults['smtp_encryption'] ?? 'tls');
        }
        $port = max(1, min(65535, $port > 0 ? $port : (int) ($defaults['smtp_port'] ?? 587)));

        return [
            'later' => $later,
            'host' => $host,
            'port' => $port,
            'encryption' => $encryption,
            'email' => $email,
            'password' => $password,
        ];
    }

    /**
     * Validierungsfehler für Schritt 1 (leer = OK).
     *
     * @param array{later: bool, host: string, port: int, encryption: string, email: string, password: string} $smtp
     * @return list<string>
     */
    public static function validateWizard(array $smtp): array
    {
        if (!empty($smtp['later'])) {
            return [];
        }

        $errors = [];
        if ($smtp['host'] === '') {
            $errors[] = 'SMTP-Host ist erforderlich (oder „E-Mail später einrichten“ wählen).';
        }
        if ($smtp['email'] === '') {
            $errors[] = 'Absender-E-Mail ist erforderlich (oder „E-Mail später einrichten“ wählen).';
        }
        if (trim((string) $smtp['password']) === '') {
            $errors[] = 'E-Mail-Passwort ist erforderlich (oder „E-Mail später einrichten“ wählen).';
        }

        return $errors;
    }

    /**
     * Payload für MailSettings::save — null wenn übersprungen / unvollständig.
     *
     * @param array{later?: bool, host?: string, port?: int, encryption?: string, email?: string, password?: string} $smtp
     * @return array<string, mixed>|null
     */
    public static function mailSettingsPayload(array $smtp): ?array
    {
        if (!empty($smtp['later'])) {
            return null;
        }

        $host = trim((string) ($smtp['host'] ?? ''));
        $email = trim((string) ($smtp['email'] ?? ''));
        $password = (string) ($smtp['password'] ?? '');
        if ($host === '' || $email === '') {
            return null;
        }

        $encryption = trim((string) ($smtp['encryption'] ?? 'tls'));
        if (!in_array($encryption, ['', 'tls', 'ssl'], true)) {
            $encryption = 'tls';
        }

        return [
            'enabled' => true,
            'smtp_host' => $host,
            'smtp_port' => max(1, min(65535, (int) ($smtp['port'] ?? 587))),
            'smtp_encryption' => $encryption,
            'smtp_username' => $email,
            'smtp_password' => $password,
        ];
    }
}
