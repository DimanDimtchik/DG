<?php
declare(strict_types=1);

/**
 * MF4c — Selftest Staff-Push bei Abwesenheits-Entscheidung (ohne Live-FCM/DB).
 *
 * Usage: php bin/mobile-push-mf4c-selftest.php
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

$ok(class_exists('MobileStaffPushNotifier'), 'MobileStaffPushNotifier');
$ok(is_file(DG_ROOT . '/src/Mobile/MobileStaffPushNotifier.php'), 'Notifier-Datei');

$autoload = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
$ok(str_contains($autoload, 'MobileStaffPushNotifier'), 'Autoload Eintrag');

$notifier = (string) file_get_contents(DG_ROOT . '/src/Mobile/MobileStaffPushNotifier.php');
$ok(str_contains($notifier, "enabledForContact(\$contactId, 'mitarbeiter')"), 'app_id mitarbeiter');
$ok(str_contains($notifier, 'Abwesenheit genehmigt'), 'Titel genehmigt');
$ok(str_contains($notifier, 'Abwesenheit abgelehnt'), 'Titel abgelehnt');
$ok(!str_contains($notifier, 'MF4c') || !preg_match("/['\"]MF4c['\"]/", $notifier), 'kein Plan-Code als Push-Text');
$ok(str_contains($notifier, "'requested'"), 'nur ab beantragt');
$ok(!str_contains($notifier, 'listAll') && !str_contains($notifier, 'broadcast'), 'kein Broadcast');

$msgApproved = MobileStaffPushNotifier::messageFor(
    [
        'id' => 7,
        'type' => 'vacation',
        'date_from' => '2026-06-01',
        'date_to' => '2026-06-05',
        'contact_id' => 3,
    ],
    'approved'
);
$ok(is_array($msgApproved), 'messageFor approved');
$ok(($msgApproved['title'] ?? '') === 'Abwesenheit genehmigt', 'approved title');
$ok(str_contains((string) ($msgApproved['body'] ?? ''), 'Urlaub'), 'approved body Typ');
$ok(str_contains((string) ($msgApproved['body'] ?? ''), '01.06.2026'), 'approved body Datum');
$ok(($msgApproved['event'] ?? '') === 'absence_approved', 'approved event');
$ok(!str_contains((string) ($msgApproved['body'] ?? ''), 'MF4'), 'approved ohne Plan-Code');

$msgRejected = MobileStaffPushNotifier::messageFor(
    [
        'id' => 8,
        'type' => 'sick',
        'date_from' => '2026-07-10',
        'date_to' => '2026-07-10',
        'contact_id' => 3,
    ],
    'rejected'
);
$ok(is_array($msgRejected), 'messageFor rejected');
$ok(($msgRejected['title'] ?? '') === 'Abwesenheit abgelehnt', 'rejected title');
$ok(str_contains((string) ($msgRejected['body'] ?? ''), 'Krankheit'), 'rejected body Typ');
$ok(($msgRejected['event'] ?? '') === 'absence_rejected', 'rejected event');

$ok(MobileStaffPushNotifier::messageFor(['type' => 'vacation'], 'cancelled') === null, 'cancelled = kein Push');
$ok(MobileStaffPushNotifier::messageFor(['type' => 'vacation'], 'requested') === null, 'requested = kein Push');

$absence = (string) file_get_contents(DG_ROOT . '/src/TimeTracking/TimeAbsenceService.php');
$ok(substr_count($absence, 'MobileStaffPushNotifier::afterHrDecision') >= 3, 'TimeAbsenceService Hooks (≥3)');
$vacation = (string) file_get_contents(DG_ROOT . '/src/TimeTracking/TimeVacationService.php');
$ok(substr_count($vacation, 'MobileStaffPushNotifier::afterHrDecision') >= 2, 'TimeVacationService Hooks (≥2)');

// Kein Push an alle MA: enabledForContact mit contact_id, nicht team-weit
$ok(str_contains($notifier, 'enabledForContact'), 'nur Geräte des Kontakts');

if ($fail > 0) {
    echo "mobile-push-mf4c-selftest FAILED ($fail)\n";
    exit(1);
}
echo "mobile-push-mf4c-selftest OK (MF4c)\n";
exit(0);
