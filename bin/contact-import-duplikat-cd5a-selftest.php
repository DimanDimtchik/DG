<?php
declare(strict_types=1);

/**
 * CD5a: Soft-Match Entscheidungen speichern (Zuordnen / Neu / Skip).
 *
 * Usage: php bin/contact-import-duplikat-cd5a-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function assertCd5a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$softFlag = ContactImportSoftMatch::proposalFlagFromMatch([
    'existing_id' => 42,
    'score' => 40,
    'reasons' => [['code' => 'vat_exact', 'points' => 40]],
    'match_kind' => 'soft',
]);
assertCd5a($softFlag !== null, 'Soft-Flag für Staging');

$openStaging = [
    'created_at' => date('c'),
    'source' => 'other',
    'on_duplicate' => 'update_empty',
    'proposals' => [
        [
            'row' => 2,
            'display_name' => 'Acme Import',
            'payload' => ['display_name' => 'Acme Import', 'email' => 'a@example.de'],
            'existing_id' => null,
            'soft_match' => $softFlag,
        ],
    ],
];
assertCd5a(ContactImportSoftMatch::hasPendingReview($openStaging), 'offene Soft-Zeile erkannt');
assertCd5a(ContactImportSoftMatch::decidedProposals($openStaging) === [], 'ohne Entscheidung keine decided');

ContactImportSoftMatch::clearStaging();
ContactImportSoftMatch::storeStaging($openStaging);
$blocked = ContactImportSoftMatch::commitStaging();
assertCd5a($blocked !== null && $blocked['ok'] === false, 'Commit bei offenen Zeilen blockiert');
assertCd5a(str_contains($blocked['message'], 'entscheiden'), 'Hinweis: zuerst entscheiden');
ContactImportSoftMatch::clearStaging();

$decidedStaging = [
    'created_at' => date('c'),
    'source' => 'other',
    'on_duplicate' => 'update_empty',
    'proposals' => [
        [
            'row' => 2,
            'display_name' => 'Skip Fall',
            'payload' => ['display_name' => 'Skip Fall'],
            'soft_match' => $softFlag,
            'soft_decision' => 'skip',
            'skipped' => true,
        ],
        [
            'row' => 3,
            'display_name' => 'Schon angewandt',
            'payload' => ['display_name' => 'Schon angewandt'],
            'soft_match' => $softFlag,
            'soft_decision' => 'assign',
            'existing_id' => 42,
            'soft_applied' => true,
        ],
    ],
];
assertCd5a(!ContactImportSoftMatch::hasPendingReview($decidedStaging), 'keine offenen nach Entscheidung');
$decided = ContactImportSoftMatch::decidedProposals($decidedStaging);
assertCd5a(count($decided) === 1 && (int) ($decided[0]['row'] ?? 0) === 2, 'nur unapplied decided');

ContactImportSoftMatch::clearStaging();
ContactImportSoftMatch::storeStaging($decidedStaging);
$skipCommit = ContactImportSoftMatch::commitStaging();
assertCd5a($skipCommit !== null && $skipCommit['ok'] === true, 'Skip-Commit ohne DB ok');
assertCd5a($skipCommit['skipped'] === 1 && $skipCommit['assigned'] === 0 && $skipCommit['created'] === 0, 'nur Skip gezählt');
assertCd5a(str_contains($skipCommit['message'], 'übersprungen'), 'Flash-Text Skip');
assertCd5a(ContactImportSoftMatch::getStaging() === null, 'Staging nach Erfolg geleert');

// Sonstiges-Spiegel: Soft-Skip markiert Sonstiges-Proposal
ContactImportSonstigesNumbers::clearStaging();
ContactImportSonstigesNumbers::storeStaging([
    'created_at' => date('c'),
    'source' => 'other',
    'proposals' => [
        [
            'row' => 5,
            'display_name' => 'Aus Sonstiges',
            'payload' => ['display_name' => 'Aus Sonstiges'],
        ],
    ],
]);
ContactImportSoftMatch::storeStaging([
    'created_at' => date('c'),
    'source' => 'other',
    'on_duplicate' => 'skip',
    'proposals' => [
        [
            'row' => 5,
            'display_name' => 'Aus Sonstiges',
            'payload' => ['display_name' => 'Aus Sonstiges'],
            'soft_match' => $softFlag,
            'soft_decision' => 'skip',
            'skipped' => true,
            'from_sonstiges' => true,
        ],
    ],
]);
$syncCommit = ContactImportSoftMatch::commitStaging();
assertCd5a($syncCommit !== null && $syncCommit['ok'] === true, 'Sonstiges-Soft Skip speichert');
$sonstiges = ContactImportSonstigesNumbers::getStaging();
assertCd5a($sonstiges !== null, 'Sonstiges-Staging bleibt');
$s5 = null;
foreach ($sonstiges['proposals'] as $p) {
    if ((int) ($p['row'] ?? 0) === 5) {
        $s5 = $p;
        break;
    }
}
assertCd5a(($s5['soft_decision'] ?? '') === 'skip' && !empty($s5['soft_applied']), 'Sonstiges spiegelt Soft-Skip');
ContactImportSonstigesNumbers::clearStaging();
ContactImportSoftMatch::clearStaging();

// mergeIncoming öffentlich (Zuordnen-Pfad)
$merged = InstallContactImporter::mergeIncoming(
    ['display_name' => 'Alt', 'email' => 'alt@example.de', 'phone' => ''],
    ['display_name' => 'Neu', 'email' => 'neu@example.de', 'phone' => '0123', 'login' => 'ignore'],
    false
);
assertCd5a(($merged['display_name'] ?? '') === 'Alt', 'update_empty behält Name');
assertCd5a(($merged['email'] ?? '') === 'alt@example.de', 'update_empty behält E-Mail');
assertCd5a(($merged['phone'] ?? '') === '0123', 'update_empty füllt leeres Telefon');
assertCd5a(!isset($merged['login']) || ($merged['login'] ?? '') !== 'ignore', 'login wird nicht gemerged');

$over = InstallContactImporter::mergeIncoming(
    ['display_name' => 'Alt', 'email' => 'alt@example.de'],
    ['display_name' => 'Neu', 'email' => 'neu@example.de'],
    true
);
assertCd5a(($over['display_name'] ?? '') === 'Neu' && ($over['email'] ?? '') === 'neu@example.de', 'update_all überschreibt');

// Verdrahtung
$partial = (string) file_get_contents(DG_ROOT . '/views/partials/contact-import-soft-match.php');
assertCd5a(str_contains($partial, 'contact_import_soft_match_commit'), 'Partial Commit-POST');
assertCd5a(str_contains($partial, 'Import speichern'), 'Partial Speichern-Button');
assertCd5a(str_contains($partial, 'contact_import_soft_match_discard'), 'Partial Verwerfen');
assertCd5a(str_contains($partial, 'dg-form-actions'), 'Katalog Form-Actions');
assertCd5a(!str_contains($partial, 'CD5'), 'kein Plan-Code CD5 in UI');

$kontakte = (string) file_get_contents(DG_ROOT . '/views/modules/kontakte.php');
assertCd5a(str_contains($kontakte, 'contactImportSoftDecided'), 'kontakte übergibt decided');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertCd5a(str_contains($index, 'contact_import_soft_match_commit'), 'index POST Commit');
assertCd5a(str_contains($index, 'ContactImportSoftMatch::commitStaging'), 'index ruft commitStaging');
assertCd5a(str_contains($index, 'contact_import_soft_match_discard'), 'index POST Discard');
assertCd5a(str_contains($index, 'decidedProposals'), 'index lädt decided');

$softSrc = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactImportSoftMatch.php');
assertCd5a(str_contains($softSrc, 'function commitStaging'), 'commitStaging vorhanden');
assertCd5a(str_contains($softSrc, 'ContactRepository::save'), 'CD5a speichert über ContactRepository');
assertCd5a(str_contains($softSrc, 'InstallContactImporter::mergeIncoming'), 'Zuordnen nutzt mergeIncoming');
assertCd5a(str_contains($softSrc, 'syncDecisionsIntoSonstiges'), 'Sonstiges-Sync');

$crm = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactFileImportService.php');
assertCd5a(str_contains($crm, "'on_duplicate'"), 'CRM speichert on_duplicate im Soft-Staging');
assertCd5a(str_contains($crm, 'from_sonstiges'), 'CRM markiert Soft aus Sonstiges');

echo "CD5a Selftest OK\n";
exit(0);
