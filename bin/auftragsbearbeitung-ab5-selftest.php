<?php
declare(strict_types=1);

/**
 * AB5 — Akte mit Kopf, Kette und Links. Ohne fremde Instanz-DB.
 *
 * Usage: php bin/auftragsbearbeitung-ab5-selftest.php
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
require $root . '/src/autoload.php';

function assertAb5(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertAb5(is_file($root . '/views/modules/auftrag.php'), 'Akte ist vorhanden');
assertAb5(is_file($root . '/src/Order/OrderJobService.php'), 'OrderJobService ist vorhanden');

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
    "INSERT INTO dg_contacts (id, company_name, display_name, first_name, last_name) VALUES
        (11, 'Kunde Nord', '', '', ''),
        (22, '', 'Kunde Süd', '', '')"
);
Database::pdo()->exec(
    "INSERT INTO dg_users (id, username, display_name) VALUES
        (7, 'anna', 'Anna Büro')"
);

function ab5InsertVoucher(
    string $kind,
    ?int $parentId,
    int $contactId,
    string $status,
    string $number,
    string $delivery,
    string $description
): int {
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_vouchers (parent_voucher_id, document_kind, document_status, contact_id, description, delivery_date, invoice_number)
         VALUES (:parent, :kind, :status, :contact, :description, :delivery, :number)'
    );
    $stmt->execute([
        'parent' => $parentId,
        'kind' => $kind,
        'status' => $status,
        'contact' => $contactId,
        'description' => $description,
        'delivery' => $delivery,
        'number' => $number,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

function ab5InsertJob(int $rootId, int $contactId, string $status, ?int $ownerId, ?string $due, string $title): int
{
    $stmt = Database::pdo()->prepare(
        'INSERT INTO dg_order_jobs (root_voucher_id, contact_id, fulfillment_status, owner_user_id, due_date, title)
         VALUES (:root, :contact, :status, :owner, :due, :title)'
    );
    $stmt->execute([
        'root' => $rootId,
        'contact' => $contactId,
        'status' => $status,
        'owner' => $ownerId,
        'due' => $due,
        'title' => $title,
    ]);

    return (int) Database::pdo()->lastInsertId();
}

$offer = ab5InsertVoucher('offer', null, 11, 'accepted', 'AN-10', '2026-12-10', 'Angebot Nord');
$work = ab5InsertVoucher('work_order', $offer, 11, 'sent', 'AU-100', '2026-12-18', 'Montage Nord');
$confirm = ab5InsertVoucher('order_confirmation', $work, 11, 'sent', 'AB-100', '2026-12-18', 'Bestätigung Nord');
$invoice = ab5InsertVoucher('invoice', $confirm, 11, 'draft', 'RE-100', '2026-12-19', 'Rechnung Nord');
$other = ab5InsertVoucher('work_order', null, 22, 'sent', 'AU-200', '2026-12-22', 'Auftrag Süd');

$jobId = ab5InsertJob($work, 11, 'in_progress', 7, '2026-12-21', '');
$jobOther = ab5InsertJob($other, 22, 'waiting', null, null, 'Süd ohne Nummer');

$file = OrderJobService::fileById($jobId);
assertAb5(is_array($file), 'Vorhandener Vorgang hat eine Akte');
assertAb5((int) ($file['id'] ?? 0) === $jobId, 'Akte gehört zum Vorgang');
assertAb5((int) ($file['root_voucher_id'] ?? 0) === $work, 'Kopf bleibt der Auftrag');
assertAb5(($file['number'] ?? '') === 'AU-100', 'Nummer kommt vom Kopfbeleg');
assertAb5(($file['title'] ?? '') === 'Montage Nord', 'Leere Bezeichnung nimmt den Belegtext');
assertAb5(($file['customer'] ?? '') === 'Kunde Nord', 'Kunde zeigt die Firma');
assertAb5((int) ($file['contact_id'] ?? 0) === 11, 'Kontakt bleibt am Vorgang');
assertAb5(($file['status_label'] ?? '') === 'In Arbeit', 'Stand erscheint deutsch');
assertAb5(($file['due_date'] ?? '') === '2026-12-21', 'Eigene Frist geht vor dem Lieferdatum');
assertAb5(($file['owner'] ?? '') === 'Anna Büro', 'Verantwortlich zeigt den Anzeigenamen');
assertAb5(!array_key_exists('margin', $file) && !array_key_exists('result', $file), 'Akte zeigt kein Ergebnis');

$chain = is_array($file['chain'] ?? null) ? $file['chain'] : [];
$chainIds = array_map(static fn (array $row): int => (int) $row['id'], $chain);
assertAb5($chainIds === [$offer, $work, $confirm, $invoice], 'Kette enthält Angebot, Auftrag, Bestätigung und Rechnung');
assertAb5(!in_array($other, $chainIds, true), 'Fremde Kette bleibt draußen');

$byVoucher = [];
foreach ($chain as $row) {
    $byVoucher[(int) $row['id']] = $row;
}
assertAb5(($byVoucher[$work]['kind_label'] ?? '') === 'Auftrag', 'Kopfbeleg heißt Auftrag');
assertAb5(($byVoucher[$work]['number'] ?? '') === 'AU-100', 'Kettenzeile zeigt die Belegnummer');
assertAb5(($byVoucher[$invoice]['status_label'] ?? '') === 'Entwurf', 'Belegstatus bleibt der kaufmännische Stand');
assertAb5(!empty($byVoucher[$work]['is_root']), 'Kopfbeleg ist markiert');
assertAb5(empty($byVoucher[$invoice]['is_root']), 'Folgebeleg ist nicht der Kopf');

$south = OrderJobService::fileById($jobOther);
assertAb5(is_array($south), 'Zweiter Vorgang ist lesbar');
assertAb5(($south['customer'] ?? '') === 'Kunde Süd', 'Kunde ohne Firma zeigt den Anzeigenamen');
assertAb5(($south['due_date'] ?? '') === '2026-12-22', 'Leere Frist nimmt das Lieferdatum des Kopfbelegs');
assertAb5(($south['title'] ?? '') === 'Süd ohne Nummer', 'Eigene Bezeichnung bleibt');
assertAb5(($south['owner'] ?? '') === '', 'Ohne Zuweisung bleibt verantwortlich leer');
assertAb5(count($south['chain'] ?? []) === 1, 'Einzelner Kopf hat eine Kettenzeile');

assertAb5(OrderJobService::fileById(0) === null, 'Ohne Nummer keine Akte');
assertAb5(OrderJobService::fileById(9999) === null, 'Unbekannter Vorgang hat keine Akte');

$jobCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn();
assertAb5($jobCount === 2, 'Akte legt keinen Kopf an');

$statusWork = (string) Database::pdo()->query(
    'SELECT document_status FROM dg_vouchers WHERE id = ' . $work
)->fetchColumn();
assertAb5($statusWork === 'sent', 'Akte ändert den Belegstatus nicht');

$fulfillment = (string) Database::pdo()->query(
    'SELECT fulfillment_status FROM dg_order_jobs WHERE id = ' . $jobId
)->fetchColumn();
assertAb5($fulfillment === 'in_progress', 'Akte ändert den Bearbeitungsstand nicht');

$view = (string) file_get_contents($root . '/views/modules/auftrag.php');
assertAb5(str_contains($view, 'class="dg-wrap"'), 'Akte nutzt dg-wrap');
assertAb5(str_contains($view, 'dg-page-title'), 'Akte nutzt dg-page-title');
assertAb5(str_contains($view, 'dg-back-nav') || str_contains($view, 'partials/back-nav'), 'Akte hat Zurück zur Liste');
assertAb5(str_contains($view, 'dg-dl'), 'Kopf nutzt dg-dl');
assertAb5(str_contains($view, 'dg-panel'), 'Akte nutzt dg-panel');
assertAb5(str_contains($view, 'dg-table'), 'Kette nutzt dg-table');
assertAb5(str_contains($view, 'dg-table__actions-group'), 'Beleglink steht in der Aktionsgruppe');
assertAb5(str_contains($view, 'dg-button dg-button--small'), 'Beleg öffnen ist ein kleiner Button');
assertAb5(str_contains($view, 'page=buchhaltung-beleg-form&amp;action=edit&amp;id='), 'Link führt zum bestehenden Beleg');
assertAb5(str_contains($view, 'page=kontakte&amp;action=view&amp;id='), 'Kontakt bleibt der bestehende Kontakt');
assertAb5(str_contains($view, '>Nummer<'), 'Kopf zeigt die Nummer');
assertAb5(str_contains($view, '>Kunde<'), 'Kopf zeigt den Kunden');
assertAb5(str_contains($view, '>Stand<'), 'Kopf zeigt den Stand');
assertAb5(str_contains($view, '>Frist<'), 'Kopf zeigt die Frist');
assertAb5(str_contains($view, '>Verantwortlich<'), 'Kopf zeigt die Zuständigkeit');
assertAb5(str_contains($view, 'Belegkette'), 'Akte zeigt die Kette');
assertAb5(!str_contains($view, '<form'), 'Akte hat kein zweites Belegformular');
assertAb5(!str_contains($view, 'name="fulfillment_status"') && !str_contains($view, 'Stand ändern'), 'Akte wechselt den Stand noch nicht');
assertAb5(!str_contains($view, 'Historie'), 'Historie folgt später');
assertAb5(!str_contains($view, 'Auftragsergebnis') && !str_contains($view, 'Marge'), 'Akte zeigt kein Ergebnis');
assertAb5(!preg_match('/\bAB\d/', $view), 'Akte ohne Plan-Codes');

$list = (string) file_get_contents($root . '/views/modules/auftraege.php');
assertAb5(str_contains($list, 'page=auftrag&amp;id='), 'Liste verlinkt die Akte');
assertAb5(str_contains($list, 'dg-table__actions-group'), 'Listenaktion steht in der Aktionsgruppe');
assertAb5(str_contains($list, '>Öffnen<'), 'Liste öffnet die Akte');

$index = (string) file_get_contents($root . '/index.php');
assertAb5(
    str_contains($index, "\$page === 'auftrag' && MenuRegistry::canAccess(\$user, 'auftrag')"),
    'Routing öffnet die Akte nur mit Zugang'
);
assertAb5(str_contains($index, 'OrderJobService::fileById'), 'Routing lädt die Akte');
assertAb5(str_contains($index, 'modules/auftrag'), 'Routing bindet die Akte ein');
assertAb5(
    str_contains($index, "moduleLevel(\$user, 'auftragsbearbeitung') === 'partial'"),
    'Teilrecht beschränkt die Akte auf eigene Aufträge'
);
assertAb5(
    preg_match("/\\\$page === 'auftrag'\\) \\{\\s*header\\('Location: \\/app'/s", $index) === 1,
    'Ohne Zugang geht es zurück, ohne Teilmaske'
);

$menu = (string) file_get_contents($root . '/src/Menu/MenuRegistry.php');
assertAb5(
    str_contains($menu, "\$slug === 'auftraege' || \$slug === 'auftrag'"),
    'Akte nutzt denselben Zugang wie die Liste'
);

$layout = (string) file_get_contents($root . '/views/layout/app.php');
assertAb5(
    str_contains($layout, "\$page === 'auftraege' || \$page === 'auftrag'"),
    'Menüpunkt Aufträge bleibt auf der Akte aktiv'
);

echo "AB5 Selftest bestanden.\n";
exit(0);
