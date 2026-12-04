<?php
declare(strict_types=1);

/**
 * CD4a: Soft-Match Prüfliste — reviewRows, Entscheidungen, Partial/POST-Verdrahtung.
 *
 * Usage: php bin/contact-import-duplikat-cd4a-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function assertCd4a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

assertCd4a(ContactImportSoftMatch::tierLabel('strong') === 'sehr ähnlich', 'Tier stark → sehr ähnlich');
assertCd4a(ContactImportSoftMatch::tierLabel('medium') === 'möglich', 'Tier mittel → möglich');
assertCd4a(ContactImportSoftMatch::reasonLabel('vat_exact') === 'USt-IdNr. gleich', 'Grund USt');
assertCd4a(ContactImportSoftMatch::reasonLabel('company_fuzzy') === 'Firma ähnlich', 'Grund Firma');

$softFlag = ContactImportSoftMatch::proposalFlagFromMatch([
    'existing_id' => 42,
    'score' => 40,
    'reasons' => [
        ['code' => 'vat_exact', 'points' => 40],
        ['code' => 'company_exact', 'points' => 25],
    ],
    'match_kind' => 'soft',
]);
assertCd4a($softFlag !== null && $softFlag['tier'] === 'strong', 'Soft-Flag stark');

$staging = [
    'created_at' => date('c'),
    'source' => 'other',
    'proposals' => [
        [
            'row' => 2,
            'display_name' => 'Acme Import',
            'payload' => [
                'display_name' => 'Acme Import',
                'company_name' => 'Acme GmbH',
                'email' => 'a@example.de',
                'address1_city' => 'Köln',
            ],
            'existing_id' => null,
            'soft_match' => $softFlag,
        ],
        [
            'row' => 3,
            'display_name' => 'Mittel Fall',
            'payload' => ['display_name' => 'Mittel Fall'],
            'soft_match' => ContactImportSoftMatch::proposalFlagFromMatch([
                'existing_id' => 7,
                'score' => 20,
                'reasons' => [['code' => 'person_exact', 'points' => 20]],
                'match_kind' => 'soft',
            ]),
        ],
        [
            'row' => 4,
            'display_name' => 'Schon entschieden',
            'soft_match' => $softFlag,
            'soft_decision' => 'skip',
            'skipped' => true,
        ],
    ],
];

$rows = ContactImportSoftMatch::reviewRows($staging);
assertCd4a(count($rows) === 2, 'zwei offene Soft-Zeilen');
assertCd4a((int) $rows[0]['row'] === 2 && $rows[0]['default_decision'] === 'assign', 'Stark → Default Zuordnen');
assertCd4a((int) $rows[1]['row'] === 3 && $rows[1]['default_decision'] === 'create', 'Mittel → Default Neu');
assertCd4a(in_array('USt-IdNr. gleich', $rows[0]['reason_labels'], true), 'UI-Grund ohne Plan-Code');
assertCd4a($rows[0]['tier_label'] === 'sehr ähnlich', 'UI-Tier ohne Score-Zahl');

$after = ContactImportSoftMatch::applySoftDecisions($staging, [
    '2' => ['decision' => 'assign'],
    '3' => ['decision' => 'create'],
]);
assertCd4a($after['decided'] === 2, 'zwei Entscheidungen');
assertCd4a($after['pending'] === 0, 'keine offenen Soft-Zeilen');
assertCd4a($after['assigned'] === 1 && $after['created'] === 1, 'zuordnen + neu');

$p2 = null;
$p3 = null;
foreach ($after['staging']['proposals'] as $p) {
    if ((int) ($p['row'] ?? 0) === 2) {
        $p2 = $p;
    }
    if ((int) ($p['row'] ?? 0) === 3) {
        $p3 = $p;
    }
}
assertCd4a(($p2['soft_decision'] ?? '') === 'assign' && (int) ($p2['existing_id'] ?? 0) === 42, 'Zuordnen setzt existing_id');
assertCd4a(
    ($p3['soft_decision'] ?? '') === 'create'
        && array_key_exists('existing_id', $p3)
        && $p3['existing_id'] === null,
    'Neu lässt existing_id null'
);

$skipOnly = ContactImportSoftMatch::applySoftDecisions($staging, [
    '2' => ['decision' => 'skip'],
]);
assertCd4a($skipOnly['skipped'] === 1, 'Überspringen zählt');
assertCd4a(!empty($skipOnly['staging']['proposals'][0]['skipped']), 'Skip-Flag gesetzt');

// Persistenz Roundtrip
ContactImportSoftMatch::clearStaging();
ContactImportSoftMatch::storeStaging($staging);
$fromStore = ContactImportSoftMatch::resolveSoftFromPost([
    '2' => ['decision' => 'assign'],
    '3' => ['decision' => 'skip'],
]);
assertCd4a($fromStore !== null && $fromStore['decided'] === 2, 'resolveSoftFromPost speichert');
assertCd4a(ContactImportSoftMatch::reviewRows() === [], 'nach Entscheidungen keine offenen Zeilen');
ContactImportSoftMatch::clearStaging();

// Partial + Verdrahtung
$partial = (string) file_get_contents(DG_ROOT . '/views/partials/contact-import-soft-match.php');
assertCd4a(str_contains($partial, 'Ähnlicher Kontakt gefunden'), 'Partial Titel');
assertCd4a(str_contains($partial, 'contact_import_soft_match_resolve'), 'Partial POST-Name');
assertCd4a(str_contains($partial, 'Zuordnen'), 'Aktion Zuordnen');
assertCd4a(str_contains($partial, 'Neu anlegen'), 'Aktion Neu');
assertCd4a(str_contains($partial, 'Überspringen'), 'Aktion Überspringen');
assertCd4a(str_contains($partial, 'dg-form') && str_contains($partial, 'dg-form-actions'), 'Katalog Form');
assertCd4a(str_contains($partial, 'dg-button dg-button--small'), 'Treffer-Link als Button');
assertCd4a(!str_contains($partial, 'CD4'), 'kein Plan-Code CD4 in UI');
assertCd4a(!str_contains($partial, 'Score'), 'kein Score-Label in UI');

$kontakte = (string) file_get_contents(DG_ROOT . '/views/modules/kontakte.php');
assertCd4a(str_contains($kontakte, 'contact-import-soft-match'), 'kontakte lädt Soft-Partial');

$index = (string) file_get_contents(DG_ROOT . '/index.php');
assertCd4a(str_contains($index, 'contact_import_soft_match_resolve'), 'index POST Soft-Match');
assertCd4a(str_contains($index, 'ContactImportSoftMatch::reviewRows'), 'index lädt Soft-Review');
assertCd4a(str_contains($index, 'ContactImportSoftMatch::resolveSoftFromPost'), 'index ruft resolveSoftFromPost');

$softSrc = (string) file_get_contents(DG_ROOT . '/src/Contact/ContactImportSoftMatch.php');
assertCd4a(str_contains($softSrc, 'function applySoftDecisions'), 'applySoftDecisions vorhanden');
assertCd4a(str_contains($softSrc, 'function resolveSoftFromPost'), 'resolveSoftFromPost vorhanden');
// CD4a nur Staging-Entscheidungen; Speichern ist CD5a (commitStaging).
assertCd4a(
    preg_match(
        '/function applySoftDecisions\b[\s\S]*?^    public static function /m',
        $softSrc,
        $m
    ) === 1
        && !str_contains($m[0], 'ContactRepository::save'),
    'applySoftDecisions speichert Kontakte nicht'
);

echo "CD4a Selftest OK\n";
exit(0);
