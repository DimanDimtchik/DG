<?php
declare(strict_types=1);

/**
 * GT5 — Schritte am Vorgang pflegen. Ohne fremde Instanz-DB.
 * Ende vor Beginn wird abgelehnt. Leerer Beginn erfindet kein Datum.
 * Die Übersicht bleibt ohne Schritte. Das Diagramm ist keine Pflicht dieses Tests.
 *
 * Usage: php bin/zeitplan-gt5-selftest.php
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

final class SettingsStore
{
    /** @var array<string, mixed> */
    public static array $stored = [];

    /**
     * @param array<string, mixed> $defaults
     * @return array<string, mixed>
     */
    public static function get(string $key, array $defaults = []): array
    {
        $value = self::$stored[$key] ?? $defaults;

        return is_array($value) ? $value : $defaults;
    }
}

final class Csrf
{
    public static function token(): string
    {
        return 'test-csrf';
    }
}

$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
if (!defined('DG_INSTANCE_ROOT')) {
    define('DG_INSTANCE_ROOT', DG_ROOT);
}
require $root . '/src/autoload.php';

function assertGt5(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertGt5(str_contains($autoload, 'OrderJobStepService'), 'Autoload kennt den Schrittdienst');

$service = (string) file_get_contents($root . '/src/Order/OrderJobStepService.php');
assertGt5(str_contains($service, 'liegt vor dem Beginn'), 'Dienst lehnt Ende vor Beginn ab');
assertGt5(str_contains($service, "'step'"), 'Speichern schreibt das Ereignis step');
assertGt5(!preg_match('/UPDATE\s+dg_vouchers/i', $service), 'Dienst ändert keinen Beleg');
assertGt5(!preg_match('/document_status\s*=/', $service), 'Dienst setzt keinen Belegstatus');
assertGt5(!preg_match('/\bGT\d/', $service), 'Dienst ohne Plan-Codes');
assertGt5(str_contains($service, 'dg_order_job_step_links'), 'Entfernen prüft die Abhängigkeit');

$schedule = (string) file_get_contents($root . '/src/Order/OrderJobScheduleService.php');
assertGt5(!str_contains($schedule, 'dg_order_job_steps'), 'Übersichtsdienst liest keine Schritte');

$overview = (string) file_get_contents($root . '/views/modules/auftraege-zeitplan.php');
assertGt5(!str_contains($overview, 'dg_order_job_steps'), 'Übersicht liest keine Schritte');
assertGt5(!str_contains($overview, 'order_job_step_'), 'Übersicht pflegt keine Schritte');

$partial = (string) file_get_contents($root . '/views/partials/auftrag-zeitplan-schritte.php');
assertGt5(str_contains($partial, 'order_job_step_create'), 'Akte legt einen Schritt an');
assertGt5(str_contains($partial, 'order_job_step_save'), 'Akte setzt die Tage');
assertGt5(str_contains($partial, 'order_job_step_done'), 'Akte schließt den Schritt');
assertGt5(str_contains($partial, 'order_job_step_reopen'), 'Akte öffnet den Schritt wieder');
assertGt5(str_contains($partial, 'dg-form-actions'), 'Speichern steht in der Aktionszeile');
assertGt5(str_contains($partial, 'CrmDataTable::actionButton'), 'Ändern ist ein Katalog-Button');
assertGt5(str_contains($partial, "'Beginn'") && str_contains($partial, "'Ende'"), 'Tabelle hat Beginn und Ende');
assertGt5(!str_contains($partial, 'order_job_step_link'), 'Akte legt noch keine Abhängigkeit an');
assertGt5(!preg_match('/\bGT\d/', $partial), 'Akte ohne Plan-Codes');
assertGt5(!preg_match('/<a\s+href="[^"]*"(?![^>]*\bdg-button\b)[^>]*>\s*Ändern\s*<\/a>/iu', $partial), 'Kein nackter Ändern-Link');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertGt5(str_contains($view, 'auftrag-zeitplan-schritte'), 'Akte zeigt die Schritte');

$index = (string) file_get_contents($root . '/index.php');
assertGt5(str_contains($index, 'OrderJobStepService::create'), 'Routing legt den Schritt an');
assertGt5(str_contains($index, 'OrderJobStepService::markDone'), 'Routing schließt den Schritt');
assertGt5(str_contains($index, 'OrderJobStepService::reopen'), 'Routing öffnet den Schritt');

$history = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
assertGt5(str_contains($history, "kind === 'step'"), 'Historie kennt den Schritt');

$empty = OrderJobStepService::barFromDates('', '2026-12-20', false, '2026-12-21');
assertGt5($empty['start_date'] === '', 'Leerer Beginn erfindet kein Datum');
assertGt5($empty['shape'] === 'marker', 'Ohne Beginn steht eine Marke');
assertGt5($empty['marker_date'] === '2026-12-20', 'Marke liegt auf dem Ende');
assertGt5($empty['hint'] === 'Beginn nicht gesetzt', 'Hinweis Beginn nicht gesetzt');

$bar = OrderJobStepService::barFromDates('2026-12-02', '2026-12-05', false, '2026-12-21');
assertGt5($bar['shape'] === 'bar', 'Beginn und Ende ergeben einen Balken');
assertGt5($bar['overdue'] === true, 'Ende vor heute ist überfällig');
$doneBar = OrderJobStepService::barFromDates('2026-12-02', '2026-12-05', true, '2026-12-21');
assertGt5($doneBar['overdue'] === false, 'Fertig ist nicht überfällig');
$open = OrderJobStepService::barFromDates('', '', false, '2026-12-21');
assertGt5($open['shape'] === 'none' && $open['hint'] === 'ohne Termin', 'Ohne Tag kein Balken');
assertGt5($open['start_date'] === '' && $open['end_date'] === '', 'Leere Tage bleiben leer');

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

Database::pdo()->exec(
    'CREATE TABLE dg_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        display_name TEXT NOT NULL DEFAULT \'\',
        username TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_vouchers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        parent_voucher_id INTEGER NULL,
        document_kind TEXT NOT NULL DEFAULT \'\',
        document_status TEXT NOT NULL DEFAULT \'\',
        contact_id INTEGER NULL,
        description TEXT NOT NULL DEFAULT \'\',
        delivery_date TEXT NULL,
        invoice_number TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_jobs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        root_voucher_id INTEGER NOT NULL UNIQUE,
        contact_id INTEGER NULL,
        fulfillment_status TEXT NOT NULL DEFAULT \'new\',
        owner_user_id INTEGER NULL,
        due_date TEXT NULL,
        start_date TEXT NULL,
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
        kind TEXT NOT NULL,
        from_value TEXT NOT NULL DEFAULT \'\',
        to_value TEXT NOT NULL DEFAULT \'\',
        note TEXT NOT NULL DEFAULT \'\',
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_steps (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        title TEXT NOT NULL DEFAULT \'\',
        start_date TEXT NULL,
        end_date TEXT NULL,
        sort_order INTEGER NOT NULL DEFAULT 0,
        done_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_step_links (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        predecessor_step_id INTEGER NOT NULL,
        successor_step_id INTEGER NOT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec("INSERT INTO dg_users (id, display_name, username) VALUES (1, 'Prüfer', 'pruefer')");
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, document_kind, document_status, delivery_date, invoice_number)
     VALUES (10, 'work_order', 'open', '2026-12-31', 'AB-10')"
);
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, document_kind, document_status, delivery_date, invoice_number)
     VALUES (11, 'work_order', 'open', '2026-12-20', 'AB-11')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, fulfillment_status, due_date, start_date, title)
     VALUES (1, 10, 'in_progress', '2026-12-15', '2026-12-02', 'Zuschnitt')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, fulfillment_status, due_date, start_date, title)
     VALUES (2, 11, 'new', NULL, NULL, 'Montage')"
);

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['gantt' => false],
];
$rejectedOff = false;
try {
    OrderJobStepService::create(1, 'Sägen', '2026-12-02', '2026-12-04', 1);
} catch (InvalidArgumentException $e) {
    $rejectedOff = str_contains($e->getMessage(), 'ausgeschaltet');
}
assertGt5($rejectedOff, 'Ausgeschalteter Zeitplan legt keinen Schritt an');
assertGt5((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_steps')->fetchColumn() === 0, 'Abgelehntes Anlegen schreibt keinen Schritt');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['gantt' => true],
];
assertGt5(OrderJobStepService::moduleOn(), 'Zeitplan ist an');

$created = OrderJobStepService::create(1, 'Sägen', '2026-12-02', '2026-12-04', 1);
assertGt5(($created['title'] ?? '') === 'Sägen', 'Bezeichnung wird gespeichert');
assertGt5(($created['start_date'] ?? '') === '2026-12-02', 'Beginn wird gespeichert');
assertGt5(($created['end_date'] ?? '') === '2026-12-04', 'Ende wird gespeichert');
assertGt5(($created['shape'] ?? '') === 'bar', 'Gesetzte Tage ergeben einen Balken');
assertGt5(empty($created['done']), 'Neuer Schritt ist offen');

$blank = OrderJobStepService::create(1, 'Ohne Tag', '', '', 1);
assertGt5(($blank['start_date'] ?? 'x') === '' && ($blank['end_date'] ?? 'x') === '', 'Leere Tage bleiben leer');
assertGt5(($blank['hint'] ?? '') === 'ohne Termin', 'Ohne Tag der Hinweis ohne Termin');

$marker = OrderJobStepService::create(1, 'Nur Ende', '', '2026-12-10', 1);
assertGt5(($marker['start_date'] ?? 'x') === '', 'Nur Ende erfindet keinen Beginn');
assertGt5(($marker['shape'] ?? '') === 'marker', 'Nur Ende steht als Marke');
assertGt5(($marker['hint'] ?? '') === 'Beginn nicht gesetzt', 'Nur Ende nennt den fehlenden Beginn');

$rejectedOrder = false;
try {
    OrderJobStepService::create(1, 'Falsch', '2026-12-10', '2026-12-08', 1);
} catch (InvalidArgumentException $e) {
    $rejectedOrder = str_contains($e->getMessage(), 'vor dem Beginn');
}
assertGt5($rejectedOrder, 'Ende vor Beginn wird abgelehnt');
assertGt5(
    (int) Database::pdo()->query("SELECT COUNT(*) FROM dg_order_job_steps WHERE title = 'Falsch'")->fetchColumn() === 0,
    'Abgelehntes Ende schreibt keinen Schritt'
);

$rejectedDay = false;
try {
    OrderJobStepService::save(1, (int) $created['id'], 'Sägen', '2026-02-31', '2026-12-04', 1);
} catch (InvalidArgumentException $e) {
    $rejectedDay = str_contains($e->getMessage(), 'Beginn');
}
assertGt5($rejectedDay, 'Ungültiger Beginn wird abgelehnt');

$saved = OrderJobStepService::save(1, (int) $created['id'], 'Sägen fein', '2026-12-03', '2026-12-06', 1);
assertGt5(($saved['title'] ?? '') === 'Sägen fein', 'Bezeichnung lässt sich ändern');
assertGt5(($saved['start_date'] ?? '') === '2026-12-03' && ($saved['end_date'] ?? '') === '2026-12-06', 'Tage lassen sich setzen');

$foreign = false;
try {
    OrderJobStepService::save(2, (int) $created['id'], 'Fremd', '2026-12-03', '2026-12-06', 1);
} catch (InvalidArgumentException $e) {
    $foreign = str_contains($e->getMessage(), 'nicht gefunden');
}
assertGt5($foreign, 'Schritt eines anderen Vorgangs bleibt unberührt');

$done = OrderJobStepService::markDone(1, (int) $created['id'], 1);
assertGt5(!empty($done['done']) && ($done['status_label'] ?? '') === 'fertig', 'Schritt wird fertig');
$again = OrderJobStepService::markDone(1, (int) $created['id'], 1);
assertGt5(!empty($again['done']), 'Erneutes Fertig bleibt fertig');
$reopened = OrderJobStepService::reopen(1, (int) $created['id'], 1);
assertGt5(empty($reopened['done']) && ($reopened['done_at'] ?? 'x') === '', 'Schritt lässt sich wieder öffnen');

$chart = OrderJobStepService::chartForJob(1, 'tag', '2026-12-21');
assertGt5(($chart['from'] ?? '') === '2026-12-02' && ($chart['to'] ?? '') !== '', 'Zeitraum folgt den gesetzten Tagen');
$chartLabels = array_map(static fn (array $row): string => (string) ($row['label'] ?? ''), $chart['rows']);
assertGt5(in_array('Zuschnitt', $chartLabels, true) && in_array('Sägen fein', $chartLabels, true), 'Einzelansicht kennt Auftrag und Schritt');
$stepChart = null;
foreach ($chart['rows'] as $row) {
    if (($row['label'] ?? '') === 'Sägen fein') {
        $stepChart = $row;
    }
}
assertGt5(is_array($stepChart) && ($stepChart['shape'] ?? '') === 'bar', 'Schritt liegt als Balken');
assertGt5((int) ($stepChart['span'] ?? 0) > 0, 'Balken hat eine Breite auf der Achse');

$week = OrderJobStepService::chartForJob(1, 'woche', '2026-12-21');
assertGt5(($week['scale'] ?? '') === 'woche', 'Woche ist wählbar');

$list = OrderJobStepService::listForJob(1, '2026-12-21');
assertGt5(count($list) === 3, 'Liste zeigt die Schritte dieses Vorgangs');
assertGt5(OrderJobStepService::listForJob(2) === [], 'Anderer Vorgang hat keine Schritte');

$historyRows = OrderJobService::historyForJob(1);
$stepEvents = array_values(array_filter(
    $historyRows,
    static fn (array $row): bool => ($row['kind'] ?? '') === 'step'
));
assertGt5($stepEvents !== [], 'Historie enthält den Schritt');
assertGt5(($stepEvents[0]['kind_label'] ?? '') === 'Schritt', 'Historie nennt den Schritt');
assertGt5(str_contains((string) ($stepEvents[0]['to_label'] ?? ''), 'Sägen'), 'Historie zeigt die Bezeichnung');
assertGt5(str_contains((string) ($stepEvents[0]['to_label'] ?? ''), '02.12.2026'), 'Historie zeigt den Beginn');

$voucher = OrderJobRepository::findVoucher(10);
assertGt5(is_array($voucher) && ($voucher['delivery_date'] ?? '') === '2026-12-31', 'Lieferdatum bleibt');
assertGt5(is_array($voucher) && ($voucher['document_status'] ?? '') === 'open', 'Belegstatus bleibt');
$job = OrderJobRepository::findById(1);
assertGt5(is_array($job) && ($job['start_date'] ?? '') === '2026-12-02', 'Beginn am Kopf bleibt');
assertGt5(is_array($job) && ($job['due_date'] ?? '') === '2026-12-15', 'Frist am Kopf bleibt');

Database::pdo()->exec(
    'INSERT INTO dg_order_job_step_links (job_id, predecessor_step_id, successor_step_id, created_by)
     VALUES (1, ' . (int) $blank['id'] . ', ' . (int) $marker['id'] . ', 1)'
);
$blocked = false;
try {
    OrderJobStepService::remove(1, (int) $blank['id'], 1);
} catch (InvalidArgumentException $e) {
    $blocked = str_contains($e->getMessage(), 'Abhängigkeit');
}
assertGt5($blocked, 'Schritt mit Abhängigkeit bleibt');
assertGt5(OrderJobStepService::findForJob(1, (int) $blank['id']) !== null, 'Gesperrter Schritt ist noch da');

Database::pdo()->exec('DELETE FROM dg_order_job_step_links');
OrderJobStepService::remove(1, (int) $blank['id'], 1);
assertGt5(OrderJobStepService::findForJob(1, (int) $blank['id']) === null, 'Schritt ohne Abhängigkeit lässt sich entfernen');

$eventCount = (int) Database::pdo()->query("SELECT COUNT(*) FROM dg_order_job_events WHERE kind = 'step'")->fetchColumn();
assertGt5($eventCount >= 6, 'Anlegen, Ändern, Fertig, Öffnen und Entfernen schreiben Ereignisse');

$fmtDate = static function (string $iso): string {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) !== 1) {
        return $iso !== '' ? $iso : '—';
    }

    return $m[3] . '.' . $m[2] . '.' . $m[1];
};
$jobId = 1;
$orderJobStepChart = OrderJobStepService::chartForJob(1, 'tag', '2026-12-21');
$orderJobStepRows = OrderJobStepService::listForJob(1, '2026-12-21');
$orderJobStepEdit = OrderJobStepService::findForJob(1, (int) $created['id']);
ob_start();
require $root . '/views/partials/auftrag-zeitplan-schritte.php';
$html = (string) ob_get_clean();
assertGt5(str_contains($html, 'Sägen fein'), 'Gerenderte Liste zeigt den Schritt');
assertGt5(str_contains($html, '03.12.2026') && str_contains($html, '06.12.2026'), 'Gerenderte Tabelle zeigt Beginn und Ende');
assertGt5(str_contains($html, 'Schritt anlegen'), 'Gerenderte Akte kann einen Schritt anlegen');
assertGt5(str_contains($html, 'Schritt speichern'), 'Gerenderte Akte kann die Tage setzen');
assertGt5(str_contains($html, 'Fertig') && str_contains($html, 'Entfernen'), 'Gerenderte Liste kann fertig setzen und entfernen');
assertGt5(str_contains($html, 'Beginn nicht gesetzt'), 'Gerenderte Liste nennt den fehlenden Beginn');
assertGt5(!str_contains($html, 'GT5'), 'Gerenderte Akte ohne Plan-Code');

$voucherAfter = OrderJobRepository::findVoucher(10);
assertGt5(is_array($voucherAfter) && ($voucherAfter['delivery_date'] ?? '') === '2026-12-31', 'Lieferdatum bleibt nach dem Entfernen');
assertGt5(is_array($voucherAfter) && ($voucherAfter['document_status'] ?? '') === 'open', 'Belegstatus bleibt nach dem Entfernen');

echo "GT5 Selftest bestanden.\n";
