-- =====================================================================
-- 32_grafting_units.sql   (user, 2026-12-10)
-- Grafting units in Polyhouse Master = ONLY these three (project 17):
--     Grafting Unit Karjee        (location Karjee, already there)
--     Grafting Unit Sargawan      (location SARGWAN)
--     Grafting Unit Chandni Chowk (NEW location "Chandni Chowk", short name KCC)
-- The two new units get the same racks / levels / tray capacity as Grafting Unit Karjee (edit later in Polyhouse Master).
-- Any OTHER active grafting unit of project 17 is set Inactive (not deleted; set status back to 'Active' to undo).
-- No fixed ids. Safe to run more than once.
-- DATABASES: hrmplus (location master) and karjeefarm. Table names written with the exact live spelling.
-- =====================================================================
SET @pid := 17;

-- 1. location "Chandni Chowk" (company ids copied from the Karjee location)
INSERT INTO hrmplus.hrm_AttendanceLocationMaster (LocationId, CompanyID, SubCompanyID, ProjectID, shortname, LocationName, LocationAddress, OfficeLat, OfficeLng, Comments)
SELECT CONCAT('LOC', LOWER(HEX(UNIX_TIMESTAMP())), SUBSTRING(MD5(RAND()), 1, 5)), k.CompanyID, k.SubCompanyID, k.ProjectID, 'KCC', 'Chandni Chowk', 'Chandni Chowk', NULL, NULL, 'Grafting unit location'
FROM hrmplus.hrm_AttendanceLocationMaster k
WHERE k.ProjectID = @pid AND k.LocationName = 'Karjee' AND (k.tedit IS NULL OR k.tedit = '')
  AND NOT EXISTS (SELECT 1 FROM hrmplus.hrm_AttendanceLocationMaster x WHERE x.ProjectID = @pid AND x.LocationName = 'Chandni Chowk')
LIMIT 1;

SET @loc_sarg := (SELECT LocationId FROM hrmplus.hrm_AttendanceLocationMaster WHERE ProjectID = @pid AND LocationName = 'SARGWAN' LIMIT 1);
SET @loc_cc   := (SELECT LocationId FROM hrmplus.hrm_AttendanceLocationMaster WHERE ProjectID = @pid AND LocationName = 'Chandni Chowk' LIMIT 1);
SELECT @loc_sarg AS sargwan_location, @loc_cc AS chandni_chowk_location;   -- both must be filled

-- 2. the two new grafting units, racks copied from Grafting Unit Karjee
INSERT INTO karjeefarm.krf_polyhouse_master (projectid, locationid, polyhousename, physicallocation, type, beddetails, structure_type, status, description, created_by)
SELECT k.projectid, n.loc, n.name, '', 'GraftingUnit', k.beddetails, 'GraftingUnit', 'Active', '', 'sql 32'
FROM karjeefarm.krf_polyhouse_master k
JOIN (SELECT 'Grafting Unit Sargawan' name, @loc_sarg loc UNION ALL SELECT 'Grafting Unit Chandni Chowk', @loc_cc) n ON n.loc IS NOT NULL
WHERE k.projectid = @pid AND k.structure_type = 'GraftingUnit' AND k.polyhousename = 'Grafting Unit Karjee' AND (k.tedit IS NULL OR k.tedit = '')
  AND NOT EXISTS (SELECT 1 FROM karjeefarm.krf_polyhouse_master x WHERE x.projectid = @pid AND x.structure_type = 'GraftingUnit' AND x.polyhousename = n.name AND (x.tedit IS NULL OR x.tedit = ''))
  AND k.polyhouseid = (SELECT MIN(y.polyhouseid) FROM karjeefarm.krf_polyhouse_master y WHERE y.projectid = @pid AND y.structure_type = 'GraftingUnit' AND y.polyhousename = 'Grafting Unit Karjee');

-- 3. only these three stay active
UPDATE karjeefarm.krf_polyhouse_master SET status = 'Inactive', updated_at = NOW()
WHERE projectid = @pid AND structure_type = 'GraftingUnit' AND status = 'Active'
  AND polyhousename NOT IN ('Grafting Unit Karjee', 'Grafting Unit Sargawan', 'Grafting Unit Chandni Chowk');

-- Check: exactly 3 active grafting units
SELECT polyhouseid, polyhousename, locationid, status, JSON_LENGTH(beddetails) AS racks
FROM karjeefarm.krf_polyhouse_master WHERE projectid = @pid AND structure_type = 'GraftingUnit' ORDER BY status, polyhousename;
