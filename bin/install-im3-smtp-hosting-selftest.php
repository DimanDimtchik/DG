<?php
declare(strict_types=1);

/**
 * IM3 — Installer SMTP hosting-neutral (kein hartes kasserver auf GEX).
 *
 *   php bin/install-im3-smtp-hosting-selftest.php
 *
 * Offline: Quelltext + InstallSmtpHosting-Probe (kein Wizard, kein SMTP-Netz).
 *
 * @see docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md IM3
 */

$root = dirname(__DIR__);
$fail = 0;

function im3_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

$installPath = $root . '/bin/install.php';
$dbClassPath = $root . '/src/Install/InstallDbHosting.php';
$smtpClassPath = $root . '/src/Install/InstallSmtpHosting.php';
$autoloadPath = $root . '/src/autoload.php';

im3_ok(is_readable($installPath), 'bin/install.php lesbar');
im3_ok(is_readable($smtpClassPath), 'src/Install/InstallSmtpHosting.php lesbar');
im3_ok(is_readable($dbClassPath), 'src/Install/InstallDbHosting.php lesbar');

$src = is_readable($installPath) ? (string) file_get_contents($installPath) : '';
$autoload = is_readable($autoloadPath) ? (string) file_get_contents($autoloadPath) : '';

im3_ok(str_contains($src, 'InstallSmtpHosting::'), 'Installer nutzt InstallSmtpHosting');
im3_ok(str_contains($src, 'smtp_later'), 'UI: E-Mail später einrichten');
im3_ok(str_contains($src, 'name="smtp_host"'), 'UI: freier SMTP-Host');
im3_ok(
    str_contains($src, 'Postfach muss') || str_contains($src, 'bereits existieren'),
    'Hinweis Postfach muss existieren'
);
im3_ok(
    !preg_match("/MailSettings::save\\(\\s*\\[[^\\]]*kasLogin\\s*\\.\\s*'\\.kasserver\\.com'/s", $src)
    && !preg_match("/'smtp_host'\\s*=>\\s*\\\$kasLogin\\s*\\.\\s*'\\.kasserver\\.com'/", $src),
    'Kein hartes kasLogin.kasserver.com in MailSettings::save'
);
im3_ok(str_contains($autoload, "'InstallSmtpHosting'"), 'Autoload: InstallSmtpHosting');
im3_ok(str_contains($autoload, "'InstallDbHosting'"), 'Autoload: InstallDbHosting');

require_once $dbClassPath;
require_once $smtpClassPath;

$sharedRoot = '/var/www/dg-crm/shared';
$sharedInst = '/var/www/dg-crm/instances/example.de';
$dShared = InstallSmtpHosting::defaults(null, true, $sharedInst, $sharedRoot);
im3_ok($dShared['smtp_host'] === '', 'Shared: Default-Host leer (kein kasserver)');
im3_ok($dShared['default_later'] === true, 'Shared: Default später möglich');
im3_ok(!str_contains($dShared['smtp_host'], 'kasserver'), 'Shared: Host enthält kein kasserver');

$fullTree = '/www/htdocs/w0217246';
$dFull = InstallSmtpHosting::defaults('w0217246', false, $fullTree, $fullTree);
im3_ok($dFull['smtp_host'] === 'w0217246.kasserver.com', 'Full-Tree: Vorschlag kasserver nur als Default');
im3_ok($dFull['default_later'] === false, 'Full-Tree: Default nicht später');

$normalizedLater = InstallSmtpHosting::normalizeWizardInput(
    ['smtp_later' => '1', 'smtp_email' => '', 'smtp_host' => ''],
    $dShared
);
im3_ok($normalizedLater['later'] === true, 'normalize: later gesetzt');
im3_ok(InstallSmtpHosting::validateWizard($normalizedLater) === [], 'validate: later ohne Pflichtfelder OK');

$normalizedNow = InstallSmtpHosting::normalizeWizardInput(
    [
        'smtp_host' => 'mail.example.test',
        'smtp_port' => '587',
        'smtp_encryption' => 'tls',
        'smtp_email' => 'info@example.test',
        'smtp_password' => 'secret',
    ],
    $dShared
);
im3_ok($normalizedNow['later'] === false, 'normalize: jetzt konfigurieren');
im3_ok(InstallSmtpHosting::validateWizard($normalizedNow) === [], 'validate: vollständige SMTP-Angaben OK');
im3_ok(
    InstallSmtpHosting::validateWizard(
        InstallSmtpHosting::normalizeWizardInput(['smtp_email' => 'a@b.c'], $dShared)
    ) !== [],
    'validate: ohne Host/Passwort Fehler'
);

$payload = InstallSmtpHosting::mailSettingsPayload($normalizedNow);
im3_ok(is_array($payload), 'mailSettingsPayload liefert Array');
im3_ok(($payload['smtp_host'] ?? '') === 'mail.example.test', 'payload Host frei');
im3_ok(!empty($payload['enabled']), 'payload enabled');
im3_ok(InstallSmtpHosting::mailSettingsPayload($normalizedLater) === null, 'payload later = null');

if ($fail > 0) {
    fwrite(STDERR, "install-im3-smtp-hosting-selftest FAIL ({$fail})\n");
    exit(1);
}

echo "install-im3-smtp-hosting-selftest OK (IM3)\n";
exit(0);
