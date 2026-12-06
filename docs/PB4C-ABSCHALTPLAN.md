# PB4c — All-Inkl read-only / Abschaltplan

> Stand: **2026-12-06** · Voraussetzung: **PB4a ✅** · **PB4b ✅** (48 h Monitoring grün)  
> Fach: [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md) · Cutover: [`PB3A-CUTOVER-CHECKLISTE.md`](PB3A-CUTOVER-CHECKLISTE.md)

**Ziel:** All-Inkl-Kopien der umgezogenen CRM-Hosts sind **kein Live-System** mehr (kein Sync, kein HTTP-Cron, direkte Treffer → 503). **Keine Löschung** von Docroot/DB (Rollback möglich). **`office.iqstrom.com` nicht** (eigener Weg).

---

## 1. Scope

| Host (All-Inkl `w0217246`) | Aktion PB4c | Live nach Cutover |
|---------------------------|-------------|-------------------|
| `ganz-om.de` | retire | GEX Shared Core |
| `dg.ganz-om.de` | retire | GEX |
| `ganz-soft.de` | retire | GEX |
| `dg.ganz-soft.de` | retire (Code-Kern-Hülle) | GEX |
| `kontur-cosmetics.de` | retire | GEX |
| `office.iqstrom.com` | **nicht** | weiter All-Inkl `w01f1176` |
| Shop / Kasse / WG / Nextcloud-Quelle | **nicht** | eigene Pläne |
| `license-server.ganz-soft.de` | **nicht** (→ L10) | GEX · [`LICENSE-SERVER-GEX-CUTOVER.md`](LICENSE-SERVER-GEX-CUTOVER.md) |

---

## 2. Maßnahmen (ohne Löschen)

| # | Maßnahme | Nachweis |
|---|----------|----------|
| A | DNS der Cutover-Hosts zeigt weiter **GEX** | `dig A` = GEX-IPv4 · `/login` 200 auf GEX |
| B | Marker `PB4C-RETIRED.txt` je Cutover-Docroot | Datei mit Datum/Hinweis |
| C | `.htaccess`: zuerst **503** für alle Requests; Backup `.htaccess.pb4c-bak` | Direct-Hit All-Inkl → 503 |
| D | `config/cron.local.php` → `cron.local.php.pb4c-off` (falls vorhanden) | kein HTTP-Cron-Token |
| E | `bin/sync-crm-from-master.sh` **ABORT** (All-Inkl Full-Tree Sync retired) | Skript exit 1 + Hinweis Shared-Core-Upload |
| F | Docroots + MariaDB-DBs **belassen** | kein DROP / kein `rm -rf` |

**Nicht:** Account-Root mit `--delete` · Massen-DNS · IQ-Account · Soft-Delete der Rollback-DBs.

Ops-Skript (auf All-Inkl ausführen): `bin/pb4c-allinkl-retire.sh`

---

## 3. Rollback (kurz)

1. Pro Host: `.htaccess.pb4c-bak` → `.htaccess`  
2. `cron.local.php.pb4c-off` → `cron.local.php`  
3. Marker optional belassen  
4. Bei Bedarf DNS A zurück auf All-Inkl `85.13.168.110` (nur Notfall)  
5. Sync-Skript: Git-Stand vor PB4c oder gezielter Force nur nach neuer Freigabe

---

## 4. Ausführung 2026-12-06

| Check | Ergebnis |
|-------|----------|
| A DNS → GEX | ✅ fünf Cutover-Hosts (`dig A` = GEX-IPv4) |
| A′ GEX `/login` | ✅ **200** alle fünf |
| B Marker `PB4C-RETIRED.txt` | ✅ alle fünf Docroots |
| C `.htaccess` 503 + `.htaccess.pb4c-bak` | ✅ injiziert · Direct HTTP All-Inkl: `ganz-om.de` / `dg.ganz-om.de` / `ganz-soft.de` / `dg.ganz-soft.de` → **503**; `kontur-cosmetics.de` → **301** HTTPS-Force (KAS, kein CRM-Inhalt) |
| D Cron off | ✅ `dg.ganz-om.de` · `ganz-soft.de` → `cron.local.php.pb4c-off` |
| E Sync ABORT im Repo | ✅ `bin/sync-crm-from-master.sh` exit 1 (Force nur `DG_PB4C_FORCE_ALLINKL_SYNC=1`) |
| F nichts gelöscht | ✅ Docroots + DBs belassen |
| IQ / Shop / L10 | unangetastet |

**Parent:** **PB4c ✅**
