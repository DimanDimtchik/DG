# Datumsanzeige deutsch — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Ziel: sichtbare Daten **deutsch und eindeutig**. Speicherung bleibt **unverändert**.  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md).  
> **Nicht** diese Serie: DATEV/EXTF-Maschinenformat · ELSTER-XML · DB-Spaltentypen · API-Payloads · Mobile-App · CRM-Mehrsprachigkeit / Sprach-Widget.

Stand: **2026-12-19** — **DF0 ✅** (Plan). Nächste ID: **DF1**. Abschnitt **Zeitzone und Sprache** festgehalten; Umsetzung der Mehrsprachigkeit ist ein eigenes Vorhaben.

---

## Fachziel (eine Story)

Im Hintergrund bleibt jedes Datum ISO (`2026-04-03`, `2026-04-03 11:40:00`).  
Sichtbar für Menschen — gespeichert, eingetippt, vorgeschlagen — gilt:

| Art | Anzeige |
|-----|---------|
| Datum | `03.04.2026` |
| Datum + Uhrzeit | `03.04.2026 11:40` |

Tag und Monat dürfen **nicht** vertauschbar sein. In der **FiBu** ist die Gefahr am größten (Beleg-, Buchungs-, Fälligkeitsdatum).

Heute gibt es **keine** globale Anzeigefunktion. `View` escaped nur. Viele Stellen formatieren lokal `d.m.Y`; Mails und mehrere Listen zeigen den DB-Rohwert. Formulare nutzen oft `type="date"` (sichtbare Reihenfolge hängt vom Browser).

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
| E10 | FiBu-Anzeige bleibt `TT.MM.JJJJ`, auch wenn die Oberfläche später eine andere Sprache hat. Kein `MM/TT` und kein `TT/MM`. |
| E11 | Reines Datum (Beleg-, Buchungs-, Fälligkeitstag) ist ein Kalendertag. Die Zeitzone verschiebt ihn nicht. Zeitstempel (Mail, Protokoll) nutzen die Anzeige-Zeitzone. |
| E12 | DF2 baut den deutschen Helfer so, dass Locale und Zeitzone später andocken können. DF1–DF7 übersetzen die Oberfläche nicht. |

### Status

| ID | Status |
|----|--------|
| DF0 | [x] 2026-12-19 Plan + TODOS-Verweis |
| DF1 | [ ] Bestand: FiBu zuerst, dann Mails/Rest (Liste roh vs. schon deutsch) |
| DF2 | [ ] Zentrale Anzeige + Parse + Selftest |
| DF3 | [ ] FiBu: Listen, Formulare, Vorschläge, Druck/PDF |
| DF4 | [ ] Mails: Post, Karte, Akte, Beleg-Mails, Zitat, Einstellungen |
| DF5 | [ ] Übriges CRM (Protokolle, HR, Zeit, DMS, …) |
| DF6 | [ ] Einstellung mit Vorschau, nur eindeutige Varianten |
| DF7 | [ ] Guard gegen Roh-/US-Anzeige in FiBu-Views + Closeout |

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

## Ist (kurz, 2026-12-19)

| Ort | Stand |
|-----|--------|
| Speicherung / TZ | ISO · `Europe/Berlin` (`config/app.php`, `App::boot`) |
| Sprache | Oberfläche fest Deutsch (`html lang="de"`). Keine Sprachwahl, keine Textkataloge im CRM. |
| `View` | kein Datumshelfer |
| Belegliste | oft schon `d.m.Y` lokal |
| Mails `page=post` | Rohwert `received_at` |
| Kontakt-Akte / Beleg-Mails | Rohwert |
| Formulare | überwiegend `type="date"` + ISO-`value` |
| Import-Lücke | Platzhalter `TT.MM.JJJJ` (eine Stelle) |

### Mail-Rohanzeige (bekannt)

- `views/modules/post.php` Liste + Detail + Karte `last_activity`
- `views/partials/contact-akte.php`
- `views/modules/buchhaltung-beleg-form.php` Mail-Tabelle
- `views/settings/tab-email.php`
- `src/Mail/PostMailComposer.php` Zitat
- `src/Mail/PostSyncApi.php` JSON `date`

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
- FiBu, Belegdruck und PDF bleiben `TT.MM.JJJJ` (E4, E10). Eine spätere Oberflächensprache ändert das nicht.
- `type="date"` folgt der Browser-Sprache. Die sichtbare Eingabe kommt deshalb aus dem CRM-Helfer, nicht aus der Browser-Locale (E6).
- DF6 darf Datums- und Uhrzeitformat mit Vorschau anbieten, nur eindeutige Varianten. Eine wählbare Zeitzone gilt nur für Zeitstempel. Sprache und Sprach-Widget gehören nicht zu DF6.
- DF2 trennt reines Datum und Zeitstempel, damit eine spätere Zeitzone den Belegtag nicht auf den Vortag schiebt.

### Mehrsprachigkeit — eigenes Vorhaben

Das Mehrsprachen-Widget ist die Sprachwahl in der CRM-Leiste, neben dem Benutzermenü. Es schaltet die Oberflächensprache. Es übersetzt keine Belege, Mails oder Kontaktnotizen von selbst.

Texte liegen als eigene Kataloge im Produkt, analog zur Akademie ([`akademie/locales/README.md`](akademie/locales/README.md)). PHP `gettext` oder eine kleine Katalogfunktion reicht. Optional kann die PHP-Erweiterung `intl` später Locale-Formate liefern; das ist Teil von PHP.

Zwei Fremdwerkzeuge gehören in den späteren Mehrsprachigkeits-Plan:

| Werkzeug | Rolle | Regel |
|----------|--------|--------|
| **Poedit**, freie Ausgabe | Kataloge `.po` / `.pot` / `.mo` und JSON am Arbeitsplatz pflegen. Übersetzungsspeicher lokal. | Legal, kostenlos, ohne Konto. MIT-Quellcode der freien Ausgabe. |
| **Browser-Übersetzung** | Seite für die eingebaute Übersetzung des Browsers vorbereiten: `lang` setzen, geschützte Werte mit `translate="no"`. | Kein eingebettetes Cloud-Widget. Firefox übersetzt auf dem Gerät. |

Poedit Pro und Pro+ gehören nicht dazu: kostenpflichtig, Maschinenvorübersetzung über Microsoft, DeepL, Google oder GPT, optional eigener API-Key.

Die eingebaute Seitenübersetzung von Chrome, Edge und Safari schickt den Seitentext an den jeweiligen Cloud-Dienst. Für CRM-Seiten mit Kundendaten, Belegen und Mails ist das kein Produktweg. Ein Google-Translate-Skript im CRM ebenfalls nicht.

Browser- und Maschinenübersetzung bleibt Lesehilfe. Menüs, FiBu-Begriffe und gedruckte Belege brauchen geprüfte Katalogtexte. Daten, Beträge, Namen, IBAN, Belegnummern und Steuernummern bleiben mit `translate="no"` unverändert. FiBu-Datum bleibt `TT.MM.JJJJ`.

LanguageTool bleibt die optionale Rechtschreibhilfe im Dokumentenverfasser, bevorzugt self-host. Es übersetzt die Oberfläche nicht.

Eigener Plan und Mini-IDs erst nach Auftrag. Bis dahin gilt in DF1–DF7 nur die deutsche, eindeutige Datumsanzeige. Die Akademie bleibt vorbereitet: sobald die CRM-Oberfläche übersetzt ist, brauchen die Schulungsvideos neue Screenshots je Sprache.

Gedruckte Belege können später eine eigene Dokumentsprache haben, getrennt von der Bildschirmsprache. Das ist ebenfalls nicht Teil von DF1–DF7.

---

## Abnahme (Mensch)

1. FiBu-Liste und Belegmaske: `03.04.2026`, nicht `2026-04-03` und nicht `04/03/2026`.
2. Gespeichert in der DB weiter ISO.
3. Getipptes `03.04.2026` speichert `2026-04-03`. `04/03/2026` wird abgelehnt.
4. Mail-Liste und Mail-Detail deutsch.
5. DATEV-/ELSTER-Export unverändert maschinell.
6. Optional DF6: Vorschau wechselt nur eindeutige Varianten; FiBu bleibt `TT.MM.JJJJ`.
7. Ein reines Belegdatum bleibt derselbe Kalendertag. Ein Zeitstempel darf die Uhrzeit der Anzeige-Zeitzone zeigen.
8. Eine spätere Sprachwahl ändert die FiBu-Schreibweise `TT.MM.JJJJ` nicht.
