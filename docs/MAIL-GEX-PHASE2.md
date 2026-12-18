# Mail auf GEX45 — Phase 2 (geplant)

> Stand: **2026-12-18** · Folge zu [`PB3C-SMTP-MAIL-PLAN.md`](PB3C-SMTP-MAIL-PLAN.md) · Cutover-Web: [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md)  
> **Plan + Mini-IDs.** Secrets nie committen.  
> **Korrektur 2026-12-06:** Cloud-ESP (Brevo, Postmark u. Ä.) und fremde SMTP-Relay-SaaS sind **verworfen** — global dieselbe Fremdsoftware-Regel wie KI/Ops.  
> **MG2 ✅ 2026-12-18:** SPF/DKIM/DMARC-Soll + Testcheckliste für Mailcow/self-host (kein Live-DNS).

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

**Regel:** MX bleibt All-Inkl, **solange** Phase-2-Stack nicht freigegeben und nachweislich ok ist. Web-Cutover und Mail-Cutover sind **getrennte** Freigaben.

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
| **MG2** | SPF/DKIM/DMARC-Soll für **eigenen** Stack + Testcheckliste | 🟢 | [x] 2026-12-18 · Abschnitt unten |
| **MG3** | Spec/Install-Prep Mailcow auf GEX (ohne MX-Drehen) | 🟡🔴 | [ ] |
| **MG4** | CRM-Probe (`ganz-om.de`): SMTP/IMAP → eigener Stack · Testmail | 🟡🔴 | [ ] nach MG3 |
| **MG5** | Optional: MX-Cutover All-Inkl → eigener Mailhost — eigene Freigabe, Rollback | 🔴 | [ ] nach MG4 grün |

**Chat-Prompt (nächste Mini-ID):**  
`Nur Mini-ID MG3 laut docs/MAIL-GEX-PHASE2.md — Mailcow Spec/Install-Prep auf GEX. Kein MX. Kein Live-SPF/DKIM. Kein CRM-SMTP-Umschalten.`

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

## MG2 — SPF / DKIM / DMARC (Soll für eigenen Stack)

> Status: **✅ 2026-12-18** — nur Dokumentation (Soll + Testcheckliste).  
> **Kein** Live-DNS · **kein** MX · **kein** ESP · **kein** Mailcow-Install (→ MG3) · **kein** CRM-SMTP-Umschalten (→ MG4).

Phase 1 (jetzt): All-Inkl-SPF/DKIM/DMARC **unverändert** lassen, solange Versand dort bleibt. Die Tabellen unten sind das **Soll für den eigenen Stack**, sobald Mailcow auf GEX steht und Absender-Domains dort authentifiziert versenden.

### Entscheidungen (MG2)

| # | Wert |
|---|------|
| **D1** | Auth-Records gelten für **jede Absender-Domain** (From-Domain der Mailbox), nicht „einmal für GEX“. |
| **D2** | Mail-Host laut M3 getrennt vom CRM-vHost: z. B. `mail.<apex>` (A/AAAA → GEX-Mail-IP). Exact FQDN = MG3. |
| **D3** | SPF autorisiert die **GEX-Mail-IP** explizit per `ip4:` (und ggf. `ip6:`). `mx` allein reicht **nicht**, solange MX noch All-Inkl ist (MG4 vor MG5). |
| **D4** | DKIM: Schlüssel und TXT kommen aus **Mailcow** (kein ESP-Dashboard). Selector fest notieren (Mailcow-UI / DNS-Hinweis). |
| **D5** | DMARC startet mit **`p=none`**, Reports (`rua`) an **eigenes** Postfach — kein fremder Report-SaaS. |
| **D6** | Keine ESP-`include:`-Mechanismen · kein unauth. Versand von der GEX-IP. |
| **D7** | Live setzen der Records erst mit Stack-Probe (MG4) / Freigabe — **nicht** in MG2. |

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

### Testcheckliste (nach Stack + DNS — Ausführung = MG4+)

> In MG2 nur **Soll**. Abhaken erst, wenn Records live und Mailcow sendet. Tools: `dig`, Header der Testmail, kein Cloud-ESP-Dashboard.

| # | Check | Erwartung |
|---|-------|-----------|
| T1 | `dig +short TXT <apex>` | genau **ein** SPF-String; enthält `ip4:` der Mail-IP; kein ESP-`include` |
| T2 | `dig +short TXT <selector>._domainkey.<apex>` | Public-Key wie Mailcow-UI; kein Truncate/Quote-Bruch |
| T3 | `dig +short TXT _dmarc.<apex>` | `v=DMARC1` · `p=none` · `rua=mailto:…` eigenes Postfach |
| T4 | CRM-Testmail (Probe-Instanz) über Mailcow-SMTP | Annahme am Ziel; keine Softbounce wegen Auth |
| T5 | Header der Testmail | `Authentication-Results`: SPF **pass**, DKIM **pass** (oder zumindest pass auf dem Pfad) |
| T6 | From-Domain = DKIM-d= / SPF-Domain | Alignment ok (DMARC auswertbar) |
| T7 | DMARC-Report-Postfach | mind. ein Aggregate-Report nach Versand an externe Adresse **oder** bewusst leer dokumentiert (manche Empfänger senden selten) |
| T8 | Negativ: Versand **ohne** Auth von GEX-IP | weiterhin **Nein** / geblockt — R6 bleibt |
| T9 | Rollback-Notiz | Alte All-Inkl-SPF/DKIM-Werte vor Änderung gesichert (Screenshot/Export), solange Parallelbetrieb |

### Was MG2 bewusst nicht macht

- Kein Live-DNS an Apex/Subdomains  
- Kein MX-Drehen (→ MG5)  
- Kein Mailcow-Install / Ports / Docker (→ MG3)  
- Kein CRM-`mail.local.php`-Umschalten (→ MG4)  
- Kein ESP-Konto, kein Cloud-Key, keine fremden Report-SaaS  

---

## MG3 — Mailcow Spec / Install-Prep

> Status: **offen**. Scope später: Host `mail.…`, Docker nur für Mail-Stack (CRM bleibt nativ), TLS, Backup, Ports, Abgrenzung Storage. **Kein** MX in MG3.

---

## MG4 — CRM-Probe auf eigenen Stack

> Status: **offen**. Probe-Instanz Dev `ganz-om.de`: SMTP + IMAP auf eigenen Stack umstellen · Testmail · Rollback auf All-Inkl dokumentieren. Kein Kunden-Massen-Umschalten.

---

## MG5 — MX-Cutover

> Status: **offen**. Eigene Freigabe, Rollback-Plan, TTL — erst nach MG4 grün.

---

## Historie / Verworfenes

| Datum | Inhalt |
|-------|--------|
| 2026-11-30 | Erstfassung: ESP-Relay (Brevo Default, Postmark Alt.) als Phase-2-Pfad |
| **2026-12-06** | **ESP-Pfad entfernt.** Default = Mailcow/self-host. Fremdsoftware-Regel global. Alte Brevo-/Postmark-Runbooks ungültig. |
| **2026-12-18** | **MG2 ✅** SPF/DKIM/DMARC-Soll + Testcheckliste (kein Live-DNS; `ip4` vor MX-Cutover; DMARC `p=none` + eigenes `rua`). |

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
| [`config/mail.local.php.example`](../config/mail.local.php.example) | SMTP-Felder |
