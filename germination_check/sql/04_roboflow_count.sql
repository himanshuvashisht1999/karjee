-- =====================================================================
-- 04_roboflow_count.sql
-- Roboflow counting for Germination Check.
--  * warped_path:   the straightened tray image (one cavity = one grid cell). This exact image is what the model
--                   sees, and with cell_map it is the training data (exported as a labelled dataset).
--  * count_method:  GREEN (colour rule in the browser) or MODEL (Roboflow).
--  * model_ref:     the Roboflow model + version that counted it, e.g. "tray-cavities/3".
--  * unsure_cells:  cavities the model was not sure about, all checked by the admin before saving.
--
-- DATABASE: karjeefarm. Run BEFORE the new code. Safe to run more than once (MariaDB ADD COLUMN IF NOT EXISTS).
-- Only the module's own table krf_germination_session_tray is changed.
-- =====================================================================

USE karjeefarm;

ALTER TABLE krf_germination_session_tray
    ADD COLUMN IF NOT EXISTS warped_path  VARCHAR(255) DEFAULT NULL AFTER photo_path,
    ADD COLUMN IF NOT EXISTS count_method VARCHAR(10)  DEFAULT NULL AFTER source,
    ADD COLUMN IF NOT EXISTS model_ref    VARCHAR(100) DEFAULT NULL AFTER count_method,
    ADD COLUMN IF NOT EXISTS unsure_cells INT(11)      DEFAULT NULL AFTER model_ref;

SHOW COLUMNS FROM krf_germination_session_tray WHERE Field IN ('warped_path', 'count_method', 'model_ref', 'unsure_cells');
