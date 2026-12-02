-- =====================================================================
-- Fix tray location to match its polyhouse (krf_polyhouse_plant_details)
-- Same fix as the "Fix location" button on polyhousetracking/data_errors.php,
-- but for every wrong tray at once.
-- Safe to run again: it only touches trays whose location is still wrong.
-- No ids are hard-coded.
-- =====================================================================

-- STEP 1: Preview (run first, check the list)
SELECT p.polyhouseid, m.polyhousename, p.bed_no, p.stockorder_no, p.status,
       p.locationid AS saved_location, m.locationid AS correct_location,
       COUNT(*) AS trays
FROM krf_polyhouse_plant_details p
JOIN krf_polyhouse_master m
  ON m.projectid = p.projectid
 AND m.polyhouseid = p.polyhouseid
 AND m.status = 'Active'
 AND (m.tedit IS NULL OR m.tedit = '')
WHERE (p.tedit IS NULL OR p.tedit = '')
  AND IFNULL(m.locationid,'') <> ''
  AND IFNULL(p.locationid,'') <> m.locationid
  AND IFNULL(p.status,'') NOT IN ('Final Dispatch','Removed','Remove After Over Age','Empty After Shifting','Empty After Grafting','Tray Dead')
  AND IFNULL(p.workingstatus,'') NOT IN ('Final Dispatch','Removed','Remove After Over Age','Empty After Shifting','Empty After Grafting','Tray Dead')
GROUP BY p.polyhouseid, m.polyhousename, p.bed_no, p.stockorder_no, p.status, p.locationid, m.locationid
ORDER BY p.polyhouseid, p.bed_no;

-- STEP 2: Update
-- remarks is set before locationid so the note keeps the old location.
UPDATE krf_polyhouse_plant_details p
JOIN krf_polyhouse_master m
  ON m.projectid = p.projectid
 AND m.polyhouseid = p.polyhouseid
 AND m.status = 'Active'
 AND (m.tedit IS NULL OR m.tedit = '')
SET p.remarks    = CONCAT(IFNULL(p.remarks,''), ' [Data fix ', DATE_FORMAT(NOW(), '%d-%m-%Y %H:%i'),
                          ': location ', IFNULL(NULLIF(p.locationid,''), 'empty'), ' to ', m.locationid, ' by SQL]'),
    p.locationid = m.locationid,
    p.updated_at = NOW(),
    p.updated_by = 'Data fix SQL'
WHERE (p.tedit IS NULL OR p.tedit = '')
  AND IFNULL(m.locationid,'') <> ''
  AND IFNULL(p.locationid,'') <> m.locationid
  AND IFNULL(p.status,'') NOT IN ('Final Dispatch','Removed','Remove After Over Age','Empty After Shifting','Empty After Grafting','Tray Dead')
  AND IFNULL(p.workingstatus,'') NOT IN ('Final Dispatch','Removed','Remove After Over Age','Empty After Shifting','Empty After Grafting','Tray Dead');

-- STEP 3: Check (should return 0 rows)
SELECT COUNT(*) AS still_wrong
FROM krf_polyhouse_plant_details p
JOIN krf_polyhouse_master m
  ON m.projectid = p.projectid AND m.polyhouseid = p.polyhouseid
 AND m.status = 'Active' AND (m.tedit IS NULL OR m.tedit = '')
WHERE (p.tedit IS NULL OR p.tedit = '')
  AND IFNULL(m.locationid,'') <> ''
  AND IFNULL(p.locationid,'') <> m.locationid
  AND IFNULL(p.status,'') NOT IN ('Final Dispatch','Removed','Remove After Over Age','Empty After Shifting','Empty After Grafting','Tray Dead')
  AND IFNULL(p.workingstatus,'') NOT IN ('Final Dispatch','Removed','Remove After Over Age','Empty After Shifting','Empty After Grafting','Tray Dead');
