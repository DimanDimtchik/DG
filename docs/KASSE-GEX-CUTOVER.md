# Kasse `kasse.ganz-soft.de` — Cutover-Checkliste (All-Inkl → GEX45)

> Stand: **2026-12-04** · Eigenes Fenster (**nicht** CRM-PB4 Shared Core) · Domains: [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md)  
> Analog: [`SHOP-GEX-CUTOVER.md`](SHOP-GEX-CUTOVER.md) · [`CLOUD-NEXTCLOUD-GEX-CUTOVER.md`](CLOUD-NEXTCLOUD-GEX-CUTOVER.md)

**Ziel:** gleiche URL `https://kasse.ganz-soft.de` auf GEX45. Alt-Stack = **WordPress** „Laden-Kasse“ (nicht CRM-Registerkasse).

---

## 0. Abgrenzung

| Thema | Regel |
|--------|--------|
| DNS | Nur **A** `kasse` unter `ganz-soft.de` — MX/TXT Apex unberührt |
| CRM | Unberührt; CRM-Registerkasse/TSE bleibt Produkt im CRM (`REGISTERKASSE-*`) |
| DB | All-Inkl `d0472650` → GEX MariaDB `kasse_ganz_soft` |
| Code | **Kein** Repo-Pfad — WordPress + Plugin `ganz-soft-laden-kasse` + Theme `ganz-soft-tk` waren nur auf All-Inkl |
| Rollback | A-Record `kasse` zurück All-Inkl `85.13.168.110` (solange KAS-Subdomain/DB dort stehen) |

---

## 1. Pfade & Rollen (Soll)

| Was | Wo |
|-----|-----|
| DocumentRoot | `/var/www/kasse.ganz-soft.de` |
| Backup-Staging | `/mnt/data/backup-staging/kasse.ganz-soft.de/<stamp>/` |
| DB | MariaDB `kasse_ganz_soft` · User `kasse_ganz_soft` · Secret nur Server: `/root/kasse.ganz-soft.de.db.secret` |
| nginx | `/etc/nginx/sites-available/kasse.ganz-soft.de` → `sites-enabled` |
| Öffentlich jetzt | HTTPS **503** Wartungsseite (`maintenance.html`) |
| TLS | Let’s Encrypt `kasse.ganz-soft.de` |
| Quelle All-Inkl | Pfad `/www/htdocs/w0217246/kasse.ganz-soft.de` · DB `d0472650` |

---

## 2. Ist-Befund (2026-12-04)

| Punkt | Befund |
|-------|--------|
| DNS A | bereits **GEX** (vor App-Restore) |
| All-Inkl DocumentRoot | **fehlt** (kein Ordner; seit mind. 2026-11-25 nur HTTP 500 in Access-Logs) |
| KAS-Subdomain | noch aktiv → Pfad `/kasse.ganz-soft.de/`, PHP 8.5, SNI-Cert All-Inkl |
| DB All-Inkl | `d0472650` vorhanden (~2,9 MB), Prefix `z5a4g_`, Blogname **Laden-Kasse** |
| Aktive Plugins (DB) | `antispam-bee`, **`ganz-soft-laden-kasse`**, `maintenance`, `wp-mail-smtp` |
| Theme (DB) | Parent `twentytwentyfive` · Child **`ganz-soft-tk`** |
| Plugin/Theme-Dateien | **nicht** im DG-Repo, **nicht** auf All-Inkl, **nicht** auf GEX — Blocker für WP-Go-Live |
| Updraft-Remote | in Dump keine nutzbare Remote-Backup-Config gefunden |

Ohne Plugin/Theme-Zip ist nur **DB-Erhalt + Wartungs-HTTPS** möglich. CRM-Registerkasse ist ein **anderes** Produkt und ersetzt diese URL nicht automatisch.

---

## 3. Checkliste

### A — Backup & GEX-Basis

| # | Schritt | Status | Hinweis |
|---|---------|--------|---------|
| A1 | All-Inkl: DocumentRoot-Status notieren | [x] | fehlt; Logs nur 500 |
| A2 | DB-Passwort KAS `update_database` (temporär) · Dump `d0472650` | [x] | 2026-12-04 · `20261204T181945Z` · ~30 KB gz · SHA256 in Staging |
| A3 | Staging auf GEX | [x] | `/mnt/data/backup-staging/kasse.ganz-soft.de/20261204T181945Z/` |
| A4 | SHA256 + MANIFEST | [x] | `sha256sum -c` OK |
| A5 | GEX: DB+User · Import · Secret | [x] | `kasse_ganz_soft` · **18** Tabellen · `/root/kasse.ganz-soft.de.db.secret` |
| A6 | DocumentRoot + Wartungs-HTML | [x] | Owner `www-data` |
| A7 | nginx vHost + LE | [x] | Cert bis **2027-03-04** · HTTP→HTTPS |
| A8 | Smoke HTTPS `/` → **503** Wartungstext | [x] | öffentlich OK |

### B — WordPress-Restore (Blocker)

| # | Schritt | Status | Hinweis |
|---|---------|--------|---------|
| B1 | WP-Core + `wp-content/plugins/ganz-soft-laden-kasse` + Theme `ganz-soft-tk` beschaffen | [ ] | Quelle: lokales Backup / Alt-Archiv — **nicht** in Git |
| B2 | Dateien nach `/var/www/kasse.ganz-soft.de` · `wp-config.php` → GEX-DB-Secret | [ ] | |
| B3 | nginx von 503-Holding auf PHP-FPM Front-Controller umstellen | [ ] | analog Shop-vHost |
| B4 | `siteurl`/`home` bleiben `https://kasse.ganz-soft.de` | [ ] | bereits in Dump |
| B5 | Smoke Login / Kassen-UI | [ ] | |

### C — Aufräumen / Rollback

| # | Schritt | Status | Hinweis |
|---|---------|--------|---------|
| C1 | All-Inkl DB `d0472650` + KAS-Subdomain behalten bis WP live oder bewusst abgeschaltet | [ ] | |
| C2 | Staging ≥ 7 Tage | [x] | `20261204T181945Z` |
| C3 | Docs: Host = GEX | [x] | [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) |
| C4 | Rollback = A zurück All-Inkl | [ ] | nur sinnvoll wenn dort wieder Dateien liegen |

---

## 4. Ops-Stand (Kurz)

| Punkt | Stand 2026-12-04 |
|-------|------------------|
| Produktiv-URL | `https://kasse.ganz-soft.de` auf **GEX45** |
| Öffentlich | **503** Umzugshinweis · gültiges LE |
| DB | GEX `kasse_ganz_soft` (Import aus `d0472650`) |
| WordPress-App | **nicht** lauffähig (Dateien fehlen) |
| CRM Shared Core | **nein** |

---

## 5. Verweise

- CRM-Registerkasse (anderes Produkt): [`REGISTERKASSE-TSE-PLAN.md`](REGISTERKASSE-TSE-PLAN.md)
- CRM-Cutover (Kasse **außerhalb**): [`PB3A-CUTOVER-CHECKLISTE.md`](PB3A-CUTOVER-CHECKLISTE.md)
- Shop-Analog: [`SHOP-GEX-CUTOVER.md`](SHOP-GEX-CUTOVER.md)
- Cloud-Zugang: [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md)
