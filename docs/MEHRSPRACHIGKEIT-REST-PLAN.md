# CRM-Mehrsprachigkeit — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Ziel: Oberflächensprache und Dokumentsprache wählbar. Speicherung, DATEV und ELSTER bleiben unverändert.  
> Datum: [`DATUMSANZEIGE-REST-PLAN.md`](DATUMSANZEIGE-REST-PLAN.md) · Akademie: [`akademie/locales/README.md`](akademie/locales/README.md).  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md).  
> **Nicht** diese Serie: DATEV/EXTF · ELSTER-XML · Mobile-App · Cloud-Übersetzer · freie Notizen und Mailtexte automatisch übersetzen.

Stand: **2026-12-22** — **ML0–ML9 ✅** Closeout. Serie **ML0–ML9 ✅**. Smoke Mensch auf Dev nach dem Hochladen, Liste in diesem Plan. Datumshelfer DF2 und Serie DF0–DF7 stehen.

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
| ML1 | [x] 2026-12-21 Bestand: UI-Texte, Druck, Mails, geschützte Werte |
| ML2 | [x] 2026-12-21 Katalog laden, Sprache ermitteln, Fallback Deutsch |
| ML3 | [x] 2026-12-21 Widget, Login, Profil, Speichern je Benutzer |
| ML4 | [x] 2026-12-21 Rahmen übersetzen: Menü, Buttons, Login, Profil · Kataloge `de` + `en` |
| ML5 | [x] 2026-12-21 `lang` und `translate="no"` |
| ML6 | [x] 2026-12-22 Übrige CRM-Masken und Skripte |
| ML7 | [x] 2026-12-22 Dokumentsprache: Instanz, Kontakt, Beleg |
| ML8 | [x] 2026-12-22 Kundenbeleg, PDF und Begleitmail in Dokumentsprache |
| ML9 | [x] 2026-12-22 Guard + Akademie-Hinweis + Closeout |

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

1. Datumshelfer DF2 steht, Anzeige `TT.MM.JJJJ` ist zentral. Serie DF0–DF7 ist geschlossen.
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

## Ist (kurz, 2026-12-21)

| Ort | Stand |
|-----|--------|
| Oberfläche | Rahmen, Login, Kontoseiten, Kontakte, Dienstleistungen / Auftrag, Warenwirtschaft, Buchhaltungsmasken, Registerkasse, HR / Zeit / Lohn, Kommunikation, Website-Verwaltung, Einstellungen, öffentliche Seiten (Termin, Kiosk, Rekrut, Wartung, Installer), KDV / Import, Kichel und die CRM-Skripte folgen der Oberflächensprache bzw. Cookie/Instanz. |
| Sprachwahl | Widget in der Leiste, auf der Login-Seite und unter Mein Profil. Speichern mit CSRF, danach Seite neu laden. Dokumentsprache: Instanz unter Belegdarstellung, Vorgabe am Kontakt, Feld am Beleg. Ausgabe sperrt die Sprache |
| Kataloge CRM | `locales/de/` und `locales/en/`, Rahmen in `frame.json`, Kontakte in `contacts.json`, Auftrag in `orders.json`, Warenwirtschaft in `warehouse.json`, Buchhaltung in `accounting.json`, Registerkasse in `cash.json`, HR / Zeit / Lohn in `hr.json`, Kommunikation in `communication.json`, Website in `website.json`, Einstellungen in `settings.json`, Öffentlich in `public.json`, KDV / Import in `kdv.json`, Kichel in `kichel.json`, Skripte in `scripts.json`, Kundenbeleg in `documents.json`. Menü, Login, Profil, Dashboard-Kacheln, die ML6-Masken und die Skripttexte folgen der Oberflächensprache. Der Kundenbeleg folgt der Dokumentsprache |
| Profil | `views/modules/profile.php` mit Sprachwahl |
| Belegdruck | `views/print/voucher-document.php`, PDF und Begleitmail folgen der gespeicherten Dokumentsprache |
| Briefpapier | `LetterheadRenderer` mit `lang="de"` |
| Interne Drucke | UStVA, SuSa, BWA, Kassenbuch, Kontoauszug deutsch |
| Mailvorlagen | Begleitmail und unveränderte Mahnstufen folgen der Dokumentsprache. Andere Vorlagen bleiben deutsch bzw. gespeicherter Wortlaut |
| Datum | `DateDisplay` / DF0–DF7. FiBu und Beleg bleiben `TT.MM.JJJJ` |
| Geschützte Werte | `translate="no"` an Name, Betrag, Datum, IBAN, Belegnummer und Steuernummer. Browser-Übersetzung bleibt Lesehilfe |

Das ausführliche Inventar steht unter **ML1 · Bestand**.

---

## ML1 · Bestand (2026-12-21)

Nur gelesen. Kein UI-Umbau. Kein Katalog, keine Sprachwahl, keine Dokumentsprache.

Lesart: **fest** = deutscher Text im Code · **editierbar** = Instanz speichert den Wortlaut · **Wert** = Name, Betrag, Nummer, Datum, kein Katalogtext.

Umfang der Suche: 242 PHP-Views, 697 PHP-Dateien unter `src/`, 62 Skripte unter `assets/js/`. 220 Views enthalten Umlaute oder „Speichern“. 569 `src/`-Dateien enthalten Umlaute in einfachen Anführungszeichen. 41 JS-Dateien enthalten deutsche Oberflächentexte. Seitentitel der angemeldeten Masken setzt `index.php` fest auf Deutsch.

### Grundlage

| Ort | Stand |
|-----|--------|
| Rahmen | `views/layout/app.php`: `lang="de"`, Leiste, Benutzermenü „Mein Profil“ / „Abmelden“, Support-Banner, Firmenwechsel |
| Login und Konto | `views/login.php`, `forgot-password.php`, `reset-password.php`, `register.php`, `activate-account.php`, `mailbox-password-set.php`, `app-connect.php`, `support-zugang.php` |
| Profil | `views/modules/profile.php`: Benutzername, Anzeigename, E-Mail, Rolle. Kein Sprachfeld |
| Benutzer | `dg_users` ohne Oberflächensprache. Rolle über `CrmRole::label` |
| Kontakt | `dg_contacts` mit Name, Steuernummer, USt-IdNr., Notiz. Keine Dokumentsprache |
| Beleg | `invoice_number`, `document_kind`, `document_status`. Kein Sprachfeld, keine gespeicherte Ausgabesprache |
| Menü | `MenuRegistry`: feste deutsche `label`. Bereiche Navigation, Dienstleistungen, HR, Warenwirtschaft, Kommunikation, Website, Buchhaltung, Registerkasse, KDV, Einstellungen |
| Einstellungsmenü | `SettingsRegistry`: feste deutsche Bereichs- und Tab-Labels plus Lead-Texte |
| Katalog CRM | fehlt. `View` escaped nur. Kein `t()` und kein JSON unter `locales/` |
| Akademie | `docs/akademie/locales/de/` nur für Schulungstexte. Kein `locales/en/` |
| Datum | Speicherung ISO. Anzeige über `DateDisplay`. FiBu, Belegdruck und PDF bleiben `TT.MM.JJJJ`. Monatsnamen im Helfer sind deutsch |
| Browser | kein `translate="no"`. Seiten sagen `lang="de"` |

Wiederkehrende Button- und Linkwörter in den Views, fest Deutsch: Speichern, Abbrechen, Löschen, Bearbeiten, Anzeigen, Drucken, Suchen, Zurück, Senden, Übernehmen. Dieselben Wörter stehen in PHP-Meldungen und in JS.

### Rahmen — später ML4

| Ort | Texte |
|-----|--------|
| `MenuRegistry` | Modul- und Bereichsnamen, Dashboard, Import-Freigabe, Media, Einstellungen |
| `SettingsRegistry` | Gruppen und Tabs der Einstellungen |
| `views/layout/app.php` | Benutzermenü, Support-Banner, Firmenwechsel |
| `views/dashboard.php` | Begrüßung, Kacheln aus dem Menü, Import-Hinweis |
| `views/login.php` und Kontoseiten | Anmelden, Passwort, Registrierung, Aktivierung |
| `views/modules/profile.php` | Mein Profil |
| `index.php` | Seitentitel |
| `views/partials/flash.php`, `back-nav.php`, `list-pagination-nav.php` | Rückmeldungen und Blättern |
| `assets/js/admin.js` | Rahmen-Skript, soweit sichtbare Texte |

Kichel-Knopf und Platzhalter in `views/partials/kichel-widget.php` gehören zum sichtbaren Rahmen. Die Antworten selbst sind ML6.

### Übrige Masken — später ML6

Nach diesem Inventar darf ML6 in Blöcke geteilt werden. Jeder Block bleibt eine eigene Session. Feste Texte sitzen in der View und oft zusätzlich in der Fachklasse (`*Label`, `options()`, Flash, Exception-Text).

| Block | Orte |
|-------|------|
| Kontakte | `kontakte.php`, `kontakte-form.php`, `kontakte-detail.php`, Import-Partials, Unterschrift, Akte |
| Dienstleistungen / Auftrag | Belegliste mit Fokus, `auftraege*.php`, `auftrag.php`, Zeitplan-Partials, öffentliche Seite Kundenstand |
| Warenwirtschaft | Artikel, Lager, Rezeptur, Fließlinie, Maschinen, Reklamation |
| Buchhaltung Masken | Belegformular, OPOS, Bank, Kasse intern, Journal, Anlagenbuch, Gutscheine, Auswertungsseiten im CRM |
| Registerkasse | Bons, Journal, Sitzung, Tagesabschluss, TSE, Meldung |
| HR / Zeit / Lohn | Akademie-Oberfläche, Abteilung, Team, Stellen, Bewerber, Verträge, Zeiterfassung, Lohnmasken |
| Kommunikation | Post, Telefon, Dokumentenverfasser, Videos, Social-Publish |
| Website-Verwaltung | Seiten, Formulare, Menü, Design, Statistik, Flyer. Seiteninhalt bleibt Instanztext |
| Einstellungen | alle `views/settings/tab-*.php` |
| Öffentlich CRM | Terminbuchung, Kiosk, Recruiting `/rekrut`, Wartung, Installer `bin/install.php` |
| KDV / Import | KDV-Seiten, Import-Freigabe |
| Kichel | Widget-Texte, Protokoll, Super-Kichel |
| Skripte | die 41 JS-Dateien mit deutschen Dialogen, Platzhaltern und Fehlern, darunter Beleg, Post, Lager, Website-Editor, Terminbuchung |

Status- und Artlabels, fest Deutsch, Beispiele: `VoucherDocumentKind` (Angebot bis Schlussrechnung), `VoucherRepository::voucherTypeOptions` (darunter Kundengutschrift), `VoucherDocumentStatus`, `MailFolderLabels` (Posteingang, Gesendet, Papierkorb).

### Druck — später ML8, interne Drucke bleiben deutsch (E8)

Kundenbeleg, eine View für Bildschirm, Mail-Fragment und PDF:

| Ort | Stand |
|-----|--------|
| `views/print/voucher-document.php` | feste Wörter: Nr., Datum, gültig bis, Lieferdatum, Positionen, Summen, Zahlbetrag, Zahlungsinformationen, IBAN |
| `VoucherDocumentPrintService` | Artlabel, Standard-Einleitung, Pflichtzeilen `USt-IdNr.` / `Steuernummer`, Bankblock |
| `VoucherDocumentPdfService` | dasselbe HTML über Dompdf |
| `VoucherDocumentKind::defaultPositionIntroText` / `defaultPositionFooterText` | deutscher Vor- und Nachsatz je Belegart, am Beleg überschreibbar |
| Rechtshinweise | `VoucherDocumentLegalClause` feste deutsche Labels und Texte, Auswahl am Beleg |
| Zahlungsbedingungen | `PaymentTermsService` und gespeicherte Stufen-Labels |
| Kundengutschrift | Belegart `credit`, Druck über dieselbe Beleg-View |
| `AccountingPrintService` | Hülle `lang="de"`, Knopf „Nur Browser-Druck / PDF“, Fuß „erstellt“ |

Interne Drucke, bleiben deutsch: `views/print/ustva.php`, `susa.php`, `bwa.php`, `auswertungen.php`, `kassenbuch.php`, `kontoauszug.php`. Dazu Inventur `inventur-zaehlliste.php`, Bon `CashReceiptPrintService`, Lohnzettel, Arbeitsvertrag und Personalereignis über `LetterheadRenderer`.

Journal, DATEV und ELSTER sind E8 bzw. Maschinenformat und gehören nicht in die Dokumentsprache.

### Mails

Begleitmail zum Kundenbeleg folgt später der Dokumentsprache (E7). Andere Mails bleiben in dieser Serie bei ihrem heutigen deutschen bzw. gespeicherten Wortlaut, außer ML6 zieht sichtbare CRM-Hinweise nach.

| Ort | Stand |
|-----|--------|
| `VoucherDocumentMailService` | Empfänger, Betreff und Einleitung. Leer nimmt `defaultEmailSubject` / `defaultEmailIntro`. Einleitung im Formular änderbar |
| `DunningService` + `AccountingPaymentSettings` | drei Stufen, Standard deutsch, in den Einstellungen editierbar. Token setzen Nummer, Datum `TT.MM.JJJJ`, Betrag |
| `NotificationTemplateSettings` | Terminbestätigung, Storno, interne Buchung. Standard deutsch, editierbar. Weitere eigene Vorlagen möglich |
| `CalendarEmailLayout` | HTML-Hülle `lang="de"` |
| `CalendarEmailTokens` | Termin-Datum deutsch über `DateDisplay` |
| Passwort, Einladung, App-Zugang | `PasswordResetService`, `StaffAccessInviteService` feste deutsche Sätze |
| Intern / Fach | Recruiting, Urlaub, Überstunden, Kiosk-PIN, ELSTER-Zertifikat, Website-Formular, KDV-Mails, Akademie-HR |
| Postfach | `PostMailComposer` zitiert mit „Datum:“ / „Am … schrieb“. Eingehender Text bleibt Original (E10) |

`MailFolderLabels` übersetzt IMAP-Ordnernamen für die Oberfläche, nicht den Nachrichteninhalt.

### Geschützte Werte — später ML5

Heute ohne `translate="no"`. Der Wert selbst darf sich bei Sprachwechsel nicht ändern.

| Wert | Wo sichtbar |
|------|-------------|
| Name | Kontakt, Benutzer, Firma, Empfängerblock im Beleg, Anzeigename in der Leiste |
| Betrag | Listen und Beleg, Schreibweise `1.234,56` oft mit `€`. `VoucherRepository::formatMoney` |
| IBAN / BIC | Bankkarte am Kontakt, Zahlungsblock im Beleg, Überweisungen |
| Belegnummer | `invoice_number` in Liste, Maske, Druck, Mailbetreff, Mahnung |
| Steuernummer / USt-IdNr. | Firmendaten, Kontakt, Pflichtzeilen im Belegdruck |
| Datum | `TT.MM.JJJJ` bzw. mit Uhrzeit, nach DF. Belegdatum bleibt so, auch bei anderer Dokumentsprache (E9) |

`document_intro_text`, `document_footer_text`, Positionsbezeichnung, Kontaktnotiz und freier Mailtext sind Freitext (E10). ML8 übersetzt die festen Druckwörter, nicht diesen Freitext.

### Nicht in ML1–ML9

DATEV/EXTF, ELSTER-XML, DSFinV-K-Nutzdaten, Mobile-App, Shop, automatische Übersetzung von Notizen und eingehenden Mails, Website-Seiteninhalt der Instanz, Akademie-Videoinhalt. ML2 lädt den Katalog. ML4 zieht den Rahmen. ML6 die Blöcke oben. ML8 den Kundenbeleg.

---

## ML2 · Katalog und Sprache (2026-12-21)

`src/Ui/UiLocale.php`, Durchreichung in `View::t`. Selftest: `php bin/mehrsprachigkeit-ml2-selftest.php`. Kein Widget, kein UI-Umbau.

| Aufruf | Wirkung |
|--------|---------|
| Katalog | JSON unter `locales/{sprache}/`. Mehrere Dateien werden zusammengeführt. Verschachtelte Schlüssel werden mit Punkt gelesen. |
| Sprache | Angemeldet: `dg_users.ui_locale`. Sonst Cookie `dg_ui_locale` vor dem Login. Sonst Instanzstandard `de`. |
| `t` | Text der aktuellen Sprache. Fehlt er, gilt Deutsch. Fehlt auch Deutsch, bleibt die Ausgabe leer. Der Schlüssel erscheint nicht. |
| Welle 1 | `de` und `en`. Andere Codes fallen durch. |

Migration `192_user_ui_locale.sql` legt die Spalte an. Speichern der Wahl ist ML3. Die sichtbaren Masken bleiben deutsch, bis ML4 den Rahmen auf den Katalog zieht.

---

## ML3 · Sprachwahl (2026-12-21)

Widget links neben dem Benutzermenü, dieselbe Wahl auf der Login-Seite und unter Mein Profil. Selftest: `php bin/mehrsprachigkeit-ml3-selftest.php`.

| Ort | Wirkung |
|-----|---------|
| Leiste | Auswahl in `.dg-adminbar__right`, links neben dem Benutzermenü. Wechsel lädt die Seite neu. |
| Login | Wahl vor der Anmeldung, Cookie `dg_ui_locale`. |
| Profil | Wahl mit Speichern. Angemeldet gilt `dg_users.ui_locale`. |
| Schutz | POST `/ui-locale` mit CSRF. Rücksprung nur auf eigene Pfade. |

Die Wahl wird gespeichert. Menü, Buttons und die übrigen Masken bleiben deutsch, bis ML4 den Rahmen auf den Katalog zieht. Fehlende Texte bleiben deutsch. `html lang` folgt in ML5.

---

## ML4 · Rahmen (2026-12-21)

Menü, Einstellungsnavigation, Leiste, Dashboard, Login, Kontoseiten und Profil lesen `locales/{sprache}/frame.json`. Selftest: `php bin/mehrsprachigkeit-ml4-selftest.php`. Pflege mit freiem Poedit: `locales/README.md`.

| Ort | Wirkung |
|-----|---------|
| Seitenleiste und Kacheln | Bezeichnung und Kacheltext aus dem Katalog. Die Menüquelle bleibt deutsch, damit Suche und Prüfungen gleich bleiben. |
| Einstellungen | Bereich, Reiter und Hinweistext folgen der Oberflächensprache. Die Maske selbst folgt in ML6. |
| Login und Kontoseiten | Anmeldung, Passwort, Registrierung, Aktivierung, Postfach-Passwort, App-Verbinden, Support-Zugang. |
| Profil und Leiste | Mein Profil, Abmelden, Firmenwechsel, Support-Hinweis. |
| Rückfall | Fehlt Englisch, bleibt der deutsche Text. Der Schlüssel erscheint nicht. |

Maskentitel wie „Kontakt bearbeiten“ und die Felder der Fachmasken bleiben deutsch bis ML6. Speichern in diesen Masken ebenfalls. `html lang` und `translate="no"` folgen in ML5. Datum bleibt `TT.MM.JJJJ`.

---

## ML5 · Seitensprache und geschützte Werte (2026-12-21)

`html lang` folgt der Oberflächensprache. Selftest: `php bin/mehrsprachigkeit-ml5-selftest.php`.

| Ort | Wirkung |
|-----|---------|
| Rahmen, Login, Kontoseiten | `lang` ist `de` oder `en`, je nach Wahl. |
| Name, Betrag, Datum, IBAN, Belegnummer, Steuernummer | `translate="no"`. Der sichtbare Wert bleibt, auch wenn der Browser die Seite übersetzt. |
| Datum | weiter `TT.MM.JJJJ`. Der Datumshelfer liefert weiter reinen Text. |
| Druck | Kundenbeleg folgt der gespeicherten Dokumentsprache (ML8). Interne Drucke bleiben `lang="de"`. Geschützte Werte im Beleg sind markiert. |
| Öffentliche Website, Kiosk, Wartung | folgen Cookie oder Instanzsprache (Block Öffentlich / ML6). |

---

## ML6 · Kontakte (2026-12-21)

Erster Block der übrigen Masken. Selftest: `php bin/mehrsprachigkeit-ml6-selftest.php`. ML6 bleibt offen, bis die weiteren Blöcke folgen.

| Ort | Wirkung |
|-----|---------|
| Liste, Formular, Detail, Import-Prüflisten | Feste Wörter, Hinweise und Maskentitel lesen `locales/{sprache}/contacts.json`. |
| Mitarbeiterdaten, Unterschrift, Akte, Zugang, Vertrag erzeugen | Beschriftungen folgen der Oberflächensprache. Gespeicherte Anredewerte bleiben `Herr`, `Frau`, `Divers`, `Firma`, `Team`. |
| Rückmeldungen | Feste Kontakthinweise und bekannte Fachmeldungen folgen der Oberflächensprache. Unbekannter Wortlaut bleibt deutsch. |
| Geschützt | Name, Steuernummer, IBAN und Datum bleiben Werte. Anzeige weiter `TT.MM.JJJJ`. |
| Offen in ML6 | KDV / Import, Kichel, Skripte. |

Arbeitsvertrag, Abmahnung und Kündigung bleiben als Dokument deutsch. Die Dokumentsprache folgt in ML7 und ML8.

## ML6 · Dienstleistungen / Auftrag (2026-12-21)

Zweiter Block der übrigen Masken. Selftest: `php bin/mehrsprachigkeit-ml6-orders-selftest.php`. ML6 bleibt offen, bis die weiteren Blöcke folgen.

| Ort | Wirkung |
|-----|---------|
| Belegliste mit Fokus, Auftragsliste, Akte, Board, Auswertung, Pipeline, Zeitplan | Feste Wörter, Hinweise und Maskentitel lesen `locales/{sprache}/orders.json`. |
| Kundenstand | Öffentliche Seite folgt Cookie oder Instanzsprache. Bezeichnung des Auftrags bleibt gespeicherter Text. |
| Rückmeldungen | Bekannte Auftragshinweise folgen der Oberflächensprache. Unbekannter Wortlaut bleibt deutsch. |
| Geschützt | Eigene Standbezeichnung der Instanz, Name, Nummer und Datum bleiben. Anzeige weiter `TT.MM.JJJJ`. CSV bleibt deutsch. |
| Offen in ML6 | KDV / Import, Kichel, Skripte. |

## ML6 · Warenwirtschaft (2026-12-21)

Dritter Block der übrigen Masken. Selftest: `php bin/mehrsprachigkeit-ml6-warehouse-selftest.php`. ML6 bleibt offen, bis die weiteren Blöcke folgen.

| Ort | Wirkung |
|-----|---------|
| Artikel, Lager, Rezeptur, Maschinen, Fließlinien, Reklamation | Feste Wörter, Hinweise und Maskentitel lesen `locales/{sprache}/warehouse.json`. |
| Rückmeldungen | Bekannte Warenwirtschaftshinweise folgen der Oberflächensprache. Unbekannter Wortlaut bleibt deutsch. |
| Geschützt | Artikelname, Nummer, eigener Merkmalstext und Datum bleiben. Anzeige weiter `TT.MM.JJJJ`. Lager-CSV und Maschinen-CSV bleiben deutsch. Inventurdruck bleibt deutsch. |
| Später | Lagerstruktur und Einheiten folgen im Block Einstellungen. Sichtbare Skripttexte folgen im Block Skripte. |
| Offen in ML6 | KDV / Import, Kichel, Skripte. |

## ML6 · Buchhaltung Masken (2026-12-21)

Vierter Block der übrigen Masken. Selftest: `php bin/mehrsprachigkeit-ml6-accounting-selftest.php`. ML6 bleibt offen, bis die weiteren Blöcke folgen.

| Ort | Wirkung |
|-----|---------|
| Belegformular, OPOS, Bank, Kassenbuch, Journal, Anlagenbuch, Anschaffungsrechner, Gutscheine, Auswertungsseiten im CRM | Feste Wörter, Hinweise und Maskentitel lesen `locales/{sprache}/accounting.json`. |
| Rückmeldungen | Bekannte Buchhaltungshinweise folgen der Oberflächensprache. Unbekannter Wortlaut bleibt deutsch. |
| Geschützt | Name, Betrag, IBAN, Belegnummer und Datum bleiben. Anzeige weiter `TT.MM.JJJJ`. Interne Drucke (UStVA, SuSa, BWA, Kassenbuch, Journal) bleiben deutsch (E8). |
| Offen in ML6 | KDV / Import, Kichel, Skripte. |

## ML6 · Registerkasse (2026-12-21)

Fünfter Block der übrigen Masken. Selftest: `php bin/mehrsprachigkeit-ml6-cash-selftest.php`. ML6 bleibt offen, bis die weiteren Blöcke folgen.

| Ort | Wirkung |
|-----|---------|
| Filialen, Kassen, Bons, Journal, Sitzung, Tagesabschluss, TSE, Meldung, Registerkasse-FiBu | Feste Wörter, Hinweise und Maskentitel lesen `locales/{sprache}/cash.json`. |
| Rückmeldungen | Bekannte Registerkassenhinweise folgen der Oberflächensprache. Unbekannter Wortlaut bleibt deutsch. |
| Geschützt | Name, Betrag, Bonnummer und Datum bleiben. Anzeige weiter `TT.MM.JJJJ`. Bon-Druck und DSFinV-K bleiben deutsch. |
| Offen in ML6 | KDV / Import, Kichel, Skripte. |

## ML6 · HR / Zeit / Lohn (2026-12-21)

Sechster Block der übrigen Masken. Selftest: `php bin/mehrsprachigkeit-ml6-hr-selftest.php`. ML6 bleibt offen, bis die weiteren Blöcke folgen.

| Ort | Wirkung |
|-----|---------|
| Akademie, Abteilung, Team, Stellen, Bewerber, Vertragsvorlagen, Zeiterfassung, Lohnmasken | Feste Wörter, Hinweise und Maskentitel lesen `locales/{sprache}/hr.json`. |
| Rückmeldungen | Bekannte HR-/Zeit-/Lohn-Hinweise folgen der Oberflächensprache. Unbekannter Wortlaut bleibt deutsch. |
| Geschützt | Name, Betrag, Personalnummer, IBAN und Datum bleiben. Anzeige weiter `TT.MM.JJJJ`. Lohnzettel, Arbeitsvertrag und Personalereignis-Druck bleiben deutsch. |
| Später | Recruiting-Einstellungen und Lohn-Einstellungen folgen im Block Einstellungen. Öffentliche Bewerbungsseite und Kiosk: Block Öffentlich ✅. |
| Offen in ML6 | KDV / Import, Kichel, Skripte. |


## ML6 · Kommunikation (2026-12-21)

Siebter Block der übrigen Masken. Selftest: `php bin/mehrsprachigkeit-ml6-communication-selftest.php`. ML6 bleibt offen, bis die weiteren Blöcke folgen.

| Ort | Wirkung |
|-----|---------|
| Post, Telefon, Dokumentenverfasser, Videos / Social-Publish | Feste Wörter, Hinweise und Maskentitel lesen `locales/{sprache}/communication.json`. |
| IMAP-Ordnerlabels | `MailFolderLabels` zeigt bekannte Ordnernamen in der Oberflächensprache. |
| Rückmeldungen | Bekannte Kommunikationshinweise folgen der Oberflächensprache. Unbekannter Wortlaut bleibt deutsch. |
| Geschützt | Name, E-Mail-Adresse, Betreff-Freitext, Nachrichteninhalt und Datum bleiben. Anzeige weiter `TT.MM.JJJJ`. Eingehende Mails und Briefdruck bleiben deutsch bzw. Original. |
| Offen in ML6 | KDV / Import, Kichel, Skripte. |


## ML6 · Website-Verwaltung (2026-12-21)

Achter Block der übrigen Masken. Selftest: `php bin/mehrsprachigkeit-ml6-website-selftest.php`. ML6 bleibt offen, bis die weiteren Blöcke folgen.

| Ort | Wirkung |
|-----|---------|
| Seiten, Seitenformular, Rechtstext-Variante, Formulare, Formular-Editor, Eingänge, Menü, Kopf & Fuß, Design, Statistik, Gutschein-Flyer | Feste Wörter, Hinweise und Maskentitel lesen `locales/{sprache}/website.json`. |
| Rückmeldungen | Bekannte Website-Hinweise folgen der Oberflächensprache. Unbekannter Wortlaut bleibt deutsch. |
| Geschützt | Seiteninhalt, Formulardefinitionen, Menübeschriftungen der Instanz und Datum bleiben. Anzeige weiter `TT.MM.JJJJ`. |
| Öffentlich | Öffentliche Website, Wartung und Kiosk folgen Cookie/Instanz (Block Öffentlich ✅). Website-Import-Freigabe folgt im Block KDV / Import. Skript-Dialoge folgen im Block Skripte. |
| Offen in ML6 | KDV / Import, Kichel, Skripte. |

## ML6 · Einstellungen (2026-12-21)

Neunter Block der übrigen Masken. Selftest: `php bin/mehrsprachigkeit-ml6-settings-selftest.php`. ML6 bleibt offen, bis die weiteren Blöcke folgen.

| Ort | Wirkung |
|-----|---------|
| Einstellungs-Reiter unter `views/settings/tab-*.php` und Partials | Feste Wörter, Hinweise und Maskentitel lesen `locales/{sprache}/settings.json`. |
| Bereits Modul | TSE und Registerkasse-FiBu bleiben bei `CashRegisterUiText` / `cash.json`. Artikelkatalog bleibt bei `WarehouseUiText` / `warehouse.json`. |
| Rückmeldungen | Bekannte Einstellungshinweise folgen der Oberflächensprache. Unbekannter Wortlaut bleibt deutsch. |
| Geschützt | Firmendaten, Nummern, Instanztexte, gespeicherte Vorlagen und Datum bleiben. Anzeige weiter `TT.MM.JJJJ`. |
| Offen in ML6 | KDV / Import, Kichel, Skripte. |

## ML6 · Öffentlich CRM (2026-12-21)

Zehnter Block der übrigen Masken. Selftest: `php bin/mehrsprachigkeit-ml6-public-selftest.php`. ML6 bleibt offen, bis die weiteren Blöcke folgen.

| Ort | Wirkung |
|-----|---------|
| Terminbuchung, Kiosk `/stempeluhr`, Recruiting `/rekrut`, Wartung, Installer `bin/install.php` | Feste Wörter, Hinweise und Maskentitel lesen `locales/{sprache}/public.json`. |
| Sprache | Cookie oder Instanzstandard — ohne CRM-Login. `html lang` folgt. |
| Rückmeldungen | Bekannte öffentliche Hinweise und API-Meldungen folgen der Sprache. Unbekannter Wortlaut bleibt deutsch. |
| Geschützt | Stelleninhalt, Firmenname, Instanz-Wartungstext (wenn abweichend vom Standard), Erfolgskommentar der Buchung und Datum bleiben. Anzeige weiter `TT.MM.JJJJ`. |
| Offen in ML6 | Skripte. |

## ML6 · KDV / Import (2026-12-22)

Elfter Block der übrigen Masken. Selftest: `php bin/mehrsprachigkeit-ml6-kdv-selftest.php`. ML6 bleibt offen, bis die weiteren Blöcke folgen.

| Ort | Wirkung |
|-----|---------|
| KDV-Übersicht, SaaS-Kunden, Kundenakte, Bereitstellung, Rumpf-WJ, Umfirmierung, Support-Freigaben | Feste Wörter, Hinweise und Maskentitel lesen `locales/{sprache}/kdv.json`. |
| Import-Freigabe, Website-Import prüfen, Support-Freigabe, Bildschirm zuschauen | Dieselben Kataloge. Dashboard-Importhinweis liest Titel und Prüfsatz aus dem Katalog. |
| Rückmeldungen | Bekannte KDV-, Import- und Support-Hinweise folgen der Oberflächensprache. Unbekannter Wortlaut bleibt deutsch. |
| Geschützt | Firmenname, Domain, Lizenzschlüssel, Betrag und Datum bleiben. Anzeige weiter `TT.MM.JJJJ`. Fachklassen speichern weiter den deutschen Wortlaut. |
| Später | Sichtbare Skripttexte (`kdv-contact-picker.js`, `support-screen-share.js`) folgen im Block Skripte. |
| Offen in ML6 | Skripte. |

## ML6 · Kichel (2026-12-22)

Zwölfter Block der übrigen Masken. Selftest: `php bin/mehrsprachigkeit-ml6-kichel-selftest.php`. ML6 bleibt offen, bis der Block Skripte folgt.

| Ort | Wirkung |
|-----|---------|
| Widget-Rest, Hinweis, Protokoll, Super-Kichel | Feste Wörter, Hinweise und Maskentitel lesen `locales/{sprache}/kichel.json`. Rahmenknopf und Platzhalter bleiben beim Rahmenkatalog. |
| Hilfe-Chrome | Feste Rückfragen, Ladehinweise, Quellenüberschrift und Aktionsbeschriftungen folgen der Oberflächensprache. Stichwortfragen bleiben deutsch, damit die Wissenssuche trifft. |
| Rückmeldungen | Bekannte Kichel- und Protokollhinweise folgen der Oberflächensprache. Unbekannter Wortlaut bleibt deutsch. |
| Geschützt | Frage, Antworttext, Benutzername, Wissensantwort und Datum bleiben. Anzeige weiter `TT.MM.JJJJ`. Das Protokoll speichert weiter den deutschen Fachwortlaut. |
| Danach | Skripte. |

## ML6 · Skripte (2026-12-22)

Letzter Block der übrigen Masken. Selftest: `php bin/mehrsprachigkeit-ml6-scripts-selftest.php`. Damit ist ML6 geschlossen.

| Ort | Wirkung |
|-----|---------|
| CRM-Skripte unter `assets/js/` | Dialoge, Platzhalter, Leerzustände und Fehler lesen `locales/{sprache}/scripts.json` über `dgScriptText`. Fehlt Englisch, bleibt der deutsche Rückfall. |
| Seiten ohne Rahmenkopf | Installer und Gerätevorschau geben dieselbe Karte aus. Kichel und die öffentliche Terminbuchung bleiben bei ihren eigenen Katalogtexten. |
| Geschützt | Datum weiter `TT.MM.JJJJ`. Gespeicherte Einheit `Stück`, Website- und Formular-Starttexte, Zahlungsbedingungen am Beleg und die Briefanrede bleiben deutsch. Kichel-Stichwortfragen bleiben deutsch. |
| Rückfall | Unbekannter Wortlaut bleibt deutsch. Der Schlüssel erscheint nicht. |

## ML7 · Dokumentsprache (2026-12-22)

Instanzstandard, Kontaktvorgabe und Belegfeld. Selftest: `php bin/mehrsprachigkeit-ml7-selftest.php`. Druck, PDF und Begleitmail folgen der gespeicherten Sprache seit ML8.

| Ort | Wirkung |
|-----|---------|
| Einstellungen → Belegdarstellung | Instanzstandard Deutsch oder Englisch. Unabhängig von der Oberflächensprache. |
| Kontakt | Vorgabe Deutsch, Englisch oder Instanzstandard. Die Akte zeigt die Wahl. |
| Beleg | Feld am Einnahmenbeleg und an der Kundengutschrift. Neu: Kontaktvorgabe, sonst Instanz. Folgebeleg übernimmt den Vorgänger. |
| Ausgabe | Druck, Mail, Mahnung und Status Versendet schreiben die Sprache fest. Späteres Speichern ändert sie nicht. |
| Geschützt | Datum weiter `TT.MM.JJJJ`. Freitext am Beleg bleibt unverändert. |

## ML8 · Kundenbeleg (2026-12-22)

Druck, PDF und Begleitmail folgen der gespeicherten Dokumentsprache. Selftest: `php bin/mehrsprachigkeit-ml8-selftest.php`. Die Oberflächensprache ändert den Beleg nicht.

| Ort | Wirkung |
|-----|---------|
| `views/print/voucher-document.php` | Feste Druckwörter, Artbezeichnung, Summen und Zahlungsblock lesen `locales/{sprache}/documents.json`. `html lang` ist die Dokumentsprache. |
| PDF und Mailfragment | Dasselbe HTML. Dateiname der Art folgt der Dokumentsprache. |
| Begleitmail | Leerer Betreff und leere Einleitung nehmen den Standard in der Dokumentsprache. Eigener Mailtext bleibt. |
| Mahnung | Unveränderter Standardtext der drei Stufen folgt der Dokumentsprache. Geänderter Einstellungstext bleibt. Datum weiter `TT.MM.JJJJ`. |
| Freitext | Einleitung, Nachsatz, Positionsbezeichnung und Kontaktnotiz bleiben, wie gespeichert. Nur der unveränderte Standardvor- und -nachsatz folgt der Dokumentsprache. |
| Intern | UStVA, SuSa, BWA, Kassenbuch, Journal, DATEV und ELSTER bleiben deutsch (E8). Die interne Belegkette auf der Druckvorschau bleibt deutsch. |

## ML9 · Guard und Closeout (2026-12-22)

`php bin/mehrsprachigkeit-ml9-selftest.php` prüft die Kataloge, die Übersetzung, den Kundenbeleg und den Akademie-Hinweis. Sichtbar erscheint der Katalogschlüssel nicht. Fehlt Englisch, bleibt der deutsche Text. Belegdatum, Lieferdatum und Datumshelfer bleiben `TT.MM.JJJJ`, auch wenn Oberfläche oder Dokumentsprache Englisch sind. `04/03/2026` und `03/04/2026` bleiben abgelehnt. DF7 bleibt der FiBu-Guard gegen Roh- und US-Anzeige.

Akademie: [`akademie/VIDEO-REGELN.md`](akademie/VIDEO-REGELN.md) und [`akademie/locales/README.md`](akademie/locales/README.md) verlangen den Screenshot je Oberflächensprache. Bestehende deutsche Clips bleiben, bis sie neu aufgenommen werden. Videoinhalt selbst gehört nicht in diese Serie.

Kein Ausrollen in dieser ID, außer der Mensch das Ausrollen gesondert verlangt. Smoke Mensch bleibt die Liste unten; Abnahme nach dem Hochladen auf Dev `ganz-om.de`.

## Abnahme (Mensch)

1. Widget stellt die Oberfläche auf Englisch. Menü und Speichern-Button sind englisch. Fehlende Texte bleiben deutsch.
2. Zweiter Benutzer derselben Instanz kann Deutsch behalten.
3. Datum in Liste und Beleg bleibt `03.04.2026`.
4. Name, Betrag und Belegnummer bleiben unverändert, auch wenn der Browser die Seite übersetzt.
5. Kontakt mit Dokumentsprache Englisch: neue Rechnung und Begleitmail englisch, Datum weiter `TT.MM.JJJJ`.
6. Bereits ausgegebene Rechnung behält ihre Sprache beim erneuten Druck.
7. UStVA, DATEV und ELSTER bleiben deutsch bzw. maschinell.
8. Kein Übersetzungsdienst und kein Poedit Pro im Betrieb nötig.

## Smoke Mensch (nach ML9, Dev)

Dev ist `ganz-om.de`. Die Abnahme macht der Mensch nach dem Hochladen. Offline-Selftests ersetzen diese Stichprobe nicht.

1. Widget stellt die Oberfläche auf Englisch. Menü und Speichern sind englisch. Kein Katalogschlüssel ist sichtbar.
2. Zweiter Benutzer derselben Instanz behält Deutsch.
3. Datum in Liste und Beleg bleibt `03.04.2026`.
4. Name, Betrag und Belegnummer bleiben, auch wenn der Browser die Seite übersetzt.
5. Kontakt mit Dokumentsprache Englisch: neue Rechnung und Begleitmail englisch, Datum weiter `TT.MM.JJJJ`.
6. Bereits ausgegebene Rechnung behält ihre Sprache beim erneuten Druck.
7. UStVA, DATEV und ELSTER bleiben deutsch bzw. maschinell.
8. Akademie: ein neuer Clip in einer Oberflächensprache braucht den Screenshot derselben Sprache.
