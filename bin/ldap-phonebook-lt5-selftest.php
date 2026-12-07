#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * LT5 — Kontakt-Hook → LdapPhonebookWriter (No-Op ohne enabled; kein Live-LDAP nötig).
 *
 * Usage: php bin/ldap-phonebook-lt5-selftest.php
 *
 * @see docs/LDAP-PHASE2-REST-PLAN.md
 * @see docs/LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require DG_ROOT . '/src/autoload.php';

function lt5_fail(string $message): never
{
    fwrite(STDERR, 'FAIL: ' . $message . "\n");
    exit(1);
}

function lt5_ok(string $message): void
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
function lt5_contact(array $o = []): Contact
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

// --- 1) Repository verdrahtet Hook ---
$repo = file_get_contents(DG_ROOT . '/src/Contact/ContactRepository.php');
if ($repo === false || !str_contains($repo, 'LdapPhonebookContactHook::afterSave')) {
    lt5_fail('ContactRepository::save must call LdapPhonebookContactHook::afterSave');
}
if (!str_contains($repo, 'LdapPhonebookContactHook::afterDelete')) {
    lt5_fail('ContactRepository::delete must call LdapPhonebookContactHook::afterDelete');
}
lt5_ok('ContactRepository wires afterSave + afterDelete');

// --- 2) Autoload ---
if (!class_exists('LdapPhonebookContactHook', true)) {
    lt5_fail('LdapPhonebookContactHook not autoloadable');
}
lt5_ok('LdapPhonebookContactHook autoload');

$example = require DG_ROOT . '/config/ldap-phonebook.local.example.php';
if (!is_array($example)) {
    lt5_fail('example config must be array');
}

$withPhone = lt5_contact([
    'id' => 42,
    'display' => 'Erika Muster',
    'last' => 'Muster',
    'phone1' => '+491701234567',
]);
$noPhone = lt5_contact([
    'id' => 9,
    'display' => 'Ohne',
    'last' => 'Ohne',
]);

// --- 3) sync disabled → No-Op ---
$noop = LdapPhonebookWriter::sync($withPhone, $example, false);
if (($noop['applied'] ?? true) !== false || ($noop['reason'] ?? '') !== 'disabled') {
    lt5_fail('disabled sync must no-op reason=disabled');
}
if (($noop['action'] ?? '') !== LdapPhonebookWriter::ACTION_UPSERT) {
    lt5_fail('disabled upsert plan action mismatch');
}
lt5_ok('sync dryRun=false + disabled → no-op upsert plan');

$noopDel = LdapPhonebookWriter::sync($noPhone, $example, false);
if (($noopDel['action'] ?? '') !== LdapPhonebookWriter::ACTION_DELETE) {
    lt5_fail('no phone must plan delete even when disabled');
}
lt5_ok('no phone → delete plan (disabled no-op)');

// --- 4) forceDelete ---
$forced = LdapPhonebookWriter::dryRunSync($withPhone, $example, true);
if (($forced['action'] ?? '') !== LdapPhonebookWriter::ACTION_DELETE) {
    lt5_fail('forceDelete must plan delete despite phone');
}
if (isset($forced['attributes'])) {
    lt5_fail('forceDelete must omit attributes');
}
lt5_ok('forceDelete → delete plan');

// --- 5) Hook never throws; without local config → not_configured ---
// Ensure no live local.php in this checkout for the test
$localPath = DG_ROOT . '/config/ldap-phonebook.local.php';
if (is_file($localPath)) {
    lt5_fail('Selftest expects no config/ldap-phonebook.local.php in repo checkout');
}
$hookSave = LdapPhonebookContactHook::afterSave($withPhone);
if (($hookSave['reason'] ?? '') !== 'not_configured' || !empty($hookSave['applied'])) {
    lt5_fail('afterSave without local.php must skip not_configured, got ' . json_encode($hookSave));
}
$hookDel = LdapPhonebookContactHook::afterDelete($withPhone);
if (($hookDel['reason'] ?? '') !== 'not_configured' || ($hookDel['action'] ?? '') !== LdapPhonebookWriter::ACTION_DELETE) {
    lt5_fail('afterDelete without local.php must skip + force delete action');
}
lt5_ok('Hook afterSave/afterDelete no-op without local.php');

// --- 6) enabled + missing extension → skip (kein Crash) ---
$enabled = $example;
$enabled['enabled'] = true;
$live = LdapPhonebookWriter::sync($withPhone, $enabled, false);
if (extension_loaded('ldap')) {
    // Ohne erreichbaren Host: connect_failed oder apply_failed — aber kein Throw
    if (($live['dry_run'] ?? true) !== false) {
        lt5_fail('enabled apply path must set dry_run=false');
    }
    if (!empty($live['applied'])) {
        lt5_fail('enabled against placeholder host must not claim applied');
    }
    $reason = (string) ($live['reason'] ?? '');
    if (!in_array($reason, ['connect_failed', 'apply_failed', 'ldap_extension_missing'], true)) {
        lt5_fail('unexpected enabled-apply reason: ' . $reason);
    }
    lt5_ok('enabled + unreachable host → graceful failure (' . $reason . ')');
} else {
    if (($live['reason'] ?? '') !== 'ldap_extension_missing' || !empty($live['applied'])) {
        lt5_fail('without php-ldap enabled apply must skip ldap_extension_missing');
    }
    lt5_ok('enabled without php-ldap → ldap_extension_missing');
}

// --- 7) Secrets nicht in Ergebnis ---
foreach ([$noop, $live, $hookSave] as $row) {
    if (array_key_exists('bind_password', $row) || array_key_exists('bind_dn', $row)) {
        lt5_fail('results must not contain bind credentials');
    }
}
lt5_ok('no bind secrets in results');

fwrite(STDOUT, "OK LT5 ldap-phonebook-lt5-selftest\n");
exit(0);
