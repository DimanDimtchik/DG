<?php
declare(strict_types=1);

/**
 * M1d — Selftest Push-Fundament (ohne Live-FCM, ohne Pflicht-DB).
 *
 * Usage: php bin/mobile-push-m1d-selftest.php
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

$ok(class_exists('MobilePushSettings'), 'MobilePushSettings');
$ok(class_exists('MobilePushDeviceRepository'), 'MobilePushDeviceRepository');
$ok(class_exists('MobilePushService'), 'MobilePushService');
$ok(class_exists('MobilePushNotifier'), 'MobilePushNotifier');

$ok(is_file(DG_ROOT . '/database/migrations/171_mobile_push_devices.sql'), 'Migration 171 Datei');
$sql = (string) file_get_contents(DG_ROOT . '/database/migrations/171_mobile_push_devices.sql');
$ok(str_contains($sql, 'dg_mobile_push_devices'), 'Migration Tabelle');
$ok(str_contains($sql, 'device_token'), 'Migration device_token');

$runner = (string) file_get_contents(DG_ROOT . '/src/Database/MigrationRunner.php');
$ok(str_contains($runner, '171_mobile_push_devices.sql'), 'MigrationRunner kennt 171');

$api = (string) file_get_contents(DG_ROOT . '/src/Mobile/MobileCustomerApi.php');
$ok(str_contains($api, "push"), 'Customer-API Push-Zweig');
$ok(str_contains($api, 'push/register') || str_contains($api, "'register'"), 'register-Pfad');
$ok(str_contains($api, 'MobilePushDeviceRepository::upsert'), 'Register upsert');
$ok(str_contains($api, 'MobilePushDeviceRepository::disableToken'), 'Unregister');

// MF4a — Staff-API Spiegel (register/unregister, subject staff, Default app_id mitarbeiter)
$staffApi = (string) file_get_contents(DG_ROOT . '/src/Mobile/MobileStaffApi.php');
$ok(str_contains($staffApi, "\$head === 'push'"), 'Staff-API Push-Zweig');
$ok(str_contains($staffApi, "'register'"), 'Staff register-Pfad');
$ok(str_contains($staffApi, "'unregister'"), 'Staff unregister-Pfad');
$ok(str_contains($staffApi, "MobilePushDeviceRepository::upsert"), 'Staff Register upsert');
$ok(str_contains($staffApi, "MobilePushDeviceRepository::disableToken"), 'Staff Unregister');
$ok(str_contains($staffApi, "'staff'"), 'Staff subject_type');
$ok(str_contains($staffApi, "'mitarbeiter'"), 'Staff Default app_id mitarbeiter');

$mail = (string) file_get_contents(DG_ROOT . '/src/Booking/BookingEmailNotifier.php');
$ok(str_contains($mail, 'MobilePushNotifier::afterSave'), 'E-Mail-Notifier ruft Push');

$ok(MobilePushDeviceRepository::sanitizeAppId('Kalender!') === 'kalender', 'App-ID Fallback');
$ok(MobilePushDeviceRepository::sanitizeAppId('kalender') === 'kalender', 'App-ID ok');
$ok(MobilePushDeviceRepository::sanitizePlatform('Android') === 'android', 'Platform android');
$ok(MobilePushDeviceRepository::sanitizePlatform('wat') === 'other', 'Platform other');

$cfg = MobilePushSettings::config();
$ok(array_key_exists('fcm_server_key', $cfg), 'Settings fcm_server_key');
$ok(array_key_exists('enabled', $cfg), 'Settings enabled');
$ok(MobilePushSettings::SETTINGS_KEY === 'mobile_push', 'Settings-Key');

$emptySend = MobilePushService::sendToTokens([], 'T', 'B');
$ok(($emptySend['attempted'] ?? -1) === 0, 'Send ohne Tokens');

$skipSend = MobilePushService::sendToTokens(['tok-demo'], 'Termin bestätigt', 'Test');
$ok(($skipSend['attempted'] ?? 0) === 1, 'Send attempted mit Token');
$ok(($skipSend['reason'] ?? '') === 'fcm_not_configured' || ($skipSend['sent'] ?? -1) >= 0, 'ohne FCM-Key skip oder send');

$flutter = (string) file_get_contents(DG_ROOT . '/apps/kalender/lib/main.dart');
$ok(str_contains($flutter, 'registerPushDevice'), 'Flutter registerPushDevice');
$ok(str_contains($flutter, '/api/mobile/customer/push/register'), 'Flutter Register-URL');
$ok(str_contains($flutter, 'Benachrichtigungen aktiviert.'), 'SnackBar an');
$ok(str_contains($flutter, 'Benachrichtigungen aus.'), 'SnackBar aus');
$ok(!str_contains($flutter, "'M1d'") && !str_contains($flutter, '"M1d"'), 'kein Plan-Code als UI-String');

if ($fail > 0) {
    echo "mobile-push-m1d-selftest FAILED ($fail)\n";
    exit(1);
}
echo "mobile-push-m1d-selftest OK (M1d)\n";
exit(0);
