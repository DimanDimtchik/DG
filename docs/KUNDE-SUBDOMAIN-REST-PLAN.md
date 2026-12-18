# Kunde ohne eigene Domain — Auto-Subdomain (tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> Ziel: Kunde **ohne** eigene Website/Domain bekommt automatisch  
> **`{kundennummer}.ganz-soft.de`** als CRM-Hostname.  
> Bei Installation **abfragen/bestätigen** und den Kunden **klar informieren**.  
> **Kein** Domainverkauf (INWX) · **kein** Mailbox-Verkauf · **kein** Tenant-Firmenname im Kern.

Stand: **2026-12-07** · Shop/API/Gates Auto-Host **DS0–DS4 ✅** · DNS/TLS-Spec **DS5 ✅** · GEX-Provision-Pfad **DS6 ✅** · Install-Wizard **DS7 ✅** · Smoke **DS8 ✅** · Shared Core: [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) · Shop: [`SHOP-TODO.md`](SHOP-TODO.md)

---

## Fachziel (verbindlich)

| Regel | Bedeutung |
|-------|-----------|
| **Auslöser** | Shop/KDV: keine Kunden-Domain **und** kein Website-Wunsch |
| **Hostname** | `{kundennummer}.{base_domain}` — Default-Stamm `ganz-soft.de` |
| **Kundennummer** | **KDV-Primärschlüssel** `dg_kdv_customers.id` (dezimal, ohne führende Nullen) — **kein** Extra-Feld |
| **Öffentlich** | Wartungsmodus / kein Marketing-Auftritt (wie Produkt-Default) |
| **Installation** | Wizard fragt ab: „Keine eigene Domain — CRM unter `N.ganz-soft.de`?“ · Kunde muss das sehen/bestätigen |
| **Information** | Nach Provision: Login-URL + Hinweis in Bestätigung / Install-Abschluss (verständliche Sprache, **keine** Plan-Codes) |
| **Mit eigener Domain** | Unverändert: Domainwunsch / Registrar später — **nicht** diese Serie |
| **IP** | Shared GEX-IP; keine Kunden-IP |

---

## Ist (Lücke)

| Baustein | Stand |
|----------|--------|
| Shop: Domain-Feld optional + Text „leer lassen“ | ✅ UI |
| Shop → API mit leerer Domain | ✅ DS3 Auto-Host + `login_url` · `website_intent=false` |
| Auto-Hostname `{id}.ganz-soft.de` | ✅ DS2 `KdvKundeSubdomain` + Selftest |
| Host-Stamm-Config (Beispiel) | ✅ DS1 `config/kunde-subdomain.local.example.php` |
| KDV-UI/Gates ohne Kunden-FQDN | ✅ DS4 Form optional · Gate G4/G7 Auto-Pfad · Provision „Adresse zuweisen“ |
| DNS/TLS Wildcard oder Auto-A + LE | ✅ Spec DS5 + **Live-Wildcard NP3 ✅** — Wildcard-A + LE pro Host ([`KUNDE-SUBDOMAIN-DS5-DNS-TLS.md`](KUNDE-SUBDOMAIN-DS5-DNS-TLS.md)) |
| Shared-Core-Hülle ohne Fremdhoster-Domain-API | ✅ DS6 Plan + Skript (Dry-Run Default; Live nur mit `--apply`) |
| Install-Wizard Abfrage + Info | ✅ DS7 Bestätigung + Info/Abschluss-Texte |
| Smoke Host/`/login`/URL sichtbar | ✅ DS8 2026-12-07 · Testlabel `99999` A→GEX + LE + `/login` 200 |

---

## Entscheidungen (fest — DS1 ✅ 2026-12-06)

| # | Wahl | Begründung |
|---|------|------------|
| **D1** | Schema **`{id}.{base_domain}`** (nicht `crm.…`, nicht Pfad `/kunde/…`) | Klarer FQDN je Instanz; Shared-Core `instances/<fqdn>/` passt |
| **D2** | Kundennummer = **`dg_kdv_customers.id`** · **kein** eigenes Nummernfeld (**DS1a entfällt**) | Schon UNIQUE-fähig über `uk_domain`; numerisches Label kollidiert nicht mit benannten Ops-Hosts |
| **D3** | Vergabe **bei Provision** (Shop/KDV), nicht erst manuell nach Login | Kunde sieht Login-URL sofort; Wizard bestätigt nur |
| **D3a** | Reihenfolge im Provision-Schritt: **INSERT** KDV-Zeile → **`domain = "{id}.{base}"` setzen** (UPDATE) → Unique/`reserved` prüfen · bei Konflikt **fail** (kein stilles Überschreiben) | `domain` ist NOT NULL + UNIQUE; ID erst nach INSERT bekannt |
| **D4** | Konflikt (Host belegt / reserved Label): Provision **fail** + klare Meldung | Prüfbarkeit; kein Überschreiben fremder Instanz |
| **D5** | Website-Intent (`firma.de`) und Kunden-Subdomain (`crm.firma.de`) bleiben **andere** Pfade | Shop `isWebsiteIntent` unverändert; leere Domain → Auto-Host + `website_intent=false` (DS3) |
| **D6** | Host-Stamm **nur** aus Config/Ops — Default `ganz-soft.de` · Vorlage `config/kunde-subdomain.local.example.php` · Laufzeit `KdvKundeSubdomain` / `kunde-subdomain.local.php` (DS2 ✅) · **kein** Firmenname im Kern | AGENTS §5 „Kein Tenant im Kern“ |

### Host-Stamm-Config (DS1)

| Schlüssel | Soll | Wo |
|-----------|------|-----|
| `base_domain` | `ganz-soft.de` | `config/kunde-subdomain.local.example.php` (Sync-Exclude `*.local.php`) |
| `reserved_labels` | benannte Ops-Labels (`www`, `dg`, `shop`, `kasse`, `license-server`, `mail`, `llm`, `search`, `agent`, …) | dieselbe Datei — Guard für DS2 |
| Formel | `strtolower((string)$id) . '.' . base_domain` | `KdvKundeSubdomain::hostnameForId` (DS2 ✅) |
| Login-URL | `https://{id}.{base_domain}/login` | Response/Info DS3/DS7 |

**Nicht:** Domainverkauf · Apex `ganz-soft.de` als Kunden-Host · Hardcode einzelner Kundenfirmen in `src/`.

---

## Mini-IDs

Token: 🟢 Doc · 🟡 Code · 🔴 Ops/DNS/Mensch

| ID | Thema | Token | Status |
|----|--------|-------|--------|
| **DS0** | Dieser Plan + Haken `TODOS.md` | 🟢 | [x] 2026-12-06 |
| **DS1** | Entscheidungen D1–D6 final (Kundennummer-Quelle, Host-Stamm-Config) | 🟢 | [x] 2026-12-06 |
| **DS2** | Generator + Uniqueness: `{id}.ganz-soft.de` · Selftest offline | 🟡 | [x] 2026-12-06 |
| **DS3** | Shop/API: leere Domain → Auto-Host · `website_intent=false` · Response mit Login-URL | 🟡 | [x] 2026-12-06 |
| **DS4** | KDV-Gates/UI: Auto-Host erlauben · Provision ohne Kunden-FQDN | 🟡 | [x] 2026-12-06 |
| **DS5** | Ops-Spec DNS/TLS: Wildcard `*.ganz-soft.de` **oder** pro Host A+LE (GEX) | 🟢 | [x] 2026-12-07 Spec · **Live-Wildcard NP3 ✅** 2026-12-18 [`KUNDE-SUBDOMAIN-DS5-DNS-TLS.md`](KUNDE-SUBDOMAIN-DS5-DNS-TLS.md) |
| **DS6** | GEX-Provision-Pfad: Instanz-Hülle + vHost/Cert für Auto-Subdomain (kein KAS-Pflicht) | 🟡🔴 | [x] 2026-12-07 · Plan/Skript/Selftest; Live-Apply + Wildcard-DNS erst mit Freigabe |
| **DS7** | Install-Wizard: Abfrage/Bestätigung + verständliche Info-Texte | 🟡 | [x] 2026-12-07 |
| **DS8** | Smoke Dev: leerer Domainwunsch → Host lebt · `/login` · Kunde sieht URL | 🔴 | [x] 2026-12-07 |

**Serie DS0–DS8 geschlossen.** Folge: Sofort-Provision live (Wildcard-Apply, Shop→Install-URL, Weg B) → [`NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md`](NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md) (**NP***).

**Empfohlene Reihenfolge:** DS0 ✅ → DS1 ✅ → DS2 ✅ → DS3 ✅ → DS4 ✅ → DS5 ✅ → DS6 ✅ → DS7 ✅ → DS8 ✅.

---

## DS5 — DNS/TLS (2026-12-07) ✅ Spec

Kurz: **DNS** = Wildcard-A `*.ganz-soft.de` → GEX · **TLS** = LE **pro** `{id}` via HTTP-01 · reserved Labels explizit · Catch-all ohne Tenant-Leak · **kein** Live ohne Freigabe.

Volltext + Checkliste: [`KUNDE-SUBDOMAIN-DS5-DNS-TLS.md`](KUNDE-SUBDOMAIN-DS5-DNS-TLS.md).

---

## DS6 — GEX-Provision (2026-12-07) ✅ Pfad

| Baustein | Rolle |
|----------|--------|
| `KdvGexProvisionService` | Plan: Hülle-Pfade, nginx-Render, certbot-Cmd, DB-Hinweis · Apply nur mit `apply=true` |
| `deploy/shared-core/nginx-instance.conf.example` | vHost-Vorlage (`__FQDN__` …, PHP 8.5-FPM, kein Shared-root) |
| `bin/gex-provision-kunde-instance.sh` | Ops auf GEX: Default Dry-Run · `--apply` · optional `--tls` |
| `KdvProvisionGateService` | Auto-Subdomain: Domain zuweisen + GEX-Plan-Schritte (kein KAS) |
| Selftest | `php bin/kunde-subdomain-ds6-selftest.php` |

**Live:** Wildcard-DNS (DS5) + `bash bin/gex-provision-kunde-instance.sh --fqdn {id}.ganz-soft.de --apply` · TLS erst mit Freigabe (`--tls`). **NP4:** Apply legt MariaDB-DB/User + Instanz-`database.local.php` (+ Storage-Rechte) automatisch an — Secrets nicht loggen.

---

## DS7 — Install-Wizard (2026-12-07) ✅ Texte/Bestätigung

| Baustein | Rolle |
|----------|--------|
| `InstallKundeSubdomainWizard` | Host aus Prefill/`HTTP_HOST` · Info-/Bestätigungs-/Erfolgs-Texte · Step-Validierung |
| `bin/install.php` Schritt 2 | Radio „Keine eigene Domain…“ · Info-Box · Pflicht-Checkbox · Abschluss zeigt CRM-Adresse/Login |
| Prefill | `install-prefill.json` + Deploy schreibt `domain` mit |
| Selftest | `php bin/kunde-subdomain-ds7-selftest.php` |

**Nicht:** DNS/TLS live (DS5/DS8) · Domainverkauf · Plan-Codes in Endnutzer-Texten.

---

## DS8 — Smoke (2026-12-07) ✅

| Baustein | Stand |
|----------|--------|
| DNS Testlabel | KAS `add_dns_settings` A `99999` → `2.29.242.28` · Auth-NS/1.1.1.1 OK · Skript `bin/ds8-kas-dns-smoke-label.php` |
| GEX Provision | `gex-provision-kunde-instance.sh --fqdn 99999.ganz-soft.de --apply --tls` · LE bis 2027-03-07 |
| `/login` | HTTPS **200** Login-Form (Shared Core) |
| Smoke | `php bin/kunde-subdomain-ds8-smoke.php` → **OK** (DoH + SNI gegen GEX-IP; lokaler CNAME-Cache toleriert) |
| Fix nebenbei | FQDN-`sed` in `gex-provision-kunde-instance.sh` (`s#\.$##`) |

```bash
php bin/kunde-subdomain-ds8-smoke.php --offline-only
php bin/kunde-subdomain-ds8-smoke.php
```

**D5-3 ✅ (NP3 2026-12-18):** Zone-Wildcard `*` A/AAAA → GEX; neue IDs ohne Einzel-A erreichbar (HTTP ohne Instanz-vHost → Default-vHost, kein Tenant-Leak).

---

## Abgrenzung

| Nicht in DS* | Wo |
|--------------|-----|
| Domainverkauf INWX/Openprovider | eigener Reseller-Plan (später) |
| Mailcow / MX | [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md) |
| IQ-Cutover / Phase C | [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) |
| Wildcard-Marketing-Website | Produkt Website ≠ Auto-CRM-Subdomain |

---

## Verweise

| Datei | Rolle |
|-------|--------|
| [`SHOP-TODO.md`](SHOP-TODO.md) | Checkout Domain optional |
| [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) | `instances/<fqdn>/` |
| [`MULTI-FIRMA-KONZEPT.md`](MULTI-FIRMA-KONZEPT.md) § Provision | Gates / Domain |
| [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) | benannte `*.ganz-soft.de`-Hosts (Reserveliste) |
| [`KUNDE-SUBDOMAIN-DS5-DNS-TLS.md`](KUNDE-SUBDOMAIN-DS5-DNS-TLS.md) | DS5 Ops-Spec DNS Wildcard + TLS pro Host |
| `config/kunde-subdomain.local.example.php` | Host-Stamm + reserved_labels (DS1) |
| `src/Kdv/KdvKundeSubdomain.php` | Generator + reserved/occupied Guard (DS2) |
| `bin/kunde-subdomain-ds2-selftest.php` | Offline-Selftest DS2 |
| `src/Kdv/KdvProvisionApi.php` | leere Domain → Auto-Host + `login_url` (DS3 ✅) |
| `bin/kunde-subdomain-ds3-selftest.php` | Offline-Selftest DS3 |
| `src/Kdv/KdvProvisionGateService.php` | Auto-Host-Gates · kein KAS bei Auto (DS4 ✅) |
| `src/Kdv/KdvCustomerRepository.php` | leere Domain → Pending + Auto-UPDATE (DS4 ✅) |
| `views/modules/kdv-kunde-form.php` | Domain optional + Hinweis (DS4 ✅) |
| `views/modules/kdv-provision.php` | „Adresse zuweisen“ ohne Kunden-FQDN (DS4 ✅) |
| `bin/kunde-subdomain-ds4-selftest.php` | Offline-Selftest DS4 |
| `src/Kdv/KdvGexProvisionService.php` | GEX-Plan Hülle/vHost/Cert (DS6 ✅) |
| `deploy/shared-core/nginx-instance.conf.example` | nginx-Vorlage Instanz (DS6) |
| `bin/gex-provision-kunde-instance.sh` | GEX Apply/Dry-Run (DS6) |
| `bin/kunde-subdomain-ds6-selftest.php` | Offline-Selftest DS6 |
| `src/Install/InstallKundeSubdomainWizard.php` | Wizard-Texte + Bestätigung (DS7 ✅) |
| `bin/install.php` | Schritt 2 Abfrage + Abschluss-Info (DS7 ✅) |
| `bin/kunde-subdomain-ds7-selftest.php` | Offline-Selftest DS7 |
| `bin/kunde-subdomain-ds8-smoke.php` | Smoke Offline+Live DNS/`/login` (DS8 ✅) |
| `bin/ds8-kas-dns-smoke-label.php` | Ops: Testlabel-A via KAS-API (DS8) |
| `shop/views/checkout.php` | UI-Hinweis leer lassen |
| `shop/views/checkout-success.php` | Login-URL / CRM-Adresse anzeigen (DS3) |
