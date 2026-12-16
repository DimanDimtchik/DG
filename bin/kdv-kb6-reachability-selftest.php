<?php
declare(strict_types=1);

/**
 * KB6 — Erreichbarkeit + kritische Fehler: Mock/Fixture, UI-Guards.
 *
 *   php bin/kdv-kb6-reachability-selftest.php
 *
 * Offline: kein Live-HTTP.
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB6
 */

$root = dirname(__DIR__);
$fail = 0;

function kb6_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

require $root . '/src/Kdv/KdvInstanceReachabilityClient.php';
require $root . '/src/Kdv/KdvInstanceCriticalErrorService.php';
require $root . '/src/Kdv/KdvInstanceCriticalErrorsClient.php';

// ── Reachability Mock ───────────────────────────────────────────

KdvInstanceReachabilityClient::useHttpForTests(static function (string $url): array {
    kb6_ok(str_ends_with($url, '/login'), 'Reachability prüft Login-URL');
    kb6_ok(str_contains($url, 'kunde.example.test'), 'Reachability nutzt Kunden-Domain');
    return ['ok' => true, 'status' => 200];
});

$up = KdvInstanceReachabilityClient::checkForCustomer([
    'domain' => 'kunde.example.test',
]);
kb6_ok($up['ok'] === true && $up['reachable'] === true, 'Mock Login 200 → erreichbar');
kb6_ok($up['label'] === 'Erreichbar', 'Label „Erreichbar“');
kb6_ok($up['login_url'] === 'https://kunde.example.test/login', 'Login-URL gesetzt');

KdvInstanceReachabilityClient::useHttpForTests(static function (string $url): array {
    return ['ok' => false, 'status' => 0, 'error' => 'Timeout'];
});
$down = KdvInstanceReachabilityClient::checkForCustomer(['domain' => 'down.example.test']);
kb6_ok($down['reachable'] === false && $down['label'] === 'Nicht erreichbar', 'Mock Ausfall → nicht erreichbar');

$noDomain = KdvInstanceReachabilityClient::checkForCustomer(['domain' => '']);
kb6_ok($noDomain['reachable'] === false && $noDomain['ok'] === false, 'Ohne Domain: nicht erreichbar');

KdvInstanceReachabilityClient::useHttpForTests(null);

// ── Critical errors Fixture ─────────────────────────────────────

$fixture = KdvInstanceCriticalErrorService::recentFromEntries([
    ['at' => '2026-12-16T09:00:00Z', 'message' => 'Datenbankverbindung fehlgeschlagen'],
    ['at' => '2026-12-16T08:30:00Z', 'message' => ''],
    ['message' => 'Speicher voll'],
], 10);
kb6_ok(count($fixture) === 2, 'Fixture filtert leere Meldungen');
kb6_ok($fixture[0]['message'] === 'Datenbankverbindung fehlgeschlagen', 'Fixture erste Zeile korrekt');

KdvInstanceCriticalErrorService::useMemoryForTests([]);
KdvInstanceCriticalErrorService::record('Kritischer Testfehler', '2026-12-16T10:00:00Z');
$mem = KdvInstanceCriticalErrorService::recent(5);
kb6_ok(count($mem) === 1 && $mem[0]['message'] === 'Kritischer Testfehler', 'record() schreibt in Memory-Ringpuffer');
KdvInstanceCriticalErrorService::useMemoryForTests(null);

// ── Client Mock ─────────────────────────────────────────────────

KdvInstanceCriticalErrorsClient::useHttpForTests(static function (string $url, string $key): array {
    kb6_ok(str_contains($url, '/api/kdv/instance-critical-errors'), 'Client ruft instance-critical-errors');
    kb6_ok($key === 'GS-TEST-KEY', 'Client sendet Lizenzschlüssel');
    return [
        'ok' => true,
        'status' => 200,
        'raw' => json_encode([
            'ok' => true,
            'errors' => [
                ['at' => '2026-12-16T09:00:00Z', 'message' => 'Datenbankverbindung fehlgeschlagen'],
            ],
        ], JSON_UNESCAPED_UNICODE),
    ];
});

$fetched = KdvInstanceCriticalErrorsClient::fetchForCustomer([
    'domain' => 'kunde.example.test',
    'license_key' => 'GS-TEST-KEY',
]);
kb6_ok($fetched['ok'] === true, 'Client Mock ok');
kb6_ok(
    isset($fetched['errors'][0]['message']) && $fetched['errors'][0]['message'] === 'Datenbankverbindung fehlgeschlagen',
    'Client liefert Fixture-Fehlermeldung'
);

$noKey = KdvInstanceCriticalErrorsClient::fetchForCustomer(['domain' => 'x.test', 'license_key' => '']);
kb6_ok($noKey['ok'] === false && $noKey['errors'] === [], 'Ohne Lizenzschlüssel: Fehler, keine Liste');

KdvInstanceCriticalErrorsClient::useHttpForTests(null);

// ── Quelltext-Guards ────────────────────────────────────────────

$svcSrc = (string) file_get_contents($root . '/src/Kdv/KdvInstanceCriticalErrorService.php');
kb6_ok(!preg_match('/\b(INSERT|UPDATE|DELETE)\b/i', $svcSrc), 'Error-Service ohne SQL-Write');
kb6_ok(str_contains($svcSrc, 'DG_STORAGE'), 'Error-Service nutzt Instanz-Storage');

$apiSrc = (string) file_get_contents($root . '/src/Kdv/KdvInstanceCriticalErrorsApi.php');
kb6_ok(str_contains($apiSrc, 'REQUEST_METHOD') && str_contains($apiSrc, 'GET'), 'API nur GET');
kb6_ok(str_contains($apiSrc, 'hash_equals'), 'API prüft Lizenzschlüssel');

$indexSrc = (string) file_get_contents($root . '/index.php');
kb6_ok(str_contains($indexSrc, "/api/kdv/instance-critical-errors"), 'index.php Route instance-critical-errors');
kb6_ok(str_contains($indexSrc, 'KdvInstanceReachabilityClient::checkForCustomer'), 'Akte prüft Erreichbarkeit');
kb6_ok(str_contains($indexSrc, 'KdvInstanceCriticalErrorsClient::fetchForCustomer'), 'Akte lädt kritische Fehler');
kb6_ok(str_contains($indexSrc, "'kdvReachabilityResult'"), 'kdvReachabilityResult in compact');
kb6_ok(str_contains($indexSrc, "'kdvCriticalErrorsResult'"), 'kdvCriticalErrorsResult in compact');

$formSrc = (string) file_get_contents($root . '/views/modules/kdv-kunde-form.php');
kb6_ok(str_contains($formSrc, 'id="kdv-akte-instanz"'), 'Panel Instanz vorhanden');
kb6_ok(str_contains($formSrc, 'Erreichbarkeit'), 'Erreichbarkeit-Statuszeile');
kb6_ok(str_contains($formSrc, 'dg-badge'), 'Badge für Erreichbarkeit');
kb6_ok(str_contains($formSrc, 'Erreichbar') && str_contains($formSrc, 'Nicht erreichbar'), 'Labels Erreichbar / Nicht erreichbar');
kb6_ok(str_contains($formSrc, 'Kritische Fehlermeldungen'), 'Unterabschnitt kritische Fehler');
kb6_ok(str_contains($formSrc, 'kdvReachabilityResult'), 'View nutzt kdvReachabilityResult');
kb6_ok(str_contains($formSrc, 'kdvCriticalErrorsResult'), 'View nutzt kdvCriticalErrorsResult');
kb6_ok(!str_contains($formSrc, 'KB6'), 'View ohne Plan-Code KB6');
kb6_ok(!preg_match('/CRM-Version/u', $formSrc), 'Keine CRM-Versionszeile');

$autoSrc = (string) file_get_contents($root . '/src/autoload.php');
kb6_ok(str_contains($autoSrc, 'KdvInstanceReachabilityClient'), 'Autoload ReachabilityClient');
kb6_ok(str_contains($autoSrc, 'KdvInstanceCriticalErrorService'), 'Autoload CriticalErrorService');
kb6_ok(str_contains($autoSrc, 'KdvInstanceCriticalErrorsApi'), 'Autoload CriticalErrorsApi');
kb6_ok(str_contains($autoSrc, 'KdvInstanceCriticalErrorsClient'), 'Autoload CriticalErrorsClient');

if ($fail > 0) {
    echo "KB6 Selftest FEHLER: {$fail}\n";
    exit(1);
}

echo "KB6 Erreichbarkeit Selftest bestanden.\n";
exit(0);
