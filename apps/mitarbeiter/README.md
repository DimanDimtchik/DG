# DG Mitarbeiter (Flutter)

API-Spec: [`docs/MOBILE-APPS-PLAN.md`](../../docs/MOBILE-APPS-PLAN.md) · Serie **M2**.

## Setup

```bash
cd apps/mitarbeiter
flutter pub get
flutter run            # Gerät/Emulator
flutter run -d linux   # Desktop-Smoke (Linux-Plattform vorhanden)
flutter test           # inkl. MF3e Shell-Nav-Smoke
```

Login: Kennung (Login/E-Mail/Nachname/Mitarbeiternummer) + Stempeluhr-PIN.  
Basis-URL z. B. `https://ganz-soft.de` (kein Tenant-Hardcode in der App).

## Status

Backend M2 + Flutter Vertiefung: siehe [`docs/MOBILE-MA-FLUTTER-REST-PLAN.md`](../../docs/MOBILE-MA-FLUTTER-REST-PLAN.md) (**MF0–MF3e ✅**, weiter **MF4**).  
**ES6b:** Profil → Unterschrift (`lib/signature_page.dart`) → `POST /api/mobile/staff/signature` (`source=app`).
