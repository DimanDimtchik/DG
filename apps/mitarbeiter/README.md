# DG Mitarbeiter (Flutter)

API-Spec: [`docs/MOBILE-APPS-PLAN.md`](../../docs/MOBILE-APPS-PLAN.md) · Serie **M2**.  
Vertiefung (Abhackplan): [`docs/MOBILE-MA-FLUTTER-REST-PLAN.md`](../../docs/MOBILE-MA-FLUTTER-REST-PLAN.md).  
Auftrag, Inventar und Sprache: [`docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md`](../../docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md).

Mitarbeiter-App für Stempel, Konto, Abwesenheit, Schicht, Akte, Profil/Unterschrift, **Auftrag** und **Inventar** — nur **eigene** Daten (Staff-API). Kein CRM-Login, kein Tenant-Hardcode. Die App läuft auf **Android und iOS**. Die Oberfläche ist **Deutsch und Englisch**; die Wahl bleibt am Gerät. Fehlt ein englischer Text, erscheint Deutsch. Datum bleibt `TT.MM.JJJJ`. Name, Kennzeichen, Inventarnummer und Belegnummer bleiben unverändert.

Der zugewiesene Mitarbeiter sieht die eigenen offenen Aufträge, öffnet die Akte ohne Beträge, hakt die Abnahme ab, hängt den Fotonachweis aus Kamera oder Galerie an, schreibt eine Bemerkung und setzt den nächsten erlaubten Stand. Abschluss und Abbruch bleiben im Büro. Unter Inventar sieht er, was ihm zugewiesen ist, und am Auftrag, wo ein benötigtes Mittel liegt: Lagerplatz oder Kennzeichen.

## Setup

```bash
cd apps/mitarbeiter
flutter pub get
flutter run            # Android-Gerät oder Emulator
flutter run -d linux   # Desktop-Smoke (Linux-Plattform vorhanden)
flutter run -d ios     # iOS, sobald ein Mac und ein Gerät da sind
flutter test
```

## Login

| Schritt | Inhalt |
|---------|--------|
| 1. CRM-Adresse | Basis-URL der Instanz (manuell oder Deep-Link), z. B. `https://ganz-soft.de` — **kein** Firmenname in der App fest verdrahtet |
| 2. Anmeldung | Kennung + Stempeluhr-PIN → `POST /api/mobile/auth/staff/login` |
| Kennung | Login, E-Mail, Nachname oder Mitarbeiternummer (wie Stempeluhr) |
| Session | Bearer-Token in Prefs; Silent Refresh über `POST /api/mobile/auth/refresh`; bei 401 zurück zum Login |
| Logout | Token widerrufen + Push-Unregister; zurück zur Basis-URL-/Login-Strecke |

Unterschrift: Profil → Unterschrift (`lib/signature_page.dart`) → `POST /api/mobile/staff/signature` (`source=app`).

## Deep-Link (Basis-URL)

Schema (Android Intent-Filter + `app_links`):

```text
dg-mitarbeiter://setup?base=https%3A%2F%2Fbeispiel.example
```

- Scheme: `dg-mitarbeiter` · Host: `setup` · Query: `base` = CRM-Basis-URL (URL-encoded)
- Bootstrap speichert die normalisierte URL und öffnet den Login
- Alternative: Basis-URL manuell im Bootstrap-Feld eingeben

## Push-Ops (Instanz)

| Thema | Regel |
|-------|--------|
| App | Nach Login / Session-Restore: `POST /api/mobile/staff/push/register` (`app_id=mitarbeiter`, `subject_type=staff`) |
| Glocke | In der Shell an/aus; aus = unregister; Logout = unregister |
| Backend | Tabelle `dg_mobile_push_devices` (Migration **171**); Notifier u. a. bei Abwesenheit genehmigt/abgelehnt |
| Remote-FCM | Nur wenn die **Instanz** einen Key hat: Settings `mobile_push` (`fcm_server_key`) **oder** Env `DG_MOBILE_FCM_SERVER_KEY` |
| Ohne Key | Registrierung ok, Versand wird übersprungen — App bleibt nutzbar |
| Secrets | FCM-Key **nie** in Git / nie in der App hardcoden — nur Instanz-Config (Ops) |

Selftests (CRM-Root): `php bin/mobile-push-mf4-selftest.php` · Fundament `php bin/mobile-push-m1d-selftest.php`.

## Store-Prep (Icons / Signing)

| Plattform | Stand |
|-----------|--------|
| Android / Windows / Web | Icons aus `assets/branding/` |
| **iOS** | Flutter-Projekt `ios/` vorhanden, Bundle-ID `de.dgcrm.mitarbeiter`. Branding-Icons vor dem Store setzen. Kein Zertifikat und kein Upload in diesem Stand |

Details + Release-Signing-Checkliste (Secrets lokal): [`STORE-PREP.md`](STORE-PREP.md).  
Vorlage: [`android/key.properties.example`](android/key.properties.example).

## Status

Vertiefung laut Rest-Plan: **MF0–MF6c ✅** · weiter **MF6d** (Play Console, Mensch) bzw. **MF7** Abschluss-Docs.  
Auftrag, Inventar und Sprache: Serie **MAA0–MAA8 ✅**. Smoke Mensch nach dem Hochladen, Liste im Plan. Kein Store-Upload in dieser Serie.  
Android-Package: `de.dgcrm.mitarbeiter`. iOS-Bundle-ID: `de.dgcrm.mitarbeiter`.
