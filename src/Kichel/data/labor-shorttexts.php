<?php
declare(strict_types=1);

/**
 * MS4a — eigene Lohn-/SV-Kurztexte für Kichel (keine %-Hardcodes, keine Tarife).
 * Nur Orientierung + CRM-Pfad. Keine Rechtsberatung.
 *
 * @return list<array{
 *   id: string,
 *   keywords: list<string>,
 *   title: string,
 *   body: string,
 *   norm_label: string,
 *   href?: string,
 *   action_label?: string
 * }>
 */
return [
    [
        'id' => 'labor-milog',
        'keywords' => [
            'mindestlohn', 'milog', 'unterlohn', 'gesetzlicher mindestlohn',
            'mindestlohnanspruch', 'milov', 'anpassungsverordnung mindestlohn',
        ],
        'title' => 'Gesetzlicher Mindestlohn (Orientierung)',
        'body' => 'Das MiLoG regelt den Rahmen für den allgemeinen gesetzlichen Mindestlohn. '
            . 'Der aktuelle Euro-Betrag steht in der jeweils geltenden Anpassungsverordnung '
            . '(im Normen-Index als aktuelle MiLoV) — Kichel nennt hier keinen festen Satz. '
            . 'Im CRM: Einstellungen → Lohn & Gehalt sowie Mitarbeiter-Stammdaten am Kontakt. '
            . 'Orientierungshilfe, keine Rechtsberatung.',
        'norm_label' => 'MiLoG / aktuelle MiLoV (Betrag nur über Index/VO)',
        'href' => '/app?page=einstellungen&tab=lohn',
        'action_label' => 'Lohn & Gehalt öffnen',
    ],
    [
        'id' => 'labor-sv',
        'keywords' => [
            'sozialversicherung', 'krankenkasse', 'beitragsgruppe', 'beitragssatz',
            'bemessungsgrenze', 'versicherungspflicht', 'sv beitrag', 'clearingstelle',
            'einzugsstelle', 'krankenversicherung beitrag',
        ],
        'title' => 'Sozialversicherung — Sätze prüfen, nicht raten',
        'body' => 'Beitragssätze und Bemessungsgrenzen ändern sich; sie sind keine feste Produktwahrheit. '
            . 'Pflege Stammdaten am Mitarbeiter-Kontakt und prüfe aktuelle Werte bei Krankenkasse '
            . 'bzw. Clearingstelle — Kichel erfindet keine Prozentsätze. '
            . 'Rechtsgrundlagen SGB IV/V liegen im Normen-Index. Orientierungshilfe, keine Rechtsberatung.',
        'norm_label' => 'SGB IV / SGB V (Verfahren; Sätze extern prüfen)',
        'href' => '/app?page=kontakte',
        'action_label' => 'Kontakte / Mitarbeiter öffnen',
    ],
];
