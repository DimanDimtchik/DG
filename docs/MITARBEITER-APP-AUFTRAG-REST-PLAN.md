# Mitarbeiter-App — Auftrag, Inventar, Sprache (Mini-ID-Plan)

> **Eine Chat-Session = eine Mini-ID.** Mensch prüft PR und merged. Agent merged **nicht**.  
> Ziel: die Mitarbeiter-App auf **Android und iOS** zeigt zugewiesene Aufträge und zugewiesenes Inventar. Der Mitarbeiter führt den Auftrag aus und meldet das Ergebnis. Beide Apps, Mitarbeiter und Kalender, sind vollständig mehrsprachig.  
> Auftrag: [`AUFTRAGSBEARBEITUNG-REST-PLAN.md`](AUFTRAGSBEARBEITUNG-REST-PLAN.md) · Mobile: [`MOBILE-APPS-PLAN.md`](MOBILE-APPS-PLAN.md) · bisherige App: [`MOBILE-MA-FLUTTER-REST-PLAN.md`](MOBILE-MA-FLUTTER-REST-PLAN.md) · CRM-Sprache: [`MEHRSPRACHIGKEIT-REST-PLAN.md`](MEHRSPRACHIGKEIT-REST-PLAN.md).  
> **Nicht** diese Serie: CRM-Oberfläche neu übersetzen · Dokumentsprache · DATEV/ELSTER · stilles Buchen · Lagerabgang · AfA · GPS · Store-Upload · Kundenlogin in der Mitarbeiter-App · zweites Auftragsprodukt.

Stand: **2026-12-22** — **MAA0 ✅** Plan · **MAA1a ✅** Schema · **MAA1b ✅** Zuweisung in der CRM-Akte · **MAA1c ✅** Staff-API Liste der eigenen Aufträge · **MAA2a ✅** Staff-API Akte ohne Beträge · **MAA2b ✅** App Liste und Akte · **MAA3a ✅** Staff-API Bemerkung · **MAA3b ✅** Staff-API Abnahme und Foto · **MAA3c ✅** Staff-API Standwechsel · **MAA3d ✅** App Abnahme, Foto, Bemerkung, Stand · **MAA4a ✅** Schema Halter, Ort, Kennzeichen, Ortshistorie · **MAA4b ✅** CRM pflegt Halter, Kennzeichen und Ort · **MAA4c ✅** Fundort lesen, Hinweistext · **MAA5a ✅** Staff-API eigenes Inventar und Fundhinweis am Auftrag · **MAA5b ✅** Staff-API Ort melden · **MAA5c ✅** App Inventar, Fundhinweis, Ort melden · **MAA6a ✅** Sprachkatalog und Wahl in der Mitarbeiter-App · **MAA6b ✅** Mitarbeiter-App vollständig Deutsch und Englisch · **MAA6c ✅** Kalender-App vollständig Deutsch und Englisch · **MAA6d ✅** API-Meldungen folgen der App-Sprache · **MAA7a ✅** iOS-Projekt Mitarbeiter-App, Kamera-Hinweis, Datenschutz · **MAA7b ✅** Android-Kamera für den Fotonachweis. Nächste Mini-ID: **MAA8**. Letzte Migration auf diesem Stand: `196_team_asset_location.sql`. Die bauende Mini-ID nimmt die dann nächste freie Nummer.

---

## Warum tokenarm

| Regel | Bedeutung |
|-------|-----------|
| **Eine ID** | Ein Chat baut nur die Mini-ID aus dem Prompt. |
| **Ganzen Plan lesen** | Fachziel, Regeln, Entscheidungen, Welle, eigene ID. Andere Prompts nicht ausführen. |
| **Nur genannte Dateien** | Öffnen und ändern nur die Dateien der Mini-ID. |
| **Benannter Selftest** | Jede Code-ID nennt `php bin/mitarbeiter-app-<id>-selftest.php`. Flutter zusätzlich `flutter test` in der genannten App. |
| **Kein Vorgriff** | Keine Tabelle, Route oder Maske einer späteren ID. |
| **Eltern-ID** | `MAA3`, `MAA4`, `MAA5`, `MAA6`, `MAA8`, `MAA9` sind fertig, wenn alle Teil-IDs `[x]` sind. Der Chat führt die Teil-ID aus. |

Token: 🟢 Docs · 🟡 Service/API/App · 🔴 Rechte, Foto, Standwechsel, Plattform

---

## Fachziel (eine Story)

Das Büro weist im CRM einem Mitarbeiter einen Auftrag zu. Derselbe Mitarbeiter öffnet die Mitarbeiter-App mit Kennung und Stempeluhr-PIN. Er sieht die ihm zugewiesenen Aufträge. Ein Tipp öffnet die Akte mit den Angaben, die er zur Ausführung braucht.

In der Akte hakt er die Abnahme ab, lädt den Fotonachweis hoch, schreibt eine Bemerkung und setzt den nächsten erlaubten Bearbeitungsstand. Offene Pflicht mit fehlendem Foto sperrt den Wechsel wie im CRM. Der Standwechsel ändert keinen Belegstatus und bucht nicht. Das Büro sieht Bemerkung, Foto, Abnahme und Stand in der bestehenden Auftragsakte und führt den Vorgang weiter.

Unter Inventar sieht der Mitarbeiter, was ihm persönlich zugewiesen ist: Fahrzeug, Handy, Gerät. Schreibt der Auftrag ein weiteres Mittel vor, zeigt die Akte, wo es liegt. Liegt es im Lager, nennt der Hinweis Lager, Regal und Platz. Liegt es in einem Fahrzeug, nennt der Hinweis das Kennzeichen. Das gilt auch, wenn der vorherige Auftrag fertig ist und das Fahrzeug schon zurück ist, das Gerät aber noch im Fahrzeug liegt und noch nicht im Lager.

Die Mitarbeiter-App und die Kalender-App sind vollständig mehrsprachig. Erste Sprachen: Deutsch und Englisch, wie im CRM. Fehlt ein englischer Text, erscheint der deutsche Text.

---

## Ist (2026-12-22)

| Baustein | Stand |
|----------|--------|
| Mitarbeiter-App | Stempel, Konto, Abwesenheit, Schicht, Akte, Profil, Unterschrift. Kein Auftrag, kein Inventar. Texte fest Deutsch. `supportedLocales` nur `de`. |
| Kalender-App | Ebenfalls fest Deutsch. Kein `ios/`. |
| Staff-API | `/api/mobile/staff/*`: Profil, Stempel, Konto, Abwesenheit, Schichten, Arbeitsplan, Dokumente, Unterschrift, Push. Kein Auftrag, kein Inventar. |
| Anmeldung App | Kennung + PIN → Kontakt. Kein CRM-Benutzer nötig. |
| Auftrag zuweisen | `dg_order_jobs.owner_user_id` zeigt auf einen CRM-Benutzer. Teilrecht sieht nur eigene Köpfe dieses Benutzers. Ein Mitarbeiter ohne CRM-Login ist damit nicht zuweisbar. |
| Einsatz | Termin und Person kommen aus dem Kalender. Der Kalender bleibt die Quelle. |
| Abnahme | Kriterien, Pflicht, Fotonachweis, Sperre beim Wechsel. Foto JPEG, PNG, WebP, höchstens 25 MB. Nur anhängen. |
| Bemerkung | Ereignisart `note` ist im Schema vorgesehen. Eine eigene Bemerkungsmaske fehlt. |
| Team-Inventar | `dg_team_assets`: Team, Art Fahrzeug/Gerät/Sonstiges, Name, Inventarnummer, Notiz, `parent_asset_id`. Halter, aktueller Ort und Kennzeichen pflegt das Büro in der Team-Maske. |
| Einsatzmittel am Auftrag | Konkreter Inventareintrag am Kopf, Beginn, Ende, Notiz. Kein Fundort. |
| Lagerplatz | Ort, Halle, Regal, Platz gibt es für Artikelbestand. Team-Inventar hängt nicht daran. |
| iOS Mitarbeiter | Ordner `ios/` fehlt. Android-Package `de.dgcrm.mitarbeiter`. |
| CRM-Sprache | Serie ML0–ML9 ✅. Mobile-App war dort ausdrücklich ausgenommen. |

---

## Regeln (kurz)

1. Nur die **eine** Mini-ID aus dem Prompt ausführen.
2. Den **ganzen** Plan lesen. Andere IDs nicht bauen. Nur die Dateien der eigenen Mini-ID öffnen.
3. Anker bleibt der bestehende Bearbeitungskopf `dg_order_jobs`. Kein zweites Auftragsprodukt.
4. `document_status` und Bearbeitungsstand bleiben zwei Felder. Ein Wechsel aus der App ändert keinen Belegstatus und keine Buchung.
5. Die App nutzt dieselben Dienste wie die CRM-Akte: Standwechsel, Abnahme, Foto, Einsatzmittel. Keine zweite Wechselregel und keine zweite Fotosperre.
6. Staff-Anmeldung bleibt Kennung + PIN. Kein CRM-Login in der Mitarbeiter-App.
7. Die App zeigt nur Aufträge, die diesem Kontakt zugewiesen sind, und nur Inventar, das diesem Kontakt zugewiesen ist oder am eigenen Auftrag als Fundhinweis gebraucht wird.
8. Keine Beträge, keine Marge, kein Kalkulationssatz, kein Lohn, keine Steuer in der App.
9. Kein Tenant-Hardcode, keine Secrets, keine Plan-Codes in der Endnutzer-UI.
10. Apps bleiben außerhalb des Shared-Core-Uploads. Die Staff-API liegt in `src/Mobile/` und geht mit dem CRM-Code.
11. Migration erst in der Mini-ID, die sie nennt. Nummer = nächste freie auf `master`.
12. Neue Klasse in `src/autoload.php` eintragen, und nur in der Mini-ID, die die Klasse anlegt.
13. Reihenfolge innerhalb der Welle. Die nächste Welle startet erst, wenn die genannte Vorgänger-Welle steht.
14. Agent: Commit + PR, **nicht** mergen.
15. Endnutzer-Texte kurz. Plan-Codes nur in Docs.

### Entscheidungen

| # | Fest |
|---|------|
| E1 | **Zuweisung an den Kontakt.** Eine neue Zeile weist einen Mitarbeiter-Kontakt einem Bearbeitungskopf zu. Mehrere Kontakte je Kopf sind erlaubt. `owner_user_id` bleibt der Verantwortliche im Büro und wird nicht zur App-Zuweisung umgedeutet. |
| E2 | **Liste.** Die App listet Köpfe, denen der angemeldete Kontakt zugewiesen ist. Abschluss und Abbruch fehlen in der offenen Liste und bleiben über einen Filter lesbar. Hauptswitch Auftragsbearbeitung aus: die App zeigt keinen Auftragsbereich. |
| E3 | **Akte.** Sichtbar sind Bezeichnung, Nummer, Bearbeitungsstand, Frist, Kunde, Einsatzadresse soweit am Kontakt vorhanden, Telefon, Termin aus dem Einsatz wenn der Baustein an ist, Positionen des Kopfbelegs ohne Preis, zugewiesene Mittel mit Fundhinweis, Abnahme, Bemerkungen, eigene Stunden soweit der Baustein Zeit an ist. Keine Kette der Verkaufsbelege mit Beträgen. |
| E4 | **Ausführung.** Der zugewiesene Kontakt darf am eigenen Kopf: Abnahmekriterium erfüllen, Foto anhängen, Bemerkung schreiben, erlaubten Folgestand setzen. Zusatzkriterium anlegen, Kopf anlegen, Verantwortlichen setzen, Mittel zuordnen, Abschluss und Abbruch bleiben im CRM. |
| E5 | **Stand.** Die App bietet dieselben Folgestände wie `OrderJobService`, außer Ständen mit der Rolle Abschluss oder Abbruch. Die Wechselsperre bei offener Pflicht und fehlendem Foto gilt unverändert. Abbruch aus der App ist nicht erlaubt. |
| E6 | **Bemerkung.** Freier Text, nur anhängen, Ereignis am Kopf. Person ist der Kontakt, Zeitpunkt steht dabei. Kein stilles Löschen. Die CRM-Akte zeigt die Bemerkung in der Historie. |
| E7 | **Foto.** Dieselbe Ablage und dieselben Grenzen wie die CRM-Abnahme. Die App darf Kamera und Galerie nutzen, erst bei Nutzeraktion. Kein Foto ohne zugewiesenen Kopf. Download eines fremden Fotos wird abgelehnt. |
| E8 | **Persönliches Inventar.** Eine neue Zuweisung hält fest, welcher Kontakt welchen Inventareintrag hält, mit Beginn und optionalem Ende. Fahrzeug, Handy und jedes andere Team-Inventar. Das Mittel bleibt am Team. Kein zweiter Bestand. |
| E9 | **Aktueller Ort.** Jeder Inventareintrag hat genau einen aktuellen Ort: Lagerplatz aus der bestehenden Lagerstruktur, oder ein Fahrzeug aus dem Team-Inventar, oder beim Halter, oder unbekannt. Der Ort ist unabhängig davon, ob der Auftrag noch offen ist. |
| E10 | **Fundhinweis.** Braucht der eigene Auftrag ein Mittel, zeigt die App den aktuellen Ort. Lager: „Das benötigte Gerät liegt in Lager …, Regal …, Platz …“. Fahrzeug: „Das benötigte Gerät liegt im Fahrzeug …“ mit Kennzeichen. Fehlt der Ort: „Ort noch nicht erfasst.“ Fehlt die Zuordnung eines konkreten Mittels: „Am Auftrag ist noch kein Gerät zugeordnet.“ |
| E11 | **Fahrzeug zurück, Gerät noch nicht im Lager.** Die Rückkehr des Fahrzeugs setzt den Ort der eingelegten Geräte nicht auf das Lager. Der Hinweis bleibt das Kennzeichen, bis jemand den Ort auf einen Lagerplatz setzt. |
| E12 | **Ort melden.** Der Mitarbeiter darf den Ort eines Mittels melden, das er hält oder das an seinem offenen Auftrag hängt: mitgenommen, im genannten Fahrzeug belassen, an den Lagerplatz zurück. Jede Meldung schreibt eine nur anhängende Ortshistorie mit Kontakt und Zeitpunkt. Die Meldung bucht nicht und ändert keinen Artikelbestand. |
| E13 | **Kennzeichen.** Am Inventareintrag der Art Fahrzeug steht das Kennzeichen. Fehlt es, zeigt der Hinweis Name und Inventarnummer. |
| E14 | **Lagerplatz.** Der Ort nutzt die vorhandene Lagerstruktur. Kein zweites Lager. Ein Team-Inventar wird dadurch kein Artikelbestand. |
| E15 | **Baustein.** Checkliste aus: keine Abnahme in der App. Einsatzmittel aus: kein Fundhinweis am Auftrag. Persönliches Inventar bleibt sichtbar, weil es am Team hängt und nicht am Auftragsschalter. |
| E16 | **Sprache.** Beide Apps: Deutsch und Englisch. Wahl in der App, gespeichert am Gerät. Vor dem Login gilt die Gerätesprache, wenn sie `en` ist, sonst Deutsch. Geschützte Werte bleiben unverändert: Name, Kennzeichen, Inventarnummer, Belegnummer, Datum `TT.MM.JJJJ`. Freitext aus dem CRM wird nicht übersetzt. |
| E17 | **API-Texte.** Die App sendet die gewählte Sprache. Feste Meldungen der Staff-API und der Kunden-API folgen dieser Sprache, Fallback Deutsch. Der Schlüssel erscheint nicht. |
| E18 | **iOS.** Die Mitarbeiter-App erhält das Flutter-Projekt `ios/` mit Bundle-ID `de.dgcrm.mitarbeiter`. Store-Upload, Zertifikat und TestFlight bleiben beim Menschen. Die Kalender-App erhält in dieser Serie keinen iOS-Ordner; ihre Texte werden trotzdem übersetzt. |
| E19 | **Nicht in dieser Serie:** GPS, Offline-Vollmodus, Push bei neuer Zuweisung, Store-Upload, iOS der Kalender-App, weitere Sprachen außer `de` und `en`, Kundenstand in der Mitarbeiter-App, Auswertung und Auftragsergebnis in der App. |

### Wellen

| Welle | IDs | Startet nach |
|-------|-----|----------------|
| 0 Plan | MAA0 | — |
| 1 Zuweisung | MAA1a, MAA1b, MAA1c | MAA0 |
| 2 Lesen | MAA2a, MAA2b | MAA1c |
| 3 Ausführen | MAA3a, MAA3b, MAA3c, MAA3d | MAA2b |
| 4 Inventar Stamm | MAA4a, MAA4b, MAA4c | MAA0, parallel zu Welle 1–3 |
| 5 Inventar App | MAA5a, MAA5b, MAA5c | MAA2b und MAA4c |
| 6 Sprache | MAA6a, MAA6b, MAA6c, MAA6d | MAA3d und MAA5c |
| 7 iOS und Abschluss | MAA7a, MAA7b, MAA8 | MAA6d |

MAA4 darf parallel zu den Auftragswellen laufen, weil der Stamm das Team-Inventar ist. MAA5 braucht die Auftragsakte aus MAA2b, damit der Fundhinweis am Auftrag sitzt. MAA6 übersetzt die fertigen neuen Masken und die bisherigen Masken beider Apps.

### Status

| ID | Status | Token | Selftest |
|----|--------|-------|----------|
| MAA0 | [x] 2026-12-22 Plan + Verweis `TODOS.md` | 🟢 | — |
| MAA1a | [x] 2026-12-22 Schema Zuweisung Kontakt am Kopf | 🟡 | `bin/mitarbeiter-app-maa1a-selftest.php` |
| MAA1b | [x] 2026-12-22 CRM-Akte weist Kontakte zu und löst die Zuweisung | 🟡 | `bin/mitarbeiter-app-maa1b-selftest.php` |
| MAA1c | [x] 2026-12-22 Staff-API Liste der eigenen Aufträge | 🟡 | `bin/mitarbeiter-app-maa1c-selftest.php` |
| MAA2a | [x] 2026-12-22 Staff-API Akte ohne Beträge | 🟡 | `bin/mitarbeiter-app-maa2a-selftest.php` |
| MAA2b | [x] 2026-12-22 App Liste und Akte | 🟡 | `bin/mitarbeiter-app-maa2b-selftest.php` |
| MAA3a | [x] 2026-12-22 Staff-API Bemerkung | 🟡 | `bin/mitarbeiter-app-maa3a-selftest.php` |
| MAA3b | [x] 2026-12-22 Staff-API Abnahme und Foto | 🔴 | `bin/mitarbeiter-app-maa3b-selftest.php` |
| MAA3c | [x] 2026-12-22 Staff-API Standwechsel ohne Abschluss und ohne Abbruch | 🔴 | `bin/mitarbeiter-app-maa3c-selftest.php` |
| MAA3d | [x] 2026-12-22 App Abnahme, Foto, Bemerkung, Stand | 🔴 | `bin/mitarbeiter-app-maa3d-selftest.php` |
| MAA4a | [x] 2026-12-22 Schema Halter, Ort, Kennzeichen, Ortshistorie | 🟡 | `bin/mitarbeiter-app-maa4a-selftest.php` |
| MAA4b | [x] 2026-12-22 CRM pflegt Halter, Kennzeichen und Ort | 🟡 | `bin/mitarbeiter-app-maa4b-selftest.php` |
| MAA4c | [x] 2026-12-22 Fundort lesen, Hinweistext | 🟡 | `bin/mitarbeiter-app-maa4c-selftest.php` |
| MAA5a | [x] 2026-12-22 Staff-API eigenes Inventar und Fundhinweis am Auftrag | 🟡 | `bin/mitarbeiter-app-maa5a-selftest.php` |
| MAA5b | [x] 2026-12-22 Staff-API Ort melden | 🟡 | `bin/mitarbeiter-app-maa5b-selftest.php` |
| MAA5c | [x] 2026-12-22 App Inventar, Fundhinweis, Ort melden | 🟡 | `bin/mitarbeiter-app-maa5c-selftest.php` |
| MAA6a | [x] 2026-12-22 Sprachkatalog und Wahl in der Mitarbeiter-App | 🟡 | `bin/mitarbeiter-app-maa6a-selftest.php` |
| MAA6b | [x] 2026-12-22 Mitarbeiter-App vollständig Deutsch und Englisch | 🟡 | `bin/mitarbeiter-app-maa6b-selftest.php` |
| MAA6c | [x] 2026-12-22 Kalender-App vollständig Deutsch und Englisch | 🟡 | `bin/mitarbeiter-app-maa6c-selftest.php` |
| MAA6d | [x] 2026-12-22 API-Meldungen folgen der App-Sprache | 🟡 | `bin/mitarbeiter-app-maa6d-selftest.php` |
| MAA7a | [x] 2026-12-22 iOS-Projekt Mitarbeiter-App, Kamera-Hinweis, Datenschutz | 🔴 | `bin/mitarbeiter-app-maa7a-selftest.php` |
| MAA7b | [x] 2026-12-22 Android-Kamera für den Fotonachweis | 🔴 | `bin/mitarbeiter-app-maa7b-selftest.php` |
| MAA8 | [ ] Closeout, Smoke-Liste | 🟢 | — |

---

## Speichermodell

Namen sind Vorgabe. Die bauende Mini-ID darf Spalten nur enger fassen, wenn dieser Plan das dort nachzieht. Kein Backfill.

**`dg_order_job_assignees`** — MAA1a

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `job_id` | Kopf. Löschen des Kopfes ist gesperrt, solange eine Zuweisung existiert |
| `contact_id` | Mitarbeiter-Kontakt |
| `assigned_at` | Beginn |
| `released_at` | Ende. Leer, solange zugewiesen |
| `created_by` | CRM-Benutzer der Zuweisung |

Eine offene Zuweisung je Kopf und Kontakt. Erneutes Zuweisen nach dem Lösen ist eine neue Zeile. Die alte bleibt.

**Bemerkung** — MAA3a

Ereignis am bestehenden `dg_order_job_events`, Art `note`. Text in `note`. `created_by` bleibt der CRM-Benutzer. Der Kontakt steht in `created_by_contact_id` (`195_order_job_event_contact.sql`). Kein `updated_at`. Kein DELETE aus der App.

**`dg_team_asset_holders`** — MAA4a

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `team_asset_id` | Inventareintrag |
| `contact_id` | Halter |
| `held_from` | Beginn |
| `held_until` | Ende. Leer, solange gehalten |
| `created_by` | CRM-Benutzer |

**Ort am Inventar** — MAA4a, Spalten an `dg_team_assets`

| Feld | Zweck |
|------|--------|
| `license_plate` | Kennzeichen, nur Art Fahrzeug, sonst leer |
| `location_kind` | `warehouse`, `vehicle`, `holder`, `unknown` |
| `stock_place_id` | Lagerplatz, nur bei `warehouse` |
| `location_vehicle_id` | Fahrzeug-Inventar, nur bei `vehicle` |

`parent_asset_id` bleibt die bisherige Team-Gliederung. Der aktuelle Ort ist `location_kind`, nicht still aus dem Elternteil geraten. Beim Speichern darf das Büro ein Gerät, das unter einem Fahrzeug gegliedert ist, auf den Ort dieses Fahrzeugs setzen. Die Rückkehr des Fahrzeugs ändert den Ort der Geräte nicht von selbst (E11).

**`dg_team_asset_location_events`** — MAA4a

| Feld | Zweck |
|------|--------|
| `id` | PK |
| `team_asset_id` | Inventareintrag |
| `prev_location_kind` | vorheriger Ort |
| `prev_stock_place_id` | vorheriger Lagerplatz |
| `prev_location_vehicle_id` | vorheriges Fahrzeug |
| `location_kind` | neuer Ort |
| `stock_place_id` | neuer Lagerplatz |
| `location_vehicle_id` | neues Fahrzeug |
| `contact_id` | meldender Kontakt, leer wenn das Büro ändert |
| `created_by` | CRM-Benutzer, leer wenn der Kontakt meldet |
| `created_at` | Zeitpunkt |
| `note` | kurzer Text |

Nur anhängen. Kein `updated_at`. Kein DELETE aus der Oberfläche.

---

## Prompt-Aufbau (verbindlich)

1. Git aktualisieren (`git fetch` / `git pull` auf `master`).
2. **Ganzen** Plan `docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md` lesen. Danach **nur** die genannte Mini-ID.
3. Nur diese Mini-ID implementieren.
4. Testen (genannter Selftest, bei App-Code `flutter test` in der genannten App).
5. Plan-Statushaken `[x]` + nötige Docs.
6. Commit, Push, Pull-Request. **Nicht mergen.**

Chat-Prompt:

`Nur Mini-ID MAA… laut docs/MITARBEITER-APP-AUFTRAG-REST-PLAN.md. Nur genannte Datei(en). Kein Tenant-Hardcode. Keine Secrets. Keine Beträge in der App. Nicht mergen.`

---

## Mini-IDs

### MAA0 — Plan

- Neu: dieser Plan.
- Ändern: `docs/TODOS.md`, `docs/MOBILE-APPS-PLAN.md` nur Verweis.
- Kein Feature-PHP, keine App.
- Erledigt mit diesem Plan.

### MAA1a — Schema Zuweisung

- Neu: Migration für `dg_order_job_assignees`, Selftest.
- Ändern: `src/Database/MigrationRunner.php`.
- Nummer = nächste freie auf `master`. Keine UI, keine API.
- Selftest: Tabelle und Fremdschlüssel da; zweite offene Zeile desselben Kontakts am selben Kopf wird abgelehnt.
- Erledigt. Migration `194_order_job_assignees.sql`.

### MAA1b — Zuweisung in der CRM-Akte

- Neu: Dienst zum Zuweisen und Lösen, Selftest.
- Ändern: `src/autoload.php`, `views/modules/auftrag.php`, `index.php` nur POST Zuweisen und Lösen, Historie.
- Nur Kontakte mit Mitarbeiterrolle. Teilrecht darf am eigenen Kopf zuweisen. Vollrecht an jedem Kopf.
- Lösen setzt `released_at`. Die Zeile bleibt.
- Katalog: sichtbare Texte der Akte über den bestehenden Auftragskatalog, Deutsch und Englisch.
- Noch keine App.
- Erledigt. Dienst `OrderJobAssigneeService`. Lösen setzt `released_at`. Die Historie zeigt Zuweisen und Lösen.

### MAA1c — Liste der eigenen Aufträge

- Ändern: `src/Mobile/MobileStaffApi.php`, Selftest.
- `GET /api/mobile/staff/jobs` liefert nur offene Zuweisungen des angemeldeten Kontakts: Kennung, Bezeichnung, Stand, Frist, Kunde.
- Fremder Kopf fehlt. Hauptswitch aus: leere Liste und Hinweis, dass die Auftragsbearbeitung aus ist.
- Noch keine Akte, noch keine App-Maske.
- Erledigt. Abschluss und Abbruch fehlen in der offenen Liste.

### MAA2a — Akte lesen

- Ändern: `MobileStaffApi`, Selftest.
- `GET /api/mobile/staff/jobs/{id}` nur bei offener eigener Zuweisung.
- Felder nach E3. Positionen ohne Preis. Kein Snapshot, keine Marge, kein Satz.
- Fremder oder gelöster Kopf: 404.
- Noch kein Schreiben, noch kein Fundhinweis.
- Erledigt. `GET /api/mobile/staff/jobs/{id}` liest die eigene Akte. Positionen ohne Betrag. Zugewiesene Mittel ohne Fundhinweis. Abnahme nur lesen, ohne neuen Durchgang.

### MAA2b — App Liste und Akte

- Neu: Liste und Akte in `apps/mitarbeiter/lib/`.
- Ändern: `shell_page.dart` um den Bereich Aufträge, Selftest, `flutter test`.
- Liste, Tipp öffnet die Akte, Zurück zur Liste. Leere Liste hat einen kurzen Satz.
- Noch keine Abnahme, kein Foto, kein Standwechsel, kein Inventar.
- Texte in dieser ID noch Deutsch. MAA6b zieht sie in den Katalog.
- Erledigt. Bereich Aufträge in der Mitarbeiter-App. Liste der eigenen offenen Aufträge, Tipp öffnet die Akte, Zurück zur Liste. Positionen ohne Betrag. Abnahme nur lesen.

### MAA3a — Bemerkung

- Ändern: `MobileStaffApi`, `OrderJobService` oder der Dienst, der die Historie schreibt, CRM-Akte zeigt die Bemerkung, Selftest.
- `POST` nur am eigenen offenen Kopf. Leerer Text wird abgelehnt.
- Selftest: Bemerkung steht in der Historie; fremder Kopf wird abgelehnt; zweiter Text lässt den ersten stehen.
- Erledigt. `POST /api/mobile/staff/jobs/{id}/notes`. Kontakt in `created_by_contact_id`. CRM-Historie zeigt Text, Person und Zeitpunkt.

### MAA3b — Abnahme und Foto

- Ändern: `MobileStaffApi`, bestehende `OrderJobAcceptanceService` und Fotoablage, Selftest.
- Lesen der Kriterien des aktuellen Durchgangs. Foto anhängen. Erfüllen nur mit Foto.
- Baustein Checkliste aus: Route lehnt ab.
- Selftest: Erfüllung ohne Foto abgelehnt; fremder Dateityp abgelehnt; zweites Foto löscht das erste nicht; fremder Kopf abgelehnt.
- Noch kein Standwechsel.
- Erledigt. `GET /api/mobile/staff/jobs/{id}/acceptance` liest den aktuellen Durchgang und legt ihn bei Bedarf an. Foto und Erfüllung nutzen denselben Dienst wie die CRM-Akte. Download nur am eigenen Kopf, ohne Ablagepfad.

### MAA3c — Standwechsel

- Ändern: `MobileStaffApi`, Aufruf von `OrderJobService::changeStatus`, Selftest.
- Nur eigener offener Kopf. Abschluss und Abbruch werden abgelehnt, auch wenn der Katalog den Wechsel im CRM erlaubt.
- Offene Pflicht sperrt wie AB16e.
- Selftest: erlaubter Wechsel schreibt dasselbe Ereignis wie die Akte und lässt `document_status`; Abschluss aus der App abgelehnt; offene Pflicht sperrt; fremder Kopf abgelehnt.
- Erledigt. `POST /api/mobile/staff/jobs/{id}/status` ruft denselben Standwechsel wie die CRM-Akte. Abschluss und Abbruch bleiben im Büro. Offene Pflicht sperrt. Der Kontakt steht am Ereignis.

### MAA3d — App Ausführung

- Ändern: Akte in `apps/mitarbeiter/`, Selftest, `flutter test`.
- Abnahme abhaken, Foto aus Kamera oder Galerie, Bemerkung, nächsten Stand wählen.
- Gesperrter Wechsel zeigt den Grund. Erfolg lädt die Akte neu.
- Android-Manifest in dieser ID nur, soweit der gewählte Bildweg es schon ohne neue Plattform-ID braucht. Die eigene Kamera-Freigabe bleibt MAA7b.
- Erledigt. Die Akte hakt die Abnahme ab, hängt ein Foto aus Kamera oder Galerie an, schreibt eine Bemerkung und setzt den nächsten Stand ohne Abschluss und ohne Abbruch. Gesperrter Wechsel zeigt den Grund. Erfolg lädt die Akte neu.

### MAA4a — Schema Inventarort

- Neu: Migration für Halter, Ortsspalten, Kennzeichen, Ortshistorie, Selftest.
- Ändern: `MigrationRunner`.
- Bestehende Inventarzeilen: `location_kind = unknown`, Kennzeichen leer. Kein geratener Lagerplatz.
- Selftest: Spalten da; unbekannter Ort ist der Start.
- Erledigt. Migration `196_team_asset_location.sql`. Bestehende Inventarzeilen starten mit `location_kind = unknown` und leerem Kennzeichen. Lagerplatz und Fahrzeugort haben Fremdschlüssel. Die Paarung „nur bei warehouse“ und „nur bei vehicle“ setzt MAA4b beim Speichern, weil MariaDB CHECK und Fremdschlüssel auf derselben Spalte nicht zusammen zulässt.

### MAA4b — CRM pflegt Halter und Ort

- Ändern: Team-Inventar in der bestehenden Team-Maske, `TeamRepository`, Selftest.
- Büro setzt Halter, Kennzeichen am Fahrzeug, Ort Lagerplatz oder Fahrzeug oder Halter oder unbekannt.
- Jede Ortsänderung schreibt die Historie.
- UI nur Katalog-Klassen. Guard `php bin/ui-form-spacing-selftest.php`.
- Sichtbare Texte über den HR-Katalog, Deutsch und Englisch.
- Erledigt. Die Team-Maske setzt Halter, Kennzeichen am Fahrzeug und den Ort Lagerplatz, Fahrzeug, Halter oder unbekannt. Jede Ortsänderung schreibt die Historie. Die Rückkehr des Fahrzeugs ändert den Ort der Geräte nicht.

### MAA4c — Fundort lesen

- Neu: Lesedienst für aktuellen Ort und Hinweistext, Selftest.
- Ändern: `src/autoload.php`.
- Hinweis nach E10 und E11. Fahrzeug ohne Kennzeichen nennt Name und Inventarnummer.
- Selftest: Lager nennt Lager, Regal, Platz; Fahrzeug nennt Kennzeichen; Fahrzeug zurück und Gerät weiter am Fahrzeug nennt weiter das Kennzeichen; unbekannter Ort sagt, dass der Ort fehlt.
- Noch keine App.
- Erledigt. `TeamAssetLocationService` liest den gespeicherten Ort und bildet den Hinweis. Lager nennt Lager, Regal und Platz. Fahrzeug nennt das Kennzeichen, ohne Kennzeichen Name und Inventarnummer. Die Rückkehr des Fahrzeugs lässt den Hinweis des Geräts beim Kennzeichen. Unbekannter Ort sagt, dass der Ort fehlt. Fehlende Zuordnung sagt, dass am Auftrag noch kein Gerät zugeordnet ist.

### MAA5a — Inventar lesen

- Ändern: `MobileStaffApi`, Auftragsakte der Staff-API um den Fundhinweis, Selftest.
- `GET /api/mobile/staff/inventory` listet offene Halter-Zuweisungen des Kontakts.
- Am eigenen Auftrag steht je Einsatzmittel der Hinweis aus MAA4c.
- Fremdes Inventar ohne eigenen Auftrag und ohne eigene Halterschaft fehlt.
- Erledigt. `GET /api/mobile/staff/inventory` listet nur offene eigene Halterschaft. Am eigenen Auftrag steht je Einsatzmittel der Hinweis aus dem Lesedienst. Persönliches Inventar bleibt sichtbar, wenn die Auftragsbearbeitung oder die Einsatzmittel aus sind. Noch kein Melden des Orts, noch keine App-Maske.

### MAA5b — Ort melden

- Ändern: `MobileStaffApi`, Ort und Historie, Selftest.
- Nur Mittel, das der Kontakt hält oder das an seinem offenen Auftrag hängt.
- Selftest: Meldung schreibt Historie; fremdes Mittel abgelehnt; Artikelbestand unverändert.
- Erledigt. `POST /api/mobile/staff/inventory/{id}/location` meldet mitgenommen, Fahrzeug oder Lagerplatz. Die Historie nennt Kontakt und Zeitpunkt. Die Rückkehr des Fahrzeugs lässt eingelegte Geräte am Fahrzeug. Noch keine App-Maske.

### MAA5c — App Inventar

- Neu: Bereich Inventar in `apps/mitarbeiter/lib/`.
- Ändern: Shell, Auftragsakte um den Fundhinweis, Ort melden, Selftest, `flutter test`.
- Hinweistexte nach E10. Texte in dieser ID noch Deutsch.
- Erledigt. Die Mitarbeiter-App zeigt das eigene Inventar und am Auftrag den Fundhinweis. Ort melden setzt mitgenommen, Fahrzeug oder Lagerplatz. Die Inventarliste liefert dafür Lagerplätze und Fahrzeuge. Am Mittel steht die Inventarkennung, damit die Akte den Ort melden kann.

### MAA6a — Sprachwahl Mitarbeiter-App

- Neu: Katalog `de` und `en` in der Mitarbeiter-App, Lader, Fallback Deutsch.
- Ändern: `main.dart`, Login oder Profil für die Wahl, Speichern am Gerät.
- Noch nicht alle Masken. Selftest prüft Lader und Fallback.
- Erledigt. Katalog `de` und `en`, Lader mit Fallback Deutsch. Login und Profil wählen die Sprache. Die Wahl bleibt am Gerät. Ohne Wahl gilt die Gerätesprache `en`, sonst Deutsch. Die übrigen Masken folgen in MAA6b.

### MAA6b — Mitarbeiter-App vollständig

- Ändern: alle sichtbaren Texte der Mitarbeiter-App, bisherige und neue Masken, auf den Katalog.
- `flutter test`. Selftest: kein festes Benutzer-Literal mehr in den genannten Dart-Dateien der App, außer geschützte Beispiele in Tests.
- Englisch vollständig für dieselben Texte.
- Erledigt. Alle sichtbaren Texte der Mitarbeiter-App, bisherige und neue Masken, liegen im Katalog. Englisch ist vollständig für dieselben Texte. Fehlt ein englischer Text, erscheint Deutsch. Datum bleibt `TT.MM.JJJJ`. Name, Kennzeichen, Inventarnummer und Belegnummer bleiben unverändert. API-Meldungen folgen in MAA6d.

### MAA6c — Kalender-App vollständig

- Neu: Katalog und Sprachwahl in `apps/kalender/`.
- Ändern: alle sichtbaren Texte der Kalender-App.
- Kein Auftragsfeature, kein iOS-Ordner.
- `flutter test` in `apps/kalender`.
- Erledigt. Katalog `de` und `en`, Sprachwahl vor der Anmeldung, bei der Anmeldung und in der Terminansicht. Alle sichtbaren Texte der Kalender-App liegen im Katalog. Englisch ist vollständig für dieselben Texte. Fehlt ein englischer Text, erscheint Deutsch. Datum bleibt `TT.MM.JJJJ`. Name, Buchungscode und Leistungsname aus dem CRM bleiben unverändert. Kein Auftragsfeature, kein iOS-Ordner. API-Meldungen folgen in MAA6d.

### MAA6d — API-Meldungen

- Ändern: Staff-API und Kunden-API lesen die Sprache aus der Anfrage. Feste Meldungen Deutsch und Englisch. Fallback Deutsch.
- Selftest: englische Anfrage erhält die englische Meldung; unbekannte Sprache erhält Deutsch; der Schlüssel erscheint nicht.
- Erledigt. Staff-API und Kunden-API lesen die Sprache aus der Anfrage. Beide Apps senden die gewählte Sprache. Feste Meldungen folgen Deutsch oder Englisch. Unbekannte Sprache und fehlende Übersetzung bleiben Deutsch. Der Schlüssel erscheint nicht.

### MAA7a — iOS Mitarbeiter-App

- Neu: `apps/mitarbeiter/ios/` per Flutter-Plattform, Bundle-ID `de.dgcrm.mitarbeiter`.
- Kamera- und Fotohinweis in der iOS-Info, nur für den Fotonachweis.
- Ändern: `apps/mitarbeiter/STORE-PREP.md`, `docs/MOBILE-APPS-PRIVACY.md`.
- Kein Zertifikat, kein Upload, keine Secrets.
- Selftest: `ios/` vorhanden, Bundle-ID gesetzt, Hinweistext vorhanden.
- Erledigt. Das Flutter-Projekt `ios/` liegt mit Bundle-ID `de.dgcrm.mitarbeiter`. Die iOS-Info nennt Kamera und Fotomediathek nur für den Fotonachweis am eigenen Auftrag. Kein Zertifikat, kein Upload, keine Secrets. Die Kalender-App bleibt ohne iOS-Ordner.

### MAA7b — Android Fotonachweis

- Ändern: Android-Manifest der Mitarbeiter-App nur für Kamera bzw. Bildwahl beim Fotonachweis. Kein Standort.
- Datenschutz-Doc: Kamera nur bei Nutzeraktion.
- Selftest: Manifest enthält die Freigabe; `ACCESS_FINE_LOCATION` fehlt weiter.
- Erledigt. Das Android-Manifest der Mitarbeiter-App erklärt die Kamera nur für den Fotonachweis. Die Freigabe erscheint erst nach dem Tipp. `ACCESS_FINE_LOCATION` fehlt weiter. Die Bildwahl bleibt der Datei-Picker bei Nutzeraktion. Die Kalender-App bleibt ohne Kamera.

### MAA8 — Closeout

- Alle Statuszeilen `[x]`. Docs und README der Mitarbeiter-App nennen Auftrag, Inventar, Sprache, Android und iOS.
- Smoke Mensch auf Dev, Liste unten. Kein Store-Upload. Kein Ausrollen in dieser ID.

---

## Smoke Mensch

Nach dem Hochladen des CRM-Codes und einem eigenen Bau der App. Dev `ganz-om.de`. Keine echten Kundendaten in Screenshots.

1. Mitarbeiter ohne CRM-Login, mit PIN. Im CRM einem Auftrag zuweisen. App zeigt den Auftrag in der Liste. Fremder Auftrag fehlt.
2. Akte öffnen. Bezeichnung, Kunde, Frist, Stand, Position ohne Preis. Kein Betrag.
3. Pflichtkriterium ohne Foto: Erfüllen wird abgelehnt. Foto hochladen, abhaken. Stand auf den nächsten erlaubten Stand. CRM-Akte zeigt Foto, Abnahme und Stand. Belegstatus unverändert.
4. Bemerkung in der App. CRM-Historie zeigt Text, Person, Zeitpunkt.
5. Abschluss und Abbruch fehlen in der App. Offene Pflicht sperrt den Wechsel.
6. Fahrzeug und Handy dem Mitarbeiter zuweisen. App Inventar zeigt beides.
7. Auftrag braucht ein Gerät. Gerät liegt im Lager: Hinweis nennt Lager, Regal, Platz. Gerät liegt im Fahrzeug: Hinweis nennt das Kennzeichen.
8. Auftrag des Vortags fertig, Fahrzeug zurück, Gerät noch im Fahrzeug: Hinweis nennt weiter das Kennzeichen, nicht das Lager.
9. Ort in der App melden: Gerät zurück am Lagerplatz. Danach zeigt ein neuer Hinweis den Lagerplatz.
10. App-Sprache Englisch: Liste, Akte, Inventar, Login. Datum bleibt `TT.MM.JJJJ`. Kennzeichen unverändert.
11. Kalender-App auf Englisch: Buchungsmaske und eigene Termine. Kein deutscher Rest außer Eigennamen.
12. Android: Fotonachweis mit Kamera. iOS: Projekt baut; Gerätetest durch den Menschen, sobald ein Mac und ein Gerät da sind.

---

## Nicht in dieser Serie

GPS, Geofencing, Offline-Vollmodus, Push bei Zuweisung, Store-Upload, iOS der Kalender-App, weitere Sprachen, Beträge in der App, Abschluss aus der App, Lagerbuchung, Anlagenbuch.
