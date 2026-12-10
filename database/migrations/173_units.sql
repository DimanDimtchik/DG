-- Stammdaten-Einheiten für Artikel, Leistungen und Lager (Instanz-aktivierbar + eigene).
-- Bestand und Belege bleiben auf dem Label am Artikel/Position; Deaktivieren löscht nichts.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dg_units (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(32) NOT NULL,
    label VARCHAR(64) NOT NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 0,
    is_locked TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dg_units_code (code),
    UNIQUE KEY uq_dg_units_label (label),
    KEY idx_dg_units_active (is_active, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO dg_units (code, label, is_system, is_active, is_locked, sort_order)
VALUES
    ('stk', 'Stück', 1, 1, 1, 10),
    ('paar', 'Paar', 1, 1, 0, 20),
    ('set', 'Set', 1, 1, 0, 30),
    ('garnitur', 'Garnitur', 1, 0, 0, 40),
    ('karton', 'Karton', 1, 1, 0, 50),
    ('palette', 'Palette', 1, 1, 0, 60),
    ('rolle', 'Rolle', 1, 0, 0, 70),
    ('stunde', 'Stunde', 1, 1, 0, 80),
    ('minute', 'Minute', 1, 0, 0, 90),
    ('tag', 'Tag', 1, 1, 0, 100),
    ('manntag', 'Manntag', 1, 1, 0, 110),
    ('monat', 'Monat', 1, 0, 0, 120),
    ('jahr', 'Jahr', 1, 0, 0, 130),
    ('pauschale', 'Pauschale', 1, 1, 0, 140),
    ('kg', 'Kilogramm', 1, 1, 0, 150),
    ('tonne', 'Tonne', 1, 0, 0, 160),
    ('m', 'Meter', 1, 1, 0, 170),
    ('m2', 'Quadratmeter', 1, 1, 0, 180),
    ('m3', 'Kubikmeter', 1, 0, 0, 190),
    ('l', 'Liter', 1, 1, 0, 200),
    ('ml', 'Milliliter', 1, 0, 0, 210),
    ('einheit', 'Einheit', 1, 0, 0, 900)
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    is_system = VALUES(is_system),
    is_locked = VALUES(is_locked),
    sort_order = VALUES(sort_order);
