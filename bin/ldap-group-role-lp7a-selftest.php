#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * LP7a — group_role_map → CRM-Rolle (offline, ohne Netz-Bind).
 *
 * Usage: php bin/ldap-group-role-lp7a-selftest.php
 *
 * @see docs/LDAP-PHASE2-REST-PLAN.md
 */

require dirname(__DIR__) . '/src/autoload.php';

function lp7a_fail(string $message): never
{
    fwrite(STDERR, 'FAIL: ' . $message . "\n");
    exit(1);
}

function lp7a_map(array $entry, array $config): array
{
    $ref = new ReflectionClass(LdapAuthenticator::class);
    $method = $ref->getMethod('mapEntryToProfile');
    $method->setAccessible(true);

    /** @var array{username: string, email: string, display_name: string, external_id: string, role: string, employee_active: bool} $profile */
    $profile = $method->invoke(null, $entry, $config);

    return $profile;
}

$config = [
    'attribute_map' => [
        'username' => 'uid',
        'email' => 'mail',
        'display_name' => 'cn',
        'external_id' => 'entryUUID',
    ],
    'group_role_map' => [
        'crm-admins' => 'administrator',
        'crm-staff' => 'dg_eigenmitarbeiter',
        'crm-customers' => 'not-a-role',
    ],
    'default_role' => 'dg_eigenmitarbeiter',
    'default_employee_active' => true,
];

$admin = lp7a_map([
    'dn' => 'uid=adminuser,ou=people,dc=example,dc=internal',
    'uid' => ['count' => 1, 0 => 'adminuser'],
    'mail' => ['count' => 1, 0 => 'admin@example.invalid'],
    'cn' => ['count' => 1, 0 => 'Admin User'],
    'memberof' => [
        'count' => 1,
        0 => 'cn=crm-admins,ou=groups,dc=example,dc=internal',
    ],
], $config);
if (($admin['role'] ?? '') !== 'administrator') {
    lp7a_fail('crm-admins must map to administrator, got ' . ($admin['role'] ?? ''));
}

$staff = lp7a_map([
    'dn' => 'uid=staffuser,ou=people,dc=example,dc=internal',
    'uid' => ['count' => 1, 0 => 'staffuser'],
    'mail' => ['count' => 1, 0 => 'staff@example.invalid'],
    'cn' => ['count' => 1, 0 => 'Staff User'],
    'memberof' => [
        'count' => 1,
        0 => 'CN=crm-staff,OU=groups,DC=example,DC=internal',
    ],
], $config);
if (($staff['role'] ?? '') !== 'dg_eigenmitarbeiter') {
    lp7a_fail('crm-staff must map to dg_eigenmitarbeiter, got ' . ($staff['role'] ?? ''));
}

$plain = lp7a_map([
    'dn' => 'uid=plainuser,ou=people,dc=example,dc=internal',
    'uid' => ['count' => 1, 0 => 'plainuser'],
    'mail' => ['count' => 1, 0 => 'plain@example.invalid'],
    'cn' => ['count' => 1, 0 => 'Plain User'],
], $config);
if (($plain['role'] ?? '') !== 'dg_eigenmitarbeiter') {
    lp7a_fail('no group must fall back to default_role, got ' . ($plain['role'] ?? ''));
}

$invalid = lp7a_map([
    'dn' => 'uid=badmap,ou=people,dc=example,dc=internal',
    'uid' => ['count' => 1, 0 => 'badmap'],
    'mail' => ['count' => 1, 0 => 'badmap@example.invalid'],
    'cn' => ['count' => 1, 0 => 'Bad Map'],
    'memberof' => [
        'count' => 1,
        0 => 'cn=crm-customers,ou=groups,dc=example,dc=internal',
    ],
], $config);
if (($invalid['role'] ?? '') !== 'dg_eigenmitarbeiter') {
    lp7a_fail('invalid mapped role must fall back to default_role, got ' . ($invalid['role'] ?? ''));
}

$alias = lp7a_map([
    'dn' => 'uid=aliasadmin,ou=people,dc=example,dc=internal',
    'uid' => ['count' => 1, 0 => 'aliasadmin'],
    'mail' => ['count' => 1, 0 => 'alias@example.invalid'],
    'cn' => ['count' => 1, 0 => 'Alias Admin'],
    'memberof' => [
        'count' => 1,
        0 => 'cn=crm-admins,ou=groups,dc=example,dc=internal',
    ],
], array_merge($config, [
    'group_role_map' => [
        'crm-admins' => 'admin',
    ],
]));
if (($alias['role'] ?? '') !== 'administrator') {
    lp7a_fail('CrmRole alias admin must normalize to administrator, got ' . ($alias['role'] ?? ''));
}

$example = require dirname(__DIR__) . '/config/ldap.local.php.example';
if (!is_array($example['group_role_map'] ?? null) || $example['group_role_map'] === []) {
    lp7a_fail('ldap.local.php.example must define group_role_map');
}
foreach ($example['group_role_map'] as $group => $role) {
    $normalized = CrmRole::normalize((string) $role);
    if (!CrmRole::isValid($normalized)) {
        lp7a_fail('example map role invalid for group ' . $group);
    }
}

fwrite(STDOUT, "OK LP7a group_role_map → CRM-Rolle selftest\n");
exit(0);
