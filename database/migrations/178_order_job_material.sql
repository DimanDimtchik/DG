-- Auftragsbearbeitung AB12: Material am Bearbeitungskopf.
-- EK wird beim Speichern festgehalten. Kein zweiter Bestand. Kein Lagerabgang.
-- Kein Backfill.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dg_order_job_material (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id INT UNSIGNED NOT NULL,
    article_id INT UNSIGNED NOT NULL,
    quantity DECIMAL(12, 3) NOT NULL,
    unit_cost DECIMAL(12, 4) NULL,
    source ENUM('stock', 'manual') NOT NULL DEFAULT 'manual',
    stock_movement_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_order_job_material_job (job_id, id),
    KEY idx_order_job_material_article (article_id),
    KEY idx_order_job_material_movement (stock_movement_id),
    CONSTRAINT fk_order_job_material_job
        FOREIGN KEY (job_id) REFERENCES dg_order_jobs (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_material_article
        FOREIGN KEY (article_id) REFERENCES dg_calendar_articles (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_job_material_movement
        FOREIGN KEY (stock_movement_id) REFERENCES dg_stock_movements (id) ON DELETE SET NULL,
    CONSTRAINT fk_order_job_material_created_by
        FOREIGN KEY (created_by) REFERENCES dg_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
