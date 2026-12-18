<?php
declare(strict_types=1);

/**
 * SP5 — Offline-Selftest Shop Provision-Fail (Queue / Alert / Retry / Idempotenz).
 *
 *   php bin/shop-sp5-provision-fail-selftest.php
 *
 * Kein Stripe-Live, kein KDV-HTTP, kein echtes mail(). Temp-Dateien + Hooks.
 *
 * Abnahme A1, A3–A7 (A2 = Quellpfad Webhook/Success, hier indirekt via provisionFromSession).
 *
 * @see docs/SHOP-PROVISION-FAIL-REST-PLAN.md SP5
 */

$root = dirname(__DIR__);
$fail = 0;

function sp5_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

function sp5_session(string $suffix): array
{
    return [
        'id' => 'cs_test_sp5_' . $suffix,
        'payment_intent' => 'pi_test_sp5_' . $suffix,
        'subscription' => 'sub_test_sp5_' . $suffix,
        'customer' => 'cus_test_sp5_' . $suffix,
        'metadata' => [
            'company_name' => 'Selftest Firma',
            'contact_email' => 'selftest@example.com',
            'contact_name' => 'Selftest',
            'domain' => '',
            'tariff' => 'basic',
            'billing_cycle' => 'monatlich',
            'monthly_price' => '29.9',
        ],
    ];
}

if (!defined('SHOP_ROOT')) {
    define('SHOP_ROOT', $root . '/shop');
}
require_once SHOP_ROOT . '/src/ShopApp.php';
require_once SHOP_ROOT . '/src/ShopStripe.php';

ShopApp::boot();

$tmpDir = sys_get_temp_dir() . '/dg-sp5-' . bin2hex(random_bytes(4));
@mkdir($tmpDir, 0750, true);
$logPath = $tmpDir . '/stripe-provisions.json';
$queuePath = $tmpDir . '/stripe-provision-fail-queue.json';

ShopStripe::useProvisionLogPathForTests($logPath);
ShopStripe::useFailQueuePathForTests($queuePath);

/** @var list<array{to: string, subject: string, body: string}> $mails */
$mails = [];
ShopStripe::useMailSenderForTests(
    static function (string $to, string $subject, string $body, string $headers) use (&$mails): bool {
        $mails[] = ['to' => $to, 'subject' => $subject, 'body' => $body];

        return true;
    }
);

$kdvCalls = 0;
/** @var callable(array<string, mixed>): array{ok: bool, error?: string, response?: array<string, mixed>} $kdvFail */
$kdvFail = static function (array $body) use (&$kdvCalls): array {
    $kdvCalls++;

    return [
        'ok' => false,
        'error' => 'KDV-API HTTP 503: Bearer sk_live_fake_secret_xyz unreachable',
    ];
};
/** @var callable(array<string, mixed>): array{ok: bool, error?: string, response?: array<string, mixed>} $kdvOk */
$kdvOk = static function (array $body) use (&$kdvCalls): array {
    $kdvCalls++;

    return [
        'ok' => true,
        'response' => [
            'success' => true,
            'customer_id' => 99001,
            'domain' => '99001.example.test',
            'login_url' => 'https://99001.example.test/login',
            'install_url' => 'https://99001.example.test/install.php',
        ],
    ];
};

ShopStripe::useKdvProvisionCallerForTests($kdvFail);

// --- A1 + A3 + A4: Fake-Fail → Queue + einmal Alert ohne Secrets ---
$sessionA = sp5_session('a1');
$provA = ShopStripe::provisionFromSession($sessionA);
sp5_ok(empty($provA['ok']), 'A1: provisionFromSession liefert Fail');

$keysA = ShopStripe::idempotencyKeysFromSession($sessionA);
$recA = ShopStripe::findFailQueueRecord($keysA);
sp5_ok(is_array($recA), 'A1: Queue-Eintrag existiert');
sp5_ok(($recA['status'] ?? '') === 'pending', 'A1: Status pending');
sp5_ok((int) ($recA['attempts'] ?? -1) === 0, 'A1: attempts=0');
sp5_ok(!empty($recA['alerted']), 'A3: alerted nach erstem Fail');
sp5_ok(count($mails) === 1, 'A3: genau eine Alert-Mail');
sp5_ok(
    str_contains($mails[0]['body'] ?? '', 'cs_test_sp5_a1'),
    'A4: Alert enthält Session-ID'
);
sp5_ok(
    str_contains((string) ($recA['error'] ?? ''), 'Bearer [redacted]')
        || !str_contains((string) ($recA['error'] ?? ''), 'sk_live_fake'),
    'A4: Queue-Fehler ohne Roh-Secret'
);
sp5_ok(
    !str_contains($mails[0]['body'] ?? '', 'sk_live_fake')
        && !str_contains($mails[0]['body'] ?? '', 'Bearer sk_'),
    'A4: Alert-Mail ohne Secrets'
);
$queueRaw = (string) file_get_contents($queuePath);
sp5_ok(
    !str_contains($queueRaw, 'sk_live_fake_secret')
        && !str_contains($queueRaw, 'Bearer sk_'),
    'A4: Queue-Datei ohne Secrets'
);

// Stripe-/Success-Retry derselben Keys → kein zweiter Alert
$mailCountAfterFirst = count($mails);
$enq2 = ShopStripe::enqueueProvisionFail($sessionA, 'KDV-API HTTP 503: erneut Bearer tokensecret');
sp5_ok(!empty($enq2['queued']), 'A3: erneuter Fail upserted');
sp5_ok(count($mails) === $mailCountAfterFirst, 'A3: kein zweiter Alert bei Retry derselben Keys');

// --- A7: schon provisioniert → kein Queue, kein Alert ---
$sessionProv = sp5_session('already');
$keysProv = ShopStripe::idempotencyKeysFromSession($sessionProv);
$fakeOk = [
    'success' => true,
    'customer_id' => 99002,
    'domain' => '99002.example.test',
    'install_url' => 'https://99002.example.test/install.php',
];
// Direktes Provision-Log schreiben (wie NP6)
$log = is_readable($logPath)
    ? (json_decode((string) file_get_contents($logPath), true) ?: [])
    : [];
if (!is_array($log)) {
    $log = [];
}
$recordProv = [
    'at' => date('c'),
    'keys' => $keysProv,
    'customer_id' => 99002,
    'install_url' => $fakeOk['install_url'],
    'domain' => $fakeOk['domain'],
    'response' => $fakeOk,
];
foreach ($keysProv as $k) {
    $log[$k] = $recordProv;
}
file_put_contents($logPath, json_encode($log, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

$mailsBeforeA7 = count($mails);
$skip = ShopStripe::enqueueProvisionFail($sessionProv, 'sollte nicht queued werden');
sp5_ok(($skip['skipped'] ?? '') === 'already_provisioned', 'A7: already_provisioned übersprungen');
sp5_ok(empty($skip['queued']), 'A7: nicht erneut gequeued');
sp5_ok(count($mails) === $mailsBeforeA7, 'A7: kein Alert bei schon provisioniert');

$idem = ShopStripe::provisionFromSession($sessionProv);
sp5_ok(!empty($idem['ok']) && !empty($idem['response']['idempotent']), 'A7: provisionFromSession idempotent ok');

// --- A5: Retry → Erfolg + Idempotenz (kein zweiter KDV-Kunde) ---
$sessionB = sp5_session('retry_ok');
ShopStripe::useKdvProvisionCallerForTests($kdvFail);
$provB = ShopStripe::provisionFromSession($sessionB);
sp5_ok(empty($provB['ok']), 'A5: Ausgangs-Fail');
$keysB = ShopStripe::idempotencyKeysFromSession($sessionB);
$recB = ShopStripe::findFailQueueRecord($keysB);
sp5_ok(is_array($recB) && ($recB['status'] ?? '') === 'pending', 'A5: pending vor Retry');

ShopStripe::useKdvProvisionCallerForTests($kdvOk);
$callsBeforeSuccess = $kdvCalls;
$outcomeOk = ShopStripe::retryOneFailQueueRecord($recB);
sp5_ok(($outcomeOk['action'] ?? '') === 'done', 'A5: Retry action=done');
sp5_ok($kdvCalls === $callsBeforeSuccess + 1, 'A5: genau ein KDV-Call beim Erfolg');

$recBDone = ShopStripe::findFailQueueRecord($keysB);
sp5_ok(($recBDone['status'] ?? '') === 'done', 'A5: Queue status done');

$provHit = ShopStripe::provisionFromSession($sessionB);
sp5_ok(
    !empty($provHit['ok']) && !empty($provHit['response']['idempotent']),
    'A5: zweiter Lauf idempotent (kein neuer KDV-Kunde)'
);
$callsAfterIdem = $kdvCalls;
$again = ShopStripe::retryOneFailQueueRecord($recBDone ?? $recB);
sp5_ok(($again['action'] ?? '') === 'already_provisioned', 'A5: Retry erneut → already_provisioned');
sp5_ok($kdvCalls === $callsAfterIdem, 'A5: kein weiterer KDV-Call nach Idempotenz');

// Worker-Pfad: fälliger pending → done
$sessionW = sp5_session('worker');
ShopStripe::useKdvProvisionCallerForTests($kdvFail);
ShopStripe::provisionFromSession($sessionW);
$keysW = ShopStripe::idempotencyKeysFromSession($sessionW);
$recW = ShopStripe::findFailQueueRecord($keysW);
sp5_ok(is_array($recW), 'A5: Worker-Fall queued');
// next_attempt in die Vergangenheit (Backoff umgehen)
$recW['next_attempt'] = date('c', time() - 60);
$queueData = json_decode((string) file_get_contents($queuePath), true);
if (!is_array($queueData)) {
    $queueData = [];
}
foreach ($keysW as $k) {
    $queueData[$k] = $recW;
}
file_put_contents($queuePath, json_encode($queueData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

ShopStripe::useKdvProvisionCallerForTests($kdvOk);
$summary = ShopStripe::retryPendingProvisionFails(10, false);
sp5_ok((int) ($summary['done'] ?? 0) >= 1, 'A5: retryPendingProvisionFails done>=1');
$recWDone = ShopStripe::findFailQueueRecord($keysW);
sp5_ok(($recWDone['status'] ?? '') === 'done', 'A5: Worker setzt done');

// --- A6: Max-Versuche → failed, Eintrag bleibt ---
$sessionF = sp5_session('exhaust');
ShopStripe::useKdvProvisionCallerForTests($kdvFail);
ShopStripe::provisionFromSession($sessionF);
$keysF = ShopStripe::idempotencyKeysFromSession($sessionF);
$recF = ShopStripe::findFailQueueRecord($keysF);
sp5_ok(is_array($recF), 'A6: Exhaust-Fall queued');

$max = ShopStripe::provisionFailMaxAttempts();
sp5_ok($max >= 1, 'A6: Max-Versuche konfiguriert (' . $max . ')');

$lastAction = '';
$working = $recF;
for ($i = 0; $i < $max; $i++) {
    $out = ShopStripe::retryOneFailQueueRecord($working);
    $lastAction = (string) ($out['action'] ?? '');
    $working = is_array($out['record'] ?? null)
        ? $out['record']
        : (ShopStripe::findFailQueueRecord($keysF) ?? $working);
}
sp5_ok($lastAction === 'failed', 'A6: nach Max-Versuchen action=failed');
$recFailed = ShopStripe::findFailQueueRecord($keysF);
sp5_ok(is_array($recFailed), 'A6: Eintrag bleibt nachvollziehbar');
sp5_ok(($recFailed['status'] ?? '') === 'failed', 'A6: Status failed');
sp5_ok((int) ($recFailed['attempts'] ?? 0) >= $max, 'A6: attempts >= max');
sp5_ok(!empty($recFailed['exhausted_alerted']), 'A6: Exhaust-Alert einmal gesetzt');

$mailsBeforeExhaustDup = count($mails);
ShopStripe::alertProvisionFailExhaustedOnce($recFailed);
sp5_ok(count($mails) === $mailsBeforeExhaustDup, 'A6: kein zweiter Exhaust-Alert');

// CLI existiert
$cli = $root . '/bin/shop-provision-fail-retry.php';
sp5_ok(is_readable($cli), 'CLI Retry-Worker vorhanden');

// Cleanup Hooks + Temp
ShopStripe::useKdvProvisionCallerForTests(null);
ShopStripe::useMailSenderForTests(null);
ShopStripe::useProvisionLogPathForTests(null);
ShopStripe::useFailQueuePathForTests(null);
@unlink($logPath);
@unlink($queuePath);
@rmdir($tmpDir);

if ($fail > 0) {
    echo "\nSP5 Selftest: {$fail} Fehler\n";
    exit(1);
}
echo "\nSP5 Selftest: OK\n";
exit(0);
