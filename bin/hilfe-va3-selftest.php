<?php
declare(strict_types=1);

/**
 * VA3 — Seite nach der Anmeldung, alle ungelesenen Meldungen, Ziel danach.
 * Usage: php bin/hilfe-va3-selftest.php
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

function hilfeVa3Write(string $path, array $data): void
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

function hilfeVa3RemoveTree(string $dir): void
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
            hilfeVa3RemoveTree($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

$root = dirname(__DIR__);
$viewPath = $root . '/views/modules/vorankuendigung.php';
$index = (string) file_get_contents($root . '/index.php');
$auth = (string) file_get_contents($root . '/src/Auth/AuthService.php');
$gate = (string) file_get_contents($root . '/src/Install/InstallAuthGate.php');
$view = (string) file_get_contents($viewPath);
$menu = (string) file_get_contents($root . '/src/Menu/MenuRegistry.php');
$layout = (string) file_get_contents($root . '/views/layout/app.php');

ok(is_file($viewPath), 'Seite der Vorankündigung liegt vor');
ok(str_contains($index, "\$page === 'vorankuendigung'"), 'Anwendung öffnet die Seite Vorankündigung');
ok(str_contains($index, "\$contentTemplate = 'modules/vorankuendigung'"), 'Vorankündigung nutzt die eigene Ansicht');
ok(str_contains($index, 'InstallAuthGate::NOTICE_PAGE'), 'Aufruf von /app führt bei ungelesenen Meldungen zur Vorankündigung');
ok(str_contains($index, 'InstallAuthGate::postAuthRedirect($sso[\'user\'])'), 'Firmenwechsel mit Anmeldung geht über das Ziel nach der Anmeldung');
ok(str_contains($index, "header('Location: /logout'") === false || str_contains($layout, 'href="/logout"'), 'Abmelden bleibt erreichbar');
ok(str_contains($layout, 'href="/logout"'), 'Abmelden bleibt in der Seite möglich');
ok(!str_contains($menu, 'vorankuendigung'), 'Vorankündigung hat keinen Menüpunkt');
ok(!str_contains($layout, 'page=vorankuendigung'), 'Seitenleiste zeigt die Vorankündigung nicht');
ok(str_contains($gate, 'self::NOTICE_PAGE'), 'Ziel nach der Anmeldung kennt die Vorankündigung');
ok(str_contains($gate, 'shouldContinueInstall'), 'Offene Einrichtung bleibt vor der Vorankündigung');
ok(str_contains($gate, 'RoleResolver::isCustomer'), 'Kundenkonto bleibt außerhalb der Vorankündigung');
ok(str_contains($gate, 'NoticeCatalog::all()'), 'Support-Session liest die Meldungen ohne eigenen Lesestand');
ok(str_contains($gate, 'NoticeAckStore::unreadForUser'), 'Mitarbeiterkonto liest die ungelesenen Meldungen');
ok(str_contains($auth, 'clearNoticeSession'), 'Anmeldung und Abmelden vergessen Ziel und Weiter dieser Sitzung');
ok(str_contains($auth, 'markNoticeLeft'), 'Weiter darf die Seite in dieser Sitzung verlassen');
ok(!str_contains($index, 'NoticeAckStore::ack'), 'Weiter schreibt den Lesestand noch nicht');
ok(!str_contains($view, 'NoticeAckStore'), 'Seite bestätigt noch keine Meldung');
ok(!str_contains($view, 'notice_ack'), 'Seite schreibt kein Bestätigungsprotokoll');
ok(str_contains($view, 'dg-wrap'), 'Seite nutzt den Seitenrahmen');
ok(str_contains($view, 'dg-panel'), 'Seite nutzt das Panel');
ok(str_contains($view, 'dg-form'), 'Weiter steht in einem Formular');
ok(str_contains($view, 'dg-form-actions'), 'Weiter steht in der Aktionszeile');
ok(str_contains($view, 'DateDisplay::formatDate'), 'Datum kommt aus der Datumsanzeige');
ok(str_contains($view, "UiLocale::text('crm.notice.title'"), 'Überschrift kommt aus dem Sprachkatalog');
ok(str_contains($view, 'dg-button dg-button--small'), 'Ziel der Meldung ist eine kleine Taste');
ok(!preg_match('/\bVA[0-9]/', $view), 'Seite zeigt keinen Plan-Code');
ok(!str_contains($view, 'vorankuendigung-start'), 'Seite legt noch keine Produktmeldung an');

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
ok(is_array($de) && ($de['crm.notice.title'] ?? '') === 'Vorankündigung', 'Deutsche Überschrift steht im Katalog');
ok(is_array($en) && ($en['crm.notice.title'] ?? '') === 'Advance notice', 'Englische Überschrift steht im Katalog');
ok(($de['crm.notice.lead'] ?? '') === 'Diese Meldungen sind noch ungelesen.', 'Deutscher Hinweis steht im Katalog');
ok(($en['crm.notice.lead'] ?? '') === 'These notes are still unread.', 'Englischer Hinweis steht im Katalog');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Rahmenschlüssel');

$adminRole = (string) App::config('roles.admin', 'administrator');
$employeeRole = (string) App::config('roles.employee', 'dg_eigenmitarbeiter');
$customerRole = (string) App::config('roles.customer', 'dg_kunde');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$staff = new User(2, 'mitarbeiter', 'Mitarbeiter', '', [$employeeRole], true);
$customer = new User(3, 'kunde', 'Kunde', '', [$customerRole], true);

ok(InstallAuthGate::noticeAudience($admin), 'Administrator gehört zur Vorankündigung');
ok(InstallAuthGate::noticeAudience($staff), 'Mitarbeiter gehört zur Vorankündigung');
ok(!InstallAuthGate::noticeAudience($customer), 'Kundenkonto gehört nicht zur Vorankündigung');
ok(InstallAuthGate::noticeEntries($customer) === [], 'Kundenkonto erhält keine Meldung');
ok(InstallAuthGate::safeNoticeReturn('https://example.test/app', $admin) === '/app', 'Fremdes Ziel fällt auf die Startseite');
ok(InstallAuthGate::safeNoticeReturn('//example.test', $admin) === '/app', 'Protokollfreies Fremdziel fällt auf die Startseite');
ok(InstallAuthGate::safeNoticeReturn('/app?page=vorankuendigung', $admin) === '/app', 'Die Vorankündigung selbst ist kein Rückziel');
ok(InstallAuthGate::safeNoticeReturn('/app?page=hilfe', $admin) === '/app?page=hilfe', 'Interne CRM-Seite bleibt als Ziel');
ok(InstallAuthGate::safeNoticeReturn('/install.php', $admin) === '/install.php', 'Einrichtung bleibt als Ziel');
ok(!InstallAuthGate::noticeHrefAllowed('https://example.test/app?page=hilfe', $admin), 'Fremder Link bleibt unsichtbar');
ok(InstallAuthGate::noticeHrefAllowed('/app?page=hilfe', $admin), 'Administrator darf den Link zur Hilfe öffnen');
ok(!InstallAuthGate::noticeHrefAllowed('/app?page=einstellungen', $staff), 'Mitarbeiter ohne Einstellungsrecht sieht den Link nicht');
ok(InstallAuthGate::noticeHrefAllowed('/app?page=einstellungen', $admin), 'Administrator darf den Link zu den Einstellungen öffnen');

$tmp = sys_get_temp_dir() . '/dg-hilfe-va3-' . bin2hex(random_bytes(4));
hilfeVa3Write($tmp . '/de/notice/feldhilfe-spaeter.json', [
    'id' => 'feldhilfe-spaeter',
    'datum' => '2026-12-20',
    'titel' => 'Hilfe am Feld',
    'text' => 'An der Maske steht die Taste Hilfe.',
    'ziel_text' => 'Zur Hilfe',
    'ziel_href' => '/app?page=hilfe',
]);
hilfeVa3Write($tmp . '/de/notice/vorankuendigung-start.json', [
    'id' => 'vorankuendigung-start',
    'datum' => '2026-12-18',
    'titel' => 'Neue Hinweise nach der Anmeldung',
    'text' => "Wer mehrere Updates verpasst hat,\nsieht alle fehlenden Meldungen.",
]);
hilfeVa3Write($tmp . '/de/notice/gleiches-datum-b.json', [
    'id' => 'gleiches-datum-b',
    'datum' => '2026-12-18',
    'titel' => 'Zweite Meldung am selben Tag',
    'text' => 'Bei gleichem Datum folgt die Kennung.',
    'ziel_text' => 'Zu den Einstellungen',
    'ziel_href' => '/app?page=einstellungen',
]);
hilfeVa3Write($tmp . '/en/notice/vorankuendigung-start.json', [
    'id' => 'vorankuendigung-start',
    'datum' => '2026-12-18',
    'titel' => 'New notes after sign-in',
    'text' => 'Anyone who missed several updates sees every missing note.',
]);

NoticeCatalog::setRoot($tmp);
UiLocale::reset();
UiLocale::use('de');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
AuthService::clearNoticeSession();
ok(InstallAuthGate::postAuthRedirect($admin) === InstallAuthGate::NOTICE_PAGE, 'Anmeldung mit ungelesener Meldung führt zur Vorankündigung');
ok(AuthService::noticeTarget() === '/app', 'Das bisherige Ziel bleibt in der Sitzung');
ok(InstallAuthGate::postAuthRedirect($customer) === '/app?area=profile', 'Kundenkonto behält den Weg zum Profil');
AuthService::clearNoticeSession();

$catalog = NoticeCatalog::all();
$ids = array_map(static fn (array $entry): string => (string) ($entry['id'] ?? ''), $catalog);
ok($ids === ['gleiches-datum-b', 'vorankuendigung-start', 'feldhilfe-spaeter'], 'Ungelesene Meldungen stehen älteste zuerst');

$noticeEntries = [];
foreach ($catalog as $entry) {
    $href = trim((string) ($entry['ziel_href'] ?? ''));
    $zielText = trim((string) ($entry['ziel_text'] ?? ''));
    $entry['ziel_sichtbar'] = $href !== '' && $zielText !== '' && InstallAuthGate::noticeHrefAllowed($href, $staff);
    $noticeEntries[] = $entry;
}
ok(($noticeEntries[0]['ziel_sichtbar'] ?? true) === false, 'Mitarbeiter ohne Recht sieht den Einstellungslink nicht');
ok(($noticeEntries[2]['ziel_sichtbar'] ?? false) === true, 'Mitarbeiter darf den Hilfelink sehen');

$user = $staff;
ob_start();
require $viewPath;
$html = (string) ob_get_clean();

ok(str_contains($html, 'Vorankündigung'), 'Seite zeigt die Überschrift');
ok(str_contains($html, 'Zweite Meldung am selben Tag'), 'Seite zeigt die ältere Meldung');
ok(str_contains($html, 'Neue Hinweise nach der Anmeldung'), 'Seite zeigt die weitere Meldung');
ok(str_contains($html, 'Hilfe am Feld'), 'Seite zeigt die jüngste Meldung');
$posSameDay = strpos($html, 'Zweite Meldung am selben Tag');
$posStart = strpos($html, 'Neue Hinweise nach der Anmeldung');
$posLater = strpos($html, 'Hilfe am Feld');
ok($posSameDay !== false && $posStart !== false && $posLater !== false && $posSameDay < $posStart && $posStart < $posLater, 'Seite hält die Reihenfolge der Meldungen');
ok(str_contains($html, DateDisplay::formatDate('2026-12-18')), 'Seite zeigt das Datum in der Anzeigeform');
ok(!str_contains($html, '2026-12-18'), 'Seite zeigt das gespeicherte ISO-Datum nicht roh');
ok(str_contains($html, 'href="/app?page=hilfe"'), 'Erlaubter Link steht auf der Seite');
ok(!str_contains($html, 'href="/app?page=einstellungen"'), 'Link ohne Recht bleibt weg');
ok(str_contains($html, 'Zu den Einstellungen') === false, 'Titel ohne toten Link wiederholt den Zieltext nicht');
ok(str_contains($html, '>Weiter<'), 'Seite hat die Taste Weiter');
ok(str_contains($html, 'name="notice_weiter"'), 'Weiter sendet noch keine Bestätigung');
ok(!str_contains($html, 'Gelesen und weiter'), 'Bestätigungstext kommt erst mit dem Lesestand');

UiLocale::use('en');
$english = NoticeCatalog::all();
ok(($english[1]['titel'] ?? '') === 'New notes after sign-in', 'Englische Oberfläche liest den englischen Titel');
ob_start();
$noticeEntries = $english;
require $viewPath;
$htmlEn = (string) ob_get_clean();
ok(str_contains($htmlEn, 'Advance notice'), 'Englische Seite zeigt die Überschrift');
ok(str_contains($htmlEn, 'New notes after sign-in'), 'Englische Seite zeigt den englischen Titel');

$empty = sys_get_temp_dir() . '/dg-hilfe-va3-leer-' . bin2hex(random_bytes(4));
mkdir($empty . '/de/notice', 0775, true);
NoticeCatalog::setRoot($empty);
UiLocale::reset();
AuthService::clearNoticeSession();
ok(InstallAuthGate::postAuthRedirect($admin) === '/app', 'Ohne ungelesene Meldung bleibt der Weg nach der Anmeldung');
NoticeCatalog::setRoot(null);
hilfeVa3RemoveTree($tmp);
hilfeVa3RemoveTree($empty);
$probeDir = sys_get_temp_dir() . '/dg-va3-redirect';
if (is_dir($probeDir)) {
    hilfeVa3RemoveTree($probeDir);
}

echo "OK VA3 Hilfe selftest\n";
