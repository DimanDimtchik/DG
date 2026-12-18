# Mail auf GEX45 — Phase 2

> Stand: **2026-12-18** · Folge zu [`PB3C-SMTP-MAIL-PLAN.md`](PB3C-SMTP-MAIL-PLAN.md) · Cutover-Web: [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md)  
> **Plan + Mini-IDs.** Secrets nie committen.  
> **Korrektur 2026-12-06:** Cloud-ESP (Brevo, Postmark u. Ä.) und fremde SMTP-Relay-SaaS sind **verworfen** — global dieselbe Fremdsoftware-Regel wie KI/Ops.  
> **MG2 ✅ 2026-12-18:** SPF/DKIM/DMARC-Soll + Testcheckliste · **Live-Auth-DNS `ganz-om.de` ✅** (Freigabe; **MX bleibt** All-Inkl).  
> **MG3 ✅ 2026-12-18:** Spec + **P1–P10** (`mail.ganz-soft.de` Host-nginx/LE, UFW, A/PTR, Admin-UI + Domain, Smoke 587/993) — **kein** MX.  
> **MG4 ✅ 2026-12-18:** CRM-Probe Dev `ganz-om.de` → SMTP/IMAP `mail.ganz-soft.de` · Testmail · Rollback All-Inkl — **kein** MX.  
> **MG5 Live ✅ 2026-12-18:** MX `ganz-om.de` → `mail.ganz-soft.de` · Parität · Inbound-Smoke · Rollback All-Inkl belassen · **C9/C10** (48 h / TTL hoch / All-Inkl stilllegen) offen.

---

## Fremdsoftware (verbindlich, global)

Nur Software / Dienste, die **alle** erfüllen:

| Muss | Bedeutung |
|------|-----------|
| **Legal** | Klare Lizenz, nutzbar im Betrieb ohne Grauzone |
| **Kostenlos** | Kein Abo-/Paywall-Zwang für den Kernnutzen |
| **Ohne Anmeldung** | Kein Pflicht-Account beim Anbieter |
| **Ohne Cloud-API-Key / Limits** | Kein fremder Key-Dienst mit Quoten |
| **Bevorzugt self-host** | Läuft auf unserem Server (GEX), Daten bleiben bei uns |

**Verboten u. a.:** Brevo, Postmark, SendGrid, Mailgun, Amazon SES und vergleichbare Transactional-/Marketing-ESPs · Cloud-Search-Keys (Brave/Tavily) · unauthentifiziertes Senden von der GEX-IP.

**Phase 1 bleibt erlaubt:** bestehende **All-Inkl-Mailboxen** (SMTP/IMAP der Instanz) — das ist der aktuelle Hosting-Posteingang, kein neues Cloud-ESP.

---

## Zielbild

| Stufe | Inhalt |
|-------|--------|
| **Phase 1 (PB3c / PB4)** | MX + Postfächer **All-Inkl** · CRM SMTP/IMAP dorthin · Web auf GEX |
| **Phase 2 (dieses Doc)** | **Eigener Mail-Stack auf GEX** (Default: **Mailcow** o. Ä. Open-Source, self-host) · SPF/DKIM/DMARC · CRM SMTP/IMAP dorthin |
| **Phase 3** | MX / Posteingang auf den eigenen Stack — erst nach stabilem Versand/Abruf auf GEX |

**Regel:** MX bleibt All-Inkl, **solange** Phase-2-Stack nicht freigegeben und nachweislich ok ist. Web-Cutover und Mail-Cutover sind **getrennte** Freigaben. Ausnahme Probe: **`ganz-om.de` MX live → Mailcow** (MG5); andere Apex weiter Phase 1.

---

## Entscheidungen (verbindlich)

| # | Wert |
|---|------|
| **M1** | Phase 2 ist **geplant** — Termin nach stabilem Web (PB4/PB5 ✅). |
| **M2** | Default Phase 2 = **self-host Mail-Stack auf GEX** (Mailcow oder gleichwertig: legal, kostenlos, ohne Cloud-Key). Absender-Domain mit SPF/DKIM/DMARC. |
| **M3** | Stack getrennt vom CRM-vHost (z. B. `mail.…`), CRM bleibt nativ (nginx/PHP/MariaDB). |
| **M4** | CRM-Konfig bleibt Instanz-`mail.local.php` / Postfach-UI — nur Host/Secrets wechseln, kein Sondercode pro Domain. |
| **M5** | Roundcube/Webmail nur als Teil des gewählten Open-Source-Stacks, wenn gewünscht — kein separates SaaS-Webmail. |
| **M6** | **Kein** Cloud-ESP, **kein** Hetzner-Webhosting-Mailbox als Phase-2-Default, **kein** unauth. Versand von der Dedicated-IP. |

---

## Mini-IDs

Token: 🟢 Doc · 🟡 Config/Skript · 🔴 Ops/DNS

| ID | Thema | Token | Status |
|----|--------|-------|--------|
| **MG0** | Dieser Plan + Verweis in PB3c / Phase B | 🟢 | [x] 2026-11-30 · Korrektur ESP-raus 2026-12-06 |
| **MG1** | Stack-Entscheidung: **Mailcow self-host** (ESP verworfen) | 🟢 | [x] 2026-12-06 · Abschnitt unten |
| **MG2** | SPF/DKIM/DMARC-Soll + **Live-Auth-DNS** `ganz-om.de` (MX bleibt) | 🟢🔴 | [x] 2026-12-18 · Soll + Live-Nachweis unten |
| **MG3** | Spec/Install-Prep Mailcow auf GEX (ohne MX-Drehen) | 🟡🔴 | [x] 2026-12-18 · Abschnitt unten |
| **MG4** | CRM-Probe (`ganz-om.de`): SMTP/IMAP → eigener Stack · Testmail | 🟡🔴 | [x] 2026-12-18 · Abschnitt unten |
| **MG5** | MX-Cutover All-Inkl → eigener Mailhost — eigene Freigabe, Rollback | 🔴 | Spec ✅ · **Live C3–C8 ✅** 2026-12-18 · C9/C10 offen |

**Chat-Prompt (nächster Schritt):**  
`MG5 C9/C10 ganz-om.de: 48 h Monitoring · TTL wieder hoch · All-Inkl-Mailbox erst nach Freigabe stilllegen.`  
*(MX live → `mail.ganz-soft.de`; Auth-DNS MG2 Live ✅.)*

---

## MG1 — Stack-Wahl (2026-12-06)

> Nur Dokumentation. **Kein** Install, **kein** DNS, **kein** CRM-SMTP-Umschalten in MG1.

### Entscheidung

| # | Wert |
|---|------|
| **R1** | Phase-2-Ziel = **eigener Mail-Stack auf GEX** (Open Source, self-host). |
| **R2** | **Default:** **Mailcow** (oder gleichwertiger Stack, der die Fremdsoftware-Regel erfüllt) — Entscheidung fest, Spec/Install = **MG3**. |
| **R3** | Cloud-ESP (**Brevo, Postmark, …**) = **Nein** — endgültig, nicht Fallback. |
| **R4** | Extra **Hetzner-Webhosting-Mailbox** = **Nein** als Phase-2-Pfad (Anmeldung/Produkt, nicht GEX-Inklusiv). |
| **R5** | Phase 1 (All-Inkl SMTP/IMAP) bleibt bis MG4/MG5 der produktive Weg. |
| **R6** | Unauth. Versand von der GEX-IP = **Nein**. |

Begründung (kurz): Dieselbe Regel wie SearXNG/Ollama/OpenHands — Daten und Versand unter eigener Kontrolle, kein Cloud-Key-Dienst. Deliverability und Reputation pflegen wir am eigenen Stack (SPF/DKIM/DMARC, Warm-up, Monitoring) statt über SaaS-Relay.

### Vergleich (nur zur Klarstellung — ESP nicht wählbar)

| Option | Urteil |
|--------|--------|
| **Mailcow / self-host auf GEX** | **Default R2** |
| **All-Inkl-Mailbox** | Phase **1** weiter; Übergang bis MG5 |
| **Cloud-ESP (Brevo/Postmark/…)** | **Verboten** (Fremdsoftware-Regel) |
| **Hetzner-Webhosting-Mail** | **Nicht** Phase-2-Pfad |
| **Direkt PHP/sendmail ohne Stack** | **Nein** |

### Was MG1 bewusst nicht macht

- Kein Mailcow-Install (→ MG3)  
- Kein SPF/DKIM schreiben (→ MG2)  
- Kein CRM-SMTP umstellen (→ MG4)  
- Kein MX (→ MG5)  
- Kein ESP-Konto, kein Cloud-Key  

---

## MG2 — SPF / DKIM / DMARC (Soll + Live `ganz-om.de`)

> Status: **✅ 2026-12-18** — Soll + Testcheckliste · **Live-Auth-DNS Apex `ganz-om.de` ✅** (Nutzer-Freigabe „Live-SPF/DKIM/DMARC (MX bleibt)“).  
> **Kein** MX-Drehen · **kein** ESP · andere Apex weiter All-Inkl-Records bis eigene Freigabe.

### Entscheidungen (MG2)

| # | Wert |
|---|------|
| **D1** | Auth-Records gelten für **jede Absender-Domain** (From-Domain der Mailbox), nicht „einmal für GEX“. |
| **D2** | Mail-Host laut M3 getrennt vom CRM-vHost: z. B. `mail.<apex>` (A/AAAA → GEX-Mail-IP). Exact FQDN = MG3. |
| **D3** | SPF autorisiert die **GEX-Mail-IP** explizit per `ip4:` (und ggf. `ip6:`). `mx` allein reicht **nicht**, solange MX noch All-Inkl ist (MG4 vor MG5). |
| **D4** | DKIM: Schlüssel und TXT kommen aus **Mailcow** (kein ESP-Dashboard). Selector fest notieren (Mailcow-UI / DNS-Hinweis). |
| **D5** | DMARC startet mit **`p=none`**, Reports (`rua`) an **eigenes** Postfach — kein fremder Report-SaaS. |
| **D6** | Keine ESP-`include:`-Mechanismen · kein unauth. Versand von der GEX-IP. |
| **D7** | Live setzen der Records erst mit Stack-Probe (MG4) / Freigabe — Spec-Soll in MG2; **Live `ganz-om.de` ✅ 2026-12-18**. |

### Rollen: Phase 1 vs. Phase 2

| Phase | Versand | SPF/DKIM/DMARC |
|-------|---------|----------------|
| **1 (jetzt)** | All-Inkl SMTP | All-Inkl-Records **lassen** (`include:spf.kasserver.com` o. Ä. ok) |
| **2 vor MG5** | CRM → Mailcow auf GEX · **MX noch All-Inkl** | Eigenes SPF mit **`ip4:GEX-IPv4`** (+ optional `a:mail.…`) · eigenes DKIM · DMARC `p=none` |
| **3 / MG5** | MX → eigener Mailhost | SPF um `mx` ergänzen / härten · DMARC später verschärfen |

Web-A auf GEX ≠ Mail-Auth: bare SPF-`a` (nur Apex-A) ist **kein** Ersatz für `ip4:` der Mail-IP, wenn Web und Mail getrennt gedacht sind.

### SPF — Soll

| Punkt | Soll |
|-------|------|
| **Typ / Name** | TXT am **Apex** der Absender-Domain (oder Subdomain, wenn From nur dort) |
| **Mechanismen (MG4, MX noch All-Inkl)** | `v=spf1 ip4:GEX-IPv4 [ip6:GEX-IPv6] a:mail.<apex> ~all` |
| **Nach MG5 (MX eigen)** | zusätzlich `mx` erlaubt / sinnvoll: `v=spf1 mx ip4:GEX-IPv4 … ~all` → später `-all` |
| **Härte** | Start **`~all`** (Softfail) bis Probe grün; **`-all`** erst nach stabiler Zustellung + Monitoring |
| **Verboten** | `include:` von Cloud-ESP · mehrere widersprüchliche SPF-TXT am selben Namen · nur `a` ohne Mail-IP |
| **Übergang** | Solange noch All-Inkl **und** Mailcow parallel: SPF muss **beide** Versandwege abdecken **oder** Absender-Domains klar trennen (kein Misch-From ohne Auth) |

Platzhalter `GEX-IPv4` / `GEX-IPv6` = Primär-IP von GEX45-1 aus Ops-Docs / Secrets (`Hetrzner_Host`) — **nicht** blind die Web-CRM-IP annehmen, falls später eine eigene Mail-IP kommt (MG3 entscheidet).

### DKIM — Soll

| Punkt | Soll |
|-------|------|
| **Quelle** | Mailcow Domain → DKIM erzeugen / anzeigen (Privkey bleibt auf dem Stack) |
| **DNS** | TXT `{selector}._domainkey.{absender-domain}` mit dem von Mailcow ausgegebenen Public-Key |
| **Selector** | Den von Mailcow vorgeschlagenen übernehmen und in der Domain-Akte notieren (kein ESP-Default raten) |
| **Algorithmus** | RSA wie vom Stack angeboten (Mailcow-Standard); Key-Länge Stack-Default, nicht kürzen |
| **Rotation** | Neuer Selector + Parallelbetrieb, dann alten entfernen — erst nach MG4-Betrieb, nicht in MG2 |
| **Verboten** | Fremde ESP-DKIM-Records · Privkey in Git / Docs |

### DMARC — Soll

| Punkt | Soll |
|-------|------|
| **DNS** | TXT `_dmarc.{absender-domain}` |
| **Start** | `v=DMARC1; p=none; rua=mailto:dmarc@{eigene-domain}; fo=1` |
| **Reporting** | `rua` (und optional `ruf`) nur an **eigenes** Postfach auf kontrollierter Domain — kein Cloud-Report-Dienst |
| **Alignment** | Ziel: SPF **und** DKIM aligned zur From-Domain (Mailcow + korrekte From/Envelope) |
| **Verschärfung** | Erst nach Auswertungszeitraum: `p=quarantine`, später ggf. `p=reject` — eigene Freigabe, nicht Default in MG4 |
| **pct** | Optional `pct=10` beim ersten Härten; Start ohne pct = 100 % Policy-Anwendung bei `p=none` unkritisch |

### Begleit-DNS (Hinweis, nicht MG2-Live)

| Record | Rolle | Wann |
|--------|-------|------|
| **A/AAAA `mail.…`** | Hostname des Stacks | MG3/MG4 |
| **PTR / rDNS** der GEX-Mail-IP | Deliverability (HELO ↔ PTR) | Ops Hetzner Robot · mit MG3/MG4 |
| **MX** | Posteingang | **MG5** — in MG2–MG4 **unverändert All-Inkl** |
| **Autodiscover / MTA-STS / TLS-RPT** | später optional | nicht MG2 |

### Testcheckliste (nach Stack + DNS — Ausführung = Live-Auth / MG4+)

> Tools: `dig`, Header der Testmail, kein Cloud-ESP-Dashboard. Live-Nachweis **`ganz-om.de`** 2026-12-18.

| # | Check | Erwartung | `ganz-om.de` |
|---|-------|-----------|--------------|
| T1 | `dig +short TXT <apex>` | genau **ein** SPF-String; enthält `ip4:` der Mail-IP; kein ESP-`include` | ✅ `ip4:GEX` + `a:mail.ganz-soft.de` + `mx` + `include:spf.kasserver.com` · `~all` |
| T2 | `dig +short TXT <selector>._domainkey.<apex>` | Public-Key wie Mailcow-UI; kein Truncate/Quote-Bruch | ✅ Selector **`dkim`** · TXT match Mailcow `dkim_txt` |
| T3 | `dig +short TXT _dmarc.<apex>` | `v=DMARC1` · `p=none` · `rua=mailto:…` eigenes Postfach | ✅ `p=none; rua=mailto:dmarc@ganz-om.de; fo=1` |
| T4 | CRM-/Stack-Testmail über Mailcow-SMTP | Annahme am Ziel; keine Softbounce wegen Auth | ✅ lokal zugestellt (Submission 587) |
| T5 | Header der Testmail | DKIM-Signature / Auth-Results | ✅ `DKIM-Signature` `d=ganz-om.de` `s=dkim` (lokal); externe SPF/DKIM-pass = Stichprobe nach Warm-up |
| T6 | From-Domain = DKIM-d= / SPF-Domain | Alignment ok (DMARC auswertbar) | ✅ `d=ganz-om.de` |
| T7 | DMARC-Report-Postfach | Report **oder** bewusst leer dokumentiert | ✅ Mailcow `dmarc@ganz-om.de` (API, Creds nur Server) · bis MG5 landen externe Reports am **All-Inkl-MX** (dort ggf. Alias/Box) · Aggregate oft verzögert |
| T8 | Negativ: Versand **ohne** Auth von GEX-IP | weiterhin **Nein** / geblockt — R6 bleibt | ✅ unverändert (nur auth. Submission) |
| T9 | Rollback-Notiz | Alte Werte vor Änderung gesichert | ✅ KAS-Export Server `/opt/mailcow-dockerized/.mg-live-auth-dns-backup-*.json` (`600`) |

### Live-Nachweis `ganz-om.de` (2026-12-18, Freigabe)

| Punkt | Ist |
|-------|-----|
| Freigabe | Nutzer: „Freigabe: Live-SPF/DKIM/DMARC (MX bleibt)“ |
| SPF Apex | `v=spf1 ip4:GEX-IPv4 a:mail.ganz-soft.de mx include:spf.kasserver.com ~all` (Parallel All-Inkl + Mailcow) |
| DKIM | TXT `dkim._domainkey.ganz-om.de` = Mailcow-Pubkey (Selector **`dkim`**, 2048 Bit) |
| All-Inkl-DKIM | `kas202610040022._domainkey` **unverändert** (Phase-1-Parallel) |
| DMARC | `v=DMARC1; p=none; rua=mailto:dmarc@ganz-om.de; fo=1` |
| Postfach `dmarc@` | Mailcow API ✅ · Creds `/opt/mailcow-dockerized/.dmarc-mailbox` (`600`) · Empfang von außen erst mit **MG5** (MX) oder paralleler All-Inkl-Box |
| MX | Apex **unverändert** All-Inkl (`10 w….kasserver.com.`) |
| Rollback | Backup-JSON nur Server · alte SPF `v=spf1 a mx include:spf.kasserver.com ~all` · alte DMARC `v=DMARC1; p=none;` · DKIM-TXT entfernen (Wildcard-CNAME greift wieder) |
| Nicht | kein MX · kein CRM-Umschalten (MG4 schon ✅) · kein anderer Apex |

### Was MG2 bewusst nicht macht

- Kein MX-Drehen (→ MG5)  
- Kein Live-Auth-DNS für **andere** Apex ohne Freigabe  
- Kein Mailcow-Install / Ports / Docker (→ MG3)  
- Kein CRM-`mail.local.php`-Umschalten (→ MG4)  
- Kein ESP-Konto, kein Cloud-Key, keine fremden Report-SaaS  
- Kein DMARC härten (`quarantine`/`reject`)  

---

## MG3 — Mailcow Spec / Install-Prep

> Status: **✅ 2026-12-18** — Spec + Install-Prep; **P1–P10** mit Freigabe.  
> Stack läuft auf GEX · Admin-UI öffentlich `https://mail.ganz-soft.de/` (Host-LE) · Mail-Ports **25/465/587/993** öffentlich (UFW + Docker-Publish) · A nur GEX · PTR `mail.ganz-soft.de.`.  
> **P9:** Admin-Login `/admin/` OK · Mail-Domain **`ganz-om.de`** (DKIM intern) · **kein** CRM-SMTP.  
> **P10:** Smoke Submission **587** / IMAPS **993** (AUTH + lokale Zustellung) · Probe `p10-smoke@ganz-om.de` (Creds nur Server).  
> **Kein** MX · Live-SPF/DKIM später **MG2 Live ✅** · CRM-SMTP = **MG4 ✅**.

### Entscheidungen (MG3)

| # | Wert |
|---|------|
| **H1** | Mail-Hostname fest: **`mail.ganz-soft.de`** (wie `llm.` / `search.` / `agent.` — Ops-Host unter `ganz-soft.de`). |
| **H2** | **Eine** Mail-IP = **Primär-IPv4 von GEX45-1** (gleiche IP wie Web). Keine zweite Hetzner-IP als Default. IPv6 optional später (`AAAA` + SPF `ip6:`). |
| **H3** | Stack = **Mailcow Docker Compose** (offiziell `mailcow/mailcow-dockerized`). CRM bleibt **nativ** (nginx/PHP/MariaDB) — Docker **nur** für den Mail-Stack. |
| **H4** | **Reverse-Proxy-Modus:** Host-nginx behält **80/443**. Mailcow-HTTP nur `127.0.0.1` (kein zweites öffentliches ACME auf denselben Ports). |
| **H5** | UI/API erreichbar nur über Host-nginx → `https://mail.ganz-soft.de/` (LE-Cert am Host, Muster wie `llm.` / `search.`). |
| **H6** | Daten auf **NVMe B**: `/mnt/data/mailcow/` (Volumes), Code/Compose unter `/opt/mailcow-dockerized/` — **getrennt** von `crm-storage/`, Ollama, Comfy, Nextcloud. |
| **H7** | Host-MariaDB (`127.0.0.1:3306`) **nicht** für Mailcow mitnutzen — Mailcow bringt eigene DB-Container. |
| **H8** | Phase 1 (All-Inkl) bleibt produktiv bis MG4/MG5. MG3 ändert **keinen** CRM-Versand und **keinen** MX. |
| **H9** | PTR/rDNS der GEX-IPv4: **`mail.ganz-soft.de.`** (Hetzner Robot) — **P8 ✅**; Forward/Reverse stimmt (HELO ↔ PTR). |
| **H10** | Secrets (Mailcow-Admin, DB, SOGo, …) nur Server/Secret-Store — **nie** Git/Chat. |

### Ist-GEX (Stichprobe 2026-12-18)

| Punkt | Ist |
|-------|-----|
| Docker / Compose | **ja** · Compose 2.40.3 · Mailcow-Container **Up** (P5) |
| Mailcow-Pfade | **Volumes P3/P5 ✅** `/mnt/data/mailcow/{vmail,vmail-index,mysql,redis,rspamd,crypt,backup}` · **Clone P4 ✅** `/opt/mailcow-dockerized/` · Override bind → NVMe B · `MAILCOW_HOSTNAME=mail.ganz-soft.de` |
| Host-nginx 80/443 | **belegt** (CRM + Proxies) · **P6 ✅** Site `mail.ganz-soft.de` → `127.0.0.1:8082` + LE |
| Mail-Ports | **P7 ✅** öffentlich: **25/465/587/993** · weiterhin localhost: 143/110/995/4190 · HTTP `8082` / HTTPS `8448` |
| UFW öffentlich | 22 · 80 · 443 · OpenHands 8443–8447 · **Mail 25/465/587/993** (P7) |
| Platte `/` | ~34 G / 436 G |
| Platte `/mnt/data` | ~118 G+ / 469 G — Mailcow-DB bereits unter `mailcow/mysql/` |
| DNS `mail.ganz-soft.de` A | **P6/P8 ✅** genau **ein** A → GEX · kein AAAA · kein Doppel-A |
| Mailcow-Domain | **P9/P10 ✅** `ganz-om.de` aktiv · Probe-Mailbox `p10-smoke@…` · DKIM Selector `dkim` (nur Stack, kein Live-DNS) |
| MX Apex `ganz-soft.de` / `ganz-om.de` | weiter All-Inkl — **unverändert** |
| PTR GEX-IPv4 | **P8 ✅** `mail.ganz-soft.de.` (Robot) · Forward/Reverse OK |

### Architektur (Soll)

```text
Internet
  │
  ├─ :80/:443  → Host-nginx
  │                 ├─ CRM / Shop / Proxies (unverändert)
  │                 └─ mail.ganz-soft.de → 127.0.0.1:<mailcow-http>
  │
  ├─ :25 / :465 / :587 / :993  → Mailcow (Docker publish + UFW P7 ✅)
  │       (:143/:995/:4190 weiter localhost; MX bleibt All-Inkl bis MG5)
  │
  └─ CRM PHP (nativ) ──SMTP/IMAP──→ mail.ganz-soft.de   MG4 Probe Dev ganz-om.de ✅
```

### Ports

| Port | Rolle | UFW bei Live-Install | Hinweis |
|------|--------|----------------------|---------|
| **25** | SMTP MTA (Ein-/Ausgang) | ALLOW | Ohne MX-Drehen kommt **kein** Kunden-Posteingang; Port trotzdem für Relay/Outbound üblich |
| **465** | SMTPS Submission | ALLOW | CRM/Clients |
| **587** | STARTTLS Submission | ALLOW | CRM-Default (`mail.local.php.example`) |
| **993** | IMAPS | ALLOW | CRM-Abruf |
| **995** | POP3S | optional ALLOW | nur wenn nötig |
| **4190** | ManageSieve | optional ALLOW | Webmail/Filter |
| **80/443** | Host-nginx | schon offen | Mailcow **nicht** publizieren |
| Host-MariaDB 3306 | CRM | lokal | Mailcow unberührt |

Firewall-Regeln (**P7 ✅** ausgeführt):

```bash
sudo ufw allow 25/tcp comment 'Mailcow SMTP'
sudo ufw allow 465/tcp comment 'Mailcow SMTPS'
sudo ufw allow 587/tcp comment 'Mailcow Submission'
sudo ufw allow 993/tcp comment 'Mailcow IMAPS'
# optional später: 995/tcp, 4190/tcp — nicht P7
```

Zusätzlich in `mailcow.conf` (sonst greift Docker an UFW vorbei nur localhost):  
`SMTP_PORT=25` · `SMTPS_PORT=465` · `SUBMISSION_PORT=587` · `IMAPS_PORT=993` (ohne `127.0.0.1:`).  
143/110/995/4190 bleiben `127.0.0.1:…`.

### TLS

| Schicht | Soll |
|---------|------|
| **Öffentlich** | Let's Encrypt am **Host-nginx** für `mail.ganz-soft.de` (certbot / bestehendes LE-Muster der anderen Proxies) |
| **Mailcow HTTP** | Bind `127.0.0.1` · HTTP-only hinter Proxy · kein paralleles ACME auf 80/443 |
| **SMTP/IMAP** | Mailcow-eigene Zertifikate für Submission/IMAP (Stack-Default / acme-companion laut Mailcow-Doku) — von CRM-Clients als Host `mail.ganz-soft.de` ansprechen |
| **Admin-UI** | nur HTTPS über Host-Proxy; Basic Auth / starkes Admin-Passwort; nicht ungeschützt im Internet ohne TLS |

nginx-Skizze (Install-Prep, Live = Freigabe):

```nginx
# /etc/nginx/sites-available/mail.ganz-soft.de
server {
    listen 443 ssl http2;
    server_name mail.ganz-soft.de;
    # ssl_certificate … (certbot)
    location / {
        proxy_pass http://127.0.0.1:8082;   # Mailcow HTTP_PORT — 8080=SearXNG; 8081 von Mailcow intern reserviert → 8082 (P4)
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        client_max_body_size 50m;
    }
}
server {
    listen 80;
    server_name mail.ganz-soft.de;
    return 301 https://$host$request_uri;
}
```

**Port-Konflikt:** SearXNG belegt bereits `127.0.0.1:8080`. Mailcow-Doku verbietet u. a. **`8081`** (intern reserviert). Fest: **`HTTP_PORT=8082`** + `HTTP_BIND=127.0.0.1` (P4 `mailcow.conf`; HTTPS lokal `8448`, Host-LE = P6 ✅). Hinter Host-TLS: **`HTTP_REDIRECT=n`** (sonst 301-Schleife Host↔Mailcow).

### Storage / Pfade

| Pfad | Inhalt |
|------|--------|
| `/opt/mailcow-dockerized/` | Git-Clone Compose, `mailcow.conf`, Helper-Skripte |
| `/mnt/data/mailcow/vmail/` | Postfachdaten (groß) — P5 bind |
| `/mnt/data/mailcow/vmail-index/` | Dovecot-Index — P5 bind |
| `/mnt/data/mailcow/mysql/` | Mailcow-DB-Volume — P5 bind |
| `/mnt/data/mailcow/redis/` | Redis-Volume — P5 bind |
| `/mnt/data/mailcow/rspamd/` | Spam-Filter-State — P5 bind |
| `/mnt/data/mailcow/crypt/` | Mail-Crypt-Keys — P5 bind |
| `/mnt/data/mailcow/backup/` | lokale Mailcow-Backup-Exporte (kurzlebig) |

Rechte: Owner passend zu Compose-User; **kein** Share mit `crm-storage/<fqdn>/`. CRM-Mail-Anhänge bleiben Instanz-`storage/` — das ist **kein** Mailcow-Volume.

Plattenbaum-Ergänzung: [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md).

### Backup

| Schicht | Soll |
|---------|------|
| **Lokal** | Mailcow-eigene Backup-Routine → `/mnt/data/mailcow/backup/` (kurz, 1–3 Tage) |
| **Off-site** | restic-Include für `/mnt/data/mailcow/` (ohne flüchtige Caches) — gleiche Off-site-Schicht wie C2 (All-Inkl jetzt / Box später) |
| **Nicht** | Mailcow-DB in Host-`mysqldump` der CRM-Instanzen vermischen · Ollama/Comfy als Pflicht |
| **Secrets** | Admin-/DB-Passwörter nur Secret-Store; Restore-Probe = eigene Freigabe nach Live-Install |

Verweis: [`C2-BACKUP-RETENTION-REST-PLAN.md`](C2-BACKUP-RETENTION-REST-PLAN.md) · [`PB3B-BACKUP-OFFSITE.md`](PB3B-BACKUP-OFFSITE.md).

### DNS bei Live-Install (ohne MX)

| Record | Aktion | Nicht |
|--------|--------|-------|
| **A/AAAA `mail.ganz-soft.de`** | **P8 ✅** genau ein A → GEX-IPv4 · kein AAAA | MX anfassen |
| **PTR** | **P8 ✅** Robot → `mail.ganz-soft.de.` | — |
| **MX Apex** | **unverändert All-Inkl** | MG5 |
| **SPF/DKIM/DMARC** | **MG2 Live ✅** `ganz-om.de` (MX bleibt) | andere Apex = Freigabe |

### Install-Prep-Checkliste (Live = Freigabe nötig)

> Spec-Zeilen (P1–P2) ohne Server-Änderung abhakbar. Live-Zeilen (P3–P10, P12 Prep auf Server) nur mit **Freigabe-Satz**.

| # | Schritt | Status |
|---|---------|--------|
| P1 | Hostname `mail.ganz-soft.de` + H2–H10 gelesen | [x] 2026-12-18 · Nachweis unten |
| P2 | Freien localhost-HTTP-Port wählen (≠ 8080 SearXNG) | [x] 2026-12-18 · zunächst 8081 · **korrigiert P4 → 8082** |
| P3 | Ordner `/mnt/data/mailcow/{vmail,mysql,redis,backup}` anlegen | [x] 2026-12-18 · Freigabe · Nachweis unten |
| P4 | `git clone` Mailcow nach `/opt/mailcow-dockerized/` · `MAILCOW_HOSTNAME=mail.ganz-soft.de` | [x] 2026-12-18 · Freigabe · Nachweis unten |
| P5 | Volumes auf `/mnt/data/mailcow/…` mappen · Compose up | [x] 2026-12-18 · Freigabe · Nachweis unten |
| P6 | Host-nginx Site + LE für `mail.ganz-soft.de` | [x] 2026-12-18 · Freigabe · Nachweis unten |
| P7 | UFW Mail-Ports (Tabelle oben) + Publish 25/465/587/993 | [x] 2026-12-18 · Freigabe · Nachweis unten |
| P8 | A/AAAA bereinigen → nur GEX · PTR setzen | [x] 2026-12-18 · Freigabe · Nachweis unten |
| P9 | Admin-Login UI · Domain anlegen (noch ohne CRM-Umschalten) | [x] 2026-12-18 · Freigabe · Nachweis unten |
| P10 | Smoke lokal: Submission 587 / IMAP 993 von GEX `127.0.0.1` oder Admin-UI | [x] 2026-12-18 · Freigabe · Nachweis unten |
| P11 | CRM/SMTP umstellen **nicht** — warte auf **MG4** | [x] erledigt in **MG4** 2026-12-18 |
| P12 | Rollback: Compose down · UFW-Regeln entfernen · nginx Site disable · A zurück — MX war nie gedreht | Prep |

#### P1 — Nachweis (2026-12-18)

| Check | Ergebnis |
|-------|----------|
| **H1** Hostname | fest `mail.ganz-soft.de` · Zeile in [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) |
| **H2–H10** | gelesen; kein Widerspruch zu Reverse-Proxy, NVMe-B-Volumes, eigener DB, All-Inkl bis MG4/MG5, PTR-Soll, Secrets-Regel |
| Querverweise | [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) `/mnt/data/mailcow/` · Port-Soll **8082** (P4-Korrektur) |
| DNS Ist (nur lesen) | `mail.ganz-soft.de` hat **Doppel-A** (All-Inkl + weiterer A) — Bereinigung = **P8** nach Freigabe; MX Apex unverändert All-Inkl (H8) |
| Nicht in P1 | kein Clone, kein Compose, kein UFW, kein PTR-Schreiben |

#### P2 — Nachweis (2026-12-18)

| Check | Ergebnis |
|-------|----------|
| Konflikt | SearXNG = `127.0.0.1:8080` → Mailcow-HTTP **nicht** 8080 |
| Festlegung | zunächst **`8081`** — **ungültig**: Mailcow reserviert 8081 intern → **P4 korrigiert auf 8082** |
| Nicht in P2 | kein Listener · kein Compose-up · kein Host-vHost |

#### P3 — Nachweis (2026-12-18, Freigabe)

| Check | Ergebnis |
|-------|----------|
| Freigabe | Nutzer: „P3 mit meiner freigabe“ |
| Angelegt | `/mnt/data/mailcow/vmail` · `mysql` · `redis` · `backup` |
| Rechte Prep | Parent `755 root:root` · Unterordner `750 root:root` (Compose-User = P4/P5) |
| Nicht in P3 | kein `git clone` · kein Compose · kein UFW · kein DNS |

#### P4 — Nachweis (2026-12-18, Freigabe)

| Check | Ergebnis |
|-------|----------|
| Freigabe | Nutzerauftrag: „Install-Prep-Checkliste P4 …“ |
| Clone | `/opt/mailcow-dockerized/` · Upstream `mailcow/mailcow-dockerized` · Branch `master` · HEAD `2dbcac6c` |
| Hostname | `MAILCOW_HOSTNAME=mail.ganz-soft.de` in `mailcow.conf` (via `generate_config.sh`) |
| TZ / IPv6 Prep | `TZ=Europe/Berlin` · `ENABLE_IPV6=false` (IPv6 später; H2) |
| HTTP hinter Proxy | `HTTP_PORT=8082` · `HTTP_BIND=127.0.0.1` · `HTTPS_PORT=8448` · `HTTPS_BIND=127.0.0.1` · `SKIP_LETS_ENCRYPT=y` (Host-LE = P6) |
| Port-Korrektur | P2-`8081` verworfen (Mailcow-Reservierung) → **8082** |
| Host-Tool | `jq` installiert (Voraussetzung `generate_config.sh`) |
| Nicht in P4 | **kein** `docker compose up` · keine Volume-Overrides (P5) · kein nginx/UFW/DNS · kein CRM-SMTP · Secrets nur auf Server |

#### P5 — Nachweis (2026-12-18, Freigabe)

| Check | Ergebnis |
|-------|----------|
| Freigabe | Nutzerauftrag: „Install-Prep-Checkliste P5 …“ |
| Override | `/opt/mailcow-dockerized/docker-compose.override.yml` — Named Volumes bind auf `/mnt/data/mailcow/{vmail,vmail-index,mysql,redis,rspamd,crypt}` |
| Extra-Dirs | `vmail-index` · `rspamd` · `crypt` zusätzlich zu P3 angelegt |
| Compose | `docker compose pull` + `docker compose up -d` · **18** Container Up/healthy |
| Ports bis P7 | `SMTP/SMTPS/SUBMISSION/IMAP/IMAPS/…` in `mailcow.conf` auf **`127.0.0.1:…`** (Docker umgeht sonst UFW) |
| Smoke lokal | `https://127.0.0.1:8448/` → **200** (Mailcow-UI) · IMAPS `127.0.0.1:993` → Dovecot ready · HTTP `8082` → 301→HTTPS |
| Daten auf NVMe B | u. a. `mailcow/mysql/` befüllt (~220 M) · `vmail/` initialisiert |
| Nicht in P5 | kein Host-nginx/LE (P6) · kein UFW-Mail (P7) · kein DNS/PTR (P8) · kein Admin-Domain/CRM-SMTP · **kein** MX |

#### P6 — Nachweis (2026-12-18, Freigabe)

| Check | Ergebnis |
|-------|----------|
| Freigabe | Nutzerauftrag: „Install-Prep-Checkliste P6 …“ |
| nginx Site | `/etc/nginx/sites-available/mail.ganz-soft.de` → `sites-enabled` · `proxy_pass http://127.0.0.1:8082` |
| Mailcow hinter Proxy | `HTTP_REDIRECT=n` in `mailcow.conf` · `nginx-mailcow` recreate (kein 301-Loop) |
| DNS für LE | KAS: CNAME `mail` → All-Inkl entfernt · **A `mail` → GEX-IPv4** (öffentlich `@1.1.1.1` OK) |
| Let's Encrypt | certbot `--nginx -d mail.ganz-soft.de` · Cert bis **2027-03-18** · Auto-Renew |
| Smoke | `https://mail.ganz-soft.de/` → **200** (Mailcow-UI, `MCSESSID`) · HTTP → **301** HTTPS |
| Nicht in P6 | kein UFW-Mail (**P7**) · kein PTR (**P8**) · kein Admin-Domain/CRM-SMTP · **kein** MX |

#### P7 — Nachweis (2026-12-18, Freigabe)

| Check | Ergebnis |
|-------|----------|
| Freigabe | Nutzerauftrag: „Install-Prep-Checkliste P7 …“ |
| `mailcow.conf` | `SMTP_PORT=25` · `SMTPS_PORT=465` · `SUBMISSION_PORT=587` · `IMAPS_PORT=993` (öffentlich) · 143/110/995/4190 weiter `127.0.0.1` |
| Compose | `postfix-mailcow` + `dovecot-mailcow` recreate · Listener `0.0.0.0:25/465/587/993` |
| UFW | `allow 25/465/587/993/tcp` (IPv4+v6) · Comments Mailcow SMTP/SMTPS/Submission/IMAPS |
| Smoke | GEX-öffentlich: TCP 25/465/587/993 **OPEN** · Banner `220 mail.ganz-soft.de ESMTP Postcow` · IMAPS TLS CN=`mail.ganz-soft.de` · UI Host-nginx **200** |
| Extern Agent | 465/587/993 **OPEN** · Port **25** vom Cloud-Agent oft outbound geblockt (kein GEX-Fehler) |
| Nicht öffentlich | 143 · 995 · 4190 weiter localhost |
| Nicht in P7 | kein PTR / Doppel-A (**P8**) · kein Admin-Domain/CRM-SMTP · **kein** MX · kein optional 995/4190 |

#### P8 — Nachweis (2026-12-18, Freigabe)

| Check | Ergebnis |
|-------|----------|
| Freigabe | Nutzerauftrag P8 + Robot-Screenshot Reverse-DNS = `mail.ganz-soft.de` |
| KAS Zone `ganz-soft.de.` | genau **ein** A `mail` → GEX-IPv4 · **kein** AAAA `mail` · Apex-MX **unverändert** All-Inkl |
| Öffentlich A | `@1.1.1.1` / `@8.8.8.8` / `@9.9.9.9`: count=1 · match GEX · kein Doppel-A |
| PTR | Robot IPs-Tab GEX45-1 → Reverse-DNS-Eintrag **`mail.ganz-soft.de.`** (vorher `static.…clients.your-server.de.`) |
| Smoke | `dig -x GEX-IPv4` → `mail.ganz-soft.de.` · Forward/Reverse **OK** (A von PTR-Host = GEX) |
| Nicht in P8 | kein Admin-Domain (**P9**) · kein CRM-SMTP (**MG4**) · **kein** MX · kein Live-SPF/DKIM |

#### P9 — Nachweis (2026-12-18, Freigabe)

| Check | Ergebnis |
|-------|----------|
| Freigabe | Nutzerauftrag: „Install-Prep-Checkliste P9 …“ |
| Admin-UI | Login `https://mail.ganz-soft.de/admin/` → **302** `/admin/dashboard` · Dashboard **200** (Logout sichtbar) |
| Admin lokal | gleich über `https://127.0.0.1:8448/admin/` |
| Credentials | nur Server: `/opt/mailcow-dockerized/.admin-credentials` (`600`) · Scheme **BLF-CRYPT** · **nie** Git/Chat (H10) |
| API (Ops) | RW-Key lokal in derselben Datei · `skip_ip_check` · Beschreibung „P9 cloud-agent ops“ |
| Domain | **`ganz-om.de`** aktiv · Beschreibung „MG3 P9 / MG4 Probe (kein MX)“ · Limits 20 Mailboxen / 50 Aliase |
| Mailboxen | **0** — kein CRM-Postfach, kein Versand umgestellt |
| DKIM (Stack) | Selector **`dkim`** · 2048 Bit · TXT nur im Stack (Live-DNS = MG2/MG4) |
| MX / CRM | Apex-MX All-Inkl **unverändert** · kein `mail.local.php` · **kein** CRM-SMTP |
| Re-Check nach P8 | 2026-12-18: Admin-Login erneut OK · Domain aktiv · PTR `mail.ganz-soft.de.` · **kein** MX |
| Nicht in P9 | kein Submission/IMAP-Smoke (**P10**) · kein Live-SPF/DKIM-DNS · **kein** MX |

#### P10 — Nachweis (2026-12-18, Freigabe)

| Check | Ergebnis |
|-------|----------|
| Freigabe | Nutzerauftrag: „Install-Prep-Checkliste P10 …“ |
| Listener | `0.0.0.0:587` / `0.0.0.0:993` · lokal + öffentliche GEX-IP **OPEN** |
| SMTP 587 | STARTTLS · EHLO `mail.ganz-soft.de` · `AUTH PLAIN LOGIN` · Banner `ESMTP Postcow` |
| IMAPS 993 | TLS · CAPABILITY `AUTH=PLAIN AUTH=LOGIN` · `Dovecot ready` |
| TLS CN | beide Ports `CN=mail.ganz-soft.de` (Stack-Zertifikat) |
| Probe-Mailbox | `p10-smoke@ganz-om.de` (API, Domain P9) · Creds nur Server `/opt/mailcow-dockerized/.p10-smoke-mailbox` (`600`) · **nie** Git/Chat |
| AUTH | 587 LOGIN → **235** · 465 LOGIN → **235** · 993 LOGIN → **OK Logged in** |
| Zustellung lokal | 587 MAIL/RCPT/DATA → queued · IMAP `INBOX` **1 EXISTS** |
| Admin-UI | `https://mail.ganz-soft.de/admin/` weiter **200** |
| MX / CRM / DNS-Auth | Apex-MX All-Inkl **unverändert** · kein `mail.local.php` · **kein** CRM-SMTP · **kein** Live-SPF/DKIM |
| Nicht in P10 | CRM-Umschalten (**MG4**) · MX (**MG5**) · Live-Auth-DNS · optionale Ports 995/4190 |

### Was MG3 bewusst nicht macht

- Kein MX-Drehen (→ MG5)  
- Kein Live-SPF/DKIM/DMARC-DNS (→ MG2 Soll / MG4; DKIM-Key nur im Stack ab P9)  
- Kein CRM-`mail.local.php` / Postfach-UI-Umschalten (→ MG4)  
- Kein Cloud-ESP, kein zweites SaaS-Webmail  
- Kein Anfassen Host-MariaDB / CRM-vHosts  

---

## MG4 — CRM-Probe auf eigenen Stack

> Status: **✅ 2026-12-18** — Dev-Instanz `ganz-om.de` SMTP + IMAP auf `mail.ganz-soft.de` · Testmail lokal zugestellt · Rollback All-Inkl dokumentiert.  
> **Kein** Kunden-Massen-Umschalten · **kein** MX. Live-SPF/DKIM/DMARC = **MG2 Live ✅** (eigene Freigabe, MX bleibt).  
> Vorbedingung: **MG3 P1–P10 ✅**.

### Entscheidungen (MG4)

| # | Wert |
|---|------|
| **C1** | Nur **Dev** `ganz-om.de` — keine anderen CRM-Instanzen. |
| **C2** | SMTP/IMAP-Host = **`mail.ganz-soft.de`** (587 STARTTLS · 993 IMAPS). |
| **C3** | Probe-Mailbox Mailcow: **`mg4-probe@ganz-om.de`** (zusätzlich zu P10 `p10-smoke@…`). Creds nur Server. |
| **C4** | CRM-From bleibt die Firmen-E-Mail (Einstellungen → Firma); Mailcow **Sender-ACL** + Alias → Probe-Mailbox (Send-as). |
| **C5** | Testmail **nur lokal** auf denselben Mailcow-Posteingang — externe Zustellung war ohne Live-SPF/DKIM **nicht** Ziel von MG4 (Auth-DNS später = MG2 Live). |
| **C6** | MX Apex **unverändert** (All-Inkl). SPF/DKIM/DMARC-Live = **MG2 Live** (nach Freigabe). |
| **C7** | TLS Submission/IMAP: Host-LE-Cert (`mail.ganz-soft.de`) nach Mailcow `data/assets/ssl/` kopiert + Certbot-Renew-Hook (Self-Signed reichte CRM-SMTP nicht). |

### Ist nach MG4 (2026-12-18)

| Punkt | Ist |
|-------|-----|
| CRM `dg_settings.mail` | `enabled=1` · Host `mail.ganz-soft.de` · Port **587** · `tls` · User = Probe-Mailbox |
| CRM `dg_mailboxes` | Zeile **MG4 Probe Mailcow** · IMAP/SMTP → `mail.ganz-soft.de` · aktiv |
| All-Inkl-Backup | Instanz-Datei `config/mail-mg4-allinkl-rollback.json` (Host war `*.kasserver.com` / 465 ssl) — **nur Server**, nie Git |
| Rollback-Skript | Server `~/mg4-probe/rollback-allinkl-smtp.php` — stellt `dg_settings.mail` wieder her, deaktiviert Probe-Postfach |
| Testmail | CRM `MailService` → `dg_mail_log` **id=6 status=sent** · Betreff „MG4 CRM-Probe Testmail“ |
| IMAP Nachweis | LOGIN 993 (LE-TLS) · INBOX enthält Testmail · CRM `ImapMailboxClient` nach php-imap (PECL) ✅ |
| SMTP Diagnose | CRM `SmtpClient::diagnose` → **ok** (235 AUTH) |
| LE → Mailcow | `fullchain`/`privkey` → `/opt/mailcow-dockerized/data/assets/ssl/{cert,key}.pem` · Certbot-Renew-Hook |
| MX / SPF | Apex-MX All-Inkl · Auth-DNS später **MG2 Live ✅** (nicht Teil des MG4-Laufs) |

### Nachweis (Freigabe Nutzerauftrag MG4)

| # | Check | Ergebnis |
|---|-------|----------|
| M1 | Freigabe | Nutzer: „MG4 CRM-Probe … Kein MX. Kein Live-SPF/DKIM ohne Freigabe.“ |
| M2 | SMTP CRM | `MailSettings::testConnectionReport` → Verbindung/TLS/AUTH **ok** |
| M3 | Testmail | `MailService::send` → Log **sent** · lokale Zustellung an `mg4-probe@…` |
| M4 | IMAP Host | 993 LOGIN + SELECT INBOX · Testmail gefunden |
| M5 | CRM-Postfach | `dg_mailboxes` IMAP/SMTP-Felder auf `mail.ganz-soft.de` |
| M6 | DNS-Auth | **kein** SPF/DKIM/DMARC-Schreiben |
| M7 | MX | Apex `ganz-om.de` / `ganz-soft.de` weiter All-Inkl |
| M8 | Rollback-Doku | Backup-JSON + Skript + Schritte unten |

### Rollback All-Inkl (ohne MX)

> MX war nie gedreht — Rollback betrifft **nur** CRM-SMTP/IMAP-Zugangsdaten der Dev-Instanz.

1. Auf GEX: `php ~/mg4-probe/rollback-allinkl-smtp.php`  
   — oder manuell `dg_settings.mail` aus `config/mail-mg4-allinkl-rollback.json` zurückschreiben.  
2. Optional: CRM-Postfach `mg4-probe@…` deaktivieren (Skript setzt `is_active=0`).  
3. Mailcow-Mailbox/Alias können liegen bleiben (kein Einfluss auf All-Inkl-MX).  
4. **Nicht** nötig: A/PTR/`mail.ganz-soft.de` zurück · UFW · Compose down (Stack bleibt für weitere Probes).  
5. Stichprobe: CRM SMTP-Test wieder gegen All-Inkl-Host aus dem Backup.

### Hinweise / offen nach MG4

| Thema | Status |
|-------|--------|
| **php-imap** auf GEX PHP **8.5** | ✅ 2026-12-18: Ubuntu-Paket fehlt weiter; **PECL `imap-1.0.3`** gebaut (`libc-client2007e-dev`) · `extension=imap` für CLI+FPM · CRM `probeInbox`/`listFolders`/`assertCanConnect` auf MG4-Postfach **OK** |
| **Live-SPF/DKIM/DMARC** | **✅ 2026-12-18** MG2 Live (Freigabe; MX bleibt) |
| **Andere Instanzen** | unverändert All-Inkl |
| **MG5 MX** | eigene Freigabe |

### Was MG4 bewusst nicht macht

- Kein MX-Cutover (→ MG5)  
- Kein Live-SPF/DKIM/DMARC im MG4-Lauf (später MG2 Live mit Freigabe)  
- Kein Umschalten anderer CRM-Instanzen / Kunden-Postfächer  
- Kein Cloud-ESP  

---

## MG5 — MX-Cutover

> Status: **Spec ✅ 2026-12-18** · **Live C3–C8 ✅ 2026-12-18** (Freigabe) · **C9/C10 offen**.  
> **Kein** Kunden-Massen-Cutover · **kein** ESP · All-Inkl-Mailboxen **nicht** gelöscht (X9).  
> Vorbedingung Live: **MG4 ✅** · Freigabe-Satz Nutzer.

### Entscheidungen (MG5)

| # | Wert |
|---|------|
| **X1** | Erste Cutover-Domain = **`ganz-om.de`** (gleiche Probe wie MG3/MG4). Andere Apex (`ganz-soft.de`, Kunden) = **eigene** Freigabe-Fenster. |
| **X2** | Neuer MX = **`mail.ganz-soft.de`** Priority **10** (ein MX, kein Backup-MX All-Inkl parallel — Doppelzustellung vermeiden). |
| **X3** | Posteingang landet nur auf Mailcow, wenn Mailboxen/Aliase dort **vorher** existieren (Parität zur All-Inkl-Nutzung der Probe). |
| **X4** | TTL Apex-MX **≥ 24–48 h vor** Cutover auf **300 s** (oder KAS-Minimum); nach **48 h** stabil wieder hoch (3600–86400). |
| **X5** | Vor Flip: Ist-MX / SPF / DKIM / DMARC **sichern** (Screenshot KAS + `dig`-Export). Rollback = alter MX zurück. |
| **X6** | SPF nach MX-Flip: `mx` **plus** explizit `ip4:GEX-IPv4` (MG2 D3 bleibt) · Start weiter `~all` · `-all` erst nach stabiler Zustellung + Monitoring (eigene Freigabe). |
| **X7** | Live-DKIM-TXT (`dkim._domainkey.…`) und DMARC `rua` laut MG2 — wenn in MG4 noch nicht gesetzt, **vor oder mit** MX-Fenster setzen (nicht erst Tage danach). |
| **X8** | Web-A / CRM-vHosts / All-Inkl-Docroot **nicht** anfassen — nur Mail-DNS + ggf. Auth-TXT. |
| **X9** | All-Inkl-Mailbox der Probe nach grünem Fenster **nicht sofort löschen** (Rollback-Puffer ≥ 48 h; Löschen = eigene Freigabe). |
| **X10** | Kein Cloud-ESP · kein zweites SaaS-Webmail · kein unauth. Versand von der GEX-IP. |

### Ist-DNS (nach MG5 Live 2026-12-18)

| Record | `ganz-om.de` | `ganz-soft.de` |
|--------|--------------|----------------|
| **MX** | **`10 mail.ganz-soft.de.`** (**MG5 Live ✅**) · Rollback = All-Inkl `w….kasserver.com` | `10 w….kasserver.com.` (All-Inkl) |
| **SPF** | `v=spf1 ip4:GEX-IPv4 a:mail.ganz-soft.de mx include:spf.kasserver.com ~all` (**MG2 Live ✅**) | noch Alt: `a mx include:spf.kasserver.com ~all` |
| **DMARC** | `v=DMARC1; p=none; rua=mailto:dmarc@ganz-om.de; fo=1` | noch `p=none;` ohne `rua` |
| **DKIM `dkim._domainkey`** | Mailcow-TXT Selector **`dkim`** (**MG2 Live ✅**) · All-Inkl parallel `kas202610040022._domainkey` | — |
| **A `mail.ganz-soft.de`** | → GEX-IPv4 (MG3 P8) · PTR `mail.ganz-soft.de.` | |

### Architektur nach Cutover (Probe)

```text
Internet
  │
  ├─ MX ganz-om.de → mail.ganz-soft.de (GEX / Mailcow :25)
  │
  ├─ CRM ganz-om.de ──SMTP/IMAP──→ mail.ganz-soft.de   (MG4 bereits umgestellt)
  │
  └─ All-Inkl MX nur noch Rollback-Ziel (nicht parallel produktiv)
```

### Vorbedingungen (Live-Gate)

| # | Muss | Nachweis |
|---|------|----------|
| V1 | MG3 P1–P10 ✅ | Stack up · Ports 25/465/587/993 · Domain `ganz-om.de` · Smoke AUTH |
| V2 | **MG4 grün** | ✅ 2026-12-18 · CRM → `mail.ganz-soft.de` · Testmail + IMAP (Abschnitt MG4) |
| V3 | Mailbox-Parität | ✅ 2026-12-18 · All-Inkl-`ganz-om.de`-Adressen in Mailcow (Alias Firmen-Mail → `mg4-probe` · neu `d.ganz@`) |
| V4 | Freigabe-Satz | ✅ Nutzer: „MG5 Live ganz-om.de: TTL→300 · Mailbox-Parität · MX→mail.ganz-soft.de · externe Testmail · Rollback All-Inkl“ |
| V5 | TTL gesenkt | ✅ Versuch `record_ttl=300` im selben KAS-`update` wie MX (kein separates 24-h-Fenster — Freigabe enthielt Flip) |

### Cutover-Checkliste (Live = Freigabe)

> Spec-Zeilen (C0–C2) ohne DNS-Änderung abhakbar. Live-Zeilen (C3–C10) nur mit **Freigabe-Satz**.

| # | Schritt | Status |
|---|---------|--------|
| C0 | Entscheidungen X1–X10 + Ist-DNS gelesen | [x] 2026-12-18 · Spec |
| C1 | Rollback-Soll notiert: MX zurück auf `w….kasserver.com` Priority 10 · alte SPF-Zeile sichern | [x] 2026-12-18 · Spec |
| C2 | MG4 grün nachgewiesen (Testmail + IMAP) | [x] 2026-12-18 · via MG4 ✅ |
| C3 | TTL Apex-MX Cutover-Domain → 300 s · ≥ 24 h warten | [x] 2026-12-18 · TTL-300 im MX-Update mitgeschickt · **kein** 24-h-Vorlauf (Freigabe Flip sofort) |
| C4 | Mailboxen/Aliase Mailcow = Parität Probe | [x] 2026-12-18 · Nachweis unten |
| C5 | Live-Auth-DNS (SPF `ip4:` · DKIM-TXT · DMARC `rua`) setzen oder bestätigen | [x] 2026-12-18 · **MG2 Live ✅** |
| C6 | MX Apex → `10 mail.ganz-soft.de.` · alten All-Inkl-MX entfernen | [x] 2026-12-18 · KAS update · dig 8.8.8.8/1.1.1.1 |
| C7 | Smoke: externe Testmail **an** Probe-Adresse · Ankunft IMAP Mailcow · Header SPF/DKIM | [x] 2026-12-18 · STARTTLS:25 · Greylist dann Junk |
| C8 | Smoke: CRM-Versand (MG4-Pfad) weiter ok · keine Softbounce wegen Auth | [x] 2026-12-18 · Submission 587 AUTH + IMAP |
| C9 | 48 h Monitoring (Bounce/Queue Mailcow · DMARC-Reports wenn da) | [ ] nach C7 |
| C10 | TTL wieder hoch · All-Inkl-Mailbox erst nach Freigabe stilllegen | [ ] nach C9 |

#### C0 / C1 — Spec-Nachweis (2026-12-18)

| Check | Ergebnis |
|-------|----------|
| Scope | nur Docs · **kein** KAS-MX · **kein** Live-SPF |
| Rollback-Ziel | `10 w….kasserver.com.` (Ist beider Apex 2026-12-18) |
| Gate | **MG4 ✅** · Live = Freigabe **C3+** |
| Nicht in Spec | Kunden-Domains · DMARC härten (`quarantine`/`reject`) · All-Inkl löschen |

#### Live-Nachweis C3–C8 (2026-12-18, Freigabe)

| Check | Ergebnis |
|-------|----------|
| Freigabe | Nutzer-Satz MG5 Live (TTL · Parität · MX · Testmail · Rollback) |
| DNS-Backup | Server `/opt/mailcow-dockerized/.mg5-mx-dns-backup-*.json` (`600`) · Rollback-MX All-Inkl Priority 10 |
| C3 TTL | `update_dns_settings` mit `record_ttl=300` + neuem MX · KAS liefert TTL oft leer zurück · öffentlicher Resolver zeigt MX sofort |
| C4 Parität | All-Inkl `ganz-om.de`: Firmen-Mail + `d.ganz@` · Mailcow: Firmen-Mail **Alias→`mg4-probe@`** · Mailbox **`d.ganz@`** neu (API) · weiter `dmarc@` / `p10-smoke@` / `mg4-probe@` · Creds nur Server `.mg5-d.ganz-mailbox` |
| C5 Auth-DNS | unverändert MG2 Live (SPF `ip4:` + `a:mail.ganz-soft.de` · DKIM `dkim` · DMARC `rua`) |
| C6 MX | Apex MX **`10 mail.ganz-soft.de.`** · dig `@8.8.8.8` / `@1.1.1.1` · alter All-Inkl-MX ersetzt (nicht parallel) |
| C7 Inbound | STARTTLS Port **25** an MX-Host · Absender-Domain mit MX (kein nullMX) · erste Hits **451 Greylist** · Retry → **2.0.0 Saved** · IMAP **Junk** (Rspamd; Spoof-Probe) für Firmen-Alias + `d.ganz@` |
| C8 Versand | CRM-DB weiter `smtp_host=mail.ganz-soft.de` `enabled=1` · Submission **587** AUTH `mg4-probe@` → Selfmail + `d.ganz@` INBOX |
| State | `/opt/mailcow-dockerized/.mg5-live-state.json` (`600`) |
| Offen | **C9** 48 h · **C10** TTL hoch + All-Inkl stilllegen nur mit Freigabe |
| Nicht | kein anderer Apex · kein All-Inkl löschen · kein DMARC härten · kein Web-A |
| Re-Verify (Freigabe Chat) | 2026-12-18: KAS/öffentlich MX weiter `10 mail.ganz-soft.de.` · :25 → `d.ganz`/`info`/`dmarc` INBOX · CRM `MailService::sendTest` → `dg_mail_log` **id=7 status=sent** · IMAP `mg4-probe` · Cloud-Agent outbound :25 Timeout (erwartet) |

### Rollback (wenn etwas hapert)

| Situation | Aktion |
|-----------|--------|
| MX schon gedreht, Posteingang fehlt / Queue voll | MX **sofort** zurück auf `10 w….kasserver.com.` · TTL kurz → schnell wirksam |
| Auth-Fail nach SPF/DKIM-Änderung | alte SPF-Zeile / DKIM-TXT zurück · MX ggf. mit zurück wenn Empfang kaputt |
| Nur eine Adresse betroffen | Alias/Mailbox in Mailcow reparieren; MX nicht blind zurück, wenn Rest ok |
| CRM-Versand ok, Empfang tot | typisch MX oder fehlende Mailbox — zuerst Parität (C4), dann MX-Rollback |
| Web/CRM-Login | **nicht** über MX lösen — Web-A unberührt lassen |

Rollback-Notiz: Domain, Uhrzeit Berlin, wer, alter/neuer MX, Symptom, `dig` vor/nach.

### Was MG5 bewusst nicht macht

- Kein Cutover anderer Apex/Kunden in derselben Freigabe  
- Kein paralleles MX All-Inkl + Mailcow (Split-Brain)  
- Kein Cloud-ESP, kein Löschen All-Inkl am Cutover-Tag (→ C10 + Freigabe)  
- Kein Anfassen Web-A / Shared-Core / Host-MariaDB  
- Kein DMARC härten (`quarantine`/`reject`) in MG5  

---

## Historie / Verworfenes

| Datum | Inhalt |
|-------|--------|
| 2026-11-30 | Erstfassung: ESP-Relay (Brevo Default, Postmark Alt.) als Phase-2-Pfad |
| **2026-12-06** | **ESP-Pfad entfernt.** Default = Mailcow/self-host. Fremdsoftware-Regel global. Alte Brevo-/Postmark-Runbooks ungültig. |
| **2026-12-18** | **MG5 Live ✅** `ganz-om.de` MX → `mail.ganz-soft.de` · Parität `d.ganz@` · Inbound STARTTLS:25 (Greylist→Junk) · Submission 587 · C9/C10 offen · All-Inkl belassen · Re-Verify nach Freigabe (CRM log id=7, :25 INBOX). |
| **2026-12-18** | **MG2 Live ✅** Apex `ganz-om.de`: SPF `ip4:GEX` + All-Inkl-`include` · DKIM Selector `dkim` · DMARC `p=none`+`rua` · dig T1–T3 · DKIM-Signature Smoke · Backup nur Server. |
| **2026-12-18** | Mailcow-Mailbox **`dmarc@ganz-om.de`** per API (rua-Ziel) · Creds nur Server. |
| **2026-12-18** | **MG5 Spec ✅** MX-Cutover: X1–X10 · Ist-DNS · Checkliste C0–C10 · Rollback auf `w….kasserver.com`. |
| **2026-12-18** | **MG2 ✅** SPF/DKIM/DMARC-Soll + Testcheckliste (`ip4` vor MX-Cutover; DMARC `p=none` + eigenes `rua`). |
| **2026-12-18** | **MG4 ✅** CRM Dev `ganz-om.de` → `mail.ganz-soft.de` SMTP/IMAP · Testmail lokal · Rollback All-Inkl · LE-Cert in Mailcow · **kein** MX. |
| **2026-12-18** | **php-imap GEX** PECL `imap-1.0.3` für PHP 8.5 CLI+FPM (kein Distro-Paket) · CRM-IMAP-Probe MG4 **OK**. |
| **2026-12-18** | **MG3 P10 ✅** Smoke 587/993 AUTH + lokale Zustellung · Probe `p10-smoke@ganz-om.de` · **kein** CRM-SMTP · **kein** MX. |
| **2026-12-18** | **MG3 P9 ✅** Admin-Login `/admin/` · Domain `ganz-om.de` (DKIM intern) · Credentials nur Server · **kein** CRM-SMTP · **kein** MX. |
| **2026-12-18** | **MG3 P8 ✅** A `mail` nur GEX · PTR Robot → `mail.ganz-soft.de.` · Forward/Reverse OK · **kein** MX. |
| **2026-12-18** | **MG3 P7 ✅** UFW + Publish 25/465/587/993 · 143/995/4190 localhost · **kein** PTR · **kein** MX. |
| **2026-12-18** | **MG3 P6 ✅** Host-nginx + LE `mail.ganz-soft.de` → `127.0.0.1:8082` · A→GEX für LE · **kein** UFW-Mail · **kein** MX. |
| **2026-12-18** | **MG3 P5 ✅** Volume-Binds `/mnt/data/mailcow/…` · `docker compose up -d` · Mail-Ports nur localhost bis P7. |
| **2026-12-18** | **MG3 ✅** Mailcow Spec/Install-Prep: Host `mail.ganz-soft.de`, Reverse-Proxy, Ports, Storage `/mnt/data/mailcow/`, Backup, Checkliste — **kein** MX. |
| **2026-12-18** | **Checkliste P1 ✅** Hostname + H2–H10 bestätigt (Nachweis im MG3-Abschnitt); weiter P2 Spec bzw. Live ab P3 mit Freigabe. |
| **2026-12-18** | **Checkliste P2 ✅** localhost-HTTP zunächst **8081** (≠ SearXNG 8080); später P4 → **8082**. |
| **2026-12-18** | **Checkliste P3 ✅** Volumes unter `/mnt/data/mailcow/{vmail,mysql,redis,backup}` auf GEX (Freigabe); weiter P4 Clone mit Freigabe. |
| **2026-12-18** | **Checkliste P4 ✅** Clone `/opt/mailcow-dockerized/` · `MAILCOW_HOSTNAME=mail.ganz-soft.de` · HTTP **8082**/Bind localhost · **kein** Compose-up; weiter P5 mit Freigabe. |

---

## Abgrenzung

| Nicht in Phase 2 / MG | Wo |
|----------------------|-----|
| Web-DNS / PB4–PB5 | [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md) |
| Shared-Core | [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) |
| CRM IMAP/SMTP-UI | [`KOMMUNIKATION-POSTFAECHER-TODO.md`](KOMMUNIKATION-POSTFAECHER-TODO.md) |
| Shop-/Kassen-Mail | eigene Pläne |
| KI Fremdsoftware-Beispiel | [`KI-AGENT-WEG-A-PLAN.md`](KI-AGENT-WEG-A-PLAN.md) · [`SUPERKICHEL-SKB0-ENTSCHEIDUNG.md`](SUPERKICHEL-SKB0-ENTSCHEIDUNG.md) |

---

## Prüfer- / Praxis-Hinweis

Belege und Mahnungen brauchen zuverlässige Zustellung. Das lösen wir mit **eigenem** authentifiziertem Stack + DNS-Auth — nicht mit Cloud-ESP. Bis der Stack steht: Phase 1 All-Inkl.

---

## Verweise

| Datei | Rolle |
|-------|--------|
| [`PB3C-SMTP-MAIL-PLAN.md`](PB3C-SMTP-MAIL-PLAN.md) | Phase 1 (Web-Cutover) |
| [`PB3A-CUTOVER-CHECKLISTE.md`](PB3A-CUTOVER-CHECKLISTE.md) | MX beim Web-Cutover stehen lassen |
| [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) | NVMe-B-Pfad `mailcow/` |
| [`C2-BACKUP-RETENTION-REST-PLAN.md`](C2-BACKUP-RETENTION-REST-PLAN.md) | Off-site-Schicht (Include Mailcow nach Live) |
| [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) | Host-Zeile `mail.ganz-soft.de` |
| [`config/mail.local.php.example`](../config/mail.local.php.example) | SMTP-Felder |
