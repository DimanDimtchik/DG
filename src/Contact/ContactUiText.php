<?php
declare(strict_types=1);

/**
 * Sichtbare Kontaktmeldungen. Die Fachklassen bleiben deutsch;
 * die Oberfläche übersetzt den bekannten Wortlaut und fällt sonst auf Deutsch zurück.
 */
final class ContactUiText
{
    public static function message(string $german): string
    {
        $german = trim($german);
        if ($german === '') {
            return '';
        }

        $exact = self::exact($german);
        if ($exact !== null) {
            return $exact;
        }

        $pattern = self::pattern($german);
        if ($pattern !== null) {
            return $pattern;
        }

        return self::sentences($german);
    }

    private static function exact(string $german): ?string
    {
        $map = [
            'Kontakt nicht gefunden.' => 'crm.contacts.flash.no_contact',
            'Keine Berechtigung für diesen Kontakt.' => 'crm.contacts.flash.no_contact_right',
            'Kein Recht zum Kontakt-Import.' => 'crm.contacts.flash.no_import_right',
            'Datenbank nicht verbunden.' => 'crm.contacts.flash.no_db',
            'Keine offenen Import-Vorschläge vorhanden.' => 'crm.contacts.flash.no_proposals',
            'Ungültige Kontakt-ID.' => 'crm.contacts.msg.invalid_contact_id',
            'Benutzername ist erforderlich.' => 'crm.contacts.msg.login_required',
            'Benutzername ist bereits vergeben.' => 'crm.contacts.msg.login_taken',
            'Kontakt muss zuerst gespeichert werden.' => 'crm.contacts.msg.save_before',
            'Mitarbeiterprofil nicht gefunden.' => 'crm.contacts.msg.profile_missing',
            'Keine Berechtigung zum Bearbeiten dieses Kontakts.' => 'crm.contacts.msg.edit_contact_denied',
            'Keine Berechtigung zum Löschen dieses Kontakts.' => 'crm.contacts.msg.delete_contact_denied',
            'Keine Berechtigung zum Bearbeiten.' => 'crm.contacts.flash.no_edit_right',
            'Keine Berechtigung zum Anlegen von Kontakten.' => 'crm.contacts.flash.no_create_right',
            'Keine Berechtigung.' => 'crm.contacts.msg.no_permission',
            'Nur für Mitarbeiter- oder Administrator-Kontakte.' => 'crm.contacts.msg.staff_only',
            'Nur Mitarbeiter-/Administrator-Kontakte.' => 'crm.contacts.msg.staff_only_short',
            'Nur für Mitarbeiterkontakte.' => 'crm.contacts.msg.employees_only',
            'Kontakt hat keine gültige E-Mail-Adresse für die Einladung.' => 'crm.contacts.msg.invite_email',
            'Bitte die DSGVO-Bestätigung für die manuelle Passwortvergabe aktivieren.' => 'crm.contacts.msg.dsgvo_password',
            'Bitte die DSGVO-Bestätigung für die manuelle PIN-Vergabe aktivieren.' => 'crm.contacts.msg.dsgvo_pin',
            'Bitte die DSGVO-Bestätigung für die manuelle Postfach-Passwortvergabe aktivieren.' => 'crm.contacts.msg.dsgvo_mailbox',
            'Postfach-Passwort und Wiederholung müssen übereinstimmen.' => 'crm.contacts.msg.mailbox_mismatch',
            'Postfach-Passwort mindestens 8 Zeichen.' => 'crm.contacts.msg.mailbox_short',
            'Passwort und Wiederholung müssen übereinstimmen.' => 'crm.contacts.msg.password_mismatch',
            'Passwort mindestens 8 Zeichen.' => 'crm.contacts.msg.password_short',
            'Postfach nicht gefunden.' => 'crm.contacts.msg.mailbox_missing',
            'E-Mail-Versand ist nicht konfiguriert.' => 'crm.contacts.msg.mail_not_configured',
            'Kein privates Postfach für diesen Kontakt. Zuerst Postfach anlegen.' => 'crm.contacts.msg.no_mailbox',
            'CRM-Passwort manuell gesetzt.' => 'crm.contacts.msg.crm_password',
            'Stempeluhr-PIN manuell gesetzt.' => 'crm.contacts.msg.pin_manual',
            'Postfach-Passwort manuell gesetzt.' => 'crm.contacts.msg.mailbox_manual',
            'Bitte eine Excel- (.xlsx) oder CSV-Datei hochladen.' => 'crm.contacts.msg.need_file',
            'Upload ungültig.' => 'crm.contacts.msg.upload_invalid',
            'Datei zu groß (max. 5 MB).' => 'crm.contacts.msg.file_too_big',
            'Nur Excel (.xlsx), CSV, XML oder JSON.' => 'crm.contacts.msg.upload_type',
            'Bitte Standard-Rolle / Modus wählen (für Kunden+Lieferanten: Sonstiges).' => 'crm.contacts.msg.mode_required',
            'Unbekannte Standard-Rolle / Modus.' => 'crm.contacts.msg.unknown_mode',
            'Import abgebrochen: Datei zu groß (Limit erreicht). Bitte in Teile splitten.' => 'crm.contacts.msg.import_aborted',
            'Keine Datenzeilen gefunden.' => 'crm.contacts.msg.no_data_rows',
            'Noch nicht speicherbereit — offene Prüflisten zuerst erledigen.' => 'crm.contacts.msg.not_ready',
            'Speichern fehlgeschlagen.' => 'crm.contacts.msg.cannot_save',
            'Import gespeichert.' => 'crm.contacts.msg.import_saved_plain',
            'Bitte zuerst alle ähnlichen Kontakte entscheiden.' => 'crm.contacts.msg.soft_decide_first',
            '… weitere Fehler unterdrückt' => 'crm.contacts.msg.more_errors',
            'Arbeitsverträge nur für Mitarbeiterkontakte.' => 'crm.contacts.msg.contract_employees_only',
            'Pflichtangaben fehlen (Nachweisgesetz). Bitte ergänzen oder mit „Trotzdem erzeugen“ fortfahren.' => 'crm.contacts.msg.contract_missing',
            'Arbeitsvertrag als PDF angelegt — unter Mitarbeiterdaten → Hochgeladene Dokumente bzw. Dokumente „Arbeitsvertrag“.' => 'crm.contacts.msg.contract_created',
            'Ein vorheriger Upload wurde ersetzt.' => 'crm.contacts.msg.contract_replaced',
            'Upload konnte nicht gelesen werden.' => 'crm.contacts.msg.upload_unreadable',
            'Personalvorgang gespeichert.' => 'crm.contacts.msg.event_saved',
            'Sachverhalt ist Pflicht.' => 'crm.contacts.msg.fact_required',
            'Abmahnung erzeugt und in der Akte gespeichert.' => 'crm.contacts.msg.warning_created',
            'Beendigungsdatum ist Pflicht.' => 'crm.contacts.msg.end_date_required',
            'Bei fristloser Kündigung ist eine kurze Begründung Pflicht.' => 'crm.contacts.msg.immediate_termination',
            'Schreiben erzeugt und in der Akte gespeichert.' => 'crm.contacts.msg.termination_created',
            'Vorgang nicht gefunden.' => 'crm.contacts.msg.event_missing',
            'Zugang aktualisiert.' => 'crm.contacts.msg.delivery_updated',
            'Nur PNG- oder WebP-Dateien als Unterschrift.' => 'crm.contacts.msg.signature_type',
            'Zeichnung fehlt oder ist leer.' => 'crm.contacts.msg.signature_draw_empty',
            'Zeichnung zu groß.' => 'crm.contacts.msg.signature_draw_large',
            'Nur PNG von der Zeichenfläche erlaubt.' => 'crm.contacts.msg.signature_png_only',
            'Privates Postfach existiert bereits.' => 'crm.contacts.msg.mailbox_skipped',
            'Datei nicht gefunden.' => 'crm.contacts.flash.file_missing',
            'Unbekannte Aktion.' => 'crm.contacts.flash.unknown_action',
            'Vor- und Nachname (Stamm)' => 'crm.contacts.sv.missing.name',
            'Geburtsdatum' => 'crm.contacts.sv.missing.birth',
            'Meldestelle (Einzug)' => 'crm.contacts.sv.missing.office',
            'Eintritt oder Vertragsbeginn' => 'crm.contacts.sv.missing.entry',
            'Beschäftigungsverhältnis' => 'crm.contacts.sv.missing.employment',
            'Krankenkasse (für Meldung an KK)' => 'crm.contacts.sv.missing.health',
            'Adresse unvollständig — für DEÜV in der Regel erforderlich' => 'crm.contacts.sv.warn.address',
            'Steuernummer / USt-IdNr. des Arbeitgebers nicht im Kontakt-Stamm' => 'crm.contacts.sv.warn.tax',
            'SV-Nummer ist bereits vorhanden — Anmeldung nur bei fehlender Nummer nötig' => 'crm.contacts.sv.warn.sv_present',
            'Postfach angelegt (KAS) — Aktivierung kann einige Minuten dauern.' => 'crm.contacts.msg.mailbox_created_kas',
            'Postfach bei All-Inkl angelegt — Aktivierung kann einige Minuten dauern.' => 'crm.contacts.msg.mailbox_created_allinkl',
            'Neue Adresse nicht angelegt: KAS-API nicht konfiguriert (config/kas.local.php auf dem Server). Ohne KAS wird kein Postfach bei All-Inkl erzeugt.' => 'crm.contacts.msg.mailbox_kas_missing',
            'Vertrag konnte nicht erzeugt werden.' => 'crm.contacts.flash.contract_failed',
            'Firmenname (Einstellungen → Firma)' => 'crm.contacts.contract.missing.employer_name',
            'Firmenanschrift (Einstellungen → Firma)' => 'crm.contacts.contract.missing.employer_address',
            'Name der Arbeitnehmerin / des Arbeitnehmers' => 'crm.contacts.contract.missing.employee_name',
            'Anschrift der Arbeitnehmerin / des Arbeitnehmers' => 'crm.contacts.contract.missing.employee_address',
            'Vertragsbeginn oder Eintritt' => 'crm.contacts.contract.missing.contract_start',
            'Art der Tätigkeit' => 'crm.contacts.contract.missing.job_type',
            'Arbeitsort' => 'crm.contacts.contract.missing.work_location',
            'Arbeitszeit' => 'crm.contacts.contract.missing.working_hours',
            'Lohn / Gehalt' => 'crm.contacts.contract.missing.salary',
            'Urlaubstage (Mitarbeiterfeld oder Urlaubskonto)' => 'crm.contacts.contract.missing.vacation_days',
            'Gesetzliche Vertretung (Name)' => 'crm.contacts.contract.missing.legal_guardian_name',
            'Gesetzliche Vertretung (Anschrift)' => 'crm.contacts.contract.missing.legal_guardian_address',
        ];
        if (!isset($map[$german])) {
            return null;
        }

        return UiLocale::text($map[$german], $german);
    }

    private static function pattern(string $german): ?string
    {
        if (preg_match('/^CRM-Einladung gesendet an (.+)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.contacts.msg.crm_invite', ['email' => $m[1]], $german);
        }
        if (preg_match('/^PIN-Einladung gesendet an (.+)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.contacts.msg.pin_invite', ['email' => $m[1]], $german);
        }
        if (preg_match('/^Postfach-Passwort-Einladung gesendet an (.+)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.contacts.msg.mailbox_invite', ['email' => $m[1]], $german);
        }
        if (preg_match('/^App-Einladung gesendet an (.+)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.contacts.msg.app_invite', ['email' => $m[1]], $german);
        }
        if (preg_match('/^Kunden-E-Mail scheint nicht erreichbar: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.contacts.msg.customer_email', ['detail' => $m[1]], $german);
        }
        if (preg_match('/^Neue Adresse nicht angelegt: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.contacts.msg.mailbox_not_created', ['reason' => self::message($m[1])], $german);
        }
        if (preg_match('/^Zeile (\d+|\?): Benutzername fehlt — nicht gespeichert\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.contacts.msg.row_login_missing', ['row' => $m[1]], $german);
        }
        if (preg_match('/^Zeile (\d+|\?): (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.contacts.msg.row_error', [
                'row' => $m[1],
                'error' => self::message($m[2]),
            ], $german);
        }
        if (preg_match('/^#(\d+): (.+)$/u', $german, $m) === 1) {
            return '#' . $m[1] . ': ' . self::message($m[2]);
        }
        if (preg_match('/^Import fertig: (\d+) neu, (\d+) aktualisiert, (\d+) übersprungen\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.contacts.msg.import_done', [
                'created' => $m[1],
                'updated' => $m[2],
                'skipped' => $m[3],
            ], $german);
        }
        if (preg_match('/^(Sonstiges|Mitarbeiter|Lieferant|Kunde): (\d+) Kontakt-Vorschläge vorbereitet\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.contacts.msg.proposals', [
                'mode' => self::mode($m[1]),
                'count' => $m[2],
            ], $german);
        }
        if (preg_match('/^(Sonstiges|Mitarbeiter|Lieferant|Kunde): (\d+) Kontakt-Vorschläge vorbereitet \(noch nicht gespeichert\)(.*)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.contacts.msg.proposals_staged', [
                'mode' => self::mode($m[1]),
                'count' => $m[2],
                'extra' => self::extra($m[3]),
            ], $german);
        }
        if (preg_match('/^Import: (.+)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.contacts.msg.import_summary', ['parts' => self::parts($m[1])], $german);
        }
        if (preg_match('/^Kontakte: (.+)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.contacts.msg.summary_contacts', ['parts' => self::parts($m[1])], $german);
        }
        if (preg_match('/^Import gespeichert: (.+)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.contacts.msg.import_saved', ['parts' => self::parts($m[1])], $german);
        }
        if (preg_match('/^Teilweise gespeichert \((.+)\)\. Rest prüfen\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.contacts.msg.import_partial', ['parts' => self::parts($m[1])], $german);
        }
        if (preg_match('/^Ähnliche Kontakte gespeichert(?:: (.+))?\.$/u', $german, $m) === 1) {
            $parts = isset($m[1]) && $m[1] !== '' ? ': ' . self::parts($m[1]) : '';
            return UiLocale::tf('crm.contacts.msg.soft_saved', ['parts' => $parts], $german);
        }
        if (preg_match('/^Speichern teilweise fehlgeschlagen(?: \((.+)\))?\.$/u', $german, $m) === 1) {
            $parts = isset($m[1]) && $m[1] !== '' ? ' (' . self::parts($m[1]) . ')' : '';
            return UiLocale::tf('crm.contacts.msg.soft_partial', ['parts' => $parts], $german);
        }
        if (str_starts_with($german, 'Arbeitsvertrag als PDF angelegt') && str_ends_with($german, ' Ein vorheriger Upload wurde ersetzt.')) {
            $base = substr($german, 0, -strlen(' Ein vorheriger Upload wurde ersetzt.'));
            return self::message($base) . UiLocale::text('crm.contacts.msg.contract_replaced', ' Ein vorheriger Upload wurde ersetzt.');
        }
        if (str_starts_with($german, 'Schreiben erzeugt und in der Akte gespeichert.') && str_ends_with($german, ' Austrittsdatum gesetzt. Bitte Lohn/SV-Abmeldung prüfen.')) {
            return self::message('Schreiben erzeugt und in der Akte gespeichert.')
                . UiLocale::text('crm.contacts.msg.termination_exit', ' Austrittsdatum gesetzt. Bitte Lohn/SV-Abmeldung prüfen.');
        }

        return self::suffixes($german);
    }

    private static function suffixes(string $german): ?string
    {
        $suffixes = [
            ' Nummern-Anpassung(en) zur Prüfung.' => 'crm.contacts.msg.remap_review',
            ' Nummernkonflikt(e) zur Prüfung.' => 'crm.contacts.msg.conflict_review',
            ' Mitarbeiter-Verdacht zur Prüfung.' => 'crm.contacts.msg.staff_review',
            ' Namens-/Steuernummer-Abweichung(en) zur Prüfung.' => 'crm.contacts.msg.identity_review',
            ' ähnliche Kontakte zur Prüfung.' => 'crm.contacts.msg.soft_review',
            ' Duplikate übersprungen.' => 'crm.contacts.msg.duplicates_skipped',
        ];
        foreach ($suffixes as $suffix => $key) {
            if (!str_ends_with($german, $suffix)) {
                continue;
            }
            $head = substr($german, 0, -strlen($suffix));
            if (preg_match('/^(.*) (\d+)$/u', $head, $m) !== 1) {
                continue;
            }
            $prefix = self::message(rtrim($m[1]));
            $piece = UiLocale::tf($key, ['count' => $m[2]], $m[2] . $suffix);

            return trim($prefix . ' ' . $piece);
        }
        if (str_ends_with($german, ' Import kann gespeichert werden.')) {
            $head = substr($german, 0, -strlen(' Import kann gespeichert werden.'));
            return trim(self::message($head) . ' ' . UiLocale::text('crm.contacts.msg.can_save', 'Import kann gespeichert werden.'));
        }

        return null;
    }

    private static function sentences(string $german): string
    {
        if (!str_contains($german, '. ')) {
            return $german;
        }
        $bits = preg_split('/(?<=\.)\s+/u', $german) ?: [$german];
        if (count($bits) < 2) {
            return $german;
        }
        $out = [];
        $changed = false;
        foreach ($bits as $bit) {
            $shown = self::message($bit);
            if ($shown !== $bit) {
                $changed = true;
            }
            $out[] = $shown;
        }

        return $changed ? implode(' ', $out) : $german;
    }

    private static function parts(string $raw): string
    {
        if ($raw === 'keine Änderungen') {
            return UiLocale::text('crm.contacts.msg.parts_none', $raw);
        }
        $items = array_map('trim', explode(',', $raw));
        $shown = [];
        foreach ($items as $item) {
            $shown[] = self::part($item);
        }

        return implode(', ', $shown);
    }

    private static function part(string $item): string
    {
        $map = [
            '/^(\d+) neu$/' => 'crm.contacts.msg.part_new',
            '/^(\d+) aktualisiert$/' => 'crm.contacts.msg.part_updated',
            '/^(\d+) Duplikate$/' => 'crm.contacts.msg.part_duplicates',
            '/^(\d+) ähnliche Kontakte zur Prüfung$/' => 'crm.contacts.msg.part_soft',
            '/^(\d+) übersprungen$/' => 'crm.contacts.msg.part_skipped',
            '/^(\d+) zugeordnet$/' => 'crm.contacts.msg.part_assigned',
            '/^(\d+) neu angelegt$/' => 'crm.contacts.msg.part_created',
        ];
        foreach ($map as $regex => $key) {
            if (preg_match($regex . 'u', $item, $m) === 1) {
                return UiLocale::tf($key, ['count' => $m[1]], $item);
            }
        }

        return $item;
    }

    private static function extra(string $raw): string
    {
        if ($raw === '') {
            return '';
        }
        $out = $raw;
        if (preg_match('/, (\d+) Nummern-Anpassungen/', $raw, $m) === 1) {
            $out = str_replace($m[0], UiLocale::tf('crm.contacts.msg.extra_remap', ['count' => $m[1]], $m[0]), $out);
        }
        if (preg_match('/, (\d+) ähnliche Kontakte zur Prüfung/', $raw, $m) === 1) {
            $out = str_replace($m[0], UiLocale::tf('crm.contacts.msg.extra_soft', ['count' => $m[1]], $m[0]), $out);
        }

        return $out;
    }

    private static function mode(string $german): string
    {
        return match ($german) {
            'Mitarbeiter' => UiLocale::text('crm.contacts.role_employee', $german),
            'Lieferant' => UiLocale::text('crm.contacts.role_supplier', $german),
            'Sonstiges' => UiLocale::text('crm.contacts.role_other_short', $german),
            default => UiLocale::text('crm.contacts.role_customer', $german),
        };
    }
}
