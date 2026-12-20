<?php
declare(strict_types=1);

/**
 * AB11a — Kalkulationssatz in den Einstellungen. Ohne fremde Instanz-DB.
 * Noch keine Stundenzeile.
 *
 * Usage: php bin/auftragsbearbeitung-ab11a-selftest.php
 */
$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
require $root . '/src/autoload.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function assertAb11a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$defaults = OrderFulfillmentSettings::defaults();
assertAb11a(($defaults['labor_rate'] ?? null) === '', 'Standard ohne Satz bleibt leer');

$missing = OrderFulfillmentSettings::normalize([]);
assertAb11a(($missing['labor_rate'] ?? null) === '', 'Fehlender Satz bleibt leer');
assertAb11a($missing['enabled'] === false, 'Fehlender Schlüssel lässt den Schalter aus');

$stored = OrderFulfillmentSettings::normalize(['labor_rate' => '42,5']);
assertAb11a(($stored['labor_rate'] ?? '') === '42.50', 'Gespeicherter Satz mit Komma wird gelesen');

$saved = OrderFulfillmentSettings::storedFromPost([
    'enabled' => '1',
    'modules' => ['stats' => '1', 'time_material' => '1'],
    'labor_rate' => '35,5',
]);
assertAb11a(($saved['labor_rate'] ?? '') === '35.50', 'Speichern hält den Kalkulationssatz');
assertAb11a(($saved['modules']['time_material'] ?? false) === true, 'Speichern hält den Baustein Zeit und Material');
assertAb11a(($saved['enabled'] ?? false) === true, 'Speichern hält den Hauptswitch');

$empty = OrderFulfillmentSettings::storedFromPost([
    'enabled' => '1',
    'modules' => ['stats' => '1'],
    'labor_rate' => '   ',
], ['labor_rate' => '35.50']);
assertAb11a(($empty['labor_rate'] ?? null) === '', 'Leerer Satz darf gespeichert werden');
assertAb11a(($empty['labor_rate'] ?? null) !== '0.00', 'Leer wird nicht zu 0');

$zero = OrderFulfillmentSettings::storedFromPost([
    'enabled' => '1',
    'labor_rate' => '0',
]);
assertAb11a(($zero['labor_rate'] ?? '') === '0.00', 'Satz 0 bleibt 0');

$dot = OrderFulfillmentSettings::storedFromPost([
    'labor_rate' => '18.25',
]);
assertAb11a(($dot['labor_rate'] ?? '') === '18.25', 'Punkt als Dezimalzeichen bleibt lesbar');

$thousands = OrderFulfillmentSettings::normalizeLaborRate('1.234,50');
assertAb11a($thousands === '1234.50', 'Tausenderpunkt mit Dezimalkomma wird gelesen');

$kept = OrderFulfillmentSettings::storedFromPost(
    ['enabled' => '1', 'modules' => ['stats' => '1']],
    ['labor_rate' => '35.5', 'board_columns' => ['new']]
);
assertAb11a(($kept['labor_rate'] ?? '') === '35.5', 'Ohne Satzfeld bleibt der vorhandene Satz');

$clearedThenRead = OrderFulfillmentSettings::normalize($empty);
assertAb11a(($clearedThenRead['labor_rate'] ?? null) === '', 'Gelesener leerer Satz bleibt leer');

$negativeRejected = false;
try {
    OrderFulfillmentSettings::storedFromPost(['labor_rate' => '-1']);
} catch (InvalidArgumentException $e) {
    $negativeRejected = str_contains($e->getMessage(), 'Kalkulationssatz');
}
assertAb11a($negativeRejected, 'Negativer Satz wird abgelehnt');

$garbageRejected = false;
try {
    OrderFulfillmentSettings::storedFromPost(['labor_rate' => 'abc']);
} catch (InvalidArgumentException $e) {
    $garbageRejected = str_contains($e->getMessage(), 'Kalkulationssatz');
}
assertAb11a($garbageRejected, 'Unlesbarer Satz wird abgelehnt und nicht als 0 gespeichert');

$tooPrecise = false;
try {
    OrderFulfillmentSettings::normalizeLaborRate('12,345');
} catch (InvalidArgumentException) {
    $tooPrecise = true;
}
assertAb11a($tooPrecise, 'Mehr als zwei Nachkommastellen werden abgelehnt');

assertAb11a(OrderFulfillmentSettings::laborRateDisplay('') === '', 'Leere Anzeige bleibt leer');
assertAb11a(OrderFulfillmentSettings::laborRateDisplay('42.50') === '42,50', 'Anzeige nutzt das Dezimalkomma');
assertAb11a(OrderFulfillmentSettings::laborRateFromStored('kein Satz') === '', 'Unlesbarer Altstand gilt als leer');

$view = (string) file_get_contents($root . '/views/settings/tab-order-fulfillment.php');
assertAb11a(str_contains($view, 'class="dg-form"'), 'View nutzt dg-form');
assertAb11a(str_contains($view, 'dg-form-actions'), 'Speichern steht in dg-form-actions');
assertAb11a(str_contains($view, 'dg-form-section'), 'Satz steht in einem Formularabschnitt');
assertAb11a(str_contains($view, 'class="dg-field"'), 'Satz steht in dg-field');
assertAb11a(str_contains($view, 'name="labor_rate"'), 'View sendet den Kalkulationssatz');
assertAb11a(str_contains($view, 'Kalkulationssatz je Stunde'), 'View nennt den Kalkulationssatz');
assertAb11a(str_contains($view, 'Personalkosten nicht erfasst'), 'Hinweis: leer oder 0 ist nicht erfasst');
assertAb11a(str_contains($view, 'Einzelgehälter'), 'Hinweis: keine Einzelgehälter');
assertAb11a(str_contains($view, 'dg-input--mid'), 'Satzfeld nutzt die Katalogbreite');
assertAb11a(!preg_match('/\bAB\d/', $view), 'View ohne Plan-Codes');
assertAb11a(!str_contains($view, 'payroll_'), 'View ohne interne Satzschlüssel');
assertAb11a(!str_contains($view, 'name="minutes"'), 'Einstellungen haben keine Stundenzeile');

$akte = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb11a(!str_contains($akte, 'name="labor_rate"'), 'Akte zeigt den Satz noch nicht');
assertAb11a(!str_contains($akte, 'dg_order_job_time'), 'Akte hat noch keine Stundenzeile');

$index = (string) file_get_contents($root . '/index.php');
assertAb11a(str_contains($index, 'OrderFulfillmentSettings::saveFromPost'), 'Speichern läuft weiter über den bestehenden Aufruf');

$dbConnected = true;
$orderFulfillmentSettings = OrderFulfillmentSettings::normalize([
    'enabled' => true,
    'labor_rate' => '42.50',
    'used_status_keys' => [],
]);
$orderFulfillmentSettings['used_status_keys'] = [];
ob_start();
include $root . '/views/settings/tab-order-fulfillment.php';
$html = (string) ob_get_clean();
assertAb11a(str_contains($html, 'name="labor_rate"'), 'Gerenderte Maske zeigt den Kalkulationssatz');
assertAb11a(str_contains($html, 'value="42,50"'), 'Gerenderte Maske zeigt den Satz mit Komma');
assertAb11a(str_contains($html, 'dg-form-actions'), 'Gerenderte Maske speichert in dg-form-actions');
assertAb11a(!str_contains($html, 'name="minutes"'), 'Gerenderte Maske hat keine Stundenzeile');

$orderFulfillmentSettings = OrderFulfillmentSettings::normalize(['labor_rate' => '']);
$orderFulfillmentSettings['used_status_keys'] = [];
ob_start();
include $root . '/views/settings/tab-order-fulfillment.php';
$emptyHtml = (string) ob_get_clean();
assertAb11a(preg_match('/name="labor_rate"[^>]*value=""/s', $emptyHtml) === 1, 'Leerer Satz erscheint leer in der Maske');

echo "AB11a Selftest bestanden.\n";
