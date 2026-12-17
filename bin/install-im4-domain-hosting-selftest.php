<?php
declare(strict_types=1);

/**
 * IM4 — Domain-Interview-Texte hosting-neutral (All-Inkl nur bei Erkennung).
 *
 *   php bin/install-im4-domain-hosting-selftest.php
 *
 * Offline: Quelltext + DomainMigrationService-Probe (kein DNS-Netz nötig).
 *
 * @see docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md IM4
 */

$root = dirname(__DIR__);
$fail = 0;

function im4_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

function im4_steps_blob(array $steps): string
{
    $parts = [];
    foreach ($steps as $s) {
        $parts[] = (string) ($s['title'] ?? '') . ' ' . (string) ($s['description'] ?? '');
    }
    return implode("\n", $parts);
}

$installPath = $root . '/bin/install.php';
$servicePath = $root . '/src/Migration/DomainMigrationService.php';

im4_ok(is_readable($installPath), 'bin/install.php lesbar');
im4_ok(is_readable($servicePath), 'src/Migration/DomainMigrationService.php lesbar');

$src = is_readable($installPath) ? (string) file_get_contents($installPath) : '';
$svcSrc = is_readable($servicePath) ? (string) file_get_contents($servicePath) : '';

im4_ok(str_contains($src, 'DomainMigrationService::domainMigrationSteps'), 'Installer ruft domainMigrationSteps');
im4_ok(str_contains($src, 'DomainMigrationService::emailMigrationSteps'), 'Installer ruft emailMigrationSteps');
im4_ok(str_contains($src, 'DomainMigrationService::isAllInklProvider'), 'Installer nutzt isAllInklProvider');
im4_ok(str_contains($src, 'Domain zum neuen Hosting transferieren'), 'UI: Transfer hosting-neutral');
im4_ok(str_contains($src, 'DNS/Nameserver'), 'UI: DNS-Alternative genannt');
im4_ok(
    !str_contains($svcSrc, 'Domain bei All-Inkl bestellen')
    && !str_contains($svcSrc, 'All-Inkl Nameserver'),
    'Service: keine pauschalen All-Inkl-Bestell-/NS-Texte'
);

require_once $servicePath;

im4_ok(DomainMigrationService::isAllInklProvider('All-Inkl') === true, 'isAllInklProvider All-Inkl');
im4_ok(DomainMigrationService::isAllInklProvider('Strato') === false, 'isAllInklProvider Strato false');
im4_ok(DomainMigrationService::isAllInklProvider('unbekannt') === false, 'isAllInklProvider unbekannt false');

$neutralDns = im4_steps_blob(DomainMigrationService::domainMigrationSteps('Strato', false));
im4_ok(!str_contains($neutralDns, 'All-Inkl'), 'DNS-Schritte Strato ohne All-Inkl');
im4_ok(!str_contains($neutralDns, 'kasserver'), 'DNS-Schritte Strato ohne kasserver');
im4_ok(str_contains($neutralDns, 'DNS'), 'DNS-Schritte nennen DNS');

$neutralTransfer = im4_steps_blob(DomainMigrationService::domainMigrationSteps('IONOS (1&1)', true));
im4_ok(!str_contains($neutralTransfer, 'All-Inkl'), 'Transfer-Schritte IONOS ohne All-Inkl');
im4_ok(!str_contains($neutralTransfer, 'kasserver'), 'Transfer-Schritte IONOS ohne kasserver');
im4_ok(str_contains($neutralTransfer, 'Auth-Code') || str_contains($neutralTransfer, 'transfer'), 'Transfer erwähnt Auth/Transfer');

$unknownDns = im4_steps_blob(DomainMigrationService::domainMigrationSteps('unbekannt', false));
im4_ok(!str_contains($unknownDns, 'All-Inkl'), 'unbekannt: Domain-Schritte ohne All-Inkl');
im4_ok(!str_contains($unknownDns, 'kasserver'), 'unbekannt: Domain-Schritte ohne kasserver');

$allInklDomain = im4_steps_blob(DomainMigrationService::domainMigrationSteps('All-Inkl', true));
im4_ok(str_contains($allInklDomain, 'All-Inkl'), 'All-Inkl erkannt: Domain-Text nennt All-Inkl');
im4_ok(str_contains($allInklDomain, 'kein Transfer') || str_contains($allInklDomain, 'nicht nötig'), 'All-Inkl: kein Transfer nötig');

$neutralMail = im4_steps_blob(DomainMigrationService::emailMigrationSteps(true, 'Strato'));
im4_ok(!str_contains($neutralMail, 'All-Inkl'), 'E-Mail Strato ohne All-Inkl');
im4_ok(!str_contains($neutralMail, 'kasserver'), 'E-Mail Strato ohne kasserver');

$allInklMail = im4_steps_blob(DomainMigrationService::emailMigrationSteps(true, 'All-Inkl'));
im4_ok(str_contains($allInklMail, 'All-Inkl'), 'E-Mail All-Inkl nennt All-Inkl');
im4_ok(str_contains($allInklMail, 'kasserver'), 'E-Mail All-Inkl nennt kasserver');

$newMailNeutral = im4_steps_blob(DomainMigrationService::emailMigrationSteps(false, ''));
im4_ok(!str_contains($newMailNeutral, 'All-Inkl'), 'Neue Mail ohne Provider: ohne All-Inkl');
im4_ok(!str_contains($newMailNeutral, 'KAS-API'), 'Neue Mail ohne Provider: ohne KAS-API');

if ($fail > 0) {
    fwrite(STDERR, "install-im4-domain-hosting-selftest FAIL ({$fail})\n");
    exit(1);
}

echo "install-im4-domain-hosting-selftest OK (IM4)\n";
exit(0);
