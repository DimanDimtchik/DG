# Lizenzserver `license-server.ganz-soft.de` — Cutover All-Inkl → GEX45

> Stand: **2026-12-04** · Eigenes Fenster (**nicht** CRM-PB4) · Code-Repo: [`dg-license-server`](https://github.com/DimanDimtchik/dg-license-server) · Domains: [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md)  
> **Kein CRM Shared Core** — eigenes PHP-API + eigene MariaDB.

**Ziel:** gleiche URL `https://license-server.ganz-soft.de` auf GEX45 · CRM/`LicenseGuard`/`KdvLicenseClient` ohne URL-Änderung · Admin-Token unverändert.

---

## 0. Abgrenzung

| Thema | Regel |
|--------|--------|
| DNS | A `license-server.ganz-soft.de` zeigte bereits auf GEX (früh gedreht; vorher SSL-Hostname-Mismatch am Default-vHost) |
| CRM | Unberührt; Hardcode/Default bleibt `https://license-server.ganz-soft.de` |
| Shop | Separater Cutover (`shop.ganz-soft.de` bereits auf GEX) |
| Rollback | A-Record zurück All-Inkl `85.13.168.110`, solange Docroot + DB `d048ba6c` dort noch existieren |

---

## 1. Pfade & Rollen (Soll / Ist nach Cutover)

| Was | Wo |
|-----|-----|
| DocumentRoot | `/var/www/license-server.ganz-soft.de` |
| nginx | `/etc/nginx/sites-available/license-server.ganz-soft.de` → `sites-enabled/` |
| TLS | Let’s Encrypt `license-server.ganz-soft.de` (bis **2027-03-04**, Auto-Renew) |
| DB | MariaDB `license_ganz_soft` · User `license_ganz_soft` · Secret nur Server: `/root/license-server.ganz-soft.de.db.secret` |
| Config | `/var/www/license-server.ganz-soft.de/config.php` (nicht in Git; `chmod 640`, Owner `www-data`) |
| Quelle All-Inkl | `/www/htdocs/w0217246/license-server.ganz-soft.de` · alte DB `d048ba6c` |
| PHP | 8.5-FPM (`unix:/run/php/php8.5-fpm.sock`) |

---

## 2. Checkliste

| # | Schritt | Status | Hinweis |
|---|---------|--------|---------|
| L1 | DNS A bereits GEX | [x] | 2026-12-04 · `same_as_gex=True` |
| L2 | DB anlegen `license_ganz_soft` + User | [x] | 2026-12-04 |
| L3 | Dump All-Inkl `d048ba6c` → Import GEX | [x] | `lic_licenses=4` · `lic_check_log=17` |
| L4 | Code + `config.php` nach `/var/www/…` | [x] | Live-Stand All-Inkl (Admin-Token übernommen) |
| L5 | nginx vHost + `config.php` deny | [x] | analog Shop-vHost |
| L6 | certbot `--nginx` LE + HTTPS-Redirect | [x] | 2026-12-04 |
| L7 | Smoke `/check` invalid + valid · Admin GET · `config.php` 404 | [x] | siehe §3 |
| L8 | Secret-Datei Root | [x] | `/root/license-server.ganz-soft.de.db.secret` |
| L9 | All-Inkl Docroot/DB belassen (Rollback) | [x] | später L10 |
| L10 | All-Inkl read-only / Abschalten | [ ] | erst nach stabiler Beobachtung |

---

## 3. Smoke (2026-12-04)

| Probe | Ergebnis |
|-------|----------|
| `POST /check` ungültiger Key | `200` `{"valid":false,"reason":"not_found"}` |
| `POST /check` Domain `ganz-om.de` + echter Key | `200` `{"valid":true,"plan":"business","domain":"ganz-om.de"}` |
| `GET /admin/licenses` Bearer Admin-Token | `200` · **4** Lizenzen (`dg.ganz-om.de`, `ganz-om.de`, `ganz-soft.de`, `kontur-cosmetics.de`) |
| `GET /config.php` | **404** |
| Zertifikat | `CN=license-server.ganz-soft.de` · gültig bis 2027-03-04 |

CRM-Clients brauchen **keine** Config-Änderung — Hostname unverändert.

---

## 4. Ausrollen / Wartung

- Code: Repo `DimanDimtchik/dg-license-server` → Docroot auf GEX (**nicht** `sync-crm-from-master.sh`)
- DB-Passwort / Admin-Token: nur Server-`config.php` + Root-Secret; nie in Git/Chat
- Nach Code-Update: Dateien nach `/var/www/license-server.ganz-soft.de/` (ohne `config.php` zu überschreiben)

---

## 5. Rollback

1. KAS: A `license-server` → All-Inkl `85.13.168.110`
2. All-Inkl-Docroot + DB `d048ba6c` waren unverändert belassen
3. GEX-Instanz kann stehen bleiben (parallel) bis Aufräumen L10
