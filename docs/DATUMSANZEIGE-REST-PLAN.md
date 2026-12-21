# Datumsanzeige deutsch — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Ziel: sichtbare Daten **deutsch und eindeutig**. Speicherung bleibt **unverändert**.  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md).  
> **Nicht** diese Serie: DATEV/EXTF-Maschinenformat · ELSTER-XML · DB-Spaltentypen · API-Payloads · Mobile-App · CRM-Mehrsprachigkeit / Sprach-Widget / Dokumentsprache.  
> Mehrsprachigkeit inkl. Dokumentsprache: [`MEHRSPRACHIGKEIT-REST-PLAN.md`](MEHRSPRACHIGKEIT-REST-PLAN.md).

Stand: **2026-12-21** — **DF0–DF7 ✅** Closeout. Serie **DF0–DF7 ✅**. Smoke Mensch auf Dev nach dem Hochladen, Liste in diesem Plan. Abschnitt **Zeitzone und Sprache** festgehalten. Mehrsprachigkeit und Dokumentsprache stehen im eigenen Plan.

---

## Fachziel (eine Story)

Im Hintergrund bleibt jedes Datum ISO (`2026-04-03`, `2026-04-03 11:40:00`).  
Sichtbar für Menschen — gespeichert, eingetippt, vorgeschlagen — gilt:

| Art | Anzeige |
|-----|---------|
| Datum | `03.04.2026` |
| Datum + Uhrzeit | `03.04.2026 11:40` |

Tag und Monat dürfen **nicht** vertauschbar sein. In der **FiBu** ist die Gefahr am größten (Beleg-, Buchungs-, Fälligkeitsdatum).

Die globale Hilfe steht in `DateDisplay` (`formatDateDe`, `formatDateTimeDe`, `parseDateDe`). `View` reicht dieselben Aufrufe durch. FiBu, Mails und die übrige Oberfläche zeigen das Datum deutsch. FiBu bleibt fest `TT.MM.JJJJ`. Der Guard `php bin/datumsanzeige-df7-selftest.php` hält Roh- und US-Anzeige in den FiBu-Views fern. Speicherung bleibt ISO.

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt ausführen.
2. Den **ganzen** Plan lesen. Andere IDs nicht bauen.
3. Speichern, Vergleichen, Export, DATEV, ELSTER, APIs: **immer ISO**.
4. Anzeige/Eingabe/Vorschlag: **nur eindeutige** Formate. FiBu fest `TT.MM.JJJJ`.
5. Verboten sichtbar: `MM/TT`, `TT/MM`, `JJJJ-MM-TT` in FiBu-Masken; freie PHP-Formatzeichen für Endnutzer.
6. Eingabe erst nach eindeutiger Rückwandlung speichern. Unklar → ablehnen, nicht raten.
7. Kein Tenant-Hardcode, keine Plan-Codes in Endnutzer-UI.
8. Reihenfolge **DF0 → DF1 → …** (nicht springen).
9. Agent: Commit + PR, **nicht** mergen.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **Nur Anzeige.** Keine Migration der gespeicherten Werte. |
| E2 | Standard Anzeige: Datum `d.m.Y`, mit Uhrzeit `d.m.Y H:i` (ohne Sekunden). |
| E3 | Eine zentrale Hilfe (Vorschlag: an `View`) für Anzeige **und** Parse. Lokale `formatDateGerman`-Kopien später darauf ziehen. |
| E4 | FiBu (Beleg, Journal, Kasse, Anlage, Abschluss, Mahnung, Druck/PDF): Standard **fest**, unabhängig von optionaler Einstellung. |
| E5 | Einstellung WordPress-ähnlich erlaubt (Vorschau), aber **nur** eindeutige Varianten. Kein `m/d/Y`. Keine freien Formatstrings. |
| E6 | Formular: sichtbar deutsch + Kalender erlaubt; Submit/Hidden weiter ISO **oder** Parse `TT.MM.JJJJ` → ISO vor Validierung. `type="date"` allein reicht nicht (Browser-Locale). |
| E7 | Maschinenformate bleiben: DATEV, ELSTER, EXTF, ISO in URLs/Filtern intern nach Parse. |
| E8 | Import darf weiter mehrere Quellformate **lesen**; die **Anzeige** der Prüfliste bleibt deutsch. |
| E9 | **Sprache**, **Zeitzone** und **Datumsformat** sind drei getrennte Einstellungen. Details: Abschnitt unten. |
| E10 | FiBu-Anzeige und Belegdatum bleiben `TT.MM.JJJJ`, auch wenn Oberfläche oder Dokumentsprache später wechseln. Kein `MM/TT` und kein `TT/MM`. |
| E11 | Reines Datum (Beleg-, Buchungs-, Fälligkeitstag) ist ein Kalendertag. Die Zeitzone verschiebt ihn nicht. Zeitstempel (Mail, Protokoll) nutzen die Anzeige-Zeitzone. |
| E12 | DF2 baut den deutschen Helfer so, dass Locale und Zeitzone später andocken können. DF1–DF7 übersetzen weder Oberfläche noch Belege. |

### Status

| ID | Status |
|----|--------|
| DF0 | [x] 2026-12-19 Plan + TODOS-Verweis |
| DF1 | [x] 2026-12-21 Bestand: FiBu zuerst, dann Mails/Rest (Liste roh vs. schon deutsch) |
| DF2 | [x] 2026-12-21 Zentrale Anzeige + Parse + Selftest |
| DF3 | [x] 2026-12-21 FiBu: Listen, Formulare, Vorschläge, Druck/PDF |
| DF4 | [x] 2026-12-21 Mails: Post, Karte, Akte, Beleg-Mails, Zitat, Einstellungen |
| DF5 | [x] 2026-12-21 Übriges CRM (Protokolle, HR, Zeit, DMS, …) |
| DF6 | [x] 2026-12-21 Einstellung mit Vorschau, nur eindeutige Varianten |
| DF7 | [x] 2026-12-21 Guard gegen Roh-/US-Anzeige in FiBu-Views + Closeout |

Token: 🟢 Docs · 🟡 PHP/UI · 🔴 FiBu/Druck

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).
2. **Ganzen** Plan `docs/DATUMSANZEIGE-REST-PLAN.md` lesen. Danach **nur** die genannte Mini-ID.
3. Nur diese Mini-ID implementieren.
4. Testen (Selftest und/oder Smoke).
5. Plan-Statushaken `[x]` + nötige Docs.
6. Commit, Push, Pull-Request. **Nicht mergen.**

---

## Mini-IDs — Tabelle

| ID | Ziel |
|----|------|
| **DF0** | Dieser Plan existiert; `TODOS.md` verweist darauf. |
| **DF1** | Inventar sichtbarer Daten: FiBu → Mails → Rest. Roh / deutsch / Eingabe / Export. Kein UI-Umbau. |
| **DF2** | `formatDateDe` / `formatDateTimeDe` / `parseDateDe` (Namen im Code festlegen). ISO bleibt intern. Datum und Zeitstempel getrennt halten (E11). Selftest. |
| **DF3** | FiBu-Oberfläche + Belegdruck/PDF auf DF2. Eingabe und Vorschlag deutsch, Speichern ISO. |
| **DF4** | `post.php`, Postfach-Karte, `contact-akte`, Beleg-Mails, KDV-Akte, `tab-email`, Antwortzitat, Sync falls Liste clientseitig. |
| **DF5** | Restliche Rohanzeigen (`created_at` & Co.) auf DF2. |
| **DF6** | Einstellungen: Datums-/Uhrzeitformat + Vorschau. Nur E5-Varianten. FiBu ignoriert Abweichung (E4). Zeitzone höchstens als Anzeige für Zeitstempel, Standard `Europe/Berlin`. Sprache gehört nicht in DF6. |
| **DF7** | Guard/Selftest + Status/TODOS. Closeout. |

---

## DF1 · Bestand (2026-12-21)

Nur gelesen. Kein UI-Umbau. Speicherung bleibt ISO. `View` escaped weiter nur; eine zentrale Anzeigefunktion fehlt.

Lesart der Spalten: **roh** = sichtbarer DB- oder ISO-Wert · **deutsch** = schon `TT.MM.JJJJ` bzw. mit Uhrzeit · **Eingabe** = sichtbares Feld · **Export** = Datei oder Maschinenformat, Anzeige der Prüfliste getrennt.

`type="date"` und `type="datetime-local"` speichern ISO. Die sichtbare Reihenfolge folgt der Browser-Sprache (E6). `type="month"` zeigt Jahr und Monat, keinen Tag.

Leeres oder unlesbares Datum fällt an mehreren Druck- und Listenstellen auf `time()` zurück und zeigt dann den heutigen Tag. DF2 soll das nicht übernehmen: unklar bleibt leer oder Strich.

### Grundlage

| Ort | Stand |
|-----|--------|
| Speicherung / TZ | ISO · `Europe/Berlin` (`config/app.php`, `App::boot`) |
| Sprache | Oberfläche fest Deutsch (`html lang="de"` in `views/layout/app.php`). Keine Sprachwahl. |
| `View` | kein Datumshelfer |
| Zeitraum-Label | `AccountingPeriodFilter`: Jahr, Monatsname, sonst `d.m.Y – d.m.Y`. Die Felder Von/Bis bleiben `type="date"`. |
| Import lesen | `VoucherOposCsvParser::parseDate` akzeptiert u. a. `d.m.Y`, `d/m/Y` und `m/d/Y`. Das Lesen darf mehrere Quellformate (E8). Die Prüfliste muss deutsch bleiben. |

Lokale deutsche Helfer, später auf DF2 ziehen: `DunningService`, `PaymentTermsService`, `PaymentReferenceFormula`, `EmploymentContractContext::formatDateDe`, `NumberRangeHistory::formatDateTime`, `TimeClockService`, `OvertimeLotRepository`, `CalendarWorkingHoursRepository::formatDate`, `GiftVoucherLegal::formatValidUntilDisplay`, `AgendaExporter` (nur Agenda-CSV), dazu `$fmtDate` in Belegliste-nahen Auftragsviews und im Anlagenbuch.

### FiBu — Listen und Masken (DF3)

| Ort | Feld | Stand |
|-----|------|--------|
| Belegliste `buchhaltung-belege.php` | `voucher_date` | deutsch, lokal `date('d.m.Y', strtotime(…))` |
| Belegmaske `buchhaltung-beleg-form.php` | Angelegt | deutsch `d.m.Y H:i` |
| Belegmaske | Belegdatum, Liefer-/Gültig-bis, Bezahlt, neues Zahlungsdatum, Fälligkeit, MHD | Eingabe `type="date"`, Wert ISO |
| Belegmaske | Zahlungsliste `payment_date`, MHD-Hinweis, Mail-Tabelle | roh |
| Belegkette `partials/voucher-document-chain.php` | `voucher_date`, `payment_date` | roh |
| OPOS `buchhaltung-opos.php` | `voucher_date`, `payment_due_date` | roh |
| Bankabgleich `buchhaltung-bankabgleich.php` | `transaction_date` (drei Tabellen) | roh |
| Bank-Treffer `assets/js/bankabgleich-match.js` | `voucher_date` aus `BankReconciliationService` | roh, ISO unverändert durchgereicht |
| Kassenbuch `buchhaltung-kassenbuch.php` | `entry_date`, `closing_date` | roh |
| Kassenbuch | Abschlussdatum, Zeitraum Von/Bis | Eingabe `type="date"` |
| Journal `buchhaltung-kontenuebersicht.php` | Buchungsdatum | deutsch, lokal |
| Manuelle Buchung | Liste `batch_date` | roh |
| Manuelle Buchung | neues Datum | Eingabe `type="date"`, Vorschlag heute ISO |
| Anlagenliste `buchhaltung-anlagenbuch.php` | `voucher_date`, `acquisition_date` | deutsch, lokales `$fmtDate` (nur `JJJJ-MM-TT`) |
| Anlagenkarte | `disposed_at` | roh |
| Anlagenkarte | Anschaffung, Abgang | Eingabe `type="date"` |
| Jahresabschluss | `closed_at` | deutsch `d.m.Y H:i` |
| Überweisungen | `executed_at` | deutsch, nur Tag `d.m.Y` (Uhrzeit fällt weg) |
| Gutscheine Buchhaltung und `gutscheine.php` | `valid_until` | roh |
| Gutschein-Karte `gutscheine-form.php` | `valid_until` | roh, daneben deutsch in Klammern |
| Gutschein-Formular | `valid_until` | Eingabe `type="date"` |
| Zeitraumfilter Belege, Journal, Kassenbuch, BWA, SuSa, UStVA, Bilanz/GuV | Von/Bis | Eingabe `type="date"`; Kopfzeile nutzt das deutsche Label |
| BWA, SuSa, UStVA, Bilanz/GuV | keine Einzeldaten in der Tabelle | Zeitraum über Label |
| DATEV-Import-Vorschau `partials/datev-extf-booking-import.php` | `period_from`/`period_to`, `posting_date` | roh; Parser liefert intern ISO |
| Tabellenimport Lücke `partials/belege-table-import-gaps.php` | `voucher_date` | Eingabe Text, Platzhalter `TT.MM.JJJJ`; vorhandener Wert und die Nur-Lese-Zelle bleiben der gespeicherte Rohwert |
| Import-Prüfung `partials/belege-import-review.php` | `voucher_date` | deutsch, lokal |
| Firmendaten | Kleinunternehmer von/bis/Abbruch, USt gültig ab, Bescheiddatum | Eingabe `type="date"` |
| Firmendaten | Historie `valid_from` schon deutsch; USt-Historie `valid_from` und `bescheid_date` roh | gemischt |
| ELSTER-Einstellungen | Ablauf Zertifikat Anzeige | roh |
| ELSTER-Einstellungen | Ablauf manuell | Eingabe `type="date"`; Fehlertext verlangt `JJJJ-MM-TT` |
| Lohn-Monatslauf FiBu/SEPA | `posting_date`, `reqd_exec_date` Anzeige | roh |
| Lohn-Monatslauf | Buchungsdatum, Ausführungsdatum | Eingabe `type="date"` |
| Registerkasse Journal, Bons, Sitzung, Tagesabschluss | `business_date`, `started_at`, `finished_at`, `opened_at` | roh |
| Registerkasse | Filter und Geschäftstag | Eingabe `type="date"` |
| KDV-Akte `kdv-kunde-form.php` | Rechnungsdatum | roh; gehört zur Kundenakte, FiBu-Datum trotzdem `TT.MM.JJJJ` |

Schon deutsch in FiBu-Texten, ohne eigene Maske: Mahntext `DunningService`, Zahlungsbedingungen `PaymentTermsService`, Verwendungszweck-Datum `PaymentReferenceFormula`, Erinnerung Zertifikatsablauf.

### FiBu — Druck (DF3)

| Ort | Stand |
|-----|--------|
| `views/print/voucher-document.php` Kopf | Belegdatum, gültig bis, Lieferdatum deutsch `d.m.Y` |
| dieselbe Datei, Belegkette und Anzahlungszeile | `voucher_date` roh |
| `VoucherDocumentPrintService` | Unterschriftsdatum, Anlagezeit, Kettenzeit deutsch; Kette in der View trotzdem roh |
| `views/print/kassenbuch.php` | `entry_date` roh; Zeitraum-Label kommt vom Filter |
| `views/print/kontoauszug.php` | `date` roh |
| `views/print/bwa.php`, `susa.php`, `ustva.php`, `auswertungen.php` | nur Zeitraum-Label |
| `AccountingPrintService` | Druckzeitpunkt `d.m.Y H:i` |
| `CashReceiptPrintService` | Bon „Datum/Zeit“ zeigt `finished_at`/`started_at` roh. `formatUnix` (`d.m.Y H:i:s`) hängt an der TSE-Zeile, nicht am Bondatum |
| `TseSignService` | `d.m.Y H:i:s` (Sekunden; Zielanzeige DF2 ist ohne Sekunden) |
| `views/print/inventur-zaehlliste.php` | Stichtag deutsch; Fallback heute |

### FiBu — Export (bleibt maschinell, E7)

| Datei | Datumsform | Hinweis |
|-------|------------|---------|
| DATEV EXTF Buchungsstapel | `Ymd`, Kopf `YmdHis` | Anzeige der Import-Vorschau ist DF3, die Datei nicht |
| DATEV Stammdaten / Beleg-ZIP | `Ymd` bzw. `YmdHis` im Dateinamen | unverändert |
| Agenda-CSV `AgendaExporter` | `d.m.Y` | schon deutsches Austauschformat, kein Bildschirm |
| ELSTER-CSV `ElsterExportService` | Kopfzeile `Erstellt` mit `d.m.Y H:i` | Kennziffern selbst ohne dieses Inventar-Ziel |
| Prüferpaket Steuerberater | `Erstellt: d.m.Y H:i` | Lesetext im Paket |
| GoBD-Prüferexport | intern `Y-m-d` | maschinell lassen |
| DSFinV-K | Zeitraum `Y-m-d` in Datei und Filterwerten | Bildschirmfilter der Kasse ist DF3 |
| Lohn-Beitragstabelle CSV | Hilfe nennt `JJJJ-MM-TT` | Importformat, keine Maskenanzeige |

### Mails (DF4)

Gespeichert wird nach `MailLogRepository::parseMailDate` als `Y-m-d H:i:s`. Die Oberfläche zeigt diesen Rohwert. `post-sync.js` baut die Liste nicht selbst; nach dem Abruf lädt die Seite neu. `PostSyncApi` liefert `date` trotzdem roh.

| Ort | Stand |
|-----|--------|
| `views/modules/post.php` | Liste, Detail, Karte `last_activity`: roh |
| `views/partials/contact-akte.php` | Mailzeit und Dokumentdatum: roh. `ContactAkteService` liefert `voucher_date` bzw. `updated_at`/`uploaded_at` unformatiert |
| `views/modules/buchhaltung-beleg-form.php` | Mail-Tabelle roh (auch DF3, weil Belegmaske) |
| `views/modules/kdv-kunde-form.php` | Mail `activity_at`, Anruf `started_at`, Dokumentdatum, Login `last_at`, Postfach `mailbox_created_at`: roh |
| `views/settings/tab-email.php` | `sent_at`/`created_at`: roh |
| `src/Mail/PostMailComposer.php` | Antwort- und Weiterleitungszitat: `Datum:` bzw. `Am … schrieb` mit Rohwert |
| `src/Mail/PostComposeApi.php` plus `assets/js/post-compose.js` | Belegsuche `meta` = `voucher_date` roh |
| `src/Complaint/ComplaintApi.php` | dieselbe `meta`-Belegdatum-Zeile roh |
| `src/Mail/CalendarEmailTokens.php` | Termin-Mail schon `d.m.Y` plus Uhrzeit |

### Rest CRM (DF5)

Schon deutsch, lokal: Auftragsliste, Board, Pipeline, Auswertung, Zeitplan und Vorgangsakte (`$fmtDate` / `$fmtDateTime`); Website-Seiten, Formulare, Formular-Eingang; Kalenderdetail; Rezeptur-Snapshot; Support-Freigabe; KDV-Support und Rumpfjahr; Vertragsvorlagen-Liste; HR-Ereignisse über `formatDateDe`; Nummernkreis-Historie; Unterschriftsverlauf; Medien-Nutzung in `bilder-edit.php`; Schicht- und Arbeitsplan-Woche; Stempel-Anzeige über `TimeClockService`; Überstunden-Frist `expires_display`.

Roh, sichtbar:

| Bereich | Ort |
|---------|-----|
| Medien | `bilder.php` Nutzung von/bis; `bilder-edit.php` `uploaded_at` (Nutzungstabelle derselben Seite ist deutsch) |
| Dokumente | `dokumentenverfasser.php` `updated_at`; Formular Version `created_at` |
| HR / Recruiting | `hr-bewerber.php` `updated_at`; Bewerber- und Stellenformular Ereignis `created_at` |
| Kontakt | `kontakte-form.php` Prüfzeit `email_existence_checked_at`; `partials/staff-access-invite.php` `created_at` |
| Lager | `lager.php` Bewegung, Inventur-Stichtag, `closed_at` |
| Zeit | Abwesenheit und Urlaub `date_from`/`date_to`; Konto `accrued_date`, Korrektur `work_date`/`created_at`; Lohnexport und Rückstellung; Kiosk `requested_at`; Urlaub `last_reminder_sent_at` |
| Lohn | Auswertungen und Monatslauf `created_at`; Beitragstabellen `valid_from`/`valid_to` |
| Sonst | Kichel-Protokoll; Sicherheitsprotokoll; Telefon `started_at`; Reklamation; Videos; Maschinen `valid_from`, Belegung `starts_at`/`ends_at`, Wartung; Einstellungen Backup-`date`, Kalender-Team Abwesenheit, Social `connected_at`, Recruiting `dsb_signed_off_at` |

Eingabe im Rest: überwiegend `type="date"` (Auftrag, Zeitplan, Kalender, Lager-Inventur, HR-Ereignis, Lohnzuordnung, Zeiterfassung, KDV, Recruiting, Website-Kiosk). `type="datetime-local"`: `videos-form.php`, `rezeptur-maschinen.php`. `type="month"`: Lohn und Zeiterfassungs-Monat. `type="time"`: Arbeitsplan und Schichtvorlagen.

Öffentliches Termin-Widget: Demo-Beschriftung schon `d.m.Y`; das Buchungsfeld selbst ist `type="date"`. Verfasser und Briefkopf setzen `d.m.Y` für das Tagesdatum.

## DF2 · Helfer (2026-12-21)

`src/Ui/DateDisplay.php`, Durchreichung in `View`. Selftest: `php bin/datumsanzeige-df2-selftest.php`. Kein UI-Umbau.

| Aufruf | Wirkung |
|--------|---------|
| `formatDateDe` | Kalendertag `TT.MM.JJJJ`. Zeitzone verschiebt ihn nicht. Leer oder unlesbar bleibt leer, nicht der heutige Tag. |
| `formatDateTimeDe` | Zeitstempel `TT.MM.JJJJ HH:MM` in der Anzeige-Zeitzone, ohne Sekunden. Reines Datum bleibt ohne Uhrzeit. |
| `parseDateDe` | `TT.MM.JJJJ` oder ISO nach `Y-m-d`. `04/03/2026` und zweistelliges Jahr werden abgelehnt. |
| `parseDateTimeDe` | Deutsche oder ISO-Uhrzeit nach `Y-m-d H:i:s`. |

Anzeige-Zeitzone andockbar über `DateDisplay::setDisplayTimezone`. Standard `Europe/Berlin`. FiBu-Schreibweise bleibt `TT.MM.JJJJ`, auch wenn Locale später andockt. Bestehende lokale Helfer zieht DF3–DF5 nach.

## DF3 · FiBu (2026-12-21)

FiBu-Listen, Masken, Zeitraumfilter, Registerkasse und Belegdruck zeigen `TT.MM.JJJJ` bzw. `TT.MM.JJJJ HH:MM`. Sichtbare Datumsfelder sind Textfelder mit Platzhalter `TT.MM.JJJJ`, nicht `type="date"`. Beim Absenden wandelt `DateDisplay::normalizeSubmittedDates` eindeutige Eingaben nach ISO. `04/03/2026` bleibt stehen und wird abgelehnt. Gespeichert bleibt ISO. DATEV- und ELSTER-Nutzdaten bleiben maschinell.

Selftest: `php bin/datumsanzeige-df3-selftest.php`. Mails bleiben DF4, übrige Rohanzeigen DF5.

## DF4 · Mails (2026-12-21)

Post-Liste, Mail-Detail, Postfach-Karte, Kontakt-Akte, KDV-Akte und die Mail-Liste in den Einstellungen zeigen `TT.MM.JJJJ HH:MM`. Reine Belegdaten in Akte und Belegsuche bleiben `TT.MM.JJJJ`. Antwort- und Weiterleitungszitat nutzen dieselbe Anzeige. Die Belegmaske zeigt verknüpfte Mails schon aus DF3 deutsch.

Gespeichert bleibt `Y-m-d H:i:s`. `PostSyncApi` liefert `date` weiter roh; nach dem Abruf lädt die Seite neu und die Liste kommt aus der View. Die Belegsuche filtert weiter über ISO und schreibt nur die sichtbare `meta`-Zeile deutsch.

Selftest: `php bin/datumsanzeige-df4-selftest.php`. Übrige Rohanzeigen bleiben DF5.

## DF5 · Übriges CRM (2026-12-21)

Protokolle, HR, Zeit, Lager, DMS, Maschinen, Medien und die übrigen Rohanzeigen aus dem Bestand zeigen `TT.MM.JJJJ` bzw. `TT.MM.JJJJ HH:MM`. Lokale Anzeigehelfer im übrigen CRM lesen `DateDisplay`. Leere oder unlesbare Zeitstempel werden zum Strich und nicht zum heutigen Tag.

Gespeichert bleibt ISO. Sichtbare Eingaben außerhalb der FiBu bleiben in diesem Schritt `type="date"`, `type="datetime-local"` und `type="month"`; die Browser-Reihenfolge folgt weiter der Browser-Sprache. Die FiBu-Eingabe bleibt deutsch aus DF3. CSV-Import der Beitragstabellen bleibt `JJJJ-MM-TT`.

Selftest: `php bin/datumsanzeige-df5-selftest.php`. Einstellung mit Vorschau bleibt DF6.

## DF6 · Einstellung (2026-12-21)

Unter Einstellungen → Grundlagen → Datum und Uhrzeit gibt es Datumsformat, Uhrzeit und Zeitzone mit Vorschau. Wählbar sind nur eindeutige Schreibweisen: `03.04.2026`, `3.4.2026`, `3. April 2026`, `03. April 2026`, Uhrzeit mit oder ohne Sekunden. `MM/TT`, `TT/MM` und freie Formatzeichen fehlen.

Die Oberfläche außerhalb der Buchhaltung liest diese Wahl. FiBu, Belegdatum, Belegdruck und PDF bleiben `TT.MM.JJJJ`. Die Zeitzone gilt nur für Uhrzeiten, Standard `Europe/Berlin`. Ein Kalendertag wird nicht verschoben. Sprache und Sprach-Widget gehören nicht dazu. Gespeichert bleibt ISO.

Selftest: `php bin/datumsanzeige-df6-selftest.php`. Guard und Closeout: DF7.

## DF7 · Guard und Closeout (2026-12-21)

`php bin/datumsanzeige-df7-selftest.php` prüft die FiBu-Views, den Belegdruck, die Registerkasse, die Firmendaten und die FiBu-Skripte. Verboten sichtbar: Browser-Datumsfeld, `MM/TT`, `TT/MM`, `JJJJ-MM-TT`, Oberflächenformat statt festem `TT.MM.JJJJ`, Rohdatum ohne deutschen Helfer. `04/03/2026` bleibt abgelehnt. DATEV bleibt `Ymd`, ELSTER speichert weiter ISO.

Dabei wurde das Nachweisdatum in den Firmendaten auf `TT.MM.JJJJ` gezogen. Bank-Treffer und die Fälligkeitsvorschau zeigen das Belegdatum nur noch deutsch und fallen nicht auf den ISO-Rohwert zurück.

Kein Ausrollen in dieser ID, außer der Mensch das Ausrollen gesondert verlangt. Smoke Mensch bleibt die Liste unten; Abnahme nach dem Hochladen auf Dev `ganz-om.de`.

### Nicht in DF1–DF7

Mobile-App, Shop, DATEV-/ELSTER-/DSFinV-K-Nutzdaten, ISO in URLs und Hidden-Feldern, Datenbankspalten. DF2 baut den Helfer. DF3 beginnt bei den FiBu-Rohzeilen oben, DF4 bei den Mail-Rohzeilen, DF5 beim Rest.

---

## Zeitzone und Sprache

Drei Einstellungen, eine Anzeige. Sie hängen zusammen und bleiben getrennt.

| Einstellung | Steuert | Steuert nicht |
|-------------|---------|----------------|
| **Sprache** | Menüs, Buttons, Hilfetexte, `lang` der Seite | FiBu-Datumsform, DATEV, ELSTER, ISO-Speicherung |
| **Zeitzone** | Uhrzeit bei Zeitstempeln | Kalendertag eines reinen Datums |
| **Datumsformat** | Schreibweise des sichtbaren Tags | gespeicherten ISO-Wert |

### Fest für diese Serie

- Standard bleibt Deutsch und `Europe/Berlin`. Sichtbar: `03.04.2026` und `03.04.2026 11:40`.
- FiBu, Belegdruck und PDF bleiben `TT.MM.JJJJ` (E4, E10). Eine spätere Oberflächensprache oder Dokumentsprache ändert das Datum nicht.
- `type="date"` folgt der Browser-Sprache. Die sichtbare Eingabe kommt deshalb aus dem CRM-Helfer, nicht aus der Browser-Locale (E6).
- DF6 darf Datums- und Uhrzeitformat mit Vorschau anbieten, nur eindeutige Varianten. Eine wählbare Zeitzone gilt nur für Zeitstempel. Sprache und Sprach-Widget gehören nicht zu DF6.
- DF2 trennt reines Datum und Zeitstempel, damit eine spätere Zeitzone den Belegtag nicht auf den Vortag schiebt.

### Mehrsprachigkeit und Dokumentsprache — eigener Plan

Oberflächensprache, Dokumentsprache, Zeitzone und Datumsformat bleiben getrennt.

| Sprache | Gilt für |
|---------|----------|
| **Oberfläche** | Menü, Masken, Buttons. Wahl über das Sprach-Widget. |
| **Dokument** | Kundenbeleg, PDF und Begleitmail. Eigene Wahl am Kontakt und am Beleg. |

Die Bildschirmsprache des Bearbeiters ändert die Dokumentsprache nicht. Ein englischer Bildschirm kann eine deutsche Rechnung drucken, und umgekehrt.

Umsetzung, Widget, Poedit, Browser-Vorbereitung und Dokumentsprache: [`MEHRSPRACHIGKEIT-REST-PLAN.md`](MEHRSPRACHIGKEIT-REST-PLAN.md). DF1–DF7 bleiben die deutsche, eindeutige Datumsanzeige.

Auch in einer anderen Dokumentsprache bleibt das Belegdatum `TT.MM.JJJJ`. DATEV, ELSTER, UStVA, SuSa, BWA und Kassenbuch bleiben deutsch bzw. maschinell.

---

## Abnahme (Mensch)

1. FiBu-Liste und Belegmaske: `03.04.2026`, nicht `2026-04-03` und nicht `04/03/2026`.
2. Gespeichert in der DB weiter ISO.
3. Getipptes `03.04.2026` speichert `2026-04-03`. `04/03/2026` wird abgelehnt.
4. Mail-Liste und Mail-Detail deutsch.
5. DATEV-/ELSTER-Export unverändert maschinell.
6. Optional DF6: Vorschau wechselt nur eindeutige Varianten; FiBu bleibt `TT.MM.JJJJ`.
7. Ein reines Belegdatum bleibt derselbe Kalendertag. Ein Zeitstempel darf die Uhrzeit der Anzeige-Zeitzone zeigen.
8. Eine spätere Wahl der Oberflächen- oder Dokumentsprache ändert die FiBu-Schreibweise `TT.MM.JJJJ` nicht.

---

## Smoke Mensch (nach DF7, Dev)

Dev ist `ganz-om.de`. Die Abnahme macht der Mensch nach dem Hochladen. Offline-Selftests ersetzen diese Stichprobe nicht.

1. FiBu-Liste und Belegmaske: `03.04.2026`, nicht `2026-04-03` und nicht `04/03/2026`.
2. Gespeichert in der DB weiter ISO.
3. Getipptes `03.04.2026` speichert `2026-04-03`. `04/03/2026` wird abgelehnt.
4. Mail-Liste und Mail-Detail deutsch.
5. DATEV-/ELSTER-Export unverändert maschinell.
6. Einstellungen → Datum und Uhrzeit: Vorschau wechselt nur eindeutige Varianten; FiBu bleibt `TT.MM.JJJJ`.
7. Ein reines Belegdatum bleibt derselbe Kalendertag. Ein Zeitstempel darf die Uhrzeit der Anzeige-Zeitzone zeigen.
8. Firmendaten → Nachweise: ein gesetztes Nachweisdatum erscheint als `TT.MM.JJJJ`.
