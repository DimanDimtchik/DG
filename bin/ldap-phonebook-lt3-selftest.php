#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * LT3 — ContactToLdapMapper Offline-Selftest (kein Netz-Bind).
 *
 * Usage: php bin/ldap-phonebook-lt3-selftest.php
 *
 * @see docs/LDAP-PHASE2-REST-PLAN.md
 * @see docs/LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require DG_ROOT . '/src/autoload.php';

function lt3_fail(string $message): never
{
    fwrite(STDERR, 'FAIL: ' . $message . "\n");
    exit(1);
}

function lt3_ok(string $message): void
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
function lt3_contact(array $o = []): Contact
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

function lt3_attr(array $attributes, string $name): ?string
{
    if (!isset($attributes[$name]) || !is_array($attributes[$name]) || $attributes[$name] === []) {
        return null;
    }

    return (string) $attributes[$name][0];
}

$baseDn = 'dc=example,dc=local';

// --- 1) Person mit phone_1 + phone_2 (Spec-Beispiel Erika) ---
$erika = lt3_contact([
    'id' => 42,
    'first' => 'Erika',
    'last' => 'Muster',
    'display' => 'Erika Muster',
    'company' => 'Beispiel GmbH',
    'email' => 'erika@example.com',
    'email2' => 'ignored@example.com',
    'phone1' => '+491701234567',
    'phone2' => '+493012345678',
]);
if (ContactToLdapMapper::syncAction($erika) !== ContactToLdapMapper::ACTION_UPSERT) {
    lt3_fail('Erika must be upsert');
}
$mapped = ContactToLdapMapper::mapForUpsert($erika, $baseDn);
if ($mapped === null) {
    lt3_fail('Erika mapForUpsert must not be null');
}
if ($mapped['dn'] !== 'employeeNumber=42,ou=phonebook,dc=example,dc=local') {
    lt3_fail('Erika DN mismatch: ' . $mapped['dn']);
}
$a = $mapped['attributes'];
if (($a['objectClass'] ?? null) !== ContactToLdapMapper::OBJECT_CLASSES) {
    lt3_fail('objectClass set mismatch');
}
if (lt3_attr($a, 'employeeNumber') !== '42') {
    lt3_fail('employeeNumber must be 42');
}
if (lt3_attr($a, 'cn') !== 'Erika Muster' || lt3_attr($a, 'displayName') !== 'Erika Muster') {
    lt3_fail('cn/displayName must be Erika Muster');
}
if (lt3_attr($a, 'sn') !== 'Muster' || lt3_attr($a, 'givenName') !== 'Erika') {
    lt3_fail('sn/givenName mismatch');
}
if (lt3_attr($a, 'telephoneNumber') !== '+491701234567' || lt3_attr($a, 'mobile') !== '+493012345678') {
    lt3_fail('telephoneNumber/mobile mismatch');
}
if (lt3_attr($a, 'mail') !== 'erika@example.com') {
    lt3_fail('mail must be primary email only');
}
if (lt3_attr($a, 'o') !== 'Beispiel GmbH') {
    lt3_fail('o must be company_name');
}
if (array_key_exists('ou', $a)) {
    lt3_fail('ou must be omitted in v1');
}
lt3_ok('Person phone_1+phone_2 → upsert attributes (Erika)');

// --- 2) Firma nur phone_2 → telephoneNumber, kein mobile ---
$firma = lt3_contact([
    'id' => 7,
    'salutation' => 'Firma',
    'company' => 'Beispiel GmbH',
    'email' => 'info@example.com',
    'phone2' => '+493012345678',
]);
$mappedFirma = ContactToLdapMapper::mapForUpsert($firma, $baseDn);
if ($mappedFirma === null) {
    lt3_fail('Firma mapForUpsert must not be null');
}
if ($mappedFirma['dn'] !== 'employeeNumber=7,ou=phonebook,dc=example,dc=local') {
    lt3_fail('Firma DN mismatch');
}
$fa = $mappedFirma['attributes'];
if (lt3_attr($fa, 'cn') !== 'Beispiel GmbH' || lt3_attr($fa, 'sn') !== 'Beispiel GmbH') {
    lt3_fail('Firma cn/sn must be company_name');
}
if (lt3_attr($fa, 'telephoneNumber') !== '+493012345678') {
    lt3_fail('only phone_2 must map to telephoneNumber');
}
if (array_key_exists('mobile', $fa)) {
    lt3_fail('mobile must be omitted when only phone_2');
}
if (array_key_exists('givenName', $fa)) {
    lt3_fail('Firma without first_name must omit givenName');
}
lt3_ok('Firma only phone_2 → telephoneNumber, no mobile');

// --- 3) Keine Rufnummer → delete / null map ---
$noPhone = lt3_contact([
    'id' => 9,
    'display' => 'Ohne Telefon',
    'last' => 'Ohne',
]);
if (ContactToLdapMapper::isSyncEligible($noPhone)) {
    lt3_fail('no phone must not be sync-eligible');
}
if (ContactToLdapMapper::syncAction($noPhone) !== ContactToLdapMapper::ACTION_DELETE) {
    lt3_fail('no phone must be delete');
}
if (ContactToLdapMapper::mapForUpsert($noPhone, $baseDn) !== null) {
    lt3_fail('no phone mapForUpsert must be null');
}
lt3_ok('No phone → delete / map null (T3)');

// --- 4) cn-Fallbacks + sn Punkt ---
$fallback = lt3_contact([
    'id' => 99,
    'phone1' => '+49111',
]);
if (ContactToLdapMapper::displayNameForLdap($fallback) !== 'Kontakt 99') {
    lt3_fail('empty names must fallback to Kontakt {id}');
}
if (ContactToLdapMapper::surnameForLdap($fallback) !== '.') {
    lt3_fail('empty sn must be single dot');
}
$mappedFb = ContactToLdapMapper::mapForUpsert($fallback, $baseDn);
if ($mappedFb === null || lt3_attr($mappedFb['attributes'], 'cn') !== 'Kontakt 99') {
    lt3_fail('fallback cn not applied in attributes');
}
lt3_ok('cn Fallback Kontakt {id} · sn = .');

$spaces = lt3_contact([
    'id' => 5,
    'display' => "  Anna   ß  ",
    'last' => '  Müller  ',
    'phone1' => ' +49123 ',
]);
if (ContactToLdapMapper::displayNameForLdap($spaces) !== 'Anna ß') {
    lt3_fail('displayName must collapse spaces, keep umlauts/ß');
}
$mappedSpaces = ContactToLdapMapper::mapForUpsert($spaces, $baseDn);
if ($mappedSpaces === null || lt3_attr($mappedSpaces['attributes'], 'telephoneNumber') !== '+49123') {
    lt3_fail('phone trim must keep stored value after trim');
}
if (lt3_attr($mappedSpaces['attributes'], 'sn') !== 'Müller') {
    lt3_fail('sn must keep umlaut');
}
lt3_ok('Whitespace collapse + Unicode preserved');

// --- 5) DN-Escape-Hilfe ---
if (ContactToLdapMapper::escapeDnValue('42') !== '42') {
    lt3_fail('digits need no escape');
}
$escapedComma = ContactToLdapMapper::escapeDnValue('a,b');
if ($escapedComma === 'a,b' || !str_contains($escapedComma, '\\')) {
    lt3_fail('comma in DN value must be escaped, got ' . $escapedComma);
}
$escapedSpace = ContactToLdapMapper::escapeDnValue(' x ');
if ($escapedSpace === ' x ' || !str_contains($escapedSpace, '\\')) {
    lt3_fail('leading/trailing space must be escaped, got ' . $escapedSpace);
}
try {
    ContactToLdapMapper::buildDn($erika, '  ');
    lt3_fail('empty base_dn must throw');
} catch (InvalidArgumentException) {
    // expected
}
lt3_ok('RFC 4514 escape + empty base_dn guard');

// Offline-Garantie: dieses Skript ruft kein ldap_connect / ldap_bind auf.
fwrite(STDOUT, "OK LT3 ldap-phonebook-lt3-selftest\n");
exit(0);
