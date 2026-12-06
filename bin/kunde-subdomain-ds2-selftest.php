<?php
declare(strict_types=1);

/**
 * DS2 — Generator + Uniqueness offline (kein DNS, kein Shop/API, keine DB).
 *
 *   php bin/kunde-subdomain-ds2-selftest.php
 *
 * @see docs/KUNDE-SUBDOMAIN-REST-PLAN.md
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

$fail = 0;

function ds2_ok(bool $cond, string $msg, mixed $detail = null): void
{
    global $fail;
    if (!$cond) {
        $fail++;
    }
    $suffix = $detail !== null
        ? ' → ' . json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        : '';
    echo ($cond ? 'OK  ' : 'FAIL') . '  ' . $msg . $suffix . "\n";
}

KdvKundeSubdomain::useConfigForTests(null);

// --- Example-Config Keys ---
$examplePath = DG_ROOT . '/config/kunde-subdomain.local.example.php';
ds2_ok(is_readable($examplePath), 'example config readable');
$example = require $examplePath;
ds2_ok(is_array($example), 'example returns array');
ds2_ok(($example['base_domain'] ?? null) === 'ganz-soft.de', 'example base_domain', $example['base_domain'] ?? null);
ds2_ok(isset($example['reserved_labels']) && is_array($example['reserved_labels']), 'example reserved_labels list');
ds2_ok(in_array('shop', $example['reserved_labels'], true), 'example reserves shop');
ds2_ok(in_array('license-server', $example['reserved_labels'], true), 'example reserves license-server');
ds2_ok(in_array('agent', $example['reserved_labels'], true), 'example reserves agent');

// --- Runtime defaults from example / class ---
$cfg = KdvKundeSubdomain::config();
ds2_ok($cfg['base_domain'] === 'ganz-soft.de', 'runtime base_domain', $cfg['base_domain']);
ds2_ok(KdvKundeSubdomain::baseDomain() === 'ganz-soft.de', 'baseDomain()');
ds2_ok(KdvKundeSubdomain::isReservedLabel('www'), 'reserved www');
ds2_ok(KdvKundeSubdomain::isReservedLabel('SHOP'), 'reserved case-insensitive');
ds2_ok(!KdvKundeSubdomain::isReservedLabel('42'), 'numeric customer label not reserved');

// --- Generator formula ---
ds2_ok(KdvKundeSubdomain::labelForId(42) === '42', 'labelForId 42');
ds2_ok(KdvKundeSubdomain::hostnameForId(42) === '42.ganz-soft.de', 'hostname 42.ganz-soft.de');
ds2_ok(KdvKundeSubdomain::hostnameForId(7) === '7.ganz-soft.de', 'hostname without leading zeros');
ds2_ok(
    KdvKundeSubdomain::loginUrlForId(42) === 'https://42.ganz-soft.de/login',
    'login URL'
);
ds2_ok(
    KdvKundeSubdomain::hostnameForId(9, 'example.test') === '9.example.test',
    'hostname with explicit base'
);

$invalidId = false;
try {
    KdvKundeSubdomain::hostnameForId(0);
} catch (InvalidArgumentException) {
    $invalidId = true;
}
ds2_ok($invalidId, 'id < 1 rejected');

// --- Uniqueness offline ---
$okAssign = KdvKundeSubdomain::evaluateAssignment(42, ['7.ganz-soft.de', 'shop.ganz-soft.de']);
ds2_ok(($okAssign['ok'] ?? false) === true, 'assign 42 free', $okAssign);
ds2_ok(($okAssign['hostname'] ?? '') === '42.ganz-soft.de', 'assign hostname');
ds2_ok(($okAssign['login_url'] ?? '') === 'https://42.ganz-soft.de/login', 'assign login_url');

$conflict = KdvKundeSubdomain::evaluateAssignment(42, ['HTTPS://42.ganz-soft.de/login', '99.ganz-soft.de']);
ds2_ok(($conflict['ok'] ?? true) === false, 'occupied host fails', $conflict['error'] ?? null);

$failHard = false;
try {
    KdvKundeSubdomain::assignOrFail(42, ['42.ganz-soft.de']);
} catch (InvalidArgumentException $e) {
    $failHard = str_contains($e->getMessage(), 'vergeben');
}
ds2_ok($failHard, 'assignOrFail throws on conflict');

ds2_ok(
    KdvKundeSubdomain::assignOrFail(1001, []) === '1001.ganz-soft.de',
    'assignOrFail success'
);

// Reserved label path (inject numeric reserved for Guard)
KdvKundeSubdomain::useConfigForTests([
    'base_domain' => 'ganz-soft.de',
    'reserved_labels' => ['www', '999'],
]);
$reserved = KdvKundeSubdomain::evaluateAssignment(999, []);
ds2_ok(($reserved['ok'] ?? true) === false, 'reserved numeric label fails', $reserved['error'] ?? null);
ds2_ok(KdvKundeSubdomain::isReservedLabel('999'), 'injected reserved 999');

$altBase = KdvKundeSubdomain::evaluateAssignment(12, []);
ds2_ok(($altBase['hostname'] ?? '') === '12.ganz-soft.de', 'inject still uses base');

KdvKundeSubdomain::useConfigForTests([
    'base_domain' => 'crm.example',
    'reserved_labels' => ['mail'],
]);
ds2_ok(KdvKundeSubdomain::hostnameForId(3) === '3.crm.example', 'override base_domain');

KdvKundeSubdomain::useConfigForTests(null);

// --- Autoload + no Shop/API touch in this Mini-ID (class exists) ---
ds2_ok(class_exists('KdvKundeSubdomain'), 'KdvKundeSubdomain autoload');
$apiSrc = (string) file_get_contents(DG_ROOT . '/src/Kdv/KdvProvisionApi.php');
ds2_ok(
    !str_contains($apiSrc, 'KdvKundeSubdomain'),
    'ProvisionApi still untouched (DS3)'
);

if ($fail > 0) {
    fwrite(STDERR, "kunde-subdomain-ds2-selftest: {$fail} Fehler\n");
    exit(1);
}

echo "kunde-subdomain-ds2-selftest: OK\n";
exit(0);
