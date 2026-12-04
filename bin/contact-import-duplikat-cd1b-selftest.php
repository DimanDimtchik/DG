<?php
declare(strict_types=1);

/**
 * CD1b: normalizePhone (DE / +49 / 00) — ohne DB/Importer/UI.
 *
 * Usage: php bin/contact-import-duplikat-cd1b-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCd1b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$expect = '01711234567';

assertCd1b(ContactMatchNormalizer::normalizePhone('') === '', 'Telefon leer → leer');
assertCd1b(ContactMatchNormalizer::normalizePhone('   ') === '', 'Telefon Whitespace → leer');

assertCd1b(
    ContactMatchNormalizer::normalizePhone('+49 171 1234567') === $expect,
    '+49 → nationale Form mit 0'
);
assertCd1b(
    ContactMatchNormalizer::normalizePhone('0049 171 1234567') === $expect,
    '0049 → nationale Form mit 0'
);
assertCd1b(
    ContactMatchNormalizer::normalizePhone('49 171 1234567') === $expect,
    '49… → nationale Form mit 0'
);
assertCd1b(
    ContactMatchNormalizer::normalizePhone('0171 1234567') === $expect,
    'nationale 0… unverändert (nur Digits)'
);
assertCd1b(
    ContactMatchNormalizer::normalizePhone('171-1234567') === $expect,
    'ohne 0 → führende 0 ergänzt'
);
assertCd1b(
    ContactMatchNormalizer::normalizePhone('(0171) 123-4567') === $expect,
    'Klammern/Bindestrich → Digits national'
);

$a = ContactMatchNormalizer::normalizePhone('+49 171 1234567');
$b = ContactMatchNormalizer::normalizePhone('0171 1234567');
$c = ContactMatchNormalizer::normalizePhone('00491711234567');
assertCd1b($a === $b && $b === $c && $a === $expect, 'Schreibweisen → gleicher Normschlüssel');

assertCd1b(
    ContactMatchNormalizer::normalizePhone('+49 30 10002000') === '03010002000',
    'Festnetz +49 30 → 030…'
);

$src = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactMatchNormalizer.php');
assertCd1b(str_contains($src, 'function normalizePhone'), 'normalizePhone vorhanden');
assertCd1b(!str_contains($src, 'CompanySettings'), 'keine CompanySettings-Abhängigkeit');
assertCd1b(!str_contains($src, 'PDO'), 'keine DB');

echo "CD1b Selftest OK\n";
exit(0);
