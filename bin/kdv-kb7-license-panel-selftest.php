<?php
declare(strict_types=1);

/**
 * KB7 — Lizenz-Panel: Status + Sperren/Entsperren/Prüfen-Reparieren (Mock).
 *
 *   php bin/kdv-kb7-license-panel-selftest.php
 *
 * Offline: kein Live-HTTP, keine Secrets.
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB7
 */

$root = dirname(__DIR__);
$fail = 0;

function kb7_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

// Minimal-Stubs für Client-Abhängigkeiten (ohne volles Bootstrap)
if (!class_exists('KdvConfig', false)) {
    final class KdvConfig
    {
        public static function licenseServerUrl(): string
        {
            return 'https://license-server.test';
        }

        public static function licenseAdminToken(): string
        {
            return '';
        }
    }
}

require $root . '/src/Kdv/KdvBlockReasons.php';
require $root . '/src/Kdv/KdvLicenseClient.php';
require $root . '/src/Kdv/KdvLicenseService.php';

// ── Quelltext-Guards ────────────────────────────────────────────

$formSrc = (string) file_get_contents($root . '/views/modules/kdv-kunde-form.php');
kb7_ok(str_contains($formSrc, 'id="kdv-akte-lizenz"'), 'Panel Lizenz vorhanden');
kb7_ok(str_contains($formSrc, 'Lizenzstatus:'), 'Lizenzstatus-Anzeige');
kb7_ok(str_contains($formSrc, 'dg-badge'), 'Badge für Lizenzstatus');
kb7_ok(str_contains($formSrc, 'Aktiv') && str_contains($formSrc, 'Gesperrt'), 'Labels Aktiv / Gesperrt');
kb7_ok(str_contains($formSrc, 'Sperrgrund:'), 'Sperrgrund-Anzeige');
kb7_ok(str_contains($formSrc, '>Sperren<'), 'Button Sperren');
kb7_ok(str_contains($formSrc, '>Entsperren<'), 'Button Entsperren');
kb7_ok(str_contains($formSrc, 'Lizenz prüfen/reparieren'), 'Button Lizenz prüfen/reparieren');
kb7_ok(str_contains($formSrc, 'value="check"'), 'Form-Action check');
kb7_ok(str_contains($formSrc, 'value="suspend"') && str_contains($formSrc, 'value="unsuspend"'), 'Form-Actions suspend/unsuspend');
kb7_ok(!str_contains($formSrc, 'KB7'), 'Formular ohne Plan-Code KB7');
kb7_ok(!preg_match('/license.?admin.?token\s*=\s*[\'"][^\'"]{8,}/i', $formSrc), 'Keine Secrets im Formular');

$svcSrc = (string) file_get_contents($root . '/src/Kdv/KdvLicenseService.php');
kb7_ok(str_contains($svcSrc, 'function checkOrRepair'), 'Service checkOrRepair vorhanden');
kb7_ok(!str_contains($svcSrc, 'unpaid_invoice') || !preg_match('/checkOrRepair[\s\S]{0,800}unpaid_invoice/', $svcSrc), 'checkOrRepair ohne Rechnungs-Auto-Sperre');

$indexSrc = (string) file_get_contents($root . '/index.php');
kb7_ok(str_contains($indexSrc, "licenseAction === 'check'"), 'index.php Action check');
kb7_ok(str_contains($indexSrc, 'KdvLicenseService::checkOrRepair'), 'index.php ruft checkOrRepair');

$clientSrc = (string) file_get_contents($root . '/src/Kdv/KdvLicenseClient.php');
kb7_ok(str_contains($clientSrc, 'function checkPublic'), 'Client checkPublic vorhanden');
kb7_ok(str_contains($clientSrc, 'useRequestForTests'), 'Client Test-Hook vorhanden');

// ── Mock: checkOrRepair repariert remote_id + Status ────────────

$store = [
    7 => [
        'id' => 7,
        'domain' => 'kunde.example.test',
        'license_key' => 'GS-AAAA-BBBB-CCCC-DDDD',
        'license_remote_id' => 0,
        'status' => 'gesperrt',
        'block_reason' => 'manual',
        'block_note' => '',
    ],
];
$patched = [];
$remoteStatus = 'active';

KdvLicenseClient::useRequestForTests(static function (string $method, string $path, array $body, bool $admin) use (&$remoteStatus): array {
    if ($method === 'GET' && $path === 'admin/licenses') {
        kb7_ok($admin === true, 'Admin-Lookup nutzt Admin-Auth');
        return [
            'ok' => true,
            'status' => 200,
            'data' => [
                'licenses' => [[
                    'id' => 42,
                    'license_key' => 'GS-AAAA-BBBB-CCCC-DDDD',
                    'domain' => 'kunde.example.test',
                    'status' => $remoteStatus,
                ]],
            ],
        ];
    }
    if ($method === 'PATCH' && ($path === 'admin/licenses/42' || $path === 'admin/licenses/by-key')) {
        $remoteStatus = (string) ($body['status'] ?? $remoteStatus);
        return ['ok' => true, 'status' => 200, 'data' => ['updated' => true, 'status' => $remoteStatus]];
    }
    if ($method === 'POST' && $path === 'check') {
        kb7_ok($admin === false, 'Öffentlicher Check ohne Admin-Token');
        $valid = $remoteStatus === 'active';
        return [
            'ok' => true,
            'status' => 200,
            'data' => ['valid' => $valid, 'plan' => 'starter', 'domain' => $body['domain'] ?? ''],
        ];
    }
    return ['ok' => false, 'status' => 404, 'data' => [], 'error' => 'Unexpected ' . $method . ' ' . $path];
});

KdvLicenseService::useCustomerHooksForTests(
    static function (int $id) use (&$store): ?array {
        return $store[$id] ?? null;
    },
    static function (int $id, string $key, ?int $remoteId) use (&$store, &$patched): void {
        $store[$id]['license_key'] = $key;
        $store[$id]['license_remote_id'] = $remoteId;
        $patched[] = ['id' => $id, 'key' => $key, 'remote_id' => $remoteId];
    }
);

$res = KdvLicenseService::checkOrRepair(7);
kb7_ok($res['ok'] === true, 'checkOrRepair ok (gesperrt/active → suspended)');
kb7_ok(in_array('remote_id', $res['repaired'] ?? [], true), 'repariert remote_id');
kb7_ok(in_array('status', $res['repaired'] ?? [], true), 'repariert Server-Status auf suspended');
kb7_ok(($res['remote_status'] ?? '') === 'suspended', 'remote_status nach Repair = suspended');
kb7_ok(($store[7]['license_remote_id'] ?? 0) === 42, 'Akte hat remote_id 42');
kb7_ok(($res['local_blocked'] ?? false) === true, 'local_blocked erkannt');
kb7_ok(($res['block_reason'] ?? '') === 'manual', 'Sperrgrund in Ergebnis');

// Zweiter Lauf: bereits synchron → keine weitere Status-Reparatur nötig
$patched = [];
$res2 = KdvLicenseService::checkOrRepair(7);
kb7_ok($res2['ok'] === true, 'Zweiter checkOrRepair ok');
kb7_ok(($res2['repaired'] ?? []) === [], 'Keine weitere Reparatur nötig');
kb7_ok(($res2['check_valid'] ?? null) === false, 'Check ungültig solange suspended');

// Ohne Key
KdvLicenseService::useCustomerHooksForTests(static fn (int $id): array => [
    'id' => $id,
    'domain' => 'x.test',
    'license_key' => '',
    'status' => 'aktiv',
]);
$noKey = KdvLicenseService::checkOrRepair(1);
kb7_ok($noKey['ok'] === false && str_contains((string) ($noKey['error'] ?? ''), 'Lizenzschlüssel'), 'Ohne Key: Fehler');

KdvLicenseClient::useRequestForTests(null);
KdvLicenseService::useCustomerHooksForTests(null, null);

kb7_ok($fail === 0, 'KB7 Selftest insgesamt grün');

echo $fail === 0 ? "\nKB7 SELFTEST OK\n" : "\nKB7 SELFTEST FAIL ({$fail})\n";
exit($fail === 0 ? 0 : 1);
