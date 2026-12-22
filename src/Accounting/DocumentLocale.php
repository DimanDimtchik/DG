<?php
declare(strict_types=1);

/**
 * Dokumentsprache für Kundenbelege.
 *
 * Eigenes Feld, unabhängig von der Oberflächensprache.
 * Reihenfolge neuer Belege: Wahl am Beleg, sonst Vorgänger, sonst Kontakt, sonst Instanz.
 * Nach der Ausgabe bleibt die gespeicherte Sprache. Druck, PDF und Begleitmail
 * lesen diese Sprache, unabhängig von der Oberflächensprache.
 */
final class DocumentLocale
{
    public const DEFAULT = 'de';

    public const STORE_KEY = 'document_locale';

    /** @var list<string> */
    public const SUPPORTED = ['de', 'en'];

    private static ?string $instanceOverride = null;

    public static function normalize(?string $locale): ?string
    {
        $locale = strtolower(trim((string) $locale));
        if ($locale === '' || !in_array($locale, self::SUPPORTED, true)) {
            return null;
        }

        return $locale;
    }

    public static function setInstanceLocale(?string $locale): void
    {
        self::$instanceOverride = self::normalize($locale);
    }

    public static function reset(): void
    {
        self::$instanceOverride = null;
    }

    public static function instance(): string
    {
        if (self::$instanceOverride !== null) {
            return self::$instanceOverride;
        }
        if (!class_exists('Database') || !Database::isConfigured()) {
            return self::DEFAULT;
        }

        try {
            $stored = SettingsStore::get(self::STORE_KEY, ['locale' => self::DEFAULT]);
        } catch (Throwable) {
            return self::DEFAULT;
        }

        return self::normalize(isset($stored['locale']) ? (string) $stored['locale'] : null) ?? self::DEFAULT;
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function saveInstance(array $input): void
    {
        $locale = self::normalize(isset($input['document_locale']) ? (string) $input['document_locale'] : null);
        if ($locale === null) {
            throw new InvalidArgumentException('Bitte Deutsch oder Englisch als Dokumentsprache wählen.');
        }
        if (!Database::isConfigured()) {
            throw new RuntimeException('Datenbank nicht verbunden.');
        }
        SettingsStore::set(self::STORE_KEY, ['locale' => $locale]);
        self::$instanceOverride = $locale;
    }

    /** Kontaktvorgabe, sonst Instanzstandard. Leere Vorgabe fällt durch. */
    public static function forContact(?string $contactLocale): string
    {
        return self::normalize($contactLocale) ?? self::instance();
    }

    /**
     * Sprache eines noch offenen Belegs.
     * Gesetzte Wahl bleibt. Sonst Vorgänger, Kontakt, Instanz.
     */
    public static function resolveChoice(?string $posted, ?string $parentLocale, ?string $contactLocale): string
    {
        return self::normalize($posted)
            ?? self::normalize($parentLocale)
            ?? self::forContact($contactLocale);
    }

    public static function label(string $locale): string
    {
        $locale = self::normalize($locale) ?? self::DEFAULT;
        if ($locale === 'en') {
            return UiLocale::text('crm.document_locale.en', 'Englisch');
        }

        return UiLocale::text('crm.document_locale.de', 'Deutsch');
    }

    /**
     * @return array<string, string>
     */
    public static function choices(): array
    {
        return [
            'de' => self::label('de'),
            'en' => self::label('en'),
        ];
    }

    /**
     * Ausgegeben oder bereits gesperrt: Sprache nicht mehr still ändern.
     *
     * @param array<string, mixed> $voucher
     */
    public static function isLocked(array $voucher): bool
    {
        if (!empty($voucher['document_locale_locked']) || !empty($voucher['voided_at'])) {
            return true;
        }
        $type = VoucherRepository::normalizeVoucherType((string) ($voucher['voucher_type'] ?? ''));
        if ($type !== 'income') {
            return false;
        }
        $status = VoucherDocumentStatus::sanitize((string) ($voucher['document_status'] ?? ''));

        return in_array($status, VoucherDocumentRevisionService::immutableStatuses(), true);
    }

    /**
     * Sprache beim Speichern. Gesperrte Belege behalten den gespeicherten Wert.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed>|null $existing
     */
    public static function forSave(array $data, ?array $existing, ?int $contactId, int $parentVoucherId): string
    {
        if ($existing !== null && self::isLocked($existing)) {
            return self::normalize(isset($existing['document_locale']) ? (string) $existing['document_locale'] : null)
                ?? self::DEFAULT;
        }

        $posted = isset($data['document_locale']) ? (string) $data['document_locale'] : null;
        $postedNorm = self::normalize($posted);
        if ($postedNorm !== null) {
            return $postedNorm;
        }

        if ($existing !== null) {
            $stored = self::normalize(isset($existing['document_locale']) ? (string) $existing['document_locale'] : null);
            if ($stored !== null) {
                return $stored;
            }
        }

        $parentLocale = null;
        if ($existing === null && $parentVoucherId > 0 && Database::isConfigured()) {
            $parent = VoucherRepository::findById($parentVoucherId);
            if (is_array($parent)) {
                $parentLocale = isset($parent['document_locale']) ? (string) $parent['document_locale'] : null;
            }
        }

        $contactLocale = null;
        if ($contactId !== null && $contactId > 0) {
            $contact = ContactRepository::findById($contactId);
            if ($contact !== null) {
                $contactLocale = $contact->documentLocale;
            }
        }

        return self::resolveChoice(null, $parentLocale, $contactLocale);
    }

    /** Ausgabe: gespeicherte Sprache festschreiben und sperren. */
    public static function freezeOnIssue(int $voucherId): void
    {
        if ($voucherId < 1 || !Database::isConfigured()) {
            return;
        }

        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id, voucher_type, document_kind, document_status, contact_id, parent_voucher_id,
                        document_locale, document_locale_locked, voided_at
                 FROM dg_vouchers WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $voucherId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return;
        }
        if (!is_array($row)) {
            return;
        }
        if (!empty($row['document_locale_locked'])) {
            return;
        }

        $locale = self::normalize(isset($row['document_locale']) ? (string) $row['document_locale'] : null);
        if ($locale === null) {
            $contactId = (int) ($row['contact_id'] ?? 0);
            $parentId = (int) ($row['parent_voucher_id'] ?? 0);
            $locale = self::forSave([], null, $contactId > 0 ? $contactId : null, $parentId);
        }

        try {
            $update = Database::pdo()->prepare(
                'UPDATE dg_vouchers
                 SET document_locale = :document_locale, document_locale_locked = 1
                 WHERE id = :id'
            );
            $update->execute([
                'document_locale' => $locale,
                'id' => $voucherId,
            ]);
        } catch (Throwable) {
            return;
        }
    }

    public static function contactLocaleFromId(int $contactId): string
    {
        if ($contactId < 1) {
            return '';
        }
        $contact = ContactRepository::findById($contactId);

        return $contact !== null ? (string) $contact->documentLocale : '';
    }

    /**
     * Gespeicherte Belegsprache. Fehlt sie, gilt Deutsch.
     *
     * @param array<string, mixed> $voucher
     */
    public static function ofVoucher(array $voucher): string
    {
        return self::normalize(isset($voucher['document_locale']) ? (string) $voucher['document_locale'] : null)
            ?? self::DEFAULT;
    }

    /** Katalogtext der Dokumentsprache. Fehlt er, gilt Deutsch. Der Schlüssel erscheint nicht. */
    public static function text(string $locale, string $key, string $german = ''): string
    {
        $locale = self::normalize($locale) ?? self::DEFAULT;
        $shown = UiLocale::catalogText($locale, $key);
        if ($shown !== '') {
            return $shown;
        }
        if ($locale !== self::DEFAULT) {
            $fallback = UiLocale::catalogText(self::DEFAULT, $key);
            if ($fallback !== '') {
                return $fallback;
            }
        }

        return $german;
    }

    /**
     * @param array<string, scalar|null> $vars
     */
    public static function tf(string $locale, string $key, array $vars, string $german = ''): string
    {
        $text = self::text($locale, $key, $german);
        foreach ($vars as $name => $value) {
            if (!is_string($name) || $name === '') {
                continue;
            }
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }

        return $text;
    }

    /**
     * Werkstext nur übersetzen, wenn er noch dem deutschen Standard entspricht.
     * Abweichender Instanz- oder Belegtext bleibt unverändert.
     */
    public static function factoryText(string $locale, string $stored, string $germanFactory, string $key): string
    {
        if ($stored === '' || $stored !== $germanFactory) {
            return $stored;
        }

        return self::text($locale, $key, $stored);
    }

    public static function kindLabel(string $locale, string $kind, string $voucherType = ''): string
    {
        $kind = VoucherDocumentKind::sanitize($kind);
        if ($kind !== '') {
            $german = VoucherDocumentKind::label($kind);

            return self::text($locale, 'crm.documents.kind.' . $kind, $german !== '' ? $german : 'Beleg');
        }
        if (VoucherRepository::normalizeVoucherType($voucherType) === 'credit') {
            return self::text($locale, 'crm.documents.kind.credit', 'Kundengutschrift');
        }
        $typeLabel = VoucherRepository::typeLabel($voucherType);

        return $typeLabel !== '' ? $typeLabel : self::text($locale, 'crm.documents.kind.document', 'Beleg');
    }
}
