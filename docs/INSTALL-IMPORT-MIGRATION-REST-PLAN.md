# Install-Interview · Massenimporte · GEX — Mini-ID-Plan

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Ziel: Wechsler (Lexware / Lexoffice / Sage / Buhl / DATEV-Export) und GEX-Kunden durchlaufen bei `/install.php` ein **verständliches Interview**: Dateien hochladen → alles als **Vorschlag/Staging** → nach Login **Speichern / Übernehmen** (einzeln oder Massen).  
> Verwandt: [`IMPORT-FORMATE.md`](IMPORT-FORMATE.md) · [`LEXOFFICE-DG-MIGRATION.md`](LEXOFFICE-DG-MIGRATION.md) · Kontakt CI* · Belege BM* / BI* · Shared-Core SI* [`KDV-BETREIBER-REST-PLAN.md`](KDV-BETREIBER-REST-PLAN.md) · IQ-Träger [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md)  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md)

Stand: **2026-12-17** — **IM0–IM12 ✅** (Closeout)

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt **ausführen/implementieren**.
2. Den **ganzen** Plan lesen (Regeln, Entscheidungen, Tabelle, eigener Prompt). Andere IDs **nicht** bauen.
3. Kein Tenant-Hardcode, keine Secrets in Git, **keine Plan-Codes** (`IM3`, `BM9` …) in Endnutzer-UI.
4. **GoBD:** Importierte Belege behalten Quelldaten (Nummer, Beträge, Status-Hinweis „aus Altsystem“), werden aber **nicht** still gebucht. Wirksamkeit in DG erst nach **Übernehmen**.
5. Installation = **Interview + Staging**. Freigabe = laufendes CRM (Listen + Massenaktion).
6. Bestehende Wege nicht zerstören: CI* Kontakt-Staging, BM* Beleg-Tabelle, BI2 Datei→Entwurf, BI9 DATEV EXTF (manuell).
7. **GEX = Soll** für neue Instanzen; All-Inkl-KAS nur Legacy-Pfad.
8. Reihenfolge: **IM0 → IM1 → …** (nicht springen). Website-Import erst nach Spec **IM8**.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **Interview bei Install:** alle Massenimporte optional im Wizard wählbar (Häkchen + Datei + Quellsystem). |
| E2 | **Kein Auto-Fertig:** nach Wizard sind Daten nur in Staging / Vorschlagslisten. Admin sieht Freigabe-Hinweise (Attention / gelbes Quadrat). |
| E3 | **Freigabe-Aktionen:** Stammdaten → **Speichern**; Belege/OPOS/Website-Seiten → **Übernehmen** (einzeln + Mehrfach). Rest bleibt mit Vorschlägen sichtbar. |
| E4 | **Belege aus Altsystem:** auch festgeschriebene/verbuchte Historie darf importiert und angezeigt werden — in DG höchstens Entwurf/Vorschlag, nie Auto-Journal. |
| E5 | **OPOS/Tabellen-Belege** im Install nutzen dieselbe Prüflogik wie **BM\*** (Staging → Listen → Übernehmen). |
| E6 | **DATEV EXTF / Volljournal** nicht still im Installer; Hinweis + später BI9. |
| E7 | **Hosting-Erkennung:** Shared Core (`DG_INSTANCE_ROOT` ≠ `DG_ROOT`) → **GEX-Pfad** (DB vorbereitet / bestehend; kein KAS-Zwang). Full-Tree → Legacy All-Inkl-KAS möglich. |
| E8 | **SMTP:** nicht hart auf `*.kasserver.com`; GEX: Hosting-/Mailcow-Felder oder „später“. |
| E9 | **Domain-Interview:** All-Inkl nur nennen, wenn Provider wirklich erkannt; sonst hosting-neutral. |
| E10 | **Website-Import:** eigenes Modul — Upload (ZIP/HTML) und/oder URL → Entwurfsseiten; Wartung bleibt an bis bewusste Freigabe. |
| E11 | **Presets:** Lexware, Lexoffice/sevDesk, DATEV, Excel + neu **Sage**, **Buhl** (Spalten-Aliasse). |
| E12 | Produktivdaten nie ins Git; Fixtures unter `docs/testdata/import-fixtures/`. |
| E13 | Testträger später: frische `office.iqstrom.com` auf GEX (eigener Cutover) — **nicht** still All-Inkl-Daten löschen; IQ All-Inkl laut Auftrag ohne Sicherungspflicht. |

### Status

| ID | Status |
|----|--------|
| IM0 | [x] 2026-12-17 Plan + TODOS + IMPORT-FORMATE-Verweis |
| IM1 | [x] 2026-12-17 Docs: Interview-Modell + Abgrenzung Install↔CRM |
| IM2 | [x] 2026-12-17 GEX-DB-Schritt im Installer (kein KAS-Zwang) |
| IM3 | [x] 2026-12-17 SMTP hosting-neutral |
| IM4 | [x] 2026-12-17 Domain-/Provider-Texte hosting-neutral |
| IM5 | [x] 2026-12-17 Presets Sage + Buhl |
| IM6 | [x] 2026-12-17 Install: Tabellen-Belege → Staging (BM*-Logik) |
| IM7 | [x] 2026-12-17 Nach-Login Freigabe-Hub / Attention für offene Import-Listen |
| IM8 | [x] 2026-12-17 Website-Import Spec (nur Docs) |
| IM9 | [x] 2026-12-17 Website-Import Staging (Upload/URL → Staging) |
| IM10 | [x] 2026-12-17 Website-Import Freigabe-UI |
| IM11 | [x] 2026-12-17 Fixtures + Offline-Selftests Welle |
| IM12 | [x] 2026-12-17 Closeout Docs + TODOS · IQ-Frisch-Notiz |

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).
2. **Ganzen** Plan `docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md` lesen. Danach **nur** die genannte Mini-ID.
3. Nur diese Mini-ID implementieren.
4. Testen (Selftest und/oder Smoke laut Ziel).
5. Plan-Statushaken `[x]` + nötige Docs.
6. Commit, Push, Pull-Request. **Nicht mergen.**

---

## Mini-IDs — Tabelle

| ID | Ziel | Prompt |
|----|------|--------|
| **IM0** | Dieser Plan existiert; `TODOS.md` und `IMPORT-FORMATE.md` verweisen darauf. Kein PHP. | unten |
| **IM1** | Kurzer Abschnitt in `IMPORT-FORMATE.md` (+ Verweis `LEXOFFICE-DG-MIGRATION.md`): Install = Interview/Staging; Freigabe nach Login; Belege behalten Daten ohne Auto-Buchen; Module-Liste (Kontakte, Artikel, Belege/OPOS, Mitarbeiter, Termine/Stunden, Bank, Website). Nur Docs. | unten |
| **IM2** | `bin/install.php` Schritt Datenbank: bei Shared Core **kein** KAS-Pflichtpfad. Default sinnvoll „bestehende/vorbereitete DB“; Texte ohne All-Inkl-Zwang. KAS-UI nur Full-Tree/Legacy. Selftest oder Guard: Shared-Core-Zweig erkennt `DG_INSTANCE_ROOT`. | unten |
| **IM3** | SMTP-Konfiguration im Installer: Host frei eingeben / sinnvoller Default je Hosting; **kein** hartes `kasLogin.kasserver.com` auf GEX. Hinweis „Postfach muss existieren“. | unten |
| **IM4** | Domain-Interview-Texte: Provider-Hinweis All-Inkl nur bei Erkennung; sonst neutral (DNS/Transfer). Kein Feature-Umbau Domain-Logik außer Text/Klarheit. | unten |
| **IM5** | `InstallImportSourcePresets` (+ Kontakt-Aliasse): Quellen **Sage** und **Buhl** inkl. Kurzanleitung „wo exportieren“. Fixture-CSV je eine Demo-Zeile. Selftest. | unten |
| **IM6** | Install-Belege **Tabelle** (CSV/xlsx): Upload im Wizard schreibt **BM\*-kompatibles Staging** (oder gemeinsamen Store), **kein** stilles `createDraft`/Buchen. PDF/XML-Weg BI2 bleibt parallel wählbar. Selftest mit Fixture. | unten |
| **IM7** | Nach erstem Login: sichtbare **Freigabe**-Einstiege für offene Install-/Import-Staging (Summary + Links zu Kontakten/Belegen/Website). Attention/gelbes Quadrat wo Menü existiert. Keine Plan-Codes in Labels. | unten |
| **IM8** | Spec Website-Import: Eingaben (ZIP mit HTML/Assets und/oder Start-URL), Ergebnis Entwurfsseiten in CRM-Website, Wartung an, keine Live-Publish ohne Übernehmen, Grenzen (kein 1:1-WordPress-Theme). Nur Docs in diesem Plan + Kurz in `IMPORT-FORMATE.md`. | unten |
| **IM9** | Website-Import Staging implementieren laut IM8 (Service + Storage unter Instanz-`storage/`, Selftest mit Mini-Fixture HTML). Keine Live-Publish. | unten |
| **IM10** | UI Freigabe Website: Liste Entwurfsseiten aus Import → Übernehmen / Verwerfen / Bearbeiten; Katalog-UI. | unten |
| **IM11** | Offline-Selftest-Suite + Fixtures-README für IM5–IM9 (soweit gebaut). | unten |
| **IM12** | Closeout: Statushaken, `TODOS.md`, `IMPORT-FORMATE.md`; Kurznotiz IQ: Frisch-Install auf GEX als Testträger möglich (Cutover eigener Auftrag). | unten |

---

## Modul-Priorität (Interview-Reihenfolge)

| Prio | Modul | Install | Freigabe |
|------|-------|---------|----------|
| 1 | Kontakte | Upload + Preset | Speichern (CI*-Listen) |
| 2 | Artikel & Leistungen | Upload | Speichern |
| 3 | Belege/OPOS Tabelle (+ optional PDF) | Staging | Übernehmen → Entwürfe |
| 4 | Mitarbeiter | Upload | Speichern |
| 5 | Bank (Stammdaten / später CAMT) | optional | Bankabgleich |
| 6 | Termine / Stunden | optional | Speichern |
| 7 | Website | Upload/URL (IM8–10) | Übernehmen Entwurfsseiten |
| — | DATEV-Journal | **nicht** Auto | BI9 manuell |

**Endnutzer-Klartext (Soll):**  
„Wir übernehmen Ihre Dateien als Vorschläge. Gespeichert oder übernommen wird erst, wenn Sie auf Speichern bzw. Übernehmen klicken.“

---

## Prompts (nummeriert — 1:1 kopieren)

### IM0

```
Nur Mini-ID IM0 laut docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md.
1. git fetch / pull master.
2. Ganzen Plan lesen.
3. TODOS.md: Plan in aktive Liste + Kurz in Nächste Session / Prioritäten.
4. IMPORT-FORMATE.md: eine Zeile/Abschnitt Verweis auf diesen Plan (Install-Interview / Migration).
5. Plan-Status IM0 [x] mit Datum.
6. Kein PHP. Commit + PR, nicht mergen.
```

### IM1

```
Nur Mini-ID IM1 laut docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md.
1. git fetch / pull master.
2. Ganzen Plan lesen.
3. IMPORT-FORMATE.md: Abschnitt Install-Interview vs. Freigabe nach Login; Modul-Tabelle; GoBD-Satz zu Belegen (Daten behalten, kein Auto-Buchen). Kurzverweis LEXOFFICE-DG-MIGRATION.md.
4. Kein PHP außer Doc-Fixes.
5. IM1 [x]. Commit + PR, nicht mergen.
```

### IM2

```
Nur Mini-ID IM2 laut docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md.
1. git fetch / pull master.
2. Ganzen Plan lesen.
3. bin/install.php: Shared-Core-Erkennung → kein KAS-Zwang; Default bestehende/vorbereitete DB; Legacy-KAS nur Full-Tree. Texte ohne All-Inkl-Pflicht auf GEX.
4. Selftest/Guard wo sinnvoll (Offline).
5. IM2 [x]. Commit + PR, nicht mergen.
```

### IM3

```
Nur Mini-ID IM3 laut docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md.
1. git fetch / pull master.
2. Ganzen Plan lesen.
3. SMTP im Installer hosting-neutral (kein hartes kasserver auf GEX).
4. Kurz testen / Selftest falls vorhanden.
5. IM3 [x]. Commit + PR, nicht mergen.
```

### IM4

```
Nur Mini-ID IM4 laut docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md.
1. git fetch / pull master.
2. Ganzen Plan lesen.
3. Domain-Interview-Texte hosting-neutral; All-Inkl nur bei erkanntem Provider.
4. IM4 [x]. Commit + PR, nicht mergen.
```

### IM5

```
Nur Mini-ID IM5 laut docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md.
1. git fetch / pull master.
2. Ganzen Plan lesen.
3. Presets Sage + Buhl in InstallImportSourcePresets + Aliasse; Demo-Fixtures; Selftest.
4. IM5 [x]. Commit + PR, nicht mergen.
```

### IM6

```
Nur Mini-ID IM6 laut docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md.
1. git fetch / pull master.
2. Ganzen Plan lesen.
3. Install-Upload Tabellen-Belege → BM*-Staging, kein Auto-Draft/Buchen. PDF/XML-Weg parallel belassen.
4. Selftest mit Fixture.
5. IM6 [x]. Commit + PR, nicht mergen.
```

### IM7

```
Nur Mini-ID IM7 laut docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md.
1. git fetch / pull master.
2. Ganzen Plan lesen.
3. Nach-Login Freigabe-Einstieg für offene Import-Staging (Summary/Links/Attention). Katalog-UI. Keine Plan-Codes in Labels.
4. Selftest wo sinnvoll.
5. IM7 [x]. Commit + PR, nicht mergen.
```

### IM8

```
Nur Mini-ID IM8 laut docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md.
1. git fetch / pull master.
2. Ganzen Plan lesen.
3. Nur Docs: Website-Import Spec in diesem Plan (Eingabe/Ergebnis/Grenzen) + Kurz IMPORT-FORMATE.md.
4. Kein PHP. IM8 [x]. Commit + PR, nicht mergen.
```

### IM9

```
Nur Mini-ID IM9 laut docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md.
1. git fetch / pull master.
2. Ganzen Plan lesen (inkl. IM8 Spec).
3. Website-Import Staging laut Spec; Storage unter Instanz; Selftest Mini-HTML-Fixture.
4. Keine Live-Publish. IM9 [x]. Commit + PR, nicht mergen.
```

### IM10

```
Nur Mini-ID IM10 laut docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md.
1. git fetch / pull master.
2. Ganzen Plan lesen.
3. Freigabe-UI Website-Import (Übernehmen/Verwerfen/Bearbeiten), Katalog-UI.
4. IM10 [x]. Commit + PR, nicht mergen.
```

### IM11

```
Nur Mini-ID IM11 laut docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md.
1. git fetch / pull master.
2. Ganzen Plan lesen.
3. Offline-Suite + Fixtures-README für gebaute IM5–IM9.
4. IM11 [x]. Commit + PR, nicht mergen.
```

### IM12

```
Nur Mini-ID IM12 laut docs/INSTALL-IMPORT-MIGRATION-REST-PLAN.md.
1. git fetch / pull master.
2. Ganzen Plan lesen.
3. Closeout Statushaken; TODOS; IMPORT-FORMATE; Kurznotiz IQ-Frisch-Install GEX als Testträger (Cutover = eigener Auftrag).
4. Kein Feature-PHP außer Doc-Fixes. IM12 [x]. Commit + PR, nicht mergen.
```

---

## Website-Import — Spec (IM8)

> Verbindlich für **IM9** (Staging) und **IM10** (Freigabe-UI). Kein PHP in IM8.  
> Fachentscheidung **E10**. Wartungsmodus: ein Renderer, Kontakt aus CRM — [`AGENTS.md`](../AGENTS.md) §3.

### Zweck

Alte Firmenwebsite (statisches HTML / Export / öffentliche Startseite) als **Vorschläge** in die CRM-Website übernehmen — Inhalt prüfen, dann bewusst **Übernehmen**. Kein stilles Live-Schalten, kein Theme-Klon.

### Ablauf (Install → CRM)

| Schritt | Ort | Ergebnis |
|---------|-----|----------|
| 1. Modul „Website“ anhaken | `/install.php` Interview | optional; ohne Upload/URL = übersprungen |
| 2. ZIP und/oder Start-URL | Install (oder später gleicher Service im CRM) | Rohdaten → **Staging** unter Instanz-`storage/` (nicht Git) |
| 3. Parse / Mapping | Server (IM9) | Staging-Einträge: vorgeschlagene Seiten (Slug, Titel, grobe Blöcke, Asset-Refs) |
| 4. Freigabe | nach Login (IM10 + Freigabe-Hub) | **Übernehmen** / Verwerfen / Bearbeiten — einzeln oder Mehrfach |
| 5. Nach Übernehmen | `dg_website_pages` | Status **`draft`** (Entwurf); nie still `published` |
| 6. Öffentlich sichtbar | Admin Website + Wartung | Wartung bleibt **an**, bis bewusst abgeschaltet; Übernehmen ≠ DNS/Domain |

**Endnutzer-Klartext (Soll):**  
„Wir legen Ihre alten Seiten als Entwürfe an. Veröffentlicht und öffentlich erreichbar werden sie erst, wenn Sie das in der Website-Verwaltung freigeben — und der Wartungsmodus aus ist.“

### Eingaben

| Quelle | Format / Regeln |
|--------|-----------------|
| **ZIP** | Enthält `.html`/`.htm` (und optional `.css`/Bilder/Fonts) mit **relativen** Pfaden. Index/`index.html` → Vorschlag Startseite. Unterordner → eigene Seiten-Vorschläge (Slug aus Dateiname/Pfad, sanitisieren wie CRM-Slugs). Maximale Archivgröße und Dateianzahl: Ops-Defaults im Code (IM9), sensible Obergrenze, keine Riesen-Media-Libraries. |
| **Start-URL** | Eine HTTPS-URL (http nur wenn klar intern/Dev). Fetch der Startseite + **begrenzte** Folge-Links **nur same-origin** (Host der Start-URL). **Kein** blinder Voll-Crawl: feste Limits (max. Seiten, max. Tiefe, Timeout je Request, Gesamt-Timeout). Redirects begrenzt; keine Auth-Bypass, keine Login-Formulare ausfüllen. Robots/`nofollow` respektieren wo machbar; bei Fehler → Staging-Eintrag mit Hinweis, kein Abbruch der ganzen Installation. |
| **Beide** | Erlaubt; Duplikate nach normalisiertem Slug zusammenführen (ZIP bevorzugt bei Konflikt, URL ergänzt fehlende). |

**Nicht als Eingabe (Welle 1):** WordPress-XML/WXR, Theme-ZIP mit PHP, Datenbank-Dumps, FTP-Zugangsdaten, Sitemap-only ohne Start-URL.

### Staging-Modell (IM9 baut)

- Speicher: nur Instanz-`storage/` (z. B. Unterordner Website-Import), **eigene DB der Instanz**, kein Shared-Core-Schreiben fremder Instanzen.
- Manifest/JSON (oder gleichwertig): Liste Vorschläge mit `source` (zip|url), Original-Pfad/URL, vorgeschlagenem `slug`/`title`, extrahiertem Text/HTML-Fragment, Asset-Zuordnung, Status (`pending` / `accepted` / `rejected`).
- Assets: kopiert/referenziert unter Instanz-Storage; nach Übernehmen Einbindung über bestehende Media-/Website-Wege wo vorhanden — sonst relative Refs im Entwurf, Admin kann nachziehen.
- Idempotenz: erneuter Upload ersetzt oder versioniert Staging derselben Install-Session klar; keine stillen Doppel-Seiten in `dg_website_pages` ohne Übernehmen.

### Mapping → CRM-Website

| Alt | Ziel in DG |
|-----|------------|
| HTML-Seite | Eine Entwurfsseite: `status = draft`, Layout = Builder (`rows` / `columns` / `blocks`) |
| Überschriften / Absätze | Blöcke `heading` / `text` (Best Effort aus DOM) |
| Bilder (relativ / same-origin) | Block `image` + Asset aus Staging, wenn Datei greifbar |
| Sonstiger Inhalt | Grob als `text` (HTML gestrippt/entschärft); kein Roh-`<script>` |
| Menü / Navigation | Nur Hinweis oder flache Linkliste im Staging — **kein** automatisches Überschreiben des CRM-Menüs ohne explizite spätere Aktion |
| System-Slugs (`terminkalender`, Stempeluhr, …) | Nicht überschreiben; Konflikt → alternativer Slug-Vorschlag + Warnung |

Kein 1:1-CSS-Theme, keine Pixel-Gleichheit. Ziel = **lesbarer Inhalt** im CRM-Builder.

### Live / Wartung / DNS

| Aktion | Darf |
|--------|------|
| Staging anlegen | ja |
| Übernehmen → `draft` | ja (IM10) |
| Still auf `published` setzen | **nein** |
| Wartungsmodus ausschalten | **nein** (nur Admin bewusst unter Website/Wartung) |
| Domain/DNS ändern | **nein** (nicht Teil Import) |
| `/login` während Wartung | bleibt erreichbar (bestehende Regel) |

Kontakt auf der Wartungsseite weiter aus CRM (Wartungs-E-Mail → Firmen-E-Mail), nichts hardcodieren.

### Grenzen / Nicht-Ziele

| Thema | Regel |
|-------|--------|
| WordPress / Shopify / … | Kein Theme-, Plugin- oder Shop-1:1. Höchstens Inhalt aus HTML-Export/öffentlicher Seite. |
| JS-SPAs (React o. Ä.) | Best Effort: sichtbarer Server-HTML-Snapshot; dynamisch geladene Inhalte oft leer → Hinweis im Staging. |
| Rechtstexte (Impressum, Datenschutz, AGB) | Als **Stichprobe/Entwurf** importierbar; keine automatische Ersetzung von Produkt-/Legal-Settings; Admin muss Rechtstexte fachlich prüfen (kein „rechtssicher durch Import“). |
| Formulare / Tracking / Cookie-Banner | Nicht 1:1 übernehmen; Kontaktformular = bestehendes CRM-Formular später zuweisen. |
| Mehrsprachigkeit / Mega-Menüs | Welle 1: eine Sprache Best Effort; komplexe Nav weglassen oder flach. |
| Schadcode | Scripts/Event-Handler/iframe-Fremdhosts strippen; nur sichere Tags/Attribute in Textblöcken. |

### Freigabe-UI (IM10 ✅)

- Seite `/app?page=website-import-freigabe`: Liste Staging-Seiten mit Titel/Slug/Quelle, Aktionen **Übernehmen** / **Verwerfen** / **Speichern** (Titel/Slug vor Übernehmen); Massenaktionen für Markierte.
- Nach Übernehmen: Redirect zu Website → Seiten (Entwürfe); Freigabe-Hub Attention, solange Staging `pending` > 0.
- Selftest: `php bin/install-im10-website-import-freigabe-selftest.php`. Keine Plan-Codes in Labels.

### Abnahme / Fixtures (IM9/IM11)

- Mini-Fixture: kleines ZIP mit `index.html` + Unterseite + einem Bild unter `docs/testdata/import-fixtures/` (kein Produktivinhalt).
- Offline-Selftest: ZIP → Staging-Manifest mit ≥1 Seiten-Vorschlag; kein `published`; Wartungsflag unangetastet.
- URL-Pfad: Selftest mit lokaler Fixture-HTML oder gemocktem Fetch — kein Live-Crawl in CI gegen Fremdseiten.
- **IM11 ✅:** Suite `php bin/install-im11-suite-selftest.php` (Fixtures-Check + IM5/IM6/IM7/IM9); Übersicht in `docs/testdata/import-fixtures/README.md`.

### Kurzreferenz

| Punkt | Soll |
|-------|------|
| Eingabe | ZIP (HTML + relative Assets) und/oder Start-URL (same-origin, Limits/Timeout; kein blinder Voll-Crawl) |
| Ergebnis | Staging → nach Übernehmen CRM-Website-**Entwürfe** (Blöcke Best Effort) |
| Live | Wartung bleibt an; Übernehmen ≠ Publish ≠ DNS |
| Grenzen | kein WP-Theme/Plugin-1:1; SPA Best Effort; Rechtstexte nur Stichprobe/Prüfung |

---

## Abgrenzung (nicht in dieser Serie)

| Thema | Wohin |
|-------|--------|
| IQ DNS-Cutover / frische Hülle live | [`IQ-C3-CUTOVER-REST-PLAN.md`](IQ-C3-CUTOVER-REST-PLAN.md) (**IC\***) / Parent C3 |
| LDAP LT9b–d Gerätetest | [`LDAP-OPENSTAGE-PC-CHECKLISTE.md`](LDAP-OPENSTAGE-PC-CHECKLISTE.md) |
| CTI Fritzbox Aktivierung | [`CTI-FRITZBOX-STATUS.md`](CTI-FRITZBOX-STATUS.md) |
| ERiC | [`ELSTER-ERIC-TODO.md`](ELSTER-ERIC-TODO.md) |
| DATEV EXTF buchen | BI9 |

---

## IM12 — Closeout

> Nur Docs. Kein Feature-PHP.  
> **Erledigt 2026-12-17.**

### Checklist

1. [x] Alle IM0–IM12 Statushaken `[x]`.
2. [x] [`TODOS.md`](TODOS.md): Install-Migration geschlossen; Next ohne IM* als Default.
3. [x] [`IMPORT-FORMATE.md`](IMPORT-FORMATE.md): Roadmap-Zeile IM* als erledigt; Interview/Freigabe/Website-Ist unverändert gültig.
4. [x] Kurznotiz IQ: Frisch-Install auf GEX als Testträger möglich — Cutover = eigener Auftrag (C3).

### Kurzfazit IM12

| Feld | Wert |
|------|------|
| Serie | **IM0–IM12 ✅** (Install-Interview / Staging / Freigabe geschlossen) |
| Install | Interview + Staging bei `/install.php` (GEX-DB/SMTP hosting-neutral; Sage/Buhl; Belege→BM*-Staging; Website ZIP/URL) |
| Freigabe | Nach Login: Hub + Attention; Kontakte/Belege Speichern/Übernehmen; Website → Entwürfe (`draft`), Wartung bleibt an |
| Offline | Suite `php bin/install-im11-suite-selftest.php` + IM5/IM6/IM7/IM9/IM10-Selftests |
| IQ-Testträger | Frisch-Install auf GEX-Hülle `office.iqstrom.com` **möglich** (SC5c Hülle schon da) — **kein** stiller Produktiv-Cutover; DNS/Daten = **C3 / eigener Auftrag** |
| Offen außerhalb IM* | LDAP LT9b–d · ERiC/C1 · L10 · **C3 IC\*** ([`IQ-C3-CUTOVER-REST-PLAN.md`](IQ-C3-CUTOVER-REST-PLAN.md)) · BM Dev-Smoke Mensch |

### IQ — Frisch-Install GEX (Notiz, kein Auftrag)

| Punkt | Soll |
|-------|------|
| Zweck | Install-Interview + Staging-Freigabe **ohne** Produktivdaten-Risiko testen |
| Träger | GEX-Hülle `office.iqstrom.com` (Shared Core; eigene DB/Storage) — Frisch-`/install.php` nach bewusster Leer-/Neu-Hülle |
| Nicht | All-Inkl-Produktiv still löschen; DNS-Cutover; Parallelbetrieb beenden — das bleibt **C3** ([`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md)) |
| All-Inkl | Laut Auftrag ohne Sicherungspflicht möglich — trotzdem **kein** automatischer Schritt aus IM12 |

---

## Serie geschlossen

**IM0–IM12 ✅.** Weitere Arbeit = Parent-Prioritäten in [`TODOS.md`](TODOS.md) (**C3 IC\*** / LDAP LT9b–d / ERiC/C1 / L10) — **kein** neuer IM*-Startprompt.
