-- AP9f: Inventurzeilen je Charge/Serie (lot_id=0 = ohne Charge)
SET NAMES utf8mb4;

ALTER TABLE dg_stock_inventory_lines
    ADD COLUMN lot_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER article_id;

ALTER TABLE dg_stock_inventory_lines
    DROP INDEX uq_stock_inv_line,
    ADD UNIQUE KEY uq_stock_inv_line_lot (inventory_id, article_id, lot_id),
    ADD KEY idx_stock_inv_line_lot (lot_id);
