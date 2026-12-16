<?php
declare(strict_types=1);

/**
 * KB9 — Auto-Sperre bei ≥3 unbezahlten Hosting-/Lizenz-Rechnungen.
 *
 *   php bin/kdv-kb9-unpaid-invoice-block-selftest.php
 *
 * Offline: Mock-Hooks, kein Live-HTTP, keine DB.
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB9
 */

$root = dirname(__DIR__);
$fail = 0;

function kb9_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

if (!class_exists('VoucherPaymentStatus', false)) {
    require $root . '/src/Accounting/VoucherPaymentStatus.php';
}
require $root . '/src/Kdv/KdvBlockReasons.php';
require $root . '/src/Kdv/KdvHostingInvoiceService.php';
require $root . '/src/Kdv/KdvUnpaidInvoiceBlockService.php';

// ── Quelltext-Guards ────────────────────────────────────────────

$svcSrc = (string) file_get_contents($root . '/src/Kdv/KdvUnpaidInvoiceBlockService.php');
kb9_ok(str_contains($svcSrc, 'THRESHOLD = 3'), 'Schwelle = 3');
kb9_ok(str_contains($svcSrc, "BLOCK_REASON = 'unpaid_invoice'"), 'block_reason unpaid_invoice');
kb9_ok(str_contains($svcSrc, 'function evaluateCustomer'), 'evaluateCustomer vorhanden');
kb9_ok(str_contains($svcSrc, 'function runAutomatic'), 'runAutomatic vorhanden');
kb9_ok(str_contains($svcSrc, 'kdv_auto_block_unpaid_invoice'), 'Audit Auto-Sperre');
kb9_ok(str_contains($svcSrc, 'kdv_auto_unblock_unpaid_invoice'), 'Audit Auto-Entsperre');
kb9_ok(!str_contains($svcSrc, 'LoginThrottle') && !str_contains($svcSrc, 'dg_login_attempts'), 'Kein User-Login-Lockout');

$hostSrc = (string) file_get_contents($root . '/src/Kdv/KdvHostingInvoiceService.php');
kb9_ok(str_contains($hostSrc, 'function countUnpaidForContact'), 'countUnpaidForContact vorhanden');
kb9_ok(str_contains($hostSrc, 'function countUnpaidForCustomer'), 'countUnpaidForCustomer vorhanden');

$cronSrc = (string) file_get_contents($root . '/cron.php');
kb9_ok(str_contains($cronSrc, "job'] ?? '') === 'kdv-unpaid-invoice-block'"), 'Cron-Job kdv-unpaid-invoice-block');
kb9_ok(str_contains($cronSrc, 'KdvUnpaidInvoiceBlockService::runAutomatic'), 'Cron ruft Service');

$autoSrc = (string) file_get_contents($root . '/src/autoload.php');
kb9_ok(str_contains($autoSrc, 'KdvUnpaidInvoiceBlockService'), 'Autoload-Eintrag');

$formSrc = (string) file_get_contents($root . '/views/modules/kdv-kunde-form.php');
kb9_ok(str_contains($formSrc, '>Sperren<') && str_contains($formSrc, '>Entsperren<'), 'KB7-Buttons bleiben');

$licSrc = (string) file_get_contents($root . '/src/Kdv/KdvLicenseService.php');
kb9_ok(str_contains($licSrc, 'function suspend') && str_contains($licSrc, 'function unsuspend'), 'Manuelle Sperre/Entsperre weiter im LicenseService');

kb9_ok(KdvBlockReasons::isValid('unpaid_invoice'), 'Sperrgrund unpaid_invoice gültig');
kb9_ok(KdvUnpaidInvoiceBlockService::THRESHOLD === 3, 'Konstante THRESHOLD === 3');

// ── Zähler ──────────────────────────────────────────────────────

$rows2 = [
    ['payment_bucket' => 'open'],
    ['payment_bucket' => 'partial'],
    ['payment_bucket' => 'paid'],
];
kb9_ok(KdvHostingInvoiceService::countUnpaidForContact(1, $rows2) === 2, 'Zähler: 2 unpaid von 3 Zeilen');

$rows3 = [
    ['payment_status' => 'open'],
    ['payment_status' => 'partial'],
    ['payment_status' => 'open'],
];
kb9_ok(
    KdvHostingInvoiceService::countUnpaidForContact(1, array_map(
        static fn (array $r): array => $r + ['payment_bucket' => KdvHostingInvoiceService::paymentBucket($r['payment_status'])],
        $rows3
    )) === 3,
    'Zähler: 3 unpaid'
);

// ── evaluateCustomer: 2 offen = keine Auto-Sperre ───────────────

$store = [
    10 => [
        'id' => 10,
        'contact_id' => 100,
        'domain' => 'kunde-a.example.test',
        'status' => 'aktiv',
        'block_reason' => '',
    ],
    11 => [
        'id' => 11,
        'contact_id' => 101,
        'domain' => 'kunde-b.example.test',
        'status' => 'aktiv',
        'block_reason' => '',
    ],
    12 => [
        'id' => 12,
        'contact_id' => 102,
        'domain' => 'kunde-c.example.test',
        'status' => 'gesperrt',
        'block_reason' => 'unpaid_invoice',
    ],
    13 => [
        'id' => 13,
        'contact_id' => 103,
        'domain' => 'kunde-d.example.test',
        'status' => 'gesperrt',
        'block_reason' => 'manual',
    ],
];
$unpaidById = [
    10 => 2,
    11 => 3,
    12 => 1,
    13 => 5,
];
$actions = [];
$audits = [];

KdvUnpaidInvoiceBlockService::useHooksForTests(
    static function () use (&$store): array {
        return array_values($store);
    },
    static function (array $customer) use (&$unpaidById): int {
        return (int) ($unpaidById[(int) ($customer['id'] ?? 0)] ?? 0);
    },
    static function (int $id, string $reason, ?string $note, bool $suspendLicense) use (&$store, &$actions): array {
        $actions[] = ['op' => 'suspend', 'id' => $id, 'reason' => $reason, 'note' => $note, 'lic' => $suspendLicense];
        $store[$id]['status'] = 'gesperrt';
        $store[$id]['block_reason'] = $reason;
        $store[$id]['block_note'] = $note;

        return ['ok' => true];
    },
    static function (int $id, bool $activateLicense) use (&$store, &$actions): array {
        $actions[] = ['op' => 'unsuspend', 'id' => $id, 'lic' => $activateLicense];
        $store[$id]['status'] = 'aktiv';
        $store[$id]['block_reason'] = '';
        $store[$id]['block_note'] = null;

        return ['ok' => true];
    },
    static function (string $action, ?int $userId, ?string $details) use (&$audits): void {
        $audits[] = ['action' => $action, 'user_id' => $userId, 'details' => $details];
    }
);

$r2 = KdvUnpaidInvoiceBlockService::evaluateCustomer($store[10]);
kb9_ok(($r2['action'] ?? '') === 'skipped', '2 offen: keine Auto-Sperre (skipped)');
kb9_ok(($r2['unpaid'] ?? 0) === 2, '2 offen: unpaid=2');
kb9_ok(($r2['reason'] ?? '') === 'below_threshold', '2 offen: reason below_threshold');
kb9_ok($actions === [], '2 offen: keine suspend/unsuspend-Aktion');

$r3 = KdvUnpaidInvoiceBlockService::evaluateCustomer($store[11]);
kb9_ok(($r3['action'] ?? '') === 'blocked', '3 offen: Auto-Sperre');
kb9_ok(($r3['unpaid'] ?? 0) === 3, '3 offen: unpaid=3');
kb9_ok(($store[11]['status'] ?? '') === 'gesperrt', '3 offen: Status gesperrt');
kb9_ok(($store[11]['block_reason'] ?? '') === 'unpaid_invoice', '3 offen: block_reason unpaid_invoice');
kb9_ok(count(array_filter($actions, static fn ($a) => ($a['op'] ?? '') === 'suspend')) === 1, '3 offen: eine suspend-Aktion');
kb9_ok(
    count(array_filter($audits, static fn ($a) => ($a['action'] ?? '') === 'kdv_auto_block_unpaid_invoice')) === 1,
    '3 offen: Audit Auto-Sperre geschrieben'
);

// Bereits unpaid_invoice + unter Schwelle → Auto-Entsperre
$actions = [];
$audits = [];
$rUn = KdvUnpaidInvoiceBlockService::evaluateCustomer($store[12]);
kb9_ok(($rUn['action'] ?? '') === 'unblocked', '1 offen + unpaid_invoice: Auto-Entsperre');
kb9_ok(($store[12]['status'] ?? '') === 'aktiv', 'nach Auto-Entsperre: aktiv');
kb9_ok(
    count(array_filter($audits, static fn ($a) => ($a['action'] ?? '') === 'kdv_auto_unblock_unpaid_invoice')) === 1,
    'Auto-Entsperre auditiert'
);

// Andere Sperre trotz ≥3 → nicht überschreiben
$actions = [];
$audits = [];
$rOther = KdvUnpaidInvoiceBlockService::evaluateCustomer($store[13]);
kb9_ok(($rOther['action'] ?? '') === 'skipped', 'manual-Sperre trotz 5 unpaid: skipped');
kb9_ok(($rOther['reason'] ?? '') === 'other_block', 'manual-Sperre: reason other_block');
kb9_ok($actions === [], 'manual-Sperre: keine Auto-Aktion');
kb9_ok(($store[13]['block_reason'] ?? '') === 'manual', 'manual-Sperre bleibt');

// runAutomatic Aggregat
$unpaidById = [10 => 2, 11 => 3, 12 => 0, 13 => 0];
$store[10]['status'] = 'aktiv';
$store[10]['block_reason'] = '';
$store[11]['status'] = 'aktiv';
$store[11]['block_reason'] = '';
$store[12]['status'] = 'gesperrt';
$store[12]['block_reason'] = 'unpaid_invoice';
$store[13]['status'] = 'gesperrt';
$store[13]['block_reason'] = 'manual';
$actions = [];
$audits = [];
$batch = KdvUnpaidInvoiceBlockService::runAutomatic();
kb9_ok(($batch['blocked'] ?? 0) === 1, 'runAutomatic: 1 blocked (Kunde 11)');
kb9_ok(($batch['unblocked'] ?? 0) === 1, 'runAutomatic: 1 unblocked (Kunde 12)');
kb9_ok(($batch['skipped'] ?? 0) === 2, 'runAutomatic: 2 skipped (10 + 13)');
kb9_ok(($batch['errors'] ?? []) === [], 'runAutomatic: keine Fehler');

KdvUnpaidInvoiceBlockService::useHooksForTests(null);

kb9_ok($fail === 0, 'KB9 Selftest insgesamt grün');

echo $fail === 0 ? "\nKB9 SELFTEST OK\n" : "\nKB9 SELFTEST FAIL ({$fail})\n";
exit($fail === 0 ? 0 : 1);
