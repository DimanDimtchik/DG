<?php
/**
 * Zugang zum Zeitplan. Die Übersicht mit Balken folgt.
 * Diese Seite liest keine Vorgänge und schreibt nichts.
 *
 * @var array{type: string, message: string}|null $flash
 * @var bool $dbConnected
 */
$toolbar = [
    [
        'label' => 'Zur Liste',
        'href' => '/app?page=auftraege',
    ],
];

CrmAppScreen::make(
    'auftraege-zeitplan',
    'Zeitplan',
    'Aufträge auf einer Zeitachse. Der Zeitplan bucht nicht und ändert keinen Beleg.',
    [
        CrmAppSection::make('dg-auftraege-zeitplan', 'Zeitplan', static function () use ($dbConnected): void {
            if (empty($dbConnected)) {
                echo '<div class="dg-flash dg-flash--warning">Datenbank nicht verbunden. '
                    . '<a href="' . View::escape(SettingsRegistry::tabUrl('datenbank')) . '">Einstellungen → Datenbank</a></div>';
                return;
            }
            echo '<p class="dg-field-hint">Die Übersicht der Aufträge folgt. Bis dahin bleiben Liste, Board und Akte der Weg zur Bearbeitung.</p>';
        }),
    ],
    $toolbar,
    $flash ?? null
)->render();
