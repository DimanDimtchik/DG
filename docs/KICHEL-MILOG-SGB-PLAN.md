# Kichel — MiLoG + SGB (Rechtskorpus-Erweiterung, tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> Basis: [`KICHEL-RAG-TRAINING-PLAN.md`](KICHEL-RAG-TRAINING-PLAN.md) (KR/KL ✅) · Technik Import: `KichelGiiImporter` / `KichelStatuteIndex` / KL4-Updater  
> Lohn-Produkt (Berechnung/Meldung): [`LOHNABRECHNUNG-ERWEITERUNG.md`](LOHNABRECHNUNG-ERWEITERUNG.md) — **nicht** Gegenstand dieses Plans  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md)

Stand: **2026-12-03** · Dev: **`ganz-om.de`** · Branch-Empfehlung: `DG/kichel-milog-sgb-…`  
**Welle 1 MS0–MS7 ✅** — weitere Mini-IDs nur nach Auftrag (keine Tarifverträge · kein KT/KP).

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **1 ID = 1 Chat** | Nur die freigegebene Mini-ID |
| **Kein Explorer** | Nur Datei(en) / Checkliste der Mini-ID |
| **Pipeline wiederverwenden** | GII → JSONL → Statute-Index → Retriever → Qwen `phrase` — **kein** Parallelweg |
| **Kein Tenant im Kern** | Keine Kundenfirma/Personen in `src/` / Defaults |
| **Keine Tarifverträge** | Kein BMAS-/WSI-Volltext, keine Branchen-Tarife (Urheberrecht / keine Open-Data-Volltexte) |
| **Keine „auswendig“-Beitragssätze** | Aktuelle %-Sätze / Bemessungsgrenzen **nicht** als feste Produktwahrheit hardcoden — Normtext + CRM-Hinweis |
| **Endnutzer** | Keine Plan-Codes (`MS2b` …) in UI-Texten |

**Chat-Prompt:**

```text
Nur Mini-ID MS2a laut docs/KICHEL-MILOG-SGB-PLAN.md.
Nur genannte Datei(en)/Checkliste. Kein Refactor. Keine Tarifverträge. Kein KT/KP.
```

---

## Token-Stufen

| Symbol | Wann |
|--------|------|
| 🟢 | Doc, Spec, Whitelist-Eintrag, Guard |
| 🟡 | Code + Selftest (Fixtures offline) |
| 🔴 | Dev-Import / Super-Kichel-Smoke auf `ganz-om.de` |

---

## Fachziel

Nach **KL0–5** (AO/UStG/EStG/HGB + BFH-Pilot) fehlen Mindestlohn- und Sozialversicherungs-Normen im Index. Super-Kichel soll zu **MiLoG / aktuellem Mindestlohnbetrag / SGB-Rahmen** Quellen aus **unserem GII-Index** liefern — Qwen formuliert nur aus Fakten.

| Thema | Quelle (GII) | Rolle |
|-------|--------------|--------|
| **Mindestlohn-Rahmen** | `milog` — MiLoG | Pflicht, Unabdingbarkeit, Dokumentation, Kontrolle |
| **Mindestlohn-Betrag** | aktuell `milov5` — MiLoV5 | Euro/Stunde (Verordnung; **Slug wechselt** bei neuer Anpassung) |
| **SV gemeinsame Vorschriften** | `sgb_4` — SGB IV | Melde-/Beitragsrahmen, gemeinsames Recht |
| **KV-Gesetz** | `sgb_5` — SGB V | Krankenkasse / gesetzliche KV (Normtext, groß) |

**Ist Dev (2026-12-03, nach MS6):** `storage/kichel/gii/` hat AO/UStG/EStG/HGB **plus** MiLoG/MiLoV5/SGB4/SGB5 (Chunk-Zahlen → MS6).

---

## Nicht in diesem Plan

| Thema | Warum |
|-------|--------|
| Tarifverträge aller Branchen | Keine freie Volltext-DB; Urheberrecht → eigener Track, falls je |
| SGB III / VI / VII / XI, AAG, DEÜV, BVV, … | Später, eigene Mini-IDs nach MS-Welle 1 |
| BSG-Urteile (RII) | KL5 = BFH; Sozialgerichtsbarkeit = separates Gate |
| Lohn-Berechnung, ITSG, Beitragssatz-% live | PHP/Lohn-Modul / Portale — nicht RAG-Wahrheit |
| Fine-Tuning / Gesetzestraining (KT/KP) | weiter gesperrt |
| Intent-LLM (KI1–3) | weiter geparkt |

---

## Parent-Übersicht

| ID | Inhalt | Stufe | Status |
|----|--------|-------|--------|
| **MS0** | Plan + TODOS-Haken (diese Datei) | 🟢 | [x] 2026-12-03 |
| **MS1** | Quellenentscheid: Slugs, MiLoV-Wechsel, Abgrenzung Beitragssätze/Tarife | 🟢 | [x] 2026-12-03 (**MS1a**) |
| **MS2a** | Whitelist + Import-Pfad **MiLoG** (`milog`) | 🟡 | [x] 2026-12-03 |
| **MS2b** | Whitelist + Import **MiLoV** (aktuell `milov5`) + Hinweis Re-Point | 🟡 | [x] 2026-12-03 |
| **MS2c** | Whitelist + Import **SGB IV** (`sgb_4`) | 🟡 | [x] 2026-12-03 |
| **MS2d** | Whitelist + Import **SGB V** (`sgb_5`) — eigener Schritt (Volumen) | 🟡 | [x] 2026-12-03 |
| **MS3** | Offline-Fixtures + Selftests (Parser/Index/Retriever) | 🟡 | [x] 2026-12-03 (**MS3a–c**) |
| **MS4** | Kurztexte Orientierung (CRM-Pfade Lohn/HR; **keine** %-Hardcodes) | 🟡 | [x] 2026-12-03 (**MS4a**) |
| **MS5** | KL4-Updater: neue Abkürzungen im Snapshot/Diff | 🟡 | [x] 2026-12-03 (**MS5a–b**) |
| **MS6** | Dev-Import `ganz-om.de` + Super-Kichel-/Protokoll-Smoke | 🔴 | [x] 2026-12-03 (**MS6a**) |
| **MS7** | Abnahme / Docs-Haken (RAG-Training-Plan + TODOS) | 🟢 | [x] 2026-12-03 |

**Empfohlene Reihenfolge:** MS0 ✅ → MS1 ✅ → MS2a ✅ → MS2b ✅ → MS3 ✅ → MS2c ✅ → MS2d ✅ → MS4 ✅ → MS5 ✅ → MS6 ✅ → MS7 ✅.

---

## MS1 — Quellenentscheid (Doc) 🟢 ✅ 2026-12-03

**Ziel:** Verbindliche Slugs und Grenzen — **kein Code**.  
**Auftrag:** Mini-ID **MS1a** (= gesamtes MS1; kein MS1b — analog KL1a nur TOC/Whitelist-Entscheidung, Code erst MS2*).

### Festlegung (TOC-bestätigt 2026-12-03)

TOC-Quelle: [`gii-toc.xml`](https://www.gesetze-im-internet.de/gii-toc.xml) (Probe per Fetch; Slug + `<title>` exakt).

| Abbr (Whitelist-Key) | GII-Slug | TOC-Titel (Ist) | `title_needle` (verbindlich) | xml.zip |
|----------------------|----------|-----------------|------------------------------|---------|
| `MiLoG` | `milog` | Gesetz zur Regelung eines allgemeinen Mindestlohns | `allgemeinen Mindestlohns` | `https://www.gesetze-im-internet.de/milog/xml.zip` |
| `MiLoV5` | `milov5` | Fünfte Verordnung zur Anpassung der Höhe des Mindestlohns | `Anpassung der Höhe des Mindestlohns` | `https://www.gesetze-im-internet.de/milov5/xml.zip` |
| `SGB4` | `sgb_4` | Sozialgesetzbuch (SGB) Viertes Buch (IV) - Gemeinsame Vorschriften für die Sozialversicherung - (Artikel I des Gesetzes vom 23. Dezember 1976, BGBl. I S. 3845) | `Viertes Buch` | `https://www.gesetze-im-internet.de/sgb_4/xml.zip` |
| `SGB5` | `sgb_5` | Sozialgesetzbuch (SGB) Fünftes Buch (V) - Gesetzliche Krankenversicherung - (Artikel 1 des Gesetzes v. 20. Dezember 1988, BGBl. I S. 2477) | `Fünftes Buch` | `https://www.gesetze-im-internet.de/sgb_5/xml.zip` |

**Needle-Begründung (wie AO/UStG):** kurz, im TOC-Titel stabil, nicht flaky.

- `MiLoG`: nicht nur `Mindestlohn` (viele Neben-VO/Melde-Vorschriften) — `allgemeinen Mindestlohns` trifft genau das Gesetz.
- `MiLoV5`: `Anpassung der Höhe des Mindestlohns` bleibt bei `MiLoV6`/`MiLoV4`-Muster gültig (nur Ordinalzahl/Slug wechselt).
- `SGB4` / `SGB5`: `Viertes Buch` / `Fünftes Buch` — parallel, eindeutig; Langtitel-Anhänge (Artikel/BGBl.) ignorieren.

**CLI-Keys (Hinweis für MS2a):** `KichelGiiImporter::normalizeLawList` uppercased Keys — wie bei `UStG`/`EStG` Alias-Mapping für `MiLoG`/`MiLoV5`/`SGB4`/`SGB5` vorsehen (nicht `MILOG`).

**Nicht in Whitelist (Welle 1):** `milov4` und ältere MiLoV; `milogmeldstellv` / `milomeldv` und sonstige MiLoG-Nebenverordnungen; SGB III/VI/VII/XI.

### MiLoV-Wechsel (verbindlich)

- Der **aktuelle Euro-Betrag** steht in der Anpassungs-VO (`MiLoV5`, später `MiLoV6` …), nicht dauerhaft nur in MiLoG § 1 (dort Rahmen + Verweis auf VO).
- **Nur die aktuelle VO** in der Whitelist; Vorgänger (`milov4` …) **nicht** indexieren — weniger Halluzinationsfläche „alter Satz“.
- Bei neuer VO (**MS2b-Nachfolger**): Whitelist-Key + Slug tauschen (`MiLoV5`/`milov5` → `MiLoV6`/`milov6`), Needle kann bleiben; alten Key entfernen; Dev `--apply` / `--force`. Kein Parallel-Index zweier Betrags-VOs.

### Beitragssätze / Bemessungsgrenzen

- SGB-Texte beschreiben **Verfahren und Rechtsgrundlagen**.
- Konkrete %-Sätze und Jahres-Bemessungsgrenzen kommen oft aus **Bekanntmachungen / Verordnungen / Portalen** und ändern sich — **nicht** als feste Zahl in `tax-shorttexts` / `labor-shorttexts` hardcoden.
- MS4: Kurztext „Sätze ändern sich; im Lohn/HR-Stammdaten und bei der Krankenkasse/Clearingstelle prüfen“ + Nav-Link CRM.

### Explizite Grenzen Welle 1

| Verboten in MS1–MS7 | Warum |
|---------------------|--------|
| Tarifverträge / Branchen-TV-Volltexte | Urheberrecht; kein Open-Data-Volltext |
| Beitragssatz-% / Bemessungsgrenzen als Produktwahrheit | ändern sich; nicht hardcoden |
| BSG-/Sozialgerichts-Urteile (RII) | separates Gate (KL5 = BFH) |
| Code in MS1 | nur Doc/Entscheidung |

### Abnahme MS1

- [x] Tabelle Abbr/Slug/Needle + TOC-Stichprobe dokumentiert (2026-12-03)  
- [x] MiLoV-Re-Point-Regel schriftlich (nur aktuelle VO; Vorgänger raus)  
- [x] Explizit: keine Tarife, keine %-Hardcodes, kein BSG in Welle 1  
- [x] kein Code in MS1  

**Nächste Mini-ID:** **MS2a**.

---

## MS2a — Whitelist MiLoG 🟡 ✅ 2026-12-03

| Teil | Inhalt | Status |
|------|--------|--------|
| **MS2a1** | `KichelGiiImporter::WHITELIST` + `MiLoG`/`milog` + Needle MS1 | [x] |
| **MS2a2** | CLI `--laws=MiLoG` löst TOC (Dry-Run Selftest + Alias `milog`→`MiLoG`) | [x] |
| **MS2a3** | GII-Selftests grün; `PILOT_LAWS` unverändert (AO/UStG/EStG) — MiLoG nur explizit | [x] |

**Nicht in MS2a:** MiLoV, SGB, Kurztexte, Dev-Vollimport (→ MS2b/c/d, MS6).

**Abnahme:** Offline-Fixture `tests/fixtures/kichel/gii-milog-mini.xml` → Chunk `type=statute`, ref `gii:milog:…`; TOC-Dry-Run `--laws=MiLoG`.

**Nächste:** **MS2b**.

---

## MS2b — Whitelist aktuelle MiLoV 🟡 ✅ 2026-12-03

| Teil | Inhalt | Status |
|------|--------|--------|
| **MS2b1** | Whitelist-Eintrag aktuelle VO (`MiLoV5` / `milov5`, Needle MS1) | [x] |
| **MS2b2** | Kommentar/Doc im Importer: bei neuer VO Key+Slug tauschen | [x] |
| **MS2b3** | Suche „Mindestlohn Euro“ / „Höhe Mindestlohn“ trifft MiLoV-Chunk (Index-Selftest) | [x] |

**Abnahme:** Top-Treffer `gii:milov5:…` mit Betrag (`13,90`/`14,60` Euro) aus Fixture-Fact — offline in `kichel-statute-index-selftest`.

**Nächste:** **MS3** (MiLo-Fixtures) oder parallel **MS2c**.

---

## MS2c — SGB IV 🟡 ✅ 2026-12-03

| Teil | Inhalt | Status |
|------|--------|--------|
| **MS2c1** | Whitelist `SGB4` / `sgb_4` + Needle `Viertes Buch` | [x] |
| **MS2c2** | Import-Volumen notiert (~100+ Normen / mehrere hundert Chunks; Shared-Host ok) | [x] |
| **MS2c3** | Probe Meldepflicht / Beitragsmaßstab → `gii:sgb4:…` (Parser-Ref; Slug-Pfad `sgb_4`) | [x] |

**Volumen (MS2c2):** GII-Inhaltsübersicht SGB IV ≈ 100+ chunkbare Normen (§§ 1–135 inkl. Buchstaben); mit Absatz-Split typisch mehrere hundert Chunks. Erwartbar auf Shared-Host importierbar — deutlich kleiner als SGB V (MS2d). Kein Budget-/Limit-Eingriff nötig.

**Abnahme:** Offline-Fixture `gii-sgb4-mini.xml` (§ 21 Bemessung, § 28a Meldepflicht); Index-Suche → Top `gii:sgb4:…`.

**Nächste:** **MS2d**.

---

## MS2d — SGB V 🟡 ✅ 2026-12-03

| Teil | Inhalt | Status |
|------|--------|--------|
| **MS2d1** | Whitelist `SGB5` / `sgb_5` + Needle `Fünftes Buch` | [x] |
| **MS2d2** | Volumen/Host-Hinweis: groß — Timeout/Memory All-Inkl beobachten; Fallback GEX | [x] |
| **MS2d3** | Probe Krankenkasse / Versicherungspflicht → `gii:sgb5:…` | [x] |

**Volumen (MS2d2):** SGB V ist **groß** (viele hundert Normen, oft 1000+ Chunks nach Absatz-Split). Beim Live-Import (`MS6`) Timeout/Memory auf Shared-Host beobachten. **Fallback:** wenn All-Inkl knappt → nur MS2c (SGB IV) produktiv indexieren, SGB V auf GEX oder später — nicht still scheitern.

**Abnahme:** Offline-Fixture `gii-sgb5-mini.xml` (§ 4 Krankenkassen, § 5 Versicherungspflicht); Index → Top `gii:sgb5:…`.

**Nächste:** **MS3** Rest + **MS4**.

---

## MS3 — Selftests 🟡

| Teil | Inhalt | Status |
|------|--------|--------|
| **MS3a** | Mini-Fixtures XML (MiLoG-§1 und/oder MiLoV-§1; optional SGB-IV-Schnipsel) unter `tests/fixtures/kichel/` | [x] 2026-12-03 |
| **MS3b** | `kichel-gii-import-selftest` / statute-index / retriever erweitern oder eigene `bin/kichel-milog-sgb-selftest.php` | [x] 2026-12-03 |
| **MS3c** | Suite-Haken (`kichel-rag-suite-selftest`) — nur wenn Suite-Konvention das verlangt | [x] 2026-12-03 |

### MS3a — Mini-Fixtures ✅ 2026-12-03

XML unter `tests/fixtures/kichel/` (mit MS2a–d gelandet; hier formal als MS3a abgenommen). Offline-Parse/`gii-import-selftest` + Index-Selftest grün, kein Netz.

| Datei | Normen (Fixture) | Zweck |
|-------|------------------|--------|
| `gii-milog-mini.xml` | § 1 Mindestlohn, § 3 Unabdingbarkeit | Parser → `gii:milog:…` |
| `gii-milov5-mini.xml` | § 1 Höhe (`13,90`/`14,60` Euro), § 2 Inkrafttreten | Betrags-Fact → `gii:milov5:…` |
| `gii-sgb4-mini.xml` | § 21 Bemessung, § 28a Meldepflicht | SGB-IV-Schnipsel → `gii:sgb4:…` |
| `gii-sgb5-mini.xml` | § 4 Krankenkassen, § 5 Versicherungspflicht | SGB-V-Schnipsel → `gii:sgb5:…` |
| `gii-toc-mini.xml` | TOC-Zeilen MiLoG/MiLoV5/SGB4/SGB5 | Dry-Run-Auflösung |

**Nicht in MS3a:** Selftest-Erweiterung / Suite-Haken (→ MS3b/c) · Kurztexte · Dev-Import.

**Abnahme MS3a:** Dateien lesbar; MiLoG-§1 und MiLoV-§1 vorhanden; optional SGB-IV (+ SGB-V) vorhanden; Selftests offline grün.

**Nächste:** **MS3b**.

### MS3b — Selftest Parser/Index/Retriever ✅ 2026-12-03

Eigene Datei `bin/kichel-milog-sgb-selftest.php` (statt die schon langen KL1/KL2-Scripts weiter aufzublähen).

| Teil | Inhalt |
|------|--------|
| Parser | Alle vier Fixtures → `gii:milog:` / `gii:milov5:` / `gii:sgb4:` / `gii:sgb5:` |
| Index | Unabdingbarkeit → milog · Betrag milov5 in Top-N · Meldepflicht/Versicherungspflicht |
| Retriever | Betragsfrage candidates · § 1 MiLoG · KV/Melde ohne LegalPages-Fehltreffer · kein Fantasie-% |
| Index-Hints | `KichelStatuteIndex` kennt MiLoG/MiLoV5/SGB4/SGB5 (+ SGB römisch) |
| LegalPages | `*pflicht` nicht mehr Melde-/Versicherungspflicht (MS6-Proben) |

**Nicht in MS3b:** Suite-Haken (→ MS3c) · Kurztexte · Dev-Import.

**Abnahme MS3b:** `php bin/kichel-milog-sgb-selftest.php` offline grün.

**Nächste:** **MS3c**.

### MS3c — Suite-Haken ✅ 2026-12-03

Suite-Konvention wie KL3c/KL4c/KL5: neuer Offline-Selftest gehört in `bin/kichel-rag-suite-selftest.php`.

| Teil | Inhalt |
|------|--------|
| **MS3c1** | Eintrag `kichel-milog-sgb-selftest.php` nach statute-retriever | [x] |
| **MS3c2** | Suite läuft den Script (Exit 0) | [x] |

**Abnahme MS3c:** Suite listet den Script; `php bin/kichel-milog-sgb-selftest.php` grün (voller Suite-Lauf optional, teuer).

**Abnahme MS3 (gesamt):** offline grün — MS3a–c ✅.

**Nächste:** **MS4**.

---

## MS4 — Kurztexte (Orientierung) 🟡 ✅ 2026-12-03 (**MS4a** = gesamtes MS4)

**Variante (fest):** eigene Datei `src/Kichel/data/labor-shorttexts.php` + Haken in `KichelCorpus` / `KichelRetriever` — **kein** Doppelkorpus in `tax-shorttexts.php`.

| Teil | Inhalt | Status |
|------|--------|--------|
| **MS4a1** | Datei `labor-shorttexts.php` mit `labor-milog` + `labor-sv` | [x] |
| **MS4a2** | Corpus `matchLaborShorttexts` / `laborEntryToCandidate` (Label `CRM-Lohnkurztext`) | [x] |
| **MS4a3** | Retriever-Haken; Selftest Keyword→Fact; Normfrage behält Statute | [x] |

| id | Keywords (Auszug) | Inhalt |
|----|-------------------|--------|
| `labor-milog` | mindestlohn, milog, unterlohn | Rahmen MiLoG + Betrag nur über aktuelle MiLoV/Index + CRM `einstellungen&tab=lohn` |
| `labor-sv` | sozialversicherung, krankenkasse, beitragsgruppe | Stammdaten am Kontakt; keine %-Erfindung; Norm SGB IV/V im Index |

**Verboten:** feste Beitragssätze („X % KV“) als zeitlose Wahrheit.

**Abnahme MS4a:** Keyword → `labor:…`-Fact; GoBD-Tone scannt `labor-shorttexts.php`; bei „§ 1 MiLoG“ weiter Statute (`gii:milog:`) — ✅.

**Nächste:** **MS5**.

---

## MS5 — KL4 Updater 🟡 ✅ 2026-12-03

| Teil | Inhalt | Status |
|------|--------|--------|
| **MS5a** | Updater/Snapshot kennt neue Whitelist-Keys | [x] 2026-12-03 |
| **MS5b** | Selftest: Diff erkennt neues Gesetz / Titeländerung | [x] 2026-12-03 |

| Teil | Inhalt | Status |
|------|--------|--------|
| **MS5a1** | `KichelGiiImporter::MS_LAWS` (MiLoG/MiLoV5/SGB4/SGB5); Updater-Doc + CLI `--laws=` | [x] |
| **MS5a2** | Snapshot speichert kanonische Keys + Slugs (`milog`/`milov5`/`sgb_4`/`sgb_5`) | [x] |
| **MS5a3** | Offline-Selftest: erster Lauf `added`, Apply dry-run, zweiter Lauf `unchanged`/`to_import=[]` | [x] |
| **MS5b1** | Titeländerung MiLoG im TOC → `changed=['MiLoG']`, nur MiLoG `to_import` | [x] |
| **MS5b2** | Teilmenge-Snapshot → volle `MS_LAWS` → `added=['SGB4','SGB5']` | [x] |
| **MS5b3** | Apply dry-run stabilisiert Diff (`to_import=[]`) | [x] |

**Nicht in MS5:** Dev-Import / Super-Kichel-Smoke (→ **MS6**).

**Abnahme MS5:** `php bin/kichel-gii-update-selftest.php` → `OK KL4/MS5a–b selftest` · Pilot unverändert.

**Nächste:** **MS6**.

---

## MS6 — Dev-Import + Smoke 🔴 ✅ 2026-12-03 (**MS6a** = gesamtes MS6)

Auf **`ganz-om.de`** (Instanz-Storage, kein Git):

```bash
cd /www/htdocs/w0217246/ganz-om.de
php bin/kichel-gii-import.php --laws=MiLoG,MiLoV5,SGB4,SGB5
# Snapshot: Pilot + MS gemeinsam — Teilmenge --laws= nur MS würde AO/UStG/… als removed speichern
php bin/kichel-gii-update.php --apply --dry-run --laws=AO,UStG,EStG,HGB,MiLoG,MiLoV5,SGB4,SGB5
php bin/kichel-milog-ms6-smoke.php
```

| Teil | Inhalt | Status |
|------|--------|--------|
| **MS6a1** | Live-Import MiLoG/MiLoV5/SGB4/SGB5 auf Dev | [x] |
| **MS6a2** | Updater Snapshot Pilot+MS (dry-run, kein Download) | [x] |
| **MS6a3** | Smoke-Proben + Protokoll (`bin/kichel-milog-ms6-smoke.php`) | [x] |
| **MS6a4** | Alltags-Hint `mindestlohn`→MiLoG/MiLoV5 (Index; sonst Score &lt; min) | [x] |

| Probe Super-Kichel / API | Erwartung | Ist Dev 2026-12-03 |
|--------------------------|-----------|---------------------|
| „Wie hoch ist der gesetzliche Mindestlohn?“ | Quellen MiLoV (Betrag) und/oder MiLoG; `sources[]` GII | ✅ statute `gii:milog:…` (+ labor-kurz) |
| „Was regelt § 1 MiLoG?“ | `statute` MiLoG | ✅ `gii:milog:§1:…` |
| „Was ist Versicherungspflicht in der KV?“ | SGB-V-Fact oder Kurztext+Statute — **kein** Fantasie-% | ✅ `gii:sgb5:…` / labor-sv, kein % |
| Nonsense | Leerfall, keine erfundenen §§ | ✅ kein erzwungenes MiLo/SGB-Top |

Protokoll: gemeinsame Seite `kichel-protokoll` (wie Widget) — Smoke schreibt `dg_kichel_log` (IDs 16–19).

### Chunk-Zahlen Dev (`ganz-om.de` / `storage/kichel/gii/`)

| Law | Datei | Chunks |
|-----|-------|--------|
| MiLoG | `milog.jsonl` | **66** |
| MiLoV5 | `milov5.jsonl` | **2** |
| SGB4 | `sgb4.jsonl` | **719** |
| SGB5 | `sgb5.jsonl` | **3020** |

SGB V auf Shared-Host ok (kein Timeout/Memory-Fallback nötig).

**Abnahme MS6a:** Import + Snapshot + Smoke grün + Chunk-Zahlen hier · offline `kichel-milog-sgb-selftest` inkl. Alltagsfrage.

**Nächste:** **MS7** ✅.

---

## MS7 — Closeout 🟢 ✅ 2026-12-03

- [x] Diese Datei: alle MS1–MS6 Haken  
- [x] [`KICHEL-RAG-TRAINING-PLAN.md`](KICHEL-RAG-TRAINING-PLAN.md): Verweis Phase KL-Erweiterung MS  
- [x] [`TODOS.md`](TODOS.md): Statuszeile  
- [x] Optional [`KICHEL-PHASE2.md`](KICHEL-PHASE2.md): Dateiliste Whitelist  

Welle 1 (MS0–MS7) geschlossen. Keine Tarifverträge · kein KT/KP. Weitere SGB-Bücher / MiLoV-Re-Point = eigene Mini-IDs nach Auftrag.

---

## Abhängigkeiten

```text
KR9 ✅ · KL0–5 ✅ · KH0–3 ✅
  → MS0 ✅ → MS1 ✅ → MS2a ✅ → MS2b ✅ → MS3 ✅
       → MS2c ✅ → MS2d ✅
       → MS4 ✅ → MS5 ✅ → MS6 ✅ → MS7 ✅
```

SKP/OpenHands bleibt getrennt. Ollama/Proxy (SKC) weiter Voraussetzung für Formulierung.

---

## Änderungshistorie

| Datum | Inhalt |
|-------|--------|
| 2026-12-03 | **MS0 ✅** Erstfassung: MiLoG + MiLoV5 + SGB IV/V · Mini-IDs MS1–MS7 · Tarife/KT/KP außen vor |
| 2026-12-03 | **MS1 ✅ (MS1a)** TOC-Probe: Slugs `milog`/`milov5`/`sgb_4`/`sgb_5` · Needles fest · nur aktuelle MiLoV · keine Tarife/%/BSG · kein Code |
| 2026-12-03 | **MS2a ✅** Whitelist `MiLoG`/`milog` · Alias `canonicalizeLawAbbr` · TOC-/XML-Fixtures · Selftest `gii:milog:` · Pilot unverändert |
| 2026-12-03 | **MS2b ✅** Whitelist `MiLoV5`/`milov5` · Re-Point-Kommentar · Fixture Betrag · Index-Suche „Mindestlohn Euro“/`Höhe Mindestlohn` → `gii:milov5:` |
| 2026-12-03 | **MS2c ✅** Whitelist `SGB4`/`sgb_4` · Volumennotiz · Fixture Meldepflicht/Beitragsmaßstab · Index → `gii:sgb4:` |
| 2026-12-03 | **MS2d ✅** Whitelist `SGB5`/`sgb_5` · Host-Fallback-Hinweis · Fixture Krankenkasse/Versicherungspflicht · Index → `gii:sgb5:` |
| 2026-12-03 | **MS3a ✅** Fixture-Inventar MiLoG/MiLoV5/SGB4/SGB5 unter `tests/fixtures/kichel/` abgenommen (XML mit MS2a–d); Selftests offline grün; MS3b–c offen |
| 2026-12-03 | **MS3b ✅** `bin/kichel-milog-sgb-selftest.php` · Law-Hints MiLo/SGB · LegalPages ohne Melde-/Versicherungspflicht-Fehltreffer · MS3c Suite offen |
| 2026-12-03 | **MS3c ✅** Suite-Haken `kichel-milog-sgb-selftest.php` in `kichel-rag-suite-selftest.php` · MS3 geschlossen · weiter MS4 |
| 2026-12-03 | **MS4a ✅** (= MS4) `labor-shorttexts.php` · Corpus/Retriever · keine %-Hardcodes · Selftest Keyword→Fact · Normfrage Statute bleibt · weiter MS5 |
| 2026-12-03 | **MS5a ✅** `MS_LAWS` · Updater/CLI Snapshot-Keys MiLoG/MiLoV5/SGB4/SGB5 · Selftest added→unchanged · MS5b offen |
| 2026-12-03 | **MS5b ✅** (= MS5) Diff Titeländerung MiLoG + neues Gesetz SGB4/SGB5 · Selftest grün · weiter MS6 |
| 2026-12-03 | **MS6a ✅** (= MS6) Dev-Import ganz-om.de MiLoG 66 / MiLoV5 2 / SGB4 719 / SGB5 3020 · Snapshot Pilot+MS · Smoke+Protokoll · Index-Hints Alltagsfrage Mindestlohn · weiter MS7 |
| 2026-12-03 | **MS7 ✅** Closeout: Plan-Haken MS1–MS6 · RAG-Training-Plan KL-Erweiterung MS · TODOS · PHASE2 Whitelist-Dateiliste · Welle 1 geschlossen |
