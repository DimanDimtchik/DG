<?php
declare(strict_types=1);

/**
 * Settings Registry.
 */
final class SettingsRegistry
{
    /**
     * Methode navigation.
     * @return array<string, mixed>
     */
    public static function navigation(): array
    {
        return [
            'grundlagen' => [
                'label' => 'Grundlagen',
                'tabs' => [
                    'firmendaten' => [
                        'label' => 'Firmendaten',
                        'lead' => 'Firma, Anschrift, Kontakt, Steuernummern und steuerliche Sonderfälle (u. a. § 19).',
                        'template' => 'company',
                        'kichel_aliases' => [
                            'firma', 'firmenadresse', 'ust-id', 'ustid', 'steuernummer', '§19', 'paragraf 19', 'kleinunternehmer',
                        ],
                    ],
                    'datenbank' => [
                        'label' => 'Datenbank',
                        'lead' => 'MariaDB-Verbindung und Datenbank-Tabellen.',
                        'template' => 'database',
                        'kichel_aliases' => ['mariadb', 'mysql', 'db verbindung', 'datenbankverbindung'],
                    ],
                    'backup' => [
                        'label' => 'Datensicherung',
                        'lead' => 'Tägliche Instanzdaten-Backups: Datenbank, storage/ und lokale Configs.',
                        'template' => 'backup',
                        'kichel_aliases' => [
                            'backup', 'backups', 'sicherung', 'datensicherung', 'restore', 'wiederherstellen', 'sicherheitskopie',
                        ],
                    ],
                    'email' => [
                        'label' => 'E-Mail / SMTP',
                        'lead' => 'SMTP-Server, Versand und Archiv ausgehender E-Mails.',
                        'template' => 'email',
                        'kichel_aliases' => ['smtp', 'absender', 'mailserver', 'ausgehende mails'],
                    ],
                    'schriften' => [
                        'label' => 'Schriften',
                        'lead' => 'Schriftarten für die CRM-Oberfläche und HTML-E-Mails.',
                        'template' => 'fonts',
                        'kichel_aliases' => ['schriftart', 'schriftarten', 'font', 'fonts', 'typografie'],
                    ],
                    'datum-uhrzeit' => [
                        'label' => 'Datum und Uhrzeit',
                        'lead' => 'Schreibweise von Datum und Uhrzeit sowie die Zeitzone für Uhrzeiten. Die Buchhaltung bleibt bei Tag.Monat.Jahr.',
                        'template' => 'date-display',
                        'kichel_aliases' => [
                            'datumsformat', 'datum format', 'uhrzeitformat', 'zeitzone', 'datum und uhrzeit',
                        ],
                    ],
                    'crm-darstellung' => [
                        'label' => 'Software Design',
                        'lead' => 'Farben der CRM-Oberfläche: Menü, Seitenleiste, Hintergrund und Buttons.',
                        'template' => 'crm-appearance',
                        'kichel_aliases' => [
                            'farbe', 'farben', 'textfarbe', 'markenfarbe', 'primärfarbe', 'primaerfarbe',
                            'color', 'colors', 'crm farbe', 'crm farben', 'software design',
                            'oberflächenfarbe', 'oberflaechenfarbe', 'theme',
                        ],
                    ],
                ],
            ],
            'organisation' => [
                'label' => 'Organisation',
                'tabs' => [
                    'allgemein' => [
                        'label' => 'Allgemein',
                        'lead' => 'Allgemeine CRM-Optionen und Standardverhalten.',
                        'template' => 'placeholder',
                        'kichel_aliases' => ['allgemeine einstellungen', 'crm optionen'],
                    ],
                    'ldap' => [
                        'label' => 'Anmeldung',
                        'lead' => 'CRM-Login lokal. LDAP-Telefonbuch (Kontakte → Telefon/PC) ist getrennt und läuft nicht über diese Login-Einstellungen.',
                        'template' => 'ldap',
                        'kichel_aliases' => [
                            'ldap', 'anmeldung', 'login', 'crm login', 'telefonbuch ldap',
                            'login verzeichnis', 'active directory', 'ad anbindung',
                        ],
                    ],
                    'nummernkreise' => [
                        'label' => 'Nummernkreise',
                        'lead' => 'Belege (Angebot, Rechnung, Schlussrechnung) und Stammdaten (Artikel, Leistung, Kunde, Lieferant).',
                        'template' => 'number-ranges',
                        'kichel_aliases' => [
                            'angebotsnummer', 'rechnungsnummer', 'belegnummer', 'nummernkreis', 'nummernkreise',
                        ],
                    ],
                    'auftragsbearbeitung' => [
                        'label' => 'Auftragsbearbeitung',
                        'lead' => 'Schalter und Bausteine für die Bearbeitung auf der Belegkette. Standard aus.',
                        'template' => 'order-fulfillment',
                        'kichel_aliases' => [
                            'auftragsbearbeitung', 'auftrag bearbeitung', 'bausteine auftrag', 'auftraege schalter',
                        ],
                    ],
                ],
            ],
            'termine' => [
                'label' => 'Termine',
                'tabs' => [
                    'arbeitszeiten' => [
                        'label' => 'Arbeitszeiten',
                        'lead' => 'Öffnungs- und Buchungszeiten im Kalender.',
                        'template' => 'working-hours',
                        'kichel_aliases' => ['öffnungszeiten', 'oeffnungszeiten', 'buchungszeiten', 'kalender zeiten'],
                    ],
                    'kalender-darstellung' => [
                        'label' => 'Kalender Design',
                        'lead' => 'Farben des öffentlichen Buchungskalenders (Shortcode und Einbindung).',
                        'template' => 'calendar-appearance',
                        'kichel_aliases' => [
                            'kalenderfarbe', 'kalender farbe', 'kalenderfarben', 'kalender design',
                        ],
                    ],
                    'kalender-team' => [
                        'label' => 'Bereiche und Mitglieder',
                        'lead' => 'Buchungsbereiche und Mitarbeiter für den Terminkalender.',
                        'template' => 'calendar-team',
                        'kichel_aliases' => ['kalenderbereiche', 'buchungsbereiche', 'kalender mitarbeiter'],
                    ],
                    'kalender-einbindung' => [
                        'label' => 'Einbindung',
                        'lead' => 'Online-Terminbuchung für Kunden aktivieren und öffentliche Buchungsseite verwalten.',
                        'template' => 'calendar-embed',
                        'kichel_aliases' => [
                            'terminbuchung', 'online buchung', 'qr code', 'qr-code', 'kalender qr', 'flyer kalender', 'app download',
                        ],
                    ],
                ],
            ],
            'hr' => [
                'label' => 'HR',
                'tabs' => [
                    'abteilungen' => [
                        'label' => 'Abteilungen',
                        'lead' => 'Abteilungen und Zuordnung von Mitarbeitern.',
                        'template' => 'departments',
                        'kichel_aliases' => ['abteilung', 'abteilungen', 'personal struktur'],
                    ],
                    'zeiterfassung' => [
                        'label' => 'Zeiterfassung',
                        'lead' => 'Pausenregeln, ArbZG, Zeitkontoregelung und Rückstellungs-Parameter (Konten mit Steuerberater).',
                        'template' => 'time-tracking',
                        'kichel_aliases' => [
                            'pausenregeln', 'arbzg', 'zeitkonto', 'überstunden regelung', 'ueberstunden regelung',
                            'urlaubsrückstellung', 'urlaubsrueckstellung',
                        ],
                    ],
                    'lohn' => [
                        'label' => 'Lohn & Gehalt',
                        'lead' => 'Arbeitgeber-Stammdaten für die Lohnabrechnung (Umlagen, Bundesland, SEPA-Konto). Firmendaten bleiben unter Grundlagen → Firmendaten.',
                        'template' => 'lohn',
                    ],
                    'recruiting-privacy' => [
                        'label' => 'Recruiting Datenschutz',
                        'lead' => 'Löschfrist nach Absage, Texte auf /rekrut und Freigabe-Vermerk für DSB/Anwalt.',
                        'template' => 'recruiting-privacy',
                        'kichel_aliases' => [
                            'bewerbung datenschutz', 'bewerber löschfrist', 'recruiting dsgvo', 'speicherdauer bewerbung',
                        ],
                    ],
                    'recruiting-mail' => [
                        'label' => 'Recruiting E-Mail',
                        'lead' => 'Benachrichtigungen an Personalstelle und Bewerber bei neuer Bewerbung und Statuswechsel.',
                        'template' => 'recruiting-mail',
                        'kichel_aliases' => [
                            'recruiting mail', 'bewerber mail', 'bewerbung e-mail', 'hr benachrichtigung bewerbung',
                        ],
                    ],
                    'xing-recruiting' => [
                        'label' => 'Xing Stellenexport',
                        'lead' => 'E-Recruiting-API: Jobvertrag (organization/order) und OAuth — nur mit Xing-Kundenvertrag oder Test-IDs.',
                        'template' => 'xing-recruiting',
                        'kichel_aliases' => [
                            'xing', 'xing jobs', 'xing stellen', 'e-recruiting', 'stellenexport xing',
                        ],
                    ],
                    'linkedin-recruiting' => [
                        'label' => 'LinkedIn Stellenexport',
                        'lead' => 'Job Posting API: nur nach App-Review / Partner-Freigabe; OAuth2 Client Credentials und Firmen-Seiten-ID.',
                        'template' => 'linkedin-recruiting',
                        'kichel_aliases' => [
                            'linkedin', 'linkedin jobs', 'linkedin stellen', 'stellenexport linkedin', 'app review linkedin',
                        ],
                    ],
                ],
            ],
            'kommunikation' => [
                'label' => 'Kommunikation',
                'tabs' => [
                    'postfaecher' => [
                        'label' => 'Postfächer',
                        'lead' => 'Allgemeine Postfächer, Zugriffsrechte und Webhook-URLs für IMAP→Webhook-Dienste.',
                        'template' => 'postboxes',
                        'kichel_aliases' => ['imap', 'postfach', 'postfaecher', 'mailbox', 'e-mail abruf'],
                    ],
                    'benachrichtigungen' => [
                        'label' => 'Benachrichtigungen',
                        'lead' => 'Kopf- und Fußzeile, E-Mail-Vorlagen für Terminkalender und freie Abteilungsvorlagen. Zuordnung pro Abteilung unter Einstellungen → HR → Abteilungen.',
                        'template' => 'notifications',
                        'kichel_aliases' => ['e-mail vorlage', 'mail vorlage', 'social media links', 'facebook link'],
                    ],
                    'briefpapier' => [
                        'label' => 'Briefpapier',
                        'lead' => 'DIN-5008-Zonen, Logo, Infoblock, Fußpflichtangaben und Exportformate für den Dokumentenverfasser.',
                        'template' => 'letterhead',
                        'kichel_aliases' => [
                            'briefpapier', 'din 5008', 'din-5008', 'briefkopf', 'letterhead', 'dokumentenverfasser einstellung',
                        ],
                    ],
                    'youtube-publish' => [
                        'label' => 'YouTube Publish',
                        'lead' => 'GCP OAuth-Client und Kanalverbindung für Video-Upload über die YouTube Data API.',
                        'template' => 'youtube-publish',
                        'kichel_aliases' => [
                            'youtube', 'youtube upload', 'video youtube', 'gcp youtube', 'youtube oauth',
                        ],
                    ],
                    'linkedin-publish' => [
                        'label' => 'LinkedIn Publish',
                        'lead' => 'Community-Management-App und Page-Admin-OAuth für Video-Posts (getrennt vom Stellenexport).',
                        'template' => 'linkedin-publish',
                        'kichel_aliases' => [
                            'linkedin video', 'linkedin publish', 'linkedin seite video', 'community management',
                        ],
                    ],
                    'instagram-publish' => [
                        'label' => 'Instagram Publish',
                        'lead' => 'Meta-App, Access-Stufe und OAuth für Reels auf Instagram Professional (Content Publishing).',
                        'template' => 'instagram-publish',
                        'kichel_aliases' => [
                            'instagram', 'instagram reels', 'instagram publish', 'meta app', 'instagram oauth',
                        ],
                    ],
                    'tiktok-publish' => [
                        'label' => 'TikTok Publish',
                        'lead' => 'TT4D-App, Inbox/Direct-Modus und Creator-OAuth für Content Posting (Audit vor Direct).',
                        'template' => 'tiktok-publish',
                        'kichel_aliases' => [
                            'tiktok', 'tik tok', 'tiktok publish', 'tiktok upload', 'tt4d',
                        ],
                    ],
                ],
            ],
            'lager' => [
                'label' => 'Lager',
                'tabs' => [
                    'lager-struktur' => [
                        'label' => 'Lagerstruktur',
                        'lead' => 'Lagerorte, Hallen, Regale und Stellplätze — Stammdaten für Positionscodes.',
                        'template' => 'lager-struktur',
                        'kichel_aliases' => ['lagerort', 'halle', 'regal', 'stellplatz', 'lagerplätze', 'lagerplaetze'],
                    ],
                    'einheiten' => [
                        'label' => 'Einheiten',
                        'lead' => 'Mengeneinheiten für Artikel, Leistungen und Lager — Standard anhaken oder eigene anlegen.',
                        'template' => 'einheiten',
                        'kichel_aliases' => [
                            'einheit', 'mengeneinheit', 'stück', 'stueck', 'kilogramm', 'pauschale', 'manntag',
                        ],
                    ],
                ],
            ],
            'buchhaltung' => [
                'label' => 'Buchhaltung',
                'tabs' => [
                    'chart-of-accounts' => [
                        'label' => 'Kontenrahmen',
                        'lead' => 'Standardkontenrahmen SKR03 oder SKR04 für die Buchhaltung.',
                        'template' => 'chart-of-accounts',
                        'kichel_aliases' => ['skr03', 'skr04', 'skr 03', 'skr 04', 'kontenplan'],
                    ],
                    'steuerkanzlei' => [
                        'label' => 'Steuerkanzlei',
                        'lead' => 'Steuerkanzlei als Firmen-Kontakt zuordnen und verknüpfte Ansprechpartner einsehen.',
                        'template' => 'steuerkanzlei',
                        'kichel_aliases' => ['steuerberater einstellung', 'kanzlei', 'datev empfänger'],
                    ],
                    'elster' => [
                        'label' => 'ELSTER / ERiC',
                        'lead' => 'Vorbereitung direkter ELSTER-Übermittlung — bis Server-Umzug: CSV-Modus.',
                        'template' => 'elster',
                        'kichel_aliases' => ['eric', 'elster', 'hersteller-id', 'hersteller id'],
                    ],
                    'tse' => [
                        'label' => 'TSE / Kassensicherung',
                        'lead' => 'Technische Sicherungseinrichtung für Barzahlungen: Signatur und Prüf-QR-Code auf dem Beleg.',
                        'template' => 'tse',
                        'kichel_aliases' => [
                            'tse', 'kassensicherung', 'kassensichv', 'fiskaly', 'kassen qr', 'qr beleg',
                            'technisch sicherheitseinrichtung',
                        ],
                    ],
                    'registerkasse-fibu' => [
                        'label' => 'Registerkasse FiBu',
                        'lead' => 'Konten je Zahlart (Bar, EC, Karte, Gutschein) für spätere Buchungen aus der Registerkasse.',
                        'template' => 'registerkasse-fibu',
                        'kichel_aliases' => [
                            'registerkasse konten', 'kasse konten', 'zahlart konto', 'bon buchung konto',
                        ],
                    ],
                    'payment-terms' => [
                        'label' => 'Zahlungsbedingungen & Mahnung',
                        'lead' => 'Skonto-Stufen mit Zeitvorgaben und automatischer Mahnversand mit Mahngebühren.',
                        'template' => 'payment-terms',
                        'kichel_aliases' => ['skonto', 'mahnung', 'mahngebühr', 'zahlungsziel', 'zahlungsbedingung'],
                    ],
                    'belegdarstellung' => [
                        'label' => 'Belegdarstellung',
                        'lead' => 'Kunden-PDF der Belegkette: Textvorlagen und Anzahlung — nicht Nummernkreise; § 19 unter Firmendaten.',
                        'template' => 'belegdarstellung',
                        'kichel_aliases' => ['beleg pdf', 'kunden pdf', 'anzahlung text', 'belegvorlage'],
                    ],
                ],
            ],
            'recht' => [
                'label' => 'Rechtliches',
                'tabs' => [
                    'agb' => [
                        'label' => 'Rechtliches / Produkte',
                        'lead' => 'Impressum, Datenschutz, AGB, Widerruf — allgemein oder je Produktgruppe (Tabs).',
                        'template' => 'legal-products',
                        'kichel_aliases' => [
                            'impressum', 'datenschutz', 'agb', 'widerruf', 'rechtstexte', 'mehrprodukt', 'produktgruppen recht',
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Methode all tabs.
     * @return array<string, mixed>
     */
    public static function allTabs(): array
    {
        $flat = [];
        foreach (self::navigation() as $sectionId => $section) {
            foreach ($section['tabs'] as $tabId => $tab) {
                $aliases = $tab['kichel_aliases'] ?? [];
                $flat[$tabId] = [
                    'label' => $tab['label'],
                    'lead' => $tab['lead'],
                    'template' => $tab['template'],
                    'section' => $sectionId,
                    'sectionLabel' => $section['label'],
                    'kichel_aliases' => is_array($aliases)
                        ? array_values(array_filter(array_map('strval', $aliases), static fn (string $a): bool => $a !== ''))
                        : [],
                ];
            }
        }

        return $flat;
    }

    /**
     * Prüft: can access.
     * @param User $user
     * @return bool
     */
    public static function canAccess(User $user): bool
    {
        return RoleResolver::isAdmin($user);
    }

    /**
     * Führt aus: resolve.
     * @param string|null $tabId
     * @return array<string, mixed>
     */
    public static function resolve(?string $tabId): array
    {
        $tabs = self::allTabs();
        if ($tabId !== null && isset($tabs[$tabId])) {
            $tab = $tabs[$tabId];

            return [
                'tab' => $tabId,
                'tabLabel' => $tab['label'],
                'section' => $tab['section'],
                'sectionLabel' => $tab['sectionLabel'],
                'lead' => $tab['lead'],
                'template' => $tab['template'],
            ];
        }

        $firstSection = array_key_first(self::navigation());
        $firstTab = array_key_first(self::navigation()[$firstSection]['tabs']);

        return self::resolve($firstTab);
    }

    /**
     * Methode tab url.
     * @param string $tabId
     * @return string
     */
    public static function tabUrl(string $tabId): string
    {
        return '/app?page=einstellungen&tab=' . rawurlencode($tabId);
    }

    /**
     * Führt aus: resolve active tab.
     * @return string|null
     */
    public static function resolveActiveTab(): ?string
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            if (isset($_POST['mail_action'])) {
                return 'email';
            }
            if (isset($_POST['mail_address_save'])) {
                return 'email';
            }
            if (isset($_POST['postbox_save']) || isset($_POST['postbox_delete'])
                || isset($_POST['postbox_repair_imap']) || isset($_POST['postbox_provision_kas'])) {
                return 'postfaecher';
            }
            if (isset($_POST['company_save'])) {
                return 'firmendaten';
            }
            if (isset($_POST['document_locale_save']) || isset($_POST['document_presentation_save'])) {
                return 'belegdarstellung';
            }
            if (isset($_POST['chart_of_accounts_save'])) {
                return 'chart-of-accounts';
            }
            if (isset($_POST['tax_advisor_save'])) {
                return 'steuerkanzlei';
            }
            if (isset($_POST['tse_save']) || isset($_POST['tse_ping'])) {
                return 'tse';
            }
            if (isset($_POST['cash_register_fibu_save'])) {
                return 'registerkasse-fibu';
            }
            if (isset($_POST['appearance_save'])) {
                return 'schriften';
            }
            if (isset($_POST['departments_save'])) {
                return 'abteilungen';
            }
            if (isset($_POST['number_ranges_save'])) {
                return 'nummernkreise';
            }
            if (isset($_POST['working_hours_save']) || isset($_POST['working_hours_delete'])) {
                return 'arbeitszeiten';
            }
            if (
                isset($_POST['articles_save'])
                || isset($_POST['articles_delete'])
                || isset($_POST['articles_import'])
                || isset($_POST['article_property_group_activate'])
                || isset($_POST['article_property_group_deactivate'])
            ) {
                return 'artikel-leistungen';
            }
            if (isset($_POST['calendar_appearance_save'])) {
                return 'kalender-darstellung';
            }
            if (isset($_POST['calendar_embed_save'])) {
                return 'kalender-einbindung';
            }
            if (isset($_POST['notification_templates_save']) || isset($_POST['calendar_notifications_save'])) {
                return 'benachrichtigungen';
            }
            if (isset($_POST['db_action'])) {
                return 'datenbank';
            }
            if (isset($_POST['backup_action'])) {
                return 'backup';
            }
            if (isset($_POST['stock_location_save']) || isset($_POST['stock_location_delete'])) {
                return 'lager-struktur';
            }
            if (isset($_POST['stock_hall_save']) || isset($_POST['stock_hall_delete'])) {
                return 'lager-struktur';
            }
            if (isset($_POST['stock_shelf_save']) || isset($_POST['stock_shelf_delete']) || isset($_POST['stock_places_save'])) {
                return 'lager-struktur';
            }
            if (isset($_POST['stock_purchase_save'])) {
                return 'lager-struktur';
            }
            if (isset($_POST['amazon_business_save']) || isset($_POST['amazon_business_test'])) {
                return 'lager-struktur';
            }
            if (
                isset($_POST['units_save_active'])
                || isset($_POST['units_create'])
                || isset($_POST['units_delete'])
            ) {
                return 'einheiten';
            }
            if (isset($_POST['legal_products_save'])) {
                return 'agb';
            }
            if (isset($_POST['ldap_save'])) {
                return 'ldap';
            }
            if (
                isset($_POST['letterhead_save'])
                || isset($_POST['letterhead_reset_din'])
                || isset($_POST['writer_assist_save'])
            ) {
                return 'briefpapier';
            }
            if (isset($_POST['payroll_lohn_save']) || isset($_POST['time_tracking_save'])) {
                return isset($_POST['payroll_lohn_save']) ? 'lohn' : 'zeiterfassung';
            }
            if (isset($_POST['order_fulfillment_save'])) {
                return 'auftragsbearbeitung';
            }
            if (isset($_POST['youtube_publish_save']) || isset($_POST['youtube_oauth_disconnect'])) {
                return 'youtube-publish';
            }
            if (isset($_POST['linkedin_publish_save']) || isset($_POST['linkedin_oauth_disconnect'])) {
                return 'linkedin-publish';
            }
            if (isset($_POST['instagram_publish_save']) || isset($_POST['instagram_oauth_disconnect'])) {
                return 'instagram-publish';
            }
            if (isset($_POST['tiktok_publish_save']) || isset($_POST['tiktok_oauth_disconnect'])) {
                return 'tiktok-publish';
            }
            if (isset($_POST['recruiting_privacy_save'])) {
                return 'recruiting-privacy';
            }
            if (isset($_POST['recruiting_mail_save'])) {
                return 'recruiting-mail';
            }
            if (isset($_POST['xing_recruiting_save'])) {
                return 'xing-recruiting';
            }
            if (isset($_POST['linkedin_recruiting_save'])) {
                return 'linkedin-recruiting';
            }
        }

        $tab = isset($_GET['tab']) ? preg_replace('/[^a-z0-9-]/', '', (string) $_GET['tab']) : '';

        return $tab !== '' ? $tab : null;
    }

    /**
     * Methode page lead.
     * @param string $tabId
     * @return string
     */
    public static function pageLead(string $tabId): string
    {
        $tabs = self::allTabs();

        return $tabs[$tabId]['lead'] ?? '';
    }

    /**
     * Führt aus: resolve legacy tab.
     * @param string|null $group
     * @param string|null $tab
     * @return string|null
     */
    public static function resolveLegacyTab(?string $group, ?string $tab): ?string
    {
        if ($group === null || $tab === null || $group === '' || $tab === '') {
            return null;
        }

        $map = [
            'system:database' => 'datenbank',
            'system:backup' => 'backup',
            'system:email' => 'email',
            'kontakte:company' => 'firmendaten',
            'kontakte:general' => 'allgemein',
            'kontakte:departments' => 'abteilungen',
            'kontakte:accounting' => 'chart-of-accounts',
            'kontakte:tax_advisor' => 'steuerkanzlei',
            'kontakte:legal' => 'agb',
            'kontakte:numbering' => 'nummernkreise',
            'terminkalender:working-hours' => 'arbeitszeiten',
            'terminkalender:colors' => 'kalender-darstellung',
            'terminkalender:articles' => 'artikel-leistungen',
            'terminkalender:staff-employees' => 'kalender-team',
            'terminkalender:staff-areas' => 'kalender-team',
            'terminkalender:shortcodes' => 'kalender-einbindung',
            'terminkalender:qrcode' => 'kalender-einbindung',
            'terminkalender:calendar-email' => 'benachrichtigungen',
            'terminkalender:messaging' => 'benachrichtigungen',
            'terminkalender:my-company' => 'firmendaten',
        ];

        return $map[$group . ':' . $tab] ?? null;
    }
}
