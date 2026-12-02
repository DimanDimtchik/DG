# Belege-Import — Rest (tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> Ist/Stand: [`IMPORT-BELEGE-TODO.md`](IMPORT-BELEGE-TODO.md) · Formate: [`IMPORT-FORMATE.md`](IMPORT-FORMATE.md) · Lexoffice-Kontext: [`LEXOFFICE-DG-MIGRATION.md`](LEXOFFICE-DG-MIGRATION.md) §4 · Fach-Backlog OCR: [`buchhaltung-todo.html`](buchhaltung-todo.html) §6 · Roadmap D2: [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md)  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md)

Stand: **2026-12-02** · Branch-Empfehlung: `DG/belege-import-…`  
**Nur Plan in diesem Ticket — keine Implementierung ohne Mini-ID-Auftrag.**

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Kein Explorer** | Nur Datei(en) / Checkliste der Mini-ID |
| **1 ID = 1 Commit-fähig** | Spec, 1 UI-Schritt, 1 Parser-/Match-Block, 1 Selftest oder 1 Smoke |
| **Kein Tenant im Produktcode** | Firmendaten / Konten nur Instanz-Settings/DB |
| **GoBD** | Import erzeugt höchstens **Entwürfe**; Buchung/Statuswechsel nur nach menschlicher Prüfung |
| **Kein stilles Überschreiben** | Felder nur vorschlagen oder nach Bestätigung übernehmen; Kontakt nie still anlegen |
| **Kein DATEV-EXTF / Live-ELSTER in Welle 1** | Strukturierte Buchungsstapel = BI9 (Gate) |

**Chat-Prompt:**  
`Nur Mini-ID BI3a laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur genannte Datei(en)/Checkliste. Kein Refactor. Kein DATEV-EXTF. Kein Tenant-Hardcode.`

---

## Token-Stufen

| Symbol | Wann |
|--------|------|
| 🟢 | Doc, Spec, UI-Hinweis, Guard |
| 🟡 | Code + Selftest |
| 🔴 | Manuelle Abnahme auf Dev (`ganz-om.de`) |

---

## Fachziel (verbindlich) — BI0

### Problem

Heute: Install-Import legt aus PDF/JPG/PNG/XML nur **leere Beleg-Entwürfe** + Dateianhang an (`InstallVoucherImporter`). Betrag, Kontakt, Steuersatz, Belegnummer fehlen. OCR/E-Rechnung läuft erst **clientseitig**, wenn jemand den Entwurf öffnet (`buchhaltung-import.mjs`). Massen-Nacharbeit und CRM-seitiger Upload außerhalb der Installation fehlen. `IMPORT-FORMATE.md`: Belege = „Staging, Verarbeitung TODO“.

### Zielbild (Welle 1)

| Thema | Regel |
|-------|--------|
| **Einstieg** | Belege-Import im **laufenden CRM** (nicht nur Install): Dateien/ZIP → Entwürfe mit Anhang |
| **Verarbeitung** | Pro Datei bestmögliche **Vorschläge** (E-Rechnung-XML → Textlayer → OCR), sichtbar am Entwurf / in Review-Liste |
| **Mensch bestätigt** | Übernahme ins Formular nur nach Aktion; keine Auto-Buchung, kein Auto-„gesendet“ |
| **Kontakt** | Match-Vorschlag (Name, USt-IdNr., ggf. Lieferantennummer); **kein** stilles Anlegen; alternativ „Kontakt später“ |
| **Prüfbarkeit** | Herkunft der Datei + Analyseweg (XML / Text / OCR / manuell) kurz am Entwurf/Protokoll; Endnutzer-Texte ohne Plan-Codes (`BI3` …) |
| **Install** | Bestehender Install-Pfad bleibt; gleiche Kernlogik wo sinnvoll (kein Parallel-Importer) |

### Nicht in diesem Plan (Welle 1)

- DATEV EXTF Buchungsstapel (→ **BI9**, Gate)
- Lexoffice-/sevDesk-**Struktur**-CSV als vollständige Belegkette (→ **BI8**, nach Review-Queue)
- Server-OCR / Cloud-OCR-Dienst
- PSD2-Bank-Sync, Factur-X-Einbettung Ausgang (andere Tickets)
- Hetzner-Cutover, ELSTER live, Lohn

### Ist (Code, Kurz)

| Baustein | Ort | Stand |
|----------|-----|--------|
| Install: Datei → Entwurf + Anhang | `InstallVoucherImporter` | ✅ leer |
| Queue-Typ Belege | `InstallImportQueue::TYPE_VOUCHERS` | ✅ |
| Pending-Status Install | `install_voucher_import_pending` | ✅ |
| Sofort-Upload am Formular | `POST /api/voucher?action=file_upload` | ✅ |
| Client: ZUGFeRD/XRechnung/UBL, Textlayer, Tesseract | `assets/js/buchhaltung-import.mjs` | ✅ vorhanden |
| Filter „Nur Entwürfe“ / Hinweis Install | `views/modules/buchhaltung-belege.php` | ✅ |
| CRM-Massenimport Belege | — | ❌ |
| Review-Liste Import-Entwürfe | — | ❌ |
| Kontakt-Match vor Formular | — | ❌ / schwach |
| Selftest Fixtures Beleg-OCR | — | ❌ |

---

## Parent-Übersicht

| ID | Thema | Status | Token |
|----|--------|--------|-------|
| **BI0** | Spec / dieser Plan | [x] 2026-12-02 | 🟢 |
| **BI1** | Docs-Nachzug Ist/Ziel + Verweise TODOS/IMPORT | [x] 2026-12-02 | 🟢 |
| **BI2** | CRM-Upload: Dateien/ZIP → Entwürfe (Kern wiederverwenden) | [ ] | 🟡🔴 |
| **BI3** | Review-Liste Import-Entwürfe (Status, Lücken, Öffnen) | [ ] | 🟡🔴 |
| **BI4** | Vorschlagsqualität: E-Rechnung / Text / OCR → Felder härten + Fixtures | [ ] | 🟡🔴 |
| **BI5** | Kontakt-Match-Vorschlag (ohne Auto-Anlage) | [ ] | 🟡🔴 |
| **BI6** | Konto-/Steuer-Hinweis (nur Vorschlag, SKR-Instanz) | [ ] | 🟡 |
| **BI7** | Install-Pfad an CRM-Kern anbinden + Hinweistexte | [ ] | 🟡🟢 |
| **BI8** | Gate: strukturierter CSV/Excel-Belegimport (Lexoffice/sevDesk) | [ ] | 🟢 → später 🟡 |
| **BI9** | Gate: DATEV EXTF Buchungsstapel | [ ] | 🟢 → später 🔴 |
| **BI10** | Selftest-Suite + Dev-Smoke-Notiz + Haken Docs | [ ] | 🟢🟡🔴 |

**Reihenfolge:** BI0 ✅ → BI1 ✅ → **BI2** → BI3 → BI4 → BI5 → BI6 → BI7 → BI10.  
**BI8/BI9** erst nach BI3 (Review) und ausdrücklichem Auftrag — nicht parallel zur Welle 1.

---

## Mini-IDs

Status: `[ ]` offen · `[~]` angefangen · `[x]` erledigt

### BI0 — Spec

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI0a | Dieser Plan | 🟢 | [x] 2026-12-02 |

---

### BI1 — Docs-Nachzug

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI1a | `IMPORT-BELEGE-TODO.md`: Abschnitt „Weiter“ → Verweis auf diesen Plan; Ist kurz belassen | 🟢 | [x] 2026-12-02 |
| BI1b | `IMPORT-FORMATE.md` Roadmap-Zeile Belege auf BI-Plan zeigen | 🟢 | [x] 2026-12-02 |
| BI1c | `TODOS.md`: Backlog/Handoff-Zeile + Prioritäten-Haken `[ ]` Belege-Import Welle 1 | 🟢 | [x] 2026-12-02 |

**Prompt:** `Nur Mini-ID BI1a–c laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur Docs-Verweise. Kein Code.`

**Nicht:** Implementierung, UI, Parser.

---

### BI2 — CRM-Massenupload → Entwürfe

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI2a | Spec-Notiz: erlaubte Endungen (wie Install), ZIP, Batch-Größe, Speicherort, Rechte (Buchhaltung) | 🟢 | [ ] |
| BI2b | Service/Kern: Datei → `createDraft` + `attachFromPath` (gemeinsam nutzbar Install + CRM); Herkunftsmarker z. B. `crm_import` | 🟡 | [ ] |
| BI2c | UI unter Buchhaltung → Belege: Upload-Bereich Katalog-Klassen (`.dg-form` / `.dg-button`), kein Parallel-CSS | 🟡 | [ ] |
| BI2d | Dev-Smoke: 2 PDF/1 Bild → 3 Entwürfe mit Anhang · kurze Notiz | 🔴 | [ ] |

**Prompt:** `Nur Mini-ID BI2b laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur Kern Service/Importer. Kein DATEV. Kein Auto-Buchen.`

**Nicht:** OCR-Server, Kontakt anlegen, Buchung, ExtF.

---

### BI3 — Review-Liste

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI3a | Liste/Filter: Import-Entwürfe mit Lücken (Kontakt / Betrag / Datum / Datei) · Endnutzer-Texte | 🟡 | [ ] |
| BI3b | Aktionen: Öffnen · „erledigt/geprüft“ markieren (ohne Buchung) · optional ausblenden | 🟡 | [ ] |
| BI3c | Smoke: nach BI2 Liste zeigt Lücken; nach manuellem Ausfüllen verschwindet/ändert Status | 🔴 | [ ] |

**Prompt:** `Nur Mini-ID BI3a laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur Review-Liste UI+Query. Kein OCR-Refactor.`

**Nicht:** Massen-Auto-Fill, Storno, DATEV.

---

### BI4 — Vorschlagsqualität (Client + Fixtures)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI4a | Fixtures unter `docs/testdata/` oder `demo/`: 1× XRechnung/XML, 1× Text-PDF-Beschreibung, 1× Scan-Notiz (was erwartet wird) | 🟢 | [ ] |
| BI4b | Härten: Rechnungsnr., Datum, Brutto/Netto/USt, Steuersatz — nur `buchhaltung-import.mjs` / bestehende Parse-Module | 🟡 | [ ] |
| BI4c | Selftest oder dokumentierter Browser-Check gegen Fixtures; Ergebnis in `IMPORT-BELEGE-TODO.md` | 🟡🔴 | [ ] |

**Prompt:** `Nur Mini-ID BI4b laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur Parse/Vorschlag-Härte. Kein Server-OCR.`

**Nicht:** Neues OCR-Backend, Kontobuchung.

---

### BI5 — Kontakt-Match

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI5a | Spec: Match-Reihenfolge USt-IdNr. → exakter Name → Lieferantennummer; bei Mehrdeutigkeit Liste, kein Auto-Pick | 🟢 | [ ] |
| BI5b | API/Service: Vorschläge lesen (nur IDs/Namen), UI-Auswahl am Entwurf | 🟡 | [ ] |
| BI5c | Smoke: bekannter Lieferant wird vorgeschlagen; unbekannter → Hinweis „Kontakt wählen/anlegen“ ohne Auto-Create | 🔴 | [ ] |

**Prompt:** `Nur Mini-ID BI5b laut docs/BELEGE-IMPORT-REST-PLAN.md. Match-Vorschlag ohne Kontakt-Create.`

**Nicht:** Dubletten-Merge historischer Kontakte, Import Sonstiges (eigener Plan).

---

### BI6 — Konto-/Steuer-Hinweis

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI6a | Spec: nur **Hinweis**/Vorauswahl aus vorhandenen Kontohinweisen/SKR; keine neuen Konten anlegen | 🟢 | [ ] |
| BI6b | Optional Vorauswahl Aufwandskonto / Steuersatz am Entwurf wenn Vorschlag eindeutig; sonst leer + Hinweis | 🟡 | [ ] |

**Prompt:** `Nur Mini-ID BI6a laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur Spec. Kein Code.`

**Nicht:** Automatische Hauptbuch-Buchung.

---

### BI7 — Install an CRM-Kern

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI7a | `InstallVoucherImporter` auf gemeinsamen Kern (BI2b) umbiegen; Pending-Settings behalten | 🟡 | [ ] |
| BI7b | Install- und Belege-Hinweistexte angleichen („Entwürfe prüfen“) — Katalog/Form-Regeln | 🟢 | [ ] |

**Prompt:** `Nur Mini-ID BI7a laut docs/BELEGE-IMPORT-REST-PLAN.md. Install auf gemeinsamen Kern. Kein ExtF.`

**Nicht:** Install-Wizard Redesign.

---

### BI8 — Gate: Struktur-CSV Lexoffice/sevDesk (später)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI8a | Spec-only: Spalten, Mapping, nur offene Posten vs. Archiv — Verweis [`LEXOFFICE-DG-MIGRATION.md`](LEXOFFICE-DG-MIGRATION.md) §4 | 🟢 | [ ] |
| BI8b+ | Implementierung **nur nach Auftrag** und nach BI3 | 🟡 | gesperrt |

**Nicht starten** ohne ausdrücklichen Chat-Befehl „BI8“.

---

### BI9 — Gate: DATEV EXTF (später)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI9a | Spec-only: warum Assistent heute nein ([`IMPORT-FORMATE.md`](IMPORT-FORMATE.md)); eigener Buchungs-Import-Pfad | 🟢 | [ ] |
| BI9b+ | Parser/Import **nur nach Auftrag** | 🔴 | gesperrt |

**Nicht starten** ohne ausdrücklichen Chat-Befehl „BI9“.

---

### BI10 — Abschluss Welle 1

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI10a | Selftests grün (`bin/…` falls angelegt) + UI-Spacing-Guard wenn Views geändert | 🟡 | [ ] |
| BI10b | Dev-Smoke-Notiz (Upload → Review → OCR/XML → Kontakt → Speichern Entwurf) | 🔴 | [ ] |
| BI10c | Haken in diesem Plan + `IMPORT-BELEGE-TODO.md` + `TODOS.md`; `buchhaltung-todo.html` §6 Status anpassen | 🟢 | [ ] |

**Prompt:** `Nur Mini-ID BI10c laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur Doc-Haken. Kein Feature-Code.`

---

## Abnahme Welle 1 (kurz)

- [ ] CRM: mehrere Dateien → Entwürfe mit Anhang  
- [ ] Review-Liste zeigt Lücken; nach Pflege aktualisiert  
- [ ] E-Rechnung oder Text-PDF füllt Vorschläge; Übernahme nur bestätigt  
- [ ] Kontakt-Match ohne Auto-Anlage  
- [ ] Install-Import nutzt denselben Kern  
- [ ] Keine Auto-Buchung; Guards/Selftests grün  
- [ ] Kein Tenant-Hardcode; UI laut Katalog  

---

## Verweise

| Datei | Rolle |
|-------|--------|
| [`IMPORT-BELEGE-TODO.md`](IMPORT-BELEGE-TODO.md) | Ist-Implementierung Kurz |
| [`IMPORT-FORMATE.md`](IMPORT-FORMATE.md) | Formate / Presets / Roadmap |
| [`LEXOFFICE-DG-MIGRATION.md`](LEXOFFICE-DG-MIGRATION.md) | Offene Belege fachlich |
| [`KONTAKT-IMPORT-SONSTIGES-PLAN.md`](KONTAKT-IMPORT-SONSTIGES-PLAN.md) | Vorbild tokenarm Mini-IDs |
| `src/Install/InstallVoucherImporter.php` | Install-Ist |
| `assets/js/buchhaltung-import.mjs` | Client-Analyse Ist |
