# Kontakt-Import — erweiterte Doppelgänger-Erkennung (tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> Kontext: Massenimport Kontakte · Engine `InstallContactImporter` · UI Kontakte.  
> Ergänzt: [`KONTAKT-IMPORT-SONSTIGES-PLAN.md`](KONTAKT-IMPORT-SONSTIGES-PLAN.md) (CI — Nummern/Rollen).  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Fixtures: [`testdata/import-fixtures/`](testdata/import-fixtures/)

Stand: **2026-12-01** · Branch-Empfehlung: `cursor/kontakt-import-duplikat-…`

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Kein Explorer** | Nur Datei(en) / Checkliste der Mini-ID |
| **1 ID = 1 Commit-fähig** | Spec, 1 Normalizer, 1 Score-Regel, 1 UI-Liste oder Selftest |
| **Buchhaltung vor Komfort** | Weiche Treffer **nie** still zusammenführen — nur Review |
| **Kein Tenant im Produktcode** | Keine Instanz-Firmen/Personen hardcoden; Demo nur in Fixtures |

**Chat-Prompt:**  
`Nur Mini-ID CD2a laut docs/KONTAKT-IMPORT-DUPLIKAT-PLAN.md. Nur genannte Datei(en)/Checkliste. Kein Refactor.`

---

## Token-Stufen

| Symbol | Wann |
|--------|------|
| 🟢 | Doc, Spec, UI-Hinweis, Guard |
| 🟡 | Code + Selftest |
| 🔴 | Manuelle Abnahme auf Dev |

---

## Fachziel (verbindlich) — CD0

### Problem

Heute erkennt der Import Doppelgänger nur über **harte Schlüssel** (Reihenfolge, erster Treffer):

1. E-Mail (`email` / `email_2`)  
2. Login  
3. Kundennummer  
4. Lieferantennummer  

Für FiBu/DATEV/Belegkette reichen Nummern nicht: derselbe Partner kommt oft **ohne** gleiche Nummer, mit Tippfehlern oder abweichender Schreibweise (PLZ `DE-97616` vs. `97616`, Ort `Bad Neustadt a.d.S.` vs. `Bad Neustadt an der Saale`, Steuernummer mit/ohne Slash). Zwei Stammsätze = doppelte Partner in Buchhaltung und Export.

### Zielbild

| Thema | Regel |
|-------|--------|
| **Hart (bestehend)** | E-Mail / Login / KdNr / LiefNr bleiben **harte** Treffer. Verhalten `on_duplicate` (`skip` / `update_empty` / `update_all`) unverändert für harte Treffer. |
| **Weich (neu)** | Zusätzliche Signale: **Name, Firma, Telefon, Adresse (Straße/PLZ/Ort/Land), Steuernummer, USt-IdNr.** inkl. Normalisierung und Fuzzy. |
| **Keine stille Fusion** | Weicher Treffer → **Prüfliste** (ähnlich CI3–CI5). Nutzer wählt: bestehendem zuordnen / als neu anlegen / Zeile überspringen. Kein Auto-Merge. |
| **Normalisieren vor Vergleich** | Rohwerte bleiben in der DB wie importiert (Anzeige); Vergleich läuft über **Norm-Schlüssel**. |
| **Tippfehler / Schreibweisen** | Bewusste Regeln + Distanzmaß (siehe CD1/CD2); Schwellwerte fest, Selftest-Pflicht. |
| **Prüfbarkeit** | Pro Treffer: welche Felder, Normwerte, Score/Gründe — in Review + kurzem Flash/Protokoll (keine Plan-Codes in Endnutzer-Texten). |
| **Performance** | Kein naives O(n²) über die ganze DB ohne Begrenzung. Kandidaten über Norm-Indizes/Vorfilter (CD2b), dann Score. |

### Nicht in diesem Plan

- Automatisches Zusammenführen **historischer** Dubletten außerhalb des Imports (eigenes Thema)  
- Externe Adress-/VAT-Validierung (BZSt, Deutsche Post) live  
- Änderung der Sonstiges-Nummernlogik CI2–CI5 (nur Anbindung der Prüfliste in denselben Wizard-Flow)  
- LLM-/KI-Matching  

### Ist (Code, Kurz)

- `InstallContactImporter::findExistingContact` — nur E-Mail/Login/KdNr/LiefNr  
- Datei-intern: doppelte E-Mail → Duplikat  
- Sonstiges: Staging + Review-Listen für Nummern/MA — **kein** Fuzzy-Personenmatch  

---

## Matching-Modell (Spec-Kern)

### A) Harte Treffer (unverändert)

Treffer, wenn **eines** der Felder nach Trim/(E-Mail lower) exakt matcht. Erster Treffer gewinnt. Soft-Score entfällt für diese Zeile (außer Hinweis „auch weich ähnlich zu #…“ optional später, nicht CD1–CD4).

### B) Normalisierung (Vergleichsschicht)

| Feld | Norm-Regeln (Mindestumfang) |
|------|-----------------------------|
| **E-Mail** | `trim` + lower (wie heute); kein Fuzzy |
| **Login** | `trim`; exakt (wie heute); kein Fuzzy |
| **KdNr / LiefNr** | `trim`; exakt (wie heute); Soft-Match **nicht** über Nummern raten |
| **Telefon** | Nur Ziffern; führende `00`/`+49`/`49` → nationale Form; führende `0` für DE-Vergleich vereinheitlichen |
| **PLZ** | Upper; Präfix `DE-`/`D-` entfernen; Leerzeichen/Bindestriche weg; nur Ziffernkern für DE |
| **Ort** | Lower; Umlaute `ä→ae` …; Satzzeichen weg; Abkürzungen expandieren (Whitelist): `a.d.s.` → `an der saale`, `a.d.` → `an der`, `i.d.` → `in der`, `b.` → `bei` (konservativ, Selftest-Liste) |
| **Straße** | Lower; Umlaute; `str.`/`strasse` → `straße`; Hausnr. getrennt vergleichen (Ziffernblock) |
| **Name / Firma** | Lower; Umlaute; Rechtsform-Suffixe für Vergleich optional abstreifen (`gmbh`, `ug`, `ag`, `e.k.`, `ohg`, `kg` …) — **nur** Norm-Schlüssel, Anzeige unverändert |
| **Steuernummer** | Nur Ziffern (+ ggf. Schema-Erkennung); Trennzeichen `/` `.` Leerzeichen entfernen |
| **USt-IdNr.** | Upper; Leerzeichen/Punkte weg; Ländercode + Kern; `DE` + 9 Ziffern normalisieren |

### C) Weiche Signale & Score

Jeder Kandidat bekommt Punkte (**CD2a final** in `ContactDuplicateMatcher`):

| Signal | Starke Übereinstimmung | Schwache / Fuzzy |
|--------|------------------------|------------------|
| USt-IdNr. (norm) | **40** | — (**kein** Fuzzy auf USt) |
| Steuernummer (norm) | **35** | — (**kein** Fuzzy; nur Norm-Gleichheit) |
| Firma (norm) | **25** | **12** (Levenshtein, max Distanz 2, Ratio ≥ 0,82) |
| Personenname (Vor+Nach oder display) | **20** | **10** |
| Telefon (norm) | **18** | **10** (Suffix letzte 8 Ziffern) |
| PLZ+Ort | **15** (PLZ+Ort exact-norm) | **10** (PLZ exact + Ort Fuzzy) |
| Straße+Hnr | **8** | **4** (Fuzzy Straße nur bei gleicher Hnr) |

**Schwellen (CD2a final):**

| Score | Bedeutung | Aktion |
|-------|-----------|--------|
| ≥ **35** (`THRESHOLD_STRONG`) | sehr wahrscheinlich derselbe Partner | Prüfliste, Default-Vorschlag „zuordnen“ |
| **20** … 34 (`THRESHOLD_MEDIUM`) | möglich | Prüfliste, Default „neu“ / prüfen |
| darunter | ignorieren | kein Eintrag in Prüfliste |

**Fachliche Defaults (CD2a festgelegt):**

- USt-IdNr. norm-gleich **allein** → „stark“ (40).  
- Steuernummer norm-gleich **allein** → „stark“ (35).  
- Nur ähnlicher Name **ohne** Adresse/Telefon/Steuer → Exact Person = „mittel“ (20); Fuzzy Person allein unter Schwelle.  
- Fuzzy auf **USt-IdNr. nein**; Steuernummer **nur Norm-Gleichheit**.

### D) Kandidatenfindung (Performance)

1. Harte Keys wie heute.  
2. Sonst Vorfilter (mind. eines): gleiche norm-PLZ, gleiche norm-USt, gleiche norm-Steuer, Telefon-Suffix, oder Firma-Norm-Präfix/Hash-Bucket.  
3. Auf Kandidatenmenge (Cap, z. B. 25) Score berechnen.  
4. Bester Treffer ≥ Mittel-Schwelle → Review-Zeile (ggf. Top-2 anzeigen, CD4).

---

## Parent-Übersicht

| ID | Thema | Status | Token |
|----|--------|--------|-------|
| **CD0** | Spec / dieser Plan | [x] 2026-12-01 | 🟢 |
| **CD1** | Normalizer (reine Funktionen) | [x] CD1a–d ✅ | 🟡 |
| **CD2** | Score + Kandidatensuche | [x] CD2a–b ✅ | 🟡 |
| **CD3** | Anbindung Import-Engine | [x] CD3a–b ✅ | 🟡 |
| **CD4** | Review-UI „Ähnliche Kontakte“ | [x] CD4a ✅ | 🟡 |
| **CD5** | Entscheidungen anwenden + Protokoll | [x] CD5a ✅ | 🟡 |
| **CD6** | Fixtures + Selftests + Smoke | [x] CD6a–c ✅ | 🟢🟡🔴 |

**Reihenfolge:** CD0 → CD1a–d → CD2a → CD2b → CD3a → CD3b → CD4 → CD5 → CD6.  
Kein Parallel-Chat für CD3/CD4.

---

## Mini-IDs

Status: `[ ]` offen · `[~]` angefangen · `[x]` erledigt

### CD0 — Spec

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CD0a | Dieser Plan + Verweis in `TODOS.md` | 🟢 | [x] 2026-12-01 |

---

### CD1 — Normalizer

Neue Klasse (Vorschlag): `src/Contact/ContactMatchNormalizer.php` — **nur** statische Pure Functions, keine DB.

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CD1a | `normalizeVatId` + `normalizeTaxNumber` + Selftest-Fälle (Leerzeichen, Punkte, DE-Präfix, Slash-Steuer-Nr.) | 🟡 | [x] 2026-12-01 |
| CD1b | `normalizePhone` (DE/`+49`/00) + Selftest | 🟡 | [x] 2026-12-01 |
| CD1c | `normalizePostalCode` + `normalizeCity` (DE-/D-, a.d.S. usw. Whitelist) + Selftest | 🟡 | [x] 2026-12-01 |
| CD1d | `normalizeStreet` + `normalizePersonName` + `normalizeCompanyName` (Rechtsform-Suffix) + Selftest | 🟡 | [x] 2026-12-01 |

**Prompt CD1a:**  
`Nur Mini-ID CD1a laut docs/KONTAKT-IMPORT-DUPLIKAT-PLAN.md. Nur ContactMatchNormalizer + Selftest. Kein Importer, keine UI.`

**CD1a-Notiz:** `src/Contact/ContactMatchNormalizer.php` · `normalizeVatId` (upper, Leerzeichen/Punkte weg, 9 Ziffern → `DE…`) · `normalizeTaxNumber` (nur Ziffern) · Selftest `bin/contact-import-duplikat-cd1a-selftest.php`. Keine DB/Importer/UI.

**CD1b-Notiz:** `normalizePhone` — nur Ziffern, `+49`/`0049`/`49…` → DE-national mit führender `0`; Selftest `bin/contact-import-duplikat-cd1b-selftest.php`.

**CD1c-Notiz:** `normalizePostalCode` (DE-/D- weg, Ziffernkern) · `normalizeCity` (Umlaute, Whitelist `a.d.s.`/`a.d.`/`i.d.`/`b.`) · Selftest `bin/contact-import-duplikat-cd1c-selftest.php`.

**CD1d-Notiz:** `normalizeStreet` (`str.`→`strasse`, Rückgabe `strasse|hnr`) · `normalizePersonName` · `normalizeCompanyName` (Suffixe GmbH/UG/AG/e.K./OHG/KG/…) · Selftest `bin/contact-import-duplikat-cd1d-selftest.php`. CD1-Block damit fertig.

---

### CD2 — Score & Suche

Neue Klasse (Vorschlag): `src/Contact/ContactDuplicateMatcher.php`

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CD2a | Score-Funktion: Eingabe zwei Norm-Snapshots → Score + Gründe-Array; Schwellen als Konstanten; Selftest mit Fixtures (Tippfehler, a.d.S., DE-PLZ) | 🟡 | [x] 2026-12-01 |
| CD2b | `findSoftCandidates(row): list` — Vorfilter + Cap; DB-Zugriff über `ContactRepository` Hilfsmethoden (neue schlanke Queries, kein Full-Table-Scan ohne Filter); Selftest mit In-Memory/Fake oder Dev-DB-Fixture | 🟡 | [x] 2026-12-01 |

**CD2a-Entscheidungspflicht (im Commit vermerken):** finale Punkte/Schwellen; Steuer-Nr. Fuzzy ja/nein (Default nein).

**Prompt CD2a:**  
`Nur Mini-ID CD2a laut docs/KONTAKT-IMPORT-DUPLIKAT-PLAN.md. Nur Score + Selftest. Keine UI, kein InstallContactImporter-Umbau.`

**CD2a-Notiz:** `src/Contact/ContactDuplicateMatcher.php` · `score(a,b)` → `{score, reasons[], tier}` · Schwellen `THRESHOLD_STRONG=35` / `THRESHOLD_MEDIUM=20` · Punkte: USt 40, Steuer 35, Firma 25/12, Person 20/10, Telefon 18/10, PLZ+Ort 15/10, Straße 8/4 · **Steuer/USt nur Norm-Gleichheit (kein Fuzzy)** · Selftest `bin/contact-import-duplikat-cd2a-selftest.php`. Keine DB/Importer/UI.

**Prompt CD2b:**  
`Nur Mini-ID CD2b laut docs/KONTAKT-IMPORT-DUPLIKAT-PLAN.md. findSoftCandidates + Repository-Vorfilter. Keine UI.`

**CD2b-Notiz:** `ContactDuplicateMatcher::findSoftCandidates` · Cap 25 · Filter: norm-USt/Steuer/PLZ, Telefon-Suffix, Firma-Präfix · ohne Signal → [] · DB: `ContactRepository::findSoftDuplicateCandidates` · In-Memory-Pool für Selftest · `findSoftMatchHint` ruft Vorfilter bei leerer Liste · Selftest `bin/contact-import-duplikat-cd2b-selftest.php`.

---

### CD3 — Engine

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CD3a | `findExistingContact` bleibt hart; neuer Pfad `findSoftMatchHint` nur wenn hart leer; Ergebnisstruktur `{existing_id, score, reasons, match_kind: hard|soft}` | 🟡 | [x] 2026-12-01 |
| CD3b | `InstallContactImporter` / Sonstiges-Staging: weiche Treffer **nicht** auto-update; Flag/`soft_match` in Proposal/Session für CD4 | 🟡 | [x] 2026-12-01 |

**Prompt CD3a:**  
`Nur Mini-ID CD3a laut docs/KONTAKT-IMPORT-DUPLIKAT-PLAN.md. Matcher anbinden, hart unverändert. Keine View.`

**CD3a-Notiz:** `InstallContactImporter::resolveContactMatch` / `resolveMatchResult` / `findSoftMatchHint` · `ContactDuplicateMatcher::pickBestSoftMatch` · Hart unverändert (nur E-Mail/Login/KdNr/LiefNr) · Soft-Kandidaten injizierbar (CD2b liefert später Vorfilter) · kein Auto-Merge, keine View · Selftest `bin/contact-import-duplikat-cd3a-selftest.php`.

**Prompt CD3b:**  
`Nur Mini-ID CD3b laut docs/KONTAKT-IMPORT-DUPLIKAT-PLAN.md. Soft nicht auto-update; soft_match in Proposal/Session. Keine View.`

**CD3b-Notiz:** `ContactImportSoftMatch` · Proposal-Flag `soft_match` · Soft nie `on_duplicate`-Update/Create · Staging als **JSON** unter `storage/contact-import/` (`ContactImportStagingStore`; Session nur Zeiger) · `reviewRows` für CD4 · Selftest `bin/contact-import-duplikat-cd3b-selftest.php`.

---

### CD4 — Review-UI

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CD4a | Partial Prüfliste: Import-Zeile, Treffer-Kontakt, Gründe (Kurztext), Score-Stufe; Aktionen Zuordnen / Neu / Überspringen; Katalog-Klassen; Guard grün | 🟡 | [x] 2026-12-01 |

Endnutzer-Texte z. B. „Ähnlicher Kontakt gefunden“ — **keine** Codes `CD4`/`Score 42` als Label (Score höchstens als „sehr ähnlich“ / „möglich“).

**Prompt CD4a:**  
`Nur Mini-ID CD4a laut docs/KONTAKT-IMPORT-DUPLIKAT-PLAN.md. Partial + POST-Hooks analog Sonstiges-Review. Katalog. Kein Refactor.`

**CD4a-Notiz:** Partial `views/partials/contact-import-soft-match.php` · `reviewRows` mit Tier-/Grund-Labels · `applySoftDecisions` / `resolveSoftFromPost` (Staging, kein Speichern) · POST `contact_import_soft_match_resolve` · Default stark→Zuordnen, mittel→Neu · Guard grün · Selftest `bin/contact-import-duplikat-cd4a-selftest.php`.

---

### CD5 — Anwenden

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CD5a | Entscheidungen aus Session → zuordnen (dann bestehende `on_duplicate`-Merge-Logik auf gewählte ID) / neu speichern / skip; kurzes Protokoll/Flash (Anzahl Zuordnungen) | 🟡 | [x] 2026-12-01 |

**Prompt CD5a:**  
`Nur Mini-ID CD5a laut docs/KONTAKT-IMPORT-DUPLIKAT-PLAN.md. Soft-Entscheidungen speichern (assign/create/skip). Kein Auto-Merge. Katalog.`

**CD5a-Notiz:** `ContactImportSoftMatch::commitStaging` · Zuordnen via `InstallContactImporter::mergeIncoming` + `ContactRepository::save` · Neu mit unique Login · Skip ohne Save · POST `contact_import_soft_match_commit` / Discard · Speichern-Panel nach allen Entscheidungen · `on_duplicate` + `from_sonstiges` im Soft-Staging · Sync nach Sonstiges · Selftest `bin/contact-import-duplikat-cd5a-selftest.php`.

---

### CD6 — Nachweis

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| CD6a | Fixture-CSV: harte Duplikate + weiche (PLZ DE-, Ort a.d.S., Steuer-Nr. Schreibweisen, Telefon +49, Firmen-Tippfehler) | 🟢 | [x] 2026-12-01 |
| CD6b | Aggregat-Selftest `bin/contact-import-duplikat-selftest.php` | 🟡 | [x] 2026-12-01 |
| CD6c | Manuelle Smoke Dev `ganz-om.de` | 🔴 | [x] 2026-12-01 |

**CD6a-Notiz:** Seed `docs/testdata/import-fixtures/kontakte/kontakte-duplikat-seed.csv` + Re-Import `kontakte-duplikat.csv` · hart: E-Mail/Login/KdNr · weich: USt-Leerzeichen, Steuer ohne Slash, `DE-`PLZ + `a.d.S.`, Telefon `+49`, Firma-Tippfehler, Combo stark · Negativkontrolle · README-Abschnitt. Kein Importer-/UI-Umbau. E-Mails `@ganz-om.de` (MX für Live-Smoke).

**CD6b-Notiz:** Aggregat `bin/contact-import-duplikat-selftest.php` · ruft CD1a–CD5a · Fixture-Match Seed→Import (3 hart / 6 soft / 1 none) · Soft-Review blockiert Commit · UI-Wiring Soft-Partial/POST · `compact()`-Guard für Soft-Vars · ohne Live-DB.

**CD6c-Notiz:** Dev `ganz-om.de` · Live-Smoke `bin/contact-import-duplikat-cd6c-smoke.php` (Seed→Re-Import→assign/create/skip→Commit→Cleanup, UI-Guard) · UI-Smoke: Import + Prüfliste „Ähnlicher Kontakt“ + Speichern · Fix: Soft-/Sonstiges-Review-Vars in `index.php` `compact()` für `layout/app`.

**Smoke Dev (CD6c) — Checkliste:**

1. Kontakte importieren mit Fixture CD6a.  
2. Harte Duplikate verhalten sich wie bisher (`skip`/`update_*`).  
3. Weiche Fälle erscheinen in Prüfliste mit verständlichen Gründen.  
4. Zuordnen aktualisiert bestehenden Kontakt; Neu legt zweiten an; Überspringen speichert nicht.  
5. Keine Plan-Codes in UI; UI-Guard grün.

---

## Abnahme (Gesamt)

- [x] Hart-Match unverändert und regressionsfest (Selftest)  
- [x] Weich-Match nur über Prüfliste, nie still  
- [x] Norm: PLZ `DE-…`, Ort-Abkürzungen, Telefonländervorwahl, Steuer-/USt-Schreibweisen (Selftest)  
- [x] Fuzzy-Name/Firma/Straße mit dokumentierten Schwellen  
- [x] FiBu-relevante IDs (USt/Steuer) stark gewichtet; kein USt-Fuzzy  
- [x] Guard/Katalog bei Views grün  
- [x] Manuelle Smoke Dev  

---

## Verweise

| Datei | Rolle |
|-------|--------|
| `src/Install/InstallContactImporter.php` | Hart-Match; CD3 Soft-Hint + kein Soft-Auto-Update |
| `src/Contact/ContactFileImportService.php` | CRM-UI-Import; Soft-/Sonstiges-Staging |
| `src/Contact/ContactImportStagingStore.php` | JSON-Staging unter `storage/contact-import/` (Session nur Zeiger) |
| `src/Contact/ContactImportSoftMatch.php` | Soft-Flag/`reviewRows` (CD3b/CD4a) · `commitStaging` (CD5a) |
| `bin/contact-import-duplikat-cd5a-selftest.php` | CD5a Selftest |
| `src/Contact/ContactImportSonstigesNumbers.php` | Staging-Vorbild für Review-Flow |
| `bin/contact-import-duplikat-cd3b-selftest.php` | CD3b Selftest |
| `src/Contact/ContactDuplicateMatcher.php` | CD2a Score + Schwellen; CD2b `findSoftCandidates`; CD3a `pickBestSoftMatch` |
| `src/Contact/ContactMatchNormalizer.php` | CD1 Norm-Schlüssel |
| `bin/contact-import-duplikat-cd2a-selftest.php` | CD2a Selftest |
| `bin/contact-import-duplikat-cd2b-selftest.php` | CD2b Selftest (Vorfilter + Cap, In-Memory) |
| `bin/contact-import-duplikat-cd3a-selftest.php` | CD3a Selftest (Hart vor Soft, Struktur) |
| `src/Contact/ContactRepository.php` | `findByEmailMatch` / Login / Nummern; CD2b `findSoftDuplicateCandidates` |
| `views/modules/kontakte.php` | Import-Formular |
| `views/partials/contact-import-sonstiges-*.php` | UI-Muster für CD4 |
| `views/partials/contact-import-soft-match.php` | CD4a Soft-Prüfliste |
| `bin/contact-import-duplikat-cd4a-selftest.php` | CD4a Selftest |
| `docs/testdata/import-fixtures/README.md` | Testdaten |
| `docs/testdata/import-fixtures/kontakte/kontakte-duplikat-seed.csv` | CD6a Seed (kanonisch) |
| `docs/testdata/import-fixtures/kontakte/kontakte-duplikat.csv` | CD6a Re-Import hart+weich |
| `bin/contact-import-duplikat-selftest.php` | CD6b Aggregat-Selftest |
| `bin/contact-import-duplikat-cd6c-smoke.php` | CD6c Live-Smoke Dev-DB |
| `docs/KONTAKT-IMPORT-SONSTIGES-PLAN.md` | CI Parallel-Thema Nummern |

---

## Offene Fachfragen (nur wenn CD2a blockiert)

1. Steuernummer: bei gleicher Ziffernlänge 1 Tippfehler erlauben — oder streng nur Norm-Gleichheit? (**Default: streng**)  
2. Zwei weiche Kandidaten mit ähnlichem Score: nur besten zeigen oder Top-2? (**Default: Top-1 + Hinweis „weitere möglich“ erst in CD4-Erweiterung**)  
3. Gilt Soft-Match auch außerhalb Modus Sonstiges (normaler Import)? (**Default: ja, alle Import-Pfade**)  
