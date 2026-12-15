# Beleg-Massenimport Staging — Mini-ID-Plan

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Ziel: CSV/Excel-Belegimport im laufenden CRM mit **derselben Prüflogik** wie Kontakt-Import (Staging → Review-Listen → erst dann Speichern).  
> Skizze/Auftrag: [`BUCHHALTUNG-BELEG-IMPORT-PLAN.md`](BUCHHALTUNG-BELEG-IMPORT-PLAN.md) · Vorbild Kontakt: [`KONTAKT-IMPORT-SONSTIGES-PLAN.md`](KONTAKT-IMPORT-SONSTIGES-PLAN.md) · [`KONTAKT-IMPORT-VALIDIERUNG-PLAN.md`](KONTAKT-IMPORT-VALIDIERUNG-PLAN.md)  
> Vorhanden (nicht neu bauen): Datei→Entwurf Welle 1 [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md) **BI2–BI7** · OPOS-Parser/Preview **BI8** · DATEV EXTF **BI9**  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md)

Stand: **2026-12-15**

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt **ausführen/implementieren**.
2. Den **ganzen** Plan lesen (Regeln, Entscheidungen, Tabelle, eigener Prompt) — damit der Kontext stimmt. Andere IDs **nicht** bauen.
3. Kein Tenant-Hardcode, keine Secrets in Git, **keine Plan-Codes** (`BM3`, `BI8` …) in Endnutzer-UI.
4. **GoBD:** Import erzeugt höchstens **Entwürfe**. Kein Auto-Buchen, kein Auto-„gesendet“, kein stilles Überschreiben gebuchter Belege.
5. Kontakt nie still anlegen; nur zuordnen oder „später“.
6. Bestehenden **PDF/Scan-Upload** (BI2) und **DATEV-EXTF** (BI9) nicht zerstören — getrennte Wege.
7. Parser/Alias-Logik aus **BI8** wiederverwenden (`VoucherOposCsvParser` / Service), nicht Parallel-Parser erfinden.
8. Reihenfolge: **BM0 → BM1 → … → BM14** (nicht springen).

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **Ort:** unter Buchhaltung → Belege, Panel „Belege aus Tabelle importieren“ (CSV/Excel). Kein zweites Buchhaltungs-Hauptmenü. |
| E2 | **Gelbes Quadrat** am Menüpunkt Belege (wie Kontakt-Import CI7), solange Staging offen / Prüflisten nicht leer. |
| E3 | **Formate Welle 1:** `.csv` und `.xlsx` — Lexoffice/sevDesk-Stil (Aliasse aus BI8a). Kein DATEV-Journal in dieser Serie. |
| E4 | **Ergebnis:** nur Beleg-**Entwürfe** (`createDraft` o. Ä.). Buchung bleibt manueller CRM-Schritt. |
| E5 | **Staging:** Payload als JSON unter `storage/belege-import/staging/` + Session-Zeiger (Vorbild `ContactImportStagingStore`). Session allein ist zu klein. |
| E6 | **Speichern erst wenn Prüflisten leer** (Happy-Path ohne offene Listen speichert automatisch nach Upload — wie Kontakt CV3). |
| E7 | **Offen-Filter Default:** nur klar **offene** Zeilen (BI8). Checkbox „alle Zeilen als Entwurf behandeln“ nur nach ausdrücklicher Nutzeraktion. |
| E8 | **Teilbezahlt / Storno / Draft-Status / Fremdwährung:** Zeile überspringen mit sichtbarem Grund in Skip-Liste — kein stilles Droppen ohne UI. |
| E9 | **Duplikat Belegnummer:** gleiche Nummer + Richtung schon in DB → Konflikt-Liste (zuordnen/überspringen/trotzdem Entwurf) — kein zweites stilles Anlegen. |
| E10 | **Kontakt:** Vorschlag wie BI5; Mehrfachtreffer oder kein Treffer → Kontakt-Review-Liste. Kein Auto-`contact_id`. |
| E11 | **PDF-Anhänge** zu Tabellenzeilen: erst **BM12** (optional ZIP/Dateiname-Match). Welle ohne Anhänge ist gültig. |
| E12 | Vorhandenes BI8-Preview/Commit-UI wird **abgelöst oder umgebaut** auf Staging+Listen — kein zweites paralleles OPOS-Panel dauerhaft. |
| E13 | Produktiv-CSV nie ins Git; nur Fixtures unter `docs/testdata/import-fixtures/belege/`. |

### Status

| ID | Status |
|----|--------|
| BM0 | [x] 2026-12-09 Plan angelegt |
| BM1 | [x] 2026-12-09 Docs-Abgrenzung in `IMPORT-FORMATE.md` |
| BM2 | [x] 2026-12-09 `VoucherTableImportStagingStore` + Selftest |
| BM3 | [x] 2026-12-09 `VoucherTableImportService` → Staging (kein Entwurf) |
| BM4 | [x] 2026-12-09 UI „Belege aus Tabelle“ + Staging-Summary |
| BM5 | [x] 2026-12-09 Pflichtlücken-Prüfliste + Selftest |
| BM6 | [x] 2026-12-09 Belegnummer-Konflikt-Prüfliste + Selftest |
| BM7 | [x] 2026-12-15 Kontakt-Prüfliste + Selftest |
| BM8 | [x] 2026-12-15 Übersprungen-Liste + Selftest |
| BM9 | [x] 2026-12-15 `tryPersistIfReady` Entwürfe + Selftest |
| BM10 | [x] 2026-12-15 Menü-Attention + Summary + Selftest |
| BM11 | [x] 2026-12-15 Mix-Fixture + Offline-Selftest-Suite |
| BM12 | [x] 2026-12-15 Optionale Anhänge per Belegnummer (ZIP/Dateien → Staging → Entwurf) |
| BM13 | [x] 2026-12-15 Docs-Closeout IMPORT-FORMATE / IMPORT-BELEGE-TODO / Skizze / buchhaltung-todo §6 |
| BM14 | [x] 2026-12-15 Closeout TODOS + Dev-Smoke-Notiz Mensch · Offline-Suite BM2–BM12 grün |

---

## Prompt-Aufbau (verbindlich)

Jeder Prompt ist eine **nummerierte Schrittliste**.

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).
2. **Ganzen** Plan `docs/BELEG-MASSENIMPORT-REST-PLAN.md` lesen (Regeln, Entscheidungen, Tabelle, Prompt dieser ID). Danach **nur** die genannte Mini-ID ausführen — keine anderen IDs implementieren.
3. Nur diese Mini-ID implementieren (konkrete Lieferobjekte im Prompt).
4. Testen (Selftest und/oder Smoke laut Ziel).
5. Dokumentation pflegen (Plan-Statushaken `[x]` + nötige Docs).
6. Commit, Push, Pull-Request. **Nicht mergen.**

---

## Mini-IDs — Tabelle (ID · Ziel · Prompt)

| ID | Ziel (ausführlich, konkret) | Prompt |
|----|------------------------------|--------|
| **BM0** | Dieser Plan existiert; `TODOS.md` und die Skizze `BUCHHALTUNG-BELEG-IMPORT-PLAN.md` verweisen darauf. Kein PHP, keine UI. | unten |
| **BM1** | Kurzer Abgrenzungsabschnitt in diesem Plan (oder `IMPORT-FORMATE.md`): BI2 = Scan/PDF-Dateien; BM* = Tabellen-CSV/Excel mit Staging; BI9 = DATEV-Buchungsstapel. Eine Tabelle „welcher Weg wann“. Nur Docs. | unten |
| **BM2** | Neue Klasse analog `ContactImportStagingStore`: z. B. `VoucherTableImportStagingStore` — speichert/lädt/löscht Staging-JSON unter `storage/belege-import/staging/`, Session hält nur Dateinamen-Zeiger. Selftest ohne DB: store → load → clear. **Kein** Parser, keine UI. | unten |
| **BM3** | Service-Kern (ohne Persist der Entwürfe): Upload CSV/xlsx einlesen → `VoucherOposCsvParser` (wiederverwenden) → Staging-Struktur mit Zeilen, `gaps[]`, `skip_reason`, Duplikat-Hinweisen, Kontakt-Vorschlagsfeldern. Schreibt **nur** Staging-Store, **kein** `createDraft`. Selftest mit Fixture-CSV. | unten |
| **BM4** | UI-Einstieg auf Belege-Seite: Formular „Tabelle importieren“ (`.dg-form`, Datei `.csv`/`.xlsx`, Submit in `.dg-form-actions`). Nach Upload: Summary „X Zeilen in Prüfung / Y übersprungen“. Altes BI8-Ein-Klick-Commit ohne Listen **entfernen oder hinter Staging legen** (E12). Keine Review-Listen-Details noch (BM5+). | unten |
| **BM5** | Review-Liste **Pflichtlücken**: Zeilen ohne Belegnummer / Datum / Betrag / Belegart — Tabelle mit Katalog-UI; Aktionen: Felder nachtragen (Inline oder „Öffnen“) / Zeile überspringen. Speichern der Korrektur zurück ins Staging. Selftest. | unten |
| **BM6** | Review-Liste **Belegnummer-Konflikt**: Nummer+Richtung schon in DB oder doppelt in Datei. Aktionen: überspringen / trotzdem neuen Entwurf / bestehende Nummer ändern (Remap in Staging). Kein stilles Duplikat. Selftest. | unten |
| **BM7** | Review-Liste **Kontakt**: kein Treffer, Mehrfachtreffer, oder nur Textname. Aktionen: Kontakt aus Suche wählen / später (ohne `contact_id`) / Zeile überspringen. Nutzt bestehende Match-Logik (BI5), setzt `contact_id` erst nach Wahl in Staging. Selftest. | unten |
| **BM8** | Review-/Info-Liste **Übersprungen**: Teilbezahlt, Storno, Draft, Fremdwährung, unklare Belegart — sichtbar mit Grund; optional „doch als Entwurf“ nur wo fachlich erlaubt (sonst nur Hinweis). Selftest. | unten |
| **BM9** | **Persistenz:** `tryPersistIfReady` — wenn Lücken-, Konflikt- und Kontakt-Listen leer (bzw. erledigt): Entwürfe anlegen, Staging löschen, Flash mit Anzahl. Happy-Path ohne offene Listen: nach BM3/BM4 direkt persistieren. Gebuchte Belege nie überschreiben. Selftest mit Temp-DB oder Dev-Smoke-Skript. | unten |
| **BM10** | **Gelbes Quadrat** am Menü Belege solange Staging-Datei existiert / offene Attention (Vorbild `ContactImportSonstigesNumbers::hasOpenImportAttention` + `MenuRegistry`). Kurztext/Summary auf Belege-Seite wenn Staging offen. Keine Plan-Codes in Labels. | unten |
| **BM11** | Fixtures + Offline-Selftest-Suite: mind. 1 CSV mit Mix (ok / Lücke / Duplikat-Nr. / Skip-Status / Kontakt-Hint). `bin/beleg-massenimport-bm11-selftest.php` grün. README-Zeile unter `docs/testdata/import-fixtures/belege/`. | unten |
| **BM12** | Optional Anhänge: ZIP oder Ordner-Upload; Dateiname enthält Belegnummer → Anhang am späteren Entwurf. Kein Match → Staging-Hinweis. Wenn zu groß: nur Spec+Stub und Status „zurückgestellt“ — dann in BM12-Notiz begründen. | unten |
| **BM13** | Docs-Closeout: `IMPORT-FORMATE.md`, `IMPORT-BELEGE-TODO.md`, Skizze, `buchhaltung-todo.html` §6 auf BM* zeigen; BI8-Weg als „Parser bleibt, UX = BM*“ vermerken. Kein Feature-PHP außer Doc-Fixes. | unten |
| **BM14** | Closeout: alle erledigten IDs `[x]`; `TODOS.md` Priorität/Backlog; Dev-Smoke-Notiz Mensch auf `ganz-om.de` (Upload Fixture → Listen → Speichern → Entwürfe sichtbar). PR ohne Merge. | unten |

---

## Prompts (nummeriert — 1:1 kopieren)

### BM0

```
Mini-ID BM0 laut docs/BELEG-MASSENIMPORT-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/BELEG-MASSENIMPORT-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur BM0 ausführen — keine anderen Mini-IDs implementieren.
3. Nur BM0: Verweise in docs/TODOS.md und docs/BUCHHALTUNG-BELEG-IMPORT-PLAN.md auf diesen Plan prüfen/nachziehen. Status BM0 [x]. Kein PHP.
4. Test: Links stimmen, Skizze sagt „Umsetzung = dieser Plan“.
5. Dokumentation: Status BM0 [x] im Plan.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Der Beleg-Massenimport-mit-Staging ist als Mini-ID-Serie BM* in TODOS und Skizze verankert, ohne Codeänderung.
```

### BM1

```
Mini-ID BM1 laut docs/BELEG-MASSENIMPORT-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/BELEG-MASSENIMPORT-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur BM1 ausführen — keine anderen Mini-IDs implementieren.
3. Nur BM1: In docs/IMPORT-FORMATE.md (und kurz in diesem Plan falls nötig) eine klare Abgrenzungstabelle:
   - BI2/PDF-Scan-Upload = Dateien zu leeren/OCR-Entwürfen
   - BM* = CSV/Excel-Tabelle mit Staging und Review-Listen
   - BI9 = DATEV EXTF Buchungsstapel (eigener Weg)
   Kein PHP.
4. Test: Formulierungen widersprechen sich nicht mit BELEGE-IMPORT-REST-PLAN.md.
5. Dokumentation: Plan-Status BM1 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Jeder Agent weiß schriftlich, welchen Import-Weg er bauen darf und welchen nicht.
```

### BM2

```
Mini-ID BM2 laut docs/BELEG-MASSENIMPORT-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/BELEG-MASSENIMPORT-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur BM2 ausführen — keine anderen Mini-IDs implementieren.
3. Nur BM2 implementieren:
   - Neue PHP-Klasse VoucherTableImportStagingStore (Name darf leicht abweichen, aber Rolle klar): store/load/clear unter storage/belege-import/staging/.
   - Session speichert nur Zeiger/Dateiname, nicht die ganze Staging-Payload.
   - Offline-Selftest bin/beleg-massenimport-bm2-selftest.php: store → load → clear.
   - Kein CSV-Parser, keine UI, kein createDraft.
4. Test: Selftest muss grün laufen.
5. Dokumentation: Plan-Status BM2 [x] + kurze Notiz Klassenname/Pfad.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Beleg-Tabellenimport kann große Review-Payloads dauerhaft in storage halten wie der Kontakt-Import.
```

### BM3

```
Mini-ID BM3 laut docs/BELEG-MASSENIMPORT-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/BELEG-MASSENIMPORT-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur BM3 ausführen — keine anderen Mini-IDs implementieren.
3. Nur BM3 implementieren:
   - Service: CSV/xlsx-Upload → VoucherOposCsvParser wiederverwenden → Staging-Array bauen (Zeilen, gaps, skips, Duplikat-Hinweise, Kontakt-Hint-Felder).
   - Ergebnis nur in VoucherTableImportStagingStore schreiben.
   - Verboten: createDraft / Journal / Kontakt anlegen.
   - Selftest mit Fixture oder Temp-CSV.
4. Test: Selftest grün; Staging-Datei entsteht; DB-Belege unverändert.
5. Dokumentation: Plan-Status BM3 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Ein Tabellen-Upload landet geprüft im Staging, ohne sofort Belege in der Datenbank anzulegen.
```

### BM4

```
Mini-ID BM4 laut docs/BELEG-MASSENIMPORT-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/BELEG-MASSENIMPORT-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur BM4 ausführen — keine anderen Mini-IDs implementieren.
3. Nur BM4 implementieren:
   - Auf views/modules/buchhaltung-belege.php (oder Partial): Formular Tabelle importieren (.dg-form, csv/xlsx, Submit in .dg-form-actions).
   - Nach Upload: Kurz-Summary aus Staging (Anzahl Kandidaten / übersprungen / offene Prüfungen).
   - Altes BI8-Direkt-Commit ohne Review-Listen entfernen oder auf Staging-Weg umbiegen (Entscheidung E12).
   - UI-Katalog beachten; keine Plan-Codes in Labels.
   - Noch keine Detail-Listen BM5–BM8 (Platzhalter-Text „Prüflisten folgen“ erlaubt).
4. Test: Guard php bin/ui-form-spacing-selftest.php grün; manuell oder Smoke: Upload erzeugt Staging-Summary.
5. Dokumentation: Plan-Status BM4 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Nutzer kann unter Belege eine CSV/Excel-Datei hochladen und sieht, dass Prüfung läuft — ohne sofortige Massen-Entwürfe.
```

### BM5

```
Mini-ID BM5 laut docs/BELEG-MASSENIMPORT-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/BELEG-MASSENIMPORT-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur BM5 ausführen — keine anderen Mini-IDs implementieren.
3. Nur BM5 implementieren:
   - Partial/Liste Pflichtlücken (Belegnummer, Datum, Betrag, Belegart).
   - Aktionen: korrigieren in Staging speichern / Zeile überspringen.
   - Katalog-UI (Tabelle, Buttons .dg-button).
   - Selftest: Staging mit Lücke → nach Korrektur Lücke weg.
4. Test: Selftest grün.
5. Dokumentation: Plan-Status BM5 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Fehlende Pflichtfelder aus der Tabelle werden in einer Prüfliste nachgezogen, bevor Entwürfe entstehen.
```

### BM6

```
Mini-ID BM6 laut docs/BELEG-MASSENIMPORT-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/BELEG-MASSENIMPORT-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur BM6 ausführen — keine anderen Mini-IDs implementieren.
3. Nur BM6 implementieren:
   - Prüfliste Belegnummer-Konflikt (DB oder doppelte Zeile in Datei).
   - Aktionen: überspringen / Nummer in Staging ändern / bewusst trotzdem Entwurf (Flag, später BM9).
   - Kein stilles zweites Anlegen gleicher Nummer.
   - Selftest.
4. Test: Selftest grün.
5. Dokumentation: Plan-Status BM6 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Doppelte Belegnummern werden sichtbar entschieden, nicht still verdoppelt.
```

### BM7

```
Mini-ID BM7 laut docs/BELEG-MASSENIMPORT-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/BELEG-MASSENIMPORT-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur BM7 ausführen — keine anderen Mini-IDs implementieren.
3. Nur BM7 implementieren:
   - Prüfliste Kontakt (kein Treffer / mehrere Treffer / nur Name).
   - Kontakt wählen über bestehende Suche/Match (BI5-Logik), oder „später“, oder überspringen.
   - contact_id nur nach Wahl in Staging; nie Auto-Create Kontakt.
   - Selftest.
4. Test: Selftest grün.
5. Dokumentation: Plan-Status BM7 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Jede Tabellenzeile hat vor dem Speichern eine bewusste Kontakt-Entscheidung oder „später“.
```

### BM8

```
Mini-ID BM8 laut docs/BELEG-MASSENIMPORT-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/BELEG-MASSENIMPORT-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur BM8 ausführen — keine anderen Mini-IDs implementieren.
3. Nur BM8 implementieren:
   - Sichtbare Liste übersprungener Zeilen mit Grund (Teilzahlung, Storno, Entwurf-Status, Fremdwährung, unklare Belegart).
   - Wo fachlich verboten: nur Hinweis, kein „doch importieren“.
   - Selftest mit Fixture-Zeilen je Skip-Grund.
4. Test: Selftest grün.
5. Dokumentation: Plan-Status BM8 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Übersprungene Zeilen sind nachvollziehbar — nichts verschwindet still.
```

### BM9

```
Mini-ID BM9 laut docs/BELEG-MASSENIMPORT-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/BELEG-MASSENIMPORT-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur BM9 ausführen — keine anderen Mini-IDs implementieren.
3. Nur BM9 implementieren:
   - tryPersistIfReady: wenn keine offenen Pflicht-/Konflikt-/Kontakt-Listen → createDraft je freigegebener Zeile.
   - Staging danach clear; Erfolgsmeldung mit Anzahl.
   - Happy-Path: Upload ohne offene Listen speichert automatisch (wie Kontakt-Import).
   - Nie gebuchte Belege überschreiben; nie Journal buchen.
   - Selftest oder Smoke-Skript mit Cleanup.
4. Test: Selftest/Smoke grün; Entwürfe is_draft; Staging weg.
5. Dokumentation: Plan-Status BM9 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Erst nach leeren Prüflisten entstehen Beleg-Entwürfe; Happy-Path ohne Listen speichert sofort.
```

### BM10

```
Mini-ID BM10 laut docs/BELEG-MASSENIMPORT-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/BELEG-MASSENIMPORT-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur BM10 ausführen — keine anderen Mini-IDs implementieren.
3. Nur BM10 implementieren:
   - hasOpenImportAttention für Beleg-Tabellen-Staging.
   - MenuRegistry: gelbes Quadrat am Belege-Menüpunkt wenn Attention.
   - Auf Belege-Seite Summary wenn Staging offen (Anzahl offener Prüfpunkte).
   - Keine Plan-Codes in UI-Texten.
4. Test: Selftest oder kurzer Unit-Check Attention true/false; UI-Guard grün.
5. Dokumentation: Plan-Status BM10 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Offener Tabellen-Import ist im Menü am gelben Quadrat erkennbar, bis Speichern oder Abbruch.
```

### BM11

```
Mini-ID BM11 laut docs/BELEG-MASSENIMPORT-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/BELEG-MASSENIMPORT-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur BM11 ausführen — keine anderen Mini-IDs implementieren.
3. Nur BM11: Fixture-CSV mit Mix (ok, Lücke, Duplikat, Skip, Kontakt-Hint) unter docs/testdata/import-fixtures/belege/; Selftest-Suite bin/beleg-massenimport-bm11-selftest.php; README-Zeile. Keine Produktivdaten.
4. Test: Selftest grün.
5. Dokumentation: Plan-Status BM11 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Ein Offline-Selftest beweist Parser→Staging→Listen-Logik an einer festen Fixture.
```

### BM12

```
Mini-ID BM12 laut docs/BELEG-MASSENIMPORT-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/BELEG-MASSENIMPORT-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur BM12 ausführen — keine anderen Mini-IDs implementieren.
3. Nur BM12: Optional Anhänge (ZIP/Dateien) per Belegnummer an Staging-Zeile/Entwurf koppeln — ODER wenn Scope zu groß: Spec+Notiz „zurückgestellt“ und Status [x] mit Begründung ohne Halb-Feature.
4. Test: wenn gebaut Selftest; wenn zurückgestellt: Notiz im Plan reicht als Abnahme.
5. Dokumentation: Plan-Status BM12 [x] + Ergebnis (gebaut oder zurückgestellt).
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Entweder Anhänge sind gekoppelt, oder bewusst dokumentiert zurückgestellt — kein unfertiges Halb-UI.
```

### BM13

```
Mini-ID BM13 laut docs/BELEG-MASSENIMPORT-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/BELEG-MASSENIMPORT-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur BM13 ausführen — keine anderen Mini-IDs implementieren.
3. Nur BM13: Docs pflegen — IMPORT-FORMATE.md, IMPORT-BELEGE-TODO.md, BUCHHALTUNG-BELEG-IMPORT-PLAN.md, buchhaltung-todo.html §6 zeigen auf BM*. BI8 = Parser bleibt, UX = BM*. Kein Feature-PHP.
4. Test: Links und Statusformulierungen stimmen.
5. Dokumentation: Plan-Status BM13 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Alle Import-Docs nennen denselben Staging-Weg BM* als Soll für Tabellen-Belege.
```

### BM14

```
Mini-ID BM14 laut docs/BELEG-MASSENIMPORT-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/BELEG-MASSENIMPORT-REST-PLAN.md lesen (Regeln, Entscheidungen, Tabelle, diesen Prompt). Danach nur BM14 ausführen — keine anderen Mini-IDs implementieren.
3. Nur BM14: Closeout — Statushaken aller erledigten IDs; TODOS.md aktualisieren; Smoke-Notiz Mensch auf ganz-om.de (Fixture-Upload → Prüflisten → Speichern → Entwürfe). Kein neues Feature. Keine Secrets.
4. Test: Smoke-Checkliste in der Notiz abgehakt.
5. Dokumentation: Plan-Status BM14 [x] + Smoke-Notiz.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Serie BM* ist nachweislich auf Dev durchgelaufen und in TODOS als erledigt/teilweise geführt.
```

---

## Abgrenzung (Kurz)

**Kanonsich ausführlich:** [`IMPORT-FORMATE.md`](IMPORT-FORMATE.md) → Abschnitt „Belege im laufenden CRM — welcher Weg wann“.

| Weg | Eingabe | Ergebnis | Plan |
|-----|---------|----------|------|
| Datei-Upload Scan/PDF/XML | Dateien/ZIP | Entwürfe + OCR/XML-Vorschläge | BI2–BI7 |
| **Tabellen-Massenimport** | CSV/xlsx | Staging → Review → Entwürfe | **BM\*** (dieser Plan) |
| DATEV EXTF | Buchungsstapel | Preview → manuelle Buchungsübernahme | BI9 |
| Kontakt-Massenimport | CSV/xlsx | Staging → Review → Kontakte | CI*/CV* |

BI8 = Parser/Aliasse (wiederverwenden); UX für Tabellen = **BM\*** — nicht parallel neu bauen.

---

## Verweise Code (Ist, vor BM*)

| Datei | Rolle |
|-------|--------|
| `src/Accounting/VoucherTableImportStagingStore.php` | **BM2 ✅** Staging JSON unter `storage/belege-import/staging/` · Session-Key `dg_voucher_table_import` · Selftest `bin/beleg-massenimport-bm2-selftest.php` · **BM12 ✅** `storage/belege-import/attachments/` pro Token, Clear mit Staging |
| `src/Accounting/VoucherTableImportService.php` | **BM3 ✅** CSV/xlsx → Parser → Staging (`stageFromFile`) · Datei-Duplikate · Selftest `bin/beleg-massenimport-bm3-selftest.php` · **BM9 ✅** `tryPersistIfReady` / `persistStaging` → `createDraft` · Selftest `bin/beleg-massenimport-bm9-selftest.php` · **BM12 ✅** `stageAttachmentsFromFiles` / Upload · Match Dateiname↔Belegnummer · Persist `attachFromPath` · Selftest `bin/beleg-massenimport-bm12-selftest.php` |
| `src/Accounting/VoucherOposCsvParser.php` | Alias-/Offen-Parser (wiederverwenden) |
| `src/Accounting/VoucherOposCsvImportService.php` | Parser-Enrichment bleibt; UI-Direkt-Commit abgelöst · `databaseReady()` für Offline-Enrichment |
| `src/Contact/ContactImportStagingStore.php` | Vorbild Storage-Staging |
| `src/Contact/ContactImportSonstigesNumbers.php` | Vorbild Attention + Persist-Ready |
| `views/partials/belege-table-import.php` | **BM4 ✅** Formular + Staging-Summary · **BM12 ✅** optional Anhänge-Formular · Selftest `bin/beleg-massenimport-bm4-selftest.php` / `bm12` |
| `views/partials/belege-table-import-gaps.php` | **BM5 ✅** Prüfliste Pflichtlücken · Service `gapReviewRows` / `applyGapActions` · Selftest `bin/beleg-massenimport-bm5-selftest.php` |
| `views/partials/belege-table-import-conflicts.php` | **BM6 ✅** Prüfliste Belegnummer-Konflikt · Service `numberConflictReviewRows` / `applyNumberConflictActions` · Selftest `bin/beleg-massenimport-bm6-selftest.php` |
| `views/partials/belege-table-import-contacts.php` | **BM7 ✅** Prüfliste Kontakt · Service `contactReviewRows` / `applyContactActions` · Selftest `bin/beleg-massenimport-bm7-selftest.php` |
| `views/partials/belege-table-import-skipped.php` | **BM8 ✅** Übersprungen-Liste · Service `skippedReviewRows` / `applySkippedActions` · Selftest `bin/beleg-massenimport-bm8-selftest.php` |
| `views/partials/belege-opos-csv-import.php` | Alias → `belege-table-import` (E12) |
| `views/partials/contact-import-sonstiges-*.php` | Vorbild Review-Partials |
| `src/Menu/MenuRegistry.php` | **BM10 ✅** gelbes Quadrat Belege bei `VoucherTableImportService::hasOpenImportAttention` · Selftest `bin/beleg-massenimport-bm10-selftest.php` |
| `src/Accounting/VoucherTableImportService.php` | **BM10 ✅** `hasOpenImportAttention` / `openImportAttentionSummary` |
| `docs/testdata/import-fixtures/belege/massenimport-mix.csv` | **BM11 ✅** Mix ok/Lücke/Duplikat/Skip/Kontakt-Hint · Selftest `bin/beleg-massenimport-bm11-selftest.php` · README-Abschnitt D2 |

---

## BM14 — Closeout & Dev-Smoke-Notiz

**Serie BM0–BM14 ✅** (2026-12-15). Kein neues Feature-PHP in BM14.

### Offline-Nachweis (Agent)

| Check | Ergebnis |
|-------|----------|
| `php bin/beleg-massenimport-bm2-selftest.php` … `bm12` | [x] 2026-12-15 alle **PASS** |
| Fixture `docs/testdata/import-fixtures/belege/massenimport-mix.csv` | [x] in BM11-Suite |
| Statushaken BM0–BM14 im Plan | [x] |
| `TODOS.md` Priorität/Backlog auf **BM0–BM14 ✅** | [x] |

### Dev-Smoke Mensch — Dev-Instanz (nach Freigabe und Sync)

Voraussetzung: freigegebener Stand auf der Dev-Instanz (Code-Kern → Sync laut `AGENTS.md`). Fixture: `docs/testdata/import-fixtures/belege/massenimport-mix.csv`.

1. [ ] **Upload:** Buchhaltung → Belege → „Belege aus Tabelle importieren“ → Mix-CSV hochladen.
2. [ ] **Summary / Attention:** Staging-Summary sichtbar; Menü Belege zeigt gelbes Quadrat (kein Plan-Code in Labels).
3. [ ] **Prüflisten:** Pflichtlücken / Belegnummer-Konflikt / Kontakt / Übersprungen — je nach Mix-Zeilen bedienen (korrigieren, überspringen, später, Kontakt wählen).
4. [ ] **Speichern:** Wenn Listen leer → Entwürfe anlegen; Flash mit Anzahl; Staging weg; gelbes Quadrat aus.
5. [ ] **Entwürfe:** Unter Belege (Filter Entwürfe) neue Entwürfe sichtbar; **keine** Auto-Buchung, keine gebuchten Belege überschrieben.
6. [ ] Optional Anhänge: ZIP/Datei mit Belegnummer im Namen → Anhang am Entwurf (BM12).

**Ergebnis Mensch:** _offen — nach manuellem Lauf kurz hier abhaken und Datum notieren._

---

## Start für Agent / Qwen

**Serie BM* geschlossen (BM0–BM14 ✅).** Nächster Block laut `TODOS.md` (nicht BM*).  
Weitere Beleg-Arbeit nur nach neuem Auftrag (kein BM15 in diesem Plan).
