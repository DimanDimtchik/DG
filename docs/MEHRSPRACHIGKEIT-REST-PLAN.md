# CRM-Mehrsprachigkeit — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Ziel: Oberflächensprache und Dokumentsprache wählbar. Speicherung, DATEV und ELSTER bleiben unverändert.  
> Datum: [`DATUMSANZEIGE-REST-PLAN.md`](DATUMSANZEIGE-REST-PLAN.md) · Akademie: [`akademie/locales/README.md`](akademie/locales/README.md).  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md).  
> **Nicht** diese Serie: DATEV/EXTF · ELSTER-XML · Mobile-App · Cloud-Übersetzer · freie Notizen und Mailtexte automatisch übersetzen.

Stand: **2026-12-19** — **ML0 ✅** (Plan). Nächste ID: **ML1**. Vor ML2 soll der Datumshelfer aus DF2 stehen.

---

## Fachziel (eine Story)

Das CRM bleibt zuerst Deutsch. Danach gilt:

| Wahl | Wo | Wirkung |
|------|----|---------|
| **Oberflächensprache** | Sprach-Widget in der Leiste, Login, Profil | Menü, Masken, Buttons, Hilfetexte |
| **Dokumentsprache** | Kontakt-Vorgabe und Beleg | Kundenbeleg, PDF, Begleitmail |

Die beiden Sprachen sind unabhängig. Der Bearbeiter kann Deutsch sehen und eine englische Rechnung erzeugen.

Sichtbar geschützt, auch in anderer Sprache: Name, Betrag, IBAN, Belegnummer, Steuernummer, Datum `TT.MM.JJJJ`.

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt ausführen.
2. Den **ganzen** Plan lesen. Andere IDs nicht bauen.
3. Fehlende Übersetzung zeigt den deutschen Text. Nie den Schlüssel in der Oberfläche.
4. Katalogschlüssel sind stabil und sprachneutral, keine deutschen Labels als Schlüssel.
5. Kein Tenant-Hardcode, keine Plan-Codes in Endnutzer-UI.
6. Kein Cloud-Übersetzer, kein Google-Translate-Skript, kein Poedit Pro.
7. Bereits ausgegebene Belege behalten ihre Dokumentsprache.
8. Reihenfolge **ML0 → ML1 → …** (nicht springen).
9. Agent: Commit + PR, **nicht** mergen.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | Standardsprache der Instanz: `de`. Jeder Benutzer hat eine eigene Oberflächensprache. |
| E2 | Reihenfolge Oberfläche: Benutzer · sonst Cookie vor dem Login · sonst Instanzstandard. |
| E3 | Kataloge als JSON je Sprache, analog Akademie. Pflege mit freiem Poedit. |
| E4 | Widget in `.dg-adminbar`, links neben dem Benutzermenü. Gleiche Wahl unter Mein Profil und auf der Login-Seite. |
| E5 | Seite setzt `lang`. Geschützte Werte `translate="no"`. Browser-Übersetzung nur Lesehilfe. |
| E6 | Dokumentsprache ist eigenes Feld. Standard `de`. Kontakt kann eine Vorgabe haben. Am Beleg änderbar, bis der Beleg ausgegeben ist. |
| E7 | Kundenbelege und ihre Begleitmails folgen der Dokumentsprache: Angebot, Auftrag, Auftragsbestätigung, Lieferschein, Rechnung, Mahnung, Gutschrift. |
| E8 | Intern und gegenüber Finanzamt/Steuerberater bleibt Deutsch: UStVA, SuSa, BWA, Kassenbuch, Journal, DATEV, ELSTER. |
| E9 | Datum auf jedem Beleg bleibt `TT.MM.JJJJ`, unabhängig von der Dokumentsprache. |
| E10 | Freitext am Beleg, Kontaktnotiz und eingehende Mail werden nicht automatisch übersetzt. |
| E11 | Zweite Sprache der ersten Welle: `en`. Weitere Sprachen erst nach geprüftem Katalog. |

### Status

| ID | Status |
|----|--------|
| ML0 | [x] 2026-12-19 Plan + TODOS-Verweis |
| ML1 | [ ] Bestand: UI-Texte, Druck, Mails, geschützte Werte |
| ML2 | [ ] Katalog laden, Sprache ermitteln, Fallback Deutsch |
| ML3 | [ ] Widget, Login, Profil, Speichern je Benutzer |
| ML4 | [ ] Rahmen übersetzen: Menü, Buttons, Login, Profil · Kataloge `de` + `en` |
| ML5 | [ ] `lang` und `translate="no"` |
| ML6 | [ ] Übrige CRM-Masken |
| ML7 | [ ] Dokumentsprache: Instanz, Kontakt, Beleg |
| ML8 | [ ] Kundenbeleg, PDF und Begleitmail in Dokumentsprache |
| ML9 | [ ] Guard + Akademie-Hinweis + Closeout |

Token: 🟢 Docs · 🟡 PHP/UI · 🔴 Beleg/PDF/Mail

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).
2. **Ganzen** Plan `docs/MEHRSPRACHIGKEIT-REST-PLAN.md` lesen. Danach **nur** die genannte Mini-ID.
3. Nur diese Mini-ID implementieren.
4. Testen (Selftest und/oder Smoke).
5. Plan-Statushaken `[x]` + nötige Docs.
6. Commit, Push, Pull-Request. **Nicht mergen.**

---

## Mini-IDs — Tabelle

| ID | Ziel |
|----|------|
| **ML0** | Dieser Plan existiert; `TODOS.md` und der Datumsplan verweisen darauf. |
| **ML1** | Inventar: feste UI-Texte, Drucktexte, Mailvorlagen, geschützte Werte. Kein UI-Umbau. |
| **ML2** | Katalogladen aus `locales/{sprache}/`. Sprache nach E2. Fallback Deutsch. Selftest. |
| **ML3** | Widget in der Leiste, Login, Profil. Speichern am Benutzer. CSRF. Seite neu laden. |
| **ML4** | Rahmen auf Kataloge ziehen. Deutsch vollständig, Englisch für denselben Rahmen. Pflege mit freiem Poedit. |
| **ML5** | `html lang` folgt der Oberflächensprache. Datum, Betrag, Name, IBAN, Belegnummer, Steuernummer: `translate="no"`. |
| **ML6** | Restliche Masken auf Kataloge. Nach dem Inventar ML1 darf ML6 in Modulblöcke geteilt werden, jeder Block eine eigene Session. |
| **ML7** | Dokumentsprache speichern: Instanzstandard, Kontaktvorgabe, Belegfeld. Ausgabe sperrt spätere stille Änderung. |
| **ML8** | Druck `views/print/voucher-document.php`, PDF und Begleitmail in der gespeicherten Dokumentsprache. Interne Auswertungen bleiben deutsch (E8). |
| **ML9** | Guard gegen sichtbare Schlüssel und gegen Datumsform abweichend von `TT.MM.JJJJ`. Akademie: Screenshot je Oberflächensprache. Closeout. |

---

## Bauweg

1. Datumshelfer DF2 steht, Anzeige `TT.MM.JJJJ` ist zentral.
2. Katalog und Sprachwahl, noch ohne Widget-Pflicht.
3. Widget erst, wenn der Rahmenkatalog für `en` steht. Sonst zeigt der Schalter weiter Deutsch.
4. Browser-Vorbereitung nach dem Rahmen.
5. Dokumentsprache nach der Oberflächensprache, damit Katalog und Fallback schon tragen.
6. Akademie-Screenshots neu, sobald die Oberfläche in der jeweiligen Sprache steht.

### Fremdwerkzeuge

| Werkzeug | Rolle |
|----------|--------|
| **Poedit**, freie Ausgabe | JSON-Kataloge am Arbeitsplatz. Kostenlos, ohne Konto, lokaler Übersetzungsspeicher. |
| **Browser-Übersetzung** | Nur vorbereitet. Firefox übersetzt auf dem Gerät. |

Poedit Pro und die Seitenübersetzung von Chrome, Edge und Safari gehören nicht dazu. CRM-Seiten enthalten Kundendaten, Belege und Mails.

---

## Ist (kurz, 2026-12-19)

| Ort | Stand |
|-----|--------|
| Oberfläche | fest Deutsch, `html lang="de"` in `views/layout/app.php` und `views/login.php` |
| Sprachwahl | keine |
| Kataloge CRM | keine. Akademie hat `docs/akademie/locales/de/` |
| Profil | `views/modules/profile.php` ohne Sprache |
| Belegdruck | `views/print/voucher-document.php`, feste deutsche Texte in `VoucherDocumentPrintService` |
| Briefpapier | `LetterheadRenderer` mit `lang="de"` |
| Interne Drucke | UStVA, SuSa, BWA, Kassenbuch, Kontoauszug deutsch |
| Mailvorlagen | deutsch, teils in Einstellungen editierbar |

---

## Abnahme (Mensch)

1. Widget stellt die Oberfläche auf Englisch. Menü und Speichern-Button sind englisch. Fehlende Texte bleiben deutsch.
2. Zweiter Benutzer derselben Instanz kann Deutsch behalten.
3. Datum in Liste und Beleg bleibt `03.04.2026`.
4. Name, Betrag und Belegnummer bleiben unverändert, auch wenn der Browser die Seite übersetzt.
5. Kontakt mit Dokumentsprache Englisch: neue Rechnung und Begleitmail englisch, Datum weiter `TT.MM.JJJJ`.
6. Bereits ausgegebene Rechnung behält ihre Sprache beim erneuten Druck.
7. UStVA, DATEV und ELSTER bleiben deutsch bzw. maschinell.
8. Kein Übersetzungsdienst und kein Poedit Pro im Betrieb nötig.
