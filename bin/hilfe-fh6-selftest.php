<?php
declare(strict_types=1);

/**
 * FH6 — Erste Meldung: Vorankündigung und Feldhilfe sind da.
 * Usage: php bin/hilfe-fh6-selftest.php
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

$root = dirname(__DIR__);
$noticeId = 'vorankuendigung-feldhilfe';
$dePath = $root . '/locales/de/notice/' . $noticeId . '.json';
$enPath = $root . '/locales/en/notice/' . $noticeId . '.json';
$viewPath = $root . '/views/modules/vorankuendigung.php';

ok(is_file($dePath), 'Deutsche erste Meldung liegt vor');
ok(is_file($enPath), 'Englische erste Meldung liegt vor');
ok(is_file($viewPath), 'Seite der Vorankündigung liegt vor');

$deRaw = (string) file_get_contents($dePath);
$enRaw = (string) file_get_contents($enPath);
$de = json_decode($deRaw, true);
$en = json_decode($enRaw, true);
ok(is_array($de) && !array_is_list($de), 'Deutsche Meldung ist ein JSON-Objekt');
ok(is_array($en) && !array_is_list($en), 'Englische Meldung ist ein JSON-Objekt');

foreach (['id', 'datum', 'titel', 'text'] as $field) {
    ok(trim((string) ($de[$field] ?? '')) !== '', 'Deutsche Meldung hat ' . $field);
    ok(trim((string) ($en[$field] ?? '')) !== '', 'Englische Meldung hat ' . $field);
}

ok(($de['id'] ?? '') === $noticeId, 'Deutsche Kennung ist ' . $noticeId);
ok(($en['id'] ?? '') === $noticeId, 'Englische Kennung ist dieselbe');
ok(NoticeCatalog::idAllowed($noticeId), 'Kennung enthält nur Kleinbuchstaben, Ziffern und Bindestrich');
ok(($de['datum'] ?? '') === '2026-12-23', 'Deutsche Meldung trägt das ISO-Datum');
ok(($en['datum'] ?? '') === ($de['datum'] ?? ''), 'Englische Meldung trägt dasselbe Datum');
ok(($de['titel'] ?? '') !== ($en['titel'] ?? ''), 'Englischer Titel ist übersetzt');
ok(($de['text'] ?? '') !== ($en['text'] ?? ''), 'Englischer Text ist übersetzt');
ok(trim((string) ($de['ziel_text'] ?? '')) !== '' && trim((string) ($en['ziel_text'] ?? '')) !== '', 'Beide Sprachen nennen den Zieltext');
ok(($de['ziel_href'] ?? '') === '/app?page=hilfe', 'Deutsche Meldung öffnet die Hilfe');
ok(($en['ziel_href'] ?? '') === '/app?page=hilfe', 'Englische Meldung öffnet dieselbe Hilfe');

$visible = $deRaw . "\n" . $enRaw;
ok(!preg_match('/\b(?:VA|FH|HV)[0-9]/', $visible), 'Meldung zeigt keinen Plan-Code');
ok(!preg_match('/ganz-om|ganz-soft|iqstrom|kontur-cosmetics|Ganz OM|IQ Strom/i', $visible), 'Meldung nennt keine Instanz und keine Kundenfirma');

NoticeCatalog::setRoot(null);
UiLocale::reset();
UiLocale::use('de');
$german = NoticeCatalog::find($noticeId, 'de');
ok(is_array($german), 'Katalog liest die deutsche Meldung');
ok(($german['titel'] ?? '') === ($de['titel'] ?? ''), 'Katalog liefert den deutschen Titel');
ok(($german['text'] ?? '') === ($de['text'] ?? ''), 'Katalog liefert den deutschen Text');
ok(($german['ziel_href'] ?? '') === '/app?page=hilfe', 'Katalog behält den Hilfelink');

UiLocale::use('en');
$english = NoticeCatalog::find($noticeId, 'en');
ok(is_array($english), 'Katalog liest die englische Meldung');
ok(($english['titel'] ?? '') === ($en['titel'] ?? ''), 'Katalog liefert den englischen Titel');
ok(($english['text'] ?? '') === ($en['text'] ?? ''), 'Katalog liefert den englischen Text');

$deIds = array_map(static fn (array $entry): string => (string) ($entry['id'] ?? ''), NoticeCatalog::all('de'));
$enIds = array_map(static fn (array $entry): string => (string) ($entry['id'] ?? ''), NoticeCatalog::all('en'));
ok(in_array($noticeId, $deIds, true), 'Deutsche Liste enthält die erste Meldung');
ok(in_array($noticeId, $enIds, true), 'Englische Liste enthält die erste Meldung');

$adminRole = (string) App::config('roles.admin', 'administrator');
$employeeRole = (string) App::config('roles.employee', 'dg_eigenmitarbeiter');
$customerRole = (string) App::config('roles.customer', 'dg_kunde');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$staff = new User(2, 'mitarbeiter', 'Mitarbeiter', '', [$employeeRole], true);
$customer = new User(3, 'kunde', 'Kunde', '', [$customerRole], true);

ok(InstallAuthGate::noticeHrefAllowed('/app?page=hilfe', $admin), 'Administrator darf den Hilfelink öffnen');
ok(InstallAuthGate::noticeHrefAllowed('/app?page=hilfe', $staff), 'Mitarbeiter darf den Hilfelink öffnen');
ok(!InstallAuthGate::noticeHrefAllowed('/app?page=hilfe', $customer), 'Kundenkonto darf den Hilfelink nicht öffnen');
ok(InstallAuthGate::noticeEntries($customer) === [], 'Kundenkonto erhält die Meldung nicht');

UiLocale::use('de');
$noticeEntries = [];
foreach (NoticeCatalog::all('de') as $entry) {
    if (($entry['id'] ?? '') !== $noticeId) {
        continue;
    }
    $href = trim((string) ($entry['ziel_href'] ?? ''));
    $zielText = trim((string) ($entry['ziel_text'] ?? ''));
    $entry['ziel_sichtbar'] = $href !== '' && $zielText !== '' && InstallAuthGate::noticeHrefAllowed($href, $staff);
    $noticeEntries[] = $entry;
}
ok(count($noticeEntries) === 1, 'Seite erhält die erste Meldung');
ok(($noticeEntries[0]['ziel_sichtbar'] ?? false) === true, 'Mitarbeiter sieht den Hilfelink');

$user = $staff;
$noticeSavesAck = true;
ob_start();
require $viewPath;
$html = (string) ob_get_clean();
ok(str_contains($html, (string) $de['titel']), 'Seite zeigt den deutschen Titel');
ok(str_contains($html, 'Nach der Anmeldung erscheinen ungelesene Hinweise.'), 'Seite zeigt den deutschen Text');
ok(str_contains($html, DateDisplay::formatDate('2026-12-23')), 'Seite zeigt das Datum in der Anzeigeform');
ok(!str_contains($html, '2026-12-23'), 'Seite zeigt das gespeicherte ISO-Datum nicht roh');
ok(str_contains($html, 'href="/app?page=hilfe"'), 'Seite zeigt den Hilfelink');
ok(str_contains($html, '>Zur Hilfe<'), 'Seite beschriftet den Link auf Deutsch');
ok(str_contains($html, 'dg-button dg-button--small'), 'Link steht als kleine Taste');
ok(!preg_match('/\b(?:VA|FH|HV)[0-9]/', $html), 'Gerenderte Seite zeigt keinen Plan-Code');

UiLocale::use('en');
$noticeEntries = [];
foreach (NoticeCatalog::all('en') as $entry) {
    if (($entry['id'] ?? '') !== $noticeId) {
        continue;
    }
    $href = trim((string) ($entry['ziel_href'] ?? ''));
    $zielText = trim((string) ($entry['ziel_text'] ?? ''));
    $entry['ziel_sichtbar'] = $href !== '' && $zielText !== '' && InstallAuthGate::noticeHrefAllowed($href, $staff);
    $noticeEntries[] = $entry;
}
ob_start();
require $viewPath;
$htmlEn = (string) ob_get_clean();
ok(str_contains($htmlEn, (string) $en['titel']), 'Englische Seite zeigt den englischen Titel');
ok(str_contains($htmlEn, 'After sign-in, unread notes appear.'), 'Englische Seite zeigt den englischen Text');
ok(str_contains($htmlEn, '>Open help<'), 'Englische Seite beschriftet den Link auf Englisch');
ok(str_contains($htmlEn, 'href="/app?page=hilfe"'), 'Englische Seite zeigt denselben Hilfelink');

NoticeCatalog::setRoot(null);
UiLocale::reset();

echo "OK FH6 Hilfe selftest\n";
