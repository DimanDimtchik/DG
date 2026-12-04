# Weg A — Desktop-Agent (Cline/Roo + GEX45-Ollama)

> Stand: **2026-12-04** · Ziel: Du programmierst/recherchierst agentisch ohne Cursor-Auto-Volumen.  
> **Nicht** Kichel/Tablet (das ist Weg B).  
> Server: Ollama nur localhost am GEX · vom PC per SSH-Tunnel → `http://127.0.0.1:11434/v1` (SKB1d) · **Soll-Modell `qwen3-coder:30b-a3b-q4_K_M`** (Fallback Chat: `llama3.1:8b`).  
> **Eine Chat-Session = eine Mini-ID** (KA1 = Kind-IDs KA1a–d).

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
| **KA2** | Websuche: Brave **oder** Tavily API-Key im Plugin · Test: „Suche X, 5 Bulletpoints“ | 🔴 0,5–1 Tag | [ ] |
| **KA3** | Repo-Smoke im DG-Clone: kleine Doc-Datei anlegen lassen (ohne Auto) | 🔴 0,5 Tag | [ ] |
| **KA4** | Laptop gleiche Config · Firewall/URL ok · Kurztest | 🔴 0,5 Tag | [ ] |
| **KA5** | Absicherung 11434 planen/umsetzen (nach Alltag) — siehe `TODOS.md` Ops-Merkposten | 🔴 1–2 Tage | [ ] später |
| **KA6** | Statusnotiz: A grün / Grenzen · Verweis Weg B für Kichel/Tablet | 🟢 0,5 h | [ ] |

**Reihenfolge:** KA0 → KA1a→d → KA2 → KA3 → KA4 · KA5 nach stabil · KA6 Abschluss.

**Chat-Prompt:**  
`Nur Mini-ID KA1d laut docs/KI-AGENT-WEG-A-PLAN.md. Kein Weg B. Kein CRM-Cutover.`

**Nicht im Agent-Chat:** Weg B / Kichel / Super-Kichel-Install · CRM-Cutover · Roo parallel erfinden · Secrets/IPs committen.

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

**Abgrenzung:** Websuche-Keys (Brave/Tavily) = **KA2**. Repo-Datei anlegen = **KA3**. Laptop-Kopie = **KA4**.  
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

## Erfolg

- Agent-Chat ohne Cursor-Auto erledigt eine **Web-Recherche** und eine **Repo-Änderung**.  
- PC + Laptop nutzbar. Tablet bewusst offen (B).

---

## Abgrenzung

| Weg | Wer | Wann |
|-----|-----|------|
| **A** (dieser Plan) | du, Desktop | jetzt |
| **B** | Kichel + Browser/Tablet | nach A oder parallel Spec |
