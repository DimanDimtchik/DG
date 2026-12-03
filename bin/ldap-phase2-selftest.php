#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * LP2c — LDAP Phase-2 Offline-Selftest (kein Netz-Bind).
 *
 * Prüft: Extension-Flag, Mode-Sanitize, Example lesbar.
 * Usage: php bin/ldap-phase2-selftest.php
 *
 * @see docs/LDAP-PHASE2-REST-PLAN.md
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require DG_ROOT . '/src/autoload.php';

function lp2c_fail(string $message): never
{
    fwrite(STDERR, 'FAIL: ' . $message . "\n");
    exit(1);
}

function lp2c_ok(string $message): void
{
    fwrite(STDOUT, 'OK: ' . $message . "\n");
}

// --- 1) Extension-Flag (nur Flag, kein ldap_bind / kein readiness-Ping) ---
$ldapExt = extension_loaded('ldap');
lp2c_ok('extension_loaded(ldap)=' . ($ldapExt ? 'yes' : 'no') . ' (Flag auswertbar, Netz nicht nötig)');

$authSrc = (string) file_get_contents(DG_ROOT . '/src/Auth/LdapAuthenticator.php');
if (!str_contains($authSrc, "extension_loaded('ldap')")) {
    lp2c_fail('LdapAuthenticator must gate on extension_loaded(ldap)');
}
if (!preg_match("/'id'\\s*=>\\s*'extension'/", $authSrc)) {
    lp2c_fail('LdapAuthenticator::readiness must expose extension item id');
}
lp2c_ok('LdapAuthenticator readiness/extension gate present in source');

// --- 2) Mode-Sanitize ---
$cases = [
    'local' => 'local',
    'LOCAL' => 'local',
    ' hybrid ' => 'hybrid',
    'ldap_only' => 'ldap_only',
    'LDAP_ONLY' => 'ldap_only',
    '' => 'local',
    'weird' => 'local',
    'wordpress' => 'local',
];
foreach ($cases as $input => $expected) {
    $got = LdapSettings::sanitizeMode((string) $input);
    if ($got !== $expected) {
        lp2c_fail("sanitizeMode(" . json_encode($input) . ") expected {$expected}, got {$got}");
    }
}
lp2c_ok('LdapSettings::sanitizeMode local/hybrid/ldap_only (+ Fallback local)');

// --- 3) Example lesbar (ohne Secrets, enabled nicht true) ---
$examplePath = DG_ROOT . '/config/ldap.local.php.example';
if (!is_readable($examplePath)) {
    lp2c_fail('config/ldap.local.php.example not readable');
}
$example = require $examplePath;
if (!is_array($example)) {
    lp2c_fail('ldap.local.php.example must return array');
}
foreach (['enabled', 'host', 'base_dn', 'user_filter', 'attribute_map', 'group_role_map', 'mode'] as $key) {
    if (!array_key_exists($key, $example)) {
        lp2c_fail("example missing key {$key}");
    }
}
if ($example['enabled'] !== false) {
    lp2c_fail('example enabled must default to false (kein Live-Default)');
}
if (!is_array($example['group_role_map']) || $example['group_role_map'] === []) {
    lp2c_fail('example group_role_map must be non-empty array');
}
if (trim((string) ($example['bind_password'] ?? 'x')) !== '') {
    lp2c_fail('example bind_password must be empty (kein Secret im Example)');
}
lp2c_ok('config/ldap.local.php.example readable + Phase-2 defaults');

// Offline-Garantie: kein ldap_connect / ldap_bind / readiness-Ping in diesem Skript.
fwrite(STDOUT, "OK LP2c ldap-phase2-selftest\n");
exit(0);
