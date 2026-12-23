# Cloud-Agent / Cursor Browser — Zugänge (DG CRM)

Stand: 2026-12-15

> **Konsolidierter Stand:** [`docs/HANDOFF.md`](HANDOFF.md) · Agent-Rolle: [`AGENTS.md`](../AGENTS.md) · Super-Kichel/GEX: [`SUPERKICHEL-GEX-PLAN.md`](SUPERKICHEL-GEX-PLAN.md)

> **Kein Passwort-SSH.** All-Inkl akzeptiert den Key `id_ed25519_ganzom`. Ein „veraltetes Passwort“ ist normal — der Browser-Agent braucht den **Private Key** als Cursor-Secret. Hetzner GEX45: ebenfalls nur Key (`deploy`), siehe **§1b**.

### Cloud-Agent Toolchain (PHP CLI)

`.cursor/environment.json` installiert beim Environment-Build:

1. `bash bin/cloud-agent-php-setup.sh` — PHP-CLI + mbstring/xml/curl/zip/sqlite/mysql (Ubuntu-Paket, typisch **8.3**; nur für Selftests/Guards im Agent, **nicht** Produktions-PHP 8.5 auf GEX)
2. `bash bin/cloud-agent-ssh-setup.sh || true` — SSH wie bisher

Nach Merge + aktiviertem Build haben neue Cloud-Agents `php` im PATH. Manuell nachziehen: `bash bin/cloud-agent-php-setup.sh`.

---

## 1. Sofort am Handy: Cursor Secrets setzen

1. Öffnen: [cursor.com/dashboard/cloud-agents](https://cursor.com/dashboard/cloud-agents) → **Secrets**
2. Als **Runtime Secrets** anlegen (Werte nicht committen):

| Name | Wert |
|------|------|
| `DG_ALLINKL_SSH_PRIVATE_KEY` | Inhalt von `~/.ssh/id_ed25519_ganzom` (kompletter Key inkl. `BEGIN`/`END`) |
| `DG_ALLINKL_SSH_USER` | **SSH-Benutzer** aus KAS → Tools → SSH-Zugänge: `ssh-XXXXXXX` (**nicht** der KAS-Weblogin!) |
| `DG_ALLINKL_SSH_HOST` | `[login].kasserver.com` |
| `DG_CRM_SSH_HOST` | `dg.ganz-om.de` (optional) |
### Wichtig: SSH-User ≠ KAS-Login

| Feld | Beispielformat | Secret |
|------|----------------|--------|
| **SSH-Benutzer** | beginnt immer mit `ssh-` | `DG_ALLINKL_SSH_USER` |
| **KAS-Login** | `w0217246` | `DG_KAS_LOGIN` (optional, nur KAS-API / FTP-Fallback) |
| **KAS-Passwort** | Weblogin-Passwort | `DG_KAS_AUTH_DATA` (optional, nur FTP-Fallback) |

Häufiger Fehler: KAS-Login in `DG_ALLINKL_SSH_USER` → am PC funktioniert SSH, im Cloud Agent `Permission denied (publickey)`, obwohl der Private Key korrekt ist.

### Deploy vom Cloud-Agent (wie KlarWin — **kein KAS-Passwort**)

All-Inkl/WinSCP: **SFTP + Public Key**, Passwort leer — dieselben Secrets wie SSH (`DG_ALLINKL_SSH_*`). Nutzer sprechen oft von „FTP“, meinen damit **SFTP** (Port 22).

```bash
bash bin/cloud-agent-ssh-setup.sh      # muss SSH_OK ausgeben
bash bin/cloud-agent-sftp-setup.sh     # optional: SFTP-Verzeichnis testen
bash bin/*-via-sftp.sh            # Master dg.ganz-om.de
bash bin/*-via-sftp.sh --all        # + ganz-soft.de, kontur, ganz-om
```

**Kein manueller KAS-Datei-Upload nötig** — KlarWin nach `ganz-soft.de/klarwin/` wurde genauso übertragen (Daten liegen auf dem Server).

Wenn Port 22 **Connection timed out** (All-Inkl-Ticket): weder SSH noch SFTP vom Cloud-Agent — dann PC `deploy.bat` sobald SSH wieder geht, oder optional FTP-Fallback (extra Secrets, siehe unten).

### Optional: FTP-Fallback (Port 21, **nur mit KAS-Passwort**)

Nur wenn du **zusätzlich** Secrets setzen willst — **nicht** für KlarWin nötig gewesen:

| Name | Wert |
|------|------|
| `DG_KAS_LOGIN` | KAS-Weblogin (`w0217246`) |
| `DG_KAS_AUTH_DATA` | KAS-Hauptaccount-Passwort (= FTP-Passwort) |

```bash
bash bin/cloud-agent-ftp-setup.sh
bash bin/deploy-via-ftp.sh --all
```

Optional (nur wenn Agent lokal DB/KAS braucht; sonst reichen SSH + Server-Configs):

| Name | Bedeutung |
|------|-----------|
| `DG_KAS_LOGIN` | KAS-Weblogin (nicht der SSH-User!) |
| `DG_KAS_AUTH_DATA` | KAS-API-Passwort (liegt nur in GitHub Secrets / Server `kas.local.php`) |
| `DG_MASTER_DB_PASSWORD` | DB-Passwort Master-CRM |
| `DG_LIVE_DB_PASSWORD` | DB-Passwort Live-Root |
| `DG_LIVE_DB_NAME` / `DG_LIVE_DB_USER` | `d046f637` |

3. Neuen Cloud-Agent starten (alte Runs haben keine neuen Secrets).
4. Agent soll zuerst ausführen: `bash bin/cloud-agent-ssh-setup.sh`

**Häufige Fehler (2026-08-23 behoben):**

| Symptom | Ursache | Lösung |
|---------|---------|--------|
| `error in libcrypto` | Key im Secret als **eine Zeile** | `cloud-agent-ssh-setup.sh` auf `master` reformatiert automatisch |
| `Permission denied` trotz Key | `DG_ALLINKL_SSH_USER` = KAS-Login statt `ssh-…` | Secret auf SSH-User setzen (nicht `w0217246`) |

**Key vom PC holen** (einmalig, wenn du am Rechner bist):

```powershell
Get-Content $env:USERPROFILE\.ssh\id_ed25519_ganzom -Raw
```

**SSH-User vom PC prüfen** (Wert für `DG_ALLINKL_SSH_USER`):

```powershell
ssh -G allinkl-ganzom | findstr /i "^user "
```

Fingerprint Private Key (Kontrolle): `SHA256:NdD/16ZECAYrAseVb1EruVevqRag0jTOv9NvOVfEUjA` — Kommentar `ganz-om.de (w0217246)` (auf dem Server in `authorized_keys2`).  
`bash bin/cloud-agent-ssh-setup.sh` prüft diesen Fingerprint und lehnt passphrase-geschützte Keys ab.

**Zwei All-Inkl-Accounts** — jeweils die passenden Secrets verwenden:

| Prefix | KAS-Account | Domains (Auszug) | Setup-Skript |
|--------|-------------|------------------|--------------|
| `DG_ALLINKL_*` | `w0217246` | dg.ganz-om.de, ganz-soft.de, kontur-cosmetics.de | `bin/cloud-agent-ssh-setup.sh` |
| `IQ_ALLINKL_*` | `w01f1176` | ma.iqstrom.com, iqstrom.com, iq-strom.de, cloud.iqstrom.com, **office.iqstrom.com** | `bin/cloud-agent-iq-ssh-setup.sh` |

**Live CRM (Instanzen auf GEX):** Code-Upload nur Shared Core — `bash bin/cloud-agent-hetzner-ssh-setup.sh` → `bash bin/*-shared-core.sh` schreibt `master` nur nach `/var/www/dg-crm/shared/` (`Hetzner_*` / `Hetrzner_Host`). Dev-Upload: `bash bin/*-shared-core.sh --dev` schreibt `dev` nur nach `/var/www/dg-crm/dev/`. Seit **KG4** liest `ganz-om.de` den Dev-Baum. Live-Instanzen lesen weiter `shared/`. Der Git-Umbau ist mit **KG5** abgeschlossen. Details §1b · Plan `SHARED-CORE-REST-PLAN.md` · Git-Umbau `HILFE-REST-PLAN.md`.
**All-Inkl `DG_ALLINKL_*`:** nur noch Restpfade (Shop/KlarWin/Orphan), **nicht** Live-CRM-Code.
**IQ-Strom** (CRM `office.iqstrom.com`, Telefonbuch, ma…): `IQ_ALLINKL_*` — nicht verwechseln.
IQ-CRM-Sync: `bash bin/sync-crm-to-iqstrom.sh` (nach beiden SSH-Setups; eigener Weg).

---

## 1b. Hetzner GEX45 — Cursor SSH (SK0b)

Zielserver **GEX45-1** (Phase B / Super-Kichel). SSH-User **`deploy`**, Passwort-Login aus (PB1c). Secrets getrennt von `DG_ALLINKL_*` / `IQ_ALLINKL_*`.

### Runtime Secrets (Cursor Dashboard)

| Name | Wert | Hinweis |
|------|------|---------|
| `Hetzner_user` | `deploy` | SSH-Login auf dem GEX |
| `Hetrzner_Host` | Primäre IPv4 des GEX | **Tippfehler im Secret-Namen** (`Hetrzner` statt `Hetzner`) — so belassen, bis umbenannt und alle Agents angepasst |
| `Hetzner_Private_Key` | Inhalt der **Private**-Key-Datei (inkl. `BEGIN OPENSSH PRIVATE KEY` … `END`) | **Nicht** die `.pub`-Zeile |

Optional später: Secret in `Hetzner_Host` umbenennen und Agent-Skripte nachziehen — nicht Teil von SK0b.

### Welcher Key?

**Aktuell im Cloud-Secret** (Smoke **2026-12-05** → `SSH_OK`): Comment **`hetzner-gex45-cursor-agent-tablet-20261205`**.

Public-Key-Fingerprint zur Kontrolle (zugehörige **`.pub`**, nicht den Private Key posten):

`SHA256:G0wefx5t4ZU1BthTNKdx3K6MRi+lfpmNU9i7IMiuShI` · ED25519 · Comment `hetzner-gex45-cursor-agent-tablet-20261205`

Älterer PC-/Agent-Key (kann parallel in `authorized_keys` stehen; **nicht** der aktuelle Cloud-Secret-Wert): Comment `hetzner-gex45-cursor-agent` · Fingerprint `SHA256:v1atqLF/jX329gWUORfjlsR1yX0srjhnU5i5z4R2Sh8`.

Setup / Smoke:

```bash
bash bin/cloud-agent-hetzner-ssh-setup.sh   # muss SSH_OK + Fingerprint G0wefx5t4ZU1… ausgeben
```

**Passenden Private Key auf dem PC finden** (PowerShell):

```powershell
Get-ChildItem $env:USERPROFILE\.ssh\*.pub | ForEach-Object { ssh-keygen -l -f $_.FullName }
```

Treffer mit dem **aktuellen** Fingerprint/Comment oben → Datei **ohne** `.pub` ist der Private Key. Inhalt als Secret `Hetzner_Private_Key` setzen (kompletter PEM-Block, **ohne Passphrase**). Danach **neuen** Cloud-Agent starten (alte Runs behalten alte Secret-Werte).

### Häufiger Fehler (2026-11-11 · Nachzug 2026-12-05)

| Symptom | Ursache | Lösung |
|---------|---------|--------|
| `Permission denied (publickey)` trotz gesetztem `Hetzner_Private_Key` | Im Secret liegt die **Public**-Key-Zeile (`ssh-ed25519 …`) | Secret durch echten **Private** Key ersetzen |
| Key startet mit `ssh-ed25519` | Das ist immer Public | Private beginnt mit `-----BEGIN OPENSSH PRIVATE KEY-----` |
| Setup: „passphrase-protected“ / BatchMode fail | Secret-Key ist **verschlüsselt** | Unverschlüsselten Private Key setzen (Cloud kann keine Passphrase eingeben) |
| Setup: fingerprint mismatch | Falscher Key im Secret / veralteter Soll-FP in Docs | Fingerprint der `.pub` mit **aktueller** Tabelle oben abgleichen |
| SSH vom PC ok, Cloud nicht | Anderer Key / Secret noch Public / verschlüsselt | Fingerprint + Passphrase-Check wie oben |

### Ohne Private Key (Notfall)

[robot.hetzner.com](https://robot.hetzner.com) → Server GEX45-1 → **Rescue** (neues Root-Passwort nur im Rescue) oder **vKVM**. Details: Hetzner Docs Rescue / vKVM. Danach `authorized_keys` für `deploy` prüfen bzw. Secret korrigieren. **Kein** Passwort/Passphrase in Chats posten.

### Smoke nach Fix

```bash
# erwartet: SSH_OK / whoami=deploy (Host aus Secret, Key aus Secret)
ssh -o BatchMode=yes -o IdentitiesOnly=yes -i ~/.ssh/id_ed25519_hetzner_gex \
  "${Hetzner_user}@${Hetrzner_Host}" 'echo SSH_OK; whoami; hostname'
```

(Key-Datei lokal aus dem Secret materialisieren — Inhalt nie committen.) Plan-Kontext: [`SUPERKICHEL-GEX-PLAN.md`](SUPERKICHEL-GEX-PLAN.md) Gate SSH.

### Ollama vom PC (SKB1d, nach Härten)

Ollama lauscht nur auf **`127.0.0.1:11434`** am GEX; Port 11434 ist in der UFW **zu**. Vom PC:

```powershell
ssh -o IdentitiesOnly=yes -i $env:USERPROFILE\.ssh\id_ed25519_hetzner_agent -N -L 11434:127.0.0.1:11434 deploy@2.29.242.28
```

Cursor Override / Cline: Base URL **`http://127.0.0.1:11434/v1`** · Modell **`qwen3-coder:30b-a3b-q4_K_M`** · Key beliebig (`ollama`). Lokal am PC: Datei oft `id_ed25519_hetzner_agent` — Fingerprint mit §1b abgleichen (Cloud: Tablet-Key `…tablet-20261205`; älterer Agent-Key ggf. parallel).

**KA1b ✅ (2026-12-04):** Cloud-Agent-Tunnel-Smoke `http://127.0.0.1:11434/api/version` → Ollama **`0.40.16`** (HTTP 200); öffentliches `:11434` weiter zu. Details: [`KI-AGENT-WEG-A-PLAN.md`](KI-AGENT-WEG-A-PLAN.md) § KA1b.  
**KA1c ✅ (2026-12-04):** OpenAI-compatible `/v1/models` + `/v1/chat/completions` mit obigen Werten → **`KA1C_OK`**; Extension `saoudrizwan.claude-dev` am PC. Details: Plan § KA1c.

**CRM → Ollama (SKC1 ✅):** Dev nutzt HTTPS-Hostname **`llm.ganz-soft.de`** (path-secret Proxy, LE-Cert). Hostname/IP öffentlich ok; **Path-Token und volle Base-URL nie** in Git/Chat. Cursor-Tunnel oben bleibt der PC-Zugang zu `:11434/v1`.

### SearXNG vom PC (SKB2b / Weg A KA2)

SearXNG lauscht nur auf **`127.0.0.1:8080`** am GEX. Vom PC (ggf. zusammen mit Ollama):

```powershell
ssh -o IdentitiesOnly=yes -i $env:USERPROFILE\.ssh\id_ed25519_hetzner_agent -N -L 8080:127.0.0.1:8080 -L 11434:127.0.0.1:11434 [REDACTED]@[REDACTED]
```

Lokal: UI `http://127.0.0.1:8080/` · JSON `http://127.0.0.1:8080/search?q=…&format=json`. **Kein** Brave/Tavily-Key.  
**KA2b ✅:** UI-Smoke lokal HTTP 200 (Titel SearXNG) · öffentliches `:8080` zu.  
**KA2c ✅:** Cline MCP `npx -y mcp-searxng` mit `SEARXNG_URL=http://127.0.0.1:8080` (kein Search-API-Key) — Plan § KA2c.  
**KA2d ✅:** Suche → 5 Bulletpoints — Plan § KA2d.

**CRM → SearXNG (KW1c ✅ · KW2–KW6 ✅):** HTTPS-Hostname **`search.ganz-soft.de`** (path-secret Proxy analog `llm…`, LE-Cert, Root 404). Token/Base-URL nur unter `/opt/searxng-proxy/` auf GEX — **nie** in Git/Chat. CRM-Keys in `kichel.local.php`: `web_search_enabled` · `web_search_url` · `web_search_timeout_seconds` (1–30) · `web_search_max_facts` · `web_search_prefer_only` · Whitelist/Blacklist · optional KW6 `web_fetch_enabled` / `web_fetch_max_urls` / `web_fetch_max_chars` · optional KW8 `intent_needs_web_enabled` (braucht `ollama_enabled`) — Example ohne Token: `http://127.0.0.1:8080`. PHP: Search/Trigger/Merge/Budget (`KichelWebSearch*`) + Fetch (`KichelWebFetch`) + `KichelIntentNeedsWeb`. Dev `ganz-om.de`: `web_search_enabled=true` · Smoke Offline-stark **KW4a ✅** · BMF/BMAS-URL **KW4b ✅** · Abnahme **KW5 ✅** · Whitelist-Fetch **KW6 ✅** · Intent-Flag **KW8 ✅** (`bin/kichel-kw8-needs-web-selftest.php`). Desktop-Tunnel oben bleibt der PC-/Cline-Zugang.

### OpenHands vom PC (SKP0 / SKB2d)

OpenHands-UI nur lokal auf GEX **`:3000`** (UFW zu). Vom PC parallel zum Ollama-Tunnel:

```powershell
ssh -o IdentitiesOnly=yes -i $env:USERPROFILE\.ssh\id_ed25519_hetzner_agent -N -L 3000:127.0.0.1:3000 -L 11434:127.0.0.1:11434 deploy@2.29.242.28
```

Primär ohne Tunnel: **`https://agent.ganz-soft.de/`** (Basic Auth) · CRM **`/superkihel`** → „Agent öffnen“ (**SKP1e**). Optional Tunnel wie oben → `http://127.0.0.1:3000`. LLM oft serverseitig; bei Tunnel-LLM: Base `http://127.0.0.1:11434/v1`, Modell **`openai/qwen3-coder:30b-a3b-q4_K_M`**. Plan: [`SUPERKICHEL-SKP-PLAN.md`](SUPERKICHEL-SKP-PLAN.md).

**OpenHands → SearXNG-MCP (KW7 ✅):** Container `mcp-searxng-http` auf GEX · nur **`127.0.0.1:8811`** · `SEARXNG_URL=http://127.0.0.1:8080` · OpenHands `mcp_config` HTTP → `http://127.0.0.1:8811/mcp` · Prompt-Suffix `[DG-SEARXNG]`. Kein Brave/Tavily · kein öffentliches `:8811`. Smoke: `bash bin/kichel-kw7-openhands-searxng-mcp-smoke.sh` (nach Hetzner-SSH-Setup). Plan §4.15: [`KICHEL-WEB-RECHERCHE-PLAN.md`](KICHEL-WEB-RECHERCHE-PLAN.md). KW8 geparkt.

---

## 2. GitHub Secrets (Backup, CI)

Im Repo `DimanDimtchik/DG` sind gesetzt:

- `DG_ALLINKL_SSH_PRIVATE_KEY`
- `DG_ALLINKL_SSH_PUBLIC_KEY`
- `DG_ALLINKL_SSH_USER` / `DG_ALLINKL_SSH_HOST` / `DG_CRM_SSH_HOST`
- `DG_KAS_LOGIN` / `DG_KAS_AUTH_DATA`
- `DG_MASTER_DB_PASSWORD` / `DG_LIVE_DB_PASSWORD` / `DG_LIVE_DB_NAME` / `DG_LIVE_DB_USER`

Hinweis: GitHub-Secrets sind **nicht** automatisch in Cursor Cloud Agents. Cursor-Dashboard ist maßgeblich.

---

## 3. Verbindungen (nicht geheim)

| Zweck | Host / Pfad | URL |
|-------|-------------|-----|
| SSH | `ssh-w0217246@w0217246.kasserver.com` (Alias `allinkl-ganzom`) | — |
| Master-CRM | `/www/htdocs/w0217246/dg.ganz-om.de` | https://dg.ganz-om.de |
| Live ganz-soft | `/www/htdocs/w0217246/ganz-soft.de` | https://ganz-soft.de |
| Kontur | `/www/htdocs/w0217246/kontur-cosmetics.de` | (Kundeninstanz) |
| Shop | `/www/htdocs/w0217246/shop.ganz-soft.de` | https://shop.ganz-soft.de |
| Git | `https://github.com/DimanDimtchik/DG.git` | Branch `master` |
| KAS-Login | `w0217246` | KAS-API / Webmail |
| Live-DB | Name/User `d046f637` @ `localhost` | nur auf Server |
| Falscher Key | `id_ed25519_allinkl` → anderes Konto (`w01f1176`) — **nicht** für DG | |

Code-Upload Live-CRM (GEX Shared Core) nach Hetzner-SSH-Setup:

```bash
bash bin/cloud-agent-hetzner-ssh-setup.sh   # muss SSH_OK ausgeben
bash bin/*-shared-core.sh              # master → /var/www/dg-crm/shared/
bash bin/*-shared-core.sh --dev        # dev → /var/www/dg-crm/dev/
```

Das Skript nimmt nur den genannten Stand: Live-Upload nur bei sauberem `master`, Dev-Upload nur bei sauberem `dev`. `--dry-run` zeigt den Lauf ohne Schreiben. PC: `*-shared-core.bat` bzw. `*-shared-core.bat --dev`.

Seit **KG4** (2026-12-23) liest nur die Dev-Instanz `ganz-om.de` `/var/www/dg-crm/dev/`. nginx `sites-enabled/ganz-om.de`: Asset-Alias und `fastcgi_param DG_SHARED_ROOT` zeigen auf den Dev-Baum. Der Instanz-Stub `instances/ganz-om.de/public/index.php` fällt ohne diese Variable ebenfalls auf `/var/www/dg-crm/dev` zurück. Derselbe vHost trägt `crm-gex.ganz-soft.de`; dieser Name liest denselben Dev-Baum. Live-Instanzen, geprüft an `dg.ganz-om.de` und `ganz-soft.de`, behalten Alias und `DG_SHARED_ROOT` auf `/var/www/dg-crm/shared/`. Für `ganz-om.de` gibt es keinen eigenen System-Cron. Ein späterer CLI-Lauf dieser Instanz nimmt `DG_INSTANCE_ROOT=/var/www/dg-crm/instances/ganz-om.de` und den Code unter `/var/www/dg-crm/dev/`. Instanzen sind Hüllen unter `/var/www/dg-crm/instances/` — kein N× Full-Tree-Sync. `bin/sync-crm-from-master.sh` ist für Live **OBSOLET** (PB4c; nur Notfall `DG_PB4C_FORCE_ALLINKL_SYNC=1`).

All-Inkl-SFTP (`bin/*-via-sftp.sh`) betrifft nicht den GEX-Live-Code. Shop bleibt eigenes Projekt unter `shop.ganz-soft.de/` (nicht Shared Core).

**Kichel-Protokoll (Cloud-Agent):** Wenn der Nutzer Kichel-Antworten besprechen will:

```bash
bash bin/cloud-agent-kichel-protocol.sh 30
```

JSON mit Frage/Antwort von **ganz-soft.de** (Live Account-Root). Details: [`KICHEL-PHASE2.md`](KICHEL-PHASE2.md).

**PHP 8.5:** Erst alle Domains im KAS auf 8.5 stellen, dann testen — [`docs/PHP85-TEST-HANDOFF.md`](PHP85-TEST-HANDOFF.md).

---

## 4. Fehlerbehebung SSH im Cloud Agent

### Symptom: `Permission denied (publickey)` — PC geht, Agent nicht

**Diagnose (August 2026):** Der Private Key im Secret war **korrekt** (gleicher Fingerprint wie am PC). Ursache war **`DG_ALLINKL_SSH_USER`**: KAS-Login (~8 Zeichen) statt SSH-User (`ssh-…`).

| Prüfung | Erwartung |
|---------|-----------|
| `DG_ALLINKL_SSH_PRIVATE_KEY` | Fingerprint `SHA256:NdD/16ZECAYrAseVb1EruVevqRag0jTOv9NvOVfEUjA` (Comment `ganz-om.de (w0217246)`), **ohne** Passphrase |
| `DG_ALLINKL_SSH_USER` | beginnt mit `ssh-`, Länge typisch 11–12 Zeichen |
| `DG_ALLINKL_SSH_HOST` | `[login].kasserver.com` |
| IQ-Strom / ma.iqstrom.com | `IQ_ALLINKL_*` + Fingerprint `SHA256:zN+r33nBDFt8bhe9w0VesYsX/T+5jKaDStuxWTKCY5s` · `bash bin/cloud-agent-iq-ssh-setup.sh` → `ssh allinkl-iqstrom` |
| Hetzner GEX45 | `Hetzner_*` / `Hetrzner_Host` · Fingerprint `SHA256:G0wefx5t4ZU1BthTNKdx3K6MRi+lfpmNU9i7IMiuShI` (Tablet-Key) · `bash bin/cloud-agent-hetzner-ssh-setup.sh` |

**Fix:**

1. KAS (Hauptaccount) → **Tools → SSH-Zugänge** → Spalte **SSH-Login** kopieren (`ssh-…`)
2. In Cursor Secrets `DG_ALLINKL_SSH_USER` setzen (nicht den KAS-Weblogin!)
3. Neuen Cloud-Agent starten
4. `bash bin/cloud-agent-ssh-setup.sh` → Ausgabe `SSH_OK`

**Agent-seitig prüfen** (ohne Key-Inhalt anzuzeigen):

```bash
ssh-keygen -l -f ~/.ssh/id_ed25519_ganzom
python3 -c "import os; u=os.environ.get('DG_ALLINKL_SSH_USER',''); print('user ok:', u.startswith('ssh-'), 'len', len(u))"
```

### Symptom: Verbindung klappt, falscher Account (`w01f1176`)

Falscher Key — `id_ed25519_allinkl` / `IQ_ALLINKL_*` statt `id_ed25519_ganzom` / `DG_ALLINKL_*`.

---

## 5. Was der Agent nicht braucht / nicht anfassen soll

- Stripe Live-Keys: bewusst noch nicht aktiv (`shop/config/stripe.local.php`)
- Passwort-Login SSH: deaktiviert bzw. veraltet — nur Key
- `bin/sync-crm-from-master.sh` mit `--delete` gegen Account-Root: **verboten** (Geschwister-Domains)
