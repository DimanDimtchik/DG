# Datumsanzeige deutsch — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Ziel: sichtbare Daten **deutsch und eindeutig**. Speicherung bleibt **unverändert**.  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md).  
> **Nicht** diese Serie: DATEV/EXTF-Maschinenformat · ELSTER-XML · DB-Spaltentypen · API-Payloads · Mobile-App.

Stand: **2026-12-19** — **DF0 ✅** (Plan). Nächste ID: **DF1**.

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
| **DF2** | `formatDateDe` / `formatDateTimeDe` / `parseDateDe` (Namen im Code festlegen). ISO bleibt intern. Selftest. |
| **DF3** | FiBu-Oberfläche + Belegdruck/PDF auf DF2. Eingabe und Vorschlag deutsch, Speichern ISO. |
| **DF4** | `post.php`, Postfach-Karte, `contact-akte`, Beleg-Mails, KDV-Akte, `tab-email`, Antwortzitat, Sync falls Liste clientseitig. |
| **DF5** | Restliche Rohanzeigen (`created_at` & Co.) auf DF2. |
| **DF6** | Einstellungen: Datums-/Uhrzeitformat + Vorschau. Nur E5-Varianten. FiBu ignoriert Abweichung (E4). |
| **DF7** | Guard/Selftest + Status/TODOS. Closeout. |

---

## Ist (kurz, 2026-12-19)

| Ort | Stand |
|-----|--------|
| Speicherung / TZ | ISO · `Europe/Berlin` |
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

## Abnahme (Mensch)

1. FiBu-Liste und Belegmaske: `03.04.2026`, nicht `2026-04-03` und nicht `04/03/2026`.
2. Gespeichert in der DB weiter ISO.
3. Getipptes `03.04.2026` speichert `2026-04-03`. `04/03/2026` wird abgelehnt.
4. Mail-Liste und Mail-Detail deutsch.
5. DATEV-/ELSTER-Export unverändert maschinell.
6. Optional DF6: Vorschau wechselt nur eindeutige Varianten; FiBu bleibt `TT.MM.JJJJ`.
