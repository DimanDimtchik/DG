<?php
declare(strict_types=1);

/**
 * Selftest: MailboxProviderPresets inkl. DG-CRM-Mailserver-Vorlage.
 */

$root = dirname(__DIR__);
require $root . '/src/Mail/MailboxProviderPresets.php';

$fail = 0;
$ok = static function (bool $cond, string $msg) use (&$fail): void {
    if ($cond) {
        echo "OK  {$msg}\n";
        return;
    }
    $fail++;
    echo "FAIL {$msg}\n";
};

$labels = MailboxProviderPresets::labels();
$ok(isset($labels['gex_mailcow']), 'Preset gex_mailcow vorhanden');
$ok(isset($labels['gmail']), 'Preset gmail vorhanden');
$ok(isset($labels['microsoft365']), 'Preset microsoft365 vorhanden');
$ok(MailboxProviderPresets::isValid('gex_mailcow'), 'gex_mailcow isValid');

$gex = MailboxProviderPresets::connectionDefaults('gex_mailcow', 'info@example.test');
$ok($gex['imap_host'] === 'mail.ganz-soft.de', 'GEX IMAP-Host mail.ganz-soft.de');
$ok($gex['smtp_host'] === 'mail.ganz-soft.de', 'GEX SMTP-Host mail.ganz-soft.de');
$ok((int) $gex['imap_port'] === 993, 'GEX IMAP-Port 993');
$ok((int) $gex['smtp_port'] === 587, 'GEX SMTP-Port 587');
$ok((string) $gex['imap_encryption'] === 'ssl', 'GEX IMAP ssl');
$ok((string) $gex['smtp_encryption'] === 'tls', 'GEX SMTP tls');
$ok($labels['gex_mailcow'] === 'DG CRM Mailserver', 'Kundenlabel DG CRM Mailserver');
$ok(str_contains((string) $gex['note'], 'DG CRM'), 'Hinweis nennt DG CRM (kein GEX/Mailcow)');
$ok(!str_contains((string) $gex['note'], 'Mailcow') && !str_contains((string) $gex['note'], 'GEX'), 'Hinweis ohne interne Ops-Namen');

$merged = MailboxProviderPresets::mergeFormInput([
    'provider_preset' => 'gex_mailcow',
    'email_address' => 'probe@example.test',
    'imap_host' => '',
    'smtp_host' => '',
    'imap_username' => '',
    'smtp_username' => '',
    'imap_password' => 'x',
    'smtp_password' => 'x',
]);
$ok($merged['provider_preset'] === 'gex_mailcow', 'mergeFormInput behält gex_mailcow');
$ok($merged['imap_host'] === 'mail.ganz-soft.de', 'mergeFormInput füllt IMAP-Host');
$ok($merged['smtp_host'] === 'mail.ganz-soft.de', 'mergeFormInput füllt SMTP-Host');
$ok($merged['imap_username'] === 'probe@example.test', 'mergeFormInput setzt IMAP-User = E-Mail');
$ok($merged['smtp_username'] === 'probe@example.test', 'mergeFormInput setzt SMTP-User = E-Mail');

$client = MailboxProviderPresets::clientTemplates();
$ok(isset($client['gex_mailcow']['imap_host']), 'clientTemplates enthält gex_mailcow');
$ok($client['gex_mailcow']['imap_host'] === 'mail.ganz-soft.de', 'clientTemplates IMAP-Host');

$groups = MailboxProviderPresets::groupedLabels();
$ok(isset($groups['hosting_de']['gex_mailcow']), 'gex_mailcow in Gruppe hosting_de');

if ($fail > 0) {
    fwrite(STDERR, "mailbox-provider-presets-selftest: {$fail} Fehler\n");
    exit(1);
}

echo "mailbox-provider-presets-selftest: OK\n";
exit(0);
