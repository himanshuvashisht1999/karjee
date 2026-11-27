-- =====================================================================
-- 01_create_reprint_log.sql
-- Missing Sticker Reprint (sticker_reprint/index.php): log of every reprinted tray sticker.
-- One row per code sent to the printer: which code, which stage it was waiting at, who, when,
-- and how many trays were kept aside for that print.
-- DATABASE: karjeefarm (live: the same karjeefarm database as the tray tables).
-- New table only, no change to any existing table or data. Safe to run more than once.
-- =====================================================================

USE karjeefarm;

CREATE TABLE IF NOT EXISTS krf_qr_reprint_log (
    id            INT(11)      NOT NULL AUTO_INCREMENT,
    projectid     INT(11)      NOT NULL,
    stockorder_no VARCHAR(105) NOT NULL,
    barcode       VARCHAR(105) NOT NULL,
    stage         VARCHAR(45)  DEFAULT NULL,
    roottype      VARCHAR(45)  DEFAULT NULL,
    sowingbatchno VARCHAR(205) DEFAULT NULL,
    lotno         VARCHAR(105) DEFAULT NULL,
    trays_aside   INT(11)      DEFAULT NULL,
    printed_by    VARCHAR(150) DEFAULT NULL,
    printed_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_reprint_order (projectid, stockorder_no),
    KEY idx_reprint_barcode (barcode)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- Check: the table exists (0 rows on a new install)
SELECT COUNT(*) AS rows_in_reprint_log FROM krf_qr_reprint_log;
