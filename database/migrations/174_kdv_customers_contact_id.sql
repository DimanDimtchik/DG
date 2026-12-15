-- KB2: KDV-Kunde ↔ CRM-Kontakt (Betreiber-Akte). Kein zweites Adressbuch.
SET NAMES utf8mb4;

ALTER TABLE dg_kdv_customers
    ADD COLUMN contact_id INT UNSIGNED NULL DEFAULT NULL
        COMMENT 'FK dg_contacts — CRM-Kontakt der Betreiber-Instanz'
        AFTER contact_phone,
    ADD KEY idx_kdv_customers_contact (contact_id),
    ADD CONSTRAINT fk_kdv_customers_contact
        FOREIGN KEY (contact_id) REFERENCES dg_contacts (id) ON DELETE SET NULL;
