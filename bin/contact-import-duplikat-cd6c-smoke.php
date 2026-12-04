<?php
declare(strict_types=1);

/**
 * CD6c: Live-Smoke auf Dev-DB (ganz-om.de) — Fixture Seed → Re-Import → Soft-Entscheidungen.
 * Räumt demo-cd-* Kontakte danach wieder auf.
 *
 * Usage (auf Dev):
 *   php bin/contact-import-duplikat-cd6c-smoke.php
 */

require_once dirname(__DIR__) . '/bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

function assertCd6c(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

function cd6cCleanupDemoContacts(): int
{
    $pdo = Database::pdo();
    $stmt = $pdo->query(
        "SELECT id, login FROM dg_contacts
         WHERE login LIKE 'demo-cd-%'
         ORDER BY id"
    );
    $n = 0;
    foreach ($stmt as $row) {
        ContactRepository::delete((int) $row['id']);
        $n++;
    }

    return $n;
}

function cd6cRunImport(string $path, string $onDuplicate = 'skip'): array
{
    $seen = ['email' => [], 'login' => []];
    $softMatchProposals = [];
    $imported = 0;
    $updated = 0;
    $duplicates = 0;
    $skipped = 0;
    $errors = [];
    $offset = 0;
    $done = false;
    $batches = 0;

    do {
        $batch = InstallContactImporter::importBatch($path, $offset, 'other', [
            'default_role' => 'kunde',
            'force_role' => null,
            'create_calendar' => false,
            'on_duplicate' => $onDuplicate,
            'seen' => $seen,
            'soft_match_proposals' => $softMatchProposals,
        ]);
        $imported += (int) ($batch['imported'] ?? 0);
        $updated += (int) ($batch['updated'] ?? 0);
        $duplicates += (int) ($batch['duplicates'] ?? 0);
        $skipped += (int) ($batch['skipped'] ?? 0);
        foreach ($batch['errors'] ?? [] as $err) {
            $errors[] = (string) $err;
        }
        if (isset($batch['seen']) && is_array($batch['seen'])) {
            $seen = $batch['seen'];
        }
        if (isset($batch['soft_match_proposals']) && is_array($batch['soft_match_proposals'])) {
            $softMatchProposals = $batch['soft_match_proposals'];
        }
        $offset = (int) ($batch['next_offset'] ?? $offset);
        $done = !empty($batch['done']);
        $batches++;
    } while (!$done && $batches < 20);

    if ($softMatchProposals !== []) {
        ContactImportSoftMatch::storeStaging([
            'created_at' => date('c'),
            'source' => 'other',
            'on_duplicate' => $onDuplicate,
            'proposals' => $softMatchProposals,
        ]);
    } else {
        ContactImportSoftMatch::clearStaging();
    }

    return [
        'imported' => $imported,
        'updated' => $updated,
        'duplicates' => $duplicates,
        'skipped' => $skipped,
        'errors' => $errors,
        'soft_count' => count(ContactImportSoftMatch::reviewRows()),
        'soft_proposals' => $softMatchProposals,
    ];
}

assertCd6c(Database::isConfigured(), 'Dev-DB konfiguriert');

$seed = DG_ROOT . '/docs/testdata/import-fixtures/kontakte/kontakte-duplikat-seed.csv';
$imp = DG_ROOT . '/docs/testdata/import-fixtures/kontakte/kontakte-duplikat.csv';
assertCd6c(is_file($seed) && is_file($imp), 'CD6a Fixtures vorhanden');

$cleaned = cd6cCleanupDemoContacts();
echo "Cleanup vorher: {$cleaned} demo-cd Kontakte entfernt\n";
ContactImportSoftMatch::clearStaging();

$seedResult = cd6cRunImport($seed, 'skip');
assertCd6c($seedResult['imported'] === 10, 'Seed: 10 neu (got ' . $seedResult['imported'] . ')');
assertCd6c($seedResult['soft_count'] === 0, 'Seed: keine Soft-Prüfliste');
assertCd6c($seedResult['duplicates'] === 0, 'Seed: keine harten Duplikate');

$re = cd6cRunImport($imp, 'skip');
assertCd6c($re['duplicates'] >= 3, 'Re-Import: ≥3 harte Duplikate (got ' . $re['duplicates'] . ')');
assertCd6c($re['soft_count'] === 6, 'Re-Import: 6 Soft-Prüflisten-Zeilen (got ' . $re['soft_count'] . ')');
assertCd6c($re['imported'] === 1, 'Re-Import: Negativkontrolle als neu (got ' . $re['imported'] . ')');

$staging = ContactImportSoftMatch::getStaging();
assertCd6c($staging !== null, 'Soft-Staging gesetzt');
$review = ContactImportSoftMatch::reviewRows($staging);
assertCd6c(count($review) === 6, 'reviewRows = 6');
foreach ($review as $row) {
    $tierLabel = (string) ($row['tier_label'] ?? '');
    $reasonLabels = $row['reason_labels'] ?? [];
    assertCd6c($tierLabel !== '', 'Tier-Label gesetzt');
    assertCd6c(!preg_match('/\bCD[0-9]+\b/', $tierLabel), 'kein Plan-Code im Tier');
    $joined = is_array($reasonLabels) ? implode(' ', $reasonLabels) : '';
    assertCd6c(!preg_match('/\bCD[0-9]+\b/', $joined), 'kein Plan-Code in Gründen');
}

// Entscheidungen: erste Zuordnen, zweite Neu, Rest Überspringen
$posted = [];
foreach ($review as $i => $row) {
    $r = (int) $row['row'];
    if ($i === 0) {
        $posted[$r] = ['decision' => 'assign'];
    } elseif ($i === 1) {
        $posted[$r] = ['decision' => 'create'];
    } else {
        $posted[$r] = ['decision' => 'skip'];
    }
}
$applied = ContactImportSoftMatch::applySoftDecisions($staging, $posted);
ContactImportSoftMatch::storeStaging($applied['staging']);
assertCd6c($applied['pending'] === 0, 'keine offenen Soft-Zeilen');
assertCd6c($applied['assigned'] === 1 && $applied['created'] === 1 && $applied['skipped'] === 4, '1 assign / 1 create / 4 skip');

$blocked = ContactImportSoftMatch::commitStaging();
assertCd6c($blocked !== null && ($blocked['ok'] ?? false) === true, 'Commit Soft-Entscheidungen ok');
assertCd6c((int) ($blocked['assigned'] ?? 0) === 1, 'Commit: 1 zugeordnet');
assertCd6c((int) ($blocked['created'] ?? 0) === 1, 'Commit: 1 neu angelegt');
assertCd6c((int) ($blocked['skipped'] ?? 0) === 4, 'Commit: 4 übersprungen');

// UI-Guard Partial
$guardCmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(DG_ROOT . '/bin/ui-form-spacing-selftest.php');
$guardOut = [];
$guardCode = 0;
exec($guardCmd . ' 2>&1', $guardOut, $guardCode);
assertCd6c($guardCode === 0, 'UI-Form-Spacing-Selftest grün');
echo implode("\n", array_slice($guardOut, -5)) . "\n";

$partial = (string) file_get_contents(DG_ROOT . '/views/partials/contact-import-soft-match.php');
assertCd6c(!preg_match('/\bCD[0-9]+\b/', $partial), 'Partial ohne Plan-Codes');

$removed = cd6cCleanupDemoContacts();
echo "Cleanup nachher: {$removed} demo-cd Kontakte entfernt\n";
ContactImportSoftMatch::clearStaging();

echo "CD6c Live-Smoke Dev bestanden.\n";
exit(0);
