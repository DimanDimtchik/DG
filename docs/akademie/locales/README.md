# Akademie — Texte & Sprachen

Stand: 2026-12-22 · CRM-Oberfläche Deutsch und Englisch. Schulungsbild folgt der Oberflächensprache.

> Regeln: [`../VIDEO-REGELN.md`](../VIDEO-REGELN.md)

---

## Prinzip

| Schicht | Sprache | Ort |
|---------|---------|-----|
| **Gesprochener Text + Untertitel** | pro Sprache | `docs/akademie/locales/{locale}/{video-slug}.json` |
| **Bild / Screenshot** | CRM-Oberflächensprache des Clips | Screenshot je Oberflächensprache |
| **Video-Datei** | pro Sprache | `storage/media/training/…/{video-slug}.{locale}.mp4` |
| **Untertitel-Datei** | pro Sprache | `{video-slug}.{locale}.vtt` |

**Wichtig:** Screenshot je Oberflächensprache. Ein englischer Clip zeigt Menü, Kacheln und Buttons auf Englisch. Datum im Bild bleibt `TT.MM.JJJJ`.

---

## Dateiformat `{video-slug}.json`

```json
{
  "video_slug": "dashboard-ueberblick",
  "locale": "de",
  "title": "…",
  "voice": "de-DE-KatjaNeural",
  "intro": "…",
  "segments": {
    "kontakte": "…",
    "terminkalender": "…"
  }
}
```

- **`segments`-Keys** = CRM-Modul-Slug (stabil, sprachunabhängig) — **nicht** der deutsche Kacheltitel.
- **`voice`** = edge-tts-Stimme für diese Sprache (Deutsch: fest `de-DE-KatjaNeural`, siehe VIDEO-REGELN.md).
- Neue Sprache = neues JSON unter `locales/en/`, `locales/fr/`, … — **Video neu rendern**, Bild ggf. separat.

---

## Dateinamen (Medien)

| Sprache | MP4 | VTT | Hinweis |
|---------|-----|-----|---------|
| Deutsch (Standard) | `dashboard-ueberblick.mp4` | `dashboard-ueberblick.vtt` | Abwärtskompatibel zu bestehenden Modulen |
| Weitere | `dashboard-ueberblick.en.mp4` | `dashboard-ueberblick.en.vtt` | Suffix `.xx` (ISO 639-1) |

Später in der DB: Modul pro Sprache oder `locale`-Feld — **noch nicht implementiert**.

---

## Workflow neues Video

1. Szenario: `docs/akademie/szenario-{thema}.md` (Deutsch zuerst)
2. Text: `docs/akademie/locales/de/{video-slug}.json`
3. Screenshot vom CRM in der Oberflächensprache des Clips
4. Render: `python3 bin/academy-generate-dashboard-video.py --locale de` (bzw. modulspezifisches Skript)
5. Übersetzung später: JSON kopieren → `locales/en/` → übersetzen → gleiches Bild oder neuer Screenshot → erneut rendern

---

## Anbindung CRM-Übersetzung

Die CRM-Oberfläche ist übersetzt. Für neue und neu aufzunehmende Clips gilt:

- Dieselben **Modul-Slugs** in Akademie-JSON und CRM-Menü verwenden.
- Keine deutschen Labels als Schlüssel in Code oder JSON.
- FiBu-Datum bleibt `TT.MM.JJJJ`, auch bei anderer Oberflächen- oder Dokumentsprache. Siehe [`../../DATUMSANZEIGE-REST-PLAN.md`](../../DATUMSANZEIGE-REST-PLAN.md) und [`../../MEHRSPRACHIGKEIT-REST-PLAN.md`](../../MEHRSPRACHIGKEIT-REST-PLAN.md).
- Katalogpflege mit freiem Poedit; Browser-Übersetzung nur als Lesehilfe, geschützte Werte bleiben unübersetzt.
- **Screenshot je Oberflächensprache.** Bestehende deutsche Clips bleiben, bis sie neu aufgenommen werden. Ein neuer englischer Clip braucht das englische CRM-Bild.
