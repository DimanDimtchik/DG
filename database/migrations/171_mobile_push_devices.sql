-- M1d: Push-Geräte für Mobile Kunden-App (FCM-Token o. Ä. pro Konto)

CREATE TABLE IF NOT EXISTS dg_mobile_push_devices (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    subject_type ENUM('customer', 'staff') NOT NULL DEFAULT 'customer',
    subject_id INT UNSIGNED NOT NULL,
    contact_id INT UNSIGNED NOT NULL,
    app_id VARCHAR(32) NOT NULL DEFAULT 'kalender',
    platform VARCHAR(16) NOT NULL,
    device_token VARCHAR(512) NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_seen_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mobile_push_token (device_token),
    KEY idx_mobile_push_subject (subject_type, subject_id),
    KEY idx_mobile_push_contact (contact_id),
    KEY idx_mobile_push_app (app_id, enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
