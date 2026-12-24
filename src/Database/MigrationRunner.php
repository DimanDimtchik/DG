<?php
declare(strict_types=1);

/**
 * Wendet SQL-Migrationen aus database/migrations an (idempotent, legacy-aware).
 */
final class MigrationRunner
{
    private static bool $ranThisRequest = false;
    /** Verhindert Rekursion, wenn runPending() aus Repositories/Settings während eines Laufs erneut aufgerufen wird. */
    private static bool $running = false;
    /** Nach erfolgreichem Durchlauf in diesem Request keine erneuten Vollscans. */
    private static bool $completedThisRequest = false;

    /**
     * Führt Migrationen einmal pro HTTP-Request beim CRM-Zugriff aus (Fehler werden geschluckt).
     */
    public static function runOnCrmAccess(): int
    {
        if (self::$ranThisRequest || !Database::isConfigured()) {
            return 0;
        }
        self::$ranThisRequest = true;

        try {
            return self::runPending();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Wendet alle noch nicht registrierten .sql-Dateien an.
     *
     * @return int Anzahl neu angewendeter Migrationen.
     */
    public static function runPending(): int
    {
        if (!Database::isConfigured()) {
            return 0;
        }
        if (self::$completedThisRequest) {
            return 0;
        }
        if (self::$running) {
            return 0;
        }

        self::$running = true;
        try {
            $pdo = Database::pdo();
            self::ensureMigrationsTable($pdo);
            self::bootstrapLegacyInstallations($pdo);
            self::repairStaleMigrations($pdo);

            $dir = DG_ROOT . '/database/migrations';
            $files = glob($dir . '/*.sql') ?: [];
            sort($files);

            $applied = self::appliedIds($pdo);
            $count = 0;

            foreach ($files as $file) {
                $id = basename($file);
                if (isset($applied[$id])) {
                    continue;
                }

                if (self::isMigrationSatisfied($pdo, $id)) {
                    $stmt = $pdo->prepare('INSERT INTO dg_migrations (id) VALUES (:id)');
                    $stmt->execute(['id' => $id]);
                    $count++;
                    continue;
                }

                if ($id === '095_calendar_employee_contact_required.sql') {
                    CalendarStaffRepository::autoLinkOrphanEmployeesToContacts();
                }

                if ($id === '109_department_members_contact.sql') {
                    DepartmentRepository::migrateMembersSchemaToContacts($pdo);
                }

                // 024 setzt Modulrechte auf dept-buchhaltung — Abteilung muss vorher existieren
                if ($id === '024_chart_of_accounts.sql') {
                    try {
                        DepartmentRepository::ensureMissingDefaults();
                    } catch (Throwable) {
                        // Tabelle/Schema ggf. noch nicht bereit — SQL ist jetzt FK-sicher
                    }
                }

                self::executeFile($pdo, $file);
                $stmt = $pdo->prepare('INSERT INTO dg_migrations (id) VALUES (:id)');
                $stmt->execute(['id' => $id]);
                $count++;
            }

            self::$completedThisRequest = true;

            // Akademie: Kern-Videokatalog als Module nachziehen (MP4 optional)
            try {
                if (class_exists('AcademyTrainingCatalog')) {
                    AcademyTrainingCatalog::ensureAcademyModules();
                }
            } catch (Throwable) {
                // Soft: Katalog kann später per Picker/CRM nachgezogen werden
            }

            // Z7: Stempeluhr-Website-Seite als Entwurf (auch Alt-Installationen)
            try {
                if (class_exists('TimeKioskService')) {
                    TimeKioskService::ensureDraftWebsitePage();
                }
            } catch (Throwable) {
                // Soft: Seite kann später per /stempeluhr nachgezogen werden
            }

            // Mobile Apps: Download-Seite /apps (auch Alt-Installationen)
            try {
                if (class_exists('MobileAppDownloadService')) {
                    MobileAppDownloadService::ensureDraftWebsitePage();
                    MobileAppDownloadService::ensureDownloadsDir();
                }
            } catch (Throwable) {
                // Soft: Seite kann später per Website-Bootstrap nachgezogen werden
            }

            // Preislisten: /preislisten (auch Alt-Installationen)
            try {
                if (class_exists('PriceListWebsiteService')) {
                    PriceListWebsiteService::ensureDraftWebsitePage();
                }
            } catch (Throwable) {
                // Soft: Seite kann später per Website-Bootstrap nachgezogen werden
            }

            // Karriere / Bewerbungen: Seitenlisten-Eintrag für /rekrut
            try {
                if (class_exists('RecruitingPublicService')) {
                    RecruitingPublicService::ensureDraftWebsitePage();
                }
            } catch (Throwable) {
                // Soft: Seite kann später per Website → Seiten nachgezogen werden
            }

            return $count;
        } finally {
            self::$running = false;
        }
    }

    /** Legt dg_migrations an, falls nicht vorhanden. */
    private static function ensureMigrationsTable(PDO $pdo): void
    {
        // CREATE TABLE IF NOT EXISTS → MySQL Implicit Commit auch bei bestehender Tabelle.
        static $ready = false;
        if ($ready || self::tableExists($pdo, 'dg_migrations')) {
            $ready = true;

            return;
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS dg_migrations (
                id VARCHAR(128) NOT NULL,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $ready = true;
    }

    /**
     * Bereits migrierte Schritte erkennen — fehlende Tabellen bleiben offen.
     * Markiert erfüllte Migrationen bei Altinstallationen ohne dg_migrations-Einträge.
     */
    private static function bootstrapLegacyInstallations(PDO $pdo): void
    {
        if (self::appliedIds($pdo) !== []) {
            return;
        }

        if (!self::tableExists($pdo, 'dg_users')) {
            return;
        }

        $dir = DG_ROOT . '/database/migrations';
        $files = glob($dir . '/*.sql') ?: [];
        sort($files);
        $stmt = $pdo->prepare('INSERT IGNORE INTO dg_migrations (id) VALUES (:id)');
        foreach ($files as $file) {
            $id = basename($file);
            if (self::isMigrationSatisfied($pdo, $id)) {
                $stmt->execute(['id' => $id]);
            }
        }
    }

    /**
     * Prüft anhand von Schema-Heuristiken, ob eine Migration bereits erfüllt ist.
     */
    private static function isMigrationSatisfied(PDO $pdo, string $migrationId): bool
    {
        return match ($migrationId) {
            '001_initial.sql' => self::tableExists($pdo, 'dg_users'),
            '002_contacts.sql' => self::tableExists($pdo, 'dg_contacts'),
            '003_bookings.sql' => self::tableExists($pdo, 'dg_bookings'),
            '004_merge_kunde_lieferant.sql' => self::tableExists($pdo, 'dg_contacts'),
            '005_contact_roles_crm.sql' => self::tableExists($pdo, 'dg_contacts'),
            '006_bank_social.sql' => self::columnExists($pdo, 'dg_contacts', 'bank_accounts'),
            '007_employee_data.sql' => self::columnExists($pdo, 'dg_contacts', 'employee_data'),
            '008_mail_log.sql' => self::tableExists($pdo, 'dg_mail_log'),
            '009_settings.sql' => self::tableExists($pdo, 'dg_settings'),
            '010_calendar_staff.sql' => self::tableExists($pdo, 'dg_calendar_areas'),
            '011_media.sql' => self::tableExists($pdo, 'dg_media'),
            '012_department_access.sql' => self::columnExists($pdo, 'dg_departments', 'is_hr'),
            '013_number_range_history.sql' => self::tableExists($pdo, 'dg_number_range_history'),
            '014_calendar_working_hours.sql' => self::tableExists($pdo, 'dg_calendar_working_hours'),
            '015_calendar_articles.sql' => self::tableExists($pdo, 'dg_calendar_articles'),
            '016_calendar_links_and_article_catalog.sql' => self::columnExists($pdo, 'dg_calendar_articles', 'article_number'),
            '017_catalog_kind_and_department_catalog.sql' => self::columnExists($pdo, 'dg_calendar_articles', 'catalog_kind')
                && self::columnExists($pdo, 'dg_departments', 'is_purchasing')
                && self::columnExists($pdo, 'dg_departments', 'allow_article_catalog'),
            '018_merge_purchasing_into_catalog.sql' => !self::departmentFlagEnabled($pdo, 'is_purchasing'),
            '019_contact_company_links.sql' => self::tableExists($pdo, 'dg_contact_company_links'),
            '020_mailboxes.sql' => self::tableExists($pdo, 'dg_mailboxes'),
            '021_mailbox_smtp.sql' => self::columnExists($pdo, 'dg_mailboxes', 'smtp_host'),
            '022_password_reset.sql' => self::tableExists($pdo, 'dg_password_reset_tokens'),
            '023_mail_imap_folders.sql' => self::columnExists($pdo, 'dg_mail_log', 'imap_folder'),
            '024_chart_of_accounts.sql' => self::tableExists($pdo, 'dg_chart_accounts'),
            '025_chart_account_name_index.sql' => self::tableExists($pdo, 'dg_chart_accounts'),
            '026_vouchers.sql' => self::tableExists($pdo, 'dg_vouchers'),
            '027_voucher_lines_and_types.sql' => self::tableExists($pdo, 'dg_voucher_lines'),
            '028_voucher_reverse_charge.sql' => self::columnExists($pdo, 'dg_vouchers', 'reverse_charge_type')
                && self::columnExists($pdo, 'dg_voucher_lines', 'line_kind'),
            '029_voucher_payment_status.sql' => self::columnExists($pdo, 'dg_vouchers', 'payment_status')
                && self::columnTypeAllows($pdo, 'dg_vouchers', 'payment_status', 'varchar'),
            '030_voucher_items.sql' => self::tableExists($pdo, 'dg_voucher_items'),
            '031_voucher_delivery_date.sql' => self::columnExists($pdo, 'dg_vouchers', 'delivery_date'),
            '032_voucher_arap.sql' => self::columnExists($pdo, 'dg_vouchers', 'arap_enabled'),
            '033_bank_transfers.sql' => self::tableExists($pdo, 'dg_bank_transfers'),
            '034_ledger.sql' => self::tableExists($pdo, 'dg_ledger_postings')
                && self::tableExists($pdo, 'dg_fiscal_years'),
            '035_voucher_files.sql' => self::tableExists($pdo, 'dg_voucher_files'),
            '036_contact_register_fields.sql' => self::columnExists($pdo, 'dg_contacts', 'commercial_register')
                && self::columnExists($pdo, 'dg_contacts', 'weee_registration'),
            '037_voucher_drafts.sql' => self::columnExists($pdo, 'dg_vouchers', 'is_draft'),
            '038_supplier_customer_number.sql' => self::columnExists($pdo, 'dg_contacts', 'supplier_customer_number'),
            '039_website_pages.sql' => self::tableExists($pdo, 'dg_website_pages'),
            '040_kdv_customers.sql' => self::tableExists($pdo, 'dg_kdv_customers'),
            '041_login_attempts.sql' => self::tableExists($pdo, 'dg_login_attempts'),
            '042_security_log.sql' => self::tableExists($pdo, 'dg_security_log'),
            '043_website_forms.sql' => self::tableExists($pdo, 'dg_website_forms'),
            '044_website_pageviews.sql' => self::tableExists($pdo, 'dg_website_pageviews'),
            '045_booking_code.sql' => self::columnExists($pdo, 'dg_bookings', 'booking_code'),
            '046_contact_email_existence.sql' => self::columnExists($pdo, 'dg_contacts', 'email_existence_status'),
            '047_kdv_license_shop_account.sql' => self::columnExists($pdo, 'dg_kdv_customers', 'license_key')
                && self::columnExists($pdo, 'dg_kdv_customers', 'shop_password_hash'),
            '048_kdv_shop_password_reset.sql' => self::tableExists($pdo, 'dg_kdv_password_reset_tokens'),
            '049_kdv_mailbox_credentials.sql' => self::columnExists($pdo, 'dg_kdv_customers', 'mailbox_password'),
            '050_support_access.sql' => self::tableExists($pdo, 'dg_support_access')
                && self::tableExists($pdo, 'dg_support_signals')
                && self::tableExists($pdo, 'dg_kdv_support_sessions'),
            '051_ledger_datev.sql' => self::columnExists($pdo, 'dg_ledger_postings', 'tax_key')
                && self::columnExists($pdo, 'dg_contacts', 'debtor_account')
                && self::tableExists($pdo, 'dg_cash_journal'),
            '052_banking_manual.sql' => self::tableExists($pdo, 'dg_bank_transactions')
                && self::tableExists($pdo, 'dg_manual_journal_batches'),
            '053_elster_submissions.sql' => self::tableExists($pdo, 'dg_elster_submissions'),
            '054_cash_day_closing.sql' => self::tableExists($pdo, 'dg_cash_day_closings'),
            '055_voucher_document_chain.sql' => self::columnExists($pdo, 'dg_vouchers', 'document_kind'),
            '056_voucher_document_status.sql' => self::columnExists($pdo, 'dg_vouchers', 'document_status'),
            '057_voucher_document_texts.sql' => self::columnExists($pdo, 'dg_vouchers', 'document_intro_text'),
            '058_voucher_document_legal_clauses.sql' => self::columnExists($pdo, 'dg_vouchers', 'document_legal_clauses'),
            '059_voucher_payment_terms_dunning.sql' => self::columnExists($pdo, 'dg_vouchers', 'payment_due_date')
                && self::tableExists($pdo, 'dg_voucher_dunnings'),
            '060_voucher_payments.sql' => self::tableExists($pdo, 'dg_voucher_payments'),
            '061_time_clock.sql' => self::tableExists($pdo, 'dg_time_clock_events'),
            '062_time_overtime.sql' => self::tableExists($pdo, 'dg_time_work_days'),
            '063_arbzg_reminders.sql' => self::tableExists($pdo, 'dg_time_arbzg_reminders'),
            '064_bank_tx_fingerprint.sql' => self::columnExists($pdo, 'dg_bank_transactions', 'transaction_fingerprint'),
            '065_stock_management.sql' => self::tableExists($pdo, 'dg_stock_movements')
                && self::columnExists($pdo, 'dg_calendar_articles', 'track_stock'),
            '066_stock_position.sql' => self::columnExists($pdo, 'dg_calendar_articles', 'stock_ort'),
            '067_stock_structure.sql' => self::tableExists($pdo, 'dg_stock_locations')
                && self::columnExists($pdo, 'dg_calendar_articles', 'stock_location_id'),
            '068_stock_shelf_slot_kinds.sql' => self::columnExists($pdo, 'dg_stock_shelves', 'slots_pallets')
                && self::columnExists($pdo, 'dg_stock_places', 'place_kind'),
            '069_stock_barcodes_receipt_issue.sql' => self::tableExists($pdo, 'dg_stock_packages')
                && self::columnExists($pdo, 'dg_stock_places', 'barcode')
                && self::columnExists($pdo, 'dg_stock_movements', 'place_id'),
            '070_academy.sql' => self::tableExists($pdo, 'dg_academy_courses')
                && self::tableExists($pdo, 'dg_academy_assignments'),
            '071_academy_departments.sql' => self::tableExists($pdo, 'dg_academy_course_modules')
                && self::columnExists($pdo, 'dg_academy_courses', 'department_id'),
            '072_academy_module_departments.sql' => self::tableExists($pdo, 'dg_academy_module_departments')
                && self::tableExists($pdo, 'dg_academy_course_departments'),
            '073_website_terminkalender_booking.sql' => WebsitePageRepository::terminkalenderUsesOnlineBookingLayout(),
            '076_website_legal_variants.sql' => self::tableExists($pdo, 'dg_website_legal_variants'),
            '077_kichel_protocol.sql' => self::tableExists($pdo, 'dg_kichel_log'),
            '078_user_auth_source.sql' => self::columnExists($pdo, 'dg_users', 'auth_source'),
            '079_stock_reservations.sql' => self::tableExists($pdo, 'dg_stock_reservations'),
            '080_article_purchase_sources.sql' => self::tableExists($pdo, 'dg_article_purchase_sources'),
            '081_purchase_list_items.sql' => self::tableExists($pdo, 'dg_purchase_list_items'),
            '082_kdv_orgs_multi_firma.sql' => self::tableExists($pdo, 'dg_kdv_orgs')
                && self::columnExists($pdo, 'dg_kdv_customers', 'org_id'),
            '083_offer_mail_acceptance.sql' => self::columnExists($pdo, 'dg_mail_log', 'voucher_id')
                && self::columnExists($pdo, 'dg_mail_log', 'in_reply_to')
                && self::columnExists($pdo, 'dg_vouchers', 'document_acceptance'),
            '088_multi_firma_gewinnermittlung.sql' => self::columnExists($pdo, 'dg_kdv_customers', 'gewinnermittlung'),
            '089_multi_firma_history_shared.sql' => self::tableExists($pdo, 'dg_company_master_history')
                && self::columnExists($pdo, 'dg_contacts', 'origin_firm_note'),
            '090_time_corrections.sql' => self::tableExists($pdo, 'dg_time_corrections')
                && self::tableExists($pdo, 'dg_time_overtime_reductions'),
            '091_time_shift_templates.sql' => self::tableExists($pdo, 'dg_time_shift_templates'),
            '092_time_shift_assignments.sql' => self::tableExists($pdo, 'dg_time_shift_assignments'),
            '093_time_absences.sql' => self::tableExists($pdo, 'dg_time_vacation_entitlements')
                && self::tableExists($pdo, 'dg_time_absences'),
            '094_time_payroll_exports.sql' => self::tableExists($pdo, 'dg_time_payroll_exports'),
            '095_calendar_employee_contact_required.sql' => self::noActiveCalendarEmployeesWithoutContact($pdo),
            '096_time_kiosk_pin.sql' => self::tableExists($pdo, 'dg_time_kiosk_pins'),
            '097_time_kiosk_website_page.sql' => true,
            '098_time_payroll_ot_payouts.sql' => self::tableExists($pdo, 'dg_time_payroll_ot_payouts'),
            '099_time_correction_attachments.sql' => self::tableExists($pdo, 'dg_time_correction_attachments'),
            '100_time_absence_types.sql' => self::columnTypeAllows($pdo, 'dg_time_absences', 'type', 'ot_comp'),
            '101_time_absence_attachments.sql' => self::tableExists($pdo, 'dg_time_absence_attachments'),
            '107_time_absence_adjustments.sql' => self::tableExists($pdo, 'dg_time_absence_adjustments'),
            '108_hr_teams.sql' => self::tableExists($pdo, 'dg_teams')
                && self::tableExists($pdo, 'dg_team_members')
                && self::tableExists($pdo, 'dg_team_assets'),
            '109_department_members_contact.sql' => self::columnExists($pdo, 'dg_department_members', 'contact_id')
                && !self::columnExists($pdo, 'dg_department_members', 'user_id'),
            '102_mobile_app_auth.sql' => self::tableExists($pdo, 'dg_mobile_customer_accounts')
                && self::tableExists($pdo, 'dg_mobile_tokens'),
            '103_mobile_app_download_page.sql' => true,
            '104_staff_access_invites.sql' => self::tableExists($pdo, 'dg_staff_access_events')
                && self::tableExists($pdo, 'dg_mailbox_password_tokens'),
            '110_price_list_website_page.sql' => true,
            '117_article_warranty.sql' => self::columnExists($pdo, 'dg_calendar_articles', 'warranty_kind'),
            '118_gift_voucher_extend.sql' => self::tableExists($pdo, 'dg_voucher_gift_lines')
                && self::columnExists($pdo, 'dg_gift_vouchers', 'voucher_type'),
            '119_complaints.sql' => self::tableExists($pdo, 'dg_complaints'),
            '120_complaint_attachments.sql' => self::tableExists($pdo, 'dg_complaint_attachments'),
            '121_flyer_templates.sql' => self::tableExists($pdo, 'dg_flyer_templates')
                && self::columnExists($pdo, 'dg_gift_vouchers', 'flyer_template_id'),
            '125_payroll_wage_types.sql' => self::tableExists($pdo, 'dg_payroll_wage_types'),
            '126_payroll_employee_wage_assignments.sql' => self::tableExists($pdo, 'dg_payroll_employee_wage_assignments'),
            '127_payroll_rate_tables.sql' => self::tableExists($pdo, 'dg_payroll_rate_sets')
                && self::tableExists($pdo, 'dg_payroll_rate_params'),
            '128_payroll_runs.sql' => self::tableExists($pdo, 'dg_payroll_runs')
                && self::tableExists($pdo, 'dg_payroll_run_employees')
                && self::tableExists($pdo, 'dg_payroll_run_lines')
                && self::tableExists($pdo, 'dg_payroll_run_events'),
            '129_payroll_documents.sql' => self::tableExists($pdo, 'dg_payroll_documents'),
            '130_payroll_fibu_batches.sql' => self::tableExists($pdo, 'dg_payroll_fibu_batches'),
            '131_payroll_sepa_exports.sql' => self::tableExists($pdo, 'dg_payroll_sepa_exports'),
            '132_payroll_sv_exports.sql' => self::tableExists($pdo, 'dg_payroll_sv_exports'),
            '133_elster_submissions_payroll.sql' => self::tableExists($pdo, 'dg_elster_submissions')
                && self::columnExists($pdo, 'dg_elster_submissions', 'payload_checksum')
                && self::columnExists($pdo, 'dg_elster_submissions', 'detail_json'),
            '139_hr_personnel_events.sql' => self::tableExists($pdo, 'dg_hr_personnel_events'),
            '140_contract_templates.sql' => self::tableExists($pdo, 'dg_contract_templates')
                && self::tableExists($pdo, 'dg_contract_template_blocks'),
            '141_calendar_employee_day_windows.sql' => self::tableExists($pdo, 'dg_calendar_employee_day_windows'),
            '145_tse_transactions.sql' => self::tableExists($pdo, 'dg_tse_transactions'),
            '146_cash_locations.sql' => self::tableExists($pdo, 'dg_cash_locations'),
            '147_cash_registers.sql' => self::tableExists($pdo, 'dg_cash_registers'),
            '148_cash_tse_assignments.sql' => self::tableExists($pdo, 'dg_cash_tse_assignments'),
            '149_cash_sessions.sql' => self::tableExists($pdo, 'dg_cash_sessions'),
            '150_cash_receipts.sql' => self::tableExists($pdo, 'dg_cash_receipts')
                && self::tableExists($pdo, 'dg_cash_receipt_lines'),
            '151_cash_payments.sql' => self::tableExists($pdo, 'dg_cash_payments'),
            '152_cash_register_day_closings.sql' => self::tableExists($pdo, 'dg_cash_register_day_closings'),
            '153_cash_audit_exports.sql' => self::tableExists($pdo, 'dg_cash_audit_log')
                && self::tableExists($pdo, 'dg_cash_exports'),
            '154_voucher_payment_cash_register.sql' => self::columnExists($pdo, 'dg_voucher_payments', 'cash_register_id'),
            '155_cash_tse_outage.sql' => self::columnExists($pdo, 'dg_cash_tse_assignments', 'outage_active')
                && self::columnExists($pdo, 'dg_cash_receipts', 'tse_outage'),
            '156_cash_journal_receipt.sql' => self::columnExists($pdo, 'dg_cash_journal', 'cash_receipt_id'),
            '157_cash_ers_melde.sql' => self::tableExists($pdo, 'dg_cash_ers_taxpayer')
                && self::tableExists($pdo, 'dg_cash_ers_clients'),
            '158_cash_tse_deferred.sql' => self::columnExists($pdo, 'dg_cash_receipts', 'tse_deferred_pending'),
            '162_article_properties.sql' => self::tableExists($pdo, 'dg_article_property_groups')
                && self::tableExists($pdo, 'dg_article_properties')
                && self::tableExists($pdo, 'dg_article_property_values')
                && self::tableExists($pdo, 'dg_instance_property_groups'),
            '163_article_property_base_seeds.sql' => self::hasArticlePropertyBaseSeeds($pdo),
            '164_article_property_industry_seeds.sql' => self::hasArticlePropertyIndustrySeeds($pdo),
            '165_article_fixed_asset.sql' => self::columnExists($pdo, 'dg_calendar_articles', 'is_fixed_asset')
                && self::columnExists($pdo, 'dg_calendar_articles', 'fixed_asset_afa_preset')
                && self::columnExists($pdo, 'dg_calendar_articles', 'fixed_asset_useful_life_years'),
            '166_article_property_history.sql' => self::tableExists($pdo, 'dg_article_property_history'),
            '167_article_variants_units.sql' => self::columnExists($pdo, 'dg_calendar_articles', 'variant_parent_id')
                && self::columnExists($pdo, 'dg_calendar_articles', 'variant_label')
                && self::tableExists($pdo, 'dg_article_pack_units'),
            '168_stock_lots.sql' => self::columnExists($pdo, 'dg_calendar_articles', 'track_lot')
                && self::columnExists($pdo, 'dg_calendar_articles', 'track_serial')
                && self::columnExists($pdo, 'dg_calendar_articles', 'track_expiry')
                && self::tableExists($pdo, 'dg_stock_lots')
                && self::columnExists($pdo, 'dg_stock_movements', 'lot_id')
                && self::columnExists($pdo, 'dg_voucher_items', 'lot_id'),
            '169_stock_inventory_lots.sql' => self::columnExists($pdo, 'dg_stock_inventory_lines', 'lot_id'),
            '170_voucher_import_review.sql' => self::columnExists($pdo, 'dg_vouchers', 'import_reviewed_at')
                && self::columnExists($pdo, 'dg_vouchers', 'import_hidden_at'),
            '171_mobile_push_devices.sql' => self::tableExists($pdo, 'dg_mobile_push_devices'),
            '173_units.sql' => self::tableExists($pdo, 'dg_units')
                && self::hasUnitCatalogSeeds($pdo),
            '175_fixed_assets.sql' => self::tableExists($pdo, 'dg_fixed_assets')
                && self::tableExists($pdo, 'dg_fixed_asset_events'),
            '176_order_jobs.sql' => self::tableExists($pdo, 'dg_order_jobs')
                && self::tableExists($pdo, 'dg_order_job_events')
                && self::columnExists($pdo, 'dg_order_jobs', 'root_voucher_id')
                && self::columnExists($pdo, 'dg_order_jobs', 'fulfillment_status')
                && self::columnExists($pdo, 'dg_order_job_events', 'job_id')
                && self::columnExists($pdo, 'dg_order_job_events', 'kind'),
            '177_order_job_time.sql' => self::tableExists($pdo, 'dg_order_job_time')
                && self::columnExists($pdo, 'dg_order_job_time', 'job_id')
                && self::columnExists($pdo, 'dg_order_job_time', 'contact_id')
                && self::columnExists($pdo, 'dg_order_job_time', 'work_date')
                && self::columnExists($pdo, 'dg_order_job_time', 'minutes')
                && self::columnExists($pdo, 'dg_order_job_time', 'time_clock_event_id'),
            '178_order_job_material.sql' => self::tableExists($pdo, 'dg_order_job_material')
                && self::columnExists($pdo, 'dg_order_job_material', 'job_id')
                && self::columnExists($pdo, 'dg_order_job_material', 'article_id')
                && self::columnExists($pdo, 'dg_order_job_material', 'quantity')
                && self::columnExists($pdo, 'dg_order_job_material', 'unit_cost')
                && self::columnExists($pdo, 'dg_order_job_material', 'source')
                && self::columnExists($pdo, 'dg_order_job_material', 'stock_movement_id'),
            '179_order_job_equipment.sql' => self::tableExists($pdo, 'dg_order_job_equipment')
                && self::columnExists($pdo, 'dg_order_job_equipment', 'job_id')
                && self::columnExists($pdo, 'dg_order_job_equipment', 'team_asset_id')
                && self::columnExists($pdo, 'dg_order_job_equipment', 'start_date')
                && self::columnExists($pdo, 'dg_order_job_equipment', 'end_date')
                && self::columnExists($pdo, 'dg_order_job_equipment', 'note'),
            '180_order_job_snapshots.sql' => self::tableExists($pdo, 'dg_order_job_snapshots')
                && self::columnExists($pdo, 'dg_order_job_snapshots', 'job_id')
                && self::columnExists($pdo, 'dg_order_job_snapshots', 'revenue_net')
                && self::columnExists($pdo, 'dg_order_job_snapshots', 'material_amount')
                && self::columnExists($pdo, 'dg_order_job_snapshots', 'hours')
                && self::columnExists($pdo, 'dg_order_job_snapshots', 'labor_amount')
                && self::columnExists($pdo, 'dg_order_job_snapshots', 'machine_amount')
                && self::columnExists($pdo, 'dg_order_job_snapshots', 'result_amount')
                && self::columnExists($pdo, 'dg_order_job_snapshots', 'labor_rate')
                && self::columnExists($pdo, 'dg_order_job_snapshots', 'lines_json'),
            '181_order_job_acceptance.sql' => self::tableExists($pdo, 'dg_order_job_passages')
                && self::tableExists($pdo, 'dg_order_job_acceptance_items')
                && self::tableExists($pdo, 'dg_order_job_acceptance_photos')
                && self::columnExists($pdo, 'dg_order_job_passages', 'job_id')
                && self::columnExists($pdo, 'dg_order_job_passages', 'fulfillment_status')
                && self::columnExists($pdo, 'dg_order_job_passages', 'started_at')
                && self::columnExists($pdo, 'dg_order_job_passages', 'ended_at')
                && self::columnExists($pdo, 'dg_order_job_acceptance_items', 'passage_id')
                && self::columnExists($pdo, 'dg_order_job_acceptance_items', 'label')
                && self::columnExists($pdo, 'dg_order_job_acceptance_items', 'is_required')
                && self::columnExists($pdo, 'dg_order_job_acceptance_items', 'origin')
                && self::columnExists($pdo, 'dg_order_job_acceptance_items', 'is_fulfilled')
                && self::columnExists($pdo, 'dg_order_job_acceptance_items', 'fulfilled_by')
                && self::columnExists($pdo, 'dg_order_job_acceptance_items', 'fulfilled_at')
                && self::columnExists($pdo, 'dg_order_job_acceptance_photos', 'item_id')
                && self::columnExists($pdo, 'dg_order_job_acceptance_photos', 'original_name')
                && self::columnExists($pdo, 'dg_order_job_acceptance_photos', 'stored_path'),
            '182_order_job_milestones.sql' => self::tableExists($pdo, 'dg_order_job_milestones')
                && self::columnExists($pdo, 'dg_order_job_milestones', 'job_id')
                && self::columnExists($pdo, 'dg_order_job_milestones', 'label')
                && self::columnExists($pdo, 'dg_order_job_milestones', 'is_reached')
                && self::columnExists($pdo, 'dg_order_job_milestones', 'reached_at')
                && self::columnExists($pdo, 'dg_order_job_milestones', 'reached_by'),
            '183_order_job_customer_tokens.sql' => self::tableExists($pdo, 'dg_order_job_customer_tokens')
                && self::columnExists($pdo, 'dg_order_job_customer_tokens', 'job_id')
                && self::columnExists($pdo, 'dg_order_job_customer_tokens', 'token_hash')
                && self::columnExists($pdo, 'dg_order_job_customer_tokens', 'expires_at')
                && self::columnExists($pdo, 'dg_order_job_customer_tokens', 'revoked_at')
                && self::columnExists($pdo, 'dg_order_job_customer_tokens', 'revoked_by'),
            '184_article_classification.sql' => self::columnExists($pdo, 'dg_calendar_articles', 'class_system')
                && self::columnExists($pdo, 'dg_calendar_articles', 'class_code')
                && self::columnExists($pdo, 'dg_calendar_articles', 'class_label')
                && self::columnExists($pdo, 'dg_calendar_articles', 'hs_code')
                && self::columnExists($pdo, 'dg_calendar_articles', 'origin_country')
                && self::columnExists($pdo, 'dg_calendar_articles', 'manufacturer_sku'),
            '185_article_pack_chain.sql' => self::columnExists($pdo, 'dg_article_pack_units', 'parent_pack_unit_id'),
            '186_article_purchase_order_fields.sql' => self::columnExists($pdo, 'dg_article_purchase_sources', 'min_order_qty')
                && self::columnExists($pdo, 'dg_article_purchase_sources', 'lead_time_days')
                && self::columnExists($pdo, 'dg_article_purchase_sources', 'order_unit_code'),
            '187_article_property_logistics_seed.sql' => self::hasArticlePropertyLogisticsSeed($pdo),
            '188_article_property_quality_seed.sql' => self::hasArticlePropertyQualitySeed($pdo),
            '189_article_property_sustainability_seed.sql' => self::hasArticlePropertySustainabilitySeed($pdo),
            '190_article_standard_import.sql' => self::tableExists($pdo, 'dg_article_standard_imports')
                && self::tableExists($pdo, 'dg_article_standard_import_rows')
                && self::columnExists($pdo, 'dg_article_standard_imports', 'source_system')
                && self::columnExists($pdo, 'dg_article_standard_imports', 'file_name')
                && self::columnExists($pdo, 'dg_article_standard_imports', 'status')
                && self::columnExists($pdo, 'dg_article_standard_imports', 'created_at')
                && self::columnExists($pdo, 'dg_article_standard_imports', 'created_by')
                && self::columnExists($pdo, 'dg_article_standard_import_rows', 'import_id')
                && self::columnExists($pdo, 'dg_article_standard_import_rows', 'article_id')
                && self::columnExists($pdo, 'dg_article_standard_import_rows', 'match_key')
                && self::columnExists($pdo, 'dg_article_standard_import_rows', 'field_key')
                && self::columnExists($pdo, 'dg_article_standard_import_rows', 'group_code')
                && self::columnExists($pdo, 'dg_article_standard_import_rows', 'old_value')
                && self::columnExists($pdo, 'dg_article_standard_import_rows', 'new_value')
                && self::columnExists($pdo, 'dg_article_standard_import_rows', 'row_status')
                && self::columnExists($pdo, 'dg_article_standard_import_rows', 'reject_reason'),
            '191_order_job_schedule.sql' => self::columnExists($pdo, 'dg_order_jobs', 'start_date')
                && self::tableExists($pdo, 'dg_order_job_steps')
                && self::tableExists($pdo, 'dg_order_job_step_links')
                && self::columnExists($pdo, 'dg_order_job_steps', 'job_id')
                && self::columnExists($pdo, 'dg_order_job_steps', 'title')
                && self::columnExists($pdo, 'dg_order_job_steps', 'start_date')
                && self::columnExists($pdo, 'dg_order_job_steps', 'end_date')
                && self::columnExists($pdo, 'dg_order_job_steps', 'sort_order')
                && self::columnExists($pdo, 'dg_order_job_steps', 'done_at')
                && self::columnExists($pdo, 'dg_order_job_step_links', 'job_id')
                && self::columnExists($pdo, 'dg_order_job_step_links', 'predecessor_step_id')
                && self::columnExists($pdo, 'dg_order_job_step_links', 'successor_step_id'),
            '194_order_job_assignees.sql' => self::tableExists($pdo, 'dg_order_job_assignees')
                && self::columnExists($pdo, 'dg_order_job_assignees', 'job_id')
                && self::columnExists($pdo, 'dg_order_job_assignees', 'contact_id')
                && self::columnExists($pdo, 'dg_order_job_assignees', 'assigned_at')
                && self::columnExists($pdo, 'dg_order_job_assignees', 'released_at')
                && self::columnExists($pdo, 'dg_order_job_assignees', 'created_by')
                && self::columnExists($pdo, 'dg_order_job_assignees', 'open_assignment'),
            '195_order_job_event_contact.sql' => self::columnExists($pdo, 'dg_order_job_events', 'created_by_contact_id'),
            '200_order_job_acceptance_proof.sql' => self::columnExists($pdo, 'dg_order_job_acceptance_items', 'proof_kind')
                && self::columnExists($pdo, 'dg_order_job_acceptance_items', 'requires_photo')
                && self::columnExists($pdo, 'dg_order_job_acceptance_items', 'requires_file')
                && self::tableExists($pdo, 'dg_order_job_photos')
                && self::tableExists($pdo, 'dg_order_job_acceptance_files')
                && self::columnExists($pdo, 'dg_order_job_photos', 'job_id')
                && self::columnExists($pdo, 'dg_order_job_photos', 'stored_path')
                && self::columnExists($pdo, 'dg_order_job_acceptance_files', 'item_id')
                && self::columnExists($pdo, 'dg_order_job_acceptance_files', 'stored_path'),
            '201_order_job_acceptance_signature.sql' => self::columnExists($pdo, 'dg_order_jobs', 'requires_customer_signature')
                && self::columnExists($pdo, 'dg_order_job_acceptance_items', 'requires_signature')
                && self::tableExists($pdo, 'dg_order_job_signatures')
                && self::columnExists($pdo, 'dg_order_job_signatures', 'job_id')
                && self::columnExists($pdo, 'dg_order_job_signatures', 'item_id')
                && self::columnExists($pdo, 'dg_order_job_signatures', 'signer_name')
                && self::columnExists($pdo, 'dg_order_job_signatures', 'stored_path')
                && self::columnExists($pdo, 'dg_order_job_signatures', 'signed_at'),
            '202_complaint_rework_order.sql' => self::columnExists($pdo, 'dg_complaints', 'rework_job_id')
                && self::columnExists($pdo, 'dg_complaints', 'rework_voucher_id')
                && self::columnExists($pdo, 'dg_complaints', 'origin_job_id')
                && self::columnExists($pdo, 'dg_order_jobs', 'complaint_id')
                && self::columnExists($pdo, 'dg_order_jobs', 'origin_job_id'),
            '196_team_asset_location.sql' => self::tableExists($pdo, 'dg_team_asset_holders')
                && self::tableExists($pdo, 'dg_team_asset_location_events')
                && self::columnExists($pdo, 'dg_team_assets', 'license_plate')
                && self::columnExists($pdo, 'dg_team_assets', 'location_kind')
                && self::columnExists($pdo, 'dg_team_assets', 'stock_place_id')
                && self::columnExists($pdo, 'dg_team_assets', 'location_vehicle_id')
                && self::columnExists($pdo, 'dg_team_asset_holders', 'team_asset_id')
                && self::columnExists($pdo, 'dg_team_asset_holders', 'contact_id')
                && self::columnExists($pdo, 'dg_team_asset_holders', 'held_from')
                && self::columnExists($pdo, 'dg_team_asset_holders', 'held_until')
                && self::columnExists($pdo, 'dg_team_asset_holders', 'created_by')
                && self::columnExists($pdo, 'dg_team_asset_location_events', 'team_asset_id')
                && self::columnExists($pdo, 'dg_team_asset_location_events', 'prev_location_kind')
                && self::columnExists($pdo, 'dg_team_asset_location_events', 'location_kind')
                && self::columnExists($pdo, 'dg_team_asset_location_events', 'created_at')
                && self::columnExists($pdo, 'dg_team_asset_location_events', 'note'),
            default => false,
        };
    }

    /**
     * Entfernt fehlerhaft als erledigt markierte Migrationen (Tabelle/Spalte fehlt).
     * Unbekannte IDs ohne Heuristik werden nicht angefasst (sonst Endlos-Re-Run).
     */
    private static function repairStaleMigrations(PDO $pdo): void
    {
        $applied = self::appliedIds($pdo);
        if ($applied === []) {
            return;
        }

        $known = self::knownSatisfactionIds();
        $stmt = $pdo->prepare('DELETE FROM dg_migrations WHERE id = :id');
        foreach (array_keys($applied) as $id) {
            if (!isset($known[$id])) {
                continue;
            }
            if (!self::isMigrationSatisfied($pdo, $id)) {
                $stmt->execute(['id' => $id]);
            }
        }
    }

    /** @return array<string, true> */
    private static function knownSatisfactionIds(): array
    {
        return [
            '001_initial.sql' => true,
            '002_contacts.sql' => true,
            '003_bookings.sql' => true,
            '004_merge_kunde_lieferant.sql' => true,
            '005_contact_roles_crm.sql' => true,
            '006_bank_social.sql' => true,
            '007_employee_data.sql' => true,
            '008_mail_log.sql' => true,
            '009_settings.sql' => true,
            '010_calendar_staff.sql' => true,
            '011_media.sql' => true,
            '012_department_access.sql' => true,
            '013_number_range_history.sql' => true,
            '014_calendar_working_hours.sql' => true,
            '015_calendar_articles.sql' => true,
            '016_calendar_links_and_article_catalog.sql' => true,
            '017_catalog_kind_and_department_catalog.sql' => true,
            '018_merge_purchasing_into_catalog.sql' => true,
            '019_contact_company_links.sql' => true,
            '020_mailboxes.sql' => true,
            '021_mailbox_smtp.sql' => true,
            '022_password_reset.sql' => true,
            '023_mail_imap_folders.sql' => true,
            '024_chart_of_accounts.sql' => true,
            '025_chart_account_name_index.sql' => true,
            '026_vouchers.sql' => true,
            '027_voucher_lines_and_types.sql' => true,
            '028_voucher_reverse_charge.sql' => true,
            '029_voucher_payment_status.sql' => true,
            '030_voucher_items.sql' => true,
            '031_voucher_delivery_date.sql' => true,
            '032_voucher_arap.sql' => true,
            '033_bank_transfers.sql' => true,
            '034_ledger.sql' => true,
            '035_voucher_files.sql' => true,
            '036_contact_register_fields.sql' => true,
            '037_voucher_drafts.sql' => true,
            '038_supplier_customer_number.sql' => true,
            '039_website_pages.sql' => true,
            '040_kdv_customers.sql' => true,
            '041_login_attempts.sql' => true,
            '042_security_log.sql' => true,
            '043_website_forms.sql' => true,
            '044_website_pageviews.sql' => true,
            '045_booking_code.sql' => true,
            '046_contact_email_existence.sql' => true,
            '047_kdv_license_shop_account.sql' => true,
            '048_kdv_shop_password_reset.sql' => true,
            '049_kdv_mailbox_credentials.sql' => true,
            '050_support_access.sql' => true,
            '051_ledger_datev.sql' => true,
            '052_banking_manual.sql' => true,
            '053_elster_submissions.sql' => true,
            '054_cash_day_closing.sql' => true,
            '055_voucher_document_chain.sql' => true,
            '056_voucher_document_status.sql' => true,
            '057_voucher_document_texts.sql' => true,
            '058_voucher_document_legal_clauses.sql' => true,
            '059_voucher_payment_terms_dunning.sql' => true,
            '060_voucher_payments.sql' => true,
            '061_time_clock.sql' => true,
            '062_time_overtime.sql' => true,
            '063_arbzg_reminders.sql' => true,
            '064_bank_tx_fingerprint.sql' => true,
            '065_stock_management.sql' => true,
            '066_stock_position.sql' => true,
            '067_stock_structure.sql' => true,
            '068_stock_shelf_slot_kinds.sql' => true,
            '069_stock_barcodes_receipt_issue.sql' => true,
            '070_academy.sql' => true,
            '071_academy_departments.sql' => true,
            '072_academy_module_departments.sql' => true,
            '073_website_terminkalender_booking.sql' => true,
            '074_website_online_booking_editor.sql' => true,
            '075_website_terminkalender_kunde_video.sql' => true,
            '076_website_legal_variants.sql' => true,
            '077_kichel_protocol.sql' => true,
            '078_user_auth_source.sql' => true,
            '079_stock_reservations.sql' => true,
            '080_article_purchase_sources.sql' => true,
            '081_purchase_list_items.sql' => true,
            '082_kdv_orgs_multi_firma.sql' => true,
            '083_offer_mail_acceptance.sql' => true,
            '088_multi_firma_gewinnermittlung.sql' => true,
            '089_multi_firma_history_shared.sql' => true,
            '090_time_corrections.sql' => true,
            '091_time_shift_templates.sql' => true,
            '092_time_shift_assignments.sql' => true,
            '093_time_absences.sql' => true,
            '094_time_payroll_exports.sql' => true,
            '095_calendar_employee_contact_required.sql' => true,
            '096_time_kiosk_pin.sql' => true,
            '097_time_kiosk_website_page.sql' => true,
            '098_time_payroll_ot_payouts.sql' => true,
            '099_time_correction_attachments.sql' => true,
            '100_time_absence_types.sql' => true,
            '101_time_absence_attachments.sql' => true,
            '107_time_absence_adjustments.sql' => true,
            '108_hr_teams.sql' => true,
            '109_department_members_contact.sql' => true,
            '102_mobile_app_auth.sql' => true,
            '103_mobile_app_download_page.sql' => true,
            '104_staff_access_invites.sql' => true,
            '110_price_list_website_page.sql' => true,
            '117_article_warranty.sql' => true,
            '118_gift_voucher_extend.sql' => true,
            '119_complaints.sql' => true,
            '120_complaint_attachments.sql' => true,
            '121_flyer_templates.sql' => true,
            '125_payroll_wage_types.sql' => true,
            '126_payroll_employee_wage_assignments.sql' => true,
            '127_payroll_rate_tables.sql' => true,
            '128_payroll_runs.sql' => true,
            '129_payroll_documents.sql' => true,
            '130_payroll_fibu_batches.sql' => true,
            '131_payroll_sepa_exports.sql' => true,
            '132_payroll_sv_exports.sql' => true,
            '133_elster_submissions_payroll.sql' => true,
            '139_hr_personnel_events.sql' => true,
            '140_contract_templates.sql' => true,
            '141_calendar_employee_day_windows.sql' => true,
            '145_tse_transactions.sql' => true,
            '146_cash_locations.sql' => true,
            '147_cash_registers.sql' => true,
            '148_cash_tse_assignments.sql' => true,
            '149_cash_sessions.sql' => true,
            '150_cash_receipts.sql' => true,
            '151_cash_payments.sql' => true,
            '152_cash_register_day_closings.sql' => true,
            '153_cash_audit_exports.sql' => true,
            '154_voucher_payment_cash_register.sql' => true,
            '155_cash_tse_outage.sql' => true,
            '156_cash_journal_receipt.sql' => true,
            '157_cash_ers_melde.sql' => true,
            '158_cash_tse_deferred.sql' => true,
            '162_article_properties.sql' => true,
            '163_article_property_base_seeds.sql' => true,
            '164_article_property_industry_seeds.sql' => true,
            '165_article_fixed_asset.sql' => true,
            '166_article_property_history.sql' => true,
            '167_article_variants_units.sql' => true,
            '168_stock_lots.sql' => true,
            '169_stock_inventory_lots.sql' => true,
            '170_voucher_import_review.sql' => true,
            '171_mobile_push_devices.sql' => true,
            '173_units.sql' => true,
            '175_fixed_assets.sql' => true,
            '176_order_jobs.sql' => true,
            '177_order_job_time.sql' => true,
            '178_order_job_material.sql' => true,
            '179_order_job_equipment.sql' => true,
            '180_order_job_snapshots.sql' => true,
            '181_order_job_acceptance.sql' => true,
            '182_order_job_milestones.sql' => true,
            '183_order_job_customer_tokens.sql' => true,
            '184_article_classification.sql' => true,
            '185_article_pack_chain.sql' => true,
            '186_article_purchase_order_fields.sql' => true,
            '187_article_property_logistics_seed.sql' => true,
            '188_article_property_quality_seed.sql' => true,
            '189_article_property_sustainability_seed.sql' => true,
            '190_article_standard_import.sql' => true,
            '191_order_job_schedule.sql' => true,
            '194_order_job_assignees.sql' => true,
            '195_order_job_event_contact.sql' => true,
            '196_team_asset_location.sql' => true,
            '200_order_job_acceptance_proof.sql' => true,
            '201_order_job_acceptance_signature.sql' => true,
            '202_complaint_rework_order.sql' => true,
        ];
    }

    /** 173: System-Einheiten (Stück + Kernkatalog) vorhanden. */
    private static function hasUnitCatalogSeeds(PDO $pdo): bool
    {
        if (!self::tableExists($pdo, 'dg_units')) {
            return false;
        }
        try {
            $stmt = $pdo->query(
                "SELECT COUNT(*) FROM dg_units WHERE is_system = 1 AND code IN ('stk','stunde','kg','pauschale')"
            );
            $count = $stmt ? (int) $stmt->fetchColumn() : 0;

            return $count >= 4;
        } catch (Throwable) {
            return false;
        }
    }

    /** @return bool */
    private static function tableExists(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));

        return $stmt !== false && $stmt->fetchColumn() !== false;
    }

    /** AP3: Basisgruppen allgemein / masse_gewicht / lagerung / dienstleistung. */
    private static function hasArticlePropertyBaseSeeds(PDO $pdo): bool
    {
        if (!self::tableExists($pdo, 'dg_article_property_groups')
            || !self::tableExists($pdo, 'dg_article_properties')) {
            return false;
        }
        $stmt = $pdo->query(
            "SELECT COUNT(DISTINCT code) FROM dg_article_property_groups
             WHERE code IN ('allgemein','masse_gewicht','lagerung','dienstleistung')"
        );
        if ($stmt === false || (int) $stmt->fetchColumn() < 4) {
            return false;
        }
        $prop = $pdo->query(
            "SELECT COUNT(*) FROM dg_article_properties p
             INNER JOIN dg_article_property_groups g ON g.id = p.group_id
             WHERE (g.code = 'masse_gewicht' AND p.code = 'gewicht_netto_kg')
                OR (g.code = 'lagerung' AND p.code = 'lagerhinweis')
                OR (g.code = 'dienstleistung' AND p.code = 'dauer_minuten')
                OR (g.code = 'allgemein' AND p.code = 'material')"
        );

        return $prop !== false && (int) $prop->fetchColumn() >= 4;
    }

    /** AP4: Branchenpakete gastronomie / kfz / pharma / elektronik / textil. */
    private static function hasArticlePropertyIndustrySeeds(PDO $pdo): bool
    {
        if (!self::tableExists($pdo, 'dg_article_property_groups')
            || !self::tableExists($pdo, 'dg_article_properties')) {
            return false;
        }
        $stmt = $pdo->query(
            "SELECT COUNT(DISTINCT code) FROM dg_article_property_groups
             WHERE code IN ('gastronomie','kfz','pharma','elektronik','textil')"
        );
        if ($stmt === false || (int) $stmt->fetchColumn() < 5) {
            return false;
        }
        $prop = $pdo->query(
            "SELECT COUNT(*) FROM dg_article_properties p
             INNER JOIN dg_article_property_groups g ON g.id = p.group_id
             WHERE (g.code = 'gastronomie' AND p.code = 'allergene')
                OR (g.code = 'kfz' AND p.code = 'kraftstoff')
                OR (g.code = 'pharma' AND p.code = 'pzn')
                OR (g.code = 'elektronik' AND p.code = 'spannung_v')
                OR (g.code = 'textil' AND p.code = 'groesse')"
        );

        return $prop !== false && (int) $prop->fetchColumn() >= 5;
    }

    /** AP17a: Gruppe logistik mit Versandmerkmalen, ohne Artikelwerte. */
    private static function hasArticlePropertyLogisticsSeed(PDO $pdo): bool
    {
        if (!self::tableExists($pdo, 'dg_article_property_groups')
            || !self::tableExists($pdo, 'dg_article_properties')) {
            return false;
        }
        $stmt = $pdo->query(
            "SELECT COUNT(*) FROM dg_article_property_groups WHERE code = 'logistik'"
        );
        if ($stmt === false || (int) $stmt->fetchColumn() < 1) {
            return false;
        }
        $prop = $pdo->query(
            "SELECT COUNT(*) FROM dg_article_properties p
             INNER JOIN dg_article_property_groups g ON g.id = p.group_id
             WHERE g.code = 'logistik'
               AND p.code IN ('versandgewicht_kg','sperrgut','zerbrechlich','kuehltransport')"
        );

        return $prop !== false && (int) $prop->fetchColumn() >= 4;
    }

    /** AP17b: Gruppe qualitaet mit Hinweis-Merkmalen, ohne Artikelwerte. */
    private static function hasArticlePropertyQualitySeed(PDO $pdo): bool
    {
        if (!self::tableExists($pdo, 'dg_article_property_groups')
            || !self::tableExists($pdo, 'dg_article_properties')) {
            return false;
        }
        $stmt = $pdo->query(
            "SELECT COUNT(*) FROM dg_article_property_groups WHERE code = 'qualitaet'"
        );
        if ($stmt === false || (int) $stmt->fetchColumn() < 1) {
            return false;
        }
        $prop = $pdo->query(
            "SELECT COUNT(*) FROM dg_article_properties p
             INNER JOIN dg_article_property_groups g ON g.id = p.group_id
             WHERE g.code = 'qualitaet'
               AND p.code IN ('ce_hinweis','norm','warnhinweis','sicherheitsdatenblatt')"
        );

        return $prop !== false && (int) $prop->fetchColumn() >= 4;
    }

    /** AP17c: Gruppe nachhaltigkeit mit Recycling, Herkunft und Entsorgung, ohne Artikelwerte. */
    private static function hasArticlePropertySustainabilitySeed(PDO $pdo): bool
    {
        if (!self::tableExists($pdo, 'dg_article_property_groups')
            || !self::tableExists($pdo, 'dg_article_properties')) {
            return false;
        }
        $stmt = $pdo->query(
            "SELECT COUNT(*) FROM dg_article_property_groups WHERE code = 'nachhaltigkeit'"
        );
        if ($stmt === false || (int) $stmt->fetchColumn() < 1) {
            return false;
        }
        $prop = $pdo->query(
            "SELECT COUNT(*) FROM dg_article_properties p
             INNER JOIN dg_article_property_groups g ON g.id = p.group_id
             WHERE g.code = 'nachhaltigkeit'
               AND p.code IN ('recyclinganteil','rohstoff_herkunft','entsorgungshinweis')"
        );

        return $prop !== false && (int) $prop->fetchColumn() >= 3;
    }

    /** 095: keine aktiven Kalender-Mitarbeiter ohne Kontakt. */
    private static function noActiveCalendarEmployeesWithoutContact(PDO $pdo): bool
    {
        if (!self::tableExists($pdo, 'dg_calendar_employees')) {
            return true;
        }
        if (!self::columnExists($pdo, 'dg_calendar_employees', 'contact_id')) {
            return false;
        }
        $stmt = $pdo->query(
            'SELECT COUNT(*) FROM dg_calendar_employees
             WHERE is_active = 1 AND (contact_id IS NULL OR contact_id = 0)'
        );

        return $stmt !== false && (int) $stmt->fetchColumn() === 0;
    }

    /** @return bool */
    private static function columnExists(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '', $table) . '` LIKE ' . $pdo->quote($column));

        return $stmt !== false && $stmt->fetchColumn() !== false;
    }

    /** @return bool */
    private static function columnTypeAllows(PDO $pdo, string $table, string $column, string $typeFragment): bool
    {
        $stmt = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '', $table) . '` LIKE ' . $pdo->quote($column));
        $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        if (!is_array($row)) {
            return false;
        }
        $fieldType = strtolower((string) ($row['Type'] ?? ''));

        return str_contains($fieldType, strtolower($typeFragment));
    }

    /** @return bool */
    private static function departmentFlagEnabled(PDO $pdo, string $column): bool
    {
        if (!self::tableExists($pdo, 'dg_departments') || !self::columnExists($pdo, 'dg_departments', $column)) {
            return false;
        }

        $safeColumn = preg_replace('/[^a-z_]/', '', $column) ?? '';
        if ($safeColumn === '') {
            return false;
        }

        $stmt = $pdo->query('SELECT 1 FROM dg_departments WHERE `' . $safeColumn . '` = 1 LIMIT 1');

        return $stmt !== false && $stmt->fetchColumn() !== false;
    }

    /** @return array<string, true> */
    private static function appliedIds(PDO $pdo): array
    {
        try {
            $rows = $pdo->query('SELECT id FROM dg_migrations')->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $id) {
            $out[(string) $id] = true;
        }

        return $out;
    }

    /**
     * Führt eine SQL-Datei Statement für Statement aus (Kommentare werden entfernt).
     *
     * @throws PDOException Bei SQL-Fehlern.
     */
    private static function executeFile(PDO $pdo, string $file): void
    {
        $sql = file_get_contents($file);
        if ($sql === false || trim($sql) === '') {
            return;
        }

        if (!str_ends_with(rtrim($sql), ';')) {
            $sql = rtrim($sql) . ';';
        }
        $sql .= "\n";

        foreach (preg_split('/;\s*\n/', $sql) as $statement) {
            $statement = self::stripSqlComments(trim($statement));
            if ($statement === '') {
                continue;
            }
            // Bare SELECT/SHOW/… via exec() lässt bei mysqlnd einen unbuffered Cursor offen
            // → nächstes prepare/query scheitert mit HY000/2014 (frischer Installer / Migration 109).
            if (self::statementReturnsResultSet($statement)) {
                $stmt = $pdo->query($statement);
                if ($stmt instanceof PDOStatement) {
                    $stmt->closeCursor();
                }
                continue;
            }
            $pdo->exec($statement);
        }
    }

    /** True für Statements, die ein Ergebnis-Set liefern (nicht INSERT…SELECT). */
    private static function statementReturnsResultSet(string $sql): bool
    {
        return (bool) preg_match('/^(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|WITH)\b/i', ltrim($sql));
    }

    /** Entfernt Zeilenkommentare (-- ...) aus einem SQL-Statement. */
    private static function stripSqlComments(string $sql): string
    {
        $lines = preg_split('/\R/', $sql) ?: [];
        $kept = [];
        foreach ($lines as $line) {
            $trimmed = ltrim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--')) {
                continue;
            }
            $kept[] = $line;
        }

        return trim(implode("\n", $kept));
    }
}
