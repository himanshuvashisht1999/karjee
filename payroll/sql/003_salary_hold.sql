-- =====================================================================
-- 003  Salary hold
-- Database : hrmplus   (same name on local and live)
-- Safe to run more than once (CREATE TABLE IF NOT EXISTS). No data is changed.
--
-- Why    : in Salary Calculation admin can now put one employee's salary of a
--          month on HOLD (with a reason) and release it later. A held salary is
--          still calculated and saved, but Salary Approval (Create Book) does not
--          send it for payment until it is released.
--          One row per hold. Release does not delete the row, it fills
--          tedit / released_by / released_at, so the history stays.
--
-- HOW TO RUN (MySQL Workbench / phpMyAdmin / mysql client):
--   In Workbench click in the editor WITHOUT selecting any text and press
--   Ctrl+Shift+Enter (Execute all).
--   The code also creates this table by itself the first time an admin holds
--   a salary, but run this file on live with the code deploy anyway.
-- =====================================================================

-- Select the database (otherwise MySQL Workbench gives "Error 1046: No database selected")
USE hrmplus;

CREATE TABLE IF NOT EXISTS hrm_EmployeeSalaryHold (
    HoldID         INT(11)      NOT NULL AUTO_INCREMENT,
    CompanyID      INT(11)      NOT NULL,
    SubCompanyID   INT(11)      NOT NULL,
    ProjectID      INT(11)      NOT NULL,
    EmployeeID     INT(11)      NOT NULL,
    SalaryYear     INT(11)      NOT NULL,
    SalaryMonth    INT(11)      NOT NULL,
    HoldReason     VARCHAR(255) DEFAULT NULL,
    held_by        VARCHAR(155) DEFAULT NULL,
    held_at        DATETIME     DEFAULT NULL,
    tedit          VARCHAR(155) DEFAULT NULL COMMENT 'filled on Release; only rows with tedit NULL / empty are on hold',
    ReleaseRemark  VARCHAR(255) DEFAULT NULL,
    released_by    VARCHAR(155) DEFAULT NULL,
    released_at    DATETIME     DEFAULT NULL,
    PRIMARY KEY (HoldID),
    KEY idx_salaryhold_month (ProjectID, SalaryYear, SalaryMonth, EmployeeID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------- CHECK ----------
SELECT 'TABLE READY' AS step, COUNT(*) AS rows_now FROM hrm_EmployeeSalaryHold;
