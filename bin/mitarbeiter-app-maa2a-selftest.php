<?php
declare(strict_types=1);

/**
 * MAA2a — Staff-API liest die Akte ohne Beträge. Ohne fremde Instanz-DB.
 * Kein Schreiben, keine App-Maske. Der Fundhinweis folgt in der Inventar-ID.
 *
 * Usage: php bin/mitarbeiter-app-maa2a-selftest.php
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
    public static array $values = [];

    public static function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, self::$values) ? self::$values[$key] : $default;
    }
}

$root = dirname(__DIR__);
if (!defined('DG_ROOT')) {
    define('DG_ROOT', $root);
}

function assertMaa2a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

/**
 * @param array<string, mixed>|list<mixed> $payload
 */
function maa2aJsonHasAmount(array $payload): bool
{
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if (!is_string($json)) {
        return true;
    }

    return (bool) preg_match(
        '/"(amount|unit_price|unit_price_gross|gross_amount|price|margin|labor_rate|signed_net|netto|brutto|snapshot|tax_rate)"\s*:/i',
        $json
    );
}

$apiPath = $root . '/src/Mobile/MobileStaffApi.php';
assertMaa2a(is_file($apiPath), 'Staff-API ist vorhanden');

$api = (string) file_get_contents($apiPath);
assertMaa2a(str_contains($api, 'jobFilePayload'), 'Staff-API baut die Akte');
assertMaa2a(str_contains($api, 'ctype_digit($sub)'), 'Akte nimmt die Auftragskennung');
assertMaa2a(str_contains($api, "REQUEST_METHOD'] ?? '') === 'GET'"), 'Akte ist ein GET');
assertMaa2a(str_contains($api, "MobileApi::fail(404, 'Auftrag nicht gefunden.'"), 'fremder oder gelöster Kopf antwortet mit 404');
assertMaa2a(str_contains($api, 'released_at IS NULL'), 'nur offene Zuweisung');
assertMaa2a(str_contains($api, 'location_hint'), 'Akte liefert den Fundhinweis');
assertMaa2a(str_contains($api, 'TeamAssetLocationService::hintForEquipment'), 'Hinweis kommt aus dem Lesedienst');
assertMaa2a(!preg_match('/ganz-om|iqstrom|kontur-cosmetics|ganz-soft/i', $api), 'Staff-API ohne Tenant-Hardcode');
assertMaa2a(str_contains($api, 'function jobFilePayload('), 'Lesen der Akte bleibt ein eigener Aufruf');

$fileStart = strpos($api, 'function jobFilePayload(');
$fileEnd = strpos($api, 'function jobAcceptancePayload(');
$fileSlice = $fileStart === false
    ? ''
    : substr($api, $fileStart, $fileEnd === false ? null : $fileEnd - $fileStart);
assertMaa2a($fileSlice !== '', 'Aktenantwort ist vorhanden');
assertMaa2a(!str_contains($fileSlice, 'ensureCurrentPassage'), 'Akte legt keinen Abnahmedurchgang an');
assertMaa2a(!str_contains($fileSlice, 'fileForJob'), 'Akte nutzt nicht den schreibenden Abnahmeaufruf');
assertMaa2a(!preg_match('/\b(unit_price|gross_amount|labor_rate|signed_net)\b/', $fileSlice), 'Akte liest keine Betragsspalten');
assertMaa2a(!str_contains($fileSlice, "'chain'"), 'Akte liefert keine Belegkette');
assertMaa2a(!str_contains($fileSlice, 'stored_path'), 'Akte gibt keinen Fotopfad weiter');

$index = (string) file_get_contents($root . '/index.php');
assertMaa2a(!str_contains($index, '/api/mobile/staff/jobs'), 'Akte liegt in der Staff-API, nicht in index.php');

$appDir = $root . '/apps/mitarbeiter/lib';
$appHit = false;
if (is_dir($appDir)) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($appDir));
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'dart') {
            continue;
        }
        $src = (string) file_get_contents($file->getPathname());
        if (str_contains($src, '/api/mobile/staff/jobs')) {
            $appHit = true;
            break;
        }
    }
}
assertMaa2a($appHit, 'Mitarbeiter-App liest die Auftragsakte');

require $root . '/src/Settings/OrderFulfillmentSettings.php';
require $root . '/src/Order/OrderJobRepository.php';
require $root . '/src/Order/OrderJobService.php';
require $root . '/src/Order/OrderJobEquipmentService.php';
require $root . '/src/Order/OrderJobTimeService.php';
require $root . '/src/Order/OrderJobAcceptanceService.php';
require $root . '/src/Order/OrderJobAcceptancePhotoStorage.php';
require $root . '/src/Order/OrderJobDispatchService.php';
require $root . '/src/Hr/TeamAssetLocationService.php';
require $root . '/src/Mobile/MobileStaffApi.php';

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
    'CREATE TABLE dg_voucher_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        voucher_id INTEGER NOT NULL,
        line_no INTEGER NOT NULL DEFAULT 1,
        article_number TEXT NOT NULL DEFAULT \'\',
        title TEXT NOT NULL DEFAULT \'\',
        unit TEXT NOT NULL DEFAULT \'Stück\',
        quantity TEXT NOT NULL DEFAULT \'1\',
        unit_price_gross TEXT NOT NULL DEFAULT \'0\',
        gross_amount TEXT NOT NULL DEFAULT \'0\',
        tax_rate INTEGER NOT NULL DEFAULT 19
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_contacts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        company_name TEXT NOT NULL DEFAULT \'\',
        display_name TEXT NOT NULL DEFAULT \'\',
        first_name TEXT NOT NULL DEFAULT \'\',
        last_name TEXT NOT NULL DEFAULT \'\',
        phone_1 TEXT NOT NULL DEFAULT \'\',
        phone_2 TEXT NOT NULL DEFAULT \'\',
        address1_extra TEXT NOT NULL DEFAULT \'\',
        address1_street TEXT NOT NULL DEFAULT \'\',
        address1_postal TEXT NOT NULL DEFAULT \'\',
        address1_city TEXT NOT NULL DEFAULT \'\',
        address1_country TEXT NOT NULL DEFAULT \'DE\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        display_name TEXT NOT NULL DEFAULT \'\',
        username TEXT NOT NULL DEFAULT \'\'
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
        start_date TEXT NULL,
        title TEXT NOT NULL DEFAULT \'\',
        closed_at TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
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
    'CREATE TABLE dg_teams (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_team_assets (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        team_id INTEGER NULL,
        kind TEXT NOT NULL DEFAULT \'device\',
        name TEXT NOT NULL DEFAULT \'\',
        inventory_no TEXT NOT NULL DEFAULT \'\'
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_equipment (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        team_asset_id INTEGER NOT NULL,
        start_date TEXT NOT NULL,
        end_date TEXT NULL,
        note TEXT NOT NULL DEFAULT \'\',
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);
Database::pdo()->exec(
    'CREATE TABLE dg_order_job_time (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER NOT NULL,
        contact_id INTEGER NOT NULL,
        work_date TEXT NOT NULL,
        minutes INTEGER NOT NULL,
        note TEXT NOT NULL DEFAULT \'\',
        time_clock_event_id INTEGER NULL,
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
        origin TEXT NOT NULL DEFAULT \'template\',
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
        original_name TEXT NOT NULL DEFAULT \'\',
        stored_path TEXT NOT NULL DEFAULT \'\',
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by INTEGER NULL
    )'
);

Database::pdo()->exec(
    "INSERT INTO dg_users (id, display_name, username) VALUES (1, 'Büro Beispiel', 'buero')"
);
Database::pdo()->exec(
    "INSERT INTO dg_contacts (
        id, company_name, display_name, phone_1, phone_2,
        address1_extra, address1_street, address1_postal, address1_city, address1_country
    ) VALUES
        (1, '', 'Anna Beispiel', '', '', '', '', '', '', 'DE'),
        (2, '', 'Bernd Beispiel', '', '', '', '', '', '', 'DE'),
        (10, 'Kunde Nord', 'Kunde Nord', '030 111', '030 222', 'Halle 2', 'Werkstrasse 4', '10115', 'Berlin', 'DE'),
        (11, '', 'Kunde Sued', '', '', '', '', '', '', 'DE')"
);
Database::pdo()->exec(
    "INSERT INTO dg_vouchers (id, contact_id, description, delivery_date, invoice_number) VALUES
        (100, 10, 'Kopf Nord', '2026-12-30', 'AB-100'),
        (101, 11, 'Kopf Fremd', '2026-12-28', 'AB-101'),
        (102, 10, 'Kopf geloest', NULL, 'AB-102'),
        (103, 10, 'Kopf fertig', '2026-12-20', 'AB-103')"
);
Database::pdo()->exec(
    "INSERT INTO dg_voucher_items (voucher_id, line_no, article_number, title, unit, quantity, unit_price_gross, gross_amount) VALUES
        (100, 1, 'L-1', 'Montage vor Ort', 'Std', '2.5', '119.00', '297.50'),
        (100, 2, 'M-2', 'Dichtung', 'Stück', '4', '9.52', '38.08')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_jobs (id, root_voucher_id, contact_id, fulfillment_status, due_date, title) VALUES
        (20, 100, 10, 'in_progress', '2026-12-24', 'Eigener offener Kopf'),
        (21, 101, 11, 'planned', NULL, 'Fremder Kopf'),
        (22, 102, 10, 'waiting', '2026-12-26', 'Geloester Kopf'),
        (23, 103, 10, 'closed', '2026-12-20', 'Abgeschlossener Kopf')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_assignees (job_id, contact_id, released_at) VALUES
        (20, 1, NULL),
        (21, 2, NULL),
        (22, 1, '2026-12-22 10:00:00'),
        (23, 1, NULL)"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_events (job_id, kind, note, created_by) VALUES
        (20, 'status', '', 1),
        (20, 'note', 'Bitte Seiteneingang nutzen.', 1),
        (20, 'note', 'Schluessel liegt beim Empfang.', 1)"
);
Database::pdo()->exec("INSERT INTO dg_teams (id, name) VALUES (1, 'Montage')");
Database::pdo()->exec(
    "INSERT INTO dg_team_assets (id, team_id, kind, name, inventory_no) VALUES
        (5, 1, 'device', 'Messgeraet', 'INV-5')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_equipment (job_id, team_asset_id, start_date, note) VALUES
        (20, 5, '2026-12-22', 'mitnehmen')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_time (job_id, contact_id, work_date, minutes, note) VALUES
        (20, 1, '2026-12-21', 90, 'eigene Zeit'),
        (20, 2, '2026-12-21', 45, 'fremde Zeit')"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_passages (id, job_id, fulfillment_status, ended_at) VALUES
        (7, 20, 'in_progress', NULL)"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_acceptance_items (id, passage_id, label, is_required, is_fulfilled) VALUES
        (70, 7, 'Foto der Anlage', 1, 0),
        (71, 7, 'Kunde informiert', 0, 1)"
);
Database::pdo()->exec(
    "INSERT INTO dg_order_job_acceptance_photos (item_id, original_name, stored_path) VALUES
        (71, 'nachweis.jpg', 'storage/secret/nachweis.jpg')"
);

$modulesOn = [
    'enabled' => true,
    'modules' => [
        'dispatch' => false,
        'time_material' => true,
        'equipment' => true,
        'checklist' => true,
    ],
];

SettingsStore::$values['order_fulfillment'] = ['enabled' => false];
assertMaa2a(MobileStaffApi::jobFilePayload(1, 20) === null, 'Hauptswitch aus liefert keine Akte');

SettingsStore::$values['order_fulfillment'] = $modulesOn;
assertMaa2a(MobileStaffApi::jobFilePayload(1, 21) === null, 'fremder Kopf bleibt verborgen');
assertMaa2a(MobileStaffApi::jobFilePayload(1, 22) === null, 'gelöster Kopf bleibt verborgen');
assertMaa2a(MobileStaffApi::jobFilePayload(1, 99) === null, 'unbekannter Kopf bleibt verborgen');
assertMaa2a(MobileStaffApi::jobFilePayload(2, 20) === null, 'anderer Kontakt sieht den fremden Kopf nicht');

$beforePassages = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_passages')->fetchColumn();
$file = MobileStaffApi::jobFilePayload(1, 20);
assertMaa2a(is_array($file), 'eigene offene Zuweisung liefert die Akte');
assertMaa2a((int) ($file['id'] ?? 0) === 20, 'Kennung der Akte');
assertMaa2a(($file['title'] ?? '') === 'Eigener offener Kopf', 'Bezeichnung der Akte');
assertMaa2a(($file['number'] ?? '') === 'AB-100', 'Nummer des Kopfbelegs');
assertMaa2a(($file['status'] ?? '') === 'in_progress', 'Standschlüssel');
assertMaa2a(($file['status_label'] ?? '') === 'In Arbeit', 'Bearbeitungsstand');
assertMaa2a(($file['due_date'] ?? '') === '2026-12-24', 'Frist');
assertMaa2a(($file['customer'] ?? '') === 'Kunde Nord', 'Kunde');
assertMaa2a(($file['phone'] ?? '') === '030 111', 'Telefon des Kunden');
assertMaa2a(
    ($file['address_lines'] ?? null) === ['Halle 2', 'Werkstrasse 4', '10115 Berlin', 'DE'],
    'Einsatzadresse aus dem Kundenkontakt'
);

$positions = $file['positions'] ?? null;
assertMaa2a(is_array($positions) && count($positions) === 2, 'Positionen des Kopfbelegs');
assertMaa2a(($positions[0]['title'] ?? '') === 'Montage vor Ort', 'erste Position ohne Betrag');
assertMaa2a(($positions[0]['quantity'] ?? '') === '2.5', 'Menge der ersten Position');
assertMaa2a(($positions[0]['unit'] ?? '') === 'Std', 'Einheit der ersten Position');
assertMaa2a(($positions[1]['article_number'] ?? '') === 'M-2', 'Artikelnummer der zweiten Position');
foreach ($positions as $position) {
    assertMaa2a(is_array($position), 'Position ist lesbar');
    foreach (['unit_price_gross', 'gross_amount', 'tax_rate', 'price', 'amount'] as $forbidden) {
        assertMaa2a(!array_key_exists($forbidden, $position), 'Position ohne Feld ' . $forbidden);
    }
}

$notes = $file['notes'] ?? null;
assertMaa2a(is_array($notes) && count($notes) === 2, 'nur Bemerkungen, kein Standwechsel');
assertMaa2a(($notes[0]['text'] ?? '') === 'Bitte Seiteneingang nutzen.', 'erste Bemerkung');
assertMaa2a(($notes[1]['text'] ?? '') === 'Schluessel liegt beim Empfang.', 'zweite Bemerkung bleibt');
assertMaa2a(($notes[0]['actor'] ?? '') === 'Büro Beispiel', 'Bemerkung nennt die Person');

$equipment = $file['equipment'] ?? null;
assertMaa2a(is_array($equipment) && count($equipment) === 1, 'zugewiesenes Mittel');
assertMaa2a(str_contains((string) ($equipment[0]['label'] ?? ''), 'Messgeraet'), 'Mittel nennt den Namen');
assertMaa2a(str_contains((string) ($equipment[0]['label'] ?? ''), 'INV-5'), 'Mittel nennt die Inventarnummer');
assertMaa2a(array_key_exists('location_hint', $equipment[0]), 'Mittel hat den Fundhinweis');
assertMaa2a(($equipment[0]['location_hint'] ?? '') === 'Ort noch nicht erfasst.', 'ohne Ortsschema sagt der Hinweis, dass der Ort fehlt');

$acceptance = $file['acceptance'] ?? null;
assertMaa2a(is_array($acceptance), 'Abnahme ist lesbar');
$items = $acceptance['items'] ?? null;
assertMaa2a(is_array($items) && count($items) === 2, 'Kriterien des aktuellen Durchgangs');
assertMaa2a(($items[0]['label'] ?? '') === 'Foto der Anlage', 'Pflichtkriterium');
assertMaa2a(($items[0]['is_required'] ?? false) === true, 'Pflicht ist markiert');
assertMaa2a(($items[0]['photo_count'] ?? -1) === 0, 'offenes Kriterium ohne Foto');
assertMaa2a(($items[1]['photo_count'] ?? 0) === 1, 'Fotozahl ohne Dateipfad');
$fileJson = json_encode($file, JSON_UNESCAPED_UNICODE);
assertMaa2a(is_string($fileJson) && !str_contains($fileJson, 'storage/secret'), 'Akte enthält keinen Fotopfad');

$hours = $file['hours'] ?? null;
assertMaa2a(is_array($hours) && count($hours) === 1, 'nur eigene Stunden');
assertMaa2a((int) ($hours[0]['minutes'] ?? 0) === 90, 'eigene Minuten');
assertMaa2a(($hours[0]['note'] ?? '') === 'eigene Zeit', 'eigene Stundennotiz');
assertMaa2a(!array_key_exists('labor_rate', $hours[0]), 'Stunden ohne Satz');

assertMaa2a(($file['appointments'] ?? null) === [], 'Einsatz aus lässt den Termin weg');
assertMaa2a(!array_key_exists('chain', $file), 'keine Kette der Verkaufsbelege');
assertMaa2a(!maa2aJsonHasAmount($file), 'Akte enthält keine Beträge');

$afterPassages = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_passages')->fetchColumn();
assertMaa2a($afterPassages === $beforePassages, 'Lesen legt keinen Durchgang an');

$closed = MobileStaffApi::jobFilePayload(1, 23);
assertMaa2a(is_array($closed) && ($closed['title'] ?? '') === 'Abgeschlossener Kopf', 'abgeschlossener Kopf bleibt bei offener Zuweisung lesbar');
assertMaa2a(($closed['due_date'] ?? '') === '2026-12-20', 'Frist des abgeschlossenen Kopfes aus dem Lieferdatum');

SettingsStore::$values['order_fulfillment'] = [
    'enabled' => true,
    'modules' => [
        'dispatch' => true,
        'time_material' => false,
        'equipment' => false,
        'checklist' => false,
    ],
];
$slim = MobileStaffApi::jobFilePayload(1, 20);
assertMaa2a(is_array($slim), 'Akte bleibt bei ausgeschalteten Bausteinen lesbar');
assertMaa2a(($slim['equipment'] ?? null) === [], 'Einsatzmittel aus blendet die Mittel aus');
assertMaa2a(array_key_exists('acceptance', $slim) && $slim['acceptance'] === null, 'Checkliste aus blendet die Abnahme aus');
assertMaa2a(($slim['hours'] ?? null) === [], 'Zeit aus blendet die Stunden aus');
assertMaa2a(($slim['appointments'] ?? null) === [], 'Einsatz an ohne Kalendertabelle bleibt leer');
assertMaa2a(!maa2aJsonHasAmount($slim), 'schlanke Akte enthält keine Beträge');

$afterSlim = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_job_passages')->fetchColumn();
assertMaa2a($afterSlim === $beforePassages, 'auch der zweite Lesevorgang schreibt nicht');

echo "MAA2a Selftest bestanden.\n";
