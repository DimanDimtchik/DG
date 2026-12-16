<?php
declare(strict_types=1);

/**
 * KB10 — Panel Kommunikation: Telefonate / Mails / Briefe am CRM-Kontakt.
 *
 *   php bin/kdv-kb10-communication-selftest.php
 *
 * Offline: kein Live-HTTP, keine DB nötig (Mock-Loader).
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB10
 */

$root = dirname(__DIR__);
$fail = 0;

function kb10_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

require $root . '/src/Kdv/KdvContactCommunicationService.php';

// ── Quelltext-Guards ────────────────────────────────────────────

$formSrc = (string) file_get_contents($root . '/views/modules/kdv-kunde-form.php');
kb10_ok(str_contains($formSrc, 'id="kdv-akte-kommunikation"'), 'Panel Kommunikation vorhanden');
kb10_ok(str_contains($formSrc, 'kdvCommunication'), 'View nutzt kdvCommunication');
kb10_ok(str_contains($formSrc, 'Telefonate'), 'Block Telefonate');
kb10_ok(str_contains($formSrc, 'Mails'), 'Block Mails');
kb10_ok(str_contains($formSrc, 'Briefe / Dokumente'), 'Block Briefe/Dokumente');
kb10_ok(str_contains($formSrc, 'dg-table'), 'Katalog-Tabelle');
kb10_ok(str_contains($formSrc, '>Öffnen<'), 'Aktionsbutton Öffnen');
kb10_ok(str_contains($formSrc, 'Keine Einträge'), 'Leerzustand-Text');
kb10_ok(str_contains($formSrc, 'Kein CRM-Kontakt verknüpft'), 'Hinweis ohne Kontakt');
kb10_ok(!preg_match('/kdv-akte-kommunikation[\s\S]{0,800}folgt/', $formSrc), 'Panel Kommunikation nicht mehr „folgt“');
kb10_ok(!str_contains($formSrc, 'KB10'), 'Formular ohne Plan-Code KB10');
kb10_ok(str_contains($formSrc, 'Kein separates Ticket-System'), 'Abgrenzung: kein Ticket-System');

$indexSrc = (string) file_get_contents($root . '/index.php');
kb10_ok(str_contains($indexSrc, 'KdvContactCommunicationService::buildForCustomer'), 'index.php lädt Kommunikation');
kb10_ok(str_contains($indexSrc, "'kdvCommunication'"), 'compact enthält kdvCommunication');
kb10_ok(str_contains($indexSrc, "'kdvHostingInvoices'"), 'compact enthält kdvHostingInvoices (KB8-Nachzug)');

$callSrc = (string) file_get_contents($root . '/src/Cti/CallLogRepository.php');
kb10_ok(str_contains($callSrc, 'function listForContact'), 'CallLogRepository::listForContact');

$autoSrc = (string) file_get_contents($root . '/src/autoload.php');
kb10_ok(str_contains($autoSrc, 'KdvContactCommunicationService'), 'Autoload-Eintrag');

$svcSrc = (string) file_get_contents($root . '/src/Kdv/KdvContactCommunicationService.php');
kb10_ok(str_contains($svcSrc, 'EMPTY_LABEL'), 'EMPTY_LABEL definiert');
kb10_ok(KdvContactCommunicationService::EMPTY_LABEL === 'Keine Einträge', 'EMPTY_LABEL Text');

// ── Mapping ─────────────────────────────────────────────────────

$mappedCalls = KdvContactCommunicationService::mapCalls([
    [
        'id' => 7,
        'started_at' => '2026-12-16 10:00:00',
        'direction' => 'in',
        'phone_e164' => '+491701234567',
        'status' => 'ended',
        'duration_sec' => 125,
    ],
]);
kb10_ok(count($mappedCalls) === 1, 'mapCalls: 1 Zeile');
kb10_ok(($mappedCalls[0]['direction_label'] ?? '') === 'Eingehend', 'mapCalls Richtung');
kb10_ok(($mappedCalls[0]['duration_label'] ?? '') === '2:05', 'mapCalls Dauer');
kb10_ok(str_contains((string) ($mappedCalls[0]['open_url'] ?? ''), 'page=telefon'), 'mapCalls Öffnen → Telefon');

$mappedMails = KdvContactCommunicationService::mapMails([
    [
        'id' => 55,
        'direction' => 'out',
        'subject' => 'Lizenzfrage',
        'party_address' => 'kunde@example.com',
        'activity_at' => '2026-12-15 09:00:00',
        'linked' => true,
    ],
]);
kb10_ok(count($mappedMails) === 1, 'mapMails: 1 Zeile');
kb10_ok(str_contains((string) ($mappedMails[0]['direction_label'] ?? ''), 'Ausgang'), 'mapMails Richtung');
kb10_ok(str_contains((string) ($mappedMails[0]['open_url'] ?? ''), 'page=post&id=55'), 'mapMails Öffnen → Post');

$mappedDocs = KdvContactCommunicationService::mapDocuments([
    [
        'id' => 3,
        'title' => '',
        'subject' => 'Willkommensbrief',
        'status' => 'final',
        'updated_at' => '2026-12-14 12:00:00',
    ],
]);
kb10_ok(count($mappedDocs) === 1, 'mapDocuments: 1 Zeile');
kb10_ok(($mappedDocs[0]['title'] ?? '') === 'Willkommensbrief', 'mapDocuments Titel aus subject');
kb10_ok(str_contains((string) ($mappedDocs[0]['open_url'] ?? ''), 'dokumentenverfasser-form'), 'mapDocuments Öffnen → Verfasser');

// ── Loader-Mock / buildForCustomer ──────────────────────────────

KdvContactCommunicationService::useCallsLoaderForTests(static function (int $contactId, int $limit): array {
    kb10_ok($contactId === 42, 'Calls-Loader erhält contact_id');
    return [[
        'id' => 1,
        'started_at' => '2026-12-01 08:00:00',
        'direction' => 'out',
        'phone_raw' => '030123',
        'status' => 'ended',
        'duration_sec' => 0,
    ]];
});
KdvContactCommunicationService::useMailsLoaderForTests(static function (int $contactId, int $limit, $viewer): array {
    kb10_ok($contactId === 42, 'Mails-Loader erhält contact_id');
    return [[
        'id' => 9,
        'direction' => 'in',
        'subject' => 'Hallo',
        'from_address' => 'a@b.de',
        'activity_at' => '2026-12-02',
    ]];
});
KdvContactCommunicationService::useDocumentsLoaderForTests(static function (int $contactId, int $limit): array {
    kb10_ok($contactId === 42, 'Docs-Loader erhält contact_id');
    return [[
        'id' => 4,
        'title' => 'Brief',
        'status' => 'draft',
        'updated_at' => '2026-12-03',
    ]];
});

$built = KdvContactCommunicationService::buildForCustomer(['contact_id' => 42]);
kb10_ok(($built['contact_id'] ?? 0) === 42, 'build contact_id');
kb10_ok(count($built['calls'] ?? []) === 1, 'build calls');
kb10_ok(count($built['mails'] ?? []) === 1, 'build mails');
kb10_ok(count($built['documents'] ?? []) === 1, 'build documents');
kb10_ok(($built['calls'][0]['direction_label'] ?? '') === 'Ausgehend', 'build call mapped');

$empty = KdvContactCommunicationService::buildForCustomer(['contact_id' => 0]);
kb10_ok(($empty['contact_id'] ?? -1) === 0, 'ohne Kontakt: contact_id 0');
kb10_ok(($empty['calls'] ?? null) === [] && ($empty['mails'] ?? null) === [] && ($empty['documents'] ?? null) === [], 'ohne Kontakt: leere Listen');

KdvContactCommunicationService::useCallsLoaderForTests(null);
KdvContactCommunicationService::useMailsLoaderForTests(null);
KdvContactCommunicationService::useDocumentsLoaderForTests(null);

if ($fail > 0) {
    fwrite(STDERR, "KB10 Selftest: {$fail} Fehler\n");
    exit(1);
}

echo "KB10 Selftest: OK\n";
exit(0);
