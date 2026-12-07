-- =====================================================================
-- 004  ESI company share = 3.25 % of Basic (the rate salary has always used)
-- Database : hrmplus   (same name on local and live)
-- Safe to run more than once. Picks rows by condition, never by id.
--
-- Problem : the deduction master (and every employee's copy of it) said the
--           company ESI share is 3.27 % of GROSS, but the salary calculation
--           always used a fixed 3.25 % of BASIC in the code. From now on the
--           salary uses each employee's own rates from
--           hrm_EmployeeDeductionsComponents, so the stored rate must match
--           what was really used, otherwise company ESI would change.
--           (User's choice 2026-12-06: keep ESI on Basic.)
-- Fix     : company ESI 3.27 % of Gross -> 3.25 % of Basic in
--             hrm_PayrollDeductionsMaster        (default for new employees)
--             hrm_EmployeeDeductionsComponents   (each employee's own rate)
--           Only rows that still have exactly 3.27 / Gross are touched.
--           Employee share (0.75 % of Basic) is not changed.
--
-- HOW TO RUN (MySQL Workbench / phpMyAdmin / mysql client):
--   The file selects hrmplus itself (USE hrmplus). In Workbench click in the editor
--   WITHOUT selecting any text and press Ctrl+Shift+Enter (Execute all).
--   1. Run the whole file as it is. It shows BEFORE / AFTER and then
--      ROLLS BACK (nothing saved).
--   2. If it looks right, change the last line ROLLBACK; to COMMIT; and run again.
--   Deploy the code change (payroll files of 2026-12-06) at the same time.
-- =====================================================================

USE hrmplus;

SET @old_safe_updates_004 = @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- ---------- BEFORE ----------
SELECT 'BEFORE master' AS step, companyid, DeductionId, DeductionName,
       EmployerDeductionValue, EmployerDeductionBase
FROM hrm_PayrollDeductionsMaster
WHERE DeductionId = 3;

SELECT 'BEFORE employees' AS step, EmployerDeductionValue, EmployerDeductionBase,
       IF(tedit IS NULL OR tedit = '', 'ON', 'OFF') AS esi_switch, COUNT(*) AS employees
FROM hrm_EmployeeDeductionsComponents
WHERE DeductionId = 3
GROUP BY EmployerDeductionValue, EmployerDeductionBase, esi_switch;

START TRANSACTION;

UPDATE hrm_PayrollDeductionsMaster
SET EmployerDeductionValue = 3.25, EmployerDeductionBase = 'Basic'
WHERE DeductionId = 3
  AND EmployerDeductionValue = 3.27
  AND EmployerDeductionBase = 'Gross';

UPDATE hrm_EmployeeDeductionsComponents
SET EmployerDeductionValue = 3.25, EmployerDeductionBase = 'Basic'
WHERE DeductionId = 3
  AND EmployerDeductionValue = 3.27
  AND EmployerDeductionBase = 'Gross';

-- ---------- AFTER ----------
SELECT 'AFTER master' AS step, companyid, DeductionId, DeductionName,
       EmployerDeductionValue, EmployerDeductionBase
FROM hrm_PayrollDeductionsMaster
WHERE DeductionId = 3;

SELECT 'AFTER employees' AS step, EmployerDeductionValue, EmployerDeductionBase,
       IF(tedit IS NULL OR tedit = '', 'ON', 'OFF') AS esi_switch, COUNT(*) AS employees
FROM hrm_EmployeeDeductionsComponents
WHERE DeductionId = 3
GROUP BY EmployerDeductionValue, EmployerDeductionBase, esi_switch;

-- Change to COMMIT; after checking the preview
ROLLBACK;

SET SQL_SAFE_UPDATES = @old_safe_updates_004;
