#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * LT4 — ldap-phonebook.local.example.php + LdapPhonebookWriter Dry-Run (kein Netz-Bind).
 *
 * Usage: php bin/ldap-phonebook-lt4-selftest.php
 *
 * @see docs/LDAP-PHASE2-REST-PLAN.md
 * @see docs/LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require DG_ROOT . '/src/autoload.php';

function lt4_fail(string $message): never
{
    fwrite(STDERR, 'FAIL: ' . $message . "\n");
    exit(1);
}

function lt4_ok(string $message): void
{
    fwrite(STDOUT, 'OK: ' . $message . "\n");
}

/**
 * @param array{
 *   id?: int,
 *   login?: string,
 *   salutation?: string,
 *   first?: string,
 *   last?: string,
 *   display?: string,
 *   company?: string,
 *   email?: string,
 *   email2?: string,
 *   phone1?: string,
 *   phone2?: string
 * } $o
 */
function lt4_contact(array $o = []): Contact
{
    return new Contact(
        (int) ($o['id'] ?? 1),
        (string) ($o['login'] ?? ''),
        (string) ($o['salutation'] ?? ''),
        (string) ($o['first'] ?? ''),
        (string) ($o['last'] ?? ''),
        (string) ($o['display'] ?? ''),
        (string) ($o['company'] ?? ''),
        (string) ($o['email'] ?? ''),
        (string) ($o['email2'] ?? ''),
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

function lt4_attr(array $attributes, string $name): ?string
{
    if (!isset($attributes[$name]) || !is_array($attributes[$name]) || $attributes[$name] === []) {
        return null;
    }

    return (string) $attributes[$name][0];
}

// --- 1) Example-Config ---
$examplePath = DG_ROOT . '/config/ldap-phonebook.local.example.php';
if (!is_readable($examplePath)) {
    lt4_fail('config/ldap-phonebook.local.example.php not readable');
}
$example = require $examplePath;
if (!is_array($example)) {
    lt4_fail('example must return array');
}
foreach (['enabled', 'host', 'port', 'use_tls', 'use_ssl', 'timeout_seconds', 'bind_dn', 'bind_password', 'base_dn'] as $key) {
    if (!array_key_exists($key, $example)) {
        lt4_fail('example missing key: ' . $key);
    }
}
if (!empty($example['enabled'])) {
    lt4_fail('example enabled must default to false');
}
if (trim((string) $example['bind_password']) !== '') {
    lt4_fail('example must not ship a bind_password secret');
}
if (!str_contains((string) $example['base_dn'], 'example')) {
    lt4_fail('example base_dn must stay placeholder (no tenant host)');
}
if (array_key_exists('mode', $example) || array_key_exists('user_filter', $example)) {
    lt4_fail('phonebook example must not reuse auth keys (mode/user_filter)');
}
lt4_ok('ldap-phonebook.local.example.php keys + defaults');

// --- 2) Dry-Run Upsert (Erika) ---
$config = $example;
$erika = lt4_contact([
    'id' => 42,
    'first' => 'Erika',
    'last' => 'Muster',
    'display' => 'Erika Muster',
    'company' => 'Beispiel GmbH',
    'email' => 'erika@example.com',
    'phone1' => '+491701234567',
    'phone2' => '+493012345678',
]);
$plan = LdapPhonebookWriter::dryRunSync($erika, $config);
if ($plan['dry_run'] !== true) {
    lt4_fail('dry_run flag must be true');
}
if ($plan['action'] !== LdapPhonebookWriter::ACTION_UPSERT) {
    lt4_fail('Erika must plan upsert');
}
if ($plan['dn'] !== 'employeeNumber=42,ou=phonebook,dc=example,dc=local') {
    lt4_fail('Erika DN mismatch: ' . $plan['dn']);
}
if (!isset($plan['attributes']) || lt4_attr($plan['attributes'], 'telephoneNumber') !== '+491701234567') {
    lt4_fail('upsert plan must include attributes');
}
if ($plan['enabled'] !== false || $plan['would_write'] !== false) {
    lt4_fail('disabled config must not would_write');
}
if (array_key_exists('bind_password', $plan) || array_key_exists('bind_dn', $plan)) {
    lt4_fail('dry-run result must not leak bind credentials');
}
lt4_ok('Dry-Run upsert Erika (disabled → would_write=false)');

// --- 3) enabled + would_write ---
$configOn = $config;
$configOn['enabled'] = true;
$planOn = LdapPhonebookWriter::dryRunSync($erika, $configOn);
if ($planOn['enabled'] !== true || $planOn['would_write'] !== true) {
    lt4_fail('enabled config must would_write in dry-run plan');
}
if ($planOn['dry_run'] !== true) {
    lt4_fail('even enabled stays dry_run in LT4');
}
lt4_ok('enabled config → would_write=true, still dry_run');

// --- 4) Dry-Run Delete (keine Nummer) ---
$noPhone = lt4_contact([
    'id' => 9,
    'display' => 'Ohne Telefon',
    'last' => 'Ohne',
]);
$del = LdapPhonebookWriter::dryRunSync($noPhone, $config);
if ($del['action'] !== LdapPhonebookWriter::ACTION_DELETE) {
    lt4_fail('no phone must plan delete');
}
if ($del['dn'] !== 'employeeNumber=9,ou=phonebook,dc=example,dc=local') {
    lt4_fail('delete DN mismatch');
}
if (isset($del['attributes'])) {
    lt4_fail('delete plan must omit attributes');
}
lt4_ok('Dry-Run delete without phone');

// --- 5) Guards ---
try {
    LdapPhonebookWriter::dryRunSync($erika, ['base_dn' => '  ']);
    lt4_fail('empty base_dn must throw');
} catch (InvalidArgumentException) {
    // expected
}
// LT5+: dryRun=false + disabled → No-Op (kein Throw); Live nur bei enabled
$noop = LdapPhonebookWriter::sync($erika, $config, false);
if (($noop['applied'] ?? true) !== false || ($noop['reason'] ?? '') !== 'disabled') {
    lt4_fail('disabled config + dryRun=false must no-op with reason=disabled');
}
$redacted = LdapPhonebookWriter::redactConfig([
    'bind_dn' => 'cn=writer,dc=example,dc=local',
    'bind_password' => 'secret-value',
    'host' => 'ldap.example.internal',
]);
if (($redacted['bind_password'] ?? null) !== '***') {
    lt4_fail('redactConfig must mask bind_password');
}
if (($redacted['bind_dn'] ?? '') !== 'cn=writer,dc=example,dc=local') {
    lt4_fail('redactConfig must keep bind_dn visible (not secret)');
}
lt4_ok('Guards: empty base_dn · disabled no-op · redactConfig');

// --- 6) Helpers ---
if (!LdapPhonebookWriter::isConfigured($config)) {
    lt4_fail('example config must beConfigured');
}
if (LdapPhonebookWriter::isEnabled($config)) {
    lt4_fail('example enabled=false must not isEnabled');
}
if (LdapPhonebookWriter::isConfigured(['host' => '', 'base_dn' => 'dc=x'])) {
    lt4_fail('empty host must not beConfigured');
}
lt4_ok('isConfigured / isEnabled helpers');

// Offline-Garantie: dieses Skript ruft kein ldap_connect / ldap_bind auf.
fwrite(STDOUT, "OK LT4 ldap-phonebook-lt4-selftest\n");
exit(0);
