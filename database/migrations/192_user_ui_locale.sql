-- ML2: Oberflächensprache je Benutzer. Leer = noch keine eigene Wahl.
-- Speichern über Widget, Login und Profil folgt in ML3.
SET NAMES utf8mb4;

ALTER TABLE dg_users
    ADD COLUMN IF NOT EXISTS ui_locale VARCHAR(8) NULL DEFAULT NULL AFTER role;
