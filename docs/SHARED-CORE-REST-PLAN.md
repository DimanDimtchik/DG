# Shared Core — Rest-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> Ziel: **ein** Code-Baum auf GEX45, Instanzen nur Hülle + DB + Storage.  
> Fach-Skizze: [`VOR-HETZNER-CHECK.md`](VOR-HETZNER-CHECK.md) §1.1 · Platten: [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) · Umzug: [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md)

Stand: **2026-12-04** · Entscheidung: Kern = `/var/www/dg-crm/shared` (**kein** öffentliches `kern.ganz-om.de`) · MariaDB **eine DB pro Instanz** · Storage auf NVMe B · **SC3 Pilot ✅**

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Kein Explorer** | Nur die Mini-ID |
| **Kein Big-Bang** | Spec → Bootstrap → Pilot Dev → Rest |
| **Kein Tenant im Shared** | Firmendaten nur Instanz-Locals/DB |
| **1 ID = 1 Commit oder 1 Ops-Nachweis** | Doc / kleines PHP / nginx-Notiz |
| **All-Inkl bleibt Full-Tree** | Shared Core **nur GEX45** (nach PB2) |

**Chat-Prompt:**  
`Nur Mini-ID SC1a laut docs/SHARED-CORE-REST-PLAN.md. Nur Docs. Kein Cutover. Kein Tenant-Hardcode.`

---

## Token-Stufen

| Symbol | Wann |
|--------|------|
| 🟢 | Doc, Checkliste, Statusnotiz |
| 🟡 | kleines PHP/Bootstrap/Deploy-Snippet im Repo |
| 🔴 | Mensch am Server (nginx, Rechte, DNS) |

---

## Entscheidungen (fest)

| Punkt | Wahl |
|-------|------|
| Kern-Pfad | `/var/www/dg-crm/shared` |
| Öffentliche Domain für Kern | **nein** (kein Kunden-DocumentRoot auf Shared) |
| Instanz | `/var/www/dg-crm/instances/<host>/` + `public/` als nginx-Root |
| Storage | Symlink → `/mnt/data/crm-storage/<host>/` |
| DB | MariaDB, **eine DB pro Instanz** |
| Deploy | einmal nach `shared/` · kein N× Vollbaum-Sync |
| Reihenfolge zu Phase B | Spec (SC0–SC1) **jetzt** · Live erst nach **PB2** (Stack) · Pilot vor Massen-Cutover ideal |

---

## Parent

| ID | Thema | Status | Token |
|----|--------|--------|-------|
| SC0 | Inventar / dieser Plan | [x] 2026-11-09 | 🟢 |
| SC1 | Ordner + nginx Spec (Docs) | [x] SC1a–c ✅ 2026-11-09 | 🟢 |
| SC2 | Bootstrap `DG_INSTANCE_ROOT` (Repo) | [x] SC2a–c ✅ 2026-11-09 | 🟡 |
| SC3 | Pilot-Instanz Dev auf GEX45 | [x] SC3a–d ✅ 2026-12-04 | 🔴🟡 |
| SC4 | Deploy-Pipeline → nur `shared/` | [x] SC4a–c ✅ 2026-12-04 | 🟡🔴 |
| SC5 | Weitere Instanzen umhängen | [x] SC5a–c ✅ 2026-12-04 | 🔴 |
| SC6 | Backup-Doku an Shared-Core | [x] SC6a–b ✅ 2026-12-04 | 🟢 |
| SC7 | Full-Tree-Sync abschalten / Nachzug | [x] SC7a–c ✅ 2026-12-05 | 🟢🟡 |

---

## Mini-IDs

### SC0 — Plan

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| SC0a | Dieser Plan + Verweis in `TODOS.md` / Phase B / VOR-HETZNER | 🟢 | [x] 2026-11-09 |

### SC1 — Ordner & nginx (nur Docs)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| SC1a | Zielbaum final in diesem Plan § „Zielbaum“ (shared / instances / storage) | 🟢 | [x] 2026-11-09 |
| SC1b | nginx-Beispiel vHost: `root …/instances/<host>/public` · PHP-FPM · Hinweis kein Shared-vHost | 🟢 | [x] 2026-11-09 |
| SC1c | Exclude-Liste Shared vs Instanz (Locals, storage, logs) — Abgleich Sync-Skript | 🟢 | [x] 2026-11-09 |

### SC2 — Bootstrap (Repo, ohne Live-Umschalten)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| SC2a | Spec + Code: `DG_INSTANCE_ROOT` / `DG_STORAGE` + Locals/Storage über Instanz | 🟢 | [x] 2026-11-09 · Code 2026-12-04 |
| SC2b | `public/index.php`-Stub (Instanz) → `require shared/bootstrap.php` — Beispiel im Repo (`docs/` oder `deploy/shared-core/`) | 🟡 | [x] 2026-11-09 `deploy/shared-core/public-index.php.example` |
| SC2c | Selftest oder kurzer Guard: Shared ohne `*.local.php`; Instanz-Pfad lesbar | 🟡 | [x] 2026-11-09 `bin/shared-core-layout-selftest.php` |

**Gate:** SC2 Live-Nutzung erst mit SC3 auf GEX45 (nach PB2).

### SC3 — Pilot Dev (nach PB2)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| SC3a | Ordner `shared/` + `instances/ganz-om.de/` auf GEX45 anlegen (Rechte `deploy`) | 🔴 | [x] 2026-11-11 shared schon PB2b · Hülle public/config/logs + index-Stub |
| SC3b | Storage-Symlink → `/mnt/data/crm-storage/ganz-om.de` | 🔴 | [x] 2026-12-04 · Symlink + Schreibtest OK · **2026-12-04 ~12:50:** `/mnt/data` = `nvme1n1p1` Separat-Mount ✅ (RAID `[U_]` bewusst) |
| SC3c | nginx Dev-vHost auf Instanz-`public/` · Smoke `/login` | 🔴 | [x] 2026-12-04 · Ops schon mit PB2c; Plan-Haken nachgeholt (Git war `[ ]`) |
| SC3d | Statusnotiz Pilot OK in IQ-STROM / diesem Plan | 🟢 | [x] 2026-12-04 |

**Prompt SC3a:**  
`Nur Mini-ID SC3a laut docs/SHARED-CORE-REST-PLAN.md. Nur Ordner anlegen. Kein DNS-Cutover.`

**SC3b Nachweis (2026-12-04):**  
`/var/www/dg-crm/instances/ganz-om.de/storage` → `/mnt/data/crm-storage/ganz-om.de` (Owner `deploy:www-data`, leer, Schreibtest OK). Kein DNS-Cutover.  
**Platten:** Soll laut [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) = NVMe B → `/mnt/data`. **2026-12-04 ~12:50:** Separat-Mount ✅ (`nvme1n1p1`, UUID `ef7edd77-…`, fstab `noatime`).

**SC3c Nachweis (2026-12-04):**  
Voraussetzungen: **SC3a** Hülle vollständig (`public/`+Stub, `config/`, `logs/`, `storage`→NVMe-Pfad). **Git:** SC3c war in `SHARED-CORE-REST-PLAN.md` noch `[ ]` (nie abgehakt); Live-Arbeit steckte in **PB2c**.  
| Punkt | Ist |
|-------|-----|
| vHost | `/etc/nginx/sites-enabled/ganz-om.de` · `root …/instances/ganz-om.de/public` |
| SC1b-Bits | `/storage/` deny · `/assets/` → `shared/assets/` · `DG_INSTANCE_ROOT` + `DG_SHARED_ROOT` · PHP 8.5-FPM |
| Probe-Host | `crm-gex.ganz-soft.de` (LE) — öffentliches DNS `ganz-om.de` bleibt All-Inkl (**kein Cutover**) |
| Smoke | `https://crm-gex.ganz-soft.de/login` → **200** + Login-Form („Anmelden“, Passwortfeld) · `nginx -t` OK |

**SC3d — Pilot OK (2026-12-04):** Parent **SC3 ✅**. Probe-Host lauffähig; All-Inkl-DNS für `ganz-om.de` unverändert. NVMe-B-Separat-Mount ✅ (12:50). Offen außerhalb SC3: Deploy nur `shared/` (**SC4**) · Cutover (**PB4**/SC5). Verweis: [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) §B.

**Voraussetzung:** PB2a (Stack) grün.

### SC4 — Deploy nur Shared

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| SC4a | Deploy-Ziel dokumentieren: rsync/scp → `/var/www/dg-crm/shared` (PC + Cloud) | 🟢 | [x] 2026-12-04 |
| SC4b | Skript oder `deploy.ps1`-Pfad anpassen / Parallel-Skript `deploy-shared-core` (ohne All-Inkl brechen) | 🟡 | [x] 2026-12-04 |
| SC4c | Kurztest: Datei in Shared sichtbar für Pilot-Instanz | 🔴 | [x] 2026-12-04 |

**SC4c Nachweis (2026-12-04):**  
Marker `assets/sc4c-probe.txt` nur unter `/var/www/dg-crm/shared/` (nicht in Instanz-`public/`). Über Pilot-vHost nginx-Alias `/assets/` → Shared:

| Punkt | Ist |
|-------|-----|
| Datei auf Shared | `MARKER_ON_SHARED_OK` · Token `sc4c-20261204-110626-b` |
| Nicht in Instanz-public | `NOT_IN_INSTANCE_PUBLIC_OK` |
| HTTPS Probe | `https://crm-gex.ganz-soft.de/assets/sc4c-probe.txt` → **200** + Token |
| Login weiter | `https://crm-gex.ganz-soft.de/login` → **200** |
| Aufräumen | Marker entfernt |

**Kein** DNS-Cutover `ganz-om.de`. Parent **SC4 ✅**. Weiter: **SC5** (Freigabe) · **SC6** Backup-Docs.

**SC4b — Parallel-Skript (2026-12-04):**

| Datei | Rolle |
|-------|--------|
| `bin/deploy-shared-core.sh` | Cloud + Git Bash/WSL → `deploy@…:/var/www/dg-crm/shared/` |
| `deploy-shared-core.bat` | PC-Wrapper (ruft bash-Skript) |

```bash
bash bin/deploy-shared-core.sh           # live
bash bin/deploy-shared-core.sh --dry-run # nur rsync-Vorschau
# PC: deploy-shared-core.bat
```

Auth: Secrets `Hetzner_user` / `Hetrzner_Host` / `Hetzner_Private_Key` **oder** lokale Keys `id_ed25519_hetzner_gex` / `id_ed25519_hetzner_agent`.  
All-Inkl: `deploy.bat` / `deploy.ps1` / `bin/deploy-via-rsync.sh` **unverändert**. Kein Cutover.

**SC4a — Deploy-Ziel (verbindlich, nur Docs):**

| Punkt | Wert |
|-------|------|
| Host | GEX45-1 · IPv4 `2.29.242.28` (Secret `Hetrzner_Host`) |
| SSH-User | `deploy` (Secret `Hetzner_user`) |
| Remote-Pfad | **`/var/www/dg-crm/shared/`** — einziges Code-Deploy-Ziel auf GEX45 |
| Nicht-Ziel | `instances/*` · `/mnt/data/crm-storage/*` · All-Inkl-Kern `dg.ganz-soft.de` |
| All-Inkl | `deploy.bat` / `deploy-via-rsync.sh` **unverändert** (Full-Tree) — Parallelweg = **SC4b** ✅ |

**Excludes (mindestens, Abgleich SC1c):**  
`config/*.local.php`, `config/users.php`, `config/license.php`, `storage/`, `logs/`, `tmp-upload/`, `.git/`, `cursor-transfer/`, `klarwin/`, `shop/`, `apps/`, `license-server/`, `probe*.txt`, `*.bak`, `instances/`

**Cloud / PC:** ab SC4b → `bash bin/deploy-shared-core.sh` (Details oben). Manuelle rsync-Skizze bleibt in Git-History / DEPLOY-PIPELINE-PREP §2.2.  
**Nicht in SC4a:** Live-Upload-Pflicht, DNS-Cutover, Instanz-Sync.

### SC5 — Weitere Instanzen

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| SC5a | Checkliste „neue Instanz“: Ordner, Locals, DB-User, Storage-Symlink, vHost, TLS | 🟢 | [x] 2026-12-04 |
| SC5b | `dg.ganz-om.de` / `ganz-soft.de` / `kontur` umhängen (einzeln, mit Freigabe) | 🔴 | [x] 2026-12-04 |
| SC5c | `office.iqstrom.com` gleiches Muster (eigener Account-Pfad egal, gleiches Layout) | 🔴 | [x] 2026-12-04 |

**Regel:** eine Instanz pro Chat/Freigabe — kein Massen-Umbau. **SC5a = nur Docs** (kein Anlegen, kein Cutover).

#### Checkliste neue Instanz (SC5a — verbindlich)

Platzhalter: `<fqdn>` = Ordnername = Storage-Name (z. B. `ganz-soft.de`) — **nicht** verkürzen.  
Voraussetzung: Shared Core auf GEX45 lauffähig (**SC3–SC4 ✅**). Referenz-Pilot: `instances/ganz-om.de` + Probe `crm-gex.ganz-soft.de`.

##### Install-Weg (Soll, SI4)

**Neue Instanz = Hülle + `/install.php`**, nicht Full-Tree-Copy. Provision legt die Hülle inkl. `public/install.php` an (`bin/gex-provision-kunde-instance.sh`); der Browser-Wizard unter `https://<fqdn>/install.php` schreibt Locals und Lock nur in die Instanz. Ops-Kurzform: `shared-core/README.md` (GEX-Vorlagen) · Serie [`KDV-BETREIBER-REST-PLAN.md`](KDV-BETREIBER-REST-PLAN.md) (**SI***). All-Inkl-Full-Tree bleibt Legacy/Übergang, nicht GEX-Default.



| # | Schritt | Soll |
|---|---------|------|
| 0 | **Freigabe** | Expliziter Auftrag für genau **eine** Domain (SC5b/c). Kein Massen-Umbau. |
| 1 | **Ordner-Hülle** | `mkdir -p /var/www/dg-crm/instances/<fqdn>/{public,config,logs}` · Owner typisch `deploy:deploy` (config später enger) |
| 2 | **public-Stubs** | `…/shared-core/public-index.php.example` → `…/public/index.php` **und** `…/shared-core/public-install.php.example` → `…/public/install.php` · **kein** App-Code in `public/` |
| 3 | **Storage** | `mkdir -p /mnt/data/crm-storage/<fqdn>` · Symlink `…/instances/<fqdn>/storage` → dieses Ziel · Owner `deploy:www-data` · Schreibtest · *(NVMe-B-Separat-Mount ggf. noch Gap — Pfad trotzdem so)* |
| 4 | **MariaDB** | **eine** DB + User **pro** Instanz · Rechte nur auf diese DB · Zugangsdaten **nie** in Git |
| 5 | **Locals** | bevorzugt per Wizard **`/install.php`** (schreibt nur Instanz-`config/` + Lock); manuell: unter `…/instances/<fqdn>/config/` mindestens `database.local.php`; nach Bedarf `app.local.php`, … · **verboten** in `shared/config/` |
| 6 | **nginx vHost** | Vorlage SC1b: `root …/instances/<fqdn>/public` · `/storage/` deny · `/assets/` → `shared/assets/` · `fastcgi_param DG_INSTANCE_ROOT` + `DG_SHARED_ROOT` · PHP **8.5-FPM** (`unix:/run/php/php8.5-fpm.sock`) · **kein** `root` auf `shared/` |
| 7 | **Aktivieren** | `sites-available/<fqdn>` → `sites-enabled/` · `nginx -t` · reload |
| 8 | **TLS** | nach DNS (oder temporärer Probe-Name): `certbot --nginx` · HTTP→HTTPS OK |
| 9 | **CLI/Cron** | `DG_INSTANCE_ROOT=/var/www/dg-crm/instances/<fqdn> php /var/www/dg-crm/shared/bin/cron.php` (kein zweites Code-Tree) |
| 10 | **Smoke** | `/install.php` Wizard (falls Neu) · danach `/login` → **200** + Login-Form · Asset-Stichprobe `/assets/…` aus Shared · Locals/Storage beschreibbar · Locals nur unter Instanz-`config/` |

**Ausdrücklich nicht:**

- Code nach `instances/<fqdn>/` syncen oder `vendor/`/`src/` kopieren  
- Full-Tree parallel zu Shared für dieselbe Domain (außer Übergang All-Inkl bis Cutover) — **GEX-Soll ist Hülle + `/install.php`**  
- DNS-Cutover ohne Freigabe (**PB4** / SC5b)  
- Firmendaten/Personen in Shared oder Repo hardcoden  
- `--delete` gegen Account-Root / fremde Instanz-DB

**Minimal-Befehle (Skizze, nicht live ausführen in SC5a):**

```bash
FQDN=beispiel.de   # nur nach Freigabe setzen
sudo -u deploy mkdir -p /var/www/dg-crm/instances/$FQDN/{public,config,logs}
sudo -u deploy mkdir -p /mnt/data/crm-storage/$FQDN
sudo -u deploy ln -sfn /mnt/data/crm-storage/$FQDN /var/www/dg-crm/instances/$FQDN/storage
# Stubs (index.php + install.php) + Locals (oder /install.php-Wizard) + DB-User + nginx aus SC1b / Pilot
# certbot erst wenn server_name erreichbar
```

**Abnahme SC5a:** Checkliste steht in diesem Plan; Live-Anlage = **SC5b/c** mit Freigabe.

**SC5b/c Nachweis (2026-12-04):** Hüllen auf GEX45 angelegt (kein DNS-Cutover / **PB4**). Bootstrap nutzt `DG_INSTANCE_ROOT` + `DG_STORAGE` (SC2a Code nachgezogen). Shared-Secrets quarantined → nur Instanz-`config/`.

| FQDN | Instanz-Pfad | Storage | DB | nginx | Form-Smoke¹ | Asset |
|------|--------------|---------|----|-------|-------------|-------|
| `dg.ganz-om.de` | `…/instances/dg.ganz-om.de` | `crm-storage/dg.ganz-om.de` | `dg_dg_ganz_om_de` | sites-enabled | 200 + Anmelden | 200 |
| `ganz-soft.de` | `…/instances/ganz-soft.de` | `crm-storage/ganz-soft.de` | `dg_ganz_soft_de` | sites-enabled | 200 + Anmelden | 200 |
| `kontur-cosmetics.de` | `…/instances/kontur-cosmetics.de` | `crm-storage/kontur-cosmetics.de` | `dg_kontur_cosmetics_de` | sites-enabled | 200 + Anmelden | 200 |
| `office.iqstrom.com` | `…/instances/office.iqstrom.com` | `crm-storage/office.iqstrom.com` | `dg_office_iqstrom_com` | sites-enabled | 200 + Anmelden | 200 |
| Pilot `ganz-om.de` | unverändert | `crm-storage/ganz-om.de` | `dg_ganz_om` | `crm-gex.ganz-soft.de` | HTTPS 200 + Anmelden | — |

¹ Form-Smoke per `Host:`-Header auf `127.0.0.1` **ohne** aktives `database.local.php` (sonst Lizenzblock bis Cutover). Locals+DB-User liegen bereit unter Instanz-`config/`. TLS/DNS = **PB4**. Daten-/Storage-Migration All-Inkl → GEX = Cutover, nicht SC5.  
Nebenbei: `LicenseGuard` Bypass-Bug (`??`/`===` Vorrang) behoben — Web prüft Lizenz wieder.

### SC6 — Backup

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| SC6a | Backup-Matrix: Shared (selten) · Locals · DB/Instanz · `crm-storage/<host>` (oft) | 🟢 | [x] 2026-12-04 |
| SC6b | Verweis in `CRON-AUTOSTART.md` / `GEX45-DISK-LAYOUT.md` nachziehen | 🟢 | [x] 2026-12-04 |

**SC6b Nachweis (2026-12-04):**  
Verweise auf SC6a-Matrix + PB3b in [`CRON-AUTOSTART.md`](CRON-AUTOSTART.md) (Hinweis Tages-Backup) und [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) (§ MariaDB & Backups). Parent **SC6 ✅**.

**SC6a — Backup-Matrix Shared Core (verbindlich, nur Docs):**

Abgleich: Off-site-Skizze [`PB3B-BACKUP-OFFSITE.md`](PB3B-BACKUP-OFFSITE.md) · Platten [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) · UI-Hilfe [`BACKUP-RESTORE-TEST.md`](BACKUP-RESTORE-TEST.md) / `BackupService` (Instanz, kein Maschinenersatz).

| Schicht | Pfad | Rhythmus | Staging NVMe | Off-site (restic→Box) | Wiederherstellung |
|---------|------|----------|--------------|----------------------|-------------------|
| **Shared (Code)** | `/var/www/dg-crm/shared/` | **selten** / bei Bedarf | nein | optional; meist **Deploy/Git** reicht | `bash bin/deploy-shared-core.sh` |
| **Instanz-Hülle** | `…/instances/<fqdn>/public/` (Stub) | selten | nein | mit Locals ok | Stub aus `deploy/shared-core/` neu legen |
| **Locals / Secrets** | `…/instances/<fqdn>/config/*.local.php`, `users.php`, `license.php` | **mit DB** (täglich) | ja (Dump-Nebenkopie) | **ja** (verschlüsselt) | Dateien zurück + Rechte eng |
| **DB pro Instanz** | MariaDB eine DB/`<fqdn>` | **oft** (täglich) | ja → `/mnt/data/backup-staging/` | **ja** | `mysql`/`mariadb` Restore dieser DB only |
| **Belege/Medien** | `/mnt/data/crm-storage/<fqdn>/` (= Symlink `instances/…/storage`) | **oft** (täglich, inkrementell) | nein (Quelle schon NVMe) | **ja** direkt | Ordner zurück; Symlink prüfen |
| **Instanz-logs** | `…/instances/<fqdn>/logs/` | optional / selten | nein Pflicht | optional | neu anlegen reicht oft |
| **ELSTER-Zert.** | Instanz-/geschützter Pfad | bei Änderung + regelmäßig | getrennt | **ja**, eigener Include | niemals unverschlüsselt in Git |
| **Ollama/Comfy** | Modell-Caches | nein Pflicht | nein | nein | neu laden |

**Regeln (kurz):**

1. **Eine DB + ein Storage-Ordner pro Instanz** — Restore nie „alle Mandanten in einem Dump“ vermischen.  
2. **Shared nicht N× sichern** — Code kommt aus Deploy; Backup-Fokus = Daten (DB + `crm-storage` + Locals).  
3. **Staging** nur kurzlebig (1–3 Tage); Archiv = Off-site Box ([`PB3B-BACKUP-OFFSITE.md`](PB3B-BACKUP-OFFSITE.md)).  
4. **CRM-UI-Tagesbackup** (`BackupService` / [`CRON-AUTOSTART.md`](CRON-AUTOSTART.md)) = Instanz-Hilfe (Dump + storage ohne backups/cache + Locals) — ergänzt restic, ersetzt es nicht.  
5. **NVMe B > 85 %:** ältere Belegjahre auf Box archivieren, nicht mehr Staging auf derselben Platte.  
6. Secrets nur in verschlüsseltem restic / Secret-Store — **nie** Repo.

**Nicht in SC6a:** Storage-Box bestellen, restic installieren, Cron live. Verweise CRON/Disk-Layout = **SC6b ✅**.

### SC7 — Altwege abschalten

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| SC7a | `sync-crm-from-master.sh`: Status „GEX45 Shared Core = obsolet / All-Inkl only“ dokumentieren | 🟢 | [x] 2026-12-04 |
| SC7b | Nach allen Instanzen: Full-Tree-Kopien auf GEX45 entfernen (Freigabe) | 🔴 | [x] 2026-12-05 |
| SC7c | Parent-Haken SC0–SC7 + TODOS/IQ-STROM Nachzug | 🟢 | [x] 2026-12-05 |

**SC7a — Sync-Status (2026-12-04, nur Docs + Skript-Kopf):**

| Umgebung | Code-Verteilung | Skript |
|----------|-----------------|--------|
| **All-Inkl** (KAS `w0217246`) | Full-Tree: Deploy → `dg.ganz-soft.de` → Sync auf Domains | **`bin/sync-crm-from-master.sh`** weiter nutzen |
| **GEX45 Shared Core** | einmal `shared/` · Instanzen = Hülle | Sync **obsolet** → `bin/deploy-shared-core.sh` |

Kopfkommentar in `bin/sync-crm-from-master.sh` gesetzt. Verhalten/Excludes unverändert (All-Inkl).  
**Nicht in SC7a:** Skript auf GEX löschen/umschreiben, Full-Tree-Kopien entfernen (**SC7b**), Parent-Closeout (**SC7c**).


**SC7b — Full-Tree/Leftover-Aufräumen auf GEX45 (2026-12-05, Freigabe):**

Liste (kein Massen ohne Liste). Entfernt:

| Pfad | Warum |
|------|--------|
| `/mnt/data/backup-staging/pb4a-ganz-om` | Cutover-Staging nach PB4a/b |
| `/mnt/data/backup-staging/pb4a-dg-ganz-om` | Cutover-Staging nach PB4a/b |
| `/mnt/data/backup-staging/pb4a-ganz-soft.de` | Cutover-Staging (`ganz-soft.de` → GEX) |
| `/var/www/dg-crm/shared/storage` | Full-Tree-Rest (u. a. Fehl-Tagesbackups); verboten unter Shared |
| `/var/www/dg-crm/shared/logs` | Full-Tree-Rest |
| `/var/www/dg-crm/shared/config/sc5-quarantine-*` | SC5-Quarantäne Locals (Instanzen haben eigene) |
| `/var/www/dg-crm/shared/config/ldap.local.php.bak-*` | Bak unter Shared |

**Behalten:** `shared/` Code · `instances/*` Hüllen · `crm-storage/*` · Staging `kasse`/`shop`/`nextcloud` · Git-Checkout unter `~/repos/DG` (kein Web-Full-Tree) · `office.iqstrom.com` weiter All-Inkl bis eigener Cutover.  
**Nachweis:** Shared ohne Full-Tree-Fallback (`storage`/`database.local`/`users.php` fehlen) · `/login` 200 auf `ganz-om.de` / `dg.ganz-om.de` / `ganz-soft.de` / `kontur-cosmetics.de` / `dg.ganz-soft.de`.  
**Guard:** Shared-Core-Skript unter `bin/` (Suffix `-shared-core.sh`) entfernt nach Shared-Upload erneut `shared/storage` + `shared/logs` (rsync `--exclude` schützt sie sonst vor `--delete`).


---

## Zielbaum (SC1a — verbindlich)

Platten: **NVMe A** = Code + Instanz-Hüllen · **NVMe B** = `crm-storage` ([`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md)).  
Ordnername Instanz = **FQDN** (wie Storage-Ordner), z. B. `ganz-om.de` — nicht verkürzen.

```text
# NVMe A
/var/www/dg-crm/
  shared/                              # genau eine Version — Deploy-Ziel
    bootstrap.php
    index.php                          # nur falls CLI/Cron Shared braucht; nginx root = Instanz-public
    .htaccess                          # Referenz; Live-Regeln primär nginx (SC1b)
    composer.json  composer.lock
    vendor/
    src/  views/  assets/  bin/  database/
    downloads/                         # statische Kern-Downloads (falls vorhanden)
    config/
      version.php                      # erlaubt
      # verboten: *.local.php, users.php, license.php, Secrets
    # verboten: storage/  logs/  tmp-upload/  .git/

  instances/
    ganz-om.de/                        # Dev — Pilot SC3
      public/
        index.php                      # Stub: DG_INSTANCE_ROOT setzen → shared/bootstrap.php (SC2)
        # optional: robots.txt, favicon — keine PHP-App-Kopie
      config/
        database.local.php
        app.local.php
        # weitere *.local.php nach Bedarf
      logs/                            # Instanz-Logs (nicht Shared)
      storage -> /mnt/data/crm-storage/ganz-om.de
    dg.ganz-om.de/
      public/  config/  logs/
      storage -> /mnt/data/crm-storage/dg.ganz-om.de
    ganz-soft.de/
      public/  config/  logs/
      storage -> /mnt/data/crm-storage/ganz-soft.de
    kontur-cosmetics.de/
      public/  config/  logs/
      storage -> /mnt/data/crm-storage/kontur-cosmetics.de
    office.iqstrom.com/                # gleiches Layout; physisch ggf. anderer Mount — Muster gleich
      public/  config/  logs/
      storage -> /mnt/data/crm-storage/office.iqstrom.com

# NVMe B
/mnt/data/crm-storage/
  ganz-om.de/                          # Belege, Uploads, Mail-Anhänge, Akademie-Medien …
  dg.ganz-om.de/
  ganz-soft.de/
  kontur-cosmetics.de/
  office.iqstrom.com/
  …
```

### Schichten

| Schicht | Pfad | Ja | Nein |
|---------|------|----|------|
| **shared** | `/var/www/dg-crm/shared` | `src/`, `views/`, `assets/`, `bin/`, `database/migrations/`, `vendor/`, `config/version.php` | `*.local.php`, Uploads, Firmendaten, Tenant-Ordner (`klarwin/` …) |
| **instance** | `/var/www/dg-crm/instances/<fqdn>` | `public/` (nginx root), `config/*.local.php`, `logs/`, Symlink `storage` | Fork von `src/`/`views/`, zweite `vendor/`-Kopie |
| **storage** | `/mnt/data/crm-storage/<fqdn>` | Belege, Medien, Instanz-Dateien | PHP-Code |
| **DB** | MariaDB | **eine** DB (+ User) **pro** Instanz | eine DB für alle Mandanten |

### Regeln (kurz)

1. **nginx `root`** = `…/instances/<fqdn>/public` — **nie** `…/shared` (SC1b).  
2. **`DG_ROOT`** (später SC2) = Shared-Pfad; **`DG_INSTANCE_ROOT`** = Instanz-Ordner (Locals + Storage).  
3. Owner typisch `deploy:www-data` · Shared lesbar für FPM · Instanz-`config/` eng (keine Welt-lesbar).  
4. Nutzerinhalt am Domain-Root (z. B. `klarwin/`) nur unter **Instanz** oder Storage — nicht in Shared.  
5. All-Inkl bleibt Full-Tree; dieser Baum gilt **nur GEX45**.

### nginx (SC1b — Beispiel, nicht live einspielen)

**Verboten:** `server` mit `root /var/www/dg-crm/shared` (kein öffentlicher Shared-vHost, kein `kern.*`).

**Pflicht:** ein vHost **pro Instanz-FQDN**; `root` = Instanz-`public/`. Assets unter Shared werden vom PHP-Code bzw. Alias bedient (siehe unten).

Datei z. B. `/etc/nginx/sites-available/ganz-om.de` (Let’s Encrypt später per certbot):

```nginx
# Beispiel Dev — GEX45 Shared Core (SC1b)
# PHP-FPM-Sock anpassen (php8.2-fpm / php8.3-fpm).

server {
    listen 80;
    listen [::]:80;
    # nur Apex — www.ganz-om.de existiert nicht als Produkt-/CRM-Host
    server_name ganz-om.de;

    root /var/www/dg-crm/instances/ganz-om.de/public;
    index index.php;

    # Belege/Uploads nicht per URL freigeben (nur App)
    location ^~ /storage/ {
        deny all;
        return 404;
    }

    # Statische Kern-Assets aus Shared (eine Kopie für alle Instanzen)
    location ^~ /assets/ {
        alias /var/www/dg-crm/shared/assets/;
        access_log off;
        expires 7d;
        try_files $uri =404;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        # Instanz-Wurzel für Bootstrap (SC2) — FPM pool darf das auch per env setzen
        fastcgi_param DG_INSTANCE_ROOT /var/www/dg-crm/instances/ganz-om.de;
        include fastcgi_params;
    }

    location ~* \.(?:bak|local\.php)$ {
        deny all;
    }
}
```

| Punkt | Regel |
|-------|--------|
| Weitere Domains | gleiche Vorlage, `server_name` + `root` + `DG_INSTANCE_ROOT` tauschen |
| TLS | certbot `--nginx` nach DNS; HTTP→HTTPS Redirect OK |
| Shared | **kein** `server_name` auf `/var/www/dg-crm/shared` |
| CLI/Cron | `cd …/shared && DG_INSTANCE_ROOT=…/instances/<fqdn> php bin/cron.php` (Detail SC2) |
| Live-Anlegen | erst **SC3c** / PB2 — dieses Beispiel ist Spec |

### Abgrenzung zu älteren Skizzen

| Quelle | Abweichung → SC1a |
|--------|-------------------|
| VOR-HETZNER §1.1 `ganz-om/` | → FQDN `ganz-om.de/` |
| VOR-HETZNER `public -> ../../shared` | → **eigene** `public/index.php`-Stub, nicht DocumentRoot=Shared |
| GEX45 früher `/var/www/instances/…` | → **`/var/www/dg-crm/instances/…`** |

### Exclude-Liste Shared vs Instanz (SC1c)

Abgleich mit `bin/sync-crm-from-master.sh` (All-Inkl Full-Tree). Unter Shared Core **wandern** dieselben Instanzdaten **nicht mehr per Sync**, sondern liegen nur unter `instances/<fqdn>/` bzw. NVMe B.

| Pfad / Muster | Heute Sync-Exclude | Shared Core | Bemerkung |
|---------------|--------------------|-------------|-----------|
| `config/*.local.php` | ja | **nur Instanz** `instances/<fqdn>/config/` | inkl. `database`, `app`, `mail`, `kas`, `cron`, `company`, … |
| `config/users.php` | ja | **nur Instanz** | Secrets |
| `config/license.php` | ja | **nur Instanz** | |
| `config/version.php` | nein (wird kopiert) | **Shared** | erlaubt im Kern |
| `storage/` | ja | **Symlink** → `/mnt/data/crm-storage/<fqdn>/` | nie im Shared-Baum |
| `logs/` | ja | **nur Instanz** | |
| `tmp-upload/` | ja | **nur Instanz** (oder unter storage) | |
| `cursor-transfer/` | ja | nicht deployen | Ops-Müll, nicht Produkt |
| `.git/` | ja | nicht in `shared/` auf Server | Deploy ohne `.git` |
| `probe*.txt` / `*.bak` | ja | nicht deployen | |
| `www/` | ja | All-Inkl-Artefakt | auf GEX45 irrelevant |
| `wp-backup-archive/` | ja | entsorgt / nicht anlegen | |
| `klarwin/` | ja | **nur Instanz** oder Storage | Nutzerinhalt, kein Kern |
| `apps/` | ja | getrennt (Flutter o. ä.) | nicht in Shared-CRM-Deploy mischen |
| `license-server/` | ja | eigener Dienst | nicht Shared-CRM |
| `shop/` | (IQ-Sync) | getrennt | Shop bleibt eigenes Projekt |
| `vendor/` | nein (mitkopiert) | **Shared** einmal | kein N× pro Instanz |
| `src/` `views/` `assets/` `bin/` `database/` | nein | **Shared** | |
| `public/` (Instanz-Stub) | n/a | **nur Instanz** | SC2b |

**Deploy nach `shared/` (SC4):** nur Kern-Dateien; Excludes mindestens: `config/*.local.php`, `storage/`, `logs/`, `tmp-upload/`, `.git/`, `instances/`, Nutzerordner.

**Neue Instanz (SC5a ✅):** Checkliste oben — `public/` + Locals + `logs/` + Storage-Symlink + DB + vHost/TLS — **kein** Code-Sync.

**All-Inkl:** `sync-crm-from-master.sh` Excludes bleiben gültig, bis GEX45 Shared Core alle Instanzen trägt. Status **SC7a ✅**: Sync = All-Inkl only · auf GEX45 obsolet (`deploy-shared-core.sh`).

### Bootstrap-Konstanten (SC2a — Spec + Code 2026-12-04)

Heute: `bootstrap.php` setzt `DG_ROOT = __DIR__` (voller Instanzbaum). Locals und `storage/` hängen überall an `DG_ROOT` (`Database`, `BackupService`, Media, …).

**Zielvertrag Shared Core:**

| Konstante | Wert | Bedeutung |
|-----------|------|-----------|
| `DG_ROOT` | `/var/www/dg-crm/shared` | Code, `vendor/`, `views/`, `assets/`, `bin/`, `database/migrations/`, `config/app.php`, `config/database.php` (Defaults), `config/version.php` |
| `DG_INSTANCE_ROOT` | `/var/www/dg-crm/instances/<fqdn>` | Instanz-Hülle: `config/*.local.php`, `logs/`, Symlink `storage` |

**Setzen von `DG_INSTANCE_ROOT` (Reihenfolge):**

1. schon definiert (CLI: `DG_INSTANCE_ROOT=… php …`) → belassen  
2. sonst FastCGI/nginx `DG_INSTANCE_ROOT` (SC1b)  
3. sonst Umgebungsvariable `DG_INSTANCE_ROOT`  
4. **fehlt** → Fail-fast mit klarer Meldung (kein stilles Zurückfallen auf Shared als Instanz)

**All-Inkl / Full-Tree-Kompatibilität (Übergang):** Wenn `DG_INSTANCE_ROOT` **nicht** gesetzt und Layout = klassisch (Locals liegen unter `DG_ROOT/config/`), dann `DG_INSTANCE_ROOT := DG_ROOT`. So bleibt Kasserver lauffähig, bis SC7.

**Pfad-Hilfen (Soll, Umsetzung SC2b+ / spätere Code-IDs):**

| Hilfsfunktion (Name frei) | Liefert |
|---------------------------|---------|
| `dg_shared_path($rel)` | `DG_ROOT . '/' . $rel` — Code/Assets |
| `dg_instance_path($rel)` | `DG_INSTANCE_ROOT . '/' . $rel` — Locals, logs |
| `dg_storage_path($rel)` | `DG_INSTANCE_ROOT . '/storage/' . $rel` — Belege (Symlink → NVMe B) |

**Muss über Instanz laufen (nicht Shared):**

- alle `config/*.local.php`, `users.php`, `license.php`
- `storage/**` (Media, Belege, Logs unter storage, State-JSON, …)
- Instanz-`logs/` falls getrennt von storage

**Darf/Shared bleiben:**

- `config/app.php`, `config/database.php` (ohne Secrets), `config/version.php`
- `src/`, `views/`, `assets/`, `bin/`, `vendor/`, Migrations-**Dateien**

**Boot-Ablauf (Soll):**

```text
instances/<fqdn>/public/index.php     ← Vorlage: deploy/shared-core/public-index.php.example (SC2b)
  → define DG_INSTANCE_ROOT = dirname(__DIR__)
  → require /var/www/dg-crm/shared/index.php
       → bootstrap.php: DG_ROOT = shared · DG_INSTANCE_ROOT auflösen (SC2a)
       → vendor + src/autoload + App::boot() + Routing in shared/index.php
```

**CLI/Cron:**  
`DG_INSTANCE_ROOT=/var/www/dg-crm/instances/<fqdn> php /var/www/dg-crm/shared/bin/cron.php`  
(Arbeitsverzeichnis egal, solange Konstanten stimmen.)

**Nicht in SC2a:** PHP-Produktion ändern, Live-Server (→ SC3).  
**SC2b erledigt:** Stub-Vorlage `deploy/shared-core/public-index.php.example` (+ README).

---

## Empfohlene Reihenfolge

1. **Erledigt:** SC0–**SC7** ✅ · **PB4a–c ✅** · **PB5a ✅** 2026-12-06 (`office.iqstrom.com` bewusst nicht / eigener Weg · All-Inkl Orphans retired [`PB4C-ABSCHALTPLAN.md`](PB4C-ABSCHALTPLAN.md))  
2. **Als Nächstes:** Phase **C** (ERiC / LDAP / IQ-Cutover) · optional License L10

**Mit Freigabe Cutover (eine Domain):**  
`Nur Mini-ID PB4 laut docs/PHASE-B-REST-PLAN.md. Nur <fqdn>. Kein Massen-DNS.`

---

## Verweise

| Datei | Rolle |
|-------|--------|
| [`VOR-HETZNER-CHECK.md`](VOR-HETZNER-CHECK.md) §1.1 | Erste Shared-Core-Skizze |
| [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) | NVMe A Code · NVMe B Storage |
| [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md) | Server-Lieferung / Cutover |
| [`DEPLOY-PIPELINE-PREP.md`](DEPLOY-PIPELINE-PREP.md) | heutiges Deploy (Full-Tree) |
| [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) | Roadmap A→C |
| [`deploy/shared-core/`](../deploy/shared-core/) | Stub `public-index.php.example` (SC2b) |
| [`bin/shared-core-layout-selftest.php`](../bin/shared-core-layout-selftest.php) | Guard Vorlagen + optional Live-Pfade (SC2c) |
| [`bin/deploy-shared-core.sh`](../bin/deploy-shared-core.sh) | Parallel-Deploy → `shared/` (SC4b); All-Inkl unangetastet |
| [`PB3B-BACKUP-OFFSITE.md`](PB3B-BACKUP-OFFSITE.md) | Off-site restic/Box-Skizze · Inhalt SC6a-Matrix |
