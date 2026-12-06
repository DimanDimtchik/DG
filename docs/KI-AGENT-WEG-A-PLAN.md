# Weg A — Desktop-Agent (Cline/Roo + GEX45-Ollama)

> Stand: **2026-12-04** · Ziel: Du programmierst/recherchierst agentisch ohne Cursor-Auto-Volumen.  
> **Nicht** Kichel/Tablet (das ist Weg B).  
> Server: Ollama nur localhost am GEX · vom PC per SSH-Tunnel → `http://127.0.0.1:11434/v1` (SKB1d) · **Soll-Modell `qwen3-coder:30b-a3b-q4_K_M`** (Fallback Chat: `llama3.1:8b`).  
> **Eine Chat-Session = eine Mini-ID** (KA1 = KA1a–d · KA2 = KA2a–d).

**Fremdsoftware (verbindlich, global):** nur **legal · kostenlos · ohne Anmeldung · ohne Cloud-API-Key/Limits** · bevorzugt self-host. Verworfen u. a.: Brave Search, Tavily, Cloud-ESP (Brevo/Postmark/…) und vergleichbare Key-/Abo-Dienste — siehe [`AGENTS.md`](../AGENTS.md) §5 · [`SUPERKICHEL-SKB0-ENTSCHEIDUNG.md`](SUPERKICHEL-SKB0-ENTSCHEIDUNG.md) · Mail: [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md).

---

## Was geht **schon jetzt** (ohne A)

| Nutzung | Geht? |
|---------|--------|
| Cursor-Chat mit Qwen/Llama (Override URL) | ja — Text/Code erklären, skizzieren, kurze Diffs diskutieren |
| Websuche / Browser / Download-Agent | nein — dafür A (oder Cursor-Auto) |
| Tablet / Kichel-Kunden | nein — Weg B |

**Fazit:** Modelle sind **nicht unnutzbar**. Ohne A = günstiger Chat-Assistent. Mit A = Agent inkl. Recherche.

---

## Mini-IDs

| ID | Aufgabe | Geschätzt | Status |
|----|---------|-----------|--------|
| **KA0** | Entscheidung: **Cline** (nicht Roo; Roo optional später) · Doc-Haken hier | 🟢 0,5 h | [x] 2026-11-11 |
| **KA1** | Plugin + Tunnel + Base URL + Modell + Smoke „Hallo“ — Kind-IDs **KA1a–d** | 🔴 0,5–1 Tag | [~] KA1a–c ✅ |
| **KA2** | Websuche **SearXNG** (SKB2b) — Kind-IDs **KA2a–d** · kein Brave/Tavily | 🟢 | [x] KA2a–d ✅ 2026-12-04 |
| **KA3** | Repo-Smoke im DG-Clone: kleine Doc-Datei anlegen lassen (ohne Auto) | 🔴 0,5 Tag | [ ] |
| **KA4** | Laptop gleiche Config · Firewall/URL ok · Kurztest | 🔴 0,5 Tag | [ ] |
| **KA5** | Absicherung 11434 planen/umsetzen (nach Alltag) — siehe `TODOS.md` Ops-Merkposten | 🔴 1–2 Tage | [ ] später |
| **KA6** | Statusnotiz: A grün / Grenzen · Verweis Weg B für Kichel/Tablet | 🟢 0,5 h | [ ] |

**Reihenfolge:** KA0 → KA1a–d → KA2a–d → KA3 → KA4 · KA5 nach stabil · KA6 Abschluss.

**Chat-Prompt:**  
`Nur Mini-ID KA1d laut docs/KI-AGENT-WEG-A-PLAN.md. Kein Weg B. Kein CRM-Cutover.`

**Nicht im Agent-Chat:** Weg B / Kichel / Super-Kichel-Install · CRM-Cutover · Roo parallel erfinden · Brave/Tavily-Keys · Secrets/IPs committen.

---

## KA1 — Cline an GEX-Ollama (Kind-IDs)

Status: `[ ]` offen · `[~]` angefangen · `[x]` erledigt

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| **KA1a** | Install-/Config-Checkliste (Doc): Extension, Provider, Base URL, Modell, Key, Tunnel-Voraussetzung | 🟢 | [x] 2026-12-04 · § KA1a unten |
| **KA1b** | SSH-Tunnel → GEX `11434` · Smoke `http://127.0.0.1:11434/api/version` | 🟢 | [x] 2026-12-04 · § KA1b unten |
| **KA1c** | Cline-Plugin · Provider OpenAI-compatible (Werte aus KA1a) | 🟢 | [x] 2026-12-04 · § KA1c unten |
| **KA1d** | Smoke in Cline: „Hallo“ → Modellantwort · kurz hier abhaken | 🔴 Mensch | [ ] |

**Prompt KA1b:**  
`Nur Mini-ID KA1b laut docs/KI-AGENT-WEG-A-PLAN.md. Tunnel + api/version. Kein Plugin. Kein Weg B.`

**Prompt KA1c:**  
`Nur Mini-ID KA1c laut docs/KI-AGENT-WEG-A-PLAN.md. Cline install + Settings laut KA1a. Kein Websuche-Key (KA2).`

**Prompt KA1d:**  
`Nur Mini-ID KA1d laut docs/KI-AGENT-WEG-A-PLAN.md. Smoke Hallo in Cline. Ergebnis in Plan abhaken.`

### KA1a — Install-/Config-Checkliste (✅ 2026-12-04)

Voraussetzung Ollama-Härte: **SKB1 ✅** (Bind `127.0.0.1:11434`, UFW zu) · Tunnel-Doku: [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md) § Ollama vom PC (SKB1d).  
CRM-Proxy `llm.ganz-soft.de` (**SKC1**) ist **nicht** die Cline-Base-URL — Desktop nutzt den **localhost-Tunnel**.

| Schritt | Soll | Hinweis |
|---------|------|---------|
| 1. Host-App | **VS Code** oder **Cursor** (Cline-Extension) | Roo optional später (KA0) |
| 2. Extension | Marketplace: **Cline** (`saoudrizwan.claude-dev`) | Nur installieren in **KA1c** |
| 3. Tunnel (vor Chat) | SSH `-N -L 11434:127.0.0.1:11434` zum GEX | Fenster offen lassen · Details SKB1d / Cloud-Agent-Access · **KA1b** |
| 4. Provider in Cline | **OpenAI Compatible** (oder „Ollama“ falls angeboten) | OpenAI-API-Pfad `/v1` |
| 5. Base URL | `http://127.0.0.1:11434/v1` | **kein** `https`, **kein** öffentliches Host:11434 |
| 6. Modell | **`qwen3-coder:30b-a3b-q4_K_M`** | Kurzname `qwen3-coder:30b` nur Alias-Idee — in Cline **exakten** `/v1/models`-Tag · Fallback `llama3.1:8b` |
| 7. API-Key | beliebig, z. B. `ollama` | Ollama prüft den Key nicht |
| 8. Erster Chat | Nachricht „Hallo“ | Abnahme = **KA1d** |

**Abgrenzung:** Websuche = **KA2** (SearXNG, kein Brave/Tavily). Repo-Datei anlegen = **KA3**. Laptop-Kopie = **KA4**.  
**Nicht** Cline für Super-Kichel/GEX-Serverstack — dort OpenHands ([`SUPERKICHEL-SKB0-ENTSCHEIDUNG.md`](SUPERKICHEL-SKB0-ENTSCHEIDUNG.md)); Weg A = Desktop parallel.

### KA1b — SSH-Tunnel + `api/version` (✅ 2026-12-04)

**Scope:** nur Tunnel + Version-Smoke. Kein Cline-Plugin (**KA1c**). Kein Weg B. Kein CRM-Cutover.

| Check | Ergebnis |
|-------|----------|
| SSH GEX | `SSH_OK` (Cloud-Agent, Secret-Key) |
| Tunnel | `ssh -N -L 11434:127.0.0.1:11434` → lokal lauscht `127.0.0.1:11434` |
| Smoke | `GET http://127.0.0.1:11434/api/version` → **HTTP 200** · `{"version":"0.40.16"}` |
| Außen `Host:11434` | zu (Timeout) — Härte SKB1 bleibt |
| Modelle (Stichprobe) | u. a. `qwen3-coder:30b-a3b-q4_K_M`, `llama3.1:8b` (für **KA1c**-Modellwahl) |

**PC-Alltag** (weiterhin): PowerShell-Tunnel laut [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md) § Ollama vom PC (SKB1d); Fenster offen lassen, dann dieselbe URL.  
**Nicht:** Base-URL auf `llm.ganz-soft.de` / öffentliches `:11434` · Plugin in diesem Schritt.

### KA1c — Cline + OpenAI-compatible Settings (✅ 2026-12-04)

**Scope:** Extension-ID + Provider-Werte setzen. **Kein** Websuche-Key (**KA2**). **Kein** „Hallo“-Abnahme (**KA1d**). Kein Weg B. Kein CRM-Cutover.

#### PC — einmal installieren

| Schritt | Soll |
|---------|------|
| 1 | Host: **VS Code** oder **Cursor** |
| 2 | Extension **Cline** · ID `saoudrizwan.claude-dev` (Marketplace) |
| 3 | Tunnel aus **KA1b** muss laufen (`127.0.0.1:11434`) |

Optional CLI: `code --install-extension saoudrizwan.claude-dev` bzw. Cursor-Äquivalent.

#### Cline-Settings (OpenAI Compatible)

| Feld | Wert |
|------|------|
| Provider | **OpenAI Compatible** |
| Base URL | `http://127.0.0.1:11434/v1` |
| API-Key | `ollama` (beliebig) |
| Modell | **`qwen3-coder:30b-a3b-q4_K_M`** |
| Fallback | `llama3.1:8b` |

**Nicht:** `https://` · `llm.ganz-soft.de` · öffentliches Host:`11434` · Brave/Tavily.

#### Nachweis Settings-Pfad (Cloud-Agent, Tunnel)

| Check | Ergebnis |
|-------|----------|
| `GET /v1/models` + `Authorization: Bearer ollama` | 9 Modelle, inkl. Soll-Tag |
| `POST /v1/chat/completions` Modell `qwen3-coder:30b-a3b-q4_K_M` | Antwort **`KA1C_OK`** |
| Websuche-Keys | nicht gesetzt (KA2) |

PC: nach Extension-Install dieselben Werte eintragen; Chat-Smoke = **KA1d**.

---

## KA2 — Websuche SearXNG (Kind-IDs)

Status: `[ ]` offen · `[~]` angefangen · `[x]` erledigt

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| **KA2a** | Doc-Korrektur: SearXNG statt Brave/Tavily (Fremdsoftware-Regel) | 🟢 | [x] 2026-12-04 |
| **KA2b** | SSH-Tunnel PC → GEX `8080` · Smoke UI `http://127.0.0.1:8080/` | 🟢 | [x] 2026-12-04 · § KA2b unten |
| **KA2c** | Cline/Agent: Suche auf SearXNG `127.0.0.1:8080` (kein API-Key) | 🟢 | [x] 2026-12-04 · § KA2c unten |
| **KA2d** | Smoke: „Suche X, 5 Bulletpoints“ über SearXNG JSON | 🟢 | [x] 2026-12-04 · § KA2d unten |

**Prompt KA2b:**  
`Nur Mini-ID KA2b laut docs/KI-AGENT-WEG-A-PLAN.md. Tunnel 8080 + UI-Smoke. Kein Cline. Kein Weg B.`

**Prompt KA2c:**  
`Nur Mini-ID KA2c laut docs/KI-AGENT-WEG-A-PLAN.md. Cline/Agent auf SearXNG. Kein Brave/Tavily.`

**Prompt KA2d:**  
`Nur Mini-ID KA2d laut docs/KI-AGENT-WEG-A-PLAN.md. SearXNG-Suche, 5 Bulletpoints. Kein Weg B.`

### KA2 — Soll/Nicht (Korrektur 2026-12-04)

| Soll | Nicht |
|------|--------|
| SearXNG auf GEX (SKB2b), lokal `http://127.0.0.1:8080` · vom PC per SSH-Tunnel wie Ollama | Brave Search API, Tavily, sonstige Dienste mit Anmeldung/API-Key/Limits |

Details SKB2b: [`SUPERKICHEL-GEX-PLAN.md`](SUPERKICHEL-GEX-PLAN.md) · Tunnel-Hinweis: [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md).

### KA2b — Tunnel `:8080` + UI-Smoke (✅ 2026-12-04)

**Scope:** nur Tunnel + UI. Kein Cline (**KA2c**). Kein 5-Bullet-Test (**KA2d** schon erledigt). Kein Weg B. Kein CRM-Cutover.

| Schritt | Soll |
|---------|------|
| 1 | SSH `-N -L 8080:127.0.0.1:8080` zum GEX (optional parallel `-L 11434:…` für Ollama) |
| 2 | Fenster offen lassen |
| 3 | Browser/curl: `http://127.0.0.1:8080/` |

| Check | Ergebnis |
|-------|----------|
| UI | HTTP **200** · Titel **SearXNG** · Suchformular da |
| JSON (Stichprobe) | `GET /search?q=…&format=json` HTTP **200** |
| Außen `:8080` | zu (Timeout) |

PC-Alltag: PowerShell laut [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md) § SearXNG vom PC.

### KA2c — Cline/Agent → SearXNG (✅ 2026-12-04)

**Scope:** Suche ohne Brave/Tavily/API-Key. Voraussetzung: Tunnel **KA2b**. Kein Weg B. Kein CRM-Cutover.

**Weg:** MCP-Server **`mcp-searxng`** (OSS, kein Search-API-Key) → lokale Instanz über Tunnel.

#### Cline MCP (IDE)

1. Cline → **MCP Servers** → **Configure** → **Configure MCP Servers**
2. Eintrag unter `mcpServers` (Node.js ≥ 22, `npx` im PATH):

```json
{
  "mcpServers": {
    "searxng": {
      "command": "npx",
      "args": ["-y", "mcp-searxng"],
      "env": {
        "SEARXNG_URL": "http://127.0.0.1:8080"
      },
      "disabled": false,
      "autoApprove": []
    }
  }
}
```

3. Speichern · MCP neu laden · Tool **`searxng_web_search`** sichtbar  
4. **Nicht** Brave Search / Tavily in Cline aktivieren

#### Nachweis Settings-Pfad (Cloud-Agent)

| Check | Ergebnis |
|-------|----------|
| Paket | `mcp-searxng` npm **2.12.0** (ohne API-Key) |
| `SEARXNG_URL` | `http://127.0.0.1:8080` |
| JSON ohne Auth | `format=json` → Treffer (**40** bei Stichprobe) |
| Fremd-Keys | keine |

PC: nach MCP-Eintrag eine Suchanfrage in Cline (Abnahme-Inhalt schon **KA2d**).

### KA2d — Smoke 5 Bulletpoints (✅ 2026-12-04)

**Scope:** nur SearXNG-Suche → 5 Bulletpoints. Cline-Wiring = **KA2c**. Kein Weg B. Kein CRM-Cutover. Kein Brave/Tavily.

| Check | Ergebnis |
|-------|----------|
| Tunnel | `ssh -N -L 8080:127.0.0.1:8080` → lokal UI HTTP **200** |
| Außen `:8080` | zu (Timeout) |
| Query | `UStG Vorsteuerabzug Voraussetzungen` · `format=json` |
| Treffer | **44** (≥5) |
| Abnahme | 5 Bulletpoints (Titel + Kurztext + URL) |

**5 Bulletpoints (Auszug):**

1. **UStG § 15 Vorsteuerabzug** — Abzugstatbestände / Unternehmensbezug — https://www.gesetze-im-internet.de/ustg_1980/__15.html  
2. **Vorsteuerabzug erklärt** — §§ 15, 15a UStG, Recht auf Abzug bezahlter USt — https://www.buchhaltung-einfach-sicher.de/buchhaltung/vorsteuerabzug  
3. **Grundvoraussetzungen** — inländischer Grundfall, §§ 14, 14a UStG — https://www.haufe.de/id/beitrag/basiswissen-umsatzsteuer-121-grundvoraussetzungen-fuer-den-vorsteuerabzug-nach-15-abs1-nr1-ustg-HI1504221.html  
4. **Vorsteuerabzugsberechtigt** — Unternehmer i. S. d. § 2 UStG, ordnungsgemäße Rechnung — https://onlinebilanz.de/vorsteuerabzugsberechtigt-wer-darf-vorsteuer-ziehen/  
5. **Vorsteuerabzug (Kurs)** — Rechnung als Ausübungsvoraussetzung, Zeitpunkt — https://www.steuerkurse.de/umsatzsteuer-ust/vorsteuerabzug.html  

**KA2 geschlossen:** KA2a–d ✅. Weiter am PC: **KA1d**, dann **KA3**.

---

## PC-Checkliste (aus Cloud-Chats 2026-12-04)

> Für dich am **PC** (nicht Tablet). Cloud hat Tunnel/`/v1`/SearXNG-JSON schon geprüft — am PC einmal klicken/eintragen.

### A — Tunnel (Fenster offen lassen)

PowerShell (Key wie in [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md)):

```powershell
ssh -o IdentitiesOnly=yes -i $env:USERPROFILE\.ssh\id_ed25519_hetzner_agent -N -L 11434:127.0.0.1:11434 -L 8080:127.0.0.1:8080 [REDACTED]@[REDACTED]
```

Kurzcheck: Browser `http://127.0.0.1:11434/api/version` und `http://127.0.0.1:8080/` (SearXNG-UI).

### B — Cline (KA1c / KA1d)

1. Extension **Cline** installieren: `saoudrizwan.claude-dev`
2. Provider **OpenAI Compatible**
3. Base URL: `http://127.0.0.1:11434/v1`
4. API-Key: `ollama` (beliebig)
5. Modell: **`qwen3-coder:30b-a3b-q4_K_M`** (Fallback `llama3.1:8b`)
6. **KA1d:** Chat „Hallo“ → Modellantwort · in Plan abhaken

### C — SearXNG in Cline (KA2c)

1. Tunnel `:8080` läuft (Abschnitt A)
2. Cline → MCP Servers → Configure → Eintrag:

```json
{
  "mcpServers": {
    "searxng": {
      "command": "npx",
      "args": ["-y", "mcp-searxng"],
      "env": { "SEARXNG_URL": "http://127.0.0.1:8080" },
      "disabled": false,
      "autoApprove": []
    }
  }
}
```

3. Node.js ≥ 22 · MCP neu laden · Tool `searxng_web_search`
4. **Kein** Brave/Tavily-Key
5. Optional: eine Suche in Cline (Inhalt schon KA2d)

### D — Noch offen im Plan

| ID | Am PC |
|----|--------|
| **KA1d** | Smoke „Hallo“ in Cline |
| **KA3** | Repo-Smoke: kleine Doc-Datei anlegen lassen |
| **KA4** | Laptop gleiche Config |

---

## Erfolg

- Agent-Chat ohne Cursor-Auto erledigt eine **Web-Recherche** (SearXNG) und eine **Repo-Änderung**.  
- PC + Laptop nutzbar. Tablet bewusst offen (B).

---

## Abgrenzung

| Weg | Wer | Wann |
|-----|-----|------|
| **A** (dieser Plan) | du, Desktop | jetzt |
| **B** | Kichel + Browser/Tablet | nach A oder parallel Spec |
