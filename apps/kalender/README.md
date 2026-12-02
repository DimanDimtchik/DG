# DG Kalender (Flutter) — Kunden-App

API-Spec: [`docs/MOBILE-APPS-PLAN.md`](../../docs/MOBILE-APPS-PLAN.md) · Serie **M1** (**M1d** Push · **M1e** Umbuchen).

## Setup

```bash
cd apps/kalender
flutter pub get
flutter test
flutter run
```

Erste Nutzung: CRM-Basis-URL eingeben (z. B. `https://dg.ganz-om.de`), dann Register/Login.

## API

- Auth: `POST /api/mobile/auth/customer/register|login`
- Katalog/Slots/Buchungen: `/api/mobile/customer/*`
- Umbuchen: `POST /api/mobile/customer/bookings/{id}/reschedule`
- Push: `POST /api/mobile/customer/push/register` · `…/unregister`

## Push (M1d)

- App registriert nach Login ein Geräte-Token (stabile App-ID) und kann Benachrichtigungen per Glocke aus.
- Remote-Push (FCM) nur, wenn die CRM-Instanz einen FCM-Server-Key hat (`Settings` `mobile_push` oder Env `DG_MOBILE_FCM_SERVER_KEY`). Ohne Key bleibt die Registrierung erhalten, Versand wird übersprungen.

## Status

- M1b/M1c: Shell + Buchen / Termine / Storno
- **M1e:** Umbuchen
- **M1d:** Push-Registrierung + Backend-Notifier
