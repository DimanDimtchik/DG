# Kunde-Subdomain DS5 — DNS/TLS Ops-Spec (GEX)

> Stand: **2026-12-18** · Mini-ID **DS5** · Plan: [`KUNDE-SUBDOMAIN-REST-PLAN.md`](KUNDE-SUBDOMAIN-REST-PLAN.md)  
> Spec + **Live-Wildcard NP3 ✅** (2026-12-18). TLS weiter pro Host (kein Wildcard-Cert).  
> Sofort-Provision-Serie: [`NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md`](NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md) **NP0–NP11 ✅**.

Ziel: Hosts der Form **`{kdv_id}.ganz-soft.de`** erreichen GEX45 per DNS und bekommen Let’s Encrypt — passend zu Shared Core (ein vHost pro FQDN).

---

## 1. Entscheidung (verbindlich)

| # | Wahl | Begründung |
|---|------|------------|
| **T1 DNS** | **Wildcard-A** `*.ganz-soft.de` → GEX45 (`2.29.242.28` / AAAA `2a01:4f9:3120:23ae::2`) | Einmalig Ops; Provision (DS6) braucht **keinen** DNS-API-Call pro Kunden-ID |
| **T2 DNS-Ausnahme** | Alle **`reserved_labels`** und benannte Ops-Hosts behalten **explizite** A/AAAA (bzw. bestehende Records) | Explizit schlägt Wildcard; Mail/Shop/Kern/LLM/… bleiben steuerbar |
| **T3 TLS** | **Pro Host** Let’s Encrypt **HTTP-01** (`certbot --nginx -d {id}.ganz-soft.de`) bei Instanz-Anlage | Bewährter GEX-Pfad (Probe/SKC1/License); **kein** DNS-01-Secret nötig |
| **T4 TLS später** | Optional **Wildcard-Zertifikat** `*.ganz-soft.de` (DNS-01) erst bei Freigabe / Volumen | Optimierung; nginx bleibt trotzdem **ein `server` pro FQDN** |
| **T5 Catch-all** | Unbekannte Labels unter Wildcard → **kein** fremder Tenant-Docroot | Default-vHost / 444 oder 503; Prüfbarkeit, kein Datenleck |
| **T6 Mail** | MX / SPF / DKIM / Mail-Subdomains **unverändert** | Wie [`PB3C-SMTP-MAIL-PLAN.md`](PB3C-SMTP-MAIL-PLAN.md); Web-Wildcard ≠ Mail-Cutover |

**Verworfen als Default:** nur manuelle A-Records pro `{id}` (skaliert schlecht ohne Registrar-API) · Wildcard-Cert als Pflicht vor DS6 · gemeinsamer Catch-all-vHost auf eine Kunden-Instanz.

---

## 2. DNS (Soll)

Zone: **`ganz-soft.de`** (Registrar/DNS-Panel der Domain — nicht KAS-Fremdaccount erfinden).

| Record | Ziel | Pflicht |
|--------|------|---------|
| `*.ganz-soft.de` **A** | `2.29.242.28` | ja (T1) — **live NP3 ✅ 2026-12-18** |
| `*.ganz-soft.de` **AAAA** | `2a01:4f9:3120:23ae::2` | ja — **live NP3 ✅** |
| Apex `ganz-soft.de` | eigener CRM-Host (explizit, wie bisher) | bleibt Instanz, **kein** Kunden-Auto-Host |
| Explizite Labels | `www`, `dg`, `shop`, `kasse`, `license-server`, `mail`, `smtp`, `imap`, `llm`, `search`, `agent`, `crm-gex`, `api`, `wg`, … | laut `config/kunde-subdomain.local.example.php` `reserved_labels` |

**Regeln:**

1. Kein Wildcard-**CNAME** auf All-Inkl-Account-Host (`w0….kasserver.com`) für die Kunden-Catch-all-Rolle — sonst landen neue IDs wieder auf Alt-Hosting ([`PB3A-CUTOVER-CHECKLISTE.md`](PB3A-CUTOVER-CHECKLISTE.md)).
2. Bestehende All-Inkl-`*`-Catch-alls prüfen und **ersetzen oder entfernen**, bevor Kunden-IDs provisioniert werden.
3. TTL vor Drehung kurz halten; nach stabilem Betrieb wieder normal.
4. Numerische Labels (`42.ganz-soft.de`) kollidieren nicht mit reservierten Namen — Guard bleibt Code (DS2).

**Nicht in DS5:** Apex-Mail/SPF anfassen · Domainverkauf · Kunden-eigene Domains.

---

## 3. TLS (Soll)

| Schritt | Soll |
|---------|------|
| Voraussetzung | DNS für `{id}.ganz-soft.de` zeigt auf GEX (Wildcard oder explizit) · nginx-`server_name` = FQDN · Port 80 erreichbar |
| Ausstellung | `certbot --nginx -d {id}.ganz-soft.de` (HTTP-01) — analog SC5a Schritt 8 |
| Renew | vorhandenes Certbot-Timer/Cron auf GEX |
| HTTP→HTTPS | wie andere CRM-vHosts auf GEX |
| Zertifikatspfad | `/etc/letsencrypt/live/{id}.ganz-soft.de/` (pro Host, T3) |

**Wildcard-Cert (T4, optional später):** nur mit DNS-01 am Zone-API; Cert-Name z. B. `ganz-soft.de-wildcard`; jeder Instanz-vHost kann dieselbe `ssl_certificate`-Datei referenzieren. **Nicht** Default für DS5/DS6.

---

## 4. nginx (Randbedingungen für DS6)

| Regel | Bedeutung |
|-------|-----------|
| Ein vHost pro FQDN | `root …/instances/{id}.ganz-soft.de/public` — Shared Core SC1b/SC5a |
| Kein Shared-Docroot | nie `root` auf `/var/www/dg-crm/shared` |
| Default-Server | Hostnamen ohne Instanz-Hülle **nicht** auf eine Kunden-`public/` mappen (T5) |
| Probe | bestehendes `crm-gex.ganz-soft.de` unberührt lassen |

Live-vHost-Anlage + certbot-Lauf = **DS6**, nicht DS5.

---

## 5. Checkliste Ops (Freigabe erforderlich)

| # | Schritt | Live? |
|---|---------|-------|
| D5-1 | Zone prüfen: welche `*` / Catch-all-Records existieren (All-Inkl vs. Ziel-GEX) | nur Lesen ok |
| D5-2 | Explizite A/AAAA für `reserved_labels` + Apex verifizieren | nur Lesen ok |
| D5-3 | Freigabe: Wildcard A/AAAA → GEX setzen | ✅ **NP3** 2026-12-18 (`*` A+AAAA → GEX; alter `*` CNAME All-Inkl weg) |
| D5-4 | Stichprobe: `dig +short 99999.ganz-soft.de` → GEX-IP | ✅ 2026-12-07 per **explizites** A · DS8 · plus NP3: neuer Label ohne Einzel-A → GEX |
| D5-5 | Default-vHost-Verhalten ohne Hülle dokumentieren/prüfen (kein Tenant-Leak) | ✅ NP3: `default_server` → `/var/www/html` (kein `instances/`-Docroot) |
| D5-6 | Erste echte Kunden-ID: vHost + certbot = **DS6** | nicht DS5 |

---

## 6. Abgrenzung

| Thema | Wo |
|-------|-----|
| Instanz-Hülle, vHost-Template, Provision-Hook | **DS6 ✅** (`KdvGexProvisionService` · `bin/gex-provision-kunde-instance.sh`) |
| Install-Wizard-Texte | **DS7 ✅** |
| End-to-End Smoke Login-URL | **DS8 ✅** — Testlabel `99999` A→GEX + LE + Smoke OK · Zone-Wildcard **D5-3 ✅** (NP3) |
| Shared-Core-Checkliste allgemein | [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) SC5a |
| Mail / MX | [`PB3C-SMTP-MAIL-PLAN.md`](PB3C-SMTP-MAIL-PLAN.md) · [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md) |

---

## 7. Kurzformel

**DNS einmal Wildcard auf GEX (live NP3) · TLS weiter pro `{id}` per HTTP-01 · nginx weiter pro Instanz · Wildcard-Cert optional später (T4).**
