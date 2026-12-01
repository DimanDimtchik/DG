<?php
declare(strict_types=1);

/**
 * CI8: Finales Speichern der Sonstiges-Vorschläge (ohne Live-DB).
 *
 * Usage: php bin/contact-import-sonstiges-ci8-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

function assertCi8(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$tmpDir = sys_get_temp_dir() . '/dg-ci8-staging-' . bin2hex(random_bytes(4));
assertCi8(@mkdir($tmpDir, 0750, true) || is_dir($tmpDir), 'Temp-Verzeichnis');
$tmpFile = $tmpDir . '/sonstiges-staging.json';
ContactImportSonstigesNumbers::setStagingPathOverride($tmpFile);
ContactImportSonstigesNumbers::clearStaging();

$openStaging = [
    'created_at' => date('c'),
    'source' => 'other',
    'create_calendar_requested' => false,
    'conflicts' => [],
    'remaps' => [
        [
            'row' => 2,
            'display_name' => 'Otto',
            'kind' => 'customer',
            'alt' => '112233',
            'neu' => 'K-100201',
        ],
    ],
    'proposals' => [
        [
            'row' => 2,
            'display_name' => 'Otto',
            'existing_id' => null,
            'staff_suspect' => false,
            'create_calendar' => false,
            'allocated_customer' => true,
            'allocated_supplier' => false,
            'payload' => [
                'login' => 'otto',
                'contact_role' => 'dg_kunde',
                'customer_number' => 'K-100201',
                'supplier_number' => 'L-70001',
            ],
            'remaps' => [],
        ],
    ],
];
assertCi8(!ContactImportSonstigesNumbers::isReadyToCommit($openStaging), 'nicht bereit bei offenem Remap');

$readyStaging = $openStaging;
$readyStaging['remaps'][0]['accepted'] = true;
assertCi8(ContactImportSonstigesNumbers::isReadyToCommit($readyStaging), 'bereit nach Remap-Accept');
assertCi8(count(ContactImportSonstigesNumbers::committableProposals($readyStaging)) === 1, 'ein speicherbarer Vorschlag');

$saved = [];
$calendars = [];
$advanced = ['c' => 0, 's' => 0];
$result = ContactImportSonstigesNumbers::commitProposals(
    $readyStaging,
    static function (array $payload, ?int $existingId) use (&$saved): int {
        $id = $existingId ?? (1000 + count($saved));
        $saved[] = ['id' => $id, 'payload' => $payload, 'existing_id' => $existingId];

        return $id;
    },
    static function (int $contactId, array $proposal) use (&$calendars): void {
        $calendars[] = ['id' => $contactId, 'calendar' => !empty($proposal['create_calendar'])];
    },
    static function (int $c, int $s) use (&$advanced): void {
        $advanced['c'] = $c;
        $advanced['s'] = $s;
    },
    static fn (): ?array => null,
    static fn (): ?array => null
);

assertCi8($result['ok'] === true, 'Commit ok');
assertCi8($result['imported'] === 1, 'ein neu');
assertCi8($result['updated'] === 0, 'kein Update');
assertCi8($result['staging'] === null, 'Staging leer nach Erfolg');
assertCi8(count($saved) === 1, 'Save aufgerufen');
assertCi8((string) ($saved[0]['payload']['login'] ?? '') === 'otto', 'Login gespeichert');
assertCi8($advanced['c'] === 1, 'KdNr-Allokation gezählt');
assertCi8($advanced['s'] === 0, 'keine LiefNr-Allokation');

$blocked = ContactImportSonstigesNumbers::commitProposals(
    $openStaging,
    static fn (array $p, ?int $id): int => 1,
    null,
    null,
    static fn (): ?array => null,
    static fn (): ?array => null
);
assertCi8($blocked['ok'] === false, 'Commit blockiert bei offenem Remap');
assertCi8(!empty($blocked['blocked_by_reviews']), 'blocked_by_reviews gesetzt');

$partialStaging = [
    'created_at' => date('c'),
    'source' => 'other',
    'create_calendar_requested' => true,
    'conflicts' => [],
    'remaps' => [],
    'proposals' => [
        [
            'row' => 2,
            'display_name' => 'Ok',
            'existing_id' => null,
            'staff_suspect' => false,
            'create_calendar' => true,
            'allocated_customer' => false,
            'allocated_supplier' => false,
            'payload' => [
                'login' => 'ok.user',
                'contact_role' => 'dg_eigenmitarbeiter',
                'customer_number' => 'K-1',
                'supplier_number' => '',
            ],
        ],
        [
            'row' => 3,
            'display_name' => 'Fail',
            'existing_id' => null,
            'staff_suspect' => false,
            'create_calendar' => false,
            'payload' => [
                'login' => 'fail.user',
                'contact_role' => 'dg_kunde',
                'customer_number' => 'K-2',
            ],
        ],
    ],
];
$calendars = [];
$partial = ContactImportSonstigesNumbers::commitProposals(
    $partialStaging,
    static function (array $payload, ?int $existingId): int {
        if (($payload['login'] ?? '') === 'fail.user') {
            throw new RuntimeException('Simulierter Fehler');
        }

        return 55;
    },
    static function (int $contactId, array $proposal) use (&$calendars): void {
        if (!empty($proposal['create_calendar'])) {
            $calendars[] = $contactId;
        }
    },
    null,
    static fn (): ?array => null,
    static fn (): ?array => null
);
assertCi8($partial['ok'] === false, 'Teil-Commit nicht ok');
assertCi8($partial['imported'] === 1, 'einer gespeichert');
assertCi8(is_array($partial['staging']), 'Rest-Staging behalten');
assertCi8(count($partial['staging']['proposals'] ?? []) === 1, 'nur Fail-Zeile bleibt');
assertCi8($calendars === [55], 'Kalender-Hook für MA');

$ui = (string) file_get_contents(DG_ROOT . '/views/partials/contact-import-sonstiges-commit.php');
assertCi8(str_contains($ui, 'Kontakte speichern'), 'UI Speichern-Button');
assertCi8(str_contains($ui, 'dg-form-actions'), 'UI form-actions');
assertCi8(!preg_match('/\bCI[0-9]\b/', $ui), 'kein Plan-Code in UI');

$kontakte = (string) file_get_contents(DG_ROOT . '/views/modules/kontakte.php');
assertCi8(str_contains($kontakte, 'contact-import-sonstiges-commit'), 'kontakte bindet Commit-Partial');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertCi8(str_contains($index, 'contact_import_sonstiges_commit'), 'index POST Commit');
assertCi8(str_contains($index, 'commitSonstigesStaging'), 'index ruft Service');

$svc = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactFileImportService.php');
assertCi8(str_contains($svc, 'function commitSonstigesStaging'), 'Service Commit-Methode');
assertCi8(str_contains($svc, 'allocateNext'), 'Nummernkreis beim Commit');

$importer = (string) file_get_contents(DG_ROOT . '/src/Install/InstallContactImporter.php');
assertCi8(str_contains($importer, 'allocated_customer'), 'Importer speichert Allokations-Flags');
assertCi8(str_contains($importer, 'public static function ensureCalendarStaff'), 'ensureCalendarStaff öffentlich');

ContactImportSonstigesNumbers::setStagingPathOverride(null);
@unlink($tmpFile);
@rmdir($tmpDir);

echo "CI8 Selftest bestanden.\n";
exit(0);
