<?php
declare(strict_types=1);

/**
 * Registrierte CRM-App-Seiten (Metadaten; Routing bleibt in index.php).
 * Wird von index.php einmal eingebunden.
 */
CrmPageRegistry::register('artikel-leistungen', [
    'title' => 'Artikel & Leistungen',
    'module' => 'artikel-leistungen',
]);

CrmPageRegistry::register('kontakte', [
    'title' => 'Kontakte',
    'module' => 'kontakte',
]);

CrmPageRegistry::register('auftraege', [
    'title' => 'Aufträge',
    'module' => 'auftragsbearbeitung',
]);

CrmPageRegistry::register('auftrag', [
    'title' => 'Auftrag',
    'module' => 'auftragsbearbeitung',
]);

CrmPageRegistry::register('auftraege-board', [
    'title' => 'Board',
    'module' => 'auftragsbearbeitung',
]);

CrmPageRegistry::register('auftraege-auswertung', [
    'title' => 'Auswertung',
    'module' => 'auftragsbearbeitung',
]);

CrmPageRegistry::register('auftraege-pipeline', [
    'title' => 'Angebote',
    'module' => 'auftragsbearbeitung',
]);

CrmPageRegistry::register('auftraege-zeitplan', [
    'title' => 'Zeitplan',
    'module' => 'auftragsbearbeitung',
]);

CrmPageRegistry::register('terminkalender', [
    'title' => 'Terminkalender',
    'module' => 'terminkalender',
]);

CrmPageRegistry::register('bilder', [
    'title' => 'Media',
    'module' => 'bilder',
]);

CrmPageRegistry::register('gutscheine', [
    'title' => 'Gutscheine',
    'module' => 'gutscheine',
]);

CrmPageRegistry::register('hr-stellen', [
    'title' => 'Stellen',
    'module' => 'hr-stellen',
]);

CrmPageRegistry::register('hr-bewerber', [
    'title' => 'Bewerber',
    'module' => 'hr-bewerber',
]);

CrmPageRegistry::register('videos', [
    'title' => 'Social-Video',
    'module' => 'videos',
]);

CrmPageRegistry::register('dokumentenverfasser', [
    'title' => 'Dokumentenverfasser',
    'module' => 'dokumentenverfasser',
]);

CrmPageRegistry::register('post', [
    'title' => 'E-Mail-Postfächer',
    'module' => 'post',
]);

CrmPageRegistry::register('kdv-kunden', [
    'title' => 'SaaS-Kunden',
    'module' => 'kdv-kunden',
]);

CrmPageRegistry::register('lager', [
    'title' => 'Lager',
    'module' => 'lager',
]);

CrmPageRegistry::register('reklamation', [
    'title' => 'Reklamation',
    'module' => 'reklamation',
]);

CrmPageRegistry::register('rezeptur', [
    'title' => 'Rezeptur',
    'module' => 'rezeptur',
]);

CrmPageRegistry::register('website-seiten', [
    'title' => 'Website-Seiten',
    'module' => 'website',
]);

CrmPageRegistry::register('website-formulare', [
    'title' => 'Website-Formulare',
    'module' => 'website',
]);
