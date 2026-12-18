# Anlagenbuch / AfA — Mini-ID-Plan (Welle 1)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Parent: Phase **D1** in [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) (Anlagenbuch / AfA an Abschluss).  
> Stamm-Hooks: [`ARTIKEL-EIGENSCHAFTEN-PLAN.md`](ARTIKEL-EIGENSCHAFTEN-PLAN.md) **AP6** · Katalog [`AfaCatalog`](../src/Accounting/Acquisition/AfaCatalog.php) · Hooks [`ArticleFixedAssetHooks`](../src/Accounting/Acquisition/ArticleFixedAssetHooks.php).  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md) · Guard `php bin/ui-form-spacing-selftest.php`.  
> **Nicht** diese Serie: PSD2 · neuer Kontenrahmen · E-Bilanz/KSt/GewSt · degressive/Sonder-AfA · Sammelposten · Anschaffungsrechner→Inventar.

Stand: **2026-12-18** — **AF0–AF10 ✅** (Closeout).

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt **ausführen/implementieren**.
2. Den **ganzen** Plan lesen (Regeln, Entscheidungen, Spec, Tabelle, eigener Prompt). Andere IDs **nicht** bauen.
3. Kein Tenant-Hardcode, keine Secrets in Git, **keine Plan-Codes** (`AF3`, `D1` …) in Endnutzer-UI.
4. **GoBD:** Keine stille Anlagenkarte, keine Auto-AfA, kein stilles Buchen aus Beleg. Vorschau → Nutzer bestätigt → Ledger.
5. `FiscalYearService::closeYear` bucht AfA/Abgang **nicht** still — nur Checkliste/Deep-Link (AF9).
6. Artikel-Flag `is_fixed_asset` allein bucht nichts; `ArticleFixedAssetHooks::postsDepreciation()` bleibt `false` (Ledger-AfA nur über Anlagenbuch-Vorschau/Freigabe).
7. Bestehenden Anschaffungsrechner **nicht** zum Inventar umbauen — bleibt Orientierungs-Tool.
8. UI: `/app?page=…` wie übrige Buchhaltung — `.dg-wrap` · `.dg-page-header(--toolbar)` · `.dg-panel` · `.dg-form` / `.dg-table` · Buttons `.dg-button*`.
9. Reihenfolge: **AF0 → AF1 → … → AF10** (nicht springen).

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **Umfang Welle 1:** Anlagenkarte + Liste + **lineare Jahres-AfA** (inkl. **GWG ≤ 800 € netto** und **IT-Sofort** laut `AfaCatalog`) + **Abgang/Verkauf**. |
| E2 | **Herkunft:** manuell anlegen **und** Vorschlag aus **gebuchtem Eingangsbeleg** — nur nach Bestätigung; **keine Auto-Buchung**, keine stille Karte. |
| E3 | Optional **Artikel** verknüpfen (`article_id`); Stamm AP6 bleibt Quelle für Preset/ND-Vorschlag. |
| E4 | AfA nur nach **expliziter Freigabe** (Vorschau → Buchen). Jahresabschluss-Checkliste verweist darauf. |
| E5 | Ledger-`source`: `depreciation` (AfA) und `asset_disposal` (Abgang), analog `closing`. Storno = Gegenbuchung; gesperrtes Jahr = keine neuen AfA/Abgänge. |
| E6 | UI-Seiten: `buchhaltung-anlagenbuch` (Liste) + Formular (gleiche Page mit `action=` oder `buchhaltung-anlagenbuch-form` — ein Muster wie Belege wählen in AF3). Menü unter Buchhaltung neben Anschaffungsrechner. |
| E7 | **Raus Welle 1:** PSD2 · neuer Kontenrahmen · degressive/Sonder-AfA · Sammelposten · E-Bilanz/KSt/GewSt · Buchungskonto-Lexoffice-Feinschliff (veraltet). |
| E8 | SKR03/04: Bestand-/Aufwandskonten = **Instanz-Defaults + wählbar** aus Chart (Tabelle unten); kein Hardcode Kundenfirma. |

### Status

| ID | Status |
|----|--------|
| AF0 | [x] 2026-12-18 Plan + Verweise TODOS / IQ-STROM D1 / ARTIKEL / buchhaltung-todo |
| AF1 | [x] 2026-12-18 Datenmodell Spec + Migration `175_fixed_assets.sql` |
| AF2 | [x] 2026-12-18 Repository/Service CRUD Karte (ohne Ledger) |
| AF3 | [x] 2026-12-18 UI Liste + Formular Katalog |
| AF4 | [x] 2026-12-18 Artikel-Verknüpfung optional |
| AF5 | [x] 2026-12-18 Beleg-Vorschlag (Bestätigung → Karte) |
| AF6 | [x] 2026-12-18 Lineare AfA + GWG/Sofort (Berechnung + Selftest) |
| AF7 | [x] 2026-12-18 AfA-Vorschau → Ledger buchen |
| AF8 | [x] 2026-12-18 Abgang/Verkauf → Ledger `source=asset_disposal` |
| AF9 | [x] 2026-12-18 Jahresabschluss-Checkliste / Deep-Link |
| AF10 | [x] 2026-12-18 Closeout Docs + TODOS + Smoke-Checkliste Mensch |

Token: 🟢 Docs · 🟡 Service/UI · 🔴 Ops/Ledger/Jahr

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).
2. **Ganzen** Plan `docs/ANLAGENBUCH-REST-PLAN.md` lesen. Danach **nur** die genannte Mini-ID.
3. Nur diese Mini-ID implementieren (Lieferobjekte im Prompt).
4. Testen (Selftest und/oder Smoke laut Ziel).
5. Dokumentation: Plan-Statushaken `[x]` + nötige Docs.
6. Commit, Push, Pull-Request. **Nicht mergen.**

---

## Spec · Datenmodell (Ist AF1 — Migration `175_fixed_assets.sql`)

> Verbindlich in Code: `database/migrations/175_fixed_assets.sql` · Heuristik `MigrationRunner` (`dg_fixed_assets` + `dg_fixed_asset_events`).

### Entscheidung Events vs. nur Posting-Meta

| Option | AF1 |
|--------|-----|
| Nur Meta an `dg_ledger_postings` | ❌ — Idempotenz (Anlage+Jahr) und Prüfkette ohne Ledger-Schema-Erweiterung unsauber |
| Hilfstabelle `dg_fixed_asset_events` + `manual_batch_id` als Posting-Ref | ✅ — GoBD-fähig, Unique `(asset_id, kind, fiscal_year)`, kein ALTER am Journal in AF1 |

Ledger-Zeilen selbst kommen erst mit AF7/AF8 (`source` = `depreciation` / `asset_disposal`); Events speichern den Batch-Bezug, sobald gebucht.

### Tabelle `dg_fixed_assets` (Anlagenkarte)

| Feld | Typ / Hinweis |
|------|----------------|
| `id` | PK `INT UNSIGNED` |
| `asset_number` | `VARCHAR(32)` UNIQUE — Instanz-Nummer |
| `name` | `VARCHAR(255)` |
| `status` | `VARCHAR(16)` Default `active` — Welle 1: `active` · `disposed` |
| `acquisition_date` | `DATE` Anschaffung/Inbetriebnahme |
| `acquisition_cost_net` | `DECIMAL(12,2)` AK netto (AfA-Bemessung) |
| `useful_life_years` | `SMALLINT UNSIGNED` Default 1 |
| `afa_method` | `VARCHAR(24)` Default `linear` — `linear` · `gwg` · `it_immediate` |
| `afa_preset` | `VARCHAR(64)` optional, aus `AfaCatalog` |
| `asset_account` / `expense_account` | `VARCHAR(16)` Bestand / AfA-Aufwand (Chart) |
| `article_id` | optional FK → `dg_calendar_articles` `ON DELETE SET NULL` |
| `source_voucher_id` | optional FK → `dg_vouchers` `ON DELETE SET NULL` |
| `accumulated_depreciation` | `DECIMAL(12,2)` **Cache** für Listen/Restbuchwert; maßgeblich Events + Ledger |
| `disposed_at` / `disposal_note` | Abgang (`DATE` / `VARCHAR(500)`) |
| `created_at` / `updated_at` / `created_by` | Audit; `created_by` → `dg_users` `ON DELETE SET NULL` |

Restbuchwert (Ableitung, kein Spaltenzwang): `acquisition_cost_net − accumulated_depreciation` (≥ 0 in AF6/AF8).

### Tabelle `dg_fixed_asset_events`

| Feld | Typ / Hinweis |
|------|----------------|
| `id` | PK |
| `asset_id` | FK → `dg_fixed_assets` `ON DELETE CASCADE` |
| `kind` | `depreciation` · `disposal` |
| `fiscal_year` | Geschäftsjahr der Freigabe |
| `event_date` | Buchungs-/Ereignisdatum |
| `amount` | Betrag (AfA-Jahresbetrag bzw. Abgangs-relevant) |
| `manual_batch_id` | Posting-Ref → `dg_manual_journal_batches.id` (**ohne** FK) |
| `note` | optional |
| `created_at` / `created_by` | Audit |

Unique `uq_fixed_asset_event_year (asset_id, kind, fiscal_year)` → höchstens **eine** freigegebene Jahres-AfA (und höchstens ein Abgangs-Event gleichen Jahres) je Anlage — Anwendung Idempotenz AF7/AF8.

### Ledger (unverändert in AF1)

- AfA-/Abgangs-Buchungen später in `dg_ledger_postings` mit `source` = `depreciation` bzw. `asset_disposal`.
- Kein ALTER an `dg_ledger_postings` in AF1.

### Konten-Defaults (E8 — Orientierung, überschreibbar)

| Rolle | SKR03-Default (Ist-Seed) | SKR04 | Hinweis |
|-------|--------------------------|-------|---------|
| Bestand z. B. BGA/Pkw | z. B. `0320` Pkw o. ä. aus Chart | Instanz-Chart wählen | Nutzer wählt Konto aus Chart-Suche |
| AfA-Aufwand | `6000` Abschreibungen auf Sachanlagen | entspr. SKR04-Äquivalent im Chart | Seed-Hinweis „AfA / GWG“ |
| Abgang | Bestandskonto + Erlöse/Restbuchwert je Vorschau AF8 | — | Kein stilles GuV-Raten ohne Vorschauzeilen |

Defaults nur vorschlagen; Speichern nur mit gewähltem, im Chart existierendem Konto.

### Berechnung (AF6)

| Methode | Regel Welle 1 |
|---------|----------------|
| `linear` | Jahresbetrag ≈ AK / ND; anteilig ab Anschaffungsmonat (pro rata temporis, kaufmännisch auf Cent); Restbuchwert ≥ 0 |
| `gwg` | Netto ≤ `AfaCatalog::GWG_NETTO_LIMIT` (800) → voller Betrag im Anschaffungsjahr, sonst ablehnen/auf linear umstellen (UI-Hinweis) |
| `it_immediate` | IT-Preset/`AfaCatalog`-Hinweis Sofort → voller Betrag im Anschaffungsjahr (wie Rechner-Orientierung) |

Keine degressive AfA, keine Sonder-AfA, kein Sammelposten in Welle 1.

---

## Mini-IDs — Tabelle

| ID | Ziel | Token | Prompt |
|----|------|-------|--------|
| **AF0** | Dieser Plan existiert; Verweise in `TODOS.md`, D1 in `IQ-STROM-HETZNER-TODO.md`, ARTIKEL-Plan, `buchhaltung-todo.html`. Kein Feature-PHP. | 🟢 | unten |
| **AF1** | ✅ Migration `175_fixed_assets.sql` + Spec final: `dg_fixed_assets` + `dg_fixed_asset_events`; `MigrationRunner`; Schema-Notiz hier. Kein UI, kein Ledger-Buchen. | 🟢🟡 | unten |
| **AF2** | ✅ Repository/Service: anlegen, lesen, aktualisieren, listen (Filter status/Jahr); Validierung Pflichtfelder; Selftest ohne Ledger. | 🟡 | unten |
| **AF3** | ✅ UI Liste + Formular unter `/app?page=buchhaltung-anlagenbuch` (+ `buchhaltung-anlagenbuch-form`); Menü-Eintrag; Katalog-Klassen; Guard grün. Noch keine AfA-Buchung, kein Beleg-Vorschlag. | 🟡 | unten |
| **AF4** | ✅ Optional `article_id`: Suche/Zuordnung; Prefill Preset/ND aus AP6 wenn gesetzt; Hinweis „noch keine Abschreibung allein durch Artikel“. Selftest. | 🟡 | unten |
| **AF5** | ✅ Aus gebuchtem **Eingangsbeleg**: Vorschlagsliste / Panel → Nutzer bestätigt → Karte mit `source_voucher_id` + Kosten/Datum-Prefill. Kein Auto, kein Journal aus diesem Schritt. Selftest. | 🟡 | unten |
| **AF6** | ✅ Reine Berechnung: linear / GWG / IT-Sofort für ein Jahr; Fixture-Selftest Cent-genau; noch **kein** Insert in Ledger. | 🟡 | unten |
| **AF7** | ✅ AfA-Vorschau (Tabelle Beträge/Konten) → Button buchen → `source=depreciation`; Blockade wenn Jahr `closed`; Idempotenz je Anlage+Jahr. Selftest. | 🟡🔴 | unten |
| **AF8** | ✅ Abgang: Status `disposed`, Vorschau Restbuchwert/Buchungssätze → bestätigen → `source=asset_disposal`. Keine AfA nach Abgang. Selftest. | 🟡🔴 | unten |
| **AF9** | ✅ `FiscalCloseService`-Checkliste: Punkt „AfA prüfen/freigeben“ mit Link zur Anlagenbuch-Seite (Jahr-Filter); `closeYear` unverändert ohne Auto-AfA. | 🟡 | unten |
| **AF10** | ✅ Closeout: Statushaken; `TODOS.md` / D1 / ARTIKEL-Zeile; Smoke-Checkliste Mensch; keine Secrets. | 🟢 | ✅ 2026-12-18 |

---

## Prompts (nummeriert — 1:1 kopieren)

### AF0

```
Nur Mini-ID AF0 laut docs/ANLAGENBUCH-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan docs/ANLAGENBUCH-REST-PLAN.md lesen. Nur: Plan existiert, Status AF0 [x], Verweise in docs/TODOS.md, D1 in docs/IQ-STROM-HETZNER-TODO.md, Hinweis in docs/ARTIKEL-EIGENSCHAFTEN-PLAN.md, buchhaltung-todo.html (Anlagenbuch + §8 Buchungskonto veraltet/erledigt).
3. Kein Feature-PHP, keine UI-Seiten.
4. Test: Links stimmen.
5. Dokumentation: AF0 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Tokenarmer Einstieg Anlagenbuch — Plan und Docs zeigen auf AF*.
```

### AF1

```
Nur Mini-ID AF1 laut docs/ANLAGENBUCH-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan lesen. Danach nur AF1 — keine anderen Mini-IDs.
3. Nur AF1: Migration für dg_fixed_assets (± Event-Tabelle laut Spec); MigrationRunner; Spec-Abschnitt im Plan an Ist angleichen. Kein UI, kein Ledger-Buchen.
4. Test: Migration läuft auf leerer/Dev-DB oder Selftest „Tabelle existiert“.
5. Dokumentation: AF1 [x] + Schema-Notiz.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Persistenz-Gerüst für Anlagenkarten ohne Buchungslogik.
```

### AF2

```
Nur Mini-ID AF2 laut docs/ANLAGENBUCH-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan lesen. Danach nur AF2.
3. Nur AF2: Repository/Service CRUD + Liste/Filter; Validierung (Datum, Kosten, ND, Methode, Konten-Strings); Selftest. Kein UI, kein Ledger.
4. Test: Selftest grün.
5. Dokumentation: AF2 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Karten speicherbar und lesbar ohne Oberfläche.
```

### AF3

```
Nur Mini-ID AF3 laut docs/ANLAGENBUCH-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan lesen. Danach nur AF3.
3. Nur AF3: Page buchhaltung-anlagenbuch Liste + Formular; index.php Routing; MenuRegistry; UI-Katalog (.dg-wrap, page-header, panel, form, table, buttons); Guard php bin/ui-form-spacing-selftest.php. Keine AfA-Buchung, kein Beleg-Vorschlag, optional noch ohne Artikel-Widget (AF4).
4. Test: Guard grün; Seite lädt mit Host-Header/Dev.
5. Dokumentation: AF3 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Einheitliche Buchhaltungs-UI für Anlagenliste und -karte.
```

### AF4

```
Nur Mini-ID AF4 laut docs/ANLAGENBUCH-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan lesen. Danach nur AF4.
3. Nur AF4: optional article_id zuordnen; Prefill aus AP6; Endnutzer-Hinweis ohne Plan-Codes; Selftest. Kein Ledger.
4. Test: Selftest grün.
5. Dokumentation: AF4 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Artikelstamm und Anlagenkarte sind verknüpfbar, ohne still zu buchen.
```

### AF5

```
Nur Mini-ID AF5 laut docs/ANLAGENBUCH-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan lesen. Danach nur AF5.
3. Nur AF5: Vorschlag aus gebuchtem Eingangsbeleg; Bestätigung legt Karte an (source_voucher_id, Prefill); Ablehnen legt nichts an. Kein Auto, kein Journal aus AF5. Selftest mit Fixture/Mock-Beleg wo machbar.
4. Test: Selftest grün; ohne Bestätigung keine neue Karte.
5. Dokumentation: AF5 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Beleg kann Anlage vorschlagen — Mensch entscheidet.
```

### AF6

```
Nur Mini-ID AF6 laut docs/ANLAGENBUCH-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan lesen. Danach nur AF6.
3. Nur AF6: Berechnungs-Service linear / gwg / it_immediate für ein Geschäftsjahr; Fixture-Selftest (Cent). Kein Ledger-Insert.
4. Test: Selftest grün.
5. Dokumentation: AF6 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Nachvollziehbare Jahresbeträge vor dem Buchen.
```

### AF7

```
Nur Mini-ID AF7 laut docs/ANLAGENBUCH-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan lesen. Danach nur AF7.
3. Nur AF7: Vorschau-UI + Buchen source=depreciation; closed year blockiert; eine AfA je Anlage+Jahr; Selftest. ArticleFixedAssetHooks-Doku/postsDepreciation nur anpassen wenn Spec das verlangt (sonst Notiz).
4. Test: Selftest grün; Postings in Journal/Kontenübersicht nachvollziehbar.
5. Dokumentation: AF7 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: AfA landet nur nach Bestätigung im Ledger.
```

### AF8

```
Nur Mini-ID AF8 laut docs/ANLAGENBUCH-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan lesen. Danach nur AF8.
3. Nur AF8: Abgang/Verkauf — Vorschau → Bestätigung → status disposed + source=asset_disposal; keine weitere AfA. Selftest.
4. Test: Selftest grün.
5. Dokumentation: AF8 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Abgang ist prüfbar gebucht und Karte abgeschlossen.
```

### AF9

```
Nur Mini-ID AF9 laut docs/ANLAGENBUCH-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan lesen. Danach nur AF9.
3. Nur AF9: FiscalCloseService-Checkliste Eintrag + Link zur Anlagenbuch-Seite (Jahr); closeYear ohne Auto-AfA belassen. Kein neues E-Bilanz-Feature.
4. Test: Checkliste zeigt Punkt; Selftest oder kurzer Unit-Check.
5. Dokumentation: AF9 [x].
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Vor Jahressperre ist AfA als Prüfpunkt sichtbar.
```

### AF10

```
Nur Mini-ID AF10 laut docs/ANLAGENBUCH-REST-PLAN.md.
1. Git aktualisieren (fetch/pull master).
2. Ganzen Plan lesen. Danach nur AF10.
3. Nur AF10: Closeout — AF*-Haken; TODOS.md Next; D1-Zeile IQ-STROM; ARTIKEL-Plan Anlagenbuch-Zeile; Smoke-Checkliste Mensch (Karte anlegen → AfA freigeben → Abgang Stichprobe). Kein Feature-PHP außer Doc-Fixes.
4. Test: Checkliste im Plan notiert.
5. Dokumentation: AF10 [x] + Smoke-Notiz.
6. Commit, Push, Pull-Request. Nicht mergen.
Ziel: Welle 1 Anlagenbuch ist dokumentiert und abnahmefähig.
```

---

## Abgrenzung

| Thema | Wo |
|-------|-----|
| E-Bilanz / KSt / GewSt / USt-Jahreserklärung | D1 Rest (nicht AF*) |
| PSD2 Bank-API | D2 — später, bewusst teuer |
| Neuer Kontenrahmen | später |
| Buchungskonto „wie Lexoffice“ Feinschliff | veraltete Checklisten-Pill — kein eigener Plan |
| Anschaffungsrechner | bleibt Orientierungs-Tool |
| Degressive / Sonder-AfA / Sammelposten | nach Welle 1, neuer Auftrag |

---

## Anker Code (Ist vor AF1+)

| Datei / Ort | Rolle |
|-------------|--------|
| `src/Accounting/Acquisition/AfaCatalog.php` | Presets, ND, GWG-Limit |
| `src/Accounting/Acquisition/ArticleFixedAssetHooks.php` | AP6 Stamm, `postsDepreciation()=false` |
| `src/Accounting/Acquisition/AcquisitionCompareService.php` | nur Rechner |
| `views/modules/buchhaltung-anschaffungsrechner.php` | Rechner-UI |
| `src/Accounting/FiscalYearService.php` | Jahressperre / closing |
| `src/Accounting/FiscalCloseService.php` | Pre-Close-Checkliste |
| `src/Accounting/LedgerPostingService.php` | Vorbild Postings |
| `src/Menu/MenuRegistry.php` | Buchhaltung-Menü |
| Migration `165_article_fixed_asset.sql` | Artikel-Flags |
| Migration `175_fixed_assets.sql` | Anlagenkarte + Events (AF1) |
| `FixedAssetRepository` / `FixedAssetService` | CRUD + Validierung (AF2); Artikel-Link/Prefill (AF4); Beleg-Vorschlag accept/reject (AF5); Selftests `bin/anlagenbuch-af2-selftest.php` · `bin/anlagenbuch-af4-selftest.php` · `bin/anlagenbuch-af5-selftest.php` |
| `FixedAssetDepreciationCalculator` | Jahres-AfA linear / GWG / IT-Sofort (AF6); Selftest `bin/anlagenbuch-af6-selftest.php` — kein Ledger |
| `FixedAssetDepreciationPostingService` | AfA-Vorschau + Freigabe Ledger `source=depreciation` (AF7); Closed-Year-Sperre; Event+Cache; Selftest `bin/anlagenbuch-af7-selftest.php` |
| `FixedAssetDisposalPostingService` | Abgang-Vorschau + Freigabe Ledger `source=asset_disposal` (AF8); Status `disposed`; keine AfA danach; Selftest `bin/anlagenbuch-af8-selftest.php` |
| `FiscalCloseService::itemFixedAssetDepreciation` | Pre-Close-Punkt „AfA prüfen/freigeben“ + Deep-Link `buchhaltung-anlagenbuch&year=&afa_year=` (AF9); Selftest `bin/anlagenbuch-af9-selftest.php` — `closeYear` ohne Auto-AfA |
| `views/modules/buchhaltung-anlagenbuch.php` | Liste + Filter (AF3) + Beleg-Vorschläge (AF5) + AfA-Vorschau/Buchen (AF7) |
| `views/modules/buchhaltung-anlagenbuch-form.php` | Anlegen / Bearbeiten Stammdaten (AF3) + Artikel-Verknüpfung (AF4) + Herkunftsbeleg (AF5) + Abgang-Vorschau/Buchen (AF8) |

---

## Serie

**AF0–AF10 ✅ geschlossen.** Kein neuer AF*-Startprompt.  
Weiter: **C3 / IC8–IC11** · LDAP LT9b–d · ERiC/C1 · optional L10.  
Außerhalb Welle 1: degressive/Sonder-AfA/Sammelposten · E-Bilanz/KSt/GewSt (D1 Rest) — eigener Auftrag.

## AF10 — Closeout

> Nur Docs. Kein Feature-PHP. Keine Secrets.  
> **Erledigt 2026-12-18.**

### Checklist

1. [x] Alle AF0–AF10 Statushaken `[x]`.
2. [x] [`TODOS.md`](TODOS.md): Anlagenbuch-Welle 1 geschlossen; Next ohne AF*-Default.
3. [x] [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) D1-Zeile Anlagenbuch **AF0–AF10 ✅**.
4. [x] [`ARTIKEL-EIGENSCHAFTEN-PLAN.md`](ARTIKEL-EIGENSCHAFTEN-PLAN.md) Anlagenbuch-Zeile **AF0–AF10 ✅**.
5. [x] `docs/buchhaltung-todo.html` §9 Anlagenbuch auf erledigt.
6. [x] Smoke-Checkliste Mensch (unten) notiert; Abnahme nach Deploy/Merge.

### Smoke-Checkliste Mensch (Dev `ganz-om.de`)

Eingeloggt unter Buchhaltung → Anlagenbuch. Stichprobe nach Deploy von AF0–AF9-Code:

| # | Stichprobe | Erwartung |
|---|------------|-----------|
| 1 | Seite `/app?page=buchhaltung-anlagenbuch` | Liste lädt; Katalog-UI (Header/Panel/Tabelle); Filter Status/Jahr bedienbar |
| 2 | Neue Anlagenkarte anlegen (manuell) | Formular speichert; Karte in Liste; kein Ledger allein durch Speichern |
| 3 | Optional: Artikel zuordnen | Prefill Preset/ND möglich; Hinweis ohne Plan-Codes; keine Auto-AfA |
| 4 | Optional: Vorschlag aus gebuchtem Eingangsbeleg | Bestätigung legt Karte mit Herkunftsbeleg an; Ablehnen legt nichts an |
| 5 | AfA-Vorschau für ein offenes Jahr → freigeben | Vorschau zeigt Beträge/Konten; nach Bestätigung Postings `source=depreciation`; zweite Freigabe gleiches Jahr blockiert/idempotent |
| 6 | Geschlossenes Geschäftsjahr | Keine neue AfA-Freigabe |
| 7 | Abgang/Verkauf Stichprobe | Vorschau Restbuchwert → bestätigen → Status abgegangen + Ledger `source=asset_disposal`; danach keine weitere AfA |
| 8 | Jahresabschluss-Checkliste | Punkt „AfA prüfen/freigeben“ mit Link zum Anlagenbuch (Jahr); `closeYear` bucht AfA nicht still |

Offline-Selftests (Agent/CI, kein Ersatz für UI-Smoke): `bin/anlagenbuch-af2-selftest.php` … `bin/anlagenbuch-af9-selftest.php`.

### Kurzfazit AF10

| Feld | Wert |
|------|------|
| Serie | **AF0–AF10 ✅** (Karte · lineare AfA/GWG/IT · Beleg-Vorschlag · Ledger-AfA · Abgang · Abschluss-Checkliste) |
| Persistenz | Migration `175_fixed_assets.sql` · Events + Unique Anlage+Jahr |
| GoBD | Keine stille Karte · keine Auto-AfA · Vorschau → Freigabe → Ledger |
| Offen außerhalb AF* | Degressive/Sonder-AfA/Sammelposten · E-Bilanz/KSt/GewSt · PSD2 |
