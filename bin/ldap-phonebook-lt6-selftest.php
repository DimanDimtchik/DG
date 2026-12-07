#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * LT6 — CLI-Vollsync LdapPhonebookSync + Flag-Defaults (kein Live-LDAP / keine DB nötig).
 *
 * Usage: php bin/ldap-phonebook-lt6-selftest.php
 *
 * @see docs/LDAP-PHASE2-REST-PLAN.md
 * @see docs/LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require DG_ROOT . '/src/autoload.php';

function lt6_fail(string $message): never
{
    fwrite(STDERR, 'FAIL: ' . $message . "\n");
    exit(1);
}

function lt6_ok(string $message): void
{
    fwrite(STDOUT, 'OK: ' . $message . "\n");
}

/**
 * @param array{
 *   id?: int,
 *   display?: string,
 *   last?: string,
 *   phone1?: string,
 *   phone2?: string
 * } $o
 */
function lt6_contact(array $o = []): Contact
{
    return new Contact(
        (int) ($o['id'] ?? 1),
        '',
        '',
        '',
        (string) ($o['last'] ?? ''),
        (string) ($o['display'] ?? ''),
        '',
        '',
        '',
        (string) ($o['phone1'] ?? ''),
        (string) ($o['phone2'] ?? ''),
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        'DE',
        '',
        '',
        '',
        '',
        'DE',
        '',
        'dg_kunde',
        [],
        [],
        [],
        [],
        []
    );
}

// --- 1) Dateien / Autoload ---
$cliPath = DG_ROOT . '/bin/ldap-phonebook-sync.php';
if (!is_readable($cliPath)) {
    lt6_fail('bin/ldap-phonebook-sync.php missing');
}
$cliSrc = (string) file_get_contents($cliPath);
foreach (['--dry-run', '--apply', 'LdapPhonebookSync::run', 'listAllForPhonebookSync'] as $needle) {
    if (!str_contains($cliSrc, $needle)) {
        lt6_fail('CLI must contain ' . $needle);
    }
}
lt6_ok('CLI present with dry-run/apply + Sync wiring');

if (!class_exists('LdapPhonebookSync', true)) {
    lt6_fail('LdapPhonebookSync not autoloadable');
}
lt6_ok('LdapPhonebookSync autoload');

$repo = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactRepository.php');
if (!str_contains($repo, 'function listAllForPhonebookSync')) {
    lt6_fail('ContactRepository::listAllForPhonebookSync missing');
}
lt6_ok('ContactRepository listAllForPhonebookSync');

$writerSrc = (string) file_get_contents(DG_ROOT . '/src/Ldap/LdapPhonebookWriter.php');
if (!str_contains($writerSrc, 'function purgeOrphans')) {
    lt6_fail('LdapPhonebookWriter::purgeOrphans missing');
}
lt6_ok('Writer purgeOrphans');

// --- 2) Example-Config Dry-Run Vollsync ---
$example = require DG_ROOT . '/config/ldap-phonebook.local.example.php';
if (!is_array($example) || !LdapPhonebookWriter::isConfigured($example)) {
    lt6_fail('example config must be configured (host+base_dn)');
}
if (!empty($example['enabled'])) {
    lt6_fail('example must keep enabled=false');
}

$withPhone = lt6_contact([
    'id' => 42,
    'display' => 'Erika Muster',
    'last' => 'Muster',
    'phone1' => '+491701234567',
]);
$noPhone = lt6_contact([
    'id' => 9,
    'display' => 'Ohne Tel',
    'last' => 'Ohne',
]);

$dry = LdapPhonebookSync::run([$withPhone, $noPhone], $example, true);
if (($dry['dry_run'] ?? false) !== true) {
    lt6_fail('run dryRun=true must set dry_run');
}
if (($dry['totals']['contacts'] ?? 0) !== 2
    || ($dry['totals']['upsert'] ?? 0) !== 1
    || ($dry['totals']['delete'] ?? 0) !== 1
) {
    lt6_fail('dry totals mismatch: ' . json_encode($dry['totals']));
}
if (($dry['totals']['applied'] ?? -1) !== 0) {
    lt6_fail('dry-run must not apply');
}
if (($dry['orphans']['reason'] ?? '') !== 'dry_run' || !empty($dry['orphans']['scanned'])) {
    lt6_fail('orphan purge must skip on dry-run');
}
lt6_ok('dry-run: upsert+delete planned, orphans skipped, applied=0');

foreach ($dry['items'] as $item) {
    if (array_key_exists('bind_password', $item) || array_key_exists('bind_dn', $item)) {
        lt6_fail('items must not contain bind credentials');
    }
}
lt6_ok('no bind secrets in items');

// --- 3) apply + disabled → No-Op, orphans disabled ---
$appliedDisabled = LdapPhonebookSync::run([$withPhone], $example, false);
if (!empty($appliedDisabled['enabled'])) {
    lt6_fail('example must stay disabled');
}
if (($appliedDisabled['totals']['applied'] ?? -1) !== 0
    || ($appliedDisabled['totals']['skipped'] ?? 0) < 1
) {
    lt6_fail('apply+disabled must skip without apply');
}
if (($appliedDisabled['orphans']['reason'] ?? '') !== 'disabled') {
    lt6_fail('orphans must reason=disabled when apply+disabled');
}
lt6_ok('apply+disabled → contact skip + orphan disabled');

// --- 4) CLI --help ohne Bootstrap/DB ---
$helpCmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($cliPath) . ' --help';
exec($helpCmd . ' 2>&1', $helpOut, $helpCode);
$helpText = implode("\n", $helpOut);
if ($helpCode !== 0 || !str_contains($helpText, '--dry-run') || !str_contains($helpText, '--apply')) {
    lt6_fail('CLI --help failed: exit=' . $helpCode . ' out=' . $helpText);
}
lt6_ok('CLI --help exit 0');

// --- 5) Default ohne Flags = dry-run (Quelltext) ---
if (!str_contains($cliSrc, '$dryRun = !$apply')) {
    lt6_fail('CLI must default to dry-run unless --apply');
}
lt6_ok('CLI default dry-run unless --apply');

fwrite(STDOUT, "OK LT6 ldap-phonebook-lt6-selftest\n");
exit(0);
