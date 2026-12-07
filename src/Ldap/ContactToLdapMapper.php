<?php
declare(strict_types=1);

/**
 * Contact → LDAP Telefonbuch-Eintrag (LT3).
 *
 * Offline-Mapper ohne Netz-Bind. Writer = LT4/LT5 · Hook = LT5 · CLI = LT6.
 *
 * @see docs/LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md
 * @see docs/LDAP-PHASE2-REST-PLAN.md
 */
final class ContactToLdapMapper
{
    /** @var list<string> */
    public const OBJECT_CLASSES = [
        'top',
        'person',
        'organizationalPerson',
        'inetOrgPerson',
    ];

    public const ACTION_UPSERT = 'upsert';
    public const ACTION_DELETE = 'delete';

    /**
     * Sync-Menge T3: mind. eine Rufnummer (phone_1 oder phone_2).
     */
    public static function isSyncEligible(Contact $contact): bool
    {
        return self::trimmedPhone($contact->phone1) !== ''
            || self::trimmedPhone($contact->phone2) !== '';
    }

    /**
     * Lebenszyklus für Writer: upsert bei Rufnummer, sonst delete (kein leerer Eintrag).
     *
     * @return self::ACTION_UPSERT|self::ACTION_DELETE
     */
    public static function syncAction(Contact $contact): string
    {
        return self::isSyncEligible($contact) ? self::ACTION_UPSERT : self::ACTION_DELETE;
    }

    /**
     * DN: employeeNumber={id},ou=phonebook,{base_dn}
     *
     * @throws InvalidArgumentException wenn base_dn leer
     */
    public static function buildDn(Contact $contact, string $baseDn): string
    {
        $base = trim($baseDn);
        if ($base === '') {
            throw new InvalidArgumentException('base_dn must not be empty');
        }

        $id = self::escapeDnValue((string) $contact->id);

        return 'employeeNumber=' . $id . ',ou=phonebook,' . $base;
    }

    /**
     * RFC 4514 DN-Attributwert escapen (ohne php-ldap-Pflicht).
     */
    public static function escapeDnValue(string $value): string
    {
        if ($value === '') {
            return $value;
        }

        if (function_exists('ldap_escape') && defined('LDAP_ESCAPE_DN')) {
            return ldap_escape($value, '', LDAP_ESCAPE_DN);
        }

        $escaped = '';
        $length = strlen($value);
        for ($i = 0; $i < $length; $i++) {
            $char = $value[$i];
            $ord = ord($char);
            $isEdgeSpace = $char === ' ' && ($i === 0 || $i === $length - 1);
            $isLeadingHash = $char === '#' && $i === 0;
            $needsEscape = $isEdgeSpace
                || $isLeadingHash
                || $ord < 32
                || str_contains(',+"\\<>;', $char);

            if ($needsEscape) {
                $escaped .= '\\' . strtoupper(sprintf('%02X', $ord));
            } else {
                $escaped .= $char;
            }
        }

        return $escaped;
    }

    /**
     * Mappt Kontakt auf DN + Attribute für Upsert.
     * null = nicht sync-fähig (Writer soll Delete am DN ausführen).
     *
     * @return array{
     *   dn: string,
     *   attributes: array<string, list<string>>
     * }|null
     */
    public static function mapForUpsert(Contact $contact, string $baseDn): ?array
    {
        if (!self::isSyncEligible($contact)) {
            return null;
        }

        $cn = self::displayNameForLdap($contact);
        $sn = self::surnameForLdap($contact);
        $attrs = [
            'objectClass' => self::OBJECT_CLASSES,
            'employeeNumber' => [(string) $contact->id],
            'cn' => [$cn],
            'sn' => [$sn],
            'displayName' => [$cn],
        ];

        $given = self::collapseSpaces(trim($contact->firstName));
        if ($given !== '') {
            $attrs['givenName'] = [$given];
        }

        [$telephone, $mobile] = self::phoneAttributes($contact);
        if ($telephone !== null) {
            $attrs['telephoneNumber'] = [$telephone];
        }
        if ($mobile !== null) {
            $attrs['mobile'] = [$mobile];
        }

        $mail = trim($contact->email);
        if ($mail !== '') {
            $attrs['mail'] = [$mail];
        }

        $org = self::collapseSpaces(trim($contact->companyName));
        if ($org !== '') {
            $attrs['o'] = [$org];
        }

        return [
            'dn' => self::buildDn($contact, $baseDn),
            'attributes' => $attrs,
        ];
    }

    /**
     * Anzeigename → cn / displayName (§5.3).
     */
    public static function displayNameForLdap(Contact $contact): string
    {
        $display = self::collapseSpaces(trim($contact->displayName));
        if ($display !== '') {
            return $display;
        }

        if ($contact->isCompany()) {
            $company = self::collapseSpaces(trim($contact->companyName));
            if ($company !== '') {
                return $company;
            }
        }

        $person = self::collapseSpaces(trim($contact->firstName . ' ' . $contact->lastName));
        if ($person !== '') {
            return $person;
        }

        $company = self::collapseSpaces(trim($contact->companyName));
        if ($company !== '') {
            return $company;
        }

        return 'Kontakt ' . $contact->id;
    }

    /**
     * sn-Pflicht (§5.4).
     */
    public static function surnameForLdap(Contact $contact): string
    {
        $last = self::collapseSpaces(trim($contact->lastName));
        if ($last !== '') {
            return $last;
        }

        if ($contact->isCompany()) {
            $company = self::collapseSpaces(trim($contact->companyName));
            if ($company !== '') {
                return $company;
            }
        }

        return '.';
    }

    /**
     * @return array{0: ?string, 1: ?string} telephoneNumber, mobile
     */
    private static function phoneAttributes(Contact $contact): array
    {
        $phone1 = self::trimmedPhone($contact->phone1);
        $phone2 = self::trimmedPhone($contact->phone2);

        if ($phone1 !== '') {
            return [$phone1, $phone2 !== '' ? $phone2 : null];
        }

        if ($phone2 !== '') {
            return [$phone2, null];
        }

        return [null, null];
    }

    private static function trimmedPhone(string $phone): string
    {
        return trim($phone);
    }

    private static function collapseSpaces(string $value): string
    {
        if ($value === '') {
            return '';
        }

        return preg_replace('/\s+/u', ' ', $value) ?? $value;
    }
}
