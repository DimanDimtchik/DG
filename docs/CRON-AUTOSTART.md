# Hintergrundjobs ohne KAS-Cron (Autostart)

Auf KAS können Cronjobs nur manuell eingetragen werden. Das CRM nutzt deshalb **Autostart-Klassen**, die bei normalen Seitenaufrufen prüfen, ob ein Job fällig ist.

## Zwei Mechanismen

| Mechanismus | Wo | Wann |
|-------------|-----|------|
| **`runIfDue()`** | `App::boot()` (jeder Request nach `bootstrap.php`) | Kalender-/Tageslogik in der Klasse |
| **`runOnCrmAccess()`** | `index.php` beim Aufruf von `/app` | Nur CRM-Login, oft mit Sitzungs- oder Datumsfenster |

## Bereits implementiert

| Aufgabe | Klasse | Trigger |
|---------|--------|---------|
| Migrationen | `MigrationRunner::runOnCrmAccess()` | CRM `/app`, Benutzer mit Bearbeitungsrecht |
| Tages-Backup | `BackupService::runIfDue()` | Erster Request pro Tag |
| Update-Check | `UpdateChecker::runIfDue()` | Erster **Werktag** im Monat (Tag 1–7, DE-Feiertage) |
| IANA-TLD-Liste | `WebsiteTldListUpdater::runIfDue()` | Max. alle **7 Tage** (kein fester IANA-Jahres-Termin) |
| Datei-Integrität | `FileIntegrity::runIfDue()` | Max. alle 24 h |
| Mitarbeiter-Purge (10 J.) | `EmployeeRetentionService::runOnCrmAccess()` | CRM `/app`, nur **1.–14. Januar**, 1× pro Sitzung |
| **Mahnversand auto** | `DunningService::runIfDue()` | Erster Request pro Tag, wenn in Einstellungen aktiv |
| **Zeiterfassung offener Tag** | `TimeClockService::runIfDue()` | Erster Request pro Tag — schließt Vortag ohne Ausstempeln + Tagesaggregation |
| **Überstunden-Erinnerung** | `OvertimeReminderService::runIfDue()` | Am **1. des Monats** — ArbZG Ø > 48 h/Woche in 6 Kalendermonaten |
| **ELSTER-Zertifikat-Ablauf** | `ElsterCertificateReminderService::runIfDue()` | Täglich 1× — Schwellen 90/40/30/2 Tage; Empfänger Buchhaltung, sonst GF |
| **Bewerber-Löschung (Frist)** | `RecruitingRetentionService::runIfDue()` | Täglich 1× — Absage/Zurückgezogen nach `retention_until` (Dateien + Akte; Bewerber nur wenn ohne weitere Bewerbung) |

## Optional: HTTP-Cron (`cron.php`)

Für feste Uhrzeiten oder Jobs ohne Website-Traffic:

- `cron.php?job=employee-retention&token=…`
- `cron.php?job=dunning-auto&token=…`
- `cron.php?job=overtime-reminder&token=…`
- `cron.php?job=tld-list-update&token=…` (optional `&force=1`)
- `cron.php?job=elster-certificate-reminder&token=…`
- `cron.php?job=recruiting-retention&token=…`

Token: `config/cron.local.php` (Vorlage: `config/cron.local.php.example`).

CLI-Alternativen: `bin/db-purge-expired-employees.php`, `bin/run-migrations.php`.

## Logs

| Job | Log |
|-----|-----|
| Mitarbeiter-Purge | `storage/logs/cron-purge.log` |
| Mahn auto | `storage/logs/dunning-auto.log` |
| Zeiterfassung Autoclose | `storage/logs/time-clock-autoclose.log` |
| Überstunden-Erinnerung | `storage/logs/overtime-reminder.log` |

## Hinweis Mahnwesen

Zahlungserinnerung = **Stufe 1** in den Mahnstufen (Einstellungen → Zahlungsbedingungen & Mahnung), kein separater Service.

## Hinweis Tages-Backup

Das Tages-Backup ist bewusst ein **Instanzdaten-Backup** für das Shared-Core-Zielbild: Datenbank-Dump, `storage/` ohne `storage/backups/` und `storage/cache/`, sowie alle `config/*.local.php`. Allgemeiner CRM-Code (`src/`, `views/`, `assets/` usw.) wird nicht pro Kundeninstanz gesichert, sondern kommt aus Git/Deploy.

**GEX45 Shared Core:** Schichten & Rhythmus (Shared selten · Locals/DB/`crm-storage` oft · Off-site restic) → Backup-Matrix [`SHARED-CORE-REST-PLAN.md`](SHARED-CORE-REST-PLAN.md) **SC6a**. UI-`BackupService` ergänzt die Maschinen-Schicht ([`PB3B-BACKUP-OFFSITE.md`](PB3B-BACKUP-OFFSITE.md)), ersetzt sie nicht. CLI unter Shared: `DG_INSTANCE_ROOT=…/instances/<fqdn> php …/shared/bin/…`.
