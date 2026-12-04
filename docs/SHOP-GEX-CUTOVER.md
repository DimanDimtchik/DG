# Shop `shop.ganz-soft.de` — Cutover-Checkliste (All-Inkl → GEX45)

> Stand: **2026-12-04** · Eigenes Fenster (**nicht** CRM-PB4 Shared Core) · Domains: [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) · Produkt: [`SHOP-TODO.md`](SHOP-TODO.md)  
> **Kein CRM Shared Core** — SaaS-Shop ist eigene leichte PHP-App unter Repo-`shop/` (Zielverzeichnis DocumentRoot).

**Ziel:** gleiche URL `https://shop.ganz-soft.de` auf GEX45 · Wartungsmodus/Admin bleiben · Stripe weiter bewusst **nicht** live.

---

## 0. Abgrenzung

| Thema | Regel |
|--------|--------|
| DNS | Nur **A** `shop` unter `ganz-soft.de` drehen — MX/TXT/SPF/DKIM Apex unberührt |
| CRM | Unberührt; Shared-Core-Instanzen und Sync-Skript lassen Shop aus |
| DB | All-Inkl `d0472653` (Stand Cutover: **0 Tabellen**, reserviert) → GEX MariaDB `shop_ganz_soft` |
| Stripe | Keys nur in `config/stripe.local.php` auf dem Server (fehlt oft → Testmodus aus) |
| Rollback | A-Record `shop` zurück All-Inkl `85.13.168.110` (solange Quelle steht) |

---

## 1. Pfade & Rollen (Soll)

| Was | Wo |
|-----|-----|
| DocumentRoot | `/var/www/shop.ganz-soft.de` |
| Backup-Staging | `/mnt/data/backup-staging/shop.ganz-soft.de/<stamp>/` |
| DB | MariaDB `shop_ganz_soft` · User `shop_ganz_soft` · Secret nur Server: `/root/shop.ganz-soft.de.db.secret` |
| nginx | `/etc/nginx/sites-available/shop.ganz-soft.de` → `sites-enabled` |
| Umzugssperre (optional) | Snippet `return 503` nur falls Holding öffentlich nötig; Shop hat eigenen Wartungsmodus (`config/.maintenance` + Admin `/admin`) |
| TLS | Let’s Encrypt `shop.ganz-soft.de` **nach** A→GEX |
| Quelle All-Inkl | `/www/htdocs/w0217246/shop.ganz-soft.de` · alte DB `d0472653` |

---

## 2. Checkliste

### A — Backup & Vorbereitung

| # | Schritt | Status | Hinweis |
|---|---------|--------|---------|
| A1 | All-Inkl: Shop-Stand notieren (Wartung an, Größe) | [x] | 2026-12-04 · ~1,5 MB · Wartung aktiv · HTTPS 503 |
| A2 | DB-Dump `d0472653` → Staging (auch wenn leer) | [x] | 2026-12-04 · `20261204T180552Z` · 526 B gz · 0 Tabellen |
| A3 | Tar DocumentRoot → Staging auf GEX | [x] | ~947 KB gz · Staging `/mnt/data/backup-staging/shop.ganz-soft.de/` |
| A4 | SHA256 Tar + MANIFEST im Staging | [x] | `sha256sum -c` OK |
| A5 | GEX: `/var/www/shop.ganz-soft.de` anlegen, Owner `www-data` | [x] | |
| A6 | GEX: DB+User anlegen · Dump importieren · Secret-Datei | [x] | DB `shop_ganz_soft` · Secret `/root/shop.ganz-soft.de.db.secret` |
| A7 | `database.local.php` auf GEX-Credentials umbiegen | [x] | nur auf Server |
| A8 | nginx vHost PHP 8.5-FPM + Deny `config/*.local.php` | [x] | sites-enabled + Certbot |
| A9 | Smoke Host-Header / öffentlich: `/` 503 Wartung · `/admin/login` 200 | [x] | 2026-12-04 |
| A10 | `legal.php` Hosting-Zeile später Hetzner (Inhalt, nach Go-Live) | [ ] | kein Blocker für Cutover |

### B — Go-Live (DNS + LE)

| # | Schritt | Status | Hinweis |
|---|---------|--------|---------|
| B1 | KAS: A `shop.ganz-soft.de` → GEX-IPv4 (TTL zuvor kurz) | [x] | A zeigte bereits auf GEX vor App-Restore (2026-12-04) |
| B2 | Certbot LE für `shop.ganz-soft.de` | [x] | gültig bis **2027-03-04** · HTTP→HTTPS 301 |
| B3 | HTTPS `/` → Wartungsseite (503) · `/admin/login` Formular | [x] | öffentlich OK |
| B4 | `config/` lokal unerreichbar (403/404) | [x] | 404 |
| B5 | 24–48 h beobachten | [ ] | Logs / Erreichbarkeit |

### C — Aufräumen / Rollback

| # | Schritt | Status | Hinweis |
|---|---------|--------|---------|
| C1 | All-Inkl Shop stehen lassen bis B5 grün | [ ] | nicht sofort löschen |
| C2 | Staging-Tar ≥ 7 Tage behalten | [x] | `20261204T180552Z` |
| C3 | Docs: Host = GEX in Domainliste | [x] | [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) |
| C4 | Rollback = A zurück All-Inkl | [ ] | nur wenn GEX hapert **und** Quelle noch da |

---

## 3. nginx — Sollverhalten (Shop)

Kein Shared-Core-`DG_INSTANCE_ROOT`. DocumentRoot = App-Root.

| Regel | Wirkung |
|-------|---------|
| `try_files $uri $uri/ /index.php?$query_string` | Front-Controller |
| `location ^~ /config/` | deny |
| `location ^~ /storage/` | deny |
| `location ~ \.local\.php$` | deny |
| `location = /admin` / `/admin/…` | immer an PHP (Wartungs-Bypass wie Apache) |
| PHP | `unix:/run/php/php8.5-fpm.sock` |

Shop-Wartung bleibt **Anwendungs**-Logik (`ShopMaintenance` + Flag `config/.maintenance`), nicht zwingend nginx-503-Snippet.

---

## 4. Rollback (kurz)

1. A-Record `shop.ganz-soft.de` → `85.13.168.110`
2. GEX-Instanz nicht löschen, bis Ursache klar
3. Secrets/DB auf GEX können bleiben (kein Produktiv-Traffic)

---

## 5. Ops-Stand (Kurz)

| Punkt | Stand 2026-12-04 |
|-------|------------------|
| Produktiv-URL | `https://shop.ganz-soft.de` auf **GEX45** |
| DocumentRoot | `/var/www/shop.ganz-soft.de` |
| Öffentlich | Wartung **an** (503 „Shop im Aufbau“) · Admin `/admin/login` |
| Stripe | bewusst **nicht** live |
| All-Inkl-Quelle | noch behalten bis Monitoring B5 |
| CRM Shared Core | **nein** — Shop bleibt eigenes Produkt |

---

## 6. Verweise

- Produkt-Todo: [`SHOP-TODO.md`](SHOP-TODO.md)
- CRM-Cutover (Shop **außerhalb**): [`PB3A-CUTOVER-CHECKLISTE.md`](PB3A-CUTOVER-CHECKLISTE.md)
- Phase B: [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md)
- Cloud-Zugang: [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md)
- Analog (anderes Produkt): [`CLOUD-NEXTCLOUD-GEX-CUTOVER.md`](CLOUD-NEXTCLOUD-GEX-CUTOVER.md)
