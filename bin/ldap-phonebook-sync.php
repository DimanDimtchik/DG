#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * LT6 — LDAP Telefonbuch Vollsync (CRM-Kontakte → ou=phonebook).
 *
 * Usage:
 *   php bin/ldap-phonebook-sync.php              # --dry-run (Default)
 *   php bin/ldap-phonebook-sync.php --dry-run
 *   php bin/ldap-phonebook-sync.php --apply      # Live nur bei enabled Config
 *   php bin/ldap-phonebook-sync.php --help
 *
 * Config: config/ldap-phonebook.local.php (nicht Auth-ldap.local.php).
 * Secrets nie auf STDOUT. CRM-Login bleibt lokal.
 *
 * @see docs/LDAP-PHASE2-REST-PLAN.md
 * @see docs/LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md
 */

$opts = getopt('', ['dry-run', 'apply', 'help', 'verbose']);
if ($opts === false) {
    fwrite(STDERR, "Invalid options.\n");
    exit(1);
}

if (isset($opts['help'])) {
    echo <<<TXT
LDAP Telefonbuch-Vollsync (LT6)

  php bin/ldap-phonebook-sync.php              Dry-Run (Default) — kein LDAP-Write
  php bin/ldap-phonebook-sync.php --dry-run    expliziter Dry-Run
  php bin/ldap-phonebook-sync.php --apply      Live-Write nur wenn Config enabled
  php bin/ldap-phonebook-sync.php --verbose    Kontaktzeilen zusätzlich ausgeben
  php bin/ldap-phonebook-sync.php --help

Config: config/ldap-phonebook.local.php (Kopie von ldap-phonebook.local.example.php).
CRM-Login bleibt lokal. Kein Auth-ldap.local.php.

TXT;
    exit(0);
}

$apply = isset($opts['apply']);
$dryRun = !$apply;
$verbose = isset($opts['verbose']);

require dirname(__DIR__) . '/bootstrap.php';

$config = LdapPhonebookWriter::localConfig();
if ($config === [] || !LdapPhonebookWriter::isConfigured($config)) {
    fwrite(STDERR, "FAIL: config/ldap-phonebook.local.php fehlt oder host/base_dn unvollständig.\n");
    fwrite(STDERR, "Hinweis: cp config/ldap-phonebook.local.example.php config/ldap-phonebook.local.php\n");
    exit(1);
}

$safe = LdapPhonebookWriter::redactConfig($config);
$mode = $dryRun ? 'dry-run' : 'apply';
echo "LDAP phonebook sync ({$mode})\n";
echo 'host=' . (string) ($safe['host'] ?? '')
    . ' base_dn=' . (string) ($safe['base_dn'] ?? '')
    . ' enabled=' . (!empty($safe['enabled']) ? 'true' : 'false')
    . "\n";

try {
    $contacts = ContactRepository::listAllForPhonebookSync();
    $result = LdapPhonebookSync::run($contacts, $config, $dryRun);
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . "\n");
    exit(1);
}

$totals = $result['totals'];
echo 'contacts=' . $totals['contacts']
    . ' upsert=' . $totals['upsert']
    . ' delete=' . $totals['delete']
    . ' applied=' . $totals['applied']
    . ' skipped=' . $totals['skipped']
    . ' failed=' . $totals['failed']
    . "\n";

$orphans = $result['orphans'];
$orphanExtra = '';
if (!empty($orphans['deleted_dns']) && is_array($orphans['deleted_dns'])) {
    $orphanExtra = ' deleted=' . count($orphans['deleted_dns']);
} elseif (isset($orphans['found'])) {
    $orphanExtra = ' found=' . (int) $orphans['found'];
}
echo 'orphans reason=' . (string) ($orphans['reason'] ?? '')
    . ' scanned=' . (!empty($orphans['scanned']) ? 'true' : 'false')
    . $orphanExtra
    . "\n";

if ($verbose) {
    foreach ($result['items'] as $item) {
        $line = '#' . ($item['contact_id'] ?? '?')
            . ' ' . ($item['action'] ?? '')
            . ' ' . ($item['reason'] ?? '')
            . ' dn=' . ($item['dn'] ?? '');
        if (!empty($item['error'])) {
            $line .= ' error=' . $item['error'];
        }
        echo $line . "\n";
    }
}

if (!$dryRun && empty($result['enabled'])) {
    fwrite(STDERR, "Hinweis: Config enabled=false — keine LDAP-Writes (No-Op).\n");
}

if ((int) $totals['failed'] > 0
    || in_array((string) ($orphans['reason'] ?? ''), ['connect_failed', 'apply_failed', 'search_failed'], true)
) {
    fwrite(STDERR, "FAIL: Sync mit Fehlern beendet.\n");
    exit(1);
}

echo "OK ldap-phonebook-sync\n";
exit(0);
