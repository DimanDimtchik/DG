<?php
declare(strict_types=1);

/**
 * Sprache der Mobile-API.
 * Die App sendet die gewählte Sprache. Feste Meldungen folgen ihr.
 * Unbekannte Sprache und fehlende Übersetzung bleiben Deutsch.
 * Der Schlüssel erscheint nicht.
 */
final class MobileApiLocale
{
    public const DEFAULT = 'de';

    public const HEADER = 'HTTP_X_APP_LANGUAGE';

    /** @var list<string> */
    private const TEXT_KEYS = [
        'message',
        'location_hint',
        'hint',
        'status_change_block_reason',
        'error',
    ];

    private static ?string $current = null;

    private static bool $booted = false;

    public static function reset(): void
    {
        self::$current = null;
        self::$booted = false;
    }

    public static function bootFromRequest(): void
    {
        self::$current = self::fromRequest();
        self::$booted = true;
    }

    public static function use(string $language): void
    {
        self::$current = self::normalize($language) ?? self::DEFAULT;
        self::$booted = true;
    }

    public static function current(): string
    {
        if (!self::$booted) {
            self::bootFromRequest();
        }

        return self::$current ?? self::DEFAULT;
    }

    /**
     * Sprache aus der Anfrage.
     * Gesetzte App-Sprache oder `lang` gewinnt. Unbekannt bleibt Deutsch.
     * Ohne diese Angabe gilt Accept-Language, sonst Deutsch.
     */
    public static function fromRequest(): string
    {
        $explicit = [
            $_SERVER[self::HEADER] ?? null,
            $_GET['lang'] ?? null,
        ];
        foreach ($explicit as $raw) {
            if (!is_string($raw) || trim($raw) === '') {
                continue;
            }

            return self::normalize($raw) ?? self::DEFAULT;
        }

        $accept = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null;
        if (is_string($accept) && trim($accept) !== '') {
            return self::normalize($accept) ?? self::DEFAULT;
        }

        return self::DEFAULT;
    }

    public static function normalize(?string $raw): ?string
    {
        $value = strtolower(trim((string) $raw));
        if ($value === '') {
            return null;
        }
        $value = explode(',', $value)[0];
        $value = explode(';', $value)[0];
        $value = str_replace('_', '-', trim($value));
        if ($value === 'en' || str_starts_with($value, 'en-')) {
            return 'en';
        }
        if ($value === 'de' || str_starts_with($value, 'de-')) {
            return 'de';
        }

        return null;
    }

    /**
     * Feste Meldung in der aktuellen Sprache.
     * Unbekannter Wortlaut bleibt unverändert. Der Schlüssel erscheint nicht.
     */
    public static function message(string $german): string
    {
        if ($german === '' || self::current() !== 'en') {
            return $german;
        }
        $english = self::english($german);
        if ($english === '' || $english === $german) {
            return $german;
        }
        if (self::looksLikeKey($english)) {
            return $german;
        }

        return $english;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function localizeData(array $data): array
    {
        $localized = self::localizeValue($data, null);

        return is_array($localized) ? $localized : $data;
    }

    private static function localizeValue(mixed $value, ?string $key): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $childKey => $child) {
                $out[$childKey] = self::localizeValue(
                    $child,
                    is_string($childKey) ? $childKey : null
                );
            }

            return $out;
        }
        if (is_string($value) && $key !== null && in_array($key, self::TEXT_KEYS, true)) {
            return self::message($value);
        }

        return $value;
    }

    private static function looksLikeKey(string $text): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/', $text);
    }

    private static function english(string $german): string
    {
        $exact = self::catalog();
        if (isset($exact[$german])) {
            return $exact[$german];
        }

        return self::englishPattern($german);
    }

    /** @return array<string, string> */
    private static function catalog(): array
    {
        return [
            'Datenbank nicht konfiguriert.' => 'Database is not configured.',
            'Unbekannter Endpunkt.' => 'Unknown endpoint.',
            'Interner Fehler.' => 'Internal error.',
            'Unbekannter Auth-Endpunkt.' => 'Unknown sign-in endpoint.',
            'Nur GET erlaubt.' => 'Only GET is allowed.',
            'Nur POST erlaubt.' => 'Only POST is allowed.',
            'Authorization Bearer erforderlich.' => 'Authorization Bearer is required.',
            'Unbekannter Push-Endpunkt.' => 'Unknown push endpoint.',
            'Unbekannter Kunden-Endpunkt.' => 'Unknown customer endpoint.',
            'Unbekannter Mitarbeiter-Endpunkt.' => 'Unknown staff endpoint.',
            'Gültige E-Mail erforderlich.' => 'A valid email address is required.',
            'Passwort mindestens 8 Zeichen.' => 'Password must be at least 8 characters.',
            'Für diese E-Mail existiert bereits ein App-Konto.' => 'An app account already exists for this email address.',
            'Dieser Kontakt hat bereits ein App-Konto.' => 'This contact already has an app account.',
            'E-Mail oder Passwort ungültig.' => 'Email or password is invalid.',
            'Mitarbeiter nicht gefunden.' => 'Staff member not found.',
            'Keine PIN gesetzt — bitte HR oder CRM nutzen.' => 'No PIN is set. Please use HR or the CRM.',
            'PIN ungültig.' => 'PIN is invalid.',
            'Token ungültig oder abgelaufen.' => 'Token is invalid or expired.',
            'Falscher App-Kontotyp für diesen Endpunkt.' => 'Wrong app account type for this endpoint.',
            'Zu viele Versuche — bitte später erneut.' => 'Too many attempts. Please try again later.',
            'Mobile-Account-Tabelle fehlt — Migration 102.' => 'The mobile account table is missing.',
            'Ungültiger Token-Subject.' => 'Invalid token subject.',
            'Token-Tabelle fehlt — Migration 102.' => 'The token table is missing.',
            'Ungültiger subject_type.' => 'Invalid subject type.',
            'Konto oder Kontakt fehlt.' => 'Account or contact is missing.',
            'Geräte-Token ungültig.' => 'Device token is invalid.',
            'Push-Geräte-Tabelle fehlt — Migration 171.' => 'The push device table is missing.',
            'Ungültiges Datum.' => 'Invalid date.',
            'Neuer Termin (slot_datetime) erforderlich.' => 'A new appointment time is required.',
            'Online-Terminbuchung ist deaktiviert.' => 'Online appointment booking is switched off.',
            'Termin nicht gefunden.' => 'Appointment not found.',
            'Kein Zugriff auf diesen Termin.' => 'No access to this appointment.',
            'Der gewählte Termin ist nicht verfügbar (außerhalb der Arbeitszeiten oder bereits belegt).' => 'The selected appointment is no longer free or already taken.',
            'Kundenname und Termin sind Pflichtfelder.' => 'Customer name and appointment are required.',
            'Die gewählte Leistung existiert nicht mehr.' => 'The selected service no longer exists.',
            'Der gewählte Mitarbeiter existiert nicht mehr.' => 'The selected staff member no longer exists.',
            'Ungültiges Termin-Datum.' => 'Invalid appointment date.',
            'Kein Kalender-Mitarbeiter verknüpft.' => 'No calendar staff member is linked.',
            'Arbeitsplan nicht verfügbar (Migration).' => 'The work schedule is not available.',
            'days erforderlich.' => 'Days are required.',
            'Gespeichert.' => 'Saved.',
            'Inventar nicht gefunden.' => 'Inventory item not found.',
            'Auftrag nicht gefunden.' => 'Job not found.',
            'Foto nicht gefunden.' => 'Photo not found.',
            'Kontakt nicht gefunden.' => 'Contact not found.',
            'Unbekannter Dokumenttyp.' => 'Unknown document type.',
            'Bitte eine Datei wählen (PDF/JPG/PNG).' => 'Please choose a file (PDF, JPG, or PNG).',
            'Dokument nicht gefunden.' => 'Document not found.',
            'Datei fehlt.' => 'File is missing.',
            'Datei fehlt auf dem Server.' => 'File is missing on the server.',
            'Kein CRM-Benutzer mit diesem Kontakt verknüpft (E-Mail oder Login).' => 'No CRM user is linked to this contact (email or login).',
            'Unterschrift fehlt (Datei PNG/WebP oder data_url / png_base64).' => 'Signature is missing.',
            'Unterschrift konnte nicht gespeichert werden.' => 'The signature could not be saved.',
            'Unterschrift gespeichert. Vorherige Version bleibt in der Historie (kein Löschen).' => 'Signature saved. The previous version stays in the history.',
            'Die Auftragsbearbeitung ist aus.' => 'Job processing is switched off.',
            'An diesem Auftrag kann der Stand nicht mehr geändert werden.' => 'The status of this job can no longer be changed.',
            'Bitte einen gültigen Stand wählen.' => 'Please choose a valid status.',
            'Abschluss und Abbruch bleiben im Büro.' => 'Completion and cancellation stay in the office.',
            'Die Abnahme ist ausgeschaltet.' => 'Acceptance is switched off.',
            'An diesem Auftrag kann die Abnahme nicht mehr geändert werden.' => 'Acceptance on this job can no longer be changed.',
            'Der bisherige Stand ist unbekannt.' => 'The current status is unknown.',
            'Der Stand ist unverändert.' => 'The status is unchanged.',
            'Dieser Standwechsel ist nicht erlaubt.' => 'This status change is not allowed.',
            'Historie ist noch nicht angelegt.' => 'The history is not set up yet.',
            'Der Stand hat sich inzwischen geändert.' => 'The status has changed in the meantime.',
            'Auftrag nach dem Standwechsel nicht lesbar.' => 'The job could not be read after the status change.',
            'An diesem Auftrag kann keine Bemerkung mehr geschrieben werden.' => 'A note can no longer be written on this job.',
            'Bitte eine Bemerkung eingeben.' => 'Please enter a note.',
            'Die Bemerkung ist zu lang.' => 'The note is too long.',
            'Bemerkung nach dem Speichern nicht lesbar.' => 'The note could not be read after saving.',
            'Standwechsel ist gesperrt, solange ein Pflichtkriterium offen ist oder kein Foto hat.' => 'The status change is blocked while a required check is open or has no photo.',
            'Unbekannter Stand' => 'Unknown status',
            'Die Abnahme ist noch nicht angelegt.' => 'Acceptance is not set up yet.',
            'Bitte eine Bezeichnung eintragen.' => 'Please enter a label.',
            'Für diesen Auftrag gibt es keinen aktuellen Durchgang.' => 'This job has no current acceptance round.',
            'Erfüllung braucht mindestens ein Foto.' => 'Fulfillment needs at least one photo.',
            'Kriterium fehlt.' => 'The check is missing.',
            'Kriterium gehört nicht zum aktuellen Durchgang.' => 'The check does not belong to the current round.',
            'Erfüllung konnte nicht gespeichert werden.' => 'Fulfillment could not be saved.',
            'Auftrag oder Kriterium fehlt.' => 'Job or check is missing.',
            'Bitte ein Foto auswählen.' => 'Please choose a photo.',
            'Die Fotoablage ist noch nicht angelegt.' => 'Photo storage is not set up yet.',
            'Upload fehlgeschlagen.' => 'Upload failed.',
            'Foto-Verzeichnis konnte nicht erstellt werden.' => 'The photo folder could not be created.',
            'Bitte einen Ort wählen: mitgenommen, Fahrzeug oder Lagerplatz.' => 'Please choose a location: taken along, vehicle, or storage place.',
            'Bitte einen Lagerplatz wählen.' => 'Please choose a storage place.',
            'Ungültiger Lagerplatz.' => 'Invalid storage place.',
            'Bitte ein Fahrzeug für den Ort wählen.' => 'Please choose a vehicle for the location.',
            'Ort beim Halter braucht einen Halter.' => 'A location with the holder needs a holder.',
            'Ungültiges Fahrzeug für den Ort.' => 'Invalid vehicle for the location.',
            'Ort noch nicht erfasst.' => 'Location not yet recorded.',
            'Am Auftrag ist noch kein Gerät zugeordnet.' => 'No device is assigned to this job yet.',
            'Das benötigte Gerät ist beim Halter.' => 'The required device is with the holder.',
            'Bitte den Hinweis bestätigen (Checkbox).' => 'Please confirm the notice.',
            'Kontakt fehlt.' => 'Contact is missing.',
            'Kein Mitarbeiter angemeldet.' => 'No staff member is signed in.',
            'Dieser Abwesenheitstyp ist nicht freigeschaltet.' => 'This absence type is not enabled.',
            'Halber Tag nur bei Urlaub.' => 'A half day is only allowed for vacation.',
            'Halber Tag nur bei gleichem Von-/Bis-Datum.' => 'A half day needs the same start and end date.',
            'Halber Tag nur an einem Werktag (Mo–Fr).' => 'A half day is only allowed on a weekday (Mon–Fri).',
            'Ungültiger Abwesenheitstyp.' => 'Invalid absence type.',
            'Abwesenheit nicht gefunden.' => 'Absence not found.',
            'Ungültiger Typ.' => 'Invalid type.',
            'Ungültiger Status.' => 'Invalid status.',
            'Kein Mitarbeiter-Kontakt verknüpft.' => 'No staff contact is linked.',
            'Bis-Datum vor Von-Datum.' => 'The end date is before the start date.',
            'Begründung erforderlich.' => 'A reason is required.',
            'Im Zeitraum liegt kein Werktag (Mo–Fr).' => 'The period contains no weekday (Mon–Fri).',
            'Kontakt erforderlich.' => 'Contact is required.',
            'Datum von/bis im Format YYYY-MM-DD erforderlich.' => 'Start and end dates must use YYYY-MM-DD.',
            'Datum bis darf nicht vor Datum von liegen.' => 'The end date must not be before the start date.',
            'Begründung/Grund ist erforderlich.' => 'A reason is required.',
            'Keine Werktage im Zeitraum (Mo–Fr).' => 'No weekdays in the period (Mon–Fri).',
            'Status ungültig.' => 'Invalid status.',
            'Nur Anträge im Status „beantragt“ können zurückgezogen werden.' => 'Only requested entries can be withdrawn.',
            'Kein Mitarbeiter-Kontakt verknüpft. Bitte E-Mail/Login im Kontakt hinterlegen.' => 'No staff contact is linked. Please store an email or login on the contact.',
            'Diese Stempelaktion ist im aktuellen Status nicht möglich.' => 'This clock action is not possible in the current status.',
            'Ungültige Stempelaktion.' => 'Invalid clock action.',
            'Maximal 5 Nachweisdateien.' => 'At most 5 evidence files.',
            'Anhang-Tabelle fehlt — Migration 101 ausführen.' => 'The attachment table is missing.',
            'Upload-Verzeichnis konnte nicht erstellt werden.' => 'The upload folder could not be created.',
            'Anhang nicht gefunden.' => 'Attachment not found.',
            'Keine Berechtigung für diesen Nachweis.' => 'No permission for this evidence.',
            'Ungültige Kontakt-ID.' => 'Invalid contact id.',
            'Leere Datei.' => 'Empty file.',
            'Datei zu groß (max. 10 MB).' => 'File is too large (max. 10 MB).',
            'Datei konnte nicht gespeichert werden.' => 'The file could not be saved.',
            'Kein Benutzer für diese Unterschrift verknüpft.' => 'No user is linked for this signature.',
            'Nur PNG- oder WebP-Dateien als Unterschrift.' => 'Only PNG or WebP files are allowed as a signature.',
            'Zeichnung fehlt oder ist leer.' => 'The drawing is missing or empty.',
            'Zeichnung zu groß.' => 'The drawing is too large.',
            'Nur PNG von der Zeichenfläche erlaubt.' => 'Only PNG from the drawing area is allowed.',
            'Ungültige Zeichenflächen-Daten.' => 'Invalid drawing data.',
            'Zeichnung konnte nicht gelesen werden.' => 'The drawing could not be read.',
            'Gültiges Von- und Bis-Datum erforderlich.' => 'A valid start and end date are required.',
            'Das Enddatum darf nicht vor dem Startdatum liegen.' => 'The end date must not be before the start date.',
            'Arbeitsplan-Tabelle fehlt — Migration 141 ausführen.' => 'The work schedule table is missing.',
            'Arbeitsplan für den Tag gespeichert.' => 'Work schedule for the day saved.',
            'Planfenster für den Tag entfernt (Wochenraster gilt wieder).' => 'Day windows removed. The weekly grid applies again.',
        ];
    }

    private static function englishPattern(string $german): string
    {
        if (preg_match('/^Passwort mindestens (\d+) Zeichen\.$/u', $german, $m) === 1) {
            return 'Password must be at least ' . $m[1] . ' characters.';
        }
        if (preg_match('/^Zwangspause: Bitte zuerst mindestens (\d+) min Pause nehmen \(noch (\d+) min\)\.$/u', $german, $m) === 1) {
            return 'Required break: please take at least ' . $m[1] . ' min of break first (' . $m[2] . ' min left).';
        }
        if (preg_match('/^Ungültiger Dateityp \(„(.+)“\)\. Erlaubt: JPEG, PNG, WebP\.$/u', $german, $m) === 1) {
            return 'Invalid file type ("' . $m[1] . '"). Allowed: JPEG, PNG, WebP.';
        }
        if (preg_match('/^Ungültiger Dateityp \(„(.+)“\)\. Erlaubt: JPG, PNG, WebP, PDF\.$/u', $german, $m) === 1) {
            return 'Invalid file type ("' . $m[1] . '"). Allowed: JPG, PNG, WebP, PDF.';
        }
        if (preg_match('/^Datei „(.+)“: Größe 1 Byte bis 25 MB\.$/u', $german, $m) === 1) {
            return 'File "' . $m[1] . '": size from 1 byte to 25 MB.';
        }
        if (preg_match('/^Datei „(.+)“: Größe 1 Byte–10 MB\.$/u', $german, $m) === 1) {
            return 'File "' . $m[1] . '": size from 1 byte to 10 MB.';
        }
        if (preg_match('/^Upload von „(.+)“ fehlgeschlagen\.$/u', $german, $m) === 1) {
            return 'Upload of "' . $m[1] . '" failed.';
        }
        if (preg_match('/^Upload fehlgeschlagen: (.+)$/u', $german, $m) === 1) {
            return 'Upload failed: ' . $m[1];
        }
        if (preg_match('/^Datei zu groß \(max\. 10 MB\): (.+)$/u', $german, $m) === 1) {
            return 'File is too large (max. 10 MB): ' . $m[1];
        }
        if (preg_match('/^Dateityp nicht erlaubt \(PDF, JPG, PNG, WEBP\): (.+)$/u', $german, $m) === 1) {
            return 'File type not allowed (PDF, JPG, PNG, WEBP): ' . $m[1];
        }
        if (preg_match('/^Datei konnte nicht gespeichert werden: (.+)$/u', $german, $m) === 1) {
            return 'The file could not be saved: ' . $m[1];
        }
        if (preg_match('/^Upload-Fehler \(Code (\d+)\)\.$/u', $german, $m) === 1) {
            return 'Upload error (code ' . $m[1] . ').';
        }
        if (preg_match('/^Arbeitsplan gespeichert \((\d+) Tage, (\d+) Fenster\)\.$/u', $german, $m) === 1) {
            return 'Work schedule saved (' . $m[1] . ' days, ' . $m[2] . ' windows).';
        }
        if (preg_match('/^Das benötigte Gerät liegt in Lager (.+), Regal (.+), Platz (.+)\.$/u', $german, $m) === 1) {
            return 'The required device is in warehouse ' . $m[1] . ', shelf ' . $m[2] . ', place ' . $m[3] . '.';
        }
        if (preg_match('/^Das benötigte Gerät liegt im Fahrzeug (.+)\.$/u', $german, $m) === 1) {
            return 'The required device is in vehicle ' . self::englishVehicleLabel($m[1]) . '.';
        }
        if (preg_match('/^Das benötigte Gerät ist beim Halter (.+)\.$/u', $german, $m) === 1) {
            return 'The required device is with holder ' . $m[1] . '.';
        }
        if (preg_match('/^(.+) beantragt(?: \(([\d.,]+) Tage\))?(?: · (\d+) Nachweis\(e\))? — wartet auf HR-Bestätigung\.$/u', $german, $m) === 1) {
            $text = self::englishAbsenceType($m[1]) . ' requested';
            if (($m[2] ?? '') !== '') {
                $text .= ' (' . $m[2] . ' days)';
            }
            if (($m[3] ?? '') !== '') {
                $text .= ' · ' . $m[3] . ' evidence file(s)';
            }

            return $text . ' — waiting for HR confirmation.';
        }

        return '';
    }

    private static function englishVehicleLabel(string $label): string
    {
        if ($label === 'ohne Kennzeichen') {
            return 'without license plate';
        }
        if (str_starts_with($label, 'Inventarnummer ')) {
            return 'Inventory number ' . substr($label, strlen('Inventarnummer '));
        }
        $marker = ', Inventarnummer ';
        $pos = strpos($label, $marker);
        if ($pos !== false) {
            return substr($label, 0, $pos) . ', inventory number ' . substr($label, $pos + strlen($marker));
        }

        return $label;
    }

    private static function englishAbsenceType(string $label): string
    {
        return match ($label) {
            'Urlaub' => 'Vacation',
            'Krankheit' => 'Sickness',
            'Sonstiges' => 'Other',
            'Überstundenabbau' => 'Overtime compensation',
            'Unbezahlter Urlaub' => 'Unpaid leave',
            'Sonderurlaub' => 'Special leave',
            default => $label,
        };
    }
}
