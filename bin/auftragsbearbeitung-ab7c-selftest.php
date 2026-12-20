<?php
declare(strict_types=1);

/**
 * AB7c — Katalog der Bearbeitungsstände in den Einstellungen. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab7c-selftest.php
 */

final class Database
{
    public static PDO $pdo;

    public static function isConfigured(): bool
    {
        return true;
    }

    public static function pdo(): PDO
    {
        return self::$pdo;
    }
}

$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
require $root . '/src/autoload.php';

function assertAb7c(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

/**
 * @param list<array<string, mixed>> $catalog
 * @return array<string, array<string, mixed>>
 */
function ab7cByKey(array $catalog): array
{
    $out = [];
    foreach ($catalog as $row) {
        $out[(string) ($row['key'] ?? '')] = $row;
    }

    return $out;
}

$missing = OrderFulfillmentSettings::normalize([]);
$startKeys = array_column($missing['status_catalog'] ?? [], 'key');
assertAb7c($startKeys === OrderFulfillmentSettings::BOARD_COLUMN_KEYS, 'Fehlender Katalog ist der Startkatalog');
assertAb7c(($missing['board_columns'] ?? []) === OrderFulfillmentSettings::BOARD_COLUMN_KEYS, 'Ohne Spaltenwahl bleiben alle Startspalten');
$startRoles = ab7cByKey($missing['status_catalog']);
assertAb7c(($startRoles['new']['role'] ?? '') === 'start', 'Startkatalog beginnt mit Start');
assertAb7c(($startRoles['done']['role'] ?? '') === 'closable', 'Fertig ist abschlussfähig');
assertAb7c(($startRoles['closed']['role'] ?? '') === 'close', 'Abgeschlossen ist der Abschluss');
assertAb7c(($startRoles['cancelled']['role'] ?? '') === 'cancel', 'Abgebrochen ist der Abbruch');

$fromColumns = OrderFulfillmentSettings::normalize([
    'board_columns' => ['waiting', 'new'],
]);
$fromColumnsByKey = ab7cByKey($fromColumns['status_catalog']);
assertAb7c(!empty($fromColumnsByKey['new']['board_visible']), 'Vorhandene Spaltenwahl macht Neu sichtbar');
assertAb7c(!empty($fromColumnsByKey['waiting']['board_visible']), 'Vorhandene Spaltenwahl macht Wartet sichtbar');
assertAb7c(empty($fromColumnsByKey['done']['board_visible']), 'Nicht gewählte Spalte ist auf dem Board unsichtbar');
assertAb7c(($fromColumns['board_columns'] ?? null) === ['new', 'waiting'], 'Ohne Katalog bleibt die Spaltenwahl');

$renamed = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'modules' => ['board' => '1'],
        'status_catalog_set' => '1',
        'board_columns_set' => '1',
        'board_columns' => ['new', 'planned', 'ready', 'in_progress', 'waiting', 'done', 'accepted', 'closed', 'cancelled'],
        'status_label' => ['new' => 'Eingang', 'in_progress' => 'Montage'],
        'status_sort' => [
            'new' => 2,
            'planned' => 1,
            'ready' => 3,
            'in_progress' => 4,
            'waiting' => 5,
            'done' => 6,
            'accepted' => 7,
            'closed' => 8,
            'cancelled' => 9,
        ],
        'status_new_label' => 'Versandweg',
        'status_new_role' => 'open',
        'status_new_board' => '1',
        'status_new_sort' => '10',
        'labor_rate' => '42',
    ],
    [],
    []
);
$renamedByKey = ab7cByKey($renamed['status_catalog'] ?? []);
assertAb7c(($renamedByKey['new']['label'] ?? '') === 'Eingang', 'Bezeichnung lässt sich ändern');
assertAb7c(($renamedByKey['new']['key'] ?? '') === 'new', 'Schlüssel bleibt nach der Bezeichnung');
assertAb7c(($renamed['status_catalog'][0]['key'] ?? '') === 'planned', 'Reihenfolge folgt der gespeicherten Zahl');
assertAb7c(isset($renamedByKey['versandweg']), 'Eigener Stand bekommt den Schlüssel aus der Bezeichnung');
assertAb7c(($renamedByKey['versandweg']['label'] ?? '') === 'Versandweg', 'Eigener Stand behält die Bezeichnung');
assertAb7c(($renamedByKey['versandweg']['role'] ?? '') === 'open', 'Eigener Stand startet als offen');
assertAb7c(!empty($renamedByKey['versandweg']['board_visible']), 'Eigener Stand kann auf dem Board sichtbar sein');
assertAb7c(!array_key_exists('labor_rate', $renamed), 'Speichern legt keinen Kalkulationssatz an');

$again = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'modules' => ['board' => '1'],
        'status_catalog_set' => '1',
        'board_columns' => ['new', 'planned'],
        'status_label' => ['versandweg' => 'Versand intern', 'new' => 'Eingang'],
        'status_sort' => ['versandweg' => 1, 'new' => 2],
        'status_role' => ['versandweg' => 'closable'],
        'status_board' => ['versandweg' => '1'],
    ],
    $renamed,
    []
);
$againByKey = ab7cByKey($again['status_catalog'] ?? []);
assertAb7c(isset($againByKey['versandweg']), 'Schlüssel bleibt nach dem zweiten Speichern');
assertAb7c(($againByKey['versandweg']['label'] ?? '') === 'Versand intern', 'Bezeichnung des eigenen Standes lässt sich ändern');
assertAb7c(($againByKey['versandweg']['role'] ?? '') === 'closable', 'Eigener Stand kann abschlussfähig werden');
assertAb7c(!isset($againByKey['versand_intern']), 'Neue Bezeichnung vergibt keinen neuen Schlüssel');

$removed = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'status_catalog_set' => '1',
        'board_columns' => OrderFulfillmentSettings::BOARD_COLUMN_KEYS,
        'status_remove' => ['versandweg' => '1', 'new' => '1', 'closed' => '1', 'cancelled' => '1'],
    ],
    $again,
    []
);
$removedByKey = ab7cByKey($removed['status_catalog'] ?? []);
assertAb7c(!isset($removedByKey['versandweg']), 'Unbenutzter eigener Stand lässt sich entfernen');
assertAb7c(isset($removedByKey['new'], $removedByKey['closed'], $removedByKey['cancelled']), 'Start, Abschluss und Abbruch bleiben');

$withOwn = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'status_catalog_set' => '1',
        'board_columns' => OrderFulfillmentSettings::BOARD_COLUMN_KEYS,
        'status_new_label' => 'Abrechnung',
        'status_new_board' => '1',
    ],
    [],
    []
);
$keptUsed = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'status_catalog_set' => '1',
        'board_columns' => OrderFulfillmentSettings::BOARD_COLUMN_KEYS,
        'status_remove' => ['abrechnung' => '1'],
    ],
    $withOwn,
    ['abrechnung']
);
$keptByKey = ab7cByKey($keptUsed['status_catalog'] ?? []);
assertAb7c(isset($keptByKey['abrechnung']), 'Benutzter Stand wird nicht gelöscht');
assertAb7c(!empty($keptByKey['abrechnung']['hidden']), 'Benutzter Stand wird ausgeblendet');
assertAb7c(empty($keptByKey['abrechnung']['board_visible']), 'Ausgeblendeter Stand fehlt auf dem Board');
assertAb7c(($keptByKey['abrechnung']['key'] ?? '') === 'abrechnung', 'Ausgeblendeter Schlüssel wird nicht neu vergeben');

$lockedHide = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'status_catalog_set' => '1',
        'board_columns' => OrderFulfillmentSettings::BOARD_COLUMN_KEYS,
        'status_hidden' => ['new' => '1', 'closed' => '1', 'cancelled' => '1'],
    ],
    [],
    ['new', 'closed']
);
$lockedByKey = ab7cByKey($lockedHide['status_catalog'] ?? []);
assertAb7c(empty($lockedByKey['new']['hidden']) && empty($lockedByKey['closed']['hidden']) && empty($lockedByKey['cancelled']['hidden']), 'Start, Abschluss und Abbruch bleiben sichtbar im Katalog');

$roleCount = ['start' => 0, 'close' => 0, 'cancel' => 0];
foreach ($lockedHide['status_catalog'] as $row) {
    $role = (string) ($row['role'] ?? '');
    if (isset($roleCount[$role])) {
        $roleCount[$role]++;
    }
}
assertAb7c($roleCount === ['start' => 1, 'close' => 1, 'cancel' => 1], 'Genau ein Start, ein Abschluss und ein Abbruch');

$hiddenColumn = OrderFulfillmentSettings::normalize([
    'status_catalog' => $keptUsed['status_catalog'],
]);
assertAb7c(isset(ab7cByKey($hiddenColumn['status_catalog'])['abrechnung']), 'Ausgeblendeter Stand bleibt im Katalog lesbar');
$visibleStart = OrderFulfillmentSettings::boardColumnsFromCatalog($keptUsed['status_catalog']);
assertAb7c($visibleStart === OrderFulfillmentSettings::BOARD_COLUMN_KEYS, 'Sichtbare Startspalten folgen dem Katalog');

$oldSave = OrderFulfillmentSettings::storedFromPost([
    'enabled' => '1',
    'modules' => ['board' => '1'],
    'board_columns_set' => '1',
    'board_columns' => ['in_progress', 'done'],
]);
assertAb7c(($oldSave['board_columns'] ?? null) === ['in_progress', 'done'], 'Speichern ohne Katalogfeld hält die Spaltenwahl');
assertAb7c(!array_key_exists('status_catalog', $oldSave), 'Speichern ohne Katalogfeld legt keinen Katalog an');

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
Database::pdo()->exec(
    'CREATE TABLE dg_order_jobs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        fulfillment_status TEXT NOT NULL DEFAULT \'new\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        kind TEXT NOT NULL DEFAULT \'\',
        from_value TEXT NOT NULL DEFAULT \'\',
        to_value TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec("INSERT INTO dg_order_jobs (fulfillment_status) VALUES ('abrechnung')");
Database::pdo()->exec("INSERT INTO dg_order_job_events (kind, from_value, to_value) VALUES ('status', 'new', 'reklamation')");
Database::pdo()->exec("INSERT INTO dg_order_job_events (kind, from_value, to_value) VALUES ('note', 'intern', 'text')");
$used = OrderFulfillmentSettings::usedStatusKeys();
sort($used);
assertAb7c(in_array('abrechnung', $used, true), 'Stand am Kopf gilt als benutzt');
assertAb7c(in_array('new', $used, true) && in_array('reklamation', $used, true), 'Stand in der Historie gilt als benutzt');
assertAb7c(!in_array('intern', $used, true), 'Notiz ohne Standwechsel zählt nicht als Stand');

$fromDb = OrderFulfillmentSettings::storedFromPost(
    [
        'enabled' => '1',
        'status_catalog_set' => '1',
        'board_columns' => OrderFulfillmentSettings::BOARD_COLUMN_KEYS,
        'status_remove' => ['abrechnung' => '1'],
    ],
    $withOwn
);
$fromDbByKey = ab7cByKey($fromDb['status_catalog'] ?? []);
assertAb7c(!empty($fromDbByKey['abrechnung']['hidden']), 'Speichern liest den benutzten Stand aus Kopf und Historie');

$tab = (string) file_get_contents($root . '/views/settings/tab-order-fulfillment.php');
assertAb7c(str_contains($tab, 'class="dg-form"'), 'Einstellungen nutzen dg-form');
assertAb7c(str_contains($tab, 'dg-form-actions'), 'Speichern steht in dg-form-actions');
assertAb7c(str_contains($tab, 'Bearbeitungsstände'), 'Einstellungen zeigen die Bearbeitungsstände');
assertAb7c(str_contains($tab, 'name="status_label['), 'Einstellungen ändern die Bezeichnung');
assertAb7c(str_contains($tab, 'name="status_sort['), 'Einstellungen ändern die Reihenfolge');
assertAb7c(str_contains($tab, 'name="board_columns[]"'), 'Einstellungen wählen die Board-Spalten');
assertAb7c(str_contains($tab, 'name="status_new_label"'), 'Einstellungen legen einen eigenen Stand an');
assertAb7c(str_contains($tab, 'name="status_remove['), 'Einstellungen entfernen einen unbenutzten eigenen Stand');
assertAb7c(str_contains($tab, 'name="status_hidden['), 'Einstellungen blenden einen benutzten Stand aus');
assertAb7c(str_contains($tab, 'bleibt in der Liste sichtbar'), 'Hinweis: ausgeblendete Spalte bleibt in der Liste');
assertAb7c(str_contains($tab, 'dg-table'), 'Katalog steht in einer Tabelle');
assertAb7c(!str_contains($tab, 'labor_rate'), 'Einstellungen zeigen noch keinen Kalkulationssatz');
assertAb7c(!preg_match('/\bAB\d/', $tab), 'Einstellungen ohne Plan-Codes');
assertAb7c(!str_contains($tab, 'document_status'), 'Einstellungen ändern den Belegstatus nicht');

$list = (string) file_get_contents($root . '/views/modules/auftraege.php');
$akte = (string) file_get_contents($root . '/views/modules/auftrag.php');
$board = (string) file_get_contents($root . '/views/modules/auftraege-board.php');
assertAb7c(str_contains($list, 'catalogStatusLabels'), 'Liste liest die Katalogbezeichnung');
assertAb7c(str_contains($akte, 'catalogStatusLabel'), 'Akte liest die Katalogbezeichnung');
assertAb7c(str_contains($board, 'boardCatalogColumns'), 'Board liest die Katalogspalten');

$service = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
assertAb7c(str_contains($service, "'new' => 'Neu'"), 'Wechselregeln bleiben beim Startkatalog');
assertAb7c(str_contains($service, 'catalogStatusLabel'), 'Bezeichnung kommt aus dem Katalog');

echo "AB7c Selftest bestanden.\n";
exit(0);
