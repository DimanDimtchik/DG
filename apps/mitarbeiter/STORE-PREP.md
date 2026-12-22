# Mitarbeiter-App — Store-Prep (ohne Secrets)

> Mini-ID **MF6b** · Parent: [`docs/MOBILE-MA-FLUTTER-REST-PLAN.md`](../../docs/MOBILE-MA-FLUTTER-REST-PLAN.md)  
> **Keine** Keystore-Dateien, Passwörter oder FCM-Keys in Git.

---

## 1. Launcher-Icons — Ist

| Plattform | Stand | Ort |
|-----------|--------|-----|
| **Android** | ✅ Adaptive Icon (Teal-Hintergrund `#0F766E` + Branding-Foreground) | `android/app/src/main/res/mipmap-*`, `drawable-*dpi/ic_launcher_foreground.png` |
| **Windows** | ✅ ICO aus Branding | `windows/runner/resources/app_icon.ico` |
| **Web** | ✅ Favicon / PWA-Icons | `web/favicon.png`, `web/icons/` |
| **Quelle** | ✅ 1024² Branding | `assets/branding/app_icon.png` (+ `app_icon_rgb.png`) |
| **iOS** | ✅ Flutter-Projekt `ios/` mit Standard-`AppIcon.appiconset`. Branding-Icons vor dem Store aus `assets/branding/app_icon.png` setzen | siehe §2 |

### Icons neu erzeugen (lokal)

```bash
cd apps/mitarbeiter
python3 tool/prepare_app_icon.py   # trimmt Branding + schreibt Windows-ICO
# Android Adaptive Icons bei Logo-Wechsel manuell/mit flutter_launcher_icons nachziehen
```

Produktneutral: kein Kundenlogo als Default-Icon im Kern-Repo.

---

## 2. iOS (verbindlich)

| Punkt | Status |
|-------|--------|
| Flutter-Plattform `ios/` im Repo | **vorhanden** |
| Bundle-ID | `de.dgcrm.mitarbeiter` (produktneutral, kein Kundenfirma-Bundle) |
| Kamera und Fotos | Hinweis in `ios/Runner/Info.plist`, nur für den Fotonachweis am eigenen Auftrag, erst bei Nutzeraktion |
| App-Store / TestFlight | beim Menschen. Kein Zertifikat und kein Upload in diesem Stand |
| Gerätetest | Mensch, sobald ein Mac und ein Gerät da sind |

**Ops / lokal (Secrets nur lokal):**

```bash
cd apps/mitarbeiter
# Plattform liegt bereits unter ios/
# AppIcon in ios/Runner/Assets.xcassets setzen (Quelle: assets/branding/app_icon.png)
# Signing: Xcode → Team / Distribution Certificate — Secrets nur lokal / CI-Vault
# Kein Zertifikat, kein Profil und kein Passwort in Git
```

---

## 3. Android Release-Signing — Checkliste (Secrets lokal)

Aktuell signiert `release` noch mit **Debug-Keys** (`android/app/build.gradle.kts`) — ok für interne Smoke, **nicht** für Play Store.

### Lokal vorbereiten

- [ ] Upload-Keystore **nur** lokal erzeugen (nie committen):  
      `keytool -genkey -v -keystore upload-keystore.jks -keyalg RSA -keysize 2048 -validity 10000 -alias upload`
- [ ] Datei `android/key.properties` anlegen (Vorlage: [`android/key.properties.example`](android/key.properties.example))
- [ ] Pfade/Passwörter nur in `key.properties` — Datei steht in `android/.gitignore` (`key.properties`, `*.jks`, `*.keystore`)
- [ ] In `build.gradle.kts` Release-`signingConfig` auf den Upload-Key umstellen (wenn `key.properties` existiert) — **kein** Secret in Git
- [ ] Smoke: `flutter build appbundle` lokal; AAB prüfen, bevor Play Console (MF6d / Mensch)

### Verboten in Git

- `*.jks` / `*.keystore`
- echte `key.properties`
- Store-/Key-Passwörter, Base64-Keystores in Docs oder CI-YAML ohne Vault

### Nach Signing (Mensch)

- Play Console Upload → Mini-ID **MF6d** (nicht Automatik dieses Tickets)
