<?php
declare(strict_types=1);

/**
 * CD3b: Soft-Treffer nicht auto-update; Flag/soft_match in Proposal/Session.
 * Keine View, kein finales Speichern (CD4/CD5).
 *
 * Usage: php bin/contact-import-duplikat-cd3b-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function assertCd3b(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

// --- allowsAutoApply ---
assertCd3b(
    ContactImportSoftMatch::allowsAutoApply(['match_kind' => 'hard', 'existing_id' => 1]) === true,
    'Hart → auto-apply erlaubt'
);
assertCd3b(
    ContactImportSoftMatch::allowsAutoApply(['match_kind' => 'soft', 'existing_id' => 1, 'score' => 40]) === false,
    'Soft → kein auto-apply'
);
assertCd3b(ContactImportSoftMatch::allowsAutoApply(null) === false, 'null → kein auto-apply');

// --- proposalFlagFromMatch ---
$softFlag = ContactImportSoftMatch::proposalFlagFromMatch([
    'existing_id' => 42,
    'score' => 40,
    'reasons' => [['code' => 'vat_exact', 'points' => 40]],
    'match_kind' => 'soft',
]);
assertCd3b($softFlag !== null, 'Soft-Flag erzeugt');
assertCd3b($softFlag['match_kind'] === 'soft' && $softFlag['existing_id'] === 42, 'Soft-Flag Felder');
assertCd3b($softFlag['tier'] === 'strong', 'Soft-Flag Tier stark');
assertCd3b(
    ContactImportSoftMatch::proposalFlagFromMatch([
        'existing_id' => 1,
        'score' => null,
        'reasons' => [['code' => 'hard_email']],
        'match_kind' => 'hard',
    ]) === null,
    'Hart-Match → kein soft_match-Flag'
);

// --- Session staging + reviewRows ---
ContactImportSoftMatch::clearStaging();
assertCd3b(ContactImportSoftMatch::getStaging() === null, 'Staging leer nach clear');

$proposals = [
    [
        'row' => 2,
        'display_name' => 'Acme Test',
        'payload' => ['display_name' => 'Acme Test', 'vat_id' => 'DE123456789'],
        'existing_id' => null,
        'soft_match' => $softFlag,
    ],
    [
        'row' => 3,
        'display_name' => 'Ohne Soft',
        'payload' => ['display_name' => 'Ohne Soft'],
        'existing_id' => null,
        'soft_match' => null,
    ],
    [
        'row' => 4,
        'display_name' => 'Erledigt',
        'payload' => ['display_name' => 'Erledigt'],
        'soft_match' => $softFlag,
        'soft_decision' => 'skip',
    ],
];
ContactImportSoftMatch::storeStaging([
    'created_at' => date('c'),
    'source' => 'other',
    'proposals' => $proposals,
]);
$stored = ContactImportSoftMatch::getStaging();
assertCd3b(is_array($stored) && count($stored['proposals'] ?? []) === 3, 'Staging gespeichert');

$review = ContactImportSoftMatch::reviewRows();
assertCd3b(count($review) === 1 && $review[0]['row'] === 2, 'reviewRows nur offene Soft-Zeilen');
assertCd3b($review[0]['existing_id'] === 42 && $review[0]['match_kind'] === 'soft', 'reviewRows Soft-Daten');

ContactImportSoftMatch::clearStaging();
assertCd3b(ContactImportSoftMatch::getStaging() === null, 'Staging wieder leer');

// --- findSoftMatchHint + Flag (In-Memory-Kandidaten, kein auto-merge) ---
$hint = InstallContactImporter::findSoftMatchHint(
    ['vat_id' => 'DE123456789'],
    [['id' => 99, 'vat_id' => 'DE 123 456 789']]
);
assertCd3b($hint !== null && $hint['match_kind'] === 'soft', 'Soft-Hint vorhanden');
$flag = ContactImportSoftMatch::proposalFlagFromMatch($hint);
assertCd3b($flag !== null && $flag['existing_id'] === 99, 'Hint → Proposal-Flag');
assertCd3b(ContactImportSoftMatch::allowsAutoApply($hint) === false, 'Hint nicht auto-apply');

// Hart vor Soft bleibt (CD3a/CD3b)
$hardContact = new Contact(
    7, 'login7', '', 'A', 'B', 'A B', '',
    'a@example.de', '', '', '', '', '', '', '', '',
    '', '', '', '', 'DE', '', '', '', '', 'DE',
    '', 'dg_kunde', [], [], [], [], []
);
$resolved = InstallContactImporter::resolveMatchResult(
    $hardContact,
    'a@example.de',
    'login7',
    '',
    '',
    ['vat_id' => 'DE123456789'],
    [['id' => 99, 'vat_id' => 'DE123456789']]
);
assertCd3b($resolved !== null && $resolved['match_kind'] === 'hard', 'Hart gewinnt weiter');
assertCd3b(ContactImportSoftMatch::allowsAutoApply($resolved) === true, 'Hart auto-apply');
assertCd3b(
    ContactImportSoftMatch::proposalFlagFromMatch($resolved) === null,
    'Hart erzeugt kein soft_match am Proposal'
);

// --- Quell-Guards ---
$importerSrc = (string) file_get_contents(DG_ROOT . '/src/Install/InstallContactImporter.php');
assertCd3b(str_contains($importerSrc, 'soft_match'), 'Importer soft_match');
assertCd3b(str_contains($importerSrc, 'softMatchProposals'), 'Importer softMatchProposals');
assertCd3b(str_contains($importerSrc, 'ContactImportSoftMatch::proposalFlagFromMatch'), 'Importer nutzt Soft-Flag');
assertCd3b(str_contains($importerSrc, 'weicher Treffer'), 'Kommentar kein Auto-Create Soft');

$fileSrc = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactFileImportService.php');
assertCd3b(str_contains($fileSrc, 'ContactImportSoftMatch::storeStaging'), 'FileImport speichert Soft-Staging');
assertCd3b(str_contains($fileSrc, 'soft_match_count'), 'FileImport soft_match_count');

$softSrc = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactImportSoftMatch.php');
assertCd3b(str_contains($softSrc, 'SESSION_KEY'), 'Soft-Match Session-Zeiger-Key');
assertCd3b(str_contains($softSrc, 'ContactImportStagingStore::store'), 'Soft-Match nutzt JSON-Store');
assertCd3b(!str_contains($softSrc, 'views/'), 'keine View in Soft-Match-Klasse');
assertCd3b(str_contains($softSrc, 'nie still'), 'Fachregel kein stilles Merge dokumentiert');

$storeSrc = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactImportStagingStore.php');
assertCd3b(str_contains($storeSrc, 'storage/contact-import'), 'Store-Pfad storage/contact-import');
$pointer = $_SESSION[ContactImportSoftMatch::SESSION_KEY] ?? null;
// nach clearStaging oben: Zeiger weg; erneuter Roundtrip mit Dateiprüfung
ContactImportSoftMatch::storeStaging([
    'created_at' => date('c'),
    'source' => 'other',
    'proposals' => [['row' => 9, 'display_name' => 'Soft JSON', 'soft_match' => $softFlag]],
]);
$pointer = $_SESSION[ContactImportSoftMatch::SESSION_KEY] ?? null;
assertCd3b(is_array($pointer) && isset($pointer['file']), 'Soft-Session nur Datei-Zeiger');
assertCd3b(!isset($pointer['proposals']), 'Soft-Session ohne Payload');
$softFile = ContactImportStagingStore::directoryPath() . '/' . $pointer['file'];
assertCd3b(is_file($softFile), 'Soft-Staging-JSON existiert');
ContactImportSoftMatch::clearStaging();
assertCd3b(!is_file($softFile), 'Soft-Staging-JSON nach clear gelöscht');

echo "CD3b Selftest OK\n";
exit(0);
