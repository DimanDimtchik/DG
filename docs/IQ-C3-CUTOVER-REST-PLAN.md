# C3 · IQ Strom Produktiv-Cutover — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Parent: Phase **C3** in [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md).  
> Muster: PB4 für **einen** Host — Checkliste [`PB3A-CUTOVER-CHECKLISTE.md`](PB3A-CUTOVER-CHECKLISTE.md) · All-Inkl-Nachzug-Idee [`PB4C-ABSCHALTPLAN.md`](PB4C-ABSCHALTPLAN.md) · Domains [`SERVER-DOMAIN-DATENBANK.md`](SERVER-DOMAIN-DATENBANK.md) · Hülle [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) SC5c · SSH [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md) (`IQ_ALLINKL_*` + Hetzner).  
> **Nicht** diese Serie: ERiC/C1-Code · LDAP LT9b–d · License L10 · CRM-Feature-Bau · Massen-DNS anderer Hosts.

Stand: **2026-12-18** — **IC0–IC5 ✅** · **IC6 [~]** · **IC7 ✅ via NP10** (DNS A+www → GEX + LE + öffentlicher `/install.php`); **IC8–IC11** offen.

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt **ausführen**.
2. Den **ganzen** Plan lesen (Regeln, Entscheidungen, Tabelle, eigener Prompt). Andere IDs **nicht** bauen.
3. Keine Secrets/DB-Passwörter/Keys in Git oder Chat. Locals nur unter Instanz-`config/` auf dem Server.
4. **Produktiv-DNS erst nach** Frisch-Install + Nutzdaten-Import + Locals + Pre-DNS-Smoke (IC3/IC4→IC6). Nie „nur A-Record“.
5. **All-Inkl `office.iqstrom.com` = kein Nutzdaten-Quelle** (Spiel-/Müll-Stand). Datenweg = **Frisch-Install auf GEX** + Install-Import (Kontakte/Mitarbeiter/… laut IM*). **Kein** DB-/`storage/`-Dump All-Inkl→GEX.
6. MX/TXT/SPF/DKIM am Apex oft **lassen** — nur **A** (und bewusst `www`) der Web-Hosts drehen, sonst Mailbruch.
7. Keine Plan-Codes (`IC7`, `C3` …) in Endnutzer-UI. Kein Tenant-Hardcode in `src/`/`views/` — Hostnamen nur in Ops-Docs/Skripte.
8. Reihenfolge: **IC0 → IC1 → …** (nicht springen). Live-Ops-IDs nur mit **ausdrücklicher Freigabe** im Prompt.
9. All-Inkl-Account bis IC9 **nicht** still löschen (DNS-Rollback-Hülle / Orphan). Inhalt dort ist **kein** Backup der GEX-Nutzdaten. IC9 + Auftrag für Nachzug/Abschalten.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **Ein Host:** `office.iqstrom.com` (+ bewusstes `www.office.iqstrom.com`). Account All-Inkl **`w01f1176`**. |
| E2 | **GEX-Soll:** Shared-Core-Hülle `instances/office.iqstrom.com` · Storage `crm-storage/office.iqstrom.com` · DB `dg_office_iqstrom_com` (SC5c Ist). Code = `/var/www/dg-crm/shared/` (kein Full-Tree-Sync). |
| E3 | **DNS Ist:** A → All-Inkl IQ `85.13.136.84`. **Soll Cutover:** A → GEX `2.29.242.28` (AAAA nur wenn Stack IPv6 bedient). |
| E4 | **Datenweg = Frisch-Install + Import:** GEX-Hülle neu installieren (`/install.php`) · Nutzdaten über Install-Migration (Kontakte, Mitarbeiter, …) · Locals/nginx/LE · Smoke · **dann** DNS. **Nicht** PB4a-Dump von All-Inkl (dort nur Spielmüll). |
| E5 | **IC3 Frisch-Install** ist der Startträger; nach Fehl-Dump (IC4-Irrläufer) GEX wieder leer/Install-fähig. Erneuter Wizard + Import = **nächste Freigabe** (nicht still). |
| E6 | **Betrieb nach Technik:** Lex nur Archiv/Leserecht, Schulung, erste UStVA = **IC10** (Docs/Checkliste) — kein ERiC-Bau in IC*; UStVA-Weg hängt an C1. |
| E7 | Parallelbetrieb All-Inkl/GEX endet mit **IC7** (DNS) + stabilem **IC8**; Lex-Archiv-Datum in IC10 notieren. |
| E8 | SMTP: hosting-neutral / Instanz-Locals (IM3-Geist); kein hartes `*.kasserver.com` als GEX-Pflicht. |
| E9 | Agent: Commit + PR, **nicht** mergen. DNS / Neu-Install+Import nur mit Freigabe-Satz im Prompt. **Kein** All-Inkl-Dump. |

### Status

| ID | Status |
|----|--------|
| IC0 | [x] 2026-12-17 Plan + TODOS + Parent C3-Verweis |
| IC1 | [x] 2026-12-17 Ist-Inventar All-Inkl vs GEX-Hülle (Tabelle unten) |
| IC2 | [x] 2026-12-17 IQ-Cutover-Checkliste (TTL, DNS, Rollback, A–I) |
| IC3 | [x] 2026-12-17 Frisch-Install Testträger GEX (Freigabe; Smoke unten) |
| IC4 | [x] 2026-12-17 **korrigiert:** Dump-Pfad verworfen (All-Inkl=Müll); GEX bereinigt; Datenweg Frisch+Import (Meta unten) |
| IC5 | [x] 2026-12-17 Locals / `home_url` https / SMTP-Ist / nginx+LE-Prep (Meta unten) |
| IC6 | [~] 2026-12-18 entfällt / ersetzt durch NP10 öffentlichen Smoke nach DNS |
| IC7 | [x] 2026-12-18 DNS A (+www) → GEX + LE via **NP10** (Freigabe) |
| IC8 | [ ] 48 h Monitoring |
| IC9 | [ ] All-Inkl-Nachzug IQ-Account (read-only/503/Cron) |
| IC10 | [ ] Betrieb: Lex-Archiv, Schulung, UStVA-Hinweis (Docs) |
| IC11 | [ ] Closeout Parent + TODOS |

Token: 🟢 Docs · 🔴 Ops/Mensch-Freigabe · 🟡 optional

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).
2. **Ganzen** Plan `docs/IQ-C3-CUTOVER-REST-PLAN.md` lesen. Danach **nur** die genannte Mini-ID.
3. Lieferobjekte laut Prompt; keine Secrets committen.
4. Plan-Statushaken `[x]` + nötige Doc-Verweise.
5. Commit, Push, Pull-Request. **Nicht mergen.**

---

## Mini-IDs — Tabelle

| ID | Ziel | Token | Prompt |
|----|------|-------|--------|
| **IC0** | Dieser Plan existiert; `TODOS.md` und C3 in `IQ-STROM-HETZNER-TODO.md` verweisen darauf. Kein Live-Ops. | 🟢 | unten |
| **IC1** | **Ist-Inventar** (Tabelle): All-Inkl-Pfad/DB-Lock/TLS · GEX-Hülle/DB/Storage/nginx-Smoke · DNS A/www · was schon SC5c vs. was fehlt für Produktivdaten. Nur Docs (+ lesen ohne Secrets zu committen). | 🟢 | unten |
| **IC2** | **IQ-Cutover-Checkliste** in diesem Plan verdichten: TTL-Senkung, DNS-Inventar (A/AAAA/CNAME/MX/TXT), Dump-Reihenfolge A–I analog PB3a §3, Rollback, Mail-Hinweis. Verweiszeile in `PB3A-CUTOVER-CHECKLISTE.md` (IQ → dieser Plan). Kein DNS drehen. | 🟢 | unten |
| **IC3** | **Optional** Frisch-Install auf GEX-Hülle als Testträger (Interview/Staging) — nur mit Freigabe; **ohne** Produktiv-A-Dreh; All-Inkl-Produktiv unangetastet. Smoke-Notiz im Plan. Überspringbar → `[~]` + Begründung. | 🟡🔴 | ✅ 2026-12-17 |
| **IC4** | **Korrektur:** All-Inkl-Dump **abbrechen** (Spielmüll). Irrläufer-Import auf GEX verwerfen · Instanz wieder Install-fähig. Plan auf Frisch-Install + IM-Import umstellen. Kein DNS. | 🔴 | ✅ korrigiert 2026-12-17 |
| **IC5** | Locals auf GEX (`database`/`app`/`mail` …) · `home_url` https · SMTP-Ist · nginx `server_name` + LE-Weg vorbereiten (HTTP-01 erst sinnvoll wenn A GEX oder DNS-01/kurz HTTP). Kein Produktiv-DNS außer explizit in IC7. | 🔴 | ✅ 2026-12-17 |
| **IC6** | **Pre-DNS-Smoke:** `/login` 200 (Host-Header/Probe), eine Beleg-PDF oder Nummernkreis-Stichprobe, Wartung/Login wie erwartet. DNS bleibt All-Inkl. | 🔴 | unten |
| **IC7** | **Live** (Freigabe): A (+www) → `2.29.242.28` · `dig` Auth+Resolver · HTTPS `/login` · LE finalisieren falls nötig. Rollback = A zurück `85.13.136.84`. | 🔴 | unten |
| **IC8** | 48 h Monitoring-Notiz (Erreichbarkeit, grobe Fehler, Mail-Stichprobe). TTL wieder hoch nach Stabilität. | 🔴 | unten |
| **IC9** | All-Inkl-Nachzug **nur IQ-Account** (Marker/503/Cron-off analog PB4c-Idee; DB belassen bis Freigabe Löschen). Kein w0217246-Massenlauf. | 🔴 | unten |
| **IC10** | Betrieb-Docs: Cutover-Datum · Lex nur Archiv/Leserecht · Schulungs-Checkliste 3 Nutzer · Hinweis erste UStVA (CSV vs ERiC/C1). Kein Feature-PHP. | 🟢 | unten |
| **IC11** | Closeout: IC* Status; C3 in Parent; `TODOS.md` Next; Kurzverweis `SERVER-DOMAIN-DATENBANK.md` / INSTALL-IM12 falls nötig. Kein Live-Ops. | 🟢 | unten |

---

## IQ-Cutover-Checkliste (IC2 ✅ 2026-12-17)

> Verbindlich für **einen** Host: `office.iqstrom.com` (+ bewusstes `www.office.iqstrom.com`).  
> Muster PB3a §2–4 · Account All-Inkl **`w01f1176`** · GEX-Soll E2/E3.  
> **Kein Cutover in IC2** — Ausführung = IC3–IC10 mit Freigabe. PB3a bleibt Multi-Host-Überblick; IQ-Detail = **dieser** Abschnitt.

### 0 · Überblick → Mini-IDs

| Schritt | Inhalt | Mini-ID |
|---------|--------|---------|
| 0 | TTL senken (≥24–48 h vor DNS) | Prep **vor IC7** (Mensch/KAS) |
| 1 | DNS-Inventar (A/AAAA/CNAME/MX/TXT) | IC1 ✅ / hier |
| 2 | Frisch-Install GEX (+ später Import) | IC3 ✅ · nach IC4-Korrektur erneut mit Import-Freigabe |
| 3 | ~~All-Inkl-Dump~~ **entfällt** | IC4 korrigiert (Müll, kein Quelle) |
| 4 | Locals / nginx+LE-Prep | IC5 |
| 5 | Pre-DNS-Smoke | IC6 |
| 6 | DNS A (+www) drehen | IC7 (🔴 Freigabe) |
| 7 | 48 h Monitoring · TTL wieder hoch | IC8 |
| 8 | All-Inkl-Nachzug nur IQ-Account | IC9 (🔴 Freigabe) |
| 9 | Lex/Schulung/UStVA-Notiz | IC10 |

### 1 · TTL

| Schritt | Wann | Aktion |
|---------|------|--------|
| TTL senken | **≥ 24–48 h vor** IC7 | A-Records `office.iqstrom.com` + `www.office.iqstrom.com` auf **300 s** (oder KAS-Minimum) |
| Cutover | IC7-Fenster | A → `2.29.242.28` (AAAA nur wenn Stack IPv6 bedient — Ist: kein AAAA) |
| Prüfen | sofort + 1 h | `dig` Auth-NS + 8.8.8.8 / 1.1.1.1 · HTTPS `/login` |
| TTL wieder hoch | nach **48 h** stabil (IC8) | z. B. 3600–86400 |

### 2 · DNS-Inventar (Ist IC1 · Soll Cutover)

| Name | Typ | Ist | Cutover-Soll | Drehen? |
|------|-----|-----|--------------|---------|
| `office.iqstrom.com` | A | `85.13.136.84` | `2.29.242.28` | **ja** (IC7) |
| `www.office.iqstrom.com` | A | `85.13.136.84` | `2.29.242.28` | **ja** (IC7, E1) |
| `office.iqstrom.com` | AAAA | — | — | nein (kein Ist) |
| `iqstrom.com` (Apex) | MX | `w01f1176.kasserver.com` Pref 10 | unverändert | **nein** |
| `iqstrom.com` (Apex) | TXT SPF | `v=spf1 a mx include:spf.kasserver.com ~all` | unverändert | **nein** |
| Apex/weitere TXT/DKIM | TXT | (KAS-Inventar vor IC7 nochmals checken) | lassen | **nein** (Mail) |

**Mail-Hinweis (E6 / Regel 6):** Nur **A** (und bewusstes `www`) der CRM-Hosts drehen. MX/TXT/SPF/DKIM am Apex **lassen** — sonst Mailbruch. SMTP der CRM-Instanz = Locals (E8), nicht Apex-MX.

Vor IC7: Screenshot/Notiz KAS-DNS (A/AAAA/CNAME/MX/TXT) aktualisieren; Abweichungen zu IC1 dokumentieren.

### 3 · Technik-Reihenfolge A–I (nur dieser Host · **kein** All-Inkl-Dump)

Pro Host **eigene** DB + `storage/` + `config/*.local.php` — nie fremde Instanz-DB. Code = Shared Core.

| Schritt | Inhalt | Hinweis | Mini-ID |
|---------|--------|---------|---------|
| **A** | Frisch-Install GEX | `/install.php` auf Hülle; leere DB `dg_office_iqstrom_com` | IC3 ✅ · **erneut** nach IC4-Korrektur |
| **B** | Install-Import Nutzdaten | Kontakte, Mitarbeiter, … über IM*-Pfad ([`INSTALL-IMPORT-MIGRATION-REST-PLAN.md`](INSTALL-IMPORT-MIGRATION-REST-PLAN.md)); **nicht** All-Inkl-Dump | nächste Freigabe |
| **C** | ~~`storage/` von All-Inkl~~ | **entfällt** (All-Inkl = Spielmüll) | IC4 korrigiert |
| **D** | Locals auf GEX | `database` / `app` (`home_url` https) / `users` / `mail` / `license` — Secrets nicht in Git | IC5 |
| **E** | ~~DB-Dump All-Inkl importieren~~ | **entfällt** | IC4 korrigiert |
| **F** | nginx vHost + LE | `server_name` office + www; LE erst sinnvoll wenn A GEX oder DNS-01/kurz HTTP | IC5 / IC7 |
| **G** | Pre-DNS-Smoke | Host-Header/Probe `/login` · Stichprobe Import; DNS bleibt All-Inkl | IC6 |
| **H** | DNS A (+www) drehen | erst wenn G grün · Freigabe-Satz | IC7 |
| **I** | 48 h Monitoring | Erreichbarkeit, grobe Fehler, Mail-Stichprobe; TTL hoch | IC8 |

Danach: All-Inkl-Nachzug (**IC9**, Orphan/503 — kein Daten-Rollback nötig) · Betrieb Lex/Schulung/UStVA (**IC10**).

**Hinweis IC1:** All-Inkl HTTP-404 / TLS-Drift bleibt Ops-Thema für den Orphan-Host, **kein** Dump-Voraussetzung.

### 4 · Rollback

| Situation | Aktion |
|-----------|--------|
| DNS schon gedreht, GEX kaputt | A (+www) **zurück** auf `85.13.136.84`; TTL kurz → schnell wirksam |
| Frisch-Install/Import fehlerhaft | GEX DB/Storage leeren und Install wiederholen; All-Inkl ist **kein** Nutzdaten-Fallback |
| Nur TLS/nginx falsch | DNS lassen wenn A schon GEX und App ok; Cert/vHost reparieren |
| Mail betroffen | MX/TXT Apex prüfen — Web-A allein zurückdrehen reicht oft; Apex-MX nicht mitdrehen |

All-Inkl-Account (**`w01f1176`**) bis IC9 mit Freigabe nicht still killen (DNS-Rollback-Hülle). Inhalt dort = kein Produktiv-Backup. Rollback-Notiz: Host, Uhrzeit Berlin, wer, alter/neuer A, Symptom.

**Rollback DNS (Kurz):** `office.iqstrom.com` + `www.office.iqstrom.com` → `85.13.136.84`.

### 5 · Kurz-Check vor Neu-Install+Import / IC7-Freigabe

- [ ] Klar: All-Inkl = **kein** Nutzdaten-Dump (Spielmüll)
- [ ] GEX Install-fähig (leere DB / kein falsches `.installed` aus Müll-Sync)
- [ ] Import-Quellen bereit (Kontakte/MA-Dateien laut IM* / [`IMPORT-FORMATE.md`](IMPORT-FORMATE.md))
- [ ] TTL A (+www) gesenkt (≥24–48 h vor IC7)
- [ ] DNS-Inventar Apex MX/TXT nochmals bestätigt (nicht drehen)
- [ ] LE-Weg klar (HTTP-01 nach A-Dreh oder DNS-01)
- [ ] Explizite Freigabe für **Neu-Install + Import** bzw. **IC7** (DNS) im Prompt

---

## IC1 · Ist-Inventar (2026-12-17, read-only)

> Keine Secrets/Passwörter. Live-Dump/DNS **nicht** in IC1. SSH: `allinkl-unfallbuch` (`w01f1176`) · `hetzner-gex45` (`deploy@2.29.242.28`).

### DNS (Resolver Ist)

| Name | Typ | Wert | Hinweis |
|------|-----|------|---------|
| `office.iqstrom.com` | A | `85.13.136.84` | All-Inkl IQ — **noch nicht** GEX |
| `www.office.iqstrom.com` | A | `85.13.136.84` | bewusstes www (E1) |
| `office.iqstrom.com` | AAAA | — | kein AAAA-Antwort (nur SOA) |
| `iqstrom.com` (Apex) | MX | `w01f1176.kasserver.com` Pref 10 | **nicht** mit CRM-A drehen (E6/Regel 6) |
| `iqstrom.com` (Apex) | TXT | `v=spf1 a mx include:spf.kasserver.com ~all` | Mail — lassen |
| Soll Cutover | A (+www) | `2.29.242.28` | erst **IC7** mit Freigabe |

### All-Inkl vs GEX-Hülle

| Thema | All-Inkl (`w01f1176`) — DNS-Live | GEX45 SC5c-Hülle — **kein** DNS |
|-------|----------------------------------|----------------------------------|
| **Pfad Code** | Full-Tree `/www/htdocs/w01f1176/office.iqstrom.com/` (Stand Dateien ~2026-11-09) | Shared `/var/www/dg-crm/shared/` + Stub `instances/office.iqstrom.com/public/index.php` |
| **Instanz-Root** | = Docroot Full-Tree | `/var/www/dg-crm/instances/office.iqstrom.com/` |
| **Storage** | `…/office.iqstrom.com/storage/` **~32 MB** (davon `backups/` ~32 MB; media/mail klein) | Symlink → `/mnt/data/crm-storage/office.iqstrom.com` **~52 KB** (leere Hülle, kein Produktiv-Sync) |
| **DB-Name** | KAS-DB `d048e711` | `dg_office_iqstrom_com` |
| **DB-Größe / Tabellen** | ~11,6 MB · 174 Tabellen · `dg_contacts=3` · `dg_vouchers=0` · `dg_settings=8` | ~10,9 MB · 182 Tabellen · `dg_contacts=0` · Schema-Hülle, **nicht** All-Inkl-Dump |
| **Locals vorhanden** | `app.local.php` · `database.local.php` · `users.php` | nur `database.local.php` |
| **Locals fehlen (GEX)** | — | `app.local.php` (`home_url`) · `users.php` · `mail.local.php` · `license.php` |
| **home_url** | `https://office.iqstrom.com` | fehlt |
| **mail.local.php** | nein | nein |
| **Install-Lock-Datei** | keine `install.lock` gefunden (Betrieb über `users.php`/DB) | keine |
| **nginx / vHost** | Apache (KAS); Docroot-Zuordnung **auffällig** (s. TLS/HTTP) | `sites-enabled/office.iqstrom.com` · `server_name` office + www · root = `…/public` · PHP 8.5-FPM · nur **:80** |
| **TLS / LE** | Zertifikat am Endpoint: **CN=`*.kasserver.com`** (Sectigo) — **nicht** LE `office.iqstrom.com` wie PA4h (bis 2027-01-30) dokumentiert; Drift | **kein** `/etc/letsencrypt/live/office.iqstrom.com` |
| **HTTP(S) Smoke außen** | HTTPS → **301** auf `http://…` · HTTP `/` und `/login` → **404** (Stand IC1) — Dateien auf Disk vorhanden, Auslieferung gestört | mit `Host: office.iqstrom.com` auf `127.0.0.1`: App antwortet, Inhalt **Lizenzfehler** (kein `license.php`) |
| **PHP CLI** | 7.4 (KAS-CLI; App-Ziel ≥8.1) | Shared-Core / FPM 8.5 |
| **SC5c schon da** | — | Instanz-Dirs · Storage-Link · `database.local` · DB angelegt · nginx sites-enabled · Stub-Index |
| **Für Produktivdaten fehlt** | — | Neu-Frisch-Install + IM-Import (Kontakte/MA) · **IC5 ✅** Locals/`home_url`/SMTP/LE-Prep · IC6 Smoke · IC7 DNS |

### Kurzfazit IC1

1. **DNS** zeigt noch All-Inkl — Cutover-Soll unverändert E3.  
2. **GEX = SC5c-Hülle** — Soll-Träger für Frisch-Install + Import (E4, nach IC4-Korrektur).  
3. **All-Inkl = kein Nutzdaten-Quelle** (Spielmüll; Full-Tree veraltet). Locals dort irrelevant für GEX-Produktiv.  
4. **HTTP-404 / TLS-Drift** auf All-Inkl = Orphan-Thema (IC9), kein Dump-Treiber.  
5. Apex-**MX/SPF** bleiben All-Inkl — nur A (+www) der CRM-Hosts drehen.

> **Nachtrag IC4-Korrektur 2026-12-17:** Zeile „Für Produktivdaten fehlt · IC4 Dump“ in der Inventar-Tabelle ist **obsolet** — ersetzt durch Frisch-Install + IM-Import.

---

## Prompts (1:1 kopieren)

### IC0

```
Nur Mini-ID IC0 laut docs/IQ-C3-CUTOVER-REST-PLAN.md.
Ganzen Plan lesen. Nur: Plan existiert, Status IC0 [x], Verweise in docs/TODOS.md und C3 in docs/IQ-STROM-HETZNER-TODO.md.
Kein Live-Ops. Kein PHP. Kein Merge.
```

### IC1

```
Nur Mini-ID IC1 laut docs/IQ-C3-CUTOVER-REST-PLAN.md.
Ganzen Plan lesen. Nur Ist-Inventar-Tabelle All-Inkl vs GEX-Hülle (Pfade, DNS, was SC5c schon hat, was für Produktivdaten fehlt).
Keine Secrets in Git. Kein DNS/Dump. Status IC1 [x]. PR ohne Merge.
```

### IC2

```
Nur Mini-ID IC2 laut docs/IQ-C3-CUTOVER-REST-PLAN.md.
Ganzen Plan lesen. Nur IQ-Cutover-Checkliste in diesem Plan verdichten + Verweiszeile in docs/PB3A-CUTOVER-CHECKLISTE.md (IQ → dieser Plan).
Kein DNS drehen. Kein Dump. Status IC2 [x]. PR ohne Merge.
```

### IC3

```
Nur Mini-ID IC3 laut docs/IQ-C3-CUTOVER-REST-PLAN.md.
Ganzen Plan lesen. Nur optional Frisch-Install Testträger auf GEX-Hülle office.iqstrom.com — ausdrücklich freigegeben im Prompt.
Kein Produktiv-DNS-Dreh. All-Inkl-Produktiv nicht löschen. Smoke-Notiz. Oder überspringen mit [~] + Begründung.
Status IC3. PR ohne Merge.
```

### IC4

```
Nur Mini-ID IC4 laut docs/IQ-C3-CUTOVER-REST-PLAN.md.
Ganzen Plan lesen. Korrektur: All-Inkl ist Spielmüll — kein Dump. Irrläufer auf GEX verwerfen, Install-fähig machen.
Plan E4/Checkliste auf Frisch-Install + IM-Import umstellen. Kein DNS. Status IC4 korrigiert. PR ohne Merge.
```

### IC5

```
Nur Mini-ID IC5 laut docs/IQ-C3-CUTOVER-REST-PLAN.md.
Ganzen Plan lesen. Nur Locals/home_url/SMTP/nginx+LE-Vorbereitung auf GEX für office.iqstrom.com.
Kein Produktiv-DNS (IC7). Keine Secrets in Git. Status IC5 [x]. PR ohne Merge.
```

### IC6

```
Nur Mini-ID IC6 laut docs/IQ-C3-CUTOVER-REST-PLAN.md.
Ganzen Plan lesen. Nur Pre-DNS-Smoke auf GEX (Login/Stichprobe). DNS bleibt All-Inkl.
Status IC6 [x]. PR ohne Merge.
```

### IC7

```
Nur Mini-ID IC7 laut docs/IQ-C3-CUTOVER-REST-PLAN.md.
Ganzen Plan lesen. Live DNS A (+www) → GEX 2.29.242.28 — ausdrücklich freigegeben im Prompt.
dig + HTTPS /login. Rollback-Notiz. Status IC7 [x]. PR ohne Merge.
```

### IC8

```
Nur Mini-ID IC8 laut docs/IQ-C3-CUTOVER-REST-PLAN.md.
Ganzen Plan lesen. Nur 48h-Monitoring-Notiz + TTL-Hinweis. Kein Feature-PHP.
Status IC8 [x]. PR ohne Merge.
```

### IC9

```
Nur Mini-ID IC9 laut docs/IQ-C3-CUTOVER-REST-PLAN.md.
Ganzen Plan lesen. Nur All-Inkl-Nachzug für IQ-Account w01f1176 (analog PB4c-Idee). Ausdrückliche Freigabe im Prompt.
Kein Massenlauf anderer Accounts. Status IC9 [x]. PR ohne Merge.
```

### IC10

```
Nur Mini-ID IC10 laut docs/IQ-C3-CUTOVER-REST-PLAN.md.
Ganzen Plan lesen. Nur Betrieb-Docs: Cutover-Datum, Lex Archiv/Leserecht, Schulungs-Checkliste 3 Nutzer, UStVA-Hinweis (CSV vs C1).
Kein Feature-PHP. Kein ERiC-Bau. Status IC10 [x]. PR ohne Merge.
```

### IC11

```
Nur Mini-ID IC11 laut docs/IQ-C3-CUTOVER-REST-PLAN.md.
Ganzen Plan lesen. Nur Closeout: IC* Haken, C3 in IQ-STROM-HETZNER-TODO.md, TODOS.md Next, kurze Domain-/IM-Verweise falls nötig.
Kein Live-Ops. Status IC11 [x]. PR ohne Merge.
```

---

## Abgrenzung (nicht in IC*)

| Thema | Wohin |
|-------|--------|
| ERiC live / UStVA technisch | [`ELSTER-ERIC-TODO.md`](ELSTER-ERIC-TODO.md) / C1 |
| LDAP Gerätetest | [`LDAP-OPENSTAGE-PC-CHECKLISTE.md`](LDAP-OPENSTAGE-PC-CHECKLISTE.md) |
| Install-Interview-Features | [`INSTALL-IMPORT-MIGRATION-REST-PLAN.md`](INSTALL-IMPORT-MIGRATION-REST-PLAN.md) (**IM0–IM12 ✅**) |
| Andere Hosts Cutover | bereits PB4 · nicht wiederholen |
| Backup/Retention allgemein | [`C2-BACKUP-RETENTION-REST-PLAN.md`](C2-BACKUP-RETENTION-REST-PLAN.md) (**CB0–CB8 ✅**) |

---

## Serie

**Start:** IC0–**IC5 ✅** · **IC7 via NP10 ✅** · **IC6 [~]**. Nächster: **IC8** (48 h) → IC9–IC11.  
Weg B / Frisch-Install: [`NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md`](NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md) **NP0–NP11 ✅** (Closeout; NP10 = All-Inkl orphan + DNS→GEX + LE + öffentlicher Wizard). **Kein** All-Inkl-Dump.

### NP10 / IC7 — Kurznotiz (2026-12-18)

| | |
|--|--|
| DNS | A `office` + `www.office` → `2.29.242.28` · Apex MX belassen |
| LE | `/etc/letsencrypt/live/office.iqstrom.com` |
| Öffentlich | `https://office.iqstrom.com/install.php` 200 · Wizard Schritt 1 |
| All-Inkl | Orphan 503 + `NP10-ORPHAN.txt` (IC9-Nachzug später vertiefen möglich) |

---

## IC5 · Locals / home_url / SMTP / nginx+LE-Prep (2026-12-17)

> Kein Produktiv-DNS. Kein certbot-Lauf (A noch All-Inkl). Secrets nicht in Git.

| | |
|--|--|
| **Datum** | 2026-12-17 |
| **Host** | GEX `instances/office.iqstrom.com` |
| **Locals vorhanden** | `database.local.php` · `app.local.php` · `users.php` · `license.php` — nur Instanz-`config/` · **0** IQ-Locals in `shared/config/` |
| **home_url** | `https://office.iqstrom.com` (vorher `http://…`; Backup `app.local.php.bak-ic5-*`) |
| **SMTP-Ist** | kein `mail.local.php` (wie andere GEX-CRM-Instanzen) · Versand nach Neu-Install über CRM-Postfach-UI / `dg_settings` · Phase-1-All-Inkl-Mailbox weiter erlaubt (E8, [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md)) · kein hartes `*.kasserver.com` |
| **nginx** | `server_name` `office.iqstrom.com` + `www.office.iqstrom.com` · nur **:80** · Kommentar mit LE-Befehl · `nginx -t` + reload OK |
| **LE-Weg** | nach **IC7** DNS A (+www) → `2.29.242.28`: `sudo certbot --nginx -d office.iqstrom.com -d www.office.iqstrom.com` (HTTP-01) · alternativ DNS-01 · **kein** `/etc/letsencrypt/live/office.iqstrom.com` vor DNS |
| **DNS** | unverändert A `85.13.136.84` |
| **Smoke Host-Header** | `/login` **200** · `/install.php` **200** (noch Install-fähig; kein `.installed`) |
| **Nutzdaten** | noch leer (`dg_contacts=0`) — Neu-Install+Import weiter Freigabe nötig vor produktivem IC6/IC7 |
| **Als Nächstes** | Neu-Install+Import (Freigabe) · **IC6** Pre-DNS-Smoke · LE final in IC7 |

---

## IC4 · Korrektur (2026-12-17)

> **Irrtum:** All-Inkl `office.iqstrom.com` wurde als Dump-Quelle behandelt. Ist-Stand dort = **Spielmüll**, keine brauchbaren Produktivdaten. Gewünscht war: **komplett neu** auf GEX (DB anlegen, Kontakte/Mitarbeiter importieren).

| | |
|--|--|
| **Irrläufer** | Dump `d048e711` + `storage/` → GEX (Freigabe-Satz damals missverstanden) · IC3-Testträger überschrieben |
| **Korrektur Ops** | GEX: DB `dg_office_iqstrom_com` geleert (0 Tabellen) · `crm-storage/office.iqstrom.com` gewischt · `.installed` weg · Locals (`database`/`app`/`users`/`license`) belassen · `/install.php` Host-Header **200** |
| **DNS** | unverändert `85.13.136.84` |
| **All-Inkl** | unverändert belassen (Orphan/Müll; kein Nutzdaten-Backup) |
| **Plan-Änderung** | E4/Regel 5: Datenweg = Frisch-Install + IM-Import · Dump-Schritte B/C/E All-Inkl **entfallen** |
| **Als Nächstes** | Freigabe: Neu-`/install.php` inkl. Import Kontakte/Mitarbeiter (IM*) · **IC5 ✅** · dann IC6 |

---

## IC3 · Frisch-Install Smoke (2026-12-17, Freigabe)

> Optionaler Testträger — **kein** Produktiv-Cutover. DNS blieb All-Inkl. All-Inkl-Produktiv unangetastet.

| | |
|--|--|
| **Datum** | 2026-12-17 |
| **Host** | GEX-Hülle `office.iqstrom.com` (Host-Header → `127.0.0.1`, DNS weiter `85.13.136.84`) |
| **Freigabe** | Prompt „1“ / Frisch-Install freigegeben |
| **Vorarbeit** | `public/install.php`-Stub · Config-Dir für www-data beschreibbar (`2770` deploy:www-data) · DB `dg_office_iqstrom_com` geleert (Schema-Hülle) · Probe-Lizenz `plan=probe` am License-Server + Instanz-`config/license.php` (Key nicht in Git) |
| **Wizard** | `/install.php` Schritte 1–6: bestehende DB · Domain `office.iqstrom.com` · Testfirma · Import übersprungen · Admin-Einladung |
| **Lock** | `storage/.installed` gesetzt · `/install.php` danach **403** |
| **Locals** | nur unter `instances/office.iqstrom.com/config/` (`database.local.php`, `app.local.php`, `users.php`, `license.php`) · **0** IQ-Locals in `shared/config/` |
| **Login** | Host-Header `/login` → **HTTP 200** (Anmeldeformular) |
| **DNS** | A `office.iqstrom.com` = `85.13.136.84` (unverändert) |
| **All-Inkl** | `w01f1176` Docroot/Config unverändert (`ALLINKL_OK`) |
| **Hinweis** | `home_url` vorerst `http://…` (kein LE auf GEX bis IC5/IC7). Testträger wurde durch IC4-Irrläufer-Dump überschrieben; **IC4-Korrektur** hat GEX wieder geleert/Install-fähig gemacht. Nutzdaten = erneuter Install + Import. |
