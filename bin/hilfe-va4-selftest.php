<?php
declare(strict_types=1);

/**
 * VA4 — Bestätigen, Audit, Support ohne Speichern, Kundenkonto ohne Seite.
 * Usage: php bin/hilfe-va4-selftest.php
 */
require dirname(__DIR__) . '/bootstrap.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

function hilfeVa4Write(string $path, array $data): void
{
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        fwrite(STDERR, "FEHLER: Ordner {$dir} fehlt\n");
        exit(1);
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if (!is_string($json) || file_put_contents($path, $json . "\n") === false) {
        fwrite(STDERR, "FEHLER: Datei {$path} nicht geschrieben\n");
        exit(1);
    }
}

function hilfeVa4RemoveTree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir) ?: [];
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            hilfeVa4RemoveTree($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

$root = dirname(__DIR__);
$viewPath = $root . '/views/modules/vorankuendigung.php';
$index = (string) file_get_contents($root . '/index.php');
$view = (string) file_get_contents($viewPath);
$store = (string) file_get_contents($root . '/src/Help/NoticeAckStore.php');
$audit = (string) file_get_contents($root . '/src/Security/AuditLog.php');
$gate = (string) file_get_contents($root . '/src/Install/InstallAuthGate.php');

ok(is_file($viewPath), 'Seite der Vorankündigung liegt vor');
$noticeStart = strpos($index, "if (\$page === 'vorankuendigung')");
$noticeEnd = strpos($index, '} elseif ($noticeEntries !== [] && !AuthService::noticeLeft())');
ok($noticeStart !== false && $noticeEnd !== false && $noticeEnd > $noticeStart, 'Bestätigungsblock der Vorankündigung ist auffindbar');
$noticeBlock = substr($index, (int) $noticeStart, (int) $noticeEnd - (int) $noticeStart);

ok(str_contains($noticeBlock, 'NoticeAckStore::ack'), 'Bestätigung schreibt den Lesestand');
ok(str_contains($noticeBlock, "'notice_ack'"), 'Audit schreibt notice_ack');
ok(str_contains($noticeBlock, "'ids' => \$noticeAcked"), 'Audit nennt die bestätigten Kennungen');
ok(str_contains($audit, 'public static function record'), 'Audit-Aufruf ist vorhanden');
ok(str_contains($noticeBlock, 'SupportSession::isActive()'), 'Support-Session wird erkannt');
ok(str_contains($noticeBlock, '!$noticeSupport'), 'Support-Session speichert keine Bestätigung');
ok(str_contains($noticeBlock, 'RoleResolver::isCustomer($user)'), 'Kundenkonto bestätigt keine Meldung');
ok(str_contains($noticeBlock, '!InstallAuthGate::noticeAudience($user)'), 'Kundenkonto bleibt ohne Seite');
ok(str_contains($gate, 'RoleResolver::isCustomer'), 'Kundenkonto gehört nicht zur Vorankündigung');
ok(str_contains($noticeBlock, 'Csrf::verify'), 'Bestätigung prüft die Sitzung');
ok(str_contains($index, '$noticeSavesAck'), 'Seite kennt, ob die Bestätigung gespeichert wird');
ok(str_contains($store, 'INSERT IGNORE') || str_contains($store, 'INSERT OR IGNORE'), 'erneutes Bestätigen bleibt ohne zweite Zeile');
ok(str_contains($view, 'crm.notice.confirm'), 'Bestätigungstext kommt aus dem Sprachkatalog');
ok(str_contains($view, 'dg-form-actions'), 'Bestätigung steht in der Aktionszeile');
ok(!preg_match('/\bVA[0-9]/', $view), 'Seite zeigt keinen Plan-Code');
ok(!preg_match('/\bVA[0-9]/', $noticeBlock), 'Anwendung zeigt keinen Plan-Code in der Vorankündigung');

$csrfPos = strpos($noticeBlock, 'Csrf::verify($_POST[\'_csrf\'] ?? null)');
$ackPos = strpos($noticeBlock, 'NoticeAckStore::ack');
$supportPos = strpos($noticeBlock, '!$noticeSupport');
ok($csrfPos !== false && $ackPos !== false && $csrfPos < $ackPos, 'Lesestand wird erst nach gültiger Sitzung geschrieben');
ok($supportPos !== false && $ackPos !== false && $supportPos < $ackPos, 'Support wird vor dem Lesestand ausgeschlossen');

$audiencePos = strpos($noticeBlock, 'if (!InstallAuthGate::noticeAudience($user) || $noticeEntries === [])');
$postPos = strpos($noticeBlock, 'isset($_POST[\'notice_weiter\'])');
ok($audiencePos !== false && $postPos !== false && $audiencePos < $postPos, 'Kundenkonto erreicht die Bestätigung nicht');

$noticeDirs = [
    $root . '/locales/de/notice',
    $root . '/locales/en/notice',
];
foreach ($noticeDirs as $noticeDir) {
    $files = is_dir($noticeDir) ? (glob($noticeDir . '/*.json') ?: []) : [];
    ok($files === [], 'Produktkatalog bleibt ohne erste Meldung: ' . basename(dirname($noticeDir)));
}

$de = json_decode((string) file_get_contents($root . '/locales/de/frame.json'), true);
$en = json_decode((string) file_get_contents($root . '/locales/en/frame.json'), true);
ok(is_array($de) && ($de['crm.notice.confirm'] ?? '') === 'Gelesen und weiter', 'Deutsche Bestätigung steht im Katalog');
ok(is_array($en) && ($en['crm.notice.confirm'] ?? '') === 'Read and continue', 'Englische Bestätigung steht im Katalog');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Rahmenschlüssel');

$adminRole = (string) App::config('roles.admin', 'administrator');
$employeeRole = (string) App::config('roles.employee', 'dg_eigenmitarbeiter');
$customerRole = (string) App::config('roles.customer', 'dg_kunde');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$staff = new User(2, 'mitarbeiter', 'Mitarbeiter', '', [$employeeRole], true);
$customer = new User(3, 'kunde', 'Kunde', '', [$customerRole], true);

ok(InstallAuthGate::noticeAudience($admin), 'Administrator darf bestätigen');
ok(InstallAuthGate::noticeAudience($staff), 'Mitarbeiter darf bestätigen');
ok(!InstallAuthGate::noticeAudience($customer), 'Kundenkonto sieht die Vorankündigung nicht');
ok(InstallAuthGate::noticeEntries($customer) === [], 'Kundenkonto erhält keine Meldung');
ok(InstallAuthGate::postAuthRedirect($customer) === '/app?area=profile', 'Kundenkonto behält den Weg zum Profil');

$tmp = sys_get_temp_dir() . '/dg-hilfe-va4-' . bin2hex(random_bytes(4));
hilfeVa4Write($tmp . '/de/notice/feldhilfe-spaeter.json', [
    'id' => 'feldhilfe-spaeter',
    'datum' => '2026-12-20',
    'titel' => 'Hilfe am Feld',
    'text' => 'An der Maske steht die Taste Hilfe.',
]);
hilfeVa4Write($tmp . '/de/notice/vorankuendigung-start.json', [
    'id' => 'vorankuendigung-start',
    'datum' => '2026-12-18',
    'titel' => 'Neue Hinweise nach der Anmeldung',
    'text' => 'Wer mehrere Updates verpasst hat, sieht alle fehlenden Meldungen.',
]);
hilfeVa4Write($tmp . '/en/notice/vorankuendigung-start.json', [
    'id' => 'vorankuendigung-start',
    'datum' => '2026-12-18',
    'titel' => 'New notes after sign-in',
    'text' => 'Anyone who missed several updates sees every missing note.',
]);
hilfeVa4Write($tmp . '/en/notice/feldhilfe-spaeter.json', [
    'id' => 'feldhilfe-spaeter',
    'datum' => '2026-12-20',
    'titel' => 'Help on the field',
    'text' => 'The form shows the Help button.',
]);

NoticeCatalog::setRoot($tmp);
UiLocale::reset();
UiLocale::use('de');

$noticeEntries = NoticeCatalog::all();
$user = $staff;
$noticeSavesAck = true;
ob_start();
require $viewPath;
$html = (string) ob_get_clean();
ok(str_contains($html, 'Neue Hinweise nach der Anmeldung'), 'Seite zeigt die ungelesene Meldung');
ok(str_contains($html, 'Hilfe am Feld'), 'Seite zeigt die weitere Meldung');
ok(str_contains($html, '>Gelesen und weiter<'), 'Mitarbeiter bestätigt mit Gelesen und weiter');
ok(str_contains($html, 'name="notice_weiter"'), 'Bestätigung sendet das Formular');
ok(str_contains($html, 'dg-form-actions'), 'Bestätigung steht in der Aktionszeile');
ok(!str_contains($html, '>Weiter<'), 'Mitarbeiter sieht nicht nur Weiter');

$noticeSavesAck = false;
ob_start();
require $viewPath;
$htmlSupport = (string) ob_get_clean();
ok(str_contains($htmlSupport, '>Weiter<'), 'Support verlässt die Seite mit Weiter');
ok(!str_contains($htmlSupport, 'Gelesen und weiter'), 'Support bestätigt die Meldung nicht');

UiLocale::use('en');
$noticeEntries = NoticeCatalog::all();
$noticeSavesAck = true;
ob_start();
require $viewPath;
$htmlEn = (string) ob_get_clean();
ok(str_contains($htmlEn, '>Read and continue<'), 'Englische Seite bestätigt mit Read and continue');
ok(str_contains($htmlEn, 'New notes after sign-in'), 'Englische Seite zeigt den englischen Titel');

$noticeSavesAck = false;
ob_start();
require $viewPath;
$htmlEnSupport = (string) ob_get_clean();
ok(str_contains($htmlEnSupport, '>Next<'), 'Englischer Support sieht Next');

NoticeCatalog::setRoot(null);
UiLocale::reset();
hilfeVa4RemoveTree($tmp);

echo "OK VA4 Hilfe selftest\n";
