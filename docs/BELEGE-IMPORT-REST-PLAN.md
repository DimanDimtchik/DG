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
| **BI2** | CRM-Upload: Dateien/ZIP → Entwürfe (Kern wiederverwenden) | [x] BI2a–d ✅ 2026-12-02 | 🟡🔴 |
| **BI3** | Review-Liste Import-Entwürfe (Status, Lücken, Öffnen) | [~] BI3a ✅ | 🟡🔴 |
| **BI4** | Vorschlagsqualität: E-Rechnung / Text / OCR → Felder härten + Fixtures | [~] BI4a ✅ | 🟡🔴 |
| **BI5** | Kontakt-Match-Vorschlag (ohne Auto-Anlage) | [x] BI5a–c ✅ 2026-12-02 | 🟡🔴 |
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
| BI2a | Spec-Notiz: erlaubte Endungen (wie Install), ZIP, Batch-Größe, Speicherort, Rechte (Buchhaltung) | 🟢 | [x] 2026-12-02 |
| BI2b | Service/Kern: Datei → `createDraft` + `attachFromPath` (gemeinsam nutzbar Install + CRM); Herkunftsmarker z. B. `crm_import` | 🟡 | [x] 2026-12-02 |
| BI2c | UI unter Buchhaltung → Belege: Upload-Bereich Katalog-Klassen (`.dg-form` / `.dg-button`), kein Parallel-CSS | 🟡 | [x] 2026-12-02 |
| BI2d | Dev-Smoke: 2 PDF/1 Bild → 3 Entwürfe mit Anhang · kurze Notiz | 🔴 | [x] 2026-12-02 |

**Prompt:** `Nur Mini-ID BI3a laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur Review-Liste UI+Query. Kein OCR-Refactor.`

**Nicht:** OCR-Server, Kontakt anlegen, Buchung, ExtF.

**BI2b-Notiz:** `src/Accounting/VoucherDraftImportService.php` · `importOneFromPath` / `importBatchFromDir` · CRM-Staging `storage/belege-import/{incoming,expanded,failed}` · ZIP-Expand flach · `source=crm_import` · Pending-Key `crm_voucher_import_pending` · API-Aktion-Name `crm_draft_import` (UI/Route = BI2c) · Selftest `bin/voucher-draft-import-bi2b-selftest.php`. Install-Umbau = **BI7a** (Kern ist vorbereitet, `InstallVoucherImporter` noch unverändert).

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
| BI3b | Aktionen: Öffnen · „erledigt/geprüft“ markieren (ohne Buchung) · optional ausblenden | 🟡 | [ ] |
| BI3c | Smoke: nach BI2 Liste zeigt Lücken; nach manuellem Ausfüllen verschwindet/ändert Status | 🔴 | [ ] |

**Prompt:** `Nur Mini-ID BI3b laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur Review-Aktionen (geprüft/ausblenden). Kein OCR-Refactor.`

**BI3a-Notiz:** `VoucherImportReviewService` (Query + Lücken Kontakt/Betrag/Datum/Datei) · Partial `views/partials/belege-import-review.php` · GET `import_gap` · Selftest `bin/voucher-import-review-bi3a-selftest.php`. Öffnen-Link vorhanden; „geprüft“/Ausblenden = BI3b. Datum-Lücke = Belegdatum noch Anlagetag (Import-Platzhalter).

**Nicht:** Massen-Auto-Fill, Storno, DATEV.

---

### BI4 — Vorschlagsqualität (Client + Fixtures)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| BI4a | Fixtures unter `docs/testdata/` oder `demo/`: 1× XRechnung/XML, 1× Text-PDF-Beschreibung, 1× Scan-Notiz (was erwartet wird) | 🟢 | [x] 2026-12-02 |
| BI4b | Härten: Rechnungsnr., Datum, Brutto/Netto/USt, Steuersatz — nur `buchhaltung-import.mjs` / bestehende Parse-Module | 🟡 | [ ] |
| BI4c | Selftest oder dokumentierter Browser-Check gegen Fixtures; Ergebnis in `IMPORT-BELEGE-TODO.md` | 🟡🔴 | [ ] |

**Prompt:** `Nur Mini-ID BI4b laut docs/BELEGE-IMPORT-REST-PLAN.md. Nur Parse/Vorschlag-Härte. Kein Server-OCR.`

**BI4a-Notiz:** Fixtures `docs/testdata/import-fixtures/belege/` — `xrechnung-demo.xml` (Parser ✅ RE-2026-1001 / 119.00 / 19 %), `text-pdf-beschreibung.txt` (Soll `TR-77821`; Ist-Lücke Label `Rechnungsnummer:` → BI4b), `scan-notiz.md` (OCR-Rauschen + Soll `RH-4409` / 220.15). Index in `import-fixtures/README.md`.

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

- [x] CRM: mehrere Dateien → Entwürfe mit Anhang (BI2d Dev 2026-12-02, IDs 47–49)  
- [ ] Review-Liste zeigt Lücken; nach Pflege aktualisiert  
- [ ] E-Rechnung oder Text-PDF füllt Vorschläge; Übernahme nur bestätigt  
- [x] Kontakt-Match ohne Auto-Anlage (BI5c Dev 2026-12-02)  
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
