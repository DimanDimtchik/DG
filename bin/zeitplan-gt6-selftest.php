<?php
declare(strict_types=1);

/**
 * GT6 — Abhängigkeit Ende vor Anfang. Ohne fremde Instanz-DB.
 * Kreis A nach B nach A wird abgelehnt. Fremder Vorgang und Selbstbezug ebenso.
 * Fehlt Beginn oder Ende, wird der Schritt genannt. Tage werden nicht verschoben.
 *
 * Usage: php bin/zeitplan-gt6-selftest.php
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

function assertGt6(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertGt6(str_contains($autoload, 'OrderJobStepLinkService'), 'Autoload kennt den Abhängigkeitsdienst');

$service = (string) file_get_contents($root . '/src/Order/OrderJobStepLinkService.php');
assertGt6(str_contains($service, 'Kreis'), 'Dienst lehnt einen Kreis ab');
assertGt6(str_contains($service, 'von sich selbst'), 'Dienst lehnt den Selbstbezug ab');
assertGt6(str_contains($service, 'Folgetag'), 'Nachfolger beginnt erst am Folgetag');
assertGt6(str_contains($service, "'step'"), 'Speichern schreibt das Ereignis step');
assertGt6(!preg_match('/UPDATE\s+dg_vouchers/i', $service), 'Dienst ändert keinen Beleg');
assertGt6(!preg_match('/document_status\s*=/', $service), 'Dienst setzt keinen Belegstatus');
assertGt6(!preg_match('/\bGT\d/', $service), 'Dienst ohne Plan-Codes');
assertGt6(!preg_match('/UPDATE\s+dg_order_job_steps/i', $service), 'Dienst verschiebt keine Schritt-Tage');

$steps = (string) file_get_contents($root . '/src/Order/OrderJobStepService.php');
assertGt6(str_contains($steps, 'assertStepKeepsLinks'), 'Neue Tage prüfen die bestehende Abhängigkeit');

$schedule = (string) file_get_contents($root . '/src/Order/OrderJobScheduleService.php');
assertGt6(!str_contains($schedule, 'dg_order_job_step_links'), 'Übersichtsdienst liest keine Abhängigkeiten');

$overview = (string) file_get_contents($root . '/views/modules/auftraege-zeitplan.php');
assertGt6(!str_contains($overview, 'order_job_step_link'), 'Übersicht pflegt keine Abhängigkeit');

$partial = (string) file_get_contents($root . '/views/partials/auftrag-zeitplan-schritte.php');
assertGt6(str_contains($partial, 'order_job_step_link_add'), 'Akte legt eine Abhängigkeit an');
assertGt6(str_contains($partial, 'order_job_step_link_remove'), 'Akte löst eine Abhängigkeit');
assertGt6(str_contains($partial, 'dg-form-actions'), 'Speichern steht in der Aktionszeile');
assertGt6(str_contains($partial, 'Abhängigkeit anlegen'), 'Akte nennt das Anlegen');
assertGt6(str_contains($partial, 'Lösen'), 'Akte kann die Abhängigkeit lösen');
assertGt6(!preg_match('/\bGT\d/', $partial), 'Akte ohne Plan-Codes');
assertGt6(!preg_match('/<a\s+href="[^"]*"(?![^>]*\bdg-button\b)[^>]*>\s*Lösen\s*<\/a>/iu', $partial), 'Kein nackter Lösen-Link');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertGt6(str_contains($view, 'OrderJobStepLinkService::listForJob'), 'Akte liest die Abhängigkeiten');

$index = (string) file_get_contents($root . '/index.php');
assertGt6(str_contains($index, 'OrderJobStepLinkService::add'), 'Routing legt die Abhängigkeit an');
assertGt6(str_contains($index, 'OrderJobStepLinkService::remove'), 'Routing löst die Abhängigkeit');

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
    'modules' => ['gantt' => true],
];
assertGt6(OrderJobStepLinkService::moduleOn(), 'Zeitplan ist an');

$stepA = OrderJobStepService::create(1, 'Sägen', '2026-12-02', '2026-12-04', 1);
$stepB = OrderJobStepService::create(1, 'Schleifen', '2026-12-05', '2026-12-07', 1);
$stepC = OrderJobStepService::create(1, 'Lackieren', '2026-12-08', '2026-12-10', 1);
$blank = OrderJobStepService::create(1, 'Ohne Tag', '', '', 1);
$sameDay = OrderJobStepService::create(1, 'Gleicher Tag', '2026-12-04', '2026-12-06', 1);
$foreign = OrderJobStepService::create(2, 'Fremd', '2026-12-02', '2026-12-04', 1);

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['gantt' => false],
];
$rejectedOff = false;
try {
    OrderJobStepLinkService::add(1, (int) $stepA['id'], (int) $stepB['id'], 1);
} catch (InvalidArgumentException $e) {
    $rejectedOff = str_contains($e->getMessage(), 'ausgeschaltet');
}
assertGt6($rejectedOff, 'Ausgeschalteter Zeitplan legt keine Abhängigkeit an');
assertGt6((int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_step_links')->fetchColumn() === 0, 'Abgelehntes Anlegen schreibt keine Kante');

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['gantt' => true],
];

$linked = OrderJobStepLinkService::add(1, (int) $stepA['id'], (int) $stepB['id'], 1);
assertGt6(($linked['predecessor_title'] ?? '') === 'Sägen', 'Vorgänger wird gespeichert');
assertGt6(($linked['successor_title'] ?? '') === 'Schleifen', 'Nachfolger wird gespeichert');
assertGt6(($linked['predecessor_end'] ?? '') === '2026-12-04', 'Ende des Vorgängers bleibt');
assertGt6(($linked['successor_start'] ?? '') === '2026-12-05', 'Beginn des Nachfolgers bleibt');

$afterA = OrderJobStepService::findForJob(1, (int) $stepA['id']);
$afterB = OrderJobStepService::findForJob(1, (int) $stepB['id']);
assertGt6(is_array($afterA) && ($afterA['start_date'] ?? '') === '2026-12-02' && ($afterA['end_date'] ?? '') === '2026-12-04', 'Vorgänger-Tage unverändert');
assertGt6(is_array($afterB) && ($afterB['start_date'] ?? '') === '2026-12-05' && ($afterB['end_date'] ?? '') === '2026-12-07', 'Nachfolger-Tage unverändert');

OrderJobStepLinkService::add(1, (int) $stepB['id'], (int) $stepC['id'], 1);
assertGt6(count(OrderJobStepLinkService::listForJob(1)) === 2, 'Zwei Kanten am selben Vorgang');
assertGt6(OrderJobStepLinkService::listForJob(2) === [], 'Anderer Vorgang hat keine Kante');

$cycle = false;
$cycleMessage = '';
try {
    OrderJobStepLinkService::add(1, (int) $stepC['id'], (int) $stepA['id'], 1);
} catch (InvalidArgumentException $e) {
    $cycleMessage = $e->getMessage();
    $cycle = str_contains($cycleMessage, 'Kreis');
}
assertGt6($cycle, 'Kreis A nach B nach A wird abgelehnt');
assertGt6(
    (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_step_links WHERE job_id = 1')->fetchColumn() === 2,
    'Abgelehnter Kreis schreibt keine Kante'
);

$directCycle = false;
try {
    OrderJobStepLinkService::add(1, (int) $stepB['id'], (int) $stepA['id'], 1);
} catch (InvalidArgumentException $e) {
    $directCycle = str_contains($e->getMessage(), 'Kreis');
}
assertGt6($directCycle, 'Kreis aus zwei Abhängigkeiten wird abgelehnt');

$self = false;
try {
    OrderJobStepLinkService::add(1, (int) $stepA['id'], (int) $stepA['id'], 1);
} catch (InvalidArgumentException $e) {
    $self = str_contains($e->getMessage(), 'selbst');
}
assertGt6($self, 'Selbstbezug wird abgelehnt');

$foreignLink = false;
try {
    OrderJobStepLinkService::add(1, (int) $stepA['id'], (int) $foreign['id'], 1);
} catch (InvalidArgumentException $e) {
    $foreignLink = str_contains($e->getMessage(), 'nicht gefunden');
}
assertGt6($foreignLink, 'Schritt eines anderen Vorgangs wird abgelehnt');

$missing = false;
$missingMessage = '';
try {
    OrderJobStepLinkService::add(1, (int) $stepA['id'], (int) $blank['id'], 1);
} catch (InvalidArgumentException $e) {
    $missingMessage = $e->getMessage();
    $missing = str_contains($missingMessage, 'Ohne Tag');
}
assertGt6($missing, 'Fehlender Tag nennt den Schritt');
assertGt6(str_contains($missingMessage, 'Beginn') || str_contains($missingMessage, 'Ende'), 'Fehlender Tag nennt Beginn oder Ende');

$overlap = false;
$overlapMessage = '';
try {
    OrderJobStepLinkService::add(1, (int) $stepA['id'], (int) $sameDay['id'], 1);
} catch (InvalidArgumentException $e) {
    $overlapMessage = $e->getMessage();
    $overlap = str_contains($overlapMessage, '04.12.2026');
}
assertGt6($overlap, 'Beginn am Ende des Vorgängers wird abgelehnt');
assertGt6(str_contains($overlapMessage, '04.12.2026') && substr_count($overlapMessage, '04.12.2026') >= 2, 'Ablehnung nennt beide Daten');
$sameAfter = OrderJobStepService::findForJob(1, (int) $sameDay['id']);
assertGt6(is_array($sameAfter) && ($sameAfter['start_date'] ?? '') === '2026-12-04', 'Abgelehnte Kante verschiebt den Nachfolger nicht');

$duplicate = false;
try {
    OrderJobStepLinkService::add(1, (int) $stepA['id'], (int) $stepB['id'], 1);
} catch (InvalidArgumentException $e) {
    $duplicate = str_contains($e->getMessage(), 'schon gesetzt');
}
assertGt6($duplicate, 'Dieselbe Abhängigkeit wird nicht doppelt gesetzt');

$breakDates = false;
try {
    OrderJobStepService::save(1, (int) $stepB['id'], 'Schleifen', '2026-12-04', '2026-12-07', 1);
} catch (InvalidArgumentException $e) {
    $breakDates = str_contains($e->getMessage(), '04.12.2026');
}
assertGt6($breakDates, 'Neue Tage, die die Kante brechen, werden abgelehnt');
$stillB = OrderJobStepService::findForJob(1, (int) $stepB['id']);
assertGt6(is_array($stillB) && ($stillB['start_date'] ?? '') === '2026-12-05', 'Abgelehntes Ändern lässt den Beginn');

$clearDates = false;
try {
    OrderJobStepService::save(1, (int) $stepA['id'], 'Sägen', '', '2026-12-04', 1);
} catch (InvalidArgumentException $e) {
    $clearDates = str_contains($e->getMessage(), 'Sägen');
}
assertGt6($clearDates, 'Leerer Beginn an einer Kante wird abgelehnt');

$kept = OrderJobStepService::save(1, (int) $stepC['id'], 'Lackieren fein', '2026-12-09', '2026-12-11', 1);
assertGt6(($kept['title'] ?? '') === 'Lackieren fein', 'Tage, die die Kante halten, lassen sich setzen');

$blockedRemove = false;
try {
    OrderJobStepService::remove(1, (int) $stepA['id'], 1);
} catch (InvalidArgumentException $e) {
    $blockedRemove = str_contains($e->getMessage(), 'Abhängigkeit');
}
assertGt6($blockedRemove, 'Schritt mit Abhängigkeit bleibt');

$links = OrderJobStepLinkService::listForJob(1);
$firstLinkId = (int) ($links[0]['id'] ?? 0);
OrderJobStepLinkService::remove(1, $firstLinkId, 1);
assertGt6(count(OrderJobStepLinkService::listForJob(1)) === 1, 'Gelöste Abhängigkeit ist weg');

$foreignRemove = false;
try {
    OrderJobStepLinkService::remove(2, (int) ($links[1]['id'] ?? 0), 1);
} catch (InvalidArgumentException $e) {
    $foreignRemove = str_contains($e->getMessage(), 'nicht gefunden');
}
assertGt6($foreignRemove, 'Abhängigkeit eines anderen Vorgangs bleibt');

$historyRows = OrderJobService::historyForJob(1);
$linkEvents = array_values(array_filter(
    $historyRows,
    static fn (array $row): bool => str_contains((string) ($row['to_value'] ?? ''), 'Abhängigkeit')
        || str_contains((string) ($row['from_value'] ?? ''), 'Abhängigkeit')
));
assertGt6($linkEvents !== [], 'Historie enthält die Abhängigkeit');
assertGt6(($linkEvents[0]['kind_label'] ?? '') === 'Schritt', 'Historie führt die Abhängigkeit als Schritt');

$voucher = OrderJobRepository::findVoucher(10);
assertGt6(is_array($voucher) && ($voucher['delivery_date'] ?? '') === '2026-12-31', 'Lieferdatum bleibt');
assertGt6(is_array($voucher) && ($voucher['document_status'] ?? '') === 'open', 'Belegstatus bleibt');
$job = OrderJobRepository::findById(1);
assertGt6(is_array($job) && ($job['start_date'] ?? '') === '2026-12-02', 'Beginn am Kopf bleibt');
assertGt6(is_array($job) && ($job['due_date'] ?? '') === '2026-12-15', 'Frist am Kopf bleibt');

$fmtDate = static function (string $iso): string {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) !== 1) {
        return $iso !== '' ? $iso : '—';
    }

    return $m[3] . '.' . $m[2] . '.' . $m[1];
};
$jobId = 1;
$orderJobStepChart = OrderJobStepService::chartForJob(1, 'tag', '2026-12-21');
$orderJobStepRows = OrderJobStepService::listForJob(1, '2026-12-21');
$orderJobStepLinks = OrderJobStepLinkService::listForJob(1);
$orderJobStepEdit = null;
ob_start();
require $root . '/views/partials/auftrag-zeitplan-schritte.php';
$html = (string) ob_get_clean();
assertGt6(str_contains($html, 'Abhängigkeiten'), 'Gerenderte Akte zeigt die Abhängigkeiten');
assertGt6(str_contains($html, 'Schleifen') && str_contains($html, 'Lackieren fein'), 'Gerenderte Tabelle zeigt Vorgänger und Nachfolger');
assertGt6(str_contains($html, 'Abhängigkeit anlegen'), 'Gerenderte Akte kann eine Abhängigkeit anlegen');
assertGt6(str_contains($html, 'Lösen'), 'Gerenderte Akte kann die Abhängigkeit lösen');
assertGt6(str_contains($html, '07.12.2026'), 'Gerenderte Tabelle zeigt das Ende des Vorgängers');
assertGt6(!str_contains($html, 'GT6'), 'Gerenderte Akte ohne Plan-Code');

$voucherAfter = OrderJobRepository::findVoucher(10);
assertGt6(is_array($voucherAfter) && ($voucherAfter['delivery_date'] ?? '') === '2026-12-31', 'Lieferdatum bleibt nach dem Lösen');
assertGt6(is_array($voucherAfter) && ($voucherAfter['document_status'] ?? '') === 'open', 'Belegstatus bleibt nach dem Lösen');

echo "GT6 Selftest bestanden.\n";
