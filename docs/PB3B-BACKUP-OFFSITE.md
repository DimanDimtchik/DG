# PB3b — Backup / Off-site Ziel GEX45 (Skizze)

> Stand: **2026-12-17** (Zwischenziel All-Inkl · **C2 CB0–CB8 ✅**) · Mini-ID **PB3b** · Plan: [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md) · Platten: [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md)  
> **Nur Skizze** (PB3b). Cutover-Daten = **PB4**.  
> **Umsetzung C2 (tokenarm):** [`C2-BACKUP-RETENTION-REST-PLAN.md`](C2-BACKUP-RETENTION-REST-PLAN.md) (**CB0–CB8 ✅** Closeout).  
> **Verbindliches Konzept:** C2 **CB2**. **Box-Ops-Spec:** C2 **CB3** (**behalten**, Kauf später bei Wachstum).  
> **Live-Ist:** Zwischen-Off-site **All-Inkl** (~250 GB) · restic + Timer (**CB7**) · **keine** Storage-Box-Bestellung · Closeout **CB8 ✅**.

---

## Entscheidung

| Punkt | Soll |
|-------|------|
| **Lokal NVMe** | Kurzlebige Staging-Dumps unter `/mnt/data/backup-staging/` — **kein** monatelanges Backup-Archiv auf den 2×512‑GB-NVMe |
| **Off-site jetzt** | **All-Inkl** (`w0217246`, ~250 GB) als restic-/SFTP-Ziel — bis Kundenstamm wächst |
| **Off-site später** | **Hetzner Storage Box** (CB3 Spec **nicht löschen**); SX65/Robot nur Zusatz |
| **Werkzeug** | **restic** (verschlüsselt, inkrementell) von GEX → aktuelles Off-site-Ziel |
| **Hetzner-Provider-Backup** | **nicht eingerichtet** (CB7 2026-12-17) — **kein Ersatz** für App-/restic-Schicht |
| **Inhalt** | Pro Instanz: DB-Dump + `crm-storage/<host>/` + `config/*.local.php` — **kein** CRM-Code-Baum (kommt aus Deploy/Git) |
| **Nicht** | Ollama-/Comfy-Modelle als Pflicht-Backup (groß, neu ladbar); Secrets nur verschlüsselt in restic, nie in Git; Box jetzt bestellen |

Begründung: GEX45 hat wenig freie NVMe-B-Reserve (~100 GB bei vollem Startbudget). Off-site entkoppelt Plattenausfall und Füllstand von der Wiederherstellung.

---

## Datenfluss (Soll)

```text
MariaDB (/var/lib/mysql)
  → mysqldump | mariadb-backup
  → /mnt/data/backup-staging/<datum>/

/mnt/data/crm-storage/<instanz>/
  + Instanz-Locals
  → restic backup → Off-site
       jetzt: All-Inkl (~250 GB)
       später: Hetzner Storage Box (CB3)

Retention (**CB5 bestätigt**; Live-Justierung nur Ops/Freigabe):
  staging lokal: 1–3 Tage
  restic: täglich · 14 täglich · 8 wöchentlich · 6 monatlich
```

CRM-UI-Backup ([`BACKUP-RESTORE-TEST.md`](BACKUP-RESTORE-TEST.md)) bleibt **Instanz-Hilfe**; Server-restic ist die **Maschinen- und Off-site-Schicht**.

---

## Was wohin

| Was | Staging (NVMe B) | Off-site (All-Inkl jetzt / Box später) |
|-----|------------------|----------------------------------------|
| DB alle Instanzen | ja (Dump) | ja (restic) |
| `crm-storage/*` | nein (Quelle ist schon NVMe B) | ja (direkt restic) |
| Locals | mit Instanz-Backup / staging | ja |
| `/var/www/dg-crm/shared` | nein | optional selten; Deploy reicht meist |
| ELSTER-Zertifikate | getrennt, verschlüsselt | ja, eigener restic-Pfad oder starkes Include |
| Ollama/Comfy | nein Pflicht | nein Pflicht |

Bei **NVMe B > 85 %**: ältere Belegjahre zuerst off-site archivieren (Disk-Layout § Größenbudget), nicht „mehr Backup auf dieselbe Platte“.

---

## Off-site-Produkt

| Option | Rolle |
|--------|--------|
| **All-Inkl (~250 GB)** | **Zwischenziel jetzt** (CB7) — freier Speicher vor Live messen; NC live auf GEX, All-Inkl-Quelle ggf. noch Platz |
| **Hetzner Storage Box** | Langfrist bei Wachstum; Ops-Spec **CB3 behalten** — **jetzt nicht** bestellen |
| Robot / Provider-Backup | Zusatz; Status bei CB7 klären; ersetzt restic **nicht** |
| SX65 | bewusst **später** / Wachstum |

All-Inkl-`restic init` / Timer = **CB7 ✅**. Box-Kauf / Migration All-Inkl→Box = eigener Ops-Schritt später (**CB3 Spec behalten**).

---

## Vor Betrieb (Live-Haken)

> Box-Checkliste: C2 **CB3** (später, Spec behalten). Zwischenziel-Live: C2 **CB7 ✅** · Serie **CB0–CB8 ✅** 2026-12-17.

- [x] All-Inkl: freien Speicher gemessen (~29 GB belegt / ~250 GB Quota) · Backup-/restic-Ordner getrennt von App-Resten
- [x] `restic` auf GEX · Repo init → All-Inkl · Passphrase auf Server + **offline beim Betreiber sichern**
- [x] Erster Lauf: Probe `ganz-om.de` · Restore-Stichprobe Datei + Dump-Header
- [x] systemd-Timer täglich 02:30 Europe/Berlin · Oneshot Exit 0
- [x] Monitoring: Job-Exit (Log) + freie All-Inkl-Quota notiert (~220 GB)
- [x] Hetzner-Provider-Backup: **nicht eingerichtet** (kein Mount/Snapshot-Dienst)
- [x] Storage Box: Spec CB3 bleibt; Kauf erst bei Wachstum

---

## Verweise

| Datei | Rolle |
|-------|--------|
| [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) | NVMe A/B · staging-Pfad |
| [`BACKUP-RESTORE-TEST.md`](BACKUP-RESTORE-TEST.md) | Instanz-Backup-Übung All-Inkl |
| [`PB3A-CUTOVER-CHECKLISTE.md`](PB3A-CUTOVER-CHECKLISTE.md) | Dump-Reihenfolge Cutover |
| [`CRON-AUTOSTART.md`](CRON-AUTOSTART.md) | bisherige Kasserver-Backup-Idee |
| [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) SC6a | Backup-Matrix Shared vs Instanz vs Storage |
| [`C2-BACKUP-RETENTION-REST-PLAN.md`](C2-BACKUP-RETENTION-REST-PLAN.md) **CB2** | Verbindliches Backup-Konzept (Verdichtung; Zwischenziel All-Inkl) |
| [`C2-BACKUP-RETENTION-REST-PLAN.md`](C2-BACKUP-RETENTION-REST-PLAN.md) **CB3** | Ops-Spec Storage Box + restic (**behalten**; Live Box später) |
| [`C2-BACKUP-RETENTION-REST-PLAN.md`](C2-BACKUP-RETENTION-REST-PLAN.md) **CB4** | Restore-Protokoll GEX (UI/Staging · restic-Stichprobe · Zertifikate) |
| [`C2-BACKUP-RETENTION-REST-PLAN.md`](C2-BACKUP-RETENTION-REST-PLAN.md) **CB5** | Retention-/Löschkonzepte-Matrix (Ist + Lücken; restic 14/8/6) |
| [`C2-BACKUP-RETENTION-REST-PLAN.md`](C2-BACKUP-RETENTION-REST-PLAN.md) **CB7** | Live Zwischenziel All-Inkl + Hetzner-Backup-Klärung |
| [`C2-BACKUP-RETENTION-REST-PLAN.md`](C2-BACKUP-RETENTION-REST-PLAN.md) **CB8** | Closeout: Ist = All-Inkl · Soll-Wachstum = Storage Box (CB3) |
| [`CLOUD-NEXTCLOUD-GEX-CUTOVER.md`](CLOUD-NEXTCLOUD-GEX-CUTOVER.md) | NC live GEX; All-Inkl-Quelle/Kapazität |
