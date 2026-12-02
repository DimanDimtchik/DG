# DG Kalender (Flutter) — Kunden-App

API-Spec: [`docs/MOBILE-APPS-PLAN.md`](../../docs/MOBILE-APPS-PLAN.md) · Serie **M1** (inkl. **M1e** Umbuchen).

## Setup

```bash
# Flutter SDK vorausgesetzt
cd apps/kalender
flutter pub get
flutter test
flutter run
```

Erste Nutzung: CRM-Basis-URL eingeben (z. B. `https://dg.ganz-om.de`), dann Register/Login.

## API

- Auth: `POST /api/mobile/auth/customer/register|login`
- Katalog/Slots/Buchungen: `/api/mobile/customer/*`
- Umbuchen: `POST /api/mobile/customer/bookings/{id}/reschedule` mit `slot_datetime`

## Status

- M1b/M1c: Shell + Buchen / Meine Termine / Storno
- **M1e:** Umbuchen-Button → Slot wählen → `reschedule` · Unit-Tests URL/Slot-Format
- M1d Push: später
