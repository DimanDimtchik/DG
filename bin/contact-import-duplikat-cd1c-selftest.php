<?php
declare(strict_types=1);

/**
 * CD1c: normalizePostalCode + normalizeCity — ohne DB/Importer/UI.
 *
 * Usage: php bin/contact-import-duplikat-cd1c-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCd1c(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertCd1c(ContactMatchNormalizer::normalizePostalCode('') === '', 'PLZ leer → leer');
assertCd1c(
    ContactMatchNormalizer::normalizePostalCode('DE-97616') === '97616',
    'PLZ DE- Präfix weg'
);
assertCd1c(
    ContactMatchNormalizer::normalizePostalCode('D-97616') === '97616',
    'PLZ D- Präfix weg'
);
assertCd1c(
    ContactMatchNormalizer::normalizePostalCode('de 97616') === '97616',
    'PLZ de + Leerzeichen'
);
assertCd1c(
    ContactMatchNormalizer::normalizePostalCode('97616') === '97616',
    'PLZ reine Ziffern'
);
assertCd1c(
    ContactMatchNormalizer::normalizePostalCode('97-616') === '97616',
    'PLZ Bindestrich in der Mitte'
);

assertCd1c(ContactMatchNormalizer::normalizeCity('') === '', 'Ort leer → leer');
assertCd1c(
    ContactMatchNormalizer::normalizeCity('Bad Neustadt a.d.S.') === 'bad neustadt an der saale',
    'Ort a.d.S. → an der saale'
);
assertCd1c(
    ContactMatchNormalizer::normalizeCity('Bad Neustadt a. d. S.') === 'bad neustadt an der saale',
    'Ort a. d. S. mit Leerzeichen'
);
assertCd1c(
    ContactMatchNormalizer::normalizeCity('Bad Neustadt an der Saale') === 'bad neustadt an der saale',
    'Ort ausgeschrieben lower'
);
assertCd1c(
    ContactMatchNormalizer::normalizeCity('Köln') === 'koeln',
    'Ort Umlaut ä/ö/ü fold'
);
assertCd1c(
    ContactMatchNormalizer::normalizeCity('Frankfurt a.d. Oder') === 'frankfurt an der oder',
    'Ort a.d. → an der'
);
assertCd1c(
    ContactMatchNormalizer::normalizeCity('Neustadt i.d. Holstein') === 'neustadt in der holstein',
    'Ort i.d. → in der'
);
assertCd1c(
    ContactMatchNormalizer::normalizeCity('Rothenburg b. Würzburg') === 'rothenburg bei wuerzburg',
    'Ort b. → bei + Umlaut'
);

$plzA = ContactMatchNormalizer::normalizePostalCode('DE-97616');
$plzB = ContactMatchNormalizer::normalizePostalCode('97616');
assertCd1c($plzA === $plzB && $plzA === '97616', 'PLZ Schreibweisen → gleicher Schlüssel');

$cityA = ContactMatchNormalizer::normalizeCity('Bad Neustadt a.d.S.');
$cityB = ContactMatchNormalizer::normalizeCity('Bad Neustadt an der Saale');
assertCd1c($cityA === $cityB, 'Ort Abkürzung und Langform → gleicher Schlüssel');

$src = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactMatchNormalizer.php');
assertCd1c(str_contains($src, 'function normalizePostalCode'), 'normalizePostalCode vorhanden');
assertCd1c(str_contains($src, 'function normalizeCity'), 'normalizeCity vorhanden');
assertCd1c(str_contains($src, 'CITY_ABBREVIATIONS'), 'Whitelist Abkürzungen');

echo "CD1c Selftest OK\n";
exit(0);
