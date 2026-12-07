<?php
declare(strict_types=1);

/**
 * Kontakt → LDAP Telefonbuch Hook (LT5).
 *
 * Nach Speichern/Löschen: Upsert oder Delete über LdapPhonebookWriter.
 * Nie Exception nach außen — Kontakt-DB bleibt führend.
 *
 * @see docs/LDAP-PHASE2-REST-PLAN.md
 * @see docs/LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md
 */
final class LdapPhonebookContactHook
{
    /**
     * Nach erfolgreichem ContactRepository::save.
     *
     * @return array<string, mixed>
     */
    public static function afterSave(Contact $contact): array
    {
        return self::run(static fn (): array => LdapPhonebookWriter::syncContact($contact, false));
    }

    /**
     * Nach erfolgreichem ContactRepository::delete (Contact-Snapshot vor dem Delete).
     *
     * @return array<string, mixed>
     */
    public static function afterDelete(Contact $contact): array
    {
        return self::run(static fn (): array => LdapPhonebookWriter::syncContact($contact, true));
    }

    /**
     * @param callable(): array<string, mixed> $operation
     * @return array<string, mixed>
     */
    private static function run(callable $operation): array
    {
        try {
            $result = $operation();
            if (!empty($result['error']) && empty($result['applied'])) {
                self::logFailure((string) $result['error'], (string) ($result['reason'] ?? ''));
            }

            return $result;
        } catch (Throwable $e) {
            self::logFailure($e->getMessage(), 'exception');

            return [
                'applied' => false,
                'skipped' => false,
                'reason' => 'exception',
                'error' => $e->getMessage(),
                'dry_run' => true,
            ];
        }
    }

    private static function logFailure(string $message, string $reason): void
    {
        // Keine Bind-Passwörter / DNs mit Secrets — nur Kurzgrund
        $safe = preg_replace('/\s+/', ' ', trim($message)) ?? $message;
        if (strlen($safe) > 200) {
            $safe = substr($safe, 0, 200) . '…';
        }
        error_log('LDAP phonebook hook failed (' . $reason . '): ' . $safe);
    }
}
