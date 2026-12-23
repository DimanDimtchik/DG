<?php
declare(strict_types=1);

/**
 * KH5 — Akademie-Links an den Hilfe-Einträgen, nur vorhandene Clips.
 * Usage: php bin/hilfe-kh5-selftest.php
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

function hilfeKh5Write(string $path, array $data): void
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

function hilfeKh5RemoveTree(string $dir): void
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
            hilfeKh5RemoveTree($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

$clips = [];
foreach (AcademyTrainingCatalog::all() as $item) {
    $slug = trim((string) ($item['slug'] ?? ''));
    $path = trim((string) ($item['video_path'] ?? ''));
    if ($slug === '' || $path === '' || !AcademyTrainingCatalog::mp4Exists($path)) {
        continue;
    }
    $clips[$slug] = $item;
}
ok($clips !== [], 'Es gibt vorhandene Akademie-Clips mit Datei');
ok(isset($clips['kontakte-felder-kunde-lieferant']), 'Der Clip zur Umsatzsteueridentifikationsnummer liegt vor');

$linked = 0;
foreach (['de', 'en'] as $locale) {
    foreach (glob(DG_ROOT . '/locales/' . $locale . '/help/*.json') ?: [] as $file) {
        $data = json_decode((string) file_get_contents($file), true);
        $id = (string) ($data['id'] ?? basename($file, '.json'));
        ok(is_array($data) && isset($data['videos']) && is_array($data['videos']), $locale . ' ' . $id . ' hat eine Videoliste');
        $seen = [];
        foreach ($data['videos'] as $video) {
            ok(is_array($video), $id . ' Video ist ein Eintrag');
            $slug = trim((string) ($video['slug'] ?? ''));
            $title = trim((string) ($video['titel'] ?? ''));
            ok($slug !== '' && isset($clips[$slug]), $id . ' nennt nur einen vorhandenen Clip: ' . $slug);
            ok($title !== '', $id . ' nennt den Clip-Titel');
            ok(!isset($seen[$slug]), $id . ' nennt den Clip nur einmal');
            $seen[$slug] = true;
            $blob = $slug . ' ' . $title;
            ok(!preg_match('/ganz-om|kontur-cosmetics|iqstrom|ganz-soft/i', $blob), $id . ' Clip nennt keine Instanzfirma');
            ok(!preg_match('/\bKH[0-9]/', $blob), $id . ' Clip zeigt keinen Plan-Code');
            $linked++;
        }
    }
}
ok($linked > 0, 'Mindestens ein Hilfe-Eintrag nennt einen Clip');

HelpCatalog::setRoot(null);
HelpCatalog::setVideoProbe(null);
UiLocale::reset();
UiLocale::use('de');

$vat = HelpCatalog::find('kontakte-vat-id', 'de');
ok(is_array($vat), 'Kontaktfeld USt-IdNr. steht im Katalog');
$vatSlugs = array_map(static fn (array $video): string => (string) ($video['slug'] ?? ''), is_array($vat['videos'] ?? null) ? $vat['videos'] : []);
ok(in_array('kontakte-felder-kunde-lieferant', $vatSlugs, true), 'USt-IdNr. nennt den Clip, der das Feld zeigt');
ok(!in_array('kontakte-felder-bank', $vatSlugs, true), 'USt-IdNr. nennt keinen Clip eines anderen Abschnitts');

$login = HelpCatalog::find('kontakte-login', 'de');
$loginSlugs = array_map(static fn (array $video): string => (string) ($video['slug'] ?? ''), is_array($login['videos'] ?? null) ? $login['videos'] : []);
ok(in_array('kontakte-felder-stamm', $loginSlugs, true), 'Benutzername nennt den Stamm-Clip');

$taxId = HelpCatalog::find('kontakte-employee-tax-id', 'de');
ok(is_array($taxId) && ($taxId['videos'] ?? null) === [], 'Feld ohne vorhandenen Feldclip bleibt ohne Video');

$english = HelpCatalog::find('kontakte-vat-id', 'en');
ok(is_array($english) && ($english['videos'][0]['titel'] ?? '') === 'Contacts — fields: customer and supplier', 'Englischer Eintrag nennt den englischen Clip-Titel');

$detailView = (string) file_get_contents(DG_ROOT . '/views/modules/hilfe-detail.php');
ok(str_contains($detailView, 'dg-button dg-button--small'), 'Akademie-Link ist ein kleiner Knopf');
ok(str_contains($detailView, 'HelpCatalog::videoHrefAllowed'), 'Detail prüft den Zugang zur Akademie');
ok(!preg_match('/\bKH[0-9]/', $detailView), 'Detailansicht zeigt keinen Plan-Code');

$tmp = sys_get_temp_dir() . '/dg-hilfe-kh5-' . bin2hex(random_bytes(4));
hilfeKh5Write($tmp . '/de/help/kontakt-ust.json', [
    'id' => 'kontakt-ust',
    'label' => 'USt-IdNr.',
    'bereich' => 'Kontakte',
    'feld' => 'Eingabe',
    'typ' => 'Text',
    'muster' => '',
    'validierung' => 'Leerzeichen werden gekürzt',
    'zweck' => 'Umsatzsteueridentifikationsnummer',
    'abhaengigkeiten' => [],
    'pflegeort_text' => 'Kontaktmaske',
    'pflegeort_href' => '/app?page=kontakte',
    'videos' => [
        ['slug' => 'kontakte-felder-kunde-lieferant', 'titel' => 'Kontakte — Felder: Kunde / Lieferant'],
    ],
]);

HelpCatalog::setRoot($tmp);
HelpCatalog::setVideoProbe([
    'kontakte-felder-kunde-lieferant' => [
        'playable' => true,
        'href' => '/app?page=akademie&view=modul&slug=kontakte&module_id=12',
    ],
]);
$playable = HelpCatalog::find('kontakt-ust', 'de');
ok(is_array($playable) && ($playable['videos'][0]['href'] ?? '') === '/app?page=akademie&view=modul&slug=kontakte&module_id=12', 'Vorhandene Datei setzt den Akademie-Link');

$adminRole = (string) App::config('roles.admin', 'administrator');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
ok(HelpCatalog::videoHrefAllowed((string) ($playable['videos'][0]['href'] ?? ''), $admin), 'Administrator darf den Akademie-Link öffnen');
ok(!HelpCatalog::videoHrefAllowed('https://example.test/video', $admin), 'Fremde Adresse gilt nicht als Akademie-Link');

ob_start();
$hilfeEntry = $playable;
$hilfeEntryId = 'kontakt-ust';
$hilfeSearch = '';
$hilfeCareAllowed = true;
$user = $admin;
require DG_ROOT . '/views/modules/hilfe-detail.php';
$linkedHtml = (string) ob_get_clean();
ok(str_contains($linkedHtml, 'href="/app?page=akademie&amp;view=modul&amp;slug=kontakte&amp;module_id=12"'), 'Detail verlinkt den abspielbaren Clip');
ok(str_contains($linkedHtml, 'dg-button dg-button--small'), 'Der Clip-Link ist ein kleiner Knopf');
ok(str_contains($linkedHtml, 'Kontakte — Felder: Kunde / Lieferant'), 'Detail nennt den Clip-Titel');

HelpCatalog::setVideoProbe([
    'kontakte-felder-kunde-lieferant' => [
        'playable' => false,
        'href' => '/app?page=akademie&view=modul&slug=kontakte&module_id=12',
    ],
]);
$missingFile = HelpCatalog::find('kontakt-ust', 'de');
ok(is_array($missingFile) && ($missingFile['videos'][0]['href'] ?? 'x') === '', 'Fehlende Datei setzt keinen Link');
ok(($missingFile['videos'][0]['titel'] ?? '') === 'Kontakte — Felder: Kunde / Lieferant', 'Ohne Datei bleibt der Clip-Name stehen');

ob_start();
$hilfeEntry = $missingFile;
$hilfeEntryId = 'kontakt-ust';
$hilfeSearch = '';
$hilfeCareAllowed = true;
$user = $admin;
require DG_ROOT . '/views/modules/hilfe-detail.php';
$plainHtml = (string) ob_get_clean();
ok(str_contains($plainHtml, 'Kontakte — Felder: Kunde / Lieferant'), 'Ohne Datei steht der Clip-Name in der Detailansicht');
ok(!str_contains($plainHtml, 'page=akademie'), 'Ohne Datei fehlt der tote Link');

$customerRole = (string) App::config('roles.customer', 'dg_kunde');
$customer = new User(3, 'kunde', 'Kunde', '', [$customerRole], true);
ok(!HelpCatalog::videoHrefAllowed('/app?page=akademie&view=modul&slug=kontakte&module_id=12', $customer), 'Kundenkonto öffnet den Akademie-Link nicht');

HelpCatalog::setVideoProbe(null);
HelpCatalog::setRoot(null);
UiLocale::reset();
hilfeKh5RemoveTree($tmp);

echo "OK KH5 Hilfe selftest\n";
