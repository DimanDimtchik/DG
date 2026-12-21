<?php
declare(strict_types=1);

/**
 * AB16a — Pflichtkriterien je Bearbeitungsstand in den Einstellungen. Ohne fremde Instanz-DB.
 * Keine Tabelle, keine Akte, kein Foto.
 *
 * Usage: php bin/auftragsbearbeitung-ab16a-selftest.php
 */
$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
require $root . '/src/autoload.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function assertAb16a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

/**
 * @param list<array<string, mixed>> $templates
 * @return list<string>
 */
function ab16aLabels(array $templates, string $statusKey): array
{
    $labels = [];
    foreach ($templates as $row) {
        if ((string) ($row['status_key'] ?? '') === $statusKey) {
            $labels[] = (string) ($row['label'] ?? '');
        }
    }

    return $labels;
}

$missing = OrderFulfillmentSettings::normalize([]);
assertAb16a(($missing['acceptance_templates'] ?? null) === [], 'Fehlender Schlüssel = keine Vorlage');
assertAb16a($missing['enabled'] === false, 'Fehlender Schlüssel lässt den Schalter aus');

$hints = OrderFulfillmentSettings::moduleHints();
assertAb16a(str_contains((string) ($hints['checklist'] ?? ''), 'Pflichtkriterien'), 'Hinweis der Checkliste nennt die Pflichtkriterien');
assertAb16a(str_contains((string) ($hints['checklist'] ?? ''), 'Foto'), 'Hinweis der Checkliste nennt den Fotonachweis');
assertAb16a(!preg_match('/\bAB\d/', (string) ($hints['checklist'] ?? '')), 'Hinweis ohne Plan-Code');

$saved = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'modules' => ['checklist' => '1'],
        'status_catalog_set' => '1',
        'board_columns' => OrderFulfillmentSettings::BOARD_COLUMN_KEYS,
        'acceptance_templates_set' => '1',
        'acceptance_new_status' => 'done',
        'acceptance_new_label' => 'Sichtprüfung',
        'acceptance_new_sort' => '1',
        'labor_rate' => '42',
    ],
    [],
    []
);
assertAb16a(($saved['modules']['checklist'] ?? false) === true, 'Speichern hält den Baustein Checkliste');
assertAb16a(ab16aLabels($saved['acceptance_templates'] ?? [], 'done') === ['Sichtprüfung'], 'Speichern hält Stand und Bezeichnung');
assertAb16a(($saved['acceptance_templates'][0]['status_key'] ?? '') === 'done', 'Gespeicherte Vorlage nennt den Bearbeitungsstand');
assertAb16a(($saved['labor_rate'] ?? '') === '42.00', 'Speichern hält den Kalkulationssatz');

$second = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'modules' => ['checklist' => '1'],
        'status_catalog_set' => '1',
        'board_columns' => OrderFulfillmentSettings::BOARD_COLUMN_KEYS,
        'acceptance_templates_set' => '1',
        'acceptance_status' => [0 => 'done'],
        'acceptance_label' => [0 => 'Sichtprüfung'],
        'acceptance_sort' => [0 => 1],
        'acceptance_new_status' => 'done',
        'acceptance_new_label' => 'Maß prüfen',
        'acceptance_new_sort' => '2',
    ],
    $saved,
    []
);
assertAb16a(
    ab16aLabels($second['acceptance_templates'] ?? [], 'done') === ['Sichtprüfung', 'Maß prüfen'],
    'Ein Stand darf mehrere Pflichtkriterien haben'
);

$renamed = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'acceptance_templates_set' => '1',
        'acceptance_status' => [0 => 'done', 1 => 'done'],
        'acceptance_label' => [0 => 'Sichtprüfung außen', 1 => 'Maß prüfen'],
        'acceptance_sort' => [0 => 2, 1 => 1],
    ],
    $second,
    []
);
assertAb16a(
    ab16aLabels($renamed['acceptance_templates'] ?? [], 'done') === ['Maß prüfen', 'Sichtprüfung außen'],
    'Umbenennen und Sortieren bleiben erhalten'
);

$removed = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'acceptance_templates_set' => '1',
        'acceptance_status' => [0 => 'done', 1 => 'done'],
        'acceptance_label' => [0 => 'Maß prüfen', 1 => 'Sichtprüfung außen'],
        'acceptance_sort' => [0 => 1, 1 => 2],
        'acceptance_remove' => [1 => '1'],
    ],
    $renamed,
    []
);
assertAb16a(ab16aLabels($removed['acceptance_templates'] ?? [], 'done') === ['Maß prüfen'], 'Entfernen streicht das Pflichtkriterium');

$empty = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'acceptance_templates_set' => '1',
        'acceptance_status' => [0 => 'done'],
        'acceptance_label' => [0 => 'Maß prüfen'],
        'acceptance_sort' => [0 => 1],
        'acceptance_remove' => [0 => '1'],
    ],
    $removed,
    []
);
assertAb16a(($empty['acceptance_templates'] ?? null) === [], 'Leere Liste darf gespeichert werden');

$foreign = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'acceptance_templates_set' => '1',
        'acceptance_new_status' => 'nicht_im_katalog',
        'acceptance_new_label' => 'Fremdes Kriterium',
        'acceptance_new_sort' => '1',
    ],
    [],
    []
);
assertAb16a(($foreign['acceptance_templates'] ?? null) === [], 'Fremder Stand fällt weg');

$mixed = OrderFulfillmentSettings::normalize([
    'acceptance_templates' => [
        ['status_key' => 'done', 'label' => 'Dichtheit', 'sort' => 1],
        ['status_key' => 'unbekannt', 'label' => 'Fremd', 'sort' => 1],
        ['status_key' => 'done', 'label' => '   ', 'sort' => 2],
    ],
]);
assertAb16a(ab16aLabels($mixed['acceptance_templates'] ?? [], 'done') === ['Dichtheit'], 'Lesen verwirft fremden Stand und leere Bezeichnung');
assertAb16a(ab16aLabels($mixed['acceptance_templates'] ?? [], 'unbekannt') === [], 'Unbekannter Stand wird nicht gelesen');

$withOwn = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'status_catalog_set' => '1',
        'board_columns' => OrderFulfillmentSettings::BOARD_COLUMN_KEYS,
        'status_new_label' => 'Abrechnung',
        'status_new_board' => '1',
        'acceptance_templates_set' => '1',
        'acceptance_new_status' => 'abrechnung',
        'acceptance_new_label' => 'Beleg geprüft',
        'acceptance_new_sort' => '1',
    ],
    [],
    []
);
assertAb16a(ab16aLabels($withOwn['acceptance_templates'] ?? [], 'abrechnung') === ['Beleg geprüft'], 'Eigener Stand darf eine Vorlage haben');

$hidden = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'status_catalog_set' => '1',
        'board_columns' => OrderFulfillmentSettings::BOARD_COLUMN_KEYS,
        'status_remove' => ['abrechnung' => '1'],
        'acceptance_templates_set' => '1',
        'acceptance_status' => [0 => 'abrechnung'],
        'acceptance_label' => [0 => 'Beleg geprüft'],
        'acceptance_sort' => [0 => 1],
    ],
    $withOwn,
    ['abrechnung']
);
$hiddenCatalog = [];
foreach ($hidden['status_catalog'] ?? [] as $row) {
    $hiddenCatalog[(string) ($row['key'] ?? '')] = $row;
}
assertAb16a(!empty($hiddenCatalog['abrechnung']['hidden']), 'Benutzter Stand wird ausgeblendet');
assertAb16a(ab16aLabels($hidden['acceptance_templates'] ?? [], 'abrechnung') === ['Beleg geprüft'], 'Ausgeblendeter Stand behält seine Vorlage');

$dropped = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'status_catalog_set' => '1',
        'board_columns' => OrderFulfillmentSettings::BOARD_COLUMN_KEYS,
        'status_remove' => ['abrechnung' => '1'],
        'acceptance_templates_set' => '1',
        'acceptance_status' => [0 => 'abrechnung'],
        'acceptance_label' => [0 => 'Beleg geprüft'],
        'acceptance_sort' => [0 => 1],
    ],
    $withOwn,
    []
);
assertAb16a(ab16aLabels($dropped['acceptance_templates'] ?? [], 'abrechnung') === [], 'Entfernter Stand nimmt die Vorlage mit');

$kept = OrderFulfillmentSettings::storedFromPost(
    ['enabled' => '1', 'modules' => ['checklist' => '1']],
    $saved
);
assertAb16a(ab16aLabels($kept['acceptance_templates'] ?? [], 'done') === ['Sichtprüfung'], 'Ohne Vorlagenfeld bleibt die vorhandene Vorlage');

$read = OrderFulfillmentSettings::normalize($saved);
assertAb16a(ab16aLabels($read['acceptance_templates'] ?? [], 'done') === ['Sichtprüfung'], 'Gelesener Stand hält Stand und Bezeichnung');

$view = (string) file_get_contents($root . '/views/settings/tab-order-fulfillment.php');
assertAb16a(str_contains($view, 'class="dg-form"'), 'Einstellungen nutzen dg-form');
assertAb16a(str_contains($view, 'dg-form-actions'), 'Speichern steht in dg-form-actions');
assertAb16a(str_contains($view, 'dg-form-section'), 'Abnahme steht in einem Formularabschnitt');
assertAb16a(str_contains($view, '>Abnahme<'), 'Einstellungen zeigen den Abschnitt Abnahme');
assertAb16a(str_contains($view, 'name="acceptance_templates_set"'), 'Einstellungen senden die Vorlagen');
assertAb16a(str_contains($view, 'name="acceptance_label['), 'Einstellungen benennen ein Pflichtkriterium um');
assertAb16a(str_contains($view, 'name="acceptance_sort['), 'Einstellungen sortieren die Pflichtkriterien');
assertAb16a(str_contains($view, 'name="acceptance_remove['), 'Einstellungen entfernen ein Pflichtkriterium');
assertAb16a(str_contains($view, 'name="acceptance_new_label"'), 'Einstellungen legen ein Pflichtkriterium an');
assertAb16a(str_contains($view, 'name="acceptance_new_status"'), 'Einstellungen wählen den Bearbeitungsstand');
assertAb16a(str_contains($view, 'Leere Liste') || str_contains($view, 'leere Liste'), 'Hinweis erlaubt die leere Liste');
assertAb16a(str_contains($view, 'ausgeblendeter Stand behält'), 'Hinweis: ausgeblendeter Stand behält die Vorlage');
assertAb16a(str_contains($view, 'class="dg-field"'), 'Felder nutzen dg-field');
assertAb16a(!preg_match('/\bAB\d/', $view), 'Einstellungen ohne Plan-Codes');
assertAb16a(!str_contains($view, 'dg_order_job_acceptance'), 'Einstellungen legen keine Abnahmetabelle an');
assertAb16a(!str_contains($view, 'type="file"'), 'Einstellungen haben keinen Foto-Upload');

$akte = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb16a(!str_contains($akte, 'acceptance_templates'), 'Akte liest die Einstellungsvorlage nicht selbst');
assertAb16a(!str_contains($akte, 'acceptance_new_label'), 'Akte nutzt nicht das Vorlagenfeld der Einstellungen');
assertAb16a(!str_contains($akte, 'name="acceptance_label['), 'Akte pflegt die Pflichtvorlage nicht');

$index = (string) file_get_contents($root . '/index.php');
assertAb16a(str_contains($index, 'OrderFulfillmentSettings::saveFromPost'), 'Speichern läuft weiter über den bestehenden Aufruf');

$settingsPhp = (string) file_get_contents($root . '/src/Settings/OrderFulfillmentSettings.php');
assertAb16a(!str_contains($settingsPhp, 'dg_order_job_passages'), 'Einstellungen legen keinen Durchgang an');
assertAb16a(!str_contains($settingsPhp, 'dg_order_job_acceptance'), 'Einstellungen legen keine Abnahmetabelle an');
assertAb16a(!str_contains($view, 'dg_order_job_passages'), 'Einstellungen zeigen keinen Durchgang');

$dbConnected = true;
$orderFulfillmentSettings = OrderFulfillmentSettings::normalize([
    'enabled' => true,
    'modules' => ['checklist' => true],
    'acceptance_templates' => [
        ['status_key' => 'done', 'label' => 'Sichtprüfung', 'sort' => 1],
    ],
]);
$orderFulfillmentSettings['used_status_keys'] = [];
ob_start();
include $root . '/views/settings/tab-order-fulfillment.php';
$html = (string) ob_get_clean();
assertAb16a(str_contains($html, 'Sichtprüfung'), 'Gerenderte Maske zeigt die Bezeichnung');
assertAb16a(str_contains($html, 'name="acceptance_label[0]"'), 'Gerenderte Maske lässt die Bezeichnung ändern');
assertAb16a(str_contains($html, 'name="acceptance_new_status"'), 'Gerenderte Maske lässt ein Kriterium anlegen');
assertAb16a(str_contains($html, 'dg-form-actions'), 'Gerenderte Maske speichert in dg-form-actions');
assertAb16a(str_contains($html, 'Pflichtkriterien'), 'Gerenderte Maske zeigt den Hinweis der Checkliste');
assertAb16a(!str_contains($html, 'type="file"'), 'Gerenderte Maske hat keinen Foto-Upload');

$orderFulfillmentSettings = OrderFulfillmentSettings::normalize([]);
$orderFulfillmentSettings['used_status_keys'] = [];
ob_start();
include $root . '/views/settings/tab-order-fulfillment.php';
$emptyHtml = (string) ob_get_clean();
assertAb16a(str_contains($emptyHtml, 'Noch keine Pflichtkriterien hinterlegt.'), 'Leere Vorlage erscheint ohne Pflichtzeile');
assertAb16a(!str_contains($emptyHtml, 'name="acceptance_label['), 'Leere Vorlage zeigt keine Kriterienzeile');

$hiddenForm = OrderFulfillmentSettings::normalize($hidden);
$hiddenForm['used_status_keys'] = ['abrechnung'];
$orderFulfillmentSettings = $hiddenForm;
ob_start();
include $root . '/views/settings/tab-order-fulfillment.php';
$hiddenHtml = (string) ob_get_clean();
assertAb16a(str_contains($hiddenHtml, 'Beleg geprüft'), 'Ausgeblendeter Stand zeigt seine Vorlage weiter');
assertAb16a(str_contains($hiddenHtml, 'Ausgeblendet'), 'Ausgeblendeter Stand ist in der Abnahme erkennbar');

echo "AB16a Selftest bestanden.\n";
exit(0);
