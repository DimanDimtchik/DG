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
| CB3 | [x] 2026-12-16 Ops-Spec Storage Box + restic (Docs; Live = Freigabe) |
| CB4 | [x] 2026-12-16 Restore-Protokoll GEX (Docs) |
| CB5 | [x] 2026-12-16 Retention-/Löschkonzepte-Übersicht (Docs) |
| CB6 | [x] 2026-12-16 Lückenliste Ist vs Soll (Docs; Folge-IDs nur benannt) |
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
| Retention (Vorschlag) | täglich · **14** täglich · **8** wöchentlich · **6** monatlich (**CB5 bestätigt**; Live-Justierung nur Ops/Freigabe) |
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

**Nächste Docs:** CB4–CB6 ✅ · Live Box/restic = **CB7 + Freigabe** · Closeout = **CB8**.

---

## CB3 — Ops-Spec Storage Box + restic

> Stand **2026-12-16**. Ausführbare Ops-Checkliste für Schicht B (Server/Off-site) laut CB2.  
> **Kein Live-Lauf in dieser Mini-ID.** Jeder Schritt mit 🔴 = erst nach ausdrücklicher Freigabe (Prompt wie CB7).  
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

### 8. Live-Checkliste (nur CB7)

Kurzübernahme für den Freigabe-Lauf (Details oben):

1. 🔴 Box gebucht · Zugang nur Secret-Store/Server  
2. 🔴 `restic` installiert · Env + Passphrase-Datei `0600` · offline-Kopie Passphrase  
3. 🔴 `restic init` · leeres Repo bestätigt  
4. 🔴 Probe: Dump einer **Dev-/Test-Instanz** → Staging → `restic backup` (Tags)  
5. 🔴 Restore-Stichprobe laut CB4 (Datei + Dump-Header), nicht Produktiv-Overwrite  
6. 🔴 Timer aktivieren · einen erfolgreichen Exit + Quota-Check dokumentieren  
7. Ergebnis + Datum in Plan-Notiz (CB7) — **keine** Secrets

### Kurzfazit CB3

Ops-Pfad ist spezifiziert (Box → Env/Passphrase → Includes → Timer → Monitoring → Rollback). **Umsetzung auf GEX = CB7 mit Freigabe.** Restore-Protokoll = **CB4** ✅; Retention-Matrix = **CB5** ✅.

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
> Live Box/restic/Timer/Restore-Probe = **CB7 + ausdrückliche Freigabe**. Closeout = **CB8**.

### A — Spec ok (kein weiterer C2-Doc-Bedarf)

| Thema | Quelle | Bewertung |
|-------|--------|-----------|
| Zwei Schichten getrennt (UI-Hilfe ≠ Off-site) | CB1, CB2 E1/E4 | klar; UI ersetzt restic **nicht** |
| Was/Wo/Rhythmus (DB, Locals, `crm-storage`, Zert, Shared) | CB2 | verbindliches Soll-Konzept |
| Staging 1–3 Tage · Archiv = Box | CB2, CB3, CB5 | Spec geschlossen |
| restic-Retention **14/8/6** | CB2, CB3, CB5 | Vorschlag bestätigt; Live-Justierung nur Ops/Freigabe |
| Ops-Checkliste Box → Env → Includes → Timer → Monitoring → Rollback | CB3 | Spec geschlossen; Umsetzung = CB7 |
| Restore-Protokoll (A) UI/Staging · (B) restic Stichprobe · (C) Zert-Pfad | CB4 | Spec geschlossen; Live-Probe = CB7 |
| Retention-Ist-Matrix (Personal, Recruiting, UI-14, Throttle, Sessions, JTI, Belege ohne Purge) | CB5 | kartiert |
| Nicht-Ziele (Ollama/Comfy, Shared täglich, SX65 erst, kein neues CRM-Backup-Modul) | CB2 | verbindlich |
| UI-`BackupService` + Selftests | CB1, Abgrenzung | Ist-Produkt; nicht neu erfinden |

### B — Ops offen (nur Live / Freigabe — kein Code in C2)

| Lücke | Ist | Soll | Nächste Aktion |
|-------|-----|------|----------------|
| Storage Box | nicht als bestellt dokumentiert | Hetzner Storage Box + Zugang nur Server/Secret-Store | **CB7** Freigabe |
| `restic` + Repo | kein dokumentierter init | Paket · Env `0600` · Passphrase offline · `restic init` | **CB7** |
| Täglicher Server-Dump → Staging | Staging-Ordnerbaum angelegt; **kein** Tages-Cron dokumentiert | Dump je Instanz → `/mnt/data/backup-staging/<datum>/` + Locals-Nebenkopie | **CB7** (Skript/Timer laut CB3) |
| Off-site-Backup `crm-storage` + Zert-Include | Pfade Ist; **kein** restic-Lauf | täglich inkrementell + Tag `layer=certs` | **CB7** |
| Timer / systemd oder Cron | nicht als aktiv dokumentiert | Berlin ~02:30 · Lockfile · Log | **CB7** |
| Monitoring Exit + Quota + Snapshot-Alter | Spec in CB3 | Alarm bei Exit≠0; Quota; letzter Snapshot < ~36 h | **CB7** (Betriebsalarm Ops, nicht CRM-Feature) |
| Restore-Stichprobe GEX | Protokoll CB4; Live fehlt | Dump-Header + eine Datei (+ optional Zert) nach Staging | **CB7** — **kein** Produktiv-DB-Overwrite ohne Extra-Freigabe |
| ELSTER-Zert separat im Off-site | mit Storage möglich; kein eigener dokumentierter Lauf | eigener Include/Tag | **CB7** (Pfad laut CB3/CB4) |

### C — Außerhalb C2 / Folge nur benennen (nicht bauen)

| Lücke | Warum nicht C2 | Benannte Folge |
|-------|----------------|----------------|
| **KDV Backup/Löschen nach Vertragsende** | E6; Zeile in CB5 **offen** | weiter [`KDV-TODO.md`](KDV-TODO.md) — **kein** stilles Mitbauen; ggf. spätere KDV-Mini-IDs dort, nicht CB* |
| **SX65 / Robot als Zusatz-Off-site** | bewusst später (CB2 Nicht-Ziel) | Ops/Wachstum nach stabilem restic→Box; keine CB-Code-ID |
| **Payroll-ELSTER-Ablage** (`storage/payroll/elster/`) | fachlich getrennt; gleiches Vorsichtsprinzip | bei Bedarf **Ops-Include** in CB7-Notiz; kein neues CRM-Modul |
| **Neues CRM-Backup-Modul / Auto-Purge neuer Datenklassen** | E1, E5, E7 | **nicht** beauftragen, solange Spec+Ops reichen |
| **PHP/Feature-Code aus C2** | E7: nur wenn konkrete Lücke + **neue** Mini-ID beauftragt | derzeit **keine** PHP-Folge nötig — Spec ok, Engpass = Ops (**CB7**) |
| Optional später (nur falls nach CB7 noch Produktlücke): z. B. CRM-seitige Backup-Alarm-UI | nicht aus CB1–CB5 abgeleitet als Muss | höchstens **später CB9…** nach Auftrag — **nicht** implementieren |

### D — Empfohlene Reihenfolge ab hier

1. **CB7** (🔴 Freigabe-Satz im Prompt): Box · restic init · Probe Dev-/Test-Instanz · Restore-Stichprobe laut CB4 · Timer · Ergebnisnotiz ohne Secrets.  
2. **CB8**: Closeout-Haken Parent-Docs (`IQ-STROM` C2, `TODOS`, Verweiszeilen).  
3. KDV-Vertragsende / SX65 / ggf. CB9… nur nach **eigenem** Auftrag.

### Kurzfazit CB6

Docs-Soll für C2 ist geschlossen (Konzept, Ops-Spec, Restore, Retention). **Offen ist Betrieb:** Storage Box + restic + Dump-Cron + Monitoring + Live-Restore-Probe → **CB7 mit Freigabe**. Code-Folge aus CB1–CB5 **nicht** nötig; KDV-Vertragsende bleibt eigene Serie. Nächste Mini-ID: **CB7** (nur mit Freigabe) bzw. ohne Freigabe nur **CB8** Closeout der Doc-Serie.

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
| [`PB3B-BACKUP-OFFSITE.md`](PB3B-BACKUP-OFFSITE.md) | Off-site-Skizze · Verweis Ops-Spec CB3 |
| [`BACKUP-RESTORE-TEST.md`](BACKUP-RESTORE-TEST.md) | UI-/Dev-Restore-Notiz (PA3b) · GEX-Protokoll = **CB4** |
| [`CRON-AUTOSTART.md`](CRON-AUTOSTART.md) | Tages-Backup + Purge-Trigger |
| [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) | Staging-Pfade / Platten |
| [`VOR-HETZNER-CHECK.md`](VOR-HETZNER-CHECK.md) | Aufbewahrung / Retention-Haken |
| [`KDV-TODO.md`](KDV-TODO.md) | Backup/Löschung nach Vertragsende (außerhalb CB-Code) |
