# Shop Provision-Fail — Mini-ID-Plan (tokenarm)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Parent: Phase **3** Rest in [`SHOP-TODO.md`](SHOP-TODO.md) (Anbindung KDV).  
> Vorhanden (nicht neu erfinden): Shop-Provision + Idempotenz **NP6 ✅** · Endnutzer-Texte/Mail **NP8 ✅** · Sofort-Provision [`NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md`](NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md) **NP0–NP11 ✅** · KDV API [`KDV-BETREIBER-REST-PLAN.md`](KDV-BETREIBER-REST-PLAN.md).  
> **Nicht** diese Serie: Stripe **live** Keys/Webhook-Ops · Abo-Kundenportal · Willkommenstext · Bestellübersicht UI · ERiC · Baulohn · IQ-Install · Cloud-ESP (Brevo/…).

Stand: **2026-12-18** — **SP0 ✅** · **SP1–SP6** offen.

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
| Fail | **kein** persistenter Fail-Datensatz · **kein** Admin-Alert · **keine** eigene Retry-Queue |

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
| SP1 | [ ] Soll Fail-Fall + Abnahme (Docs) |
| SP2 | [ ] Persist Fail + Queue-Schreiben |
| SP3 | [ ] Admin-Alert |
| SP4 | [ ] Retry-Worker + Limits |
| SP5 | [ ] Offline-Selftest |
| SP6 | [ ] Closeout |

Token: 🟢 Docs · 🟡 Code · 🔴 Ops optional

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
| **SP6** | Closeout: SP* Haken; SHOP-TODO Phase-3-Zeile `[x]`; TODOS Next. Kein Live-Stripe. | 🟢 | unten |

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

**Start:** SP0 ✅. Nächster Prompt: **SP1** Soll Fail-Fall.  
Nach SP6: Phase-3-Checkbox in SHOP-TODO erledigt; Phase 4/5 bleiben eigene Aufträge.
