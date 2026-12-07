-- =====================================================================
-- 27_fix_location_names.sql   (TWO STEPS, no query uses both databases)
-- On LIVE the Grafting pages showed location ids (LOC6905e0fd5ab05 ...) instead of names, and "Vehicle needed" failed
-- with "Location not found in the location master" (2026-12-07). The code is fixed (functions/graft_functions.php +
-- functions/graft_poly.php: exact table name hrm_AttendanceLocationMaster, live MySQL is case-sensitive).
--
-- This repairs ready to sale stock rows saved by Receive from Grafting while the bug was live: their
-- krf_readytosale_stocks.locationname holds the location id. Only rows whose remarks start with
-- 'Received from grafting:' and whose locationname = locationid. Safe to run more than once. No fixed ids.
--
-- STEP 1: open the HRM database (hrmplus) and run the SELECT below. It only READS the location master and gives one
--         UPDATE line per location.
-- STEP 2: copy all the lines of the result, open the karjeefarm database and run them (Execute all).
--         Each line shows how many rows it changed (0 = nothing to repair for that location).
-- =====================================================================

-- STEP 1 (database: hrmplus)
SELECT CONCAT(
    'UPDATE krf_readytosale_stocks SET locationname = ', QUOTE(LocationName),
    ' WHERE locationid = ', QUOTE(LocationId),
    ' AND locationname = locationid AND remarks LIKE ''Received from grafting:%'';'
) AS run_these_lines_in_karjeefarm
FROM hrm_AttendanceLocationMaster
WHERE IFNULL(TRIM(LocationName), '') <> '';

-- After STEP 2, check in karjeefarm (must show 0):
-- SELECT COUNT(*) FROM krf_readytosale_stocks WHERE remarks LIKE 'Received from grafting:%' AND locationname = locationid;
