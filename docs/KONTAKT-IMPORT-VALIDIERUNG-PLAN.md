# Kontakt-Import — Validierung alle Modi (tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> Kontext: Massenimport Kontakte · Engine `InstallContactImporter` · Staging `ContactImportSonstigesNumbers`.  
> Vorgänger: [`KONTAKT-IMPORT-SONSTIGES-PLAN.md`](KONTAKT-IMPORT-SONSTIGES-PLAN.md) (CI0–CI6).  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md)

Stand: **2026-12-02** · Branch: `DG/kontakt-import-validierung-alle-modi-b3cf`

---

## Warum

Sonstiges hat Staging + Nummern-Remap + Konflikt + Mitarbeiter-Verdacht.  
**Mitarbeiter / Kunde / Lieferant** speichern bisher **sofort** ohne diese Prüflisten → stilles Überschreiben möglich (Stammdaten / DSGVO / Belegkette).

Ziel: **gleiche Prüftiefe** für alle CRM-Dateiimporte. Install-Pfad bleibt Direkt-Speichern (kein `stage_reviews`).

---

## Fachregeln

| Thema | Regel |
|-------|--------|
| **CRM-UI** | Immer Staging (`stage_reviews`). Speichern erst wenn Remap/Konflikt/MA-Review erledigt — Happy-Path ohne offene Listen speichert automatisch. |
| **Nummern** | Modusbestimmt: Sonstiges + Lieferant → beide; Kunde + Mitarbeiter → Kunden-/MA-Nr. Pflicht; Lieferantennummer nur wenn in Datei. Format-fremd → Remap-Liste. |
| **Konflikt** | Nummer schon vergeben (DB oder Datei) → Konflikt-Liste. Kein stilles Überschreiben. |
| **MA-Verdacht** | Rolle widerspricht Import-Modus → Liste (wie CI5). Rein erzwungener Mitarbeiter-Import ohne Widerspruch = kein Verdacht. |
| **Identität (Update)** | Bestehender Treffer + abweichende Steuernummer (beide gesetzt) oder stark abweichender Name → Prüfliste (Datei / Bestand / überspringen). |
| **Kalender** | Nur bestätigter Mitarbeiter + Haken. |
| **Install** | Unverändert Direkt-Save (kein Staging). |

### Nicht in diesem Plan

- Neue CRM-Rolle  
- Automatisches Dubletten-Merge historischer Daten  

---

## Parent-Übersicht

| ID | Thema | Status | Token |
|----|--------|--------|-------|
| **CV0** | Spec / dieser Plan | [x] 2026-12-02 | 🟢 |
| **CV1** | `resolveForMode` (MA/Kunde/Lieferant/Sonstiges) | [x] 2026-12-02 | 🟡 |
| **CV2** | CRM: Staging für alle Modi + Install unverändert | [x] 2026-12-02 | 🟡 |
| **CV3** | Persistenz wenn Prüflisten leer (+ Auto Happy-Path) | [x] 2026-12-02 | 🟡 |
| **CV4** | MA-Verdacht modusabhängig | [x] 2026-12-02 | 🟡 |
| **CV5** | Identität Name/Steuernummer (Abweichung bei Update) | [x] 2026-12-02 | 🟡 |
| **CV6** | Selftest + UI-Hinweis + TODOS | [x] 2026-12-02 | 🟢🟡 |

**Reihenfolge:** CV0 → CV1 → CV2 → CV3 → CV4 → CV6 → **CV5**.

---

## Mini-IDs

### CV0 — Spec

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CV0a | Plan + Verweis in `TODOS.md` | 🟢 | [x] 2026-12-02 |

### CV1 — Nummern je Modus

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CV1a | `resolveOne` + `resolveForMode` in `ContactImportSonstigesNumbers` | 🟡 | [x] 2026-12-02 |

### CV2 — Staging CRM

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CV2a | Option `stage_reviews` in `InstallContactImporter` für alle Modi | 🟡 | [x] 2026-12-02 |
| CV2b | `ContactFileImportService` setzt Staging immer (nicht nur Sonstiges) | 🟡 | [x] 2026-12-02 |

### CV3 — Persistenz

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CV3a | `persistStaging` / `tryPersistIfReady` (Save + Kalender, Session leeren) | 🟡 | [x] 2026-12-02 |
| CV3b | Nach Import und nach Review-POSTs: wenn keine offenen Listen → speichern | 🟡 | [x] 2026-12-02 |

### CV4 — MA-Verdacht

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CV4a | Verdacht nur bei Rollen-Widerspruch zum Modus | 🟡 | [x] 2026-12-02 |

### CV5 — Identität

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CV5a | Bei Update: abweichende Steuernummer / stark abweichender Name → Prüfliste | 🟡 | [x] 2026-12-02 |

**CV5-Entscheidungen:** Vergleich Datei vs. Bestand (nur wenn beide Seiten gesetzt). Steuernummer: Ziffern-Normalisierung. Name: Normalisierung + `similar_text`/`levenshtein` (Teilstring ok). Review: Datei übernehmen / Bestand behalten / überspringen. Selftest `bin/contact-import-validierung-cv5-selftest.php`. Nebenbei: Review-Listen-Variablen ins Layout-`compact()` (sonst keine UI).

**Dev-Smoke 2026-12-02 (CI6c + CV5):** Remap/Konflikt/MA + Identität auf `ganz-om.de` grün. Zusätzlich: `EmailExistenceChecker` lässt RFC-Test-Domains (`.invalid`/`.test`/…) durch (Fixtures). Menu-Hinweis `hasOpenImportAttention` wiederhergestellt.

### CV6 — Nachweis

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CV6a | Selftest Modi + Persist-Ready | 🟡 | [x] 2026-12-02 |
| CV6b | UI-Hinweis Import-Formular; Partials generisch | 🟢 | [x] 2026-12-02 |
| CV6c | TODOS-Backlog-Zeile | 🟢 | [x] 2026-12-02 |

---

## Verweise

| Datei | Rolle |
|-------|--------|
| `src/Contact/ContactImportSonstigesNumbers.php` | Nummern, Staging, Reviews, Persist |
| `src/Install/InstallContactImporter.php` | Engine |
| `src/Contact/ContactFileImportService.php` | CRM-UI |
| `views/modules/kontakte.php` | Formular |
| `views/partials/contact-import-sonstiges-*.php` | Review-UI (inkl. identity) |
| `bin/contact-import-validierung-cv5-selftest.php` | CV5 Nachweis |
| `docs/KONTAKT-IMPORT-SONSTIGES-PLAN.md` | Sonstiges-Vorgänger |
