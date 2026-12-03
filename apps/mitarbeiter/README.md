# DG Mitarbeiter (Flutter)

API-Spec: [`docs/MOBILE-APPS-PLAN.md`](../../docs/MOBILE-APPS-PLAN.md) · Serie **M2**.  
Vertiefung: [`docs/MOBILE-MA-FLUTTER-REST-PLAN.md`](../../docs/MOBILE-MA-FLUTTER-REST-PLAN.md).

## Setup

```bash
cd apps/mitarbeiter
flutter pub get
flutter run            # Gerät/Emulator
flutter run -d linux   # Desktop-Smoke (Linux-Plattform vorhanden)
flutter test
```

Login: Kennung (Login/E-Mail/Nachname/Mitarbeiternummer) + Stempeluhr-PIN.  
Basis-URL z. B. `https://ganz-soft.de` (kein Tenant-Hardcode in der App).

## Launcher-Icons & iOS-Flag (MF6b)

| Plattform | Stand |
|-----------|--------|
| Android / Windows / Web | Icons aus `assets/branding/` vorhanden |
| **iOS** | **Flag:** Ordner `ios/` fehlt — vor App Store `flutter create --platforms=ios .` |

Details + Android-Release-Signing-Checkliste (Secrets nur lokal): [`STORE-PREP.md`](STORE-PREP.md).  
Vorlage ohne Secrets: [`android/key.properties.example`](android/key.properties.example).

## Status

Backend M2 + Flutter Vertiefung: Rest-Plan (**MF0–MF6a ✅**, **MF6b ✅**, weiter **MF6c**).  
**ES6b:** Profil → Unterschrift (`lib/signature_page.dart`) → `POST /api/mobile/staff/signature` (`source=app`).
