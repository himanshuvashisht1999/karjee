-- =====================================================================
-- 01_create_germination_tables.sql
-- Germination Check (germination_check/): admin picks a production order (stock order, e.g. KFP8373),
-- checks at least 10% of its sown trays, and gets the germination % and failure % of the order.
-- One order can have many checks (e.g. day 7 and day 14).
--
-- DATABASE: karjeefarm. Run BEFORE the code is deployed. Safe to run more than once.
-- Only creates new tables; no existing table is changed.
-- =====================================================================

USE karjeefarm;

-- One check (session) of one order. roottype = Root / Scion for grafted orders (each part has its own trays), '' otherwise.
CREATE TABLE IF NOT EXISTS krf_germination_session (
    session_id        INT(11) NOT NULL AUTO_INCREMENT,
    session_no        VARCHAR(30) NOT NULL,                 -- GC-000001
    check_no          INT(11) NOT NULL DEFAULT 1,           -- 1st, 2nd ... check of this order + part
    stockorder_no     VARCHAR(105) NOT NULL,
    psono             VARCHAR(105) DEFAULT NULL,
    projectid         INT(11) DEFAULT NULL,
    productid         VARCHAR(20) DEFAULT NULL,
    product_name      VARCHAR(255) DEFAULT NULL,
    roottype          VARCHAR(10) NOT NULL DEFAULT '',
    sowing_date       DATE DEFAULT NULL,                    -- earliest sowing date of these trays (for "days after sowing")
    check_date        DATE NOT NULL,
    total_trays       INT(11) NOT NULL DEFAULT 0,           -- trays of the order + part when the check started
    total_cavities_sown INT(11) NOT NULL DEFAULT 0,         -- sum of their cavities (for the plant estimate)
    min_percent       DECIMAL(5,2) NOT NULL DEFAULT 10.00,
    min_trays         INT(11) NOT NULL DEFAULT 1,           -- CEIL(total_trays x min_percent / 100)
    trays_checked     INT(11) NOT NULL DEFAULT 0,           -- kept up to date on every tray save
    cavities_checked  INT(11) NOT NULL DEFAULT 0,
    germinated        INT(11) NOT NULL DEFAULT 0,
    failed            INT(11) NOT NULL DEFAULT 0,
    germination_pct   DECIMAL(5,2) DEFAULT NULL,
    status            ENUM('Open','Completed','Cancelled') NOT NULL DEFAULT 'Open',
    remarks           VARCHAR(500) DEFAULT NULL,
    created_by        VARCHAR(150) DEFAULT NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_by      VARCHAR(150) DEFAULT NULL,
    completed_at      DATETIME DEFAULT NULL,
    updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (session_id),
    UNIQUE KEY uq_gs_no (session_no),
    KEY idx_gs_order (stockorder_no, roottype),
    KEY idx_gs_status_date (status, check_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One checked tray. source: MANUAL (typed), AUTO (camera, not changed), AUTO_EDITED (camera, then corrected).
-- auto_* keep what the camera counted, so a corrected count can still be compared later.
CREATE TABLE IF NOT EXISTS krf_germination_session_tray (
    entry_id          INT(11) NOT NULL AUTO_INCREMENT,
    session_id        INT(11) NOT NULL,
    sowingplantid     INT(11) DEFAULT NULL,                 -- krf_polyhouse_sowingplant_details row, when the tray QR is known
    tray_qr           VARCHAR(100) DEFAULT NULL,
    trayid            INT(11) DEFAULT NULL,                 -- krf_tray_master
    total_cavities    INT(11) NOT NULL,
    germinated        INT(11) NOT NULL,
    failed            INT(11) NOT NULL,
    source            ENUM('MANUAL','AUTO','AUTO_EDITED') NOT NULL DEFAULT 'MANUAL',
    auto_total        INT(11) DEFAULT NULL,
    auto_germinated   INT(11) DEFAULT NULL,
    photo_path        VARCHAR(255) DEFAULT NULL,            -- relative to germination_check/
    remarks           VARCHAR(500) DEFAULT NULL,
    entered_by        VARCHAR(150) DEFAULT NULL,
    entered_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    edited_by         VARCHAR(150) DEFAULT NULL,
    edited_at         DATETIME DEFAULT NULL,
    PRIMARY KEY (entry_id),
    UNIQUE KEY uq_gst_tray (session_id, tray_qr),           -- same tray only once per check (NULL QR allowed many times)
    KEY idx_gst_session (session_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Who did what: start, tray added / changed / removed, finished, reopened, cancelled.
CREATE TABLE IF NOT EXISTS krf_germination_log (
    log_id            INT(11) NOT NULL AUTO_INCREMENT,
    session_id        INT(11) NOT NULL,
    entry_id          INT(11) DEFAULT NULL,
    action            VARCHAR(40) NOT NULL,
    details           TEXT,
    done_by           VARCHAR(150) DEFAULT NULL,
    done_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (log_id),
    KEY idx_gl_session (session_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SELECT 'krf_germination_session' AS table_name, COUNT(*) AS rows_now FROM krf_germination_session
UNION ALL SELECT 'krf_germination_session_tray', COUNT(*) FROM krf_germination_session_tray
UNION ALL SELECT 'krf_germination_log', COUNT(*) FROM krf_germination_log;
