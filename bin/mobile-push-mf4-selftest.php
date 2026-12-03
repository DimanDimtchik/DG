<?php
declare(strict_types=1);

/**
 * MF4d — Selftest Staff-Push (MF4a API · MF4b App · MF4c Notifier).
 * Ohne Live-FCM, ohne Pflicht-DB.
 *
 * Usage: php bin/mobile-push-mf4-selftest.php
 */

if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}

require_once DG_ROOT . '/src/autoload.php';

$fail = 0;
$ok = static function (bool $cond, string $msg) use (&$fail): void {
    if ($cond) {
        echo "OK: {$msg}\n";
        return;
    }
    echo "FAIL: {$msg}\n";
    $fail++;
};

echo "== MF4a Staff-API register/unregister ==\n";
$staffApiPath = DG_ROOT . '/src/Mobile/MobileStaffApi.php';
$ok(is_file($staffApiPath), 'MobileStaffApi.php');
$staffApi = (string) file_get_contents($staffApiPath);
$ok(str_contains($staffApi, "\$head === 'push'"), 'Staff Push-Zweig');
$ok(str_contains($staffApi, "'register'"), 'Staff register');
$ok(str_contains($staffApi, "'unregister'"), 'Staff unregister');
$ok(str_contains($staffApi, 'MobilePushDeviceRepository::upsert'), 'Staff upsert');
$ok(str_contains($staffApi, 'MobilePushDeviceRepository::disableToken'), 'Staff disableToken');
$ok(str_contains($staffApi, "'staff'"), 'subject_type staff');
$ok(str_contains($staffApi, "'mitarbeiter'"), 'Default app_id mitarbeiter');

$ok(class_exists('MobilePushDeviceRepository'), 'MobilePushDeviceRepository');
$ok(MobilePushDeviceRepository::sanitizeAppId('mitarbeiter') === 'mitarbeiter', 'sanitize app_id mitarbeiter');
$ok(MobilePushDeviceRepository::sanitizeAppId('Mitarbeiter!') === 'kalender', 'ungueltige App-ID → Fallback');
$ok(MobilePushDeviceRepository::sanitizePlatform('iOS') === 'ios', 'platform ios');

echo "== MF4b Mitarbeiter-App Prefs/URLs ==\n";
$pushDart = DG_ROOT . '/apps/mitarbeiter/lib/push_device.dart';
$ok(is_file($pushDart), 'push_device.dart');
$pushSrc = (string) file_get_contents($pushDart);
$ok(str_contains($pushSrc, '/api/mobile/staff/push/register'), 'App Register-URL');
$ok(str_contains($pushSrc, '/api/mobile/staff/push/unregister'), 'App Unregister-URL');
$ok(str_contains($pushSrc, "'mitarbeiter'") || str_contains($pushSrc, '"mitarbeiter"'), 'App app_id mitarbeiter');
$ok(str_contains($pushSrc, 'push_enabled') || str_contains($pushSrc, 'MobilePushPrefs'), 'Push Prefs');

$shell = (string) file_get_contents(DG_ROOT . '/apps/mitarbeiter/lib/shell_page.dart');
$ok(str_contains($shell, 'unregisterPushDevice'), 'Shell Logout unregister');
$ok(str_contains($shell, 'Benachrichtigungen aktiviert.'), 'SnackBar an');
$ok(str_contains($shell, 'Benachrichtigungen aus.'), 'SnackBar aus');
$ok(!str_contains($shell, "'MF4") && !str_contains($shell, '"MF4'), 'Shell ohne Plan-Code-Strings');

$login = (string) file_get_contents(DG_ROOT . '/apps/mitarbeiter/lib/login_page.dart');
$ok(str_contains($login, 'registerPushDevice'), 'Login registriert Push');
$boot = (string) file_get_contents(DG_ROOT . '/apps/mitarbeiter/lib/bootstrap_page.dart');
$ok(str_contains($boot, 'registerPushDevice'), 'Bootstrap registriert Push');

echo "== MF4c Staff-Absence-Notifier ==\n";
$ok(class_exists('MobileStaffPushNotifier'), 'MobileStaffPushNotifier');
$autoload = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
$ok(str_contains($autoload, 'MobileStaffPushNotifier'), 'Autoload Notifier');

$notifierPath = DG_ROOT . '/src/Mobile/MobileStaffPushNotifier.php';
$ok(is_file($notifierPath), 'Notifier-Datei');
$notifier = (string) file_get_contents($notifierPath);
$ok(str_contains($notifier, "enabledForContact(\$contactId, 'mitarbeiter')"), 'nur Kontakt + mitarbeiter');
$ok(str_contains($notifier, "'requested'"), 'nur ab beantragt');
$ok(!str_contains($notifier, 'broadcast'), 'kein Broadcast');

$msgA = MobileStaffPushNotifier::messageFor(
    [
        'id' => 1,
        'type' => 'vacation',
        'date_from' => '2026-06-01',
        'date_to' => '2026-06-05',
        'contact_id' => 9,
    ],
    'approved'
);
$ok(is_array($msgA), 'messageFor approved');
$ok(($msgA['title'] ?? '') === 'Abwesenheit genehmigt', 'Titel genehmigt');
$ok(str_contains((string) ($msgA['body'] ?? ''), 'Urlaub'), 'Body Typ Urlaub');
$ok(str_contains((string) ($msgA['body'] ?? ''), '01.06.2026'), 'Body Datum DE');
$ok(($msgA['event'] ?? '') === 'absence_approved', 'event absence_approved');
$ok(!str_contains(json_encode($msgA, JSON_UNESCAPED_UNICODE) ?: '', 'MF4'), 'Push-Text ohne Plan-Code');

$msgR = MobileStaffPushNotifier::messageFor(
    [
        'id' => 2,
        'type' => 'sick',
        'date_from' => '2026-07-10',
        'date_to' => '2026-07-10',
        'contact_id' => 9,
    ],
    'rejected'
);
$ok(is_array($msgR), 'messageFor rejected');
$ok(($msgR['title'] ?? '') === 'Abwesenheit abgelehnt', 'Titel abgelehnt');
$ok(($msgR['event'] ?? '') === 'absence_rejected', 'event absence_rejected');
$ok(MobileStaffPushNotifier::messageFor(['type' => 'vacation'], 'cancelled') === null, 'cancelled kein Push');
$ok(MobileStaffPushNotifier::messageFor(['type' => 'vacation'], 'requested') === null, 'requested kein Push');

$absence = (string) file_get_contents(DG_ROOT . '/src/TimeTracking/TimeAbsenceService.php');
$ok(substr_count($absence, 'MobileStaffPushNotifier::afterHrDecision') >= 3, 'TimeAbsenceService Hooks ≥3');
$vacation = (string) file_get_contents(DG_ROOT . '/src/TimeTracking/TimeVacationService.php');
$ok(substr_count($vacation, 'MobileStaffPushNotifier::afterHrDecision') >= 2, 'TimeVacationService Hooks ≥2');

echo "== Shared Push infra (M1d) ==\n";
$ok(class_exists('MobilePushService'), 'MobilePushService');
$empty = MobilePushService::sendToTokens([], 'T', 'B');
$ok(($empty['attempted'] ?? -1) === 0, 'Send ohne Tokens');
$skip = MobilePushService::sendToTokens(['tok-staff'], 'Abwesenheit genehmigt', 'Test');
$ok(($skip['attempted'] ?? 0) === 1, 'Send attempted');
$ok(($skip['reason'] ?? '') === 'fcm_not_configured' || ($skip['sent'] ?? -1) >= 0, 'ohne FCM skip/send');

if ($fail > 0) {
    echo "mobile-push-mf4-selftest FAILED ($fail)\n";
    exit(1);
}
echo "mobile-push-mf4-selftest OK (MF4a+b+c)\n";
exit(0);
