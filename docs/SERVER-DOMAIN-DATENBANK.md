# Server / Domains / Verwendung

> Stand: **2026-11-01** (Rollen korrigiert)  
> Druck-PDF: [`Server-Domains-Ueberblick.pdf`](Server-Domains-Ueberblick.pdf) · HTML: [`Server-Domains-Ueberblick.html`](Server-Domains-Ueberblick.html) · CSV: [`server-domain-databases.csv`](server-domain-databases.csv)

**Accounts:** Ganz Soft / ganz-om → All-Inkl **`w0217246`** · IQ Strom → All-Inkl **`w01f1176`**  
**Keine Passwörter** in dieser Liste (nur im Passwortmanager).

### Architektur (verbindlich)

| Rolle | Domain |
|--------|--------|
| **Code-Kern (Master)** | `dg.ganz-soft.de` — nur CRM-Code; Instanzen ziehen Code von hier |
| **Dev** | `ganz-om.de` — neue CRM-Installation zum Entwickeln/Testen; wenn ok → auf Master. **`www.ganz-om.de` existiert nicht** (kein CRM-Host, kein Cutover-Ziel). |
| **Firma Ganz OM** | `dg.ganz-om.de` — eigenes CRM (Einzelunternehmen), wie produktive Nutzung |
| **Kunde (künftig GmbH)** | `ganz-soft.de` — CRM für spätere Ganz Soft GmbH, **wie Kunde** behandeln |
| **Kunde** | `kontur-cosmetics.de`, `office.iqstrom.com` |

Instanzen: **gleicher Code** · **eigene DB** · **eigene Instanz-Dateien** (`config/*.local.php`, `storage/`, …) — speichert Platz.

**Gelöscht 2026-11-01 (w0217246):** `d046f8ab` (dg-user), `d0472643` (hr), `d0472087` (terminkalender).

---

## Domainliste mit Verwendung

| Domain | Account | DB | System | Verwendung |
|--------|---------|-----|--------|------------|
| **dg.ganz-soft.de** | **GEX45** (Alt: w0217246 Full-Tree noch Rollback) | — | CRM **Code-Kern** | GEX Shared-Core-Hülle + LE ✅ 2026-12-05 · keine Fach-DB · Code-Ziel GEX = `/var/www/dg-crm/shared` |
| **ganz-om.de** | **GEX45** (Alt: w0217246) | `dg_ganz_om` (Alt: d046bc57) | CRM **Dev** | Live-DNS → GEX · entwickeln / testen |
| **dg.ganz-om.de** | **GEX45** (Alt: w0217246) | `dg_dg_ganz_om_de` (Alt: d0477ae6) | CRM Firma **Ganz OM** | Live-DNS → GEX |
| **ganz-soft.de** | **GEX45** (Alt: w0217246) | `dg_ganz_soft_de` (Alt: d046f637) | CRM Kunde (künftig) | Live-DNS → GEX · **wie Kundeninstanz** |
| **kontur-cosmetics.de** | w0217246 | d047f810 | CRM Kunde | **noch All-Inkl-DNS** · Hülle auf GEX vorbereitet |
| **office.iqstrom.com** | w01f1176 | office.iqstrom.com | CRM Kunde **IQ Strom** | **noch All-Inkl-DNS** · Hülle auf GEX vorbereitet |
| **cloud.ganz-om.de** | **GEX45** (Cutover 2026-12-04) · All-Inkl Quelle `w0217246`/`d046bc58` noch Wartung | `nextcloud_om` auf GEX | Nextcloud **34.0.5** | Datei-Cloud · Data `/mnt/data/nextcloud/…` |
| **shop.ganz-soft.de** | w0217246 | d0472653 | Shop | SaaS-Shop (`shop/`), nicht im CRM-Sync |
| **kasse.ganz-soft.de** | w0217246 | d0472650 | Kasse | Kassensystem |
| **license-server.ganz-soft.de** | **GEX45** (Alt: w0217246) | **`license_ganz_soft`** (Alt: `d048ba6c`) | Lizenzserver | LicenseGuard + KDV · Cutover [`LICENSE-SERVER-GEX-CUTOVER.md`](LICENSE-SERVER-GEX-CUTOVER.md) ✅ 2026-12-04 |
| **wg.ganz-soft.de** | w0217246 | — | WG-Tool | Experiment |

---

## Ablauf Code

1. Entwickeln/testen auf **`ganz-om.de`** (Dev)  
2. Freigabe → Code auf **`dg.ganz-soft.de`** (Master/Kern)  
3. `bin/sync-crm-from-master.sh` → Kunden-/Firmen-Instanzen (eigene DB bleibt)

> **Übergang:** Ältere Skripte/Docs zeigten noch `dg.ganz-om.de` als Master — Ziel ist **`dg.ganz-soft.de`**.

---

## office.iqstrom.com — IQ Strom

- Hosting: IQ-All-Inkl **`w01f1176`** (`IQ_ALLINKL_*` / `bin/cloud-agent-iq-ssh-setup.sh`)  
- Kundeninstanz: eigener Code-Sync vom Kern, eigene DB, echte Daten  
- **Code-Sync (Cloud-Agent):** `bash bin/cloud-agent-ssh-setup.sh` · `bash bin/cloud-agent-iq-ssh-setup.sh` · `bash bin/sync-crm-to-iqstrom.sh`  
  (Kern `dg.ganz-soft.de` → `/www/htdocs/w01f1176/office.iqstrom.com/`; `config/*.local.php` + `storage/` bleiben Instanz)  
- **DB:** KAS-DB über Secrets `IQ_CRM_DB_*` → `config/database.local.php` nur auf dem Server (nicht Git). Stand PA4a 2026-11-08: Code ✅ · local.php ✅ · Schema ✅ · Install-Lock ✅  
- **TLS (PA4h 2026-11-08):** DNS A → All-Inkl · Let's Encrypt für `office.iqstrom.com` + `www.office.iqstrom.com` (gültig bis 2027-01-30) · HTTPS `/login` 200 + HSTS · `home_url` https · HTTP ohne Force-Redirect (wie andere CRM-Hosts)  
- ToDo: [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) A4  

---

## LDAP Auth-Modus je Instanz (Ops, LP10c)

> Stand **2026-12-03** · Nachweis ohne Secrets · Fach: [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md) · Plan: [`LDAP-PHASE2-REST-PLAN.md`](LDAP-PHASE2-REST-PLAN.md)  
> Modus = CRM-Einstellung (`local` / `hybrid` / `ldap_only`). LDAP wirkt nur mit `ldap.local.php` `enabled=true` + erreichbarem Verzeichnis.

| Host / Instanz-Pfad | Server | CRM-Modus | `ldap.local.php` | Readiness | Hinweis |
|---------------------|--------|-----------|------------------|-----------|---------|
| `crm-gex.ganz-soft.de` → `instances/ganz-om.de` | GEX45-1 | **hybrid** | vorhanden, `enabled=yes`, Host `127.0.0.1` | **BEREIT** | Phase-2-Probe; nach LP8c wieder hybrid (kein Produktiv-`ldap_only`) |
| `dg.ganz-soft.de` | GEX45-1 | **local** | fehlt | Code-Kern-Hülle (keine Fach-DB) | LE ✅ 2026-12-05 |
| `ganz-om.de` | GEX45-1 | siehe Instanz | Instanz | Live GEX | Dev |
| `dg.ganz-om.de` | GEX45-1 | siehe Instanz | Instanz | Live GEX | |
| `ganz-soft.de` | GEX45-1 | siehe Instanz | Instanz | Live GEX | |
| `kontur-cosmetics.de` | All-Inkl w0217246 | **local** | fehlt | noch nicht bereit | Kundeninstanz · DNS noch All-Inkl |
| `office.iqstrom.com` | All-Inkl w01f1176 | **local** (Default) | fehlt | CLI-Readiness nicht gelaufen (PHP-CLI 7.4 vs. App ≥8.1) | Kein LDAP aktiv · DNS noch All-Inkl |

**Keine Instanz auf `ldap_only` (2026-12-03).** Produktiv-`ldap_only` nur nach erneuter Freigabe (LP8a-Regel). 
