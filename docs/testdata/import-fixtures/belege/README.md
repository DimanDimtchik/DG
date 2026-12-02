# Belege-Import Fixtures (BI4a)

Testdaten für Client-Vorschläge (E-Rechnung / Text-PDF / Scan-OCR).  
Firmen und Personen sind **erfunden**. Kein Auto-Buchen — nur Vorschläge für BI4b/BI4c.

Parser-Ist: `assets/js/vendor/dg-einvoice-xml.mjs`, `assets/js/vendor/receipt-parse-core.mjs`, `assets/js/buchhaltung-import.mjs`.

## Dateien

| Datei | Typ | Zweck |
|-------|-----|--------|
| `xrechnung-demo.xml` | XRechnung/CII-ähnlich | XML → `parseEInvoiceXml` |
| `text-pdf-beschreibung.txt` | Textlayer-Ersatz | Text wie aus PDF; `#`-Kommentarzeilen vor dem Parse streichen |
| `scan-notiz.md` | Scan-Erwartung | kein Bild; OCR-Rauschen + Soll-Felder |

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
