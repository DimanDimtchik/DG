# C2 Backup / Retention — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Parent: Phase **C2** in [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) (Auth / Betrieb).  
> Vorhanden (nicht neu erfinden): Matrix [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) **SC6a** · Skizze [`PB3B-BACKUP-OFFSITE.md`](PB3B-BACKUP-OFFSITE.md) · Instanz-UI [`BACKUP-RESTORE-TEST.md`](BACKUP-RESTORE-TEST.md) · Cron-Hinweis [`CRON-AUTOSTART.md`](CRON-AUTOSTART.md) · Platten [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md).  
> **Nicht** diese Serie: ERiC/C1 · LDAP-Gerätetest · License L10 · CRM-Feature-Code ohne beauftragte Lücke.

Stand: **2026-12-16**

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt **ausführen**.
2. Den **ganzen** Plan lesen (Regeln, Entscheidungen, Tabelle, eigener Prompt). Andere IDs **nicht** bauen.
3. Keine Secrets/Passphrasen/Keys in Git oder Chat. Storage-Box-/restic-Zugänge nur Server/Secret-Store.
4. **Zwei Schichten** bleiben getrennt: CRM-UI-`BackupService` (Instanz-Hilfe) ≠ Server-Off-site (restic → Box).
5. Shared-Code **nicht** N× sichern — kommt aus Deploy/Git. Fokus: DB + `crm-storage` + Locals + ELSTER-Zertifikate (verschlüsselt).
6. Live-Ops (Box bestellen, `restic init`, Cron aktivieren) nur mit **ausdrücklicher Mensch-Freigabe** — Default = Spec/Docs.
7. Keine Plan-Codes (`CB3`, `SC6a` …) in Endnutzer-UI.
8. Reihenfolge: **CB0 → CB1 → … → CB8** (nicht springen). CB7 erst nach CB3+CB4 und Freigabe.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | C2 = **Betriebskonzept + Retention-Übersicht**; kein neues CRM-Backup-Modul. |
| E2 | Off-site-Soll bleibt **restic → Hetzner Storage Box** (PB3b); SX65/Robot nur Zusatz/später. |
| E3 | Staging lokal kurzlebig (`/mnt/data/backup-staging/`, 1–3 Tage); Archiv = Off-site. |
| E4 | ELSTER-/Org-Zertifikate: eigener Include / eigener Pfad, **nie** unverschlüsselt in Git. |
| E5 | Retention-Doc = **Ist-Matrix** (welche Services/Fristen existieren) + klare Lücken — kein stilles Löschen neuer Datenklassen ohne Freigabe. |
| E6 | KDV „Backup pro Kunde / Löschen nach Vertragsende“ (`KDV-TODO.md`) = **eigene** Lücke; in CB5 nur als Zeile „offen / nicht C2-Code“, nicht still mitbauen. |
| E7 | PHP/Code nur, wenn CB6 eine **konkrete** Lücke benennt und eine **neue** Mini-ID beauftragt wird — nicht in CB0–CB5/CB8. |

### Status

| ID | Status |
|----|--------|
| CB0 | [x] 2026-12-16 Plan angelegt + Verweise TODOS / IQ-STROM |
| CB1 | [x] 2026-12-16 Ist-Inventar Schichten (Docs) |
| CB2 | [x] 2026-12-16 Verbindliches Backup-Konzept Hetzner (Docs, verdichtet) |
| CB3 | [ ] Ops-Spec Storage Box + restic (Docs; Live = Freigabe) |
| CB4 | [ ] Restore-Protokoll GEX (Docs) |
| CB5 | [ ] Retention-/Löschkonzepte-Übersicht (Docs) |
| CB6 | [ ] Lückenliste Ist vs Soll (Docs; ggf. Folge-IDs nur benennen) |
| CB7 | [ ] Live-Ops erster Lauf + Restore-Stichprobe (🔴 Freigabe) |
| CB8 | [ ] Closeout Statushaken Parent-Docs |

Token: 🟢 Docs · 🔴 Ops/Mensch-Freigabe

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).
2. **Ganzen** Plan `docs/C2-BACKUP-RETENTION-REST-PLAN.md` lesen. Danach **nur** die genannte Mini-ID.
3. Lieferobjekte laut Prompt; keine Secrets committen.
4. Plan-Statushaken `[x]` + nötige Doc-Verweise.
5. Commit, Push, Pull-Request. **Nicht mergen.**

---

## Mini-IDs — Tabelle

| ID | Ziel | Token | Prompt |
|----|------|-------|--------|
| **CB0** | Dieser Plan existiert; `TODOS.md` und C2 in `IQ-STROM-HETZNER-TODO.md` verweisen darauf. Kein PHP, kein Live-Ops. | 🟢 | unten |
| **CB1** | Kurzes **Ist-Inventar** (Tabelle): UI-`BackupService` · SC6a-Matrix · PB3b-Skizze · was auf GEX schon läuft vs. nur Doku. Nur Docs; kein Install. | 🟢 | unten |
| **CB2** | **Backup-Konzept Hetzner** verbindlich verdichten: Was/Wo/Rhythmus/Staging/Off-site/Zertifikate/Nicht-Ziele — eine Seite oder Abschnitt in diesem Plan + Verweis-Update `PB3B-BACKUP-OFFSITE.md` / `VOR-HETZNER-CHECK.md` (nur Verweiszeile). Kein Live-Bestellen. | 🟢 | unten |
| **CB3** | **Ops-Spec** Storage Box + restic: Checkliste init, Repo-Ort, Passphrase offline, Include-Pfade je Schicht, Timer/Cron-Skizze, Monitoring (Exit + Quota), Rollback-Hinweise. Secrets nur Platzhalter. Live-Schritte = „Freigabe nötig“. | 🟢 | unten |
| **CB4** | **Restore-Protokoll GEX**: (A) eine CRM-Instanz aus UI-/Staging-Backup; (B) aus restic (wenn vorhanden) Datei + Dump-Header-Stichprobe; (C) Zertifikatspfad. Kein Live-Restore gegen Produktiv-DB ohne Freigabe. | 🟢 | unten |
| **CB5** | **Retention-/Lösch-Übersicht**: Matrix (Thema · Service/Ort · Frist · Trigger · GoBD/DSGVO-Hinweis · Status). Mind. Mitarbeiter-Purge, Recruiting, UI-Backup-Ordner (14), Server-Staging/restic-Vorschlag, Login-Throttle falls relevant; KDV-Vertragsende als offene Zeile. | 🟢 | unten |
| **CB6** | **Lückenliste**: aus CB1–CB5 — was Spec ok / was Ops offen / was Code-Folge bräuchte (nur benennen, z. B. „später CB9…“, **nicht** implementieren). | 🟢 | unten |
| **CB7** | **Live** (nur mit Freigabe-Satz im Prompt): Box/Zugang · restic init · Probe-Backup einer Dev-/Test-Instanz · Restore-Stichprobe · Timer. Ergebnis + Datum in Plan-Notiz. Keine Secrets in Git. | 🔴 | unten |
| **CB8** | Closeout: alle erledigten CB* `[x]`; C2-Haken in `IQ-STROM-HETZNER-TODO.md`; `TODOS.md` Next/Priorität; kurze Verweise in `PB3B-BACKUP-OFFSITE.md` / `VOR-HETZNER-CHECK.md`. Kein Feature-PHP. | 🟢 | unten |

---

## Prompts (1:1 kopieren)

### CB0

```
Nur Mini-ID CB0 laut docs/C2-BACKUP-RETENTION-REST-PLAN.md.
Ganzen Plan lesen. Nur: Plan existiert, Status CB0 [x], Verweise in docs/TODOS.md und C2 in docs/IQ-STROM-HETZNER-TODO.md.
Kein PHP. Kein Live-Ops. Kein Merge.
```

### CB1

```
Nur Mini-ID CB1 laut docs/C2-BACKUP-RETENTION-REST-PLAN.md.
Ganzen Plan lesen. Nur Ist-Inventar-Tabelle (UI-Backup vs SC6a vs PB3b vs Live-GEX soweit ohne Secrets erkennbar).
Kein Install, kein restic, kein PHP. Status CB1 [x]. PR ohne Merge.
```

### CB2

```
Nur Mini-ID CB2 laut docs/C2-BACKUP-RETENTION-REST-PLAN.md.
Ganzen Plan lesen. Nur verbindliches Backup-Konzept Hetzner verdichten (Was/Wo/Rhythmus/Staging/Off-site/Zertifikate/Nicht-Ziele) + Verweis-Zeilen in PB3B / VOR-HETZNER-CHECK.
Kein Storage-Box-Bestellen. Kein PHP. Status CB2 [x]. PR ohne Merge.
```

### CB3

```
Nur Mini-ID CB3 laut docs/C2-BACKUP-RETENTION-REST-PLAN.md.
Ganzen Plan lesen. Nur Ops-Spec Storage Box + restic (Checkliste, Includes, Timer-Skizze, Monitoring, Platzhalter für Secrets).
Kein Live-init ohne ausdrückliche Freigabe im Prompt. Kein PHP. Status CB3 [x]. PR ohne Merge.
```

### CB4

```
Nur Mini-ID CB4 laut docs/C2-BACKUP-RETENTION-REST-PLAN.md.
Ganzen Plan lesen. Nur Restore-Protokoll GEX (Instanz-Schicht + Server-Schicht + Zertifikate). Kein Live-Restore gegen Produktiv-DB.
Kein PHP außer Doc. Status CB4 [x]. PR ohne Merge.
```

### CB5

```
Nur Mini-ID CB5 laut docs/C2-BACKUP-RETENTION-REST-PLAN.md.
Ganzen Plan lesen. Nur Retention-/Löschkonzepte-Matrix (Ist + offene Zeilen, inkl. KDV-Vertragsende als Lücke).
Kein neues Lösch-Feature im Code. Status CB5 [x]. PR ohne Merge.
```

### CB6

```
Nur Mini-ID CB6 laut docs/C2-BACKUP-RETENTION-REST-PLAN.md.
Ganzen Plan lesen. Nur Lückenliste aus CB1–CB5; Folge-Code-IDs höchstens benennen, nicht bauen.
Status CB6 [x]. PR ohne Merge.
```

### CB7

```
Nur Mini-ID CB7 laut docs/C2-BACKUP-RETENTION-REST-PLAN.md.
FREIGABE: Live Storage-Box/restic auf GEX45 wie CB3-Spec.
Ganzen Plan lesen. Nur: init/erster Lauf/Restore-Stichprobe/Timer laut Spec. Keine Secrets in Git/Chat.
Ergebnisnotiz + Status CB7 [x]. PR ohne Merge.
```

### CB8

```
Nur Mini-ID CB8 laut docs/C2-BACKUP-RETENTION-REST-PLAN.md.
Ganzen Plan lesen. Nur Closeout: CB*-Haken, IQ-STROM C2, TODOS, Verweis-Zeilen PB3B/VOR-HETZNER.
Kein PHP. Kein neues Live-Ops. PR ohne Merge.
```

---

## CB1 — Ist-Inventar (Schichten)

> Nur Docs, Stand **2026-12-16**. Kein Live-SSH-Inventar mit Secrets. Live-Spalte = was aus Ops-Docs **ohne** Zugangsdaten erkennbar ist.  
> Quellen: [`BACKUP-RESTORE-TEST.md`](BACKUP-RESTORE-TEST.md) / `BackupService` · SC6a in [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) · [`PB3B-BACKUP-OFFSITE.md`](PB3B-BACKUP-OFFSITE.md) · [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) · [`CRON-AUTOSTART.md`](CRON-AUTOSTART.md).

| Schicht / Thema | UI-`BackupService` (Instanz) | SC6a-Matrix (Soll Shared Core) | PB3b-Skizze (Off-site) | Live-GEX (ohne Secrets) |
|-----------------|------------------------------|--------------------------------|------------------------|-------------------------|
| **Rolle** | Instanz-Hilfe: Dump + Dateien unter `storage/backups/` | Verbindliche Schicht-Matrix Shared vs. Daten | Off-site-Ziel: restic → Storage Box | Shared Core + Instanzen laufen; Off-site-Job **nicht** als aktiv dokumentiert |
| **Shared-Code** | **nicht** gesichert (Deploy/Git) | selten / optional; Deploy reicht | optional selten; Deploy reicht | Code unter `/var/www/dg-crm/shared/` · Deploy-Skripte Ist |
| **Locals / Secrets** | `files/config/*.local.php` im Backup-Ordner | täglich mit DB · Staging + Off-site | mit Instanz / Staging → restic | Locals je Instanz vorhanden (Cutover/SC5); **kein** dokumentierter restic-Lauf |
| **DB pro Instanz** | `database.sql` im Backup-Ordner | täglich Dump → `/mnt/data/backup-staging/` → Off-site | Dump → Staging → restic Box | MariaDB je Instanz Ist; Staging-Pfad existiert; **kein** dokumentierter täglicher Server-Dump-Cron |
| **Belege / `crm-storage`** | `files/storage/` ohne `backups/`/`cache/` | täglich inkrementell Off-site (Quelle schon NVMe) | direkt restic, nicht nochmal Staging | `/mnt/data/crm-storage/<fqdn>/` + Symlinks Ist ([`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md)) |
| **ELSTER-Zert.** | mit storage/config, falls unter Instanzpfad | eigener Include, verschlüsselt Off-site | ja, eigener Pfad/Include | Pfade Instanz-seitig möglich; **kein** separates Zert-Backup dokumentiert |
| **Staging NVMe** | n/a (schreibt in Instanz-`storage/backups/`) | `/mnt/data/backup-staging/` · 1–3 Tage | gleiches Staging · kurzlebig | Ordnerbaum `backup-staging/` **angelegt**; Cutover-Unterordner `pb4a-*` waren temporär (SC7b-Aufräumen) — **kein** laufendes Tages-Archiv dokumentiert |
| **Off-site / restic** | ersetzt es **nicht** | Soll: restic→Box | Soll: Box + restic · Retention-Vorschlag 14/8/6 | PB3b-Checkliste offen: Box **nicht** als bestellt · restic-init **nicht** als erledigt dokumentiert → Live = **CB7 + Freigabe** |
| **Trigger** | `runIfDue()` erster Request/Tag · UI Einstellungen→Backup · max. **14** Ordner | Matrix nur Docs; Live-Cron = Freigabe | Cron/systemd nach Berlin · Monitoring Exit+Quota | UI-Schicht: Request-Trigger im Shared-Code (CRM-Zugriff); Server-restic-Timer: **nicht** als aktiv dokumentiert |
| **Restore-Nachweis** | PA3b Dev: Dateien-Staging + Dump-Inhalt ✅ · Live-DB-Overwrite ❌ | Wiederherstellung pro Schicht beschrieben | Probe Datei + Dump-Header vor Betrieb | PA3b historisch All-Inkl-Dev; GEX-Server-Restore-Protokoll = **CB4**; Live-Probe = **CB7** |
| **Nicht-Ziele** | kein Maschinen-/Off-site-Ersatz | Shared nicht N×; kein Box-Bestellen in SC6a | kein Pflicht-Backup Ollama/Comfy; SX65 später | Ollama/Comfy auf `/mnt/data/` Ist, aber **kein** Pflicht-Backup laut PB3b |

**Kurzfazit CB1:** Zwei Schichten sind klar getrennt und dokumentiert (UI-Hilfe vs. Server-Off-site-Soll). Auf GEX sind Plattenpfade (`crm-storage`, `backup-staging`) und Shared Core Ist; die **Off-site-Schicht (Box/restic/Timer) ist Spec, nicht Live** — Umsetzung erst CB3 Spec verdichten → CB7 mit Freigabe.

---

## CB2 — Backup-Konzept Hetzner (verbindlich)

> Stand **2026-12-16**. Verdichtung aus SC6a ([`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md)) + PB3b ([`PB3B-BACKUP-OFFSITE.md`](PB3B-BACKUP-OFFSITE.md)) + CB1-Inventar.  
> **Geltungsbereich:** GEX45 Shared Core (`/var/www/dg-crm/`). Live-Ops (Box/restic/Timer) erst **CB3 Spec → CB7 Freigabe** — dieses Kapitel ist Soll-Konzept, kein Install-Lauf.

### Zwei Schichten (nicht vermischen)

| Schicht | Zweck | Ort | Ersetzt die andere? |
|---------|-------|-----|---------------------|
| **A — Instanz-Hilfe** | Schneller Dump + Dateien für Admin | `BackupService` → `storage/backups/` (max. **14** Ordner) | **Nein** |
| **B — Server / Off-site** | Maschinenausfall, Platte, Standort | Staging NVMe → **restic → Hetzner Storage Box** | **Nein** |

### Was / Wo / Rhythmus

| Was | Quelle (Wo) | Rhythmus | Staging NVMe | Off-site (restic→Box) |
|-----|-------------|----------|--------------|------------------------|
| **Shared-Code** | `/var/www/dg-crm/shared/` | selten / bei Bedarf | nein | optional; meist **Deploy/Git** reicht |
| **Instanz-Stub** | `…/instances/<fqdn>/public/` | selten | nein | mit Locals ok; Stub aus Deploy neu legbar |
| **Locals / Secrets** | `…/instances/<fqdn>/config/*.local.php` (+ `users.php` / `license.php` falls vorhanden) | **täglich** (mit DB) | ja (Nebenkopie zum Dump) | **ja**, verschlüsselt |
| **DB pro Instanz** | MariaDB eine DB je `<fqdn>` | **täglich** | ja → `/mnt/data/backup-staging/<datum>/` | **ja** (Dump-Dateien) |
| **Belege / Medien** | `/mnt/data/crm-storage/<fqdn>/` (Symlink `instances/…/storage`) | **täglich**, inkrementell | **nein** (Quelle schon NVMe B) | **ja**, direkt restic |
| **Instanz-Logs** | `…/instances/<fqdn>/logs/` | optional / selten | nein Pflicht | optional |
| **ELSTER-/Org-Zertifikate** | geschützter Instanzpfad | bei Änderung **und** regelmäßig | getrennt / eigener Include | **ja**, eigener Pfad/Include — **nie** unverschlüsselt in Git |
| **UI-Tagesbackup** | `BackupService` (Request-Trigger / Einstellungen) | erster CRM-Zugriff/Tag | n/a (schreibt in Instanz-`storage/backups/`) | ersetzt Schicht B **nicht** |

### Staging (lokal, kurzlebig)

- Pfad: **`/mnt/data/backup-staging/`** (NVMe B).
- Inhalt: vor allem **DB-Dumps** (+ Locals-Nebenkopie); **kein** monatelanges Archiv auf den 2×512‑GB-NVMe.
- Retention Staging: **1–3 Tage**, dann weg — Archiv = Off-site.
- Bei **NVMe B > 85 %:** ältere Belegjahre auf Box archivieren (siehe [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md)), nicht „mehr Backup auf dieselbe Platte“.

### Off-site

| Punkt | Soll |
|-------|------|
| Ziel | **Hetzner Storage Box** (SFTP/REST); Robot Backup nur Zusatz; **SX65** später / Wachstum |
| Werkzeug | **restic** (verschlüsselt, inkrementell) von GEX → Box |
| Retention (Vorschlag) | täglich · **14** täglich · **8** wöchentlich · **6** monatlich (Justierung später in CB5/Ops) |
| Secrets | Passphrase / Box-Zugang nur Server + Secret-Store — **nie** Git/Chat |
| Live | Bestellung, `restic init`, Timer = **CB7 + ausdrückliche Freigabe** |

### Zertifikate

- ELSTER-/Organisationszertifikate: **eigener Include** bzw. klar getrennter Pfad in restic.
- Nie Klartext in Git, nie in Shared-Code-Baum committen.
- Restore-Pfad und Stichprobe: **CB4** (Protokoll) / **CB7** (Live-Probe).

### Regeln (kurz)

1. **Eine DB + ein Storage-Ordner pro Instanz** — Restore nie Mandanten in einem Dump vermischen.
2. **Shared nicht N× sichern** — Fokus = Daten (DB + `crm-storage` + Locals + Zertifikate).
3. Schicht A und B bleiben getrennt; UI-Backup ist Hilfe, kein Off-site-Ersatz.
4. Keine Plan-Codes in Endnutzer-UI.

### Nicht-Ziele (verbindlich)

| Nicht | Warum |
|-------|--------|
| Ollama-/Comfy-Modelle als Pflicht-Backup | groß, neu ladbar |
| Shared-Code als tägliches restic-Pflichtziel | Deploy/Git |
| Storage-Box-Bestellung / restic-init in CB2 | Live erst CB7 + Freigabe |
| SX65-HDD als Erst-Off-site | bewusst später |
| KDV „Backup/Löschen nach Vertragsende“ | eigene Lücke (`KDV-TODO.md`); nur CB5-Zeile, nicht still bauen |
| Neues CRM-Backup-Modul | C2 = Konzept + Retention-Übersicht (E1) |

### Datenfluss (Soll)

```text
MariaDB (je Instanz)
  → Dump → /mnt/data/backup-staging/<datum>/
  → restic → Storage Box

/mnt/data/crm-storage/<fqdn>/  +  Locals  +  Zert-Include
  → restic → Storage Box   (Belege ohne Extra-Staging)

Instanz-UI (BackupService)
  → storage/backups/ (max. 14)   ← parallel, kein Ersatz
```

**Nächste Docs:** CB3 = Ops-Spec (Checkliste/Includes/Timer) · CB4 = Restore-Protokoll · CB5 = Retention-Matrix.

---

## CB5 Platzhalter — Retention-Matrix (füllt CB5)

| Thema | Service / Ort | Frist / Trigger | Status |
|-------|---------------|-----------------|--------|
| Mitarbeiter nach Austritt | `EmployeeRetentionService` | 10 Jahre · Jan 1.–14. bei CRM-Zugriff | Ist — Details CB5 |
| Bewerber/Absage | `RecruitingRetentionService` | nach `retention_until` · täglich | Ist — Details CB5 |
| UI-Backup-Ordner | `BackupService` | max. 14 Ordner | Ist — Details CB5 |
| Server-Staging | `/mnt/data/backup-staging/` | Soll 1–3 Tage | Spec PB3b — Live CB7 |
| Off-site restic | Storage Box | Soll 14/8/6 (PB3b) | Spec — Live CB7 |
| KDV nach Vertragsende | — | — | **offen** (nicht still bauen) |

---

## Abgrenzung

| Thema | Serie |
|-------|--------|
| ERiC / UStVA live | C1 / `ELSTER-ERIC-TODO.md` |
| LDAP Gerätetest | `LDAP-PHASE2-REST-PLAN.md` LT9b–d |
| License All-Inkl abschalten | L10 / `LICENSE-SERVER-GEX-CUTOVER.md` |
| Shared-Core Cutover | SC* / PB* (erledigt) |
| Instanz-Backup-Selftests | bereits `bin/backup-*-selftest.php` — nur nutzen, nicht neu erfinden |

---

## Verweise

| Datei | Rolle |
|-------|--------|
| [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) | Parent C2 |
| [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) | SC6a Backup-Matrix |
| [`PB3B-BACKUP-OFFSITE.md`](PB3B-BACKUP-OFFSITE.md) | Off-site-Skizze |
| [`BACKUP-RESTORE-TEST.md`](BACKUP-RESTORE-TEST.md) | UI-/Dev-Restore-Notiz |
| [`CRON-AUTOSTART.md`](CRON-AUTOSTART.md) | Tages-Backup + Purge-Trigger |
| [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) | Staging-Pfade / Platten |
| [`VOR-HETZNER-CHECK.md`](VOR-HETZNER-CHECK.md) | Aufbewahrung / Retention-Haken |
| [`KDV-TODO.md`](KDV-TODO.md) | Backup/Löschung nach Vertragsende (außerhalb CB-Code) |
