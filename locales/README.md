# CRM-Kataloge

Laufzeit: JSON unter `locales/{sprache}/`. `UiLocale` führt alle `*.json` einer Sprache zusammen. Verschachtelte Schlüssel werden mit Punkt gelesen.

| Datei | Inhalt |
|-------|--------|
| `crm.json` | Katalogladen, Sprachwahl und Namen der Dokumentsprache |
| `frame.json` | Rahmen: Menü, Einstellungsnavigation, Login, Kontoseiten, Profil, Dashboard, Kichel-Rahmen |
| `contacts.json` | Kontaktmasken: Liste, Formular, Detail, Import, Unterschrift, Akte, Mitarbeiterdaten am Kontakt |
| `orders.json` | Dienstleistungen und Auftrag: Belegliste mit Fokus, Auftragsliste, Akte, Board, Auswertung, Pipeline, Zeitplan, Kundenstand |
| `warehouse.json` | Warenwirtschaft: Artikel, Lager, Rezeptur, Fließlinie, Maschinen, Reklamation |
| `accounting.json` | Buchhaltung: Belegformular, OPOS, Bank, Kassenbuch, Journal, Anlagenbuch, Gutscheine, Auswertungsseiten im CRM |
| `cash.json` | Registerkasse: Filialen, Kassen, Bons, Journal, Sitzung, Tagesabschluss, TSE, Meldung |
| `settings.json` | Einstellungen: Reiter-Masken unter `views/settings/tab-*.php` (TSE/Registerkasse-FiBu und Artikelkatalog bleiben bei ihren Modulkatalogen) |
| `hr.json` | HR / Zeit / Lohn: Akademie, Abteilung, Team, Stellen, Bewerber, Vertragsvorlagen, Zeiterfassung, Lohnmasken |
| `communication.json` | Kommunikation: Post, Telefon, Dokumentenverfasser, Videos, Social-Publish |
| `website.json` | Website-Verwaltung: Seiten, Formulare, Menü, Kopf & Fuß, Design, Statistik, Gutschein-Flyer |
| `public.json` | Öffentlich: Terminbuchung, Kiosk, Recruiting `/rekrut`, Wartung, Installer |
| `kdv.json` | KDV / Import: SaaS-Kunden, Bereitstellung, Rumpf-WJ, Umfirmierung, Import-Freigabe, Website-Import, Support-Freigabe |
| `kichel.json` | Kichel: Widget-Rest, Protokoll, Super-Kichel |
| `scripts.json` | Skripte: Dialoge, Platzhalter und Fehler in den CRM-Skripten |
| `documents.json` | Kundenbeleg: Druck, PDF, Begleitmail und Standard-Mahnung in der Dokumentsprache |

Welle 1: `de` und `en`. Fehlt ein englischer Text, zeigt die Oberfläche den deutschen Text. Der Schlüssel erscheint nicht.

Guard: `php bin/mehrsprachigkeit-ml9-selftest.php`. Er hält sichtbare Katalogschlüssel fern und prüft, dass Belegdatum und Datumshelfer `TT.MM.JJJJ` bleiben, auch bei englischer Oberfläche oder Dokumentsprache.

## Pflege mit freiem Poedit

Poedit bearbeitet Gettext-Dateien, nicht das Laufzeit-JSON. Kostenlos, ohne Konto:

```bash
php bin/crm-locale-po.php export
```

Danach in Poedit `locales/po/en.po` öffnen und speichern. Anschließend:

```bash
php bin/crm-locale-po.php import
```

`locales/po/` ist die Arbeitskopie für Poedit. Die Oberfläche liest weiter nur das JSON.

Schlüssel bleiben sprachneutral, zum Beispiel `crm.menu.kontakte`. Deutsche Beschriftungen sind keine Schlüssel.
