-- =====================================================================
-- DELETE NOVEMBER 2026 SALARY
-- Company 19 / Sub company 12 / Project 17
-- Databases used: hrmplus (salary) and krf_accounting (payment books)
--
-- What this removes for November 2026:
--   * saved salary rows                 hrm_EmployeeCalculatedSalary
--   * deduction / EPF / ESIC rows       hrm_EmployeeDeductionsTransactions,
--                                       hrm_EmployeeEPFTransactions,
--                                       hrm_EmployeeESICTransactions
--   * advance cut from salary           hrm_EmployeeAdvanceSummary (PaymentType = AdjustSalary)
--   * arrears marked "Processed"        go back to "Approved"
--   * payment books made from this salary (tbl_maintransaction + breakdown)
--     are VOIDED the same way the app does it (tedit is set). Not hard deleted.
--
-- What it does NOT touch:
--   * an employee whose payment book is already approved or paid.
--     That employee's November salary stays as it is.
--   * saved attendance (hrm_EmployeeCalculateAttendance), so late-deduction
--     waivers stay. Step 4 (optional) removes it too.
--
-- How to run: one step at a time, in phpMyAdmin (SQL tab) or the mysql client.
-- Steps 1 and 2 change nothing. Step 3 does the delete.
-- If the arrear table name gives "doesn't exist", use hrm_EmployeeArrear instead.
-- =====================================================================


-- =====================================================================
-- STEP 1: make a copy of everything that will change (run once)
-- If it says "table already exists", the copy was made before. Do not drop it.
-- =====================================================================

CREATE TABLE hrmplus.bak_sal_2026_11_salary AS
SELECT * FROM hrmplus.hrm_EmployeeCalculatedSalary
WHERE CompanyID = 19 AND SubCompanyID = 12 AND ProjectID = 17
  AND SalaryYear = 2026 AND SalaryMonth = 11;

CREATE TABLE hrmplus.bak_sal_2026_11_deduction AS
SELECT * FROM hrmplus.hrm_EmployeeDeductionsTransactions
WHERE companyid = 19 AND subcompanyid = 12 AND projectid = 17
  AND SalaryYear = 2026 AND SalaryMonth = 11;

CREATE TABLE hrmplus.bak_sal_2026_11_epf AS
SELECT * FROM hrmplus.hrm_EmployeeEPFTransactions
WHERE companyid = 19 AND subcompanyid = 12 AND projectid = 17
  AND SalaryYear = 2026 AND SalaryMonth = 11;

CREATE TABLE hrmplus.bak_sal_2026_11_esic AS
SELECT * FROM hrmplus.hrm_EmployeeESICTransactions
WHERE companyid = 19 AND subcompanyid = 12 AND projectid = 17
  AND SalaryYear = 2026 AND SalaryMonth = 11;

CREATE TABLE hrmplus.bak_sal_2026_11_advance AS
SELECT a.* FROM hrmplus.hrm_EmployeeAdvanceSummary a
WHERE a.PaymentType = 'AdjustSalary'
  AND a.SalaryID IN (SELECT SalaryID FROM hrmplus.bak_sal_2026_11_salary);

CREATE TABLE hrmplus.bak_sal_2026_11_arrear AS
SELECT r.* FROM hrmplus.hrm_employeearrear r
WHERE r.Status = 'Processed'
  AND r.SalaryID IN (SELECT SalaryID FROM hrmplus.bak_sal_2026_11_salary);

-- Work list: one line per salary row.
-- keep_row = 1 means the payment book is already approved or paid, so leave it.
CREATE TABLE hrmplus.bak_sal_2026_11_list AS
SELECT s.SalaryID,
       s.EmployeeID,
       IFNULL(s.requestno, '') AS requestno,
       CASE WHEN IFNULL(s.requestno, '') <> '' AND EXISTS (
                SELECT 1 FROM krf_accounting.tbl_maintransaction m
                WHERE m.reference_no = s.requestno
                  AND (m.tedit IS NULL OR m.tedit = '')
                  AND (   IFNULL(m.transaction_date, '') <> ''
                       OR IFNULL(m.transferedby, '') <> ''
                       OR IFNULL(m.transfered_amount + 0, 0) <> 0
                       OR IFNULL(m.approvedby, '') <> '')
            ) THEN 1 ELSE 0 END AS keep_row
FROM hrmplus.bak_sal_2026_11_salary s;


-- =====================================================================
-- STEP 2: check what will happen (changes nothing)
-- =====================================================================

-- keep_row 0 = will be deleted, keep_row 1 = payment approved/paid, will be kept
SELECT keep_row,
       COUNT(*)              AS salary_rows,
       SUM(requestno <> '')  AS with_payment_book
FROM hrmplus.bak_sal_2026_11_list
GROUP BY keep_row;

-- Employees that will be KEPT (payment already approved or paid)
SELECT l.EmployeeID, l.requestno, m.payto, m.book_amount,
       m.approvedby, m.transaction_date, m.transfered_amount
FROM hrmplus.bak_sal_2026_11_list l
JOIN krf_accounting.tbl_maintransaction m ON m.reference_no = l.requestno
WHERE l.keep_row = 1;

-- Payment books that will be VOIDED
SELECT l.EmployeeID, l.requestno, m.payto, m.book_amount, m.bookdate
FROM hrmplus.bak_sal_2026_11_list l
JOIN krf_accounting.tbl_maintransaction m ON m.reference_no = l.requestno
WHERE l.keep_row = 0 AND l.requestno <> ''
  AND (m.tedit IS NULL OR m.tedit = '');

-- Row counts in the copies
SELECT 'salary'    AS what, COUNT(*) AS n FROM hrmplus.bak_sal_2026_11_salary
UNION ALL SELECT 'deduction', COUNT(*) FROM hrmplus.bak_sal_2026_11_deduction
UNION ALL SELECT 'epf',       COUNT(*) FROM hrmplus.bak_sal_2026_11_epf
UNION ALL SELECT 'esic',      COUNT(*) FROM hrmplus.bak_sal_2026_11_esic
UNION ALL SELECT 'advance',   COUNT(*) FROM hrmplus.bak_sal_2026_11_advance
UNION ALL SELECT 'arrear',    COUNT(*) FROM hrmplus.bak_sal_2026_11_arrear;


-- =====================================================================
-- STEP 3: delete (all together, inside one transaction)
-- =====================================================================

START TRANSACTION;

DELETE d FROM hrmplus.hrm_EmployeeDeductionsTransactions d
JOIN hrmplus.bak_sal_2026_11_list l ON l.EmployeeID = d.EmployeeId AND l.keep_row = 0
WHERE d.companyid = 19 AND d.subcompanyid = 12 AND d.projectid = 17
  AND d.SalaryYear = 2026 AND d.SalaryMonth = 11;

DELETE e FROM hrmplus.hrm_EmployeeEPFTransactions e
JOIN hrmplus.bak_sal_2026_11_list l ON l.EmployeeID = e.EmployeeId AND l.keep_row = 0
WHERE e.companyid = 19 AND e.subcompanyid = 12 AND e.projectid = 17
  AND e.SalaryYear = 2026 AND e.SalaryMonth = 11;

DELETE e FROM hrmplus.hrm_EmployeeESICTransactions e
JOIN hrmplus.bak_sal_2026_11_list l ON l.EmployeeID = e.EmployeeId AND l.keep_row = 0
WHERE e.companyid = 19 AND e.subcompanyid = 12 AND e.projectid = 17
  AND e.SalaryYear = 2026 AND e.SalaryMonth = 11;

DELETE a FROM hrmplus.hrm_EmployeeAdvanceSummary a
JOIN hrmplus.bak_sal_2026_11_list l ON l.SalaryID = a.SalaryID AND l.keep_row = 0
WHERE a.PaymentType = 'AdjustSalary';

UPDATE hrmplus.hrm_employeearrear r
JOIN hrmplus.bak_sal_2026_11_list l ON l.SalaryID = r.SalaryID AND l.keep_row = 0
SET r.Status = 'Approved', r.SalaryID = NULL
WHERE r.Status = 'Processed';

UPDATE krf_accounting.tbl_maintransaction_breakdown b
JOIN hrmplus.bak_sal_2026_11_list l
  ON l.requestno = b.reference_no AND l.keep_row = 0 AND l.requestno <> ''
SET b.tedit = NOW(),
    b.tedit_remark = CONCAT(IFNULL(b.tedit_remark, ''), ' [Voided: November 2026 salary deleted]')
WHERE (b.tedit IS NULL OR b.tedit = '');

UPDATE krf_accounting.tbl_maintransaction m
JOIN hrmplus.bak_sal_2026_11_list l
  ON l.requestno = m.reference_no AND l.keep_row = 0 AND l.requestno <> ''
SET m.tedit = NOW(),
    m.tedit_remark = CONCAT(IFNULL(m.tedit_remark, ''), ' [Voided: November 2026 salary deleted]')
WHERE (m.tedit IS NULL OR m.tedit = '');

DELETE s FROM hrmplus.hrm_EmployeeCalculatedSalary s
JOIN hrmplus.bak_sal_2026_11_list l ON l.SalaryID = s.SalaryID AND l.keep_row = 0;

-- Should show only the kept rows (0 if nothing was approved or paid)
SELECT COUNT(*) AS november_salary_rows_left
FROM hrmplus.hrm_EmployeeCalculatedSalary
WHERE CompanyID = 19 AND SubCompanyID = 12 AND ProjectID = 17
  AND SalaryYear = 2026 AND SalaryMonth = 11;

COMMIT;
-- If something looks wrong before COMMIT, run ROLLBACK; instead.


-- =====================================================================
-- STEP 4 (OPTIONAL): also remove saved November attendance
-- Only if you want attendance to be worked out fresh from punches.
-- November late-deduction waivers will be lost. Remove the -- to run.
-- =====================================================================

-- CREATE TABLE hrmplus.bak_sal_2026_11_attendance AS
-- SELECT * FROM hrmplus.hrm_EmployeeCalculateAttendance
-- WHERE CompanyID = 19 AND SubCompanyID = 12 AND ProjectID = 17
--   AND AttendanceYear = 2026 AND AttendanceMonth = 11;
--
-- DELETE FROM hrmplus.hrm_EmployeeCalculateAttendance
-- WHERE CompanyID = 19 AND SubCompanyID = 12 AND ProjectID = 17
--   AND AttendanceYear = 2026 AND AttendanceMonth = 11
--   AND EmployeeID NOT IN (SELECT EmployeeID FROM hrmplus.bak_sal_2026_11_list WHERE keep_row = 1);


-- =====================================================================
-- UNDO (only BEFORE you save November salary again)
-- Puts everything back from the copies made in step 1. Remove the -- to run.
-- =====================================================================

-- START TRANSACTION;
-- INSERT IGNORE INTO hrmplus.hrm_EmployeeCalculatedSalary       SELECT * FROM hrmplus.bak_sal_2026_11_salary;
-- INSERT IGNORE INTO hrmplus.hrm_EmployeeDeductionsTransactions SELECT * FROM hrmplus.bak_sal_2026_11_deduction;
-- INSERT IGNORE INTO hrmplus.hrm_EmployeeEPFTransactions        SELECT * FROM hrmplus.bak_sal_2026_11_epf;
-- INSERT IGNORE INTO hrmplus.hrm_EmployeeESICTransactions       SELECT * FROM hrmplus.bak_sal_2026_11_esic;
-- INSERT IGNORE INTO hrmplus.hrm_EmployeeAdvanceSummary         SELECT * FROM hrmplus.bak_sal_2026_11_advance;
-- UPDATE hrmplus.hrm_employeearrear r
--   JOIN hrmplus.bak_sal_2026_11_arrear b ON b.ArrearID = r.ArrearID
--   SET r.Status = b.Status, r.SalaryID = b.SalaryID;
-- UPDATE krf_accounting.tbl_maintransaction
--   SET tedit = NULL, tedit_remark = REPLACE(tedit_remark, ' [Voided: November 2026 salary deleted]', '')
--   WHERE tedit_remark LIKE '%[Voided: November 2026 salary deleted]%';
-- UPDATE krf_accounting.tbl_maintransaction_breakdown
--   SET tedit = NULL, tedit_remark = REPLACE(tedit_remark, ' [Voided: November 2026 salary deleted]', '')
--   WHERE tedit_remark LIKE '%[Voided: November 2026 salary deleted]%';
-- COMMIT;


-- =====================================================================
-- CLEAN UP (later, once November salary is saved again and looks right)
-- =====================================================================

-- DROP TABLE hrmplus.bak_sal_2026_11_salary, hrmplus.bak_sal_2026_11_deduction,
--            hrmplus.bak_sal_2026_11_epf, hrmplus.bak_sal_2026_11_esic,
--            hrmplus.bak_sal_2026_11_advance, hrmplus.bak_sal_2026_11_arrear,
--            hrmplus.bak_sal_2026_11_list;
