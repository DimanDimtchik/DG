# DG CRM — Artikel & Leistungen: dynamische Eigenschaften (Zukunft)

> **Status:** Plan · **AP0–AP9 ✅** · Chargen/Serien/MHD Vollintegration (AP9a–g). Rest tokenarm: [`ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md`](ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md) (**AP12 ✅** · **AP13 ✅** Suche und Filter · **AP14 ✅** Kennung · **AP15 ✅** Verpackungskette · **AP16 ✅** Einkauf · **AP17 ✅** Gruppen Logistik, Qualität und Recht, Nachhaltigkeit · **AP10a ✅** Spec Import · **AP10b ✅** Schema Import · **AP10c ✅** Datei lesen · **AP10d ✅** Übernahme · **AP10 ✅** · **AP11a ✅** Spec Vorschläge · **AP11b ✅** Vorschlag Verpackung · **AP11c ✅** Vorschlag Lagerplatz · **AP11d ✅** Vorschlag Nachbestellung · **AP11 ✅**).  
> **Issue:** [#1 Artikel Eigenschaften](https://github.com/DimanDimtchik/DG/issues/1)  
> **Anker heute:** `dg_calendar_articles` · Lager [`LAGER-WIRTSCHAFT.md`](LAGER-WIRTSCHAFT.md) · FiBu-Anlagenbuch [`ANLAGENBUCH-REST-PLAN.md`](ANLAGENBUCH-REST-PLAN.md) (**AF\***) · Parent D1 [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md)  
> **Agent-Regel:** Pro Chat **eine** Mini-ID. AP0–AP9 stehen in diesem Plan. Ab AP12 gilt der Restplan: Spec nur dort + genannte Dateien.

Stand: **2026-12-21** · Restplan AP12 · gebauter Stand AP0–AP9 vom 2026-11-30

---

## Zielbild (in einem Satz)

Ein **universeller Artikel- und Leistungsstamm** mit **maximalem Eigenschaftskatalog**, den die Instanz **gruppenweise aktiviert** — dieselben Stammdaten speisen **Verkauf, Einkauf, Lager/Inventar und (später) Anlagenbuch**, ohne Branchen-Sondercode im Kern.

---

## Fachliche Idee (Nutzerentscheidung)

| Wunsch | Umsetzung im CRM |
|--------|------------------|
| Artikel **und** Dienstleistungen maximal erweitern | Katalog-Kern + dynamische Merkmale; Typen Ware / Leistung / Set / Anlage / … |
| Sachen **gruppieren** | **Eigenschaftsgruppen** (Themen-/Branchenpakete), nicht eine starre Spaltenliste |
| Gruppe **aktivieren und benutzen** | Pro Instanz: Pakete an/aus; UI und Pflichtfelder nur aus **aktiven** Gruppen |
| Café sieht kein KFZ-Handel, KFZ kein Pharma | Inaktive Gruppen erscheinen weder in Formularen noch in Filtern/Import-Vorschlägen |
| Dieselben Daten im **Inventar** | Lager/Bewegungen bleiben an `article_id`; Merkmale (Maße, Gefahrstoff, MHD-Fähigkeit …) werden mitgenutzt |
| Café kann ein **Fahrzeug als Anlage oder Inventar** führen | Ein Stamm-Datensatz, **Nutzungsrollen** (lagergeführt / Anlagevermögen / verkaufbar …) — kein zweites „Auto-Modul“ |

**Beispiel:** Café aktiviert Gruppen *Gastronomie*, *Allgemein*, optional *Fahrzeuge*. Ein Firmenwagen ist derselbe Artikelstamm mit Rolle **Anlage** (AfA) oder — falls Ersatzteile/Zubehör — **lagergeführt**. Die Gruppe *Pharma* bleibt aus → keine Pharma-Felder in der UI.

---

## Entscheidungen (verbindlich, bis geändert)

| # | Wert |
|---|------|
| **D1** | **Erweitern, nicht ersetzen:** Anker bleibt `dg_calendar_articles` (+ bestehende Lager-/Preis-/Garantie-Spalten). Kein paralleles `articles`-Produkt. |
| **D2** | **Hybrid-Speicher:** feste Kernfelder (Identität, Steuer, Preis, Lager-Flags) + **dynamische** Eigenschaftswerte. |
| **D3** | **Gruppen = aktivierbare Pakete** (`property_group` / Branchenkatalog). Produkt liefert viele Gruppen; Instanz schaltet nur benötigte ein. |
| **D4** | **Ein Stamm, viele Rollen:** Flags/Rollen z. B. verkaufbar, einkaufbar, lagergeführt (`track_stock`), Dienstleistung, **Anlagevermögen** — kombiniert möglich. |
| **D5** | **Lager & Anlage teilen den Stamm:** Inventur/Bewegungen nur bei lagergeführt; AfA/Anlagenbuch (später) bei Anlage — gemeinsame Identität und Merkmale. |
| **D6** | **Gleicher Code überall · eigene DB:** keine Firmen-/Branchen-Hardcodes in `src/`/`views/`; Katalog-Seeds sind Produktinhalt, Aktivierung = Instanz-Setting. |
| **D7** | **Standards später importierbar:** GS1 GPC, ETIM, eCl@ss, UNSPSC, Schema.org — Architektur vorbereiten; kein Zwang in Phase AP1. |
| **D8** | **Typisierte Wertespalten** (Text/Zahl/Bool/Datum/Auswahl/…), keine einzige Universal-Textspalte für alles. |
| **D9** | **GoBD:** Änderungen an steuer-/bewertungsrelevanten Merkmalen und Rollen nachvollziehbar (Protokoll/Historie ab AP-Härtung). |
| **D10** | **Kein Tenant im Kern:** Beispieltexte nur generisch („Café“, „KFZ“, „Pharma“ als **Gruppen-IDs**, nicht als Kundennamen). |

### Bewusst nicht (in diesem Plan / ersten Wellen)

- Sofortiges volles PIM / Shop-Sync (`shop.ganz-soft.de`)
- Live-Anbindung ETIM/eCl@ss-Lizenzen
- Automatische FiBu-Bestandskonten-Buchung (bleibt Lager-Backlog)
- MES/PLC, Amazon-Katalog (eigene Pläne)
- Anlagenbuch-Vollausbau vor Hetzner/FiBu-Jahresblock — hier nur **Schnittstelle am Stamm**

---

## Ist-Stand (Inventar 2026-11-28)

| Baustein | Stand | Hinweis |
|----------|-------|---------|
| Katalog `dg_calendar_articles` | ✅ | `catalog_kind` Ware/Leistung, Nummer, GTIN, Steuer, Preis, Garantie, Online-Preisliste |
| Lager Stufe A–C Teil | ✅ | `track_stock`, Bewegungen, Inventur, Plätze, Reservierung, Einkaufsquellen — [`LAGER-WIRTSCHAFT.md`](LAGER-WIRTSCHAFT.md) |
| Dynamische Eigenschaften / Gruppen | ✅ AP1–AP5 | Modell + UI + Seeds + Lager-Read (Hinweise) |
| Anlagevermögen-Rolle am Stamm | ✅ AP6 | `is_fixed_asset` + AfA-Hook-Felder; keine Buchung |
| Merkmal-/Rollen-Historie (GoBD) | ✅ AP7 | `dg_article_property_history` append-only |
| Chargen / Serien / MHD | ✅ AP9a–g | Flags + `dg_stock_lots` + Bewegungen/Belege/Inventur |
| Anlagenbuch / AfA am Abschluss | ✅ **AF0–AF10** | Roadmap D1; Stamm-Hooks AP6 ✅; Umsetzung [`ANLAGENBUCH-REST-PLAN.md`](ANLAGENBUCH-REST-PLAN.md) (**AF0–AF10 ✅** 2026-12-18); Anschaffungsrechner bleibt Orientierungs-Tool |
| Varianten / Verpackungshierarchie | ✅ AP8 | SKU-Eltern + Pack-Einheiten; Disposition → AP11 |
| Rezeptur-Material → Artikel | ✅ Teil | optional `article_id` — profitiert von reicherem Stamm |

---

## Architektur (Skizze)

```
dg_calendar_articles          ← Kern (Identität, Steuer, Preis, Rollen-Flags)
        │
        ├── dg_article_property_groups     (Paket: allgemein, gastronomie, kfz, pharma, …)
        ├── dg_article_properties          (Definition: Name, Datentyp, Einheit, Gruppe)
        ├── dg_article_property_values     (Wert je Artikel, typisierte Spalten)
        ├── dg_instance_property_groups    (Instanz: Gruppe aktiv ja/nein, Sortierung)
        │
        ├── Lager: dg_stock_*              (nur wenn lagergeführt)
        └── später: Anlagenbuch            (nur wenn Anlagevermögen)
```

**UI-Regel:** Formular „Artikel & Leistungen“ zeigt Kernfelder immer; Merkmal-Blöcke nur für **aktive** Gruppen. Suche/Filter respektieren Aktivierung.

**Cross-Use:** Modul Lager liest Maße/Gewicht/Gefahrstoff aus aktiven Merkmalen, wenn vorhanden — Fallback auf heutige Kernfelder. Modul Anlagenbuch (später) liest Anschaffung, Nutzungsdauer, Kennzeichen o. Ä. aus Gruppe *Fahrzeuge* / *Anlagen*, ohne dass Gastronomie-Felder Pflicht werden.

---

## Datenbereiche (logisch, nicht alles Pflicht)

Orientierung an Issue #1, **gekürzt auf CRM-Nutzung**:

| Bereich | Beispiele | Typische Gruppe |
|---------|-----------|-----------------|
| A Identität | Nummer, Name, Typ, GTIN, Hersteller | Kern (fest) |
| B Merkmale | Material, Farbe, Allergene, Gewinde … | Branchenpakete |
| C Maße/Gewicht | L×B×H, kg | allgemein + logistik |
| D Verpackung | VE, Karton, Palette | logistik |
| E Lagerung | Temp, Gefahrstoff, Platzbedarf | lager |
| F Einkauf | Lieferanten (heute: `dg_article_purchase_sources`) | kern/einkauf |
| G Verkauf | Preise, Staffeln | kern |
| H Buchhaltung | Erlöskonto, Vorsteuer, **AfA-Klasse** | fibu / anlage |
| I–O | Logistik, Qualität, Stückliste, Shop, Recht, Dienstleistung | spätere Pakete |

Nicht jeder Artikel braucht alle Bereiche. **Aktivierung der Gruppe** steuert Sichtbarkeit; Rollen-Flags steuern Modul-Verhalten.

---

## Parent-Übersicht (Mini-IDs)

| ID | Thema | Priorität | Status | Token |
|----|--------|-----------|--------|-------|
| **AP0** | Dieser Plan + Ist-Inventar + Entscheidungen | — | [x] 2026-11-28 | 🟢 |
| **AP1** | Datenmodell: Gruppen, Eigenschaften, Werte, Instanz-Aktivierung | 1 | [x] 2026-11-28 | 🟡 |
| **AP2** | UI: Gruppen + Artikel-Maske (aufgeteilt) | 2 | [x] AP2a–c ✅ 2026-11-29 | 🟡 |
| **AP3** | Seed: Basisgruppen (Allgemein, Maße, Lager, Dienstleistung) | 3 | [x] 2026-11-30 | 🟢 |
| **AP4** | Branchenpakete (Gastronomie, KFZ, …) als **optionale** Seeds | 4 | [x] 2026-11-30 | 🟢 |
| **AP5** | Lager-Anbindung: Merkmale → Platz/Scan/Warnungen (read) | 5 | [x] 2026-11-30 | 🟡 |
| **AP6** | Rolle Anlagevermögen am Stamm (Flag + FiBu-Felder-Hooks) | 6 | [x] 2026-11-30 | 🟡 |
| **AP7** | Historie / GoBD-Protokoll Merkmaländerungen | 7 | [x] 2026-11-30 | 🟡 |
| **AP8** | Varianten / Einheiten-Umrechnung | 8 | [x] 2026-11-30 | 🟡 |
| **AP9** | Chargen / Serien / MHD (mit Lager) | — | [x] AP9a–g ✅ 2026-11-30 | 🟡 |
| **AP10** | Standards-Import (GS1/ETIM/…) | später | [x] AP10a–AP10d in [`ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md`](ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md) | 🔴 |
| **AP11** | Automatik: Verpackung / Lagerplatz / Disposition (Services) | Vision | [x] AP11a–AP11d, Vorschläge ohne Buchung | 🔴 |
| **AP12** | Restplan Mini-IDs | — | [x] 2026-12-21 | 🟢 |

Token: 🟢 Doc/Seed/Guard · 🟡 Service+UI · 🔴 Gate / Lizenz / großer Querschnitt.

**Chat-Prompt-Vorlage Rest:**  
`Artikel-Eigenschaften AP14a laut docs/ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md. Nur diese Mini-ID.`

---

## Abhackplan

Status: `[ ]` offen · `[~]` angefangen · `[x]` erledigt

### AP0 — Plan / Inventar (🟢) — **dieser Stand**

- [x] Zielbild, Entscheidungen D1–D10
- [x] Ist-Anker `dg_calendar_articles` + Lager + Anlagenbuch-Hinweis
- [x] Gruppierung + Instanz-Aktivierung + Cross-Use Inventar/Anlage
- [x] Verweis Issue #1 · Eintrag Backlog `TODOS.md`

### AP1 — Datenmodell (🟡) — **erledigt 2026-11-28**

- [x] Migration **162** `162_article_properties.sql`: `dg_article_property_groups`, `dg_article_properties`, `dg_article_property_values`, `dg_instance_property_groups`
- [x] Typisierte Wertespalten; Unique (article_id, property_id)
- [x] `ArticlePropertyRepository` + Selftest `bin/article-properties-ap1-selftest.php` (CRUD, Aktivierung filtert Definitionen)
- [x] Löschschutz: aktive Gruppe / Gruppe mit Werten → Fehler, kein stilles Löschen

### AP2 — UI Artikel & Leistungen (🟡) — **für tokenarm aufgeteilt 2026-11-29**

Der Artikel-Anker `views/settings/tab-calendar-articles.php` ist groß genug, dass AP2 als ein Block zu breit wäre. Daher Aufteilung:

- [x] **AP2a Spec:** Zerlegung in kleine UI-Blöcke beschlossen
- [x] **AP2a** Einstellungen / Katalog-Nebenreiter: Gruppen aktivieren/deaktivieren (+ Guard) — 2026-11-29
- [x] **AP2b** Artikel-Formular: Merkmal-Blöcke nur aktiver Gruppen; Speichern/Lesen der Werte; Katalog-Klassen laut [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) — 2026-11-29
- [x] **AP2c** Pflicht/Validierung, Endnutzer-Texte, UI-Guard / Selftest — 2026-11-29

**Voraussetzung für sinnvollen Sichttest:** AP3a Basisgruppen oder minimale Testgruppen vorhanden.

### AP3 — Basis-Seeds (🟢) — **erledigt 2026-11-30**

- [x] Migration **163** `163_article_property_base_seeds.sql`: Gruppen `allgemein`, `masse_gewicht`, `lagerung`, `dienstleistung` (Codes stabil, Labels DE, `is_system`, default **inaktiv**)
- [x] Kern-Merkmale: Material/Farbe/Hersteller · Nettogewicht + L/B/H (mm) · Lagerhinweis/Temp/Gefahrstoff · Dauer/Vor-Ort
- [x] **Kein** Merkmal „lagergeführt“ — Kernfeld `track_stock` („Lagerbestand führen“) bleibt führend; Gruppe *Lagerung* nur Hinweise
- [x] Selftest `bin/article-properties-ap3-selftest.php` + Satisfaction in `MigrationRunner`

### AP4 — Branchenpakete optional (🟢) — **erledigt 2026-11-30**

- [x] Migration **164** `164_article_property_industry_seeds.sql`: Gruppen `gastronomie`, `kfz`, `pharma`, `elektronik`, `textil` (Codes stabil, Labels DE, `is_system`, **Default inaktiv**)
- [x] Kern-Merkmale je Paket (Allergene/Kühlung · Kennzeichen/FIN/Kraftstoff · PZN/Wirkstoff · Spannung/IP · Größe/Pflege); Select mit `allowed_values_json` wo sinnvoll
- [x] Selftest `bin/article-properties-ap4-selftest.php` + Satisfaction in `MigrationRunner`
- [x] Dokumentation welche Gruppe wofür (unten); **kein Zwang** zur Aktivierung

| Code | Wofür | Typische Merkmale |
|------|--------|-------------------|
| `gastronomie` | Speisen/Getränke | Allergene, Kühlpflicht, Haltbarkeit, Alkohol % |
| `kfz` | Fahrzeuge / KFZ-Teile | Kennzeichen, FIN/VIN, Kraftstoff, Hubraum |
| `pharma` | Gesundheitsartikel (Stammdaten) | PZN, Wirkstoff, Rezeptpflicht, Darreichungsform |
| `elektronik` | Geräte / Bauteile | Spannung, Leistung, IP-Schutzart, Energieeffizienz |
| `textil` | Bekleidung / Stoffe | Größe, Zusammensetzung, Pflegehinweis, Textiltyp |

Hinweis: Branchenrecht (Allergene, Rezeptpflicht, …) speichert strukturierte Hinweise — keine Abgabe-/Gefahrgut-Buchung. Instanz aktiviert nur benötigte Pakete unter Einstellungen → Artikel-Katalog.

### AP5 — Lager mitnutzen (🟡) — **erledigt 2026-11-30**

- [x] Read-Pfad: `StockArticlePropertyHints` liest Maße/Gewicht/Gefahr aus aktiven Gruppen `masse_gewicht` / `lagerung` für Platz-Check, Scan und Etikett-Hinweis (ohne Pflicht)
- [x] Inventur unverändert über `article_id` (Buchung in `StockInventoryService`); Merkmale nur Anzeige in Inventur-UI
- [x] Guard: lagergeführt ohne aktive Lager-Gruppe bleibt erlaubt — Selftest `bin/article-properties-ap5-selftest.php`

### AP6 — Anlage / Inventar-Rollen (🟡) — **erledigt 2026-11-30**

- [x] Migration **165** `165_article_fixed_asset.sql`: `is_fixed_asset`, `fixed_asset_afa_preset`, `fixed_asset_useful_life_years`
- [x] Rolle am Kern + UI-Checkbox „Als Anlagevermögen führen“ (+ AfA-Typ / Nutzungsdauer optional)
- [x] Gleicher Datensatz darf lagergeführt **und** Anlage sein; UI-Hinweis (Firmenwagen vs. Ersatzrad)
- [x] Hook-Service `ArticleFixedAssetHooks` (`resolveAfaHint`, `listEligibleArticleIds`, `postsDepreciation() === false`) — keine Vollbuchung
- [x] Abgleich Roadmap D1 „Anlagenbuch / AfA an Abschluss“ (Stamm-Hooks hier; Buchung bleibt D1)
- [x] Selftest `bin/article-properties-ap6-selftest.php` + Satisfaction in `MigrationRunner`

### AP7 — Historie (🟡) — **erledigt 2026-11-30**

- [x] Migration **166** `166_article_property_history.sql`: append-only `dg_article_property_history` (wer/wann/alt/neu, `change_kind` property|role)
- [x] `ArticlePropertyHistoryRepository` — Schreiben bei Merkmal (`setValue`) und Rollen (`track_stock`, `is_fixed_asset`, AfA-Hooks) in `CalendarArticleRepository::save`
- [x] Identische Werte erzeugen keinen Eintrag; Löschen eines Merkmals = neu `null`
- [x] Selftest `bin/article-properties-ap7-selftest.php` + Satisfaction in `MigrationRunner`
- [x] **Prüfer-Hinweis:** `ArticlePropertyHistoryRepository::auditorHint()` — Stammdaten-Protokoll ersetzt keine Belegkette und keine `dg_stock_movements`; Merkmale bleiben ohne stille Buchung

### AP8 — Varianten / Einheiten-Umrechnung (🟡) — **erledigt 2026-11-30**

- [x] Migration **167** `167_article_variants_units.sql`: `variant_parent_id` / `variant_label` am Stamm + `dg_article_pack_units` (Code, Label, `factor_to_stock`, optional Barcode, Sales-Default)
- [x] Lagereinheit bleibt Kernfeld `unit` / `stock_qty` — Pack-Zeilen nur Zusatz; `ArticleUnitConversion` (`toStockQty` / `fromStockQty`, `postsStockMovement() === false`)
- [x] Varianten: ein Eltern-Artikel, eine Ebene; Kind = eigener SKU mit eigener Nummer/Bestand (`ArticleVariantHooks`)
- [x] UI Artikel-Maske: Blöcke Variante + Verpackungs-/Verkaufseinheiten (Katalog-Klassen); Import ohne Marker lässt Pack-Einheiten unverändert
- [x] Selftest `bin/article-properties-ap8-selftest.php` + Satisfaction in `MigrationRunner`
- [x] **Nicht in AP8:** Karton-/Paletten-Disposition (→ AP11), Chargen/MHD (→ AP9), PIM-Matrix-Generator

### AP9 — Chargen / Serien / MHD (Vollintegration, gestuft)

**Entscheidungen:** eine Tabelle `dg_stock_lots` (`lot_kind` batch|serial); Bestand GoBD über `dg_stock_movements.lot_id`; Pflicht nur bei Flags `track_lot` / `track_serial` / `track_expiry`; FEFO-Vorschlag bei MHD; eine `lot_id` je Belegposition; Altbewegungen ohne `lot_id` bleiben gültig.

#### AP9a — Spec + Schema (🟢)

- [x] Migration **168** `168_stock_lots.sql`: Flags am Stamm, `dg_stock_lots`, `lot_id` an `dg_stock_movements` + `dg_voucher_items`
- [x] `MigrationRunner` Satisfaction
- [x] Selftest `bin/article-properties-ap9a-selftest.php`
- [x] **Nicht in AP9a:** Buchungslogik, UI, Belegpflicht

#### AP9b — Lot-Service + Konsistenz (🟡) — **erledigt 2026-11-30**

- [x] `StockLotRepository` / `StockLotService`: find/create, Serial Menge 1, MHD bei `track_expiry`
- [x] `qtyForLot` aus Bewegungs-Summe; `assertConsistent`
- [x] `StockMovementRepository::insert` mit `lot_id`; Flag ohne Lot → Exception
- [x] Selftest `bin/article-properties-ap9b-selftest.php`
- [x] **Nicht:** WE/WA-UI, Beleg-Editor, Inventur (→ AP9d–f)

#### AP9c — Artikel-UI Flags + Chargen-Lesen (🟡) — **erledigt 2026-11-30**

- [x] Checkboxen Charge/Serie/MHD nur bei `track_stock`; Endnutzer-Texte ohne Plan-Codes
- [x] Speichern + AP7-Rollenhistorie bei Flag-Wechsel
- [x] Read-only Liste offener Chargen/Serien am Artikel
- [x] Selftest `bin/article-properties-ap9c-selftest.php` + UI-Form-Spacing

#### AP9d — Manuell WE/WA Pflicht + FEFO (🟡) — **erledigt 2026-11-30**

- [x] Wareneingang: Charge/Serie/MHD erfassen wenn Flag
- [x] Warenausgang: Charge wählen; FEFO-Vorschlag; Abweichung → Notiz Pflicht
- [x] Scan löst `lot_code` auf
- [x] Selftest `bin/article-properties-ap9d-selftest.php`

#### AP9e — Belegkette Pflicht (🟡) — **erledigt 2026-11-30**

- [x] Belegposition `lot_id` (eine Charge pro Zeile)
- [x] `StockMovementService::syncForVoucher` schreibt `lot_id`; ohne Lot bei Flag → Fehler
- [x] Selftest `bin/article-properties-ap9e-selftest.php`

#### AP9f — Inventur je Charge (🟡) — **erledigt 2026-11-30**

- [x] Migration **169** `169_stock_inventory_lots.sql`: `lot_id` an Inventurzeilen
- [x] Start/Abschluss bucht Differenzen mit `lot_id`; UI zeigt Charge/MHD
- [x] Selftest `bin/article-properties-ap9f-selftest.php`

#### AP9g — Scan/Audit + Doku-Abschluss (🟢) — **erledigt 2026-11-30**

- [x] Platz-Check / Scan-API: Charge + MHD anzeigen
- [x] Docs `LAGER-WIRTSCHAFT.md` + `TODOS.md`; Plan AP9 ✅
- [x] Gesamtwächter `bin/article-properties-ap9-selftest.php`

### AP10–AP11 — später, zerlegt

Standards-Import und Vorschläge stehen tokenarm in [`ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md`](ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md). AP10 und AP11 bleiben die Eltern-Namen. Umsetzung erst nach eigenem Auftrag, eine Mini-ID je Chat.

---

## Leitplanken (Steuer / Prüfung / Praxis)

- **USt / Erlöse:** Steuerart und Preise bleiben Kernfelder; Merkmale ersetzen keine Beleglogik.
- **Bestand:** Bewegungen weiter GoBD-fähig über `dg_stock_movements`; Merkmale sind Stammdaten, keine stillen Bestandsbuchungen.
- **Prüfer / Merkmal-Historie (AP7):** Änderungen an Merkmalen und Rollen (Lager/Anlage/AfA-Hooks) stehen append-only in `dg_article_property_history` (wer, wann, alt, neu). Das ist Stammdaten-Nachweis, kein Ersatz für Belege oder Bestandsbewegungen.
- **AfA:** Anlage-Rolle allein erzeugt keine Abschreibung — Anlagenbuch-Modul = [`ANLAGENBUCH-REST-PLAN.md`](ANLAGENBUCH-REST-PLAN.md) (**AF\***); Ledger-AfA nur nach Vorschau/Freigabe im Anlagenbuch (`postsDepreciation()` am Artikel bleibt `false`).
- **Branchenrecht** (Allergene, Medizinprodukte, Gefahrgut): Gruppen können Felder vorsehen; Haftung/Freigabe bleibt Instanz/Org — CRM speichert strukturiert.
- **Mehrinstanz:** Seed-Kataloge im Code/Migration; Aktivierung und Werte nur Instanz-DB.

---

## Bezug Issue #1 (Was übernommen / was bewusst anders)

| Issue-Idee | Hier |
|------------|------|
| Universeller Stamm, nicht nur Spalten erweitern | ✅ D1+D2 |
| Dynamischer Eigenschaftskatalog | ✅ AP1 |
| 15 SAP-artige Anwendungsbereiche | ✅ als logische Bereiche; Umsetzung über Gruppen, nicht 15 Pflicht-Tabellen sofort |
| International Standards | ✅ D7 / AP10 — vorbereitet, nicht Blocker |
| P01–P19 Phasenliste | ↪️ verdichtet zu **AP0–AP11**; Rest ab AP12 in [`ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md`](ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md) |
| „Weltweit jedes Produkt“ sofort | ↪️ Maximum als **Katalog-Angebot**; Sichtbarkeit über Aktivierung (Café ≠ Pharma-UI) |
| Eigenes PIM-Produkt | ↪️ zuerst CRM-Modul am bestehenden Katalog |

---

## Nächster Schritt

**AP0–AP9 ✅.** **AP12 ✅** Restplan. **AP13 ✅** Katalogsuche und Katalogfilter. **AP14 ✅** Kennung. **AP15 ✅** Verpackungskette. **AP16 ✅** Einkauf. **AP17 ✅** Gruppen Logistik, Qualität und Recht, Nachhaltigkeit. **AP10a ✅** Spec Import. **AP10b ✅** Schema Import. **AP10c ✅** Datei lesen. **AP10d ✅** Übernahme. **AP10 ✅**. **AP11a ✅** Spec Vorschläge. **AP11b ✅** Vorschlag Verpackung. **AP11c ✅** Vorschlag Lagerplatz. **AP11d ✅** Vorschlag Nachbestellung. **AP11 ✅**. Nächste ID **AP18** laut [`ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md`](ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md) — nur nach Auftrag.
