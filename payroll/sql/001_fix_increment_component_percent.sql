-- =====================================================================
-- 001  Fix earning-component percentages broken by the old increment save
-- Database : hrmplus   (same name on local and live)
-- Safe to run more than once. Picks rows by condition, never by id.
--
-- Problem : the increment save wrote RUPEE amounts into 'Percentage' rows of
--           hrm_EmployeeEarningComponents (e.g. Basic 11000 -> "11000% of Gross").
--           The Salary page then showed Basic = Gross x 11000% (e.g. 12,10,000).
--           Payroll itself reads hrm_EmployeeSalary, which is correct - this only
--           repairs the % so the Salary page (and a re-save from it) is right again.
-- Fix     : recompute the % from the employee's current salary row:
--             Basic % = BasicSalary / GrossSalary x 100
--             HRA %   = HRA / BasicSalary x 100
--           Only rows whose % is impossible (> 100) are touched.
--
-- HOW TO RUN (MySQL Workbench / phpMyAdmin / mysql client):
--   The file selects hrmplus itself (USE hrmplus). In Workbench click in the editor
--   WITHOUT selecting any text and press Ctrl+Shift+Enter (Execute all), otherwise
--   only the selected lines run.
--   1. Run the whole file as it is. It shows the rows it would fix and then
--      ROLLS BACK (nothing saved). Check the "after" preview.
--   2. If it looks right, change the last line ROLLBACK; to COMMIT; and run again.
--   Undo: rows are copied to hrm_EmployeeEarningComponents_bak_001 first (see bottom).
-- =====================================================================

-- Select the database (otherwise MySQL Workbench gives "Error 1046: No database selected")
USE hrmplus;

-- Workbench "safe update" mode blocks UPDATE ... JOIN (Error 1175). Turn it off for this run only.
SET @old_safe_updates_001 = @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- Backup table (kept after the fix, for undo)
CREATE TABLE IF NOT EXISTS hrm_EmployeeEarningComponents_bak_001 LIKE hrm_EmployeeEarningComponents;

-- Each employee's current salary row (latest active one)
DROP TEMPORARY TABLE IF EXISTS tmp_cur_salary_001;
CREATE TEMPORARY TABLE tmp_cur_salary_001 AS
SELECT s.EmployeeID, s.projectid, s.GrossSalary, s.BasicSalary, s.HRA
FROM hrm_EmployeeSalary s
JOIN (
    SELECT EmployeeID, MAX(SalaryID) AS SalaryID
    FROM hrm_EmployeeSalary
    WHERE validtilldate IS NULL OR validtilldate = '0000-00-00'
    GROUP BY EmployeeID
) cur ON cur.SalaryID = s.SalaryID;

-- ---------- BEFORE: rows that will be fixed ----------
SELECT 'BEFORE' AS step, c.EmployeeId, c.ComponentName, c.EmployeeEarningValue AS wrong_percent,
       s.GrossSalary, s.BasicSalary, s.HRA,
       CASE c.ComponentId
            WHEN 1 THEN ROUND(s.BasicSalary / s.GrossSalary * 100, 2)
            WHEN 2 THEN IF(s.BasicSalary > 0, ROUND(s.HRA / s.BasicSalary * 100, 2), 0)
       END AS correct_percent
FROM hrm_EmployeeEarningComponents c
JOIN tmp_cur_salary_001 s ON s.EmployeeID = c.EmployeeId AND s.projectid = c.projectid
WHERE c.EmployeeEarningType = 'Percentage'
  AND c.ComponentId IN (1, 2)
  AND c.EmployeeEarningValue > 100
  AND (c.ComponentId <> 1 OR s.GrossSalary > 0);

START TRANSACTION;

-- backup the rows (only once per row)
INSERT INTO hrm_EmployeeEarningComponents_bak_001
SELECT c.* FROM hrm_EmployeeEarningComponents c
JOIN tmp_cur_salary_001 s ON s.EmployeeID = c.EmployeeId AND s.projectid = c.projectid
WHERE c.EmployeeEarningType = 'Percentage'
  AND c.ComponentId IN (1, 2)
  AND c.EmployeeEarningValue > 100
  AND (c.ComponentId <> 1 OR s.GrossSalary > 0)
  AND NOT EXISTS (SELECT 1 FROM hrm_EmployeeEarningComponents_bak_001 b WHERE b.id = c.id);

-- Basic Pay %
UPDATE hrm_EmployeeEarningComponents c
JOIN tmp_cur_salary_001 s ON s.EmployeeID = c.EmployeeId AND s.projectid = c.projectid
SET c.EmployeeEarningValue = ROUND(s.BasicSalary / s.GrossSalary * 100, 2),
    c.updated_at = NOW()
WHERE c.EmployeeEarningType = 'Percentage'
  AND c.ComponentId = 1
  AND c.EmployeeEarningValue > 100
  AND s.GrossSalary > 0;

-- HRA % (of Basic)
UPDATE hrm_EmployeeEarningComponents c
JOIN tmp_cur_salary_001 s ON s.EmployeeID = c.EmployeeId AND s.projectid = c.projectid
SET c.EmployeeEarningValue = IF(s.BasicSalary > 0, ROUND(s.HRA / s.BasicSalary * 100, 2), 0),
    c.updated_at = NOW()
WHERE c.EmployeeEarningType = 'Percentage'
  AND c.ComponentId = 2
  AND c.EmployeeEarningValue > 100;

-- ---------- AFTER: check ----------
SELECT 'AFTER' AS step, c.EmployeeId, c.ComponentName, c.EmployeeEarningValue AS percent_now
FROM hrm_EmployeeEarningComponents c
WHERE c.id IN (SELECT id FROM hrm_EmployeeEarningComponents_bak_001);

SELECT 'STILL WRONG (should be 0)' AS step, COUNT(*) AS cnt
FROM hrm_EmployeeEarningComponents
WHERE EmployeeEarningType = 'Percentage' AND ComponentId IN (1, 2) AND EmployeeEarningValue > 100;

-- >>> Change ROLLBACK to COMMIT after checking the preview above <<<
ROLLBACK;

SET SQL_SAFE_UPDATES = @old_safe_updates_001;
DROP TEMPORARY TABLE IF EXISTS tmp_cur_salary_001;

-- ---------- UNDO (only if needed, after a COMMIT) ----------
-- UPDATE hrm_EmployeeEarningComponents c
-- JOIN hrm_EmployeeEarningComponents_bak_001 b ON b.id = c.id
-- SET c.EmployeeEarningValue = b.EmployeeEarningValue, c.updated_at = b.updated_at;
