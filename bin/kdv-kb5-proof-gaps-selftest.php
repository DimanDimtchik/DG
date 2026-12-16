<?php
declare(strict_types=1);

/**
 * KB5 — Pflichtnachweis-Lücken: Fixture „Handelsregisterauszug fehlt“, lesender Check, UI-Guards.
 *
 *   php bin/kdv-kb5-proof-gaps-selftest.php
 *
 * Offline: kein Live-HTTP, kein Upload/Write in Kunden-DB.
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB5
 */

$root = dirname(__DIR__);
$fail = 0;

function kb5_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

require $root . '/src/Kdv/KdvInstanceProofGapService.php';
require $root . '/src/Kdv/KdvInstanceProofGapsClient.php';

// ── Fixture: Handelsregisterauszug fehlt ────────────────────────

$catalog = [
    'trade_register' => [
        'label' => 'Handelsregisterauszug',
        'level' => 'recommended',
    ],
    'tax_number' => [
        'label' => 'Steuernummer (FA-Schreiben)',
        'level' => 'recommended',
    ],
    'kleinunternehmer' => [
        'label' => 'Kleinunternehmer § 19 (Korrespondenz)',
        'level' => 'optional',
    ],
];

$gapsMissingHr = KdvInstanceProofGapService::gapsFromCatalog($catalog, ['tax_number']);
$messagesHr = array_column($gapsMissingHr, 'message');
kb5_ok($gapsMissingHr !== [], 'Fixture ohne HR-Auszug liefert Lücken');
kb5_ok(in_array('Handelsregisterauszug fehlt', $messagesHr, true), 'Fixture enthält „Handelsregisterauszug fehlt“');
kb5_ok(!in_array('Steuernummer (FA-Schreiben) fehlt', $messagesHr, true), 'Vorhandener Nachweis erzeugt keine Lücke');
kb5_ok(
    !in_array('Kleinunternehmer § 19 (Korrespondenz) fehlt', $messagesHr, true),
    'Optionale Nachweise erscheinen nicht als Pflichtlücke'
);

$gapsComplete = KdvInstanceProofGapService::gapsFromCatalog($catalog, ['trade_register', 'tax_number']);
kb5_ok($gapsComplete === [], 'Mit allen empfohlenen Nachweisen keine Lücken');

$gapsIst = KdvInstanceProofGapService::gapsFromCatalog(
    $catalog,
    ['trade_register', 'tax_number'],
    ['method' => 'ist', 'has_bescheid' => false]
);
$messagesIst = array_column($gapsIst, 'message');
kb5_ok(
    in_array('FA-Bescheid Ist-Versteuerung fehlt', $messagesIst, true),
    'Ist ohne Bescheid erzeugt Lücke FA-Bescheid'
);

$gapsIstOk = KdvInstanceProofGapService::gapsFromCatalog(
    $catalog,
    ['trade_register', 'tax_number'],
    ['method' => 'ist', 'has_bescheid' => true]
);
kb5_ok($gapsIstOk === [], 'Ist mit Bescheid: keine Ist-Lücke');

// ── Client Mock (kein Live-HTTP) ────────────────────────────────

KdvInstanceProofGapsClient::useHttpForTests(static function (string $url, string $key): array {
    kb5_ok(str_contains($url, '/api/kdv/instance-proof-gaps'), 'Client ruft instance-proof-gaps');
    kb5_ok($key === 'GS-TEST-KEY', 'Client sendet Lizenzschlüssel');
    return [
        'ok' => true,
        'status' => 200,
        'raw' => json_encode([
            'ok' => true,
            'gaps' => [
                ['key' => 'trade_register', 'label' => 'Handelsregisterauszug', 'message' => 'Handelsregisterauszug fehlt'],
            ],
        ], JSON_UNESCAPED_UNICODE),
    ];
});

$fetched = KdvInstanceProofGapsClient::fetchForCustomer([
    'domain' => 'kunde.example.test',
    'license_key' => 'GS-TEST-KEY',
]);
kb5_ok($fetched['ok'] === true, 'Client Mock ok');
kb5_ok(
    isset($fetched['gaps'][0]['message']) && $fetched['gaps'][0]['message'] === 'Handelsregisterauszug fehlt',
    'Client liefert Fixture-Zeile Handelsregisterauszug fehlt'
);

$noDomain = KdvInstanceProofGapsClient::fetchForCustomer(['domain' => '', 'license_key' => 'X']);
kb5_ok($noDomain['ok'] === false && $noDomain['gaps'] === [], 'Ohne Domain: Fehler, keine Lücken');

KdvInstanceProofGapsClient::useHttpForTests(null);

// ── Quelltext-Guards ────────────────────────────────────────────

$svcSrc = (string) file_get_contents($root . '/src/Kdv/KdvInstanceProofGapService.php');
kb5_ok(!str_contains($svcSrc, 'SettingsStore::set'), 'Gap-Service ohne SettingsStore::set');
kb5_ok(!str_contains($svcSrc, 'CompanyProofStorage::store'), 'Gap-Service ohne Upload/store');
kb5_ok(!preg_match('/\b(INSERT|UPDATE|DELETE)\b/i', $svcSrc), 'Gap-Service ohne SQL-Write');

$apiSrc = (string) file_get_contents($root . '/src/Kdv/KdvInstanceProofGapsApi.php');
kb5_ok(str_contains($apiSrc, 'REQUEST_METHOD') && str_contains($apiSrc, 'GET'), 'API nur GET');
kb5_ok(str_contains($apiSrc, 'hash_equals'), 'API prüft Lizenzschlüssel');
kb5_ok(!str_contains($apiSrc, 'CompanyProofStorage::store'), 'API ohne Upload/store');
kb5_ok(!str_contains($apiSrc, 'SettingsStore::set'), 'API ohne SettingsStore::set');

$indexSrc = (string) file_get_contents($root . '/index.php');
kb5_ok(str_contains($indexSrc, "/api/kdv/instance-proof-gaps"), 'index.php Route instance-proof-gaps');
kb5_ok(str_contains($indexSrc, 'KdvInstanceProofGapsClient::fetchForCustomer'), 'Akte lädt Nachweis-Lücken per Client');
kb5_ok(str_contains($indexSrc, "'kdvProofGapsResult'"), 'kdvProofGapsResult in compact');

$formSrc = (string) file_get_contents($root . '/views/modules/kdv-kunde-form.php');
kb5_ok(str_contains($formSrc, 'id="kdv-akte-pflichtluecken"'), 'Panel Pflichtlücken vorhanden');
kb5_ok(str_contains($formSrc, 'Pflichtnachweise'), 'Unterabschnitt Pflichtnachweise');
kb5_ok(str_contains($formSrc, 'kdvProofGapsResult'), 'View nutzt kdvProofGapsResult');
kb5_ok(substr_count($formSrc, 'dg-list') >= 2, 'Panel nutzt dg-list (Felder + Nachweise)');
kb5_ok(!str_contains($formSrc, 'KB5'), 'View ohne Plan-Code KB5');
kb5_ok(!preg_match('/CRM-Version/u', $formSrc), 'Keine CRM-Versionszeile');
kb5_ok(!preg_match('/enctype=["\']multipart/u', $formSrc), 'Kein Upload-Formular in KDV-Akte');

$autoSrc = (string) file_get_contents($root . '/src/autoload.php');
kb5_ok(str_contains($autoSrc, 'KdvInstanceProofGapService'), 'Autoload ProofGapService');
kb5_ok(str_contains($autoSrc, 'KdvInstanceProofGapsApi'), 'Autoload ProofGapsApi');
kb5_ok(str_contains($autoSrc, 'KdvInstanceProofGapsClient'), 'Autoload ProofGapsClient');

if ($fail > 0) {
    echo "KB5 Selftest FEHLER: {$fail}\n";
    exit(1);
}

echo "KB5 Pflichtnachweise Selftest bestanden.\n";
exit(0);
