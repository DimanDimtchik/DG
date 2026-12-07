<?php
declare(strict_types=1);

/**
 * LDAP Telefonbuch — lokale Server-Konfiguration (nicht ins Git committen).
 *
 * Kopie: cp config/ldap-phonebook.local.example.php config/ldap-phonebook.local.php
 *
 * Nur Telefonbuch (CRM-Kontakte → ou=phonebook). Nicht Auth-ldap.local.php missbrauchen.
 * CRM-Login bleibt lokal. Live-Write bei enabled=true (Hook LT5; CLI LT6 ✅; Ops LT7 ✅; Freigabe LT8).
 *
 * @see docs/LDAP-PHASE2-REST-PLAN.md
 * @see docs/LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md
 * @see docs/LDAP-INTEGRATION.md
 */
return [
    // Ops LT7: ou=phonebook + Writer-Bind bereit — Freigabe enabled=true erst mit LT8:
    'enabled' => false,

    'host' => 'ldap.example.internal',
    'port' => 389,
    'use_tls' => true,
    'use_ssl' => false,
    'timeout_seconds' => 5,

    // Schreib-Account für Upsert/Delete unter ou=phonebook (Passwort nur hier, nie Git)
    'bind_dn' => 'cn=crm-phonebook-writer,ou=services,dc=example,dc=local',
    'bind_password' => '',

    // Basis-DN ohne ou=phonebook — Mapper hängt ou=phonebook,{base_dn} an
    'base_dn' => 'dc=example,dc=local',
];
