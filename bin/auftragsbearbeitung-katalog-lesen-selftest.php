<?php
declare(strict_types=1);

/**
 * Gespeicherter Standkatalog und Abnahmevorlagen müssen beim Lesen erhalten bleiben.
 * SettingsStore gibt nur Schlüssel zurück, die in den Defaults stehen.
 *
 * Usage: php bin/auftragsbearbeitung-katalog-lesen-selftest.php
 */

$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
require $root . '/src/autoload.php';

function assertKatalogLesen(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

/**
 * Dieselbe Filterregel wie SettingsStore::get mit Defaults.
 *
 * @param array<string, mixed> $defaults
 * @param array<string, mixed> $stored
 * @return array<string, mixed>
 */
function katalogLesenFilter(array $defaults, array $stored): array
{
    $out = $defaults;
    foreach ($defaults as $field => $defaultValue) {
        if (array_key_exists($field, $stored)) {
            $out[$field] = $stored[$field];
        }
    }

    return $out;
}

$defaults = OrderFulfillmentSettings::defaults();
assertKatalogLesen(array_key_exists('status_catalog', $defaults), 'Defaults nennen den Standkatalog');
assertKatalogLesen(array_key_exists('acceptance_templates', $defaults), 'Defaults nennen die Abnahmevorlagen');

$stored = $defaults;
$stored['enabled'] = true;
$stored['status_catalog'] = OrderFulfillmentSettings::normalize([
    'status_catalog' => [
        [
            'key' => 'zwischenstand_abnahme',
            'label' => 'Zwischenstand Abnahme',
            'sort' => 10,
            'role' => 'open',
            'board_visible' => true,
            'hidden' => false,
        ],
    ],
])['status_catalog'];
$stored['acceptance_templates'] = [
    [
        'status_key' => 'planned',
        'label' => 'TEST Pflichtfoto',
        'sort' => 1,
    ],
];

$read = katalogLesenFilter($defaults, $stored);
assertKatalogLesen(isset($read['status_catalog']), 'Lesen behält den Standkatalog');
assertKatalogLesen(isset($read['acceptance_templates']), 'Lesen behält die Abnahmevorlagen');

$config = OrderFulfillmentSettings::normalize($read);
$keys = array_column($config['status_catalog'], 'key');
assertKatalogLesen(in_array('zwischenstand_abnahme', $keys, true), 'Eigener Stand bleibt nach dem Lesen erhalten');
$labels = array_column($config['acceptance_templates'], 'label');
assertKatalogLesen(in_array('TEST Pflichtfoto', $labels, true), 'Abnahmevorlage bleibt nach dem Lesen erhalten');

$withoutCatalog = $defaults;
unset($withoutCatalog['status_catalog'], $withoutCatalog['acceptance_templates']);
$dropped = katalogLesenFilter($withoutCatalog, $stored);
$droppedConfig = OrderFulfillmentSettings::normalize($dropped);
$droppedKeys = array_column($droppedConfig['status_catalog'], 'key');
assertKatalogLesen(
    !in_array('zwischenstand_abnahme', $droppedKeys, true),
    'Ohne Katalog in den Defaults fällt der eigene Stand beim Lesen weg'
);

$source = (string) file_get_contents($root . '/src/Settings/OrderFulfillmentSettings.php');
assertKatalogLesen(
    str_contains($source, "'status_catalog' => []") && str_contains($source, "'acceptance_templates' => []"),
    'Defaults im Quelltext führen Katalog und Vorlagen'
);

echo "Katalog-Lesen Selftest bestanden.\n";
exit(0);
