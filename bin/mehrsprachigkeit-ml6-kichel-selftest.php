<?php
declare(strict_types=1);

/** ML6 Kichel: Widget-Rest, Protokoll und Super-Kichel lesen den Katalog. */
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
function ml6_kichel_catalog(string $locale): array
{
    $path = DG_ROOT . '/locales/' . $locale . '/kichel.json';
    $data = json_decode((string) file_get_contents($path), true);
    ok(is_array($data), $locale . ' Kichel-Katalog ist lesbar');

    return $data;
}

$de = ml6_kichel_catalog('de');
$en = ml6_kichel_catalog('en');
ok(array_keys($de) === array_keys($en), 'Deutsch und Englisch haben dieselben Kichel-Schlüssel');

foreach ($de as $key => $text) {
    ok(is_string($key) && str_starts_with($key, 'crm.kichel.'), 'Schlüssel ist sprachneutral: ' . $key);
    ok(is_string($text) && trim($text) !== '', 'Deutscher Kichel-Text ist gesetzt: ' . $key);
    ok(isset($en[$key]) && is_string($en[$key]) && trim($en[$key]) !== '', 'Englischer Kichel-Text ist gesetzt: ' . $key);
    ok($en[$key] !== $key && $text !== $key, 'Schlüssel erscheint nicht als Text: ' . $key);
}

UiLocale::reset();
UiLocale::use('de');
ok(KichelUiText::shown('Kichel-Protokoll') === 'Kichel-Protokoll', 'Kichel-Protokoll bleibt deutsch');
ok(KichelUiText::shown('Super-Kichel') === 'Super-Kichel', 'Super-Kichel bleibt deutsch');
ok(KichelUiText::shown('Programmieren') === 'Programmieren', 'Programmieren bleibt deutsch');
ok(KichelUiText::shown(KichelDisclaimer::text()) === KichelDisclaimer::text(), 'Hinweis bleibt deutsch');
ok(KichelUiText::message('Als schlecht markiert.') === 'Als schlecht markiert.', 'Qualitätsmeldung bleibt deutsch');
ok(KichelUiText::message('Knowledge-Entwurf #12') === 'Knowledge-Entwurf #12', 'Entwurfstitel bleibt deutsch');
ok(KichelUiText::presentAnswer('Stell mir eine Frage — zum Beispiel „Wo trage ich die USt-ID ein?“ oder „Pflichtseiten“.') === 'Stell mir eine Frage — zum Beispiel „Wo trage ich die USt-ID ein?“ oder „Pflichtseiten“.', 'Leere Frage bleibt deutsch');

UiLocale::use('en');
ok(KichelUiText::shown('Kichel-Protokoll') === 'Kichel log', 'Kichel-Protokoll wird englisch');
ok(KichelUiText::shown('Super-Kichel') === 'Super-Kichel', 'Produktname Super-Kichel bleibt');
ok(KichelUiText::shown('Programmieren') === 'Programming', 'Programmieren wird englisch');
ok(KichelUiText::shown('Hilfe-Protokoll') === 'Help log', 'Hilfe-Protokoll wird englisch');
ok(KichelUiText::shown(KichelDisclaimer::text()) === 'CRM support — not legal advice. Please check the sources.', 'Hinweis wird englisch');
ok(KichelUiText::shown('War das hilfreich?') === 'Was that helpful?', 'Rückfrage wird englisch');
ok(KichelUiText::shown('Zahlungsbedingungen öffnen') === 'Open payment terms', 'Aktionslink wird englisch');
ok(KichelUiText::shown('Anlegen') === 'Create', 'Anlegen wird englisch');
ok(KichelUiText::message('Als schlecht markiert.') === 'Marked as poor.', 'Qualitätsmeldung wird englisch');
ok(KichelUiText::message('In die Hilfe-Wissensbasis der Instanz übernommen.') === 'Added to this instance’s help knowledge base.', 'Übernahme-Meldung wird englisch');
ok(KichelUiText::message('Knowledge-Entwurf #12') === 'Knowledge draft #12', 'Entwurfstitel wird englisch');
ok(KichelUiText::message('Keine Berechtigung.') === 'No permission.', 'API-Meldung wird englisch');
ok(KichelUiText::presentAnswer('Stell mir eine Frage — zum Beispiel „Wo trage ich die USt-ID ein?“ oder „Pflichtseiten“.') === 'Ask me a question — for example “Where do I enter the VAT ID?” or “Required pages”.', 'Leere Frage wird englisch');
ok(KichelUiText::presentAnswer('Die USt-ID tragen Sie unter Einstellungen → Firma ein.') === 'Die USt-ID tragen Sie unter Einstellungen → Firma ein.', 'Wissensantwort bleibt');
ok(KichelUiText::message('Unbekannte Fachmeldung bleibt.') === 'Unbekannte Fachmeldung bleibt.', 'unbekannte Meldung bleibt deutsch');
ok(KichelUiText::shown('Eigene Bezeichnung bleibt') === 'Eigene Bezeichnung bleibt', 'gespeicherter Name bleibt');
ok(UiLocale::text('crm.kichel.missing_key_xyz', 'Deutscher Rückfall') === 'Deutscher Rückfall', 'fehlender Schlüssel zeigt den deutschen Rückfall');
ok(!str_contains(UiLocale::text('crm.kichel.missing_key_xyz', ''), 'crm.kichel.missing_key_xyz'), 'fehlender Schlüssel erscheint nicht');

$payload = KichelUiText::presentClientPayload([
    'answer' => 'Stell mir eine Frage — zum Beispiel „Wo trage ich die USt-ID ein?“ oder „Pflichtseiten“.',
    'follow_up' => 'War das hilfreich?',
    'action_links' => [['label' => 'Öffnen', 'href' => '/app']],
    'page_links' => [['title' => 'Impressum', 'view_label' => 'Ansehen', 'edit_label' => 'Bearbeiten']],
    'sources' => [['label' => 'Quellen']],
]);
ok(($payload['follow_up'] ?? '') === 'Was that helpful?', 'API-Rückfrage folgt der Oberflächensprache');
ok(($payload['action_links'][0]['label'] ?? '') === 'Open', 'Aktionslabel folgt der Oberflächensprache');
ok(($payload['page_links'][0]['title'] ?? '') === 'Impressum', 'Seitentitel der Instanz bleibt');
ok(($payload['page_links'][0]['view_label'] ?? '') === 'View', 'Ansehen folgt der Oberflächensprache');

$i18n = KichelUiText::jsStrings();
ok(($i18n['sources'] ?? '') === 'Sources', 'JS liest Quellen aus dem Katalog');
ok(($i18n['feedbackYes'] ?? '') === 'Yes, that helps', 'JS liest die Rückmeldung aus dem Katalog');
ok(($i18n['loadingWidget'] ?? '') === 'One moment …', 'JS liest den Ladehinweis aus dem Katalog');

$views = [
    'views/partials/kichel-widget.php',
    'views/partials/kichel-disclaimer.php',
    'views/modules/kichel-protokoll.php',
    'views/modules/superkihel.php',
];
foreach ($views as $view) {
    $html = (string) file_get_contents(DG_ROOT . '/' . $view);
    ok(str_contains($html, 'KichelUiText::'), $view . ' liest den Katalog');
}

$widget = (string) file_get_contents(DG_ROOT . '/views/partials/kichel-widget.php');
$disclaimer = (string) file_get_contents(DG_ROOT . '/views/partials/kichel-disclaimer.php');
$protokoll = (string) file_get_contents(DG_ROOT . '/views/modules/kichel-protokoll.php');
$super = (string) file_get_contents(DG_ROOT . '/views/modules/superkihel.php');
$kichelJs = (string) file_get_contents(DG_ROOT . '/assets/js/kichel.js');
$superJs = (string) file_get_contents(DG_ROOT . '/assets/js/superkihel.js');
$index = (string) file_get_contents(DG_ROOT . '/index.php');
$api = (string) file_get_contents(DG_ROOT . '/src/Kichel/KichelApi.php');

ok(str_contains($widget, "KichelUiText::e('Super-Kichel')"), 'Widget behält den deutschen Rückfall Super-Kichel');
ok(str_contains($widget, 'KichelUiText::jsStrings()'), 'Widget gibt Katalogtexte an das Skript');
ok(str_contains($disclaimer, 'KichelUiText::shown(KichelDisclaimer::text())'), 'Hinweis liest den Katalog');
ok(str_contains($protokoll, "KichelUiText::e('Kichel-Protokoll')"), 'Protokoll behält den deutschen Rückfall');
ok(str_contains($super, "KichelUiText::e('Super-Kichel')"), 'Super-Kichel behält den deutschen Rückfall');
ok(str_contains($super, "KichelUiText::e('Programmieren')"), 'Super-Kichel behält Programmieren als Rückfall');
ok(str_contains($kichelJs, 'cfg.i18n'), 'kichel.js nimmt Katalogtexte entgegen');
ok(str_contains($superJs, 'cfg.i18n'), 'superkihel.js nimmt Katalogtexte entgegen');
ok(str_contains($index, "KichelUiText::shown('Kichel-Protokoll')"), 'Seitentitel Protokoll liest den Katalog');
ok(str_contains($index, "KichelUiText::shown('Super-Kichel')"), 'Seitentitel Super-Kichel liest den Katalog');
ok(str_contains($index, 'KichelUiText::message'), 'Protokollmeldungen laufen über den Katalogrückfall');
ok(str_contains($api, 'KichelUiText::presentClientPayload'), 'Hilfe-API übersetzt die Client-Ausgabe');
ok(str_contains($api, 'KichelProtocolRepository::record'), 'Protokoll speichert weiter die Fachantwort');
ok(str_contains($widget, 'data-kichel-chip="Wo trage ich die USt-ID ein?"'), 'Stichwortfragen bleiben deutsch für die Wissenssuche');

UiLocale::reset();
echo "ML6 Kichel Selftest bestanden.\n";
