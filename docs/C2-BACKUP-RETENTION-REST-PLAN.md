# C2 Backup / Retention — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Parent: Phase **C2** in [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) (Auth / Betrieb).  
> Vorhanden (nicht neu erfinden): Matrix [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) **SC6a** · Skizze [`PB3B-BACKUP-OFFSITE.md`](PB3B-BACKUP-OFFSITE.md) · Instanz-UI [`BACKUP-RESTORE-TEST.md`](BACKUP-RESTORE-TEST.md) · Cron-Hinweis [`CRON-AUTOSTART.md`](CRON-AUTOSTART.md) · Platten [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md).  
> **Nicht** diese Serie: ERiC/C1 · LDAP-Gerätetest · License L10 · CRM-Feature-Code ohne beauftragte Lücke.

Stand: **2026-12-17** (**CB0–CB8 ✅** · Off-site-Ist = **All-Inkl**-Zwischenziel · Storage Box später; CB3-Spec **behalten**)

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt **ausführen**.
2. Den **ganzen** Plan lesen (Regeln, Entscheidungen, Tabelle, eigener Prompt). Andere IDs **nicht** bauen.
3. Keine Secrets/Passphrasen/Keys in Git oder Chat. Off-site-/restic-Zugänge (All-Inkl **und** spätere Box) nur Server/Secret-Store.
4. **Zwei Schichten** bleiben getrennt: CRM-UI-`BackupService` (Instanz-Hilfe) ≠ Server-Off-site (restic → externes Ziel).
5. Shared-Code **nicht** N× sichern — kommt aus Deploy/Git. Fokus: DB + `crm-storage` + Locals + ELSTER-Zertifikate (verschlüsselt).
6. Live-Ops (`restic init`, Cron, Zielordner auf All-Inkl, später Box) nur mit **ausdrücklicher Mensch-Freigabe** — Default = Spec/Docs.
7. Keine Plan-Codes (`CB3`, `SC6a` …) in Endnutzer-UI.
8. Reihenfolge: **CB0 → CB1 → … → CB8** (nicht springen). CB7 erst nach CB3+CB4 und Freigabe.
9. **CB3 Storage-Box-Vorbereitung nicht löschen** — bleibt Soll für Wachstum; Live-Erstziel ist All-Inkl (E8/E9).

### Entscheidungen

| # | Fest |
|---|------|
| E1 | C2 = **Betriebskonzept + Retention-Übersicht**; kein neues CRM-Backup-Modul. |
| E2 | **Langfrist-Soll** Off-site: **restic → Hetzner Storage Box** (PB3b/CB3). SX65/Robot nur Zusatz. **Jetzt nicht bestellen.** |
| E3 | Staging lokal kurzlebig (`/mnt/data/backup-staging/`, 1–3 Tage); Archiv = Off-site. |
| E4 | ELSTER-/Org-Zertifikate: eigener Include / eigener Pfad, **nie** unverschlüsselt in Git. |
| E5 | Retention-Doc = **Ist-Matrix** (welche Services/Fristen existieren) + klare Lücken — kein stilles Löschen neuer Datenklassen ohne Freigabe. |
| E6 | KDV „Backup pro Kunde / Löschen nach Vertragsende“ (`KDV-TODO.md`) = **eigene** Lücke; in CB5 nur als Zeile „offen / nicht C2-Code“, nicht still mitbauen. |
| E7 | PHP/Code nur, wenn CB6 eine **konkrete** Lücke benennt und eine **neue** Mini-ID beauftragt wird — nicht in CB0–CB5/CB8. |
| E8 | **Zwischen-Off-site (jetzt):** All-Inkl-Account (**~250 GB** Quota, `w0217246`) als restic-/SFTP-Ziel von GEX — bis Kundenstamm wächst und Storage Box gekauft wird. |
| E9 | **Kapazität All-Inkl:** vor Live-Lauf freien Speicher **messen**. Hinweis: Nextcloud **live** auf GEX ([`CLOUD-NEXTCLOUD-GEX-CUTOVER.md`](CLOUD-NEXTCLOUD-GEX-CUTOVER.md)); All-Inkl-**Quelle**/Rollback-Daten können noch Platz belegen (Nutzer-Schätzung ~50 GB — Ist prüfen). CRM-Off-site und Rest-Daten nicht vermischen. |
| E10 | **Hetzner-Provider-Backup:** **nicht eingerichtet** auf GEX45 (kein Backup-Space-Mount, kein Snapshot-Dienst sichtbar). **Kein Ersatz** für App-/restic-Off-site (Schicht B). System-RAID1 (`md0`/`md1`/`md2`) **degraded** `[2/1]` = **erwarteter** Layout-Zustand (NVMe getrennt; siehe [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md)) — kein C2-Blocker. |

### Status

| ID | Status |
|----|--------|
| CB0 | [x] 2026-12-16 Plan angelegt + Verweise TODOS / IQ-STROM |
| CB1 | [x] 2026-12-16 Ist-Inventar Schichten (Docs) |
| CB2 | [x] 2026-12-16 Verbindliches Backup-Konzept Hetzner (Docs, verdichtet) |
| CB3 | [x] 2026-12-16 Ops-Spec Storage Box + restic (Docs; **Live Box später** — Spec behalten) |
| CB4 | [x] 2026-12-16 Restore-Protokoll GEX (Docs) |
| CB5 | [x] 2026-12-16 Retention-/Löschkonzepte-Übersicht (Docs) |
| CB6 | [x] 2026-12-16 Lückenliste Ist vs Soll (Docs; Folge-IDs nur benannt) |
| CB7 | [x] 2026-12-17 Live Zwischenziel **All-Inkl** + Restore-Stichprobe + Hetzner-Backup geklärt (Freigabe) |
| CB8 | [x] 2026-12-17 Closeout Statushaken Parent-Docs (Ist = All-Inkl-Zwischenziel · Box später) |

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
| **CB7** | **Live** (nur mit Freigabe-Satz): Zwischen-Off-site **All-Inkl** (~250 GB) · freier Speicher messen · restic init gegen All-Inkl-Zielordner · Probe Dev-/Test-Instanz · Restore-Stichprobe · Timer · **Hetzner-Provider-Backup klären** (unklar → notieren). **Keine** Storage-Box-Bestellung. CB3-Box-Spec **nicht** löschen/ändern außer Verweis „später“. Keine Secrets in Git. | 🔴 | unten |
| **CB8** | Closeout: CB* `[x]`; C2 in `IQ-STROM-HETZNER-TODO.md`; `TODOS.md` Next; Verweise `PB3B`/`VOR-HETZNER`: **Ist = All-Inkl-Zwischenziel**, **Soll-Wachstum = Storage Box (CB3)**. Kein Feature-PHP. Kein neues Live-Ops. | 🟢 | unten |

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
FREIGABE: Live Zwischen-Off-site All-Inkl (w0217246, ~250 GB) + restic von GEX45 — NICHT Storage Box bestellen.
Ganzen Plan lesen (E8–E10, CB7-Abschnitt). CB3 Storage-Box-Spec behalten/nicht löschen.
Nur: freier Speicher All-Inkl messen · Zielordner · restic init · Probe Dev-/Test-Instanz · Restore-Stichprobe · Timer · Hetzner-Provider-Backup-Status klären und notieren.
Keine Secrets in Git/Chat. Ergebnisnotiz + Status CB7 [x]. PR ohne Merge.
```

### CB8

```
Nur Mini-ID CB8 laut docs/C2-BACKUP-RETENTION-REST-PLAN.md.
Ganzen Plan lesen. Nur Closeout: CB*-Haken, IQ-STROM C2, TODOS, Verweis-Zeilen PB3B/VOR-HETZNER.
Festhalten: Off-site-Ist = All-Inkl-Zwischenziel; Storage Box = später bei Wachstum (CB3 Spec bleibt).
Kein PHP. Kein neues Live-Ops. Keine Box-Bestellung. PR ohne Merge.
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
| **B — Server / Off-site** | Maschinenausfall, Platte, Standort | Staging NVMe → **restic → Off-site** (jetzt All-Inkl · später Storage Box) | **Nein** |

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
| Ziel **jetzt (Zwischen)** | **All-Inkl** Account `w0217246` (~**250 GB** Quota) — eigener Backup-/restic-Ordner, getrennt von App-Resten (E8/E9) |
| Ziel **später (Wachstum)** | **Hetzner Storage Box** (SFTP/REST) laut **CB3** — Spec **behalten**, **jetzt nicht** bestellen |
| Werkzeug | **restic** (verschlüsselt, inkrementell) von GEX → aktuelles Off-site-Ziel |
| Retention (Vorschlag) | täglich · **14** täglich · **8** wöchentlich · **6** monatlich (**CB5 bestätigt**; Live-Justierung nur Ops/Freigabe) |
| Secrets | Passphrase / Off-site-Zugang nur Server + Secret-Store — **nie** Git/Chat |
| Hetzner-Provider-Backup | **nicht eingerichtet** (E10, CB7) — ersetzt Schicht B **nicht** |
| Live | Zwischenziel All-Inkl: `restic init`/Timer = **CB7 ✅** · Box-Kauf = eigener Ops-Schritt später |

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
| Storage-Box-Bestellung jetzt | bewusst später (Wachstum); CB3-Spec behalten |
| restic-init / Timer ohne Freigabe | Live erst CB7 + Freigabe (Ziel = All-Inkl) |
| SX65-HDD als Erst-Off-site | bewusst später |
| KDV „Backup/Löschen nach Vertragsende“ | eigene Lücke (`KDV-TODO.md`); nur CB5-Zeile, nicht still bauen |
| Neues CRM-Backup-Modul | C2 = Konzept + Retention-Übersicht (E1) |

### Datenfluss (Soll)

```text
MariaDB (je Instanz)
  → Dump → /mnt/data/backup-staging/<datum>/
  → restic → Off-site
       jetzt: All-Inkl (~250 GB)
       später: Hetzner Storage Box (CB3 Spec)

/mnt/data/crm-storage/<fqdn>/  +  Locals  +  Zert-Include
  → restic → gleiches Off-site   (Belege ohne Extra-Staging)

Instanz-UI (BackupService)
  → storage/backups/ (max. 14)   ← parallel, kein Ersatz
```

**Serie:** CB4–CB8 ✅ · Live Zwischenziel All-Inkl = **CB7 ✅** · Closeout = **CB8 ✅** · Box = später (CB3).

---

## CB3 — Ops-Spec Storage Box + restic

> Stand **2026-12-16** (gültig **behalten**). Ausführbare Ops-Checkliste für Schicht B → **Hetzner Storage Box** (Langfrist-Soll, E2).  
> **Kein Live-Lauf in CB3.** **Box jetzt nicht bestellen** — Live-Erstziel = **All-Inkl** (CB7, E8). Diese Spec **nicht löschen**; Umschalten Box = später Ops bei Wachstum.  
> Secrets nur **Platzhalter** — echte Passphrasen/Zugänge nur Server + Secret-Store, nie Git/Chat.

### 0. Voraussetzungen (ohne Live-Schreiben)

| # | Check | Hinweis |
|---|--------|---------|
| 0.1 | GEX45 erreichbar, Shared Core Ist | `/var/www/dg-crm/` · Platten [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) |
| 0.2 | Staging-Pfad existiert | `/mnt/data/backup-staging/` (NVMe B) |
| 0.3 | Instanz-Liste bekannt | `…/instances/<fqdn>/` · DB-Name je Instanz · `crm-storage/<fqdn>/` |
| 0.4 | Konzept gelesen | CB2 + [`PB3B-BACKUP-OFFSITE.md`](PB3B-BACKUP-OFFSITE.md) + SC6a |
| 0.5 | Freigabe für Live | nur CB7-Prompt mit Freigabe-Satz |

### 1. Storage Box (Zugang) — 🔴 Freigabe nötig

| Schritt | Soll | Platzhalter / Ort |
|---------|------|-------------------|
| Box bestellen | Hetzner Storage Box (SFTP/REST); Quota nach Datenvolumen + Puffer | Robot/Cloud-Console — **nicht** in Git |
| User / Host | Box-Zugang nur auf Server | `uXXXXXX` · `uXXXXXX.your-storagebox.de` |
| Auth | SSH-Key **oder** Passwort nur Secret-Store | Key: `/root/.ssh/…` oder deploy-User; **kein** Key-Material committen |
| Zielordner auf Box | eigenes Repo-Verzeichnis | z. B. `/home/restic-dg-crm/` (Box-seitig) |
| Firewall | nur GEX→Box nötig; kein öffentliches Repo | — |

Robot Backup Space = optionaler Zusatz, ersetzt restic nicht. SX65 = später.

### 2. restic auf GEX — 🔴 Freigabe nötig

| Schritt | Soll | Platzhalter |
|---------|------|-------------|
| Paket | `restic` auf GEX installieren (Distro-Paket oder offizielles Binary) | Version notieren in CB7-Ergebnisnotiz |
| Env-Datei | nur Server, mode `0600`, Owner root/deploy | z. B. `/etc/dg-crm/restic.env` (**nicht** unter `/var/www/`, **nicht** Git) |
| Repo-URL | SFTP (oder REST) zur Box | `RESTIC_REPOSITORY=sftp:uXXXXXX@uXXXXXX.your-storagebox.de:restic-dg-crm` |
| Passphrase | stark, einmalig; **offline** (Papier/Secret-Store) + Datei auf Server | `RESTIC_PASSWORD_FILE=/etc/dg-crm/restic-password` · Inhalt nie in Chat |
| Init | `restic init` einmalig gegen leeres Repo | bei Verlust der Passphrase = Repo **unbrauchbar** |
| Probe | `restic snapshots` nach init (leer ok) | Exit 0 |

**Verboten:** Passphrase in Cron-Zeile, in Git, in Chat, in CRM-Locals, in Shared-Code.

### 3. Include-Pfade (je Schicht)

> Eine Instanz = eigene DB + eigener Storage-Ordner. Nie Mandanten in einem Dump vermischen.  
> Tags empfohlen: `layer=db` · `layer=storage` · `layer=locals` · `layer=certs` · `fqdn=<host>`.

| Schicht | Quelle (Host-Pfad) | Staging? | restic-Include / Befehlsskizze | Exclude |
|---------|-------------------|----------|--------------------------------|---------|
| **DB** | MariaDB je `<fqdn>` | **ja** → `/mnt/data/backup-staging/<YYYY-MM-DD>/<fqdn>/database.sql` (o. ä.) | Staging-Dump-Ordner des Tages | fremde DBs; Live-`/var/lib/mysql` nicht roh in restic |
| **Locals** | `/var/www/dg-crm/instances/<fqdn>/config/*.local.php` (+ `users.php` / `license.php` falls da) | Nebenkopie zum Dump ok | dieselben Dateien / Staging-Nebenordner | `shared/config/` |
| **Belege** | `/mnt/data/crm-storage/<fqdn>/` | **nein** (schon NVMe B) | direkt `restic backup …/crm-storage/<fqdn>` | `cache/`, transient temp; UI-`backups/` optional (Schicht A, max. 14 — kein Pflichtziel) |
| **ELSTER-Zert.** | unter Storage: `…/crm-storage/<fqdn>/elster/` (`.pfx` via `ElsterCertificateStorage`) | getrennt behandeln | **eigener** Lauf oder `--tag layer=certs` / Pfad nur `…/elster/` | Klartext-PIN; nie unverschlüsselt außerhalb restic/Secret-Store |
| **Shared-Code** | `/var/www/dg-crm/shared/` | nein | **kein** täglicher Pflicht-Include | Deploy/Git reicht |
| **Stub** | `…/instances/<fqdn>/public/` | nein | optional selten | neu legbar aus Deploy |
| **Logs** | `…/instances/<fqdn>/logs/` | nein | optional | kein Pflichtziel |
| **Nicht** | Ollama/Comfy unter `/mnt/data/` | — | **kein** Include | neu ladbar |

**Dump-Vorlauf (Skizze, Live = Freigabe):** vor restic je Instanz `mysqldump`/`mariadb-dump` → Staging; Locals daneben kopieren; danach restic auf Staging + `crm-storage` + Zert-Pfad.

### 4. Repo-Ort & Retention (Soll)

| Punkt | Soll |
|-------|------|
| Ein Repo | ein restic-Repo für CRM-GEX (alle Instanzen als getrennte Pfade/Tags) — **kein** Repo pro Kunde nötig |
| Staging-Retention | lokal **1–3 Tage**, dann löschen (Archiv = Box) |
| restic forget | **CB5 bestätigt:** `--keep-daily 14 --keep-weekly 8 --keep-monthly 6` (Live-Justierung nur Ops/Freigabe) |
| prune | nach `forget`, nicht parallel zu laufendem Backup |

### 5. Timer / Cron-Skizze — 🔴 Freigabe nötig zum Aktivieren

| Variante | Skizze | Zeitzone |
|----------|--------|----------|
| **Bevorzugt** | systemd `dg-crm-restic.service` + `dg-crm-restic.timer` | `OnCalendar=*-*-* 02:30:00` · `Timezone=Europe/Berlin` |
| Alternative | root-cron: `30 2 * * * /usr/local/sbin/dg-crm-restic-backup.sh` | Server auf Berlin oder `TZ=Europe/Berlin` |
| Ablauf Skript | (1) Dumps→Staging · (2) `restic backup` Staging+storage+certs · (3) `forget`+`prune` (nicht jede Nacht zwingend prune) · (4) Staging >3 Tage löschen · (5) Exit-Code loggen | Log z. B. `/var/log/dg-crm/restic.log` |
| Parallelität | ein Job zur Zeit; Lockfile/`flock` | kein zweites Backup gegen dasselbe Repo |

Unit-/Skript-Dateien liegen **nur auf dem Server** (nicht Pflicht in Git). CRM-UI-`BackupService` bleibt unberührt (Schicht A).

### 6. Monitoring

| Signal | Soll | Aktion bei Fehler |
|--------|------|-------------------|
| Job-Exit | Exit ≠ 0 → Alarm (Mail/Monitoring) | Log lesen; Job nicht still ignorieren |
| Letzter Snapshot | `restic snapshots --latest` / Alter < ~36 h | manuell nachziehen |
| Box-Quota | freie Quota prüfen (SFTP/Robot-UI) | bei >80 %: forget/prune oder Quota erhöhen; keine stillen Full-Fails |
| Staging-Füllstand | NVMe B; bei **>85 %** Belegjahre auf Box archivieren ([`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md)) | nicht „mehr Staging auf dieselbe Platte“ |
| Zert-Lauf | mind. regelmäßig + nach Upload | eigener Tag/Pfad sichtbar in snapshots |

### 7. Rollback / Abbruch-Hinweise

| Situation | Vorgehen |
|-----------|----------|
| Fehlgeschlagener `backup`-Lauf | Staging belassen; Fehler beheben; Job erneut — **kein** `forget`/`prune` blind |
| Falsche Passphrase / Repo korrupt | Repo gilt als verloren ohne Passphrase; Neu-`init` nur mit Freigabe; alte Box-Daten ggf. quarantänen |
| Falsche Instanz gesichert | Snapshot-ID notieren; Restore nur gezielt (Protokoll **CB4**); Produktiv-DB nie überschreiben ohne Freigabe |
| Timer zu aggressiv | Timer stoppen (`systemctl stop …timer`); Cron-Zeile auskommentieren; Staging-Retention prüfen |
| Box voll | Upload stoppt; Quota/Retention; ältere Snapshots forget nach Policy |
| Zurück zu nur Schicht A | UI-Backup läuft weiter; Schicht B deaktivieren ändert nichts an Instanz-`storage/backups/` |

**Restore-Stichprobe** (Datei + Dump-Header): Spezifikation **CB4**; Live-Probe **CB7 + Freigabe** — nicht gegen Produktiv-DB ohne Freigabe.

### 8. Live-Checkliste Storage Box (später — nicht CB7-Jetzt)

> **CB7** nutzt Zwischenziel **All-Inkl** (eigener Abschnitt). Box-Checkliste **behalten** für Wachstum:

1. 🔴 Box gebucht · Zugang nur Secret-Store/Server  
2. 🔴 `restic` / Env auf Box-URL (neues Repo oder Migration) · Passphrase-Policy  
3. 🔴 `restic init` bzw. Migrationsschritt · Repo bestätigt  
4. 🔴 Probe-Backup + Restore-Stichprobe laut CB4  
5. 🔴 Timer/Monitoring umgestellt · All-Inkl-Zwischenziel ggf. einfrieren  
6. Ergebnisnotiz — **keine** Secrets  

Includes/Timer/Monitoring/Rollback oben gelten **analog** für jedes restic-Ziel.

### Kurzfazit CB3

Ops-Pfad **Storage Box** ist spezifiziert und **bleibt** (Langfrist-Soll). **Jetzt kein Box-Kauf.** Live-Erstumsetzung = **CB7 All-Inkl**. Restore = **CB4** ✅; Retention = **CB5** ✅.

---

## CB4 — Restore-Protokoll GEX

> Stand **2026-12-16**. Verbindliches Wiederherstellungs-Protokoll für GEX45 Shared Core.  
> Ergänzt PA3b ([`BACKUP-RESTORE-TEST.md`](BACKUP-RESTORE-TEST.md), historisch All-Inkl-Dev) um **GEX-Pfade** und Schicht B (restic).  
> **Kein Live-Restore in dieser Mini-ID.** Produktiv-DB nie überschreiben ohne ausdrückliche Freigabe. Live-Stichprobe = **CB7 + Freigabe**.

### Harte Regeln

| # | Regel |
|---|--------|
| R1 | **Eine Instanz = eine DB + ein `crm-storage/<fqdn>/`** — nie Mandanten in einem Dump/Restore vermischen. |
| R2 | Produktiv-DB / Live-`crm-storage` **nur** mit Freigabe + Wartungsfenster + vorherigem Ist-Dump/Snapshot. |
| R3 | Default-Übung = **Staging-Ziel**: leere Test-DB und/oder `/tmp/…` bzw. `/mnt/data/backup-staging/restore-probe/` — nicht Live. |
| R4 | Shared-Code kommt aus **Deploy/Git**, nicht aus Backup (weder UI noch restic-Pflicht). |
| R5 | Keine Secrets/Passphrasen/PIN in Git, Chat oder Log-Ausschnitten. |
| R6 | Schicht A (UI-`BackupService`) und Schicht B (restic→Box) getrennt wählen — Quelle klar notieren. |

### Vor dem Restore (immer)

1. Ziel-`<fqdn>` und Schicht (A / B / Zert) schriftlich festhalten.  
2. Snapshot-ID bzw. Backup-Ordnername notieren.  
3. Bei Live-Absicht: Freigabe + Wartungsfenster; CRM-Schreiben stoppen (Wartungsmodus / Traffic).  
4. Ist-Zustand sichern: aktueller Dump der Ziel-DB und/oder `restic snapshots` / UI-Backup-Liste.  
5. Nach Probe: Staging-Ziel wieder löschen; Ergebnis + Uhrzeit in Betriebsnotiz.

---

### (A) Instanz aus UI- / Staging-Backup

> Schicht A = `BackupService` → `storage/backups/<YYYY-MM-DD_HHMMSS>/`  
> Host-Pfad GEX: `/var/www/dg-crm/instances/<fqdn>/storage/backups/…` (Symlink → `/mnt/data/crm-storage/<fqdn>/backups/…`).  
> Alternativ Server-Staging: `/mnt/data/backup-staging/<YYYY-MM-DD>/<fqdn>/` (Dump + Locals-Nebenkopie laut CB3).

#### A1 — Inhalt prüfen (ohne Live-Schreiben)

| Check | Soll |
|-------|------|
| Ordner gewählt | genau **eine** Instanz / ein Timestamp |
| Dump | `database.sql` vorhanden, Größe > 0 |
| Dump-Header | erste Zeilen: MariaDB/`mysqldump`-Kommentar; kein Fremd-Dump (z. B. WordPress) |
| Dateien | `files/config/*.local.php` · `files/storage/` (ohne verschachteltes `backups/`/`cache/` als Pflicht) |
| Selftests optional | `php bin/backup-instance-data-selftest.php` · `php bin/backup-ui-render-selftest.php` (Offline/Dev) |

#### A2 — Dateien-Restore (Staging oder Freigabe-Live)

1. Zielverzeichnis festlegen: Staging unter `/tmp/dg-restore-<fqdn>/` **oder** (nur Freigabe) Instanzpfade.  
2. `files/config/` → Ziel `…/instances/<fqdn>/config/` (gezielt `*.local.php`; nicht blind ganze Config-Welt).  
3. `files/storage/` → Ziel `/mnt/data/crm-storage/<fqdn>/` (Symlink der Instanz bleibt; **nicht** `backups/`/`cache/` aus dem Archiv über Live-Backups drüberbügeln).  
4. Rechte: Owner wie Ist (`deploy`/`www-data` laut Disk-Layout).  
5. Stichprobe: eine Beleg-PDF / bekannte Datei unter `vouchers` o. ä. lesbar.

#### A3 — DB-Restore (nur Test-DB oder Freigabe)

1. **Default:** leere/Test-DB anlegen (Name ≠ Produktiv); Import: `mariadb … < database.sql` (bzw. `mysql`).  
2. Header-Stichprobe vor Import: `head`/`Select-Object -First` auf Dump — Engine/Charset-Hinweis ok.  
3. Nach Import: Tabellenanzahl grob prüfen; Login gegen Test-Host nur wenn so verdrahtet.  
4. **Live-Overwrite:** nur mit Freigabe; vorher Ist-Dump; Wartungsfenster; danach Login + ein Beleg + `database.local.php` zeigt erwartete DB.  
5. Historischer Dev-Nachweis Dateien+Dump-Inhalt: PA3b in [`BACKUP-RESTORE-TEST.md`](BACKUP-RESTORE-TEST.md) — Live-DB damals ❌.

#### A4 — Kurz-Checkliste nach A

| # | Check |
|---|--------|
| 1 | Quelle (UI-Ordner oder Staging-Pfad) + Timestamp notiert |
| 2 | Dateien-Stichprobe OK oder Staging belassen |
| 3 | DB nur Test **oder** Freigabe-Live mit Rollback-Dump |
| 4 | Kein Mandanten-Mix |
| 5 | Betriebsnotiz mit Datum/Uhrzeit |

---

### (B) Restore aus restic (Datei + Dump-Header-Stichprobe)

> Schicht B laut CB3. **Voraussetzung:** Repo existiert (Live erst CB7). Wenn restic **noch nicht** init: Abschnitt B nur als Soll-Protokoll; Übung dann mit CB7.  
> Env/Passphrase nur Server (`/etc/dg-crm/restic.env` o. ä.) — nie in Git/Chat.

#### B1 — Snapshot wählen

```text
# Skizze (auf GEX, mit geladener Env) — keine Secrets hier
restic snapshots
restic snapshots --tag fqdn=<fqdn>
# Snapshot-ID notieren
```

#### B2 — Dump-Header-Stichprobe (ohne Produktiv-Import)

1. Restore **nur** der Dump-Datei in Staging, z. B.:  
   `restic restore <snapshot-id> --target /mnt/data/backup-staging/restore-probe/ --include …/database.sql`  
   (Include an CB3-Staging-Pfad anpassen: `/mnt/data/backup-staging/<datum>/<fqdn>/database.sql`).  
2. Header lesen (erste ~20 Zeilen): MariaDB-Dump-Kennung, Datum, keine Fremd-DB.  
3. Optional: Dateigröße / `CREATE TABLE`-Zählung wie PA3b.  
4. **Kein** Import in Produktiv-DB in der Stichprobe.

#### B3 — Datei-Stichprobe (Beleg / Storage)

1. Eine bekannte relative Datei aus `crm-storage/<fqdn>/` wählen (z. B. ein Beleg-PDF).  
2. `restic restore <snapshot-id> --target …/restore-probe/ --include …/crm-storage/<fqdn>/…`  
3. Datei vorhanden, lesbar, plausibel (Größe/Endung).  
4. Staging-Probe danach löschen oder klar kennzeichnen.

#### B4 — Voll-Restore Instanz (nur Freigabe)

Reihenfolge bei Disaster: (1) Shared aus Deploy falls nötig · (2) Locals aus Snapshot · (3) `crm-storage/<fqdn>/` · (4) DB in **vorbereitete** DB (Name aus Locals) · (5) Symlink/Rechte · (6) Smoke Login + Beleg.  
Tags laut CB3 (`layer=db|storage|locals|certs`, `fqdn=…`) gezielt nutzen — nicht „alles blind“.

#### B5 — Wenn restic fehlt

| Zustand | Vorgehen |
|---------|----------|
| Box/restic nicht live | Schicht A (UI/Staging) nutzen; B-Protokoll bereithalten für CB7 |
| Snapshot korrupt / Passphrase weg | Repo unbrauchbar → Neu-init nur Freigabe; Restore aus Schicht A falls vorhanden |
| Falsche Instanz im Include | abbrechen; richtige `fqdn`-Tags; nie Querschnitt-Restore |

---

### (C) Zertifikatspfad (ELSTER / Org)

| Punkt | Soll |
|-------|------|
| Ablage Ist | `DG_STORAGE/elster/` → auf GEX `/mnt/data/crm-storage/<fqdn>/elster/` · Datei typ. `software-certificate.pfx` (`ElsterCertificateStorage`) |
| Meta/PIN | Zert-Passwort verschlüsselt in Settings/DB — **nicht** Klartext in Backup-Logs; PIN nie in Chat |
| Locals | `config/elster.local.php` (falls vorhanden) mit Locals-Restore (A2/B), getrennt vom `.pfx` |
| Backup-Schicht | CB3: eigener Include / Tag `layer=certs` |
| Restore-Stichprobe | Datei `.pfx` (oder Verzeichnis) nach Staging restoren; **Existenz + Größe** prüfen — Zertifikat nicht in Git legen, nicht unverschlüsselt mailen |
| Nach Live-Restore | Einstellungen → ELSTER: Meta/Ablauf prüfen; ERiC-Readiness erst wenn C1/Freigabe — hier nur Datei-Pfad |
| Fehlt Zert im Snapshot | aus Secret-Store/Offline-Kopie laut Betriebsprozess; nie aus Shared-Code |

**Payroll-ELSTER-Ablage** (`storage/payroll/elster/`) ist fachlich getrennt — bei Bedarf eigener Include; gleiches Vorsichtsprinzip (kein Klartext).

---

### Stichproben-Matrix (für CB7 / Betrieb)

| Probe | Quelle | Ziel | Erfolgskriterium | Live-DB? |
|-------|--------|------|------------------|----------|
| Dump-Header | UI `database.sql` oder restic | Staging-Datei | Header MariaDB-Dump; Größe > 0 | nein |
| Eine Storage-Datei | UI `files/storage/…` oder restic `crm-storage/<fqdn>/` | Staging | Datei lesbar | nein |
| Zert-Datei | restic `…/elster/` oder UI-Storage | Staging | `.pfx` (o. ä.) vorhanden | nein |
| DB-Import | Dump | **Test-DB** | Import Exit 0; grobe Tabellen-OK | nur Test |
| Voll-Instanz | A oder B | Produktiv | Freigabe + Wartung + Smoke | **nur Freigabe** |

---

### Kurzfazit CB4

Restore ist spezifiziert für **(A)** UI/Staging-Instanz, **(B)** restic Datei+Dump-Header, **(C)** ELSTER-Zert-Pfad — inkl. Staging-Default und Produktiv-Verbot ohne Freigabe. **Live-Probe = CB7.** Retention-Matrix = **CB5** ✅.

---

## CB5 — Retention- / Löschkonzepte-Übersicht

> Stand **2026-12-16**. **Ist-Matrix** der vorhandenen Fristen/Trigger + klare Lücken.  
> Kein neues Lösch-Feature (E5/E7). Keine Secrets. Live Box/`forget` = **CB7 + Freigabe**.  
> Quellen: `EmployeeRetentionService` · `RecruitingRetentionService` · `BackupService` · `LoginThrottle` · CB2/CB3 · [`CRON-AUTOSTART.md`](CRON-AUTOSTART.md) · [`RECRUITING-DSGVO-DSB.md`](RECRUITING-DSGVO-DSB.md) · [`KDV-TODO.md`](KDV-TODO.md).

### Matrix

| Thema | Service / Ort | Frist | Trigger | GoBD / DSGVO-Hinweis | Status |
|-------|---------------|-------|---------|----------------------|--------|
| **Mitarbeiter nach Austritt** | `EmployeeRetentionService` · `EmployeeData::computeRetentionUntil` · Kontakt `employee_data` / Dateien | **10 Jahre** ab `exit_date` (`RETENTION_YEARS = 10`) | CRM `/app`: `runOnCrmAccess()` nur **1.–14. Januar**, max. 1×/Sitzung; optional `cron.php?job=employee-retention` / CLI `bin/db-purge-expired-employees.php`; zusätzlich `applyIfExpired` beim Kontakt-Lesen im Fenster | DSGVO: Personaldaten nach Zweckende löschen; **10 J.** übliche Personal-/Nachweis-Praxis (kein Ersatz für steuerliche Belegaufbewahrung). **Wirkung:** Mitarbeiterprofil + Dateien weg; Kontaktstamm bleibt, Rolle → Kunde. Log: `storage/logs/cron-purge.log` | **Ist** |
| **Bewerber / Absage** | `RecruitingRetentionService` · `dg_job_applications.retention_until` · `RecruitingPrivacySettings` | Feld `retention_until`; Default **6 Monate** nach Absage/Zurückgezogen (Instanz **1–24** Monate) | Täglich 1× `runIfDue()` in `App::boot()`; optional `cron.php?job=recruiting-retention` | DSGVO / AGG-Rechtsverteidigung; **nicht** GoBD. Laufend/hired **nicht** auto-löschen. Löscht Bewerbung + Dateien + Events; Bewerber nur ohne weitere Akte. Fach: [`RECRUITING-DSGVO-DSB.md`](RECRUITING-DSGVO-DSB.md) | **Ist** |
| **UI-Backup-Ordner** | `BackupService` → `storage/backups/` | max. **14** Ordner (`MAX_BACKUPS`) ≈ ~2 Wochen bei täglichem Lauf | `runIfDue()` erster Request/Tag; Cleanup nach erfolgreichem Backup | Hilfs-Dump inkl. personenbezogener Instanzdaten — **kein** Off-site-Ersatz, **kein** GoBD-Archiv. Ältere Ordner werden gelöscht | **Ist** |
| **Server-Staging** | `/mnt/data/backup-staging/` (NVMe B) | **1–3 Tage**, dann weg | Timer/Skript laut CB3 (nach Backup); Archiv = Box | Kurzlebig; enthält Dumps/Locals — Zugriff nur Ops. Kein monatelanges Archiv auf NVMe | **Spec** (Live CB7) |
| **Off-site restic** | Hetzner Storage Box · `restic forget`/`prune` | **bestätigt:** `--keep-daily 14 --keep-weekly 8 --keep-monthly 6` | Nacht-Job nach Backup (CB3); prune nicht jede Nacht zwingend | Disaster-Recovery. **GoBD-Aufbewahrung von Belegen** läuft über Live-`crm-storage`/DB (kein Auto-Löschen dort) — `forget` steuert nur Snapshot-Anzahl auf der Box, nicht die gesetzliche Belegpflicht in der Instanz | **Spec** (Live CB7) |
| **Login-Throttle** | `LoginThrottle` · Tabelle `dg_login_attempts` | Einträge **älter als 7 Tage** löschen; Sperre **5**/15 Min bzw. **20**/24 h | `cleanup()` bei `check()` / Listen | Sicherheit / Missbrauchsschutz — **keine** Personalakte, kein GoBD-Thema | **Ist** |
| **Stempeluhr-Sessions** | `TimeKioskPinRepository::purgeExpiredSessions` · `dg_time_kiosk_sessions` | bis `expires_at` | bei Kiosk-Zugriff | Session-Sicherheit; Stempel-/HR-Aufbewahrung folgt Mitarbeiter-/FiBu-Regeln, nicht diesem Purge | **Ist** |
| **Firm-SSO JTI** | `FirmSsoService` (Settings-Store) | Ablauf `exp` (+ Puffer); Store-Cap ~500 | bei JTI-Prüfung | Replay-Schutz Multi-Firma — kurzlebig, kein Archiv | **Ist** |
| **Belege / Buchhaltung / `crm-storage`** | Instanz-DB + `/mnt/data/crm-storage/<fqdn>/` | **kein Auto-Lösch-Job** im CRM | — | **GoBD / AO:** handels-/steuerliche Aufbewahrung (typ. **10** bzw. **8** Jahre je Unterlage) — bewusst **kein** stilles Löschen von Belegen/Journal. Backup (UI/restic) sichert, ersetzt die Frist nicht | **Ist** (kein Purge) |
| **KDV nach Vertragsende** | Betreiber / Kundeninstanz | Frist **nicht** definiert | — | Eigene Lücke: Backup pro Kunde + Löschen nach Vertragsende — [`KDV-TODO.md`](KDV-TODO.md). **Nicht** C2-Code, nicht still mitbauen (E6) | **offen** |

### Regeln (kurz)

1. Retention-Doc = **Ist + Lücken** — keine neue Datenklasse ohne Freigabe löschen.  
2. Schicht A (UI-14) ≠ Schicht B (Staging 1–3 Tage ≠ restic 14/8/6).  
3. restic-Retention **14/8/6** ist der verbindliche Vorschlag für CB7; Abweichung nur mit Ops-Freigabe.  
4. KDV-Vertragsende bleibt **offen** außerhalb dieser Serie.

### Kurzfazit CB5

Lösch-/Aufbewahrungs-Ist ist kartiert: Personal **10 J.** (Januar-Fenster), Recruiting **6 Mon.** (konfigurierbar), UI-Backups **14**, Security-Kurzfristen (Login 7 Tage / Sessions / JTI), Staging **1–3 Tage**, restic **14/8/6**. Belege ohne Auto-Purge (GoBD). **Offene Zeile:** KDV nach Vertragsende. Lückenliste = **CB6** ✅ · Live = **CB7 + Freigabe**.

---

## CB6 — Lückenliste (Ist vs Soll)

> Stand **2026-12-16**. Verdichtung aus **CB1–CB5**. Nur Docs.  
> **Kein** PHP, **kein** Live-Ops, **kein** neues Lösch-/Backup-Feature. Folge-IDs höchstens **benennen**.  
> Live Zwischenziel All-Inkl / restic / Timer / Restore-Probe = **CB7 + ausdrückliche Freigabe**. Closeout = **CB8**. Storage Box = später (CB3 behalten).

### A — Spec ok (kein weiterer C2-Doc-Bedarf)

| Thema | Quelle | Bewertung |
|-------|--------|-----------|
| Zwei Schichten getrennt (UI-Hilfe ≠ Off-site) | CB1, CB2 E1/E4 | klar; UI ersetzt restic **nicht** |
| Was/Wo/Rhythmus (DB, Locals, `crm-storage`, Zert, Shared) | CB2 | verbindliches Soll-Konzept |
| Staging 1–3 Tage · Archiv = Off-site | CB2, CB3, CB5 | Spec geschlossen; Ziel = All-Inkl jetzt / Box später |
| restic-Retention **14/8/6** | CB2, CB3, CB5 | Vorschlag bestätigt; Live-Justierung nur Ops/Freigabe |
| Ops-Checkliste **Box** (Langfrist) | CB3 | Spec geschlossen + **behalten**; Live-Box = später |
| Zwischenziel All-Inkl + Kapazität/NC-Hinweis | E8–E9, CB7 | Entscheidung 2026-12-17 |
| Restore-Protokoll (A) UI/Staging · (B) restic Stichprobe · (C) Zert-Pfad | CB4 | Spec geschlossen; Live-Probe = CB7 |
| Retention-Ist-Matrix (Personal, Recruiting, UI-14, Throttle, Sessions, JTI, Belege ohne Purge) | CB5 | kartiert |
| Nicht-Ziele (Ollama/Comfy, Shared täglich, SX65 erst, kein neues CRM-Backup-Modul) | CB2 | verbindlich |
| UI-`BackupService` + Selftests | CB1, Abgrenzung | Ist-Produkt; nicht neu erfinden |

### B — Ops offen (nur Live / Freigabe — kein Code in C2)

| Lücke | Ist | Soll | Nächste Aktion |
|-------|-----|------|----------------|
| Off-site-Ziel **jetzt** | restic → **All-Inkl** live | All-Inkl (~250 GB), eigener Ordner | **CB7 ✅** |
| Freier Speicher All-Inkl | ~29 GB belegt / ~220 GB frei | Puffer für CRM-Snapshots ok | **CB7 ✅** |
| Hetzner-Provider-Backup | **nicht eingerichtet** (E10) | kein Ersatz für Schicht B | **CB7 ✅** |
| Storage Box | Spec CB3; **nicht** bestellt | später bei Kundenwachstum | Spec behalten |
| `restic` + Repo | init + Env `0600` + Passphrase Server | Passphrase offline beim Betreiber | **CB7 ✅** |
| Täglicher Server-Dump → Staging | Timer + Skript live | Dump je Instanz → Staging + Locals | **CB7 ✅** |
| Off-site-Backup `crm-storage` + Zert-Include | live (Tags `layer=storage`/`certs`) | täglich inkrementell | **CB7 ✅** |
| Timer / systemd oder Cron | `dg-crm-restic.timer` 02:30 Berlin | Lockfile · Log | **CB7 ✅** |
| Monitoring Exit + Quota + Snapshot-Alter | Exit-0-Lauf + Quota notiert | Alarm/Mail optional später | **CB7 ✅** (Basis) |
| Restore-Stichprobe GEX | Dump-Header + Datei + Zert-Pfad OK | kein Produktiv-Overwrite | **CB7 ✅** |
| ELSTER-Zert separat im Off-site | Tag `layer=certs` live | eigener Include/Tag | **CB7 ✅** |

### C — Außerhalb C2 / Folge nur benennen (nicht bauen)

| Lücke | Warum nicht C2 | Benannte Folge |
|-------|----------------|----------------|
| **KDV Backup/Löschen nach Vertragsende** | E6; Zeile in CB5 **offen** | weiter [`KDV-TODO.md`](KDV-TODO.md) — **kein** stilles Mitbauen; ggf. spätere KDV-Mini-IDs dort, nicht CB* |
| **Storage Box Kauf / Migration All-Inkl→Box** | bewusst später (E2/E8) | Ops nach Wachstum; CB3-Checkliste §8; keine CB-Code-ID jetzt |
| **SX65 / Robot als Zusatz-Off-site** | bewusst später (CB2 Nicht-Ziel) | Ops/Wachstum; keine CB-Code-ID |
| **Payroll-ELSTER-Ablage** (`storage/payroll/elster/`) | fachlich getrennt; gleiches Vorsichtsprinzip | bei Bedarf **Ops-Include** in CB7-Notiz; kein neues CRM-Modul |
| **Neues CRM-Backup-Modul / Auto-Purge neuer Datenklassen** | E1, E5, E7 | **nicht** beauftragen, solange Spec+Ops reichen |
| **PHP/Feature-Code aus C2** | E7: nur wenn konkrete Lücke + **neue** Mini-ID beauftragt | derzeit **keine** PHP-Folge nötig — Spec ok, Engpass = Ops (**CB7**) |
| Optional später (nur falls nach CB7 noch Produktlücke): z. B. CRM-seitige Backup-Alarm-UI | nicht aus CB1–CB5 abgeleitet als Muss | höchstens **später CB9…** nach Auftrag — **nicht** implementieren |

### D — Empfohlene Reihenfolge ab hier

1. **CB7 ✅** 2026-12-17: All-Inkl-Kapazität · restic init → All-Inkl · Probe · Restore-Stichprobe · Timer · Hetzner-Backup geklärt · **keine** Box-Bestellung · CB3 behalten.  
2. **CB8 ✅** 2026-12-17: Closeout Parent-Docs (Ist = All-Inkl-Zwischenziel; Box = später).  
3. Box-Kauf / SX65 / KDV-Vertragsende / ggf. CB9… nur nach **eigenem** Auftrag.

### Kurzfazit CB6

Docs-Soll für C2 ist geschlossen. **Betrieb Zwischenziel All-Inkl = CB7 ✅**. **Closeout CB8 ✅**. Storage Box bleibt Spec (**CB3**), Kauf später. Code-Folge aus CB1–CB5 **nicht** nötig.

---

## CB7 — Live Zwischen-Off-site All-Inkl (+ Klärung Hetzner-Backup)

> Stand Plan **2026-12-17**. Ausführung nur mit **Freigabe-Satz** im Prompt.  
> **Ziel jetzt:** Schicht B auf **All-Inkl** (`w0217246`, ~**250 GB**).  
> **Nicht:** Storage Box bestellen · CB3-Docs löschen/umschreiben (nur Verweis „später“ ok) · Secrets in Git/Chat · Produktiv-DB-Overwrite ohne Extra-Freigabe.

### Voraussetzungen

| # | Check |
|---|--------|
| 1 | CB3–CB6 gelesen; Includes/Retention/Restore analog CB3/CB4/CB5 |
| 2 | GEX45 SSH ok; Staging `/mnt/data/backup-staging/` |
| 3 | All-Inkl SFTP/SSH-Zugang nur Server/Secret-Store ([`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md)) |
| 4 | Freigabe-Satz im Prompt vorhanden |

### Ablauf (Ops)

1. **Kapazität All-Inkl messen** — belegter vs. freier Speicher (~250 GB Quota). Nextcloud: **live auf GEX**; All-Inkl-Quelle/Rollback ggf. noch vorhanden (Schätzung ~50 GB — **Ist** notieren). Genug Puffer für CRM-Snapshots?
2. **Zielordner** auf All-Inkl anlegen (nur Backup/restic; nicht in App-DocumentRoots mischen). Pfad nur Ops-Notiz, nicht Git mit Secrets.
3. **`restic` auf GEX** — Env `0600`, Passphrase offline + Server-Datei, Repo-URL = SFTP (o. ä.) → All-Inkl-Zielordner.
4. **`restic init`** · `restic snapshots` (leer ok).
5. **Probe:** Dump **einer** Dev-/Test-Instanz → Staging → `restic backup` (Tags wie CB3).
6. **Restore-Stichprobe** laut CB4 (Dump-Header + eine Datei → Staging; kein Produktiv-Overwrite).
7. **Timer** (systemd oder Cron, Berlin) · einen Exit-0-Lauf + Quota-Check dokumentieren.
8. **Hetzner-Provider-Backup klären** (E10): Robot/Snapshots/Images — **ja/nein**, Produktname, was es abdeckt. Kurz in Ergebnisnotiz: ersetzt Schicht B **nicht**.
9. Ergebnisnotiz unten (Datum, Ziel = All-Inkl, Probe-Instanz, Hetzner-Backup-Status, freier Speicher) — **keine** Secrets. Status CB7 `[x]`.

### Ergebnisnotiz (CB7-Lauf 2026-12-17)

| Feld | Wert |
|------|------|
| Datum | **2026-12-17** |
| Off-site-Ziel | All-Inkl `w0217246` · restic-Repo per SFTP (Ordner außerhalb DocumentRoot; Pfad nur Ops/Server) |
| Freier Speicher (ca.) | Account ~**29 GB** belegt (davon `www` ~27 GB) bei Quota ~**250 GB** → **~220 GB** frei; restic-Repo nach Probe+Voll-Lauf ~**166 MB** |
| Rest All-Inkl (NC-Quelle o. ä.) | `cloud.ganz-om.de` Quelle noch ~**14 GB**; CRM-Orphan-Bäume ~2–3 GB/Host; NC **live** auf GEX |
| Probe-Instanz (FQDN) | **`ganz-om.de`** (Dev) |
| Restore-Stichprobe | **OK** — Dump-Header MariaDB `dg_ganz_om` (183× `CREATE TABLE`); Datei `backup-state.json`; Zert-Pfad `elster/` → Staging `restore-probe` (danach bereinigt). **Kein** Produktiv-DB-Overwrite |
| Timer aktiv | **ja** — `dg-crm-restic.timer` enabled/active · `OnCalendar=02:30 Europe/Berlin` · Oneshot **Exit 0** 2026-12-17; `restic` **0.18.1** |
| Hetzner-Provider-Backup | **geklärt: nicht eingerichtet** (kein Robot-Backup-Space-Mount, kein Snapshot-Dienst). Ersetzt Schicht B **nicht**. RAID1 degraded `[2/1]` = **erwartet** ([`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md)); kein Heal/`--add` |
| Storage Box | **nicht** bestellt; CB3 Spec bleibt |
| Secrets | Passphrase + SSH-Key nur Server (`/etc/dg-crm/…`, `/root/.ssh/…`) — **nie** Git/Chat; Passphrase **offline** beim Betreiber sichern |
| Ops-Hinweis | `instances-db.map`: `dg.ganz-soft.de` ohne `database.local.php` → nicht im Dump-Map (kein Blocker) |

---

## CB8 — Closeout

> Nur Docs. Kein Live-Ops, keine Box-Bestellung, kein PHP.  
> **Erledigt 2026-12-17.**

### Checklist

1. [x] Alle CB0–CB8 Statushaken `[x]` (CB7 Live All-Inkl erledigt).
2. [x] Parent C2 in [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md): Haken + Kurznotiz **Ist = All-Inkl-Zwischenziel · Box später**.
3. [x] [`TODOS.md`](TODOS.md): C2 geschlossen; Next ohne CB* als Default.
4. [x] [`PB3B-BACKUP-OFFSITE.md`](PB3B-BACKUP-OFFSITE.md) + [`VOR-HETZNER-CHECK.md`](VOR-HETZNER-CHECK.md): Verweiszeile Ist/Zwischenziel vs. Langfrist-Box (CB3).
5. [x] **CB3 Storage-Box-Vorbereitung bleibt**; Umschalten bei Kundenwachstum = eigener Ops-Schritt (kein stilles Löschen der Spec).

### Kurzfazit CB8

| Feld | Wert |
|------|------|
| Serie | **CB0–CB8 ✅** (C2 Backup/Retention geschlossen) |
| Off-site-Ist | **All-Inkl** Zwischenziel (restic + Timer + Restore-Stichprobe, CB7) |
| Off-site-Soll Wachstum | **Hetzner Storage Box** — Spec **CB3 behalten**; Kauf/Migration eigener Ops-Schritt |
| Hetzner-Provider-Backup | nicht eingerichtet · kein Ersatz für Schicht B |
| PHP/Feature | keine Folge aus C2 nötig (E7) |
| Offen außerhalb C2 | KDV Vertragsende-Löschung · Box-Kauf · SX65 · LDAP LT9b–d · ERiC/C1 · L10 |

---

## Abgrenzung

| Thema | Serie |
|-------|--------|
| ERiC / UStVA live | C1 / `ELSTER-ERIC-TODO.md` |
| LDAP Gerätetest | `LDAP-PHASE2-REST-PLAN.md` LT9b–d |
| License All-Inkl abschalten | L10 / `LICENSE-SERVER-GEX-CUTOVER.md` |
| Shared-Core Cutover | SC* / PB* (erledigt) |
| Instanz-Backup-Selftests | bereits `bin/backup-*-selftest.php` — nur nutzen, nicht neu erfinden |
| Nextcloud Cutover | [`CLOUD-NEXTCLOUD-GEX-CUTOVER.md`](CLOUD-NEXTCLOUD-GEX-CUTOVER.md) (Kapazität All-Inkl-Quelle) |

---

## Verweise

| Datei | Rolle |
|-------|--------|
| [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) | Parent C2 |
| [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) | SC6a Backup-Matrix |
| [`PB3B-BACKUP-OFFSITE.md`](PB3B-BACKUP-OFFSITE.md) | Off-site-Skizze · CB3 Box-Spec · CB7 All-Inkl-Zwischenziel |
| [`BACKUP-RESTORE-TEST.md`](BACKUP-RESTORE-TEST.md) | UI-/Dev-Restore-Notiz (PA3b) · GEX-Protokoll = **CB4** |
| [`CRON-AUTOSTART.md`](CRON-AUTOSTART.md) | Tages-Backup + Purge-Trigger |
| [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) | Staging-Pfade / Platten |
| [`VOR-HETZNER-CHECK.md`](VOR-HETZNER-CHECK.md) | Aufbewahrung / Retention-Haken |
| [`KDV-TODO.md`](KDV-TODO.md) | Backup/Löschung nach Vertragsende (außerhalb CB-Code) |
| [`CLOUD-NEXTCLOUD-GEX-CUTOVER.md`](CLOUD-NEXTCLOUD-GEX-CUTOVER.md) | NC live GEX; All-Inkl-Quelle/Platz |
| [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md) | All-Inkl SSH/SFTP (Secrets) |
