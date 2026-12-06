-- 18: unique grafting tray numbers (krf_grafting stickers).
-- New stickers get GN + 6 digits (GN000001, GN000002, ...) from this counter. The counter row is locked while a save runs,
-- so two people saving at the same time never get the same number; each number is also checked against
-- krf_polyhouse_plant_details and krf_graft_done_tray (uq_gdt_barcode) before use. Old stickers keep their numbers.
-- Safe to run again.
USE karjeefarm;

CREATE TABLE IF NOT EXISTS krf_graft_barcode_seq (
    prefix     VARCHAR(10) NOT NULL PRIMARY KEY,
    last_no    INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO krf_graft_barcode_seq (prefix, last_no) VALUES ('GN', 0);

SELECT * FROM krf_graft_barcode_seq;
