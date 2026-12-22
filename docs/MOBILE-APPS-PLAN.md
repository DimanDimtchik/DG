# DG CRM — Mobile Apps (Flutter)

> Agent-Regel: Pro Chat **eine** ID (`m0a` …). Spec nur dieser Abschnitt + genannte Dateien.  
> Kein Deploy außer „deploy“. Flutter erst nach **M0c**. Kalender (M1) und Mitarbeiter (M2) nicht mischen.

Stand: **2026-12-04** — M0 API + M1/M2 Backend + Flutter · **M1e** Umbuchen · **M1d** Push-Fundament · Rest MA0–MA6 ✅ (Serie abgeschlossen) · MA-Vertiefung: [`MOBILE-MA-FLUTTER-REST-PLAN.md`](MOBILE-MA-FLUTTER-REST-PLAN.md) (**MF0–MF7 ✅** · MF6d Mensch / Play Console) · Tokenarm: [`MOBILE-APPS-REST-PLAN.md`](MOBILE-APPS-REST-PLAN.md).  
Nächste App-Serie: [`MITARBEITER-APP-AUFTRAG-REST-PLAN.md`](MITARBEITER-APP-AUFTRAG-REST-PLAN.md) (**MAA0 ✅** Plan, **MAA1a ✅**, **MAA1b ✅**, **MAA1c ✅**, **MAA2a ✅**, **MAA2b ✅**, **MAA3a ✅**, **MAA3b ✅**, **MAA3c ✅**, **MAA3d ✅**, **MAA4a ✅**, **MAA4b ✅**, **MAA4c ✅**, **MAA5a ✅**, **MAA5b ✅**, **MAA5c ✅**, **MAA6a ✅**, **MAA6b ✅**, **MAA6c ✅**, **MAA6d ✅**, **MAA7a ✅**, **MAA7b ✅**, weiter **MAA8**). Auftrag, Inventar und Sprache. Android und iOS.

---

## Entscheidungen (verbindlich)

| # | Wert |
|---|------|
| D1 | **Flutter** (iOS + Android) |
| D2 | Zwei Store-Apps: **Kalender** (Kunden) · **Mitarbeiter** |
| D3 | Kunden: E-Mail + Passwort → `dg_mobile_customer_accounts` an **Kontakt**, **kein** `dg_users` / kein CRM-Login |
| D4 | Mitarbeiter: Kennung + Stempeluhr-PIN → Bearer-Token |
| D5 | App speichert CRM-**Basis-URL** (QR aus Einstellungen) |
| D6 | API: `/api/mobile/*` · gleicher Code · eigene DB pro Instanz |

**Register-Regel (Kunden):** Bestehenden Kunden-Kontakt per E-Mail verknüpfen; sonst neuen Kontakt `dg_kunde` anlegen.

---

## Fehler- und Erfolgsformat

```json
{ "ok": true, "data": { } }
{ "ok": false, "error": "Menschliche Meldung", "code": "invalid_credentials" }
```

Auth: Header `Authorization: Bearer <token>`.

Token-TTL: **30 Tage**; Logout revokiert. Refresh = neues Token, altes invalid.

---

## Serie M0 — API-Fundament

| ID | Inhalt | Status |
|----|--------|--------|
| M0a | Diese Spec | ✅ |
| M0b | Migration Accounts + Tokens | ✅ 102 |
| M0c | Auth-Endpunkte | ✅ |
| M0d | Rate-Limit Login/Register (pro IP) | ✅ |

### Auth-Endpunkte

| Methode | Pfad | Auth | Body / Antwort |
|---------|------|------|----------------|
| POST | `/api/mobile/auth/customer/register` | — | email, password, name?, phone? → token (nach Soft-Verify: Konto sofort nutzbar; Verify-Mail optional Phase 2) |
| POST | `/api/mobile/auth/customer/login` | — | email, password → token, contact |
| POST | `/api/mobile/auth/staff/login` | — | identifier, pin → token, contact |
| POST | `/api/mobile/auth/logout` | Bearer | — |
| POST | `/api/mobile/auth/refresh` | Bearer | → neues token |
| GET | `/api/mobile/auth/me` | Bearer | subject_type, contact |

---

## Serie M1 — Kalender (Kunden)

| ID | Inhalt | Status |
|----|--------|--------|
| M1a | API Buchung | ✅ |
| M1b | Flutter Shell | ✅ Skelett |
| M1c | UI Buchen / Meine Termine | ✅ Skelett |
| M1d | Push-Fundament: Geräte-API + Notifier + App-Registrierung (FCM-Versand optional je Instanz) | ✅ 2026-12-02 |
| M1e | Flutter: Umbuchen gegen `…/bookings/{id}/reschedule` + Unit-Tests URL/Slot-Format | ✅ 2026-12-02 |

### Kunden-API (nur eigener Kontakt / eigene E-Mail)

| Methode | Pfad | Beschreibung |
|---------|------|--------------|
| GET | `/api/mobile/customer/catalog` | Buchbare Artikel + Mitarbeiter (wie Public Booking) |
| GET | `/api/mobile/customer/slots?article_id=&employee_id=&date=` | Freie Slots |
| GET | `/api/mobile/customer/bookings` | Eigene Termine |
| POST | `/api/mobile/customer/bookings` | Buchen |
| POST | `/api/mobile/customer/bookings/{id}/cancel` | Storno |
| POST | `/api/mobile/customer/bookings/{id}/reschedule` | Umbuchen (neuer slot_datetime) |
| POST | `/api/mobile/customer/push/register` | M1d: `{token, platform, app_id?}` Gerät speichern |
| POST | `/api/mobile/customer/push/unregister` | M1d: `{token}` Gerät deaktivieren |

Voraussetzung: Online-Buchung in Kalender-Einstellungen aktiv.

#### M1d — Push (verbindlich)

| Thema | Regel |
|-------|--------|
| Events | Buchung bestätigt · Umbuchen · Storno (über `MobilePushNotifier` / `BookingEmailNotifier`) |
| Geräte | Tabelle `dg_mobile_push_devices` (Migration **171**); Unique `device_token` |
| Remote-Versand | Nur wenn Instanz `mobile_push.fcm_server_key` oder Env `DG_MOBILE_FCM_SERVER_KEY` gesetzt — sonst Registrierung ok, Versand skip |
| App | Nach Login registrieren; Glocke toggelt an/aus; Logout unregister |
| Nicht in M1d | Firebase-Projekt/Store-Secrets in Git · Push für Mitarbeiter-App · Termin-Erinnerung X Stunden vorher (später) |

---

## Serie M2 — Mitarbeiter

| ID | Inhalt | Status |
|----|--------|--------|
| M2a | Rechte: nur eigen; HR im CRM | ✅ |
| M2b | profil + stempel + konto | ✅ |
| M2c | abwesenheit + schichten | ✅ |
| M2d | personalakte | ✅ |
| M2e–g | Flutter Screens | ✅ Vertiefung (MF1–MF6: Lib-Split, Auth, UX, Staff-Push, Tests, Store-Prep) |
| M2h | Flutter Vertiefung (tokenarm MF0–MF7) | ✅ Plan [`MOBILE-MA-FLUTTER-REST-PLAN.md`](MOBILE-MA-FLUTTER-REST-PLAN.md) · **MF0–MF7 ✅** · MF6d Mensch / Play Console |

### Mitarbeiter-API

| Methode | Pfad | Beschreibung |
|---------|------|--------------|
| GET | `/api/mobile/staff/profile` | Stammdaten + EmployeeData (ohne Secrets) |
| GET | `/api/mobile/staff/clock` | Status + Tages-Summary |
| POST | `/api/mobile/staff/clock` | `{event_type: clock_in\|clock_out\|break_start\|break_end}` Source=`mobile` |
| GET | `/api/mobile/staff/konto` | Saldo + Lots |
| GET | `/api/mobile/staff/absences` | Eigene Abwesenheiten |
| POST | `/api/mobile/staff/absences` | Antrag (multipart bei sick/special_leave) |
| GET | `/api/mobile/staff/shifts?week=` | Wochenplan (Montag ISO) |
| GET | `/api/mobile/staff/documents` | Akte-Liste |
| GET | `/api/mobile/staff/documents/download?type=&file=` | Stream |
| GET | `/api/mobile/staff/signature` | Aktive User-Unterschrift (ES6a) |
| POST | `/api/mobile/staff/signature` | Upload PNG/WebP oder `png_base64`/`data_url` → `source=app` |
| POST | `/api/mobile/staff/push/register` | MF4a: `{token, platform, app_id?}` Gerät speichern (`subject_type=staff`, Default `app_id=mitarbeiter`) |
| POST | `/api/mobile/staff/push/unregister` | MF4a: `{token}` Gerät deaktivieren |

---

## Repo

| Pfad | Inhalt | Sync |
|------|--------|------|
| `src/Mobile/*` | PHP API | CRM-Sync |
| `apps/kalender/` | Flutter Kunden | **nicht** rsync |
| `apps/mitarbeiter/` | Flutter MA | **nicht** rsync |

---

## Nicht geplant (Phase 1)

GPS, Gesichtserkennung, In-App-Zahlung, Team-Freigaben in der App, CRM-Login für Kunden.
