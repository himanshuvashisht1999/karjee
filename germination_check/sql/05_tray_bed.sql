-- =====================================================================
-- 05_tray_bed.sql
-- Germination Check: the 10% rule is per bed. Every bed (polyhouse + bed) that holds trays of the order needs at least
-- 10% of its trays scanned (minimum 1); trays not yet in a bed form a "No bed" group with the same rule.
-- A check can be finished only when every bed is done.
-- Each scanned tray keeps the bed it was in when it was scanned (trays can move later).
--
-- DATABASE: karjeefarm. Run BEFORE the new code. Safe to run more than once (MariaDB ADD COLUMN IF NOT EXISTS).
-- Only the module's own table krf_germination_session_tray is changed.
-- =====================================================================

USE karjeefarm;

ALTER TABLE krf_germination_session_tray
    ADD COLUMN IF NOT EXISTS polyhouseid INT(11)     DEFAULT NULL AFTER trayid,
    ADD COLUMN IF NOT EXISTS bed_no      VARCHAR(50) DEFAULT NULL AFTER polyhouseid;

-- Trays scanned before this change: take their bed from the sowing record (only rows still empty)
UPDATE krf_germination_session_tray t
JOIN krf_polyhouse_sowingplant_details d ON d.sowingplantid = t.sowingplantid
SET t.polyhouseid = NULLIF(d.polyhouseid, 0), t.bed_no = NULLIF(d.bed_no, '')
WHERE t.polyhouseid IS NULL AND t.bed_no IS NULL AND t.sowingplantid IS NOT NULL;

SHOW COLUMNS FROM krf_germination_session_tray WHERE Field IN ('polyhouseid', 'bed_no');
SELECT COUNT(*) AS trays_with_bed FROM krf_germination_session_tray WHERE bed_no IS NOT NULL;
