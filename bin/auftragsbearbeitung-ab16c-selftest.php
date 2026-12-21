<?php
declare(strict_types=1);

/**
 * AB16c — Kriterien am Durchgang. Ohne fremde Instanz-DB.
 * Pflicht wird beim Eintritt abgeschrieben. Zusatz kommt am Vorgang dazu.
 * Noch kein Foto, noch keine Erfüllung, noch keine Wechselsperre.
 *
 * Usage: php bin/auftragsbearbeitung-ab16c-selftest.php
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

$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}
if (!defined('DG_INSTANCE_ROOT')) {
    define('DG_INSTANCE_ROOT', DG_ROOT);
}
if (!function_exists('dg_instance_path')) {
    function dg_instance_path(string $rel = ''): string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');

        return $rel === '' ? DG_INSTANCE_ROOT : DG_INSTANCE_ROOT . '/' . $rel;
    }
}
require $root . '/src/autoload.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function assertAb16c(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

/**
 * @return list<string>
 */
function ab16cLabels(int $passageId): array
{
    $stmt = Database::pdo()->prepare(
        'SELECT label FROM dg_order_job_acceptance_items WHERE passage_id = :passage ORDER BY id ASC'
    );
    $stmt->execute(['passage' => $passageId]);

    return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function ab16cOpenPassageId(int $jobId): int
{
    $stmt = Database::pdo()->prepare(
        'SELECT id FROM dg_order_job_passages WHERE job_id = :job AND ended_at IS NULL ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute(['job' => $jobId]);

    return (int) $stmt->fetchColumn();
}

$autoload = (string) file_get_contents($root . '/src/autoload.php');
assertAb16c(str_contains($autoload, 'OrderJobAcceptanceService'), 'Autoload kennt den Abnahmedienst');
assertAb16c(is_file($root . '/src/Order/OrderJobAcceptanceService.php'), 'Abnahmedienst ist vorhanden');

$service = (string) file_get_contents($root . '/src/Order/OrderJobAcceptanceService.php');
assertAb16c(str_contains($service, 'function beginPassage'), 'Dienst beginnt einen Durchgang');
assertAb16c(str_contains($service, 'function addManual'), 'Dienst ergänzt ein Zusatzkriterium');
assertAb16c(!preg_match('/\bDELETE\s+FROM\b/i', $service), 'Dienst löscht kein Kriterium');

$jobService = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
assertAb16c(substr_count($jobService, 'OrderJobAcceptanceService::beginPassage') === 2, 'Kopf und Standwechsel beginnen den Durchgang');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb16c(str_contains($view, 'OrderJobAcceptanceService::moduleOn'), 'Akte zeigt die Abnahme nur beim Baustein');
assertAb16c(str_contains($view, "OrderUiText::e('Abnahme')") || str_contains($view, 'dg-subsection-title">Abnahme'), 'Akte hat den Abschnitt Abnahme');
assertAb16c(str_contains($view, 'name="acceptance_item_label"'), 'Akte ergänzt ein Zusatzkriterium');
assertAb16c(str_contains($view, 'name="order_job_acceptance_save"'), 'Akte speichert das Zusatzkriterium');
assertAb16c(str_contains($view, 'class="dg-form"'), 'Zusatzformular nutzt dg-form');
assertAb16c(str_contains($view, 'dg-form-actions'), 'Speichern steht in dg-form-actions');
assertAb16c(str_contains($view, 'Frühere Durchgänge'), 'Akte zeigt frühere Durchgänge');
assertAb16c(str_contains($view, 'nicht entfernen'), 'Akte sagt, dass Pflicht am Vorgang bleibt');
assertAb16c(!str_contains($view, 'order_job_acceptance_delete'), 'Akte löscht kein Pflichtkriterium');
assertAb16c(!preg_match('/\bAB\d/', $view), 'Akte ohne Plan-Codes');

$index = (string) file_get_contents($root . '/index.php');
assertAb16c(str_contains($index, 'order_job_acceptance_save'), 'Routing speichert das Zusatzkriterium');
assertAb16c(str_contains($index, 'OrderJobAcceptanceService::addManual'), 'Routing ruft den Abnahmedienst');

Database::$pdo = new PDO('sqlite::memory:');
Database::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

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
    'CREATE TABLE dg_contacts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        company_name TEXT NOT NULL DEFAULT \'\',
        display_name TEXT NOT NULL DEFAULT \'\',
        first_name TEXT NOT NULL DEFAULT \'\',
        last_name TEXT NOT NULL DEFAULT \'\'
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
    'CREATE TABLE dg_order_jobs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        root_voucher_id INTEGER NOT NULL UNIQUE,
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
        kind TEXT NOT NULL,
        from_value TEXT NOT NULL DEFAULT \'\',
        to_value TEXT NOT NULL DEFAULT \'\',
        note TEXT NOT NULL DEFAULT \'\',
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_passages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        fulfillment_status TEXT NOT NULL,
        started_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        ended_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_acceptance_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        passage_id INTEGER NOT NULL,
        label TEXT NOT NULL,
        is_required INTEGER NOT NULL DEFAULT 0,
        origin TEXT NOT NULL,
        is_fulfilled INTEGER NOT NULL DEFAULT 0,
        fulfilled_by INTEGER NULL,
        fulfilled_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_acceptance_photos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        item_id INTEGER NOT NULL,
        original_name TEXT NOT NULL,
        stored_path TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);

function ab16cSatisfyRequired(int $passageId): void
{
    $stmt = Database::pdo()->prepare(
        'SELECT id FROM dg_order_job_acceptance_items WHERE passage_id = :passage AND is_required = 1'
    );
    $stmt->execute(['passage' => $passageId]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        if (!is_array($row)) {
            continue;
        }
        $itemId = (int) ($row['id'] ?? 0);
        if ($itemId < 1) {
            continue;
        }
        Database::pdo()->prepare(
            'UPDATE dg_order_job_acceptance_items
             SET is_fulfilled = 1, fulfilled_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        )->execute(['id' => $itemId]);
        $count = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM dg_order_job_acceptance_photos WHERE item_id = :item'
        );
        $count->execute(['item' => $itemId]);
        if ((int) $count->fetchColumn() < 1) {
            Database::pdo()->prepare(
                'INSERT INTO dg_order_job_acceptance_photos (item_id, original_name, stored_path)
                 VALUES (:item, :name, :path)'
            )->execute([
                'item' => $itemId,
                'name' => 'nachweis.png',
                'path' => 'order-jobs/selftest/' . $itemId . '.png',
            ]);
        }
    }
}

Database::pdo()->exec(
    "INSERT INTO dg_contacts (id, company_name) VALUES (11, 'Kunde Nord')"
);
Database::pdo()->exec(
    "INSERT INTO dg_users (id, username, display_name) VALUES (7, 'anna', 'Anna Büro')"
);

function ab16cInsertVoucher(string $kind, ?int $parentId, string $status, string $number): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (parent_voucher_id, document_kind, document_status, contact_id, description, delivery_date, invoice_number)
         VALUES (:parent, :kind, :status, :contact, :description, :delivery, :number)'
    );
    $stmt->execute([
        'parent' => $parentId,
        'kind' => $kind,
        'status' => $status,
        'contact' => 11,
        'description' => $number,
        'delivery' => '2026-12-21',
        'number' => $number,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'checklist' => true,
        'stats' => false,
        'time_material' => false,
        'equipment' => false,
        'dispatch' => false,
    ],
    'acceptance_templates' => [
        ['status_key' => 'new', 'label' => 'Unterlagen vollständig', 'sort' => 1],
        ['status_key' => 'done', 'label' => 'Sichtprüfung', 'sort' => 1],
        ['status_key' => 'done', 'label' => 'Maß prüfen', 'sort' => 2],
    ],
];
assertAb16c(OrderJobAcceptanceService::moduleOn() === true, 'Baustein Checkliste ist an');

$offer = ab16cInsertVoucher('offer', null, 'accepted', 'AN-16');
$work = ab16cInsertVoucher('work_order', $offer, 'sent', 'AU-160');
$job = OrderJobService::ensureForVoucher($work, 7);
assertAb16c(is_array($job), 'Kopf wird angelegt');
$jobId = (int) ($job['id'] ?? 0);
assertAb16c($jobId > 0, 'Kopf hat eine Nummer');

$openId = ab16cOpenPassageId($jobId);
assertAb16c($openId > 0, 'Anlegen beginnt einen Durchgang');
$openStatus = (string) Database::pdo()->query(
    'SELECT fulfillment_status FROM dg_order_job_passages WHERE id = ' . $openId
)->fetchColumn();
assertAb16c($openStatus === 'new', 'Erster Durchgang gehört zum Stand Neu');
assertAb16c(ab16cLabels($openId) === ['Unterlagen vollständig'], 'Pflichtvorlage des Startstands wird abgeschrieben');
$required = (int) Database::pdo()->query(
    'SELECT is_required FROM dg_order_job_acceptance_items WHERE passage_id = ' . $openId
)->fetchColumn();
$origin = (string) Database::pdo()->query(
    'SELECT origin FROM dg_order_job_acceptance_items WHERE passage_id = ' . $openId
)->fetchColumn();
assertAb16c($required === 1 && $origin === 'template', 'Abschrift ist Pflicht aus der Vorlage');

$again = OrderJobService::ensureForVoucher($work, 8);
assertAb16c((int) ($again['id'] ?? 0) === $jobId, 'Erneutes Lesen legt keinen zweiten Kopf an');
$passageCount = (int) Database::pdo()->query(
    'SELECT COUNT(*) FROM dg_order_job_passages WHERE job_id = ' . $jobId
)->fetchColumn();
assertAb16c($passageCount === 1, 'Erneutes Lesen beginnt keinen zweiten Durchgang');

ab16cSatisfyRequired($openId);
$changed = OrderJobService::changeStatus($jobId, 'planned', 7);
assertAb16c(($changed['fulfillment_status'] ?? '') === 'planned', 'Standwechsel bleibt möglich');
$voucherStatus = (string) Database::pdo()->query(
    'SELECT document_status FROM dg_vouchers WHERE id = ' . $work
)->fetchColumn();
assertAb16c($voucherStatus === 'sent', 'Standwechsel ändert den Belegstatus nicht');

$firstEnded = Database::pdo()->query(
    'SELECT ended_at FROM dg_order_job_passages WHERE id = ' . $openId
)->fetchColumn();
assertAb16c($firstEnded !== null && $firstEnded !== '', 'Bisheriger Durchgang endet und bleibt');
assertAb16c(ab16cLabels($openId) === ['Unterlagen vollständig'], 'Beendeter Durchgang behält seine Abschrift');

$plannedId = ab16cOpenPassageId($jobId);
assertAb16c($plannedId > 0 && $plannedId !== $openId, 'Standwechsel beginnt einen neuen Durchgang');
assertAb16c(ab16cLabels($plannedId) === [], 'Stand ohne Vorlage startet ohne Pflichtkriterium');

$emptyLabel = false;
try {
    OrderJobAcceptanceService::addManual($jobId, '   ', 7);
} catch (InvalidArgumentException) {
    $emptyLabel = true;
}
assertAb16c($emptyLabel, 'Leere Bezeichnung wird abgelehnt');

$manual = OrderJobAcceptanceService::addManual($jobId, '  Nacharbeit   Hof ', 7);
assertAb16c(($manual['label'] ?? '') === 'Nacharbeit Hof', 'Zusatz speichert die Bezeichnung');
assertAb16c(($manual['origin'] ?? '') === 'manual', 'Zusatz merkt die Herkunft manual');
assertAb16c(empty($manual['is_required']), 'Zusatz ist keine Pflicht');
assertAb16c(ab16cLabels($plannedId) === ['Nacharbeit Hof'], 'Zusatz hängt am aktuellen Durchgang');

SettingsStore::$stored['order_fulfillment']['acceptance_templates'] = [
    ['status_key' => 'new', 'label' => 'Andere Unterlagen', 'sort' => 1],
    ['status_key' => 'planned', 'label' => 'Neue Planung', 'sort' => 1],
    ['status_key' => 'done', 'label' => 'Sichtprüfung außen', 'sort' => 1],
];
assertAb16c(ab16cLabels($plannedId) === ['Nacharbeit Hof'], 'Spätere Vorlagenänderung schreibt den begonnenen Durchgang nicht um');
assertAb16c(ab16cLabels($openId) === ['Unterlagen vollständig'], 'Früherer Durchgang bleibt bei der alten Abschrift');

OrderJobService::changeStatus($jobId, 'in_progress', 7);
OrderJobService::changeStatus($jobId, 'done', 7);
$doneId = ab16cOpenPassageId($jobId);
assertAb16c(ab16cLabels($doneId) === ['Sichtprüfung außen'], 'Neuer Durchgang nimmt die dann gültige Vorlage');
assertAb16c(
    (string) Database::pdo()->query(
        'SELECT fulfillment_status FROM dg_order_jobs WHERE id = ' . $jobId
    )->fetchColumn() === 'done',
    'Standwechsel nach Fertig ist gespeichert'
);

$doneManual = OrderJobAcceptanceService::addManual($jobId, 'Zusatz am fertigen Stand', 7);
assertAb16c(($doneManual['label'] ?? '') === 'Zusatz am fertigen Stand', 'Zusatz geht auch am Stand Fertig');

ab16cSatisfyRequired($doneId);
OrderJobService::changeStatus($jobId, 'in_progress', 7);
OrderJobService::changeStatus($jobId, 'done', 7);
$doneAgain = ab16cOpenPassageId($jobId);
assertAb16c($doneAgain !== $doneId, 'Rückkehr in denselben Stand beginnt einen neuen Durchgang');
assertAb16c(ab16cLabels($doneAgain) === ['Sichtprüfung außen'], 'Neuer Durchgang desselben Stands nimmt die aktuelle Vorlage');
assertAb16c(
    ab16cLabels($doneId) === ['Sichtprüfung außen', 'Zusatz am fertigen Stand'],
    'Früherer Durchgang desselben Stands bleibt lesbar'
);

$legacyWork = ab16cInsertVoucher('work_order', null, 'sent', 'AU-161');
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (root_voucher_id, contact_id, fulfillment_status, created_by)
     VALUES ({$legacyWork}, 11, 'waiting', 7)"
);
$legacyId = (int) Database::pdo()->query(
    'SELECT id FROM dg_order_jobs WHERE root_voucher_id = ' . $legacyWork
)->fetchColumn();
assertAb16c(ab16cOpenPassageId($legacyId) === 0, 'Bestehender Kopf ohne Durchgang bleibt zunächst ohne Durchgang');
$file = OrderJobAcceptanceService::fileForJob($legacyId, 7);
assertAb16c(is_array($file['current'] ?? null), 'Erstes Öffnen beginnt den Durchgang des aktuellen Stands');
assertAb16c(($file['current']['fulfillment_status'] ?? '') === 'waiting', 'Nachgezogener Durchgang gehört zum aktuellen Stand');
assertAb16c(($file['current']['items'] ?? null) === [], 'Stand ohne Vorlage bleibt ohne Kriterium');
$legacyAgain = OrderJobAcceptanceService::fileForJob($legacyId, 7);
assertAb16c(
    (int) ($legacyAgain['current']['id'] ?? 0) === (int) ($file['current']['id'] ?? 0),
    'Erneutes Öffnen beginnt keinen zweiten Durchgang'
);

$shown = OrderJobAcceptanceService::fileForJob($jobId, 7);
assertAb16c(($shown['current']['fulfillment_status'] ?? '') === 'done', 'Akte liest den aktuellen Durchgang');
assertAb16c(count($shown['earlier'] ?? []) >= 2, 'Akte liest die früheren Durchgänge');

$orderJobFile = OrderJobService::fileById($jobId);
$orderJobCanOpenVoucher = false;
$orderJobCanOpenContact = false;
$flash = null;
$dbConnected = true;
$user = null;
ob_start();
require $root . '/views/modules/auftrag.php';
$html = (string) ob_get_clean();
assertAb16c(str_contains($html, 'Abnahme'), 'Gerenderte Akte zeigt die Abnahme');
assertAb16c(str_contains($html, 'Sichtprüfung außen'), 'Gerenderte Akte zeigt die Pflicht des aktuellen Durchgangs');
assertAb16c(str_contains($html, 'Unterlagen vollständig'), 'Gerenderte Akte zeigt den früheren Durchgang');
assertAb16c(str_contains($html, 'Nacharbeit Hof'), 'Gerenderte Akte zeigt den Zusatz des früheren Durchgangs');
assertAb16c(str_contains($html, 'name="order_job_acceptance_save"'), 'Gerenderte Akte kann ein Zusatzkriterium speichern');
assertAb16c(substr_count($html, 'name="order_job_acceptance_save"') === 1, 'Nur der aktuelle Durchgang hat das Zusatzformular');
assertAb16c(str_contains($html, 'dg-form-actions'), 'Gerenderte Abnahme speichert in dg-form-actions');
assertAb16c(!str_contains($html, 'Andere Unterlagen'), 'Gerenderte Akte zeigt nicht die später geänderte Startvorlage');

$itemCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_acceptance_items')->fetchColumn();
SettingsStore::$stored['order_fulfillment']['modules']['checklist'] = false;
assertAb16c(OrderJobAcceptanceService::moduleOn() === false, 'Baustein aus schaltet die Abnahme');
$moduleOff = false;
try {
    OrderJobAcceptanceService::addManual($jobId, 'Nicht speichern', 7);
} catch (InvalidArgumentException) {
    $moduleOff = true;
}
assertAb16c($moduleOff, 'Ausgeschalteter Baustein nimmt kein Zusatzkriterium');
ob_start();
require $root . '/views/modules/auftrag.php';
$offHtml = (string) ob_get_clean();
assertAb16c(!str_contains($offHtml, 'dg-subsection-title">Abnahme'), 'Baustein aus blendet die Abnahmemaske');
assertAb16c(!str_contains($offHtml, 'name="order_job_acceptance_save"'), 'Baustein aus blendet das Zusatzformular');
assertAb16c(
    (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_acceptance_items')->fetchColumn() === $itemCount,
    'Ausblenden löscht die Kriterien nicht'
);

echo "AB16c Selftest bestanden.\n";
exit(0);
