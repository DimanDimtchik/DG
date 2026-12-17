# Import-Testfixtures (Entwicklungsseite)

Testdaten für **dg.ganz-om.de** — Kontakt-Massenimport und Arbeitsstunden-Import.
Alle Personen sind **erfunden**; E-Mails nutzen `@demo-import.ganz-om.invalid` (kein Versand).

## Generieren / aktualisieren

```bash
# lokal (Python)
py -3 bin/generate-import-fixtures.py

# oder auf dem Server / mit PHP
php bin/generate-import-fixtures.php
```

Beide Skripte erzeugen denselben Inhalt unter `docs/testdata/import-fixtures/`.

## Roster (12 Mitarbeiter)

| Login | Name | E-Mail | Testrolle |
|-------|------|--------|-----------|
| `demo-dup-01` | Anna Duplikat | anna.duplikat@demo-import.ganz-om.invalid | Seed → Duplikat beim Vollimport |
| `demo-dup-02` | Bernd Doppel | bernd.doppel@demo-import.ganz-om.invalid | Seed → Duplikat beim Vollimport |
| `demo-ma-03` | Clara Fischer | clara.fischer@… | neu |
| `demo-ma-04` | David Hoffmann | david.hoffmann@… | neu |
| `demo-ma-05` | Elena Jung | elena.jung@… | neu |
| `demo-ma-06` | Felix Keller | felix.keller@… | neu |
| `demo-ma-07` | Greta Lange | greta.lange@… | neu |
| `demo-ma-08` | Hans Meier | hans.meier@… | neu |
| `demo-ma-09` | Ina Neumann | ina.neumann@… | neu |
| `demo-ma-10` | Jonas Otto | jonas.otto@… | neu |
| `demo-ma-11` | Karla Peters | karla.peters@… | neu |
| `demo-ma-12` | Leon Richter | leon.richter@… | neu |

Rolle in den Dateien: `mitarbeiter`. Domain jeweils `@demo-import.ganz-om.invalid`.

**Firma:** Spalte bewusst leer. Beim Import von Mitarbeiter-Rollen setzt das CRM den Firmennamen aus **Einstellungen → Firma** (`CompanySettings`), sofern dort gesetzt.

**Kundennummer / Mitarbeiternummer:** Spalte bewusst leer. Beim Speichern vergibt das CRM automatisch die nächste Nummer aus dem Nummernkreis **Kundennummer** (gleiches Feld wie für Kunden).

## Erwartete Zähler (Kontakte)

| Schritt | Datei | Quellsystem | on_duplicate | Erwartung |
|---------|-------|-------------|--------------|-----------|
| 1 Seed | `kontakte/00-seed-duplikate.csv` | Excel | — | **2** imported |
| 2 Vollimport | `kontakte/kontakte-*.csv` (12 Zeilen) | passend zur Datei | **skip** | **10** imported, **2** duplicates |

## Kontakt-Dateien

### Pro Quellsystem (CSV)

| Datei | Quellsystem in UI |
|-------|-------------------|
| `kontakte/kontakte-excel.csv` | Excel / LibreOffice |
| `kontakte/kontakte-outlook.csv` | Microsoft Outlook |
| `kontakte/kontakte-google.csv` | Google Kontakte |
| `kontakte/kontakte-datev.csv` | DATEV |
| `kontakte/kontakte-lexware.csv` | Lexware |
| `kontakte/kontakte-sevdesk.csv` | sevDesk / Lexoffice |
| `kontakte/kontakte-sage.csv` | Sage (1 Demo-Zeile, Aliasse Debitorenkonto/Telefon1/…) |
| `kontakte/kontakte-buhl.csv` | Buhl / WISO MeinBüro (1 Demo-Zeile, Aliasse Kd-Nr./Anschrift/…) |
| `kontakte/kontakte-shiftbase.csv` | ShiftBase |
| `kontakte/kontakte-other.csv` | Anderes Programm |

Sage/Buhl-Presets: `php bin/install-im5-source-presets-selftest.php`.

### Install-Migration Offline-Suite (IM5–IM9)

Ein Lauf prüft Fixtures + README und startet die gebauten Selftests (kein Netz, keine DB):

```bash
php bin/install-im11-suite-selftest.php
```

| Mini | Fixture / Ort | Selftest |
|------|---------------|----------|
| IM5 | `kontakte/kontakte-sage.csv`, `kontakte/kontakte-buhl.csv` | `install-im5-source-presets-selftest.php` |
| IM6 | `belege/opos-lexoffice-offen.csv` (gleicher BM*-Store) | `install-im6-voucher-table-staging-selftest.php` |
| IM7 | kein eigenes CSV — Freigabe-Hub / Attention | `install-im7-freigabe-hub-selftest.php` |
| IM8 | nur Spec in Docs | — |
| IM9 | `website/` (HTML + Asset; Suite baut ZIP) | `install-im9-website-import-staging-selftest.php` |

Freigabe-UI Website (nach Staging): `php bin/install-im10-website-import-freigabe-selftest.php` — nicht Teil der IM11-Suite.

### Format-Pack (Excel-Roster)

| Datei | Typ |
|-------|-----|
| `kontakte/kontakte-excel.txt` | CSV-Inhalt, Endung `.txt` |
| `kontakte/kontakte-excel.xlsx` | Excel |
| `kontakte/kontakte-excel.xml` | tabellarisch XML (`row`) |
| `kontakte/kontakte-excel.json` | JSON (`rows`) |

### Sonstiges-Import (CI6)

| Datei | Zweck |
|-------|--------|
| `kontakte/kontakte-sonstiges.csv` | Modus **Sonstiges**: beide Nummern, Format-fremd, fehlende Nr., Datei-Konflikt (gleiche KdNr), MA-Zeile |

Demo-Logins: `demo-sonst-01` … `demo-sonst-05` · E-Mails `@demo-import.ganz-om.invalid`.

**UI-Smoke (Dev):** Kontakte → Import → Quellsystem **Anderes Programm**, Datei `kontakte-sonstiges.csv`, Standard-Rolle/Modus **Sonstiges**, Rolle erzwingen **aus**, optional Kalender-Haken → Prüflisten Nummern anpassen → Nummernkonflikt → Mitarbeiter prüfen → danach Auto-Speichern wenn Listen leer. Gleiche Prüflisten gelten auch für Modi **Mitarbeiter / Kunde / Lieferant** (Happy-Path ohne Konflikte speichert sofort). Selftests: `php bin/contact-import-sonstiges-selftest.php` · `php bin/contact-import-validierung-selftest.php`.

### Doppelgänger Fuzzy (CD6a)

| Datei | Zweck |
|-------|--------|
| `kontakte/kontakte-duplikat-seed.csv` | **1. Import** — 10 kanonische Partner (hart + weich Basis) |
| `kontakte/kontakte-duplikat.csv` | **2. Import** — harte Duplikate + weiche Schreibweisen |

Demo-Logins: `demo-cd-*` · E-Mails `@ganz-om.de` (MX-fähig für Live-Smoke; kein Versand vorgesehen) · Quellsystem **Excel** / **Anderes Programm**.

| Zeile in `kontakte-duplikat.csv` | Erwartung (nach Seed) |
|----------------------------------|------------------------|
| Nora gleiche E-Mail | **hart** E-Mail |
| Lars gleicher Login `demo-cd-hard-02` | **hart** Login |
| Kara gleiche Kundennummer `K-CD-KDNR` | **hart** KdNr |
| USt `DE 123 456 789` | **weich** USt-Norm |
| Steuer `127 219 40770` | **weich** Steuer-Norm |
| PLZ `DE-97616` + Ort `a.d.S.` | **weich** PLZ/Ort |
| Telefon `+49 9771 123456` | **weich** Telefon |
| Firma `Acme Handl` | **weich** Firma-Fuzzy |
| Combo ACME +49 / DE-PLZ / a.d.S. / Bahnhofstr. | **weich** stark (Firma+Tel+Ort+Straße) |
| Erika Beta Süd | **kein** Treffer (Negativkontrolle) |

**UI-Smoke (Dev):** Seed importieren (alles neu) → `kontakte-duplikat.csv` → harte Fälle wie bisher `skip`/`update_*` · weiche Fälle in Prüfliste „Ähnlicher Kontakt“ · Negativkontrolle ohne Liste. Aggregat: `php bin/contact-import-duplikat-selftest.php` (**CD6b ✅**). Live-Dev: `php bin/contact-import-duplikat-cd6c-smoke.php` (**CD6c ✅**).

## Belege (BI4a — Vorschlagsqualität · BI8d — OPOS-CSV)

| Datei | Zweck |
|-------|--------|
| `belege/xrechnung-demo.xml` | XRechnung/CII-Demo für `parseEInvoiceXml` |
| `belege/text-pdf-beschreibung.txt` | Textlayer-Ersatz einer PDF-Rechnung |
| `belege/scan-notiz.md` | Scan/OCR-Erwartung (kein Bild) |
| `belege/opos-lexoffice-offen.csv` | OPOS Lexoffice-Stil (DE, offen/skip/Lücken) |
| `belege/opos-sevdesk-offen.csv` | OPOS sevDesk-Stil (EN-Aliasse/Beträge) |
| `belege/opos-ohne-status.csv` | ohne Status → `treat_all_as_open` |
| `belege/README.md` | Soll-Felder BI4 + OPOS-Zähler BI8d |

Alle Beleg-Demo-Firmen erfunden. Details und Ist/Soll: [`belege/README.md`](belege/README.md).  
OPOS-Selftest: `php bin/voucher-opos-csv-bi8d-selftest.php`.  
OPOS-Smoke: `php bin/voucher-opos-csv-bi8e-smoke.php` (`--live` Dev · `--file=` lokaler Export).

## Stunden-Dateien (01.06.2026–19.09.2026, Werktage)

| Datei | Quellsystem |
|-------|-------------|
| `stunden/stunden-excel.csv` | Excel / eigene Tabelle |
| `stunden/stunden-excel.xlsx` | Excel |
| `stunden/stunden-shiftbase.csv` | Shiftbase |
| `stunden/stunden-crewmeister.csv` | Crewmeister |
| `stunden/stunden-other.csv` | Sonstiges (teilweise nur Stunden-Spalte) |

Zuordnung über Login oder E-Mail. Ca. 80 Werktage × 12 MA.

---

## OT-Demo (5 Mitarbeiter, variable Überstunden) ✅ 2026-09-22

Zusätzlich zum 12er-Roster — für Lohn-Export / Überstundenkonto (Z6e).

| Login | Name | Profil |
|-------|------|--------|
| `demo-ot-01` | Mira Keine | **0** OT alle Monate (Kontrolle) |
| `demo-ot-02` | Noah Wenig | steigend: Jun 15 → Jul 30 → Aug 45 → Sep 60 Min/Tag |
| `demo-ot-03` | Olga Mittel | wechselnd: 60 / 15 / 90 / 30 Min/Tag |
| `demo-ot-04` | Paul Hoch | meist hoch: 90 / 90 / 30 / 120 Min/Tag |
| `demo-ot-05` | Rita Escal | starke Schwankung: 120 / 60 / 120 / 15 Min/Tag |

| Datei | Zweck |
|-------|--------|
| `kontakte/kontakte-ot-variabel.csv` | Kontakte-Import (Quellsystem **Excel**) |
| `stunden/stunden-ot-variabel.csv` | Stunden-Import (Quellsystem **Excel**), 01.06.–19.09.2026 Werktage |

**Pflicht nach Kontakt-Import:** Für alle fünf unter Kontakt → Mitarbeiterdaten **„Überstunden erlaubt“** aktivieren (sonst entstehen keine Konto-Lots). Soll bleibt Default **480** Min/Tag.

Erwartete Monats-Überstunden (Minuten), wenn `overtime_allowed=1`:

| Login | Jun | Jul | Aug | Sep | Summe |
|-------|-----|-----|-----|-----|-------|
| demo-ot-01 | 0 | 0 | 0 | 0 | 0 |
| demo-ot-02 | 330 (5:30) | 690 (11:30) | 945 (15:45) | 840 (14:00) | 2805 (46:45) |
| demo-ot-03 | 1320 (22:00) | 345 (5:45) | 1890 (31:30) | 420 (7:00) | 3975 (66:15) |
| demo-ot-04 | 1980 (33:00) | 2070 (34:30) | 630 (10:30) | 1680 (28:00) | 6360 (106:00) |
| demo-ot-05 | 2640 (44:00) | 1380 (23:00) | 2520 (42:00) | 210 (3:30) | 6750 (112:30) |

Neu erzeugen: `py -3 bin/generate-ot-demo-fixtures.py`

### D — OT-Demo Abnahme (kurz)

1. Kontakte: `kontakte-ot-variabel.csv` importieren (Excel, Rolle Mitarbeiter).
2. Pro MA: **Überstunden erlaubt** setzen.
3. Stunden: `stunden-ot-variabel.csv` importieren (Excel).
4. Stichprobe Zeitkonto / Lohn-Export: Mira = 0; Noah/Olga/Paul/Rita unterschiedlich je Monat.

---

## Website-Import (IM9 Staging · IM10 Freigabe)

| Datei / Ordner | Zweck |
|----------------|--------|
| `website/index.html` | Startseite (Titel, Text, Bild, Nav) |
| `website/ueber-uns.html` | Unterseite |
| `website/terminkalender.html` | reservierter Slug → Alternativ-Vorschlag |
| `website/assets/logo.svg` | relatives Bild-Asset |

Offline Staging: `php bin/install-im9-website-import-staging-selftest.php` (baut ZIP aus dem Ordner; URL-Pfad mit Mock-Fetch).  
Offline Freigabe: `php bin/install-im10-website-import-freigabe-selftest.php` (Übernehmen/Verwerfen/Bearbeiten, kein Publish).

---

## Abnahmeschritte (dg.ganz-om.de)

Voraussetzung: eingeloggt als Admin/HR mit Kontakt-Import und Stunden-Import (`canViewTeam`).

### A — Kontakte + Doppelgänger

1. **Kontakte** → „Kontakte aus Datei importieren“.
2. Quellsystem **Excel**, Datei `00-seed-duplikate.csv`, Rolle **Mitarbeiter**, **Rolle erzwingen**, bei Duplikat **Überspringen** → Import → erwarten **2** neu.
3. Dieselbe UI: `kontakte-excel.csv`, wieder **Überspringen** → erwarten **10** imported, **2** duplicates (Anna/Bernd).
   Bereits importierte MA mit leerer Firma: erneut mit **„nur leere Felder füllen“** importieren (dann Firmenname aus Einstellungen).
4. Optional Format-Test (je eine Datei, Quellsystem Excel): `.txt`, `.xlsx`, `.xml`, `.json` — nach Löschen der 10 `demo-ma-*` oder auf frischer DB; bei bereits vorhandenen 12er: nur Duplikate.
5. Optional Quellen-CSVs: jeweils passendes Quellsystem wählen (`outlook`, `google`, …).

### B — Stunden

1. Seite **Zeiterfassung → Stunden-Import** (`/app?page=zeiterfassung-stundenimport`).
2. Quellsystem **Excel**, Datei `stunden-excel.csv` (oder `.xlsx`), Konflikt **Überspringen** oder **Ersetzen**.
3. Stichprobe: **Monatsblatt** Juni 2026 für `demo-ma-03` — Werktage mit Ist-Zeiten ab 01.06.
4. Weitere Läufe (nach Ersetzen oder leerer DB): Shiftbase- / Crewmeister- / other-CSV mit passendem Quellsystem.

### C — Cleanup (optional)

Kontakte mit Login `demo-dup-*` / `demo-ma-*` und zugehörige Stempel (`source=import`) manuell entfernen oder Instanz-DB zurücksetzen — Fixtures sind wiederholbar.
