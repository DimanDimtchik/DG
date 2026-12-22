-- Mitarbeiter-App MAA4a: Halter, aktueller Ort, Kennzeichen und Ortshistorie am Team-Inventar.
-- Bestehende Inventarzeilen starten mit unbekanntem Ort und leerem Kennzeichen.
-- Kein geratener Lagerplatz. parent_asset_id bleibt die Team-Gliederung.
-- Kein Backfill. Keine UI. Keine API. Kein DELETE der Ortshistorie.
SET NAMES utf8mb4;

ALTER TABLE dg_team_assets
    ADD COLUMN IF NOT EXISTS license_plate VARCHAR(32) NOT NULL DEFAULT '' AFTER inventory_no,
    ADD COLUMN IF NOT EXISTS location_kind VARCHAR(16) NOT NULL DEFAULT 'unknown' AFTER license_plate,
    ADD COLUMN IF NOT EXISTS stock_place_id INT UNSIGNED NULL AFTER location_kind,
    ADD COLUMN IF NOT EXISTS location_vehicle_id INT UNSIGNED NULL AFTER stock_place_id;

ALTER TABLE dg_team_assets
    ADD INDEX IF NOT EXISTS idx_team_assets_location_kind (location_kind),
    ADD INDEX IF NOT EXISTS idx_team_assets_stock_place (stock_place_id),
    ADD INDEX IF NOT EXISTS idx_team_assets_location_vehicle (location_vehicle_id);

-- MariaDB verbietet CHECK und Fremdschlüssel auf derselben Spalte.
-- Lagerplatz nur bei warehouse und Fahrzeug nur bei vehicle setzt das Speichern in MAA4b.
ALTER TABLE dg_team_assets
    ADD CONSTRAINT IF NOT EXISTS chk_team_assets_location_kind
        CHECK (location_kind IN ('warehouse', 'vehicle', 'holder', 'unknown')),
    ADD CONSTRAINT IF NOT EXISTS chk_team_assets_license_plate
        CHECK (kind = 'vehicle' OR license_plate = '');

SET @dg_fk_exists := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'dg_team_assets'
      AND CONSTRAINT_NAME = 'fk_team_assets_stock_place'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @dg_fk_sql := IF(
    @dg_fk_exists = 0,
    'ALTER TABLE dg_team_assets ADD CONSTRAINT fk_team_assets_stock_place FOREIGN KEY (stock_place_id) REFERENCES dg_stock_places (id) ON DELETE SET NULL',
    'DO 0'
);
PREPARE dg_fk_stmt FROM @dg_fk_sql;
EXECUTE dg_fk_stmt;
DEALLOCATE PREPARE dg_fk_stmt;

SET @dg_fk_exists := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'dg_team_assets'
      AND CONSTRAINT_NAME = 'fk_team_assets_location_vehicle'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @dg_fk_sql := IF(
    @dg_fk_exists = 0,
    'ALTER TABLE dg_team_assets ADD CONSTRAINT fk_team_assets_location_vehicle FOREIGN KEY (location_vehicle_id) REFERENCES dg_team_assets (id) ON DELETE RESTRICT',
    'DO 0'
);
PREPARE dg_fk_stmt FROM @dg_fk_sql;
EXECUTE dg_fk_stmt;
DEALLOCATE PREPARE dg_fk_stmt;

CREATE TABLE IF NOT EXISTS dg_team_asset_holders (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    team_asset_id INT UNSIGNED NOT NULL,
    contact_id INT UNSIGNED NOT NULL,
    held_from DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    held_until DATETIME NULL,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_team_asset_holders_asset (team_asset_id, held_until),
    KEY idx_team_asset_holders_contact (contact_id, held_until),
    CONSTRAINT fk_team_asset_holders_asset
        FOREIGN KEY (team_asset_id) REFERENCES dg_team_assets (id) ON DELETE RESTRICT,
    CONSTRAINT fk_team_asset_holders_contact
        FOREIGN KEY (contact_id) REFERENCES dg_contacts (id) ON DELETE RESTRICT,
    CONSTRAINT fk_team_asset_holders_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dg_team_asset_location_events (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    team_asset_id INT UNSIGNED NOT NULL,
    prev_location_kind VARCHAR(16) NOT NULL,
    prev_stock_place_id INT UNSIGNED NULL,
    prev_location_vehicle_id INT UNSIGNED NULL,
    location_kind VARCHAR(16) NOT NULL,
    stock_place_id INT UNSIGNED NULL,
    location_vehicle_id INT UNSIGNED NULL,
    contact_id INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    note VARCHAR(1000) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY idx_team_asset_location_events_asset (team_asset_id, created_at),
    CONSTRAINT chk_team_asset_location_events_prev_kind
        CHECK (prev_location_kind IN ('warehouse', 'vehicle', 'holder', 'unknown')),
    CONSTRAINT chk_team_asset_location_events_kind
        CHECK (location_kind IN ('warehouse', 'vehicle', 'holder', 'unknown')),
    CONSTRAINT fk_team_asset_location_events_asset
        FOREIGN KEY (team_asset_id) REFERENCES dg_team_assets (id) ON DELETE RESTRICT,
    CONSTRAINT fk_team_asset_location_events_prev_place
        FOREIGN KEY (prev_stock_place_id) REFERENCES dg_stock_places (id) ON DELETE SET NULL,
    CONSTRAINT fk_team_asset_location_events_place
        FOREIGN KEY (stock_place_id) REFERENCES dg_stock_places (id) ON DELETE SET NULL,
    CONSTRAINT fk_team_asset_location_events_prev_vehicle
        FOREIGN KEY (prev_location_vehicle_id) REFERENCES dg_team_assets (id) ON DELETE SET NULL,
    CONSTRAINT fk_team_asset_location_events_vehicle
        FOREIGN KEY (location_vehicle_id) REFERENCES dg_team_assets (id) ON DELETE SET NULL,
    CONSTRAINT fk_team_asset_location_events_contact
        FOREIGN KEY (contact_id) REFERENCES dg_contacts (id) ON DELETE SET NULL,
    CONSTRAINT fk_team_asset_location_events_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
