<?php
declare(strict_types=1);

/**
 * Auto-Subdomain für Kunden ohne eigene Domain (DS1 — Host-Stamm).
 *
 * Sync-Exclude: config/*.local.php — nur auf dem KDV-/Master-Host setzen.
 * Produktcode liest den Stamm aus dieser Datei bzw. KdvConfig (DS2+);
 * kein Firmenname und keine Kundenakte hier.
 *
 * Host-Formel: {kdv_id}.{base_domain}  z. B. 42.ganz-soft.de
 *
 * @see docs/KUNDE-SUBDOMAIN-REST-PLAN.md
 */
return [
    /** Zone-Stamm ohne führenden Punkt; Label = dezimale KDV-id */
    'base_domain' => 'ganz-soft.de',

    /**
     * Benannte Labels unter base_domain, die nie als Kunden-Host gelten
     * (numerische KDV-IDs kollidieren damit nicht; Liste für Guard/DS2).
     */
    'reserved_labels' => [
        'www',
        'dg',
        'shop',
        'kasse',
        'license-server',
        'mail',
        'smtp',
        'imap',
        'llm',
        'search',
        'agent',
        'crm-gex',
        'api',
        'wg',
    ],
];
