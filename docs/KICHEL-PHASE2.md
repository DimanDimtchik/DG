# Kichel Phase 2 — Ollama & Regeln

Stand: 2026-09-13 · Branch `cursor/kichel-assistant-1dc6`  
Server-/Inventar-Plan (GEX45, Super-Kichel, Mini-IDs): [`SUPERKICHEL-GEX-PLAN.md`](SUPERKICHEL-GEX-PLAN.md)  
RAG → später Training (Microschritte): [`KICHEL-RAG-TRAINING-PLAN.md`](KICHEL-RAG-TRAINING-PLAN.md) — **KR9 Gate ✅** (KL erlaubt; KT/KP gesperrt)

## Verbindliche Architektur

| Aufgabe | Wer rechnet / entscheidet | Wer formuliert |
|---------|---------------------------|----------------|
| **Geldbeträge** (Skonto, USt, Summen, Fälligkeit) | **PHP** (`KichelMoneyLogic`, CRM-Buchhaltung) | optional Ollama |
| **Fachinhalt** (Was ist Skonto?, Wo einstellen?) | **Wissensbasis** (`KichelKnowledge`) | optional Ollama |
| **Code / DB** | **PHP-Suche** (`KichelCodeSearch`, `KichelSchemaCatalog`) | optional Ollama |
| **Freie Formulierung** | — | **Ollama** (nur mit vorgegebenen Fakten) |

**Ollama darf keine Beträge berechnen oder ändern.**  
Grund: Lokale Modelle verwechseln Fachbegriffe (Skonto als Aufschlag) trotz korrekter Grundrechenarten.

## Ablauf Phase 2

```text
Nutzerfrage
    → KichelAssistant (Phase 1: Regeln, Code, DB)
    → KichelMoneyLogic (falls Betragsfrage → PHP-Ergebnis)
    → strukturierte Fakten (JSON)
    → KichelOllamaClient::phrase() — nur Erklärtext
    → Antwort an UI (Zahlen aus PHP, Text aus Ollama oder Fallback)
```

## Ollama-Anbindung

- Entwicklung Laptop: `http://127.0.0.1:11434` (z. B. via SSH-Tunnel zum GEX, SKB1d)
- **Dev-CRM `ganz-om.de` (All-Inkl, SKC0+SKC1 ✅):** `config/kichel.local.php` mit `ollama_enabled=true` · URL = **HTTPS** nginx path-secret Proxy **`llm.ganz-soft.de`** → Ollama `127.0.0.1:11434` (Port 11434 bleibt zu). Token/Base-URL nur Server-lokal unter `/opt/ollama-proxy/` — **nicht** committen.
- Konfiguration: `config/kichel.local.php` (Beispiel: `config/kichel.local.php.example`)
- Modus `ollama_enabled = false` → Phase 1 wie bisher (regelbasiert)
- Plan: [`SUPERKICHEL-GEX-PLAN.md`](SUPERKICHEL-GEX-PLAN.md) SKC0 · SKC1a–d · SKD0

## Getestete Modelle (Laptop)

| Modell | Lauffähig | Für Kichel |
|--------|-----------|------------|
| llama3.1:8b | ja | Formulierung |
| qwen2.5-coder:7b | ja | Code-Kontext |
| qwen2-math:7b | ja | **nicht** für Skonto-Fachlogik |
| qwen2.5:32b | GPU OOM | erst Server mit mehr RAM |

## Implementierung im Repo

| Datei | Rolle |
|-------|--------|
| `src/Kichel/KichelMoneyLogic.php` | Beträge in PHP |
| `src/Kichel/KichelOllamaClient.php` | Ollama nur `phrase()` / `compose()`, Fakten unveränderlich |
| `src/Kichel/KichelRagFact.php` | KR2: einheitliches `facts[]`-Schema + Fallback ohne Ollama |
| `src/Kichel/KichelRetriever.php` | KR3: eine Abrufkette (Pflichtpfade → Suche → Budget → Fakten) |
| `src/Kichel/KichelCorpus.php` | KR4: Chunks Knowledge/Nav/Media + Steuerkurztexte |
| `src/Kichel/KichelGiiImporter.php` | KL1: GII TOC/Whitelist → ZIP → JSONL · Whitelist: AO/UStG/EStG/HGB + **MS** `MiLoG`/`milog`, `MiLoV5`/`milov5`, `SGB4`/`sgb_4`, `SGB5`/`sgb_5` (`MS_LAWS`; Pilot unverändert) |
| `src/Kichel/KichelGiiXmlParser.php` | KL1: GII-XML → §/Abs.-Chunks (`statute`) |
| `src/Kichel/KichelStatuteIndex.php` | KL2: JSONL-Volltext-Index |
| `src/Kichel/KichelRetriever.php` | KR3 + **KL3:** Statute-Kandidaten aus Index |
| `src/Kichel/KichelGiiUpdater.php` | KL4: TOC-Snapshot/Diff → gezielter Re-Import |
| `src/Kichel/KichelRiiImporter.php` | KL5: RII BFH-Pilot + Themenfilter |
| `src/Kichel/KichelCaselawIndex.php` | KL5: Urteils-Volltext-Index |
| `src/Kichel/data/tax-shorttexts.php` | KR4c: eigene Steuer-Kurztexte (ohne Verlagskommentar) |
| `src/Kichel/data/labor-shorttexts.php` | **MS4:** Lohn-/SV-Orientierung (`labor-milog`, `labor-sv`; keine %-Hardcodes) |
| `bin/kichel-milog-sgb-selftest.php` | **MS3:** Offline Parser/Index/Retriever MiLoG/MiLoV/SGB |
| `bin/kichel-milog-ms6-smoke.php` | **MS6:** Dev-Smoke Mindestlohn/SGB-Proben |
| `tests/fixtures/kichel/gii-milog-mini.xml` u. a. | **MS3a:** Fixtures `milog` / `milov5` / `sgb4` / `sgb5` |
| `src/Kichel/KichelRanker.php` | KR5: Score-Minimum, Top-K, Leerfall-Hinweis |
| `src/Kichel/KichelAssistant.php` | Orchestrierung |
| `MenuRegistry::kichelAliases()` | Such-Aliase Menü/Module (Quelle der Wahrheit) |
| `SettingsRegistry` → `kichel_aliases` | Such-Aliase je Einstellungs-Tab |
| `bin/kichel-nav-alias-selftest.php` | Smoke: Backup/Telefon/… treffen korrekt |
| `src/Kichel/KichelLegalPages.php` | Pflichtseiten mit Ansehen-/Bearbeiten-Links |
| `src/Kichel/KichelProtocolRepository.php` | Anfragen-Protokoll (Admin) |
| Migration **067** | Tabelle `dg_kichel_log` |
| `/app?page=kichel-protokoll` | Protokoll-Ansicht (nur Admin) |
| `bin/kichel-protocol-list.php` | JSON auf dem Server (CLI) |
| `bin/cloud-agent-kichel-protocol.sh` | **Cloud-Agent** holt Protokoll per SSH |

## Cloud-Agent: Protokoll abrufen

Wenn der Nutzer Kichel-Antworten besprechen will, **zuerst Protokoll laden**:

```bash
bash bin/cloud-agent-kichel-protocol.sh 30
```

Ausgabe: JSON mit `query`, `answer`, `username`, `created_at` — dann gezielt Antworten verbessern.
