# Kichel — MiLoG + SGB (Rechtskorpus-Erweiterung, tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> Basis: [`KICHEL-RAG-TRAINING-PLAN.md`](KICHEL-RAG-TRAINING-PLAN.md) (KR/KL ✅) · Technik Import: `KichelGiiImporter` / `KichelStatuteIndex` / KL4-Updater  
> Lohn-Produkt (Berechnung/Meldung): [`LOHNABRECHNUNG-ERWEITERUNG.md`](LOHNABRECHNUNG-ERWEITERUNG.md) — **nicht** Gegenstand dieses Plans  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md)

Stand: **2026-12-03** · Dev: **`ganz-om.de`** · Branch-Empfehlung: `DG/kichel-milog-sgb-…`  
**Nur Plan in diesem Ticket — keine Implementierung ohne Mini-ID-Auftrag.**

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

**Ist Dev (2026-12-03):** `storage/kichel/gii/` hat AO/UStG/EStG/HGB — **ohne** MiLoG/SGB.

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
| **MS1** | Quellenentscheid: Slugs, MiLoV-Wechsel, Abgrenzung Beitragssätze/Tarife | 🟢 | [ ] |
| **MS2a** | Whitelist + Import-Pfad **MiLoG** (`milog`) | 🟡 | [ ] |
| **MS2b** | Whitelist + Import **MiLoV** (aktuell `milov5`) + Hinweis Re-Point | 🟡 | [ ] |
| **MS2c** | Whitelist + Import **SGB IV** (`sgb_4`) | 🟡 | [ ] |
| **MS2d** | Whitelist + Import **SGB V** (`sgb_5`) — eigener Schritt (Volumen) | 🟡 | [ ] |
| **MS3** | Offline-Fixtures + Selftests (Parser/Index/Retriever) | 🟡 | [ ] |
| **MS4** | Kurztexte Orientierung (CRM-Pfade Lohn/HR; **keine** %-Hardcodes) | 🟡 | [ ] |
| **MS5** | KL4-Updater: neue Abkürzungen im Snapshot/Diff | 🟡 | [ ] |
| **MS6** | Dev-Import `ganz-om.de` + Super-Kichel-/Protokoll-Smoke | 🔴 | [ ] |
| **MS7** | Abnahme / Docs-Haken (RAG-Training-Plan + TODOS) | 🟢 | [ ] |

**Empfohlene Reihenfolge:** MS0 ✅ → MS1 → MS2a → MS2b → MS3 (MiLo-Teil) → MS2c → MS2d → MS3 (SGB) → MS4 → MS5 → MS6 → MS7.

---

## MS1 — Quellenentscheid (Doc) 🟢

**Ziel:** Verbindliche Slugs und Grenzen — **kein Code**.

### Festlegung (Arbeitsstand, in MS1 gegen TOC bestätigen)

| Abbr (Whitelist-Key) | GII-Slug | title_needle (Arbeitswert) | xml.zip |
|----------------------|----------|----------------------------|---------|
| `MiLoG` | `milog` | Mindestlohn | `…/milog/xml.zip` |
| `MiLoV5` | `milov5` | Mindestlohnanpassungsverordnung **oder** Höhe des Mindestlohns | `…/milov5/xml.zip` |
| `SGB4` | `sgb_4` | Viertes Buch **oder** Gemeinsame Vorschriften für die Sozialversicherung | `…/sgb_4/xml.zip` |
| `SGB5` | `sgb_5` | Fünftes Buch **oder** Gesetzliche Krankenversicherung | `…/sgb_5/xml.zip` |

TOC-Probe MS1: `gii-toc.xml` → genau diese Slugs; Needle so wählen, dass KL1-Titelcheck nicht flaky ist (wie AO/UStG).

### MiLoV-Wechsel (verbindlich)

- Der **Betrag** steht in der Anpassungs-VO (`MiLoV5`, später `MiLoV6` …), nicht dauerhaft nur in MiLoG § 1.
- Bei neuer VO: Whitelist-Key/Slug in **MS2b-Nachfolger** umstellen + Dev `--apply` / `--force`; alten Slug aus Whitelist nehmen oder als historisch belassen (Entscheidung in MS1 Doc-Satz).
- **Empfehlung MS1:** nur **aktuelle** VO in Whitelist; Vorgänger nicht indexieren (weniger Halluzinationsfläche „alter Satz“).

### Beitragssätze / Bemessungsgrenzen

- SGB-Texte beschreiben **Verfahren und Rechtsgrundlagen**.
- Konkrete %-Sätze und Jahres-Bemessungsgrenzen kommen oft aus **Bekanntmachungen / Verordnungen / Portalen** und ändern sich — **nicht** als feste Zahl in `tax-shorttexts` hardcoden.
- MS4: Kurztext „Sätze ändern sich; im Lohn/HR-Stammdaten und bei der Krankenkasse/ Clearingstelle prüfen“ + Nav-Link CRM.

### Abnahme MS1

- [ ] Tabelle Abbr/Slug/Needle + TOC-Stichprobe dokumentiert  
- [ ] MiLoV-Re-Point-Regel schriftlich  
- [ ] Explizit: keine Tarife, keine %-Hardcodes, kein BSG in Welle 1  
- [ ] kein Code in MS1  

**Nächste Mini-ID:** **MS2a**.

---

## MS2a — Whitelist MiLoG 🟡

| Teil | Inhalt | Status |
|------|--------|--------|
| **MS2a1** | `KichelGiiImporter::WHITELIST` + `MiLoG`/`milog` | [ ] |
| **MS2a2** | CLI `--laws=MiLoG` löst TOC + Download (oder Dry-Run in Abnahme) | [ ] |
| **MS2a3** | Bestehende GII-Selftests bleiben grün; Pilot-Default `PILOT_LAWS` **unverändert** (AO/UStG/EStG) — MiLoG nur explizit | [ ] |

**Nicht in MS2a:** MiLoV, SGB, Kurztexte, Dev-Vollimport (→ MS2b/c/d, MS6).

**Abnahme:** Selftest oder gezielter Import-Lauf offline/Fixture; Chunk `type=statute`, ref `gii:milog:…`.

**Nächste:** **MS2b**.

---

## MS2b — Whitelist aktuelle MiLoV 🟡

| Teil | Inhalt | Status |
|------|--------|--------|
| **MS2b1** | Whitelist-Eintrag aktuelle VO (Stand Plan: `MiLoV5` / `milov5`) | [ ] |
| **MS2b2** | Kommentar/Doc im Importer: bei neuer VO Key+Slug tauschen | [ ] |
| **MS2b3** | Suche „Mindestlohn Euro“ / „Höhe Mindestlohn“ trifft MiLoV-Chunk (Index-Selftest) | [ ] |

**Abnahme:** Top-Treffer nennt Betrag/§ aus VO-Fakt — nicht aus Modellgedächtnis ohne Fact.

**Nächste:** **MS3** (MiLo-Fixtures) oder parallel **MS2c**.

---

## MS2c — SGB IV 🟡

| Teil | Inhalt | Status |
|------|--------|--------|
| **MS2c1** | Whitelist `SGB4` / `sgb_4` | [ ] |
| **MS2c2** | Import-Volumen kurz notieren (Chunk-Zahl) — bei Extremwerten Budget/Limit prüfen | [ ] |
| **MS2c3** | Probe-Query z. B. Meldepflicht / Beitragsmaßstab → `gii:sgb4:…` oder `gii:sgb_4:…` (Ref-Schema wie Parser) | [ ] |

**Nächste:** **MS2d**.

---

## MS2d — SGB V 🟡

| Teil | Inhalt | Status |
|------|--------|--------|
| **MS2d1** | Whitelist `SGB5` / `sgb_5` | [ ] |
| **MS2d2** | Bewusst eigener Schritt: SGB V ist **groß** — Timeout/Memory beim Import auf Shared-Host beobachten | [ ] |
| **MS2d3** | Probe Krankenkasse / Versicherungspflicht → statute-Facts | [ ] |

Wenn Import auf All-Inkl knappt: nur MS2c produktiv, MS2d auf GEX oder später — in MS2d Doc vermerken, nicht still scheitern.

**Nächste:** **MS3** Rest + **MS4**.

---

## MS3 — Selftests 🟡

| Teil | Inhalt | Status |
|------|--------|--------|
| **MS3a** | Mini-Fixtures XML (MiLoG-§1 und/oder MiLoV-§1; optional SGB-IV-Schnipsel) unter `tests/fixtures/kichel/` | [ ] |
| **MS3b** | `kichel-gii-import-selftest` / statute-index / retriever erweitern oder eigene `bin/kichel-milog-sgb-selftest.php` | [ ] |
| **MS3c** | Suite-Haken (`kichel-rag-suite-selftest`) — nur wenn Suite-Konvention das verlangt | [ ] |

**Abnahme:** offline grün, kein Netz.

**Nächste:** **MS4**.

---

## MS4 — Kurztexte (Orientierung) 🟡

Eigene Texte in `src/Kichel/data/tax-shorttexts.php` **oder** schlanke neue Datei `labor-shorttexts.php` + Retriever-Haken — **eine** Variante in der ID festlegen, kein Doppelkorpus.

| id (Vorschlag) | Keywords (Auszug) | Inhalt |
|----------------|-------------------|--------|
| `labor-milog` | mindestlohn, milog, unterlohn | Rahmen MiLoG + „Betrag siehe aktuelle Anpassungs-VO / Index“ + CRM-Pfad Lohn/HR wenn vorhanden |
| `labor-sv` | sozialversicherung, krankenkasse, beitragsgruppe | Orientierung: Stammdaten MA, keine %-Erfindung; Norm SGB IV/V im Index |

**Verboten:** feste Beitragssätze („X % KV“) als zeitlose Wahrheit.

**Abnahme:** Selftest Keyword → Kurztext-Fact; bei Normfrage weiter Statute bevorzugt (Ranking nicht regressieren).

**Nächste:** **MS5**.

---

## MS5 — KL4 Updater 🟡

| Teil | Inhalt | Status |
|------|--------|--------|
| **MS5a** | Updater/Snapshot kennt neue Whitelist-Keys | [ ] |
| **MS5b** | Selftest: Diff erkennt neues Gesetz / Titeländerung | [ ] |

**Nächste:** **MS6**.

---

## MS6 — Dev-Import + Smoke 🔴

Auf **`ganz-om.de`** (Instanz-Storage, kein Git):

```bash
cd /www/htdocs/w0217246/ganz-om.de
php bin/kichel-gii-import.php --laws=MiLoG,MiLoV5,SGB4,SGB5
php bin/kichel-gii-update.php --apply --dry-run --laws=MiLoG,MiLoV5,SGB4,SGB5
```

| Probe Super-Kichel / API | Erwartung |
|--------------------------|-----------|
| „Wie hoch ist der gesetzliche Mindestlohn?“ | Quellen MiLoV (Betrag) und/oder MiLoG; `sources[]` GII |
| „Was regelt § 1 MiLoG?“ | `statute` MiLoG |
| „Was ist Versicherungspflicht in der KV?“ | SGB-V-Fact oder Kurztext+Statute — **kein** Fantasie-% |
| Nonsense | Leerfall, keine erfundenen §§ |

Protokoll: gemeinsame Seite `kichel-protokoll` (wie Widget).

**Abnahme:** Checkliste oben + Chunk-Zahlen kurz in Plan-Historie.

**Nächste:** **MS7**.

---

## MS7 — Closeout 🟢

- [ ] Diese Datei: alle MS1–MS6 Haken  
- [ ] [`KICHEL-RAG-TRAINING-PLAN.md`](KICHEL-RAG-TRAINING-PLAN.md): Verweis Phase KL-Erweiterung MS  
- [ ] [`TODOS.md`](TODOS.md): Statuszeile  
- [ ] Optional [`KICHEL-PHASE2.md`](KICHEL-PHASE2.md): Dateiliste Whitelist  

---

## Abhängigkeiten

```text
KR9 ✅ · KL0–5 ✅ · KH0–3 ✅
  → MS0 ✅ → MS1 → MS2a → MS2b → MS3…
       → MS2c → MS2d
       → MS4 → MS5 → MS6 → MS7
```

SKP/OpenHands bleibt getrennt. Ollama/Proxy (SKC) weiter Voraussetzung für Formulierung.

---

## Änderungshistorie

| Datum | Inhalt |
|-------|--------|
| 2026-12-03 | **MS0 ✅** Erstfassung: MiLoG + MiLoV5 + SGB IV/V · Mini-IDs MS1–MS7 · Tarife/KT/KP außen vor |
