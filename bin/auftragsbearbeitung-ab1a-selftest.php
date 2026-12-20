<?php
declare(strict_types=1);

/**
 * AB1a — Schalter und Bausteine. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab1a-selftest.php
 */
$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
require $root . '/src/autoload.php';

function assertAb1a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$defaults = OrderFulfillmentSettings::defaults();
assertAb1a($defaults['enabled'] === false, 'Hauptswitch Standard aus');
assertAb1a(($defaults['labor_rate'] ?? null) === '', 'Standard ohne Kalkulationssatz bleibt leer');
assertAb1a(($defaults['modules']['stats'] ?? false) === true, 'Auswertung Standard an');
assertAb1a(($defaults['modules']['board'] ?? true) === false, 'Board Standard aus');

$missing = OrderFulfillmentSettings::normalize([]);
assertAb1a($missing['enabled'] === false, 'Fehlender Schlüssel = aus');
assertAb1a(($missing['labor_rate'] ?? null) === '', 'Fehlender Kalkulationssatz bleibt leer');

$saved = OrderFulfillmentSettings::storedFromPost([
    'enabled' => '1',
    'modules' => [
        'board' => '1',
        'stats' => '1',
        'pipeline' => '1',
    ],
    'labor_rate' => '42',
]);
assertAb1a($saved['enabled'] === true, 'Speichern hält den Hauptswitch');
assertAb1a(($saved['modules']['board'] ?? false) === true, 'Speichern hält Board');
assertAb1a(($saved['modules']['stats'] ?? false) === true, 'Speichern hält Auswertung');
assertAb1a(($saved['modules']['pipeline'] ?? false) === true, 'Speichern hält Vertrieb');
assertAb1a(($saved['modules']['dispatch'] ?? true) === false, 'Nicht gesetzter Baustein bleibt aus');
assertAb1a(($saved['labor_rate'] ?? '') === '42.00', 'Speichern hält den Kalkulationssatz');

$kept = OrderFulfillmentSettings::storedFromPost(
    ['enabled' => '1', 'modules' => ['stats' => '1']],
    ['labor_rate' => '35.5', 'board_columns' => ['new']]
);
assertAb1a(($kept['labor_rate'] ?? '') === '35.5', 'Vorhandener Satz wird beim Schalter-Speichern nicht gelöscht');
assertAb1a(($kept['board_columns'] ?? []) === ['new'], 'Vorhandene Board-Spalten bleiben');

$roundtrip = OrderFulfillmentSettings::normalize($saved);
assertAb1a($roundtrip['enabled'] === true, 'Gespeicherter Schalter bleibt an');
assertAb1a($roundtrip['modules']['board'] === true, 'Gespeichertes Board bleibt an');
assertAb1a(($roundtrip['labor_rate'] ?? '') === '42.00', 'Gelesener Stand hält den Kalkulationssatz');

$off = OrderFulfillmentSettings::storedFromPost(['modules' => ['board' => '1', 'stats' => '1']]);
assertAb1a($off['enabled'] === false, 'Ohne Haken bleibt der Schalter aus');
assertAb1a($off['modules']['board'] === true, 'Bausteinwahl bleibt gespeichert, auch wenn der Schalter aus ist');

$registry = SettingsRegistry::resolve('auftragsbearbeitung');
assertAb1a(($registry['tab'] ?? '') === 'auftragsbearbeitung', 'Tab Auftragsbearbeitung ist auflösbar');
assertAb1a(($registry['section'] ?? '') === 'organisation', 'Tab liegt unter Organisation');
assertAb1a(($registry['template'] ?? '') === 'order-fulfillment', 'Tab nutzt die eigene Vorlage');

$view = (string) file_get_contents($root . '/views/settings/tab-order-fulfillment.php');
assertAb1a(str_contains($view, 'class="dg-form"'), 'View nutzt dg-form');
assertAb1a(str_contains($view, 'dg-form-actions'), 'Speichern steht in dg-form-actions');
assertAb1a(str_contains($view, 'order_fulfillment_save'), 'View sendet order_fulfillment_save');
assertAb1a(str_contains($view, 'name="enabled"'), 'View hat den Hauptswitch');
assertAb1a(str_contains($view, 'name="labor_rate"'), 'View zeigt den Kalkulationssatz');
assertAb1a(!preg_match('/\bAB1[a-c]?\b/', $view), 'View ohne Plan-Codes');

$shell = (string) file_get_contents($root . '/views/modules/einstellungen.php');
assertAb1a(str_contains($shell, "template'] === 'order-fulfillment'"), 'Einstellungsseite bindet den Tab ein');

$index = (string) file_get_contents($root . '/index.php');
assertAb1a(str_contains($index, "isset(\$_POST['order_fulfillment_save'])"), 'index.php speichert den Schalter');
assertAb1a(str_contains($index, 'OrderFulfillmentSettings::saveFromPost'), 'index.php ruft das Speichern auf');

$menu = (string) file_get_contents($root . '/src/Menu/MenuRegistry.php');
assertAb1a(str_contains($menu, 'dienstleistungen-auftraege'), 'Beleg-Einstieg Auftrag/Angebot bleibt');

echo "AB1a Selftest bestanden.\n";
