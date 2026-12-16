<?php
declare(strict_types=1);

/**
 * KB11 — Login-Schutz: IP-Fehlversuche anzeigen + löschen/entsperren (Mock).
 *
 *   php bin/kdv-kb11-login-attempts-selftest.php
 *
 * Offline: kein Live-HTTP, keine Secrets.
 *
 * @see docs/KDV-BETREIBER-REST-PLAN.md KB11
 */

$root = dirname(__DIR__);
$fail = 0;

function kb11_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

require $root . '/src/Security/LoginThrottle.php';
require $root . '/src/Kdv/KdvInstanceLoginAttemptsClient.php';

// ── LoginThrottle: Aggregation + Clear (Memory) ─────────────────

$now = time();
LoginThrottle::useAttemptsForTests([
    ['ip' => '203.0.113.10', 'success' => 0, 'created_at' => date('Y-m-d H:i:s', $now - 60)],
    ['ip' => '203.0.113.10', 'success' => 0, 'created_at' => date('Y-m-d H:i:s', $now - 120)],
    ['ip' => '203.0.113.10', 'success' => 0, 'created_at' => date('Y-m-d H:i:s', $now - 180)],
    ['ip' => '203.0.113.10', 'success' => 0, 'created_at' => date('Y-m-d H:i:s', $now - 200)],
    ['ip' => '203.0.113.10', 'success' => 0, 'created_at' => date('Y-m-d H:i:s', $now - 220)],
    ['ip' => '198.51.100.7', 'success' => 0, 'created_at' => date('Y-m-d H:i:s', $now - 3600)],
    ['ip' => '198.51.100.7', 'success' => 1, 'created_at' => date('Y-m-d H:i:s', $now - 30)],
]);

$sum = LoginThrottle::listIpSummaries(10);
kb11_ok(count($sum) === 2, 'Zwei IPs mit Fehlversuchen');
kb11_ok($sum[0]['ip'] === '203.0.113.10' && $sum[0]['failures_15m'] === 5, 'IP mit 5 Fehlversuchen in 15 Min');
kb11_ok(!empty($sum[0]['blocked']) && $sum[0]['status_label'] === 'Gesperrt (15 Minuten)', '15-Minuten-Sperre erkannt');
kb11_ok($sum[1]['ip'] === '198.51.100.7' && empty($sum[1]['blocked']), 'Andere IP nicht gesperrt');

$msg = LoginThrottle::check('203.0.113.10');
kb11_ok(is_string($msg) && $msg !== '', 'check() meldet Sperre für gesperrte IP');

$deleted = LoginThrottle::clearFailures(null);
kb11_ok($deleted >= 5, 'clearFailures löscht Fehlversuche');
$sumAfter = LoginThrottle::listIpSummaries(10);
kb11_ok($sumAfter === [], 'Nach Clear keine Fehlversuche mehr');
kb11_ok(LoginThrottle::check('203.0.113.10') === null, 'Nach Clear ist IP wieder frei');

LoginThrottle::useAttemptsForTests(null);

// ── Client Mock ─────────────────────────────────────────────────

KdvInstanceLoginAttemptsClient::useHttpForTests(static function (string $method, string $url, string $key, ?string $body): array {
    kb11_ok($key === 'GS-TEST-KEY', 'Client sendet Lizenzschlüssel');
    if ($method === 'GET') {
        kb11_ok(str_contains($url, '/api/kdv/instance-login-attempts'), 'Client GET login-attempts');
        kb11_ok(!str_contains($url, '/clear'), 'GET nicht auf /clear');

        return [
            'ok' => true,
            'status' => 200,
            'raw' => json_encode([
                'ok' => true,
                'attempts' => [
                    [
                        'ip' => '203.0.113.10',
                        'failures_15m' => 5,
                        'failures_24h' => 5,
                        'blocked' => true,
                        'status_label' => 'Gesperrt (15 Minuten)',
                        'block_message' => 'Zu viele Versuche. Bitte warten Sie 15 Minuten.',
                        'last_at' => '2026-12-16 10:00:00',
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ];
    }

    kb11_ok($method === 'POST', 'Clear nutzt POST');
    kb11_ok(str_contains($url, '/api/kdv/instance-login-attempts/clear'), 'Client POST clear');

    return [
        'ok' => true,
        'status' => 200,
        'raw' => json_encode(['ok' => true, 'deleted' => 5, 'attempts' => []], JSON_UNESCAPED_UNICODE),
    ];
});

$fetched = KdvInstanceLoginAttemptsClient::fetchForCustomer([
    'domain' => 'kunde.example.test',
    'license_key' => 'GS-TEST-KEY',
]);
kb11_ok($fetched['ok'] === true, 'Client fetch Mock ok');
kb11_ok(
    count($fetched['attempts']) === 1 && $fetched['attempts'][0]['ip'] === '203.0.113.10',
    'Client liefert IP-Zeile'
);

$cleared = KdvInstanceLoginAttemptsClient::clearForCustomer([
    'domain' => 'kunde.example.test',
    'license_key' => 'GS-TEST-KEY',
]);
kb11_ok($cleared['ok'] === true && (int) $cleared['deleted'] === 5, 'Client clear Mock ok');

$noKey = KdvInstanceLoginAttemptsClient::fetchForCustomer(['domain' => 'x.test', 'license_key' => '']);
kb11_ok($noKey['ok'] === false && $noKey['attempts'] === [], 'Ohne Lizenzschlüssel: Fehler, keine Liste');

KdvInstanceLoginAttemptsClient::useHttpForTests(null);

// ── Quelltext-Guards ────────────────────────────────────────────

$formSrc = (string) file_get_contents($root . '/views/modules/kdv-kunde-form.php');
kb11_ok(str_contains($formSrc, 'id="kdv-akte-instanz"'), 'Panel Instanz vorhanden');
kb11_ok(str_contains($formSrc, 'Login-Schutz'), 'Unterabschnitt Login-Schutz');
kb11_ok(str_contains($formSrc, 'Fehlversuche löschen / IP entsperren'), 'Button Fehlversuche löschen / IP entsperren');
kb11_ok(str_contains($formSrc, 'confirm('), 'Bestätigung vor Reset');
kb11_ok(str_contains($formSrc, 'kdv_login_attempts_action'), 'Form-Action login_attempts');
kb11_ok(str_contains($formSrc, 'kdvLoginAttemptsResult'), 'View nutzt kdvLoginAttemptsResult');
kb11_ok(str_contains($formSrc, 'dg-table') && str_contains($formSrc, 'dg-button'), 'Katalog-Tabelle und Button');
kb11_ok(!str_contains($formSrc, 'KB11'), 'View ohne Plan-Code KB11');
kb11_ok(!preg_match('/User.?Konto.?Sperre|account.?lockout/i', $formSrc), 'Keine User-Konto-Sperre in der View');

$throttleSrc = (string) file_get_contents($root . '/src/Security/LoginThrottle.php');
kb11_ok(str_contains($throttleSrc, 'function listIpSummaries'), 'LoginThrottle listIpSummaries');
kb11_ok(str_contains($throttleSrc, 'function clearFailures'), 'LoginThrottle clearFailures');
kb11_ok(!preg_match('/UPDATE\s+dg_users|locked_until|user_lock/i', $throttleSrc), 'Kein User-Konto-Lockout in LoginThrottle');

$apiSrc = (string) file_get_contents($root . '/src/Kdv/KdvInstanceLoginAttemptsApi.php');
kb11_ok(str_contains($apiSrc, 'hash_equals'), 'API prüft Lizenzschlüssel');
kb11_ok(str_contains($apiSrc, 'POST') && str_contains($apiSrc, 'GET'), 'API GET + POST clear');

$indexSrc = (string) file_get_contents($root . '/index.php');
kb11_ok(str_contains($indexSrc, "/api/kdv/instance-login-attempts"), 'index.php Route login-attempts');
kb11_ok(str_contains($indexSrc, 'KdvInstanceLoginAttemptsClient::fetchForCustomer'), 'Akte lädt Login-Fehlversuche');
kb11_ok(str_contains($indexSrc, 'KdvInstanceLoginAttemptsClient::clearForCustomer'), 'Akte kann Fehlversuche löschen');
kb11_ok(str_contains($indexSrc, "'kdvLoginAttemptsResult'"), 'kdvLoginAttemptsResult in compact');
kb11_ok(str_contains($indexSrc, "loginAttemptsAction === 'clear'"), 'POST-Action clear verdrahtet');

$autoSrc = (string) file_get_contents($root . '/src/autoload.php');
kb11_ok(str_contains($autoSrc, 'KdvInstanceLoginAttemptsApi'), 'Autoload LoginAttemptsApi');
kb11_ok(str_contains($autoSrc, 'KdvInstanceLoginAttemptsClient'), 'Autoload LoginAttemptsClient');

if ($fail > 0) {
    fwrite(STDERR, "KB11 Selftest: {$fail} Fehler\n");
    exit(1);
}

echo "KB11 Selftest: OK\n";
exit(0);
