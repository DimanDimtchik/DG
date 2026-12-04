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
| Review-Liste Import-Entwürfe | `VoucherImportReviewService` + Partial | ✅ BI3a–c |
| Kontakt-Match vor Formular | — | ❌ / schwach |
| Selftest Fixtures Beleg-OCR | — | ❌ |

---

## Parent-Übersicht

| ID | Thema | Status | Token |
|----|--------|--------|-------|
| **BI0** | Spec / dieser Plan | [x] 2026-12-02 | 🟢 |
| **BI1** | Docs-Nachzug Ist/Ziel + Verweise TODOS/IMPORT | [x] 2026-12-02 | 🟢 |
| **BI2** | CRM-Upload: Dateien/ZIP → Entwürfe (Kern wiederverwenden) | [x] BI2a–d ✅ 2026-12-02 | 🟡🔴 |
| **BI3** | Review-Liste Import-Entwürfe (Status, Lücken, Öffnen) | [x] BI3a–c ✅ 2026-12-02 | 🟡🔴 |
| **BI4** | Vorschlagsqualität: E-Rechnung / Text / OCR → Felder härten + Fixtures | [x] BI4a–c ✅ 2026-12-02 | 🟡🔴 |
| **BI5** | Kontakt-Match-Vorschlag (ohne Auto-Anlage) | [x] BI5a–c ✅ 2026-12-02 | 🟡🔴 |
| **BI6** | Konto-/Steuer-Hinweis (nur Vorschlag, SKR-Instanz) | [x] BI6a–b ✅ 2026-12-02 | 🟡 |
| **BI7** | Install-Pfad an CRM-Kern anbinden + Hinweistexte | [x] BI7a–b ✅ 2026-12-02 | 🟡🟢 |
| **BI8** | Gate: strukturierter CSV/Excel-Belegimport (Lexoffice/sevDesk) | [~] BI8a ✅ · BI8b ✅ | 🟢 → später 🟡 |
| **BI9** | Gate: DATEV EXTF Buchungsstapel | [x] BI9a–e ✅ | 🟢 |
| **BI10** | Selftest-Suite + Dev-Smoke-Notiz + Haken Docs | [x] BI10a–c ✅ 2026-12-02 | 🟢🟡🔴 |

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
| BI2a | Spec-Notiz: erlaubte Endungen (wie Install), ZIP, Batch-Größe, Speicherort, Rechte (Buchhaltung) | 🟢 | [x] 2026-12-02 |
| BI2b | Service/Kern: Datei → `createDraft` + `attachFromPath` (gemeinsam nutzbar Install + CRM); Herkunftsmarker z. B. `crm_import` | 🟡 | [x] 2026-12-02 |
| BI2c | UI unter Buchhaltung → Belege: Upload-Bereich Katalog-Klassen (`.dg-form` / `.dg-button`), kein Parallel-CSS | 🟡 | [x] 2026-12-02 |
| BI2d | Dev-Smoke: 2 PDF/1 Bild → 3 Entwürfe mit Anhang · kurze Notiz | 🔴 | [x] 2026-12-02 |

**Prompt:** `Nur Mini-ID BI3a laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur Review-Liste UI+Query. Kein OCR-Refactor.`

**Nicht:** OCR-Server, Kontakt anlegen, Buchung, ExtF.

**BI2b-Notiz:** `src/Accounting/VoucherDraftImportService.php` · `importOneFromPath` / `importBatchFromDir` · CRM-Staging `storage/belege-import/{incoming,expanded,failed}` · ZIP-Expand flach · `source=crm_import` · Pending-Key `crm_voucher_import_pending` · API-Aktion-Name `crm_draft_import` (UI/Route = BI2c) · Selftest `bin/voucher-draft-import-bi2b-selftest.php`. Install-Umbau = **BI7a ✅** (`InstallVoucherImporter` → Kern + `SOURCE_INSTALL`).

**BI2c-Notiz:** Panel „Belege importieren“ in `views/modules/buchhaltung-belege.php` (`.dg-form` / `.dg-form-actions` / `.dg-button--primary`, nur `canEdit` + DB, nicht Dienstleistungen-Fokus) · Page-POST `crm_beleg_import` in `index.php` · API `POST /api/voucher?action=crm_draft_import` · `importCrmUploads` / `stageUploadedFiles`.

**BI2d-Smoke-Notiz (ganz-om.de, 2026-12-02):** CLI `php bin/voucher-draft-import-bi2d-smoke.php` auf Dev — Fixtures 2× PDF + 1× PNG → Staging → `processCrmBatch` → **3 Entwürfe** IDs **47, 48, 49**, je 1 Anhang `source=crm_import`, Draft-Count 0→3, skipped 0. Marker `BI2d-Smoke` in Notes. UI-Dateien selektiv auf Dev gesynct. Cleanup: `php bin/voucher-draft-import-bi2d-smoke.php --cleanup`.

#### BI2a — Spec (verbindlich für BI2b–d) ✅ 2026-12-02

Nur Spezifikation — Code = **BI2b+**, UI = **BI2c**. Kein Parser-/OCR-Refactor, kein Auto-Buchen.

##### Ist (relevant)

| Baustein | Verhalten heute |
|----------|-----------------|
| Endungen Install | `InstallVoucherImporter::ALLOWED_EXT` = `pdf`, `jpg`, `jpeg`, `png`, `webp`, `gif`, `xml` |
| Endungen Ablage | `VoucherFileStorage::MIME_MAP` / `allowedExtensions()` — **gleiche** Menge; Accept `.pdf,.jpg,.jpeg,.png,.webp,.gif,.xml` |
| Max. Dateigröße | `VoucherFileStorage::MAX_BYTES` = **25 MB** |
| Batch Install | `BATCH_SIZE = 8` Dateien pro Lauf |
| Staging Install | `storage/install-import/vouchers/` · Fehler → `…/failed/` |
| Endablage | `storage/vouchers/{voucherId}/` · Metadaten `dg_voucher_files.source` (max. 24 Zeichen) |
| Herkunft Install | `attachFromPath(…, 'install_import')` |
| ZIP Install-Belege | **nein** — nur Einzeldateien in Staging |
| Sofort-Upload Formular | `VoucherApi::file_upload`: Zugang `MenuRegistry::canAccess(…, 'buchhaltung-belege')` + Schreibrecht `RoleResolver::canEdit` + CSRF |

##### Soll CRM-Massenupload (Welle 1)

**Erlaubte Nutzdateien (identisch Install / FileStorage):**

| Endung | MIME (Ablage) | Hinweis |
|--------|---------------|---------|
| `pdf` | `application/pdf` | Scan oder Text-PDF |
| `jpg` / `jpeg` | `image/jpeg` | |
| `png` | `image/png` | |
| `webp` | `image/webp` | |
| `gif` | `image/gif` | |
| `xml` | `application/xml` | XRechnung/UBL o. Ä. — Analyse später Client (BI4) |

Andere Endungen: **überspringen** + Fehlertext (Dateiname), kein Abbruch der ganzen Charge.  
Groß-/Kleinschreibung der Endung egal (`PDF` = `pdf`).

**ZIP (nur CRM-Massenupload, neu ggü. Install):**

| Regel | Vorgabe |
|-------|---------|
| Upload | Ein oder mehrere `.zip` **neben** Einzeldateien erlaubt; HTML-`accept` ergänzt `.zip` |
| Entpacken | Flach: nur Einträge **ohne** Pfad-Traversal (`..`), nur Basename; Ordnerstruktur ignorieren (Datei flach werten) |
| Filter | Nur Einträge mit erlaubter Nutz-Endung (Tabelle oben); `__MACOSX/`, `.`-Dateien, Verzeichnisse: ignorieren |
| Verschachtelung | **Kein** Entpacken von ZIP-in-ZIP; innere `.zip` = übersprungen + Hinweis |
| Limit je ZIP | Max. **100** Kandidaten-Einträge mit erlaubter Endung; darüber Rest überspringen + Hinweis „ZIP zu viele Dateien“ |
| Größe | Jede entpackte Nutzdatei ≤ 25 MB (wie FileStorage); Zip-Archiv selbst ≤ **100 MB** |
| PHP | `ZipArchive` Pflicht; fehlt die Extension → klarer Fehler, kein Partial-Silent |

**Batch / Durchsatz:**

| Parameter | Wert | Begründung |
|-----------|------|------------|
| Verarbeitungs-Batch | **8** Dateien/Request (wie Install) | PHP-Timeout / Speicher schonen |
| Dateien pro Upload-Request | Max. **40** Nutzdateien nach ZIP-Expand (Einzel + aus ZIPs) | UI/Request-Größe; Rest → Folgebatches oder erneuter Upload |
| Ergebnis pro Datei | 1 Beleg-**Entwurf** + 1 Anhang | 1:1; keine Zusammenführung |
| Fehlschlag Einzeldatei | überspringen, in Staging `failed/` legen, Charge weiter | wie Install |

**Speicherorte (Instanz, nie Shared-Core-fremd):**

| Phase | Pfad | Inhalt |
|-------|------|--------|
| Staging CRM | `storage/belege-import/incoming/` | Roh-Uploads (Einzel + ZIP) vor Verarbeitung |
| Expand | `storage/belege-import/expanded/` | Entpackte Nutzdateien (kurzlebig) |
| Fehler | `storage/belege-import/failed/` | nicht verarbeitet |
| Endablage | `storage/vouchers/{id}/` via `attachFromPath` | GoBD-Original am Entwurf |
| Settings-Fortschritt (optional BI2b) | eigener Key z. B. `crm_voucher_import_pending` — **nicht** `install_voucher_import_pending` vermischen | Fortschritt/IDs/Fehler analog Install |

Nach erfolgreichem `attachFromPath`: Staging-Kopie der Nutzdatei löschen. ZIPs nach Expand löschen oder in `failed` nur bei Totalausfall.

**Herkunftsmarker:** `dg_voucher_files.source` = **`crm_import`** (≤ 24 Zeichen). Install bleibt `install_import`. Formular-Sofort-Upload bleibt `upload`.

**Entwurf-Defaults (BI2b, hier festgehalten):**

- `voucher_type` = `expense` (Eingangsbeleg-Masse; wie Install)
- `supplier_name` / Beschreibung aus Dateiname (bereinigt), Notes: Herkunft „CRM-Import“ + Dateiname + Hinweis Kontakt/Betrag/Konto ergänzen
- **Kein** Kontakt, Betrag, Konto, Steuersatz, Statuswechsel, Buchung
- Kein stilles Kontakt-Anlegen

**Rechte (verbindlich für BI2b/c):**

| Aktion | Wer |
|--------|-----|
| Upload-UI sehen / Seite Belege | `MenuRegistry::canAccess($user, 'buchhaltung-belege')` (= Admin **oder** Modul `buchhaltung`) |
| Massenupload POST / Entwürfe anlegen | zusätzlich `RoleResolver::canEdit($user)` + gültiges CSRF — analog `VoucherApi::file_upload` |
| Nur Leserecht Buchhaltung | **kein** Upload |

Keine neue CRM-Rolle. Kein Tenant-/Firmen-Hardcode.

**API-/UI-Skizze (nicht implementieren in BI2a):**

- Einstieg: **Buchhaltung → Belege** (kein neuer Menüpunkt)
- POST (Name in BI2b festlegen), multipart: Dateien + optional ZIPs
- Antwort: Anzahl angelegt / übersprungen / Fehlerliste (Dateiname + Kurzgrund)
- Endnutzer-Texte ohne Plan-Codes (`BI2` …)

##### Abnahme BI2a

| Prüfung | Ergebnis |
|---------|----------|
| Endungen = Install/FileStorage dokumentiert | ✅ |
| ZIP-Regeln (flach, Limits, kein ZIP-in-ZIP) | ✅ |
| Batch 8 / Request-Cap 40 / 25 MB / ZIP ≤ 100 MB | ✅ |
| Staging `storage/belege-import/…` · Endablage `storage/vouchers/{id}/` · `crm_import` | ✅ |
| Rechte = Belege-Zugang + `canEdit` + CSRF | ✅ |
| Kein Code in diesem Chat | ✅ |

**Nicht:** Service-Code (BI2b), UI (BI2c), Smoke (BI2d), OCR, Kontakt-Match, DATEV/EXTF, Install-Umbau (BI7).

---

### BI3 — Review-Liste

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI3a | Liste/Filter: Import-Entwürfe mit Lücken (Kontakt / Betrag / Datum / Datei) · Endnutzer-Texte | 🟡 | [x] 2026-12-02 |
| BI3b | Aktionen: Öffnen · „erledigt/geprüft“ markieren (ohne Buchung) · optional ausblenden | 🟡 | [x] 2026-12-02 |
| BI3c | Smoke: nach BI2 Liste zeigt Lücken; nach manuellem Ausfüllen verschwindet/ändert Status | 🔴 | [x] 2026-12-02 |

**Prompt:** `Nur Mini-ID BI4b laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur Parse/Vorschlag-Härte. Kein Server-OCR.`

**BI3a-Notiz:** `VoucherImportReviewService` (Query + Lücken Kontakt/Betrag/Datum/Datei) · Partial `views/partials/belege-import-review.php` · GET `import_gap` · Selftest `bin/voucher-import-review-bi3a-selftest.php`. Öffnen-Link vorhanden; „geprüft“/Ausblenden = BI3b. Datum-Lücke = Belegdatum noch Anlagetag (Import-Platzhalter).

**BI3b-Notiz:** Migration **170** `import_reviewed_at/by` + `import_hidden_at/by` · Aktionen Geprüft / Ausblenden / Wieder anzeigen (POST, CSRF, Audit, **keine** Buchung/`is_draft=0`) · GET `import_review` · Selftest `bin/voucher-import-review-bi3b-selftest.php`.

**BI3c-Smoke-Notiz (ganz-om.de, 2026-12-02):** CLI `php bin/voucher-import-review-bi3c-smoke.php --cleanup-after` — 3 CRM-Import-Entwürfe IDs **57/58/59**; offene Liste zeigt Kontakt-/Betrag-/Datum-Lücken; nach Ausfüllen (Kontakt+Betrag+Datum) ID **57** weg aus offener Lücken-Liste bei `is_draft=1`; Geprüft ID **58** → Ansicht Geprüft; Ausblenden/Wieder-anzeigen ID **59**; Migration 170 gelaufen. BI3b-Dateien selektiv auf Dev gesynct. Cleanup im Lauf.

**Nicht:** Massen-Auto-Fill, Storno, DATEV.

---

### BI4 — Vorschlagsqualität (Client + Fixtures)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI4a | Fixtures unter `docs/testdata/` oder `demo/`: 1× XRechnung/XML, 1× Text-PDF-Beschreibung, 1× Scan-Notiz (was erwartet wird) | 🟢 | [x] 2026-12-02 |
| BI4b | Härten: Rechnungsnr., Datum, Brutto/Netto/USt, Steuersatz — nur `buchhaltung-import.mjs` / bestehende Parse-Module | 🟡 | [x] 2026-12-02 |
| BI4c | Selftest oder dokumentierter Browser-Check gegen Fixtures; Ergebnis in `IMPORT-BELEGE-TODO.md` | 🟡🔴 | [x] 2026-12-02 |

**Prompt:** `Nur Mini-ID BI5a laut docs/BELEGE-IMPORT-REST-PLAN.md. Match-Spec ohne Kontakt-Create.`

**BI4a-Notiz:** Fixtures `docs/testdata/import-fixtures/belege/` — `xrechnung-demo.xml` (Parser ✅ RE-2026-1001 / 119.00 / 19 %), `text-pdf-beschreibung.txt` (Soll `TR-77821`; Ist-Lücke Label `Rechnungsnummer:` → BI4b), `scan-notiz.md` (OCR-Rauschen + Soll `RH-4409` / 220.15). Index in `import-fixtures/README.md`.

**BI4b-Notiz:** `receipt-parse-core.mjs` — `Rechnungsnummer`/`Rechnunqsnummer`, OCR-Datum/Beträge (`185,OO`/`22O,15`), `Gesarnt`→Gesamt, `l9%`→19%. `buchhaltung-import.mjs` — `enrichSuggestion` Netto/MwSt/Satz/Datum; Selftest `node bin/voucher-import-suggest-bi4b-selftest.mjs` ✅ XML+Text+Scan.

**BI4c-Notiz:** Fixture-Abnahme Selftest ✅ 2026-12-02 — `node bin/voucher-import-suggest-bi4c-selftest.mjs`; Ergebnistabelle in [`IMPORT-BELEGE-TODO.md`](IMPORT-BELEGE-TODO.md) § BI4c. Kein Server-OCR; optionaler UI-Browser = BI10b.

**Nicht:** Neues OCR-Backend, Kontobuchung.

---

### BI5 — Kontakt-Match

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI5a | Spec: Match-Reihenfolge USt-IdNr. → exakter Name → Lieferantennummer; bei Mehrdeutigkeit Liste, kein Auto-Pick | 🟢 | [x] 2026-12-02 |
| BI5b | API/Service: Vorschläge lesen (nur IDs/Namen), UI-Auswahl am Entwurf | 🟡 | [x] 2026-12-02 |
| BI5c | Smoke: bekannter Lieferant wird vorgeschlagen; unbekannter → Hinweis „Kontakt wählen/anlegen“ ohne Auto-Create | 🔴 | [x] 2026-12-02 |

**Prompt:** `Nur Mini-ID BI6a laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur Spec. Kein Code.`

**BI5b-Notiz:** `VoucherContactMatchService` (Normierung + Stufen-Match, kein Write) · GET `/api/voucher?action=contact_match` · UI Belegformular „Kontaktvorschlag prüfen“ + Liste · nach OCR/XML-Übernahme via `dgVoucherContactMatch` · Selftest `bin/voucher-contact-match-bi5b-selftest.php`. `contact_id` erst nach Klick; kein Kontakt-Create.

**BI5c-Smoke-Notiz (ganz-om.de, 2026-12-02):** CLI `php bin/voucher-contact-match-bi5c-smoke.php` — Smoke-Lieferant id **2060** (`DE116481691` / LiefNr `BI5C-FB7D9B`) → Vorschlag über USt, Name und Lieferantennummer ✅ · unbekannte Werte → leere Liste + Hinweis `Kein passender Kontakt — bitte wählen oder später anlegen.` · Kontaktzahl unverändert (kein Auto-Create) · Entwurf id **52** behält `contact_id=NULL` nach Match · Cleanup-After entfernt Entwurf + Smoke-Kontakt. Cleanup: `php bin/voucher-contact-match-bi5c-smoke.php --cleanup`.

**Nicht:** Dubletten-Merge historischer Kontakte, Import Sonstiges (eigener Plan).

#### BI5a — Spec (verbindlich für BI5b–c) ✅ 2026-12-02

Nur Spezifikation — Code/API = **BI5b**, Smoke = **BI5c**. Kein Kontakt-Create, kein Dubletten-Merge, kein Auto-`contact_id` am Entwurf.

##### Ist (relevant)

| Baustein | Verhalten heute |
|----------|-----------------|
| Entwurf | `VoucherRepository::createDraft`: `contact_id` immer `NULL`; `supplier_name` aus Dateiname / Payload |
| CRM-Import | `VoucherDraftImportService`: kein Kontakt-Match |
| Client-Analyse | `buchhaltung-import.mjs` / E-Rechnung / OCR: `supplier`, `vatId`, ggf. „Kundennummer beim Lieferanten“ — setzt Suchfeld, **kein** Auto-`contact_id` |
| Kontaktsuche Belege | `VoucherApi::handleContactSearch` → `ContactRepository::pickerItems` = `LIKE %q%` (Name/Firma/E-Mail/KdNr/…) |
| USt-IdNr. Kontakt | Spalte `dg_contacts.vat_id` — Speichern nur `trim`; **kein** `findByVatId` |
| Exakter Name | **kein** Finder `display_name` / `company_name` |
| Lieferantennummer CRM | `dg_contacts.supplier_number` · `ContactRepository::findBySupplierNumber` (TRIM, `ORDER BY id LIMIT 1`) |
| „Kundennummer beim Lieferanten“ | Analyse-Feld → Form `supplier_customer_number` — **andere Semantik** als CRM-`supplier_number` |
| Stilles Anlegen | verboten (BI0 / GoBD); Bridge legt nur Prefill für **manuelle** Kontaktanlage |

##### Soll Match-Vorschlag (Welle 1)

**Eingaben (aus Analyse oder manuell am Entwurf, beliebig viele leer):**

| Eingabe | Quelle typisch | Normalisierung vor Match |
|---------|----------------|--------------------------|
| USt-IdNr. | E-Rechnung / OCR `vatId` | Leerzeichen/Punkte/Bindestriche entfernen; Buchstaben **Groß**; leerer String = Stufe überspringen |
| Lieferantenname | `supplier` / `supplier_name` | `trim`; interne Mehrfach-Leerzeichen → ein Space; **kein** Fuzzy, keine Rechtsform-Strip in BI5 |
| Lieferantennummer (CRM) | nur wenn explizit als CRM-LiefNr. bekannt/eingegeben | `trim`; leerer String = Stufe überspringen |

**Nicht** als Match-Schlüssel in BI5: E-Mail, Login, Kundennummer (`customer_number`), „Kundennummer beim Lieferanten“ (`supplier_customer_number`), Steuernummer (`tax_number`), IBAN. (Sonst Verwechslung / falsche Treffer; optional später eigener Auftrag.)

**Suchraum:** alle Zeilen in `dg_contacts` der **Instanz-DB** (kein Soft-Delete-Filter im Ist-Schema). Kein Tenant-Hardcode.  
Rollenfilter Welle 1: **kein** Zwangsfilter „nur Lieferant“ — Treffer aller Rollen erlaubt; UI-Label darf Rolle/Nummer zeigen. (Eingangsbeleg oft Lieferant, aber Match darf nicht still verwerfen.)

**Reihenfolge (streng nacheinander — erste Stufe mit ≥1 Treffer stoppt weitere Stufen):**

1. **USt-IdNr.** — wenn Eingabe nach Normalisierung nicht leer: alle Kontakte mit normalisierter `vat_id` **gleich** der Eingabe.  
   - 0 Treffer → Stufe 2  
   - 1 Treffer → Vorschlagsliste mit genau diesem Kontakt (`confidence` = stark / Schlüssel `vat_id`)  
   - ≥2 Treffer → **Liste**, kein Auto-Pick (`confidence` = mehrdeutig)
2. **Exakter Name** — wenn Name-Eingabe nicht leer: Match wenn normalisierter Vergleichswert **zeichengenau gleich** (nach Trim/Space-Collapse; **case-insensitive**) gegen **eines** von: `company_name`, `display_name`, oder zusammengesetzt `first_name`+` `+`last_name` (nur wenn beide gesetzt).  
   - LIKE/`%…%` / Phonetik / Teilstring: **verboten** in BI5  
   - 0 / 1 / ≥2 wie oben (`confidence` Schlüssel `name`)
3. **Lieferantennummer** — wenn CRM-LiefNr.-Eingabe nicht leer: `TRIM(supplier_number) = Eingabe` (wie bestehender Finder-Semantik; bei mehreren Zeilen **alle** liefern, nicht still `LIMIT 1` als einzige Wahrheit).  
   - 0 / 1 / ≥2 wie oben (`confidence` Schlüssel `supplier_number`)

Wenn alle Stufen 0 Treffer oder alle Eingaben leer: **leere Vorschlagsliste** + Endnutzer-Hinweis sinngemäß „Kein passender Kontakt — bitte wählen oder später anlegen.“ (Formulierung ohne Plan-Codes.)

##### Ergebnis-Modell (für BI5b)

| Feld | Regel |
|------|-------|
| Rückgabe | Liste `{ id, label, match_key, match_value_preview? }` — **keine** stillen Writes |
| `label` | wie Picker: bevorzugt `company_name` sonst `display_name` sonst Personenname |
| Eindeutig (genau 1) | UI darf Kontakt **vorauswählen/hervorheben**, setzt `contact_id` am Entwurf **erst nach Bestätigung** (Speichern / „Übernehmen“) |
| Mehrdeutig (≥2) | nur Liste; Nutzer wählt einen oder verwirft; kein Default-Pick nach kleinster `id` |
| `contact_id` schreiben | nur bestehende API/Formular-Pfade nach Nutzeraktion — Match-Service selbst **nie** |
| Kontakt anlegen | **nie** aus Match; optional Link „Kontakt anlegen“ mit Prefill (bestehende Bridge) — eigener Klick |
| Rechte | Lesen Vorschläge: Zugang Belege (`canAccess` buchhaltung-belege); Übernehmen/`contact_id`: zusätzlich `canEdit` + CSRF wie Beleg speichern |
| Prüfbarkeit | Kurz vermerken, welcher Schlüssel traf (`USt-IdNr.` / Name / Lieferantennummer) — für Nachvollzug; keine Plan-Codes in UI |

**API-/UI-Skizze (nicht implementieren in BI5a):**

- Server: z. B. Service `suggestForVoucherDraft` / API-Action unter `/api/voucher` — Query: `vat_id`, `name`, `supplier_number` (und/oder `voucher_id` zum Lesen gespeicherter Entwurfsfelder)
- UI: am Entwurf / Review — Vorschlagsliste + bestehende Kontaktsuche als Fallback
- Endnutzer-Texte ohne Plan-Codes (`BI5` …)

##### Abnahme BI5a

| Prüfung | Ergebnis |
|---------|----------|
| Reihenfolge USt-IdNr. → exakter Name → Lieferantennummer dokumentiert | ✅ |
| Mehrdeutigkeit = Liste, kein Auto-Pick; 1 Treffer = Vorschlag ohne stilles Write | ✅ |
| Normalisierung USt/Name/LiefNr. + kein Fuzzy/LIKE für Name | ✅ |
| Abgrenzung `supplier_customer_number` vs. `supplier_number` | ✅ |
| Kein Auto-Create / kein Dubletten-Merge | ✅ |
| Kein Code in diesem Chat | ✅ |

**Nicht:** Service/API/UI (BI5b), Smoke (BI5c), OCR-Härte (BI4b), Konto-Vorschlag (BI6), Kontakt-Import Sonstiges.

---

### BI6 — Konto-/Steuer-Hinweis

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI6a | Spec: nur **Hinweis**/Vorauswahl aus vorhandenen Kontohinweisen/SKR; keine neuen Konten anlegen | 🟢 | [x] 2026-12-02 |
| BI6b | Optional Vorauswahl Aufwandskonto / Steuersatz am Entwurf wenn Vorschlag eindeutig; sonst leer + Hinweis | 🟡 | [x] 2026-12-02 |

**Prompt:** `Nur Mini-ID BI6b laut docs/BELEGE-IMPORT-REST-PLAN.md. Vorauswahl nur wenn eindeutig; sonst leer + Hinweis. Kein Konto anlegen. Keine Buchung.`

**Nicht:** Automatische Hauptbuch-Buchung · neue Konten im SKR anlegen · DATEV-EXTF.

**BI6b-Notiz:** `VoucherAccountTaxSuggestService` · API `GET /api/voucher?action=account_tax_suggest` · UI in `buchhaltung-import.mjs` (Hinweis + Vorauswahl nur bei eindeutigem Konto/Satz, leere Zeile nicht überschreiben) · kein DB-Write, keine Konto-Anlage · Selftest `bin/voucher-account-tax-suggest-bi6b-selftest.php`.

#### BI6a — Spec (verbindlich für BI6b) ✅ 2026-12-02

Nur Spezifikation — Code/API/UI = **BI6b**. Kein Konto anlegen, keine Hauptbuch-Buchung, kein stilles Write von `account_number` / `tax_rate` am Entwurf.

##### Ist (relevant)

| Baustein | Verhalten heute |
|----------|-----------------|
| Entwurf CRM/Install | `createDraft` / `VoucherDraftImportService`: `account_number` leer, `tax_rate` Default-Form-Pfad; **kein** Konto-/Steuer-Vorschlag aus Datei |
| Client-Analyse | `buchhaltung-import.mjs` `applySuggestion`: setzt bei Nutzeraktion `taxPercent` → Select `tax_rate` (0/7/19); **setzt kein** Aufwand-/Erlöskonto |
| Kontosuche Belege | `VoucherApi::handleAccountSearch` / `handleAccountLookup` → `ChartAccountRepository` + `ChartAccountBookingEligibility` (Abschnitt Aufwand/Ertrag je Belegart) |
| Steuersatz-Hinweis aus Konto | `ChartAccountBookingEligibility::inferTaxRateFromAccountName` — Marker `19 %` / `7 %` / `0 %` / steuerfrei im **Kontonamen**; Rückgabe `suggested_tax_rate` |
| Filter Suche nach Satz | `ChartAccountRepository::search(…, taxRate)` + `matchesVoucherTaxRate` — schränkt Treffer auf Konten mit passendem Namensmarker ein |
| Standard-Erlöskonto | `LedgerAccounts::revenueAccount(skr, taxRate)` — SKR03 `8300`/`8400`, SKR04 `4300`/`4400` (7 %/19 %) |
| Standard-Aufwandskonto | **kein** festes Default je Steuersatz in `LedgerAccounts` — Nutzer wählt Aufwandskonto manuell |
| Aktiver SKR | `ChartOfAccountsSettings::activeSkrType()` — nur Instanz-Kontenrahmen; Seed über `ChartAccountRepository::ensureSeeded` |
| Erlaubte Sätze | `VoucherTaxKeys::allowedTaxRates()` = `0`, `7`, `19`; Sanitize-Fallback heute oft `19` |
| Kontakt → Konto | **kein** Stammdatum „Standard-Aufwandskonto“ am Kontakt |
| Artikel → Konto | kein Import-Mapping Artikel→Konto in Welle 1 |
| Konto anlegen aus Import | **nicht vorhanden** — und in BI6 verboten |

##### Soll Hinweis / Vorauswahl (Welle 1)

**Grundsätze (GoBD / Plan BI0):**

| Regel | Vorgabe |
|-------|---------|
| Quelle Konten | **Nur** bestehende Konten im **aktiven SKR der Instanz** (`findByNumber` / suchbare Zeilen). Kein Hardcode von Firmenkonten. |
| Neue Konten | **Niemals** aus Import/Analyse anlegen oder umbenennen |
| Schreiben | Match-/Hinweis-Service schreibt `account_number` / `tax_rate` am Entwurf **nicht still**; Übernahme erst nach Nutzeraktion (wie Kontakt BI5) |
| Buchung | **Keine** Journal-/Hauptbuch-Buchung, kein Status „gebucht/gesendet“ |
| Endnutzer-Texte | ohne Plan-Codes (`BI6` …) |

**Eingaben (aus Analyse oder Entwurf, beliebig viele leer):**

| Eingabe | Quelle typisch | Nutzung |
|---------|----------------|---------|
| Steuersatz % | E-Rechnung / Text / OCR `taxPercent` | Primär für Steuer-Hinweis; normalisieren auf {0,7,19}; unklar/leer → keine Satz-Vorauswahl |
| Belegart | Entwurf `voucher_type` (meist Aufwand/Eingang) | steuert erlaubte Kontenabschnitte (Aufwand vs. Ertrag) |
| Brutto/Netto/MwSt-Betrag | Analyse | **nicht** allein für Kontowahl; nur Plausibilität Hinweistext optional |
| Freitext Beschreibung / Lieferant | Analyse | **kein** Fuzzy-Kontomatching in Welle 1 (zu fehleranfällig) |

**Steuersatz-Vorschlag:**

1. Wenn Analyse einen klaren Satz liefert und er in {0,7,19} liegt → Vorschlag dieser Satz (`source` = Analyse).  
2. Sonst wenn genau **ein** eindeutiges Konto vorgeschlagen wird und `inferTaxRateFromAccountName` einen Satz liefert → optional Satz aus Kontoname (`source` = Konto).  
3. Mehrdeutigkeit / kein Satz → Feld **leer lassen** bzw. Formular-Default **nicht** als „Import-Vorschlag“ kennzeichnen; Hinweis sinngemäß „Steuersatz bitte prüfen.“  
4. `sanitizeTaxRate`-Fallback auf 19 **nicht** als Import-Erkenntnis ausgeben.

**Konto-Vorschlag (Reihenfolge — erste Stufe mit eindeutigem Treffer stoppt):**

1. **Einnahmen / Erlöse** (`income` / verwandt): wenn Steuersatz-Vorschlag gesetzt → `LedgerAccounts::revenueAccount(activeSkr, rate)` **nur wenn** Konto in Instanz-SKR existiert und für Belegart suchbar/buchbar ist → ein Vorschlag (`match_key` = `revenue_default`). Fehlt Konto / nicht suchbar → Stufe 2.  
2. **Aufwand / sonstige**: **kein** pauschales Default-Aufwandskonto. Wenn Steuersatz bekannt: suchbare Konten der Belegart mit `matchesVoucherTaxRate` —  
   - genau **1** Treffer → Vorschlag dieses Kontos (`match_key` = `tax_filtered_unique`)  
   - 0 oder ≥2 → **kein** Auto-Pick; optional kurze Liste (max. sinnvoll begrenzt, z. B. wie Suche 20) nur zur Auswahl, kein Default nach kleinster Nummer  
3. Ohne Steuersatz und ohne Stufe-1-Treffer: **leere** Kontovorschlagsliste + Hinweis „Konto aus dem Kontenrahmen wählen.“ (bestehende Kontosuche bleibt Fallback)

**Nicht** in BI6 Welle 1: Konto aus Kontakt-Historie „zuletzt gebucht“, Artikel-Mapping, Lexikon-Freitext→Konto, Anlegen fehlender Erlöskonten, Vorsteuer-/USt-Verrechnungskonten als Belegziel (Eligibility schließt sie aus — so belassen).

##### Ergebnis-Modell (für BI6b)

| Feld | Regel |
|------|-------|
| Rückgabe | `{ tax_rate?: 0\|7\|19\|null, tax_source?, account?: { number, name, match_key } \| null, account_candidates?: [...] }` — **keine** stillen Writes |
| Eindeutig Konto (genau 1) | UI darf Konto **hervorheben/vorauswählen**; Persistenz am Entwurf erst nach Bestätigung |
| Mehrdeutig | Liste oder leer; kein Pick nach kleinster `account_number` |
| Steuersatz eindeutig | UI darf Select vorausfüllen als Vorschlag; speichern erst mit Nutzeraktion / Speichern Entwurf |
| Rechte | Lesen Vorschläge: `canAccess` buchhaltung-belege; Übernehmen: `canEdit` + CSRF wie Beleg speichern |
| Prüfbarkeit | Kurz vermerken, ob Satz aus Analyse oder Kontoname und welcher Kontoschlüssel traf — ohne Plan-Codes in UI |

**API-/UI-Skizze (nicht implementieren in BI6a):**

- Server: z. B. Action unter `/api/voucher` — Query: `voucher_type`, `tax_rate`, optional `voucher_id`  
- UI: am Entwurf / Review — Hinweiszeile + bestehende Kontosuche; Übernahme-Button analog Analyse-Vorschläge  
- Wiederverwenden: `ChartAccountBookingEligibility`, `ChartAccountRepository::findByNumber` / Search-Filter, `LedgerAccounts::revenueAccount` — **kein** paralleler Kontenstamm

##### Abnahme BI6a

| Prüfung | Ergebnis |
|---------|----------|
| Nur vorhandene Instanz-SKR-Konten; keine Konto-Anlage | ✅ |
| Steuersatz {0,7,19} aus Analyse; Fallback 19 nicht als Erkenntnis | ✅ |
| Erlöse: Default-Konto nur wenn vorhanden/suchbar; Aufwand: nur bei genau 1 tax-gefiltertem Treffer | ✅ |
| Mehrdeutigkeit = leer/Liste, kein Auto-Pick; kein stilles Write | ✅ |
| Keine Hauptbuch-Buchung | ✅ |
| Kein Code in diesem Chat | ✅ |

**Nicht:** Service/API/UI (BI6b), Install-Umbau (BI7), CSV/EXTF (BI8/BI9), Kontakt-Match (BI5b).

#### BI6b — Umsetzung ✅ 2026-12-02

| Prüfung | Ergebnis |
|---------|----------|
| Service schreibt `account_number` / `tax_rate` nicht; keine Konto-Anlage; keine Buchung | ✅ |
| Steuersatz nur {0,7,19}; Fallback 19 nicht als Erkenntnis | ✅ |
| Einnahme: `revenue_default` wenn Konto vorhanden/suchbar; Aufwand: nur bei genau 1 tax-Treffer | ✅ |
| Mehrdeutig = Kandidaten/leer, kein Auto-Pick | ✅ |
| API `account_tax_suggest` + UI-Hinweis/Vorauswahl bei Übernehmen | ✅ |
| Selftest `bin/voucher-account-tax-suggest-bi6b-selftest.php` | ✅ |

**Nicht:** Install-Umbau (BI7), CSV/EXTF (BI8/BI9), Kontakt-Match (BI5b).

---


### BI7 — Install an CRM-Kern

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI7a | `InstallVoucherImporter` auf gemeinsamen Kern (BI2b) umbiegen; Pending-Settings behalten | 🟡 | [x] 2026-12-02 |
| BI7b | Install- und Belege-Hinweistexte angleichen („Entwürfe prüfen“) — Katalog/Form-Regeln | 🟢 | [x] 2026-12-02 |

**Prompt:** `Nur Mini-ID BI7b laut docs/BELEGE-IMPORT-REST-PLAN.md. Hinweistexte angleichen. Kein Wizard-Redesign.`

**Nicht:** Install-Wizard Redesign.

#### BI7a — Umsetzung ✅ 2026-12-02

| Prüfung | Ergebnis |
|---------|----------|
| `InstallVoucherImporter::importBatch` → `VoucherDraftImportService::importBatchFromDir` + `SOURCE_INSTALL` | ✅ |
| Pending-Key `install_voucher_import_pending` (nicht CRM) · Staging-Pfad `storage/install-import/vouchers` | ✅ |
| Kein paralleles `createDraft`/`attachFromPath` im Installer | ✅ |
| Selftest `bin/voucher-install-import-bi7a-selftest.php` | ✅ |

**Nicht:** Hinweistexte angleichen (BI7b), CSV/EXTF (BI8/BI9), Wizard-Redesign.

#### BI7b — Umsetzung ✅ 2026-12-02

| Prüfung | Ergebnis |
|---------|----------|
| Kanonische Phrase `Importierte Entwürfe prüfen` in Service + Install-UI + Belege-UI + Review | ✅ |
| Install-Hinweis nicht mehr „später“; Accept = `VoucherFileStorage` | ✅ |
| Flash/Pending-Meldungen Install+CRM über `userMessageDraftsCreated` / `Partial` | ✅ |
| Selftest `bin/voucher-import-hints-bi7b-selftest.php` | ✅ |

**Nicht:** Wizard-Redesign, CSV/EXTF (BI8/BI9).

---

### BI8 — Gate: Struktur-CSV Lexoffice/sevDesk (später)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI8a | Spec-only: Spalten, Mapping, nur offene Posten vs. Archiv — Verweis [`LEXOFFICE-DG-MIGRATION.md`](LEXOFFICE-DG-MIGRATION.md) §4 | 🟢 | [x] 2026-12-02 |
| BI8b | Parser + Alias-Map + Offen-Filter → Zeilenmodell (kein Write) | 🟡 | [x] 2026-12-04 |
| BI8c | Preview → Beleg-**Entwürfe** (Review BI3); Kontakt nur via BI5-Vorschlag | 🟡 | [x] 2026-12-04 |
| BI8d | Synthetische Fixture-CSV + Selftest | 🟡 | [x] 2026-12-04 |
| BI8e | Dev-Smoke mit **lokaler** Export-Datei (Mensch; keine Produktiv-CSV in Git) | 🔴 | [x] 2026-12-04 |

**Prompt BI8a:** `Nur Mini-ID BI8a laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur Spec Spalten/Mapping/OPOS. Kein Parser-Code.`

#### BI8e — Dev-Smoke ✅ 2026-12-04

| Artefakt | Rolle |
|----------|--------|
| `bin/voucher-opos-csv-bi8e-smoke.php` | Preview-Smoke (Fixtures/`--file`) · optional `--live` Entwürfe+Review+Cleanup |
| Checkliste unten | UI-Mensch auf Dev |

**Aufruf:**

```bash
php bin/voucher-opos-csv-bi8e-smoke.php
php bin/voucher-opos-csv-bi8e-smoke.php --file=/pfad/lokaler-export.csv
php bin/voucher-opos-csv-bi8e-smoke.php --live          # Dev-DB
php bin/voucher-opos-csv-bi8e-smoke.php --cleanup
```

##### UI-Checkliste (Mensch, Dev)

1. Belege → Panel **Offene Posten aus CSV**
2. Fixture `opos-lexoffice-offen.csv` (oder lokaler OPOS-Export) hochladen → Vorschau
3. Optional ohne Status: Checkbox **Alle Zeilen als offen behandeln** → erneut Vorschau
4. Entwürfe anlegen → Review-Liste: Quelle „CSV-Import“, Datei-Lücke, kein stilles Buchen/Kontakt
5. Entwürfe manuell prüfen oder Smoke-Cleanup; **keine** Produktiv-CSV ins Git

##### Abnahme BI8e

| Prüfung | Ergebnis |
|---------|----------|
| Offline-Preview Smoke PASS | ✅ `php bin/voucher-opos-csv-bi8e-smoke.php` |
| `--file=` Pfad akzeptiert | ✅ |
| Kein Produktiv-CSV in Git | ✅ |
| Live optional auf Dev (`--live`) | dokumentiert |
| UI-Checkliste dokumentiert | ✅ |

**Nicht:** DATEV EXTF (BI9).

#### BI8d — Fixture-CSV + Selftest ✅ 2026-12-04

| Artefakt | Rolle |
|----------|--------|
| `docs/testdata/import-fixtures/belege/opos-lexoffice-offen.csv` | DE `;` Lexoffice-Aliasse, Offen/Skip/Lücken |
| `docs/testdata/import-fixtures/belege/opos-sevdesk-offen.csv` | EN `,` sevDesk-Aliasse, EN-Beträge |
| `docs/testdata/import-fixtures/belege/opos-ohne-status.csv` | Status fehlt → `treat_all_as_open` |
| `bin/voucher-opos-csv-bi8d-selftest.php` | Parser+Preview gegen Fixtures (kein DB-Write) |

##### Abnahme BI8d

| Prüfung | Ergebnis |
|---------|----------|
| Selftest PASS | ✅ `php bin/voucher-opos-csv-bi8d-selftest.php` |
| Fixtures anonym unter `import-fixtures/belege/` | ✅ |
| Zähler Lexoffice 4 Kandidaten / sevDesk 2 / ohne Status treat 2 | ✅ |
| Kein Produktiv-CSV · kein DB-Write im Selftest | ✅ |

**Nicht:** Live-Export-Smoke war BI8e (✅) · DATEV (BI9).

#### BI8c — Preview + Entwurf-Write ✅ 2026-12-04

| Artefakt | Rolle |
|----------|--------|
| `src/Accounting/VoucherOposCsvImportService.php` | Preview-Enrichment (BI5-Match, SKR-Konto, Duplikat), Staging, `createDraft` |
| `views/partials/belege-opos-csv-import.php` | Upload + `treat_all_as_open` + Vorschau-Tabelle + Übernahme |
| `bin/voucher-opos-csv-bi8c-selftest.php` | Selftest ohne DB-Write |

**Festlegungen:**

| Thema | Umsetzung |
|-------|-----------|
| Kontakt | nur Vorschlag in Preview/Notes — **kein** `contact_id`-Write |
| Duplikat `invoice_number`+Richtung | Zeile nicht anlegen, Hinweis in Preview |
| Konto aus CSV | nur wenn im Instanz-SKR vorhanden |
| Status fehlt | Datei ablehnen; Checkbox „Alle Zeilen als offen behandeln“ |
| Review | Notes `CSV Lexoffice/sevDesk` → BI3-Liste (Quelle „CSV-Import“) |
| Buchung / Auto-Kontakt | **nie** |

##### Abnahme BI8c

| Prüfung | Ergebnis |
|---------|----------|
| Selftest PASS | ✅ `php bin/voucher-opos-csv-bi8c-selftest.php` |
| Preview + treat_all_as_open | ✅ |
| Draft-Payload Beträge/Notes, kein contact_id | ✅ |
| UI Katalog-Form (`.dg-form` / `.dg-table`) | ✅ Guard grün |
| Kein Auto-Buch / kein Auto-Kontakt | ✅ |

**Nicht:** Fixture-CSV im Repo war BI8d (✅) · Live-Export-Smoke (BI8e) · DATEV (BI9).

#### BI8a — Spec (verbindlich für BI8b–e) ✅ 2026-12-02

Nur Spezifikation — **kein** Parser, kein UI-Code, keine Produktiv-CSV im Repo. Fachanker: [`LEXOFFICE-DG-MIGRATION.md`](LEXOFFICE-DG-MIGRATION.md) §4 · Formate: [`IMPORT-FORMATE.md`](IMPORT-FORMATE.md).

##### Problem / Abgrenzung zu Welle 1

| Heute (Welle 1) | BI8-Ziel |
|-----------------|----------|
| Datei PDF/JPG/XML → leerer/angereicherter **Entwurf** + Anhang | **Strukturzeile** CSV/Excel → Felder am Entwurf vorbelegen |
| OCR/E-Rechnung clientseitig | Spalten-Aliasse Lexoffice/sevDesk |
| Kein Massen-CSV für Belege | Nur **offene** Posten (OPOS), kein Archiv-Vollimport |

**Nicht BI8:** DATEV EXTF Buchungsstapel (→ **BI9**) · API-Live-Pull Lexoffice/sevDesk · gebuchte Journalhistorie 1:1 · stilles Buchen · stilles Kontakt-Anlegen · Tenant-/Firmen-Hardcode.

##### Fachziel: nur offene Posten vs. Archiv

Verbindlich wie Lexoffice-Checkliste §4:

| Inhalt | BI8 |
|--------|-----|
| Offene Forderungen / Verbindlichkeiten (unbezahlt / teilweise offen*) | **Ja** — Import-Kandidaten |
| Alte, **bezahlte** Ausgangs-/Eingangsrechnungen | **Nein** — Lexoffice/DATEV-Archiv belassen; in DG nicht neu buchen |
| Stornierte / ungültige Belege | **Nein** |
| Reine Angebote / Entwürfe ohne akzeptierte Rechnung | **Nein** (optional später eigener Pfad; nicht BI8) |
| Komplette Journalhistorie | **Nein** — Salden/OPOS nur mit Steuerberater-Konzept (§4) |

\*Erste Implementierung (**BI8c**): bevorzugt **vollständig offene** Posten. Teilbezahlt: entweder Restbetrag als Brutto-Vorschlag **oder** Zeile überspringen + Hinweis „Teilzahlung — manuell“ (in BI8b festlegen anhand echter Spalten; Default-Vorschlag Spec: **überspringen + Hinweis**, kein Rate-Raten-Split).

**Stichtag:** Export „offen zum Stichtag“; Parallelbetrieb ab Stichtag nur noch DG ([`LEXOFFICE-DG-PARALLELBETRIEB.md`](LEXOFFICE-DG-PARALLELBETRIEB.md)). Doppelbuchung Lexoffice + DG für denselben Umsatz verboten.

##### Quelldateien (ohne echte Datei in diesem Ticket)

| Regel | Vorgabe |
|-------|---------|
| Formate | `.csv`, `.xlsx` (wie Kontakt-Preset sevDesk/Lexoffice) |
| Herkunft | Export aus Lexoffice / sevDesk (UI: offene Rechnungen / OPOS / unbezahlte Belege) |
| Encoding CSV | UTF-8 bevorzugt; `;` oder `,` Trennzeichen — Parser erkennt beides (BI8b) |
| Produktivdaten | **nie** ins Git; nur lokal / Staging der Instanz |
| Fixtures später (BI8d) | synthetisch, anonym, unter `docs/testdata/import-fixtures/` |

Install-Preset `InstallImportSourcePresets::SOURCE_SEVDESK` („sevDesk / Lexoffice“) gilt heute für **Kontakte/Artikel**, **nicht** für Beleg-CSV — BI8 ist eigener Beleg-Pfad (CRM Buchhaltung), kein stiller Umbau des Kontakt-Importers.

##### Zielobjekt in DG

| Regel | Vorgabe |
|-------|---------|
| Ergebnis je Zeile | 1 Beleg-**Entwurf** (`is_draft=1`) — gleiche Review-Queue wie Welle 1 (BI3) |
| Buchung / Status „gesendet“ | **nie** aus Import |
| PDF-Original | CSV ersetzt **kein** GoBD-Original; PDF weiter per Welle-1-Upload/Anhang; CSV-Zeile darf auf fehlende Datei hinweisen |
| Kontakt | nur **Vorschlag** nach BI5 (USt-IdNr. → Name → LiefNr.); sonst „Kontakt wählen“ — **kein** Auto-Create |
| Konto / Steuersatz | nur Vorschlag nach BI6-Regeln; Konto muss im **Instanz-SKR** existieren |
| Rechte | analog BI2: Belege-Zugang + `canEdit` + CSRF |

##### Kanonisches Zeilenmodell → DG-Felder

Spaltenköpfe der Exporte variieren (DE/EN). Parser (BI8b) mappt über **Aliasse** (Groß/klein, Leerzeichen/`_` egal) auf:

| DG-Feld / Zweck | Pflicht für Übernahme-Vorschlag | Typische Aliasse (nicht abschließend) |
|-----------------|----------------------------------|----------------------------------------|
| Richtung / Belegart | ja* | `Typ`, `Art`, `Belegart`, `Rechnungsart`, `type`, `invoice_type`, `document_type` |
| `invoice_number` | ja | `Rechnungsnummer`, `Nummer`, `Belegnummer`, `invoice_number`, `number`, `beleg_nr` |
| `voucher_date` | ja | `Rechnungsdatum`, `Belegdatum`, `Datum`, `invoice_date`, `date` |
| Kontakt-Text (`supplier_name` / Anzeigename) | ja** | `Name`, `Kunde`, `Lieferant`, `Firma`, `customer_name`, `contact_name`, `partner` |
| Match-Hilfe USt-IdNr. | nein | `USt-IdNr.`, `USt-Id`, `USt Id`, `vat_id`, `vatid`, `umsatzsteuer_id` |
| Match-Hilfe Kunden-/LiefNr. | nein | `Kundennummer`, `Debitor`, `Kreditor`, `Lieferantennummer`, `customer_number`, `supplier_number` |
| `gross_amount` | ja** | `Brutto`, `Bruttobetrag`, `amount_gross`, `total`, `summe_brutto`, `gross` |
| `net_amount` | nein | `Netto`, `Nettobetrag`, `amount_net`, `net` |
| `tax_amount` | nein | `MwSt`, `USt`, `Steuer`, `vat_amount`, `tax` |
| `tax_rate` | nein | `Steuersatz`, `MwSt %`, `tax_rate`, `vat_rate` → nur {0,7,19} |
| `account_number` | nein | `Konto`, `Sachkonto`, `Erlöskonto`, `Aufwandskonto`, `account` |
| Offen-/Status-Filter | ja (Filter) | `Status`, `Zahlstatus`, `Bezahlt`, `paid`, `open`, `payment_status`, `offen` |
| Währung | nein | `Währung`, `currency` — Welle BI8: nur **EUR** (sonst Zeile skip + Hinweis) |
| Fälligkeit | nein | `Fälligkeit`, `due_date` — nur Notes/Hinweis, wenn kein DG-Feld gesetzt wird |
| Beschreibung | nein | `Beschreibung`, `Betreff`, `description`, `title` → `description` / Notes |

\*Richtung ableiten:

| Export-Hinweis | DG `voucher_type` (Vorschlag) |
|----------------|-------------------------------|
| Ausgang / Rechnung / AR / Sales / Kunde zahlt uns | `income` (bzw. dokumentnah Ausgang) |
| Eingang / Einkauf / AP / Expense / wir zahlen | `expense` |
| unklar | skip + Hinweis „Belegart prüfen“ — kein Rate |

\*\*Wenn Betrag **oder** Kontakt-Text fehlt → Zeile nicht als übernahmefähig markieren; in Preview als Lücke (an BI3-Lückenlogik anschlussfähig).

**Beträge:** deutsches (`1.234,56`) und englisches (`1,234.56`) Format in BI8b parsen; leere MwSt bei gegebenem Netto/Brutto darf berechnet **vorgeschlagen** werden, speichern erst nach Bestätigung.

##### Offen-Filter (verbindlich)

Zeile ist **Import-Kandidat** nur wenn Status klar **offen** ist, z. B. Alias-Werte (normalisiert, case-insensitive):  
`offen`, `open`, `unpaid`, `nicht bezahlt`, `open_amount` &gt; 0, `bezahlt`/`paid` = nein/0.

Zeile **ausschließen** bei: `bezahlt`, `paid`, `ausgezahlt`, `canceled`, `storniert`, `cancelled`, `draft` (Lex-Entwurf).

Fehlt jede Status-Spalte: **nicht** raten — ganze Datei nur nach ausdrücklicher Nutzerbestätigung „alle Zeilen als offen behandeln“ (UI in BI8c); Spec-Default ohne Statusspalte = ablehnen mit Hinweis „Status-Spalte fehlt“.

##### GoBD / Prüfbarkeit

| Regel | Vorgabe |
|-------|---------|
| Entwurf only | Keine Hauptbuch-Buchung aus CSV |
| Herkunft | Notes/Protokoll: Quelle „CSV Lexoffice/sevDesk“, Dateiname, Zeilen-Nr., Mapping-Weg — **ohne** Plan-Codes in UI |
| Kein stilles Überschreiben | Felder nur Vorschlag; Übernahme bestätigt (wie Welle 1) |
| Keine Doppelnummer | Existierende `invoice_number`+Richtung in Instanz → Hinweis/Duplikat-Liste, kein zweites Buchen |
| Endnutzer-Texte | kurze Sprache; keine `BI8`/`OPOS`-Jargon-Labels |

##### Abnahme BI8a

| Prüfung | Ergebnis |
|---------|----------|
| OPOS vs. Archiv laut Lexoffice §4 dokumentiert | ✅ |
| Spalten → DG-Felder + Aliasse | ✅ |
| Entwurf/Review/kein Auto-Buch / kein Auto-Kontakt | ✅ |
| Produktiv-CSV nicht in Git; Fixtures später BI8d | ✅ |
| BI8b–e als gesperrt skizziert | ✅ |
| Kein Feature-Code in diesem Chat | ✅ |

**Nicht:** Parser (BI8b), Preview/Write (BI8c), Fixture-CSV (BI8d), Live-Export-Smoke (BI8e), DATEV EXTF (BI9).

#### BI8b — Parser + Zeilenmodell (kein Write) ✅ 2026-12-04

| Artefakt | Rolle |
|----------|--------|
| `src/Accounting/VoucherOposCsvParser.php` | Alias-Map, DE/EN-Beträge, Offen-Filter, Richtung, Zeilenmodell |
| `bin/voucher-opos-csv-bi8b-selftest.php` | Selftest ohne DB/Write (Temp-CSV) |

**Festlegungen laut Spec:**

| Thema | Umsetzung |
|-------|-----------|
| Teilbezahlt | Zeile **skip** + `skip_reason` „Teilzahlung — manuell“ (kein Restbetrag-Split) |
| Status-Spalte fehlt | Datei ablehnen; optional `treat_all_as_open` erst für UI BI8c |
| Währung ≠ EUR | Zeile skip |
| Belegart unklar | Zeile skip „Belegart prüfen“ |
| Lücken (Nr./Datum/Kontakt/Brutto) | Kandidat bleibt, `gaps[]` gesetzt |
| Write | **kein** `createDraft` / kein INSERT |

##### Abnahme BI8b

| Prüfung | Ergebnis |
|---------|----------|
| Selftest PASS | ✅ `php bin/voucher-opos-csv-bi8b-selftest.php` |
| Alias-Map + Offen/Teil/Storno/Draft | ✅ |
| Beträge DE + EN | ✅ |
| Kein DB-Write | ✅ |
| Autoload | ✅ |

**Nicht:** Preview/Entwurf-Write (BI8c), Fixture-CSV im Repo (BI8d), Live-Export-Smoke (BI8e), DATEV (BI9).

---

### BI9 — Gate: DATEV EXTF (später)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI9a | Spec-only: warum Assistent heute nein ([`IMPORT-FORMATE.md`](IMPORT-FORMATE.md)); eigener Buchungs-Import-Pfad | 🟢 | [x] 2026-12-02 |
| BI9b | Parser: EXTF-Header + Zeilen → internes Buchungsmodell (nur lesen/Preview) | 🔴 | [x] 2026-12-04 |
| BI9c | UI Preview + Abgleich Berater/Mandant/SKR; keine stillen Writes | 🟡 | [x] 2026-12-04 |
| BI9d | Übernahme nur nach Bestätigung → manueller Buchungs-/Import-Pfad (kein Auto-Journal) | 🔴 | [x] 2026-12-04 |
| BI9e | Synthetische Fixture + Selftest; lokaler Smoke mit Arbeits-PC-Datei (Mensch) | 🔴 | [x] 2026-12-04 |

**Prompt BI9a:** `Nur Mini-ID BI9a laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur Spec warum kein Assistent + eigener Buchungs-Pfad. Kein Parser-Code.`

#### BI9e — Fixture + Selftest + Dev-Smoke ✅ 2026-12-04

| Artefakt | Rolle |
|----------|--------|
| `docs/testdata/import-fixtures/belege/datev-extf-buchungsstapel-demo.csv` | ausgeglichene Demo + Skip/Gap |
| `docs/testdata/import-fixtures/belege/datev-extf-buchungsstapel-mismatch.csv` | Berater/Mandant-Abweichung |
| `bin/datev-extf-booking-bi9e-selftest.php` | Fixture-Selftest ohne DB-Write |
| `bin/datev-extf-booking-bi9e-smoke.php` | Preview-Smoke · `--file=` · optional `--live` / `--cleanup` |

**Aufruf:**

```bash
php bin/datev-extf-booking-bi9e-selftest.php
php bin/datev-extf-booking-bi9e-smoke.php
php bin/datev-extf-booking-bi9e-smoke.php --file=/pfad/lokaler-stapel.csv
php bin/datev-extf-booking-bi9e-smoke.php --live
php bin/datev-extf-booking-bi9e-smoke.php --cleanup
```

##### UI-Checkliste (Mensch, Dev)

1. Buchhaltung → Steuerberater-Export → **DATEV-Buchungsstapel prüfen**
2. Fixture `datev-extf-buchungsstapel-demo.csv` (oder lokaler EXTF) hochladen → Vorschau
3. Optional Mismatch-Fixture: Checkbox „trotzdem“ nötig
4. Übernehmen → Manuelle Buchungen (`source=datev_extf`); Smoke-Cleanup oder manuell stornieren
5. **Keine** Produktiv-EXTF ins Git

##### Abnahme BI9e

| Prüfung | Ergebnis |
|---------|----------|
| Selftest PASS | ✅ `php bin/datev-extf-booking-bi9e-selftest.php` |
| Offline-Smoke PASS | ✅ `php bin/datev-extf-booking-bi9e-smoke.php` |
| `--file=` akzeptiert | ✅ |
| Kein Produktiv-EXTF in Git | ✅ |
| Live optional (`--live`) | dokumentiert |
| UI-Checkliste | ✅ |

**Gate BI9 abgeschlossen** (BI9a–e).

#### BI9d — Übernahme nach Bestätigung → manuelle Buchungsstapel ✅ 2026-12-04

| Artefakt | Rolle |
|----------|--------|
| `DatevExtfBookingImportService::commitFromFile` / `commitPending` | Commit-Plan, Bestätigungen, `ManualLedgerService::createBatch` |
| `views/partials/datev-extf-booking-import.php` | Commit-Form + Mismatch-/Duplikat-Checkbox |
| `ManualLedgerService` | Zeilen-`posting_date` + `document_field2` |
| `bin/datev-extf-booking-bi9d-selftest.php` | Selftest ohne Live-DB-Write |

**Festlegungen:**

| Thema | Umsetzung |
|-------|-----------|
| Ziel | Manuelle Buchungsstapel (`source=datev_extf`), prüfbar/stornierbar — kein stilles Auto-Journal |
| Bestätigung | Expliziter Button; bei Berater/Mandant-Abweichung Checkbox „trotzdem“; bei schon importiertem Hash Checkbox Doppelübernahme |
| Konten | Nur Zeilen mit Konto+Gegenkonto im SKR; unbekannter BU nicht übernommen |
| Protokoll | `AuditLog` `datev_extf_booking_imported` (Datei, Hash, Zeilen, Batch-IDs) |
| Beleg-Entwürfe | nein |

##### Abnahme BI9d

| Prüfung | Ergebnis |
|---------|----------|
| Selftest PASS | ✅ `php bin/datev-extf-booking-bi9d-selftest.php` |
| Nur nach Bestätigung / Mismatch-Gate | ✅ |
| Write über ManualLedger, Audit | ✅ |
| UI-Spacing-Guard | ✅ |

**Fixture/Smoke:** BI9e ✅

#### BI9c — UI Preview + Berater/Mandant/SKR (kein Write) ✅ 2026-12-04

| Artefakt | Rolle |
|----------|--------|
| `src/Accounting/DatevExtfBookingImportService.php` | Staging, Preview mit Instanz-Settings + SKR-Callback, Hash-Warnung |
| `views/partials/datev-extf-booking-import.php` | Upload/Vorschau auf Steuerberater-Export |
| `bin/datev-extf-booking-bi9c-selftest.php` | Selftest ohne DB-Write |

**Festlegungen:**

| Thema | Umsetzung |
|-------|-----------|
| Einstieg | `buchhaltung-steuerberater-export` — nicht Install, nicht Belege-PDF-Panel |
| Abgleich | Berater/Mandant vs. `DatevExportSettings`; Konten via `ChartAccountRepository` |
| Write | Preview ohne Write; Commit = BI9d |
| Endnutzer | „DATEV-Buchungsstapel prüfen“; Hinweis Belege separat |

##### Abnahme BI9c

| Prüfung | Ergebnis |
|---------|----------|
| Selftest PASS | ✅ `php bin/datev-extf-booking-bi9c-selftest.php` |
| UI Preview + Berater/Mandant/SKR | ✅ |
| Kein Auto-Journal in Preview | ✅ |
| UI-Spacing-Guard | ✅ |

**Übernahme:** BI9d ✅ · **Fixture/Smoke:** BI9e ✅

#### BI9a — Spec (verbindlich für BI9b–e) ✅ 2026-12-02

Nur Spezifikation — **kein** Parser, kein UI-Code, keine Produktiv-EXTF in Git. Anker: [`IMPORT-FORMATE.md`](IMPORT-FORMATE.md) „Bewusst nicht im Installationsassistenten“ · Export-Ist: `DatevExtfExporter`.

##### Warum der Install-/Datenimport-Assistent EXTF **heute nein** sagt

Laut [`IMPORT-FORMATE.md`](IMPORT-FORMATE.md):

| Quelle | Warum nicht im Assistenten | Alternative (dort) |
|--------|----------------------------|--------------------|
| DATEV EXTF Buchungsstapel | Eigenes Format, **Buchhaltungslogik** | „Phase 2 Beleg-Import“ → hier Gate **BI9** |

Konkret für DG (GoBD / Steuerberater / Prüfer):

| Risiko im Assistenten „Datei hochladen, fertig“ | Folge |
|--------------------------------------------------|--------|
| EXTF = bereits **gebuchte** Soll/Haben-Zeilen (Konto, Gegenkonto, BU-Schlüssel), keine Beleg-Oberfläche | Falscher UX-Pfad neben Kontakt-/Artikel-CSV |
| Stilles Einspielen → Journal ohne menschliche Prüfung | GoBD: keine nachvollziehbare Freigabe, Doppelbuchungsgefahr |
| Berater-/Mandantennummer, Wirtschaftsjahr, SKR müssen zur **Instanz** passen | Falscher Mandant = falsche Bücher |
| Belegbilder fehlen oft in der Stapel-Datei | Kette Beleg↔Buchung bricht |
| Kunde ohne FiBu-Kenntnis erkennt Format/Fehler nicht | Support-Fall, Datenkorruption |

**Deshalb:** EXTF bleibt **außerhalb** des Install-Assistenten und außerhalb des Welle-1-Beleg-PDF/CSV-OPOS-Pfads (BI2–BI8). Eigener, klar beschrifteter **Buchungs-Import** (CRM Buchhaltung), nur nach Auftrag BI9b+.

##### Abgrenzung zu bestehenden DATEV-Bausteinen

| Baustein | Richtung | Ort | BI9? |
|----------|----------|-----|------|
| `DatevExtfExporter` Format **700/21** Buchungsstapel | **Export** Journal → EXTF | Steuerberater-Export / Paket | nein (Ist ✅) |
| `DatevStammdatenExporter` Konten/Personen | Export | wie oben | nein |
| `DatevBelegExportService` ZIP | Export | wie oben | nein |
| Install-Preset `SOURCE_DATEV` | Import **Kontakte** (CSV-Aliasse) | Install | nein — kein Buchungsstapel |
| Welle 1 Belege PDF/XML | Import → **Entwurf** | Buchhaltung Belege | nein |
| BI8 Lexoffice/sevDesk OPOS-CSV | Import → **Entwurf** offene Posten | Gate BI8 | nein |
| **BI9 EXTF Buchungsstapel** | Import → **Buchungszeilen-Preview** (später Übernahme) | eigener Pfad | **ja** |

##### Fachziel: eigener Buchungs-Import-Pfad

| Regel | Vorgabe |
|-------|---------|
| Einstieg | CRM **Buchhaltung** (z. B. unter Steuerberater-Export / Journal-nahe Seite) — **nicht** Install-Wizard, **nicht** „Belege importieren“-PDF-Panel |
| Datei | DATEV EXTF Buchungsstapel (typisch CSV; Kopfkennung `EXTF` … `Buchungsstapel`) |
| Erste Stufe | Nur **lesen + Preview** (BI9b/c) — Zeilen zählen, Summen Soll/Haben, Warnungen |
| Schreiben | Erst BI9d nach **expliziter** Nutzerbestätigung; Default = keine Journal-Buchung |
| Zielmodell (BI9d, festzulegen) | Bevorzugt: Übernahme in einen **prüfbaren Import-Stapel** / manuelle Buchungsvorschau, die erst nach Freigabe ins Journal geht — **nicht** still `Ledger` füllen wie ein fertiger Export-Rückweg |
| Beleg-Entwurf | EXTF erzeugt **keine** Welle-1-Beleg-Entwürfe 1:1 (andere Semantik). Optional später Verknüpfung Belegfeld↔`invoice_number` nur als Hinweis |
| Kontakt-Anlage | **nein** aus EXTF |
| Konten anlegen | **nein** — Konto/Gegenkonto müssen im **Instanz-SKR** existieren; sonst Zeile = Fehler/Hinweis |
| Tenant-Hardcode | verboten |
| Produktiv-EXTF | nie ins Git; Fixture synthetisch (BI9e) |

##### Format-Ist (Export als Spiegel für Import-Spec)

`DatevExtfExporter` schreibt u. a.:

1. Meta-Zeile: `EXTF`, `700`, `21`, `Buchungsstapel`, …, Berater-Nr., Mandanten-Nr., Firma, `EUR`
2. Spaltenköpfe (Auszug): Umsatz · Soll/Haben · WKZ · Konto · Gegenkonto · BU-Schlüssel · Belegdatum · Belegfeld 1/2 · Buchungstext
3. Datenzeilen: Betrag DE-Format, `S`/`H`, Kontonummern, Kurzdatum

**Import (BI9b)** muss spiegelbildlich:

| Prüfung | Regel |
|---------|--------|
| Header | `EXTF` + Kennung Buchungsstapel (700/21 o. Ä.) — sonst ablehnen mit klarer Meldung („Kein DATEV-Buchungsstapel“) |
| Berater/Mandant | mit `DatevExportSettings` der Instanz vergleichen — Abweichung = harte Warnung; Übernahme nur nach Bestätigung „trotzdem“ |
| Währung | nur EUR in v1 |
| Konto / Gegenkonto | müssen in Instanz-SKR suchbar/existieren |
| BU-Schlüssel / Steuerschlüssel | nur übernehmen wenn Instanz sie kennt; sonst Hinweis, kein stilles Mapping-Raten |
| Leere/0-Beträge | überspringen |
| Duplikate | gleicher Stapel erneut → erkennen (Hash Dateiname+Zeilen oder Belegfeld+Datum+Betrag+Konten); kein Doppel-Import ohne Warnung |

##### GoBD / Prüfbarkeit

| Regel | Vorgabe |
|-------|---------|
| Nachvollziehbarkeit | Protokoll: Dateiname, Importzeit, User, Anzahl Zeilen, übernommen/abgelehnt |
| Kein Auto-Journal | Assistenten-Prinzip „hochladen, fertig“ gilt **nicht** für EXTF |
| Belegkette | Wenn nur Stapel ohne PDF: Endnutzer-Hinweis „Belege ggf. separat ablegen“ |
| Endnutzer-Texte | ohne Plan-Codes (`BI9`); Formulierungen wie „DATEV-Buchungsstapel prüfen“ |
| Rolle Steuerberater | Import oft Kanzlei-Übergabe **rückwärts** (Altdaten) — nur mit bewusstem Stichtag/Konzept, analog Lexoffice §4 (keine blinde Historie) |

##### Abgrenzung „was BI9 nicht ist“

- Kein Ersatz für Welle-1-Belegscan/E-Rechnung  
- Kein Lexoffice-OPOS-CSV (BI8)  
- Kein Lohn-DATEV (`TimePayrollDatevExporter` ist Export)  
- Kein Live-ELSTER  
- Kein stiller Full-History-Import aller Jahre ohne Stichtag-Entscheidung (Org)

##### Abnahme BI9a

| Prüfung | Ergebnis |
|---------|----------|
| Warum Assistent nein — aus IMPORT-FORMATE + GoBD-Gründen | ✅ |
| Eigener Buchungs-Pfad vs. Beleg-Entwurf / BI8 dokumentiert | ✅ |
| Export-Ist (`DatevExtfExporter`) als Format-Spiegel genannt | ✅ |
| Preview-first, kein Auto-Journal; SKR/Berater-Abgleich | ✅ |
| BI9b–e gesperrt skizziert | ✅ |
| Kein Feature-Code in diesem Chat | ✅ |

**Nicht:** Parser (BI9b), UI (BI9c), Journal-Write (BI9d), Fixture/Smoke (BI9e), BI8-Implementierung.

#### BI9b — Parser EXTF → Buchungsmodell (kein Write) ✅ 2026-12-04

| Artefakt | Rolle |
|----------|--------|
| `src/Accounting/DatevExtfBookingParser.php` | Meta EXTF/700/21, Spalten-Map, Zeilen, Summen Soll/Haben, Hash |
| `bin/datev-extf-booking-bi9b-selftest.php` | Selftest ohne DB/Write (synthetischer Stapel) |

**Festlegungen laut Spec:**

| Thema | Umsetzung |
|-------|-----------|
| Header | `EXTF` + Kategorie Buchungsstapel — sonst ablehnen |
| Berater/Mandant | optional vs. `DatevExportSettings`-Werte; Abweichung = Warnung, Datei lesbar |
| Währung | nur EUR (Meta oder Zeile) |
| 0-Betrag | skip |
| SKR | optional `account_exists`-Callback → `account_exists`/`gaps` (UI = BI9c) |
| BU-Schlüssel | gegen `VoucherTaxKeys` (oder Option); unbekannt = Hinweis, kein Auto-Mapping |
| Write | **kein** Journal/INSERT/`createDraft` |
| content_hash | SHA-256 für spätere Doppel-Import-Warnung (BI9c/d) |

##### Abnahme BI9b

| Prüfung | Ergebnis |
|---------|----------|
| Selftest PASS | ✅ `php bin/datev-extf-booking-bi9b-selftest.php` |
| Spiegel `DatevExtfExporter`-Spalten | ✅ |
| Kein Auto-Journal / kein Write | ✅ |
| Autoload | ✅ |

**UI/Übernahme/Fixture:** BI9c–e ✅

---

### BI10 — Abschluss Welle 1

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI10a | Selftests grün (`bin/…` falls angelegt) + UI-Spacing-Guard wenn Views geändert | 🟡 | [x] 2026-12-02 |
| BI10b | Dev-Smoke-Notiz (Upload → Review → OCR/XML → Kontakt → Speichern Entwurf) | 🔴 | [x] 2026-12-02 |
| BI10c | Haken in diesem Plan + `IMPORT-BELEGE-TODO.md` + `TODOS.md`; `buchhaltung-todo.html` §6 Status anpassen | 🟢 | [x] 2026-12-02 |

**Prompt:** `Nur Mini-ID BI10c laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur Doc-Haken. Kein Feature-Code.`

**BI10a-Notiz (2026-12-02):** Alle angelegten Welle-1-Selftests Exit 0 · Guard Exit 0.

| Lauf | Ergebnis |
|------|----------|
| `php bin/voucher-draft-import-bi2b-selftest.php` | ✅ |
| `php bin/voucher-import-review-bi3a-selftest.php` | ✅ |
| `php bin/voucher-import-review-bi3b-selftest.php` | ✅ (nach Merge) |
| `node bin/voucher-import-suggest-bi4c-selftest.mjs` | ✅ |
| `php bin/voucher-contact-match-bi5b-selftest.php` | ✅ (nach Merge) |
| `php bin/voucher-account-tax-suggest-bi6b-selftest.php` | ✅ |
| `php bin/voucher-install-import-bi7a-selftest.php` | ✅ (nach Merge) |
| `php bin/voucher-import-hints-bi7b-selftest.php` | ✅ (nach Merge) |
| `php bin/ui-form-spacing-selftest.php` (Views BI2c/BI3a) | ✅ |

**BI10b-Smoke-Notiz (ganz-om.de, 2026-12-02):** CLI `php bin/voucher-import-bi10b-smoke.php` — Fixture `xrechnung-demo.xml` → Staging → `processCrmBatch` → Entwurf **56** (`source=crm_import`) → Review zeigt Lücken Kontakt/Betrag/Datum → XML-Vorschlag `RE-2026-1001` / `119.00` / `DE998877665` → Kontakt-Match über USt-IdNr. (Kontakt **2062**, kein Auto-Create, kein stilles `contact_id`) → Felder + Kontakt am Entwurf speichern → Lücken weg, `is_draft=1` (keine Buchung). Cleanup im Lauf. Begleitend auf Dev: `voucher-import-review-bi3c-smoke` ✅ · `voucher-contact-match-bi5c-smoke` ✅.

**BI10c-Notiz (2026-12-02):** Doc-Haken gesetzt in diesem Plan · `IMPORT-BELEGE-TODO.md` · `TODOS.md` · `buchhaltung-todo.html` §6. Kein Feature-Code.

Welle 1 abgeschlossen (Merge 2026-12-02): BI0–BI7 + BI10 auf Integrationsbranch. Gates **BI8/BI9** nur nach Auftrag.

---

## Abnahme Welle 1 (kurz)

- [x] CRM: mehrere Dateien → Entwürfe mit Anhang (BI2d Dev 2026-12-02, IDs 47–49)  
- [x] Review-Liste zeigt Lücken; nach Pflege aktualisiert (BI3c / BI10b Dev 2026-12-02)  
- [x] E-Rechnung oder Text-PDF füllt Vorschläge; Übernahme nur bestätigt (BI4c / BI10b)  
- [x] Kontakt-Match ohne Auto-Anlage (BI5c / BI10b Dev 2026-12-02)  
- [x] Install-Import nutzt denselben Kern (BI7a 2026-12-02)  
- [x] Keine Auto-Buchung; Guards/Selftests grün (BI10a 2026-12-02)  
- [x] Kein Tenant-Hardcode; UI laut Katalog (Guard BI10a; Katalog-Klassen in Review/Upload)  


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
