# Artikel-Eigenschaften — Rest Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Ziel: die offenen Restblöcke nach AP0–AP9 in kleine IDs zerlegen. Merkmale werden findbar. Klassifikation und Verpackungskette kommen an den bestehenden Stamm. Standards kommen nur aus einer lokalen Datei. Vorschläge zu Verpackung, Lagerplatz und Nachbestellung buchen nicht.  
> Parent: [`ARTIKEL-EIGENSCHAFTEN-PLAN.md`](ARTIKEL-EIGENSCHAFTEN-PLAN.md) · Issue [#1](https://github.com/DimanDimtchik/DG/issues/1) · Lager: [`LAGER-WIRTSCHAFT.md`](LAGER-WIRTSCHAFT.md) · Anlagenbuch: [`ANLAGENBUCH-REST-PLAN.md`](ANLAGENBUCH-REST-PLAN.md).  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md) · Guard `php bin/ui-form-spacing-selftest.php`.  
> **Nicht** diese Serie: neues Artikelprodukt · parallele Tabelle `articles` · Shop-Sync · Live-Lizenz ETIM/eCl@ss · Cloud-Katalog-API · stilles Buchen · automatische Bestellung · SKR-Bestandskonten · mehrere Filiallager · PIM-Matrix · MES/SPS · Amazon-Katalog · DATEV/ELSTER ändern · Anlagenbuch neu bauen.

Stand: **2026-12-21** — **AP12 ✅** (Restplan) · **AP13 ✅** Suche und Filter · **AP14 ✅** Kennung · **AP15 ✅** Verpackungskette · **AP16 ✅** Einkaufsfelder · **AP17 ✅** optionale Gruppen Logistik, Qualität und Recht, Nachhaltigkeit · **AP10a ✅** Spec Import · **AP10b ✅** Schema Importlauf und Prüfliste · **AP10c ✅** CSV/JSON lesen und Prüfliste · **AP10d ✅** Übernahme nach Bestätigung · **AP10 ✅** · **AP11a ✅** Spec Vorschläge · **AP11b ✅** Vorschlag Verpackung · **AP11c ✅** Vorschlag Lagerplatz · **AP11d ✅** Vorschlag Nachbestellung · **AP11 ✅** · **AP18 ✅** Closeout. Serie **AP12–AP18 ✅**. Smoke Mensch auf Dev nach dem Hochladen, Liste in diesem Plan. Produktvorrang bleibt Cutover. AP0–AP9 bleiben im Parent und werden hier nicht neu gebaut.

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Eine ID** | Ein Chat baut nur die Mini-ID aus dem Prompt. |
| **Ganzen Plan lesen** | Fachziel, Regeln, Entscheidungen, Ist, eigene ID. Andere Prompts nicht ausführen. |
| **Nur genannte Dateien** | Öffnen und ändern nur die Dateien der Mini-ID. Kein Durchsuchen aller Views. |
| **Benannter Selftest** | Jede Code-ID nennt `php bin/article-properties-<id>-selftest.php`. UI zusätzlich den Guard. |
| **Kein Vorgriff** | Keine Tabelle, Seite, Gruppe oder Vorschlag einer späteren ID. |
| **Eltern-ID** | `AP10`, `AP11`, `AP13`, `AP14`, `AP15`, `AP16`, `AP17` sind fertig, wenn alle Teil-IDs `[x]` sind. Der Chat führt die Teil-ID aus. |

Token: 🟢 Docs/Seed/Guard · 🟡 Service/UI · 🔴 Schema, Import, Vorschlag ohne Buchung

---

## Fachziel (eine Story)

Der Stamm bleibt `dg_calendar_articles`. Gruppen, Merkmale, Werte, Varianten, Pack-Einheiten und Chargen aus AP1–AP9 bleiben.

Danach gilt:

| Rest | Wirkung |
|------|---------|
| Finden | Die Katalogliste sucht und filtert nur Merkmale aktiver Gruppen, und nur wenn das Merkmal suchbar bzw. filterbar ist. |
| Kennung | Klassifikationscode, Zolltarifnummer, Ursprung und Herstellernummer stehen optional am Stamm. |
| Verpackung | Pack-Einheiten dürfen eine Kette bilden. Bestand bleibt die Lagereinheit. |
| Einkauf | Mindestmenge, Lieferzeit und Bestelleinheit stehen an der Einkaufsquelle. |
| Pakete | Logistik, Qualität/Recht und Nachhaltigkeit sind optionale Gruppen, Standard aus. |
| Standards | Eine lokale Datei darf Klassifikation und Merkmale vorschlagen. Übernahme erst nach Bestätigung. |
| Vorschlag | Verpackung, Lagerplatz und Nachbestellung erscheinen als Hinweis. Der Mensch bestätigt. Nichts bucht und nichts bestellt von selbst. |

Eine inaktive Gruppe erscheint weder in Suche, Filter noch Importvorschlag.

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt ausführen.
2. Den **ganzen** Plan lesen. Andere IDs nicht bauen. Den Parent nur lesen, soweit Ist und Entscheidungen D1–D10 es verlangen.
3. Anker bleibt `dg_calendar_articles`. Kein paralleles Artikelprodukt.
4. `track_stock`, Bestand, Bewegungen, Belegstatus und Buchung bleiben Lager und Belegkette.
5. Merkmale, Klassifikation und Vorschläge schreiben keine `dg_stock_movements`.
6. Gruppe aus: Werte bleiben. Suche, Filter, Formular und Import zeigen die Gruppe nicht.
7. Kein Tenant-Hardcode, keine Secrets, keine Plan-Codes in der Endnutzer-UI. Texte kurz und deutsch.
8. UI: Katalog für Seite, Panel, Form, Tabelle, Button. Guard grün.
9. Kein Cloud-Dienst und kein API-Schlüssel für Klassifikation. Die Instanz legt die Datei lokal ab.
10. Reihenfolge innerhalb der Welle. Die nächste Welle startet erst, wenn die genannte Vorgänger-Welle steht.
11. Agent: Commit + PR, **nicht** mergen. Migration erst in der Mini-ID, die sie nennt. Nummer = nächste freie auf `master` (bei AP12 war `183` die letzte).
12. Neue Klasse in `src/autoload.php` eintragen, und nur in der Mini-ID, die die Klasse anlegt.
13. Änderung an Klassifikation, Herstellernummer, Ursprung, Zolltarif, Pack-Kette und Einkaufsfeldern schreibt die bestehende Merkmal-Historie, Art `role` oder ein neuer kurzer Schlüssel. Identischer Wert erzeugt keinen Eintrag.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **Suche** trifft Nummer, Bezeichnung und GTIN wie bisher, plus Werte suchbarer Merkmale aktiver Gruppen. Höchstens 200 Treffer. Darüber den Suchtext verlangen und die Zahl nennen. Nichts still abschneiden. |
| E2 | **Filter** nur für filterbare Merkmale aktiver Gruppen. Ein Filter ohne Wert ändert die Liste nicht. Inaktive Gruppe: Filter fehlt. |
| E3 | **Klassifikation** ist ein optionales Kernfeld am Stamm: System (`gpc`, `unspsc`, `etim`, `eclass`, `schema`, `eigen`), Code, Bezeichnung. Leer bleibt erlaubt. Kein Pflichtfeld. |
| E4 | **Zoll und Herkunft** optional: `hs_code`, `origin_country` (ISO-2), `manufacturer_sku`. Sie ersetzen weder GTIN noch Lieferantennummer. |
| E5 | **Pack-Kette:** eine Pack-Einheit darf genau eine übergeordnete Pack-Einheit desselben Artikels haben. `factor_to_stock` bleibt die Menge in der Lagereinheit. Kreis, fremder Artikel und Faktor ≤ 0 werden abgelehnt. |
| E6 | **Einkaufsquelle** darf `min_order_qty`, `lead_time_days` und `order_unit_code` tragen. Fehlt die Angabe, bleibt die heutige Einkaufsliste bei `min_stock`. |
| E7 | **Neue Gruppen** `logistik`, `qualitaet`, `nachhaltigkeit` sind System-Seeds, Standard **inaktiv**. Kein Zwang zur Aktivierung. |
| E8 | **Import** liest nur eine Datei, die die Instanz hochlädt oder unter dem Instanz-Speicher ablegt. Formate dieser Welle: CSV und JSON. Kein Abruf bei GS1, ETIM, eCl@ss oder UNSPSC. |
| E9 | **Lizenz:** ETIM und eCl@ss dürfen nur importiert werden, wenn die Instanz die Datei selbst besitzt. Das CRM lädt keinen Katalog herunter und speichert keinen Lizenzschlüssel. |
| E10 | **Staging:** Import schreibt zuerst eine Prüfliste. Übernahme nur nach sichtbarer Bestätigung. Bestehender Wert wird nicht still überschrieben; die Zeile bleibt Konflikt, bis der Mensch Übernehmen oder Behalten wählt. |
| E11 | **Vorschlag Verpackung** liest die vorhandene Pack-Kette und den Faktor zur Lagereinheit. Er nennt Pack-Einheit, Anzahl aus dem Faktor und, soweit vorhanden, Gewicht. Maße zählen nur, wenn Länge, Breite und Höhe alle drei da sind. Fehlt eines davon, heißt die Zeile „Maß fehlt“. Pack-Einheiten haben keine eigenen Maße. Kein Karton wird angelegt. |
| E12 | **Vorschlag Lagerplatz** nutzt vorhandene Platzdaten: frei oder belegt, fest oder flexibel, Art Palette/Karton/Einheit, feste Zuordnung. Maße, Höchstgewicht, Temperaturzone und Gefahrstoffzone stehen am Platz nicht. Artikelhinweise zu Maß, Gewicht, Temperatur und Gefahrstoff stehen daneben. Fehlt die Platzangabe zu einem Kriterium, heißt dieses Kriterium „nicht erfasst“ und macht den Platz nicht geeignet. Einlagerung bleibt der bestehende Wareneingang. |
| E13 | **Vorschlag Nachbestellung** behält die heutige Rechnung aus Bestand, `min_stock`, Reservierung und Nachbestellt. Bevorzugte Quelle, Mindestmenge, Lieferzeit und Bestelleinheit kommen dazu, soweit sie gesetzt sind. Leere Mindestmenge lässt die Menge beim Mindestbestand. Die Menge ist ein Vorschlag. Bestellt wird weiter über den bestehenden Link **Nachbestellen** bzw. den Knopf **Bestellen** der Einkaufsliste. |
| E14 | Fehlt eine Grundlage, heißt der Hinweis „Maß fehlt“ bei einem fehlenden Maß und sonst „nicht erfasst“. Er zählt nicht als 0 und nicht als „kein Gefahrstoff“. Er erzeugt keinen scheinbaren Vorschlag. `min_stock` ist ein Kernfeld; der gespeicherte Wert 0 bleibt die heutige Regel „kein Mindestbestand“ und gilt nicht als fehlend. |
| E15 | Jede neue Übersicht hat dieselben Zeilen als Tabelle. Der Hinweis ist nicht der einzige Weg. |
| E16 | Endnutzer-Texte nennen die Sache: „Merkmal suchen“, „Klassifikation“, „Verpackungskette“, „Vorschlag“. Keine Mini-ID und kein Setting-Schlüssel. |

### Status

| ID | Status |
|----|--------|
| AP12 | [x] 2026-12-21 Restplan + Verweis Parent und `TODOS.md` |
| AP13a | [x] 2026-12-21 Katalogsuche über suchbare Merkmale |
| AP13b | [x] 2026-12-21 Katalogfilter über filterbare Merkmale |
| AP13 | [x] 2026-12-21 Suche und Filter |
| AP14a | [x] 2026-12-21 Schema Klassifikation, Zoll, Ursprung, Herstellernummer |
| AP14b | [x] 2026-12-21 Felder am Artikel, optional, Historie |
| AP14 | [x] 2026-12-21 Kennung |
| AP15a | [x] 2026-12-21 Schema Verpackungskette |
| AP15b | [x] 2026-12-21 Kette am Artikel, Umrechnung ohne Buchung |
| AP15 | [x] 2026-12-21 Verpackungskette |
| AP16a | [x] 2026-12-21 Schema Einkauf: Mindestmenge, Lieferzeit, Bestelleinheit |
| AP16b | [x] 2026-12-21 Felder an der Einkaufsquelle |
| AP16 | [x] 2026-12-21 Einkauf |
| AP17a | [x] 2026-12-21 Seed Gruppe Logistik |
| AP17b | [x] 2026-12-21 Seed Gruppe Qualität und Recht |
| AP17c | [x] 2026-12-21 Seed Gruppe Nachhaltigkeit |
| AP17 | [x] 2026-12-21 Optionale Gruppen Logistik, Qualität und Recht, Nachhaltigkeit |
| AP10a | [x] 2026-12-21 Spec Import: Datei, Staging, Lizenzgrenze |
| AP10b | [x] 2026-12-21 Schema Importlauf und Prüfliste |
| AP10c | [x] 2026-12-21 CSV/JSON lesen und Prüfliste füllen |
| AP10d | [x] 2026-12-21 Übernahme nach Bestätigung |
| AP10 | [x] 2026-12-21 Eltern-ID Standards-Import |
| AP11a | [x] 2026-12-21 Spec Vorschläge ohne Buchung |
| AP11b | [x] 2026-12-21 Vorschlag Verpackung |
| AP11c | [x] 2026-12-21 Vorschlag Lagerplatz |
| AP11d | [x] 2026-12-21 Vorschlag Nachbestellung |
| AP11 | [x] 2026-12-21 Eltern-ID Vorschläge |
| AP18 | [x] 2026-12-21 Closeout Docs + Smoke-Checkliste Mensch |

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).
2. **Ganzen** Plan `docs/ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md` lesen. Danach **nur** die genannte Mini-ID.
3. Gate prüfen. Fehlt die genannte Vorgänger-ID auf `master`, diese ID nicht bauen und den fehlenden Stand melden.
4. Nur diese Mini-ID implementieren. Nur die genannten Dateien öffnen.
5. Testen: genannter Selftest und, bei UI, Guard `php bin/ui-form-spacing-selftest.php`.
6. Plan-Statushaken `[x]` setzen. Eltern-ID erst, wenn alle Teil-IDs stehen.
7. Commit, Push, Pull-Request. **Nicht mergen.**

Chat-Vorlage:

```text
Artikel-Eigenschaften AP14a laut docs/ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md. Nur diese Mini-ID.
```

---

## Gate

| ID | Darf starten, wenn auf `master` |
|----|----------------------------------|
| AP13a | AP12 und Parent AP2c |
| AP13b | AP13a |
| AP14a | AP12 |
| AP14b | AP14a und Parent AP7 |
| AP15a | AP12 und Parent AP8 |
| AP15b | AP15a |
| AP16a | AP12 |
| AP16b | AP16a |
| AP17a–c | AP12 und Parent AP4. Untereinander unabhängig |
| AP10a | AP14b |
| AP10b | AP10a |
| AP10c | AP10b |
| AP10d | AP10c |
| AP11a | AP15b, AP16b, Parent AP5, Parent AP9 |
| AP11b | AP11a |
| AP11c | AP11a |
| AP11d | AP11a und AP16b |
| AP18 | AP13b, AP14b, AP15b, AP16b, AP17a–c, AP10, AP11 |

AP17 darf parallel zu AP13–AP16 laufen. AP10 startet erst nach AP14b. AP11 startet erst nach AP15b und AP16b.

---

## Ist (Anker — nicht neu bauen)

| Baustein | Stand bei AP12 | Nutzen für den Rest |
|----------|----------------|---------------------|
| `dg_calendar_articles`, GTIN, `min_stock`, `track_stock` | ✅ | Stamm und Nachbestellgrenze |
| Gruppen, Merkmale, typisierte Werte, Aktivierung | ✅ AP1–AP4 | Suche und Filter lesen `is_searchable` / `is_filterable` |
| Flags `is_searchable` / `is_filterable` | ✅ AP13a Suche · ✅ AP13b Filter | Katalogliste |
| Lager-Hinweise Maße/Gewicht/Gefahr | ✅ AP5 | AP11c liest dieselben Hinweise |
| Anlage-Rolle und Anlagenbuch | ✅ AP6 · AF0–AF10 | diese Serie ändert sie nicht |
| Merkmal-Historie | ✅ AP7 | AP14b und spätere Stammfelder schreiben mit |
| Varianten, Pack-Einheiten, Umrechnung | ✅ AP8, flach | AP15 macht die Kette |
| Chargen, Serien, MHD | ✅ AP9 | AP11 ändert die Lot-Pflicht nicht |
| Einkaufsquellen und Einkaufsliste | ✅ Lager Phase 2–3 | AP16 ergänzt Menge und Lieferzeit; AP11d schlägt die Nachbestellung vor |
| Katalog-Import Kernspalten | ✅ | AP10 ist ein eigener Lauf für Klassifikation und Merkmale |
| Klassifikation, Zoll, Pack-Kette, Standard-Import, Vorschläge | ✅ AP10 · AP11 · AP14 · AP15 | Vorschlag Verpackung, Lagerplatz und Nachbestellung buchen nicht |
| Platzstruktur | ✅ Ort, Halle, Regal, Platz | Art, fest/flexibel und Belegung. Keine Maße, kein Höchstgewicht, keine Temperatur- oder Gefahrstoffzone am Platz |

`ArticleUnitConversion::hint()` darf bis AP15b den Satz zur späteren Disposition behalten. AP15b und AP11 ersetzen den Satz, sobald die Kette bzw. der Vorschlag steht.

---

## Speichermodell (noch keine Migration)

Namen sind Vorgabe. Spalten dürfen in der Schema-ID nur enger werden, wenn der Plan das dort nachzieht.

**`dg_calendar_articles`** — nur ergänzen:

| Feld | Zweck |
|------|--------|
| `class_system` | `VARCHAR(16)` leer oder eines aus E3 |
| `class_code` | `VARCHAR(64)` leer erlaubt |
| `class_label` | `VARCHAR(191)` leer erlaubt |
| `hs_code` | `VARCHAR(16)` leer erlaubt |
| `origin_country` | `CHAR(2)` leer erlaubt |
| `manufacturer_sku` | `VARCHAR(64)` leer erlaubt |

**`dg_article_pack_units`** — nur ergänzen:

| Feld | Zweck |
|------|--------|
| `parent_pack_unit_id` | `INT UNSIGNED` NULL. Leer = hängt direkt an der Lagereinheit |

**`dg_article_purchase_sources`** — nur ergänzen:

| Feld | Zweck |
|------|--------|
| `min_order_qty` | `DECIMAL(18,6)` NULL |
| `lead_time_days` | `INT` NULL |
| `order_unit_code` | `VARCHAR(32)` leer = Lagereinheit |

**`dg_article_standard_imports`** — festgelegt AP10a, Schema AP10b:

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `source_system` | `VARCHAR(16)` leer oder eines aus E3 (`gpc`, `unspsc`, `etim`, `eclass`, `schema`, `eigen`). Leer erlaubt. `eigen` ist erlaubt und keine Pflicht |
| `file_name` | `VARCHAR(191)` ursprünglicher Dateiname, ohne Pfad |
| `status` | `preview`, `applied`, `discarded` |
| `created_at` / `created_by` | Anlage. `created_by` ist die Benutzer-ID |

**`dg_article_standard_import_rows`** — festgelegt AP10a, Schema AP10b:

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `import_id` | Lauf |
| `article_id` | `INT UNSIGNED` NULL. Treffer oder leer |
| `match_key` | `VARCHAR(64)` Nummer oder GTIN aus der Datei |
| `field_key` | `VARCHAR(64)` eines aus `class_system`, `class_code`, `class_label` oder der Merkmal-Code |
| `group_code` | `VARCHAR(64)` leer bei Klassifikation. Bei einem Merkmal der Gruppencode der getroffenen Definition |
| `old_value` / `new_value` | Text der Prüfliste |
| `row_status` | `new`, `same`, `conflict`, `unmatched`, `rejected`, `applied`, `kept` |
| `reject_reason` | `VARCHAR(191)` leer, außer bei `rejected`. Nennt die Spalte oder den Grund |

Kein Löschen eines übernommenen Laufs. Verwerfen nur, solange `status = preview`. Die Regeln dazu stehen unter AP10a.

---

## Mini-IDs

### AP12 — Restplan

Dieser Text. Kein Code. Parent und `TODOS.md` verweisen hierher. AP10 und AP11 bleiben die Eltern-Namen aus dem Parent.

### AP13a — Katalogsuche — **erledigt 2026-12-21**

Dateien: `src/Catalog/ArticlePropertyRepository.php`, `views/settings/tab-calendar-articles.php`, `index.php` nur der Katalog-Zweig, Selftest `bin/article-properties-ap13a-selftest.php`.

- [x] Suchfeld an der Katalogliste. Treffer nach E1.
- [x] Nur aktive Gruppe und `is_searchable = 1`.
- [x] Kein Filter, keine neue Spalte.
- [x] Selftest: inaktive Gruppe liefert keinen Treffer über ihr Merkmal; suchbares Merkmal findet den Artikel.

### AP13b — Katalogfilter — **erledigt 2026-12-21**

Dateien: dieselben Views plus `ArticlePropertyRepository`, Selftest `bin/article-properties-ap13b-selftest.php`. Guard.

- [x] Filter nur für `is_filterable = 1` aktiver Gruppen, nach E2.
- [x] Auswahl, Ja/Nein und Text als einfache Felder. Keine neue Filter-Seite.
- [x] Selftest: Filter einer inaktiven Gruppe fehlt; leerer Filter lässt die Liste.

Wenn AP13a und AP13b `[x]` sind: Eltern-ID **AP13** im Status nachziehen. AP13 hat keinen eigenen Chat. **AP13 ✅** 2026-12-21.

### AP14a — Schema Kennung — **erledigt 2026-12-21**

Dateien: neue Migration, `src/Database/MigrationRunner.php`, Selftest `bin/article-properties-ap14a-selftest.php`.

- [x] Spalten aus dem Speichermodell am Stamm. Kein Backfill. Leer bleibt leer.
- [x] Noch keine Maske.
- [x] Selftest: Spalten da, alter Artikel bleibt ohne Klassifikation gültig.

### AP14b — Kennung am Artikel — **erledigt 2026-12-21**

Dateien: `views/settings/tab-calendar-articles.php`, `src/Calendar/CalendarArticleRepository.php`, `src/Catalog/ArticlePropertyHistoryRepository.php`, ggf. `assets/js/settings-calendar-articles.js`, `src/autoload.php` nur wenn eine neue Klasse entsteht, Selftest `bin/article-properties-ap14b-selftest.php`. Guard.

- [x] Optionale Felder, Texte nach E16.
- [x] Ungültiges System, Land nicht ISO-2 oder zu langer Code: ablehnen, nichts speichern.
- [x] Historie bei Änderung. Gleicher Wert: kein Eintrag.
- [x] Selftest: leere Felder bleiben erlaubt; Änderung steht in der Historie; Bestand unverändert.

Wenn AP14a und AP14b `[x]` sind: Eltern-ID **AP14** nachziehen. **AP14 ✅** 2026-12-21.

### AP15a — Schema Verpackungskette — **erledigt 2026-12-21**

Dateien: neue Migration, `MigrationRunner`, Selftest `bin/article-properties-ap15a-selftest.php`.

- [x] `parent_pack_unit_id` laut Speichermodell. Bestehende Pack-Zeilen bleiben ohne Eltern.
- [x] Noch keine Maske.
- [x] Selftest: Spalte da, alte Zeile ohne Eltern gültig.

### AP15b — Kette am Artikel — **erledigt 2026-12-21**

Dateien: `views/settings/tab-calendar-articles.php`, `src/Catalog/ArticleUnitConversion.php`, Pack-Speichern im bestehenden Artikel-Pfad, Selftest `bin/article-properties-ap15b-selftest.php`. Guard.

- [x] Elternwahl am Artikel. Kreis, fremder Artikel, Faktor ≤ 0 ablehnen.
- [x] Umrechnung weiter ohne Bestandsbuchung. `postsStockMovement()` bleibt `false`.
- [x] Hinweistext darf die Kette nennen. Noch kein Verpackungsvorschlag.
- [x] Selftest: Stück → Karton → Palette rechnet auf die Lagereinheit; Kreis wird abgelehnt; Bestand unverändert.

Wenn AP15a und AP15b `[x]` sind: Eltern-ID **AP15** nachziehen. **AP15 ✅** 2026-12-21.

### AP16a — Schema Einkauf — **erledigt 2026-12-21**

Dateien: neue Migration, `MigrationRunner`, Selftest `bin/article-properties-ap16a-selftest.php`.

- [x] Drei Felder an `dg_article_purchase_sources`. Leer bleibt leer.
- [x] Noch keine Maske. Einkaufsliste unverändert.
- [x] Selftest: Spalten da, alte Quelle ohne Mindestmenge gültig.

### AP16b — Einkaufsfelder — **erledigt 2026-12-21**

Dateien: `src/Inventory/ArticlePurchaseSourceRepository.php`, `views/settings/tab-calendar-articles.php`, Selftest `bin/article-properties-ap16b-selftest.php`. Guard.

- [x] Mindestmenge, Lieferzeit in Tagen, Bestelleinheit. Leer erlaubt.
- [x] Negative Menge oder negative Tage ablehnen.
- [x] Einkaufsliste rechnet in dieser ID noch mit `min_stock`. AP11d liest die neuen Felder.
- [x] Selftest: leere Felder speichern; negative Werte abgelehnt; Bestand unverändert.

Wenn AP16a und AP16b `[x]` sind: Eltern-ID **AP16** nachziehen. **AP16 ✅** 2026-12-21.

### AP17a — Gruppe Logistik — **erledigt 2026-12-21**

Dateien: neue Seed-Migration, `MigrationRunner`, Selftest `bin/article-properties-ap17a-selftest.php`.

- [x] Gruppe `logistik`, Standard inaktiv.
- [x] Wenige Merkmale: Versandgewicht, Sperrgut, zerbrechlich, Kühltransport. Gefahrstoff bleibt in der Gruppe Lagerung, kein zweites Feld.
- [x] Selftest: Gruppe da, inaktiv, kein Artikelwert angelegt.

### AP17b — Gruppe Qualität und Recht — **erledigt 2026-12-21**

Dateien: neue Seed-Migration, `MigrationRunner`, Selftest `bin/article-properties-ap17b-selftest.php`.

- [x] Gruppe `qualitaet`, Standard inaktiv.
- [x] Wenige Merkmale: CE-Hinweis, Norm, Warnhinweis, Sicherheitsdatenblatt als Text oder Ja/Nein. Kein Datei-Upload in dieser ID.
- [x] Selftest: Gruppe da, inaktiv.

### AP17c — Gruppe Nachhaltigkeit — **erledigt 2026-12-21**

Dateien: neue Seed-Migration, `MigrationRunner`, Selftest `bin/article-properties-ap17c-selftest.php`.

- [x] Gruppe `nachhaltigkeit`, Standard inaktiv.
- [x] Wenige Merkmale: Recyclinganteil, Herkunft der Rohstoffe, Entsorgungshinweis.
- [x] Selftest: Gruppe da, inaktiv.

Wenn AP17a, AP17b und AP17c `[x]` sind: Eltern-ID **AP17** nachziehen. **AP17 ✅** 2026-12-21.

### AP10a — Spec Import — **erledigt 2026-12-21**

Dateien: nur dieser Plan, Abschnitt Speichermodell falls eine Spalte enger wird. Kein PHP.

- [x] Datei, Staging, Konfliktregel, Lizenzgrenze E8–E10 festhalten.
- [x] Ein Musterkopf für CSV und JSON in den Plan schreiben: `article_number` oder `gtin`, `class_system`, `class_code`, optional Merkmal-Code und Wert.
- [x] Keine Migration.

Dieser Lauf schlägt Klassifikation und Merkmalwerte vor. Er legt keinen Artikel an, ändert weder Preis, Steuer, Bestand noch Beleg und ersetzt den bestehenden Katalog-Import der Kernspalten nicht. Zolltarifnummer, Ursprung und Herstellernummer bleiben die Maske aus AP14b und sind in dieser Welle keine Importspalten.

#### Datei (E8)

Gelesen wird nur eine Datei, die die Instanz hochlädt oder die bereits unter dem Speicher dieser Instanz liegt. Ein Pfad außerhalb dieses Speichers und jede Adresse `http` oder `https` werden abgelehnt. Formate dieser Welle: CSV und JSON, UTF-8. Andere Endungen, auch die des Katalog-Imports, gehören nicht zu diesem Lauf.

Es gibt keinen Abruf bei GS1, ETIM, eCl@ss, UNSPSC oder einem anderen Katalog und keinen Netzaufruf.

CSV: erste Zeile ist der Kopf. Trenner Komma oder Semikolon. Optionales UTF-8-BOM wird entfernt. Leere Zeilen fallen weg.

JSON: ein Array von Objekten. Dieselben Schlüssel wie der CSV-Kopf. Ein Objekt mit unbekanntem Schlüssel wird abgelehnt, der Schlüssel wird genannt.

#### Musterkopf

Pflicht ist `article_number` oder `gtin`, mindestens eine der beiden Spalten. Die übrigen Spalten sind optional. Eine Zeile darf Klassifikation, ein Merkmal oder beides tragen. Mehrere Merkmale desselben Artikels stehen in mehreren Zeilen.

| Spalte | Inhalt |
|--------|--------|
| `article_number` | Artikelnummer, genau wie am Stamm. Hat Vorrang vor der GTIN |
| `gtin` | GTIN, nur wenn die Nummer leer ist oder zur Gegenprobe |
| `class_system` | leer oder eines aus E3, Großschreibung wird kleingeschrieben |
| `class_code` | Klassifikationscode, höchstens 64 Zeichen |
| `class_label` | Bezeichnung, höchstens 191 Zeichen |
| `group_code` | Gruppencode des Merkmals. Pflicht, sobald derselbe Merkmal-Code in mehr als einer aktiven Gruppe vorkommt |
| `property_code` | Merkmal-Code einer schon vorhandenen Definition |
| `property_value` | Wert in der Schreibweise des Merkmaltyps |

CSV-Kopf:

```csv
article_number,gtin,class_system,class_code,class_label,group_code,property_code,property_value
A-100,4006381333931,gpc,10001234,Getränk,allgemein,material,Glas
```

JSON:

```json
[
  {
    "article_number": "A-100",
    "gtin": "4006381333931",
    "class_system": "gpc",
    "class_code": "10001234",
    "class_label": "Getränk",
    "group_code": "allgemein",
    "property_code": "material",
    "property_value": "Glas"
  }
]
```

Die Beispielwerte sind erfunden. Leere Zelle und fehlender Schlüssel sind kein Vorschlag und leeren den gespeicherten Wert nicht.

#### Zuordnung

- Ist `article_number` gefüllt, gilt die genaue Artikelnummer. Sie ist am Stamm eindeutig.
- Ist die Nummer leer, gilt die GTIN nur, wenn genau ein Artikel diese GTIN trägt. Mehrere Treffer: Zeile `rejected`, der Grund nennt die GTIN.
- Sind Nummer und GTIN gefüllt und zeigen auf verschiedene Artikel, wird die Zeile `rejected`.
- Kein Treffer: `unmatched`, `article_id` leer. Der Lauf legt keinen Artikel an.
- Unbekannte Spalte, ungültiges System, zu langer Code, Wert passt nicht zum Merkmaltyp, unbekannter Merkmal-Code: `rejected`, der Grund nennt die Spalte. Eine neue Merkmal-Definition entsteht dabei nicht.
- Merkmal einer inaktiven Gruppe: `rejected`. Die Gruppe erscheint nicht im Vorschlag, und es entsteht kein Wert.
- `class_code` oder `class_label` ohne System in der Zeile und ohne `source_system` am Lauf: `rejected`.

`source_system` am Lauf ist das gemeinsame System der Datei, wenn alle gefüllten `class_system` gleich sind. Sonst bleibt es leer. Eine Datei darf mehrere Systeme enthalten; dann steht das System in der Zeile.

#### Staging und Konflikt (E10)

Das Lesen schreibt einen Lauf mit `status = preview` und die Prüfliste. Artikel und Merkmalwerte bleiben dabei unverändert.

Je Artikel und Feld entsteht höchstens eine Prüflistzeile:

| Lage | `row_status` |
|------|----------------|
| Stamm leer, Datei hat einen Wert | `new` |
| Stamm und Datei gleich | `same` |
| Stamm hat einen anderen Wert | `conflict`, alt und neu sichtbar |
| kein Artikel | `unmatched` |
| Zeile ungültig | `rejected` |

Ein bestehender Wert wird nicht still überschrieben. Die Konfliktzeile bleibt offen, bis der Mensch **Übernehmen** oder **Behalten** wählt. Ohne Wahl bleibt sie `conflict`.

Übernahme erst nach sichtbarer Bestätigung, und nur für markierte Zeilen. `new` darf nach der Bestätigung `applied` werden. `same`, `unmatched` und `rejected` ändern den Stamm nicht. **Behalten** setzt `kept` und lässt den alten Wert. **Übernehmen** bei Konflikt setzt `applied`, schreibt den neuen Wert und die Merkmal-Historie. Gleicher Wert erzeugt keinen Historieneintrag.

Der Lauf bleibt `preview`, solange eine Konfliktzeile ohne Wahl ist oder eine markierte Übernahme noch aussteht. Er wird `applied`, wenn der Mensch den Lauf abschließt und keine Konfliktzeile mehr offen ist. Nicht markierte Zeilen `new` bleiben dann unübernommen. Verwerfen geht nur bei `preview` und ändert keinen Artikel. Ein übernommener Lauf wird nicht gelöscht.

#### Lizenzgrenze (E9)

ETIM und eCl@ss dürfen nur aus einer Datei kommen, die die Instanz selbst besitzt. Das CRM lädt keinen Katalog herunter, fragt keinen Lizenzschlüssel ab und speichert keinen. Am Einlesen steht ein kurzer Satz: ETIM und eCl@ss nur aus einer eigenen Datei. Eine technische Lizenzprüfung gegen einen fremden Dienst findet nicht statt. Gespeichert wird der Dateiname, kein Schlüssel.

`gpc`, `unspsc`, `schema` und `eigen` folgen derselben Dateiregel: nur die lokale Datei, kein Abruf.

### AP10b — Schema Import — **erledigt 2026-12-21**

Dateien: neue Migration, `MigrationRunner`, Selftest `bin/article-properties-ap10b-selftest.php`.

- [x] Tabellen Lauf und Prüfliste. Noch kein Leser, noch keine Maske.
- [x] Selftest: Tabellen da, kein Artikel geändert.

### AP10c — Datei lesen — **erledigt 2026-12-21**

Dateien: neue Klasse `src/Catalog/ArticleStandardImportService.php`, `src/autoload.php`, Upload im Katalog unter dem bestehenden Import-Bereich oder ein eigener Block „Klassifikation einlesen“, Selftest `bin/article-properties-ap10c-selftest.php`. Guard.

- [x] CSV und JSON nach dem Muster aus AP10a.
- [x] Prüfliste: neu, gleich, Konflikt, ohne Treffer.
- [x] Artikel und Merkmale bleiben unverändert.
- [x] Unbekannte Spalte: Zeile ablehnen und die Spalte nennen.
- [x] Selftest: Konflikt überschreibt nichts; inaktive Gruppe legt kein Merkmal an.

### AP10d — Übernahme — **erledigt 2026-12-21**

Dateien: `ArticleStandardImportService`, dieselbe View, `CalendarArticleRepository`, `ArticlePropertyRepository`, Historie, Selftest `bin/article-properties-ap10d-selftest.php`. Guard.

- [x] Übernehmen nur markierte Zeilen nach Bestätigung.
- [x] Konflikt: Übernehmen oder Behalten. Ohne Wahl bleibt die Zeile offen.
- [x] Historie für geänderte Klassifikation und Merkmale.
- [x] Selftest: Behalten lässt den alten Wert; Übernehmen schreibt Historie; Bestand und Beleg unverändert.

Wenn AP10a–AP10d `[x]` sind: **AP10** `[x]`. **AP10 ✅** 2026-12-21.

### AP11a — Spec Vorschläge — **erledigt 2026-12-21**

Dateien: nur dieser Plan. Kein PHP.

- [x] E11–E14 gegen den gebauten Stand AP5, AP8, AP9, AP15, AP16 und die Einkaufsliste geprüft.
- [x] Abweichung nur hier nachgezogen. Keine neue Tabelle. Die Spec kommt mit dem Ist aus.

Dieser Lauf schreibt die Regeln für die drei Vorschläge. Er baut keinen Service, keine Maske und keine Migration. Nichts bucht Bestand, nichts legt einen Karton an, nichts lagert ein und nichts bestellt.

#### Gebauter Stand, den die Vorschläge lesen

| Baustein | Ist |
|----------|-----|
| Maße und Gewicht | Gruppe `masse_gewicht`: Länge, Breite, Höhe in mm, Nettogewicht in kg. Gelesen über `StockArticlePropertyHints`, nur wenn die Gruppe aktiv ist. |
| Lagerung | Gruppe `lagerung`: Mindest- und Höchsttemperatur, Gefahrstoff, Lagerhinweis. Dieselbe Leseregel. |
| Logistik | Gruppe `logistik`, Standard aus: Versandgewicht, Sperrgut, zerbrechlich, Kühltransport. Gefahrstoff bleibt in der Gruppe Lagerung. |
| Pack-Kette | `dg_article_pack_units`: Code, Bezeichnung, `factor_to_stock`, optional Eltern. Keine eigenen Maße und kein eigenes Gewicht. Umrechnung bucht nicht. |
| Chargen | Flags `track_lot`, `track_serial`, `track_expiry`. Der Vorschlag ändert die Pflicht nicht und legt keine Charge an. |
| Platz | Art `pallet`, `carton` oder `unit`, fest oder flexibel, Belegung, feste Artikelzuordnung. Regal kennt die Zahl der Stellplätze. Keine Maße, kein Höchstgewicht, keine Temperatur- und keine Gefahrstoffzone. |
| Einkauf | Quelle mit optionaler Mindestmenge, Lieferzeit in Tagen und Bestelleinheit. Leer bleibt leer. Die Einkaufsliste rechnet heute mit `min_stock`. |
| Einkaufsliste | Liegt unter Artikel & Leistungen, Liste Einkauf. Spalten Vorschlag und Menge. Knopf **Bestellen** und Link zum Shop. Lager zeigt in der Bestandsliste den Link **Nachbestellen**. |

Eine inaktive Gruppe liefert keinen Wert an den Vorschlag. Der gespeicherte Wert bleibt.

Varianten sind eigene Artikel mit eigenem Bestand. Der Vorschlag gilt für genau einen Artikel und addiert keine Kindbestände.

#### Gemeinsame Regeln

- Nur lesen und anzeigen. `postsStockMovement` der Umrechnung bleibt falsch. Ein neuer Vorschlagsdienst bucht ebenfalls nicht.
- Der Hinweis ist nicht der einzige Weg. Dieselben Zeilen stehen in einer Tabelle.
- Endnutzer-Texte: „Vorschlag“, „Maß fehlt“, „nicht erfasst“, „Verpackungskette“, „Lagerplatz“, „Nachbestellen“. Keine Mini-ID.
- Fehlender Gefahrstoff-Wert heißt „nicht erfasst“. Er heißt nicht „kein Gefahrstoff“ und macht keinen Platz geeignet.
- Fehlende Temperatur heißt „nicht erfasst“. Sie wird nicht als Raumtemperatur gelesen.
- Der bestehende Knopf **Liste aus Bestand aktualisieren** darf den Mengenvorschlag in der Einkaufsliste schreiben. Er bestellt nicht und schreibt keine `dg_stock_movements`.

#### Verpackung (E11)

Je vorhandener Pack-Einheit eine Zeile:

| Angabe | Herkunft |
|--------|----------|
| Pack-Einheit | Bezeichnung und Code der vorhandenen Zeile |
| Anzahl | `factor_to_stock`: 1 Einheit = so viele Lagereinheiten. Liegt eine Lagermenge vor, ist die Anzahl die aufgerundete Menge geteilt durch den Faktor. Ohne Faktor keine Anzahl |
| Kette | Elternbezeichnung, sonst die Lagereinheit |
| Gewicht | Nettogewicht mal Faktor, nur wenn das Nettogewicht erfasst ist. Sonst „nicht erfasst“ |
| Maße | Summe nur, wenn Länge, Breite und Höhe alle da sind. Fehlt eines, „Maß fehlt“. Kein Volumen aus unvollständigen Maßen |

Ohne Pack-Einheit entsteht kein Vorschlag und kein Karton. Die Zeile sagt, dass nur die Lagereinheit da ist.

Versandgewicht aus der Gruppe Logistik darf daneben stehen, wenn die Gruppe aktiv und der Wert gesetzt ist. Es ersetzt das Nettogewicht nicht.

#### Lagerplatz (E12)

Geeignet ist ein aktiver Platz, der frei ist oder fest diesem Artikel gehört, und dessen Art zur Betrachtung passt, soweit die Art gesetzt ist. Maße des Artikels allein machen einen Platz nicht geeignet, weil der Platz keine Gegenmaße trägt. Dieses Kriterium heißt „nicht erfasst“.

Temperatur, Kühlpflicht, Kühltransport und Gefahrstoff stehen als Artikelhinweis, wenn die jeweilige Gruppe aktiv und der Wert gesetzt ist. Am Platz fehlt die Zone. Das Kriterium heißt „nicht erfasst“. Bei Gefahrstoff ohne passende Platzangabe steht der Hinweis. Der Vorschlag lagert nicht ein.

Regalplätze mit Stellplatzzahl 0: die Kapazität heißt „nicht erfasst“.

Der bestehende Wareneingang und die bestehende Platzwahl bleiben die Einlagerung. Der Platz-Check darf den Hinweis zeigen.

#### Nachbestellung (E13)

Die heutige Menge bleibt der Ausgang: Ziel ist Mindestbestand + 1, ohne Mindestbestand 1. Abgezogen werden Reservierung und die Menge mit Status nachbestellt. Ein offener Listeneintrag ist selbst der Vorschlag und wird nicht noch einmal abgezogen. In Auslieferung mindert den Bestand bereits der Lieferschein und wird nicht extra abgezogen.

Bevorzugte Quelle: die markierte Quelle, sonst die erste Quelle des Artikels. Keine Quelle: Menge weiter aus dem Mindestbestand. Mindestmenge, Lieferzeit und Bestelleinheit heißen dann „nicht erfasst“.

Mindestmenge leer: keine Anhebung, Liste bleibt beim Mindestbestand. Mindestmenge größer als die Fehlmenge: Vorschlag wird auf die Mindestmenge angehoben. Eine gespeicherte 0 hebt nicht an und ist nicht „nicht erfasst“.

Bestelleinheit leer: Lagereinheit. Stimmt der Code mit einer Pack-Einheit dieses Artikels überein, wird über den Faktor umgerechnet. Ist der Code gesetzt und unbekannt, steht der Code da und es gibt keine erfundene Umrechnung.

Lieferzeit nur anzeigen. Fehlt sie, „nicht erfasst“. Kein Bestelldatum und kein Liefertermin werden erzwungen.

Bestellt wird weiter über **Nachbestellen** auf der Bestandsliste und über **Bestellen** auf der Einkaufsliste. Der Vorschlag öffnet keine Bestellung.

### AP11b — Vorschlag Verpackung — **erledigt 2026-12-21**

Dateien: neue Klasse `src/Catalog/ArticlePackSuggestion.php`, `src/autoload.php`, Anzeige am Artikel oder im Lager-Platz-Check nur lesend, Selftest `bin/article-properties-ap11b-selftest.php`. Guard.

- [x] Vorschlag nach E11. Fehlendes Maß: „Maß fehlt“.
- [x] Kein Karton, keine Bewegung, kein Beleg.
- [x] Selftest: bekannte Kette ergibt Anzahl; fehlendes Maß ergibt keinen erfundenen Karton; `postsStockMovement` bleibt falsch.

### AP11c — Vorschlag Lagerplatz — **erledigt 2026-12-21**

Dateien: neue Klasse `src/Inventory/StockPlaceSuggestion.php`, `src/autoload.php`, `src/Inventory/StockArticlePropertyHints.php` nur lesen, Anzeige im Platz-Check oder Wareneingang als Hinweis, Selftest `bin/article-properties-ap11c-selftest.php`. Guard.

- [x] Vorschlag nach E12. Einlagerung bleibt der bestehende Weg.
- [x] Gefahrstoff ohne passenden Platz: Hinweis, kein stilles Einlagern.
- [x] Selftest: Vorschlag bucht nicht; ohne Maße bleibt der Hinweis „Maß fehlt“. Ein fehlendes Platzkriterium heißt „nicht erfasst“.

### AP11d — Vorschlag Nachbestellung — **erledigt 2026-12-21**

Dateien: `src/Inventory/PurchaseListService.php`, Einkaufsliste in `views/settings/tab-calendar-articles.php`, Link **Nachbestellen** in `views/modules/lager.php`, Selftest `bin/article-properties-ap11d-selftest.php`. Guard.

- [x] Vorschlagsmenge nach E13. Bestehender Link **Nachbestellen** bleibt der Bestellweg.
- [x] Mindestmenge der Quelle hebt den Vorschlag an, wenn sie größer als die Fehlmenge ist.
- [x] Lieferzeit nur anzeigen. Kein Bestelldatum erzwingen.
- [x] Selftest: Vorschlag legt keine Bestellung und keine Bewegung an; fehlende Quelle lässt die Menge beim Mindestbestand und zeigt Mindestmenge, Lieferzeit und Bestelleinheit als „nicht erfasst“.

Wenn AP11a–AP11d `[x]` sind: **AP11** `[x]`. **AP11 ✅** 2026-12-21.

### AP18 — Closeout — **erledigt 2026-12-21**

Dateien: dieser Plan, `docs/ARTIKEL-EIGENSCHAFTEN-PLAN.md`, `docs/TODOS.md`, `docs/LAGER-WIRTSCHAFT.md` nur die Rest-Zeilen zu Suche, Kette, Import und Vorschlag.

- [x] Haken, Verweise, Smoke-Liste bleibt in diesem Plan.
- [x] Kein Feature-PHP, kein Ausrollen.

Alle Statuszeilen `[x]`. Migrationen `184` bis `190` und die genannten Selftests liegen im Baum. Smoke Mensch bleibt die Liste unten; Abnahme nach dem Hochladen auf Dev `ganz-om.de`.

---

## Smoke Mensch (nach AP18, Dev)

Dev ist `ganz-om.de`. Die Abnahme macht der Mensch nach dem Hochladen. Offline-Selftests ersetzen diese Stichprobe nicht.

1. Gruppe Maße aus: Suche nach Gewicht findet den Artikel nicht über dieses Merkmal.
2. Gruppe Maße an, Merkmal suchbar: die Katalogsuche findet den Artikel.
3. Filter ohne Wert lässt die Liste. Filter einer inaktiven Gruppe fehlt.
4. Klassifikation leer speichern: Artikel bleibt gültig. Code setzen: Historie zeigt alt und neu.
5. Pack-Kette Stück, Karton, Palette: Umrechnung stimmt, Bestand bleibt.
6. Kreis in der Pack-Kette wird abgelehnt.
7. Einkaufsquelle ohne Mindestmenge: Einkaufsliste wie zuvor über Mindestbestand.
8. Neue Gruppen Logistik, Qualität, Nachhaltigkeit sind aus. Einschalten zeigt die Felder, Ausschalten blendet sie aus, Werte bleiben.
9. Importdatei mit Konflikt: Prüfliste zeigt alt und neu. Ohne Bestätigung ändert sich der Artikel nicht.
10. Behalten lässt den alten Wert. Übernehmen schreibt die Historie.
11. Verpackungsvorschlag ohne Maß sagt „Maß fehlt“ und legt keinen Karton an.
12. Lagerplatzvorschlag ändert die Belegung nicht.
13. Nachbestellvorschlag öffnet keine Bestellung. Der Link Nachbestellen bleibt.

---

## Abgrenzung Steuer und Prüfung

| Frage | Antwort in diesem Plan |
|-------|-------------------------|
| Ändert ein Merkmal die Buchführung? | Nein. Steuerart und Preis bleiben Kernfelder. |
| Ist die Klassifikation eine Zollanmeldung? | Nein. Sie ist ein Stammdatum. Die Anmeldung bleibt außerhalb. |
| Bucht der Verpackungsvorschlag Bestand? | Nein. |
| Legt der Lagerplatzvorschlag ein? | Nein. Der Wareneingang bleibt die Buchung. |
| Bestellt der Nachbestellvorschlag? | Nein. Er schlägt eine Menge vor. |
| Darf ein Prüfer die Änderung sehen? | Ja, über die Merkmal-Historie und den Importlauf. |
| Was bei fehlendem Maß oder fehlender Quelle? | „nicht erfasst“ bzw. „Maß fehlt“. Kein stiller Nullwert. |
| Was bei ETIM oder eCl@ss? | Nur eine Datei, die die Instanz besitzt. Kein Download, kein Schlüssel. |

---

## Später, nicht diese Welle

Ein Folgeauftrag darf einen eigenen Plan beginnen für: Datei- und Bildmerkmal, Zahlenbereich, Artikelverweis, Merkmal auf dem Beleg, Shop-Darstellung, PIM-Matrix, mehrere Lagerorte je Artikel, automatische Bestandskonten, Live-Katalogabruf, Stückliste über die bestehende Rezeptur hinaus, Mehrsprachigkeit der Artikeltexte.

Diese Serie endet mit AP18.
