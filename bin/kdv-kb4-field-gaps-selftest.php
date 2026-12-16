<?php
declare(strict_types=1);

/**
 * KB4 — Pflichtfeld-Lücken: Fixture „Feld fehlt“, lesender Check, UI-Guards.
 *
 *   php bin/kdv-kb4-field-gaps-selftest.php
 *
 * Offline: kein Live-HTTP, kein Write in Kunden-DB.
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB4
 */

$root = dirname(__DIR__);
$fail = 0;

function kb4_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

require $root . '/src/Documents/LetterheadSettings.php';
require $root . '/src/Kdv/KdvInstanceFieldGapService.php';
require $root . '/src/Kdv/KdvInstanceFieldGapsClient.php';

// ── Fixture: Steuernummer fehlt ─────────────────────────────────

$fixtureMissingTax = [
    'legal_name' => 'Muster GmbH',
    'company_type' => 'gmbh',
    'company_type_label' => 'GmbH',
    'seat' => 'Berlin',
    'register_court' => 'Amtsgericht Berlin',
    'register_number' => 'HRB 123',
    'managing_directors' => 'Erika Muster',
    'tax_number' => '',
    'vat_id' => '',
    'share_capital' => '',
    'outstanding_contributions' => '',
];

$gapsTax = KdvInstanceFieldGapService::gapsFromParty($fixtureMissingTax);
$messagesTax = array_column($gapsTax, 'message');
kb4_ok($gapsTax !== [], 'Fixture ohne Steuernummer liefert Lücken');
kb4_ok(in_array('Steuernummer fehlt', $messagesTax, true), 'Fixture enthält „Steuernummer fehlt“');

$fixtureComplete = $fixtureMissingTax;
$fixtureComplete['tax_number'] = '12/345/67890';
$gapsOk = KdvInstanceFieldGapService::gapsFromParty($fixtureComplete);
$messagesOk = array_column($gapsOk, 'message');
kb4_ok(!in_array('Steuernummer fehlt', $messagesOk, true), 'Mit Steuernummer keine Steuernummer-Lücke');

$fixtureEmptyName = [
    'legal_name' => '',
    'company_type' => '',
    'tax_number' => '12/345/67890',
];
$gapsName = KdvInstanceFieldGapService::gapsFromParty($fixtureEmptyName);
$messagesName = array_column($gapsName, 'message');
kb4_ok(
    in_array('Firma / rechtlicher Name fehlt', $messagesName, true)
    || in_array('Unternehmenstyp / Rechtsform fehlt', $messagesName, true),
    'Leerer Name/Rechtsform erzeugt lesbare Lückenzeile'
);

// ── Client Mock (kein Live-HTTP) ────────────────────────────────

KdvInstanceFieldGapsClient::useHttpForTests(static function (string $url, string $key): array {
    kb4_ok(str_contains($url, '/api/kdv/instance-field-gaps'), 'Client ruft instance-field-gaps');
    kb4_ok($key === 'GS-TEST-KEY', 'Client sendet Lizenzschlüssel');
    return [
        'ok' => true,
        'status' => 200,
        'raw' => json_encode([
            'ok' => true,
            'gaps' => [
                ['key' => 'tax_number', 'label' => 'Steuernummer', 'message' => 'Steuernummer fehlt'],
            ],
        ], JSON_UNESCAPED_UNICODE),
    ];
});

$fetched = KdvInstanceFieldGapsClient::fetchForCustomer([
    'domain' => 'kunde.example.test',
    'license_key' => 'GS-TEST-KEY',
]);
kb4_ok($fetched['ok'] === true, 'Client Mock ok');
kb4_ok(
    isset($fetched['gaps'][0]['message']) && $fetched['gaps'][0]['message'] === 'Steuernummer fehlt',
    'Client liefert Fixture-Zeile Steuernummer fehlt'
);

$noDomain = KdvInstanceFieldGapsClient::fetchForCustomer(['domain' => '', 'license_key' => 'X']);
kb4_ok($noDomain['ok'] === false && $noDomain['gaps'] === [], 'Ohne Domain: Fehler, keine Lücken');

KdvInstanceFieldGapsClient::useHttpForTests(null);

// ── Quelltext-Guards ────────────────────────────────────────────

$svcSrc = (string) file_get_contents($root . '/src/Kdv/KdvInstanceFieldGapService.php');
kb4_ok(!str_contains($svcSrc, 'SettingsStore::set'), 'Gap-Service ohne SettingsStore::set');
kb4_ok(!preg_match('/\b(INSERT|UPDATE|DELETE)\b/i', $svcSrc), 'Gap-Service ohne SQL-Write');

$apiSrc = (string) file_get_contents($root . '/src/Kdv/KdvInstanceFieldGapsApi.php');
kb4_ok(str_contains($apiSrc, 'REQUEST_METHOD') && str_contains($apiSrc, 'GET'), 'API nur GET');
kb4_ok(str_contains($apiSrc, 'hash_equals'), 'API prüft Lizenzschlüssel');
kb4_ok(!str_contains($apiSrc, 'SettingsStore::set'), 'API ohne SettingsStore::set');

$indexSrc = (string) file_get_contents($root . '/index.php');
kb4_ok(str_contains($indexSrc, "/api/kdv/instance-field-gaps"), 'index.php Route instance-field-gaps');
kb4_ok(str_contains($indexSrc, 'KdvInstanceFieldGapsClient::fetchForCustomer'), 'Akte lädt Lücken per Client');
kb4_ok(str_contains($indexSrc, "'kdvFieldGapsResult'"), 'kdvFieldGapsResult in compact');

$formSrc = (string) file_get_contents($root . '/views/modules/kdv-kunde-form.php');
kb4_ok(str_contains($formSrc, 'id="kdv-akte-pflichtluecken"'), 'Panel Pflichtlücken vorhanden');
kb4_ok(str_contains($formSrc, 'dg-list'), 'Panel nutzt dg-list');
kb4_ok(!preg_match('/id="kdv-akte-pflichtluecken"[\s\S]{0,400}>folgt</u', $formSrc), 'Pflichtlücken-Panel ohne „folgt“');
kb4_ok(!str_contains($formSrc, 'KB4'), 'View ohne Plan-Code KB4');
kb4_ok(!preg_match('/CRM-Version/u', $formSrc), 'Keine CRM-Versionszeile');

$autoSrc = (string) file_get_contents($root . '/src/autoload.php');
kb4_ok(str_contains($autoSrc, 'KdvInstanceFieldGapService'), 'Autoload GapService');
kb4_ok(str_contains($autoSrc, 'KdvInstanceFieldGapsApi'), 'Autoload GapsApi');
kb4_ok(str_contains($autoSrc, 'KdvInstanceFieldGapsClient'), 'Autoload GapsClient');

$clientSrc = (string) file_get_contents($root . '/src/Kdv/KdvInstanceFieldGapsClient.php');
kb4_ok(str_contains($clientSrc, 'http_get_last_response_headers'), 'Client nutzt PHP-8.4-Header-API');
kb4_ok(!str_contains($clientSrc, '$http_response_header'), 'Client ohne deprecated $http_response_header');
kb4_ok(!str_contains($clientSrc, 'Body vorhanden = 200'), 'Kein Status-Raten bei fehlenden Headern');

$httpGet = new ReflectionMethod(KdvInstanceFieldGapsClient::class, 'httpGet');
$httpGet->setAccessible(true);
/** @var array{ok: bool, status: int, raw: ?string, error?: string} $http404 */
$http404 = $httpGet->invoke(null, 'https://httpbin.org/status/404', 'dummy');
if (($http404['status'] ?? 0) === 0 && ($http404['raw'] ?? null) === null) {
    echo "SKIP Live-HTTP 404 (Netz nicht erreichbar)\n";
} else {
    kb4_ok(($http404['ok'] ?? true) === false, 'HTTP 404 gilt nicht als Erfolg');
    kb4_ok((int) ($http404['status'] ?? 0) === 404, 'HTTP 404-Status bleibt 404');
}

if ($fail > 0) {
    echo "KB4 Selftest FEHLER: {$fail}\n";
    exit(1);
}

echo "KB4 Pflichtlücken Selftest bestanden.\n";
exit(0);
