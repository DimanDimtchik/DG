# Super-Kichel / GEX45 — Bestandsaufnahme & Zielbild (tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> **Zielbild ≠ Installationsfreigabe.** Erst Inventar (SKA0), dann Freigabe je Install-ID.  
> Produktlinie: **Kichel** im CRM · Dev-Zielinstanz **`ganz-om.de`** · KI-Backend auf **GEX45-1**.  
> Verwandt: [`KICHEL-PHASE2.md`](KICHEL-PHASE2.md) · [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) · [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md) · [`SERVER-MIGRATION.md`](SERVER-MIGRATION.md)

Stand: **2026-11-12** · Server: **GEX45-1** · HEL1 · Ubuntu 26.04 LTS (PB1 ✅) · CRM-Stack PB2 teilweise

---

## 0. Was „Super-Kichel“ hier heißt

| Schicht | Wo | Rolle |
|---------|-----|--------|
| **Kichel (CRM)** | Instanz-DB + PHP (`src/Kichel/…`) | Regeln, Beträge, Navigation, Protokoll — **GoBD-/Fachlogik bleibt PHP** |
| **Ollama** | GEX45, ideal nur `127.0.0.1:11434` | Nur Formulierung (`KichelOllamaClient::phrase`) |
| **Dev-Oberfläche** | **`ganz-om.de`**, eingeloggt · Seite `/app?page=superkihel` | Skizze: [`SUPERKICHEL-PRODUKT-SKIZZE.md`](SUPERKICHEL-PRODUKT-SKIZZE.md) (SKC0a) |
| **Ops-Hilfen** | nach Freigabe je Mini-ID, oft Docker | SearXNG, Playwright, OpenHands, Comfy — Fremdsoftware **global**: kostenlos/legal/ohne Anmeldung/ohne Cloud-Key · Forgejo **nein** · Cloud-ESP **nein** |

**Kein Tenant im Produktcode:** keine Kundenfirma als Default; Firmendaten nur aus Instanz-Settings/DB. Hosts nur in Ops-Docs.

**Abgrenzung Phase B:** `PB*` = CRM-Umzug All-Inkl → GEX. `SKA*`/`SKB*` = KI-/Assistenten-Stack auf demselben Server — parallel möglich, **ohne** Cutover und **ohne** Produktiv-DNS zu berühren.

---

## 1. Arbeitsweise (verbindlich)

Jeder Mini-Schritt separat:

1. Aufgabe anhand der **ID** identifizieren  
2. **Ist-Zustand** untersuchen — noch nichts ändern  
3. Betroffene Dateien / Serverpfade nennen  
4. Geplante Änderungen, Risiken, Prüfungen beschreiben  
5. Auf **ausdrückliche Freigabe** warten  
6. Nur die freigegebene ID umsetzen — keine Nebenarbeiten, keine Extra-Installationen  
7. Tests / Nachweis  
8. Ergebnis dokumentieren (Haken hier + ggf. Commit)  
9. Erst dann nächste ID  

**Standard-Chat-Prompt:**

```text
Nur Mini-ID SKA0-1 laut docs/SUPERKICHEL-GEX-PLAN.md.
Untersuche zuerst den Ist-Zustand. Ändere noch nichts.
Nenne betroffene Dateien/Pfade, geplante Änderungen, Risiken und Prüfungen.
Warte auf ausdrückliche Freigabe.
```

Nach Freigabe denselben Prompt mit „Freigabe erteilt — nur diese ID umsetzen.“

---

## 2. Token-Stufen

| Symbol | Wann |
|--------|------|
| 🟢 | Doc / Statusnotiz / Checkliste |
| 🟡 | kleines Script oder Config-Beispiel im Repo |
| 🔴 | SSH/Robot am GEX45 · Pakete · systemd · Firewall |

**Gate SSH:** Cloud-Agent braucht gültiges Secret `Hetzner_Private_Key` (**Private** Key zu Comment `hetzner-gex45-cursor-agent-tablet-20261205`, Smoke 2026-12-05) + Host/User. Ohne SSH: SKA0 nur Doc-/Portprobe-Teile, klar als unvollständig markieren.

---

## 3. Parent-IDs

| ID | Thema | Status | Token |
|----|--------|--------|-------|
| SK0 | Dieser Plan + Regeln | [x] 2026-11-11 | 🟢 |
| **SK0b** | Hetzner-Cursor-Secrets in [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md) §1b | [x] 2026-11-11 | 🟢 |
| **SKC0a** | Produkt-Skizze Widget vs. Super-Kichel | [x] 2026-11-11 · [`SUPERKICHEL-PRODUKT-SKIZZE.md`](SUPERKICHEL-PRODUKT-SKIZZE.md) | 🟢 |
| **SKA0-12v** | Inventar-Fazit **vorläufig** (ohne SSH) | [x] 2026-11-11 · [`SUPERKICHEL-INVENTAR-VORLAEUFIG.md`](SUPERKICHEL-INVENTAR-VORLAEUFIG.md) | 🟢 |
| SKA0 | Bestandsaufnahme GEX45 (SKA0-1 … SKA0-12) | [ ] | 🔴🟢 |
| **SKB0** | Entscheidung: was wird wirklich installiert | [x] 2026-11-11 · Nachtrag 2026-11-12 · [`SUPERKICHEL-SKB0-ENTSCHEIDUNG.md`](SUPERKICHEL-SKB0-ENTSCHEIDUNG.md) | 🟢 |
| SKB1 | Härten Ollama — Kind-IDs SKB1a–d | [x] 2026-11-12 | 🔴 |
| **SKB1a** | Ist: Ollama-Bindung, systemd/Env, UFW/11434 — **nur lesen** | [x] 2026-11-12 · siehe §8 | 🔴 |
| **SKB1b** | Ollama auf `127.0.0.1:11434` binden | [x] 2026-11-12 · siehe §8 | 🔴 |
| **SKB1c** | UFW: 11434 von außen zu | [x] 2026-11-12 · siehe §8 | 🔴 |
| **SKB1d** | Nachweis + Cursor-Zugang (Tunnel o. Ä.) | [x] 2026-11-12 · siehe §8 | 🔴 |
| SKB2 | Installationen — **einzeln** Kind-IDs unten | [x] 2026-11-12 (a–e) | 🔴 |
| **SKB2a** | Docker (Engine/Compose) | [x] 2026-11-12 · siehe §8 | 🔴 |
| **SKB2b** | SearXNG (nach SKB2a) | [x] 2026-11-12 · siehe §8 | 🔴 |
| **SKB2c** | Playwright | [x] 2026-11-12 · siehe §8 | 🔴 |
| **SKB2d** | OpenHands (nach SKB2a) | [x] 2026-11-12 · siehe §8 | 🔴 |
| **SKB2e** | ComfyUI | [x] 2026-11-12 · siehe §8 | 🔴 |
| SKC0 | CRM↔Ollama Dev — Kind-IDs SKC0b–e (SKC0a ✅ Skizze) | [x] 2026-11-12 | 🔴🟡 |
| **SKC0b** | Ist Dev: `kichel.local.php` / Ollama-URL — **nur lesen** | [x] 2026-11-12 · siehe §8 | 🔴 |
| **SKC0c** | Weg All-Inkl→GEX-Ollama klären + Config setzen | [x] 2026-11-12 · siehe §8 | 🔴 |
| **SKC0d** | Smoke Kichel/Super-Kichel mit Ollama auf Dev | [x] 2026-11-12 · siehe §8 | 🔴 |
| **SKC0e** | Docs/Haken nachziehen | [x] 2026-11-12 | 🟢 |
| **SKD0** | Docs/Haken nachziehen (nach SKC1) | [x] 2026-11-12 · siehe §9 | 🟢 |
| **SKC1** | TLS für Ollama-Proxy (HTTPS) — Kind-IDs a–d | SKC1a–d | ✅ |
| **SKC1a** | Ist: nginx:80 Proxy · kein :443 · Domain-DNS-Konflikt — **nur lesen** | §9 | ✅ | [x] |
| **SKC1b** | Hostname `llm.ganz-soft.de` + DNS A → GEX `2.29.242.28` | DNS greift | ✅ | [x] |
| **SKC1c** | certbot + nginx `listen 443 ssl` · Proxy nur HTTPS | curl HTTPS version OK | ✅ | [x] |
| **SKC1d** | Dev `kichel.local.php` URL auf HTTPS · Smoke · Docs | Phrase/API OK · Haken | ✅ | [x] |

> **Hinweis ID:** Phase-B-**PB2c4** = TLS für **CRM-Probe-Instanz** auf GEX. Ollama-Proxy-TLS = **SKC1** (hier), nicht denselben PB2c4-Schritt vermischen.

---

## 4. SKA0 — Bestandsaufnahme (Start: SKA0-1)

> Nur lesen/prüfen. **Keine** Installation in SKA0.

| ID | Aufgabe | Abnahme | Token | Status |
|----|---------|---------|-------|--------|
| **SKA0-1** | OS, Version, Architektur (`uname`, `/etc/os-release`, Zeitzone) | Nachweis Ubuntu/Arch/Berlin | 🔴 | [ ] |
| **SKA0-2** | CPU/RAM/Swap, Last-Snapshot | Kernzahlen dokumentiert | 🔴 | [ ] |
| **SKA0-3** | NVMe / Mounts / `df -h` vs. [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) | Soll/Ist Mounts | 🔴 | [x] 2026-12-04 · Separat-Mount ✅ `nvme1n1p1`→`/mnt/data`; RAID `[U_]` bewusst; Detail Disk-Layout § Ist |
| **SKA0-4** | User `deploy`, sudo, SSH-Keys, Passwort-SSH aus | PB1c bestätigt oder Diff | 🔴 | [ ] |
| **SKA0-5** | UFW / offene Ports (außen + `ss` lokal) | Portliste; Ollama-Bindung | 🔴🟢 | [ ] |
| **SKA0-6** | CRM-Stack: nginx, PHP-FPM, MariaDB, certbot (PB2a) | Versionen + Dienststatus | 🔴 | [ ] |
| **SKA0-7** | Docker / Compose / NVIDIA-Container vorhanden? | ja/nein + Version | 🔴 | [ ] |
| **SKA0-8** | GPU-Treiber / `nvidia-smi` | Treiber ja/nein | 🔴 | [ ] |
| **SKA0-9** | **Ollama**: Binary/Service, Version, Bind-Adresse, Modelle | Ist (bekannt: läuft öffentlich — verifizieren) | 🔴🟢 | [ ] |
| **SKA0-10** | Zielbild-Kandidaten: OpenHands, SearXNG, Forgejo, Playwright, Comfy — installiert/laufend? | je Komponente: fehlt / da / nur Zielbild | 🔴 | [ ] |
| **SKA0-11** | Pfade `/var/www/dg-crm`, `/mnt/data` (shared, instances, ollama) | Baum-Kurznotiz | 🔴 | [ ] |
| **SKA0-12** | **Inventar-Fazit** live (nach SKA0-1…11): vorhanden / fehlt / unsicher / später + SKB0 | ersetzt bzw. bestätigt 12v | 🟢 | [ ] |
| **SKA0-12v** | Gleiches Fazit **nur** Außenprobe+Docs | [`SUPERKICHEL-INVENTAR-VORLAEUFIG.md`](SUPERKICHEL-INVENTAR-VORLAEUFIG.md) | 🟢 | [x] 2026-11-11 |

**Kurz Außenprobe** (Detail → 12v-Doc; **nicht** SKA0-12-Abnahme): nginx `1.28.3` · Ollama `0.40.16` + 3 Modelle **öffentlich** `:11434` · Docker-API/OpenHands/SearXNG/Forgejo-typische Ports zu.

---

## 5. Zielbild-Komponenten — **SKB0 ✅** (Nachtrag 2026-11-12)

Kanonsich: [`SUPERKICHEL-SKB0-ENTSCHEIDUNG.md`](SUPERKICHEL-SKB0-ENTSCHEIDUNG.md).

| Komponente | SKB0-Entscheidung |
|------------|-------------------|
| **Ollama** | **Nutzen/härten** (SKB1), nicht neu installieren |
| **Docker** | **Ja** → **SKB2a** |
| **SearXNG** | **Ja** → **SKB2b** |
| **Playwright** | **Ja** → **SKB2c** |
| **OpenHands** | **Ja** → **SKB2d** |
| **ComfyUI** | **Ja** → **SKB2e** |
| **Forgejo** | **Nein** |
| **GPU-Treiber** | nur prüfen (SKA0-8), Install nur mit Freigabe |

PHP-Regel aus Phase 2 bleibt: **Ollama rechnet keine Beträge.** CRM bleibt nativ.

---

## 6. Empfohlene Reihenfolge

1. **SKB0 ✅** · **SKB1 ✅** · **SKB2a–e ✅** · **SKC0 ✅** · **SKU0–8 ✅** · **SKC1a–d ✅** · **SKD0 ✅** (2026-11-12)  
2. optional **SKA0-1…12** Live-Inventar (Bestätigung)  
3. CRM-Probe-HTTPS = **PB2c4** (Phase B, getrennt von Ollama-TLS)  

**Stand:** **SKP0 ✅** · **SKP1a–e ✅** (`https://agent.ganz-soft.de` + Basic Auth · CRM-Button · MCP ohne Auth). Phase-B Cutover geparkt.

**Nicht** parallel zu einer offenen `PB*`-Serverarbeit dieselben Dienste umbauen, ohne das in der Freigabe zu sagen.

---

## 7. Secrets / Zugang (Ops)

Kanonsich: [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md) **§1b** (SK0b).

| Secret / Zugang | Rolle |
|-----------------|--------|
| `Hetzner_user` | `deploy` |
| `Hetrzner_Host` | GEX-IPv4 (Name historisch Tippfehler) |
| `Hetzner_Private_Key` | **muss** OpenSSH-**Private**-Key sein (nicht Public) |
| Robot | Rescue / vKVM bei Schlüsselverlust |

Public-Key-Comment (Cloud aktuell): `hetzner-gex45-cursor-agent-tablet-20261205` · Fingerprint `SHA256:G0wefx5t4ZU1BthTNKdx3K6MRi+lfpmNU9i7IMiuShI` · Smoke 2026-12-05 `SSH_OK`.  
Älter (PC/Agent, ggf. parallel): `hetzner-gex45-cursor-agent` · `SHA256:v1atqLF/jX329gWUORfjlsR1yX0srjhnU5i5z4R2Sh8`.  
Smoke: `bash bin/cloud-agent-hetzner-ssh-setup.sh` (prüft aktuellen Fingerprint + lehnt passphrase-geschützte Secrets ab).

---

## 8. SKB1a — Ist Ollama/UFW (2026-11-12, nur lesen)

SSH: Key `id_ed25519_hetzner_agent` (Fingerprint Docs §7 — Stand SKB1a 2026-11-12; Cloud-Secret seit 2026-12-05 Tablet-Key). Host-Alias `hetzner-gex45` nutzte damals **anderen** Key → `Permission denied`; Agent-Key OK.

| Punkt | Ist |
|-------|-----|
| Version | Ollama **0.40.16** · `/usr/local/bin/ollama` |
| systemd | `active/running` · Unit `/etc/systemd/system/ollama.service` |
| Bind | Drop-in `ollama.service.d/override.conf`: **`OLLAMA_HOST=0.0.0.0:11434`** (später SKB1b → `127.0.0.1`) |
| Models (Nachzug 2026-12-04) | **`OLLAMA_MODELS=/mnt/data/ollama`** (~72G) · siehe [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) |
| Listen | `*:11434` (alle Interfaces) |
| UFW | **aktiv** · **11434/tcp ALLOW Anywhere** (+ v6) · daneben 22/80/443 |
| API lokal | `127.0.0.1:11434` OK |
| API außen | `http://2.29.242.28:11434` OK (öffentlich) |
| Modelle | `qwen2.5-coder:32b`, `qwen2.5-coder:14b`, `llama3.1:8b` |

**Risiko (vor SKB1b):** Ollama weltweit erreichbar (kein Auth).  

### SKB1b — umgesetzt 2026-11-12

| Punkt | Nachher |
|-------|---------|
| Drop-in | `OLLAMA_HOST=127.0.0.1:11434` in `override.conf` |
| Listen | nur `127.0.0.1:11434` |
| Lokal | API OK (`0.40.16`) |
| Außen `2.29.242.28:11434` | **Verbindung fehlgeschlagen** (Bind) |
| UFW 11434 ALLOW | **entfernt** (v4+v6) — SKB1c ✅ |
| Cursor-Override öffentlich | **tot** bis **SKB1d** (Tunnel) |

### SKB1c — umgesetzt 2026-11-12

| Punkt | Nachher |
|-------|---------|
| UFW | nur noch 22 / 80 / 443 (inkl. v6) |
| 11434 ALLOW | gelöscht |
| Ollama lokal | weiterhin OK auf `127.0.0.1:11434` |

### SKB1d — umgesetzt 2026-11-12

Zugang vom PC (ohne öffentliche 11434):

```powershell
ssh -o IdentitiesOnly=yes -i $env:USERPROFILE\.ssh\id_ed25519_hetzner_agent -N -L 11434:127.0.0.1:11434 deploy@2.29.242.28
```

Fenster offen lassen. Cursor Override Base URL: **`http://127.0.0.1:11434/v1`** · Modell **`qwen3-coder:30b`** · Key beliebig (`ollama`).

**Nachweis:** Tunnel-Smoke → `http://127.0.0.1:11434/api/version` = `0.40.16`.  
SSH-Config-Alias `hetzner-gex45` zeigt noch auf anderen Key — für Tunnel den **Agent-Key** nutzen (oder Alias anpassen, eigene Mini-ID).

**SKB1 gesamt ✅** (a–d).

### SKB2a — umgesetzt 2026-11-12

| Punkt | Ist |
|-------|-----|
| Pakete | `docker.io` **29.1.3** · `docker-compose-v2` **2.40.3** (Ubuntu repos) |
| Dienst | `docker` **active/enabled** · Socket nur lokal (`/var/run/docker.sock`) |
| Smoke | `sudo docker run --rm hello-world` OK |
| Gruppe | `deploy` in `docker` (neue SSH-Session → ggf. ohne sudo) |
| UFW | unverändert (22/80/443) · **kein** Docker-TCP-API außen |
| CRM | unberührt (nativ) |

### SKB2b — umgesetzt 2026-11-12

| Punkt | Ist |
|-------|-----|
| Pfad | `/opt/searxng/stack` (offizielles Compose aus searxng/searxng `container/`) |
| Container | `searxng-core` + `searxng-valkey` · `restart: always` |
| Bind | **`127.0.0.1:8080`** (`SEARXNG_HOST`) · außen zu |
| Smoke | UI/Suche lokal HTTP 200 · Suche liefert Treffer |
| JSON-API | in `settings.yml` `formats: html, json` gesetzt — Abnahme JSON ggf. nachziehen |
| Browser vom PC | Tunnel z. B. `-L 8080:127.0.0.1:8080` zusätzlich zum Ollama-Tunnel |

### SKB2c — umgesetzt 2026-11-12

| Punkt | Ist |
|-------|-----|
| Pfad | `/opt/playwright/venv` (Python 3.14 venv) |
| Paket | Playwright **1.65.1** |
| Browser | Chromium (Playwright cache unter `~deploy/.cache/ms-playwright/`) |
| Smoke | headless → `example.com` Titel **Example Domain** |
| Nutzung | `/opt/playwright/venv/bin/python` · CLI `/opt/playwright/venv/bin/playwright` |

### SKB2d — umgesetzt 2026-11-12

| Punkt | Ist |
|-------|-----|
| Image | `docker.openhands.dev/openhands/openhands:1.8` · Container `openhands-app` · `restart unless-stopped` |
| Netz | **`--network host`** (erreicht Ollama `127.0.0.1:11434` ohne Öffnen von 11434) |
| UI | Host Port **3000** · UFW default-deny → von außen Timeout · lokal 200 |
| Daten | `/home/deploy/.openhands` · Helper `/opt/openhands/run-openhands.sh` |
| PC-Zugang | Tunnel `-L 3000:127.0.0.1:3000` → Browser `http://127.0.0.1:3000` |
| LLM in UI | Advanced: Base URL `http://127.0.0.1:11434/v1` · Model **`openai/qwen3-coder:30b`** · Key beliebig |

Hinweis: OpenHands will großen Context; ggf. später `OLLAMA_CONTEXT_LENGTH` (eigene Freigabe). Tool-Qualität lokal ≠ Cloud.

### SKB2e — umgesetzt 2026-11-12

| Punkt | Ist |
|-------|-----|
| Pfad | `/mnt/data/comfy/ComfyUI` (+ venv) · `/opt/comfy` → Symlink · umgezogen 2026-12-04 |
| Torch | **2.15.0+cu132** · CUDA **True** · GPU RTX PRO 4000 Blackwell |
| Dienst | `comfyui.service` · `127.0.0.1:8188` · enable+active |
| Smoke | lokal HTTP 200 · außen nicht erreichbar |
| PC | Tunnel `-L 8188:127.0.0.1:8188` → `http://127.0.0.1:8188` |

**SKB2 gesamt ✅** (a–e).

### SKC0b — Ist Dev Ollama-Config (2026-11-12, nur lesen)

Pfad: `/www/htdocs/w0217246/ganz-om.de`

| Punkt | Ist |
|-------|-----|
| `config/kichel.local.php` | **fehlt** |
| `kichel.local.php.example` | da · `ollama_enabled=false` · URL `http://127.0.0.1:11434` · Model `llama3.1:8b` |
| Code | `src/Kichel/KichelOllamaClient.php` vorhanden |
| Ollama vom All-Inkl-Host | `127.0.0.1:11434` nein · `2.29.242.28:11434` Timeout (SKB1 — erwartet) |
| Folge | **SKC0c** muss Weg All-Inkl→GEX-Ollama lösen (nicht nur Config-Datei kopieren) |

### SKC0c — umgesetzt 2026-11-12

**Entscheidung Weg:** All-Inkl PHP → nginx Reverse-Proxy auf GEX → `127.0.0.1:11434`.  
11434 bleibt zu. SSH outbound All-Inkl→GEX: kein Key. **Nachzug SKC1 ✅:** Proxy unter HTTPS `llm.ganz-soft.de` (CRM-Probe-HTTPS weiter **PB2c4**).

| Punkt | Ist |
|-------|-----|
| Proxy | nginx `snippets/ollama-proxy.conf` · Secret-**Pfad** (Token in `/opt/ollama-proxy/path-token`, Base-URL `/opt/ollama-proxy/crm-base-url`) |
| Dev-Config | `/www/htdocs/w0217246/ganz-om.de/config/kichel.local.php` · `ollama_enabled=true` · Model `qwen2.5-coder:14b` · timeout 120 |
| Smoke | von All-Inkl PHP: `…/api/version` → **200** `0.40.16` |
| Git | **kein** Token/URL-Secret committen |

### SKC0d — umgesetzt 2026-11-12

CLI-Smoke auf Dev `/www/htdocs/w0217246/ganz-om.de`:

| Check | Ergebnis |
|-------|----------|
| `KichelOllamaClient::isEnabled()` | true |
| `phrase()` über Proxy→GEX | OK (~4 s) · Text zurück |
| `KichelAssistant::answer` Skonto-Frage | OK (~1,6 s) · Antwort mit 2,00 / 98,00 |
| Seite `superkihel` | **noch kein Code** auf Dev (nur Skizze SKC0a) — Smoke = Widget/Kichel-Pfad |

### SKC0e — umgesetzt 2026-11-12

Docs nachgezogen: Plan-Haken SKC0b–e · `TODOS.md` · `KICHEL-PHASE2.md` (Ops-Hinweis Proxy, ohne Secret).

**SKC0 gesamt ✅** (a Skizze · b–e Anbindung Dev). **SKU0–8 ✅**. **SKC1a–d ✅**. **SKD0 ✅**. Offen: Phase-B **PB2c4** · optional SKA0 Live-Inventar.

---

## 9. SKC1 — Zerlegung TLS Ollama-Proxy (2026-11-12)

**Warum zerlegen (nicht sofort ausführen):** Öffentliches DNS `ganz-om.de` zeigt auf **All-Inkl**, nicht GEX. Let's Encrypt HTTP-01 für `ganz-om.de` würde All-Inkl treffen → **eigenen Hostnamen** mit A-Record → `2.29.242.28` nötig.

| Kind | Scope | Nicht | Status |
|------|--------|-------|--------|
| **SKC1a** | Ist Proxy/Ports/DNS dokumentieren | kein Cert | ✅ |
| **SKC1b** | Hostname + DNS A → GEX | Cert erst danach | ✅ |
| **SKC1c** | certbot + 443 + optional HTTP→HTTPS nur Proxy-Pfad | CRM-Cutover | ✅ |
| **SKC1d** | `kichel.local.php` HTTPS-URL · Smoke Dev · Docs | Token in Git | ✅ |

### SKC1a — Ist (2026-11-12, nur lesen)

| Punkt | Befund |
|-------|--------|
| **Ports GEX** | `:80` öffentlich · **kein** `:443`-Listener · UFW erlaubt 80+443 |
| **Ollama** | `127.0.0.1:11434` (`OLLAMA_HOST`) · nginx+ollama active |
| **Proxy** | `snippets/ollama-proxy.conf` → `127.0.0.1:11434/` · Path-Secret unter `/opt/ollama-proxy/` |
| **Wo eingebunden** | nur **default_server** (`server_name _`) — **nicht** im CRM-vHost `ganz-om.de` |
| **Erreichbarkeit** | `Host`/IP default → Proxy **200** + `models` · `Host: ganz-om.de` gleicher Pfad → **404** (CRM-vHost ohne Snippet) |
| **CRM-URL-Datei** | `scheme=http` · `host=2.29.242.28` · Path-Token ja (Länge ok, Wert nicht in Docs) |
| **Dev `kichel.local.php`** | `ollama_enabled=1` · `http` · Host `2.29.242.28` · Path-Token ja · Modell `qwen2.5-coder:14b` |
| **DNS öffentlich** | `ganz-om.de` / `dg.ganz-soft.de` / `ganz-soft.de` → **85.13.168.110** (All-Inkl) · **nicht** GEX `2.29.242.28` |
| **Certbot** | 4.0.0 installiert · **kein** `/etc/letsencrypt/live` |

### SKC1b — Hostname + DNS (2026-11-12) ✅

| Punkt | Stand |
|-------|--------|
| **Hostname** | `llm.ganz-soft.de` |
| **KAS** | A `llm` → `2.29.242.28` (Apex A + `*` CNAME unverändert) |
| **Verify** | öffentliche Resolver (z. B. 8.8.8.8) → **2.29.242.28** · lokaler Cache kann kurz All-Inkl zeigen |
| **Nicht** | Certbot / `:443` / `kichel.local.php` (SKC1c/d) |

### SKC1c — TLS Proxy (2026-11-12) ✅

| Punkt | Stand |
|-------|--------|
| **vHost** | `llm.ganz-soft.de` · nur Proxy-Snippet · Root **404** (kein CRM) |
| **Snippet** | `proxy_set_header Host 127.0.0.1:11434` — fremder Host → Ollama **403** |
| **Cert** | Let's Encrypt `llm.ganz-soft.de` · live bis **2027-02-10** · Auto-Renew |
| **Ports** | `:443` + `:80` (HTTP→HTTPS Redirect) |
| **Smoke** | `https://…/api/tags` → **200** + models · Root HTTPS **404** |
| **Nicht** | Dev `kichel.local.php` noch HTTP+IP (**SKC1d**) |

### SKC1d — Dev HTTPS-URL (2026-11-12) ✅

| Punkt | Stand |
|-------|--------|
| **GEX** | `/opt/ollama-proxy/crm-base-url` → `https://llm.ganz-soft.de/…` (Path-Token unverändert) |
| **Dev** | `config/kichel.local.php` · `ollama_url` HTTPS Host `llm.ganz-soft.de` · enabled · Model `qwen2.5-coder:14b` |
| **Smoke** | von All-Inkl: `/api/version` **200** `0.40.16` · `KichelOllamaClient::phrase` OK (~3 s, enthält 98) |
| **Git** | kein Token/URL-Secret committen |

**SKC1 Block ✅.**

### SKD0 — Docs/Haken (2026-11-12) ✅

Nachgezogen ohne Secrets: GEX-Plan-Haken · [`TODOS.md`](TODOS.md) · [`KICHEL-PHASE2.md`](KICHEL-PHASE2.md) (HTTPS `llm.ganz-soft.de`) · [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md) §1b Hinweis CRM-Proxy · UI-/Produkt-Pläne (SKC1 nicht mehr „offen“).

**Nächste ID (Phase B):** **PB2c4** (CRM-Probe-HTTPS) — getrennt.

---

## 10. Verweise

| Datei | Rolle |
|-------|--------|
| [`KICHEL-PHASE2.md`](KICHEL-PHASE2.md) | PHP vs. Ollama |
| [`SUPERKICHEL-PRODUKT-SKIZZE.md`](SUPERKICHEL-PRODUKT-SKIZZE.md) | **SKC0a** Abgrenzung Widget vs. Seite |
| [`SUPERKICHEL-INVENTAR-VORLAEUFIG.md`](SUPERKICHEL-INVENTAR-VORLAEUFIG.md) | **SKA0-12v** Inventar ohne SSH |
| [`SUPERKICHEL-SKB0-ENTSCHEIDUNG.md`](SUPERKICHEL-SKB0-ENTSCHEIDUNG.md) | **SKB0** Install ja/nein |
| [`GEX45-DISK-LAYOUT.md`](GEX45-DISK-LAYOUT.md) | NVMe, `OLLAMA_MODELS` |
| [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md) | CRM-Umzug PB* |
| [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md) | All-Inkl §1 · **Hetzner GEX §1b** |
| [`TODOS.md`](TODOS.md) | Einstiegsliste |

---

## Änderungshistorie

| Datum | Inhalt |
|-------|--------|
| 2026-11-11 | Erstfassung: Workflow + SKA0-1…12 + Zielbild Super-Kichel / `ganz-om.de` / GEX |
| 2026-11-11 | **SK0b** ✅ — Hetzner-Cursor-Secrets in `CLOUD-AGENT-ACCESS.md` §1b |
| 2026-11-11 | **SKC0a** ✅ — Produkt-Skizze `SUPERKICHEL-PRODUKT-SKIZZE.md` |
| 2026-11-11 | **SKA0-12v** ✅ — vorläufiges Inventar `SUPERKICHEL-INVENTAR-VORLAEUFIG.md` |
| 2026-11-11 | **SKB0** ✅ — Entscheidung `SUPERKICHEL-SKB0-ENTSCHEIDUNG.md` |
| 2026-11-12 | **SKB0-Nachtrag** — Docker/SearXNG/Playwright/OpenHands/Comfy = ja (SKB2a–e); Forgejo nein; Cloud-Docs auf master |
| 2026-11-12 | **SKB1a–d** Mini-IDs · **SKB1a ✅** Ist Ollama öffentlich `0.0.0.0` + UFW 11434 open (§8) |
| 2026-11-12 | **SKB1b ✅** Bind `127.0.0.1:11434` — außen tot; UFW-Regel noch da (SKB1c) |
| 2026-11-12 | **SKB1c ✅** UFW 11434 ALLOW entfernt (v4+v6) |
| 2026-11-12 | **SKB1d ✅** SSH-Tunnel + Cursor `127.0.0.1:11434/v1` · SKB1 abgeschlossen |
| 2026-11-12 | **SKC1** TLS-Proxy in **a–d** zerlegt · getrennt von Phase-B PB2c4 |
| 2026-11-12 | **SKC1a ✅** Ist: :80 Proxy nur default_server · kein :443 · DNS Domains→All-Inkl · Dev HTTP+IP |
| 2026-11-12 | **SKC1b** nachgeholt: Hostname `llm.ganz-soft.de` · Ist-A noch All-Inkl · KAS A→GEX offen |
| 2026-11-12 | **SKC1b ✅** KAS A `llm` → `2.29.242.28` · public DNS OK |
| 2026-11-12 | **SKC1c ✅** vHost + LE HTTPS `llm.ganz-soft.de` · Host-Header-Fix · tags 200 |
| 2026-11-12 | **SKC1d ✅** Dev+crm-base → HTTPS `llm.ganz-soft.de` · version/phrase Smoke OK · SKC1 fertig |
| 2026-11-12 | **SKD0 ✅** Docs/Haken nach SKC1 (PHASE2, CLOUD-AGENT, UI/Produkt, TODOS) |
| 2026-11-12 | **SKB2a ✅** docker.io + compose-v2 · hello-world OK · kein API-Port außen |
| 2026-11-12 | **SKB2b ✅** SearXNG Compose unter `/opt/searxng/stack` · nur `127.0.0.1:8080` |
| 2026-11-12 | **SKB2c ✅** Playwright 1.65.1 + Chromium unter `/opt/playwright` · Smoke OK |
| 2026-11-12 | **SKB2d ✅** OpenHands 1.8 host-network · UI :3000 lokal · LLM→Ollama localhost |
| 2026-11-12 | **SKB2e ✅** ComfyUI 0.45 · Torch CUDA · systemd `127.0.0.1:8188` · SKB2 fertig |
| 2026-11-12 | **SKC0b–e** Mini-IDs · **SKC0b ✅** Dev ohne `kichel.local.php` · GEX-Ollama von All-Inkl unerreichbar |
| 2026-11-12 | **SKC0c ✅** nginx path-secret Proxy :80 → Ollama · `kichel.local.php` auf Dev · Smoke 200 |
| 2026-11-12 | **SKC0d ✅** phrase+Assistant Skonto auf Dev OK · Super-Kichel-Seite noch nicht im Code |
| 2026-11-12 | **SKC0e ✅** Docs/Haken · SKC0 Block abgeschlossen |
