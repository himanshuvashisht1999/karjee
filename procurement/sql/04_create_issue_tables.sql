-- =====================================================================
-- 04_create_issue_tables.sql
-- Stock Issue: stock handed from a location to a person (for sowing, grafting, field use ...).
-- Database : karjeefarm. Safe to run more than once (CREATE TABLE IF NOT EXISTS). No fixed ids.
--
-- People come from hrmplus.hrm_employeesmaster (key EmployeeID); the name is copied onto the issue.
-- Stock leaves inventory_stock_location (reference_type PROC_ISSUE); unused goods given back are
-- added again (PROC_ISSUE_RETURN); cancelling an issue puts back what was not yet returned (PROC_ISSUE_CANCEL).
-- =====================================================================

USE karjeefarm;   -- live data database (connection.php: db_krf)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

CREATE TABLE IF NOT EXISTS proc_issue (
    issue_id         INT          NOT NULL AUTO_INCREMENT,
    issue_no         VARCHAR(30)  NOT NULL,                 -- ISS/26-27/0001
    projectid        INT          NULL,
    location_id      INT          NOT NULL,                 -- stock leaves this location (hrm_AttendanceLocationMaster.sno)
    issue_date       DATE         NOT NULL,
    employee_id      INT          NOT NULL,                 -- hrm_employeesmaster.EmployeeID
    employee_name    VARCHAR(200) NULL,
    purpose          VARCHAR(50)  NOT NULL,                 -- Sowing, Grafting, Nursery work, Field use, Other
    stockorder_no    VARCHAR(50)  NULL,                     -- batch it is for (optional)
    sowingschedulid  INT          NULL,                     -- sowing line it was made from (optional)
    status           ENUM('Posted','Cancelled') NOT NULL DEFAULT 'Posted',
    remarks          TEXT         NULL,
    cancelled_by     VARCHAR(100) NULL,
    cancelled_at     DATETIME     NULL,
    cancel_reason    VARCHAR(500) NULL,
    created_by       VARCHAR(100) NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (issue_id),
    UNIQUE KEY uq_issue_no (issue_no),
    KEY idx_date (issue_date),
    KEY idx_employee (employee_id),
    KEY idx_stockorder (stockorder_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS proc_issue_items (
    issue_item_id    INT           NOT NULL AUTO_INCREMENT,
    issue_id         INT           NOT NULL,
    item_id          INT           NOT NULL,
    seed_id          VARCHAR(95)   NULL,
    item_name        VARCHAR(255)  NULL,
    unit_name        VARCHAR(50)   NULL,                    -- the item's stock unit
    qty              DECIMAL(15,3) NOT NULL DEFAULT 0,      -- issued, in stock unit
    returned_qty     DECIMAL(15,3) NOT NULL DEFAULT 0,      -- given back unused
    remark           VARCHAR(300)  NULL,
    PRIMARY KEY (issue_item_id),
    KEY idx_issue (issue_id),
    KEY idx_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SELECT table_name FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name IN ('proc_issue', 'proc_issue_items');

SET SQL_SAFE_UPDATES = @old_safe_updates;
