<?php
declare(strict_types=1);

/**
 * VA1 — Meldungen lesen, Deutsch und Englisch, kaputte Datei überspringen.
 * Usage: php bin/hilfe-va1-selftest.php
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

function hilfeVa1Write(string $path, array $data): void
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

function hilfeVa1RemoveTree(string $dir): void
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
            hilfeVa1RemoveTree($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

$autoload = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
$catalogSource = (string) file_get_contents(DG_ROOT . '/src/Help/NoticeCatalog.php');

ok(str_contains($autoload, "'NoticeCatalog' => '/src/Help/NoticeCatalog.php'"), 'Autoload kennt den Katalog der Vorankündigungen');
ok(class_exists('NoticeCatalog'), 'Klasse NoticeCatalog ist ladbar');
ok(str_contains($catalogSource, "/notice'"), 'Katalog liest den Ordner notice');
ok(!str_contains($catalogSource, 'dg_user_notice_acks'), 'Katalog legt noch keinen Lesestand an');
ok(!preg_match('/\bVA[0-9]/', $catalogSource), 'Katalog zeigt keinen Plan-Code');

UiLocale::reset();
UiLocale::use('de');
NoticeCatalog::setRoot(null);
$liveEntries = NoticeCatalog::all();
ok(is_array($liveEntries), 'Live-Katalog liefert eine Liste');

$tmp = sys_get_temp_dir() . '/dg-hilfe-va1-' . bin2hex(random_bytes(4));
hilfeVa1Write($tmp . '/de/notice/feldhilfe-spaeter.json', [
    'id' => 'feldhilfe-spaeter',
    'datum' => '2026-12-20',
    'titel' => 'Hilfe am Feld',
    'text' => 'An der Maske steht die Taste Hilfe.',
    'ziel_text' => 'Zur Hilfe',
    'ziel_href' => '/app?page=hilfe',
]);
hilfeVa1Write($tmp . '/de/notice/vorankuendigung-start.json', [
    'id' => 'vorankuendigung-start',
    'datum' => '2026-12-18',
    'titel' => 'Neue Hinweise nach der Anmeldung',
    'text' => 'Wer mehrere Updates verpasst hat, sieht alle fehlenden Meldungen.',
]);
hilfeVa1Write($tmp . '/de/notice/gleiches-datum-b.json', [
    'id' => 'gleiches-datum-b',
    'datum' => '2026-12-18',
    'titel' => 'Zweite Meldung am selben Tag',
    'text' => 'Bei gleichem Datum folgt die Kennung.',
]);
hilfeVa1Write($tmp . '/en/notice/vorankuendigung-start.json', [
    'id' => 'vorankuendigung-start',
    'datum' => '2026-12-18',
    'titel' => 'New notes after sign-in',
    'text' => 'Anyone who missed several updates sees every missing note.',
]);
file_put_contents($tmp . '/de/notice/kaputt.json', '{');
file_put_contents($tmp . '/de/notice/leer.json', '');
file_put_contents($tmp . '/de/notice/liste.json', '[{"id":"liste"}]');
hilfeVa1Write($tmp . '/de/notice/ohne-id.json', [
    'datum' => '2026-12-21',
    'titel' => 'Ohne Kennung',
    'text' => 'Wird verworfen.',
]);
hilfeVa1Write($tmp . '/de/notice/grosse-id.json', [
    'id' => 'GrosseId',
    'datum' => '2026-12-21',
    'titel' => 'Große Kennung',
    'text' => 'Wird verworfen.',
]);
hilfeVa1Write($tmp . '/de/notice/falsches-datum.json', [
    'id' => 'falsches-datum',
    'datum' => '18.12.2026',
    'titel' => 'Falsches Datum',
    'text' => 'Wird verworfen.',
]);
hilfeVa1Write($tmp . '/de/notice/unmoegliches-datum.json', [
    'id' => 'unmoegliches-datum',
    'datum' => '2026-02-31',
    'titel' => 'Unmögliches Datum',
    'text' => 'Wird verworfen.',
]);
hilfeVa1Write($tmp . '/de/notice/ohne-titel.json', [
    'id' => 'ohne-titel',
    'datum' => '2026-12-21',
    'titel' => '   ',
    'text' => 'Wird verworfen.',
]);
hilfeVa1Write($tmp . '/de/notice/ohne-text.json', [
    'id' => 'ohne-text',
    'datum' => '2026-12-21',
    'titel' => 'Ohne Text',
    'text' => '',
]);
hilfeVa1Write($tmp . '/en/notice/kaputt-en.json', [
    'id' => 'kaputt-en',
    'datum' => 'gestern',
    'titel' => 'Broken English',
    'text' => 'Skipped.',
]);

NoticeCatalog::setRoot($tmp);
UiLocale::use('de');
$all = NoticeCatalog::all();
$ids = array_map(static fn (array $entry): string => (string) ($entry['id'] ?? ''), $all);
ok(count($all) === 3, 'Katalog liest die gültigen deutschen Meldungen');
ok($ids === ['gleiches-datum-b', 'vorankuendigung-start', 'feldhilfe-spaeter'], 'Liste ist nach Datum sortiert, bei gleichem Datum nach Kennung');
ok(($all[0]['titel'] ?? '') === 'Zweite Meldung am selben Tag', 'Deutsche Oberfläche liest den deutschen Titel');
ok(($all[2]['ziel_href'] ?? '') === '/app?page=hilfe', 'Optionales Ziel bleibt erhalten');
ok(($all[1]['ziel_href'] ?? '') === '' && ($all[1]['ziel_text'] ?? '') === '', 'Meldung ohne Ziel bleibt ohne Linkangaben');
ok(NoticeCatalog::find('vorankuendigung-start')['text'] === 'Wer mehrere Updates verpasst hat, sieht alle fehlenden Meldungen.', 'Kennung findet die deutsche Meldung');
ok(NoticeCatalog::find('kaputt') === null, 'Kaputte Datei liefert keine Meldung');
ok(NoticeCatalog::find('../vorankuendigung-start') === null, 'Pfad in der Kennung findet nichts');
ok(NoticeCatalog::find('GrosseId') === null, 'Ungültige Kennung findet nichts');

UiLocale::use('en');
$english = NoticeCatalog::all();
$byId = [];
foreach ($english as $entry) {
    $byId[(string) ($entry['id'] ?? '')] = $entry;
}
ok(count($english) === 3, 'Englische Oberfläche behält die deutschen Meldungen ohne eigene Datei');
ok(($byId['vorankuendigung-start']['titel'] ?? '') === 'New notes after sign-in', 'Englische Oberfläche liest den englischen Titel');
ok(($byId['feldhilfe-spaeter']['titel'] ?? '') === 'Hilfe am Feld', 'Fehlende englische Meldung fällt auf Deutsch zurück');
ok(($byId['gleiches-datum-b']['text'] ?? '') === 'Bei gleichem Datum folgt die Kennung.', 'Zweite fehlende englische Meldung fällt auf Deutsch zurück');
ok(!isset($byId['kaputt-en']), 'Kaputte englische Datei wird übersprungen');
ok(NoticeCatalog::find('vorankuendigung-start', 'en')['titel'] === 'New notes after sign-in', 'Kennung findet die englische Meldung');

NoticeCatalog::setRoot($tmp . '/ohne-ordner');
ok(NoticeCatalog::all('de') === [], 'Fehlender Ordner liefert eine leere Liste');

NoticeCatalog::setRoot(null);
UiLocale::reset();
hilfeVa1RemoveTree($tmp);

echo "OK VA1 Hilfe selftest\n";
