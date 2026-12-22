<?php
declare(strict_types=1);

/** ML6 Skripte: Dialoge, Platzhalter und Fehler der CRM-Skripte lesen den Katalog. */
require dirname(__DIR__) . '/bootstrap.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FEHLER: {$message}\n");
        exit(1);
    }
    echo "OK: {$message}\n";
}

/**
 * @return array<string, string>
 */
function ml6_scripts_catalog(string $locale): array
{
    $path = DG_ROOT . '/locales/' . $locale . '/scripts.json';
    $data = json_decode((string) file_get_contents($path), true);
    ok(is_array($data), $locale . ' Skript-Katalog ist lesbar');

    return $data;
}

$de = ml6_scripts_catalog('de');
$en = ml6_scripts_catalog('en');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Skript-Schlüssel');

foreach ($de as $key => $text) {
    ok(is_string($key) && str_starts_with($key, 'crm.scripts.'), 'Schlüssel ist sprachneutral: ' . $key);
    ok(is_string($text) && trim($text) !== '', 'Deutscher Skript-Text ist gesetzt: ' . $key);
    ok(isset($en[$key]) && is_string($en[$key]) && trim($en[$key]) !== '', 'Englischer Skript-Text ist gesetzt: ' . $key);
    ok($en[$key] !== $key && $text !== $key, 'Schlüssel erscheint nicht als Text: ' . $key);
}

UiLocale::reset();
UiLocale::use('de');
ok(ScriptUiText::jsMap() === [], 'deutsche Oberfläche braucht keine Skriptkarte');
ok(ScriptUiText::shown('Speichern') === 'Speichern', 'Speichern bleibt deutsch');

UiLocale::use('en');
$map = ScriptUiText::jsMap();
ok(($map['Speichern'] ?? '') === 'Save', 'Speichern wird englisch');
ok(($map['Bild wirklich löschen?'] ?? '') === 'Delete this image?', 'Löschdialog wird englisch');
ok(($map['Keine Kontakte gefunden.'] ?? '') === 'No contacts found.', 'Leere Kontaktliste wird englisch');
ok(($map['Import wird gestartet …'] ?? '') === 'Starting import …', 'Installer-Hinweis wird englisch');
ok(($map['Weitere Geräte …'] ?? '') === 'More devices …', 'Gerätewahl wird englisch');
ok(($map['Spalte mit {count} Blöcken wirklich entfernen?'] ?? '') === 'Remove the column with {count} blocks?', 'Spaltenfrage wird englisch');
ok(($map['Rest '] ?? '') === 'Left ', 'Vorsatz mit Leerzeichen bleibt in der englischen Karte');
ok(($map['Gesten'] ?? '') === 'Gestures', 'Emoji-Gruppe wird englisch');
ok(!isset($map['Stück']), 'Lagereinheit Stück bleibt gespeicherter Wert');
ok(ScriptUiText::shown('Unbekannter Skripttext bleibt.') === 'Unbekannter Skripttext bleibt.', 'unbekannter Text bleibt deutsch');
ok(UiLocale::text('crm.scripts.missing_key_xyz', 'Deutscher Rückfall') === 'Deutscher Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(!str_contains(UiLocale::text('crm.scripts.missing_key_xyz', ''), 'crm.scripts.missing_key_xyz'), 'fehlender Schlüssel erscheint nicht');

$head = (string) file_get_contents(DG_ROOT . '/views/partials/head.php');
$helper = (string) file_get_contents(DG_ROOT . '/assets/js/ui-script-text.js');
$install = (string) file_get_contents(DG_ROOT . '/bin/install.php');
$preview = (string) file_get_contents(DG_ROOT . '/views/website-preview-shell.php');
$bilder = (string) file_get_contents(DG_ROOT . '/assets/js/bilder.js');
$emoji = (string) file_get_contents(DG_ROOT . '/assets/js/emoji-catalog.js');
$builder = (string) file_get_contents(DG_ROOT . '/assets/js/website-builder.js');
$import = (string) file_get_contents(DG_ROOT . '/assets/js/buchhaltung-import.mjs');
$installJs = (string) file_get_contents(DG_ROOT . '/assets/js/install-import.js');
$belege = (string) file_get_contents(DG_ROOT . '/assets/js/buchhaltung-belege.js');
$form = (string) file_get_contents(DG_ROOT . '/assets/js/website-form-builder.js');

ok(str_contains($head, 'ScriptUiText::jsMap()'), 'Kopf gibt die Skriptkarte aus');
ok(str_contains($head, '/assets/js/ui-script-text.js'), 'Kopf lädt den Skript-Helfer');
ok(str_contains($helper, 'window.dgScriptMap'), 'Helfer liest die Skriptkarte');
ok(str_contains($helper, 'return german'), 'Helfer fällt auf Deutsch zurück');
ok(str_contains($install, 'ScriptUiText::jsMap()'), 'Installer gibt die Skriptkarte aus');
ok(str_contains($preview, 'ScriptUiText::jsMap()'), 'Gerätevorschau gibt die Skriptkarte aus');
ok(str_contains($bilder, "dgScriptText('Bild wirklich löschen?')"), 'Medien-Skript behält den deutschen Rückfall');
ok(str_contains($bilder, "alert(dgScriptText('Netzwerkfehler.'))"), 'Medien-Netzwerkfehler liest den Katalog');
ok(str_contains($builder, 'dgScriptTpl('), 'Website-Editor nutzt Platzhaltertexte');
ok(str_contains($builder, "dgScriptText('Mediathek')"), 'Mediathek-Titel liest den Katalog');
ok(str_contains($builder, "text: 'Überschrift'"), 'neuer Überschriftblock bleibt gespeicherter deutscher Starttext');
ok(str_contains($import, 'dgScriptText('), 'Beleg-Import liest den Katalog');
ok(str_contains($import, "dgScriptText('Vollbild')"), 'Belegvorschau-Link liest den Katalog');
ok(str_contains($installJs, "dgScriptText('Import wird gestartet …')"), 'Installer-Skript behält den deutschen Rückfall');
ok(str_contains($belege, "unitField.value = 'Stück'"), 'Belegzeile speichert weiter Stück');
ok(str_contains($belege, 'Bei Zahlung innerhalb von'), 'Zahlungsbedingungen am Beleg bleiben deutsch');
ok(str_contains($form, "consent: 'Ich habe die Datenschutzerklärung gelesen und stimme zu.'"), 'Formular-Starttext bleibt deutsch');
ok(str_contains($form, "dgScriptText('Formular-Einstellungen')"), 'Formular-Editor liest den Katalog');
ok(str_contains($form, "dgScriptText('Pflichtfeld')"), 'Formular-Pflichtfeld liest den Katalog');
ok(str_contains($emoji, "dgScriptText('Gesten')"), 'Emoji-Katalog liest den Katalog');
ok(str_contains($builder, "dgScriptText('Stil')"), 'Website-Stil liest den Katalog');
ok(str_contains($import, "dgScriptTpl('Gespeicherte Datei bereit. Mit {action} Felder vorschlagen.'"), 'Beleg-Hinweis liest den Katalog');

$scriptFiles = array_merge(glob(DG_ROOT . '/assets/js/*.js') ?: [], glob(DG_ROOT . '/assets/js/*.mjs') ?: []);
$catalogGerman = array_fill_keys(array_values($de), true);
$missingScriptText = [];
foreach ($scriptFiles as $scriptFile) {
    $base = basename($scriptFile);
    if (in_array($base, ['ui-script-text.js', 'kichel.js', 'superkihel.js', 'public-booking.js'], true)) {
        continue;
    }
    $src = (string) file_get_contents($scriptFile);
    if (!preg_match_all("/dgScript(?:Text|Tpl)\\(\\s*'((?:\\\\'|[^'])*)'/", $src, $matches)) {
        continue;
    }
    foreach ($matches[1] as $literal) {
        $literal = stripcslashes($literal);
        if (!isset($catalogGerman[$literal])) {
            $missingScriptText[] = $base . ': ' . $literal;
        }
    }
}
ok($missingScriptText === [], 'jeder Skript-Rückfall steht im Katalog' . ($missingScriptText === [] ? '' : ': ' . implode(' | ', array_slice($missingScriptText, 0, 8))));

UiLocale::reset();
echo "ML6 Skripte Selftest bestanden.\n";
