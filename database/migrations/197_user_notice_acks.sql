-- VA2: Lesestand der Vorankündigung je Benutzerkonto.
-- Eine Zeile gilt für ein Konto und eine Kennung. Erneutes Bestätigen ändert nichts.
-- Löschen des Kontos löscht den Lesestand. Die Texte bleiben in locales/.
-- Kein Backfill. Keine Seite. Keine Bestätigung in der Oberfläche.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dg_user_notice_acks (
    user_id INT UNSIGNED NOT NULL,
    notice_id VARCHAR(128) NOT NULL,
    acked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, notice_id),
    KEY idx_user_notice_acks_notice (notice_id),
    CONSTRAINT fk_user_notice_acks_user
        FOREIGN KEY (user_id) REFERENCES dg_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
