-- =====================================================================
-- 03_camera_count.sql
-- Camera counting for Germination Check.
--  * krf_germination_tray_layout: rows x columns of each tray type (krf_tray_master), so the photo can be split
--    into cavities. Filled from the page ("Tray layout" button); the code has a starting guess per cavity count.
--  * krf_germination_session_tray: keeps the cavity map of a camera count (one character per cavity, row by row,
--    1 = germinated, 0 = failed): auto_cell_map = what the camera saw, cell_map = after the admin's taps.
--    Kept for checking and for training a better model later.
--
-- DATABASE: karjeefarm. Run BEFORE the new code. Safe to run more than once (MariaDB ADD COLUMN IF NOT EXISTS).
-- No existing table other than the module's own krf_germination_session_tray is changed.
-- =====================================================================

USE karjeefarm;

CREATE TABLE IF NOT EXISTS krf_germination_tray_layout (
    trayid      INT(11) NOT NULL,          -- krf_tray_master.tray_id
    tray_rows   INT(11) NOT NULL,
    tray_cols   INT(11) NOT NULL,
    updated_by  VARCHAR(150) DEFAULT NULL,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (trayid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE krf_germination_session_tray
    ADD COLUMN IF NOT EXISTS cell_rows     INT(11) DEFAULT NULL AFTER auto_germinated,
    ADD COLUMN IF NOT EXISTS cell_cols     INT(11) DEFAULT NULL AFTER cell_rows,
    ADD COLUMN IF NOT EXISTS auto_cell_map VARCHAR(1100) DEFAULT NULL AFTER cell_cols,
    ADD COLUMN IF NOT EXISTS cell_map      VARCHAR(1100) DEFAULT NULL AFTER auto_cell_map;

SHOW COLUMNS FROM krf_germination_session_tray LIKE '%cell%';
SELECT COUNT(*) AS layouts_saved FROM krf_germination_tray_layout;
