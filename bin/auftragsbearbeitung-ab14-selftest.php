<?php
declare(strict_types=1);

/**
 * AB14 — Pipeline der Angebote nach bestehendem Belegstatus.
 * Kein Bearbeitungskopf für ein bloßes Angebot. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab14-selftest.php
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

final class App
{
    public static function config(?string $key = null, mixed $default = null): mixed
    {
        $config = [
            'roles' => [
                'admin' => 'administrator',
                'employee' => 'dg_eigenmitarbeiter',
                'customer' => 'dg_kunde',
            ],
        ];
        if ($key === null) {
            return $config;
        }

        return $config[$key] ?? $default;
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

function assertAb14(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertAb14(is_file($root . '/views/modules/auftraege-pipeline.php'), 'Vertriebsseite ist vorhanden');
assertAb14(is_file($root . '/src/Order/OrderJobService.php'), 'Auftragsdienst ist vorhanden');

$options = OrderJobService::pipelineFilterOptions();
assertAb14(($options['draft'] ?? '') === 'Entwurf', 'Filter Entwurf');
assertAb14(($options['sent'] ?? '') === 'Versendet', 'Filter Versendet');
assertAb14(($options['accepted'] ?? '') === 'Angenommen', 'Filter Angenommen');
assertAb14(($options['expired'] ?? '') === 'Abgelaufen', 'Filter Abgelaufen');
assertAb14(($options['nachfassen'] ?? '') === 'Nachfassen', 'Filter Nachfassen');
assertAb14(!isset($options['follow_up']), 'Kein neuer Angebotsstatus');
assertAb14(OrderJobService::normalizePipelineFilter('nachfassen') === 'nachfassen', 'Nachfassen bleibt der Filter');
assertAb14(OrderJobService::pipelineDocumentStatus('nachfassen') === 'sent', 'Nachfassen liest versendete Angebote');
assertAb14(OrderJobService::normalizePipelineFilter('ueberfaellig') === '', 'Unbekannter Filter wird nicht übernommen');
assertAb14(OrderJobService::pipelineDocumentStatus('accepted') === 'accepted', 'Angenommen bleibt der bestehende Stand');

$missing = OrderFulfillmentSettings::normalize([]);
assertAb14(($missing['modules']['pipeline'] ?? true) === false, 'Vertrieb bleibt Standard aus');

$admin = new User(1, 'admin', 'Administrator', '', ['administrator'], true);
assertAb14(
    !MenuRegistry::auftraegePipelineAccessAllowed(true, false, $admin),
    'Baustein aus: Vertrieb bleibt zu'
);
assertAb14(
    !MenuRegistry::auftraegePipelineAccessAllowed(false, true, $admin),
    'Kern aus: Vertrieb bleibt zu'
);
assertAb14(
    MenuRegistry::auftraegePipelineAccessAllowed(true, true, $admin),
    'Kern, Vertrieb und Recht öffnen die Angebote'
);
assertAb14(
    !MenuRegistry::auftraegeAccessAllowed(true, new User(3, 'kunde', 'Kunde', '', ['dg_kunde'], true)),
    'Kundenkonto hat keinen Vertriebszugang über das Kernrecht'
);

SettingsStore::$stored['order_fulfillment'] = [
    'enabled' => true,
    'modules' => ['pipeline' => false],
];
assertAb14(
    OrderFulfillmentSettings::moduleEnabled('pipeline') === false,
    'Ausgeschalteter Vertrieb bleibt aus'
);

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
        voucher_date TEXT NULL,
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
    "INSERT INTO dg_contacts (id, company_name, display_name, first_name, last_name) VALUES
        (11, 'Kunde Nord', '', '', ''),
        (22, '', 'Kunde Süd', '', '')"
);

function ab14InsertVoucher(
    string $kind,
    string $status,
    int $contactId,
    string $number,
    string $date,
    string $description
): int {
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (document_kind, document_status, contact_id, description, voucher_date, invoice_number)
         VALUES (:kind, :status, :contact, :description, :voucher_date, :number)'
    );
    $stmt->execute([
        'kind' => $kind,
        'status' => $status,
        'contact' => $contactId,
        'description' => $description,
        'voucher_date' => $date,
        'number' => $number,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

$draftId = ab14InsertVoucher('offer', 'draft', 11, 'AN-ENTWURF', '2026-12-01', 'Angebot Entwurf');
$sentId = ab14InsertVoucher('offer', 'sent', 22, 'AN-VERSAND', '2026-12-02', 'Angebot Versand');
$acceptedId = ab14InsertVoucher('offer', 'accepted', 11, 'AN-ANNAHME', '2026-12-03', 'Angebot Annahme');
$expiredId = ab14InsertVoucher('offer', 'expired', 11, 'AN-ABLAUF', '2026-12-04', 'Angebot Ablauf');
$cancelledId = ab14InsertVoucher('offer', 'cancelled', 22, 'AN-STORNO', '2026-12-05', 'Angebot Storno');
$orderId = ab14InsertVoucher('work_order', 'sent', 11, 'AU-100', '2026-12-06', 'Auftrag');

$all = OrderJobService::listPipelineOffers();
$ids = array_map(static fn (array $row): int => (int) $row['id'], $all);
assertAb14(in_array($draftId, $ids, true), 'Entwurf steht in der Vertriebssicht');
assertAb14(in_array($sentId, $ids, true), 'Versendetes Angebot steht in der Vertriebssicht');
assertAb14(in_array($acceptedId, $ids, true), 'Angenommenes Angebot steht in der Vertriebssicht');
assertAb14(in_array($expiredId, $ids, true), 'Abgelaufenes Angebot steht in der Vertriebssicht');
assertAb14(in_array($cancelledId, $ids, true), 'Storniertes Angebot bleibt mit bestehendem Stand lesbar');
assertAb14(!in_array($orderId, $ids, true), 'Auftrag ist kein Angebot der Vertriebssicht');
assertAb14(count($all) === 5, 'Vertriebssicht zeigt nur Angebote');

$byId = [];
foreach ($all as $row) {
    $byId[(int) $row['id']] = $row;
}
assertAb14(($byId[$draftId]['status_label'] ?? '') === 'Entwurf', 'Entwurf erscheint deutsch');
assertAb14(($byId[$sentId]['status_label'] ?? '') === 'Versendet', 'Versendet erscheint deutsch');
assertAb14(($byId[$sentId]['customer'] ?? '') === 'Kunde Süd', 'Kunde ohne Firma zeigt den Anzeigenamen');
assertAb14(($byId[$draftId]['customer'] ?? '') === 'Kunde Nord', 'Kunde zeigt die Firma');
assertAb14(!empty($byId[$sentId]['follow_up']), 'Versendetes Angebot ist zum Nachfassen markiert');
assertAb14(empty($byId[$acceptedId]['follow_up']), 'Angenommenes Angebot ist nicht zum Nachfassen markiert');
assertAb14(!array_key_exists('fulfillment_status', $byId[$draftId]), 'Angebot trägt keinen Bearbeitungsstand');

$followUp = OrderJobService::listPipelineOffers(['status' => 'nachfassen']);
assertAb14(count($followUp) === 1 && (int) $followUp[0]['id'] === $sentId, 'Nachfassen zeigt nur versendete Angebote');
$sentOnly = OrderJobService::listPipelineOffers(['status' => 'sent']);
assertAb14(count($sentOnly) === 1 && (int) $sentOnly[0]['id'] === $sentId, 'Filter Versendet zeigt denselben bestehenden Stand');
$draftOnly = OrderJobService::listPipelineOffers(['status' => 'draft']);
assertAb14(count($draftOnly) === 1 && (int) $draftOnly[0]['id'] === $draftId, 'Filter Entwurf zeigt nur Entwürfe');
$unknown = OrderJobService::listPipelineOffers(['status' => 'pipeline']);
assertAb14(count($unknown) === 5, 'Unbekannter Filter ändert die Angebotsliste nicht');

$jobCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn();
assertAb14($jobCount === 0, 'Vertriebssicht legt keinen Bearbeitungskopf an');
assertAb14(OrderJobService::ensureForVoucher($draftId, 1) === null, 'Bloßer Entwurf wird kein Bearbeitungsvorgang');
assertAb14(OrderJobService::ensureForVoucher($sentId, 1) === null, 'Versendetes Angebot ohne Auftrag wird kein Bearbeitungsvorgang');
$jobCountAfter = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn();
assertAb14($jobCountAfter === 0, 'Lesen eines Angebots legt keinen Kopf an');

$statusBefore = (string) Database::pdo()->query(
    'SELECT document_status FROM dg_vouchers WHERE id = ' . $sentId
)->fetchColumn();
assertAb14($statusBefore === 'sent', 'Vertriebssicht ändert den Belegstatus nicht');

$view = (string) file_get_contents($root . '/views/modules/auftraege-pipeline.php');
assertAb14(str_contains($view, 'CrmAppScreen::make'), 'Vertrieb nutzt die Seiten-Schale');
assertAb14(str_contains($view, 'CrmDataTable::make'), 'Vertrieb nutzt die Tabellenvorlage');
assertAb14(str_contains($view, 'dg-form'), 'Filter nutzt dg-form');
assertAb14(str_contains($view, 'dg-form-actions'), 'Filter-Submit steht in dg-form-actions');
assertAb14(str_contains($view, 'name="stand"'), 'Filter Stand');
assertAb14(str_contains($view, 'name="nachfassen"'), 'Filter Nachfassen');
assertAb14(str_contains($view, 'buchhaltung-beleg-form'), 'Zeile öffnet das Angebot');
assertAb14(!str_contains($view, 'page=auftrag'), 'Vertrieb öffnet keine Auftragsakte');
assertAb14(!str_contains($view, 'ensureForVoucher'), 'Vertrieb legt keinen Kopf an');
assertAb14(!str_contains($view, 'name="document_status"'), 'Vertrieb ändert den Belegstatus nicht');
assertAb14(!preg_match('/\bAB\d/', $view), 'Vertrieb ohne Plan-Codes');
assertAb14(!str_contains($view, 'Auftragsergebnis') && !str_contains($view, 'Marge'), 'Vertrieb zeigt kein Ergebnis');

$index = (string) file_get_contents($root . '/index.php');
assertAb14(
    str_contains($index, "\$page === 'auftraege-pipeline' && MenuRegistry::canAccess(\$user, 'auftraege-pipeline')"),
    'Routing öffnet den Vertrieb nur mit Zugang'
);
assertAb14(str_contains($index, 'modules/auftraege-pipeline'), 'Routing bindet den Vertrieb ein');
assertAb14(str_contains($index, 'OrderJobService::listPipelineOffers'), 'Routing lädt die Angebote');
assertAb14(str_contains($index, "'orderPipelineList'"), 'Angebotsliste erreicht die Seite');
assertAb14(str_contains($index, "'orderPipelineFilter'"), 'Filter erreicht die Seite');
assertAb14(str_contains($index, "'orderPipelineCanOpenVoucher'"), 'Belegzugang erreicht die Seite');
assertAb14(
    preg_match("/\\\$page === 'auftraege-pipeline'\\) \\{\\s*header\\('Location: \\/app'/s", $index) === 1,
    'Ohne Zugang geht es zurück, ohne Teilmaske'
);
assertAb14(!str_contains($index, "page === 'auftraege-pipeline'") || !preg_match("/auftraege-pipeline[\\s\\S]{0,800}ensureForVoucher/", $index), 'Routing legt für die Vertriebssicht keinen Kopf an');

$menu = (string) file_get_contents($root . '/src/Menu/MenuRegistry.php');
assertAb14(str_contains($menu, "canAccess(\$user, 'auftraege-pipeline')"), 'Menü Vertrieb nur mit Zugang');
assertAb14(str_contains($menu, "moduleEnabled('pipeline')"), 'Zugang prüft den Baustein Vertrieb');
assertAb14(str_contains($menu, 'dienstleistungen-auftraege'), 'Beleg-Einstieg Auftrag/Angebot bleibt');

$layout = (string) file_get_contents($root . '/views/layout/app.php');
assertAb14(
    str_contains($layout, "\$item['slug'] === 'auftraege-pipeline' && \$page === 'auftraege-pipeline'"),
    'Menüpunkt Vertrieb wird aktiv markiert'
);

$registry = (string) file_get_contents($root . '/src/Ui/crm-page-registry-pages.php');
assertAb14(str_contains($registry, "register('auftraege-pipeline'"), 'Vertrieb ist als Seite registriert');

$service = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
assertAb14(str_contains($service, 'function listPipelineOffers'), 'Auftragsdienst liest die Angebote');
$listFn = '';
if (preg_match('/function listPipelineOffers\(.*?\n    \}/s', $service, $match) === 1) {
    $listFn = $match[0];
}
assertAb14($listFn !== '', 'Angebotsliste ist im Dienst lesbar');
assertAb14(!preg_match('/\b(INSERT INTO|UPDATE |DELETE FROM)\b/', $listFn), 'Angebotsliste schreibt nicht');
assertAb14(!str_contains($listFn, 'ensureForVoucher'), 'Angebotsliste ruft keinen Kopf auf');

$_GET = [];
$orderPipelineList = $all;
$orderPipelineFilter = '';
$orderPipelineCanOpenVoucher = true;
$flash = null;
$dbConnected = true;
ob_start();
require $root . '/views/modules/auftraege-pipeline.php';
$html = (string) ob_get_clean();
assertAb14(str_contains($html, 'AN-ENTWURF'), 'Gerenderte Sicht zeigt den Entwurf');
assertAb14(str_contains($html, 'AN-VERSAND'), 'Gerenderte Sicht zeigt das versendete Angebot');
assertAb14(str_contains($html, 'AN-ANNAHME'), 'Gerenderte Sicht zeigt das angenommene Angebot');
assertAb14(str_contains($html, 'AN-ABLAUF'), 'Gerenderte Sicht zeigt das abgelaufene Angebot');
assertAb14(!str_contains($html, 'AU-100'), 'Gerenderte Sicht zeigt den Auftrag nicht');
assertAb14(str_contains($html, '02.12.2026'), 'Datum erscheint im bestehenden Datumsformat');
assertAb14(str_contains($html, 'Nachfassen'), 'Gerenderte Sicht nennt das Nachfassen');
assertAb14(str_contains($html, 'dg-button dg-button--small'), 'Gerenderte Zeile nutzt den Katalog-Button');
assertAb14(str_contains($html, 'buchhaltung-beleg-form'), 'Gerenderte Zeile öffnet den Beleg');
assertAb14(!str_contains($html, 'page=auftrag&amp;id=') && !str_contains($html, 'page=auftrag&id='), 'Gerenderte Sicht öffnet keine Auftragsakte');

$_GET = ['nachfassen' => '1'];
$orderPipelineList = $followUp;
$orderPipelineFilter = 'nachfassen';
ob_start();
require $root . '/views/modules/auftraege-pipeline.php';
$htmlFollow = (string) ob_get_clean();
assertAb14(str_contains($htmlFollow, 'AN-VERSAND'), 'Nachfassen zeigt das versendete Angebot');
assertAb14(!str_contains($htmlFollow, 'AN-ENTWURF'), 'Nachfassen zeigt den Entwurf nicht');
assertAb14(!str_contains($htmlFollow, 'AN-ANNAHME'), 'Nachfassen zeigt das angenommene Angebot nicht');

echo "AB14 Selftest bestanden.\n";
exit(0);
