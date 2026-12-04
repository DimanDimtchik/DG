<?php
declare(strict_types=1);

/**
 * CD1a: normalizeVatId + normalizeTaxNumber (ohne DB/Importer/UI).
 *
 * Usage: php bin/contact-import-duplikat-cd1a-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCd1a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertCd1a(ContactMatchNormalizer::normalizeVatId('') === '', 'USt leer → leer');
assertCd1a(ContactMatchNormalizer::normalizeVatId('   ') === '', 'USt Whitespace → leer');

assertCd1a(
    ContactMatchNormalizer::normalizeVatId('DE 123 456 789') === 'DE123456789',
    'USt Leerzeichen → DE#########'
);
assertCd1a(
    ContactMatchNormalizer::normalizeVatId('de.123.456.789') === 'DE123456789',
    'USt lower + Punkte → DE#########'
);
assertCd1a(
    ContactMatchNormalizer::normalizeVatId('DE123456789') === 'DE123456789',
    'USt bereits norm → unverändert'
);
assertCd1a(
    ContactMatchNormalizer::normalizeVatId('123456789') === 'DE123456789',
    'USt 9 Ziffern ohne Präfix → DE'
);
assertCd1a(
    ContactMatchNormalizer::normalizeVatId('AT U 12345678') === 'ATU12345678',
    'USt AT behält Ländercode + Kern'
);

assertCd1a(ContactMatchNormalizer::normalizeTaxNumber('') === '', 'Steuer leer → leer');
assertCd1a(
    ContactMatchNormalizer::normalizeTaxNumber('127/219/40770') === '12721940770',
    'Steuer Slash-Format → nur Ziffern'
);
assertCd1a(
    ContactMatchNormalizer::normalizeTaxNumber('127.219.40770') === '12721940770',
    'Steuer Punkt-Format → nur Ziffern'
);
assertCd1a(
    ContactMatchNormalizer::normalizeTaxNumber('127 219 40770') === '12721940770',
    'Steuer Leerzeichen → nur Ziffern'
);
assertCd1a(
    ContactMatchNormalizer::normalizeTaxNumber('  127/219/40770  ') === '12721940770',
    'Steuer Trim + Slash'
);
assertCd1a(
    ContactMatchNormalizer::normalizeTaxNumber('91270021940770') === '91270021940770',
    'Steuer ELSTER-Ziffern unverändert (nur Digits)'
);

$a = ContactMatchNormalizer::normalizeTaxNumber('127/219/40770');
$b = ContactMatchNormalizer::normalizeTaxNumber('127.219.40770');
assertCd1a($a === $b && $a !== '', 'Slash und Punkte → gleicher Normschlüssel');

$v1 = ContactMatchNormalizer::normalizeVatId('DE 123 456 789');
$v2 = ContactMatchNormalizer::normalizeVatId('de.123.456.789');
assertCd1a($v1 === $v2 && $v1 === 'DE123456789', 'USt Schreibweisen → gleicher Normschlüssel');

$src = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactMatchNormalizer.php');
assertCd1a(str_contains($src, 'function normalizeVatId'), 'normalizeVatId vorhanden');
assertCd1a(str_contains($src, 'function normalizeTaxNumber'), 'normalizeTaxNumber vorhanden');
assertCd1a(!str_contains($src, 'PDO'), 'keine DB in Normalizer');
assertCd1a(!str_contains($src, 'InstallContactImporter'), 'kein Importer-Bezug');

echo "CD1a Selftest OK\n";
exit(0);
