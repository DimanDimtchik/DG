# DG CRM — ToDos & aktueller Stand

> **Regeln (nicht hier):** [`AGENTS.md`](../AGENTS.md) · SSH: [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md)

Stand: **2026-12-18** — Roadmap: **[`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md)** (A→C FiBu/Hetzner · **D0 Lohn:** zuerst Lexware-Office-Niveau, dann SV-Automatik, dann Baulohn-Produkt · D1 Jahresblock). Lohn-Detailquelle: [`LOHNABRECHNUNG-ERWEITERUNG.md`](LOHNABRECHNUNG-ERWEITERUNG.md).

**Nächste Session:** **C3 / IC8–IC11** [`IQ-C3-CUTOVER-REST-PLAN.md`](IQ-C3-CUTOVER-REST-PLAN.md) (Fritz-DNS/Install wartet) · LDAP LT9b–d · ERiC · **L10**. **AF0–AF10 ✅** · **NP0–NP11 ✅** · **SP0–SP6 ✅** · **AB0–AB20 ✅** (Smoke Mensch auf Dev nach dem Hochladen).

**Ops-Merkposten (GEX45):** Ollama **SKB1 ✅** + CRM-Proxy **SKC1 ✅** (`llm.ganz-soft.de`) · SearXNG-Proxy **KW1c ✅** (`search.ganz-soft.de`) · OpenHands SearXNG-MCP **KW7 ✅** (`127.0.0.1:8811`). OpenHands **SKP0 ✅** · **SKP1a–e ✅** (`/superkihel` → `https://agent.ganz-soft.de/`, MCP ohne Basic Auth). Details: [`SUPERKICHEL-SKP-PLAN.md`](SUPERKICHEL-SKP-PLAN.md) · [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md).

**Weg A (Desktop-Agent):** optional **KA0–KA6** → [`KI-AGENT-WEG-A-PLAN.md`](KI-AGENT-WEG-A-PLAN.md) · **KA0 ✅** · **KA1a–c ✅** · **KA2a–d ✅** · **PC-Checkliste** im Plan · noch **KA1d**/KA3/KA4. Primär jetzt Super-Kichel + OpenHands (SKP0).

---

## Aktive Implementierungs-Liste (verbindlich abarbeiten)

| Phase | Datei | Inhalt |
|-------|--------|--------|
| **A → D** | [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) · A tokenarm: [`PHASE-A-REST-PLAN.md`](PHASE-A-REST-PLAN.md) | GoBD/Tests/IQ → Hetzner → ELSTER/LDAP → **Lohn D0 A→B→C** → E-Bilanz/KSt/GewSt & Rest |
| Vor-Check | [`VOR-HETZNER-CHECK.md`](VOR-HETZNER-CHECK.md) | Shared Core, Minify, GoBD-Stichprobe |
| Shared Core | [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) | GEX45: `/var/www/dg-crm/shared` + Instanz-Hüllen (SC0–SC7) |
| ELSTER | [`ELSTER-ERIC-TODO.md`](ELSTER-ERIC-TODO.md) | Phases nach Umzug |
| Tests | [`TESTLISTE-2026-09-22.md`](TESTLISTE-2026-09-22.md) | Manuelle Smoke ganz-soft |
| ERP V2 | [`ERP-ERWEITERUNG-LASTENHEFT-V2.md`](ERP-ERWEITERUNG-LASTENHEFT-V2.md) · Rest tokenarm: [`ERP-REST-PLAN.md`](ERP-REST-PLAN.md) | Lohn/Baulohn, Zertifizierungen, Maschinen-Gemeinkosten, Akademie-Wissensbrücke |
| Super-Kichel / GEX | [`SUPERKICHEL-GEX-PLAN.md`](SUPERKICHEL-GEX-PLAN.md) · UI: [`SUPERKICHEL-UI-PLAN.md`](SUPERKICHEL-UI-PLAN.md) · Agent: [`SUPERKICHEL-SKP-PLAN.md`](SUPERKICHEL-SKP-PLAN.md) | **SKU/SKC/SKD/SKP0 ✅** · **SKP1a–e ✅** |
| Kichel RAG → Training | [`KICHEL-RAG-TRAINING-PLAN.md`](KICHEL-RAG-TRAINING-PLAN.md) · Basis [`KICHEL-PHASE2.md`](KICHEL-PHASE2.md) | **KR0–9 ✅** · **KL0–5 ✅** · **MS0–MS7 ✅** · **KR8b ✅** · **KH0–3 ✅** · **KI0 ✅** · KI1–3/KT/KP gesperrt |
| Kichel MiLoG/SGB | [`KICHEL-MILOG-SGB-PLAN.md`](KICHEL-MILOG-SGB-PLAN.md) | **MS0–MS7 ✅** (Welle 1 geschlossen; keine Tarifverträge) |
| Kichel Web-Recherche | [`KICHEL-WEB-RECHERCHE-PLAN.md`](KICHEL-WEB-RECHERCHE-PLAN.md) | **KW0–KW8 ✅** Web-RAG + Whitelist-Fetch + OpenHands MCP + `needs_web` |
| Kunde ohne Domain | [`KUNDE-SUBDOMAIN-REST-PLAN.md`](KUNDE-SUBDOMAIN-REST-PLAN.md) | Auto-Host `{id}.ganz-soft.de` · **DS0–DS8 ✅** (Live-Smoke `99999` A→GEX + `/login` 200) |
| **Neukunde Sofort-Provision** | [`NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md`](NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md) · DS* · KDV · Shop | Bestellung → GEX-Hülle/DB/TLS → öffentliches `/install.php` · **NP0–NP11 ✅** · kein SSH-On-Prem |
| **Shop Provision-Fail** | [`SHOP-PROVISION-FAIL-REST-PLAN.md`](SHOP-PROVISION-FAIL-REST-PLAN.md) · Parent [`SHOP-TODO.md`](SHOP-TODO.md) Phase 3 | Zahlung ok / Provision fail → Alert + Retry-Queue · **SP0–SP6 ✅** · kein Stripe-live in SP* |
| LDAP | [`LDAP-PHASE2-REST-PLAN.md`](LDAP-PHASE2-REST-PLAN.md) · Spec [`LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md`](LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md) · Checkliste [`LDAP-OPENSTAGE-PC-CHECKLISTE.md`](LDAP-OPENSTAGE-PC-CHECKLISTE.md) | Ein Plan: Fehler/Korrektur · LP* ❌ FEHLERHAFT · **LT*** Telefonbuch · Login **lokal** · **LT0–LT10 ✅** · Gerätetest Mensch LT9b–d offen |
| **KDV Betreiber + Install** | [`KDV-BETREIBER-REST-PLAN.md`](KDV-BETREIBER-REST-PLAN.md) · Legacy [`KDV-TODO.md`](KDV-TODO.md) | **SI0–SI5 ✅** · **KB0–KB14 ✅** · Betreiber **`dg.ganz-om.de`** · Sofort-Apply = **NP*** |
| **C2 Backup / Retention** | [`C2-BACKUP-RETENTION-REST-PLAN.md`](C2-BACKUP-RETENTION-REST-PLAN.md) · Parent [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) C2 | **CB0–CB8 ✅** · Off-site-Ist All-Inkl · Box später (CB3 Spec behalten) |
| **Install-Migration** | [`INSTALL-IMPORT-MIGRATION-REST-PLAN.md`](INSTALL-IMPORT-MIGRATION-REST-PLAN.md) · Formate [`IMPORT-FORMATE.md`](IMPORT-FORMATE.md) | **IM0–IM12 ✅** Interview/Staging bei `/install.php` · GEX-DB/SMTP · Sage/Buhl · OPOS+Website-Import · Freigabe nach Login |
| **Install-Auth / Einladung** | [`INSTALL-AUTH-REST-PLAN.md`](INSTALL-AUTH-REST-PLAN.md) | **IA0–IA6 ✅** — Einladung → Passwort → geschützter `/install.php` · Fortsetzen nach Abbruch · Ops-CLI |
| **C3 IQ-Cutover** | [`IQ-C3-CUTOVER-REST-PLAN.md`](IQ-C3-CUTOVER-REST-PLAN.md) · Parent [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) C3 | **IC0–IC5 ✅** · **IC7 via NP10 ✅** · **IC6 [~]** · **IC8–IC11** offen |
| **Anlagenbuch / AfA (D1)** | [`ANLAGENBUCH-REST-PLAN.md`](ANLAGENBUCH-REST-PLAN.md) · Parent [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md) D1 | **AF0–AF10 ✅** 2026-12-18 (Closeout; Welle 1) |

**Nächster Block:** **C3 / IC8–IC11** (Fritz-DNS/Install wartet) · LDAP LT9b–d · ERiC/C1 · **L10** · **IA0–IA6 ✅** · **AF0–AF10 ✅** · **SP0–SP6 ✅** · **NP0–NP11 ✅** · **IM/C2/KDV/DS ✅**.

**Ops 2026-12-04:** Lizenzserver `license-server.ganz-soft.de` All-Inkl → **GEX45 ✅** (DB `license_ganz_soft`, LE, Smoke `/check`+Admin) — [`LICENSE-SERVER-GEX-CUTOVER.md`](LICENSE-SERVER-GEX-CUTOVER.md). All-Inkl-Quelle noch Rollback-fähig (L10 offen).  
**Ops 2026-12-04 (neben CRM):** `shop.ganz-soft.de` → GEX45 Basis-Cutover ✅ — [`SHOP-GEX-CUTOVER.md`](SHOP-GEX-CUTOVER.md) · `kasse.ganz-soft.de` → GEX45 Basis-Cutover ✅ (DB+LE+503; WP-Plugin/Theme-Restore offen) — [`KASSE-GEX-CUTOVER.md`](KASSE-GEX-CUTOVER.md).

**Ops 2026-12-05:** SSH-Fingerprints in [`CLOUD-AGENT-ACCESS.md`](CLOUD-AGENT-ACCESS.md) an Ist-Secrets angeglichen (DG `NdD/16…`, IQ `zN+r33…`, Hetzner Cloud `G0wefx5t4ZU1…` / Comment `hetzner-gex45-cursor-agent-tablet-20261205`). Setup-Skripte prüfen Fingerprint + Passphrase · Hetzner-Smoke `SSH_OK`.

**Ops 2026-12-06:** Fremdsoftware-Regel **global** in `AGENTS.md` §5 · Cloud-ESP (Brevo/…) aus Mail-Phase-2 entfernt · Default self-host Mailcow — [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md) · Phase 1 weiter All-Inkl SMTP/IMAP.  
**Ops 2026-12-18:** Mail Phase 2 **MG2 ✅** (Live-Auth-DNS `ganz-om.de`) · **MG3 P1–P10 ✅** · **MG4 ✅** · **MG5 Live ✅** (MX `ganz-om.de` → `mail.ganz-soft.de` · Parität · Inbound/Submission-Smoke) · **C9/C10 offen** (48 h · TTL hoch · All-Inkl stilllegen) · **php-imap PECL ✅** — [`MAIL-GEX-PHASE2.md`](MAIL-GEX-PHASE2.md).

**Beleg-Mail / PDF (Dev-Abnahme 2026-12-23):** Plan [`BELEG-MAIL-PDF-REST-PLAN.md`](BELEG-MAIL-PDF-REST-PLAN.md) — **RM0 ✅** · **RM1 ✅** Logo · **RM2 ✅** Tabelle · **RM3 ✅** PDF · **RM4 ✅** Bank/GiroCode · **RM5 ✅** `.ics` · **RM6 ✅** Dev-Versand. Serie RM0–RM6 abgeschlossen.

**Hausmeister-Probe (Plan 2026-12-23):** [`HAUSMEISTER-PROBE-REST-PLAN.md`](HAUSMEISTER-PROBE-REST-PLAN.md) — **HP0 ✅** · **HP1 ✅** Formularmail mit Anhängen · **HP2 ✅** Taste Kunde anlegen · **HP3 ✅** Anhänge an den Kunden · **HP4 ✅** Formular-Eingang · **HP5 ✅** Annahme setzt Planung · **HP6 ✅** Foto am Auftrag und am Kriterium · **HP7 ✅** Unterschrift am Auftrag und am Kriterium. Als Nächstes **HP8** Reklamation mit kostenloser Nachbesserung. Probe auf Dev erst nach HP1–HP8.

**Vorankündigung und Feldhilfe (2026-12-23):** [`VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md`](VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md) — **HV0–HV2 ✅** · **VA1–VA4 ✅** · **FH1–FH6 ✅**. Serie erledigt. Ungelesene Meldungen erscheinen nach der Anmeldung, die Taste **Hilfe** öffnet den vorhandenen Eintrag.

**Rezeptur-Erweiterung (Plan 2026-12-24):** [`REZEPTUR-ERWEITERUNG-REST-PLAN.md`](REZEPTUR-ERWEITERUNG-REST-PLAN.md) — **RX0 ✅** Plan. Als Nächstes **RX1** Zugang Standorte, erst nach Freigabe. Backlog, nicht vor dem Cutover. Eine Datei: Grundstück, Gebäude, Arbeitsplatz, Lager lesen, 2D und 3D.

**Backlog (nicht jetzt):** **Auftragsbearbeitung** — Plan [`AUFTRAGSBEARBEITUNG-REST-PLAN.md`](AUFTRAGSBEARBEITUNG-REST-PLAN.md) (**AB0 ✅** · **AB0b ✅** · **AB0c ✅** Standkatalog geplant · **AB1 ✅** Zugang · **AB2 ✅** Schema · **AB3 ✅** Kopf · **AB4 ✅** Liste · **AB5 ✅** Akte · **AB6 ✅** Stand und Historie · **AB7a ✅** Board-Seite · **AB7b ✅** Standwechsel an der Karte · **AB7c ✅** Katalog in den Einstellungen · **AB7d ✅** Liste, Akte und Board lesen den Katalog · **AB7 ✅** Wechsel nach Rolle · **AB8a ✅** Überfällig in der Liste · **AB8 ✅** Hinweis im Handlungsbedarf · **AB9 ✅** Umsatz am Vorgang · **AB10a ✅** Übersicht der Auswertung · **AB10b ✅** CSV · **AB10 ✅** · **AB0d ✅** Abnahme je Durchgang geplant · **AB11a ✅** Kalkulationssatz · **AB11b ✅** Stunden am Vorgang · **AB11 ✅** · **AB0e ✅** Einsatzmittel aus dem Team-Inventar geplant · **AB12 ✅** Material am Vorgang · **AB12b ✅** Einsatzmittel am Vorgang · **AB13a ✅** Ergebnis mit Kosten · **AB13b ✅** Snapshot bei Abschluss · **AB13 ✅** · **AB14 ✅** Pipeline der Angebote · **AB15a ✅** Einsatz am Terminkalender · **AB15b ✅** Abwesenheitshinweis · **AB15 ✅** · **AB16a ✅** Pflichtkriterien in den Einstellungen · **AB16b ✅** Schema Durchgang, Kriterium, Foto · **AB16c ✅** Kriterien am Durchgang · **AB16d ✅** Fotonachweis und Erfüllung · **AB16e ✅** Wechsel gesperrt bei offener Pflicht · **AB16 ✅** · **AB17 ✅** Meilensteine · **AB18a ✅** Arbeitsplatz und Belegung lesen · **AB18b ✅** Rezeptur-Snapshot lesen · **AB18c ✅** Linienstatus lesen · **AB18 ✅** · **AB19a ✅** Token für den Kundenstand · **AB19b ✅** öffentliche Seite Kundenstand · **AB19 ✅** · **AB20 ✅** Closeout; Serie **AB0–AB20 ✅**; Smoke Mensch auf Dev nach dem Hochladen, Liste im Plan; Kern auf der Belegkette, Bausteine in den Einstellungen, Auftragsergebnis als Nachkalkulation; Abnahme je Durchgang mit Pflichtkriterien, Zusatz am Vorgang und Fotonachweis, Mini-IDs AB16a–AB16e). · **Gantt / Zeitplan** — Plan [`GANTT-REST-PLAN.md`](GANTT-REST-PLAN.md) (**GT0 ✅** · **GT1 ✅** Schalter, Menü, Recht · **GT2 ✅** Schema `191_order_job_schedule.sql` · **GT3 ✅** Balken lesen und Vorgangsbalken setzen · **GT4 ✅** Übersicht mehrerer Vorgänge · **GT5 ✅** Schritte am Vorgang · **GT6 ✅** Abhängigkeit Ende vor Anfang · **GT7 ✅** Meilenstein- und Einsatzmarken · **GT8 ✅** Balken verschieben · **GT9 ✅** Closeout; Serie **GT0–GT9 ✅**; Smoke Mensch auf Dev nach dem Hochladen, Liste im Plan; AB-Gate auf `master` erfüllt; Balken, Schritte, Abhängigkeit im selben Vorgang; Menüname Zeitplan). · **Planer** — Plan [`PLANER-REST-PLAN.md`](PLANER-REST-PLAN.md) (VP0–VP63 nach Auftrag; Schalter aus, Menüname Planer; 2D, 3D, Gebäude, Lager, Maschinen, Photovoltaik, Produkt, Büro, Stammdaten, DXF, glTF, IFC; Backlog, nicht vor dem Cutover). · **Datumsanzeige deutsch** — Plan [`DATUMSANZEIGE-REST-PLAN.md`](DATUMSANZEIGE-REST-PLAN.md) (**DF0 ✅** · **DF1 ✅** Bestand · **DF2 ✅** Helfer · **DF3 ✅** FiBu · **DF4 ✅** Mails · **DF5 ✅** übriges CRM · **DF6 ✅** Einstellung mit Vorschau · **DF7 ✅** Closeout; Serie **DF0–DF7 ✅**; Smoke Mensch auf Dev nach dem Hochladen, Liste im Plan; Speicherung ISO, Anzeige `TT.MM.JJJJ`, FiBu ohne Tag/Monat-Tausch; Abschnitt Zeitzone und Sprache). · **CRM-Mehrsprachigkeit** — Plan [`MEHRSPRACHIGKEIT-REST-PLAN.md`](MEHRSPRACHIGKEIT-REST-PLAN.md) (**ML0 ✅** · **ML1 ✅** Bestand · **ML2 ✅** Katalog, Sprache, Fallback · **ML3 ✅** Widget, Login, Profil · **ML4 ✅** Rahmen · **ML5 ✅** lang und translate=no · **ML6 ✅** Kontakte bis Skripte · **ML7 ✅** Dokumentsprache gespeichert · **ML8 ✅** Kundenbeleg, PDF und Begleitmail · **ML9 ✅** Closeout; Serie **ML0–ML9 ✅**; Smoke Mensch auf Dev nach dem Hochladen, Liste im Plan; Poedit frei, Browser nur vorbereitet, Dokumentsprache für Kundenbelege, FiBu-Datum bleibt `TT.MM.JJJJ`). · **Kichel Web-Recherche** — Plan [`KICHEL-WEB-RECHERCHE-PLAN.md`](KICHEL-WEB-RECHERCHE-PLAN.md) (**KW0–KW8 ✅**). · **Kichel MiLoG/SGB** — Plan [`KICHEL-MILOG-SGB-PLAN.md`](KICHEL-MILOG-SGB-PLAN.md) (**MS0–MS7 ✅**; weitere SGB/MiLoV-Re-Point nur nach Auftrag). · **Artikel-Eigenschaften / Branchengruppen** — Plan [`ARTIKEL-EIGENSCHAFTEN-PLAN.md`](ARTIKEL-EIGENSCHAFTEN-PLAN.md) · Rest tokenarm: [`ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md`](ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md) (Issue [#1](https://github.com/DimanDimtchik/DG/issues/1); **AP0–AP9 ✅** · **AP12 ✅** Restplan · **AP13 ✅** Katalogsuche und Katalogfilter · **AP14 ✅** Kennung · **AP15 ✅** Verpackungskette · **AP16 ✅** Einkauf · **AP17a ✅** Gruppe Logistik · **AP17b ✅** Gruppe Qualität und Recht · **AP17c ✅** Gruppe Nachhaltigkeit · **AP17 ✅** · **AP10a ✅** Spec Import · **AP10b ✅** Schema Import · **AP10c ✅** Datei lesen · **AP10d ✅** Übernahme · **AP10 ✅** · **AP11a ✅** Spec Vorschläge · **AP11b ✅** Vorschlag Verpackung · **AP11c ✅** Vorschlag Lagerplatz · **AP11d ✅** Vorschlag Nachbestellung · **AP11 ✅** · **AP18 ✅** Closeout; Serie Rest **AP12–AP18 ✅**; Smoke Mensch auf Dev nach dem Hochladen, Liste im Restplan). · Recruiting in HR — Plan [`RECRUITING-HR-PLAN.md`](RECRUITING-HR-PLAN.md) (eigene `/rekrut`-Seite; Xing/LinkedIn nur Anzeigen-Link). · Fließlinie FL0–FL9 ✅ · optionale Verfeinerungen [`FLIESSLINIE-FL8-BACKLOG.md`](FLIESSLINIE-FL8-BACKLOG.md). · Registerkasse/TSE — [`REGISTERKASSE-TSE-PLAN.md`](REGISTERKASSE-TSE-PLAN.md) Kern weitgehend ✅; bewusst später: **K18b**, **K19c**. · E-Mail-Modul Ausbau A1–L1 — [`EMAILMODUL-ENTWICKLUNGSPLAN.md`](EMAILMODUL-ENTWICKLUNGSPLAN.md) (106 Mini-Schritte ggf. aus Excel nachliefern). · **Kontakt-Import Sonstiges** — [`KONTAKT-IMPORT-SONSTIGES-PLAN.md`](KONTAKT-IMPORT-SONSTIGES-PLAN.md) (**CI0–CI6a/b ✅** · **CI7 ✅** · **CI8 ✅** Speichern · Konflikt-UI Korrigieren/Überspringen + Nummern-Validierung; **CI6c** Smoke Dev offen). · Soft-Duplikate Kontakt-Import — [`KONTAKT-IMPORT-DUPLIKAT-PLAN.md`](KONTAKT-IMPORT-DUPLIKAT-PLAN.md) (CD1–CD6 übernommen, Smoke nach Auftrag). · Kontakt-Import-Validierung — [`KONTAKT-IMPORT-VALIDIERUNG-PLAN.md`](KONTAKT-IMPORT-VALIDIERUNG-PLAN.md) (CV übernommen). · Beleg-OCR/Lager — [`BELEG-OCR-LAGER-REST-PLAN.md`](BELEG-OCR-LAGER-REST-PLAN.md) (**BO0–BO6 Kern ✅**; Match/Reread/WE-API). · **Beleg-Tabellenimport Staging** — [`BELEG-MASSENIMPORT-REST-PLAN.md`](BELEG-MASSENIMPORT-REST-PLAN.md) (**BM0–BM14 ✅**; Dev-Smoke Mensch offen; Skizze [`BUCHHALTUNG-BELEG-IMPORT-PLAN.md`](BUCHHALTUNG-BELEG-IMPORT-PLAN.md)). · Mobile Rest **MA0–MA6 ✅** — [`MOBILE-APPS-REST-PLAN.md`](MOBILE-APPS-REST-PLAN.md). · **Mitarbeiter-App Auftrag, Inventar, Sprache** — Plan [`MITARBEITER-APP-AUFTRAG-REST-PLAN.md`](MITARBEITER-APP-AUFTRAG-REST-PLAN.md) (**MAA0 ✅** · **MAA1a ✅** · **MAA1b ✅** · **MAA1c ✅** · **MAA2a ✅** · **MAA2b ✅** · **MAA3a ✅** · **MAA3b ✅** · **MAA3c ✅** · **MAA3d ✅** · **MAA4a ✅**; **MAA4b ✅**; **MAA4c ✅**; **MAA5a ✅**; **MAA5b ✅**; **MAA5c ✅**; **MAA6a ✅**; **MAA6b ✅**; **MAA6c ✅**; **MAA6d ✅**; **MAA7a ✅**; **MAA7b ✅**; **MAA8 ✅** Closeout; Serie **MAA0–MAA8 ✅**; Smoke Mensch auf Dev nach dem Hochladen, Liste im Plan. Android und iOS. Zuweisung an den Kontakt, Akte, Abnahme, Foto, Bemerkung, Stand ohne Abschluss. Inventar mit Fundort Lager oder Kennzeichen. Beide Apps Deutsch und Englisch).

**FiBu 2026-11-01:** Soll/Ist-Versteuerung + GoBD-Härte + Prüferexport + Docs — [`FIBU-VERKAUFSREIFE.md`](FIBU-VERKAUFSREIFE.md) · [`UST-IST-SOLL-VERSTEUERUNG.md`](UST-IST-SOLL-VERSTEUERUNG.md) · Nachweis-Stufen [`FIRMEN-NACHWEIS-MATRIX.md`](FIRMEN-NACHWEIS-MATRIX.md). Verkaufsblocker weiter: AVV/AGB, ELSTER live (nach Hetzner).

**Lohn (Produkt):** **D0 Stufe A** = normale L+G wie Lexware Office (SV vorerst Portal) → **B** ITSG-Automatik → **C** Baulohn-Modul (später, aber vorgesehen). IQ-SOKA-Jahresprüfung ist nur Betriebsakte, kein Produkt-Stopper. Detailkonzept: [`LOHNABRECHNUNG-ERWEITERUNG.md`](LOHNABRECHNUNG-ERWEITERUNG.md). **Umsetzung:** [`LOHNABRECHNUNG-IMPLEMENTIERUNG.md`](LOHNABRECHNUNG-IMPLEMENTIERUNG.md) — **L0–L10c ✅** · **G4 ✅** · **LB0a ✅** · **master+Deploy** · **G3 offen**. **UI 2026-10-30:** Scan+Jargon+Deploy ✅ · **CSS/Spacing Lohn ✅** (Inline → `dg-inline-form` / `dg-input--mid`/`--sm` / `dg-list`).

---

## Git & Branch

Zielablauf nach [`HILFE-REST-PLAN.md`](HILFE-REST-PLAN.md) **KG1**:

```text
kurzer Branch von dev  →  dev  →  master
                              ↑        │
                              └────────┘  nach dem Live-Gang master zurück nach dev
```

| Branch | Status |
|--------|--------|
| `master` | **Freigegebener Stand** — Live-Code in `/var/www/dg-crm/shared/` |
| `dev` | **Dev-Stand** für `ganz-om.de` — Branch **KG2 ✅** liegt auf `origin/dev`. Kurze Branches gehen von `dev` aus und nach Test zurück nach `dev`. |
| Rückführung | Wenn `ganz-om.de` auf `dev` stabil läuft: `dev` nach `master`, danach `master` zurück nach `dev`. |

**KG5 ✅** 2026-12-23: Git-Umbau erledigt. Der Closeout liegt auf `origin/dev` (`86f616d9`). `origin/master` steht auf `795558f9` (KG4), bis der stabile Dev-Stand nach `master` geht. Danach wird `master` zurück nach `dev` übernommen. `ganz-om.de` liest `/var/www/dg-crm/dev/`. Live-Instanzen lesen weiter `/var/www/dg-crm/shared/`. Kurzer Branch geht nach `dev`.

**Merge 2026-09-16:**

1. `cursor/arbeitsvertrag-artifacts-ignore-2ec8`
2. `cursor/akademie-lager-konten-kichel-1dc6` (Lager / Akademie / Kichel / Termin / Recht)
3. `cursor/kontakt-bemerkung-ip-1dc6` (LDAP + Kontakt-Notiz + IQ-SSH)

Zwischenschritte nicht einzeln gemergt — Inhalt steckte in 2/3. Remote-`cursor/*`-Branches danach gelöscht.

Deploy: `bash bin/deploy-via-rsync.sh` (Cloud) oder `deploy.bat` (PC) → `bash bin/sync-crm-from-master.sh` (auf Server).

---

## Prioritäten (jetzt)

> Hilfe-Seiten: [`HILFE-REST-PLAN.md`](HILFE-REST-PLAN.md) — **KH0 ✅** Plan · **KH1 ✅** Menü · **KH2 ✅** Katalog, Liste, Suche · **KH3 ✅** Detailansicht · **KH4 ✅** alle Felder der CRM-Masken · **KH5 ✅** Akademie-Links · **KH6 ✅** Browser auf Dev · **KG1 ✅** Regeln · **KG2 ✅** Branch `dev` · **KG3 ✅** Upload getrennt · **KG4 ✅** Dev-Instanz liest `/var/www/dg-crm/dev/` · **KG5 ✅** Closeout. Git-Umbau erledigt.
> Vorankündigung und Feldhilfe: [`VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md`](VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md) — **HV0–HV2 ✅** · **VA1–VA4 ✅** · **FH1–FH6 ✅**. Serie erledigt.
> Offene Arbeitspakete: **IC8–IC11** · LDAP LT9b–d · ERiC/C1 später · optional **L10** · **AF0–AF10 ✅** · **SP0–SP6 ✅** · **NP0–NP11 ✅** · **IM/C2/KDV/DS ✅**.
> **Beleg-Massenimport Staging BM\* ✅** [`BELEG-MASSENIMPORT-REST-PLAN.md`](BELEG-MASSENIMPORT-REST-PLAN.md) (**BM0–BM14**); Dev-Smoke Mensch noch offen (Checkliste im Plan). CSV/Excel → Staging → Prüflisten → Entwürfe; kein Auto-Buchen. PDF-Welle BI* und DATEV BI9 bleiben eigene Wege — Abgrenzung: [`IMPORT-FORMATE.md`](IMPORT-FORMATE.md).

- [x] **Neukunde Sofort-Provision (tokenarm):** [`NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md`](NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md) — **NP0–NP11 ✅** 2026-12-18 (Weg A `99990` · Weg B `office.iqstrom.com/install.php` · Closeout)
- [x] **Shop Provision-Fail (tokenarm):** [`SHOP-PROVISION-FAIL-REST-PLAN.md`](SHOP-PROVISION-FAIL-REST-PLAN.md) — **SP0–SP6 ✅** 2026-12-18 (Closeout; kein Stripe-live)
- [ ] **C3 IQ-Cutover (tokenarm):** [`IQ-C3-CUTOVER-REST-PLAN.md`](IQ-C3-CUTOVER-REST-PLAN.md) — **IC0–IC5 ✅** · **IC7 via NP10 ✅** · **IC6 [~]** · weiter **IC8–IC11**
- [x] **Anlagenbuch / AfA Welle 1 (tokenarm):** [`ANLAGENBUCH-REST-PLAN.md`](ANLAGENBUCH-REST-PLAN.md) — **AF0–AF10 ✅** 2026-12-18 (Schema + CRUD + UI + Artikel + Beleg-Vorschlag + AfA-Berechnung + Ledger-AfA + Abgang + Abschluss-Checkliste + Closeout; Smoke Mensch nach Deploy)
- [x] **Install-Migration (tokenarm):** [`INSTALL-IMPORT-MIGRATION-REST-PLAN.md`](INSTALL-IMPORT-MIGRATION-REST-PLAN.md) — **IM0–IM12 ✅** 2026-12-17 (Closeout; IQ Frisch-Install = IC3 ✅; Produktiv-Cutover = C3/IC*)
- [x] **C2 Backup / Retention (tokenarm):** [`C2-BACKUP-RETENTION-REST-PLAN.md`](C2-BACKUP-RETENTION-REST-PLAN.md) — **CB0–CB8 ✅** 2026-12-17 (All-Inkl Off-site-Ist · Timer · Restore-Stichprobe · Closeout) · Storage Box später (CB3 Spec behalten)
- [x] **Beleg-Massenimport Staging (tokenarm / Qwen-tauglich):** [`BELEG-MASSENIMPORT-REST-PLAN.md`](BELEG-MASSENIMPORT-REST-PLAN.md) — **BM0–BM14 ✅** 2026-12-15 · Offline-Suite BM2–BM12 grün · Dev-Smoke Mensch offen
- [x] **Belege-Import Welle 1 (tokenarm):** [`BELEGE-IMPORT-REST-PLAN.md`](BELEGE-IMPORT-REST-PLAN.md) — **BI0–BI7 ✅** · **BI10 ✅** 2026-12-02
- [x] **Belege-Import Gates:** **BI8a–e ✅** (OPOS Spec→Smoke) · **BI9a–e ✅** (EXTF Spec→Parser→Preview→Übernahme→Fixture/Smoke) · Tabellen-UX-Nachzug = **BM\***
- [x] **UI/CSS-Rest:** [`UI-CSS-REST-PLAN.md`](UI-CSS-REST-PLAN.md) — U0–U5 ✅ (2026-11-08; Guards/Scan grün) · optional später: U2b Sichtcheck, margin-left/Print
- [~] **Phase A (tokenarm):** [`PHASE-A-REST-PLAN.md`](PHASE-A-REST-PLAN.md) — PA0–PA5 ✅ · **PA4a–i ✅** · **PA6a ✅** · **Hetzner-AVV ✅** · PA6b deferred · Fach: [`IQ-STROM-HETZNER-TODO.md`](IQ-STROM-HETZNER-TODO.md)
- [x] **ERP-Maschinenblock M0–M5** — Kapazität, Zusatzmaterial, Wartung, Belegung/Kalender, Kalkulation/Snapshot (Branch gemergt 2026-10-29) → [`MASCHINENBLOCK-M0A-DATENMODELL.md`](MASCHINENBLOCK-M0A-DATENMODELL.md)
- [x] **ERP-Rest E0–E2 (tokenarm):** [`ERP-REST-PLAN.md`](ERP-REST-PLAN.md) ✅ 2026-11-08 · E3–E5 🔴 Gates (G3/Hetzner/Baulohn)
- [x] **Fließlinie / Puffer-Kette** (FL0–FL9, 2026-11-08) — Offline-Status Blocking/Starving/Rohware/Engpass, UI + Dev-Smoke; kein MES/PLC · [`FLIESSLINIE-REST-PLAN.md`](FLIESSLINIE-REST-PLAN.md) · Regeln [`FLIESSLINIE-REGELN.md`](FLIESSLINIE-REGELN.md) · optional [`FLIESSLINIE-FL8-BACKLOG.md`](FLIESSLINIE-FL8-BACKLOG.md)
- [~] **Telefon/CTI (Fritzbox):** Code ✅ · Statusnotiz ✅ PA6a → [`CTI-FRITZBOX-STATUS.md`](CTI-FRITZBOX-STATUS.md) · **Aktivierung Org/LAN** (CTI in CRM noch aus)
- [x] Master auf Server deployen + Instanzen syncen (2026-09-03)
- [x] Lizenzserver repariert; kontur/Master `/login` OK
- [x] Feature-Branches gemergt: Bank-Geisterumsätze, Arbeitsvertrag-Doku
- [x] Cloud-Sammelbranches in `master` (2026-09-16)
- [x] **Multi-Firma / Umfirmierung** — Konzept dokumentiert (`MULTI-FIRMA-KONZEPT.md`)
- [x] **Master erneut deployen + sync** (nach Merge 16.09. / laufende Deploys Sep 2026)
- [x] Migrationen **062–081** / **064–078 fertig** (Master + ganz-soft.de + kontur, 2026-09-17) — runPending + Schema OK
- [x] **LDAP Phase 1 (Kasserver):** `ldap-readiness.php` gelaufen — php-ldap OK, Modus `local`, `ldap.local.php` fehlt (erwartet bis Hetzner)
- [x] Smoke: Akademie, Lager, Kichel, Terminkalender, Rechtstexte, Kontakt-Notiz, LDAP-UI
- [x] Fix: „Finanzamt ermitteln“ — lokale ESt-Nr. (z. B. 127/219/40770) nicht mehr als Steuer-ID verwerfen
- [x] Firmen-E-Mail in ganz-soft.de CRM eintragen (Einstellungen → Firma) — `info@ganz-om.de`
- [~] Manuelle Testliste **ganz-soft.de** — Block A erledigt; **neu:** [`TESTLISTE-2026-09-22.md`](TESTLISTE-2026-09-22.md) + Canvas `testliste-sep-2026` (Z2–Z6 + Beleg/Bank/Kichel)
- [x] **Kalender-Mitarbeiter:** `contact_id` Pflicht (Migration **095**) — Orphans deaktiviert / Auto-Link nach Name
- [x] **Kalender-Abwesenheiten:** Spiegel genehmigter Z4-Einträge (Buchungsblockade + Read-only-Liste)
- [x] **Kontakte-Massenimport** im laufenden CRM (Install-Engine, Excel/CSV, optional Kalender-Link)
- [x] Multi-Firma Phase 0 — KDV Org↔Firma Registry (`082`, Formular/Liste) — Switcher = Phase 1
- [x] **ELSTER Phase 2:** Hersteller-ID **34573** in CRM-Einstellungen (ganz-soft.de) hinterlegt; danach ERiC Linux laden, Test-Zertifikat (nach Server-Umzug)
- [x] **Lager Phase 3+4:** Einkaufsliste/Ignore (081), In-Auslieferung, Beleg-Live-Hinweis
- [x] **Belegkette Kundendarstellung** — Deploy 2026-09-17 (Druck, Summen, Belegdarstellung, AB→Druck+Unterschrift)
- [x] **AB aus Angebots-Mail-Antwort** — Migration 083 · Auto-AB + Annahme-Vermerk (Inbound In-Reply-To)
- [x] **Anzahlung materialbasiert** — EK aus `dg_article_purchase_sources` (Preferred)
- [x] **Kommunikation / E-Mail-Postfächer (eigen):** Menü + UI — Plan [`KOMMUNIKATION-POSTFAECHER-TODO.md`](KOMMUNIKATION-POSTFAECHER-TODO.md) (P1–P6 erledigt; Smoke/Deploy laut P6-Checkliste)
- [x] **Dokumentenverfasser:** Briefpapier + Editor/Export — Plan [`DOKUMENTENVERFASSER-TODO.md`](DOKUMENTENVERFASSER-TODO.md) (B1–B4, D1–D7 Code ✅; manuelle Smoke-UI + Sync nach Deploy)
- [x] **Vor Hetzner AVV:** [`HETZNER-AVV-TOM-CHECKLISTE.md`](HETZNER-AVV-TOM-CHECKLISTE.md) — AVV **07.11.2026** v1.2 · TÜV-Audit-PDF ✅ (PDFs nicht in Git)  
- [x] **Hetzner-Server:** **GEX45-1** bestellt (**B20261107-3544202**) · Finnland **HEL1** · OS **Ubuntu 26.04 LTS** · **PB1 ✅** 2026-11-11 (IPv4 `2.29.242.28` · IPv6 da · deploy/SSH-Key/UFW) · Docs [`SERVER-MIGRATION.md`](SERVER-MIGRATION.md) · weiter [`PHASE-B-REST-PLAN.md`](PHASE-B-REST-PLAN.md) **PB2**  
- [x] **Kontakt-Unterschrift Brief/Mail:** tokenarm [`CONTACT-SIGNATURE-REST-PLAN.md`](CONTACT-SIGNATURE-REST-PLAN.md) — **ES0–ES8 ✅** 2026-11-08 (Historie, Canvas, Brief, Mail, App, Import, UI-Texte; kein QES, kein Löschen)  
- [x] **Kontakt-Akte (Mails + Dokumente am Kontakt):** Mini-IDs **KA0–KA7 ✅** — unten am Kontakt chronologisch Mails (verknüpft + E-Mail-Treffer) und Dokumente (Belege + Verfasser + HR); `ContactAkteService` + Partial `contact-akte`  
- [~] **Vor Hetzner Rest:** `VOR-HETZNER-CHECK.md` (A1–A4 ✅; PB1 Basis ✅; Stack = PB2+)
- [x] **ARAP-Prozent-Vorschlag:** Code bereits vorhanden; Jahresabschluss nutzt die resultierenden Ledger-/Folgejahresbuchungen, kein separater ARAP-Abschlussprozess
- [x] **Mobile Apps (Flutter):** Spec [`MOBILE-APPS-PLAN.md`](MOBILE-APPS-PLAN.md) — **M0 ✅** · **M1a–e ✅** · **M2 ✅** · Rest **MA0–MA6 ✅** · FCM-Key je Instanz Ops · MA-Vertiefung [`MOBILE-MA-FLUTTER-REST-PLAN.md`](MOBILE-MA-FLUTTER-REST-PLAN.md) (**MF0–MF7 ✅** · MF6d Mensch / Play Console)
- [x] **Mitarbeiter-App Auftrag, Inventar, Sprache:** Plan [`MITARBEITER-APP-AUFTRAG-REST-PLAN.md`](MITARBEITER-APP-AUFTRAG-REST-PLAN.md) — **MAA0–MAA8 ✅** 2026-12-22 (Closeout; Auftrag, Inventar, Sprache, Android und iOS; Smoke Mensch nach dem Hochladen, Liste im Plan; kein Store-Upload)
- [x] **Multi-Firma Betrieb MB1–MB4** — SSO-Secret, Switcher-Smoke, Contact-Export/Import, Provision-Gates (`MULTI-FIRMA-KONZEPT.md` §15); **MB1–MB4 ✅** (KAS-Voll-Lauf nur auf expliziten Befehl)
- [x] **LDAP Phase 2 Telefonbuch LT0–LT10:** [`LDAP-PHASE2-REST-PLAN.md`](LDAP-PHASE2-REST-PLAN.md) — Login-Abnahmen **LP0–LP10 ❌ FEHLERHAFT** · Technik-Ist php-ldap/OpenLDAP auf Hetzner gex45-1 · Telefonbuch **LT0–LT10 ✅** (Closeout Login≠Telefonbuch; Gerätetest Mensch LT9b–d offen) · Fach [`LDAP-INTEGRATION.md`](LDAP-INTEGRATION.md) · Spec [`LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md`](LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md) · Checkliste [`LDAP-OPENSTAGE-PC-CHECKLISTE.md`](LDAP-OPENSTAGE-PC-CHECKLISTE.md) · Stub [`LDAP-TELEFONBUCH-REST-PLAN.md`](LDAP-TELEFONBUCH-REST-PLAN.md)
- [~] **Amazon Business Stufe 2** — Code A0–A5 ✅ (Selftest `bin/amazon-business-stufe2-selftest.php`) · Fach: [`AMAZON-BUSINESS-STUFE2.md`](AMAZON-BUSINESS-STUFE2.md) · Plan: [`AMAZON-BUSINESS-REST-PLAN.md`](AMAZON-BUSINESS-REST-PLAN.md) · **[x] erst nach Live-Bestellung** · Onboarding API = Mensch parallel
- [x] **Zeiterfassung Phase 2** — Z2a–Z2e ✅
- [x] **Zeiterfassung Phase 3 Schichten** — Z3a–Z3d ✅
- [x] **Zeiterfassung Phase 4 Urlaub/Krankheit** — Z4a–Z4e ✅
- [x] **Zeiterfassung Phase 5 Rückstellungen** — Z5a–Z5d ✅
- [x] **Zeiterfassung Phase 6 Lohn-Export** — Z6a–Z6f ✅ (Auszahlung + Zeitkontoregelung/Vorschlag)
- [x] **Arbeitsstunden-Import** — Excel/CSV Shiftbase/Crewmeister → Stempelzeiten (`zeiterfassung-stundenimport`)
- [x] **Kiosk/Tablet PIN (Z7)** — `/stempeluhr` ohne CRM-Login · Entwurf-Seite · PIN-Reset über HR
- [x] **Stempeluhr-Seite Nachzug Alt-Instanzen** — Migration 097 + `ensureDraftWebsitePage` (Master/ganz-soft/kontur: Entwurf „Stempeluhr“ angelegt)
- [x] **Import-Testfixtures** — `docs/testdata/import-fixtures/` (12 MA, Duplikate, Stunden ab 01.06.2026)

---

## Inhalt auf `master` (Deploy-Quelle)

| Block | Migration / Ort |
|-------|-----------------|
| Belegkette | 055 |
| Dokument-Workflow / Statusfilter | 056 |
| Freitext vor/nach Positionen | 057 |
| Gesetzliche Klauseln | 058 |
| Skonto-Stufen, Mahnwesen + Autostart | 059 |
| Teilzahlungen | 060 |
| Zeiterfassung Ph.1 (Stempeluhr) | 061 |
| Überstunden / ArbZG-Erinnerung | 062–063 |
| **Bank Geisterumsätze** | **064** · `BankGhostDetectionService` |
| Lagerwirtschaft | **065–069** · `views/modules/lager.php` |
| Akademie | **070–072** |
| Terminkalender Website | **073–075** |
| **Rechtstexte Mehrprodukt** | **076** · `LegalProductSettings` |
| Kichel-Protokoll | **077** |
| **LDAP-Vorbereitung** | **078** · `LdapAuthenticator` / Einstellungen |
| Kontakt-Notiz (`contact_note`) | Kontakte |
| **Multi-Firma Phase 0** | **082** · `dg_kdv_orgs` / Org-Felder an KDV-Kunden |
| Wartungsmodus einheitlicher Code | `WebsiteMaintenanceRenderer` |
| Website-Menü Icons (Lucide) | `src/Website/` |

Doku: `BUCHHALTUNG-BELEGKETTE.md`, `BELEGKETTE-DARSTELLUNG.md`, `ARBEITSVERTRAG-VORLAGEN-HINWEIS.md`, `LDAP-INTEGRATION.md`, `LDAP-PHASE2-REST-PLAN.md`, `LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md`, `LDAP-TELEFONBUCH-REST-PLAN.md` (Stub), `LAGER-WIRTSCHAFT.md`, `ZEITERFASSUNG-PLAN.md`

---

## Live-Instanzen (Kurz)

| Instanz | Wartung | Bemerkung |
|---------|---------|-----------|
| dg.ganz-om.de | AN | Master, `/login` OK |
| ganz-soft.de | AN | Haupt-Testinstanz |
| kontur-cosmetics.de | AN | `/login` OK |
| ganz-om.de | Platzhalter | Sync vom Master, keine DB |
| shop.ganz-soft.de | — | Stripe nicht live |

---

## Test-Checkliste (Randfälle — `master` auf ganz-soft.de)

**Erledigt 2026-09-17 (Nutzer):**

- [x] **Lager / Einkauf** komplett
- [x] **Akademie** öffnet; Kurs/Video erreichbar
- [x] **Terminkalender / Online-Buchung** (Vorschau)
- [x] **Rechtstexte** (Impressum o. Ä.) ohne Fehler
- [x] Öffentlich `/` = Wartungsseite
- [x] Kontakt-Link aus CRM (Firma/Wartung)

**Noch offen:**

- [ ] Belegkette, Workflow, Klauseln, Skonto, Teilzahlungen, Zeiterfassung
- [x] **Bankabgleich:** Geisterumsätze erkennen, manuell ausblenden (Migration 064) — ✅ PA2c 2026-11-08
- [x] **Kichel** — ✅ PA2h 2026-11-08 Dev (Widget/Nav/Antworten/Protokoll/Skonto)

Basis: [`TESTLISTE-2026-08-21.md`](TESTLISTE-2026-08-21.md) Abschnitt K

---

## Geplant (Konzept, noch nicht gebaut)

| Thema | Doku |
|-------|------|
| Multi-Firma Code + Betrieb MB1–MB4 | erledigt 2026-09-21 |
| **Zeiterfassung Z2a–Z2e** | erledigt 2026-09-21 |
| **Zeiterfassung Z3a–Z3d** (Schichten) | **Code ✅** |
| **Zeiterfassung Z4a–Z4e** (Urlaub/Krankheit) | **Code ✅** |
| **Zeiterfassung Z5a–Z5d** (Rückstellungen) | **Code ✅** |
| **Zeiterfassung Z6a–Z6d** (Lohn-Export) | Spec + Code ✅ (CSV/DATEV/Lexoffice + payroll_slip) |

---

## Bewusst zurückgestellt

| Thema | Doku |
|-------|------|
| Stripe Live | `SHOP-TODO.md` |
| ELSTER/ERiC live | `ELSTER-ERIC-TODO.md` |
| LDAP Login Hybrid/`ldap_only` | ❌ FEHLERHAFT abgenommen · zurückgesetzt in `LDAP-PHASE2-REST-PLAN.md` · Login **local** |
| LDAP Telefonbuch LT* | Aktiv in `LDAP-PHASE2-REST-PLAN.md` · Spec `LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md` · Fach `LDAP-INTEGRATION.md` |
| PHP 8.5 KAS-Umstellung | `PHP85-TEST-HANDOFF.md` |
| Nextcloud cloud.ganz-om.de | **GEX Go-Live 2026-12-04** · Chunk-Rsync ✅ · Login 200 · Nutzer-Smoke C3–C5 offen · Quelle All-Inkl noch Wartung · [`CLOUD-NEXTCLOUD-GEX-CUTOVER.md`](CLOUD-NEXTCLOUD-GEX-CUTOVER.md) |
| Zeiterfassung Ph.3–6 (nach Z2) | `ZEITERFASSUNG-PLAN.md` *(Code Z2–Z7 erledigt — Zeile historisch)* |
| Baulohn-Modul (Produkt) | `IQ-STROM-HETZNER-TODO.md` § D0 Stufe C — **nach** Normal-Lohn (A), ideal nach B |
| ERP-Erweiterung V2 | `ERP-REST-PLAN.md` (E0–E2 ✅; E3–E5 Gates) · Fach: `ERP-ERWEITERUNG-LASTENHEFT-V2.md` |
| Fließlinie / Puffer | `FLIESSLINIE-REST-PLAN.md` (FL0–FL9; auf M0–M5, kein MES/PLC) |
| Lohn SV-Direktversand (ITSG) | `IQ-STROM-HETZNER-TODO.md` § D0 Stufe B — nach Stufe A |

---

## Chats aufräumen

Nur **1 Cloud-Chat** + **1 Lokal-Chat** behalten. Agent kann nicht archivieren — du: Rechtsklick → Archive.

---

## Detail-Handoffs (Referenz)

| Datei | Inhalt |
|-------|--------|
| `IQ-STROM-HETZNER-TODO.md` | **Haupt-ToDo** A/B/C/D — IQ Strom FiBu + Hetzner + GmbH-Jahresblock |
| `PHASE-A-REST-PLAN.md` | Phase A tokenarm Mini-IDs PA0–PA6 (1 Chat = 1 ID) |
| `PHASE-B-REST-PLAN.md` | Phase B tokenarm · GEX45-1 / Ubuntu 26.04 LTS / HEL1 |
| `SUPERKICHEL-GEX-PLAN.md` | Super-Kichel: SKB1–2/SKC0 ✅ · Inventar SKA0 offen · UI `superkihel` noch aus |
| `SUPERKICHEL-PRODUKT-SKIZZE.md` | **SKC0a** Widget-Kichel vs. Super-Kichel-Seite (Scope) |
| `SUPERKICHEL-INVENTAR-VORLAEUFIG.md` | **SKA0-12v** GEX-Inventar Außenprobe+Docs (kein SSH) |
| `SUPERKICHEL-SKB0-ENTSCHEIDUNG.md` | **SKB0** + Nachtrag 2026-11-12 (Docker/SearXNG/Playwright/OpenHands/Comfy ja; Forgejo nein) |
| `KICHEL-WEB-RECHERCHE-PLAN.md` | **KW0–KW8 ✅** Web-RAG + Whitelist-Fetch + OpenHands MCP + `needs_web` |
| `KUNDE-SUBDOMAIN-REST-PLAN.md` | Kunde ohne Domain → `{id}.ganz-soft.de` · **DS0–DS8 ✅** |
| `KUNDE-SUBDOMAIN-DS5-DNS-TLS.md` | DS5 Ops-Spec: Wildcard-A + LE pro Host · Live-Wildcard **NP3 ✅** |
| `KDV-BETREIBER-REST-PLAN.md` | **SI0–SI5 ✅** · **KB0–KB14 ✅** · KDV-Akte `dg.ganz-om.de` |
| `KDV-TODO.md` | Legacy-Phasen KDV · Umsetzung über `KDV-BETREIBER-REST-PLAN.md` |
| `SHARED-CORE-REST-PLAN.md` | Shared Core SC0–SC7 · `/var/www/dg-crm/shared` (nach PB2) |
| `SERVER-MIGRATION.md` | Hetzner-Zielserver GEX45-1 · B20261107-3544202 (bestellt) |
| `CONTACT-SIGNATURE-REST-PLAN.md` | Kontakt-Unterschriftsbild Brief/Mail (ES0–ES8, kein QES) |
| `MOBILE-MA-FLUTTER-REST-PLAN.md` | Mitarbeiter-App Flutter Vertiefung **MF0–MF7 ✅** (MF6d Mensch; M1d Push ✅) |
| `MITARBEITER-APP-AUFTRAG-REST-PLAN.md` | Mitarbeiter-App Auftrag, Inventar, Sprache **MAA0–MAA8 ✅** Closeout · Smoke Mensch auf Dev nach dem Hochladen · Android und iOS · beide Apps Deutsch und Englisch |
| Kontakt-Akte KA0–KA7 | Mails+Dokumente am Kontakt (Cursor-Plan `kontakt-akte_mails_docs`) |
| `SIGNATURE-IMPORT-PROVIDER.md` | ES7a Import-Service-Vertrag / Interface |
| `ZUGFERD-AUSGANG-ENTSCHEIDUNG.md` | PA5b: PDF+XRechnung behalten; Factur-X = D2-Ticket |
| `LEXOFFICE-DG-MIGRATION.md` | PA4f: Lexoffice→DG Checkliste (kein Produktiv-Import) |
| `LEXOFFICE-DG-PARALLELBETRIEB.md` | PA4g: Parallelbetrieb Zeitraum + Originalbeleg-Regel |
| `DEPLOY-PIPELINE-PREP.md` | PA3e: Deploy rsync/SSH Prep ohne Cutover |
| `BACKUP-RESTORE-TEST.md` | PA3b: Backup/Restore-Nachweis (Dev) |
| `HETZNER-AVV-TOM-CHECKLISTE.md` | PA3d: Hetzner AVV/TOM Checkliste (Signatur Org) |
| `FLIESSLINIE-REST-PLAN.md` | Maschinen-Linie + Puffer: Blocking/Starving/Rohware (kein MES) |
| `FLIESSLINIE-REGELN.md` | FL3a Zustandsregeln Blocking/Starving/Linienstopp |
| `PC-HANDOFF.md` | PC-Deploy, Import |
| `BUCHHALTUNG-PC-HANDOFF.md` | Buchhaltung Deploy |
| `ANLAGENBUCH-REST-PLAN.md` | Anlagenbuch/AfA Welle 1 **AF0–AF10 ✅** (Karte, lineare AfA, Abgang; Parent D1) |
| `HAUSMEISTER-PROBE-REST-PLAN.md` | Hausmeister-Probe **HP0 ✅** · **HP1 ✅** Formularmail mit Anhängen · **HP2 ✅** Taste Kunde anlegen · **HP3 ✅** Anhänge an den Kunden · **HP4 ✅** Formular-Eingang · **HP5 ✅** Annahme setzt Planung · **HP6 ✅** Foto am Auftrag und am Kriterium · **HP7 ✅** Unterschrift am Ende und am Kriterium · als Nächstes HP8 Nachbesserung · Probe auf Dev nach dem Bau |
| `HILFE-REST-PLAN.md` | Hilfe **KH0–KH6 ✅** Browser auf Dev · **KG1–KG5 ✅** Git-Umbau erledigt · `master` und `dev` · Dev-Code in `/var/www/dg-crm/dev/` · kurzer Branch nach `dev` |
| `VORANKUENDIGUNG-FELDHILFE-REST-PLAN.md` | Vorankündigung nach dem Login und Feldhilfe an der Maske · **HV0–HV2 ✅** · **VA1–VA4 ✅** · **FH1–FH6 ✅** · Serie erledigt · ungelesene Meldungen alle zeigen · Taste **Hilfe** öffnet den vorhandenen Eintrag |
| `AUFTRAGSBEARBEITUNG-REST-PLAN.md` | Auftragsbearbeitung **AB0 ✅** · **AB0b ✅** · **AB0c ✅** Standkatalog · **AB1 ✅** · **AB2 ✅** Schema `176_order_jobs.sql` · **AB3 ✅** Kopf · **AB4 ✅** Liste · **AB5 ✅** Akte · **AB6 ✅** Stand und Historie · **AB7a ✅** Board-Seite · **AB7b ✅** Standwechsel an der Karte · **AB7c ✅** Katalog in den Einstellungen · **AB7d ✅** Katalog auf Liste, Akte und Board · **AB7e ✅** Wechsel nach Rolle · **AB7 ✅** · **AB8a ✅** Überfällig in der Liste · **AB8b ✅** Hinweis im Handlungsbedarf · **AB8 ✅** · **AB9 ✅** Umsatz am Vorgang · **AB10a ✅** Übersicht · **AB10b ✅** CSV · **AB10 ✅** · **AB0d ✅** Abnahme je Durchgang geplant · **AB11a ✅** Kalkulationssatz · **AB11b ✅** Stunden `177_order_job_time.sql` · **AB11 ✅** · **AB0e ✅** Einsatzmittel aus dem Team-Inventar geplant · **AB12 ✅** Material `178_order_job_material.sql` · **AB12b ✅** Einsatzmittel `179_order_job_equipment.sql` · **AB13a ✅** Ergebnis mit Kosten · **AB13b ✅** Snapshot `180_order_job_snapshots.sql` · **AB13 ✅** · **AB14 ✅** Pipeline der Angebote · **AB15a ✅** Einsatz am Terminkalender · **AB15b ✅** Abwesenheitshinweis · **AB15 ✅** · **AB16a ✅** Pflichtkriterien in den Einstellungen · **AB16b ✅** Schema `181_order_job_acceptance.sql` · **AB16c ✅** Kriterien am Durchgang · **AB16d ✅** Fotonachweis und Erfüllung · **AB16e ✅** Wechsel gesperrt bei offener Pflicht · **AB16 ✅** · **AB17 ✅** Meilensteine `182_order_job_milestones.sql` · **AB18a ✅** Arbeitsplatz und Belegung · **AB18b ✅** Rezeptur-Snapshot · **AB18c ✅** Linienstatus · **AB18 ✅** · **AB19a ✅** Token `183_order_job_customer_tokens.sql` · **AB19b ✅** öffentliche Seite · **AB19 ✅** · **AB20 ✅** Closeout · Serie **AB0–AB20 ✅** · Smoke Mensch auf Dev nach dem Hochladen · Abnahme AB16a–AB16e · Gantt eigener Plan |
| `GANTT-REST-PLAN.md` | Gantt / Zeitplan **GT0–GT9 ✅** Closeout · Smoke Mensch auf Dev nach dem Hochladen · Gate auf AB-Kern · Menüname Zeitplan |
| `PLANER-REST-PLAN.md` | Planer VP0–VP63 geplant · Backlog, nicht vor dem Cutover · Schalter aus, Menüname Planer · vollständige Software inkl. 2D, 3D, Fachflächen, Stammdaten, DXF, glTF, IFC |
| `REZEPTUR-ERWEITERUNG-REST-PLAN.md` | Rezeptur-Erweiterung **RX0 ✅** Plan · als Nächstes RX1 · Backlog · Standorte, Arbeitsplatz, Lager lesen, 2D und 3D in einer Datei |
| `DATUMSANZEIGE-REST-PLAN.md` | Datumsanzeige deutsch **DF0–DF7 ✅** Closeout · Smoke Mensch auf Dev nach dem Hochladen · nur Anzeige, Speicherung ISO · FiBu fest `TT.MM.JJJJ` · Zeitzone und Sprache festgehalten |
| `MEHRSPRACHIGKEIT-REST-PLAN.md` | CRM-Mehrsprachigkeit **ML0–ML9 ✅** Closeout · Smoke Mensch auf Dev nach dem Hochladen · Oberfläche und Dokumentsprache · FiBu-Datum bleibt `TT.MM.JJJJ` · Guard `bin/mehrsprachigkeit-ml9-selftest.php` |
| `CLOUD-AGENT-ACCESS.md` | Secrets, rsync-Deploy |
| `ARBEITSVERTRAG-VORLAGEN-HINWEIS.md` | Vertragsvorlagen (Rechtliches) |
| `MULTI-FIRMA-KONZEPT.md` | Multi-Firma, Umfirmierung, Pakete/Rabatt |
| `HANDOFF-WEBSITE-MENU-ICONS.md` | Menü-Icons Phase 2 |
| `LDAP-INTEGRATION.md` | LDAP Fach: Telefonbuch-Ziel · Login lokal |
| `LDAP-PHASE2-REST-PLAN.md` | **LDAP-Plan:** Fehler F1–F4 · LP* ❌ · LT0–LT10 ✅ Telefonbuch |
| Settings-Tab „Anmeldung“ | LT10: Login lokal ≠ LDAP-Telefonbuch (UI-Klartext) |
| `LDAP-OPENSTAGE-ATTRIBUT-DN-SPEC.md` | LT2: DN `employeeNumber={id}` · Attribute OpenStage |
| `ContactToLdapMapper.php` / `ldap-phonebook-lt3-selftest.php` | LT3: Kontakt → DN/Attribute · Offline-Selftest |
| `ldap-phonebook.local.example.php` / `LdapPhonebookWriter.php` / `ldap-phonebook-lt4-selftest.php` | LT4: Config-Example · Dry-Run Writer · Offline-Selftest |
| `LdapPhonebookContactHook.php` / `ldap-phonebook-lt5-selftest.php` | LT5: Kontakt save/delete → Writer · Offline-Selftest |
| `ldap-phonebook-sync.php` / `LdapPhonebookSync.php` | LT6: CLI Vollsync · Orphan-Purge |
| Ops gex45-1 `ou=phonebook` / `ldap-phonebook.local.php` | LT7 ✅ OU/ACL · LT8 ✅ `enabled=true` + Reader-Smoke |
| `LDAP-OPENSTAGE-PC-CHECKLISTE.md` | LT9 ✅: OpenStage 40 + PC · Reader-Bind · Netz Loopback-Hinweis |
| `archive/ldap-crm-login/` | Versteckter Snapshot Login-LDAP (nicht löschen; für anderes Projekt) |
| `LDAP-TELEFONBUCH-REST-PLAN.md` | Stub → PHASE2 (kein zweiter Plan) |
| `LAGER-WIRTSCHAFT.md` | Lager |
| `ARTIKEL-EIGENSCHAFTEN-PLAN.md` | Artikel-/Leistungsmerkmale, Branchengruppen, Lager-Read AP5 ✅, Anlage AP6 ✅, Historie AP7 ✅, Varianten/Einheiten AP8 ✅, Chargen/Serien/MHD AP9 ✅; Restplan [`ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md`](ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md) **AP12 ✅** · **AP13 ✅** · **AP14 ✅** · **AP15 ✅** · **AP16 ✅** · **AP17 ✅** · **AP10a ✅** Spec Import · **AP10b ✅** Schema Import · **AP10c ✅** Datei lesen · **AP10d ✅** Übernahme · **AP10 ✅** · **AP11a ✅** Spec Vorschläge · **AP11b ✅** Vorschlag Verpackung · **AP11c ✅** Vorschlag Lagerplatz · **AP11d ✅** Vorschlag Nachbestellung · **AP11 ✅** · **AP18 ✅** Closeout; Serie Rest **AP12–AP18 ✅**; Smoke Mensch auf Dev nach dem Hochladen (Issue #1) |
| `ARTIKEL-EIGENSCHAFTEN-REST-PLAN.md` | Rest Mini-IDs **AP12 ✅** · **AP13 ✅** · **AP14 ✅** Kennung · **AP15 ✅** Verpackungskette · **AP16 ✅** Einkauf · **AP17 ✅** · **AP10a ✅** Spec Import · **AP10b ✅** Schema · **AP10c ✅** Datei lesen · **AP10d ✅** Übernahme · **AP10 ✅** · **AP11a ✅** Spec Vorschläge · **AP11b ✅** Vorschlag Verpackung · **AP11c ✅** Vorschlag Lagerplatz · **AP11d ✅** Vorschlag Nachbestellung · **AP11 ✅** · **AP18 ✅** Closeout; Serie Rest **AP12–AP18 ✅**; Smoke Mensch auf Dev nach dem Hochladen |
| `KOMMUNIKATION-POSTFAECHER-TODO.md` | Kommunikation: Postfächer P1–P6 (eigene UI) |
| `EMAILMODUL-ENTWICKLUNGSPLAN.md` | E-Mail-Modul Ausbau A1–L1 (Original Excel; 106 Mini-Schritte nachliefern) |
| `KONTAKT-IMPORT-DUPLIKAT-PLAN.md` | Soft-Duplikate Kontakt-Import CD1–CD6 |
| `DOKUMENTENVERFASSER-TODO.md` | Dokumentenverfasser: Briefpapier + Editor (B/D) |
| `USTG-14-DRUCKSTICHPROBE.md` | Manuelle §14-UStG Druck-/PDF-Stichprobe für Ausgangsbelege |
| `LOHNABRECHNUNG-ERWEITERUNG.md` | Acrobat-Plan zur CRM-Erweiterung Lohnabrechnung: Normal-Lohn, ITSG, Baulohn |
| `LOHNABRECHNUNG-IMPLEMENTIERUNG.md` | Token-sparende Serien L0–L10 / LB / LC (Spec→Code, ein Chat = ein Paket) |
| `KONTAKT-IMPORT-SONSTIGES-PLAN.md` | Import-Modus Sonstiges CI0–CI6 (beide Nummern, Review-Listen) |
| `BELEGE-IMPORT-REST-PLAN.md` | Belege-Import Welle 1 BI0–BI10 (CRM-Upload, Review, OCR/XML, Kontakt-Match; Gates CSV/EXTF) |
| `IMPORT-BELEGE-TODO.md` | Belege-Import Ist (Install-Entwürfe + Client-OCR) |
| `INSTALL-IMPORT-MIGRATION-REST-PLAN.md` | Install-Interview **IM0–IM12 ✅**: Staging-Freigabe, GEX-Installer, Sage/Buhl, OPOS, Website-Import |
