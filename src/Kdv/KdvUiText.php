<?php
declare(strict_types=1);

/**
 * Sichtbare Texte der KDV-Seiten, Import-Freigabe und Support-Freigabe.
 * Die Fachklassen bleiben deutsch. Die Oberfläche übersetzt bekannten Wortlaut
 * und fällt sonst auf Deutsch zurück. Namen, Domains, Schlüssel und Datum bleiben.
 */
final class KdvUiText
{
    /** @var array<string, string>|null */
    private static ?array $reverse = null;

    public static function shown(string $german): string
    {
        $german = trim($german);
        if ($german === '') {
            return '';
        }

        $exact = self::lookup($german);
        if ($exact !== null) {
            return $exact;
        }

        if (str_contains($german, ' · ')) {
            $parts = explode(' · ', $german);
            $shown = [];
            $changed = false;
            foreach ($parts as $part) {
                $part = trim($part);
                $translated = self::lookup($part);
                if ($translated !== null) {
                    $changed = true;
                    $shown[] = $translated;
                } else {
                    $shown[] = $part;
                }
            }
            if ($changed) {
                return implode(' · ', $shown);
            }
        }

        return $german;
    }

    public static function e(string $german): string
    {
        return View::escape(self::shown($german));
    }

    /** JSON-Literal für confirm()-Dialoge. */
    public static function confirmJs(string $german): string
    {
        return json_encode(
            self::message($german),
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
        ) ?: '""';
    }

    public static function message(string $german): string
    {
        $german = trim($german);
        if ($german === '') {
            return '';
        }

        $exact = self::lookup($german);
        if ($exact !== null) {
            return $exact;
        }

        $pattern = self::pattern($german);
        if ($pattern !== null) {
            return $pattern;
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

    private static function lookup(string $german): ?string
    {
        $key = self::reverse()[$german] ?? '';
        if ($key === '') {
            return null;
        }

        return UiLocale::text($key, $german);
    }

    /**
     * @return array<string, string>
     */
    private static function reverse(): array
    {
        if (self::$reverse !== null) {
            return self::$reverse;
        }

        $map = [];
        $dir = UiLocale::catalogRoot() . '/de';
        $files = is_dir($dir) ? (glob($dir . '/*.json') ?: []) : [];
        sort($files, SORT_STRING);
        $ordered = [];
        foreach ($files as $file) {
            if (basename($file) === 'kdv.json') {
                array_unshift($ordered, $file);
            } else {
                $ordered[] = $file;
            }
        }
        foreach ($ordered as $file) {
            $raw = is_readable($file) ? file_get_contents($file) : false;
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($data)) {
                continue;
            }
            foreach ($data as $key => $text) {
                if (!is_string($key) || !is_string($text)) {
                    continue;
                }
                $text = trim($text);
                if ($text === '' || isset($map[$text])) {
                    continue;
                }
                $map[$text] = $key;
            }
        }
        self::$reverse = $map;

        return $map;
    }

    private static function pattern(string $german): ?string
    {
        if (preg_match('/^(\d+) CRM-Instanzen \(Ihre Hosting-Kunden – nicht CRM-Kontakte\)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.instances_count', ['count' => $m[1]], $german);
        }
        if (preg_match('/^Kontakt #(\d+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.contact_num', ['id' => $m[1]], $german);
        }
        if (preg_match('/^(\d+) Vorschlag$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.suggestion_one', ['count' => $m[1]], $german);
        }
        if (preg_match('/^(\d+) Vorschläge$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.suggestion_many', ['count' => $m[1]], $german);
        }
        if (preg_match('/^Quelle (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.source_named', ['name' => $m[1]], $german);
        }
        if (preg_match('/^1 möglicher Treffer wartet auf Entscheidung\.$/u', $german) === 1) {
            return UiLocale::text('crm.kdv.hub.soft_one', $german);
        }
        if (preg_match('/^(\d+) mögliche Treffer warten auf Entscheidung\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.hub.soft_many', ['count' => $m[1]], $german);
        }
        if (preg_match('/^1 offener Prüfpunkt in der Belegtabelle\.$/u', $german) === 1) {
            return UiLocale::text('crm.kdv.hub.table_one', $german);
        }
        if (preg_match('/^(\d+) offene Prüfpunkte in der Belegtabelle\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.hub.table_many', ['count' => $m[1]], $german);
        }
        if (preg_match('/^1 Entwurf wartet auf Prüfung \(Kontakt, Betrag, Konto\)\.$/u', $german) === 1) {
            return UiLocale::text('crm.kdv.hub.draft_one', $german);
        }
        if (preg_match('/^(\d+) Entwürfe warten auf Prüfung \(Kontakt, Betrag, Konto\)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.hub.draft_many', ['count' => $m[1]], $german);
        }
        if (preg_match('/^1 Seiten-Vorschlag wartet auf Prüfung \(noch nicht veröffentlicht\)\.$/u', $german) === 1) {
            return UiLocale::text('crm.kdv.hub.website_one', $german);
        }
        if (preg_match('/^(\d+) Seiten-Vorschläge warten auf Prüfung \(noch nicht veröffentlicht\)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.hub.website_many', ['count' => $m[1]], $german);
        }
        if (preg_match('/^(.+) Datei: (.+)$/u', $german, $m) === 1) {
            $head = self::message($m[1]);

            return $head . ' ' . UiLocale::tf('crm.kdv.hub.file', ['name' => $m[2]], 'Datei: ' . $m[2]);
        }
        if (preg_match('/^Neuer Lizenzschlüssel: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.flash.license_new', ['key' => $m[1]], $german);
        }
        if (preg_match('/^Support-Freigabe gestartet \((\d+) Std\.\)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.flash.support_started', ['hours' => $m[1]], $german);
        }
        if (preg_match('/^Fehlversuche gelöscht \/ IP entsperrt \((\d+)\)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.flash.attempts_cleared', ['count' => $m[1]], $german);
        }
        if (preg_match('/^Umfirmierung angelegt: Nachfolger #(\d+) · Vorgänger #(\d+) ist Archiv-Slot\.$/u', $german, $m) === 1) {
            return UiLocale::tf(
                'crm.kdv.flash.umfirm_done',
                ['successor' => $m[1], 'predecessor' => $m[2]],
                $german
            );
        }
        if (preg_match('/^Umfirmierung angelegt: Nachfolger #(\d+) · Vorgänger #(\d+) ist Archiv-Slot\. Provision OK\.(?: Install: (.+))?$/u', $german, $m) === 1) {
            $base = UiLocale::tf(
                'crm.kdv.flash.umfirm_done',
                ['successor' => $m[1], 'predecessor' => $m[2]],
                'Umfirmierung angelegt: Nachfolger #' . $m[1] . ' · Vorgänger #' . $m[2] . ' ist Archiv-Slot.'
            );
            $ok = UiLocale::text('crm.kdv.flash.provision_ok', 'Provision OK.');
            $out = $base . ' ' . $ok;
            if (!empty($m[3])) {
                $out .= ' ' . UiLocale::tf('crm.kdv.flash.install_url', ['url' => $m[3]], 'Install: ' . $m[3]);
            }

            return $out;
        }
        if (preg_match('/^Umfirmierung angelegt: Nachfolger #(\d+) · Vorgänger #(\d+) ist Archiv-Slot\. Provision nicht ausgeführt: (.+) — bitte unter CRM bereitstellen nachziehen\.$/u', $german, $m) === 1) {
            $base = UiLocale::tf(
                'crm.kdv.flash.umfirm_done',
                ['successor' => $m[1], 'predecessor' => $m[2]],
                'Umfirmierung angelegt: Nachfolger #' . $m[1] . ' · Vorgänger #' . $m[2] . ' ist Archiv-Slot.'
            );

            return $base . ' ' . UiLocale::tf(
                'crm.kdv.flash.provision_skipped',
                ['reason' => self::message($m[3])],
                'Provision nicht ausgeführt: ' . $m[3] . ' — bitte unter CRM bereitstellen nachziehen.'
            );
        }
        if (preg_match('/^Umfirmierung angelegt: Nachfolger #(\d+) · Vorgänger #(\d+) ist Archiv-Slot\. Bitte Instanz bei Bedarf manuell provisionieren\.$/u', $german, $m) === 1) {
            $base = UiLocale::tf(
                'crm.kdv.flash.umfirm_done',
                ['successor' => $m[1], 'predecessor' => $m[2]],
                'Umfirmierung angelegt: Nachfolger #' . $m[1] . ' · Vorgänger #' . $m[2] . ' ist Archiv-Slot.'
            );

            return $base . ' ' . UiLocale::text(
                'crm.kdv.flash.provision_manual',
                'Bitte Instanz bei Bedarf manuell provisionieren.'
            );
        }
        if (preg_match('/^(\d+) Vorschläge gespeichert\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.flash.suggestions_saved', ['count' => $m[1]], $german);
        }
        if (preg_match('/^(\d+) Vorschläge verworfen\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.flash.suggestions_rejected', ['count' => $m[1]], $german);
        }
        if (preg_match('/^(\d+) Seiten als Entwurf übernommen\. Wartungsmodus unverändert — Veröffentlichung nur unter Website → Seiten\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.flash.pages_accepted', ['count' => $m[1]], $german);
        }
        if (preg_match('/^Zusatzfirma −(\d+) % \(Org hat bereits (\d+) aktive Firma\)$/u', $german, $m) === 1) {
            return UiLocale::tf(
                'crm.kdv.price_additional_one',
                ['pct' => $m[1], 'count' => $m[2]],
                $german
            );
        }
        if (preg_match('/^Zusatzfirma −(\d+) % \(Org hat bereits (\d+) aktive Firmen\)$/u', $german, $m) === 1) {
            return UiLocale::tf(
                'crm.kdv.price_additional',
                ['pct' => $m[1], 'count' => $m[2]],
                $german
            );
        }
        if (preg_match('/^Als Archiv-Slot setzen \(Umfirmierung Vorgänger\): Slot „Archiv“, Preis 0 €, Gültig bis \+(\d+) Monate falls leer\. Beziehung → Vorgänger\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.archive_slot_hint', ['months' => $m[1]], $german);
        }
        if (preg_match('/^System-Slug „(.+)“ ist reserviert — bitte anderen wählen\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.slug_reserved', ['slug' => $m[1]], $german);
        }
        if (preg_match('/^System-Slug „(.+)“ ist reserviert — alternativer Vorschlag\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.slug_reserved_alt', ['slug' => $m[1]], $german);
        }
        if (preg_match('/^Slug „(.+)“ ist bereits einem anderen Vorschlag zugeordnet\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.slug_taken', ['slug' => $m[1]], $german);
        }
        if (preg_match('/^Übernehmen fehlgeschlagen: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.accept_failed_detail', ['detail' => self::message($m[1])], $german);
        }
        if (preg_match('/^Abruf fehlgeschlagen \((.+)\): (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.fetch_failed', ['url' => $m[1], 'detail' => $m[2]], $german);
        }
        if (preg_match('/^Keine HTML-Antwort für (.+)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.no_html', ['url' => $m[1]], $german);
        }
        if (preg_match('/^GEX-Hülle für (.+) bereitstellen \/ Adresse zuweisen\?$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.confirm_gex_auto', ['host' => $m[1]], $german);
        }
        if (preg_match('/^GEX-Hülle für (.+) bereitstellen\?$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.confirm_gex', ['host' => $m[1]], $german);
        }
        if (preg_match('/^Legacy-All-Inkl für (.+) starten\?$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.confirm_legacy', ['host' => $m[1]], $german);
        }
        if (preg_match('/^Setzen Sie den A-Record für (.+) auf (.+?)(?: \(AAAA: (.+)\))?\. E-Mail-Einträge \(MX\/TXT\) der Hauptdomain meist lassen\.$/u', $german, $m) === 1) {
            $text = UiLocale::tf(
                'crm.kdv.dns_summary',
                ['host' => $m[1], 'ipv4' => $m[2]],
                $german
            );
            if (!empty($m[3])) {
                $text .= ' ' . UiLocale::tf('crm.kdv.dns_aaaa_note', ['ipv6' => $m[3]], '(AAAA: ' . $m[3] . ')');
            }

            return $text;
        }
        if (preg_match('/^Legen Sie für „(.+)“ einen A-Eintrag mit der IPv4-Adresse (.+) an \(bestehenden A-Eintrag auf diese IP ändern\)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.dns_step_a', ['host' => $m[1], 'ipv4' => $m[2]], $german);
        }
        if (preg_match('/^Optional: AAAA-Eintrag mit (.+) setzen\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.dns_step_aaaa', ['ipv6' => $m[1]], $german);
        }
        if (preg_match('/^Wenn Sie auch „(.+)“ nutzen wollen: denselben A-\/AAAA-Eintrag für www setzen\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.dns_step_www', ['host' => $m[1]], $german);
        }
        if (preg_match('/^Ihre CRM-Adresse (.+) ist bereit\. Öffnen Sie die Installationsseite\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.customer_ready_domain', ['domain' => $m[1]], $german);
        }
        if (preg_match('/^Für (.+) fehlt noch der DNS-Eintrag\. Setzen Sie den A-Record und prüfen Sie danach — die Installation ist nicht kaputt\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.customer_dns_domain', ['domain' => $m[1]], $german);
        }
        if (preg_match('/^Status muss neu oder dns_pending sein \(aktuell: (.+)\)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.gate_status', ['status' => $m[1]], $german);
        }
        if (preg_match('/^firm_slot_status muss active sein \(aktuell: (.+)\)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.gate_slot', ['slot' => $m[1]], $german);
        }
        if (preg_match('/^Domain bereits bei anderem KDV-Kunden #(\d+) vergeben\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.gate_domain_taken', ['id' => $m[1]], $german);
        }
        if (preg_match('/^Vorgänger muss firm_relation=vorgaenger haben \(aktuell: (.+)\)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.gate_pred_rel', ['rel' => $m[1]], $german);
        }
        if (preg_match('/^Vorgänger-Slot ist nicht archiviert\/geschlossen \(aktuell: (.+)\)\.$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.gate_pred_slot', ['slot' => $m[1]], $german);
        }
        if (preg_match('/^Provision abgelehnt — (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.gate_rejected', ['codes' => $m[1]], $german);
        }
        if (preg_match('/^(.+) fehlt$/u', $german, $m) === 1) {
            $label = self::shown($m[1]);
            if ($label !== $m[1] || self::lookup($m[1]) !== null) {
                return UiLocale::tf('crm.kdv.gap_missing', ['label' => $label], $german);
            }
        }
        if (preg_match('/^(.+) – offen$/u', $german, $m) === 1) {
            return $m[1] . ' – ' . UiLocale::text('crm.kdv.open_ended', 'offen');
        }
        if (preg_match('/^Letzter Lauf \((.+)\)(.*)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.last_run_at', ['at' => $m[1]], 'Letzter Lauf (' . $m[1] . ')') . $m[2];
        }
        if (preg_match('/^Lizenzsperre fehlgeschlagen: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.license_suspend_fail', ['detail' => $m[1]], $german);
        }
        if (preg_match('/^Lizenz-Entsperrung fehlgeschlagen: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.license_unsuspend_fail', ['detail' => $m[1]], $german);
        }
        if (preg_match('/^Status-Reparatur fehlgeschlagen: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.license_repair_fail', ['detail' => $m[1]], $german);
        }
        if (preg_match('/^GEX-Auto-Host fehlgeschlagen: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.gex_auto_fail', ['detail' => $m[1]], $german);
        }
        if (preg_match('/^GEX-Provision fehlgeschlagen: (.+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kdv.gex_fail', ['detail' => $m[1]], $german);
        }

        return null;
    }
}
