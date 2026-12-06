# Kichel — Live-Web-Recherche (Buchhaltung / Arbeit / Recht)

> **Eine Chat-Session = eine Mini-ID.**  
> Basis: [`KICHEL-RAG-TRAINING-PLAN.md`](KICHEL-RAG-TRAINING-PLAN.md) (KR/KL ✅) · MiLoG/SGB: [`KICHEL-MILOG-SGB-PLAN.md`](KICHEL-MILOG-SGB-PLAN.md) · Stack: [`SUPERKICHEL-GEX-PLAN.md`](SUPERKICHEL-GEX-PLAN.md) · Desktop-Suche: [`KI-AGENT-WEG-A-PLAN.md`](KI-AGENT-WEG-A-PLAN.md) (KA2)  
> UI: [`UI-KLASSENKATALOG.md`](UI-KLASSENKATALOG.md) · Form: [`UI-FORM-REGELN.md`](UI-FORM-REGELN.md)

Stand: **2026-12-06** · Dev: **`ganz-om.de`** · Branch-Empfehlung: `DG/kichel-web-…`  
**KW0–KW8 ✅** (Web-RAG + Whitelist-Fetch + OpenHands SearXNG-MCP + Intent-Flag `needs_web`).

---

## 0. Warum die Antwort „falsch“ war (Ausgangslage → Ist nach KW4)

| Schicht | Ausgangslage | Ist (nach KW0–KW4b) |
|---------|--------------|---------------------|
| **Qwen / Ollama** | Nur `phrase` aus gelieferten Fakten — **kein** Netz | unverändert: kein Modell-Internet; braucht PHP-Fakten |
| **Kichel RAG** | CRM-Hilfe + GII + RII-Pilot + MiLoG/SGB offline | plus **Web-Fallback** bei Trigger (KW3) · Budget Prefer-Domains (KW3c) |
| **SearXNG** | GEX `127.0.0.1:8080` · nur Desktop Cline (KA2) | + CRM-Proxy `search.ganz-soft.de` (KW1c) · Client/Trigger/Merge (KW2–KW3) · Dev-Smoke (KW4) |
| **OpenHands** | Programmieren (`/superkihel` → Agent) | **KW7 ✅** SearXNG-MCP `127.0.0.1:8811` (wie KA2c); kein Ersatz für Kichel-Chat |

**Kernaussage:** Qwen braucht Internet nicht „im Modell“, sondern **PHP holt Treffer** (wie bei GII) und übergibt sie als `KichelRagFact`. **Pipeline KW3a–c ✅ · Dev-Smoke KW4a–b ✅ · Abnahme KW5 ✅.**

Beispiel: mit `web_search_enabled` und Offline-Lücke/Freshness liefert Super-Kichel/Widget Quellen mit URL (Prefer-Hosts); ohne Config oder ohne Trigger bleibt Offline-Verhalten.

---

## 1. Zielbild (verbindlich)

| Schicht | Aufgabe | Wer |
|---------|---------|-----|
| **Verstehen** | Intent inkl. „Rechts-/Arbeits-/Steuerfrage braucht Live?“ | PHP (Regeln zuerst; optional später KI0-Parser) |
| **Suchen offline** | CRM + Statute/Caselaw wie bisher | `KichelRetriever` |
| **Suchen online** | Nur bei Bedarf / schwachem Offline-Treffer | **SearXNG** (self-host, kein API-Key) |
| **Seiten lesen** | Kurztext/Snippet; bei Whitelist-Domains optional Fetch | PHP (+ ggf. Playwright nur später) |
| **Entscheiden / Rechnen** | Beträge, USt, Skonto | **nur PHP** |
| **Formulieren** | Antwort nur aus Fakten | Qwen `phrase` |
| **Nachweisen** | URL + Titel + Abrufzeit in Quellenzeile/Protokoll | CRM |

**Haftung (wie KR/KL):**

- Keine Rechtsaussage nur aus Modellgedächtnis.
- Web-Treffer = Fakten mit `source_label` / URL / Stand — sonst „nicht gesichert“.
- Preferierte Domains: `gesetze-im-internet.de`, `rechtsprechung-im-internet.de`, `bundesfinanzministerium.de`, `bmas.de`, `destatis.de`, `zoll.de`, `elster.de`, `datev.de` (Hilfe), eigene CRM-Hilfe — Blog/SEO-Seiten nur nachrangig oder gar nicht.
- Endnutzer: keine Plan-Codes (`KW2` …).

**Fremdsoftware (global):** **legal · kostenlos · ohne Anmeldung · ohne Cloud-API-Key/Limits** · self-host — Brave/Tavily verworfen (SKB0 / Weg A · [`AGENTS.md`](../AGENTS.md) §5).

---

## 2. Arbeitsweise

| Regel | Bedeutung |
|-------|-----------|
| **1 ID = 1 Chat** | Nur freigegebene Mini-ID |
| **Pipeline wiederverwenden** | Offline-RAG zuerst → Web als **Zusatz/Fallback** → gleiche `phrase`-Verträge |
| **Kein Parallel-Chat** | Widget und Super-Kichel dieselbe Pipeline (KR7) |
| **Kein Tenant im Kern** | Keine Kundenfirma/Personen in Defaults |
| **CRM nativ** | SearXNG bleibt Docker auf GEX; CRM ruft Proxy/URL |

**Chat-Prompt:**

```text
Nur Mini-ID laut docs/KICHEL-WEB-RECHERCHE-PLAN.md (nur nach Freigabe).
Nur genannte Datei(en)/Checkliste. Kein Fine-Tuning. Kein Brave/Tavily.
```

---

## 3. Mini-IDs (KW)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| **KW0** | Plan + Abgrenzung + Haken TODOS | 🟢 | [x] 2026-12-05 |
| **KW1** | Ist-Zugang: CRM/GEX → SearXNG JSON (Proxy-Entscheidung) | 🟢🔴 | [x] KW1a–c ✅ |
| **KW1a** | Lesen: wie `llm.ganz-soft.de` Ollama proxied; SearXNG nur localhost | 🟢 | [x] 2026-12-05 · §4.1 |
| **KW1b** | Entscheidung Doc: HTTPS-Proxy `search.…` **oder** Tunnel-interner Pfad für CRM | 🟢 | [x] 2026-12-05 · §4.3 **Option A** |
| **KW1c** | Ops laut KW1b (nginx/Auth analog llm) — nur nach Freigabe | 🔴 | [x] 2026-12-05 · §4.4 / §4.5 |
| **KW2** | PHP-Client `KichelWebSearch` → SearXNG `format=json` | 🟡 | [x] KW2a–b ✅ |
| **KW2a** | Config (`kichel.local.php`: `web_search_enabled`, URL, Timeout) + Fixtures offline | 🟡 | [x] 2026-12-05 · §4.6 |
| **KW2b** | Selftest JSON→`KichelRagFact` (Titel, Snippet, URL, domain_score) | 🟡 | [x] 2026-12-05 · §4.7 |
| **KW3** | Retriever-Hook: wann Web läuft | 🟡 | [x] KW3a–c ✅ |
| **KW3a** | Trigger: Intent explain/general **und** (Rechts-/Arbeits-/Steuer-Keywords **oder** Offline `not_found`/schwacher Score) | 🟡 | [x] 2026-12-05 · §4.8 |
| **KW3b** | Merge: Web-Fakten hinter Statute/CRM; Ranking + Quellen | 🟡 | [x] 2026-12-05 · §4.9 |
| **KW3c** | Budget: max. N Treffer, Domain-Whitelist/Blacklist, Timeout | 🟡 | [x] 2026-12-05 · §4.10 |
| **KW4** | Super-Kichel/Widget Smoke Dev (`ganz-om.de`) | 🔴 | [x] KW4a–b ✅ |
| **KW4a** | Frage mit Offline-Treffer → Web **nicht** nötig / nicht störend | 🔴 | [x] 2026-12-05 · §4.11 |
| **KW4b** | Frage ohne Offline-Treffer (z. B. aktuelles BMF-/BMAS-Thema) → Quellen mit URL | 🔴 | [x] 2026-12-05 · §4.12 |
| **KW5** | Docs/Haken · Abnahme „Web-RAG stabil“ | 🟢 | [x] 2026-12-05 · §4.13 / §6 |
| **KW6** | Optional: Whitelist-Fetch (HTML→Text) für Top-1–2 URLs | 🟡 | [x] 2026-12-06 · §4.14 |
| **KW7** | Optional: OpenHands + SearXNG-MCP (wie KA2c) für Agent-Recherche | 🟡 | [x] 2026-12-06 · §4.15 |
| **KW8** | Optional: Intent-Flag `needs_web` via KI1 — nur nach KW5 | 🟡 | [x] 2026-12-06 · §4.16 |

**Empfohlene Reihenfolge:** KW0 ✅ → KW1a–c → KW2a–b → KW3a–c → KW4a–b → KW5 → KW6 → KW7 → KW8.

---

## 4. KW1 — Zugang

SearXNG bindet **`127.0.0.1:8080`** (außen zu). CRM-Instanzen (All-Inkl) erreichen das **nicht** direkt — analog Ollama brauchte **`llm.ganz-soft.de`**.

### 4.1 KW1a — Ist (2026-12-05, nur lesen) ✅

**Scope:** Muster `llm.ganz-soft.de` dokumentieren · SearXNG-Erreichbarkeit von außen prüfen · **kein** nginx/Cert/Config-Schreiben · **keine** KW1b-Entscheidung.

#### A — Ollama-Proxy-Muster (SKC1, Referenz für KW1b)

| Baustein | Ist |
|----------|-----|
| Upstream | Ollama nur **`127.0.0.1:11434`** (SKB1); öffentlich `:11434` zu |
| nginx | Snippet `ollama-proxy.conf` → `127.0.0.1:11434/` · `proxy_set_header Host 127.0.0.1:11434` (fremder Host → Ollama 403) |
| Schutz | **Path-Secret** unter `/opt/ollama-proxy/` (`path-token`, `crm-base-url`) — Token **nie** in Git/Chat |
| Öffentlicher Host | **`llm.ganz-soft.de`** · A → GEX · eigener vHost · Root **404** (kein CRM) |
| TLS | Let's Encrypt · HTTP→HTTPS |
| CRM-Config | `config/kichel.local.php` → `ollama_url` = `https://llm.ganz-soft.de/<path-token>` · `ollama_enabled` · Modell (z. B. `qwen2.5-coder:14b`) |
| Code | `KichelOllamaClient` liest `ollama_url` und hängt `/api/generate` an — kein Secret im Repo |
| Example | `config/kichel.local.php.example` zeigt nur `http://127.0.0.1:11434` (ohne Token) |
| PC-Zugang parallel | SSH-Tunnel `-L 11434:127.0.0.1:11434` für Cursor/Cline `/v1` |

Quellen: [`SUPERKICHEL-GEX-PLAN.md`](SUPERKICHEL-GEX-PLAN.md) § SKC0c/SKC1 · [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md) § CRM→Ollama.

#### B — SearXNG Ist (SKB2b / KA2)

| Baustein | Ist |
|----------|-----|
| Stack | `/opt/searxng/stack` · Compose · `searxng-core` + Valkey |
| Bind | **`127.0.0.1:8080`** (`SEARXNG_HOST`) |
| JSON | `formats: html, json` · Query ` /search?q=…&format=json` |
| Öffentlich | **kein** HTTPS-Host analog `llm…` · **kein** Path-Token-Proxy |
| CRM | `kichel.local.php(.example)` hat **keine** `web_search_*`-Keys |
| Desktop | Tunnel `-L 8080:…` · Cline MCP `mcp-searxng` (KA2c–d ✅) |

#### C — Außenprobe Cloud-Agent (2026-12-05)

| Check | Ergebnis |
|-------|----------|
| DNS `llm.ganz-soft.de` | löst auf GEX-IPv4 |
| `https://llm.ganz-soft.de/` | **404** `not found` (vHost da, Root leer — erwartet) |
| `https://llm.ganz-soft.de/api/version` ohne Path-Token | **404** (ohne Secret kein Ollama — erwartet) |
| Öffentlich GEX `:11434` | **Timeout** (zu) |
| Öffentlich GEX `:8080` | **Timeout** (zu) |
| `https://agent.ganz-soft.de/` | **401** Basic Auth (OpenHands — Nebenbefund) |
| GEX SSH Live-`127.0.0.1:8080` | **KW1a-Session:** nicht geprüft (Docs zeigten damals noch alten Fingerprint `SHA256:v1atqLF/…`); Localhost-JSON durch **KA2d** (2026-12-04). **Nachzug 2026-12-05:** Cloud-SSH mit Tablet-Key `SHA256:G0wefx5t4ZU1…` → `SSH_OK` ([`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md) §1b) |

#### D — Fazit für KW1b (nur Input, keine Entscheidung)

| Frage | Befund |
|-------|--------|
| Kann All-Inkl-CRM SearXNG heute erreichen? | **Nein** — nur localhost/Tunnel |
| Gibt es schon ein Vorbild? | **Ja** — `llm.ganz-soft.de` + Path-Secret + `kichel.local.php` URL |
| Was fehlt analog? | Eigener Host **oder** anderer Ops-Weg + Config-Keys + PHP-Client (KW2) |
| Optionen | A HTTPS-Proxy · B nur GEX-CRM · C Hilfsdienst → **entschieden in §4.3 (A)** |

### 4.2 KW1 — Optionen (Input für KW1b)

| Option | Idee | Pro | Contra |
|--------|------|-----|--------|
| **A — HTTPS-Proxy** | z. B. `search.ganz-soft.de` → `127.0.0.1:8080` + Auth/Path-Token wie llm | CRM-Config einfach; gleiches Muster wie SKC1 | Ops + Absicherung Pflicht |
| **B — Nur GEX-CRM** | Suche nur wenn CRM auf GEX läuft (shared/localhost) | kein neuer Host | hilft Dev auf All-Inkl / `ganz-soft.de` nicht |
| **C — PHP auf GEX-Hilfsdienst** | kleiner interner Search-Service neben llm | enge Kontrolle | mehr Code |

Desktop-Tunnel bleibt für Weg A / Debug (unabhängig von A/B/C).

### 4.3 KW1b — Entscheidung (2026-12-05) ✅

**Gewählt: Option A — HTTPS-Proxy `search.ganz-soft.de` → `127.0.0.1:8080`**, analog SKC1 (`llm.ganz-soft.de` → Ollama).

| Aspekt | Festlegung |
|--------|------------|
| **Hostname** | **`search.ganz-soft.de`** (eigener A-Record → GEX; nicht Apex/`ganz-om.de`) |
| **Upstream** | SearXNG **`127.0.0.1:8080`** bleibt zu nach außen; nur nginx proxied |
| **Schutz** | **Path-Secret** (wie `/opt/ollama-proxy/`) — z. B. unter `/opt/searxng-proxy/` (`path-token`, `crm-base-url`); Token **nie** in Git/Chat |
| **TLS** | Let's Encrypt · HTTP→HTTPS · Root **404** (kein CRM, keine HTML-UI öffentlich) |
| **CRM-URL (Soll ab KW2a)** | `kichel.local.php` → `web_search_url` = `https://search.ganz-soft.de/<path-token>` · `web_search_enabled` |
| **JSON** | Proxy reicht SearXNG durch; Abfrage `…/search?q=…&format=json` |
| **Desktop** | SSH-Tunnel `-L 8080:…` / Cline MCP **bleibt** (KA2) — parallel, nicht Ersatz |
| **Nicht in KW1b** | kein nginx/DNS/Cert · kein PHP-Client · keine Config-Keys schreiben |

#### Warum A, nicht B/C

| Verworfen | Grund |
|-----------|--------|
| **B — Nur GEX-CRM** | Primärziel ist Dev/All-Inkl (`ganz-om.de`) und Instanzen vor Cutover — localhost auf GEX hilft dort nicht (KW1a-Fazit) |
| **C — Hilfsdienst** | Extra-PHP neben nginx ohne Mehrwert; SKC1-Path-Secret ist geprüft und reicht für JSON-GET |

#### Abgrenzung

| Thema | ID |
|-------|-----|
| DNS + nginx + LE + Path-Token + curl-Smoke | **KW1c** (§4.4) |
| `web_search_*` in Example/Config + PHP-Client | **KW2a–b** |
| Retriever-Trigger / Merge | **KW3** |

### 4.4 KW1c — Ops-Checkliste

Spiegel SKC1b–d; **kein** PHP-Client, **kein** Retriever-Hook.

| Schritt | Inhalt | Abnahme |
|---------|--------|---------|
| **1 DNS** | KAS A `search` → GEX-IPv4 | öffentliche Resolver → GEX |
| **2 nginx** | vHost `search.ganz-soft.de` · Snippet → `127.0.0.1:8080/` · Root 404 | ohne Token: 404 |
| **3 Path-Secret** | `/opt/searxng-proxy/path-token` + `crm-base-url` (nur Server) | Dateirechte root-only; Wert nicht in Docs |
| **4 TLS** | certbot LE · `:443` · HTTP→HTTPS | Cert live · Auto-Renew |
| **5 Smoke** | von außen `https://search.ganz-soft.de/<token>/search?q=test&format=json` | HTTP 200 · JSON mit `results` |
| **6 Negativ** | Root `/` · Pfad ohne Token · öffentliches `:8080` | 404 / Timeout |
| **Nicht** | `kichel.local.php` Keys (KW2a) · `KichelWebSearch` (KW2) · CRM-Code ausrollen |

Quellen-Muster: [`SUPERKICHEL-GEX-PLAN.md`](SUPERKICHEL-GEX-PLAN.md) § SKC1 · [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md).

### 4.5 KW1c — Ist (2026-12-05) ✅

| Baustein | Stand |
|----------|--------|
| **DNS** | KAS A `search` → GEX (gleiche IPv4 wie `llm`) · öffentliche Resolver ok |
| **nginx** | vHost `search.ganz-soft.de` · `snippets/searxng-proxy.conf` → `127.0.0.1:8080/` · Root 404 |
| **Path-Secret** | `/opt/searxng-proxy/` (`path-token` 48 B, `crm-base-url`) · root `600` · Token **nie** in Git/Chat |
| **TLS** | Let's Encrypt `search.ganz-soft.de` · gültig bis **2027-03-05** · HTTP→HTTPS · Auto-Renew |
| **Smoke außen** | mit Token: HTTPS **200** + JSON `results` · Root/ohne Token/falscher Pfad: **404** · öffentliches `:8080`: Timeout |
| **Desktop** | Tunnel/Cline MCP unverändert (KA2) |
| **Nicht** | keine `web_search_*` in `kichel.local.php` (KW2a) · kein PHP-Client |

### 4.6 KW2a — Config + Offline-Fixtures (2026-12-05) ✅

**Scope:** Keys in Example/Config-Leser · SearXNG-JSON-Fixtures · Selftest offline · **kein** Live-HTTP · **kein** Retriever-Hook · **kein** JSON→`KichelRagFact` (KW2b).

| Baustein | Stand |
|----------|--------|
| **Example** | `config/kichel.local.php.example`: `web_search_enabled=false` · `web_search_url=http://127.0.0.1:8080` · `web_search_timeout_seconds=8` (ohne Path-Token) |
| **Soll Dev** | Instanz-`kichel.local.php`: `web_search_url=https://search.ganz-soft.de/<path-token>` · enabled bewusst (nach KW4 oft an) |
| **Code** | `KichelWebSearch` — `isEnabled` / `baseUrl` / `timeoutSeconds` · Fixture-Load · `resultsFromJson` (roh) · `PREFERRED_DOMAINS` / `isPreferredHost` |
| **Fixtures** | `tests/fixtures/kichel/searxng-bmas-mindestlohn.json` · `searxng-empty.json` · `searxng-mixed-domains.json` |
| **Selftest** | `php bin/kichel-web-search-config-selftest.php` |
| **Nicht** | Live-GET gegen Proxy · RagFact-Mapping · Retriever-Trigger |

### 4.7 KW2b — JSON→`KichelRagFact` (2026-12-05) ✅

**Scope:** Mapping Titel/Snippet/URL/`domain_score` · Live-GET soft-fail · Selftest offline · **kein** Retriever-Hook (KW3).

| Baustein | Stand |
|----------|--------|
| **Typ** | `KichelRagFact::TYPE_WEB` · `href` = URL · `body` = Snippet · optional „Stand Abruf“ |
| **Score** | Preferierte Domains `0.9` · sonst `0.35` · in `confidence` + `numbers.domain_score` · Sortierung absteigend |
| **API** | `factsFromJson` / `factsFromResults` · `domainScore` · `fetchJson` / `search` (nur wenn `web_search_enabled`) |
| **Selftest** | `php bin/kichel-web-search-facts-selftest.php` (Fixtures, kein Netz) |
| **Nicht** | Retriever-Trigger/Merge (KW3) · Whitelist-Fetch (KW6) |

### 4.8 KW3a — Trigger-Entscheidung (2026-12-05) ✅

**Scope:** Fach-Entscheidung „Web sinnvoll?“ · Meta am Retriever/Assistant · Selftest offline · **kein** Live-HTTP · **kein** Merge von `TYPE_WEB` in die Antwort (KW3b).

| Baustein | Stand |
|----------|--------|
| **Klasse** | `KichelWebSearchTrigger::decide` → `eligible` / `needed` / `reason` |
| **Intent-Gate** | nur `explain` \| `general` — blockiert `navigate`, `calculate`, Pflichtpfade `legal`/`ledger`/`money` |
| **Freshness (§5.2)** | z. B. aktuell / 2025 / 2026 / Mindestlohn / BMF / Beitragssatz → `eligible` auch bei starkem Offline |
| **Offline-Lücke (§5.1)** | Topic-Keywords **und** `not_found`/schwacher Rank → `offline_gap` |
| **Starkes Offline** | Topic ohne Lücke → `offline_strong` (kein Web; KW4a) |
| **Nonsense** | Offline leer ohne Topic → `no_topic` |
| **Config** | `needed = eligible && web_search_enabled` (Default aus → `needed=false`) |
| **Verdrahtung** | `KichelRetriever` hängt `web_search` an · Assistant durchreicht · `KichelRoleView` Admin-only |
| **Selftest** | `php bin/kichel-web-search-trigger-selftest.php` |
| **Nicht** | `KichelWebSearch::search` im Retriever · Fakten-Merge (KW3b) · Budget/Whitelist (KW3c) |

### 4.9 KW3b — Merge hinter Statute/CRM (2026-12-05) ✅

**Scope:** Bei `web_search.needed` Live-Suche soft-fail · Web-Fakten hinter Offline · Quellen/Action-Links · Selftest offline (Fixture-Inject) · **kein** Domain-Whitelist-Cut (KW3c).

| Baustein | Stand |
|----------|--------|
| **Klasse** | `KichelWebSearchMerge::mergeFacts` / `applyToPack` / `candidatesFromWebFacts` |
| **Reihenfolge** | Offline (Statute/CRM/…) zuerst · Web danach nach `domain_score` |
| **Budget** | `rag_max_facts`; bis **2** Slots für Web reserviert, wenn Treffer da |
| **Dedupe** | nach `href` / `source_ref` |
| **Leerfall** | Offline empty + Web → `path=candidates`, `rank_meta.reason=web_fallback` |
| **Retriever** | `withWebSearchDecision` → Trigger + `applyToPack` (Live nur wenn `needed`) |
| **Quellen** | `KichelRagFact::sourcesForUi` inkl. URL; Action „Quelle öffnen“ |
| **Selftest** | `php bin/kichel-web-search-merge-selftest.php` (Fixtures, Override, kein Netz) |
| **Nicht** | Whitelist/Blacklist/Timeout-Fein (KW3c) · HTML-Fetch (KW6) |

### 4.10 KW3c — Budget / Domains / Timeout (2026-12-05) ✅

**Scope:** max. N Web-Treffer · Prefer-only/Whitelist · Blacklist · Timeout 1–30 s · Slot-Reserve · Selftest · **kein** Dev-Smoke (KW4).

| Baustein | Stand |
|----------|--------|
| **Klasse** | `KichelWebSearchBudget` — `allowsHost` / `filterResults` / `filterFacts` / `timeoutSeconds` / `maxFacts` / `slotReserve` |
| **prefer_only** | Default **true** — nur Preferierte Domains (Plan §1); Blog/SEO raus |
| **Whitelist** | optional `web_search_domain_whitelist` (ersetzt Allow-Liste) |
| **Blacklist** | `web_search_domain_blacklist` — immer verworfen |
| **max N** | `web_search_max_facts` (Default 5) · nach Domain-Filter |
| **Slot-Reserve** | `web_search_slot_reserve` (Default 2) für Merge |
| **Timeout** | `web_search_timeout_seconds` geklemmt **1–30** |
| **Verdrahtung** | Filter in `factsFromResults` + Merge; Timeout über `KichelWebSearch::timeoutSeconds` |
| **Example** | Keys in `config/kichel.local.php.example` |
| **Selftest** | `php bin/kichel-web-search-budget-selftest.php` |
| **Nicht** | Live-Smoke Dev (KW4) · HTML-Fetch (KW6) |

### 4.11 KW4a — Offline-stark → Web still (2026-12-05) ✅

**Scope:** Dev-Smoke `ganz-om.de` (GEX Shared Core) · starke Offline-Treffer · Web **nicht** nötig / nicht störend · **kein** KW4b (Offline-Lücke → URL-Quellen).

| Baustein | Stand |
|----------|--------|
| **Ausrollen** | Shared Core GEX mit KW3a–c · Instanz-`kichel.local.php`: `web_search_enabled=true` · `web_search_url=https://search.ganz-soft.de/<path-token>` (Token nur Server) |
| **Smoke** | `DG_INSTANCE_ROOT=…/instances/ganz-om.de php bin/kichel-kw4a-offline-strong-smoke.php` |
| **Probes** | Kleinunternehmer UStG · GoBD Aufbewahrung · § 1 MiLoG (ohne Freshness-Needle) |
| **Ergebnis** | `reason=offline_strong` · `needed=false` trotz enabled · `fetched=0`/`merged=0` · keine `TYPE_WEB` · Antwort aus Index · Protokoll-IDs |
| **Pipeline** | gleiche Retriever/Assistant-Pfad wie Widget/Super-Kichel (KR7) |
| **Nicht** | Offline-Lücke/URL-Quellen (KW4b) · Abnahme KW5 |

### 4.12 KW4b — BMF/BMAS/Freshness → URL-Quellen (2026-12-05) ✅

**Scope:** Dev-Smoke `ganz-om.de` · Aktualitäts-/BMF-/BMAS-Fragen → Live-Web · ≥1 Quelle mit URL · **kein** KW5-Closeout.

| Baustein | Stand |
|----------|--------|
| **Voraussetzung** | KW4a: `web_search_enabled=true` · Proxy `search.ganz-soft.de` · Prefer-only Domains |
| **Smoke** | `DG_INSTANCE_ROOT=…/instances/ganz-om.de php bin/kichel-kw4b-offline-gap-web-smoke.php` |
| **Probes** | BMAS Mindestlohn 2026 · BMAS Beitragssatz Pflege 2026 · BMF Gutscheine aktuell |
| **Trigger** | `reason=freshness` · `needed=true` · `fetched≥1` / `merged≥1` |
| **Ergebnis** | ≥1 `TYPE_WEB` mit `https://…` · Prefer-Host (bmas.de / bundesfinanzministerium.de) · Assistant `sources`/`action_links` mit URL · Protokoll |
| **Hinweis** | Korpus kann weich mit-matchen; Freshness (§5.2) erzwingt Web trotzdem — Plan-Beispiel BMF/BMAS |
| **Nicht** | Abnahme-Checkliste KW5 · HTML-Fetch (KW6) |

### 4.13 KW5 — Abnahme „Web-RAG stabil“ (2026-12-05) ✅

**Scope:** Checkliste §6 · Docs/Haken TODOS · Offline-Runner · Live-Nachweis = KW4a/KW4b Dev-Smoke · **kein** HTML-Fetch (KW6).

| Baustein | Stand |
|----------|--------|
| **Offline-Runner** | `php bin/kichel-kw5-web-rag-abnahme-selftest.php` — Child-Selftests KW2a–KW3c + §6-Asserts + UI-Guard |
| **GEX Shared** | Temp-`DG_INSTANCE_ROOT` mit `web_search_enabled=false` (+ DB-Locals der Dev-Instanz); Fixtures unter `tests/fixtures/kichel/` (`tests/` liegt nicht im Shared-rsync). Dev-`kichel.local` bleibt an für KW4. |
| **Config aus** | Default/`kichel.local` aus → `needed=false` · `search`/`fetchJson` soft-fail · kein Live-GET |
| **Offline-stark** | Trigger `offline_strong` · Live: KW4a Smoke `ganz-om.de` ✅ |
| **Offline-Lücke / Freshness** | Live: KW4b Smoke → ≥1 Prefer-Host-URL in Quellen/Protokoll ✅ |
| **Money** | Intent `calculate` / Pfad `money` → Web `eligible=false` (keine Snippet-Nachrechnung) |
| **Guard** | `php bin/ui-form-spacing-selftest.php` grün |
| **Verbote** | kein Brave/Tavily/SerpAPI · keine Tenant-Hosts in `KichelWebSearch*` / Example |
| **Nicht** | Whitelist-HTML-Fetch (KW6, später ✅) · OpenHands-MCP (KW7, später ✅) · Intent-LLM `needs_web` (KW8, später ✅) |

### 4.14 KW6 — Whitelist-Fetch HTML→Text (2026-12-06) ✅

**Scope:** Top-1–2 Prefer-/Whitelist-URLs nach SearXNG-Snippet optional als HTML→Fließtext anreichern · Soft-Fail · Default aus · **kein** Scraping aller Treffer · **kein** Playwright · **kein** KW7/KW8.

| Baustein | Stand |
|----------|--------|
| **Klasse** | `KichelWebFetch` — `htmlToText` · `fetchHtml` · `enrichFacts` |
| **Config** | `web_fetch_enabled` (Default **false**) · `web_fetch_max_urls` (0–2, Default 2) · `web_fetch_max_chars` (Default 4000) · optional `web_fetch_timeout_seconds` |
| **Whitelist** | nur Hosts laut `KichelWebSearchBudget::allowsHost` (Prefer-only / Whitelist / Blacklist) |
| **Verdrahtung** | `KichelWebSearchMerge::applyToPack` ruft `enrichFacts` nach Snippet-Suche; Meta `fetch_enabled` / `fetch_max_urls` / `fetch_enriched` |
| **Body** | HTML-Text ersetzt Snippet; bei Fetch-Fehler bleibt Snippet; `numbers.body_source=1` + `fetched_chars` |
| **Selftest** | `php bin/kichel-web-fetch-selftest.php` · Fixtures `web-fetch-bmas-mindestlohn.html` / `web-fetch-blog-noise.html` |
| **Nicht** | Volltext aller Treffer · Blog/SEO · OpenHands-MCP (KW7) · Intent-LLM (KW8) |

### 4.15 KW7 — OpenHands + SearXNG-MCP (2026-12-06) ✅

**Scope:** Agent-Recherche in OpenHands über SearXNG-MCP (Spiegel **KA2c**/Cline) · GEX-Ops + Smoke · **kein** CRM-PHP · **kein** Ersatz für Kichel-Chat · **kein** Brave/Tavily · **kein** KW8.

| Baustein | Stand |
|----------|--------|
| **MCP-Container** | `mcp-searxng-http` · Image `isokoliuk/mcp-searxng` · `--network host` · `restart unless-stopped` |
| **Bind** | **`127.0.0.1:8811`** (UFW ohne 8811; öffentlich zu) · Upstream SearXNG **`127.0.0.1:8080`** |
| **Env** | `SEARXNG_URL=http://127.0.0.1:8080` · `MCP_HTTP_HOST=127.0.0.1` · `MCP_HTTP_PORT=8811` · `MCP_HTTP_STATELESS=true` |
| **OpenHands** | `~/.openhands/settings.json` → `agent_settings.mcp_config.mcpServers.searxng` = `{ "url": "http://127.0.0.1:8811/mcp", "transport": "http" }` |
| **Prompt** | System-Suffix **`[DG-SEARXNG]`**: Web nur über MCP-Tools `searxng_web_search` / `web_url_read`; Browser nicht als Suchersatz |
| **Tools** | `searxng_web_search` · `searxng_search_suggestions` · `searxng_instance_info` · `web_url_read` |
| **Abgrenzung** | Desktop-Cline weiter Tunnel+`npx mcp-searxng` (KA2) · CRM-Web weiter PHP/`search.ganz-soft.de` (KW1–KW6) |
| **Smoke** | `bash bin/kichel-kw7-openhands-searxng-mcp-smoke.sh` (nach `cloud-agent-hetzner-ssh-setup.sh`) |
| **Nicht** | Path-Token-Proxy für 8811 · CRM-Retriever-Hook · Intent-LLM `needs_web` (KW8, später ✅) · OpenHands als Rechts-Chat |

### 4.16 KW8 — Intent-Flag `needs_web` (2026-12-06) ✅

**Scope:** Optionaler Ollama-JSON-Flag `needs_web` (KI1-Schnitt) · Kill-Switch Default aus · Schema-Gate · Soft-Fail → PHP-Trigger · **kein** voller KI1 (Intent/Suchstrings/Normen ersetzen) · **kein** Fine-Tuning · **kein** Brave/Tavily.

| Baustein | Stand |
|----------|--------|
| **Klasse** | `KichelIntentNeedsWeb` — `evaluate` / `parse` / `buildPrompt` |
| **Config** | `intent_needs_web_enabled` (Default **false**) · braucht zusätzlich `ollama_enabled` |
| **JSON** | nur `{"needs_web": true\|false}` — sonst Soft-Fail |
| **Trigger** | additiv: `needs_web=true` → `reason=intent_needs_web` (nach Freshness/Gap); `false` unterdrückt nichts |
| **Sperren** | `navigate` / `calculate` / Pflichtpfade `legal`/`ledger`/`money` bleiben blockiert |
| **PHP-Intent** | `KichelIntent::detect` unverändert (kein Ollama in der Klasse) |
| **Verdrahtung** | `KichelRetriever::withWebSearchDecision` hängt Meta `needs_web` / `needs_web_source` / `needs_web_soft_fail` |
| **Selftest** | `php bin/kichel-kw8-needs-web-selftest.php` · Fixtures `intent-needs-web-*.json` |
| **Nicht** | KI1–3 vollständig öffnen · Intent per LLM ersetzen · Suchstrings/Norm-Hints (weiter geparkt) |

#### Recreate (Ops, ohne Secrets)

```bash
docker rm -f mcp-searxng-http 2>/dev/null || true
docker run -d --name mcp-searxng-http --restart unless-stopped --network host \
  -e SEARXNG_URL=http://127.0.0.1:8080 \
  -e MCP_HTTP_HOST=127.0.0.1 \
  -e MCP_HTTP_PORT=8811 \
  -e MCP_HTTP_STATELESS=true \
  isokoliuk/mcp-searxng:latest
```

OpenHands-UI: neue Conversation nach MCP-Config-Änderung · Tool `searxng_web_search` sichtbar.

---

## 5. KW3 — Trigger (Fach)

Web-Suche **einschalten**, wenn mindestens eines gilt:

1. Offline-Ranking `not_found` oder unter Mindest-Score **und** Frage nach Recht/Steuer/Arbeit/Lohn/SV/USt/GoBD/…  
2. Explizite Aktualitätsmarker: „aktuell“, „2025“, „2026“, „Mindestlohn“, „BMF“, „Beitragssatz“, „Bemessungsgrenze“  
3. Staff-Toggle / Config `web_search_enabled` (Default: an auf Dev nach KW4, sonst bewusst)

Web-Suche **nicht** für:

- reine CRM-Navigation („Wo ist …?“)
- Skonto-/USt-**Berechnung** (Money-Pfad bleibt PHP)
- Buchungsvorschläge ohne Belegkette

---

## 6. Abnahme KW5 („Web-RAG stabil“) ✅ 2026-12-05

- [x] Config aus; Suche aus → Verhalten wie heute — Selftest KW5 + Trigger/Config  
- [x] Config an; Offline-Treffer stark → Antwort weiter aus Index, Web still — **KW4a** Dev-Smoke  
- [x] Config an; Offline leer + Rechtsfrage → ≥1 Quelle mit URL in UI/Protokoll — **KW4b** Dev-Smoke  
- [x] Keine Beträge aus Web-Snippets „nachgerechnet“ durch Qwen — `calculate`/`money` blockiert Web  
- [x] Selftests offline grün · Guard UI unverändert — `kichel-kw5-web-rag-abnahme-selftest` + `ui-form-spacing-selftest`  
- [x] Kein Brave/Tavily · kein Tenant-Hardcode — Scan `KichelWebSearch*` / Example / Prefer-Domains  

---

## 7. Was wir bewusst nicht tun

| Thema | Warum |
|-------|--------|
| Qwen „Internet-Plugin“ / Fine-Tune aufs Web | Haftungs- und Halluzinationsrisiko; widerspricht phrase-Vertrag |
| Brave / Tavily / SerpAPI | Keys, Limits, SKB0 |
| Volltext-Scraping aller Treffer | Rechts/ToS; nur Top-1–2 Whitelist (KW6 ✅), nie alle Treffer |
| Tarifvertrag-Volltexte | wie MS-Plan |
| OpenHands als Ersatz für Kichel-Chat | anderes Produkt (Code); KW7 ✅ nur Zusatz (SearXNG-MCP) |

---

## 8. Sofort nutzbar / parallel

**KW0–KW8 ✅** (Web-RAG + Whitelist-Fetch + OpenHands SearXNG-MCP + Intent-Flag `needs_web`). Parallel / optional:

1. **Desktop:** Tunnel SearXNG + Cline MCP (`searxng_web_search`) — KA2 ✅ (unabhängig vom CRM-Pfad)  
2. **Offline-Korpus pflegen:** GII-Updater / MiLoV-Slug bei neuer Verordnung (MS)  
3. **CRM-Web:** Instanz-`kichel.local.php` mit Proxy-URL + `web_search_enabled` (Dev `ganz-om.de` an); ohne Config → Offline wie früher  
4. **KW6 opt-in:** `web_fetch_enabled=true` (+ max_urls/max_chars) — HTML→Text Top-1–2 Whitelist  
5. **OpenHands:** SearXNG-MCP lokal `127.0.0.1:8811` (KW7 ✅) — Smoke `bin/kichel-kw7-openhands-searxng-mcp-smoke.sh`  
6. **KW8 opt-in:** `intent_needs_web_enabled=true` (+ `ollama_enabled`) — JSON-Flag `needs_web`  

---

## Änderungshistorie

| Datum | Inhalt |
|-------|--------|
| 2026-12-05 | **KW0** Plan: Lücke SearXNG↔Kichel, Mini-IDs KW1–KW8, Abnahme |
| 2026-12-05 | **KW1a ✅** Ist: llm-Proxy-Muster + SearXNG nur localhost; Außenprobe; SSH-Live blockiert (Key) |
| 2026-12-05 | **KW1b ✅** Entscheidung **Option A**: HTTPS-Proxy `search.ganz-soft.de` + Path-Secret analog SKC1; B/C verworfen; KW1c-Checkliste §4.4 |
| 2026-12-05 | **KW1c ✅** Ops: KAS A `search` · nginx Path-Secret · LE HTTPS · Außen-Smoke 200/404; weiter KW2a |
| 2026-12-05 | **KW2a ✅** `web_search_*` Example + `KichelWebSearch` Config/Fixtures offline; Selftest; weiter KW2b |
| 2026-12-05 | **KW2b ✅** JSON→`TYPE_WEB` RagFact + domain_score · Live-GET soft-fail · Selftest; weiter KW3a |
| 2026-12-05 | **KW3a ✅** Trigger `KichelWebSearchTrigger` + Retriever-Meta `web_search`; Selftest; weiter KW3b |
| 2026-12-05 | **KW3b ✅** Merge `KichelWebSearchMerge` hinter Offline + Quellen; Selftest; weiter KW3c |
| 2026-12-05 | **KW3c ✅** Budget Whitelist/Blacklist/max N/Timeout; `KichelWebSearchBudget`; weiter KW4a |
| 2026-12-05 | **KW4a ✅** Dev-Smoke Offline-stark → kein Web (`offline_strong`, fetched=0); Config web_search an; weiter KW4b |
| 2026-12-05 | **KW4b ✅** Dev-Smoke BMF/BMAS/Freshness → TYPE_WEB + URL-Quellen; weiter KW5 |
| 2026-12-05 | Docs-Sync: §0/§8 an Git-Stand KW3a–c + KW4a–b (Pipeline verdrahtet; KW5 Abnahme offen) |
| 2026-12-05 | **KW5 ✅** Abnahme §6 · Runner `kichel-kw5-web-rag-abnahme-selftest` · KW4a/b Live-Nachweis · TODOS; KW6–8 geparkt |
| 2026-12-06 | **KW6 ✅** Whitelist-Fetch `KichelWebFetch` HTML→Text Top-1–2 · Merge-Verdrahtung · Selftest; KW7–8 geparkt |
| 2026-12-06 | **KW7 ✅** OpenHands + `mcp-searxng-http` `:8811` · Settings MCP + `[DG-SEARXNG]` · Smoke `kichel-kw7-…`; KW8 geparkt |
| 2026-12-06 | **KW8 ✅** `KichelIntentNeedsWeb` JSON-Flag · Trigger `intent_needs_web` · Kill-Switch; KI1–3 weiter geparkt |
