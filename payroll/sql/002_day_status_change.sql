-- =====================================================================
-- 002  Day status change (Leave / Week Off / Holiday -> Absent)
-- Database : hrmplus   (same name on local and live)
-- Safe to run more than once (CREATE TABLE IF NOT EXISTS). No data is changed.
--
-- Why    : in Salary Calculation -> Daily Breakdown popup, admin can now mark a
--          Leave, Week Off or Holiday day as Absent for one employee (e.g. the
--          employee came only 2 days but got paid for week offs and leaves).
--          Each change is one row here. Undo does not delete the row, it fills
--          tedit / undo_by / undo_at, so the history stays.
--          The leave itself stays Approved in hrm_EmployeeLeaves (leave balance
--          is not changed); only Salary Calculation counts the day as Absent.
--
-- HOW TO RUN (MySQL Workbench / phpMyAdmin / mysql client):
--   In Workbench click in the editor WITHOUT selecting any text and press
--   Ctrl+Shift+Enter (Execute all).
--   The code also creates this table by itself the first time an admin marks
--   a day, but run this file on live with the code deploy anyway.
-- =====================================================================

-- Select the database (otherwise MySQL Workbench gives "Error 1046: No database selected")
USE hrmplus;

CREATE TABLE IF NOT EXISTS hrm_EmployeeDayStatusChange (
    ChangeID      INT(11)      NOT NULL AUTO_INCREMENT,
    CompanyID     INT(11)      NOT NULL,
    SubCompanyID  INT(11)      NOT NULL,
    ProjectID     INT(11)      NOT NULL,
    EmployeeID    INT(11)      NOT NULL,
    ChangeDate    DATE         NOT NULL,
    OldStatus     VARCHAR(20)  NOT NULL COMMENT 'leave / weekoff / holiday - what the day was',
    NewStatus     VARCHAR(20)  NOT NULL DEFAULT 'absent',
    Remark        VARCHAR(255) DEFAULT NULL,
    created_by    VARCHAR(155) DEFAULT NULL,
    created_at    DATETIME     DEFAULT NULL,
    tedit         VARCHAR(155) DEFAULT NULL COMMENT 'filled on Undo; only rows with tedit NULL / empty count',
    undo_by       VARCHAR(155) DEFAULT NULL,
    undo_at       DATETIME     DEFAULT NULL,
    PRIMARY KEY (ChangeID),
    KEY idx_daystatus_emp_date (EmployeeID, ProjectID, ChangeDate)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------- CHECK ----------
SELECT 'TABLE READY' AS step, COUNT(*) AS rows_now FROM hrm_EmployeeDayStatusChange;
