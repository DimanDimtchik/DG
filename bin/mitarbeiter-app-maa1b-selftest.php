<?php
declare(strict_types=1);

/**
 * MAA1b — CRM-Akte weist Kontakte zu und löst die Zuweisung. Ohne fremde Instanz-DB.
 * Keine App, keine Staff-API.
 *
 * Usage: php bin/mitarbeiter-app-maa1b-selftest.php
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

final class MigrationRunner
{
    public static function runPending(): void
    {
        // Selftest legt das Schema selbst an.
    }
}

$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}

function assertMaa1b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$servicePath = $root . '/src/Order/OrderJobAssigneeService.php';
assertMaa1b(is_file($servicePath), 'Dienst zum Zuweisen und Lösen ist vorhanden');
assertMaa1b(is_file($root . '/database/migrations/194_order_job_assignees.sql'), 'Schema der Zuweisung ist vorhanden');

$service = (string) file_get_contents($servicePath);
assertMaa1b(str_contains($service, 'function assign('), 'Dienst weist zu');
assertMaa1b(str_contains($service, 'function release('), 'Dienst löst die Zuweisung');
assertMaa1b(str_contains($service, 'released_at = CURRENT_TIMESTAMP'), 'Lösen setzt das Ende');
assertMaa1b(!preg_match('/DELETE\s+FROM\s+dg_order_job_assignees/i', $service), 'Lösen löscht die Zeile nicht');
assertMaa1b(!str_contains($service, 'owner_user_id ='), 'Verantwortlicher im Büro wird nicht umgeschrieben');
assertMaa1b(!preg_match('/\b(amount|price|margin|euro|netto|brutto)\b/i', $service), 'Dienst nennt keine Beträge');
assertMaa1b(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $service), 'Dienst ohne Tenant-Hardcode');
assertMaa1b(str_contains($service, 'dg_eigenmitarbeiter'), 'nur Kontakte mit Mitarbeiterrolle');
assertMaa1b(str_contains($service, 'insertEvent'), 'Zuweisen und Lösen schreiben die Historie');

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertMaa1b(str_contains($autoload, 'OrderJobAssigneeService'), 'Autoload kennt den Zuweisungsdienst');

$index = (string) file_get_contents($root . '/index.php');
assertMaa1b(str_contains($index, 'order_job_assignee_save'), 'Akte nimmt das Zuweisen per POST an');
assertMaa1b(str_contains($index, 'order_job_assignee_release'), 'Akte nimmt das Lösen per POST an');
assertMaa1b(str_contains($index, 'OrderJobAssigneeService::assign'), 'POST ruft das Zuweisen auf');
assertMaa1b(str_contains($index, 'OrderJobAssigneeService::release'), 'POST ruft das Lösen auf');
assertMaa1b(str_contains($index, '$orderJobOwnLocked'), 'Teilrecht bleibt am eigenen Kopf');
assertMaa1b(!str_contains($index, '/api/mobile/staff/jobs'), 'noch keine Staff-Liste der Aufträge');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertMaa1b(str_contains($view, 'OrderJobAssigneeService::listForJob'), 'Akte liest die Zuweisungen');
assertMaa1b(str_contains($view, 'order_job_assignee_save'), 'Akte hat das Formular zum Zuweisen');
assertMaa1b(str_contains($view, 'order_job_assignee_release'), 'Akte hat das Lösen');
assertMaa1b(str_contains($view, 'OrderUiText::e(\'Zugewiesen\')'), 'sichtbarer Text läuft über den Auftragskatalog');
assertMaa1b(str_contains($view, 'dg-form-actions'), 'Speichern sitzt in den Formularaktionen');
assertMaa1b(str_contains($view, 'dg-button dg-button--small'), 'Lösen ist eine Tabellenaktion');
$assigneeStart = strpos($view, "OrderUiText::e('Zugewiesen')");
$assigneeEnd = $assigneeStart === false ? false : strpos($view, "OrderUiText::e('Zeitraum')", $assigneeStart);
$assigneePanel = ($assigneeStart !== false && $assigneeEnd !== false && $assigneeEnd > $assigneeStart)
    ? substr($view, $assigneeStart, $assigneeEnd - $assigneeStart)
    : '';
assertMaa1b($assigneePanel !== '', 'Akte hat den Bereich der Zuweisung');
assertMaa1b(!preg_match('/\b(€|EUR|Betrag|Marge|Preis)\b/u', $assigneePanel), 'Zuweisung in der Akte zeigt keine Beträge');

$mobile = (string) file_get_contents($root . '/src/Mobile/MobileStaffApi.php');
assertMaa1b(!str_contains($mobile, 'dg_order_job_assignees'), 'Staff-API liest die Zuweisung in diesem Schritt noch nicht');

$de = json_decode((string) file_get_contents($root . '/locales/de/orders.json'), true);
$en = json_decode((string) file_get_contents($root . '/locales/en/orders.json'), true);
assertMaa1b(is_array($de) && is_array($en), 'Auftragskatalog Deutsch und Englisch ist lesbar');
assertMaa1b(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Auftragsschlüssel');
foreach ([
    'Zugewiesen',
    'Zuweisen',
    'Lösen',
    'Gelöst',
    'Mitarbeiter zuweisen',
    'Mitarbeiter zugewiesen.',
    'Zuweisung gelöst.',
    'Dieser Kontakt hat nicht die Rolle Mitarbeiter.',
    'Dieser Mitarbeiter ist diesem Auftrag schon zugewiesen.',
    'Jeder Standwechsel und jede Zuweisung bleibt mit Person und Zeitpunkt lesbar.',
] as $german) {
    $found = false;
    foreach ($de as $key => $text) {
        if ($text === $german) {
            $found = is_string($en[$key] ?? null) && trim((string) $en[$key]) !== '' && $en[$key] !== $key;
            break;
        }
    }
    assertMaa1b($found, 'Katalog hat Deutsch und Englisch: ' . $german);
}

require $root . '/src/autoload.php';

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

Database::pdo()->exec(
    'CREATE TABLE dg_vouchers (
        id INTEGER PRIMARY KEY AUTOINCREMENT
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL DEFAULT \'\',
        display_name TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_contacts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        display_name TEXT NOT NULL DEFAULT \'\',
        company_name TEXT NOT NULL DEFAULT \'\',
        first_name TEXT NOT NULL DEFAULT \'\',
        last_name TEXT NOT NULL DEFAULT \'\',
        contact_role TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_jobs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        root_voucher_id INTEGER NOT NULL,
        contact_id INTEGER NULL,
        fulfillment_status TEXT NOT NULL DEFAULT \'new\',
        owner_user_id INTEGER NULL,
        due_date TEXT NULL,
        title TEXT NOT NULL DEFAULT \'\',
        closed_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        kind TEXT NOT NULL DEFAULT \'\',
        from_value TEXT NOT NULL DEFAULT \'\',
        to_value TEXT NOT NULL DEFAULT \'\',
        note TEXT NOT NULL DEFAULT \'\',
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_assignees (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        contact_id INTEGER NOT NULL,
        assigned_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        released_at TEXT NULL,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE UNIQUE INDEX uq_order_job_assignees_open
     ON dg_order_job_assignees (job_id, contact_id)
     WHERE released_at IS NULL'
);

Database::pdo()->exec("INSERT INTO dg_users (id, username, display_name) VALUES (1, 'buero', 'Büro'), (2, 'teil', 'Teilrecht')");
Database::pdo()->exec(
    "INSERT INTO dg_contacts (id, display_name, contact_role) VALUES
        (1, 'Anna Beispiel', 'dg_eigenmitarbeiter'),
        (2, 'Bernd Beispiel', 'mitarbeiter'),
        (3, 'Kunde Beispiel', 'dg_kunde'),
        (4, 'Admin Kontakt', 'administrator')"
);
Database::pdo()->exec('INSERT INTO dg_vouchers (id) VALUES (10), (11)');
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, owner_user_id, title)
     VALUES (10, 10, 3, 'new', 2, 'Eigener Kopf'),
            (11, 11, 3, 'new', 1, 'Fremder Kopf')"
);

$customerRejected = false;
try {
    OrderJobAssigneeService::assign(10, 3, 2, true);
} catch (InvalidArgumentException $e) {
    $customerRejected = str_contains($e->getMessage(), 'Rolle Mitarbeiter');
}
assertMaa1b($customerRejected, 'Kontakt ohne Mitarbeiterrolle wird abgelehnt');

$foreignRejected = false;
try {
    OrderJobAssigneeService::assign(11, 1, 2, true);
} catch (InvalidArgumentException $e) {
    $foreignRejected = str_contains($e->getMessage(), 'Verantwortliche');
}
assertMaa1b($foreignRejected, 'Teilrecht weist am fremden Kopf nicht zu');

$assigned = OrderJobAssigneeService::assign(10, 1, 2, true);
assertMaa1b((int) ($assigned['contact_id'] ?? 0) === 1, 'Teilrecht weist am eigenen Kopf zu');
assertMaa1b(!empty($assigned['open']), 'neue Zuweisung bleibt offen');

$owner = (int) Database::pdo()->query('SELECT owner_user_id FROM dg_order_jobs WHERE id = 10')->fetchColumn();
assertMaa1b($owner === 2, 'Verantwortlicher im Büro bleibt');

$duplicateRejected = false;
try {
    OrderJobAssigneeService::assign(10, 1, 2, true);
} catch (InvalidArgumentException $e) {
    $duplicateRejected = str_contains($e->getMessage(), 'schon zugewiesen');
}
assertMaa1b($duplicateRejected, 'zweite offene Zuweisung desselben Kontakts wird abgelehnt');

OrderJobAssigneeService::assign(10, 2, 1, false);
$openCount = (int) Database::pdo()->query(
    'SELECT COUNT(*) FROM dg_order_job_assignees WHERE job_id = 10 AND released_at IS NULL'
)->fetchColumn();
assertMaa1b($openCount === 2, 'mehrere Kontakte je Kopf sind erlaubt');

$fullOnForeign = OrderJobAssigneeService::assign(11, 4, 1, false);
assertMaa1b((int) ($fullOnForeign['job_id'] ?? 0) === 11, 'Vollrecht weist an jedem Kopf zu');

$options = OrderJobAssigneeService::staffOptions(10);
$optionIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $options);
assertMaa1b(!in_array(1, $optionIds, true) && !in_array(2, $optionIds, true), 'offen zugewiesene Kontakte fehlen in der Auswahl');
assertMaa1b(in_array(4, $optionIds, true), 'Mitarbeiterrolle Administrator bleibt wählbar');
assertMaa1b(!in_array(3, $optionIds, true), 'Kundenkontakt fehlt in der Auswahl');

$firstId = (int) ($assigned['id'] ?? 0);
OrderJobAssigneeService::release(10, $firstId, 2, true);
$kept = Database::pdo()->query(
    'SELECT released_at FROM dg_order_job_assignees WHERE id = ' . $firstId
)->fetch(PDO::FETCH_ASSOC);
assertMaa1b(is_array($kept) && trim((string) ($kept['released_at'] ?? '')) !== '', 'Lösen setzt das Ende');
$rowCount = (int) Database::pdo()->query(
    'SELECT COUNT(*) FROM dg_order_job_assignees WHERE id = ' . $firstId
)->fetchColumn();
assertMaa1b($rowCount === 1, 'gelöste Zeile bleibt');

$againRejected = false;
try {
    OrderJobAssigneeService::release(10, $firstId, 2, true);
} catch (InvalidArgumentException $e) {
    $againRejected = str_contains($e->getMessage(), 'schon gelöst');
}
assertMaa1b($againRejected, 'erneutes Lösen wird abgelehnt');

$reassigned = OrderJobAssigneeService::assign(10, 1, 2, true);
assertMaa1b((int) ($reassigned['id'] ?? 0) !== $firstId, 'erneutes Zuweisen nach dem Lösen ist eine neue Zeile');
$annaRows = (int) Database::pdo()->query(
    'SELECT COUNT(*) FROM dg_order_job_assignees WHERE job_id = 10 AND contact_id = 1'
)->fetchColumn();
assertMaa1b($annaRows === 2, 'die alte Zeile bleibt nach dem erneuten Zuweisen');

$events = OrderJobRepository::listEvents(10);
$kinds = array_map(static fn (array $row): string => (string) ($row['kind'] ?? ''), $events);
assertMaa1b(in_array('assign', $kinds, true), 'Historie enthält die Zuweisung');
$notes = array_map(static fn (array $row): string => (string) ($row['note'] ?? ''), $events);
assertMaa1b(in_array('zugewiesen', $notes, true) && in_array('gelöst', $notes, true), 'Historie hält Zuweisen und Lösen fest');

$presented = OrderJobAssigneeService::presentHistory([
    [
        'kind' => 'assign',
        'from_value' => '',
        'to_value' => 'Anna Beispiel',
        'note' => 'zugewiesen',
        'from_label' => '—',
        'to_label' => 'Anna Beispiel',
    ],
    [
        'kind' => 'assign',
        'from_value' => 'Anna Beispiel',
        'to_value' => '',
        'note' => 'gelöst',
        'from_label' => 'Anna Beispiel',
        'to_label' => '—',
    ],
    [
        'kind' => 'status',
        'from_label' => 'Neu',
        'to_label' => 'Geplant',
    ],
]);
assertMaa1b(($presented[0]['to_label'] ?? '') === 'Anna Beispiel · Zugewiesen', 'Historie zeigt die Zuweisung');
assertMaa1b(($presented[1]['to_label'] ?? '') === 'Gelöst', 'Historie zeigt das Lösen');
assertMaa1b(($presented[2]['to_label'] ?? '') === 'Geplant', 'Standwechsel in der Historie bleibt');

$status = (string) Database::pdo()->query('SELECT fulfillment_status FROM dg_order_jobs WHERE id = 10')->fetchColumn();
assertMaa1b($status === 'new', 'Zuweisen ändert den Bearbeitungsstand nicht');

echo "MAA1b Selftest bestanden.\n";
