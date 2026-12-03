# Mitarbeiter-App Flutter — Vertiefung (tokenarm)

> **Eine Chat-Session = eine Mini-ID.**  
> Parent-Spec: [`MOBILE-APPS-PLAN.md`](MOBILE-APPS-PLAN.md) · Serie **M2** (Backend ✅, Flutter Screens **Vertiefung** MF1–MF6).  
> Kalender-Push **M1d ✅** (2026-12-02) — Geräte-Tabelle/FCM-Service wiederverwenden; **kein** Kalender-Chat mischen.  
> **Nur Plan in diesem Ticket — keine Implementierung ohne Mini-ID-Auftrag.**

Stand: **2026-12-03** · Branch-Empfehlung: `DG/mobile-ma-…`

---

## Fachziel (verbindlich)

| Thema | Regel |
|-------|--------|
| **Ziel** | Flutter `apps/mitarbeiter/` von Skelett → **alltagsfähige** App (Stempel, Konto, Abwesenheit, Schicht, Akte, Profil/Unterschrift) |
| **Rechte** | Nur **eigen** (bestehende Staff-API); HR/Freigaben bleiben im CRM |
| **Auth** | Kennung + Stempeluhr-PIN → Bearer; Token-Refresh; 401 → Login |
| **Instanz** | Basis-URL pro Gerät (Deep-Link/manuell); **kein** Tenant-Hardcode |
| **Push** | Optional Staff-Geräte über bestehende `dg_mobile_push_devices` (`subject_type=staff`, `app_id=mitarbeiter`) |
| **Endnutzer-Texte** | Kurz, verständlich — **keine** Plan-Codes (`MF3`, `M2e` …) in der UI |

### Nicht in diesem Plan

- GPS / Geofencing / Gesichtserkennung  
- Team-Freigaben oder CRM-Login in der App  
- Firebase-/Store-Secrets in Git  
- Store-Veröffentlichung selbst (Mensch/Ops)  
- Kunden-Kalender-App (`apps/kalender/`) — eigener Spec-Pfad  
- Termin-Erinnerung X Stunden vorher (Kalender-Backlog)

---

## Ist (2026-12-03)

| Baustein | Stand |
|----------|--------|
| Staff-API M2a–d | ✅ `MobileStaffApi` (Profil, Stempel, Konto, Abwesenheit, Schichten, Akte, Signatur, Staff-Push) |
| Flutter Screens M2e–g | ✅ Vertiefung MF1–MF6 (Lib-Split, Auth, UX, Push, Tests, Store-Prep) |
| Deep-Link Basis-URL | ✅ `app_links` in Bootstrap |
| ES6 Unterschrift | ✅ |
| Widget-Test | ✅ nur „MaterialApp baut“ |
| Android `applicationId` | ✅ `de.dgcrm.mitarbeiter` (MF6a) |
| Token-Refresh / 401-Flow | 🟡 MF2a ✅ (401→Login) · MF2b ✅ (Silent Refresh + Prefs) · MF2c ✅ (Offline/Timeout-Text) |
| Lib-Split (wartbar) | ✅ MF1a–f |
| Stempel-UX (Pull/Zustände/Banner) | ✅ MF3a |
| Abwesenheit-UX (Validierung/Upload/Monat) | ✅ MF3b |
| Akte-UX (Download/leer/Open-Plattform) | ✅ MF3c |
| Profil-Unterschrift CTA/Status | ✅ MF3d |
| Staff-Push register/API | ✅ MF4a–d (register/unregister, App-Glocke, Abwesenheits-Notifier, Selftest) |
| FCM-Key je Instanz | Ops parallel (wie M1d) |
| Store-Prep Icons/Signing | ✅ MF6b: `STORE-PREP.md` · iOS-`ios/`-Flag · `key.properties.example` (keine Secrets) |
| README Login/Deep-Link/Push | ✅ MF6c: `apps/mitarbeiter/README.md` |

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Kein Explorer** | Nur Datei(en) / Checkliste der Mini-ID |
| **1 ID = 1 Commit-fähig** | Split **oder** Auth **oder** ein Screen-Politur **oder** Push-API **oder** Test |
| **Kein Kalender-Mix** | `apps/kalender/` und Kunden-Push-Events nicht in MF-Chats |
| **Kein Tenant-Hardcode** | Firmendaten nur Instanz-API/DB |
| **Push-Infra wiederverwenden** | `MobilePushDeviceRepository` / `MobilePushService` / Settings — **kein** zweites Geräte-Modell |
| **Apps nicht rsync** | `apps/mitarbeiter/` bleibt außerhalb CRM-Sync |

**Chat-Prompt:**  
`Nur Mini-ID MF2a laut docs/MOBILE-MA-FLUTTER-REST-PLAN.md. Nur genannte Datei(en). Kein Kalender. Kein Refactor außerhalb der ID. Kein Tenant-Hardcode. Keine Secrets.`

---

## Token-Stufen

| Symbol | Wann |
|--------|------|
| 🟢 | Doc, Inventar, README, Package-ID, Checkliste |
| 🟡 | Flutter/PHP + kurzer Test/Selftest |
| 🔴 | Gerät/Emulator-Smoke oder Store-Signing (Mensch) |

---

## Parent-Übersicht

| Block | Inhalt | Status |
|-------|--------|--------|
| **MF0** | Doc / Inventar | [x] 2026-12-02 |
| **MF1** | Lib-Split (ohne Verhaltensänderung) | [x] MF1a–f ✅ |
| **MF2** | Auth-Härte (401, Refresh, Fehlermeldungen) | [x] MF2a–c ✅ |
| **MF3** | Screen-Politur (Stempel → Profil) | [x] MF3a–e ✅ |
| **MF4** | Staff-Push (API + App, M1d wiederverwenden) | [x] MF4a–d ✅ |
| **MF5** | Tests / Analyze | [x] MF5a–c ✅ |
| **MF6** | Store-Prep (ohne Secrets) | [~] MF6a–c ✅ · MF6d Mensch |
| **MF7** | Abschluss Parent-Haken | [x] MF7a–b ✅ |

---

## Abhackplan (Mini-IDs)

Status: `[ ]` offen · `[~]` angefangen · `[x]` erledigt

### MF0 — Doc / Inventar (🟢)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| MF0a | Dieser Rest-Plan + Verweis in `MOBILE-APPS-PLAN.md` / `TODOS.md` | 🟢 | [x] 2026-12-02 |
| MF0b | Kurz-Inventar Ist-Dateien in diesem Plan (Tabelle „Ist“) pflegen falls Drift | 🟢 | [x] 2026-12-02 |

**Prompt MF0a:**  
`Nur Mini-ID MF0a laut docs/MOBILE-MA-FLUTTER-REST-PLAN.md. Nur Docs-Links. Kein App-Code.`

---

### MF1 — Lib-Split (🟡) — Verhalten unverändert

Ziel: `main.dart` wartbar; **kein** Feature-Zuwachs in diesem Block.

| ID | Aufgabe | Token | Status | Dateien |
|----|---------|-------|--------|---------|
| MF1a | Extrahieren: `api_client.dart` + Datums-/URL-Helfer aus `main.dart` | 🟡 | [x] 2026-12-02 | `apps/mitarbeiter/lib/api_client.dart`, `lib/format_de.dart`, Imports in `main.dart` |
| MF1b | Extrahieren: Bootstrap + Login | 🟡 | [x] 2026-12-02 | `lib/bootstrap_page.dart`, `lib/login_page.dart` |
| MF1c | Extrahieren: Shell + Navigation | 🟡 | [x] 2026-12-03 | `lib/shell_page.dart` |
| MF1d | Extrahieren: Stempel + Konto Tabs | 🟡 | [x] 2026-12-02 | `lib/clock_tab.dart`, `lib/konto_tab.dart` |
| MF1e | Extrahieren: Abwesenheit + Schicht | 🟡 | [x] 2026-12-03 | `lib/absences_tab.dart`, `lib/shifts_tab.dart` |
| MF1f | Extrahieren: Akte + Profil (Signatur-Page bleibt) | 🟡 | [x] 2026-12-03 | `lib/docs_tab.dart`, `lib/profile_tab.dart` |

**Prompt MF1a:**  
`Nur Mini-ID MF1a laut docs/MOBILE-MA-FLUTTER-REST-PLAN.md. Nur Auslagerung ApiClient/Helfer. Kein neues Feature. flutter test smoke grün.`

**Regel:** Pro Chat max. **eine** MF1-ID. Nach Split: `flutter test` (bestehender Widget-Test).

---

### MF2 — Auth-Härte (🟡)

| ID | Aufgabe | Token | Status | Dateien |
|----|---------|-------|--------|---------|
| MF2a | Einheitliche API-Fehler: `ok==false` / HTTP → **menschliche** Meldung; bei 401 Session beenden → Bootstrap/Login | 🟡 | [x] 2026-12-03 | `api_client.dart`, Login/Shell |
| MF2b | Silent Refresh über `POST /api/mobile/auth/refresh` (vor Ablauf / bei 401 einmalig) + Token in Prefs | 🟡 | [x] 2026-12-03 | `api_client.dart`, Prefs-Keys |
| MF2c | Offline/Timeout-Text („Keine Verbindung zur CRM-Adresse.“) ohne Stacktrace in UI | 🟢 | [x] 2026-12-03 | `api_client.dart`, Tabs/Login/Signatur |

**Prompt MF2a:**  
`Nur Mini-ID MF2a laut docs/MOBILE-MA-FLUTTER-REST-PLAN.md. ApiClient + 401→Login. Kein Push. Kein Lib-Split außer Imports.`

---

### MF3 — Screen-Politur (🟡/🔴)

Nur UX/Stabilität an **bestehenden** Endpunkten — keine neuen Staff-Routen außer MF4.

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| MF3a | Stempel: Pull-to-refresh, klare Zustände (eingestempelt/Pause), Fehlerbanner | 🟡 | [x] 2026-12-03 |
| MF3b | Abwesenheit: Antrag-Validierung + Upload-Fehlertexte; Kalender-Monat laden robuster | 🟡 | [x] 2026-12-03 |
| MF3c | Akte: Download-Fehler + leere Liste verständlich; Share/Open nur wenn Plattform ok | 🟡 | [x] 2026-12-03 |
| MF3d | Profil + Unterschrift: CTA/Status „aktive Unterschrift“ nach Speichern aktualisieren | 🟡 | [x] 2026-12-03 |
| MF3e | Emulator/Gerät Smoke Stempel→Abwesenheit→Akte (🔴 Mensch oder Cloud-Desktop) | 🔴 | [x] 2026-12-03 Cloud-Desktop: Linux-App Bootstrap→Login (`ganz-soft.de`); Widget-Nav-Smoke Stempel→Abwesend→Akte; Live-PIN/Tabs mit Daten = Mensch |

**Prompt MF3a:**  
`Nur Mini-ID MF3a laut docs/MOBILE-MA-FLUTTER-REST-PLAN.md. Nur clock_tab (bzw. Stempel in main bis MF1d). Keine API-Änderung.`

---

### MF4 — Staff-Push (🟡) — M1d wiederverwenden

Voraussetzung: Migration **171**, `MobilePush*` Klassen (M1d ✅).  
`app_id` = `mitarbeiter` · `subject_type` = `staff`.

| ID | Aufgabe | Token | Status | Dateien |
|----|---------|-------|--------|---------|
| MF4a | API: `POST /api/mobile/staff/push/register` + `unregister` (Spiegel Kunden-API) | 🟡 | [x] 2026-12-03 | `MobileStaffApi.php`, Selftest |
| MF4b | App: nach Login registrieren; Glocke an/aus; Logout unregister (wie Kalender) | 🟡 | [x] 2026-12-03 | Shell/Login, Prefs, `push_device.dart` |
| MF4c | Notifier: Abwesenheit **genehmigt/abgelehnt** (HR im CRM) → Push an Staff-Geräte | 🟡 | [x] 2026-12-03 | `MobileStaffPushNotifier`, Absence/Vacation approve/reject + updateByHr |
| MF4d | Selftest `bin/mobile-push-mf4-selftest.php` (oder Erweiterung M1d-Selftest nur Staff-Zweige) | 🟢 | [x] 2026-12-03 | `bin/mobile-push-mf4-selftest.php` |
| MF4e | Schicht-Erinnerung / Stempel-Vergessen | — | **nicht** MF4 | später eigener Block |

**Prompt MF4a:**  
`Nur Mini-ID MF4a laut docs/MOBILE-MA-FLUTTER-REST-PLAN.md. Nur MobileStaffApi Push register/unregister + Autoload falls nötig. Nutzt MobilePushDeviceRepository. Kein Flutter. Kein Kalender-Notifier.`

**Events MF4c (verbindlich):** nur Statuswechsel eigener Abwesenheit durch HR — **kein** Broadcast an alle MA.

---

### MF5 — Tests / Analyze (🟢/🟡)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| MF5a | Unit-Tests: `normalizeBaseUrl`, Datumshelfer (DE↔API) | 🟡 | [x] 2026-12-03 |
| MF5b | Widget: NavigationBar-Labels Stempel/Konto/… nach Login-Fake oder Shell-pump | 🟡 | [x] 2026-12-03 |
| MF5c | `flutter analyze` + `flutter test` grün dokumentieren | 🟢 | [x] 2026-12-03: `analyze` No issues · `test` 26/26 |

---

### MF6 — Store-Prep ohne Secrets (🟢/🔴)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| MF6a | Android: `applicationId` / namespace weg von `com.example.*` → produktneutral z. B. `de.dgcrm.mitarbeiter` (kein Kundenfirma-Package) | 🟢 | [x] 2026-12-03 |
| MF6b | Launcher-Icons iOS-Flag/README; Release-Signing **nur** Doc-Checkliste (Secrets lokal) | 🟢 | [x] 2026-12-03 |
| MF6c | `apps/mitarbeiter/README.md`: Login, Deep-Link, Push-Ops (FCM-Key Instanz), Verweis Rest-Plan | 🟢 | [x] 2026-12-03 |
| MF6d | Store-Listing / Play Console Upload | 🔴 | Mensch |

---

### MF7 — Abschluss (🟢)

| ID | Aufgabe | Token | Status |
|----|---------|-------|--------|
| MF7a | `MOBILE-APPS-PLAN.md`: M2e–g von „Skelett“ → Vertiefung-Stand; Link Rest-Plan Haken | 🟢 | [x] 2026-12-03 |
| MF7b | `TODOS.md` Mobile-Zeile: Vertiefung `[~]`/`[x]` je nach MF1–MF6 | 🟢 | [x] 2026-12-03 |

---

## Empfohlene Reihenfolge

1. **MF0** ✅ (dieser Plan)  
2. **MF1a–f** (Split — sonst teure Diffs bei Politur)  
3. **MF2a–c** (Auth)  
4. **MF3a–d** (UX)  
5. **MF4a–d** (Push, wenn gewünscht)  
6. **MF5** + **MF6** parallel möglich  
7. **MF7** Abschluss  

**Abschluss MF0–MF7:** Agent-Vertiefung ✅ · **MF6d** = Mensch (Play Console) · FCM-Key je Instanz = Ops.

---

## Chat-Vorlage (kopieren)

```
MA-Flutter Vertiefung. Nur Mini-ID MFxx laut docs/MOBILE-MA-FLUTTER-REST-PLAN.md.
Nur genannte Dateien. Kein Kalender-App-Mix. Kein Tenant-Hardcode. Keine Secrets in Git.
Nach Schritt: Status-Haken in diesem Plan setzen.
```
