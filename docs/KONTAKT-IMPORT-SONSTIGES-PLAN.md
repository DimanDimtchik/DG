# Kontakt-Import — Modus „Sonstiges“ (tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> Kontext: Massenimport Kontakte (CSV/Excel) · Engine `InstallContactImporter` / UI Kontakte.  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Fixtures: [`testdata/import-fixtures/`](testdata/import-fixtures/)

Stand: **2026-12-01** · Branch-Empfehlung: `cursor/kontakt-import-sonstiges-…`

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Kein Explorer** | Nur Datei(en) / Checkliste der Mini-ID |
| **1 ID = 1 Commit-fähig** | Spec, 1 UI-Schritt, 1 Logikblock, 1 Review-Liste oder Selftest |
| **Kein Tenant im Produktcode** | Firmendaten / Nummernkreise nur Instanz-Settings/DB |
| **Kein stilles Überschreiben** | Rollen- und Nummern-Entscheidungen nur nach Review oder klarer Regel |

**Chat-Prompt:**  
`Nur Mini-ID CI2 laut docs/KONTAKT-IMPORT-SONSTIGES-PLAN.md. Nur genannte Datei(en)/Checkliste. Kein Refactor.`

---

## Token-Stufen

| Symbol | Wann |
|--------|------|
| 🟢 | Doc, Spec, UI-Hinweis, Guard |
| 🟡 | Code + Selftest |
| 🔴 | Manuelle Abnahme auf Dev/Instanz |

---

## Fachziel (verbindlich) — CI0

### Problem

Import bietet nur **Mitarbeiter / Kunde / Lieferant**. Viele Partner sind **beides** (Kunde und Lieferant). Zweimal anlegen = Dublette (falsch für Stammdaten / Belegkette). Manuelles Nachpflegen beider Nummern skaliert bei CSV nicht.

### Zielbild

| Thema | Regel |
|-------|--------|
| **Stammsatz** | **Ein** Kontakt. Nie zwei Kontakte nur wegen Kunde+Lieferant. |
| **Modus „Sonstiges“** | Import-**Modus** (Wizard), **keine** neue Dauer-CRM-Rolle. Nach Abschluss: Rolle **Kunde** (`dg_kunde`) und/oder **Mitarbeiter** nur nach Bestätigung. |
| **Nummern** | Aus Datei: **Kundennummer** und **Lieferantennummer** übernehmen, soweit vorhanden und zulässig. Fehlt eine → aus Instanz-**Nummernkreis** vergeben. |
| **Format ≠ Nummernkreis** | Passt die Import-Nummer nicht zum Muster der Instanz (z. B. Datei `112233`, Kreis `K-100200`) → **eigene** Nummer vergeben; **Alt → Neu** in Review-Liste. Fremdnummer nicht verwerfen: optional Notiz / Feld `supplier_customer_number` bzw. Kontaktnotiz (CI2 entscheidet ein Feld, kein Wildwuchs). |
| **Konflikt** | Nummer schon bei anderem Kontakt → **Liste**, Korrektur möglich (ändern / überspringen / neu vergeben). Kein stilles Überschreiben. |
| **Mitarbeiter-Verdacht** | Zeilen mit Rolle/Hinweis Mitarbeiter **oder** erzwungenem Default Mitarbeiter → **Liste**: bestätigen „wirklich Mitarbeiter“ **oder** umstufen auf Geschäftspartner (Kunde, beide Nummern-Logik). |
| **Kalender** | Ressource nur bei **bestätigtem** Mitarbeiter und gesetztem Haken — sonst irrelevant (wie heute). |
| **Prüfbarkeit** | Jede automatische Nummern-/Rollenänderung in der Session nachvollziehbar (Liste + kurzes Protokoll/Flash, kein Plan-Code in Endnutzer-Texten). |

### Nicht in diesem Plan

- Neue CRM-Rolle `sonstiges` in `CrmRole` / Rechte-Matrix  
- ITSG/Lohn, Multi-Firma-JSON-Import, Hetzner  
- Automatisches Zusammenführen historischer Dubletten (eigenes Thema)

### Ist (Code, Kurz)

- Import mappt bereits Spalten `customer_number` / `supplier_number`.  
- UI-Default-Rolle: Mitarbeiter \| Kunde \| Lieferant; `lieferant` wird über `CrmRole::normalize` faktisch zu **Kunde**.  
- Auto-Nummern heute rollenabhängig; Format-Check und Review-Listen fehlen.

---

## Parent-Übersicht

| ID | Thema | Status | Token |
|----|--------|--------|-------|
| **CI0** | Spec / dieser Plan | [x] 2026-12-01 | 🟢 |
| **CI1** | Import-UI: Option „Sonstiges“ + Kurzhilfe | [x] | 🟢🟡 |
| **CI2** | Sonstiges-Logik: beide Nummern übernehmen / fehlend vergeben; Fremdformat → eigene Nr. + Alt merken | [x] 2026-12-01 | 🟡 |
| **CI3** | Review-Liste Format/Remap (Alt → Neu) | [x] 2026-12-01 | 🟡 |
| **CI4** | Review-Liste Nummernkonflikt (bereits vergeben) | [x] 2026-12-01 | 🟡 |
| **CI5** | Review-Liste Mitarbeiter-Verdacht (MA vs. Kunde/Lieferant) | [x] 2026-12-01 | 🟡 |
| **CI6** | Selftest + Fixture-CSV + Abnahme-Notiz | [~] 2026-12-01 (CI6a/b ✅ · CI6c Smoke Mensch) | 🟢🟡🔴 |
| **CI7** | Staging dauerhaft (storage) + Menü-Hinweis gelbes Quadrat | [x] 2026-12-01 | 🟡 |
| **CI8** | Finales Speichern nach leeren Prüflisten | [x] 2026-12-01 | 🟡 |

**Reihenfolge:** CI0 ✅ → … → CI6 → **CI7** → **CI8** → CI6c Smoke.

---

## Mini-IDs

Status: `[ ]` offen · `[~]` angefangen · `[x]` erledigt

### CI0 — Spec

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CI0a | Dieser Plan + Verweis in `TODOS.md` | 🟢 | [x] 2026-12-01 |

---

### CI1 — UI

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CI1a | Select „Standard-Rolle / Modus“: Eintrag **Sonstiges** (Endnutzer-Text, kein CI-Code) | 🟡 | [x] 2026-12-01 |
| CI1b | Kurzer Hinweis unter dem Select: ein Kontakt, beide Nummern, danach ggf. Prüflisten | 🟢 | [x] 2026-12-01 |

**Prompt CI1a:**  
`Nur Mini-ID CI1a laut docs/KONTAKT-IMPORT-SONSTIGES-PLAN.md. Nur Import-UI Kontakte. Katalog-Klassen. Kein Refactor.`

---

### CI2 — Nummern-Logik Sonstiges

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CI2a | Modus Sonstiges: Payload mit beiden Nummern; fehlend → `NumberRangeSettings` customer/supplier | 🟡 | [x] 2026-12-01 |
| CI2b | Format-Heuristik vs. Instanz-Nummernkreis; bei Abweichung eigene Nr. + Alt-Wert für Liste CI3 | 🟡 | [x] 2026-12-01 |
| CI2c | Persistenz nach Review vorerst: speichern mit vorgeschlagenen Werten nur wenn keine offenen Konflikte — oder Staging-Session (Entscheidung in CI2a-Commit-Notiz; Default = Staging-Array in Session bis CI3–CI5 bestätigen) | 🟡 | [x] 2026-12-01 |

**Default-Entscheidung CI2c (bis Widerruf):** Import Sonstiges erzeugt **Vorschläge** (Session/Temp); endgültiges `ContactRepository::save` erst nach Bestätigung der Review-Schritte CI3–CI5 (CI6 prüft Happy-Path ohne Konflikt auch „ein Schritt“).

**CI2-Entscheidungen:** Alt-Nummern → `contact_note` (`Import Alt-KdNr:` / `Import Alt-LiefNr:`), nicht `supplier_customer_number`. Staging-Key `$_SESSION['dg_contact_import_sonstiges']` (`proposals` + `remaps`). Allokation im Staging mit lokalem Zähler (`persist=false`). Selftest: `bin/contact-import-sonstiges-ci2-selftest.php`.

---

### CI3 — Liste Format / Remap

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CI3a | UI-Tabelle: Zeile, Name, Alt-KdNr/Alt-LiefNr, Neu-Vorschlag, Übernehmen | 🟡 | [x] 2026-12-01 |

**CI3-Notiz:** Partial `views/partials/contact-import-sonstiges-remap.php` · POST `contact_import_sonstiges_remap_accept` / `contact_import_sonstiges_discard` · Logik `remapReviewRows` / `applyRemapAccept` · Selftest `bin/contact-import-sonstiges-ci3-selftest.php`. Noch kein finales Speichern.

---

### CI4 — Liste Konflikt

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CI4a | UI: Nummer schon vergeben → Treffer-Kontakt zeigen; **Bulk-Aktion** + Checkboxen (Default alle; Rest bleibt); Korrigieren / Nicht importieren | 🟡 | [x] 2026-12-01 |

**CI4-Notiz:** Partial `views/partials/contact-import-sonstiges-conflict.php` · `buildConflicts` / `applyConflictActions` · POST `contact_import_sonstiges_conflict_resolve` · Validierung Neu-Nummer: nicht Alt, im Kreis, frei in Datei/DB, max. 50 Zeichen · `ensureFormatRemaps` auch für konfliktfreie Zeilen · Selftest `bin/contact-import-sonstiges-ci4-selftest.php`.

**CI4b (2026-12-01):** Allocator spart Datei- + DB-Nummern aus (`prescanFileClaimedNumbers` / `makeAvoidingAllocator`) — verhindert Massen-LiefNr-Konflikte durch Kreis vs. Datei. UI: „Alle Konflikte neu vergeben“ · POST `contact_import_sonstiges_conflict_reallocate_all` · Selftest `bin/contact-import-sonstiges-ci4b-selftest.php`.

---

### CI5 — Liste Mitarbeiter-Verdacht

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CI5a | UI: verdächtige Zeilen; Wahl Mitarbeiter **oder** Geschäftspartner (dann Nummern-Logik wie Sonstiges) | 🟡 | [x] 2026-12-01 |
| CI5b | Kalender-Anlage nur wenn endgültig Mitarbeiter + Haken gesetzt | 🟡 | [x] 2026-12-01 |

**CI5-Notiz:** Partial `views/partials/contact-import-sonstiges-staff.php` · `staffSuspectReviewRows` / `applyStaffDecisions` · POST `contact_import_sonstiges_staff_resolve` · Staging-Flag `create_calendar_requested` · Selftest `bin/contact-import-sonstiges-ci5-selftest.php`. Noch kein finales Speichern.

---

### CI6 — Nachweis

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CI6a | Fixture-CSV Sonstiges (beide Nummern, Format-fremd, Konflikt, MA-Zeile) | 🟢 | [x] 2026-12-01 |
| CI6b | Selftest `bin/contact-import-sonstiges-selftest.php` (ohne Live-DB wenn möglich) | 🟡 | [x] 2026-12-01 |
| CI6c | Manuelle Smoke Dev: ein Lauf + Listen abhaken | 🔴 | [ ] |

**CI6-Notiz:** Fixture `docs/testdata/import-fixtures/kontakte/kontakte-sonstiges.csv` · Aggregat-Selftest ruft CI2–CI5 auf + E2E Staging (Remap→Konflikt→MA) + Happy-Path ohne Listen. Persistenz (`ContactRepository::save`) bewusst noch nicht — Staging bis Review.

---

### CI7 — Dauerhaftes Staging + Menü-Hinweis

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CI7a | Staging in Instanz-`storage/contact-import/sonstiges-staging.json` (nicht nur Session); Session→Datei-Migration | 🟡 | [x] 2026-12-01 |
| CI7b | Menü Kontakte: gelbes Quadrat (`.dg-sidebar__attention`) solange offene Prüflisten/Vorschläge — **ohne** Anzahl | 🟡 | [x] 2026-12-01 |
| CI7c | Selftest Datei-Runde + Attention-Flag | 🟡 | [x] 2026-12-01 |

**CI7-Fachregel:** Callcenter-/Massenimport — Korrekturliste darf Browser-/PC-Neustart überleben, bis verworfen oder final gespeichert. Ein Staging-Batch pro Instanz (wie bisher: neuer Import ersetzt Staging).

---

### CI8 — Finales Speichern

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CI8a | `commitProposals` / `isReadyToCommit`: Save nach leeren Remap-/Konflikt-/MA-Listen | 🟡 | [x] 2026-12-01 |
| CI8b | UI-Panel „Import speichern“ + POST; Nummernkreis-Allokation + Kalender bei MA | 🟡 | [x] 2026-12-01 |
| CI8c | Selftest ohne Live-DB | 🟡 | [x] 2026-12-01 |

**CI8-Notiz:** Service `ContactFileImportService::commitSonstigesStaging` · Partial `contact-import-sonstiges-commit.php` · Allokations-Flags am Proposal · bei Teilfehlern Rest-Staging behalten.

**Smoke Dev (CI6c) — Checkliste:**

1. Dev `ganz-om.de` → Kontakte → Import: Quellsystem **Anderes Programm**, Datei `kontakte-sonstiges.csv`, Modus **Sonstiges**, „Rolle erzwingen“ **aus**, Kalender-Haken optional an.
2. Flash: Vorschläge staged; Panel **Nummern anpassen** (Otto FremdFormat) → übernehmen.
3. Panel **Nummernkonflikt** (Kurt vs. Vera KdNr) → neu vergeben oder korrigieren.
4. Panel **Mitarbeiter prüfen** (Mara) → Mitarbeiter oder Geschäftspartner.
5. Keine Plan-Codes in UI; ein Stammsatz-Konzept (kein Doppel nur wegen Kunde+Lieferant).
6. Optional: Happy-Path-CSV nur mit passenden Nummern → keine Prüflisten.

---

## Abnahme (Gesamt)

- [x] Sonstiges: ein Kontakt, beide Nummern möglich *(Selftest + Fixture Vera)*
- [x] Fehlende Nummer → Kreis; fremdes Format → eigene Nr. + sichtbare Alt→Neu-Liste *(Selftest Paula/Otto)*
- [x] Konflikt und MA-Verdacht nur mit bewusster Entscheidung *(Selftest Kurt/Mara)*
- [x] Keine Dublette Kunde/Lieferant; keine Plan-Codes in UI *(Selftest + Partials)*
- [x] Guard/UI-Katalog grün bei View-Änderungen *(CI5-Lauf; Views unverändert in CI6)*
- [x] Finales Speichern nach Reviews *(CI8 Selftest + Panel)*
- [ ] Manuelle Smoke Dev (CI6c)

---

## Verweise

| Datei | Rolle |
|-------|--------|
| `src/Install/InstallContactImporter.php` | Import-Engine |
| `src/Contact/ContactFileImportService.php` | CRM-UI-Anbindung |
| `src/Contact/ContactImportSonstigesNumbers.php` | CI2 Nummern + Staging · CI3–CI5 Reviews · CI7 storage |
| `storage/contact-import/sonstiges-staging.json` | CI7 Dauer-Staging (Instanz, nicht im Git) |
| `views/partials/sidebar-section.php` | CI7 Menü-Hinweis `__attention` |
| `views/partials/contact-import-sonstiges-commit.php` | CI8 Speichern-Panel |
| `bin/contact-import-sonstiges-ci8-selftest.php` | CI8 Selftest |
| `views/partials/contact-import-sonstiges-remap.php` | CI3 Review-UI |
| `views/partials/contact-import-sonstiges-conflict.php` | CI4 Konflikt-UI |
| `views/partials/contact-import-sonstiges-staff.php` | CI5 Mitarbeiter-Verdacht-UI |
| `views/modules/kontakte.php` | Import-Formular |
| `src/User/CrmRole.php` | Rollen-Normalisierung (lieferant → Kunde) |
| `docs/testdata/import-fixtures/README.md` | Testdaten |
| `docs/testdata/import-fixtures/kontakte/kontakte-sonstiges.csv` | CI6 Fixture Sonstiges |
| `bin/contact-import-sonstiges-selftest.php` | CI6 Aggregat-Selftest |
