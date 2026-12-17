# Belege-Import Fixtures (BI4a + BI8d + BI9e + BM11)

Testdaten für Client-Vorschläge (E-Rechnung / Text-PDF / Scan-OCR), **OPOS-Struktur-CSV** (Lexoffice/sevDesk), **DATEV EXTF Buchungsstapel** und **Tabellen-Massenimport Staging**.  
Firmen und Personen sind **erfunden**. Kein Auto-Buchen — nur Vorschläge / Entwürfe / manuelle Stapel nach Bestätigung.

Parser-Ist Welle 1: `assets/js/vendor/dg-einvoice-xml.mjs`, `assets/js/vendor/receipt-parse-core.mjs`, `assets/js/buchhaltung-import.mjs`.  
OPOS (BI8): `VoucherOposCsvParser` / `VoucherOposCsvImportService`.  
DATEV EXTF (BI9): `DatevExtfBookingParser` / `DatevExtfBookingImportService`.  
Tabellen-Staging (BM*): `VoucherTableImportService` · Suite `php bin/beleg-massenimport-bm11-selftest.php` · Anhänge BM12 `php bin/beleg-massenimport-bm12-selftest.php`.  
Install-Tabelle (IM6): gleicher Store — `php bin/install-im6-voucher-table-staging-selftest.php` (Fixture `opos-lexoffice-offen.csv`; kein Auto-Entwurf).

## Dateien

| Datei | Typ | Zweck |
|-------|-----|--------|
| `xrechnung-demo.xml` | XRechnung/CII-ähnlich | XML → `parseEInvoiceXml` |
| `text-pdf-beschreibung.txt` | Textlayer-Ersatz | Text wie aus PDF; `#`-Kommentarzeilen vor dem Parse streichen |
| `scan-notiz.md` | Scan-Erwartung | kein Bild; OCR-Rauschen + Soll-Felder |
| `opos-lexoffice-offen.csv` | OPOS DE `;` | Lexoffice-Aliasse, Offen-Filter, Lücken |
| `opos-sevdesk-offen.csv` | OPOS EN `,` | sevDesk-Aliasse, EN-Beträge |
| `opos-ohne-status.csv` | OPOS ohne Status | `treat_all_as_open` |
| `massenimport-mix.csv` | BM* Mix DE `;` | ok / Lücke / Duplikat-Nr. / Skip / Kontakt-Hint → Staging-Listen |
| `datev-extf-buchungsstapel-demo.csv` | EXTF 700/21 | ausgeglichene Demo-Zeilen + Skip/Gap |
| `datev-extf-buchungsstapel-mismatch.csv` | EXTF Berater/Mandant | Abweichung für Confirm-Gate |

## Erwartete Kernfelder

### A — `xrechnung-demo.xml`

| Feld | Soll |
|------|------|
| `source` | `einvoice` |
| `supplier` | `Demo Buerobedarf GmbH` |
| `invoiceNumber` | `RE-2026-1001` |
| `invoiceDate` | `2026-03-15` |
| `netAmount` | `100.00` |
| `vatAmount` | `19.00` |
| `grossAmount` | `119.00` |
| `taxPercent` | `19` |
| `vatId` | `DE998877665` |
| `taxNumber` | `123/456/78901` |
| `customerNumber` | `10042` |
| `iban` | `DE02120300000000202051` |
| `bic` | `BYLADEM1001` |
| Position 1 | `Bürobedarf Paket A` · `100.00` |

### B — `text-pdf-beschreibung.txt` (nur Textkörper, ohne `#`-Zeilen)

| Feld | Soll | Ist nach BI4b (`finalizeSuggestion`) |
|------|------|----------------------------------------|
| Lieferant | `Demo Technikhandel KG` | ✅ |
| `invoiceNumber` | `TR-77821` | ✅ Label `Rechnungsnummer:` |
| `invoiceDate` | ISO `2026-04-08` | ✅ |
| Brutto | `107.10` | ✅ |
| Netto / MwSt | `90.00` / `17.10` | ✅ |
| Steuersatz | `19` | ✅ |
| `vatId` | `DE112233445` | ✅ |
| IBAN | `DE89370400440532013000` | Master-Extrakt / `ibanLine` |

Selftest / BI4c-Abnahme: `node bin/voucher-import-suggest-bi4c-selftest.mjs` (XML + Text + Scan; Ergebnistabelle in `IMPORT-BELEGE-TODO.md`).

### C — Scan

Siehe `scan-notiz.md`. Nach BI4b: Nr. `RH-4409`, Datum `2026-05-22`, Netto/MwSt/Brutto `185.00`/`35.15`/`220.15`, Satz `19` (OCR `Rechnunqsnummer`/`Gesarnt`/`l9%`/`22O,15`). Lieferant-OCR `Derno` bleibt manuell.

## Nutzung

- **BI4b:** gegen A/B härten (Rechnungsnr., Datum, Brutto/Netto/USt, Steuersatz).
- **BI4c:** Selftest oder Browser-Check; Ergebnis kurz in `IMPORT-BELEGE-TODO.md`.
- CRM-Upload: XML kann als Anhang an einen Entwurf; Text-PDF-Beschreibung und Scan-Notiz sind Spec/Fixtures, kein Pflicht-Binärupload.

---

## D — OPOS-CSV (BI8d)

Synthetisch, anonym. Keine Produktiv-Exporte. Selftest: `php bin/voucher-opos-csv-bi8d-selftest.php`.

### `opos-lexoffice-offen.csv`

| Erwartung | Soll |
|-----------|------|
| Zeilen | 9 |
| Kandidaten | 4 (`AR-DEMO-1001`, `ER-DEMO-2001`, `AR-DEMO-1004`, Lücken-Zeile) |
| Skip | bezahlt, teilbezahlt, storniert, USD, Belegart unklar |
| Lücken | 1 (ohne Belegnummer) |

### `opos-sevdesk-offen.csv`

| Erwartung | Soll |
|-----------|------|
| Zeilen | 6 |
| Kandidaten | 2 (`AP-DEMO-3001` Brutto `1234.56`, `INV-DEMO-4001`) |
| Skip | paid, partial, draft, CHF |

### `opos-ohne-status.csv`

| Erwartung | Soll |
|-----------|------|
| ohne Option | ablehnen („Status-Spalte fehlt“) |
| `treat_all_as_open` | 2 Kandidaten (`ER-DEMO-5001` Brutto `220,15`, `AR-DEMO-5002`) |

**CLI-Smoke (BI8e):** `php bin/voucher-opos-csv-bi8e-smoke.php` (Preview) · `--live` auf Dev-DB · `--file=PFAD` für lokalen Export (nie committen).

**UI-Smoke (Mensch, BI8e):** Belege → „Offene Posten aus CSV“ → Fixture/Export → Vorschau → Entwürfe → Review „CSV-Import“ / Datei-Lücke (nur Dev).

---

## D2 — Tabellen-Massenimport Mix (BM11)

Synthetisch, anonym. Keine Produktiv-CSV. Selftest: `php bin/beleg-massenimport-bm11-selftest.php`.

### `massenimport-mix.csv`

| Erwartung | Soll |
|-----------|------|
| Zeilen | 6 |
| Kandidaten | 5 (`AR-MIX-OK`, Lücke, 2× `AR-MIX-DUP`, `AR-MIX-HINT`) |
| Skip | 1 (`ER-MIX-PART` teilbezahlt) |
| Lücken | 1 (ohne Belegnummer) |
| Datei-Duplikate | 2 (`AR-MIX-DUP`) |
| Kontakt-Hint | 1 (`AR-MIX-HINT`, kein Treffer) |
| ok ohne Kontakt-Liste | `AR-MIX-OK` (USt-IdNr. `DE998877001` gegen Offline-Kontakt) |

Offline-Suite: Parser → Staging → Gap-/Konflikt-/Kontakt-/Skip-Listen → nach Korrektur Persist (5 Entwürfe, Staging weg).

### BM12 — Anhänge (kein festes Fixture-Binär)

Optional: ZIP/Dateien hochladen, Dateiname enthält Belegnummer → Anhang am späteren Entwurf.  
Kein Match → Staging-Hinweis; Import ohne Anhänge bleibt gültig.  
Selftest: `php bin/beleg-massenimport-bm12-selftest.php` (Temp-PDF/JPG, kein Produktiv-Scan).

---

## E — DATEV EXTF Buchungsstapel (BI9e)

Synthetisch, anonym. Keine Produktiv-EXTF. Selftest: `php bin/datev-extf-booking-bi9e-selftest.php`.

Konten in der Demo absichtlich SKR-üblich (`1200` Bank, `8400` Erlöse 19 %, `3400` Bezugsnebenkosten). Berater `12345` / Mandant `67890` sind Fixture-Werte.

### `datev-extf-buchungsstapel-demo.csv`

| Erwartung | Soll |
|-----------|------|
| Datenzeilen | 9 |
| Parser-Kandidaten | 7 (ohne 0-Betrag und USD) |
| Commit-übernehmbar | 6 (3 Paare; Gap-Konto `9999` außen vor) |
| Skip | 0-Betrag, USD, fehlendes Konto |
| BU `77` | Hinweis; Schlüssel bei Übernahme geleert |

### `datev-extf-buchungsstapel-mismatch.csv`

| Erwartung | Soll |
|-----------|------|
| Berater/Mandant | `99999` / `11111` → Confirm „trotzdem“ nötig |
| Commit-übernehmbar | 2 (bei erwarteten Settings `12345`/`67890`) |

**CLI-Smoke (BI9e):** `php bin/datev-extf-booking-bi9e-smoke.php` (Preview) · `--live` auf Dev-DB · `--file=PFAD` für lokalen Stapel (nie Produktiv-EXTF committen) · `--cleanup` storniert Smoke-Stapel.

**UI-Smoke (Mensch, BI9e):** Steuerberater-Export → „DATEV-Buchungsstapel prüfen“ → Fixture/lokale Datei → Vorschau → optional Übernehmen → Manuelle Buchungen (nur Dev).
