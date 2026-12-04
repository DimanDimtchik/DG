<?php
declare(strict_types=1);

/**
 * CD1d: normalizeStreet + normalizePersonName + normalizeCompanyName — ohne DB/Importer/UI.
 *
 * Usage: php bin/contact-import-duplikat-cd1d-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCd1d(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertCd1d(ContactMatchNormalizer::normalizeStreet('') === '', 'Straße leer → leer');
assertCd1d(
    ContactMatchNormalizer::normalizeStreet('Musterstr. 12') === 'musterstrasse|12',
    'Straße str. + Hnr getrennt'
);
assertCd1d(
    ContactMatchNormalizer::normalizeStreet('Musterstraße 12') === 'musterstrasse|12',
    'Straße straße → strasse + Hnr'
);
assertCd1d(
    ContactMatchNormalizer::normalizeStreet('Musterstrasse 12a') === 'musterstrasse|12',
    'Straße strasse + Hnr Ziffernblock'
);
assertCd1d(
    ContactMatchNormalizer::normalizeStreet('Hauptstrasse') === 'hauptstrasse',
    'Straße ohne Hnr'
);

$s1 = ContactMatchNormalizer::normalizeStreet('Bahnhofstr. 5');
$s2 = ContactMatchNormalizer::normalizeStreet('Bahnhofstraße 5');
assertCd1d($s1 === $s2 && $s1 === 'bahnhofstrasse|5', 'Straße Schreibweisen → gleicher Schlüssel');

assertCd1d(ContactMatchNormalizer::normalizePersonName('') === '', 'Name leer → leer');
assertCd1d(
    ContactMatchNormalizer::normalizePersonName('Hans-Peter Müller') === 'hans-peter mueller',
    'Name Umlaut + Bindestrich'
);
assertCd1d(
    ContactMatchNormalizer::normalizePersonName('  Anna, Duplikat ') === 'anna duplikat',
    'Name Satzzeichen weg'
);

assertCd1d(ContactMatchNormalizer::normalizeCompanyName('') === '', 'Firma leer → leer');
assertCd1d(
    ContactMatchNormalizer::normalizeCompanyName('Müller GmbH') === 'mueller',
    'Firma GmbH-Suffix weg'
);
assertCd1d(
    ContactMatchNormalizer::normalizeCompanyName('Beispiel GmbH & Co. KG') === 'beispiel',
    'Firma GmbH & Co. KG weg'
);
assertCd1d(
    ContactMatchNormalizer::normalizeCompanyName('Demo UG (haftungsbeschränkt)') === 'demo',
    'Firma UG haftungsbeschränkt weg'
);
assertCd1d(
    ContactMatchNormalizer::normalizeCompanyName('Test AG') === 'test',
    'Firma AG weg'
);
assertCd1d(
    ContactMatchNormalizer::normalizeCompanyName('Handwerk e.K.') === 'handwerk',
    'Firma e.K. weg'
);

$c1 = ContactMatchNormalizer::normalizeCompanyName('Acme GmbH');
$c2 = ContactMatchNormalizer::normalizeCompanyName('ACME');
assertCd1d($c1 === $c2 && $c1 === 'acme', 'Firma mit/ohne Rechtsform → gleicher Schlüssel');

$src = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactMatchNormalizer.php');
assertCd1d(str_contains($src, 'function normalizeStreet'), 'normalizeStreet vorhanden');
assertCd1d(str_contains($src, 'function normalizePersonName'), 'normalizePersonName vorhanden');
assertCd1d(str_contains($src, 'function normalizeCompanyName'), 'normalizeCompanyName vorhanden');
assertCd1d(str_contains($src, 'COMPANY_SUFFIXES'), 'Rechtsform-Whitelist');

echo "CD1d Selftest OK\n";
exit(0);
