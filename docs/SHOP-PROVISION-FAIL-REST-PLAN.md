# Shop Provision-Fail — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Parent: Phase **3** Rest in [`SHOP-TODO.md`](SHOP-TODO.md) (Anbindung KDV).  
> Vorhanden (nicht neu erfinden): Shop-Provision + Idempotenz **NP6 ✅** · Endnutzer-Texte/Mail **NP8 ✅** · Sofort-Provision [`NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md`](NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md) **NP0–NP11 ✅** · KDV API [`KDV-BETREIBER-REST-PLAN.md`](KDV-BETREIBER-REST-PLAN.md).  
> **Nicht** diese Serie: Stripe **live** Keys/Webhook-Ops · Abo-Kundenportal · Willkommenstext · Bestellübersicht UI · ERiC · Baulohn · IQ-Install · Cloud-ESP (Brevo/…).

Stand: **2026-12-18** — **SP0–SP6 ✅** (Closeout).

---

## Fachziel (eine Story)

Kunde hat **bezahlt** (Stripe Checkout ok). Die KDV-Provision (Hülle / Install-URL) schlägt fehl oder ist unerreichbar.  
Dann darf das **nicht still** untergehen: Admin wird benachrichtigt, der Fall bleibt **wiederholbar** (Queue), Idempotenz aus NP6 bleibt erhalten (kein Doppel-Kunde).

### Ist (kurz, Code 2026-12-18)

| Ort | Verhalten |
|-----|-----------|
| Webhook `checkout.session.completed` | `provisionFromSession` · bei Fail → HTTP **500** + JSON-Fehler (Stripe kann selbst retryen) |
| Success-Seite | Best-effort erneuter Provision-Versuch · sonst Hinweis „verzögert“ |
| Erfolg | `markProvisioned` + Log `shop_kdv_link` in `storage/stripe-provisions.json` |
| Fail | Persistenz **SP2 ✅** (`shop/storage/stripe-provision-fail-queue.json` via `enqueueProvisionFail`) · Admin-Alert **SP3 ✅** (einmal je Keys: Log `provision_fail_alert` + `mail()` an Config-Adresse) · Retry-Worker **SP4 ✅** (`bin/shop-provision-fail-retry.php` → `retryPendingProvisionFails`) |

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt **ausführen**.  
2. Den **ganzen** Plan lesen. Andere IDs **nicht** bauen.  
3. Keine Secrets/Stripe-Keys/API-Keys in Git oder Chat.  
4. **Kein Tenant im Kern:** keine Kundenfirmen/Personen in Defaults/UI-Texten — nur Session-/Log-Felder zur Laufzeit.  
5. Keine Plan-Codes (`SP3`, `NP6` …) in Endnutzer-UI.  
6. Reihenfolge **SP0 → SP1 → …** (nicht springen).  
7. Agent: Commit + PR, **nicht** mergen.  
8. Fremdsoftware: Alert nur über **bestehendes** Hosting-Mail / `mail()` / Instanz-SMTP — **kein** Cloud-ESP.  
9. Idempotenz NP6 **nicht** aufweichen: erfolgreiche Keys bleiben „schon provisioniert“.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | Scope = **nur** Fail nach bezahltem Checkout: Alert + Retry-Queue. Nicht Phase 4/5 (Portal, Bestellliste). |
| E2 | Persistenz MVP = Datei unter `shop/storage/` (wie `stripe-provisions.json`) — kein Pflicht-DB-Schema in SP*. |
| E3 | Alert = E-Mail an konfigurierbare Admin-Adresse (`shop` Config, z. B. Support) + Logzeile; Inhalt ohne Secrets, mit Stripe-Session-ID / Fehlerkurztext. |
| E4 | Retry = Worker/CLI oder einfacher Cron-Aufruf gegen Queue; begrenzte Versuche + Backoff; Erfolg → wie NP6 `markProvisioned`. |
| E5 | Stripe-eigenes Webhook-Retry **ergänzen**, nicht ersetzen — Queue greift auch nach Success-Seite-Fail. |
| E6 | Manueller Re-Provision-Button (SHOP-TODO Phase 5) = **nicht** SP*; höchstens als Folge-ID benennen. |
| E7 | Stripe live Keys = Ops parallel, **keine** Mini-ID hier. |

### Status

| ID | Status |
|----|--------|
| SP0 | [x] 2026-12-18 Plan + TODOS/SHOP-TODO-Verweis |
| SP1 | [x] 2026-12-18 Soll Fail-Fall + Abnahme (Docs) |
| SP2 | [x] 2026-12-18 Persist Fail + Queue-Schreiben |
| SP3 | [x] 2026-12-18 Admin-Alert |
| SP4 | [x] 2026-12-18 Retry-Worker + Limits |
| SP5 | [x] 2026-12-18 Offline-Selftest (`bin/shop-sp5-provision-fail-selftest.php`) |
| SP6 | [x] 2026-12-18 Closeout |

Token: 🟢 Docs · 🟡 Code · 🔴 Ops optional

---

## Soll Fail-Fall + Abnahme (SP1)

> Verdichtung **2026-12-18**. Messlatte für SP2–SP5.  
> **Goldstandard:** Zahlung ist ok, Provision scheitert → Fall ist **sichtbar** (Alert), **persistiert** (Queue) und **wiederholbar** — ohne zweiten KDV-Kunden bei späterem Erfolg (NP6).

### Wann ist Fail

Fail gilt nur, wenn Checkout **bezahlt** ist (`checkout.session.completed` bzw. Success-Seite mit gültiger Session) und `provisionFromSession` **nicht** erfolgreich ist.

| Fall | Fail? | Begründung |
|------|-------|------------|
| KDV-API unerreichbar / Timeout / HTTP ≠ 2xx | Ja | Provision fehlt trotz Zahlung |
| Shop-Config: `kdv_provision_url` oder API-Key fehlt | Ja | System kann nicht provisionieren |
| Unvollständige Session-Metadaten (Firma/E-Mail) | Ja | Aufruf bricht ab; Fall darf nicht still bleiben |
| Bereits in `stripe-provisions.json` (Idempotenz-Treffer) | Nein | `ok: true` · kein Queue-Eintrag · kein Alert |
| Ungültige Webhook-Signatur / kein bezahltes Checkout | Nein | Außerhalb Scope (kein bezahlter Fail-Fall) |
| Stripe live Keys fehlen / Testmodus | Ops parallel (E7) | Keine SP*-Abnahme |

Webhook darf weiterhin HTTP 500 bei Fail liefern (Stripe-Retry, E5). Das **ersetzt** Queue/Alert nicht.

### Was speichern (Queue, MVP Datei)

Persistenz unter `shop/storage/` (E2): **`stripe-provision-fail-queue.json`** neben `stripe-provisions.json`.  
Schreiben aus **Webhook** und **Success-Seite** über denselben Weg: `provisionFromSession` → `enqueueProvisionFail` (**SP2 ✅**).

| Feld (Soll) | Inhalt | Nicht speichern |
|-------------|--------|-----------------|
| Keys | Idempotenz-Keys wie NP6 (`cs_…` / `pi_…` / `sub_…`) | Stripe-Secrets, Webhook-Secret, KDV-API-Key |
| Status | `pending` → später `done` / `failed` | — |
| attempts | Start `0`; Worker erhöht (SP4) | — |
| error | Kurzer Fehlertext aus Provision-Ergebnis | Rohe Responses mit Tokens |
| at / next_attempt | Zeitstempel; optional Backoff-Ziel (SP4) | — |
| Payload-Meta | Nur was für erneuten `provisionFromSession`/`callKdvProvision` nötig ist (Session-IDs, Tarif-Meta ohne Secrets) | Passwörter, Bearer-Keys, vollständige Stripe-Payloads |

Doppelter Fail derselben Keys: **kein** zweiter offener Queue-Eintrag (upsert / already-pending).  
Erfolg später: wie NP6 `markProvisioned` + Queue-Eintrag erledigt — Keys bleiben „schon provisioniert“.

### Wann Alert

| Ereignis | Alert? | Hinweis |
|----------|--------|---------|
| Neuer Fail (Keys noch nie alertet) | Ja, **einmal** | E-Mail an konfigurierbare Admin-Adresse + Logzeile (E3, SP3) |
| Erneuter Fail derselben Keys (Webhook-/Success-Retry) | Nein (kein Spam) | Queue-Update reicht; Alert bleibt einmalig |
| Retry-Worker Erfolg | Nein (Erfolgspfad) | optional Log |
| Dauerfail nach Max-Versuchen (`failed`) | Optional Zweit-Alert | SP4; Inhalt weiter ohne Secrets |

Alert-Inhalt: Stripe-Session-ID (bzw. Primär-Key), Fehlerkurztext, Hinweis auf Queue — **keine** Secrets, keine Plan-Codes in Endnutzer-Texten (Admin-Mail zählt als Betriebsmail, trotzdem keine Keys).  
Kanal: bestehendes Hosting-Mail / `mail()` / Shop-SMTP — **kein** Cloud-ESP (E3, Regel 8).

### Retry (Soll für SP4)

1. Worker/CLI/Cron liest `pending`-Einträge.  
2. Begrenzte Versuche + Backoff.  
3. Erneut provisionieren; bei Erfolg → `markProvisioned` + Status `done`.  
4. Bei Exhaustion → Status `failed` (+ optional Zweit-Alert).  
5. Stripe-Webhook-Retry bleibt parallel (E5); Queue greift auch, wenn Success-Seite scheitert.

### Abnahmekriterien (Checkliste)

| # | Kriterium | Prüfen in |
|---|-----------|-----------|
| A1 | Nach bezahltem Checkout und Provision-Fail existiert ein persistenter Queue-Eintrag (Datei). | SP2 · SP5 |
| A2 | Webhook-Fail und Success-Seiten-Fail schreiben denselben Queue-Weg. | SP2 |
| A3 | Admin erhält genau **einen** Alert pro neuem Session-Key-Fail (kein Alert-Sturm bei Stripe-Retries). | SP3 · SP5 |
| A4 | Alert/Log ohne Secrets; mit Session-ID + Fehlerkurztext. | SP3 · SP5 |
| A5 | Retry bringt offenen Fall zum Erfolg → `markProvisioned`; doppelter Lauf legt keinen zweiten KDV-Kunden an. | SP4 · SP5 |
| A6 | Nach Max-Versuchen Status `failed`; Fall bleibt nachvollziehbar (nicht still gelöscht). | SP4 · SP5 |
| A7 | Schon provisionierte Keys: kein Fail-Queue, kein Alert. | SP2 · SP5 |
| A8 | Kein Stripe-live in SP*; kein Cloud-ESP; kein manueller Re-Provision-Button (Phase 5 / E6). | SP1–SP6 Docs/Code |

### Was SP1 bewusst nicht liefert

Kein PHP, keine Queue-Datei, kein Mail-Versand, kein Cron, kein Live-Stripe. Nur Soll und Messlatte — Umsetzung SP2–SP5, Closeout SP6.

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).  
2. **Ganzen** Plan `docs/SHOP-PROVISION-FAIL-REST-PLAN.md` lesen. Danach **nur** die genannte Mini-ID.  
3. Lieferobjekte laut Prompt; keine Secrets committen.  
4. Plan-Statushaken `[x]` + nötige Doc-Verweise.  
5. Commit, Push, Pull-Request. **Nicht mergen.**

---

## Mini-IDs — Tabelle

| ID | Ziel | Token | Prompt |
|----|------|-------|--------|
| **SP0** | Dieser Plan existiert; Verweis in `SHOP-TODO.md` Phase 3 + Zeile in `TODOS.md`. Kein PHP. | 🟢 | unten |
| **SP1** | **Soll** verdichten: Wann Fail · was speichern · wann Alert · Abnahmekriterien (ohne Code). | 🟢 | unten |
| **SP2** | Bei Provision-Fail: Datensatz in Queue-Datei (Session-Keys, Payload-Meta ohne Secrets, Fehler, Versuche=0, `pending`). Webhook/Success schreiben denselben Weg. | 🟡 | unten |
| **SP3** | Admin-Alert einmal pro neuem Fail (idempotent je Session-Key): Mail + Log. Config-Adresse; kein Cloud-ESP. | 🟡 | unten |
| **SP4** | Retry-CLI/Cron: offene Queue-Einträge erneut `provisionFromSession`/`callKdvProvision`; Max-Versuche; bei Erfolg markProvisioned + Queue erledigt; bei Dauerfail Status `failed` + optional Zweit-Alert. | 🟡 | unten |
| **SP5** | Offline-Selftest (`bin/…` oder `shop/bin/…`): Fake-Fail → Queue → Alert-Hook mock → Retry-Erfolg/Idempotenz. | 🟡 | unten |
| **SP6** | Closeout: SP* Haken; SHOP-TODO Phase-3-Zeile `[x]`; TODOS Next. Kein Live-Stripe. | 🟢 | ✅ 2026-12-18 |

---

## Prompts (1:1 kopieren)

### SP0

```
Nur Mini-ID SP0 laut docs/SHOP-PROVISION-FAIL-REST-PLAN.md.
Ganzen Plan lesen. Nur: Plan existiert, Status SP0 [x], Verweise SHOP-TODO + TODOS.
Kein PHP. Kein Live-Ops. PR ohne Merge.
```

### SP1

```
Nur Mini-ID SP1 laut docs/SHOP-PROVISION-FAIL-REST-PLAN.md.
Ganzen Plan lesen. Nur Soll Fail-Fall + Abnahmekriterien (Docs-Abschnitt).
Kein PHP. Status SP1 [x]. PR ohne Merge.
```

### SP2

```
Nur Mini-ID SP2 laut docs/SHOP-PROVISION-FAIL-REST-PLAN.md.
Ganzen Plan lesen. Nur Persist Fail + Queue-Schreiben (Webhook/Success).
Keine Secrets in Git. Status SP2 [x]. PR ohne Merge.
```

### SP3

```
Nur Mini-ID SP3 laut docs/SHOP-PROVISION-FAIL-REST-PLAN.md.
Ganzen Plan lesen. Nur Admin-Alert (Mail/Log, kein Cloud-ESP).
Status SP3 [x]. PR ohne Merge.
```

### SP4

```
Nur Mini-ID SP4 laut docs/SHOP-PROVISION-FAIL-REST-PLAN.md.
Ganzen Plan lesen. Nur Retry-Worker/CLI + Limits + Statusübergänge.
Status SP4 [x]. PR ohne Merge.
```

### SP5

```
Nur Mini-ID SP5 laut docs/SHOP-PROVISION-FAIL-REST-PLAN.md.
Ganzen Plan lesen. Nur Offline-Selftest Queue/Alert/Retry/Idempotenz.
Status SP5 [x]. PR ohne Merge.
```

### SP6

```
Nur Mini-ID SP6 laut docs/SHOP-PROVISION-FAIL-REST-PLAN.md.
Ganzen Plan lesen. Nur Closeout SP* + SHOP-TODO/TODOS.
Kein Live-Stripe. Status SP6 [x]. PR ohne Merge.
```

---

## Serie

**SP0–SP6 ✅ geschlossen.** Kein neuer SP*-Startprompt.  
Weiter: **C3 / IC8–IC11** · LDAP LT9b–d · ERiC/C1 · optional L10.  
Shop Phase 4/5 (Willkommenstext, Bestellübersicht, manueller Re-Provision) bleiben eigene Aufträge. Stripe live Keys = Ops parallel (E7), nicht SP*.

## SP6 — Closeout

> Nur Docs. Kein Live-Stripe. Kein Feature-PHP.  
> **Erledigt 2026-12-18.**

### Checklist

1. [x] Alle SP0–SP6 Statushaken `[x]`.
2. [x] [`SHOP-TODO.md`](SHOP-TODO.md) Phase-3 Fehlerbehandlung `[x]` · Verweis **SP0–SP6 ✅**.
3. [x] [`TODOS.md`](TODOS.md): Shop Provision-Fail geschlossen; Next ohne SP*-Default.
4. [x] Kein Stripe-live in SP* (E7); kein Cloud-ESP; Phase 5 Re-Provision-Button nicht Teil von SP*.

### Kurzfazit SP6

| Feld | Wert |
|------|------|
| Serie | **SP0–SP6 ✅** (Zahlung ok / Provision fail → Queue + Alert + Retry) |
| Persistenz | `shop/storage/stripe-provision-fail-queue.json` (SP2) |
| Alert | einmal je Keys · `mail()` + Log `provision_fail_alert` (SP3) |
| Retry | `bin/shop-provision-fail-retry.php` · Limits/Backoff · `done`/`failed` (SP4) |
| Selftest | `bin/shop-sp5-provision-fail-selftest.php` (SP5) |
| Offen außerhalb SP* | Stripe live Keys/Ops · Shop Phase 4/5 · manueller Re-Provision (E6) |
