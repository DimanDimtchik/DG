# Kunde ohne eigene Domain — Auto-Subdomain (tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> Ziel: Kunde **ohne** eigene Website/Domain bekommt automatisch  
> **`{kundennummer}.ganz-soft.de`** als CRM-Hostname.  
> Bei Installation **abfragen/bestätigen** und den Kunden **klar informieren**.  
> **Kein** Domainverkauf (INWX) · **kein** Mailbox-Verkauf · **kein** Tenant-Firmenname im Kern.

Stand: **2026-12-06** · Shop-Ist: Domain optional im Checkout, API/Gates verlangen heute noch FQDN · Shared Core: [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) · Shop: [`SHOP-TODO.md`](SHOP-TODO.md)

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
| DNS/TLS Wildcard oder Auto-A + LE | ❌ Ops offen (DS5) |
| Shared-Core-Hülle ohne Fremdhoster-Domain-API | ❌ Bereitstellung-Pfad noch Hoster-gebunden (DS6) |
| Install-Wizard Abfrage + Info | ❌ fehlt (DS7) |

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
| **DS5** | Ops-Spec DNS/TLS: Wildcard `*.ganz-soft.de` **oder** pro Host A+LE (GEX) | 🟢🔴 | [ ] |
| **DS6** | GEX-Provision-Pfad: Instanz-Hülle + vHost/Cert für Auto-Subdomain (kein KAS-Pflicht) | 🟡🔴 | [ ] |
| **DS7** | Install-Wizard: Abfrage/Bestätigung + verständliche Info-Texte | 🟡 | [ ] |
| **DS8** | Smoke Dev: leerer Domainwunsch → Host lebt · `/login` · Kunde sieht URL | 🔴 | [ ] |

**Chat-Prompt (nächste Mini-ID):**  
`Nur Mini-ID DS5 laut docs/KUNDE-SUBDOMAIN-REST-PLAN.md. Ops-Spec DNS/TLS: Wildcard *.ganz-soft.de oder pro Host A+LE (GEX). Kein Live-Cutover ohne Freigabe.`

**Empfohlene Reihenfolge:** DS0 ✅ → DS1 ✅ → DS2 ✅ → DS3 ✅ → DS4 ✅ → DS5 → DS6 → DS7 → DS8.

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
| `shop/views/checkout.php` | UI-Hinweis leer lassen |
| `shop/views/checkout-success.php` | Login-URL / CRM-Adresse anzeigen (DS3) |
