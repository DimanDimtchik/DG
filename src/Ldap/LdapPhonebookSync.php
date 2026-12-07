<?php
declare(strict_types=1);

/**
 * LDAP Telefonbuch-Vollsync (LT6).
 *
 * Orchestriert Contact → LdapPhonebookWriter für alle Kontakte + Orphan-Cleanup.
 * CLI: bin/ldap-phonebook-sync.php (--dry-run Default / --apply).
 *
 * @see docs/LDAP-PHASE2-REST-PLAN.md
 * @see docs/LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md
 */
final class LdapPhonebookSync
{
    /**
     * Vollsync über übergebene Kontakte (CLI lädt aus DB; Selftest ohne DB).
     *
     * @param list<Contact> $contacts
     * @param array<string, mixed> $config ldap-phonebook.local.php (oder Example)
     * @return array{
     *   dry_run: bool,
     *   enabled: bool,
     *   host: string,
     *   base_dn: string,
     *   totals: array{
     *     contacts: int,
     *     upsert: int,
     *     delete: int,
     *     applied: int,
     *     skipped: int,
     *     failed: int
     *   },
     *   items: list<array<string, mixed>>,
     *   orphans: array<string, mixed>
     * }
     */
    public static function run(array $contacts, array $config, bool $dryRun = true): array
    {
        $baseDn = trim((string) ($config['base_dn'] ?? ''));
        if ($baseDn === '') {
            throw new InvalidArgumentException('base_dn must not be empty');
        }

        $totals = [
            'contacts' => 0,
            'upsert' => 0,
            'delete' => 0,
            'applied' => 0,
            'skipped' => 0,
            'failed' => 0,
        ];
        $items = [];
        $keepIds = [];

        foreach ($contacts as $contact) {
            if (!$contact instanceof Contact) {
                throw new InvalidArgumentException('contacts must be list of Contact');
            }

            $totals['contacts']++;
            $result = LdapPhonebookWriter::sync($contact, $config, $dryRun, false);
            $action = (string) ($result['action'] ?? '');
            if ($action === LdapPhonebookWriter::ACTION_UPSERT) {
                $totals['upsert']++;
                $keepIds[] = $contact->id;
            } elseif ($action === LdapPhonebookWriter::ACTION_DELETE) {
                $totals['delete']++;
            }

            if (!empty($result['applied'])) {
                $totals['applied']++;
            }
            if (!empty($result['skipped'])) {
                $totals['skipped']++;
            }
            $reason = (string) ($result['reason'] ?? '');
            if (in_array($reason, ['connect_failed', 'apply_failed'], true)
                || (!empty($result['error']) && empty($result['applied']) && empty($result['skipped']))
            ) {
                $totals['failed']++;
            }

            $items[] = self::summarizeItem($contact, $result);
        }

        $orphans = LdapPhonebookWriter::purgeOrphans($config, $keepIds, $dryRun);

        return [
            'dry_run' => $dryRun,
            'enabled' => LdapPhonebookWriter::isEnabled($config),
            'host' => trim((string) ($config['host'] ?? '')),
            'base_dn' => $baseDn,
            'totals' => $totals,
            'items' => $items,
            'orphans' => $orphans,
        ];
    }

    /**
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    private static function summarizeItem(Contact $contact, array $result): array
    {
        $row = [
            'contact_id' => $contact->id,
            'action' => (string) ($result['action'] ?? ''),
            'dn' => (string) ($result['dn'] ?? ''),
            'applied' => !empty($result['applied']),
            'skipped' => !empty($result['skipped']),
            'reason' => (string) ($result['reason'] ?? ''),
        ];
        if (!empty($result['error'])) {
            $row['error'] = (string) $result['error'];
        }

        return $row;
    }
}
