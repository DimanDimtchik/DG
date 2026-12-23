<?php
declare(strict_types=1);

/**
 * KH6 — Befunde der Dev-Probe: Clip ohne Kurs bleibt verlinkt, Listenlabels sind lesbar.
 * Usage: php bin/hilfe-kh6-selftest.php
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

$catalog = (string) file_get_contents(DG_ROOT . '/src/Help/HelpCatalog.php');
$index = (string) file_get_contents(DG_ROOT . '/index.php');
$view = (string) file_get_contents(DG_ROOT . '/views/modules/akademie.php');
ok(str_contains($catalog, 'view=clip&module_id='), 'Ein Clip ohne Kurs bekommt einen Akademie-Link');
ok(str_contains($index, "'clip'"), 'Die Akademie öffnet die Clip-Ansicht');
ok(str_contains($view, "\$academyView === 'clip'"), 'Die Clip-Ansicht nutzt den vorhandenen Player');
ok(!preg_match('/\bKH[0-9]/', $view), 'Die Clip-Ansicht zeigt keinen Plan-Code');

$svg = HelpCatalog::find('bilder-dg-media-svg-color', 'de');
$payout = HelpCatalog::find('zeiterfassung-lohnexport-auszahlung', 'de');
$wage = HelpCatalog::find('kontakte-payroll-wage-assignments-amount', 'de');
$upload = HelpCatalog::find('kontakte-employee-files', 'de');
ok(is_array($svg) && ($svg['label'] ?? '') === 'Farbe', 'Das Medienfeld Farbe trägt ein lesbares Label');
ok(is_array($payout) && preg_match('/\p{L}/u', (string) ($payout['label'] ?? '')) === 1, 'Die Auszahlung trägt ein lesbares Label');
ok(is_array($payout) && !str_contains((string) ($payout['bereich'] ?? ''), '-'), 'Der Bereich der Auszahlung ist kein interner Seitenname');
ok(is_array($wage) && ($wage['label'] ?? '') !== '(inaktiv)', 'Der Lohnbetrag heißt nicht mehr nur (inaktiv)');
ok(is_array($upload) && ($upload['label'] ?? '') !== '(Upload)', 'Der Datei-Upload heißt nicht mehr nur (Upload)');

$tmp = sys_get_temp_dir() . '/dg-hilfe-kh6-' . bin2hex(random_bytes(4));
if (!mkdir($tmp . '/de/help', 0775, true) && !is_dir($tmp . '/de/help')) {
    fwrite(STDERR, "FEHLER: Temp-Ordner fehlt\n");
    exit(1);
}
file_put_contents($tmp . '/de/help/kontakt-ust.json', json_encode([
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
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");

HelpCatalog::setRoot($tmp);
HelpCatalog::setVideoProbe([
    'kontakte-felder-kunde-lieferant' => [
        'playable' => true,
        'href' => '/app?page=akademie&view=clip&module_id=18',
    ],
]);
$linked = HelpCatalog::find('kontakt-ust', 'de');
ok(is_array($linked) && ($linked['videos'][0]['href'] ?? '') === '/app?page=akademie&view=clip&module_id=18', 'Vorhandene Datei ohne Kurs setzt den Clip-Link');

$adminRole = (string) App::config('roles.admin', 'administrator');
$employeeRole = (string) App::config('roles.employee', 'dg_eigenmitarbeiter');
$admin = new User(1, 'admin', 'Administrator', '', [$adminRole], true);
$staff = new User(2, 'mitarbeiter', 'Mitarbeiter', '', [$employeeRole], true);
ok(HelpCatalog::videoHrefAllowed('/app?page=akademie&view=clip&module_id=18', $admin), 'Administrator darf den Clip öffnen');
ok(HelpCatalog::videoHrefAllowed('/app?page=akademie&view=clip&module_id=18', $staff), 'Mitarbeiter darf den Clip öffnen');

HelpCatalog::setRoot(null);
HelpCatalog::setVideoProbe(null);
foreach (glob($tmp . '/de/help/*.json') ?: [] as $file) {
    unlink($file);
}
@rmdir($tmp . '/de/help');
@rmdir($tmp . '/de');
@rmdir($tmp);

echo "OK KH6 Hilfe selftest\n";
