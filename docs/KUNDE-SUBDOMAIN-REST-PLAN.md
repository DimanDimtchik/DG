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
| **Hostname** | `{kundennummer}.ganz-soft.de` (DNS/TLS unter unserer Zone) |
| **Kundennummer** | Default = stabile **KDV-Kunden-ID** (`dg_kdv_customers.id`) — nur ändern wenn DS1 eine eigene Nummer festlegt |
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
| Shop → API mit leerer Domain | ❌ Provision-API verlangt `domain` (422) |
| Auto-Hostname `{id}.ganz-soft.de` | ❌ fehlt |
| DNS/TLS Wildcard oder Auto-A + LE | ❌ Ops offen |
| Shared-Core-Hülle ohne Fremdhoster-Domain-API | ❌ Bereitstellung-Pfad noch Hoster-gebunden |
| Install-Wizard Abfrage + Info | ❌ fehlt |

---

## Entscheidungen (DS1 festnageln — bis dahin Soll)

| # | Soll |
|---|------|
| **D1** | Schema: **`{kundennummer}.ganz-soft.de`** (nicht `crm.…`, nicht Pfad `/kunde/…`) |
| **D2** | Kundennummer = **KDV-ID** bis DS1a ggf. eigenes Feld beschließt |
| **D3** | Vergabe **bei Provision** (Shop/KDV), nicht erst manuell nach Login |
| **D4** | Konflikt: Host schon belegt → Provision fail + klare Meldung (kein stilles Überschreiben) |
| **D5** | Website-Intent (`firma.de`) und Kunden-Subdomain (`crm.firma.de`) bleiben **andere** Pfade |
| **D6** | Kein Hardcode von Kundenfirmen in `src/` — nur Host-Stamm aus Config/Ops (`*.ganz-soft.de`) |

---

## Mini-IDs

Token: 🟢 Doc · 🟡 Code · 🔴 Ops/DNS/Mensch

| ID | Thema | Token | Status |
|----|--------|-------|--------|
| **DS0** | Dieser Plan + Haken `TODOS.md` | 🟢 | [x] 2026-12-06 |
| **DS1** | Entscheidungen D1–D6 final (Kundennummer-Quelle, Host-Stamm-Config) | 🟢 | [ ] |
| **DS2** | Generator + Uniqueness: `{id}.ganz-soft.de` · Selftest offline | 🟡 | [ ] |
| **DS3** | Shop/API: leere Domain → Auto-Host · `website_intent=false` · Response mit Login-URL | 🟡 | [ ] |
| **DS4** | KDV-Gates/UI: Auto-Host erlauben · Provision ohne Kunden-FQDN | 🟡 | [ ] |
| **DS5** | Ops-Spec DNS/TLS: Wildcard `*.ganz-soft.de` **oder** pro Host A+LE (GEX) | 🟢🔴 | [ ] |
| **DS6** | GEX-Provision-Pfad: Instanz-Hülle + vHost/Cert für Auto-Subdomain (kein KAS-Pflicht) | 🟡🔴 | [ ] |
| **DS7** | Install-Wizard: Abfrage/Bestätigung + verständliche Info-Texte | 🟡 | [ ] |
| **DS8** | Smoke Dev: leerer Domainwunsch → Host lebt · `/login` · Kunde sieht URL | 🔴 | [ ] |

**Chat-Prompt (nächste Mini-ID):**  
`Nur Mini-ID DS1 laut docs/KUNDE-SUBDOMAIN-REST-PLAN.md. Nur Entscheidungen/Config-Stamm. Kein DNS live. Kein Bereitstellung.`

**Empfohlene Reihenfolge:** DS0 ✅ → DS1 → DS2 → DS3/DS4 → DS5 → DS6 → DS7 → DS8.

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
| `src/Kdv/KdvProvisionApi.php` | domain heute Pflicht |
| `shop/views/checkout.php` | UI-Hinweis leer lassen |
