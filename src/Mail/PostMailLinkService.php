<?php

declare(strict_types=1);

/**
 * CRM-Verknüpfung Post ↔ Kontakt / Beleg (P5) inkl. Audit für Prüfbarkeit.
 */
final class PostMailLinkService
{
    /**
     * @param array<string, mixed> $message
     */
    public static function assertAccessible(User $actor, array $message): void
    {
        $mailboxId = (int) ($message['mailbox_id'] ?? 0);
        if ($mailboxId < 1 || !MailboxRepository::userCanAccess($actor, $mailboxId)) {
            throw new RuntimeException('Kein Zugriff auf diese Nachricht.');
        }
    }

    /**
     * @param array<string, mixed> $message
     */
    public static function suggestContactId(array $message): ?int
    {
        $linked = (int) ($message['contact_id'] ?? 0);
        if ($linked > 0) {
            return null;
        }
        $email = self::partyEmail($message);
        if ($email === '') {
            return null;
        }

        return MailLogRepository::guessContactId($email);
    }

    /**
     * @param array<string, mixed> $message
     * @return array{
     *   contact: ?Contact,
     *   suggested: ?Contact,
     *   voucher: ?array<string, mixed>,
     *   party_email: string,
     *   party_name: string
     * }
     */
    public static function contextForMessage(array $message): array
    {
        $contactId = (int) ($message['contact_id'] ?? 0);
        $contact = $contactId > 0 ? ContactRepository::findById($contactId) : null;
        $suggestedId = self::suggestContactId($message);
        $suggested = $suggestedId !== null ? ContactRepository::findById($suggestedId) : null;
        $voucherId = (int) ($message['voucher_id'] ?? 0);
        $voucher = null;
        if ($voucherId > 0 && class_exists('VoucherRepository')) {
            $voucher = VoucherRepository::findById($voucherId);
        }

        return [
            'contact' => $contact,
            'suggested' => $suggested,
            'voucher' => $voucher,
            'party_email' => self::partyEmail($message),
            'party_name' => self::partyName($message),
        ];
    }

    /**
     * Name und E-Mail der Gegenpartei für Vorbefüllung.
     *
     * @param array<string, mixed> $message
     * @return array{email: string, name: string}
     */
    public static function partyPrefill(array $message): array
    {
        $draft = self::customerDraftFromMessage($message);

        return [
            'email' => $draft['email'] !== '' ? $draft['email'] : self::partyEmail($message),
            'name' => $draft['name'] !== '' ? $draft['name'] : self::partyName($message),
        ];
    }

    /**
     * Kundendaten aus der gelesenen Mail. Fehlende Felder bleiben leer.
     *
     * @param array<string, mixed> $message
     * @return array{
     *   name: string,
     *   email: string,
     *   phone: string,
     *   address: string,
     *   street: string,
     *   postal: string,
     *   city: string,
     *   message: string
     * }
     */
    public static function customerDraftFromMessage(array $message): array
    {
        $bodies = self::messageBodies($message);
        $fields = self::labeledFields($bodies['html'], $bodies['text']);
        $email = EmailNormalizer::normalize($fields['email']);
        if ($email === '' || !EmailNormalizer::isValidSyntax($email)) {
            $email = self::replyToEmail($message);
        }
        if ($email !== '' && !EmailNormalizer::isValidSyntax($email)) {
            $email = '';
        }

        $address = $fields['address'];
        $street = $fields['street'];
        $postal = $fields['postal'];
        $city = $fields['city'];
        if ($street === '' && $postal === '' && $city === '' && $address !== '') {
            $split = self::splitAddress($address);
            $street = $split['street'];
            $postal = $split['postal'];
            $city = $split['city'];
        } elseif ($address === '') {
            $address = trim($street . ($postal !== '' || $city !== '' ? ', ' . trim($postal . ' ' . $city) : ''));
        }

        $note = $fields['message'];
        if ($note === '' && $fields['labeled'] === false) {
            $note = trim($bodies['text'] !== '' ? $bodies['text'] : trim(html_entity_decode(strip_tags($bodies['html']), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        }

        return [
            'name' => $fields['name'],
            'email' => $email,
            'phone' => $fields['phone'],
            'address' => $address,
            'street' => $street !== '' ? $street : $address,
            'postal' => $postal,
            'city' => $city,
            'message' => $note,
        ];
    }

    /**
     * @return array{first_name: string, last_name: string, display_name: string}
     */
    public static function splitPersonName(string $name): array
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        if ($name === '') {
            return ['first_name' => '', 'last_name' => '', 'display_name' => ''];
        }
        $parts = explode(' ', $name);
        if (count($parts) === 1) {
            return ['first_name' => '', 'last_name' => '', 'display_name' => $name];
        }
        $first = (string) array_shift($parts);

        return [
            'first_name' => $first,
            'last_name' => implode(' ', $parts),
            'display_name' => $name,
        ];
    }

    /**
     * Neuen Kunden-Kontakt aus der Mail anlegen oder bestehenden E-Mail-Treffer verknüpfen.
     *
     * @param array{name?: string, email?: string} $input
     * @return array{contact_id: int, created: bool}
     */
    public static function createAndLinkContact(User $actor, int $mailId, array $input): array
    {
        if (!ContactAccessResolver::canEditContact($actor)) {
            throw new RuntimeException('Keine Berechtigung zum Anlegen von Kontakten.');
        }

        $message = self::loadMail($actor, $mailId);
        if ((int) ($message['contact_id'] ?? 0) > 0) {
            throw new InvalidArgumentException('Nachricht ist bereits mit einem Kontakt verknüpft.');
        }

        $draft = self::customerDraftFromMessage($message);
        $email = EmailNormalizer::normalize((string) ($input['email'] ?? ''));
        if ($email === '') {
            $email = $draft['email'] !== '' ? $draft['email'] : self::partyEmail($message);
        }
        if ($email !== '' && !EmailNormalizer::isValidSyntax($email)) {
            throw new InvalidArgumentException('E-Mail-Adresse ist ungültig.');
        }

        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            $name = $draft['name'] !== '' ? $draft['name'] : self::partyName($message);
        }
        if ($name === '' && $email !== '') {
            $name = (string) strstr($email, '@', true);
            if ($name === '') {
                $name = $email;
            }
        }
        if ($name === '' && $email === '') {
            throw new InvalidArgumentException('Bitte Name oder E-Mail angeben.');
        }

        if ($email !== '') {
            $existingId = MailLogRepository::guessContactId($email);
            if ($existingId !== null) {
                self::fillEmptyCustomerFields($existingId, $draft, $name);
                ContactMailFileStorage::copyFromMail($actor, $existingId, $mailId);
                self::linkContact($actor, $mailId, $existingId);

                return ['contact_id' => $existingId, 'created' => false];
            }
        }

        $parts = self::splitPersonName($name);
        $loginBase = $email !== '' ? $email : $name;
        $login = InstallCsvHelper::uniqueLogin(
            $loginBase,
            static fn (string $candidate): bool => ContactRepository::loginExists($candidate)
        );

        $contactId = ContactRepository::save([
            'login' => $login,
            'first_name' => $parts['first_name'],
            'last_name' => $parts['last_name'],
            'display_name' => $parts['display_name'],
            'email' => $email,
            'phone_1' => $draft['phone'],
            'contact_role' => 'dg_kunde',
            'address1_street' => mb_substr($draft['street'], 0, 191),
            'address1_postal' => mb_substr($draft['postal'], 0, 20),
            'address1_city' => mb_substr($draft['city'], 0, 100),
            'address1_country' => 'DE',
            'contact_note' => $draft['message'],
        ]);

        self::audit($actor, 'mail_create_contact', [
            'mail_log_id' => $mailId,
            'contact_id' => $contactId,
            'email' => $email,
        ]);
        ContactMailFileStorage::copyFromMail($actor, $contactId, $mailId);
        self::linkContact($actor, $mailId, $contactId);

        return ['contact_id' => $contactId, 'created' => true];
    }

    /**
     * Kundendaten aus der Formular-Einsendung. Fehlende Felder bleiben leer.
     *
     * @param array<string, mixed> $submission
     * @return array{
     *   name: string,
     *   email: string,
     *   phone: string,
     *   address: string,
     *   street: string,
     *   postal: string,
     *   city: string,
     *   message: string
     * }
     */
    public static function customerDraftFromSubmission(array $submission): array
    {
        $out = [
            'name' => '',
            'email' => '',
            'phone' => '',
            'address' => '',
            'street' => '',
            'postal' => '',
            'city' => '',
            'message' => '',
        ];
        foreach ((array) ($submission['payload'] ?? []) as $fieldName => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $value = $entry['value'] ?? '';
            if (is_array($value)) {
                $value = implode(', ', array_map('strval', $value));
            }
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            $type = (string) ($entry['type'] ?? '');
            if ($type === 'file' || $type === 'consent' || $type === 'checkbox') {
                continue;
            }
            $key = self::fieldKey((string) ($entry['label'] ?? ''));
            if ($key === null && is_string($fieldName)) {
                $key = self::fieldKey($fieldName);
            }
            if ($key === null && $type === 'email') {
                $key = 'email';
            }
            if ($key === null || $out[$key] !== '') {
                continue;
            }
            $out[$key] = $value;
        }

        $email = EmailNormalizer::normalize($out['email']);
        $out['email'] = ($email !== '' && EmailNormalizer::isValidSyntax($email)) ? $email : '';

        if ($out['street'] === '' && $out['postal'] === '' && $out['city'] === '' && $out['address'] !== '') {
            $split = self::splitAddress($out['address']);
            $out['street'] = $split['street'];
            $out['postal'] = $split['postal'];
            $out['city'] = $split['city'];
        } elseif ($out['address'] === '') {
            $out['address'] = trim($out['street'] . ($out['postal'] !== '' || $out['city'] !== '' ? ', ' . trim($out['postal'] . ' ' . $out['city']) : ''));
        }
        if ($out['street'] === '' && $out['address'] !== '') {
            $out['street'] = $out['address'];
        }

        return $out;
    }

    /**
     * Kunden aus der Einsendung anlegen oder vorhandenen E-Mail-Treffer verknüpfen.
     * Felder und Dateien kommen aus der Einsendung. Das Original bleibt dort.
     *
     * @param array{name?: string, email?: string} $input
     * @return array{contact_id: int, created: bool}
     */
    public static function createAndLinkFromSubmission(User $actor, int $submissionId, array $input = []): array
    {
        if (!ContactAccessResolver::canEditContact($actor)) {
            throw new RuntimeException('Keine Berechtigung zum Anlegen von Kontakten.');
        }

        $submission = WebsiteFormSubmissionRepository::find($submissionId);
        if ($submission === null) {
            throw new InvalidArgumentException('Einsendung nicht gefunden.');
        }
        $linkedId = (int) ($submission['contact_id'] ?? 0);
        if ($linkedId > 0 && ContactRepository::findById($linkedId) !== null) {
            throw new InvalidArgumentException('Einsendung ist bereits mit einem Kunden verknüpft.');
        }

        $draft = self::customerDraftFromSubmission($submission);
        $email = EmailNormalizer::normalize((string) ($input['email'] ?? ''));
        if ($email === '') {
            $email = $draft['email'];
        }
        if ($email !== '' && !EmailNormalizer::isValidSyntax($email)) {
            throw new InvalidArgumentException('E-Mail-Adresse ist ungültig.');
        }

        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            $name = $draft['name'];
        }
        if ($name === '' && $email !== '') {
            $name = (string) strstr($email, '@', true);
            if ($name === '') {
                $name = $email;
            }
        }
        if ($name === '' && $email === '') {
            throw new InvalidArgumentException('Bitte Name oder E-Mail angeben.');
        }

        if ($email !== '') {
            $existingId = MailLogRepository::guessContactId($email);
            if ($existingId !== null) {
                self::fillEmptyCustomerFields($existingId, $draft, $name);
                ContactMailFileStorage::copyFromSubmission($actor, $existingId, $submissionId);
                WebsiteFormSubmissionRepository::setContactId($submissionId, $existingId);
                self::audit($actor, 'form_link_contact', [
                    'submission_id' => $submissionId,
                    'contact_id' => $existingId,
                    'email' => $email,
                ]);

                return ['contact_id' => $existingId, 'created' => false];
            }
        }

        $parts = self::splitPersonName($name);
        $loginBase = $email !== '' ? $email : $name;
        $login = InstallCsvHelper::uniqueLogin(
            $loginBase,
            static fn (string $candidate): bool => ContactRepository::loginExists($candidate)
        );

        $contactId = ContactRepository::save([
            'login' => $login,
            'first_name' => $parts['first_name'],
            'last_name' => $parts['last_name'],
            'display_name' => $parts['display_name'],
            'email' => $email,
            'phone_1' => $draft['phone'],
            'contact_role' => 'dg_kunde',
            'address1_street' => mb_substr($draft['street'], 0, 191),
            'address1_postal' => mb_substr($draft['postal'], 0, 20),
            'address1_city' => mb_substr($draft['city'], 0, 100),
            'address1_country' => 'DE',
            'contact_note' => $draft['message'],
        ]);

        ContactMailFileStorage::copyFromSubmission($actor, $contactId, $submissionId);
        WebsiteFormSubmissionRepository::setContactId($submissionId, $contactId);
        self::audit($actor, 'form_create_contact', [
            'submission_id' => $submissionId,
            'contact_id' => $contactId,
            'email' => $email,
        ]);

        return ['contact_id' => $contactId, 'created' => true];
    }

    public static function linkContact(User $actor, int $mailId, int $contactId): void
    {
        $message = self::loadMail($actor, $mailId);
        $contact = ContactRepository::findById($contactId);
        if ($contact === null) {
            throw new InvalidArgumentException('Kontakt nicht gefunden.');
        }
        MailLogRepository::setContactId($mailId, $contactId);
        self::audit($actor, 'mail_link_contact', [
            'mail_log_id' => $mailId,
            'contact_id' => $contactId,
            'previous_contact_id' => (int) ($message['contact_id'] ?? 0) ?: null,
        ]);
    }

    public static function unlinkContact(User $actor, int $mailId): void
    {
        $message = self::loadMail($actor, $mailId);
        MailLogRepository::setContactId($mailId, null);
        self::audit($actor, 'mail_unlink_contact', [
            'mail_log_id' => $mailId,
            'previous_contact_id' => (int) ($message['contact_id'] ?? 0) ?: null,
        ]);
    }

    public static function linkVoucher(User $actor, int $mailId, string $voucherRef): void
    {
        $message = self::loadMail($actor, $mailId);
        if (!MenuRegistry::canAccess($actor, 'buchhaltung-beleg-form') && !MenuRegistry::canAccess($actor, 'buchhaltung-belege')) {
            throw new RuntimeException('Keine Berechtigung für Belege.');
        }
        $voucher = self::findVoucherByRef($voucherRef);
        if ($voucher === null) {
            throw new InvalidArgumentException('Beleg nicht gefunden (ID oder Belegnummer).');
        }
        $voucherId = (int) ($voucher['id'] ?? 0);
        MailLogRepository::setVoucherId($mailId, $voucherId);
        self::audit($actor, 'mail_link_voucher', [
            'mail_log_id' => $mailId,
            'voucher_id' => $voucherId,
            'invoice_number' => (string) ($voucher['invoice_number'] ?? ''),
            'previous_voucher_id' => (int) ($message['voucher_id'] ?? 0) ?: null,
        ]);
    }

    public static function unlinkVoucher(User $actor, int $mailId): void
    {
        $message = self::loadMail($actor, $mailId);
        if (!MenuRegistry::canAccess($actor, 'buchhaltung-beleg-form') && !MenuRegistry::canAccess($actor, 'buchhaltung-belege')) {
            throw new RuntimeException('Keine Berechtigung für Belege.');
        }
        MailLogRepository::setVoucherId($mailId, null);
        self::audit($actor, 'mail_unlink_voucher', [
            'mail_log_id' => $mailId,
            'previous_voucher_id' => (int) ($message['voucher_id'] ?? 0) ?: null,
        ]);
    }

    /**
     * Kontakt aus ID, E-Mail oder eindeutigem Namens-/Firmen-Treffer auflösen.
     */
    public static function resolveContactRef(string $ref, ?User $viewer = null): ?Contact
    {
        $ref = trim($ref);
        if ($ref === '') {
            return null;
        }
        if (ctype_digit($ref)) {
            return ContactRepository::findById((int) $ref);
        }
        $email = EmailNormalizer::normalize($ref);
        if ($email !== '' && EmailNormalizer::isValidSyntax($email)) {
            $id = MailLogRepository::guessContactId($email);

            return $id !== null ? ContactRepository::findById($id) : ContactRepository::findByEmailMatch($email);
        }

        // Name / Firma: nur bei genau einem Treffer automatisch verknüpfen.
        $hits = ContactRepository::searchPicker($ref, 5, $viewer);
        if (count($hits) === 1) {
            return $hits[0];
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findVoucherByRef(string $ref): ?array
    {
        $ref = trim($ref);
        if ($ref === '' || !Database::isConfigured()) {
            return null;
        }
        if (ctype_digit($ref)) {
            return VoucherRepository::findById((int) $ref);
        }
        $stmt = Database::pdo()->prepare(
            'SELECT id FROM dg_vouchers WHERE invoice_number = :n ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(['n' => mb_substr($ref, 0, 100)]);
        $id = (int) ($stmt->fetchColumn() ?: 0);

        return $id > 0 ? VoucherRepository::findById($id) : null;
    }

    /**
     * @param array<string, mixed> $message
     */
    public static function recordOpen(User $actor, array $message): void
    {
        $id = (int) ($message['id'] ?? 0);
        if ($id < 1) {
            return;
        }
        self::audit($actor, 'mail_open', [
            'mail_log_id' => $id,
            'mailbox_id' => (int) ($message['mailbox_id'] ?? 0),
            'direction' => (string) ($message['direction'] ?? ''),
            'subject' => mb_substr((string) ($message['subject'] ?? ''), 0, 200),
            'contact_id' => (int) ($message['contact_id'] ?? 0) ?: null,
            'voucher_id' => (int) ($message['voucher_id'] ?? 0) ?: null,
        ]);
    }

    /**
     * Leere Kundenfelder dürfen ergänzt werden. Gefüllte Felder bleiben.
     *
     * @param array{
     *   name: string,
     *   email: string,
     *   phone: string,
     *   address: string,
     *   street: string,
     *   postal: string,
     *   city: string,
     *   message: string
     * } $draft
     */
    private static function fillEmptyCustomerFields(int $contactId, array $draft, string $name): void
    {
        $contact = ContactRepository::findById($contactId);
        if ($contact === null) {
            return;
        }

        $sets = [];
        $params = ['id' => $contactId];
        if (trim($contact->displayName) === '' && $name !== '') {
            $parts = self::splitPersonName($name);
            $sets[] = 'display_name = :display_name';
            $sets[] = 'first_name = :first_name';
            $sets[] = 'last_name = :last_name';
            $params['display_name'] = $parts['display_name'];
            $params['first_name'] = $parts['first_name'];
            $params['last_name'] = $parts['last_name'];
        }
        if (trim($contact->phone1) === '' && $draft['phone'] !== '') {
            $sets[] = 'phone_1 = :phone_1';
            $params['phone_1'] = mb_substr(PhoneNormalizer::normalize($draft['phone']), 0, 50);
        }
        if (trim($contact->address1Street) === '' && $draft['street'] !== '') {
            $sets[] = 'address1_street = :address1_street';
            $params['address1_street'] = mb_substr($draft['street'], 0, 191);
        }
        if (trim($contact->address1Postal) === '' && $draft['postal'] !== '') {
            $sets[] = 'address1_postal = :address1_postal';
            $params['address1_postal'] = mb_substr($draft['postal'], 0, 20);
        }
        if (trim($contact->address1City) === '' && $draft['city'] !== '') {
            $sets[] = 'address1_city = :address1_city';
            $params['address1_city'] = mb_substr($draft['city'], 0, 100);
        }
        if (trim($contact->contactNote) === '' && $draft['message'] !== '') {
            $sets[] = 'contact_note = :contact_note';
            $params['contact_note'] = $draft['message'];
        }
        if ($sets === []) {
            return;
        }

        Database::pdo()->prepare(
            'UPDATE dg_contacts SET ' . implode(', ', $sets) . ' WHERE id = :id'
        )->execute($params);
    }

    /**
     * @param array<string, mixed> $message
     * @return array{html: string, text: string}
     */
    private static function messageBodies(array $message): array
    {
        $html = trim((string) ($message['body_html'] ?? ''));
        $text = trim((string) ($message['body_text'] ?? ''));
        if ($html === '' && $text === '') {
            $message = MailInboundArchive::ensure($message);
            $html = trim((string) ($message['body_html'] ?? ''));
            $text = trim((string) ($message['body_text'] ?? ''));
        }
        $path = trim((string) ($message['storage_path'] ?? ''));
        if (($html === '' || $text === '') && $path !== '' && class_exists('MailArchiveStorage') && class_exists('MailMimeReader')) {
            try {
                $parsed = MailMimeReader::parseFile(MailArchiveStorage::absolutePath($path));
                if ($html === '') {
                    $html = trim((string) ($parsed['html'] ?? ''));
                }
                if ($text === '') {
                    $text = trim((string) ($parsed['text'] ?? ''));
                }
            } catch (Throwable) {
                // Archiv optional — Vorschau bleibt Fallback
            }
        }
        if ($html === '' && $text === '') {
            $preview = trim((string) ($message['body_preview'] ?? ''));
            if (str_contains($preview, '<')) {
                $html = $preview;
            } else {
                $text = $preview;
            }
        }
        if ($text === '' && $html !== '') {
            $text = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        return ['html' => $html, 'text' => $text];
    }

    /**
     * @return array{
     *   name: string,
     *   email: string,
     *   phone: string,
     *   address: string,
     *   street: string,
     *   postal: string,
     *   city: string,
     *   message: string,
     *   labeled: bool
     * }
     */
    private static function labeledFields(string $html, string $text): array
    {
        $pairs = [];
        if ($html !== '' && preg_match_all('/<th\b[^>]*>(.*?)<\/th>\s*<td\b[^>]*>(.*?)<\/td>/is', $html, $rows, PREG_SET_ORDER)) {
            foreach ($rows as $row) {
                $pairs[] = [self::plainCell((string) $row[1]), self::plainCell((string) $row[2])];
            }
        }
        if ($pairs === [] && $text !== '') {
            foreach (preg_split("/\r\n|\n|\r/", $text) ?: [] as $line) {
                if (preg_match('/^\s*([^:]{2,40})\s*:\s*(.+)\s*$/u', $line, $match) === 1) {
                    $pairs[] = [trim($match[1]), trim($match[2])];
                }
            }
        }

        $out = [
            'name' => '',
            'email' => '',
            'phone' => '',
            'address' => '',
            'street' => '',
            'postal' => '',
            'city' => '',
            'message' => '',
            'labeled' => false,
        ];
        foreach ($pairs as [$label, $value]) {
            $key = self::fieldKey($label);
            if ($key === null || $value === '') {
                continue;
            }
            $out['labeled'] = true;
            if ($out[$key] === '') {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    private static function plainCell(string $html): string
    {
        $html = preg_replace('/<br\s*\/?>/i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/[ \t]+/u", ' ', $text) ?? $text);
    }

    private static function fieldKey(string $label): ?string
    {
        $label = mb_strtolower(trim($label));
        $label = str_replace(['*', ':'], '', $label);
        $label = trim($label);
        $map = [
            'name' => 'name',
            'ihr name' => 'name',
            'vorname und nachname' => 'name',
            'e-mail' => 'email',
            'email' => 'email',
            'e mail' => 'email',
            'mail' => 'email',
            'telefon' => 'phone',
            'telefonnummer' => 'phone',
            'tel' => 'phone',
            'phone' => 'phone',
            'mobil' => 'phone',
            'handy' => 'phone',
            'anschrift' => 'address',
            'adresse' => 'address',
            'address' => 'address',
            'straße' => 'street',
            'strasse' => 'street',
            'street' => 'street',
            'plz' => 'postal',
            'postleitzahl' => 'postal',
            'ort' => 'city',
            'stadt' => 'city',
            'city' => 'city',
            'nachricht' => 'message',
            'mitteilung' => 'message',
            'anliegen' => 'message',
            'message' => 'message',
            'bemerkung' => 'message',
        ];

        return $map[$label] ?? null;
    }

    /**
     * @return array{street: string, postal: string, city: string}
     */
    private static function splitAddress(string $address): array
    {
        $address = trim(preg_replace('/\s+/u', ' ', str_replace(["\r", "\n"], ', ', $address)) ?? $address);
        if (preg_match('/^(.+?)[,\s]+(\d{4,5})\s+(.+)$/u', $address, $match) === 1) {
            return [
                'street' => trim($match[1], " \t,"),
                'postal' => $match[2],
                'city' => trim($match[3]),
            ];
        }

        return ['street' => $address, 'postal' => '', 'city' => ''];
    }

    /**
     * @param array<string, mixed> $message
     */
    private static function replyToEmail(array $message): string
    {
        $direct = EmailNormalizer::normalize((string) ($message['reply_to'] ?? ''));
        if ($direct !== '' && EmailNormalizer::isValidSyntax($direct)) {
            return $direct;
        }
        $path = trim((string) ($message['storage_path'] ?? ''));
        if ($path === '') {
            $message = MailInboundArchive::ensure($message);
            $path = trim((string) ($message['storage_path'] ?? ''));
        }
        if ($path === '' || !class_exists('MailArchiveStorage')) {
            return '';
        }
        try {
            $raw = (string) file_get_contents(MailArchiveStorage::absolutePath($path));
        } catch (Throwable) {
            return '';
        }
        $header = strstr($raw, "\r\n\r\n", true);
        if ($header === false) {
            $header = strstr($raw, "\n\n", true);
        }
        if (!is_string($header) || preg_match('/^Reply-To:\s*(.+)$/mi', $header, $match) !== 1) {
            return '';
        }
        $value = trim($match[1]);
        if (preg_match('/<([^>]+)>/', $value, $emailMatch) === 1) {
            $value = $emailMatch[1];
        }
        $email = EmailNormalizer::normalize($value);

        return EmailNormalizer::isValidSyntax($email) ? $email : '';
    }

    /**
     * @return array<string, mixed>
     */
    private static function loadMail(User $actor, int $mailId): array
    {
        if ($mailId < 1) {
            throw new InvalidArgumentException('Nachricht ungültig.');
        }
        $message = MailLogRepository::findById($mailId);
        if ($message === null) {
            throw new InvalidArgumentException('Nachricht nicht gefunden.');
        }
        self::assertAccessible($actor, $message);

        return MailInboundArchive::ensure($message);
    }

    /**
     * @param array<string, mixed> $message
     */
    private static function partyEmail(array $message): string
    {
        if (($message['direction'] ?? '') === 'out') {
            $to = $message['to_addresses'] ?? [];
            if (is_string($to)) {
                $decoded = json_decode($to, true);
                $to = is_array($decoded) ? $decoded : [];
            }
            if (is_array($to) && $to !== []) {
                return EmailNormalizer::normalize((string) $to[0]);
            }
        }

        return EmailNormalizer::normalize((string) ($message['from_address'] ?? ''));
    }

    /**
     * @param array<string, mixed> $message
     */
    private static function partyName(array $message): string
    {
        if (($message['direction'] ?? '') === 'out') {
            return '';
        }
        $name = trim((string) ($message['from_name'] ?? ''));
        $email = self::partyEmail($message);
        if ($name === '' || ($email !== '' && strcasecmp($name, $email) === 0)) {
            return '';
        }

        return $name;
    }

    /**
     * @param array<string, mixed> $details
     */
    private static function audit(User $actor, string $action, array $details): void
    {
        AuditLog::record($action, $actor->id, json_encode($details, JSON_UNESCAPED_UNICODE));
    }
}
