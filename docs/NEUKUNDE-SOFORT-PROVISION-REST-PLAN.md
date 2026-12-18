# Neukunde Sofort-Provision — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Ziel: Nach **CRM-Bestellung** ist die Instanz so weit vorbereitet, dass der Kunde **sofort** (öffentliche URL, ohne Tricks) `/install.php` starten kann — ohne Warten auf manuelle Ops.  
> Vorhanden (nicht neu erfinden): Auto-Host [`KUNDE-SUBDOMAIN-REST-PLAN.md`](KUNDE-SUBDOMAIN-REST-PLAN.md) **DS0–DS8 ✅** · DNS/TLS Spec [`KUNDE-SUBDOMAIN-DS5-DNS-TLS.md`](KUNDE-SUBDOMAIN-DS5-DNS-TLS.md) · KDV/GEX [`KDV-BETREIBER-REST-PLAN.md`](KDV-BETREIBER-REST-PLAN.md) **KB13/SI*** · Shared Core [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) · Shop [`SHOP-TODO.md`](SHOP-TODO.md) · Install-Interview [`INSTALL-IMPORT-MIGRATION-REST-PLAN.md`](INSTALL-IMPORT-MIGRATION-REST-PLAN.md) **IM*** ✅.  
> **Nicht** diese Serie: IQ-Produktiv-Cutover-Ops als Selbstzweck ([`IQ-C3-CUTOVER-REST-PLAN.md`](IQ-C3-CUTOVER-REST-PLAN.md) IC*) · ERiC · LDAP-Gerätetest · Domainverkauf/Registrar · On-Prem-SSH-Install auf Kundenrechnern · Cloud-ESP.

Stand: **2026-12-18** — **NP0–NP11 ✅** (Closeout).

---

## Fachziel (eine Story)

1. Kunde bestellt CRM (Shop).  
2. Bei Bestellung wählt er: **unsere Adresse** (`{id}.ganz-soft.de`) **oder** **eigene Domain/Subdomain**.  
3. System richtet die **GEX-Hülle** ein (DB, Storage, nginx, TLS sobald DNS greift).  
4. Kunde erhält die **Install-URL** und öffnet sie wie ein unerfahrener Nutzer im normalen Browser — **ohne** Hosts-Datei, Tunnel oder Host-Header-Tricks.  
5. All-Inkl bleibt höchstens **Übergang** (Legacy-Engine); Soll = **GEX Shared Core**. Domainverkauf kommt später — nicht Blocker dieser Serie.

### Zwei Wege (verbindlich)

| Weg | Bestellwahl | Hosting | DNS | SSH vom Kunden? |
|-----|-------------|---------|-----|-----------------|
| **A · Unsere Adresse** | Domain leer / „bei euch“ | GEX · FQDN `{kdv_id}.ganz-soft.de` | einmalig Wildcard `*.ganz-soft.de` → GEX (DS5) | **nein** |
| **B · Eigene Domain** | Kunde nennt FQDN (z. B. `crm.firma.de` oder `office.kunde.de`) | GEX · Instanz unter diesem FQDN | Kunde setzt **A** (+ bewusstes www) auf GEX-IP; MX/TXT Apex oft **lassen** | **nein** (nur DNS) |

**Verworfen als Produkt-Default:** Kunde liefert SSH-Zugang, CRM wird auf *seinem* Server installiert. Das wäre On-Prem — eigene Serie, nicht NP*.

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt **ausführen**.  
2. Den **ganzen** Plan lesen. Andere IDs **nicht** bauen.  
3. Keine Secrets/KAS-Passwörter/DB-Passwörter/Keys in Git oder Chat.  
4. **Kein Tenant im Kern:** keine Kundenfirmen/Personen in `src/`/`views/`/Defaults — nur Instanz-DB/Settings.  
5. Live-DNS / Live-Apply / All-Inkl-Löschen nur mit **ausdrücklicher Freigabe** im Prompt.  
6. Keine Plan-Codes (`NP3`, `DS5` …) in Endnutzer-UI.  
7. Reihenfolge **NP0 → NP1 → …** (nicht springen).  
8. Agent: Commit + PR, **nicht** mergen.  
9. DS*/KB*/IM* nicht duplizieren — NP* schließt die **Lücke bis Sofort-Install live**.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | Sofort-Install = öffentliche URL + Wizard; Tricks (Hosts/Tunnel) zählen **nicht** als Abnahme. |
| E2 | Engine-Default = **GEX**; All-Inkl-Full-Tree = Legacy (`engine=kas`), kein Neukunden-Soll. |
| E3 | Weg A: nach Bestellung/Provision **automatisch** Hülle + DB + vHost; TLS per HTTP-01 sobald Wildcard/DNS greift. |
| E4 | Weg B: Provision plant/legt Hülle an; Install-URL erst „grün“, wenn DNS A auf GEX zeigt und LE ok (oder klarer Wartezustand + Anleitung). |
| E5 | Kein SSH-On-Prem in NP*. |
| E6 | Shop bezahlt → Provision **idempotent** (kein Doppel-Hülle). |
| E7 | MariaDB-User/DB + minimale Locals gehören zur Provision (nicht erst manuell per SSH). |
| E8 | Realistischer Smoke: entweder Weg A (`{id}.ganz-soft.de`) **oder** Weg B mit echter Kunden-FQDN nach All-Inkl-Aufräumen — ohne lokale Tricks. |
| E9 | IQ/`office.iqstrom.com`: All-Inkl-Müll darf für Weg-B-Smoke weg (Freigabe); Apex-MX/Mail **nicht** killen; GEX-Hülle bleibt Träger. IC* Cutover-Serie ggf. auf „Neukunden-Weg B“ umbiegen — Details NP10. |

### Status

| ID | Status |
|----|--------|
| NP0 | [x] 2026-12-17 Plan + TODOS-Verweis |
| NP1 | [x] 2026-12-18 Ist-Lücke Shop→KDV→GEX→DNS/TLS→install.php |
| NP2 | [x] 2026-12-18 Soll-Ablauf A/B + Abnahmekriterien (Docs) |
| NP3 | [x] 2026-12-18 Live Wildcard `*.ganz-soft.de` → GEX (Freigabe) |
| NP4 | [x] 2026-12-18 Auto-MariaDB + Instanz-Locals bei GEX-Provision |
| NP5 | [x] 2026-12-18 Live-Apply Default nach Kauf (nicht nur Dry-Run) |
| NP6 | [x] 2026-12-18 Shop: bezahlt → Provision idempotent + Install-URL |
| NP7 | [x] 2026-12-18 Weg B: DNS-Anleitung + Wartezustand + LE wenn grün |
| NP8 | [x] Endnutzer-Texte Shop/Mail/KDV (ohne Plan-Codes) |
| NP9 | [x] 2026-12-18 Smoke Weg A öffentlich `/install.php` (Freigabe) |
| NP10 | [x] 2026-12-18 Optional Smoke Weg B / All-Inkl-Aufräumen `office.iqstrom.com` (Freigabe) |
| NP11 | [x] 2026-12-18 Closeout Parent + TODOS |

Token: 🟢 Docs · 🟡 Code · 🔴 Ops/Freigabe

---

## Ist vs Lücke (NP1 — Kette Shop → Install)

> Verdichtung **2026-12-18**. Quellen: DS*/KB13/SI*/IM* ✅ · Shop Phase-3-Code vorhanden, Live-Abnahme offen · **NP3 ✅** Zone-Wildcard live.  
> Spalte **NP*** = wo die Lücke geschlossen wird (nicht hier bauen).

| Schritt | Ist | Soll (Sofort-Install) | Lücke | NP* |
|---------|-----|------------------------|-------|-----|
| **1 · Shop-Kauf** | **NP6 ✅** Checkout + Webhook/`success` → **eine** Provision · Idempotenz Session+PaymentIntent+Subscription · Success priorisiert **Install-URL** · Log `shop_kdv_link` · **NP8 ✅** Texte/Mail | Bezahlt → **eine** Provision · Kunde sieht **Install-URL** (`…/install.php`) · Mail mit Install-Link · Stripe live nur bewusst | Live-Keys/Webhook-Ops · Retry/Alert bei Fail · Shop-Todo Phase 3 Rest | — |
| **2 · KDV API/Akte** | `KdvProvisionApi` legt Kunde an · Auto-Host bei leerer Domain (DS3/4) · Engine-Default **GEX** (KB13) · Antwort enthält `install_url` · Status → `dns_pending` · **NP5 ✅** Live-Apply · **NP6 ✅** Shop speichert/zeigt Install-URL · **NP8 ✅** `customer_message`/Mail | Idempotent · GEX-Default · Install-URL in API + Akte · kein Full-Tree | Retry/Alert | — |
| **3 · GEX-Hülle** | `KdvGexProvisionService` + Gate/API: **NP5 ✅** Live-Apply Default · Dry-Run nur `gex_dry_run` · Shell CLI weiter `--apply` · Probe `99999` Apply+TLS ✅ | Nach Kauf **automatisch** Apply (idempotent) · Dry-Run nur noch explizit | — | **NP5** |
| **4 · MariaDB + Locals** | **NP4 ✅** Apply: DB/User + Instanz-`database.local.php` (+ Storage) · Install nutzt vorbereitete Locals · Admin via Env/`mariadb-admin.local.php` | Bei GEX-Provision: DB/User + Locals automatisch · Secrets nicht loggen | Live-Admin-Datei auf GEX falls Socket-Root fehlt (Ops) | **NP4** |
| **5 · DNS Weg A** | **NP3 ✅** Wildcard A/AAAA `*.ganz-soft.de` → GEX · reserved Mail/www explizit All-Inkl · neue IDs ohne Einzel-A | Zone-Wildcard live · neue `{id}` ohne Einzel-A erreichbar · reserved Labels explizit · Catch-all ohne Tenant-Leak | — | **NP3** |
| **6 · DNS/TLS Weg B** | **NP7 ✅** Anleitung + Warte-UI · Poll `dns-check` · LE wenn A→GEX · Shop/KDV `install_ready` · **NP8 ✅** Mail-DNS-Hilfe | Kunde setzt A(+www) auf GEX · klare Anleitung · Poll/Check · LE + Install erst wenn A=GEX · kein SSH | öffentlicher Smoke | Smoke **NP10** |
| **7 · TLS (LE)** | Pro Host HTTP-01 · **NP5 ✅** Auto-TLS wenn DNS→GEX · **NP7 ✅** Weg-B Nachzug per Check | TLS sobald DNS greift (A: nach Wildcard/Apply; B: nach grünem Check) | — | Smoke **NP9/10** |
| **8 · `/install.php`** | Stub auf Hülle (SI*) · Wizard IM* + DS7-Texte ✅ · Lock `.installed` · **NP9 ✅** öffentlicher Smoke Weg A | Öffentliche `https://…/install.php` im normalen Browser ohne Tricks | Weg-B Smoke optional | **NP10** (B opt.) |
| **All-Inkl KAS** | Legacy-Engine `kas` / Ops-Skripte | **nicht** Neukunden-Default | bewusst Legacy belassen | — |

**Engpass-Kurzformel:** Wizard und API sind da — Wildcard **NP3 ✅** · Auto-DB **NP4 ✅** · Live-Apply **NP5 ✅** · Shop-Install-URL **NP6 ✅** · Weg-B DNS-Warte (**NP7 ✅**) · Texte (**NP8 ✅**) · öffentlicher Smoke Weg A (**NP9 ✅**); Weg B Smoke optional (**NP10**).

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).  
2. **Ganzen** Plan `docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md` lesen. Danach **nur** die genannte Mini-ID.  
3. Lieferobjekte laut Prompt; keine Secrets committen.  
4. Plan-Statushaken `[x]` + nötige Doc-Verweise.  
5. Commit, Push, Pull-Request. **Nicht mergen.**

---

## Mini-IDs — Tabelle

| ID | Ziel | Token | Prompt |
|----|------|-------|--------|
| **NP0** | Dieser Plan existiert; `TODOS.md` (+ Kurzverweis KDV/Shop/DS) verweist darauf. Kein Live-Ops. | 🟢 | unten |
| **NP1** | **Ist-Lücke** verdichten: Shop-Kauf → KDV → GEX-Apply → DNS/TLS → `/install.php` (Tabelle Ist/Soll/Lücke). Nur Docs. | 🟢 | unten |
| **NP2** | **Soll-Ablauf** A/B + Abnahme: „Kunde klickt Install-URL im normalen Browser“. Checkliste ohne Tricks. | 🟢 | unten |
| **NP3** | **Live** (Freigabe): Wildcard-A `*.ganz-soft.de` → GEX laut DS5; reserved Labels prüfen; Catch-all ohne Tenant-Leak. | 🔴 | ✅ 2026-12-18 |
| **NP4** | **Code/Ops:** bei GEX-Provision automatisch MariaDB-DB/User + `database.local.php` (+ Storage-Rechte); Secrets nicht loggen. Selftest/Dry-Run. | 🟡🔴 | unten |
| **NP5** | **Code:** nach erfolgreicher Bestellung/Gate Live-Apply Hülle+vHost (+ TLS wenn DNS ok); Dry-Run nur noch explizit. Idempotent. | 🟡🔴 | unten |
| **NP6** | **Shop:** bezahlter Kauf → Provision einmal · Antwort/Mail mit Install-URL · Idempotenz Webhook. | 🟡 | ✅ 2026-12-18 |
| **NP7** | **Weg B:** Anleitung A-Record · Status „DNS ausstehend“ · Poll/Check · LE + Install freigeben wenn A=GEX. Kein SSH. | 🟡 | ✅ 2026-12-18 |
| **NP8** | Endnutzer-Texte (Shop-Bestätigung, KDV-Akte, optional Mail): kurze Sprache, Install-Link, DNS-Hilfe Weg B. | 🟡 | ✅ 2026-12-18 |
| **NP9** | **Smoke Weg A** (Freigabe): neuer Testkunde / leere Domain → öffentliche `https://{id}.ganz-soft.de/install.php` öffnet Wizard. | 🔴 | ✅ 2026-12-18 |
| **NP10** | **Optional Smoke Weg B** (Freigabe): All-Inkl `office.iqstrom.com` Aufräumen (Müll/Orphan) · DNS A(+www)→GEX · LE · öffentlicher Wizard — **oder** `[~]` + Begründung. Apex-Mail nicht anfassen. IC*-Hinweis. | 🔴 | ✅ 2026-12-18 |
| **NP11** | Closeout: NP* Haken; TODOS Next; Kurzverweise Shop-Todo / KDV / DS5; IC* Statuszeile falls NP10 greift. Kein Live-Ops. | 🟢 | ✅ 2026-12-18 |

---

## Soll-Ablauf + Abnahme (NP2)

> Verdichtung **2026-12-18**. Messlatte für NP9/NP10 und für Code ab NP3–NP8.  
> **Goldstandard:** Kunde klickt die Install-URL im normalen Browser — ohne Hosts-Datei, Tunnel, Host-Header, SSH oder internes Wissen.

### Weg A · Unsere Adresse (`{id}.ganz-soft.de`)

| # | Wer | Soll-Schritt | Ergebnis für den Kunden |
|---|-----|--------------|-------------------------|
| A-1 | Kunde | Bestellt CRM im Shop; Domain leer / „bei euch“ | Bestellung bezahlt |
| A-2 | System | Eine Provision (idempotent) · GEX-Hülle · MariaDB+Locals · vHost · TLS sobald Wildcard greift | Instanz vorbereitet |
| A-3 | System | Shop-Success / Mail / KDV-Akte zeigen **Install-URL** `https://{id}.ganz-soft.de/install.php` | Link sichtbar |
| A-4 | Kunde | Öffnet den Link im normalen Browser (TTL/LE kurz erlaubt, Minuten) | Wizard `/install.php` ohne Fehlerseite |
| A-5 | Kunde | Führt Install-Interview durch · danach Login | CRM nutzbar |

**Voraussetzung Infrastruktur (Ops, nicht Kundenschritt):** Live-Wildcard `*.ganz-soft.de` → GEX (NP3). Ohne Wildcard greift Weg A öffentlich nicht — dann ist Abnahme A **nicht** erfüllt.

### Weg B · Eigene Domain/Subdomain

| # | Wer | Soll-Schritt | Ergebnis für den Kunden |
|---|-----|--------------|-------------------------|
| B-1 | Kunde | Bestellt CRM; nennt FQDN (z. B. `crm.firma.de`) | Bestellung bezahlt |
| B-2 | System | Provision plant/legt GEX-Hülle unter diesem FQDN an · Status **DNS ausstehend** · klare Anleitung: A (+ bewusstes www) auf GEX-IP; MX/TXT Apex oft lassen | Kunde weiß, was zu setzen ist |
| B-3 | Kunde | Setzt DNS beim eigenen Registrar/Provider (nur DNS, **kein** SSH) | A-Record zeigt auf GEX |
| B-4 | System | Poll/Check: A = GEX → LE · Install freigeben · Status grün | Kein „kaputt“, solange DNS falsch |
| B-5 | System | Install-URL `https://{fqdn}/install.php` in Success/Mail/Akte | Link sichtbar |
| B-6 | Kunde | Öffnet Link im normalen Browser · Wizard · Login | CRM nutzbar |

**Nicht erlaubt als Abnahme:** Hosts-Datei, SSH-Tunnel, `curl -H Host:…`, interne Test-IPs als „fertig“. Das ist Ops-Debug, kein Produktnachweis.

### Abnahmekriterien (Checkliste)

| # | Kriterium | Prüfen in |
|---|-----------|-----------|
| A1 | Install-URL ist `https://…/install.php` über **öffentliches** DNS. | NP9 / NP10 |
| A2 | Unerfahrener Nutzer braucht **kein** internes Wissen (kein Hosts, kein SSH, kein Host-Header, kein Tunnel). | NP9 / NP10 |
| A3 | Nach Bestellung Weg A: Hülle+DB stehen; Wizard erreichbar (TTL/LE-Propagation kurz erlaubt). | NP9 (nach NP3–NP6) |
| A4 | Weg B: klare DNS-Anleitung; solange DNS falsch → Wartezustand, nicht „Installation kaputt“. | NP7 / NP8 · Smoke NP10 |
| A5 | Doppelter Webhook / Retry legt **keine** zweite Instanz an. | NP6 |
| A6 | Weg A ohne Wildcard live = Abnahme **offen** (nicht mit Einzel-A-Probe kaschieren). | NP3 · NP9 |
| A7 | Endnutzer-Texte ohne Plan-Codes; Install-Link prominent (nicht nur Login-URL). | NP8 · NP6 |

### Was NP2 bewusst nicht liefert

Kein Live-Ops, kein PHP, kein Wildcard, kein Shop-Code. Nur Soll-Ablauf und Messlatte — Umsetzung NP3–NP10.

---

## NP10 · Hinweis All-Inkl `office.iqstrom.com` (nur mit Freigabe)

> Du willst All-Inkl-Kram zu `office.iqstrom.com` löschen, damit eine **realistische Neukunden-Installation** (Weg B) möglich ist. Das ist **kein** Hosts-Trick — öffentliches DNS muss danach auf GEX zeigen.

| Schritt | Inhalt | Vorsicht |
|---------|--------|----------|
| 1 | All-Inkl Docroot/DB/Müll zu `office` entfernen oder Orphan markieren | **Nicht** Apex `iqstrom.com` MX/TXT/SPF killen |
| 2 | DNS A (+www) `office.iqstrom.com` → `2.29.242.28` (KAS → **DNS-Einstellungen**, nicht „Subdomains“-Liste) | Das ist Live-Cutover der Web-Hosts |
| 3 | GEX: Hülle Install-fähig (leer / kein falsches `.installed`) · LE | IC5-Prep nutzen |
| 4 | Browser: `https://office.iqstrom.com/install.php` | Interview wie Endnutzer |

Ohne Schritt 2 bleibt die Domain tot oder auf Alt-Host — dann ist Aufräumen allein **kein** Install-Test.

Beziehung IC*: Wenn NP10 so läuft, ist der sinnvolle Weg „Frisch-Install als Neukunde“, nicht All-Inkl-Dump. IC6–IC11 ggf. anpassen oder `[~]` — in NP10/NP11 dokumentieren.

---

## Prompts (1:1 kopieren)

### NP0

```
Nur Mini-ID NP0 laut docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md.
Ganzen Plan lesen. Nur: Plan existiert, Status NP0 [x], Verweis in docs/TODOS.md (+ kurze Zeile KDV/Shop/DS falls nötig).
Kein PHP. Kein Live-Ops. PR ohne Merge.
```

### NP1

```
Nur Mini-ID NP1 laut docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md.
Ganzen Plan lesen. Nur Ist-Lücke-Tabelle Shop→KDV→GEX→DNS/TLS→install.php verdichten.
Kein Live-Ops. Status NP1 [x]. PR ohne Merge.
```

### NP2

```
Nur Mini-ID NP2 laut docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md.
Ganzen Plan lesen. Nur Soll-Ablauf Weg A/B + Abnahmekriterien (ohne Tricks).
Kein Live-Ops. Status NP2 [x]. PR ohne Merge.
```

### NP3

```
Nur Mini-ID NP3 laut docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md.
Ganzen Plan lesen. Live Wildcard *.ganz-soft.de → GEX — ausdrücklich freigegeben im Prompt.
reserved Labels / Catch-all prüfen. Keine Secrets in Git. Status NP3 [x]. PR ohne Merge.
```

### NP4

```
Nur Mini-ID NP4 laut docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md.
Ganzen Plan lesen. Auto MariaDB + database.local bei GEX-Provision. Secrets nicht committen/loggen.
Selftest oder Dry-Run-Nachweis. Status NP4 [x]. PR ohne Merge.
```

### NP5

```
Nur Mini-ID NP5 laut docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md.
Ganzen Plan lesen. Live-Apply nach Kauf/Gate (Hülle+vHost, TLS wenn DNS ok), idempotent. Dry-Run nur explizit.
Status NP5 [x]. PR ohne Merge.
```

### NP6

```
Nur Mini-ID NP6 laut docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md.
Ganzen Plan lesen. Shop bezahlt → einmal Provision + Install-URL; Webhook-Idempotenz.
Status NP6 [x]. PR ohne Merge.
```

### NP7

```
Nur Mini-ID NP7 laut docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md.
Ganzen Plan lesen. Nur Weg B: DNS-Anleitung, Wartezustand, LE/Install wenn A=GEX. Kein SSH.
Status NP7 [x]. PR ohne Merge.
```

### NP8

```
Nur Mini-ID NP8 laut docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md.
Ganzen Plan lesen. Nur Endnutzer-Texte Shop/KDV/Mail. Keine Plan-Codes in UI.
Status NP8 [x]. PR ohne Merge.
```

### NP9

```
Nur Mini-ID NP9 laut docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md.
Ganzen Plan lesen. Smoke Weg A öffentlich /install.php — ausdrücklich freigegeben.
Status NP9 [x]. PR ohne Merge.
```

### NP10

```
Nur Mini-ID NP10 laut docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md.
Ganzen Plan lesen. Optional Weg-B-Smoke office.iqstrom.com (All-Inkl aufräumen + DNS→GEX + LE + Wizard) — ausdrücklich freigegeben.
Oder [~] + Begründung. Apex-Mail nicht anfassen. Status NP10. PR ohne Merge.
```

### NP11

```
Nur Mini-ID NP11 laut docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md.
Ganzen Plan lesen. Nur Closeout NP* + TODOS/Shop/KDV/DS-Verweise; IC*-Notiz falls NP10.
Kein Live-Ops. Status NP11 [x]. PR ohne Merge.
```

---

## Serie

**NP0–NP11 ✅ geschlossen.** Kein neuer NP*-Startprompt.  
Weiter: **C3 / IC8–IC11** ([`IQ-C3-CUTOVER-REST-PLAN.md`](IQ-C3-CUTOVER-REST-PLAN.md)) · LDAP LT9b–d · ERiC/C1 · optional L10.  
IQ: DNS A(+www) + LE + öffentlicher Wizard bereits über **NP10** — **IC7 ✅** · **IC6 [~]** · nächster IC*-Schritt **IC8** (48 h).

## NP11 — Closeout

> Nur Docs. Kein Live-Ops. Kein Feature-PHP.  
> **Erledigt 2026-12-18.**

### Checklist

1. [x] Alle NP0–NP11 Statushaken `[x]`.
2. [x] [`TODOS.md`](TODOS.md): Sofort-Provision geschlossen; Next = IC8–IC11 (kein NP* Default).
3. [x] Kurzverweise: [`SHOP-TODO.md`](SHOP-TODO.md) · [`KDV-BETREIBER-REST-PLAN.md`](KDV-BETREIBER-REST-PLAN.md) · [`KUNDE-SUBDOMAIN-REST-PLAN.md`](KUNDE-SUBDOMAIN-REST-PLAN.md) / DS5.
4. [x] IC*-Statuszeile: NP10 greift → IC7 via NP10; IC6 [~]; weiter IC8–IC11.

### Kurzfazit NP11

| Feld | Wert |
|------|------|
| Serie | **NP0–NP11 ✅** (Shop → GEX-Hülle/DB/TLS → öffentliches `/install.php`) |
| Weg A | Wildcard live · Auto-DB · Live-Apply · Smoke `99990.ganz-soft.de/install.php` |
| Weg B | DNS-Anleitung + Warte · Smoke `office.iqstrom.com/install.php` (NP10) |
| IC* | Frisch-Install/Neukunde; **IC7** DNS+LE via NP10 · **IC6 [~]** · **IC8–IC11** offen |
| Offen außerhalb NP* | Stripe live Keys/Ops · Shop Phase-3 Retry/Alert · Install-Interview mit Nutzdaten · C3 Rest |

### NP10 — Ergebnis (2026-12-18)

| Check | Nachweis |
|-------|----------|
| All-Inkl | Orphan `office.iqstrom.com`: Marker `NP10-ORPHAN.txt` · `.htaccess` 503 · DB belassen (Rollback) |
| DNS | Zone `iqstrom.com`: A `office` + `www.office` → `2.29.242.28` (explizit; vorher nur Wildcard `*`) · Apex MX/TXT **unangetastet** |
| Resolver | 1.1.1.1: `office`/`www.office` → GEX · MX Apex weiter `w01f1176.kasserver.com` |
| GEX | DB geleert (0 Tabellen) · kein `.installed` · Hülle IC5 |
| LE | certbot `--nginx` `office.iqstrom.com` + `www.office.iqstrom.com` · gültig bis 2027-03-18 |
| Öffentlich | `https://office.iqstrom.com/install.php` → **200** · Wizard Schritt 1 · `use_prepared_db` · ohne Tricks |
| IC* | Weg = Frisch-Install/Neukunde; **IC7** DNS+LE erledigt über NP10 · **IC6** Pre-DNS entfällt/`[~]` · weiter IC8–IC11 |

**Nicht** Teil von NP10: Closeout (**NP11**) · Install-Interview mit Nutzdaten-Import abschließen · Stripe live Keys.

### NP9 — Ergebnis (2026-12-18)

| Check | Nachweis |
|-------|----------|
| Probe | `99990.ganz-soft.de` — **neuer** Label nur über Zone-Wildcard (kein Einzel-A) |
| Provision | `gex-provision-kunde-instance.sh --apply --tls` auf GEX · Hülle + MariaDB/Locals + LE |
| Öffentlich | `https://99990.ganz-soft.de/install.php` → **200** · Wizard Schritt 1 · `use_prepared_db` · Systemprüfung grün |
| Ohne Tricks | System-DNS + Browser/HTTPS — kein Hosts, kein Tunnel, kein Host-Header |
| Deploy-Fix | `deploy-shared-core.sh` liefert `deploy/shared-core/` (nginx/install-Vorlagen) mit |
| Shell-Fix | nginx/certbot/MariaDB-Apply per `sudo -n` · Locals/`config/` für www-data les-/schreibbar |
| MariaDB | Fehlertexte per `array_merge` (nicht `$empty +`) |
| Smoke | `php bin/np9-weg-a-install-smoke.php` (Default-Probe `99990`) |

**Nicht** Teil von NP9: Weg-B-Smoke / All-Inkl `office.iqstrom.com` (**NP10**) · Closeout (**NP11**) · Stripe live Keys.

### NP8 — Ergebnis (2026-12-18)

| Check | Nachweis |
|-------|----------|
| Shop-Texte | `ShopNeukundeCopy` · Success Ready/DNS/Support · Labels CTA/DNS |
| KDV-Akte | `KdvNeukundeCopy` · Installationsseite statt „Install-URL“ · DNS-Titel |
| Mail | `KdvNeukundeMail` nach Live-Apply · HTML Ready + DNS-Hilfe · idempotent |
| API | `customer_message` + `install_mail_sent` |
| Legacy | `KdvDeployService` nutzt dieselben Mail-Texte |
| Selftest | `php bin/np8-endnutzer-texte-selftest.php` |
| Keine Plan-Codes | Guard in Copy + Selftest |

**Nicht** Teil von NP8: öffentlicher Smoke (**NP9**/optional **NP10**) · Stripe live Keys/Ops · Closeout (**NP11**).

### NP7 — Ergebnis (2026-12-18)

| Check | Nachweis |
|-------|----------|
| Service | `KdvWegBDnsService` — Anleitung, Evaluate, `checkAndAdvance` (DNS→LE) |
| API | `POST /api/kdv/dns-check` · Provision-Antwort: `dns_status` / `install_ready` / `dns_instructions` |
| KDV-UI | Panel „DNS ausstehend“ + Button „DNS prüfen“ · Install-Link erst freigegeben wirkend |
| Shop | Success: Wartezustand + Anleitung + „DNS prüfen“ · CTA „Zur Installation“ nur bei `install_ready` |
| Selftest | `php bin/np7-weg-b-dns-selftest.php` |
| Kein SSH | nur DNS-Poll + certbot auf GEX |

**Nicht** Teil von NP7: Endnutzer-Mail-Texte (**NP8**) · öffentlicher Smoke (**NP9**/optional **NP10**).

### NP6 — Ergebnis (2026-12-18)

| Check | Nachweis |
|-------|----------|
| Success | Primär-CTA **Zur Installation** (`install_url`); Login sekundär |
| Idempotenz | `stripe-provisions.json` unter Session + PaymentIntent + Subscription |
| Retry | zweiter Webhook/Success liefert gespeicherte Antwort inkl. `install_url` (kein zweiter KDV-Call) |
| Log | `shop_kdv_link`: Session ↔ `customer_id` / Domain / Install-URL |
| Normalisierung | fehlende `install_url` → `https://{domain}/install.php` |
| Selftest | `php bin/np6-shop-install-url-selftest.php` |

**Nicht** Teil von NP6: Endnutzer-Mail-Texte (**NP8**) · Weg-B DNS-UI (**NP7**) · öffentlicher Smoke (**NP9**) · Stripe live Keys/Ops.

### NP5 — Ergebnis (2026-12-18)

| Check | Nachweis |
|-------|----------|
| Gate-Default | `resolveGexApply`: Apply an; Dry-Run nur `gex_dry_run` / `gex_apply=false` |
| API/Kauf | `KdvProvisionApi` → Gate ohne Dry-Run → Live-Apply; Antwort `gex_applied` |
| TLS | Auto wenn A/AAAA ∈ GEX-IPs (`dnsPointsToGex`); explizit `gex_tls` überschreibt |
| nginx | Apply: `nginx -t` + reload (nicht bei Temp-Pfaden / `skip_nginx_reload`) |
| UI | „GEX-Bereitstellung starten“ · Checkbox „Nur planen“ · ohne Plan-Codes |
| Idempotenz | zweiter Apply ok (Stubs/vHost nur anlegen wenn fehlend) |
| Selftest | `php bin/np5-live-apply-selftest.php` |
| CLI-Shell | weiter Dry-Run Default + `--apply` (Ops-Werkzeug, nicht Kaufpfad) |

**Nicht** Teil von NP5: Shop-Success/Mail Install-URL (**NP6**) · Weg-B DNS-Warte-UI (**NP7**) · öffentlicher Smoke (**NP9**).

### NP4 — Ergebnis (2026-12-18)

| Check | Nachweis |
|-------|----------|
| Code | `KdvGexMariaDbProvision` · Apply in `KdvGexProvisionService` · Shell → `bin/gex-provision-mariadb-apply.php` |
| Locals | nur Instanz-`config/database.local.php` · Passwort nicht in Steps/Dry-Run |
| Storage | Unterordner + Schreibprobe bei Apply |
| Install | vorbereitete Locals → keine manuelle DB-Eingabe (`use_prepared_db`) |
| Selftest | `php bin/np4-gex-mariadb-selftest.php` |
| Admin | Env `DG_MARIADB_ADMIN_*` oder `/var/www/dg-crm/config/mariadb-admin.local.php` (nicht Git) · sonst Unix-Socket root |

**Nicht** Teil von NP4: Live-Apply nach Kauf (**NP5**) · Shop-Install-URL (**NP6**) · öffentlicher Smoke (**NP9**).

### NP3 — Ergebnis (2026-12-18)

| Check | Nachweis |
|-------|----------|
| D5-3 Wildcard | KAS: `*` CNAME All-Inkl entfernt · `*` **A** `2.29.242.28` + **AAAA** `2a01:4f9:3120:23ae::2` |
| Stichprobe ohne Einzel-A | Auth-NS / 1.1.1.1: `88887.ganz-soft.de` / `np3probe99998.ganz-soft.de` → GEX |
| reserved → GEX (explizit A) | `dg`, `shop`, `kasse`, `license-server`, `llm`, `search`, `agent`, `crm-gex`, `wg`, `99999`, Apex |
| reserved → All-Inkl (explizit CNAME) | `mail`, `smtp`, `imap`, `www`, `api` → Account-Host (vorher nur über alten `*`-Catch-all) |
| MX/SPF/DKIM | unverändert (Apex-Mail) |
| D5-5 Catch-all / kein Tenant-Leak | Unbekannter Host → nginx `default_server` (`server_name _`, root `/var/www/html`) — **kein** Instanz-Docroot unter `instances/` |

**Nicht** Teil von NP3: Wildcard-**Zertifikat** (TLS weiter pro Host HTTP-01) · Live-Apply (**NP5**) · Smoke `/install.php` (**NP9**).
