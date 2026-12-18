# Server / Domains / Verwendung

> Stand: **2026-12-18** (MG3: `mail.ganz-soft.de` Spec · KB1: Betreiber-CRM inkl. KDV; keine Domain `kdv.…`)  
> Druck-PDF: [`Server-Domains-Ueberblick.pdf`](Server-Domains-Ueberblick.pdf) · HTML: [`Server-Domains-Ueberblick.html`](Server-Domains-Ueberblick.html) · CSV: [`server-domain-databases.csv`](server-domain-databases.csv)

**Accounts:** Ganz Soft / ganz-om → All-Inkl **`w0217246`** · IQ Strom → All-Inkl **`w01f1176`**  
**Keine Passwörter** in dieser Liste (nur im Passwortmanager).

### Architektur (verbindlich)

| Rolle | Domain |
|--------|--------|
| **Code-Kern (Master)** | `dg.ganz-soft.de` — nur CRM-Code; Sync-/Update-Quelle für Instanzen. **Kein** KDV-Betreiber. |
| **Dev** | `ganz-om.de` — neue CRM-Installation zum Entwickeln/Testen; wenn ok → auf Master. **`www.ganz-om.de` existiert nicht** (kein CRM-Host, kein Cutover-Ziel). |
| **Betreiber-CRM (Firma Ganz OM)** | `dg.ganz-om.de` — eigenes CRM (Einzelunternehmen) **inkl. KDV-Modul** (SaaS-Kundenakte). Es gibt **keine** Domain `kdv.…`. |
| **Kunde (künftig GmbH)** | `ganz-soft.de` — CRM für spätere Ganz Soft GmbH, **wie Kunde** behandeln |
| **Kunde** | `kontur-cosmetics.de`, `office.iqstrom.com` |

Instanzen: **gleicher Code** · **eigene DB** · **eigene Instanz-Dateien** (`config/*.local.php`, `storage/`, …) — speichert Platz.

**Gelöscht 2026-11-01 (w0217246):** `d046f8ab` (dg-user), `d0472643` (hr), `d0472087` (terminkalender).

---

## Domainliste mit Verwendung

| Domain | Account | DB | System | Verwendung |
|--------|---------|-----|--------|------------|
| **dg.ganz-soft.de** | w0217246 | — | CRM **Code-Kern** | Nur Code (Master). Andere Instanzen syncen von hier. Keine eigene Fach-DB nötig. **Nicht** Betreiber-KDV. |
| **ganz-om.de** | w0217246 | d046bc57 | CRM **Dev** | Neu installieren / entwickeln / testen. Wenn ok → auf Code-Master ausrollen. Vor Umbau Website/DB-Reste retten. |
| **dg.ganz-om.de** | w0217246 | d0477ae6 | CRM **Betreiber** (Firma Ganz OM) | Eigenes CRM inkl. **KDV-Modul** (SaaS-Kunden). Nicht Code-Master. **Keine** eigene KDV-Subdomain. |
| **ganz-soft.de** | w0217246 | d046f637 | CRM Kunde (künftig) | Später Ganz Soft GmbH — **wie Kundeninstanz** behandeln (Sync vom Code-Kern). |
| **kontur-cosmetics.de** | **GEX45** (Cutover 2026-12-05) · All-Inkl Quelle `w0217246`/`d047f810` noch Rollback | **`dg_kontur_cosmetics_de`** (Alt: `d047f810`) | CRM Kunde | Kundeninstanz · Shared Core `instances/kontur-cosmetics.de` · Apex A+LE ✅ |
| **office.iqstrom.com** | w01f1176 | office.iqstrom.com | CRM Kunde **IQ Strom** | Neu: komplette Einrichtung + Test mit **echten Daten** ab 2026-11-01 |
| **cloud.ganz-om.de** | **GEX45** (Cutover 2026-12-04) · All-Inkl Quelle `w0217246`/`d046bc58` noch Wartung | `nextcloud_om` auf GEX | Nextcloud **34.0.5** | Datei-Cloud · Data `/mnt/data/nextcloud/…` |
| **shop.ganz-soft.de** | w0217246 → **GEX45** (Cutover 2026-12-04) | All-Inkl alt `d0472653` · GEX `shop_ganz_soft` | Shop | SaaS-Shop (`shop/` → `/var/www/shop.ganz-soft.de`), nicht im CRM-Sync · LE bis 2027-03-04 · Wartung an · Stripe nicht live · Cutover: [`SHOP-GEX-CUTOVER.md`](SHOP-GEX-CUTOVER.md) |
| **kasse.ganz-soft.de** | w0217246 → **GEX45** (Cutover 2026-12-04) | All-Inkl alt `d0472650` · GEX `kasse_ganz_soft` | Kasse (WordPress Laden-Kasse) | A→GEX · LE bis 2027-03-04 · öffentlich 503 Wartung · DB importiert · WP-Dateien/Plugin fehlen auf Quelle · Cutover: [`KASSE-GEX-CUTOVER.md`](KASSE-GEX-CUTOVER.md) |
| **license-server.ganz-soft.de** | **GEX45** (Alt: w0217246) | **`license_ganz_soft`** (Alt: `d048ba6c`) | Lizenzserver | LicenseGuard + KDV · Cutover [`LICENSE-SERVER-GEX-CUTOVER.md`](LICENSE-SERVER-GEX-CUTOVER.md) ✅ 2026-12-04 |
| **mail.ganz-soft.de** | **GEX45** | Mailcow-eigene DB (Docker, nicht Host-MariaDB) | Mail-Stack Phase 2 | **MG3 P1–P10 ✅** Host-nginx/LE · UFW 25/465/587/993 · UI `https://mail.ganz-soft.de/` · A nur GEX · PTR `mail.ganz-soft.de.` · Domain `ganz-om.de` · Smoke 587/993 · **MG4 ✅** CRM-Probe · **MG5 Spec ✅** · MX Apex weiter All-Inkl bis MG5-Live · [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md) |
| **wg.ganz-soft.de** | w0217246 | — | WG-Tool | Experiment |
| **`{id}.ganz-soft.de`** | **GEX45** (Wildcard live NP3 ✅) | eigene Instanz-DB | CRM Auto-Subdomain | Kunde ohne eigene Domain · Spec [`KUNDE-SUBDOMAIN-DS5-DNS-TLS.md`](KUNDE-SUBDOMAIN-DS5-DNS-TLS.md) · Wildcard-A/AAAA → GEX · LE pro Host |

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

> Stand **2026-12-03** (Ops-Ist) · **2026-12-07:** Login-Produkt-Closeout LP10 ❌ FEHLERHAFT zurückgesetzt — Soll Produkt **local** / LDAP nur Telefonbuch · Fach: [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md) · Plan: [`LDAP-PHASE2-REST-PLAN.md`](LDAP-PHASE2-REST-PLAN.md)  
> Modus = CRM-Einstellung (`local` / `hybrid` / `ldap_only`). LDAP wirkt nur mit `ldap.local.php` `enabled=true` + erreichbarem Verzeichnis.

| Host / Instanz-Pfad | Server | CRM-Modus | `ldap.local.php` | Readiness | Hinweis |
|---------------------|--------|-----------|------------------|-----------|---------|
| `crm-gex.ganz-soft.de` → `instances/ganz-om.de` | GEX45-1 | **hybrid** | vorhanden, `enabled=yes`, Host `127.0.0.1` | **BEREIT** | Phase-2-Probe; nach LP8c wieder hybrid (kein Produktiv-`ldap_only`) |
| `dg.ganz-soft.de` | All-Inkl w0217246 | **local** | fehlt | noch nicht bereit | Code-Kern |
| `ganz-om.de` | All-Inkl w0217246 | **local** | fehlt | noch nicht bereit | Dev (KAS) |
| `dg.ganz-om.de` | All-Inkl w0217246 | **local** | fehlt | noch nicht bereit | |
| `ganz-soft.de` | All-Inkl w0217246 | **local** | fehlt | noch nicht bereit | |
| `kontur-cosmetics.de` | **GEX45** (Cutover 2026-12-05) · All-Inkl Quelle noch Rollback | **local** | fehlt | noch nicht bereit | Kundeninstanz Shared Core |
| `office.iqstrom.com` | All-Inkl w01f1176 | **local** (Default) | fehlt | CLI-Readiness nicht gelaufen (PHP-CLI 7.4 vs. App ≥8.1) | Kein LDAP aktiv |

**Keine Instanz auf `ldap_only` (2026-12-03).** Produktiv-`ldap_only` nur nach erneuter Freigabe (LP8a-Regel). 
